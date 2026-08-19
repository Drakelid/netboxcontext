<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Enums;

enum MappingState: string
{
    case Matched = 'matched';
    case Unmatched = 'unmatched';
    case Ambiguous = 'ambiguous';
    case Manual = 'manual';
    case Stale = 'stale';

    public function label(): string
    {
        return match ($this) {
            self::Matched => 'Matched',
            self::Unmatched => 'Not documented',
            self::Ambiguous => 'Ambiguous',
            self::Manual => 'Manual mapping',
            self::Stale => 'Stale',
        };
    }

    /** Whether the mapping points at a NetBox object that should be displayed. */
    public function isResolved(): bool
    {
        return $this === self::Matched || $this === self::Manual;
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Matched, self::Manual => 'label-success',
            self::Ambiguous => 'label-warning',
            self::Stale => 'label-warning',
            self::Unmatched => 'label-default',
        };
    }
}
