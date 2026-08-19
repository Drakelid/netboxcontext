<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Hooks;

use App\Models\Device;
use Illuminate\Contracts\View\View;
use LibreNMS\Interfaces\Plugins\Hooks\DeviceOverviewHook;
use LibreNMS\Plugins\NetBoxContext\Services\Context\DeviceContextService;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;

/**
 * The NetBox panel on the LibreNMS device overview.
 *
 * LibreNMS echoes whatever this returns straight into the page, so it returns
 * a rendered view and nothing else. All of the work happened in
 * DeviceContextService, against local tables.
 */
class DeviceOverview implements DeviceOverviewHook
{
    /**
     * LibreNMS resolves hook arguments through the container, so the injected
     * User would be an empty model rather than the logged-in one. The real
     * user comes from the auth guard, and the check is LibreNMS's own device
     * policy: a user who cannot see the device in LibreNMS must not learn
     * anything about it from this panel either.
     */
    public function authorize(Device $device): bool
    {
        $user = auth()->user();
        if ($user === null) {
            return false;
        }

        if (! app(SettingStore::class)->bool('display.device_panel', true)) {
            return false;
        }

        return $user->can('view', $device);
    }

    public function handle(string $pluginName, Device $device, DeviceContextService $contexts): View
    {
        return view('netboxcontext::hooks.device-overview', [
            'context' => $contexts->forDevice($device),
            'device' => $device,
        ]);
    }
}
