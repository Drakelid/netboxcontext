<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Hooks;

use App\Models\Port;
use Illuminate\Contracts\View\View;
use LibreNMS\Interfaces\Plugins\Hooks\PortTabHook;
use LibreNMS\Plugins\NetBoxContext\Services\Context\InterfaceContextService;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;

class PortTab implements PortTabHook
{
    public function authorize(Port $port): bool
    {
        $user = auth()->user();
        if ($user === null) {
            return false;
        }

        if (! app(SettingStore::class)->bool('display.interface_panel', true)) {
            return false;
        }

        // LibreNMS's port policy already defers to device access, so this is
        // the same visibility rule the rest of the port page uses.
        return $user->can('view', $port);
    }

    public function handle(string $pluginName, Port $port, InterfaceContextService $contexts): View
    {
        return view('netboxcontext::hooks.port-tab', [
            'context' => $contexts->forPort($port),
            'port' => $port,
        ]);
    }
}
