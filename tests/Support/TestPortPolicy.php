<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Support;

use App\Models\Port;
use App\Models\User;

/** Stand-in for LibreNMS's PortPolicy; see TestDevicePolicy. */
class TestPortPolicy
{
    public function view(User $user, Port $port): bool
    {
        return $user->hasPermissionTo('device.view');
    }
}
