<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per synchronisation attempt.
 *
 * The NOC reads this table when context looks wrong, so it records what was
 * traversed as well as what changed — in particular whether the run completed
 * its whole dataset, which is the only condition under which missing objects
 * may be reconciled as gone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('netbox_context_sync_runs')) {
            return;
        }

        Schema::create('netbox_context_sync_runs', function (Blueprint $table): void {
            $table->id();
            // devices | interfaces | circuits | full
            $table->string('sync_type', 16)->index();
            // running | success | partial | failed
            $table->string('status', 16)->default('running')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('objects_requested')->default(0);
            $table->unsignedInteger('objects_updated')->default(0);
            $table->unsignedInteger('objects_unchanged')->default(0);
            $table->unsignedInteger('objects_created')->default(0);
            $table->unsignedInteger('objects_stale')->default(0);
            $table->unsignedInteger('objects_failed')->default(0);
            $table->unsignedInteger('pages_fetched')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            // Whether the run traversed every page it set out to.
            $table->boolean('authoritative')->default(false);
            $table->string('error_summary', 1024)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('netbox_context_sync_runs');
    }
};
