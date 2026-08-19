<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Unit;

use LibreNMS\Plugins\NetBoxContext\Models\Setting;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

class SettingStoreTest extends TestCase
{
    public function test_stored_settings_override_the_config_defaults(): void
    {
        $store = $this->app->make(SettingStore::class);

        $this->assertSame(250, $store->int('connection.page_size'));

        $store->set('connection.page_size', 500);

        $this->assertSame(500, $store->int('connection.page_size'));
    }

    public function test_the_token_is_encrypted_at_rest(): void
    {
        $store = $this->app->make(SettingStore::class);
        $store->set('connection.token', 'super-secret-token');

        $row = Setting::query()->where('key', 'connection.token')->firstOrFail();

        $this->assertTrue($row->is_encrypted);
        $this->assertStringNotContainsString('super-secret-token', (string) $row->value);
        $this->assertSame('super-secret-token', $store->token());
    }

    public function test_the_environment_token_wins_over_the_stored_one(): void
    {
        $store = $this->app->make(SettingStore::class);
        $store->set('connection.token', 'stored-token');

        config(['netbox-context.connection.token' => 'environment-token']);
        $store->flush();

        $this->assertSame('environment-token', $store->token());
        $this->assertTrue($store->tokenComesFromEnvironment());
    }

    public function test_a_corrupt_ciphertext_reports_no_token_rather_than_throwing(): void
    {
        // What an APP_KEY change looks like from here.
        Setting::query()->create([
            'key' => 'connection.token',
            'value' => 'not-actually-encrypted',
            'is_encrypted' => true,
        ]);

        $store = $this->app->make(SettingStore::class);

        $this->assertNull($store->token());
        $this->assertFalse($store->tokenIsConfigured());
    }

    public function test_arrays_survive_the_round_trip(): void
    {
        $store = $this->app->make(SettingStore::class);
        $store->set('display.device_custom_fields', ['partner', 'service_id']);

        $this->assertSame(['partner', 'service_id'], $store->array('display.device_custom_fields'));
    }

    public function test_booleans_survive_the_round_trip(): void
    {
        $store = $this->app->make(SettingStore::class);

        $store->set('connection.verify_tls', false);
        $this->assertFalse($store->bool('connection.verify_tls', true));

        $store->set('connection.verify_tls', true);
        $this->assertTrue($store->bool('connection.verify_tls', false));
    }

    public function test_forget_removes_a_setting(): void
    {
        $store = $this->app->make(SettingStore::class);
        $store->set('connection.token', 'a-token');
        $this->assertTrue($store->tokenIsConfigured());

        $store->forget('connection.token');

        $this->assertFalse($store->tokenIsConfigured());
    }
}
