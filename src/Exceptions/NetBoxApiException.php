<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Exceptions;

use Throwable;

/**
 * A request to NetBox failed.
 *
 * Carries the HTTP status where there was one so callers can distinguish
 * "your token is wrong" (permanent, stop) from "NetBox is busy" (retryable).
 */
class NetBoxApiException extends NetBoxException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?string $endpoint = null,
        ?Throwable $previous = null,
        /** Seconds NetBox asked us to wait, from a Retry-After header. */
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $status ?? 0, $previous);
    }

    public static function status(int $status, string $endpoint, ?int $retryAfter = null): self
    {
        $message = match (true) {
            $status === 401 => 'NetBox rejected the API token (401 Unauthorized).',
            $status === 403 => 'The API token lacks read permission for this object type (403 Forbidden).',
            $status === 404 => 'NetBox endpoint not found (404). The NetBox version may not expose it.',
            $status === 429 => 'NetBox is rate limiting the plugin (429 Too Many Requests).',
            $status >= 500 => "NetBox returned a server error ($status).",
            default => "NetBox returned an unexpected status ($status).",
        };

        return new self($message.' Endpoint: '.$endpoint, $status, $endpoint, null, $retryAfter);
    }

    public static function transport(string $endpoint, string $reason, ?Throwable $previous = null): self
    {
        return new self("Could not reach NetBox: $reason. Endpoint: $endpoint", null, $endpoint, $previous);
    }

    public static function malformed(string $endpoint): self
    {
        return new self('NetBox returned a response that is not valid JSON. Endpoint: '.$endpoint, null, $endpoint);
    }

    /** Whether retrying the same request could plausibly succeed. */
    public function isRetryable(): bool
    {
        return $this->status === null || $this->status === 429 || $this->status >= 500;
    }
}
