<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Support;

/**
 * IP canonicalisation for identity comparison.
 *
 * NetBox stores addresses with a prefix length ("10.20.40.12/24") and writes
 * IPv6 in whatever form the operator typed; LibreNMS stores the bare address.
 * Comparing the two as strings produces false mismatches, so both sides are
 * reduced to a canonical host address first.
 */
final class IpAddress
{
    /**
     * Strip any prefix length and canonicalise. Returns null for anything that
     * is not a valid address — a caller must never fall back to string
     * comparison on an invalid value.
     */
    public static function canonical(?string $address): ?string
    {
        if ($address === null) {
            return null;
        }

        $address = trim($address);
        if ($address === '') {
            return null;
        }

        // Strip a CIDR suffix. IPv6 uses ':' so the slash is unambiguous.
        $slash = strpos($address, '/');
        if ($slash !== false) {
            $address = substr($address, 0, $slash);
        }

        // Bracketed IPv6, as it appears in URLs.
        if (str_starts_with($address, '[') && str_ends_with($address, ']')) {
            $address = substr($address, 1, -1);
        }

        $packed = @inet_pton($address);
        if ($packed === false) {
            return null;
        }

        $canonical = @inet_ntop($packed);

        return $canonical === false ? null : strtolower($canonical);
    }

    /** The prefix length NetBox supplied, if any. */
    public static function prefixLength(?string $address): ?int
    {
        if ($address === null) {
            return null;
        }

        $slash = strpos($address, '/');
        if ($slash === false) {
            return null;
        }

        $suffix = substr($address, $slash + 1);

        return is_numeric($suffix) ? (int) $suffix : null;
    }

    public static function isValid(?string $address): bool
    {
        return self::canonical($address) !== null;
    }

    /** Equality on canonical form; false whenever either side is unusable. */
    public static function equals(?string $left, ?string $right): bool
    {
        $left = self::canonical($left);
        $right = self::canonical($right);

        return $left !== null && $right !== null && $left === $right;
    }
}
