<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Support;

use LibreNMS\Plugins\NetBoxContext\Exceptions\NetBoxConfigurationException;

/**
 * Validation and construction of NetBox URLs.
 *
 * The threat this guards against is an administrator (or a stored setting)
 * pointing the client somewhere unintended, and browser-supplied values ever
 * reaching the HTTP client. It deliberately does *not* block RFC1918
 * addresses: NetBox normally lives on the management network, and an SSRF
 * filter that rejects private ranges would break every real deployment. The
 * actual control is that only an authenticated plugin administrator can set
 * the base URL, and every request path is built from a fixed allowlist.
 */
final class NetBoxUrl
{
    /**
     * Normalise a configured base URL, or throw with the reason.
     *
     * @throws NetBoxConfigurationException
     */
    public static function normalizeBase(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            throw NetBoxConfigurationException::missingUrl();
        }

        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw NetBoxConfigurationException::invalidUrl('it is not an absolute URL with a scheme and host.');
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw NetBoxConfigurationException::invalidUrl("only http and https are allowed, got '$scheme'.");
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw NetBoxConfigurationException::invalidUrl('credentials embedded in the URL are not accepted.');
        }

        $host = strtolower($parts['host']);
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = rtrim($parts['path'] ?? '', '/');

        return $scheme.'://'.$host.$port.$path;
    }

    /** Host of a normalised base URL, for redirect comparison. */
    public static function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    /**
     * Whether a redirect target stays on the configured NetBox host.
     * Anything else must not receive the Authorization header.
     */
    public static function sameHost(string $base, string $target): bool
    {
        $targetHost = parse_url($target, PHP_URL_HOST);
        if (! is_string($targetHost) || $targetHost === '') {
            // A relative redirect stays on the same host by definition.
            return true;
        }

        return strtolower($targetHost) === self::host($base);
    }

    /**
     * Build the browser-facing URL for a NetBox object.
     *
     * NetBox's API `url` field points at /api/..., which is not a page a human
     * wants. The UI link is derived from the base URL and a known object path
     * instead, so nothing NetBox returns is used verbatim as a link target.
     */
    public static function objectUrl(?string $base, string $objectPath, int|string|null $id): ?string
    {
        if ($base === null || $base === '' || $id === null || $id === '') {
            return null;
        }

        $objectPath = trim($objectPath, '/');
        if (! preg_match('#^[a-z0-9/_-]+$#', $objectPath)) {
            return null;
        }

        if (! preg_match('/^\d+$/', (string) $id)) {
            return null;
        }

        return rtrim($base, '/').'/'.$objectPath.'/'.$id.'/';
    }
}
