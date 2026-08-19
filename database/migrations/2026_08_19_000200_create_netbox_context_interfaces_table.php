<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Normalised cache of NetBox interfaces.
 *
 * The largest table in the plugin — a quarter of a million rows on the
 * installations it targets — so it carries only the columns the UI and the
 * matcher actually read, plus a few JSON bags for list-shaped values.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('netbox_context_interfaces')) {
            return;
        }

        Schema::create('netbox_context_interfaces', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('netbox_interface_id')->unique();
            $table->unsignedBigInteger('netbox_device_id')->index();
            $table->string('name', 255)->nullable();
            // Lower-cased. Matching is always scoped to one device, so the
            // composite indexes below are what every matcher query uses.
            $table->string('name_normalized', 255)->nullable();
            // Vendor abbreviations expanded: te1/1/1 -> tengigabitethernet1/1/1.
            $table->string('name_canonical', 255)->nullable();
            $table->string('label', 255)->nullable();
            $table->string('description', 512)->nullable();
            $table->boolean('enabled')->nullable();
            $table->string('type', 128)->nullable();
            $table->string('type_label', 128)->nullable();
            // bigInteger: 400G expressed in bit/s overflows a 32-bit column.
            $table->bigInteger('speed')->nullable();
            $table->integer('mtu')->nullable();
            $table->string('mode', 64)->nullable();
            $table->json('untagged_vlan_json')->nullable();
            $table->json('tagged_vlans_json')->nullable();
            $table->json('ip_addresses_json')->nullable();
            $table->json('vrf_json')->nullable();
            $table->json('tags_json')->nullable();
            $table->json('custom_fields_json')->nullable();
            $table->json('connection_json')->nullable();
            $table->json('cable_json')->nullable();
            $table->unsignedBigInteger('circuit_netbox_id')->nullable()->index();
            $table->string('netbox_url', 512)->nullable();
            $table->timestamp('netbox_last_updated_at')->nullable();
            $table->string('source_hash', 64)->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->unsignedBigInteger('last_seen_sync_id')->nullable()->index();
            $table->boolean('is_stale')->default(false)->index();
            $table->timestamps();

            $table->index(['netbox_device_id', 'name_normalized'], 'nbc_if_device_name_idx');
            $table->index(['netbox_device_id', 'name_canonical'], 'nbc_if_device_canon_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('netbox_context_interfaces');
    }
};
