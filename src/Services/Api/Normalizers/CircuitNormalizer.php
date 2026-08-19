<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers;

use LibreNMS\Plugins\NetBoxContext\DTO\NetBoxCircuitDto;
use LibreNMS\Plugins\NetBoxContext\Support\NetBoxUrl;

class CircuitNormalizer
{
    public function __construct(private readonly ?string $baseUrl = null)
    {
    }

    /** @param  array<string, mixed>  $payload */
    public function normalize(array $payload): ?NetBoxCircuitDto
    {
        $id = FieldReader::int($payload, 'id');
        if ($id === null) {
            return null;
        }

        return new NetBoxCircuitDto(
            netboxCircuitId: $id,
            cid: FieldReader::string($payload, 'cid', 255),
            provider: FieldReader::nestedName($payload, 'provider'),
            circuitType: FieldReader::nestedName($payload, 'type'),
            status: FieldReader::choice($payload, 'status'),
            tenantName: FieldReader::nestedName($payload, 'tenant'),
            commitRate: FieldReader::int($payload, 'commit_rate'),
            description: FieldReader::string($payload, 'description', 512),
            terminations: $this->terminations($payload),
            netboxUrl: NetBoxUrl::objectUrl($this->baseUrl, 'circuits/circuits', $id),
            netboxLastUpdatedAt: FieldReader::lastUpdated($payload),
        );
    }

    /**
     * Termination summaries.
     *
     * NetBox exposes these as `termination_a`/`termination_z` on the circuit
     * itself in some versions and only through the terminations endpoint in
     * others, so both shapes are accepted and an absent one is simply omitted.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function terminations(array $payload): array
    {
        $terminations = [];

        foreach (['termination_a' => 'A', 'termination_z' => 'Z'] as $key => $side) {
            $termination = FieldReader::object($payload, $key);
            if ($termination === []) {
                continue;
            }

            $terminations[] = [
                'side' => $side,
                'site' => FieldReader::nestedName($termination, 'site'),
                'provider_network' => FieldReader::nestedName($termination, 'provider_network'),
                'description' => FieldReader::string($termination, 'description', 255),
            ];
        }

        return $terminations;
    }
}
