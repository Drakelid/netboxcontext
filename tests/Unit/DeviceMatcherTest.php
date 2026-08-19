<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Unit;

use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Enums\MatchMethod;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Services\Matching\DeviceMatcher;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

class DeviceMatcherTest extends TestCase
{
    private DeviceMatcher $matcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->matcher = new DeviceMatcher($this->app->make(SettingStore::class));
    }

    public function test_it_matches_an_exact_hostname(): void
    {
        $this->netboxDevice(['netbox_device_id' => 1001, 'name_normalized' => 'sw01.example.net']);
        $device = $this->device(['hostname' => 'sw01.example.net']);

        $result = $this->matcher->match($device);

        $this->assertSame(1001, $result->netboxId);
        $this->assertSame(MatchMethod::ExactHostname, $result->method);
        $this->assertSame(95, $result->confidence);
    }

    public function test_hostname_matching_ignores_case_and_a_trailing_dot(): void
    {
        $this->netboxDevice(['netbox_device_id' => 1001, 'name_normalized' => 'sw01.example.net']);
        $device = $this->device(['hostname' => 'SW01.Example.NET.']);

        $this->assertSame(1001, $this->matcher->match($device)->netboxId);
    }

    public function test_a_unique_short_hostname_matches_a_netbox_fqdn(): void
    {
        $this->netboxDevice([
            'netbox_device_id' => 1001,
            'name' => 'sw01.site-a.example.net',
            'name_normalized' => 'sw01.site-a.example.net',
            'short_name_normalized' => 'sw01',
            'primary_ip4' => null,
        ]);

        $device = $this->device(['hostname' => 'sw01', 'ip' => null]);
        $result = $this->matcher->match($device);

        $this->assertSame(1001, $result->netboxId);
        $this->assertSame(MatchMethod::ShortHostname, $result->method);
        $this->assertSame(80, $result->confidence);
    }

    public function test_an_ambiguous_short_hostname_is_never_guessed(): void
    {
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

        $device = $this->device(['hostname' => 'sw01', 'ip' => null]);
        $result = $this->matcher->match($device);

        $this->assertSame(MappingState::Ambiguous, $result->state);
        $this->assertNull($result->netboxId);
        $this->assertCount(2, $result->candidates);
        $this->assertStringContainsString('More than one NetBox device', $result->reason);
    }

    public function test_it_matches_on_the_management_address_with_the_prefix_stripped(): void
    {
        $this->netboxDevice([
            'netbox_device_id' => 1001,
            'name' => 'different-name-entirely',
            'name_normalized' => 'different-name-entirely',
            'short_name_normalized' => null,
            'primary_ip4' => '10.20.40.12',
            'primary_ip4_cidr' => '10.20.40.12/24',
        ]);

        $device = $this->device(['hostname' => 'unknown-host', 'ip' => '10.20.40.12']);
        $result = $this->matcher->match($device);

        $this->assertSame(1001, $result->netboxId);
        $this->assertSame(MatchMethod::PrimaryIp, $result->method);
    }

    public function test_ipv6_management_addresses_are_compared_canonically(): void
    {
        $this->netboxDevice([
            'netbox_device_id' => 1001,
            'name' => 'v6-device',
            'name_normalized' => 'v6-device',
            'short_name_normalized' => null,
            'primary_ip4' => null,
            'primary_ip6' => '2001:db8::1',
        ]);

        $device = $this->device(['hostname' => 'nothing-alike', 'ip' => '2001:0DB8:0000::0001']);

        $this->assertSame(1001, $this->matcher->match($device)->netboxId);
    }

    public function test_a_persisted_mapping_wins_over_re_deriving_the_match(): void
    {
        $this->netboxDevice(['netbox_device_id' => 1001]);
        $this->netboxDevice([
            'netbox_device_id' => 2002,
            'name' => 'other',
            'name_normalized' => 'other',
            'short_name_normalized' => null,
            'primary_ip4' => null,
            'serial' => null,
        ]);

        $device = $this->device(['hostname' => 'sw01.example.net']);
        $existing = DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'netbox_device_id' => 2002,
            'state' => MappingState::Matched->value,
        ]);

        $result = $this->matcher->match($device, $existing);

        $this->assertSame(2002, $result->netboxId);
        $this->assertSame(MatchMethod::Persisted, $result->method);
    }

    public function test_a_persisted_mapping_to_a_vanished_object_is_re_derived(): void
    {
        $this->netboxDevice(['netbox_device_id' => 1001]);

        $device = $this->device(['hostname' => 'sw01.example.net']);
        $existing = DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'netbox_device_id' => 9999, // no longer in the cache
            'state' => MappingState::Matched->value,
        ]);

        $result = $this->matcher->match($device, $existing);

        $this->assertSame(1001, $result->netboxId);
        $this->assertSame(MatchMethod::ExactHostname, $result->method);
    }

    public function test_a_manual_mapping_overrides_every_automatic_signal(): void
    {
        $this->netboxDevice(['netbox_device_id' => 1001]);

        $device = $this->device(['hostname' => 'sw01.example.net']);
        $existing = DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'netbox_device_id' => 7777,
            'state' => MappingState::Manual->value,
            'is_manual' => true,
        ]);

        $result = $this->matcher->match($device, $existing);

        $this->assertSame(7777, $result->netboxId);
        $this->assertSame(MatchMethod::Manual, $result->method);
        $this->assertSame(MappingState::Manual, $result->state);
    }

    public function test_a_locked_mapping_is_never_repointed(): void
    {
        $this->netboxDevice(['netbox_device_id' => 1001]);

        $device = $this->device(['hostname' => 'sw01.example.net']);
        $existing = DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'netbox_device_id' => 5555,
            'state' => MappingState::Matched->value,
            'is_locked' => true,
        ]);

        $result = $this->matcher->match($device, $existing);

        $this->assertSame(5555, $result->netboxId);
        $this->assertStringContainsString('locked', $result->reason);
    }

    public function test_nothing_similar_produces_no_match_rather_than_a_guess(): void
    {
        $this->netboxDevice([
            'netbox_device_id' => 1001,
            'name' => 'core-router-oslo',
            'name_normalized' => 'core-router-oslo',
            'short_name_normalized' => null,
            'primary_ip4' => '192.0.2.1',
            'serial' => null,
        ]);

        $device = $this->device([
            'hostname' => 'access-switch-bergen',
            'ip' => '198.51.100.9',
            'serial' => 'ZZZ999',
        ]);

        $result = $this->matcher->match($device);

        $this->assertSame(MappingState::Unmatched, $result->state);
        $this->assertNull($result->netboxId);
    }

    public function test_serial_matching_is_off_unless_enabled(): void
    {
        $this->netboxDevice([
            'netbox_device_id' => 1001,
            'name' => 'documented-elsewhere',
            'name_normalized' => 'documented-elsewhere',
            'short_name_normalized' => null,
            'primary_ip4' => null,
            'serial' => 'FCW12345678',
        ]);

        $device = $this->device(['hostname' => 'unknown', 'ip' => null, 'serial' => 'FCW12345678']);

        $this->assertSame(MappingState::Unmatched, $this->matcher->match($device)->state);

        $this->app->make(SettingStore::class)->set('matching.device.serial', true);
        $matcher = new DeviceMatcher($this->app->make(SettingStore::class));

        $result = $matcher->match($device);
        $this->assertSame(1001, $result->netboxId);
        $this->assertSame(MatchMethod::Serial, $result->method);
    }

    public function test_diagnostics_report_what_was_looked_for(): void
    {
        $device = $this->device(['hostname' => 'sw01.example.net', 'ip' => '10.20.40.12']);

        $diagnostics = $this->matcher->diagnostics($device);

        $this->assertSame('sw01.example.net', $diagnostics['Hostname checked']);
        $this->assertSame('sw01', $diagnostics['Short hostname checked']);
        $this->assertSame('10.20.40.12', $diagnostics['Management IP checked']);
    }
}
