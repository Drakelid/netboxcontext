<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Api;

use Generator;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use LibreNMS\Plugins\NetBoxContext\Exceptions\NetBoxApiException;
use LibreNMS\Plugins\NetBoxContext\Exceptions\NetBoxConfigurationException;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Support\NetBoxUrl;
use LibreNMS\Plugins\NetBoxContext\Support\Redactor;
use Throwable;

/**
 * Transport for the NetBox REST API.
 *
 * The only place in the plugin that speaks HTTP. It owns authentication,
 * pagination, retries and the rules that keep the API token from leaking:
 *
 *  - redirects are never followed automatically. A redirect to another host
 *    would hand the Authorization header to whatever answered, so cross-host
 *    redirects are refused outright and same-host ones are re-issued by hand.
 *  - request paths come from a fixed set of endpoint constants; nothing that
 *    reaches this class is derived from a browser request.
 *  - every message that escapes is scrubbed by Redactor.
 */
class NetBoxApiClient
{
    public const ENDPOINT_STATUS = '/api/status/';
    public const ENDPOINT_DEVICES = '/api/dcim/devices/';
    public const ENDPOINT_INTERFACES = '/api/dcim/interfaces/';
    public const ENDPOINT_CIRCUITS = '/api/circuits/circuits/';
    public const ENDPOINT_CIRCUIT_TERMINATIONS = '/api/circuits/circuit-terminations/';
    public const ENDPOINT_IP_ADDRESSES = '/api/ipam/ip-addresses/';

    private ?int $lastLatencyMs = null;

    private int $requestCount = 0;

    public function __construct(private readonly SettingStore $settings)
    {
    }

    public function isConfigured(): bool
    {
        try {
            $this->baseUrl();
        } catch (NetBoxConfigurationException) {
            return false;
        }

        return $this->settings->tokenIsConfigured();
    }

    /** @throws NetBoxConfigurationException */
    public function baseUrl(): string
    {
        return NetBoxUrl::normalizeBase($this->settings->string('connection.url'));
    }

    public function lastLatencyMs(): ?int
    {
        return $this->lastLatencyMs;
    }

    public function requestCount(): int
    {
        return $this->requestCount;
    }

    /**
     * A single GET against a known endpoint.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     *
     * @throws NetBoxApiException|NetBoxConfigurationException
     */
    public function get(string $endpoint, array $query = []): array
    {
        return $this->request($endpoint, $query);
    }

    /**
     * Walk every page of a list endpoint, yielding one page of results at a
     * time so a caller can chunk straight into the database.
     *
     * Paging is done with explicit limit/offset ordered by id rather than by
     * following the `next` URL NetBox returns: the plugin then never issues a
     * request to a URL it did not build itself, and a truncated or rewritten
     * `next` cannot send the token somewhere unexpected. Ordering by id keeps
     * the window stable while objects are being created underneath us.
     *
     * @param  array<string, mixed>  $query
     * @return Generator<int, array<int, array<string, mixed>>>
     *
     * @throws NetBoxApiException|NetBoxConfigurationException
     */
    public function paginate(string $endpoint, array $query = []): Generator
    {
        $limit = max(1, min(1000, $this->settings->int('connection.page_size', 250)));
        $offset = 0;
        $seen = 0;
        $count = null;

        do {
            $payload = $this->request($endpoint, $query + [
                'limit' => $limit,
                'offset' => $offset,
                'ordering' => 'id',
            ]);

            $results = $payload['results'] ?? null;
            if (! is_array($results)) {
                throw NetBoxApiException::malformed($endpoint);
            }

            if (isset($payload['count']) && is_numeric($payload['count'])) {
                $count = (int) $payload['count'];
            }

            $received = count($results);
            $seen += $received;

            if ($received > 0) {
                yield array_values($results);
            }

            // Stop on a short page as well as on the count: a NetBox that
            // omits `count` (brief mode on some versions) must still terminate.
            if ($received < $limit) {
                break;
            }

            $offset += $limit;
        } while ($count === null || $seen < $count);
    }

    /**
     * Total object count for an endpoint without fetching the objects.
     *
     * @param  array<string, mixed>  $query
     *
     * @throws NetBoxApiException|NetBoxConfigurationException
     */
    public function count(string $endpoint, array $query = []): int
    {
        $payload = $this->request($endpoint, $query + ['limit' => 1]);

        return isset($payload['count']) && is_numeric($payload['count']) ? (int) $payload['count'] : 0;
    }

    /**
     * NetBox version and capability information.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->get(self::ENDPOINT_STATUS);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     *
     * @throws NetBoxApiException|NetBoxConfigurationException
     */
    private function request(string $endpoint, array $query = []): array
    {
        $base = $this->baseUrl();
        $token = $this->settings->token();

        if ($token === null) {
            throw NetBoxConfigurationException::missingToken();
        }

        $attempts = max(1, $this->settings->int('connection.retries', 3));
        $backoffMs = max(50, $this->settings->int('connection.retry_base_ms', 250));
        $lastError = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                return $this->send($base, $endpoint, $query, $token);
            } catch (NetBoxApiException $e) {
                $lastError = $e;

                if (! $e->isRetryable() || $attempt === $attempts) {
                    throw $e;
                }

                // Honour Retry-After when NetBox sent one, otherwise back off
                // exponentially. usleep rather than sleep so a 250 ms base does
                // not become a full second.
                $waitMs = $e->retryAfter !== null
                    ? min($e->retryAfter, 60) * 1000
                    : $backoffMs * (2 ** ($attempt - 1));

                usleep($waitMs * 1000);
            }
        }

        throw $lastError ?? NetBoxApiException::transport($endpoint, 'no attempt was made');
    }

    /**
     * One HTTP exchange, including manual same-host redirect handling.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     *
     * @throws NetBoxApiException
     */
    private function send(string $base, string $endpoint, array $query, string $token): array
    {
        $url = rtrim($base, '/').$endpoint;
        $maxRedirects = max(0, $this->settings->int('connection.max_redirects', 3));
        $startedAt = microtime(true);

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $response = $this->execute($url, $query, $token, $endpoint);
            $status = $response->status();

            if ($status >= 300 && $status < 400) {
                $location = $response->header('Location');
                if ($location === '') {
                    throw new NetBoxApiException(
                        "NetBox returned a redirect without a target. Endpoint: $endpoint",
                        $status,
                        $endpoint
                    );
                }

                if (! NetBoxUrl::sameHost($base, $location)) {
                    // Following this would send the Authorization header to a
                    // host the operator never configured.
                    throw new NetBoxApiException(
                        'NetBox redirected to a different host; refusing to forward the API token. Endpoint: '.$endpoint,
                        $status,
                        $endpoint
                    );
                }

                $url = str_starts_with($location, 'http') ? $location : rtrim($base, '/').'/'.ltrim($location, '/');
                // The query is already encoded in the redirect target.
                $query = [];

                continue;
            }

            $this->lastLatencyMs = (int) round((microtime(true) - $startedAt) * 1000);

            if ($status >= 400) {
                $retryAfter = $response->header('Retry-After');

                throw NetBoxApiException::status(
                    $status,
                    $endpoint,
                    is_numeric($retryAfter) ? (int) $retryAfter : null,
                );
            }

            $decoded = json_decode($response->body(), true);
            if (! is_array($decoded)) {
                throw NetBoxApiException::malformed($endpoint);
            }

            return $decoded;
        }

        throw new NetBoxApiException(
            'NetBox exceeded the redirect limit. Endpoint: '.$endpoint,
            null,
            $endpoint
        );
    }

    /**
     * @param  array<string, mixed>  $query
     *
     * @throws NetBoxApiException
     */
    private function execute(string $url, array $query, string $token, string $endpoint): Response
    {
        $this->requestCount++;

        try {
            return Http::withHeaders([
                'Authorization' => 'Token '.$token,
                'Accept' => 'application/json',
                'User-Agent' => 'librenms-netbox-context',
            ])
                ->withOptions([
                    // Handled by hand above so the token is never replayed to
                    // another host.
                    'allow_redirects' => false,
                    'verify' => $this->settings->bool('connection.verify_tls', true),
                ])
                ->connectTimeout(max(1, $this->settings->int('connection.connect_timeout', 5)))
                ->timeout(max(1, $this->settings->int('connection.request_timeout', 30)))
                ->get($url, $query);
        } catch (Throwable $e) {
            // Connection failures, DNS failures and TLS failures all arrive
            // here; every one of them is retryable and none of them may carry
            // the token out in its message.
            throw NetBoxApiException::transport($endpoint, Redactor::scrub($e->getMessage(), [$token]), $e);
        }
    }
}
