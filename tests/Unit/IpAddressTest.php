<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Unit;

use LibreNMS\Plugins\NetBoxContext\Support\IpAddress;
use PHPUnit\Framework\TestCase;

class IpAddressTest extends TestCase
{
    public function test_it_strips_the_netbox_prefix_length(): void
    {
        $this->assertSame('10.20.40.12', IpAddress::canonical('10.20.40.12/24'));
        $this->assertSame(24, IpAddress::prefixLength('10.20.40.12/24'));
        $this->assertNull(IpAddress::prefixLength('10.20.40.12'));
    }

    public function test_it_canonicalises_ipv6(): void
    {
        // The same address written three ways must compare equal.
        $this->assertSame('2001:db8::1', IpAddress::canonical('2001:0db8:0000:0000:0000:0000:0000:0001'));
        $this->assertSame('2001:db8::1', IpAddress::canonical('2001:DB8::1/64'));
        $this->assertSame('2001:db8::1', IpAddress::canonical('[2001:db8::1]'));

        $this->assertTrue(IpAddress::equals('2001:0db8::0001/64', '2001:db8::1'));
    }

    public function test_invalid_input_is_null_not_a_guess(): void
    {
        $this->assertNull(IpAddress::canonical('sw01.example.net'));
        $this->assertNull(IpAddress::canonical('999.1.1.1'));
        $this->assertNull(IpAddress::canonical(''));
        $this->assertNull(IpAddress::canonical(null));
        $this->assertFalse(IpAddress::isValid('not an address'));
    }

    public function test_equality_is_false_when_either_side_is_unusable(): void
    {
        $this->assertFalse(IpAddress::equals(null, '10.0.0.1'));
        $this->assertFalse(IpAddress::equals('10.0.0.1', 'hostname'));
        $this->assertTrue(IpAddress::equals('10.0.0.1/8', '10.0.0.1'));
    }
}
