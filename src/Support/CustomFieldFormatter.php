<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Support;

/**
 * Renders NetBox custom field values as plain text.
 *
 * Custom fields are operator-defined, so their values arrive as any JSON type
 * — including nested objects for object-reference fields. Everything is
 * reduced to a scalar string here and escaped in the view; nothing NetBox
 * returns is ever treated as markup.
 */
final class CustomFieldFormatter
{
    /**
     * @param  array<string, mixed>  $customFields
     * @param  array<int, string>  $allowed  empty means every field
     * @return array<int, array{key: string, label: string, value: string, url: string|null}>
     */
    public static function prepare(array $customFields, array $allowed = []): array
    {
        $rows = [];

        foreach ($customFields as $key => $raw) {
            if ($allowed !== [] && ! in_array($key, $allowed, true)) {
                continue;
            }

            $value = self::format($raw);
            if ($value === null) {
                continue;
            }

            $rows[] = [
                'key' => (string) $key,
                'label' => self::label((string) $key),
                'value' => $value,
                'url' => self::safeUrl($raw),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return $rows;
    }

    /** Null means "nothing worth showing" — the view skips the row entirely. */
    public static function format(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_string($value)) {
            return trim($value) === '' ? null : trim($value);
        }

        if (is_array($value)) {
            // Object reference: NetBox nests {id, url, display, name, ...}.
            if (isset($value['display']) && is_scalar($value['display'])) {
                return (string) $value['display'];
            }

            if (isset($value['label']) && is_scalar($value['label'])) {
                return (string) $value['label'];
            }

            if (isset($value['name']) && is_scalar($value['name'])) {
                return (string) $value['name'];
            }

            if (isset($value['value']) && is_scalar($value['value'])) {
                return (string) $value['value'];
            }

            $parts = [];
            foreach ($value as $item) {
                $formatted = self::format($item);
                if ($formatted !== null) {
                    $parts[] = $formatted;
                }
            }

            return $parts === [] ? null : implode(', ', $parts);
        }

        return null;
    }

    /**
     * A link, but only for a value that is itself an http(s) URL. NetBox URL
     * custom fields are free text, so anything else — javascript:, data: — is
     * dropped rather than rendered as a link.
     */
    public static function safeUrl(mixed $value): ?string
    {
        $candidate = null;

        if (is_string($value)) {
            $candidate = trim($value);
        } elseif (is_array($value) && isset($value['url']) && is_string($value['url'])) {
            $candidate = trim($value['url']);
        }

        if ($candidate === null || $candidate === '') {
            return null;
        }

        $scheme = strtolower((string) parse_url($candidate, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $candidate : null;
    }

    /** service_id -> Service ID, partner -> Partner. */
    public static function label(string $key): string
    {
        $label = str_replace(['_', '-'], ' ', $key);
        $label = ucfirst(trim($label));

        return (string) preg_replace_callback(
            '/\b(id|ip|vlan|vrf|mtu|sla|asn|po)\b/i',
            static fn (array $m): string => strtoupper($m[1]),
            $label
        );
    }
}
