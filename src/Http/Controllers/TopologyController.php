<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Http\Controllers;

use App\Models\Device;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use LibreNMS\Plugins\NetBoxContext\Enums\DriftState;
use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Services\Topology\TopologyDriftService;
use LibreNMS\Plugins\NetBoxContext\Support\Installation;

/**
 * Topology drift across every matched device.
 *
 * Paginated over *devices*, not findings, and the drift service is handed the
 * whole page at once so a page of fifty devices costs the same fixed set of
 * queries as one. Building it per row would be an N+1 with eight queries in
 * the N.
 */
class TopologyController extends Controller
{
    public function __invoke(Request $request, TopologyDriftService $drift): View
    {
        $this->authorize('netbox-context.view');

        $missing = Installation::missingTables();
        if ($missing !== []) {
            return view('netboxcontext::admin.not-installed', ['missing' => $missing]);
        }

        $state = $request->query('state');
        $state = is_string($state) ? DriftState::tryFrom($state) : null;

        // Only matched devices can drift: an unmatched one has no NetBox side
        // to compare against, and the mapping pages already report it.
        $mappings = DeviceMapping::query()
            ->whereNotNull('netbox_device_id')
            ->whereIn('state', [MappingState::Matched->value, MappingState::Manual->value])
            ->orderBy('device_id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        /** @var array<int, int> $deviceIds */
        $deviceIds = $mappings->pluck('device_id')->map('intval')->all();

        $devices = Device::query()
            ->whereIn('device_id', $deviceIds)
            ->get(['device_id', 'hostname', 'sysName'])
            ->keyBy('device_id');

        $reports = $drift->forDeviceIds($deviceIds);

        return view('netboxcontext::admin.topology', [
            'mappings' => $mappings,
            'devices' => $devices,
            'reports' => $reports,
            'state' => $state,
            'states' => DriftState::cases(),
        ]);
    }
}
