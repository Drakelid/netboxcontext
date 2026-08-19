<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Feature;

use Illuminate\Support\Facades\Http;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

/**
 * The screen an operator uses to connect NetBox.
 *
 * The connection form and the tuning form post to the same endpoint, so the
 * central risk is one form silently resetting the other's settings: unchecked
 * boxes post nothing, so without the paired hidden inputs "off" and "not on
 * this form" would be indistinguishable.
 */
class SettingsPageTest extends TestCase
{
    public function test_an_administrator_can_open_the_settings_page(): void
    {
        $this->actingAs($this->user([], ['admin']))
            ->get('/plugin/netbox-context/settings')
            ->assertOk()
            ->assertSee('NetBox connection')
            ->assertSee('NetBox URL')
            ->assertSee('Save and test');
    }

    public function test_a_viewer_cannot_open_the_settings_page(): void
    {
        $this->actingAs($this->user(['netbox-context.view']))
            ->get('/plugin/netbox-context/settings')
            ->assertForbidden();
    }

    public function test_the_settings_page_never_renders_the_token(): void
    {
        $this->app->make(SettingStore::class)->set('connection.token', 'super-secret-token');

        $this->actingAs($this->user([], ['admin']))
            ->get('/plugin/netbox-context/settings')
            ->assertOk()
            ->assertDontSee('super-secret-token');
    }

    public function test_connecting_netbox_from_the_ui_stores_the_url_and_token(): void
    {
        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/settings', [
                'connection_url' => 'https://netbox.example.net',
                'connection_token' => 'a-real-token',
                'connection_verify_tls' => '1',
                'action' => 'save',
            ])
            ->assertRedirect();

        $settings = $this->app->make(SettingStore::class);
        $settings->flush();

        $this->assertSame('https://netbox.example.net', $settings->string('connection.url'));
        $this->assertSame('a-real-token', $settings->token());
    }

    public function test_save_and_test_runs_the_connection_test_in_one_action(): void
    {
        Http::fake(['netbox.example.net/*' => Http::response(['netbox-version' => '4.1.3', 'count' => 0, 'results' => []])]);

        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/settings', [
                'connection_url' => 'https://netbox.example.net',
                'connection_token' => 'a-real-token',
                'action' => 'save_and_test',
            ])
            ->assertRedirect();

        $result = session('netbox-context-test');

        $this->assertIsArray($result);
        $this->assertTrue($result['ok']);
        $this->assertSame('4.1.3', $result['version']);
    }

    public function test_saving_the_connection_form_does_not_reset_the_other_settings(): void
    {
        // This is what the split forms could have broken: an unchecked box
        // posts nothing, so a naive save would read every absent checkbox as
        // "off" and quietly turn off matching, comparison and display options.
        $settings = $this->app->make(SettingStore::class);
        $settings->set('matching.device.short_hostname', true);
        $settings->set('display.circuits', true);
        $settings->set('sync.stale_after_minutes', 90);

        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/settings', [
                'connection_url' => 'https://netbox.example.net',
                'connection_verify_tls' => '1',
                'action' => 'save',
            ])
            ->assertRedirect();

        $settings->flush();

        $this->assertTrue($settings->bool('matching.device.short_hostname'));
        $this->assertTrue($settings->bool('display.circuits'));
        $this->assertSame(90, $settings->int('sync.stale_after_minutes'));
    }

    public function test_an_unchecked_box_on_a_submitted_form_is_still_turned_off(): void
    {
        // The other half of the same rule: the hidden 0 the views emit means a
        // box the operator actually cleared is written as false.
        $settings = $this->app->make(SettingStore::class);
        $settings->set('connection.verify_tls', true);

        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/settings', [
                'connection_url' => 'https://netbox.example.net',
                'connection_verify_tls' => '0',
                'action' => 'save',
            ])
            ->assertRedirect();

        $settings->flush();

        $this->assertFalse($settings->bool('connection.verify_tls', true));
    }

    public function test_the_status_page_tells_an_unconfigured_operator_where_to_go(): void
    {
        $this->actingAs($this->user([], ['admin']))
            ->get('/plugin/netbox-context/status')
            ->assertOk()
            ->assertSee('NetBox is not connected yet')
            ->assertSee('Connect NetBox');
    }

    public function test_a_viewer_is_told_to_ask_an_administrator(): void
    {
        $this->actingAs($this->user(['netbox-context.view']))
            ->get('/plugin/netbox-context/status')
            ->assertOk()
            ->assertSee('Ask a LibreNMS administrator');
    }

    public function test_an_invalid_url_is_rejected_before_anything_is_stored(): void
    {
        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/settings', [
                'connection_url' => 'ftp://netbox.example.net',
                'connection_token' => 'a-real-token',
            ])
            ->assertSessionHasErrors('connection_url');

        $settings = $this->app->make(SettingStore::class);
        $settings->flush();

        $this->assertNull($settings->string('connection.url'));
        // The token is not stored either: the request was rejected whole.
        $this->assertNull($settings->token());
    }
}
