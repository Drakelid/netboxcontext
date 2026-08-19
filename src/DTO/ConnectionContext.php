<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

/**
 * The far end of a cable, as far as NetBox could resolve it.
 *
 * A cable does not have to end on another device interface — front and rear
 * ports, circuit terminations and patch panels are all normal — so the
 * termination type is always carried and the UI states it rather than
 * pretending every link lands on a router port.
 */
final readonly class ConnectionContext
{
    public function __construct(
        public bool $documented,
        /** dcim.interface, dcim.frontport, circuits.circuittermination, ... */
        public ?string $terminationType = null,
        public ?string $terminationTypeLabel = null,
        public ?string $remoteDevice = null,
        public ?string $remoteInterface = null,
        public ?string $remoteSite = null,
        public ?string $remoteLocation = null,
        public ?string $remoteDeviceUrl = null,
        public ?string $cableLabel = null,
        public ?string $cableStatus = null,
        public ?string $cableType = null,
        public ?string $cableUrl = null,
        /** Set when the endpoint is not a device interface. */
        public ?string $endpointDescription = null,
        public ?int $localDeviceId = null,
        public ?string $localDeviceName = null,
        public ?string $localInterfaceName = null,
    ) {
    }

    public static function none(): self
    {
        return new self(false);
    }

    /** True only when both ends are device interfaces we can name. */
    public function isInterfaceToInterface(): bool
    {
        return $this->documented
            && $this->terminationType === 'dcim.interface'
            && $this->remoteDevice !== null
            && $this->remoteInterface !== null;
    }
}
