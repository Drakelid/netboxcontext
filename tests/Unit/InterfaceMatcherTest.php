<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Unit;

use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Enums\MatchMethod;
use LibreNMS\Plugins\NetBoxContext\Models\InterfaceMapping;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\InterfaceCandidateIndex;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\InterfaceMatcher;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\InterfaceNameNormalizer;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

class InterfaceMatcherTest extends TestCase
{
    private InterfaceMatcher $matcher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->matcher = new InterfaceMatcher(
            $this->app->make(SettingStore::class),
            new InterfaceNameNormalizer,
        );
    }

    public function test_it_matches_an_exact_interface_name(): void
    {
        $this->netboxInterface(['netbox_interface_id' => 5001, 'name' => 'Te1/1/1', 'name_normalized' => 'te1/1/1', 'name_canonical' => 'tengigabitethernet1/1/1']);
        $port = $this->port($this->device(), ['ifName' => 'Te1/1/1']);

        $result = $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001));

        $this->assertSame(5001, $result->netboxId);
        $this->assertSame(MatchMethod::ExactName, $result->method);
    }

    public function test_exact_matching_ignores_case(): void
    {
        $this->netboxInterface(['name' => 'te1/1/1', 'name_normalized' => 'te1/1/1', 'name_canonical' => 'tengigabitethernet1/1/1']);
        $port = $this->port($this->device(), ['ifName' => 'TE1/1/1']);

        $this->assertSame(5001, $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001))->netboxId);
    }

    public function test_it_matches_a_short_name_against_a_documented_long_one(): void
    {
        // NetBox documents TenGigabitEthernet1/1/1, SNMP reports Te1/1/1.
        $this->netboxInterface([
            'netbox_interface_id' => 5001,
            'name' => 'TenGigabitEthernet1/1/1',
            'name_normalized' => 'tengigabitethernet1/1/1',
            'name_canonical' => 'tengigabitethernet1/1/1',
        ]);

        $port = $this->port($this->device(), ['ifName' => 'Te1/1/1']);
        $result = $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001));

        $this->assertSame(5001, $result->netboxId);
        $this->assertSame(MatchMethod::NormalizedName, $result->method);
        $this->assertSame(85, $result->confidence);
    }

    public function test_an_ambiguous_normalised_name_is_reported_not_guessed(): void
    {
        $this->netboxInterface([
            'netbox_interface_id' => 5001,
            'name' => 'TenGigabitEthernet1/1/1',
            'name_normalized' => 'tengigabitethernet1/1/1',
            'name_canonical' => 'tengigabitethernet1/1/1',
        ]);
        $this->netboxInterface([
            'netbox_interface_id' => 5002,
            'name' => 'Te1/1/1',
            'name_normalized' => 'te1/1/1',
            'name_canonical' => 'tengigabitethernet1/1/1',
        ]);

        $port = $this->port($this->device(), ['ifName' => 'TenGig1/1/1']);
        $result = $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001));

        $this->assertSame(MappingState::Ambiguous, $result->state);
        $this->assertCount(2, $result->candidates);
    }

    public function test_candidates_never_come_from_another_device(): void
    {
        // The same interface name on a different NetBox device must not match.
        $this->netboxInterface(['netbox_interface_id' => 5001, 'netbox_device_id' => 2002]);

        $port = $this->port($this->device(), ['ifName' => 'TenGigabitEthernet1/1/1']);
        $result = $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001));

        $this->assertSame(MappingState::Unmatched, $result->state);
    }

    public function test_a_persisted_mapping_is_reused_when_still_on_the_device(): void
    {
        $this->netboxInterface(['netbox_interface_id' => 5001]);
        $this->netboxInterface(['netbox_interface_id' => 5002, 'name' => 'Te1/1/2', 'name_normalized' => 'te1/1/2', 'name_canonical' => 'tengigabitethernet1/1/2']);

        $device = $this->device();
        $port = $this->port($device, ['ifName' => 'TenGigabitEthernet1/1/1']);

        $existing = InterfaceMapping::query()->create([
            'port_id' => $port->port_id,
            'device_id' => $device->device_id,
            'netbox_device_id' => 1001,
            'netbox_interface_id' => 5002,
            'state' => MappingState::Matched->value,
        ]);

        $result = $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001), $existing);

        $this->assertSame(5002, $result->netboxId);
        $this->assertSame(MatchMethod::Persisted, $result->method);
    }

    public function test_a_persisted_mapping_to_a_removed_interface_is_re_derived(): void
    {
        $this->netboxInterface(['netbox_interface_id' => 5001]);

        $device = $this->device();
        $port = $this->port($device, ['ifName' => 'TenGigabitEthernet1/1/1']);

        $existing = InterfaceMapping::query()->create([
            'port_id' => $port->port_id,
            'device_id' => $device->device_id,
            'netbox_device_id' => 1001,
            'netbox_interface_id' => 8888,
            'state' => MappingState::Matched->value,
        ]);

        $this->assertSame(5001, $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001), $existing)->netboxId);
    }

    public function test_manual_and_locked_mappings_are_left_alone(): void
    {
        $this->netboxInterface(['netbox_interface_id' => 5001]);

        $device = $this->device();
        $port = $this->port($device, ['ifName' => 'TenGigabitEthernet1/1/1']);

        $manual = InterfaceMapping::query()->create([
            'port_id' => $port->port_id,
            'device_id' => $device->device_id,
            'netbox_device_id' => 1001,
            'netbox_interface_id' => 7777,
            'state' => MappingState::Manual->value,
            'is_manual' => true,
        ]);

        $result = $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001), $manual);
        $this->assertSame(7777, $result->netboxId);
        $this->assertSame(MappingState::Manual, $result->state);

        $manual->update(['is_manual' => false, 'is_locked' => true]);
        $locked = $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001), $manual->refresh());
        $this->assertSame(7777, $locked->netboxId);
        $this->assertStringContainsString('locked', $locked->reason);
    }

    public function test_an_undocumented_interface_is_unmatched_with_a_useful_reason(): void
    {
        $this->netboxInterface(['netbox_interface_id' => 5001]);

        $port = $this->port($this->device(), ['ifName' => 'Te1/1/4', 'ifDescr' => 'Te1/1/4']);
        $result = $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001));

        $this->assertSame(MappingState::Unmatched, $result->state);
        $this->assertStringContainsString('Te1/1/4', $result->reason);
        $this->assertStringContainsString('1 interfaces checked', $result->reason);
    }

    public function test_it_falls_back_to_if_descr_when_there_is_no_if_name(): void
    {
        $this->netboxInterface(['netbox_interface_id' => 5001]);

        $port = $this->port($this->device(), ['ifName' => null, 'ifDescr' => 'TenGigabitEthernet1/1/1']);

        $this->assertSame(5001, $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001))->netboxId);
    }

    public function test_a_port_with_no_name_matches_nothing(): void
    {
        $this->netboxInterface(['netbox_interface_id' => 5001]);

        $port = $this->port($this->device(), ['ifName' => null, 'ifDescr' => null]);
        $result = $this->matcher->match($port, InterfaceCandidateIndex::forDevice(1001));

        $this->assertSame(MappingState::Unmatched, $result->state);
        $this->assertStringContainsString('no usable interface name', $result->reason);
    }
}
