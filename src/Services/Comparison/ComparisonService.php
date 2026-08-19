<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Comparison;

use App\Models\Device;
use App\Models\Port;
use LibreNMS\Plugins\NetBoxContext\DTO\ComparisonResult;
use LibreNMS\Plugins\NetBoxContext\Enums\ComparisonStatus;
use LibreNMS\Plugins\NetBoxContext\Enums\Severity;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxDevice;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxInterface;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Support\Hostname;
use LibreNMS\Plugins\NetBoxContext\Support\IpAddress;
use LibreNMS\Plugins\NetBoxContext\Support\Speed;
use LibreNMS\Plugins\NetBoxContext\Support\TextNormalizer;

/**
 * Compares NetBox intent against LibreNMS observation.
 *
 * Pure: it takes two objects and returns rows. No queries, no views, no
 * NetBox calls — which is what lets the whole matrix be tested directly and
 * reused by anything that later wants the same answers.
 *
 * Two rules run through all of it. A value that is missing on either side is
 * Unknown, never a mismatch: NetBox not documenting an MTU is not a
 * discrepancy. And a difference that is only formatting is a match, because a
 * panel that flags "Cisco IOS" against "IOS" every day stops being read.
 */
class ComparisonService
{
    public function __construct(private readonly SettingStore $settings)
    {
    }

    /**
     * @return array<int, ComparisonResult>
     */
    public function compareDevice(Device $device, NetBoxDevice $netbox): array
    {
        $results = [];

        $results[] = $this->compareHostname($device, $netbox);

        if ($this->settings->bool('comparison.compare_device_ip', true)) {
            $results[] = $this->compareManagementIp($device, $netbox);
        }

        if ($this->settings->bool('comparison.compare_device_serial', true)) {
            $results[] = $this->compareSerial($device, $netbox);
        }

        if ($this->settings->bool('comparison.compare_device_model', true)) {
            $results[] = $this->compareModel($device, $netbox);
        }

        if ($this->settings->bool('comparison.compare_device_platform', true)) {
            $results[] = $this->comparePlatform($device, $netbox);
        }

        return array_values(array_filter($results));
    }

    /**
     * @return array<int, ComparisonResult>
     */
    public function compareInterface(Port $port, NetBoxInterface $netbox): array
    {
        $results = [];

        if ($this->settings->bool('comparison.compare_speed', true)) {
            $results[] = $this->compareSpeed($port, $netbox);
        }

        if ($this->settings->bool('comparison.compare_mtu', true)) {
            $results[] = $this->compareMtu($port, $netbox);
        }

        if ($this->settings->bool('comparison.compare_description', true)) {
            $results[] = $this->compareDescription($port, $netbox);
        }

        if ($this->settings->bool('comparison.compare_admin_state', true)) {
            $results[] = $this->compareAdminState($port, $netbox);
        }

        return array_values(array_filter($results));
    }

    private function compareHostname(Device $device, NetBoxDevice $netbox): ComparisonResult
    {
        $libre = Hostname::normalize($device->hostname);
        $net = $netbox->name_normalized ?? Hostname::normalize($netbox->name);

        if ($libre === null || $net === null) {
            return ComparisonResult::unknown('Hostname', $netbox->name, $device->hostname);
        }

        if ($libre === $net) {
            return ComparisonResult::match('Hostname', $netbox->name, $device->hostname);
        }

        // One side holding the FQDN and the other the short name is a
        // documentation convention, not a discrepancy worth an alarm.
        if (Hostname::shortNameOrSelf($libre) === Hostname::shortNameOrSelf($net)) {
            return new ComparisonResult(
                'Hostname',
                $netbox->name,
                $device->hostname,
                ComparisonStatus::Match,
                Severity::Info,
                'The two systems record the same host with different domain qualification.',
            );
        }

        return ComparisonResult::mismatch(
            'Hostname',
            $netbox->name,
            $device->hostname,
            'NetBox and LibreNMS record different names for this device.',
        );
    }

    private function compareManagementIp(Device $device, NetBoxDevice $netbox): ComparisonResult
    {
        $libre = IpAddress::canonical($device->overwrite_ip ?: $device->ip)
            ?? IpAddress::canonical($device->hostname);

        $candidates = array_values(array_filter([$netbox->primary_ip4, $netbox->primary_ip6, $netbox->oob_ip]));
        $display = $netbox->primary_ip4_cidr ?? $netbox->primary_ip4 ?? $netbox->primary_ip6_cidr ?? $netbox->primary_ip6;

        if ($libre === null || $candidates === []) {
            return ComparisonResult::unknown('Management IP', $display, $libre);
        }

        foreach ($candidates as $candidate) {
            if (IpAddress::equals($candidate, $libre)) {
                return ComparisonResult::match('Management IP', $display, $libre);
            }
        }

        return ComparisonResult::mismatch(
            'Management IP',
            $display,
            $libre,
            'LibreNMS polls an address that is not the primary or out-of-band IP in NetBox.',
        );
    }

    private function compareSerial(Device $device, NetBoxDevice $netbox): ComparisonResult
    {
        $libre = TextNormalizer::identifier($device->serial);
        $net = TextNormalizer::identifier($netbox->serial);

        if ($libre === null || $net === null) {
            return ComparisonResult::unknown('Serial number', $netbox->serial, $device->serial);
        }

        return $libre === $net
            ? ComparisonResult::match('Serial number', $netbox->serial, $device->serial)
            : ComparisonResult::mismatch(
                'Serial number',
                $netbox->serial,
                $device->serial,
                'The serial LibreNMS read from the device differs from the one documented in NetBox.',
            );
    }

    private function compareModel(Device $device, NetBoxDevice $netbox): ComparisonResult
    {
        $libre = $device->hardware;
        $net = $netbox->device_type;

        if ($libre === null || $libre === '' || $net === null || $net === '') {
            return ComparisonResult::unknown('Hardware model', $net, $libre);
        }

        if (TextNormalizer::modelsCompatible($libre, $net)) {
            return ComparisonResult::match('Hardware model', $net, $libre);
        }

        // Manufacturer prefixes are the usual difference; try again without.
        $withoutManufacturer = $netbox->manufacturer === null
            ? $libre
            : trim(str_ireplace($netbox->manufacturer, '', $libre));

        if (TextNormalizer::modelsCompatible($withoutManufacturer, $net)) {
            return ComparisonResult::match('Hardware model', $net, $libre);
        }

        return ComparisonResult::mismatch(
            'Hardware model',
            $net,
            $libre,
            'The hardware LibreNMS discovered does not look like the device type documented in NetBox.',
            Severity::Notice,
        );
    }

    private function comparePlatform(Device $device, NetBoxDevice $netbox): ComparisonResult
    {
        $libre = $device->os;
        $net = $netbox->platform;

        if ($libre === null || $libre === '' || $net === null || $net === '') {
            return ComparisonResult::unknown('Platform', $net, $libre);
        }

        if (TextNormalizer::modelsCompatible($libre, $net)) {
            return ComparisonResult::match('Platform', $net, $libre);
        }

        return ComparisonResult::mismatch(
            'Platform',
            $net,
            $libre,
            'NetBox documents a different platform than the OS LibreNMS detected.',
            Severity::Notice,
        );
    }

    private function compareSpeed(Port $port, NetBoxInterface $netbox): ComparisonResult
    {
        $libreBps = Speed::fromLibreNms($port->ifSpeed, $port->ifHighSpeed);
        $netBps = $netbox->speed;

        $libreDisplay = Speed::format($libreBps);
        $netDisplay = Speed::format($netBps);

        if ($netBps === null || $libreBps === null) {
            return ComparisonResult::unknown(
                'Speed',
                $netDisplay,
                $libreDisplay,
                $netBps === null
                    ? 'NetBox does not record a configured speed for this interface.'
                    : 'LibreNMS has not observed a usable speed for this interface.',
            );
        }

        return Speed::equivalent($libreBps, $netBps)
            ? ComparisonResult::match('Speed', $netDisplay, $libreDisplay)
            : ComparisonResult::mismatch(
                'Speed',
                $netDisplay,
                $libreDisplay,
                'The interface is not running at the speed NetBox documents.',
            );
    }

    private function compareMtu(Port $port, NetBoxInterface $netbox): ComparisonResult
    {
        $libre = is_numeric($port->ifMtu) ? (int) $port->ifMtu : null;
        $net = $netbox->mtu;

        // A zero MTU is LibreNMS saying "not read", not an interface with no MTU.
        if ($libre !== null && $libre <= 0) {
            $libre = null;
        }

        if ($libre === null || $net === null) {
            return ComparisonResult::unknown('MTU', $net === null ? null : (string) $net, $libre === null ? null : (string) $libre);
        }

        return $libre === $net
            ? ComparisonResult::match('MTU', (string) $net, (string) $libre)
            : ComparisonResult::mismatch(
                'MTU',
                (string) $net,
                (string) $libre,
                'The configured MTU does not match the one documented in NetBox.',
            );
    }

    private function compareDescription(Port $port, NetBoxInterface $netbox): ComparisonResult
    {
        $trim = $this->settings->bool('comparison.description_trim', true);
        $collapse = $this->settings->bool('comparison.description_collapse_whitespace', true);
        $caseInsensitive = $this->settings->bool('comparison.description_case_insensitive', false);

        $libreRaw = is_string($port->ifAlias) ? $port->ifAlias : null;
        $netRaw = $netbox->description;

        $libre = TextNormalizer::description($libreRaw, $trim, $collapse, $caseInsensitive);
        $net = TextNormalizer::description($netRaw, $trim, $collapse, $caseInsensitive);

        if ($libre === null && $net === null) {
            return ComparisonResult::unknown('Description', $netRaw, $libreRaw, 'Neither system records a description.');
        }

        if ($libre === null || $net === null) {
            return ComparisonResult::unknown(
                'Description',
                $netRaw,
                $libreRaw,
                $net === null
                    ? 'The interface is not described in NetBox.'
                    : 'The interface has no description on the device.',
            );
        }

        return $libre === $net
            ? ComparisonResult::match('Description', $netRaw, $libreRaw)
            : ComparisonResult::mismatch(
                'Description',
                $netRaw,
                $libreRaw,
                'The interface description on the device differs from NetBox.',
                Severity::Notice,
            );
    }

    /**
     * Administrative intent only.
     *
     * NetBox's `enabled` is intent, and the observation to compare it against
     * is ifAdminStatus. ifOperStatus is deliberately not used: an interface
     * that is admin up and oper down is an outage, which LibreNMS already
     * alerts on, not a documentation discrepancy.
     */
    private function compareAdminState(Port $port, NetBoxInterface $netbox): ComparisonResult
    {
        $net = $netbox->enabled;
        $adminStatus = $this->statusString($port->ifAdminStatus);

        $libre = match ($adminStatus) {
            'up' => true,
            'down' => false,
            default => null,
        };

        $netDisplay = $net === null ? null : ($net ? 'Enabled' : 'Disabled');
        $libreDisplay = $libre === null ? null : ($libre ? 'Enabled' : 'Disabled');

        if ($net === null || $libre === null) {
            return ComparisonResult::unknown('Admin state', $netDisplay, $libreDisplay);
        }

        if ($net === $libre) {
            return ComparisonResult::match('Admin state', $netDisplay, $libreDisplay);
        }

        return ComparisonResult::mismatch(
            'Admin state',
            $netDisplay,
            $libreDisplay,
            $net
                ? 'NetBox expects this interface to be in service, but it is administratively down.'
                : 'The interface is administratively up although NetBox has it disabled.',
            Severity::Notice,
        );
    }

    /** LibreNMS casts these to an enum on current versions and a string on older ones. */
    private function statusString(mixed $status): ?string
    {
        if ($status === null) {
            return null;
        }

        if (is_string($status)) {
            return strtolower(trim($status));
        }

        if ($status instanceof \BackedEnum) {
            return strtolower((string) $status->value);
        }

        if ($status instanceof \UnitEnum) {
            return strtolower($status->name);
        }

        return null;
    }
}
