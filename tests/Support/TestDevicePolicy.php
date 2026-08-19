<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Support;

use App\Models\Device;
use App\Models\User;

/**
 * Stand-in for LibreNMS's DevicePolicy.
 *
 * The device overview hook defers to `can('view', $device)` precisely so a
 * user who cannot see a device in LibreNMS cannot see its NetBox context
 * either. The standalone application has no such policy, so this reproduces
 * the decision from a granted permission and lets the tests assert both
 * outcomes.
 */
class TestDevicePolicy
{
    public function view(User $user, Device $device): bool
    {
        return $user->hasPermissionTo('device.view');
    }
}
