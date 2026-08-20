<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

use LibreNMS\Plugins\NetBoxContext\Enums\DriftState;
use LibreNMS\Plugins\NetBoxContext\Enums\Severity;

/**
 * One link, as NetBox documents it and as LibreNMS discovered it.
 *
 * Both sides are carried in their display form even when they agree, because
 * the useful question on a drift page is not only "is this wrong?" but "wrong
 * how?" — and an engineer reading a wrong-neighbour finding needs to see the
 * two answers side by side to know which one to trust.
 */
final readonly class TopologyDrift
{
    public function __construct(
        public DriftState $state,
        /** The LibreNMS port this finding is about. */
        public int $portId,
        public ?string $portName,
        public int $deviceId,
        public ?string $deviceName = null,
        /** NetBox's answer. */
        public ?string $netboxRemoteDevice = null,
        public ?string $netboxRemoteInterface = null,
        public ?int $netboxRemoteLibrenmsDeviceId = null,
        /** LibreNMS's answer. */
        public ?string $discoveredRemoteDevice = null,
        public ?string $discoveredRemoteInterface = null,
        public ?int $discoveredRemoteDeviceId = null,
        /** lldp, cdp, ospf, ... — whichever protocol reported the neighbour. */
        public ?string $protocol = null,
        /** Plain-language statement of what differs. */
        public ?string $reason = null,
    ) {
    }

    public function severity(): Severity
    {
        return $this->state->severity();
    }

    public function isDrift(): bool
    {
        return $this->state->isDrift();
    }

    /** NetBox's far end on one line, or null when NetBox documents none. */
    public function netboxSummary(): ?string
    {
        if ($this->netboxRemoteDevice === null) {
            return null;
        }

        return $this->netboxRemoteInterface === null
            ? $this->netboxRemoteDevice
            : $this->netboxRemoteDevice.' / '.$this->netboxRemoteInterface;
    }

    /** LibreNMS's far end on one line, or null when nothing was discovered. */
    public function discoveredSummary(): ?string
    {
        if ($this->discoveredRemoteDevice === null) {
            return null;
        }

        return $this->discoveredRemoteInterface === null
            ? $this->discoveredRemoteDevice
            : $this->discoveredRemoteDevice.' / '.$this->discoveredRemoteInterface;
    }
}
