<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

use LibreNMS\Plugins\NetBoxContext\Enums\DriftState;

/**
 * Every link finding for one device, plus what the comparison could not reach.
 *
 * `uncomparedInterfaces` is the honest part. A device whose ports are mostly
 * unmapped can produce a clean-looking report that means nothing, so the count
 * of cabled NetBox interfaces that had no resolved LibreNMS port travels with
 * the findings and the UI states it. A report is only as good as its coverage.
 */
final readonly class TopologyDriftReport
{
    /** @param  array<int, TopologyDrift>  $findings */
    public function __construct(
        public array $findings = [],
        public int $uncomparedInterfaces = 0,
        public bool $available = true,
        public ?string $unavailableReason = null,
    ) {
    }

    public static function empty(): self
    {
        return new self();
    }

    /**
     * LibreNMS cannot answer at all — normally because link discovery has
     * never run, or the device is not matched to NetBox.
     */
    public static function unavailable(string $reason): self
    {
        return new self(available: false, unavailableReason: $reason);
    }

    public function isEmpty(): bool
    {
        return $this->findings === [];
    }

    /** @return array<int, TopologyDrift> */
    public function drift(): array
    {
        return array_values(array_filter(
            $this->findings,
            static fn (TopologyDrift $f): bool => $f->isDrift(),
        ));
    }

    public function hasDrift(): bool
    {
        return $this->drift() !== [];
    }

    /**
     * The rows to display for a given filter.
     *
     * With no filter that means findings worth attention — agreement is
     * reported as a count in the summary, not as rows nobody reads. The choice
     * lives here rather than in a Blade template so both the device panel and
     * the topology page narrow identically, and so `summary()` keeps counting
     * against the full set.
     *
     * @return array<int, TopologyDrift>
     */
    public function findingsFor(?DriftState $state = null): array
    {
        if ($state === null) {
            return $this->drift();
        }

        return array_values(array_filter(
            $this->findings,
            static fn (TopologyDrift $f): bool => $f->state === $state,
        ));
    }

    public function countOf(DriftState $state): int
    {
        return count(array_filter(
            $this->findings,
            static fn (TopologyDrift $f): bool => $f->state === $state,
        ));
    }

    /** Links both systems describe identically. */
    public function agreed(): int
    {
        return $this->countOf(DriftState::Match);
    }

    /** Links that were actually judged, ignoring the ones we could not. */
    public function compared(): int
    {
        return count(array_filter(
            $this->findings,
            static fn (TopologyDrift $f): bool => $f->state !== DriftState::NotComparable,
        ));
    }

    /**
     * A one-line verdict for a panel heading. Null when there is nothing to
     * say, so the caller can omit the line entirely.
     */
    public function summary(): ?string
    {
        $compared = $this->compared();
        if ($compared === 0) {
            return null;
        }

        return $this->agreed().' of '.$compared.' comparable links agree with NetBox';
    }
}
