<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Enums;

/**
 * The verdict on one link: does the cable NetBox documents match the
 * neighbour LibreNMS actually discovered?
 *
 * The categories are deliberately asymmetric, because the evidence is. A
 * neighbour LibreNMS has seen is proof a link exists; LibreNMS *not* seeing a
 * neighbour proves almost nothing — LLDP and CDP only reveal peers that speak
 * them, and a perfectly correct cable to a server, a firewall with discovery
 * disabled or an unmonitored device produces silence. So "discovered but not
 * documented" is a warning and "documented but not discovered" is only a
 * notice, and anything the plugin cannot actually judge is NotComparable
 * rather than being counted as drift.
 */
enum DriftState: string
{
    /** Both systems describe the same far end. */
    case Match = 'match';

    /** Both describe a far end, and they disagree. The finding that matters. */
    case WrongNeighbour = 'wrong_neighbour';

    /** LibreNMS discovered a neighbour NetBox has no cable for. */
    case NotDocumented = 'not_documented';

    /** NetBox documents a cable LibreNMS has not discovered. */
    case NotDiscovered = 'not_discovered';

    /** Not enough resolved mapping on one side to make a judgement. */
    case NotComparable = 'not_comparable';

    public function label(): string
    {
        return match ($this) {
            self::Match => 'Match',
            self::WrongNeighbour => 'Wrong neighbour',
            self::NotDocumented => 'Not in NetBox',
            self::NotDiscovered => 'Not discovered',
            self::NotComparable => 'Not comparable',
        };
    }

    /**
     * Text indicator. Always shown beside the label so state is never carried
     * by colour alone.
     */
    public function indicator(): string
    {
        return match ($this) {
            self::Match => "\u{2713}",
            self::WrongNeighbour, self::NotDocumented => "\u{26A0}",
            self::NotDiscovered, self::NotComparable => "\u{2014}",
        };
    }

    public function severity(): Severity
    {
        return match ($this) {
            self::WrongNeighbour, self::NotDocumented => Severity::Warning,
            self::NotDiscovered => Severity::Notice,
            self::Match, self::NotComparable => Severity::Info,
        };
    }

    public function cssClass(): string
    {
        return match ($this) {
            self::Match => 'text-success',
            self::WrongNeighbour, self::NotDocumented => 'text-warning',
            self::NotDiscovered => 'text-info',
            self::NotComparable => 'text-muted',
        };
    }

    /** Whether this finding is worth an engineer's attention. */
    public function isDrift(): bool
    {
        return $this === self::WrongNeighbour
            || $this === self::NotDocumented
            || $this === self::NotDiscovered;
    }

    /** Why this state does not necessarily mean someone made a mistake. */
    public function caveat(): ?string
    {
        return match ($this) {
            self::NotDiscovered => 'LibreNMS only discovers neighbours that run LLDP or CDP, '
                .'so a correct cable to a server, an unmonitored device or a host with discovery '
                .'disabled looks the same as a missing one.',
            self::NotComparable => 'The far end could not be identified on both sides — typically a '
                .'neighbour LibreNMS does not monitor whose name does not resolve to the NetBox '
                .'device either — so there is nothing to compare.',
            default => null,
        };
    }
}
