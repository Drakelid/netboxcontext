<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LibreNMS\Plugins\NetBoxContext\Exceptions\NetBoxApiException;
use LibreNMS\Plugins\NetBoxContext\Exceptions\NetBoxConfigurationException;
use LibreNMS\Plugins\NetBoxContext\Services\Api\NetBoxApiClient;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

class NetBoxApiClientTest extends TestCase
{
    private NetBoxApiClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = $this->app->make(SettingStore::class);
        $settings->set('connection.url', 'https://netbox.example');
        $settings->set('connection.token', 'test-token-value');
        $settings->set('connection.retry_base_ms', 1);

        $this->client = $this->app->make(NetBoxApiClient::class);
    }

    public function test_it_authenticates_with_the_netbox_token_header(): void
    {
        Http::fake(['netbox.example/*' => Http::response(['count' => 0, 'results' => []])]);

        $this->client->get(NetBoxApiClient::ENDPOINT_DEVICES);

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Token test-token-value'));
    }

    public function test_it_pages_through_every_result(): void
    {
        $settings = $this->app->make(SettingStore::class);
        $settings->set('connection.page_size', 2);

        Http::fakeSequence()
            ->push(['count' => 5, 'results' => [['id' => 1], ['id' => 2]]])
            ->push(['count' => 5, 'results' => [['id' => 3], ['id' => 4]]])
            ->push(['count' => 5, 'results' => [['id' => 5]]]);

        $ids = [];
        foreach ($this->client->paginate(NetBoxApiClient::ENDPOINT_DEVICES) as $page) {
            foreach ($page as $object) {
                $ids[] = $object['id'];
            }
        }

        $this->assertSame([1, 2, 3, 4, 5], $ids);
    }

    public function test_pagination_terminates_on_a_short_page_even_without_a_count(): void
    {
        $this->app->make(SettingStore::class)->set('connection.page_size', 10);

        Http::fake(['netbox.example/*' => Http::response(['results' => [['id' => 1]]])]);

        $pages = iterator_to_array($this->client->paginate(NetBoxApiClient::ENDPOINT_DEVICES));

        $this->assertCount(1, $pages);
        Http::assertSentCount(1);
    }

    public function test_an_empty_dataset_yields_nothing_and_stops(): void
    {
        Http::fake(['netbox.example/*' => Http::response(['count' => 0, 'results' => []])]);

        $this->assertSame([], iterator_to_array($this->client->paginate(NetBoxApiClient::ENDPOINT_DEVICES)));
        Http::assertSentCount(1);
    }

    public function test_it_builds_its_own_paging_parameters(): void
    {
        Http::fake(['netbox.example/*' => Http::response(['count' => 0, 'results' => []])]);

        iterator_to_array($this->client->paginate(NetBoxApiClient::ENDPOINT_DEVICES, ['site' => 'oslo']));

        Http::assertSent(function (Request $request): bool {
            // Ordered by id so the offset window stays stable while objects
            // are being created underneath the sync.
            return str_contains($request->url(), 'ordering=id')
                && str_contains($request->url(), 'offset=0')
                && str_contains($request->url(), 'site=oslo');
        });
    }

    public function test_a_401_is_reported_as_an_authentication_problem_and_not_retried(): void
    {
        Http::fake(['netbox.example/*' => Http::response(['detail' => 'Invalid token'], 401)]);

        try {
            $this->client->get(NetBoxApiClient::ENDPOINT_DEVICES);
            $this->fail('Expected a NetBoxApiException.');
        } catch (NetBoxApiException $e) {
            $this->assertSame(401, $e->status);
            $this->assertStringContainsString('token', $e->getMessage());
            $this->assertFalse($e->isRetryable());
        }

        Http::assertSentCount(1);
    }

    public function test_a_403_points_at_netbox_permissions(): void
    {
        Http::fake(['netbox.example/*' => Http::response([], 403)]);

        $this->expectExceptionMessageMatches('/read permission/');
        $this->client->get(NetBoxApiClient::ENDPOINT_INTERFACES);
    }

    public function test_a_404_suggests_the_endpoint_may_not_exist_in_this_version(): void
    {
        Http::fake(['netbox.example/*' => Http::response([], 404)]);

        $this->expectExceptionMessageMatches('/NetBox version may not expose it/');
        $this->client->get(NetBoxApiClient::ENDPOINT_CIRCUITS);
    }

    public function test_a_500_is_retried_and_then_reported(): void
    {
        Http::fake(['netbox.example/*' => Http::response([], 500)]);

        try {
            $this->client->get(NetBoxApiClient::ENDPOINT_DEVICES);
            $this->fail('Expected a NetBoxApiException.');
        } catch (NetBoxApiException $e) {
            $this->assertSame(500, $e->status);
        }

        // Three attempts by default.
        Http::assertSentCount(3);
    }

    public function test_a_transient_failure_is_retried_and_then_succeeds(): void
    {
        Http::fakeSequence()
            ->push([], 500)
            ->push(['count' => 1, 'results' => [['id' => 1]]]);

        $payload = $this->client->get(NetBoxApiClient::ENDPOINT_DEVICES);

        $this->assertSame(1, $payload['count']);
        Http::assertSentCount(2);
    }

    public function test_rate_limiting_is_retried(): void
    {
        Http::fakeSequence()
            ->push([], 429, ['Retry-After' => '1'])
            ->push(['count' => 0, 'results' => []]);

        $this->client->get(NetBoxApiClient::ENDPOINT_DEVICES);

        Http::assertSentCount(2);
    }

    public function test_malformed_json_is_reported_clearly(): void
    {
        Http::fake(['netbox.example/*' => Http::response('<html>maintenance</html>', 200)]);

        $this->expectExceptionMessageMatches('/not valid JSON/');
        $this->client->get(NetBoxApiClient::ENDPOINT_DEVICES);
    }

    public function test_a_connection_failure_is_wrapped_and_the_token_is_not_leaked(): void
    {
        Http::fake(function (): void {
            throw new ConnectionException('cURL error 28: timeout with Token test-token-value');
        });

        try {
            $this->client->get(NetBoxApiClient::ENDPOINT_DEVICES);
            $this->fail('Expected a NetBoxApiException.');
        } catch (NetBoxApiException $e) {
            $this->assertStringContainsString('Could not reach NetBox', $e->getMessage());
            $this->assertStringNotContainsString('test-token-value', $e->getMessage());
        }
    }

    public function test_a_same_host_redirect_is_followed(): void
    {
        Http::fakeSequence()
            ->push('', 301, ['Location' => 'https://netbox.example/api/dcim/devices/'])
            ->push(['count' => 0, 'results' => []]);

        $this->client->get(NetBoxApiClient::ENDPOINT_DEVICES);

        Http::assertSentCount(2);
    }

    public function test_a_cross_host_redirect_is_refused_so_the_token_is_never_forwarded(): void
    {
        Http::fake(['netbox.example/*' => Http::response('', 302, ['Location' => 'https://evil.example/api/'])]);

        try {
            $this->client->get(NetBoxApiClient::ENDPOINT_DEVICES);
            $this->fail('Expected a NetBoxApiException.');
        } catch (NetBoxApiException $e) {
            $this->assertStringContainsString('different host', $e->getMessage());
        }

        // The second request was never made.
        Http::assertSentCount(1);
    }

    public function test_it_refuses_to_run_without_a_url(): void
    {
        $this->app->make(SettingStore::class)->forget('connection.url');
        config(['netbox-context.connection.url' => null]);

        $this->expectException(NetBoxConfigurationException::class);
        $this->app->make(NetBoxApiClient::class)->get(NetBoxApiClient::ENDPOINT_DEVICES);
    }

    public function test_it_refuses_to_run_without_a_token(): void
    {
        $this->app->make(SettingStore::class)->forget('connection.token');
        config(['netbox-context.connection.token' => null]);
        $this->app->make(SettingStore::class)->flush();

        $this->expectException(NetBoxConfigurationException::class);
        $this->app->make(NetBoxApiClient::class)->get(NetBoxApiClient::ENDPOINT_DEVICES);
    }

    public function test_tls_verification_defaults_to_on(): void
    {
        // The client passes this straight to the HTTP layer's `verify`
        // option; the default must never be "off" by accident.
        $this->assertTrue($this->app->make(SettingStore::class)->bool('connection.verify_tls', false));
    }

    public function test_it_records_latency_for_the_status_page(): void
    {
        Http::fake(['netbox.example/*' => Http::response(['netbox-version' => '4.1.3'])]);

        $status = $this->client->status();

        $this->assertSame('4.1.3', $status['netbox-version']);
        $this->assertNotNull($this->client->lastLatencyMs());
    }
}
