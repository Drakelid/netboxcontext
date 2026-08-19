<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Unit;

use LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers\CircuitNormalizer;
use LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers\ConnectionNormalizer;
use LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers\DeviceNormalizer;
use LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers\InterfaceNormalizer;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\InterfaceNameNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * The adapter layer between NetBox JSON and the plugin's own DTOs.
 *
 * These are the tests that make a NetBox upgrade survivable: every case here
 * is a shape NetBox has actually returned across supported versions.
 */
class NormalizerTest extends TestCase
{
    public function test_it_normalises_a_complete_device(): void
    {
        $dto = (new DeviceNormalizer('https://netbox.example'))->normalize($this->devicePayload());

        $this->assertNotNull($dto);
        $this->assertSame(1001, $dto->netboxDeviceId);
        $this->assertSame('sw01.example.net', $dto->name);
        $this->assertSame('sw01.example.net', $dto->nameNormalized);
        $this->assertSame('sw01', $dto->shortNameNormalized);
        $this->assertSame('Active', $dto->status);
        $this->assertSame('Aggregation Switch', $dto->roleName);
        $this->assertSame('Haugesund', $dto->siteName);
        $this->assertSame('Cisco', $dto->manufacturer);
        $this->assertSame('C9300L-24P-4G', $dto->deviceType);
        $this->assertSame('10.20.40.12', $dto->primaryIp4);
        $this->assertSame('10.20.40.12/24', $dto->primaryIp4Cidr);
        $this->assertSame('U32', $dto->rackPosition);
        $this->assertSame(['access', 'critical'], $dto->tags);
        $this->assertSame('Eviny', $dto->customFields['partner']);
        $this->assertSame('https://netbox.example/dcim/devices/1001/', $dto->netboxUrl);
    }

    public function test_it_accepts_the_older_device_role_field(): void
    {
        $payload = $this->devicePayload();
        $payload['device_role'] = $payload['role'];
        unset($payload['role']);

        $dto = (new DeviceNormalizer)->normalize($payload);

        $this->assertSame('Aggregation Switch', $dto?->roleName);
    }

    public function test_missing_and_null_nested_objects_do_not_break_normalisation(): void
    {
        $dto = (new DeviceNormalizer)->normalize([
            'id' => 7,
            'name' => 'bare-device',
            'site' => null,
            'tenant' => null,
            'device_type' => null,
            'primary_ip4' => null,
            'custom_fields' => null,
            'tags' => null,
        ]);

        $this->assertNotNull($dto);
        $this->assertSame(7, $dto->netboxDeviceId);
        $this->assertNull($dto->siteName);
        $this->assertNull($dto->primaryIp4);
        $this->assertSame([], $dto->tags);
        $this->assertSame([], $dto->customFields);
    }

    public function test_a_payload_without_an_id_is_skipped(): void
    {
        $this->assertNull((new DeviceNormalizer)->normalize(['name' => 'no id']));
    }

    public function test_it_normalises_an_interface_and_converts_the_speed(): void
    {
        $dto = $this->interfaceNormalizer()->normalize($this->interfacePayload());

        $this->assertNotNull($dto);
        $this->assertSame(5001, $dto->netboxInterfaceId);
        $this->assertSame(1001, $dto->netboxDeviceId);
        $this->assertSame('tengigabitethernet1/1/1', $dto->nameNormalized);
        // NetBox speed is kbit/s; the cache stores bit/s.
        $this->assertSame(10000000000, $dto->speed);
        $this->assertSame(9216, $dto->mtu);
        $this->assertSame('Tagged', $dto->mode);
        $this->assertCount(2, $dto->taggedVlans);
        $this->assertSame('VRF-CUST', $dto->vrf['name']);
    }

    public function test_an_interface_without_a_parent_device_is_skipped(): void
    {
        $payload = $this->interfacePayload();
        $payload['device'] = null;

        $this->assertNull($this->interfaceNormalizer()->normalize($payload));
    }

    public function test_it_resolves_an_interface_to_interface_connection(): void
    {
        $connection = (new ConnectionNormalizer)->normalize($this->interfacePayload());

        $this->assertNotNull($connection);
        $this->assertTrue($connection['documented']);
        $this->assertSame('dcim.interface', $connection['termination_type']);
        $this->assertSame('hgs-access-042', $connection['remote_device']);
        $this->assertSame('Te1/1/2', $connection['remote_interface']);
        $this->assertSame('FO-HGS-004821', $connection['cable']['label']);
    }

    public function test_a_cable_ending_on_a_rear_port_is_described_honestly(): void
    {
        $payload = $this->interfacePayload();
        $payload['connected_endpoints'] = [];
        $payload['connected_endpoints_type'] = null;
        $payload['link_peers_type'] = 'dcim.rearport';
        $payload['link_peers'] = [[
            'id' => 88,
            'name' => 'Port 18',
            'device' => ['id' => 44, 'name' => 'ODF-01'],
        ]];

        $connection = (new ConnectionNormalizer)->normalize($payload);

        $this->assertSame('dcim.rearport', $connection['termination_type']);
        $this->assertSame('Rear port', $connection['termination_type_label']);
        $this->assertSame('ODF-01 / Port 18', $connection['endpoint_description']);
        // It is not presented as a device interface.
        $this->assertArrayNotHasKey('remote_interface', $connection);
    }

    public function test_a_circuit_termination_endpoint_carries_the_circuit_id(): void
    {
        $payload = $this->interfacePayload();
        $payload['connected_endpoints_type'] = 'circuits.circuittermination';
        $payload['connected_endpoints'] = [[
            'id' => 91,
            'display' => 'HKF-38291: Termination A',
            'term_side' => 'A',
            'circuit' => ['id' => 3001, 'cid' => 'HKF-38291'],
        ]];

        $dto = $this->interfaceNormalizer()->normalize($payload);

        $this->assertSame(3001, $dto?->circuitNetboxId);
        $this->assertSame('circuits.circuittermination', $dto?->connection['termination_type']);
    }

    public function test_an_interface_with_no_cable_has_no_connection(): void
    {
        $payload = $this->interfacePayload();
        $payload['cable'] = null;
        $payload['connected_endpoints'] = [];
        $payload['connected_endpoints_type'] = null;
        $payload['link_peers'] = [];
        $payload['link_peers_type'] = null;

        $this->assertNull((new ConnectionNormalizer)->normalize($payload));
    }

    public function test_it_normalises_a_circuit(): void
    {
        $dto = (new CircuitNormalizer('https://netbox.example'))->normalize([
            'id' => 3001,
            'cid' => 'HKF-38291',
            'provider' => ['id' => 5, 'name' => 'HK Fiber'],
            'type' => ['id' => 2, 'name' => 'Dark fibre'],
            'status' => ['value' => 'active', 'label' => 'Active'],
            'tenant' => ['name' => 'HK Fiber'],
            'commit_rate' => 1000000,
            'description' => 'Primary uplink',
            'termination_a' => ['site' => ['name' => 'Haugesund']],
            'last_updated' => '2026-08-01T09:15:00Z',
        ]);

        $this->assertNotNull($dto);
        $this->assertSame('HKF-38291', $dto->cid);
        $this->assertSame('HK Fiber', $dto->provider);
        $this->assertSame('Active', $dto->status);
        $this->assertSame(1000000, $dto->commitRate);
        $this->assertSame('Haugesund', $dto->terminations[0]['site']);
        $this->assertSame('https://netbox.example/circuits/circuits/3001/', $dto->netboxUrl);
    }

    public function test_the_source_hash_changes_only_when_the_content_does(): void
    {
        $first = (new DeviceNormalizer)->normalize($this->devicePayload());
        $second = (new DeviceNormalizer)->normalize($this->devicePayload());

        $this->assertSame($first?->sourceHash(), $second?->sourceHash());

        $changed = $this->devicePayload();
        $changed['serial'] = 'DIFFERENT';

        $this->assertNotSame($first?->sourceHash(), (new DeviceNormalizer)->normalize($changed)?->sourceHash());
    }

    private function interfaceNormalizer(): InterfaceNormalizer
    {
        return new InterfaceNormalizer(new InterfaceNameNormalizer, new ConnectionNormalizer, 'https://netbox.example');
    }

    /** @return array<string, mixed> */
    private function devicePayload(): array
    {
        return [
            'id' => 1001,
            'url' => 'https://netbox.example/api/dcim/devices/1001/',
            'display' => 'sw01.example.net',
            'name' => 'sw01.example.net',
            'device_type' => [
                'id' => 12,
                'model' => 'C9300L-24P-4G',
                'manufacturer' => ['id' => 3, 'name' => 'Cisco'],
            ],
            'role' => ['id' => 4, 'name' => 'Aggregation Switch'],
            'tenant' => ['id' => 8, 'name' => 'HK Fiber'],
            'platform' => ['id' => 2, 'name' => 'IOS-XE'],
            'serial' => 'FCW12345678',
            'asset_tag' => 'HK-00421',
            'site' => ['id' => 1, 'name' => 'Haugesund'],
            'location' => ['id' => 6, 'name' => 'HGS Sentrum'],
            'rack' => ['id' => 9, 'name' => 'HGS-R01'],
            'position' => 32.0,
            'status' => ['value' => 'active', 'label' => 'Active'],
            'primary_ip4' => ['id' => 71, 'address' => '10.20.40.12/24'],
            'primary_ip6' => null,
            'oob_ip' => ['id' => 72, 'address' => '10.250.40.12/24'],
            'tags' => [
                ['id' => 1, 'name' => 'access', 'slug' => 'access'],
                ['id' => 2, 'name' => 'critical', 'slug' => 'critical'],
            ],
            'custom_fields' => ['partner' => 'Eviny', 'service_id' => 'EV-102923', 'unused' => null],
            'last_updated' => '2026-08-18T07:51:23Z',
        ];
    }

    /** @return array<string, mixed> */
    private function interfacePayload(): array
    {
        return [
            'id' => 5001,
            'device' => ['id' => 1001, 'name' => 'sw01.example.net'],
            'name' => 'TenGigabitEthernet1/1/1',
            'label' => '',
            'type' => ['value' => '10gbase-x-sfpp', 'label' => 'SFP+ (10GE)'],
            'enabled' => true,
            'mtu' => 9216,
            'speed' => 10000000,
            'description' => 'HGS-ACCESS-042 UPLINK',
            'mode' => ['value' => 'tagged', 'label' => 'Tagged'],
            'untagged_vlan' => null,
            'tagged_vlans' => [
                ['id' => 11, 'vid' => 100, 'name' => 'CUSTOMER'],
                ['id' => 12, 'vid' => 210, 'name' => 'MGMT'],
            ],
            'vrf' => ['id' => 4, 'name' => 'VRF-CUST'],
            'cable' => ['id' => 4821, 'label' => 'FO-HGS-004821', 'status' => ['value' => 'connected', 'label' => 'Connected']],
            'link_peers_type' => 'dcim.interface',
            'link_peers' => [['id' => 6002, 'name' => 'Te1/1/2', 'device' => ['id' => 1002, 'name' => 'hgs-access-042']]],
            'connected_endpoints_type' => 'dcim.interface',
            'connected_endpoints' => [['id' => 6002, 'name' => 'Te1/1/2', 'device' => ['id' => 1002, 'name' => 'hgs-access-042']]],
            'connected_endpoints_reachable' => true,
            'tags' => [],
            'custom_fields' => ['service_id' => 'EV-102923'],
            'last_updated' => '2026-08-18T07:51:23Z',
        ];
    }
}
