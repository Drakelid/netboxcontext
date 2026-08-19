<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Support;

/**
 * Text comparison helpers for the comparison engine.
 *
 * The aim is to suppress differences that carry no meaning — trailing spaces,
 * a doubled space, "Cisco Systems" against "Cisco" — without ever suppressing
 * a difference that does. Nothing here removes words or truncates; it only
 * normalises separators and case.
 */
final class TextNormalizer
{
    /** Comparison form for a free-text field, under the configured rules. */
    public static function description(?string $value, bool $trim, bool $collapseWhitespace, bool $caseInsensitive): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($trim) {
            $value = trim($value);
        }

        if ($collapseWhitespace) {
            $value = (string) preg_replace('/\s+/', ' ', $value);
        }

        if ($value === '') {
            return null;
        }

        return $caseInsensitive ? mb_strtolower($value) : $value;
    }

    /**
     * Comparison form for identifiers such as serial numbers: case and
     * surrounding whitespace are noise, everything else is significant.
     */
    public static function identifier(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : mb_strtolower($value);
    }

    /**
     * Comparison form for hardware and platform names.
     *
     * LibreNMS reports what SNMP says ("Cisco C9300L-24P-4G"), NetBox holds
     * what the operator typed ("C9300L-24P-4G"). Separators and case are
     * dropped so those two are recognisably the same string; the decision that
     * one *contains* the other is left to the caller.
     */
    public static function model(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = mb_strtolower(trim($value));
        $value = (string) preg_replace('/[\s_\-\/]+/', '', $value);

        return $value === '' ? null : $value;
    }

    /**
     * Whether two model or platform strings are compatible: equal, or one
     * clearly a subset of the other, which is the usual shape of the
     * difference between an SNMP string and a catalogue entry.
     */
    public static function modelsCompatible(?string $left, ?string $right): bool
    {
        $left = self::model($left);
        $right = self::model($right);

        if ($left === null || $right === null) {
            return false;
        }

        if ($left === $right) {
            return true;
        }

        // Require a meaningful overlap: "ios" inside "ios-xe" is a real
        // relationship, "c9" inside anything is not.
        $shorter = strlen($left) <= strlen($right) ? $left : $right;
        $longer = $shorter === $left ? $right : $left;

        return strlen($shorter) >= 4 && str_contains($longer, $shorter);
    }
}
