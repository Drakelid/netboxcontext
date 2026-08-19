<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Unit;

use LibreNMS\Plugins\NetBoxContext\Support\Hostname;
use PHPUnit\Framework\TestCase;

class HostnameTest extends TestCase
{
    public function test_it_normalises_case_whitespace_and_trailing_dot(): void
    {
        $this->assertSame('sw01.example.net', Hostname::normalize('  SW01.Example.NET.  '));
        $this->assertSame('sw01', Hostname::normalize('SW01'));
        $this->assertNull(Hostname::normalize('   '));
        $this->assertNull(Hostname::normalize(null));
    }

    public function test_it_extracts_the_short_name_only_from_a_real_fqdn(): void
    {
        $this->assertSame('sw01', Hostname::shortName('sw01.example.net'));
        $this->assertNull(Hostname::shortName('sw01'));

        // An IPv4 literal is all dots and digits; splitting it would invent a
        // hostname of "10".
        $this->assertNull(Hostname::shortName('10.20.40.12'));
    }

    public function test_short_name_or_self_falls_back_to_the_whole_name(): void
    {
        $this->assertSame('sw01', Hostname::shortNameOrSelf('sw01.example.net'));
        $this->assertSame('sw01', Hostname::shortNameOrSelf('SW01'));
        $this->assertNull(Hostname::shortNameOrSelf(null));
    }
}
