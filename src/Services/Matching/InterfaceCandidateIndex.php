<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Matching;

use Illuminate\Support\Facades\DB;

/**
 * The NetBox interfaces of one device, indexed by name for O(1) lookup.
 *
 * Matching a device's ports is a hash join, not a nested scan: the index is
 * built once per device from a single indexed query, and each port costs two
 * array lookups. On a chassis with 800 ports that is 800 lookups rather than
 * 640,000 comparisons.
 */
final class InterfaceCandidateIndex
{
    /** @var array<string, array<int, array{id: int, name: string|null}>> */
    private array $byName = [];

    /** @var array<string, array<int, array{id: int, name: string|null}>> */
    private array $byCanonical = [];

    /** @var array<int, true> */
    private array $ids = [];

    private function __construct(public readonly int $netboxDeviceId)
    {
    }

    public static function forDevice(int $netboxDeviceId): self
    {
        $index = new self($netboxDeviceId);

        $rows = DB::table('netbox_context_interfaces')
            ->where('netbox_device_id', $netboxDeviceId)
            ->get(['netbox_interface_id', 'name', 'name_normalized', 'name_canonical']);

        foreach ($rows as $row) {
            $entry = ['id' => (int) $row->netbox_interface_id, 'name' => $row->name];
            $index->ids[(int) $row->netbox_interface_id] = true;

            if (is_string($row->name_normalized) && $row->name_normalized !== '') {
                $index->byName[$row->name_normalized][] = $entry;
            }

            if (is_string($row->name_canonical) && $row->name_canonical !== '') {
                $index->byCanonical[$row->name_canonical][] = $entry;
            }
        }

        return $index;
    }

    /** @return array<int, array{id: int, name: string|null}> */
    public function byExactName(?string $normalizedName): array
    {
        return $normalizedName === null ? [] : ($this->byName[$normalizedName] ?? []);
    }

    /** @return array<int, array{id: int, name: string|null}> */
    public function byCanonicalName(?string $canonicalName): array
    {
        return $canonicalName === null ? [] : ($this->byCanonical[$canonicalName] ?? []);
    }

    public function has(int $netboxInterfaceId): bool
    {
        return isset($this->ids[$netboxInterfaceId]);
    }

    public function count(): int
    {
        return count($this->ids);
    }
}
