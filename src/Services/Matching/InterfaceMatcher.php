<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Matching;

use App\Models\Port;
use LibreNMS\Plugins\NetBoxContext\DTO\MatchResult;
use LibreNMS\Plugins\NetBoxContext\Enums\MatchMethod;
use LibreNMS\Plugins\NetBoxContext\Models\InterfaceMapping;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;

/**
 * Decides which NetBox interface a LibreNMS port is.
 *
 * Always scoped to one device: the parent device mapping must already be
 * resolved, and candidates come only from that NetBox device. Matching across
 * devices is never attempted, however similar two names look.
 *
 * Order:
 *   1. manual or locked mapping
 *   2. persisted mapping, if the interface is still on this device
 *   3. exact name        (ifName == NetBox interface name, case-insensitive)
 *   4. canonical name    (Te1/1/1 == TenGigabitEthernet1/1/1), when enabled
 *
 * Descriptions are never used as a matching signal. Two uplinks routinely
 * carry the same description, and a port mapped by description would attribute
 * one circuit's context to another.
 */
class InterfaceMatcher
{
    public function __construct(
        private readonly SettingStore $settings,
        private readonly InterfaceNameNormalizer $names,
    ) {
    }

    /**
     * Match one port against a prepared index.
     *
     * @param  InterfaceCandidateIndex  $index  candidates from the port's NetBox device
     */
    public function match(Port $port, InterfaceCandidateIndex $index, ?InterfaceMapping $existing = null): MatchResult
    {
        if ($existing !== null && $existing->isProtected() && $existing->netbox_interface_id !== null) {
            return MatchResult::matched(
                $existing->netbox_interface_id,
                MatchMethod::Manual,
                $this->confidence(MatchMethod::Manual),
                $existing->is_locked && ! $existing->is_manual
                    ? 'Mapping is locked and will not be changed automatically.'
                    : 'Mapping was set manually by an administrator.',
            );
        }

        if ($existing?->netbox_interface_id !== null && $index->has($existing->netbox_interface_id)) {
            return MatchResult::matched(
                $existing->netbox_interface_id,
                MatchMethod::Persisted,
                $this->confidence(MatchMethod::Persisted),
                'Previously established mapping, re-verified against the NetBox cache.',
            );
        }

        $name = $this->portName($port);
        if ($name === null) {
            return MatchResult::unmatched('The LibreNMS port has no usable interface name to match on.');
        }

        if ($this->settings->bool('matching.interface.exact_name', true)) {
            $candidates = $index->byExactName($this->names->normalize($name));
            $result = $this->fromCandidates(
                $candidates,
                MatchMethod::ExactName,
                "LibreNMS interface '$name' matches the NetBox interface name exactly.",
                "the name '$name'",
            );

            if ($result !== null) {
                return $result;
            }
        }

        if ($this->settings->bool('matching.interface.normalized_name', true)) {
            $canonical = $this->names->canonical($name);
            $candidates = $index->byCanonicalName($canonical);

            $result = $this->fromCandidates(
                $candidates,
                MatchMethod::NormalizedName,
                "LibreNMS interface '$name' matches a NetBox interface after vendor name normalisation.",
                "the normalised name '$canonical'",
            );

            if ($result !== null) {
                return $result;
            }
        }

        return MatchResult::unmatched(
            "'$name' is not documented on the mapped NetBox device (".$index->count().' interfaces checked).'
        );
    }

    /** Convenience path for a single port, e.g. an admin re-match action. */
    public function matchPort(Port $port, int $netboxDeviceId, ?InterfaceMapping $existing = null): MatchResult
    {
        return $this->match($port, InterfaceCandidateIndex::forDevice($netboxDeviceId), $existing);
    }

    /**
     * The name to match on.
     *
     * ifName is what NetBox documentation is written against. ifDescr is the
     * fallback for platforms where LibreNMS has no ifName at all.
     */
    public function portName(Port $port): ?string
    {
        foreach ([$port->ifName, $port->ifDescr] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }

    /**
     * @param  array<int, array{id: int, name: string|null}>  $candidates
     */
    private function fromCandidates(array $candidates, MatchMethod $method, string $reason, string $criterion): ?MatchResult
    {
        if (count($candidates) === 1) {
            return MatchResult::matched(
                $candidates[0]['id'],
                $method,
                $this->confidence($method),
                $reason,
            );
        }

        if (count($candidates) > 1) {
            return MatchResult::ambiguous(
                "More than one NetBox interface on this device matches $criterion. Choose the right one manually.",
                array_map(
                    static fn (array $candidate): array => [
                        'id' => $candidate['id'],
                        'label' => $candidate['name'] ?? ('NetBox interface '.$candidate['id']),
                    ],
                    $candidates,
                ),
            );
        }

        return null;
    }

    private function confidence(MatchMethod $method): int
    {
        return $this->settings->int('matching.confidence.'.$method->value, $method->defaultConfidence());
    }
}
