<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Hooks;

use App\Models\Port;
use App\Models\User;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;

/**
 * Makes the port page's "Plugins" tab appear.
 *
 * LibreNMS decides whether to show that tab with
 *
 *     PluginManager::hasHooks(App\Plugins\Hooks\PortTabHook::class, ...)
 *
 * — the abstract class — while it *renders* the tab with
 *
 *     PluginManager::call(LibreNMS\Interfaces\Plugins\Hooks\PortTabHook::class, ...)
 *
 * — the interface (see includes/html/pages/device/port.inc.php and
 * port/plugins.inc.php in LibreNMS 26.7.0). A package plugin publishes against
 * the interface, as LibreNMS's own PluginProvider does for local plugins, so
 * the content renders but the menu entry never appears.
 *
 * Registering this second, empty hook under the abstract class satisfies the
 * menu check without touching LibreNMS core. It renders nothing: the actual
 * panel comes from Hooks\PortTab via the interface, and rendering here as well
 * would duplicate it if a future LibreNMS ever calls this hook type.
 *
 * The provider only registers it when the abstract class exists, so the
 * package still loads anywhere the class does not.
 */
class PortTabMenu extends \App\Plugins\Hooks\PortTabHook
{
    /** Resolved against the `netbox-context` view namespace by the parent. */
    public $view = 'components.empty';

    /**
     * The same visibility rule as the real tab, so the menu entry does not
     * appear for a user who would see nothing under it.
     */
    public function authorize(User $user, Port $port): bool
    {
        $current = auth()->user();
        if ($current === null) {
            return false;
        }

        if (! app(SettingStore::class)->bool('display.interface_panel', true)) {
            return false;
        }

        return $current->can('view', $port);
    }

    /** @return array<string, mixed> */
    public function data(Port $port): array
    {
        return [];
    }
}
