<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Feature;

use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\InterfaceMapping;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\MatchingService;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

class MatchingServiceTest extends TestCase
{
    public function test_it_matches_devices_and_their_interfaces_in_one_pass(): void
    {
        $device = $this->device(['hostname' => 'sw01.example.net']);
        $this->port($device, ['ifName' => 'Te1/1/1']);
        $this->port($device, ['ifName' => 'Te1/1/2']);
        $this->port($device, ['ifName' => 'Te1/1/9']); // not in NetBox

        $this->netboxDevice(['netbox_device_id' => 1001]);
        $this->netboxInterface(['netbox_interface_id' => 5001, 'name' => 'Te1/1/1', 'name_normalized' => 'te1/1/1', 'name_canonical' => 'tengigabitethernet1/1/1']);
        $this->netboxInterface(['netbox_interface_id' => 5002, 'name' => 'Te1/1/2', 'name_normalized' => 'te1/1/2', 'name_canonical' => 'tengigabitethernet1/1/2']);

        $stats = $this->app->make(MatchingService::class)->matchAll();

        $this->assertSame(1, $stats['devices']['matched']);
        $this->assertSame(2, $stats['interfaces']['matched']);
        $this->assertSame(1, $stats['interfaces']['unmatched']);

        $mapping = DeviceMapping::query()->where('device_id', $device->device_id)->firstOrFail();
        $this->assertSame(1001, $mapping->netbox_device_id);
        $this->assertSame(MappingState::Matched, $mapping->state());
        $this->assertNotNull($mapping->last_verified_at);

        $this->assertSame(2, InterfaceMapping::query()->where('state', MappingState::Matched->value)->count());
    }

    public function test_an_unmatched_device_still_gets_a_mapping_row_recording_why(): void
    {
        $device = $this->device(['hostname' => 'orphan.example.net', 'ip' => '198.51.100.1', 'serial' => 'NOPE']);

        $this->app->make(MatchingService::class)->matchAll();

        $mapping = DeviceMapping::query()->where('device_id', $device->device_id)->firstOrFail();

        $this->assertSame(MappingState::Unmatched, $mapping->state());
        $this->assertNull($mapping->netbox_device_id);
        $this->assertStringContainsString('orphan.example.net', (string) $mapping->match_reason);
    }

    public function test_matching_never_repoints_a_manual_device_mapping(): void
    {
        $device = $this->device(['hostname' => 'sw01.example.net']);
        $this->netboxDevice(['netbox_device_id' => 1001]);

        DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'netbox_device_id' => 4242,
            'state' => MappingState::Manual->value,
            'is_manual' => true,
            'match_reason' => 'Set by hand',
        ]);

        $this->app->make(MatchingService::class)->matchAll();

        $mapping = DeviceMapping::query()->where('device_id', $device->device_id)->firstOrFail();

        $this->assertSame(4242, $mapping->netbox_device_id);
        $this->assertTrue($mapping->is_manual);
        $this->assertSame('Set by hand', $mapping->match_reason);
    }

    public function test_matching_never_repoints_a_locked_interface_mapping(): void
    {
        $device = $this->device(['hostname' => 'sw01.example.net']);
        $port = $this->port($device, ['ifName' => 'Te1/1/1']);

        $this->netboxDevice(['netbox_device_id' => 1001]);
        $this->netboxInterface(['netbox_interface_id' => 5001, 'name' => 'Te1/1/1', 'name_normalized' => 'te1/1/1']);

        InterfaceMapping::query()->create([
            'port_id' => $port->port_id,
            'device_id' => $device->device_id,
            'netbox_device_id' => 1001,
            'netbox_interface_id' => 9999,
            'state' => MappingState::Matched->value,
            'is_locked' => true,
        ]);

        $this->app->make(MatchingService::class)->matchAll();

        $this->assertSame(
            9999,
            InterfaceMapping::query()->where('port_id', $port->port_id)->value('netbox_interface_id'),
        );
    }

    public function test_ambiguous_device_candidates_are_persisted_for_the_admin_ui(): void
    {
        $this->device(['hostname' => 'sw01', 'ip' => null]);

        foreach ([1001 => 'sw01.site-a.example.net', 1002 => 'sw01.site-b.example.net'] as $id => $name) {
            $this->netboxDevice([
                'netbox_device_id' => $id,
                'name' => $name,
                'name_normalized' => $name,
                'short_name_normalized' => 'sw01',
                'primary_ip4' => null,
                'serial' => null,
            ]);
        }

        $this->app->make(MatchingService::class)->matchAll();

        $mapping = DeviceMapping::query()->firstOrFail();

        $this->assertSame(MappingState::Ambiguous, $mapping->state());
        $this->assertCount(2, $mapping->candidates());
        $this->assertNull($mapping->netbox_device_id);
    }

    public function test_deleted_ports_are_not_matched(): void
    {
        $device = $this->device(['hostname' => 'sw01.example.net']);
        $this->port($device, ['ifName' => 'Te1/1/1', 'deleted' => 1]);

        $this->netboxDevice(['netbox_device_id' => 1001]);
        $this->netboxInterface(['netbox_interface_id' => 5001, 'name_normalized' => 'te1/1/1']);

        $this->app->make(MatchingService::class)->matchAll();

        $this->assertSame(0, InterfaceMapping::query()->count());
    }

    public function test_pruning_removes_mappings_whose_librenms_object_is_gone(): void
    {
        $device = $this->device();
        $port = $this->port($device);

        $this->netboxDevice(['netbox_device_id' => 1001]);
        $this->netboxInterface(['netbox_interface_id' => 5001, 'name_normalized' => 'tengigabitethernet1/1/1']);

        $matching = $this->app->make(MatchingService::class);
        $matching->matchAll();

        $this->assertSame(1, DeviceMapping::query()->count());

        $port->delete();
        $device->delete();

        $pruned = $matching->pruneOrphans();

        $this->assertSame(1, $pruned['devices']);
        $this->assertSame(1, $pruned['interfaces']);
        $this->assertSame(0, DeviceMapping::query()->count());
        $this->assertSame(0, InterfaceMapping::query()->count());
    }

    public function test_matching_can_be_limited_to_one_device(): void
    {
        $first = $this->device(['hostname' => 'sw01.example.net']);
        $second = $this->device(['hostname' => 'sw02.example.net']);

        $this->netboxDevice(['netbox_device_id' => 1001]);

        $this->app->make(MatchingService::class)->matchAll((int) $first->device_id);

        $this->assertSame(1, DeviceMapping::query()->count());
        $this->assertSame(
            $first->device_id,
            DeviceMapping::query()->value('device_id'),
        );
        $this->assertNull(DeviceMapping::query()->where('device_id', $second->device_id)->first());
    }
}
