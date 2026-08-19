<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Feature;

use Illuminate\Support\Facades\Http;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncStatus;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxInterface;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Services\Sync\InterfaceSyncService;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

class InterfaceSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $settings = $this->app->make(SettingStore::class);
        $settings->set('connection.url', 'https://netbox.example');
        $settings->set('connection.token', 'test-token-value');
        $settings->set('connection.retry_base_ms', 1);
        $settings->set('connection.page_size', 50);
    }

    public function test_it_caches_interfaces_with_speed_cabling_and_addresses(): void
    {
        Http::fakeSequence()
            ->push(['count' => 1, 'results' => [$this->interfacePayload()]])
            ->push(['count' => 1, 'results' => [[
                'id' => 900,
                'address' => '10.20.40.12/24',
                'status' => ['value' => 'active', 'label' => 'Active'],
                'assigned_object_id' => 5001,
                'assigned_object_type' => 'dcim.interface',
            ]]]);

        $run = $this->app->make(InterfaceSyncService::class)->sync();

        $this->assertSame(SyncStatus::Success, $run->status());

        $interface = NetBoxInterface::query()->where('netbox_interface_id', 5001)->firstOrFail();

        $this->assertSame(1001, $interface->netbox_device_id);
        $this->assertSame('tengigabitethernet1/1/1', $interface->name_normalized);
        // 10,000,000 kbit/s in NetBox is 10 Gbit/s here.
        $this->assertSame(10000000000, $interface->speed);
        $this->assertSame(9216, $interface->mtu);
        $this->assertSame('hgs-access-042', $interface->connection_json['remote_device']);
        $this->assertSame('FO-HGS-004821', $interface->cable_json['label']);
        $this->assertSame(['10.20.40.12/24'], $interface->ipAddressList());
    }

    public function test_the_address_pass_can_be_switched_off(): void
    {
        $this->app->make(SettingStore::class)->set('sync.enable_ip_addresses', false);

        Http::fake(['netbox.example/*' => Http::response(['count' => 1, 'results' => [$this->interfacePayload()]])]);

        $this->app->make(InterfaceSyncService::class)->sync();

        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/api/ipam/ip-addresses/'));
    }

    public function test_a_circuit_termination_is_recorded_for_the_interface(): void
    {
        $payload = $this->interfacePayload();
        $payload['connected_endpoints_type'] = 'circuits.circuittermination';
        $payload['connected_endpoints'] = [[
            'id' => 91,
            'display' => 'HKF-38291: Termination A',
            'circuit' => ['id' => 3001, 'cid' => 'HKF-38291'],
        ]];

        Http::fakeSequence()
            ->push(['count' => 1, 'results' => [$payload]])
            ->push(['count' => 0, 'results' => []]);

        $this->app->make(InterfaceSyncService::class)->sync();

        $this->assertSame(
            3001,
            NetBoxInterface::query()->where('netbox_interface_id', 5001)->value('circuit_netbox_id'),
        );
    }

    public function test_addresses_survive_a_later_interface_sync(): void
    {
        Http::fakeSequence()
            ->push(['count' => 1, 'results' => [$this->interfacePayload()]])
            ->push(['count' => 1, 'results' => [[
                'id' => 900,
                'address' => '10.20.40.12/24',
                'assigned_object_id' => 5001,
                'assigned_object_type' => 'dcim.interface',
            ]]]);

        $this->app->make(InterfaceSyncService::class)->sync();

        // A second run where the interface changed: the address column must
        // not be blanked by the interface pass writing over it.
        $changed = $this->interfacePayload();
        $changed['description'] = 'CHANGED';

        Http::fakeSequence()
            ->push(['count' => 1, 'results' => [$changed]])
            ->push(['count' => 1, 'results' => [[
                'id' => 900,
                'address' => '10.20.40.12/24',
                'assigned_object_id' => 5001,
                'assigned_object_type' => 'dcim.interface',
            ]]]);

        $this->app->make(InterfaceSyncService::class)->sync();

        $interface = NetBoxInterface::query()->where('netbox_interface_id', 5001)->firstOrFail();

        $this->assertSame('CHANGED', $interface->description);
        $this->assertSame(['10.20.40.12/24'], $interface->ipAddressList());
    }

    /** @return array<string, mixed> */
    private function interfacePayload(): array
    {
        return [
            'id' => 5001,
            'device' => ['id' => 1001, 'name' => 'sw01.example.net'],
            'name' => 'TenGigabitEthernet1/1/1',
            'type' => ['value' => '10gbase-x-sfpp', 'label' => 'SFP+ (10GE)'],
            'enabled' => true,
            'mtu' => 9216,
            'speed' => 10000000,
            'description' => 'HGS-ACCESS-042 UPLINK',
            'mode' => ['value' => 'tagged', 'label' => 'Tagged'],
            'tagged_vlans' => [['id' => 11, 'vid' => 100, 'name' => 'CUSTOMER']],
            'cable' => ['id' => 4821, 'label' => 'FO-HGS-004821'],
            'connected_endpoints_type' => 'dcim.interface',
            'connected_endpoints' => [['id' => 6002, 'name' => 'Te1/1/2', 'device' => ['id' => 1002, 'name' => 'hgs-access-042']]],
            'tags' => [],
            'custom_fields' => [],
            'last_updated' => '2026-08-18T07:51:23Z',
        ];
    }
}
