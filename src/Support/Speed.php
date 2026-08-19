<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Support;

/**
 * Speed handling.
 *
 * The two systems disagree about units. NetBox's interface `speed` is kbit/s.
 * LibreNMS stores `ifSpeed` in bit/s and `ifHighSpeed` in Mbit/s, and ifSpeed
 * saturates at 4294967295 (2^32-1) on interfaces faster than ~4.29 Gbit/s,
 * which is exactly where an ISP's interesting interfaces live. Everything is
 * therefore normalised to bit/s, preferring ifHighSpeed when it is populated.
 */
final class Speed
{
    /** The value ifSpeed pins to once the real rate exceeds 32 bits. */
    public const IF_SPEED_SATURATION = 4294967295;

    /** NetBox kbit/s to bit/s. */
    public static function fromNetBoxKbps(int|float|string|null $kbps): ?int
    {
        if ($kbps === null || $kbps === '') {
            return null;
        }

        if (! is_numeric($kbps)) {
            return null;
        }

        $bps = (int) round(((float) $kbps) * 1000);

        return $bps > 0 ? $bps : null;
    }

    /**
     * LibreNMS observed speed in bit/s.
     *
     * ifHighSpeed wins whenever it is present and non-zero: it is the only
     * field that can express a 100G interface. ifSpeed is used otherwise, and
     * ignored entirely when it sits exactly on the 32-bit saturation value,
     * which means "at least this fast" rather than a measurement.
     */
    public static function fromLibreNms(int|float|string|null $ifSpeed, int|float|string|null $ifHighSpeed): ?int
    {
        $high = is_numeric($ifHighSpeed) ? (int) $ifHighSpeed : 0;
        if ($high > 0) {
            return $high * 1000000;
        }

        $low = is_numeric($ifSpeed) ? (int) $ifSpeed : 0;
        if ($low <= 0 || $low === self::IF_SPEED_SATURATION) {
            return null;
        }

        return $low;
    }

    /**
     * Human form. Uses decimal multiples, which is what both NetBox and
     * network vendors mean by "10G".
     */
    public static function format(?int $bps): ?string
    {
        if ($bps === null || $bps <= 0) {
            return null;
        }

        $units = [
            1000000000000 => 'Tbps',
            1000000000 => 'Gbps',
            1000000 => 'Mbps',
            1000 => 'kbps',
        ];

        foreach ($units as $divisor => $unit) {
            if ($bps >= $divisor) {
                $value = $bps / $divisor;
                $rendered = fmod($value, 1.0) === 0.0
                    ? (string) (int) $value
                    : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

                return $rendered.' '.$unit;
            }
        }

        return $bps.' bps';
    }

    /**
     * Whether two rates should be treated as the same.
     *
     * A small tolerance absorbs the rounding that survives the kbit/s to
     * Mbit/s round trip (a 2.5G interface is 2500000 kbit/s in NetBox and
     * 2500 Mbit/s in LibreNMS, but vendors are not always that tidy).
     */
    public static function equivalent(?int $left, ?int $right, float $tolerance = 0.005): bool
    {
        if ($left === null || $right === null || $left <= 0 || $right <= 0) {
            return false;
        }

        if ($left === $right) {
            return true;
        }

        $delta = abs($left - $right);

        return $delta / max($left, $right) <= $tolerance;
    }
}
