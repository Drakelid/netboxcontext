<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Enums;

/**
 * How a mapping was established.
 *
 * The order of the cases is the order the matchers try them, and it is also
 * the order documented in the README. Confidence values are configuration, not
 * part of the enum, because operators tune them.
 */
enum MatchMethod: string
{
    case Manual = 'manual';
    case Persisted = 'persisted';
    case ExactHostname = 'exact_hostname';
    case PrimaryIp = 'primary_ip';
    case ShortHostname = 'short_hostname';
    case Serial = 'serial';
    case ExactName = 'exact_name';
    case NormalizedName = 'normalized_name';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual mapping',
            self::Persisted => 'Previously verified mapping',
            self::ExactHostname => 'Exact hostname',
            self::PrimaryIp => 'Primary IP address',
            self::ShortHostname => 'Unique short hostname',
            self::Serial => 'Serial number',
            self::ExactName => 'Exact interface name',
            self::NormalizedName => 'Normalised interface name',
        };
    }

    /** Default confidence, overridable through configuration. */
    public function defaultConfidence(): int
    {
        return match ($this) {
            self::Manual, self::Persisted => 100,
            self::ExactHostname, self::ExactName => 95,
            self::PrimaryIp => 90,
            self::NormalizedName => 85,
            self::ShortHostname => 80,
            self::Serial => 75,
        };
    }
}
