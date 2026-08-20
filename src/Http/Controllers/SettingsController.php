<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use LibreNMS\Plugins\NetBoxContext\Exceptions\NetBoxConfigurationException;
use LibreNMS\Plugins\NetBoxContext\Services\Api\ConnectionTester;
use LibreNMS\Plugins\NetBoxContext\Services\Api\NetBoxApiClient;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Services\StatusService;
use LibreNMS\Plugins\NetBoxContext\Support\Installation;
use LibreNMS\Plugins\NetBoxContext\Support\NetBoxUrl;

/**
 * Plugin settings, reachable both from the plugin's own UI and from LibreNMS's
 * plugin-admin page.
 *
 * Two rules govern the API token here. An empty token field means "leave the
 * stored token alone" — never "delete it" — because a settings save is the
 * most common way to accidentally destroy a working credential. And the token
 * is never sent back to the browser in any form: the page shows whether one is
 * configured, and there is an explicit action to remove it.
 */
class SettingsController extends Controller
{
    /** Checkbox settings, listed once so the form and the save agree. */
    private const BOOLEAN_KEYS = [
        'connection.verify_tls',
        'sync.enable_circuits',
        'sync.enable_ip_addresses',
        'matching.device.hostname',
        'matching.device.primary_ip',
        'matching.device.short_hostname',
        'matching.device.serial',
        'matching.interface.exact_name',
        'matching.interface.normalized_name',
        'comparison.compare_speed',
        'comparison.compare_mtu',
        'comparison.compare_description',
        'comparison.compare_admin_state',
        'comparison.description_trim',
        'comparison.description_collapse_whitespace',
        'comparison.description_case_insensitive',
        'comparison.compare_device_serial',
        'comparison.compare_device_model',
        'comparison.compare_device_platform',
        'comparison.compare_device_ip',
        'display.device_panel',
        'display.device_consistency',
        'display.interface_panel',
        'display.interface_comparison',
        'display.connections',
        'display.vlans',
        'display.circuits',
        'display.custom_fields',
        'display.topology_drift',
    ];

    /** Integer settings and their permitted range. */
    private const INTEGER_KEYS = [
        'connection.connect_timeout' => [1, 60],
        'connection.request_timeout' => [1, 300],
        'connection.page_size' => [10, 1000],
        'connection.retries' => [1, 10],
        'sync.device_interval_minutes' => [1, 1440],
        'sync.interface_interval_minutes' => [1, 1440],
        'sync.circuit_interval_minutes' => [1, 1440],
        'sync.stale_after_minutes' => [1, 10080],
        'sync.chunk_size' => [50, 5000],
        'display.max_tagged_vlans' => [1, 500],
        'display.max_connections' => [1, 1000],
    ];

    /** The plugin's own settings page. */
    public function show(SettingStore $store, StatusService $status, NetBoxApiClient $client): View
    {
        $this->authorize('netbox-context.admin');

        return view('netboxcontext::admin.settings', [
            'store' => $store,
            'status' => $status->snapshot(),
            'configured' => $client->isConfigured(),
            'missingTables' => Installation::missingTables(),
        ]);
    }

    public function update(Request $request, SettingStore $settings, ConnectionTester $tester): RedirectResponse
    {
        $this->authorize('netbox-context.admin');

        $validated = $request->validate([
            'connection_url' => ['nullable', 'string', 'max:255'],
            'connection_token' => ['nullable', 'string', 'max:512'],
            'device_custom_fields' => ['nullable', 'string', 'max:2000'],
            'interface_custom_fields' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($request->has('connection_url')) {
            $url = trim((string) ($validated['connection_url'] ?? ''));

            if ($url !== '') {
                try {
                    $url = NetBoxUrl::normalizeBase($url);
                } catch (NetBoxConfigurationException $e) {
                    return back()->withErrors(['connection_url' => $e->getMessage()]);
                }

                $settings->set('connection.url', $url);
            }
        }

        // Empty means keep what is stored. Removal is a separate action.
        $token = (string) ($validated['connection_token'] ?? '');
        if (trim($token) !== '') {
            $settings->set('connection.token', trim($token));
            Log::info('netbox-context: NetBox API token updated by '.$this->username());
        }

        // Only fields the submitted form actually carried are written. The
        // settings live on more than one form now, and without this a save of
        // the connection form would set every checkbox on the other form to
        // false — unchecked boxes post nothing, so "absent" and "off" would be
        // indistinguishable. Each checkbox is paired with a hidden 0 in the
        // views, which is what makes presence meaningful.
        foreach (self::BOOLEAN_KEYS as $key) {
            if ($request->has($this->fieldName($key))) {
                $settings->set($key, $request->boolean($this->fieldName($key)));
            }
        }

        foreach (self::INTEGER_KEYS as $key => [$min, $max]) {
            $value = $request->input($this->fieldName($key));
            if (is_numeric($value)) {
                $settings->set($key, max($min, min($max, (int) $value)));
            }
        }

        if ($request->has('device_custom_fields')) {
            $settings->set('display.device_custom_fields', $this->fieldList($validated['device_custom_fields'] ?? null));
        }

        if ($request->has('interface_custom_fields')) {
            $settings->set('display.interface_custom_fields', $this->fieldList($validated['interface_custom_fields'] ?? null));
        }

        // "Save and test" is one action from the operator's point of view, and
        // it is the one they want when first connecting NetBox.
        if ($request->input('action') === 'save_and_test') {
            return back()
                ->with('netbox-context-test', $tester->test())
                ->with('netbox-context-status', 'Settings saved.');
        }

        return back()->with('netbox-context-status', 'Settings saved.');
    }

    public function removeToken(SettingStore $settings): RedirectResponse
    {
        $this->authorize('netbox-context.admin');

        $settings->forget('connection.token');
        Log::warning('netbox-context: NetBox API token removed by '.$this->username());

        return back()->with('netbox-context-status', 'API token removed.');
    }

    /**
     * Run the connection test and hand the result back through the session.
     *
     * The test runs server-side and returns only its own check list — no
     * headers, no response body, and never the token.
     */
    public function test(ConnectionTester $tester): RedirectResponse
    {
        $this->authorize('netbox-context.admin');

        return back()->with('netbox-context-test', $tester->test());
    }

    /** `connection.verify_tls` is posted as `connection_verify_tls`. */
    private function fieldName(string $key): string
    {
        return str_replace('.', '_', $key);
    }

    /**
     * @return array<int, string>
     */
    private function fieldList(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        $fields = preg_split('/[\s,]+/', trim($value)) ?: [];

        return array_values(array_filter(array_map(
            static fn (string $field): string => trim($field),
            $fields,
        )));
    }

    private function username(): string
    {
        return (string) (auth()->user()?->username ?? 'unknown');
    }
}
