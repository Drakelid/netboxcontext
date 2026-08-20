<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Feature;

use App\Models\Device;
use App\Models\Port;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Http;
use LibreNMS\Interfaces\Plugins\Hooks\DeviceOverviewHook;
use LibreNMS\Interfaces\Plugins\Hooks\PortTabHook;
use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncStatus;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncType;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\InterfaceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxCircuit;
use LibreNMS\Plugins\NetBoxContext\Models\SyncRun;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

/**
 * The two panels an engineer actually looks at.
 *
 * Rendered through the plugin manager exactly as LibreNMS calls them, so the
 * authorisation check, the container injection and the Blade output are all
 * exercised together.
 */
class ContextPanelTest extends TestCase
{
    public function test_the_device_panel_shows_netbox_context_and_the_consistency_table(): void
    {
        $device = $this->matchedDevice();
        $this->successfulSync(SyncType::Devices);

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('NetBox Device Context', $html);
        $this->assertStringContainsString('Haugesund', $html);
        $this->assertStringContainsString('C9300L-24P-4G', $html);
        $this->assertStringContainsString('FCW12345678', $html);
        $this->assertStringContainsString('Serial number', $html);
        $this->assertStringContainsString('Open in NetBox', $html);
    }

    public function test_the_device_panel_says_so_when_there_is_no_match(): void
    {
        $device = $this->device(['hostname' => 'orphan.example.net']);
        $this->app->make(\LibreNMS\Plugins\NetBoxContext\Services\Matching\MatchingService::class)->matchAll();

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('not matched to NetBox', $html);
        // The diagnostics tell the engineer what was actually looked for.
        $this->assertStringContainsString('Hostname checked', $html);
        $this->assertStringContainsString('orphan.example.net', $html);
    }

    public function test_the_device_panel_reports_ambiguity_without_choosing(): void
    {
        $device = $this->device(['hostname' => 'sw01', 'ip' => null]);

        DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'state' => MappingState::Ambiguous->value,
            'match_reason' => 'More than one NetBox device matches.',
            'candidates_json' => [
                ['id' => 1001, 'label' => 'sw01.site-a.example.net'],
                ['id' => 1002, 'label' => 'sw01.site-b.example.net'],
            ],
        ]);

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('ambiguous', $html);
        $this->assertStringContainsString('sw01.site-a.example.net', $html);
        $this->assertStringContainsString('sw01.site-b.example.net', $html);
    }

    public function test_a_stale_cache_is_stated_on_the_panel(): void
    {
        $device = $this->matchedDevice();

        SyncRun::query()->create([
            'sync_type' => SyncType::Devices->value,
            'status' => SyncStatus::Success->value,
            'started_at' => now()->subMinutes(120),
            'completed_at' => now()->subMinutes(120),
            'authoritative' => true,
        ]);

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('NetBox data is stale', $html);
    }

    public function test_the_panel_still_renders_when_netbox_is_unreachable(): void
    {
        // Nothing in the render path may call NetBox; prove it by making every
        // outbound request fail.
        Http::fake(fn () => throw new \RuntimeException('NetBox is down'));

        $device = $this->matchedDevice();
        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('NetBox Device Context', $html);
        $this->assertStringContainsString('Haugesund', $html);
    }

    public function test_every_panel_section_arrives_folded(): void
    {
        $device = $this->matchedDevice();

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('<details', $html);
        // `open` on any section would defeat the point of arriving folded.
        $this->assertStringNotContainsString('<details open', $html);
        // Folded, not omitted: the content is in the document, just closed, so
        // browser find-in-page and screen readers still reach it.
        $this->assertStringContainsString('Haugesund', $html);
    }

    public function test_a_folded_section_still_announces_a_mismatch(): void
    {
        // Serials are compared exactly, so this is an unambiguous mismatch.
        $device = $this->matchedDevice(['serial' => 'NOT-THE-SAME-SERIAL']);

        $html = $this->renderDeviceOverview($device);

        // The count rides on the closed header. Folding may hide detail; it may
        // never hide the fact that the two systems disagree.
        $this->assertStringContainsString("\u{26A0} 1 mismatch", $html);
    }

    public function test_netbox_text_is_escaped_and_never_rendered_as_markup(): void
    {
        $device = $this->matchedDevice([
            'site_name' => '<script>alert(1)</script>',
            'custom_fields_json' => ['partner' => '<img src=x onerror=alert(1)>'],
        ]);

        $html = $this->renderDeviceOverview($device);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_the_device_panel_is_hidden_from_a_user_who_cannot_see_the_device(): void
    {
        $device = $this->matchedDevice();

        $this->actingAs($this->user([]));

        $views = $this->plugins->call(DeviceOverviewHook::class, ['device' => $device]);

        $this->assertSame([], $views);
    }

    public function test_the_port_tab_shows_interface_connection_and_circuit_context(): void
    {
        [$device, $port] = $this->matchedPort();

        NetBoxCircuit::query()->create([
            'netbox_circuit_id' => 3001,
            'cid' => 'HKF-38291',
            'provider' => 'HK Fiber',
            'status' => 'Active',
            'commit_rate' => 1000000,
            'fetched_at' => now(),
        ]);

        $html = $this->renderPortTab($port);

        $this->assertStringContainsString('NetBox Interface Context', $html);
        $this->assertStringContainsString('TenGigabitEthernet1/1/1', $html);
        $this->assertStringContainsString('9216', $html);
        $this->assertStringContainsString('hgs-access-042', $html);
        $this->assertStringContainsString('FO-HGS-004821', $html);
        $this->assertStringContainsString('HKF-38291', $html);
        $this->assertStringContainsString('Configuration comparison', $html);
    }

    public function test_the_port_tab_shows_a_speed_mismatch(): void
    {
        [$device, $port] = $this->matchedPort();
        $port->update(['ifSpeed' => 1000000000, 'ifHighSpeed' => 1000]);

        $html = $this->renderPortTab($port->refresh());

        $this->assertStringContainsString('Mismatch', $html);
        $this->assertStringContainsString('10 Gbps', $html);
        $this->assertStringContainsString('1 Gbps', $html);
    }

    public function test_the_port_tab_says_so_when_the_interface_is_not_documented(): void
    {
        $device = $this->matchedDevice();
        $port = $this->port($device, ['ifName' => 'Te1/1/9', 'ifDescr' => 'Te1/1/9']);

        $this->app->make(\LibreNMS\Plugins\NetBoxContext\Services\Matching\MatchingService::class)->matchAll();

        $html = $this->renderPortTab($port);

        $this->assertStringContainsString('not documented in NetBox', $html);
    }

    public function test_a_cable_that_ends_on_a_patch_panel_is_described_as_such(): void
    {
        [$device, $port] = $this->matchedPort();

        // Through the model so the array cast is applied, exactly as the
        // application writes it.
        \LibreNMS\Plugins\NetBoxContext\Models\NetBoxInterface::query()
            ->where('netbox_interface_id', 5001)
            ->firstOrFail()
            ->update([
                'connection_json' => [
                    'documented' => true,
                    'termination_type' => 'dcim.rearport',
                    'termination_type_label' => 'Rear port',
                    'endpoint_description' => 'ODF-01 / Port 18',
                    'cable' => ['id' => 4821, 'label' => 'FO-HGS-004821'],
                ],
            ]);

        $html = $this->renderPortTab($port);

        $this->assertStringContainsString('Rear port', $html);
        $this->assertStringContainsString('ODF-01 / Port 18', $html);
    }

    public function test_the_port_tab_is_hidden_from_a_user_who_cannot_see_the_port(): void
    {
        [$device, $port] = $this->matchedPort();

        $this->actingAs($this->user([]));

        $this->assertSame([], $this->plugins->call(PortTabHook::class, ['port' => $port]));
    }

    public function test_the_panels_can_be_switched_off(): void
    {
        $device = $this->matchedDevice();
        $this->app->make(SettingStore::class)->set('display.device_panel', false);

        $this->actingAs($this->user(['device.view']));

        $this->assertSame([], $this->plugins->call(DeviceOverviewHook::class, ['device' => $device]));
    }

    // ---- helpers ----

    /** @param  array<string, mixed>  $netboxAttributes */
    private function matchedDevice(array $netboxAttributes = []): Device
    {
        $device = $this->device();
        $this->netboxDevice($netboxAttributes);

        DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'netbox_device_id' => 1001,
            'state' => MappingState::Matched->value,
            'match_method' => 'exact_hostname',
            'match_confidence' => 95,
        ]);

        return $device;
    }

    /** @return array{0: Device, 1: Port} */
    private function matchedPort(): array
    {
        $device = $this->matchedDevice();
        $port = $this->port($device);

        $this->netboxInterface([
            'connection_json' => [
                'documented' => true,
                'termination_type' => 'dcim.interface',
                'termination_type_label' => 'Interface',
                'remote_device' => 'hgs-access-042',
                'remote_device_id' => 1002,
                'remote_interface' => 'Te1/1/2',
                'cable' => ['id' => 4821, 'label' => 'FO-HGS-004821'],
            ],
            'cable_json' => ['id' => 4821, 'label' => 'FO-HGS-004821'],
            'circuit_netbox_id' => 3001,
        ]);

        InterfaceMapping::query()->create([
            'port_id' => $port->port_id,
            'device_id' => $device->device_id,
            'netbox_device_id' => 1001,
            'netbox_interface_id' => 5001,
            'state' => MappingState::Matched->value,
            'match_method' => 'exact_name',
            'match_confidence' => 95,
        ]);

        return [$device, $port];
    }

    private function successfulSync(SyncType $type): void
    {
        SyncRun::query()->create([
            'sync_type' => $type->value,
            'status' => SyncStatus::Success->value,
            'started_at' => now(),
            'completed_at' => now(),
            'authoritative' => true,
        ]);
    }

    private function renderDeviceOverview(Device $device): string
    {
        $this->actingAs($this->user(['device.view']));

        $views = $this->plugins->call(DeviceOverviewHook::class, ['device' => $device]);
        $this->assertCount(1, $views);
        $this->assertInstanceOf(View::class, $views[0]);

        return $views[0]->render();
    }

    private function renderPortTab(Port $port): string
    {
        $this->actingAs($this->user(['device.view']));

        $views = $this->plugins->call(PortTabHook::class, ['port' => $port]);
        $this->assertCount(1, $views);
        $this->assertInstanceOf(View::class, $views[0]);

        return $views[0]->render();
    }
}
