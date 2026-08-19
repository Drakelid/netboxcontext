<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Feature;

use Illuminate\Support\Facades\Http;
use LibreNMS\Plugins\NetBoxContext\Enums\MappingState;
use LibreNMS\Plugins\NetBoxContext\Models\DeviceMapping;
use LibreNMS\Plugins\NetBoxContext\Models\InterfaceMapping;
use LibreNMS\Plugins\NetBoxContext\NetBoxContextServiceProvider;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

class AdminRoutesTest extends TestCase
{
    public function test_every_route_requires_authentication(): void
    {
        $this->get('/plugin/netbox-context/status')->assertRedirect('/login');
        $this->post('/plugin/netbox-context/settings')->assertRedirect('/login');
    }

    public function test_a_user_without_the_view_ability_is_refused(): void
    {
        $this->actingAs($this->user([]))
            ->get('/plugin/netbox-context/status')
            ->assertForbidden();
    }

    public function test_a_viewer_can_read_the_status_page_but_not_change_anything(): void
    {
        $viewer = $this->user(['netbox-context.view']);

        $this->actingAs($viewer)->get('/plugin/netbox-context/status')->assertOk();
        $this->actingAs($viewer)->post('/plugin/netbox-context/settings')->assertForbidden();
        $this->actingAs($viewer)->post('/plugin/netbox-context/sync')->assertForbidden();
    }

    public function test_librenms_plugin_administrators_inherit_the_admin_ability(): void
    {
        $this->actingAs($this->user(['plugin.admin']))
            ->post('/plugin/netbox-context/settings', ['connection_url' => 'https://netbox.example'])
            ->assertRedirect();

        $this->assertSame('https://netbox.example', $this->app->make(SettingStore::class)->string('connection.url'));
    }

    public function test_an_admin_role_inherits_every_ability(): void
    {
        $this->actingAs($this->user([], ['admin']))
            ->get('/plugin/netbox-context/status')
            ->assertOk();
    }

    public function test_a_disabled_plugin_exposes_nothing(): void
    {
        $this->plugins->setEnabled(NetBoxContextServiceProvider::PLUGIN_NAME, false);

        $this->actingAs($this->user([], ['admin']))
            ->get('/plugin/netbox-context/status')
            ->assertNotFound();
    }

    public function test_an_empty_token_field_keeps_the_stored_token(): void
    {
        $settings = $this->app->make(SettingStore::class);
        $settings->set('connection.token', 'existing-token');

        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/settings', [
                'connection_url' => 'https://netbox.example',
                'connection_token' => '',
            ])
            ->assertRedirect();

        $settings->flush();
        $this->assertSame('existing-token', $settings->token());
    }

    public function test_a_supplied_token_replaces_the_stored_one(): void
    {
        $settings = $this->app->make(SettingStore::class);
        $settings->set('connection.token', 'existing-token');

        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/settings', ['connection_token' => 'replacement-token'])
            ->assertRedirect();

        $settings->flush();
        $this->assertSame('replacement-token', $settings->token());
    }

    public function test_removing_the_token_is_a_deliberate_separate_action(): void
    {
        $settings = $this->app->make(SettingStore::class);
        $settings->set('connection.token', 'existing-token');

        $this->actingAs($this->user([], ['admin']))
            ->delete('/plugin/netbox-context/settings/token')
            ->assertRedirect();

        $settings->flush();
        $this->assertNull($settings->token());
    }

    public function test_an_invalid_netbox_url_is_rejected_with_a_reason(): void
    {
        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/settings', ['connection_url' => 'ftp://netbox.example'])
            ->assertSessionHasErrors('connection_url');
    }

    public function test_numeric_settings_are_clamped_to_their_range(): void
    {
        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/settings', ['connection_request_timeout' => 100000]);

        $this->assertSame(300, $this->app->make(SettingStore::class)->int('connection.request_timeout'));
    }

    public function test_an_administrator_can_set_a_manual_device_mapping(): void
    {
        $device = $this->device();
        $this->netboxDevice(['netbox_device_id' => 1001]);

        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/mappings/devices/'.$device->device_id, ['netbox_device_id' => 1001])
            ->assertRedirect();

        $mapping = DeviceMapping::query()->where('device_id', $device->device_id)->firstOrFail();

        $this->assertSame(1001, $mapping->netbox_device_id);
        $this->assertTrue($mapping->is_manual);
        $this->assertSame(MappingState::Manual, $mapping->state());
    }

    public function test_a_manual_mapping_to_an_unknown_netbox_device_is_refused(): void
    {
        $device = $this->device();

        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/mappings/devices/'.$device->device_id, ['netbox_device_id' => 4242])
            ->assertSessionHasErrors('netbox_device_id');

        $this->assertSame(0, DeviceMapping::query()->count());
    }

    public function test_an_interface_cannot_be_mapped_to_another_devices_netbox_object(): void
    {
        $device = $this->device();
        $port = $this->port($device);

        $this->netboxDevice(['netbox_device_id' => 1001]);
        // Interface 5001 belongs to NetBox device 2002, not 1001.
        $this->netboxInterface(['netbox_interface_id' => 5001, 'netbox_device_id' => 2002]);

        DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'netbox_device_id' => 1001,
            'state' => MappingState::Matched->value,
        ]);

        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/mappings/interfaces/'.$port->port_id, ['netbox_interface_id' => 5001])
            ->assertSessionHasErrors('netbox_interface_id');

        $this->assertSame(0, InterfaceMapping::query()->count());
    }

    public function test_clearing_a_manual_mapping_restores_automatic_matching(): void
    {
        $device = $this->device(['hostname' => 'sw01.example.net']);
        $this->netboxDevice(['netbox_device_id' => 1001]);

        DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'netbox_device_id' => 4242,
            'state' => MappingState::Manual->value,
            'is_manual' => true,
        ]);

        $this->actingAs($this->user([], ['admin']))
            ->delete('/plugin/netbox-context/mappings/devices/'.$device->device_id)
            ->assertRedirect();

        $mapping = DeviceMapping::query()->where('device_id', $device->device_id)->firstOrFail();

        $this->assertFalse($mapping->is_manual);
        $this->assertSame(1001, $mapping->netbox_device_id);
    }

    public function test_the_status_page_never_shows_the_token(): void
    {
        $this->app->make(SettingStore::class)->set('connection.token', 'super-secret-token');

        $this->actingAs($this->user([], ['admin']))
            ->get('/plugin/netbox-context/status')
            ->assertOk()
            ->assertDontSee('super-secret-token')
            ->assertSee('configured');
    }

    public function test_the_connection_test_reports_its_findings_without_leaking_the_token(): void
    {
        $settings = $this->app->make(SettingStore::class);
        $settings->set('connection.url', 'https://netbox.example');
        $settings->set('connection.token', 'super-secret-token');

        Http::fake(['netbox.example/*' => Http::response(['netbox-version' => '4.1.3', 'count' => 3, 'results' => []])]);

        $this->actingAs($this->user([], ['admin']))
            ->post('/plugin/netbox-context/settings/test')
            ->assertRedirect();

        $result = session('netbox-context-test');

        $this->assertTrue($result['ok']);
        $this->assertSame('4.1.3', $result['version']);
        $this->assertStringNotContainsString('super-secret-token', (string) json_encode($result));
    }

    public function test_mapping_pages_render_for_a_viewer(): void
    {
        $device = $this->device();
        $this->netboxDevice(['netbox_device_id' => 1001]);

        DeviceMapping::query()->create([
            'device_id' => $device->device_id,
            'netbox_device_id' => 1001,
            'state' => MappingState::Matched->value,
        ]);

        $this->actingAs($this->user(['netbox-context.view']))
            ->get('/plugin/netbox-context/mappings/devices')
            ->assertOk()
            ->assertSee($device->hostname);

        $this->actingAs($this->user(['netbox-context.view']))
            ->get('/plugin/netbox-context/mappings/interfaces')
            ->assertOk();
    }
}
