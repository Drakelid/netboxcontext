<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Feature;

use App\Models\Device;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use LibreNMS\Interfaces\Plugins\Hooks\DeviceOverviewHook;
use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Services\Context\ConnectionListService;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

/**
 * The device panel's connection list.
 *
 * The adjacency already exists in the interface cache, so these tests are
 * about reading it honestly: cabled ports only, in an order an engineer
 * recognises, with far ends described as what they actually are.
 */
class ConnectionListTest extends TestCase
{
    public function test_the_panel_lists_documented_connections(): void
    {
        $device = $this->matchedDevice();
        $this->remoteNetBoxDevice();
        $this->cabledInterface();

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('Connections', $html);
        $this->assertStringContainsString('TenGigabitEthernet1/1/1', $html);
        $this->assertStringContainsString('hgs-access-042', $html);
        $this->assertStringContainsString('Te1/1/2', $html);
        $this->assertStringContainsString('FO-HGS-004821', $html);
        // The far end's site comes from the cached remote device, not the
        // interface payload, which does not carry it.
        $this->assertStringContainsString('Haugesund Sentrum', $html);
    }

    public function test_interfaces_without_a_cable_are_not_listed(): void
    {
        $device = $this->matchedDevice();
        $this->cabledInterface();

        $this->netboxInterface([
            'netbox_interface_id' => 5098,
            'name' => 'GigabitEthernet0/0/8',
            'connection_json' => null,
        ]);

        // The case the sync actually produces. NetBoxInterfaceDto::toRow()
        // json_encodes a null connection, so an uncabled interface reaches the
        // table as the JSON literal `null`, not as SQL NULL — which is why the
        // service filters in PHP rather than with whereNotNull.
        DB::table('netbox_context_interfaces')->insert([
            'netbox_interface_id' => 5099,
            'netbox_device_id' => 1001,
            'name' => 'GigabitEthernet0/0/9',
            'connection_json' => 'null',
        ]);

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('TenGigabitEthernet1/1/1', $html);
        $this->assertStringNotContainsString('GigabitEthernet0/0/8', $html);
        $this->assertStringNotContainsString('GigabitEthernet0/0/9', $html);
    }

    public function test_connections_are_listed_in_natural_interface_order(): void
    {
        $device = $this->matchedDevice();

        // Distinct far-end names: the default fixture's remote interface is
        // itself called Te1/1/2, and strpos would find that instead.
        $this->cabledInterface([
            'netbox_interface_id' => 5010,
            'name' => 'Te1/1/10',
            'connection_json' => $this->connectionTo('far-end-ten', 2010),
        ]);
        $this->cabledInterface([
            'netbox_interface_id' => 5002,
            'name' => 'Te1/1/2',
            'connection_json' => $this->connectionTo('far-end-two', 2002),
        ]);

        $html = $this->renderDeviceOverview($device);

        // Te1/1/2 before Te1/1/10; a plain string sort would invert these.
        $this->assertLessThan(
            strpos($html, 'far-end-ten'),
            strpos($html, 'far-end-two'),
            'Interfaces should be listed in natural order.',
        );
    }

    public function test_a_far_end_this_librenms_monitors_links_to_its_device_page(): void
    {
        $device = $this->matchedDevice();
        $this->remoteNetBoxDevice();
        $this->cabledInterface();

        $remote = $this->device(['hostname' => 'hgs-access-042', 'ip' => '10.20.40.42']);
        DeviceMapping::query()->create([
            'device_id' => $remote->device_id,
            'netbox_device_id' => 1002,
            'state' => MappingState::Matched->value,
        ]);

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('device/'.$remote->device_id, $html);
    }

    public function test_an_ambiguous_far_end_is_not_linked_into_librenms(): void
    {
        $device = $this->matchedDevice();
        $this->remoteNetBoxDevice();
        $this->cabledInterface();

        $remote = $this->device(['hostname' => 'maybe-hgs-access-042', 'ip' => '10.20.40.43']);
        DeviceMapping::query()->create([
            'device_id' => $remote->device_id,
            'netbox_device_id' => 1002,
            'state' => MappingState::Ambiguous->value,
        ]);

        $html = $this->renderDeviceOverview($device);

        // An unresolved match must not become a confident link to a candidate.
        $this->assertStringNotContainsString('device/'.$remote->device_id, $html);
        $this->assertStringContainsString('hgs-access-042', $html);
    }

    public function test_a_non_interface_termination_is_described_not_flattened(): void
    {
        $device = $this->matchedDevice();
        $this->cabledInterface([
            'netbox_interface_id' => 5003,
            'name' => 'Te1/1/3',
            'connection_json' => [
                'documented' => true,
                'termination_type' => 'dcim.rearport',
                'termination_type_label' => 'Rear port',
                'traced' => true,
                'endpoint_description' => 'ODF-01 / Port 18',
                'cable' => ['id' => 4822, 'label' => 'FO-HGS-004822'],
            ],
        ]);

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('Rear port', $html);
        $this->assertStringContainsString('ODF-01 / Port 18', $html);
    }

    public function test_an_untraced_cable_peer_is_labelled_as_one(): void
    {
        $device = $this->matchedDevice();
        $this->cabledInterface([
            'connection_json' => [
                'documented' => true,
                'termination_type' => 'dcim.frontport',
                'termination_type_label' => 'Front port',
                'traced' => false,
                'endpoint_description' => 'PP-01 / 12',
                'cable' => ['id' => 4823, 'label' => 'FO-HGS-004823'],
            ],
        ]);

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('path not traced', $html);
    }

    public function test_the_list_is_capped_and_says_how_many_were_hidden(): void
    {
        $device = $this->matchedDevice();
        $this->app->make(SettingStore::class)->set('display.max_connections', 2);

        foreach ([1, 2, 3] as $index) {
            $this->cabledInterface([
                'netbox_interface_id' => 5100 + $index,
                'name' => 'Te1/1/'.$index,
            ]);
        }

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('Showing 2 of 3', $html);
    }

    public function test_the_section_disappears_when_connections_are_switched_off(): void
    {
        $device = $this->matchedDevice();
        $this->app->make(SettingStore::class)->set('display.connections', false);
        $this->cabledInterface();

        $html = $this->renderDeviceOverview($device);

        $this->assertStringNotContainsString('FO-HGS-004821', $html);
    }

    public function test_an_unmatched_device_has_no_connection_list(): void
    {
        $device = $this->device(['hostname' => 'orphan.example.net']);
        $this->cabledInterface();

        $html = $this->renderDeviceOverview($device);

        $this->assertStringNotContainsString('FO-HGS-004821', $html);
    }

    /**
     * The device overview is the page that must stay fast, so the far-end
     * lookups are batched. Twenty connections must cost the same number of
     * queries as one.
     */
    public function test_the_far_end_lookups_do_not_grow_with_the_number_of_connections(): void
    {
        $this->matchedDevice();

        for ($index = 1; $index <= 20; $index++) {
            $this->remoteNetBoxDevice([
                'netbox_device_id' => 2000 + $index,
                'name' => 'remote-'.$index,
            ]);
            $this->cabledInterface([
                'netbox_interface_id' => 5200 + $index,
                'name' => 'Te1/2/'.$index,
                'connection_json' => [
                    'documented' => true,
                    'termination_type' => 'dcim.interface',
                    'termination_type_label' => 'Interface',
                    'traced' => true,
                    'remote_device' => 'remote-'.$index,
                    'remote_device_id' => 2000 + $index,
                    'remote_interface' => 'Te1/1/1',
                    'cable' => ['id' => 5000 + $index, 'label' => 'CBL-'.$index],
                ],
            ]);
        }

        $service = $this->app->make(ConnectionListService::class);

        // SettingStore loads the settings table once, lazily. Warm it here so
        // that one-off read is not counted as if it were part of the list.
        $this->app->make(SettingStore::class)->bool('display.connections', true);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $list = $service->forNetBoxDevice(1001);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(20, $list->connections);
        $this->assertSame(20, $list->toDevices());
        // Interfaces, remote devices, remote mappings. Nothing per row.
        $this->assertCount(3, $queries);
    }

    // ---- helpers ----

    private function matchedDevice(): Device
    {
        $device = $this->device();
        $this->netboxDevice();

        DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'netbox_device_id' => 1001,
            'state' => MappingState::Matched->value,
        ]);

        return $device;
    }

    /** @param  array<string, mixed>  $attributes */
    private function remoteNetBoxDevice(array $attributes = []): void
    {
        $this->netboxDevice($attributes + [
            'netbox_device_id' => 1002,
            'name' => 'hgs-access-042',
            'name_normalized' => 'hgs-access-042',
            'short_name_normalized' => 'hgs-access-042',
            'site_name' => 'Haugesund Sentrum',
            'netbox_url' => 'https://netbox.example.net/dcim/devices/1002/',
            'primary_ip4' => null,
            'primary_ip4_cidr' => null,
            'serial' => null,
        ]);
    }

    /** @return array<string, mixed> */
    private function connectionTo(string $device, int $netboxDeviceId): array
    {
        return [
            'documented' => true,
            'termination_type' => 'dcim.interface',
            'termination_type_label' => 'Interface',
            'traced' => true,
            'remote_device' => $device,
            'remote_device_id' => $netboxDeviceId,
            'remote_interface' => 'Gi0/0/1',
            'cable' => ['id' => $netboxDeviceId, 'label' => 'CBL-'.$netboxDeviceId],
        ];
    }

    /** @param  array<string, mixed>  $attributes */
    private function cabledInterface(array $attributes = []): void
    {
        $this->netboxInterface($attributes + [
            'connection_json' => [
                'documented' => true,
                'termination_type' => 'dcim.interface',
                'termination_type_label' => 'Interface',
                'traced' => true,
                'remote_device' => 'hgs-access-042',
                'remote_device_id' => 1002,
                'remote_interface' => 'Te1/1/2',
                'cable' => ['id' => 4821, 'label' => 'FO-HGS-004821', 'status' => 'Connected'],
            ],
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
}
