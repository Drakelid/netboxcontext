<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxDevice;

/**
 * Everything the device overview panel needs, resolved server-side.
 *
 * The view does no lookups and makes no decisions: it renders what is here.
 * That is what keeps a NetBox outage, a missing mapping or an unexpected null
 * out of the LibreNMS page render path.
 */
final readonly class DeviceContext
{
    /**
     * @param  array<int, ComparisonResult>  $comparisons
     * @param  array<int, array{key: string, label: string, value: string, url: string|null}>  $customFields
     * @param  array<int, array{id: int, label: string}>  $candidates
     * @param  array<string, string|null>  $diagnostics
     */
    public function __construct(
        public int $deviceId,
        public MappingState $state,
        public ?NetBoxDevice $netboxDevice,
        public CacheFreshness $freshness,
        public array $comparisons = [],
        public array $customFields = [],
        public array $candidates = [],
        public array $diagnostics = [],
        public ?string $matchReason = null,
        public ?int $matchConfidence = null,
        public ?string $matchMethodLabel = null,
        public ?string $netboxUrl = null,
        public ?string $error = null,
        /**
         * The device's documented cabling. Empty whenever there is no matched
         * NetBox device, so the view needs no separate "do we have a match?"
         * test before rendering the section.
         */
        public ConnectionList $connections = new ConnectionList(),
        /**
         * How the documented cabling compares with what LibreNMS discovered.
         * Unavailable rather than empty when the comparison could not run.
         */
        public TopologyDriftReport $drift = new TopologyDriftReport(),
    ) {
    }

    public static function unavailable(int $deviceId, CacheFreshness $freshness, string $error): self
    {
        return new self($deviceId, MappingState::Unmatched, null, $freshness, error: $error);
    }

    public function hasNetBoxDevice(): bool
    {
        return $this->netboxDevice !== null;
    }

    public function hasConnections(): bool
    {
        return ! $this->connections->isEmpty();
    }

    /** Only worth a panel section when there is something to show. */
    public function hasDrift(): bool
    {
        return $this->drift->available && ! $this->drift->isEmpty();
    }

    /** @return array<int, ComparisonResult> */
    public function mismatches(): array
    {
        return array_values(array_filter($this->comparisons, static fn (ComparisonResult $r): bool => $r->isMismatch()));
    }
}
