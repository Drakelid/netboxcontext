<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\DTO;

use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Enums\MatchMethod;

/**
 * The outcome of one matching attempt.
 *
 * An ambiguous result carries its candidates so the administrative UI can
 * offer the choice without re-running the matcher, and so the reason shown to
 * an engineer names the actual competing objects.
 */
final readonly class MatchResult
{
    /** @param  array<int, array{id: int, label: string}>  $candidates */
    private function __construct(
        public MappingState $state,
        public ?int $netboxId,
        public ?MatchMethod $method,
        public ?int $confidence,
        public string $reason,
        public array $candidates = [],
    ) {
    }

    public static function matched(int $netboxId, MatchMethod $method, int $confidence, string $reason): self
    {
        return new self(
            $method === MatchMethod::Manual ? MappingState::Manual : MappingState::Matched,
            $netboxId,
            $method,
            $confidence,
            $reason,
        );
    }

    /** @param  array<int, array{id: int, label: string}>  $candidates */
    public static function ambiguous(string $reason, array $candidates): self
    {
        return new self(MappingState::Ambiguous, null, null, null, $reason, $candidates);
    }

    public static function unmatched(string $reason): self
    {
        return new self(MappingState::Unmatched, null, null, null, $reason);
    }

    public function isResolved(): bool
    {
        return $this->state->isResolved() && $this->netboxId !== null;
    }

    /**
     * Attributes for the mapping row.
     *
     * `candidates_json` is returned as an array, not as JSON: the mapping
     * models cast that column, and handing a cast attribute an already-encoded
     * string would encode it a second time.
     *
     * @return array<string, mixed>
     */
    public function toMappingAttributes(): array
    {
        return [
            'state' => $this->state->value,
            'match_method' => $this->method?->value,
            'match_confidence' => $this->confidence,
            'match_reason' => mb_substr($this->reason, 0, 500),
            'candidates_json' => $this->candidates === [] ? null : $this->candidates,
        ];
    }
}
