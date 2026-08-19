<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Exceptions;

/** Another synchronisation of the same type already holds the lock. */
class SyncLockedException extends NetBoxException
{
    public static function for(string $type): self
    {
        return new self("A $type synchronisation is already running.");
    }
}
