<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Api;

use Illuminate\Support\Carbon;
use LibreNMS\Plugins\NetBoxContext\Exceptions\NetBoxException;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Support\Redactor;
use Throwable;

/**
 * The "Test connection" action.
 *
 * Answers the questions an operator actually has when context is missing: can
 * we reach it, does the token work, and can the token read the object types
 * the plugin needs. Each check is reported separately so the failure points at
 * the fix — a 403 on interfaces is a NetBox permission problem, not a
 * networking one.
 *
 * The results never include a response body or a header: a NetBox error page
 * can echo request details back, and this output is rendered in a browser.
 */
class ConnectionTester
{
    public function __construct(
        private readonly NetBoxApiClient $client,
        private readonly SettingStore $settings,
    ) {
    }

    /**
     * @return array{ok: bool, version: string|null, latency_ms: int|null, checks: array<int, array{label: string, ok: bool, detail: string}>}
     */
    public function test(): array
    {
        $checks = [];
        $version = null;

        try {
            $base = $this->client->baseUrl();
            $checks[] = ['label' => 'NetBox URL', 'ok' => true, 'detail' => $base];
        } catch (NetBoxException $e) {
            return [
                'ok' => false,
                'version' => null,
                'latency_ms' => null,
                'checks' => [['label' => 'NetBox URL', 'ok' => false, 'detail' => $e->getMessage()]],
            ];
        }

        if (! $this->settings->tokenIsConfigured()) {
            $checks[] = ['label' => 'API token', 'ok' => false, 'detail' => 'No API token is configured.'];

            return ['ok' => false, 'version' => null, 'latency_ms' => null, 'checks' => $checks];
        }

        // /api/status/ needs authentication, so a success here covers
        // reachability, TLS and the token in one exchange.
        try {
            $status = $this->client->status();
            $version = $this->versionFrom($status);

            $checks[] = ['label' => 'Reachable', 'ok' => true, 'detail' => 'NetBox answered the status endpoint.'];
            $checks[] = ['label' => 'Authentication', 'ok' => true, 'detail' => 'The API token was accepted.'];
            $checks[] = [
                'label' => 'NetBox version',
                'ok' => true,
                'detail' => $version ?? 'not reported by this NetBox version',
            ];
        } catch (Throwable $e) {
            $checks[] = [
                'label' => 'Reachable',
                'ok' => false,
                'detail' => Redactor::scrub($e->getMessage(), [$this->settings->token()]),
            ];

            return ['ok' => false, 'version' => null, 'latency_ms' => $this->client->lastLatencyMs(), 'checks' => $checks];
        }

        foreach ([
            'Device endpoint' => NetBoxApiClient::ENDPOINT_DEVICES,
            'Interface endpoint' => NetBoxApiClient::ENDPOINT_INTERFACES,
            'Circuit endpoint' => NetBoxApiClient::ENDPOINT_CIRCUITS,
            'IP address endpoint' => NetBoxApiClient::ENDPOINT_IP_ADDRESSES,
        ] as $label => $endpoint) {
            try {
                $count = $this->client->count($endpoint);
                $checks[] = ['label' => $label, 'ok' => true, 'detail' => "readable ($count objects)"];
            } catch (Throwable $e) {
                // A circuits module that is not in use is a normal, non-fatal
                // configuration; the caller decides how loudly to say so.
                $checks[] = [
                    'label' => $label,
                    'ok' => false,
                    'detail' => Redactor::scrub($e->getMessage(), [$this->settings->token()]),
                ];
            }
        }

        $required = ['Device endpoint', 'Interface endpoint'];
        $ok = true;
        foreach ($checks as $check) {
            if (! $check['ok'] && in_array($check['label'], $required, true)) {
                $ok = false;
            }
        }

        if ($version !== null) {
            // Remembered so the status page can show it without a live call.
            $this->settings->set('netbox.version', $version);
            $this->settings->set('netbox.version_checked_at', Carbon::now()->toDateTimeString());
        }

        return [
            'ok' => $ok,
            'version' => $version,
            'latency_ms' => $this->client->lastLatencyMs(),
            'checks' => $checks,
        ];
    }

    /** @param  array<string, mixed>  $status */
    private function versionFrom(array $status): ?string
    {
        foreach (['netbox-version', 'netbox_version', 'version'] as $key) {
            $value = $status[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
