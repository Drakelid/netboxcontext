<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Contracts;

use App\Models\Port;
use LibreNMS\Plugins\NetBoxContext\DTO\InterfaceContext;

interface InterfaceContextProviderInterface
{
    public function forPort(Port $port): InterfaceContext;

    /** The NetBox interface id a LibreNMS port is mapped to, if any. */
    public function netboxInterfaceIdFor(int $portId): ?int;
}
