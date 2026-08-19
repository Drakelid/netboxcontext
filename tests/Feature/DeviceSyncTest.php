<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Tests\Feature;

use Illuminate\Support\Facades\Http;
use LibreNMS\Plugins\NetBoxContext\Enums\SyncStatus;
use LibreNMS\Plugins\NetBoxContext\Exceptions\SyncLockedException;
use LibreNMS\Plugins\NetBoxContext\Models\NetBoxDevice;
use LibreNMS\Plugins\NetBoxContext\Services\SettingStore;
use LibreNMS\Plugins\NetBoxContext\Services\Sync\DeviceSyncService;
use LibreNMS\Plugins\NetBoxContext\Services\Sync\SyncLock;
use LibreNMS\Plugins\NetBoxContext\Tests\TestCase;

class DeviceSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $settings = $this->app->make(SettingStore::class);
        $settings->set('connection.url', 'https://netbox.example');
        $settings->set('connection.token', 'test-token-value');
        $settings->set('connection.retry_base_ms', 1);
        $settings->set('connection.page_size', 2);
    }

    public function test_a_successful_sync_creates_updates_and_reconciles(): void
    {
        // Cache holds A, B, C. NetBox returns A (unchanged), B (changed), D.
        $this->cached(1, 'device-a');
        $this->cached(2, 'device-b');
        $this->cached(3, 'device-c');

        // Rewrite A's row so its hash matches what the sync will compute.
        $this->seedMatchingHash(1, 'device-a');

        Http::fakeSequence()
            ->push($this->page([
                $this->payload(1, 'device-a'),
                $this->payload(2, 'device-b-renamed'),
            ], 3))
            ->push($this->page([$this->payload(4, 'device-d')], 3));

        $run = $this->app->make(DeviceSyncService::class)->sync();

        $this->assertSame(SyncStatus::Success, $run->status());
        $this->assertTrue($run->authoritative);
        $this->assertSame(3, $run->objects_requested);
        $this->assertSame(1, $run->objects_unchanged);
        $this->assertSame(1, $run->objects_updated);
        $this->assertSame(1, $run->objects_created);

        $this->assertSame('device-b-renamed', NetBoxDevice::query()->where('netbox_device_id', 2)->value('name'));
        $this->assertNotNull(NetBoxDevice::query()->where('netbox_device_id', 4)->first());

        // C was not returned by a run that traversed everything, so it is
        // stale — but it is still there, because a manual mapping may point at
        // it and because NetBox may bring it back tomorrow.
        $c = NetBoxDevice::query()->where('netbox_device_id', 3)->first();
        $this->assertNotNull($c);
        $this->assertTrue($c->is_stale);
        $this->assertSame(1, $run->objects_stale);

        $this->assertFalse((bool) NetBoxDevice::query()->where('netbox_device_id', 1)->value('is_stale'));
    }

    public function test_a_partial_sync_never_declares_objects_deleted(): void
    {
        // This is the rule that matters most: a run that fails halfway knows
        // nothing about the objects it never reached.
        $this->cached(1, 'device-a');
        $this->cached(2, 'device-b');
        $this->cached(3, 'device-c');

        Http::fakeSequence()
            ->push($this->page([$this->payload(1, 'device-a'), $this->payload(2, 'device-b')], 6))
            ->push([], 500)
            ->push([], 500)
            ->push([], 500);

        $run = $this->app->make(DeviceSyncService::class)->sync();

        $this->assertSame(SyncStatus::Partial, $run->status());
        $this->assertFalse($run->authoritative);
        $this->assertSame(0, $run->objects_stale);

        foreach ([1, 2, 3] as $id) {
            $this->assertFalse(
                (bool) NetBoxDevice::query()->where('netbox_device_id', $id)->value('is_stale'),
                "device $id must not be marked stale by a partial run",
            );
        }

        // What did arrive was still written.
        $this->assertSame('device-a', NetBoxDevice::query()->where('netbox_device_id', 1)->value('name'));
    }

    public function test_a_total_failure_is_recorded_as_failed(): void
    {
        Http::fake(['netbox.example/*' => Http::response([], 500)]);

        $run = $this->app->make(DeviceSyncService::class)->sync();

        $this->assertSame(SyncStatus::Failed, $run->status());
        $this->assertNotNull($run->error_summary);
        $this->assertStringNotContainsString('test-token-value', (string) $run->error_summary);
    }

    public function test_the_next_successful_sync_recovers_without_manual_cleanup(): void
    {
        $this->cached(1, 'device-a');

        Http::fake(['netbox.example/*' => Http::response([], 500)]);
        $this->app->make(DeviceSyncService::class)->sync();

        Http::fake(['netbox.example/*' => Http::response($this->page([$this->payload(1, 'device-a')], 1))]);
        $run = $this->app->make(DeviceSyncService::class)->sync();

        $this->assertSame(SyncStatus::Success, $run->status());
        $this->assertFalse((bool) NetBoxDevice::query()->where('netbox_device_id', 1)->value('is_stale'));
    }

    public function test_a_returning_object_stops_being_stale(): void
    {
        $this->cached(1, 'device-a', ['is_stale' => true]);

        Http::fake(['netbox.example/*' => Http::response($this->page([$this->payload(1, 'device-a')], 1))]);

        $this->app->make(DeviceSyncService::class)->sync();

        $this->assertFalse((bool) NetBoxDevice::query()->where('netbox_device_id', 1)->value('is_stale'));
    }

    public function test_a_second_sync_of_the_same_type_is_refused_while_one_is_running(): void
    {
        $lock = new SyncLock(60);
        $this->assertTrue($lock->acquire('devices'));

        Http::fake(['netbox.example/*' => Http::response($this->page([], 0))]);

        $this->expectException(SyncLockedException::class);

        try {
            $this->app->make(DeviceSyncService::class)->sync();
        } finally {
            $lock->release();
        }
    }

    public function test_netbox_side_filters_are_passed_through(): void
    {
        $this->app->make(SettingStore::class)->set('sync.device_filters', ['site' => 'haugesund']);

        Http::fake(['netbox.example/*' => Http::response($this->page([], 0))]);

        $this->app->make(DeviceSyncService::class)->sync();

        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'site=haugesund'));
    }

    /** @param  array<string, mixed>  $extra */
    private function cached(int $id, string $name, array $extra = []): void
    {
        NetBoxDevice::query()->create($extra + [
            'netbox_device_id' => $id,
            'name' => $name,
            'name_normalized' => $name,
            'source_hash' => 'stale-hash',
            'fetched_at' => now()->subDay(),
            'last_seen_sync_id' => 0,
        ]);
    }

    /** Make the stored hash equal what the normalizer will produce. */
    private function seedMatchingHash(int $id, string $name): void
    {
        $dto = (new \LibreNMS\Plugins\NetBoxContext\Services\Api\Normalizers\DeviceNormalizer('https://netbox.example'))
            ->normalize($this->payload($id, $name));

        NetBoxDevice::query()->where('netbox_device_id', $id)->update([
            'source_hash' => $dto?->sourceHash(),
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(int $id, string $name): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'status' => ['value' => 'active', 'label' => 'Active'],
            'site' => ['id' => 1, 'name' => 'Haugesund'],
            'device_type' => ['model' => 'C9300L-24P-4G', 'manufacturer' => ['name' => 'Cisco']],
            'primary_ip4' => ['address' => '10.20.40.'.$id.'/24'],
            'tags' => [],
            'custom_fields' => [],
            'last_updated' => '2026-08-18T07:51:23Z',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $results
     * @return array<string, mixed>
     */
    private function page(array $results, int $count): array
    {
        return ['count' => $count, 'results' => $results];
    }
}
