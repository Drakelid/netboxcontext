<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Hooks;

use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibreNMS\Plugins\NetBoxContext\Services\Api\NetBoxApiClient;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Services\StatusService;
use LibreNMS\Plugins\NetBoxContext\Support\Installation;

/**
 * The settings panel LibreNMS renders on its plugin admin page.
 *
 * LibreNMS gates that page on `plugin.admin` before this runs, and every form
 * on it posts to routes that check the same ability again — a hidden control
 * is never treated as authorisation.
 */
class Settings implements SettingsHook
{
    public function authorize(): bool
    {
        return (bool) auth()->user()?->can('plugin.admin');
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function handle(string $pluginName, array $settings, SettingStore $store, StatusService $status, NetBoxApiClient $client): array
    {
        return [
            'content_view' => 'netboxcontext::admin.settings-panel',
            'settings' => $settings,
            'store' => $store,
            'status' => $status->snapshot(),
            'configured' => $client->isConfigured(),
            // Installing the package does not run migrations; the panel says
            // so rather than failing on the first query against a missing
            // table. LibreNMS's per-hook try/catch cannot help here, because
            // the panel is rendered after this hook returns.
            'missingTables' => Installation::missingTables(),
        ];
    }
}
