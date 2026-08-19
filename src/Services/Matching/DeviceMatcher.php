<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Matching;

use App\Models\Device;
use Illuminate\Support\Collection;
use LibreNMS\Plugins\NetBoxContext\DTO\MatchResult;
use LibreNMS\Plugins\NetBoxContext\Enums\MatchMethod;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxDevice;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Support\Hostname;
use LibreNMS\Plugins\NetBoxContext\Support\IpAddress;

/**
 * Decides which NetBox device a LibreNMS device is.
 *
 * The order is fixed and each step is strict about uniqueness:
 *
 *   1. manual or locked mapping   — an operator decision, never overridden
 *   2. persisted mapping          — the previous answer, re-verified
 *   3. exact hostname             — LibreNMS hostname == NetBox name
 *   4. primary IP                 — management address == primary IPv4/IPv6
 *   5. unique short hostname      — sw01 == sw01.example.net, only if unique
 *   6. serial number              — off by default
 *
 * When a step finds more than one candidate the result is ambiguous and the
 * matcher stops. It does not fall through to a weaker signal and it never
 * picks one: a wrong device mapping is worse than no mapping, because it makes
 * the comparison panel confidently wrong.
 */
class DeviceMatcher
{
    public function __construct(private readonly SettingStore $settings)
    {
    }

    public function match(Device $device, ?DeviceMapping $existing = null): MatchResult
    {
        // 1. Operator decisions win outright.
        if ($existing !== null && $existing->isProtected() && $existing->netbox_device_id !== null) {
            return MatchResult::matched(
                $existing->netbox_device_id,
                MatchMethod::Manual,
                $this->confidence(MatchMethod::Manual),
                $existing->is_locked && ! $existing->is_manual
                    ? 'Mapping is locked and will not be changed automatically.'
                    : 'Mapping was set manually by an administrator.',
            );
        }

        // 2. A previous automatic answer, kept as long as the object is still
        //    in the cache. Re-deriving it every run would be wasted work and
        //    would make the mapping flap when NetBox is briefly inconsistent.
        if ($existing?->netbox_device_id !== null) {
            $stillExists = NetBoxDevice::query()
                ->where('netbox_device_id', $existing->netbox_device_id)
                ->exists();

            if ($stillExists) {
                return MatchResult::matched(
                    $existing->netbox_device_id,
                    MatchMethod::Persisted,
                    $this->confidence(MatchMethod::Persisted),
                    'Previously established mapping, re-verified against the NetBox cache.',
                );
            }
        }

        $hostname = Hostname::normalize($device->hostname);

        // 3. Exact hostname.
        if ($this->enabled('matching.device.hostname') && $hostname !== null) {
            $result = $this->byColumn('name_normalized', $hostname, MatchMethod::ExactHostname,
                "LibreNMS hostname '$hostname' matches the NetBox device name exactly.");
            if ($result !== null) {
                return $result;
            }
        }

        // 4. Management address against the primary IPs.
        if ($this->enabled('matching.device.primary_ip')) {
            $result = $this->byIp($device);
            if ($result !== null) {
                return $result;
            }
        }

        // 5. Short hostname, only when it identifies exactly one NetBox device.
        if ($this->enabled('matching.device.short_hostname')) {
            $short = Hostname::shortNameOrSelf($device->hostname);
            if ($short !== null) {
                $result = $this->byShortName($short);
                if ($result !== null) {
                    return $result;
                }
            }
        }

        // 6. Serial number. Off by default: vendors reuse serial formats, and
        //    LibreNMS reads whatever the agent reports.
        if ($this->enabled('matching.device.serial')) {
            $serial = trim((string) $device->serial);
            if ($serial !== '') {
                $result = $this->byColumn('serial', $serial, MatchMethod::Serial,
                    "Serial number '$serial' matches a single NetBox device.");
                if ($result !== null) {
                    return $result;
                }
            }
        }

        return MatchResult::unmatched($this->unmatchedReason($device));
    }

    /**
     * Diagnostics shown next to "not matched", so an engineer can see what was
     * actually looked for rather than guessing.
     *
     * @return array<string, string|null>
     */
    public function diagnostics(Device $device): array
    {
        return [
            'Hostname checked' => Hostname::normalize($device->hostname),
            'Short hostname checked' => Hostname::shortName($device->hostname),
            'Management IP checked' => $this->managementAddresses($device)[0] ?? null,
            'Serial checked' => $this->enabled('matching.device.serial')
                ? (trim((string) $device->serial) ?: null)
                : null,
        ];
    }

    private function byColumn(string $column, string $value, MatchMethod $method, string $reason): ?MatchResult
    {
        $matches = NetBoxDevice::query()
            ->where($column, $value)
            ->limit(5)
            ->get(['netbox_device_id', 'name', 'site_name']);

        return $this->fromCandidates($matches, $method, $reason, "$column = '$value'");
    }

    private function byIp(Device $device): ?MatchResult
    {
        foreach ($this->managementAddresses($device) as $address) {
            $matches = NetBoxDevice::query()
                ->where(function ($query) use ($address): void {
                    $query->where('primary_ip4', $address)->orWhere('primary_ip6', $address);
                })
                ->limit(5)
                ->get(['netbox_device_id', 'name', 'site_name']);

            $result = $this->fromCandidates(
                $matches,
                MatchMethod::PrimaryIp,
                "LibreNMS management address $address matches the NetBox primary IP.",
                "primary IP $address",
            );

            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    private function byShortName(string $short): ?MatchResult
    {
        // Both a NetBox device recorded short and one recorded as an FQDN are
        // legitimate answers, so both columns are considered — but the union
        // still has to identify exactly one device.
        $matches = NetBoxDevice::query()
            ->where(function ($query) use ($short): void {
                $query->where('short_name_normalized', $short)->orWhere('name_normalized', $short);
            })
            ->limit(5)
            ->get(['netbox_device_id', 'name', 'site_name']);

        return $this->fromCandidates(
            $matches,
            MatchMethod::ShortHostname,
            "Short hostname '$short' identifies exactly one NetBox device.",
            "short hostname '$short'",
        );
    }

    /**
     * @param  Collection<int, NetBoxDevice>  $matches
     */
    private function fromCandidates(Collection $matches, MatchMethod $method, string $reason, string $criterion): ?MatchResult
    {
        if ($matches->count() === 1) {
            /** @var NetBoxDevice $match */
            $match = $matches->first();

            return MatchResult::matched(
                (int) $match->netbox_device_id,
                $method,
                $this->confidence($method),
                $reason,
            );
        }

        if ($matches->count() > 1) {
            return MatchResult::ambiguous(
                "More than one NetBox device matches on $criterion. Choose the right one manually.",
                $matches->map(fn (NetBoxDevice $device): array => [
                    'id' => (int) $device->netbox_device_id,
                    'label' => $this->candidateLabel($device),
                ])->all(),
            );
        }

        return null;
    }

    private function candidateLabel(NetBoxDevice $device): string
    {
        $label = (string) ($device->name ?? ('NetBox device '.$device->netbox_device_id));

        return $device->site_name === null ? $label : $label.' ('.$device->site_name.')';
    }

    /**
     * Addresses that identify this device, most authoritative first. DNS is
     * never consulted: a name that resolves somewhere is not evidence of
     * identity.
     *
     * @return array<int, string>
     */
    private function managementAddresses(Device $device): array
    {
        $candidates = [
            $device->overwrite_ip ?? null,
            $device->ip ?? null,
            $device->hostname ?? null,
        ];

        $addresses = [];
        foreach ($candidates as $candidate) {
            $canonical = IpAddress::canonical(is_string($candidate) ? $candidate : null);
            if ($canonical !== null && ! in_array($canonical, $addresses, true)) {
                $addresses[] = $canonical;
            }
        }

        return $addresses;
    }

    private function unmatchedReason(Device $device): string
    {
        $hostname = Hostname::normalize($device->hostname) ?? '(none)';
        $ip = $this->managementAddresses($device)[0] ?? '(none)';

        return "No NetBox device matched hostname '$hostname' or management address $ip.";
    }

    private function enabled(string $key): bool
    {
        return $this->settings->bool($key, true);
    }

    private function confidence(MatchMethod $method): int
    {
        return $this->settings->int('matching.confidence.'.$method->value, $method->defaultConfidence());
    }
}
