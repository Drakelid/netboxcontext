<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LibreNMS device to NetBox device mapping.
 *
 * This table holds operator intent (manual and locked mappings) as well as
 * automatic results, so it is never truncated by a sync. There is no foreign
 * key to LibreNMS's devices table on purpose: a plugin that adds constraints to
 * core tables makes core deletes fail in ways the operator cannot explain.
 * ReconcileMappings prunes rows whose device is gone instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('netbox_context_device_mappings')) {
            return;
        }

        Schema::create('netbox_context_device_mappings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('device_id')->unique();
            $table->unsignedBigInteger('netbox_device_id')->nullable()->index();
            // matched | unmatched | ambiguous | manual | stale
            $table->string('state', 16)->default('unmatched')->index();
            $table->string('match_method', 32)->nullable();
            $table->unsignedTinyInteger('match_confidence')->nullable();
            $table->boolean('is_manual')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->string('match_reason', 512)->nullable();
            // Candidate ids when state is ambiguous, so the admin UI can offer
            // the choice without re-running the matcher.
            $table->json('candidates_json')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('netbox_context_device_mappings');
    }
};
