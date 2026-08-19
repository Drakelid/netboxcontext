<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Contracts;

use App\Models\Device;
use LibreNMS\Plugins\NetBoxContext\DTO\DeviceContext;

/**
 * Read-only NetBox context for a LibreNMS device.
 *
 * Published so other plugins — alert enrichment, customer impact, coverage
 * audits — can consume the correlation this plugin already maintains instead
 * of re-implementing device matching. Implementations must answer from the
 * local cache and must never call NetBox during a page render.
 */
interface DeviceContextProviderInterface
{
    public function forDevice(Device $device): DeviceContext;

    /** The NetBox device id a LibreNMS device is mapped to, if any. */
    public function netboxDeviceIdFor(int $deviceId): ?int;
}
