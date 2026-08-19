<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use LibreNMS\Plugins\NetBoxContext\Models\Setting;

/**
 * Resolves plugin settings.
 *
 * Precedence, highest first:
 *   1. environment (for the URL and token only — an operator who sets those in
 *      the environment wants the environment to win, and a database restore
 *      into another environment must not carry credentials with it)
 *   2. the plugin's own settings table
 *   3. config/netbox-context.php
 *
 * Values are read once per request and cached in memory: a device page asks
 * for a dozen settings and none of them should be a query.
 */
class SettingStore
{
    /** Keys whose stored value is encrypted and never returned to a browser. */
    public const SECRET_KEYS = ['connection.token'];

    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    /** @var array<string, mixed> */
    private array $resolved = [];

    /**
     * Resolve a setting.
     *
     * Config is consulted before the caller's default, not after: a default
     * passed at a call site is a last resort, and if it won, every value in
     * config/netbox-context.php would be dead.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->resolved)) {
            return $this->resolved[$key];
        }

        $value = $this->resolve($key) ?? config('netbox-context.'.$key);

        return $this->resolved[$key] = $value ?? $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key, $default);

        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function string(string $key, ?string $default = null): ?string
    {
        $value = $this->get($key, $default);

        if (is_string($value)) {
            $value = trim($value);

            return $value === '' ? null : $value;
        }

        return is_scalar($value) ? (string) $value : $default;
    }

    /** @return array<array-key, mixed> */
    public function array(string $key, array $default = []): array
    {
        $value = $this->get($key, $default);

        return is_array($value) ? $value : $default;
    }

    /**
     * The NetBox API token.
     *
     * Environment first, then the encrypted settings row. Callers must not log
     * or echo the return value; Support\Redactor exists for anything that
     * needs to mention it.
     */
    public function token(): ?string
    {
        $env = config('netbox-context.connection.token');
        if (is_string($env) && trim($env) !== '') {
            return trim($env);
        }

        $stored = $this->storedRaw('connection.token');
        if (! is_string($stored) || $stored === '') {
            return null;
        }

        try {
            $decrypted = Crypt::decryptString($stored);
        } catch (DecryptException) {
            // Usually APP_KEY changed. Say so without echoing the ciphertext.
            Log::warning('netbox-context: stored NetBox token could not be decrypted; re-enter it in plugin settings.');

            return null;
        }

        return $decrypted === '' ? null : $decrypted;
    }

    public function tokenIsConfigured(): bool
    {
        return $this->token() !== null;
    }

    public function tokenComesFromEnvironment(): bool
    {
        $env = config('netbox-context.connection.token');

        return is_string($env) && trim($env) !== '';
    }

    /**
     * Store a value, encrypting it when the key is a secret.
     *
     * A write before the migrations have run is reported, not fatal: the
     * connection test records the NetBox version through here, and a
     * diagnostic command must not die trying to cache a detail.
     */
    public function set(string $key, mixed $value): void
    {
        $encrypted = in_array($key, self::SECRET_KEYS, true);

        try {
            Setting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $encrypted && is_string($value) ? Crypt::encryptString($value) : $this->encode($value),
                    'is_encrypted' => $encrypted,
                ],
            );
        } catch (QueryException) {
            Log::warning('netbox-context: could not store setting; the plugin tables are missing. Run: php artisan migrate --force');
        }

        $this->flush();
    }

    public function forget(string $key): void
    {
        try {
            Setting::query()->where('key', $key)->delete();
        } catch (QueryException) {
            // Nothing stored means nothing to forget.
        }

        $this->flush();
    }

    /** @param  array<string, mixed>  $values */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value);
        }
    }

    public function flush(): void
    {
        $this->stored = null;
        $this->resolved = [];
    }

    private function resolve(string $key): mixed
    {
        // The connection URL and token are the only settings the environment
        // may override; everything else is operational tuning that belongs to
        // whoever is looking at the settings page.
        if ($key === 'connection.url') {
            $env = config('netbox-context.connection.url');
            if (is_string($env) && trim($env) !== '') {
                return trim($env);
            }
        }

        if ($key === 'connection.token') {
            return $this->token();
        }

        $stored = $this->storedRaw($key);

        return $stored === null ? null : $this->decode($stored);
    }

    private function storedRaw(string $key): ?string
    {
        $stored = $this->stored ??= $this->loadStored();
        $value = $stored[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /** @return array<string, mixed> */
    private function loadStored(): array
    {
        try {
            return Setting::query()->pluck('value', 'key')->all();
        } catch (QueryException) {
            // Not migrated yet, which is normal during `lnms plugin:add`.
            return [];
        }
    }

    private function encode(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_array($value) ? (string) json_encode($value) : (string) $value;
    }

    private function decode(string $value): mixed
    {
        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '[') || str_starts_with($value, '{')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return $value;
    }
}
