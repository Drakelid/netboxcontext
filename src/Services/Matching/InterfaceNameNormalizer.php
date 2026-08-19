<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Matching;

/**
 * Interface name canonicalisation.
 *
 * NetBox is usually documented with the long vendor name
 * ("TenGigabitEthernet1/1/1") while SNMP reports the short one ("Te1/1/1"), so
 * an exact-name match misses on hardware where both are correct. This expands
 * a known leading abbreviation to its canonical long form and leaves the
 * numeric part alone.
 *
 * What it deliberately does not do is fuzzy matching. The prefix must be in
 * the table and the remainder must be identical; a normalised name that is not
 * unique on the device is reported as ambiguous rather than guessed at. Two
 * genuinely different interfaces never collapse onto each other because only
 * the alphabetic prefix is rewritten.
 *
 * The table is not universal — vendors reuse abbreviations — so it is
 * overridable through `matching.interface.abbreviations` in the config.
 */
class InterfaceNameNormalizer
{
    /**
     * Abbreviation to canonical long form. Keys are lower-case and matched
     * against the leading alphabetic run of the name.
     *
     * @var array<string, string>
     */
    public const DEFAULT_ABBREVIATIONS = [
        // Ethernet family, Cisco IOS/IOS-XE/NX-OS style.
        'e' => 'ethernet',
        'eth' => 'ethernet',
        'et' => 'ethernet',
        'ethernet' => 'ethernet',
        'fa' => 'fastethernet',
        'fas' => 'fastethernet',
        'fastethernet' => 'fastethernet',
        'gi' => 'gigabitethernet',
        'gig' => 'gigabitethernet',
        'ge' => 'gigabitethernet',
        'gigabitethernet' => 'gigabitethernet',
        'gigabitether' => 'gigabitethernet',
        'te' => 'tengigabitethernet',
        'ten' => 'tengigabitethernet',
        'tengig' => 'tengigabitethernet',
        'tengige' => 'tengigabitethernet',
        'tengigabitethernet' => 'tengigabitethernet',
        'xe' => 'tengigabitethernet',
        'twe' => 'twentyfivegigabitethernet',
        'twentyfivegige' => 'twentyfivegigabitethernet',
        'twentyfivegigabitethernet' => 'twentyfivegigabitethernet',
        'fo' => 'fortygigabitethernet',
        'fortygige' => 'fortygigabitethernet',
        'fortygigabitethernet' => 'fortygigabitethernet',
        'fi' => 'fiftygigabitethernet',
        'fiftygige' => 'fiftygigabitethernet',
        'hu' => 'hundredgigabitethernet',
        'hun' => 'hundredgigabitethernet',
        'hundredgige' => 'hundredgigabitethernet',
        'hundredgigabitethernet' => 'hundredgigabitethernet',
        'fh' => 'fourhundredgigabitethernet',
        'fourhundredgige' => 'fourhundredgigabitethernet',

        // Logical interfaces.
        'po' => 'port-channel',
        'port-channel' => 'port-channel',
        'portchannel' => 'port-channel',
        'be' => 'bundle-ether',
        'bundle-ether' => 'bundle-ether',
        'vl' => 'vlan',
        'vlan' => 'vlan',
        'lo' => 'loopback',
        'loop' => 'loopback',
        'loopback' => 'loopback',
        'tu' => 'tunnel',
        'tunnel' => 'tunnel',
        'nu' => 'null',
        'null' => 'null',
        'mg' => 'management',
        'mgmt' => 'management',
        'management' => 'management',
    ];

    /** @var array<string, string> */
    private array $abbreviations;

    /** @param  array<string, string>  $overrides */
    public function __construct(array $overrides = [])
    {
        $normalizedOverrides = [];
        foreach ($overrides as $from => $to) {
            if (is_string($from) && is_string($to) && $from !== '' && $to !== '') {
                $normalizedOverrides[mb_strtolower(trim($from))] = mb_strtolower(trim($to));
            }
        }

        $this->abbreviations = $normalizedOverrides + self::DEFAULT_ABBREVIATIONS;
    }

    /** Case and whitespace only. Used for the exact-name comparison. */
    public function normalize(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $name = trim($name);

        return $name === '' ? null : mb_strtolower($name);
    }

    /**
     * Canonical form with a known abbreviation expanded.
     *
     * Returns the plain normalised name when the prefix is not in the table,
     * so callers can always compare canonical against canonical.
     */
    public function canonical(?string $name): ?string
    {
        $normalized = $this->normalize($name);
        if ($normalized === null) {
            return null;
        }

        // Vendors sometimes put a space between the type and the number.
        $compact = (string) preg_replace('/\s+/', '', $normalized);

        if (! preg_match('/^([a-z][a-z\-]*)(.*)$/', $compact, $matches)) {
            return $compact;
        }

        [, $prefix, $remainder] = $matches;

        // Only rewrite when there is a numeric remainder. "management" on its
        // own is a name, not an abbreviation of something longer.
        if ($remainder === '' || ! preg_match('/^[0-9]/', $remainder)) {
            return $compact;
        }

        $expanded = $this->abbreviations[$prefix] ?? null;

        return $expanded === null ? $compact : $expanded.$remainder;
    }

    /**
     * Whether two names are the same interface under canonicalisation.
     * Both sides must be non-null; an unknown name matches nothing.
     */
    public function equivalent(?string $left, ?string $right): bool
    {
        $left = $this->canonical($left);
        $right = $this->canonical($right);

        return $left !== null && $right !== null && $left === $right;
    }
}
