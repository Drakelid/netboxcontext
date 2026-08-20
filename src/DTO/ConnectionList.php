<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

/**
 * Every cabled interface of one device, as NetBox documents it.
 *
 * Carries the counts as well as the rows because the panel has to be able to
 * say "showing 100 of 384" honestly. A chassis switch has far more cabled
 * ports than belong on an overview page, and silently showing the first
 * hundred would be a lie of omission.
 */
final readonly class ConnectionList
{
    /** @param  array<int, ConnectionContext>  $connections */
    public function __construct(
        public array $connections = [],
        public int $total = 0,
        public bool $truncated = false,
    ) {
    }

    public static function empty(): self
    {
        return new self();
    }

    public function isEmpty(): bool
    {
        return $this->connections === [];
    }

    public function shown(): int
    {
        return count($this->connections);
    }

    /** Connections whose far end NetBox resolved to a real device interface. */
    public function toDevices(): int
    {
        return count(array_filter(
            $this->connections,
            static fn (ConnectionContext $c): bool => $c->isInterfaceToInterface(),
        ));
    }
}
