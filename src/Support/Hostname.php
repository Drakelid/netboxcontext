<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Support;

/**
 * Hostname normalisation used on both sides of device matching.
 *
 * The rules are deliberately narrow — trim, strip one trailing dot, lower-case
 * — because anything cleverer starts inventing identity. Splitting off the
 * short name is a separate, explicitly lower-confidence step.
 */
final class Hostname
{
    /** Canonical comparison form, or null when there is nothing to compare. */
    public static function normalize(?string $hostname): ?string
    {
        if ($hostname === null) {
            return null;
        }

        $hostname = trim($hostname);
        $hostname = rtrim($hostname, '.');
        $hostname = trim($hostname);

        if ($hostname === '') {
            return null;
        }

        return mb_strtolower($hostname);
    }

    /**
     * The label before the first dot, but only when the name really is
     * dotted and is not an IP literal. Returns null when the short form would
     * be the same as the full one, so callers never run a redundant pass.
     */
    public static function shortName(?string $hostname): ?string
    {
        $normalized = self::normalize($hostname);
        if ($normalized === null) {
            return null;
        }

        // An IPv4 literal is all dots and digits; splitting it is meaningless.
        if (IpAddress::isValid($normalized)) {
            return null;
        }

        $dot = strpos($normalized, '.');
        if ($dot === false || $dot === 0) {
            return null;
        }

        return substr($normalized, 0, $dot);
    }

    /**
     * The name to match with: the short form when the name is a FQDN,
     * otherwise the name itself.
     */
    public static function shortNameOrSelf(?string $hostname): ?string
    {
        return self::shortName($hostname) ?? self::normalize($hostname);
    }
}
