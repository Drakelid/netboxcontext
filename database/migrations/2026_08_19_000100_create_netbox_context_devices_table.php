<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Normalised cache of NetBox devices.
 *
 * Every column is nullable except the NetBox id: NetBox versions differ in
 * which nested objects they populate, and a missing site must not fail a sync.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('netbox_context_devices')) {
            return;
        }

        Schema::create('netbox_context_devices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('netbox_device_id')->unique();
            $table->string('name', 255)->nullable()->index();
            // Lower-cased, trailing dot stripped. Matching reads this column so
            // a hostname lookup stays a single indexed equality query.
            $table->string('name_normalized', 255)->nullable()->index();
            $table->string('short_name_normalized', 255)->nullable()->index();
            $table->string('display_name', 255)->nullable();
            $table->string('status', 64)->nullable();
            $table->string('role_name', 128)->nullable();
            $table->string('site_name', 128)->nullable();
            $table->string('location_name', 128)->nullable();
            $table->string('tenant_name', 128)->nullable();
            $table->string('manufacturer', 128)->nullable();
            $table->string('device_type', 128)->nullable();
            $table->string('platform', 128)->nullable();
            $table->string('serial', 128)->nullable()->index();
            $table->string('asset_tag', 128)->nullable();
            $table->string('rack_name', 128)->nullable();
            $table->string('rack_position', 32)->nullable();
            // Host part only, canonicalised. The prefixed form NetBox returns
            // is kept alongside so the UI can still show it verbatim.
            $table->string('primary_ip4', 45)->nullable()->index();
            $table->string('primary_ip6', 45)->nullable()->index();
            $table->string('primary_ip4_cidr', 49)->nullable();
            $table->string('primary_ip6_cidr', 49)->nullable();
            $table->string('oob_ip', 45)->nullable();
            $table->json('tags_json')->nullable();
            $table->json('custom_fields_json')->nullable();
            $table->string('netbox_url', 512)->nullable();
            $table->timestamp('netbox_last_updated_at')->nullable();
            // Hash of the normalised payload; lets a sync skip untouched rows.
            $table->string('source_hash', 64)->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->unsignedBigInteger('last_seen_sync_id')->nullable()->index();
            $table->boolean('is_stale')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('netbox_context_devices');
    }
};
