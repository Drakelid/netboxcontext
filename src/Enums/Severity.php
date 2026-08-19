<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Enums;

/**
 * How loudly a comparison result should be presented.
 *
 * Deliberately conservative: a documentation difference is not an outage, and
 * a panel that shouts at every cosmetic mismatch stops being read.
 */
enum Severity: string
{
    case Info = 'info';
    case Notice = 'notice';
    case Warning = 'warning';

    public function cssClass(): string
    {
        return match ($this) {
            self::Info => 'text-muted',
            self::Notice => 'text-info',
            self::Warning => 'text-warning',
        };
    }
}
