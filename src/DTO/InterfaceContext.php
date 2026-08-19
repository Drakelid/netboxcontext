<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxCircuit;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxInterface;

final readonly class InterfaceContext
{
    /**
     * @param  array<int, ComparisonResult>  $comparisons
     * @param  array<int, array{key: string, label: string, value: string, url: string|null}>  $customFields
     * @param  array<int, array{id: int, label: string}>  $candidates
     * @param  array<string, string|null>  $diagnostics
     * @param  array<int, string>  $taggedVlans
     * @param  array<int, string>  $ipAddresses
     */
    public function __construct(
        public int $portId,
        public int $deviceId,
        public MappingState $state,
        public ?NetBoxInterface $netboxInterface,
        public CacheFreshness $freshness,
        public ConnectionContext $connection,
        public ?NetBoxCircuit $circuit = null,
        public array $comparisons = [],
        public array $customFields = [],
        public array $candidates = [],
        public array $diagnostics = [],
        public array $taggedVlans = [],
        public array $ipAddresses = [],
        public ?string $untaggedVlan = null,
        public ?string $vrf = null,
        public ?string $speedDisplay = null,
        public ?string $matchReason = null,
        public ?int $matchConfidence = null,
        public ?string $matchMethodLabel = null,
        public ?string $netboxUrl = null,
        /** Set when the device itself has no NetBox mapping. */
        public bool $deviceUnmatched = false,
        public bool $taggedVlansTruncated = false,
        public ?string $error = null,
    ) {
    }

    public static function unavailable(int $portId, int $deviceId, CacheFreshness $freshness, string $error): self
    {
        return new self(
            $portId,
            $deviceId,
            MappingState::Unmatched,
            null,
            $freshness,
            ConnectionContext::none(),
            error: $error,
        );
    }

    public function hasNetBoxInterface(): bool
    {
        return $this->netboxInterface !== null;
    }

    /** @return array<int, ComparisonResult> */
    public function mismatches(): array
    {
        return array_values(array_filter($this->comparisons, static fn (ComparisonResult $r): bool => $r->isMismatch()));
    }
}
