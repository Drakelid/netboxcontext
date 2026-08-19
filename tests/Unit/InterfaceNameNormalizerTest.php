<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Unit;

use LibreNMS\Plugins\NetBoxContext\Services\Matching\InterfaceNameNormalizer;
use PHPUnit\Framework\TestCase;

class InterfaceNameNormalizerTest extends TestCase
{
    private InterfaceNameNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->normalizer = new InterfaceNameNormalizer;
    }

    public function test_it_expands_known_abbreviations(): void
    {
        $this->assertSame('tengigabitethernet1/1/1', $this->normalizer->canonical('Te1/1/1'));
        $this->assertSame('tengigabitethernet1/1/1', $this->normalizer->canonical('TenGigabitEthernet1/1/1'));
        $this->assertSame('gigabitethernet0/1', $this->normalizer->canonical('Gi0/1'));
        $this->assertSame('port-channel10', $this->normalizer->canonical('Po10'));
        $this->assertSame('hundredgigabitethernet1/0/1', $this->normalizer->canonical('Hu1/0/1'));
    }

    public function test_long_and_short_forms_are_equivalent(): void
    {
        $this->assertTrue($this->normalizer->equivalent('Te1/1/1', 'TenGigabitEthernet1/1/1'));
        $this->assertTrue($this->normalizer->equivalent('te1/1/1', 'TE1/1/1'));
        $this->assertTrue($this->normalizer->equivalent('TenGigabitEthernet 1/1/1', 'Te1/1/1'));
    }

    public function test_different_interfaces_never_collapse_together(): void
    {
        $this->assertFalse($this->normalizer->equivalent('Te1/1/1', 'Te1/1/2'));
        $this->assertFalse($this->normalizer->equivalent('Gi0/1', 'Te0/1'));
        $this->assertFalse($this->normalizer->equivalent('Te1/1/1', null));
    }

    public function test_unknown_prefixes_are_left_alone(): void
    {
        // Juniper's ae0 and xe-0/0/0 are names in their own right, not
        // abbreviations to be expanded into something else.
        $this->assertSame('ae0', $this->normalizer->canonical('ae0'));
        $this->assertSame('xe-0/0/0', $this->normalizer->canonical('xe-0/0/0'));
        $this->assertSame('irb.100', $this->normalizer->canonical('irb.100'));
    }

    public function test_a_bare_word_is_not_treated_as_an_abbreviation(): void
    {
        // No numeric remainder means there is nothing to abbreviate.
        $this->assertSame('management', $this->normalizer->canonical('management'));
        $this->assertSame('mgmt', $this->normalizer->canonical('mgmt'));
    }

    public function test_the_table_can_be_extended_for_other_vendors(): void
    {
        $normalizer = new InterfaceNameNormalizer(['swp' => 'swport']);

        $this->assertSame('swport1', $normalizer->canonical('swp1'));
        // The defaults still apply.
        $this->assertSame('tengigabitethernet1/1/1', $normalizer->canonical('Te1/1/1'));
    }

    public function test_normalize_only_changes_case_and_whitespace(): void
    {
        $this->assertSame('te1/1/1', $this->normalizer->normalize(' Te1/1/1 '));
        $this->assertNull($this->normalizer->normalize('   '));
    }
}
