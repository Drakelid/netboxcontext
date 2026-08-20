<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Feature;

use App\Models\Device;
use App\Models\Port;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use LibreNMS\Interfaces\Plugins\Hooks\DeviceOverviewHook;
use LibreNMS\Plugins\NetBoxContext\DTO\TopologyDriftReport;
use LibreNMS\Plugins\NetBoxContext\Enums\DriftState;
use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\InterfaceMapping;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Services\Topology\TopologyDriftService;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

/**
 * NetBox's documented cabling against LibreNMS's discovered neighbours.
 *
 * The interesting cases are the ones where the comparison must *not* claim
 * drift: a neighbour LibreNMS cannot see, a far end neither side can identify,
 * a cable to a patch panel. Those are what keep the page worth reading.
 */
class TopologyDriftTest extends TestCase
{
    public function test_agreeing_link_is_a_match(): void
    {
        [$device] = $this->cabledAndDiscovered(
            netboxRemoteInterface: 'Te1/1/2',
            discoveredRemotePort: 'Te1/1/2',
        );

        $report = $this->report($device);

        $this->assertCount(1, $report->findings);
        $this->assertSame(DriftState::Match, $report->findings[0]->state);
        $this->assertFalse($report->hasDrift());
        $this->assertSame('1 of 1 comparable links agree with NetBox', $report->summary());
    }

    public function test_interface_abbreviations_do_not_count_as_drift(): void
    {
        [$device] = $this->cabledAndDiscovered(
            netboxRemoteInterface: 'TenGigabitEthernet1/1/2',
            discoveredRemotePort: 'Te1/1/2',
        );

        $this->assertSame(DriftState::Match, $this->report($device)->findings[0]->state);
    }

    public function test_a_different_far_end_device_is_a_wrong_neighbour(): void
    {
        [$device] = $this->cabledAndDiscovered(
            netboxRemoteInterface: 'Te1/1/2',
            discoveredRemotePort: 'Te1/1/2',
            discoveredRemoteHostname: 'somewhere-else-01',
        );

        $finding = $this->report($device)->findings[0];

        $this->assertSame(DriftState::WrongNeighbour, $finding->state);
        $this->assertStringContainsString('hgs-access-042', (string) $finding->reason);
        $this->assertStringContainsString('somewhere-else-01', (string) $finding->reason);
    }

    public function test_the_right_device_on_the_wrong_port_is_a_wrong_neighbour(): void
    {
        [$device] = $this->cabledAndDiscovered(
            netboxRemoteInterface: 'Te1/1/2',
            discoveredRemotePort: 'Te1/1/9',
        );

        $finding = $this->report($device)->findings[0];

        $this->assertSame(DriftState::WrongNeighbour, $finding->state);
        $this->assertStringContainsString('far-end device agrees', (string) $finding->reason);
    }

    public function test_a_documented_cable_with_no_discovered_neighbour_is_only_a_notice(): void
    {
        [$device] = $this->cabledAndDiscovered(
            netboxRemoteInterface: 'Te1/1/2',
            discovered: false,
        );

        $finding = $this->report($device)->findings[0];

        $this->assertSame(DriftState::NotDiscovered, $finding->state);
        // LLDP silence is not proof of a wrong cable, so this must not shout.
        $this->assertSame('notice', $finding->severity()->value);
    }

    public function test_a_discovered_neighbour_with_no_documented_cable_is_reported(): void
    {
        $device = $this->matchedDevice();
        $port = $this->mappedPort($device);

        // Mapped interface, but NetBox has no cable on it.
        $this->netboxInterface(['connection_json' => null]);
        $this->link($device, $port, remoteHostname: 'undocumented-neighbour-01');

        $finding = $this->report($device)->findings[0];

        $this->assertSame(DriftState::NotDocumented, $finding->state);
        $this->assertSame('warning', $finding->severity()->value);
        $this->assertSame('undocumented-neighbour-01', $finding->discoveredRemoteDevice);
    }

    public function test_a_neighbour_libre_nms_cannot_name_is_not_comparable(): void
    {
        $device = $this->matchedDevice();
        $port = $this->mappedPort($device);
        $this->remoteNetBoxDevice();
        $this->cabledNetBoxInterface('Te1/1/2');

        // LLDP reported a neighbour with no system name and no device LibreNMS
        // polls, so there is no far end to hold against NetBox's answer.
        $this->link($device, $port, remoteHostname: null, remotePort: 'Te1/1/2');

        $finding = $this->report($device)->findings[0];

        $this->assertSame(DriftState::NotComparable, $finding->state);
        // Not knowing is not drift.
        $this->assertFalse($finding->isDrift());
    }

    public function test_a_netbox_cable_with_no_named_far_end_is_not_treated_as_documented(): void
    {
        $device = $this->matchedDevice();
        $port = $this->mappedPort($device);

        $this->netboxInterface(['connection_json' => [
            'documented' => true,
            'termination_type' => 'dcim.interface',
            'remote_device' => '',
            'remote_device_id' => 9999,
            'remote_interface' => 'Te1/1/2',
        ]]);
        $this->link($device, $port, remoteHostname: 'real-neighbour-01', remotePort: 'Te1/1/2');

        // An unnamed far end is not a comparable cable, so the only thing to
        // report is the neighbour LibreNMS can actually see.
        $report = $this->report($device);

        $this->assertCount(1, $report->findings);
        $this->assertSame(DriftState::NotDocumented, $report->findings[0]->state);
    }

    public function test_an_unmonitored_far_end_is_matched_by_hostname(): void
    {
        $device = $this->matchedDevice();
        $port = $this->mappedPort($device);
        $this->remoteNetBoxDevice();
        $this->cabledNetBoxInterface('Te1/1/2');

        // remote_device_id 0: LibreNMS saw the neighbour but does not poll it.
        $this->link($device, $port, remoteHostname: 'hgs-access-042', remotePort: 'Te1/1/2');

        $this->assertSame(DriftState::Match, $this->report($device)->findings[0]->state);
    }

    public function test_a_cable_to_a_patch_panel_is_not_compared(): void
    {
        $device = $this->matchedDevice();
        $this->mappedPort($device);

        $this->netboxInterface(['connection_json' => [
            'documented' => true,
            'termination_type' => 'dcim.rearport',
            'termination_type_label' => 'Rear port',
            'endpoint_description' => 'ODF-01 / Port 18',
        ]]);

        // No LLDP neighbour could ever confirm a rear port, so there is
        // nothing to report either way.
        $this->assertSame([], $this->report($device)->findings);
    }

    public function test_inactive_links_are_history_and_do_not_contradict_netbox(): void
    {
        $device = $this->matchedDevice();
        $port = $this->mappedPort($device);
        $this->remoteNetBoxDevice();
        $this->cabledNetBoxInterface('Te1/1/2');

        $this->link($device, $port, remoteHostname: 'hgs-access-042', remotePort: 'Te1/1/2', active: false);

        // The stale row is ignored, so this reads as "not discovered", not as
        // a match against a neighbour LibreNMS no longer sees.
        $this->assertSame(DriftState::NotDiscovered, $this->report($device)->findings[0]->state);
    }

    public function test_cabled_interfaces_with_no_mapped_port_are_counted_not_judged(): void
    {
        $device = $this->matchedDevice();
        $this->remoteNetBoxDevice();
        // A cabled NetBox interface with no InterfaceMapping to a LibreNMS port.
        $this->cabledNetBoxInterface('Te1/1/2');

        $report = $this->report($device);

        $this->assertSame([], $report->findings);
        $this->assertSame(1, $report->uncomparedInterfaces);
    }

    public function test_the_comparison_reports_itself_unavailable_when_switched_off(): void
    {
        $device = $this->matchedDevice();
        $this->app->make(SettingStore::class)->set('display.topology_drift', false);

        $report = $this->report($device);

        $this->assertFalse($report->available);
        $this->assertStringContainsString('switched off', (string) $report->unavailableReason);
    }

    public function test_an_unmatched_device_cannot_drift(): void
    {
        $device = $this->device(['hostname' => 'orphan.example.net']);

        $report = $this->report($device);

        $this->assertFalse($report->available);
        $this->assertStringContainsString('not matched to NetBox', (string) $report->unavailableReason);
    }

    public function test_the_device_panel_shows_the_finding_with_both_answers(): void
    {
        [$device] = $this->cabledAndDiscovered(
            netboxRemoteInterface: 'Te1/1/2',
            discoveredRemotePort: 'Te1/1/9',
        );

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('Wrong neighbour', $html);
        $this->assertStringContainsString('Te1/1/9', $html);
        // Symbol and word, never colour alone.
        $this->assertStringContainsString("\u{26A0} Wrong neighbour", $html);
    }

    public function test_the_panel_states_the_caveat_for_undiscovered_cables(): void
    {
        [$device] = $this->cabledAndDiscovered(
            netboxRemoteInterface: 'Te1/1/2',
            discovered: false,
        );

        $html = $this->renderDeviceOverview($device);

        $this->assertStringContainsString('Not discovered', $html);
        $this->assertStringContainsString('LLDP or CDP', $html);
    }

    public function test_the_topology_page_lists_findings(): void
    {
        [$device] = $this->cabledAndDiscovered(
            netboxRemoteInterface: 'Te1/1/2',
            discoveredRemotePort: 'Te1/1/9',
        );

        $this->actingAs($this->user(['netbox-context.view']));

        $this->get('/plugin/netbox-context/topology')
            ->assertOk()
            ->assertSee($device->hostname)
            // The state filter's <select> also contains the words "Wrong
            // neighbour", so assert on something only a finding row carries.
            ->assertSee('Te1/1/9')
            ->assertSee('LibreNMS discovered Te1/1/9.');
    }

    public function test_the_topology_page_filters_by_state(): void
    {
        [$device] = $this->cabledAndDiscovered(
            netboxRemoteInterface: 'Te1/1/2',
            discoveredRemotePort: 'Te1/1/2',
        );

        $this->actingAs($this->user(['netbox-context.view']));

        // Matches are not findings, so the unfiltered page omits this device.
        $this->get('/plugin/netbox-context/topology')
            ->assertOk()
            ->assertDontSee($device->hostname);

        $this->get('/plugin/netbox-context/topology?state=match')
            ->assertOk()
            ->assertSee($device->hostname);
    }

    public function test_the_comparison_does_not_grow_with_the_number_of_devices(): void
    {
        $deviceIds = [];
        for ($index = 1; $index <= 10; $index++) {
            [$device] = $this->cabledAndDiscovered(
                netboxRemoteInterface: 'Te1/1/2',
                discoveredRemotePort: 'Te1/1/9',
                seed: $index,
            );
            $deviceIds[] = (int) $device->device_id;
        }

        $service = $this->app->make(TopologyDriftService::class);
        // SettingStore reads its table once, lazily; keep that out of the count.
        $this->app->make(SettingStore::class)->bool('display.topology_drift', true);

        $one = $this->countQueries(fn () => $service->forDeviceIds([$deviceIds[0]]));
        $ten = $this->countQueries(fn () => $service->forDeviceIds($deviceIds));

        $reports = $service->forDeviceIds($deviceIds);
        $this->assertCount(10, $reports);
        foreach ($reports as $report) {
            $this->assertSame(DriftState::WrongNeighbour, $report->findings[0]->state);
        }

        // The exact number does not matter; that it is the same for ten
        // devices as for one is the whole point.
        $this->assertSame($one, $ten, 'The comparison must batch, not run per device.');
    }

    // ---- helpers ----

    private function countQueries(callable $work): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    private function report(Device $device): TopologyDriftReport
    {
        return $this->app->make(TopologyDriftService::class)->forDevice($device);
    }

    /**
     * A matched device with one mapped, cabled port, and optionally a
     * discovered neighbour on it.
     *
     * @return array{0: Device, 1: Port}
     */
    private function cabledAndDiscovered(
        string $netboxRemoteInterface,
        ?string $discoveredRemotePort = null,
        ?string $discoveredRemoteHostname = 'hgs-access-042',
        bool $discovered = true,
        int $seed = 0,
    ): array {
        $device = $this->matchedDevice($seed);
        $port = $this->mappedPort($device, $seed);
        $this->remoteNetBoxDevice($seed);
        $this->cabledNetBoxInterface($netboxRemoteInterface, $seed);

        if ($discovered) {
            $this->link(
                $device,
                $port,
                remoteHostname: $discoveredRemoteHostname,
                remotePort: $discoveredRemotePort,
            );
        }

        return [$device, $port];
    }

    private function matchedDevice(int $seed = 0): Device
    {
        $device = $this->device([
            'hostname' => 'sw'.(100 + $seed).'.example.net',
            // The topology page labels devices by sysName when it has one, so
            // keep the two the same and assertions can use either.
            'sysName' => 'sw'.(100 + $seed).'.example.net',
            'ip' => '10.20.40.'.(10 + $seed),
        ]);

        $this->netboxDevice([
            'netbox_device_id' => 1000 + ($seed * 10) + 1,
            'name' => 'sw'.(100 + $seed).'.example.net',
            'name_normalized' => 'sw'.(100 + $seed).'.example.net',
            'short_name_normalized' => 'sw'.(100 + $seed),
            'primary_ip4' => '10.20.40.'.(10 + $seed),
            'primary_ip4_cidr' => '10.20.40.'.(10 + $seed).'/24',
            'serial' => 'SER'.$seed,
        ]);

        DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'netbox_device_id' => 1000 + ($seed * 10) + 1,
            'state' => MappingState::Matched->value,
        ]);

        return $device;
    }

    private function mappedPort(Device $device, int $seed = 0): Port
    {
        $port = $this->port($device);

        InterfaceMapping::query()->create([
            'port_id' => $port->port_id,
            'device_id' => $device->device_id,
            'netbox_device_id' => 1000 + ($seed * 10) + 1,
            'netbox_interface_id' => 5000 + ($seed * 10) + 1,
            'state' => MappingState::Matched->value,
        ]);

        return $port;
    }

    private function remoteNetBoxDevice(int $seed = 0): void
    {
        $this->netboxDevice([
            'netbox_device_id' => 1000 + ($seed * 10) + 2,
            'name' => 'hgs-access-042',
            'name_normalized' => 'hgs-access-042',
            'short_name_normalized' => 'hgs-access-042',
            'primary_ip4' => null,
            'primary_ip4_cidr' => null,
            'serial' => null,
        ]);
    }

    private function cabledNetBoxInterface(string $remoteInterface, int $seed = 0): void
    {
        $this->netboxInterface([
            'netbox_interface_id' => 5000 + ($seed * 10) + 1,
            'netbox_device_id' => 1000 + ($seed * 10) + 1,
            'connection_json' => [
                'documented' => true,
                'termination_type' => 'dcim.interface',
                'termination_type_label' => 'Interface',
                'traced' => true,
                'remote_device' => 'hgs-access-042',
                'remote_device_id' => 1000 + ($seed * 10) + 2,
                'remote_interface' => $remoteInterface,
                'cable' => ['id' => 4821, 'label' => 'FO-HGS-004821'],
            ],
        ]);
    }

    private function link(
        Device $device,
        Port $port,
        ?string $remoteHostname = 'hgs-access-042',
        ?string $remotePort = 'Te1/1/2',
        ?int $remoteDeviceId = 0,
        bool $active = true,
    ): void {
        DB::table('links')->insert([
            'active' => $active ? 1 : 0,
            'local_port_id' => $port->port_id,
            'local_device_id' => $device->device_id,
            'protocol' => 'lldp',
            'remote_hostname' => $remoteHostname,
            'remote_device_id' => $remoteDeviceId,
            'remote_port' => $remotePort,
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
