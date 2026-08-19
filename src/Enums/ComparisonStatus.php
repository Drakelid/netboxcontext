<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Enums;

enum ComparisonStatus: string
{
    case Match = 'match';
    case Mismatch = 'mismatch';
    case Unknown = 'unknown';
    case NotApplicable = 'not_applicable';

    /**
     * Text indicator. Paired with a label in the views so state is never
     * carried by colour alone.
     */
    public function indicator(): string
    {
        return match ($this) {
            self::Match => "\u{2713}",
            self::Mismatch => "\u{26A0}",
            self::Unknown => "\u{2014}",
            self::NotApplicable => "\u{2014}",
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Match => 'Match',
            self::Mismatch => 'Mismatch',
            self::Unknown => 'Unknown',
            self::NotApplicable => 'Not applicable',
        };
    }

    public function cssClass(): string
    {
        return match ($this) {
            self::Match => 'text-success',
            self::Mismatch => 'text-warning',
            default => 'text-muted',
        };
    }
}
