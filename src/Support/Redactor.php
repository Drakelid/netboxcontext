<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Support;

/**
 * Keeps secrets out of logs, exceptions and rendered pages.
 *
 * Everything the plugin logs about a request goes through here. The token is
 * matched both as a bare value and inside an Authorization header, because the
 * two leak through different paths (our own messages, and library exceptions
 * that helpfully include the request headers).
 */
final class Redactor
{
    public const MASK = '[redacted]';

    /**
     * Replace known secret values and anything that looks like a NetBox token
     * header with the mask.
     *
     * @param  array<int, string|null>  $secrets
     */
    public static function scrub(string $text, array $secrets = []): string
    {
        foreach ($secrets as $secret) {
            if (is_string($secret) && strlen($secret) >= 8) {
                $text = str_replace($secret, self::MASK, $text);
            }
        }

        // Authorization: Token abcdef... / Bearer abcdef...
        $text = (string) preg_replace(
            '/(Authorization\s*[:=]\s*)(Token|Bearer)\s+\S+/i',
            '$1$2 '.self::MASK,
            $text
        );

        // token=... in a query string or an array dump.
        return (string) preg_replace(
            '/(["\']?(?:api_?token|token)["\']?\s*[:=]>?\s*["\']?)([A-Za-z0-9._\-]{8,})/i',
            '$1'.self::MASK,
            $text
        );
    }

    /**
     * A display form that proves a token is configured without disclosing it.
     * Never returns any part of the secret.
     */
    public static function mask(?string $secret): string
    {
        return $secret === null || $secret === ''
            ? 'not configured'
            : str_repeat("\u{2022}", 16).' configured';
    }
}
