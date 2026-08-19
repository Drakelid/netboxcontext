<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Exceptions;

/** The plugin is not configured well enough to talk to NetBox at all. */
class NetBoxConfigurationException extends NetBoxException
{
    public static function missingUrl(): self
    {
        return new self('NetBox URL is not configured.');
    }

    public static function missingToken(): self
    {
        return new self('NetBox API token is not configured.');
    }

    public static function invalidUrl(string $reason): self
    {
        return new self('NetBox URL rejected: '.$reason);
    }
}
