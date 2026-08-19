<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers;

/**
 * Defensive readers for NetBox JSON.
 *
 * NetBox renames and re-nests fields between releases (device_role became
 * role in 3.6, for one), and any nested object can be null when the operator
 * has not filled it in. Every read of raw API data goes through these, so a
 * schema difference produces a missing value rather than a fatal.
 */
final class FieldReader
{
    /** @param  array<string, mixed>  $payload */
    public static function string(array $payload, string $key, ?int $maxLength = null): ?string
    {
        $value = $payload[$key] ?? null;

        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        return $maxLength !== null ? mb_substr($value, 0, $maxLength) : $value;
    }

    /** @param  array<string, mixed>  $payload */
    public static function int(array $payload, string $key): ?int
    {
        $value = $payload[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /** @param  array<string, mixed>  $payload */
    public static function bool(array $payload, string $key): ?bool
    {
        $value = $payload[$key] ?? null;

        return is_bool($value) ? $value : null;
    }

    /**
     * A nested object, or an empty array when it is null or of the wrong type.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function object(array $payload, string $key): array
    {
        $value = $payload[$key] ?? null;

        return is_array($value) && ! array_is_list($value) ? $value : [];
    }

    /**
     * A list, or an empty list when it is null or of the wrong type.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, mixed>
     */
    public static function list(array $payload, string $key): array
    {
        $value = $payload[$key] ?? null;

        return is_array($value) ? array_values($value) : [];
    }

    /**
     * The human name of a nested object, trying the keys NetBox actually uses
     * in the order that gives the most useful label.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function nestedName(array $payload, string $key, string ...$fallbackKeys): ?string
    {
        foreach ([$key, ...$fallbackKeys] as $candidate) {
            $object = self::object($payload, $candidate);
            if ($object === []) {
                continue;
            }

            foreach (['name', 'display', 'label', 'model', 'value'] as $field) {
                $value = self::string($object, $field);
                if ($value !== null) {
                    return $value;
                }
            }
        }

        return null;
    }

    /**
     * The id of a nested object.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function nestedId(array $payload, string $key, string ...$fallbackKeys): ?int
    {
        foreach ([$key, ...$fallbackKeys] as $candidate) {
            $id = self::int(self::object($payload, $candidate), 'id');
            if ($id !== null) {
                return $id;
            }
        }

        return null;
    }

    /**
     * A choice field: {"value": "active", "label": "Active"}. Older or brief
     * payloads send a bare string instead.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function choice(array $payload, string $key): ?string
    {
        $value = $payload[$key] ?? null;

        if (is_string($value)) {
            return trim($value) === '' ? null : trim($value);
        }

        if (is_array($value)) {
            return self::string($value, 'label') ?? self::string($value, 'value');
        }

        return null;
    }

    /**
     * Tag names.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, string>
     */
    public static function tags(array $payload): array
    {
        $tags = [];

        foreach (self::list($payload, 'tags') as $tag) {
            if (is_string($tag)) {
                $tags[] = $tag;
            } elseif (is_array($tag)) {
                $name = self::string($tag, 'name') ?? self::string($tag, 'display') ?? self::string($tag, 'slug');
                if ($name !== null) {
                    $tags[] = $name;
                }
            }
        }

        return $tags;
    }

    /**
     * Custom fields, with nulls dropped so the cache does not store a row of
     * empty keys for every object.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function customFields(array $payload): array
    {
        $fields = self::object($payload, 'custom_fields');
        $kept = [];

        foreach ($fields as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $kept[(string) $key] = $value;
        }

        return $kept;
    }

    /**
     * NetBox's `last_updated`, kept as a string for the cache column.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function lastUpdated(array $payload): ?string
    {
        $value = self::string($payload, 'last_updated');
        if ($value === null) {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : date('Y-m-d H:i:s', $timestamp);
    }
}
