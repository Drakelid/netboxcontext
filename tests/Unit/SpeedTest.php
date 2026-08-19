<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Unit;

use LibreNMS\Plugins\NetBoxContext\Support\Speed;
use PHPUnit\Framework\TestCase;

class SpeedTest extends TestCase
{
    public function test_it_converts_netbox_kilobits_to_bits(): void
    {
        $this->assertSame(10000000000, Speed::fromNetBoxKbps(10000000));
        $this->assertSame(1000000000, Speed::fromNetBoxKbps(1000000));
        $this->assertNull(Speed::fromNetBoxKbps(null));
        $this->assertNull(Speed::fromNetBoxKbps(0));
        $this->assertNull(Speed::fromNetBoxKbps('not a number'));
    }

    public function test_it_prefers_if_high_speed_for_fast_interfaces(): void
    {
        // A 100G interface: ifSpeed is pinned at the 32-bit ceiling and only
        // ifHighSpeed carries the real rate.
        $this->assertSame(
            100000000000,
            Speed::fromLibreNms(Speed::IF_SPEED_SATURATION, 100000),
        );
    }

    public function test_saturated_if_speed_without_high_speed_is_unknown(): void
    {
        // "At least 4.29 Gbps" is not a measurement, and treating it as one
        // would report a false mismatch on every 10G port.
        $this->assertNull(Speed::fromLibreNms(Speed::IF_SPEED_SATURATION, 0));
    }

    public function test_it_falls_back_to_if_speed(): void
    {
        $this->assertSame(1000000000, Speed::fromLibreNms(1000000000, null));
        $this->assertNull(Speed::fromLibreNms(0, 0));
        $this->assertNull(Speed::fromLibreNms(null, null));
    }

    public function test_it_formats_speeds_in_decimal_multiples(): void
    {
        $this->assertSame('10 Gbps', Speed::format(10000000000));
        $this->assertSame('1 Gbps', Speed::format(1000000000));
        $this->assertSame('100 Mbps', Speed::format(100000000));
        $this->assertSame('2.5 Gbps', Speed::format(2500000000));
        $this->assertSame('400 Gbps', Speed::format(400000000000));
        $this->assertNull(Speed::format(null));
        $this->assertNull(Speed::format(0));
    }

    public function test_equivalence_tolerates_rounding_but_not_real_differences(): void
    {
        $this->assertTrue(Speed::equivalent(10000000000, 10000000000));
        $this->assertTrue(Speed::equivalent(2500000000, 2499000000));
        $this->assertFalse(Speed::equivalent(10000000000, 1000000000));
        $this->assertFalse(Speed::equivalent(null, 1000000000));
        $this->assertFalse(Speed::equivalent(1000000000, null));
    }
}
