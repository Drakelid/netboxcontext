<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Enums;

enum SyncType: string
{
    case Devices = 'devices';
    case Interfaces = 'interfaces';
    case Circuits = 'circuits';
    case Full = 'full';

    public function label(): string
    {
        return match ($this) {
            self::Devices => 'Devices',
            self::Interfaces => 'Interfaces',
            self::Circuits => 'Circuits',
            self::Full => 'Full',
        };
    }
}
