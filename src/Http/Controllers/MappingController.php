<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Http\Controllers;

use App\Models\Device;
use App\Models\Port;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Enums\MatchMethod;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\InterfaceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxDevice;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxInterface;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\InterfaceMatcher;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\MatchingService;
use LibreNMS\Plugins\NetBoxContext\Support\Installation;

/**
 * Administrative mapping management.
 *
 * Everything here writes operator intent, so every write is gated on
 * `netbox-context.admin`, arrives over POST with LibreNMS's CSRF token, and is
 * logged with the username. A manual mapping sets `is_manual`, which the
 * automatic matcher is required to leave alone.
 */
class MappingController extends Controller
{
    public function devices(Request $request): View
    {
        $this->authorize('netbox-context.view');

        $missing = Installation::missingTables();
        if ($missing !== []) {
            return view('netboxcontext::admin.not-installed', ['missing' => $missing]);
        }

        $state = $request->query('state');
        $state = is_string($state) ? MappingState::tryFrom($state) : null;

        $mappings = DeviceMapping::query()
            ->when($state !== null, fn ($query) => $query->where('state', $state->value))
            ->orderBy('device_id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        // One query for the page's devices and one for its NetBox objects,
        // rather than two per row.
        $devices = Device::query()
            ->whereIn('device_id', $mappings->pluck('device_id'))
            ->get(['device_id', 'hostname', 'sysName'])
            ->keyBy('device_id');

        $netboxDevices = NetBoxDevice::query()
            ->whereIn('netbox_device_id', $mappings->pluck('netbox_device_id')->filter())
            ->get(['netbox_device_id', 'name', 'site_name', 'netbox_url'])
            ->keyBy('netbox_device_id');

        return view('netboxcontext::admin.device-mappings', [
            'mappings' => $mappings,
            'devices' => $devices,
            'netboxDevices' => $netboxDevices,
            'state' => $state,
            'unmappedDevices' => $this->unmappedDeviceCount(),
        ]);
    }

    public function storeDevice(Request $request, int $device, MatchingService $matching): RedirectResponse
    {
        $this->authorize('netbox-context.admin');

        $validated = $request->validate([
            'netbox_device_id' => ['required', 'integer', 'min:1'],
            'locked' => ['nullable', 'boolean'],
        ]);

        abort_unless(Device::query()->where('device_id', $device)->exists(), 404);

        $netbox = NetBoxDevice::query()
            ->where('netbox_device_id', $validated['netbox_device_id'])
            ->first();

        if ($netbox === null) {
            return back()->withErrors([
                'netbox_device_id' => 'That NetBox device is not in the local cache. Synchronise first.',
            ]);
        }

        DeviceMapping::query()->updateOrCreate(['device_id' => $device], [
            'netbox_device_id' => $netbox->netbox_device_id,
            'state' => MappingState::Manual->value,
            'match_method' => MatchMethod::Manual->value,
            'match_confidence' => MatchMethod::Manual->defaultConfidence(),
            'match_reason' => 'Set manually by '.(string) (auth()->user()?->username ?? 'an administrator').'.',
            'is_manual' => true,
            'is_locked' => (bool) ($validated['locked'] ?? false),
            'candidates_json' => null,
            'last_verified_at' => Carbon::now(),
        ]);

        Log::info(sprintf(
            'netbox-context: manual device mapping device_id=%d netbox_device_id=%d by %s',
            $device,
            $netbox->netbox_device_id,
            (string) (auth()->user()?->username ?? 'unknown'),
        ));

        // The device's ports can be matched immediately against the newly
        // chosen NetBox device rather than waiting for the next sync.
        $stats = ['matched' => 0, 'ambiguous' => 0, 'unmatched' => 0, 'manual' => 0];
        $matching->matchInterfaces($device, (int) $netbox->netbox_device_id, $stats);

        return back()->with('netbox-context-status', sprintf(
            'Device mapped. %d interface(s) matched, %d ambiguous, %d not documented.',
            $stats['matched'] + $stats['manual'],
            $stats['ambiguous'],
            $stats['unmatched'],
        ));
    }

    /**
     * Drop the manual flag and let the matcher decide again.
     *
     * The row itself is kept: deleting it would lose the history of what the
     * mapping used to be, and the matcher recreates it on the next pass anyway.
     */
    public function destroyDevice(int $device, MatchingService $matching): RedirectResponse
    {
        $this->authorize('netbox-context.admin');

        $mapping = DeviceMapping::query()->where('device_id', $device)->first();
        abort_if($mapping === null, 404);

        $mapping->update(['is_manual' => false, 'is_locked' => false]);
        $matching->matchAll($device);

        Log::info(sprintf(
            'netbox-context: manual device mapping cleared device_id=%d by %s',
            $device,
            (string) (auth()->user()?->username ?? 'unknown'),
        ));

        return back()->with('netbox-context-status', 'Manual mapping removed; automatic matching restored.');
    }

    public function interfaces(Request $request): View
    {
        $this->authorize('netbox-context.view');

        $missing = Installation::missingTables();
        if ($missing !== []) {
            return view('netboxcontext::admin.not-installed', ['missing' => $missing]);
        }

        $state = $request->query('state');
        $state = is_string($state) ? MappingState::tryFrom($state) : null;
        $deviceId = $this->filter($request, 'device_id');

        $mappings = InterfaceMapping::query()
            ->when($state !== null, fn ($query) => $query->where('state', $state->value))
            ->when(is_numeric($deviceId), fn ($query) => $query->where('device_id', (int) $deviceId))
            ->orderBy('device_id')
            ->orderBy('port_id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $ports = Port::query()
            ->whereIn('port_id', $mappings->pluck('port_id'))
            ->get(['port_id', 'device_id', 'ifName', 'ifDescr'])
            ->keyBy('port_id');

        $netboxInterfaces = NetBoxInterface::query()
            ->whereIn('netbox_interface_id', $mappings->pluck('netbox_interface_id')->filter())
            ->get(['netbox_interface_id', 'name', 'netbox_url'])
            ->keyBy('netbox_interface_id');

        return view('netboxcontext::admin.interface-mappings', [
            'mappings' => $mappings,
            'ports' => $ports,
            'netboxInterfaces' => $netboxInterfaces,
            'state' => $state,
            'deviceId' => is_numeric($deviceId) ? (int) $deviceId : null,
        ]);
    }

    public function storeInterface(Request $request, int $port): RedirectResponse
    {
        $this->authorize('netbox-context.admin');

        $validated = $request->validate([
            'netbox_interface_id' => ['required', 'integer', 'min:1'],
            'locked' => ['nullable', 'boolean'],
        ]);

        $portModel = Port::query()->where('port_id', $port)->first(['port_id', 'device_id']);
        abort_if($portModel === null, 404);

        $netbox = NetBoxInterface::query()
            ->where('netbox_interface_id', $validated['netbox_interface_id'])
            ->first(['netbox_interface_id', 'netbox_device_id', 'name']);

        if ($netbox === null) {
            return back()->withErrors([
                'netbox_interface_id' => 'That NetBox interface is not in the local cache. Synchronise first.',
            ]);
        }

        // An interface may only be mapped to one on the device's own NetBox
        // object. Allowing anything else would let a manual mapping attribute
        // one device's cabling and circuits to another.
        $deviceMapping = DeviceMapping::query()
            ->where('device_id', $portModel->device_id)
            ->whereNotNull('netbox_device_id')
            ->first(['netbox_device_id']);

        if ($deviceMapping === null) {
            return back()->withErrors([
                'netbox_interface_id' => 'Map the parent device to a NetBox device first.',
            ]);
        }

        if ((int) $deviceMapping->netbox_device_id !== (int) $netbox->netbox_device_id) {
            return back()->withErrors([
                'netbox_interface_id' => 'That interface belongs to a different NetBox device than the one this device is mapped to.',
            ]);
        }

        InterfaceMapping::query()->updateOrCreate(['port_id' => $port], [
            'device_id' => $portModel->device_id,
            'netbox_device_id' => $netbox->netbox_device_id,
            'netbox_interface_id' => $netbox->netbox_interface_id,
            'state' => MappingState::Manual->value,
            'match_method' => MatchMethod::Manual->value,
            'match_confidence' => MatchMethod::Manual->defaultConfidence(),
            'match_reason' => 'Set manually by '.(string) (auth()->user()?->username ?? 'an administrator').'.',
            'is_manual' => true,
            'is_locked' => (bool) ($validated['locked'] ?? false),
            'candidates_json' => null,
            'last_verified_at' => Carbon::now(),
        ]);

        Log::info(sprintf(
            'netbox-context: manual interface mapping port_id=%d netbox_interface_id=%d by %s',
            $port,
            $netbox->netbox_interface_id,
            (string) (auth()->user()?->username ?? 'unknown'),
        ));

        return back()->with('netbox-context-status', 'Interface mapped.');
    }

    public function destroyInterface(int $port, InterfaceMatcher $matcher): RedirectResponse
    {
        $this->authorize('netbox-context.admin');

        $mapping = InterfaceMapping::query()->where('port_id', $port)->first();
        abort_if($mapping === null, 404);

        $mapping->update(['is_manual' => false, 'is_locked' => false]);

        $portModel = Port::query()->where('port_id', $port)->first();
        if ($portModel !== null && $mapping->netbox_device_id !== null) {
            $result = $matcher->matchPort($portModel, (int) $mapping->netbox_device_id);
            $mapping->update($result->toMappingAttributes() + [
                'netbox_interface_id' => $result->netboxId,
                'last_verified_at' => Carbon::now(),
            ]);
        }

        return back()->with('netbox-context-status', 'Manual mapping removed; automatic matching restored.');
    }

    /** Devices LibreNMS knows about that have no mapping row at all yet. */
    private function unmappedDeviceCount(): int
    {
        return Device::query()
            ->whereNotIn('device_id', DeviceMapping::query()->select('device_id'))
            ->count();
    }
}
