<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Unit;

use LibreNMS\Plugins\NetBoxContext\DTO\ComparisonResult;
use LibreNMS\Plugins\NetBoxContext\Enums\ComparisonStatus;
use LibreNMS\Plugins\NetBoxContext\Services\Comparison\ComparisonService;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Support\Speed;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

class ComparisonServiceTest extends TestCase
{
    private ComparisonService $comparison;

    protected function setUp(): void
    {
        parent::setUp();
        $this->comparison = new ComparisonService($this->app->make(SettingStore::class));
    }

    public function test_matching_speeds_are_a_match(): void
    {
        $result = $this->interfaceField('Speed', ['ifSpeed' => 10000000000, 'ifHighSpeed' => 10000], ['speed' => 10000000000]);

        $this->assertSame(ComparisonStatus::Match, $result->status);
        $this->assertSame('10 Gbps', $result->netboxValue);
    }

    public function test_a_speed_mismatch_is_reported_with_both_values(): void
    {
        $result = $this->interfaceField('Speed', ['ifSpeed' => 1000000000, 'ifHighSpeed' => 1000], ['speed' => 10000000000]);

        $this->assertSame(ComparisonStatus::Mismatch, $result->status);
        $this->assertSame('10 Gbps', $result->netboxValue);
        $this->assertSame('1 Gbps', $result->libreNmsValue);
    }

    public function test_a_missing_netbox_speed_is_unknown_not_a_mismatch(): void
    {
        $result = $this->interfaceField('Speed', ['ifSpeed' => 1000000000, 'ifHighSpeed' => 1000], ['speed' => null]);

        $this->assertSame(ComparisonStatus::Unknown, $result->status);
        $this->assertStringContainsString('does not record a configured speed', (string) $result->message);
    }

    public function test_a_high_speed_interface_compares_correctly(): void
    {
        // ifSpeed saturates at the 32-bit ceiling on a 100G port; the
        // comparison has to use ifHighSpeed or it reports a false mismatch.
        $result = $this->interfaceField(
            'Speed',
            ['ifSpeed' => Speed::IF_SPEED_SATURATION, 'ifHighSpeed' => 100000],
            ['speed' => 100000000000],
        );

        $this->assertSame(ComparisonStatus::Match, $result->status);
        $this->assertSame('100 Gbps', $result->libreNmsValue);
    }

    public function test_mtu_comparison(): void
    {
        $this->assertSame(
            ComparisonStatus::Match,
            $this->interfaceField('MTU', ['ifMtu' => 9216], ['mtu' => 9216])->status,
        );

        $mismatch = $this->interfaceField('MTU', ['ifMtu' => 1500], ['mtu' => 9216]);
        $this->assertSame(ComparisonStatus::Mismatch, $mismatch->status);

        // Zero means "not read", not an interface with no MTU.
        $this->assertSame(
            ComparisonStatus::Unknown,
            $this->interfaceField('MTU', ['ifMtu' => 0], ['mtu' => 9216])->status,
        );
    }

    public function test_description_normalisation_absorbs_whitespace_only_differences(): void
    {
        $result = $this->interfaceField(
            'Description',
            ['ifAlias' => '  HK_FIBER_01   uplink '],
            ['description' => 'HK_FIBER_01 uplink'],
        );

        $this->assertSame(ComparisonStatus::Match, $result->status);
    }

    public function test_description_case_is_significant_unless_configured_otherwise(): void
    {
        $attributes = [['ifAlias' => 'hk_fiber_01'], ['description' => 'HK_FIBER_01']];

        $this->assertSame(ComparisonStatus::Mismatch, $this->interfaceField('Description', ...$attributes)->status);

        $this->app->make(SettingStore::class)->set('comparison.description_case_insensitive', true);
        $comparison = new ComparisonService($this->app->make(SettingStore::class));

        $port = $this->port($this->device(), $attributes[0]);
        $netbox = $this->netboxInterface($attributes[1] + ['netbox_interface_id' => 6001]);

        $this->assertSame(
            ComparisonStatus::Match,
            $this->field($comparison->compareInterface($port, $netbox), 'Description')->status,
        );
    }

    public function test_a_missing_description_on_either_side_is_unknown(): void
    {
        $this->assertSame(
            ComparisonStatus::Unknown,
            $this->interfaceField('Description', ['ifAlias' => 'UPLINK'], ['description' => null])->status,
        );
    }

    public function test_admin_state_compares_intent_against_admin_status_only(): void
    {
        // Admin up, oper down is an outage, not a documentation discrepancy:
        // ifOperStatus must not affect this row.
        $result = $this->interfaceField(
            'Admin state',
            ['ifAdminStatus' => 'up', 'ifOperStatus' => 'down'],
            ['enabled' => true],
        );

        $this->assertSame(ComparisonStatus::Match, $result->status);

        $mismatch = $this->interfaceField(
            'Admin state',
            ['ifAdminStatus' => 'down', 'ifOperStatus' => 'down'],
            ['enabled' => true],
        );

        $this->assertSame(ComparisonStatus::Mismatch, $mismatch->status);
        $this->assertStringContainsString('administratively down', (string) $mismatch->message);
    }

    public function test_device_hostname_qualification_is_not_a_mismatch(): void
    {
        $device = $this->device(['hostname' => 'sw01']);
        $netbox = $this->netboxDevice(['name' => 'sw01.example.net', 'name_normalized' => 'sw01.example.net']);

        $result = $this->field($this->comparison->compareDevice($device, $netbox), 'Hostname');

        $this->assertSame(ComparisonStatus::Match, $result->status);
        $this->assertStringContainsString('domain qualification', (string) $result->message);
    }

    public function test_device_hostname_mismatch_is_reported(): void
    {
        $device = $this->device(['hostname' => 'sw02.example.net']);
        $netbox = $this->netboxDevice();

        $this->assertSame(
            ComparisonStatus::Mismatch,
            $this->field($this->comparison->compareDevice($device, $netbox), 'Hostname')->status,
        );
    }

    public function test_hardware_model_tolerates_a_manufacturer_prefix(): void
    {
        $device = $this->device(['hardware' => 'Cisco C9300L-24P-4G']);
        $netbox = $this->netboxDevice(['device_type' => 'C9300L-24P-4G', 'manufacturer' => 'Cisco']);

        $this->assertSame(
            ComparisonStatus::Match,
            $this->field($this->comparison->compareDevice($device, $netbox), 'Hardware model')->status,
        );
    }

    public function test_platform_difference_is_a_notice_not_an_alarm(): void
    {
        $device = $this->device(['os' => 'routeros']);
        $netbox = $this->netboxDevice(['platform' => 'Cisco IOS']);

        $result = $this->field($this->comparison->compareDevice($device, $netbox), 'Platform');

        $this->assertSame(ComparisonStatus::Mismatch, $result->status);
        $this->assertSame('notice', $result->severity->value);
    }

    public function test_management_ip_compares_against_primary_and_oob(): void
    {
        $device = $this->device(['ip' => '10.250.40.12']);
        $netbox = $this->netboxDevice(['primary_ip4' => '10.20.40.12', 'oob_ip' => '10.250.40.12']);

        $this->assertSame(
            ComparisonStatus::Match,
            $this->field($this->comparison->compareDevice($device, $netbox), 'Management IP')->status,
        );
    }

    public function test_serial_comparison_ignores_case_and_padding(): void
    {
        $device = $this->device(['serial' => ' fcw12345678 ']);
        $netbox = $this->netboxDevice(['serial' => 'FCW12345678']);

        $this->assertSame(
            ComparisonStatus::Match,
            $this->field($this->comparison->compareDevice($device, $netbox), 'Serial number')->status,
        );
    }

    /**
     * @param  array<string, mixed>  $portAttributes
     * @param  array<string, mixed>  $netboxAttributes
     */
    private function interfaceField(string $field, array $portAttributes, array $netboxAttributes): ComparisonResult
    {
        $port = $this->port($this->device(), $portAttributes);
        $netbox = $this->netboxInterface($netboxAttributes);

        return $this->field($this->comparison->compareInterface($port, $netbox), $field);
    }

    /** @param  array<int, ComparisonResult>  $results */
    private function field(array $results, string $field): ComparisonResult
    {
        foreach ($results as $result) {
            if ($result->field === $field) {
                return $result;
            }
        }

        $this->fail("No comparison row for '$field'.");
    }
}
