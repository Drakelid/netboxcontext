<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('netbox_context_circuits')) {
            return;
        }

        Schema::create('netbox_context_circuits', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('netbox_circuit_id')->unique();
            $table->string('cid', 255)->nullable()->index();
            $table->string('provider', 255)->nullable();
            $table->string('circuit_type', 128)->nullable();
            $table->string('status', 64)->nullable();
            $table->string('tenant_name', 128)->nullable();
            $table->bigInteger('commit_rate')->nullable();
            $table->string('description', 512)->nullable();
            $table->json('terminations_json')->nullable();
            $table->string('netbox_url', 512)->nullable();
            $table->timestamp('netbox_last_updated_at')->nullable();
            $table->string('source_hash', 64)->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->unsignedBigInteger('last_seen_sync_id')->nullable()->index();
            $table->boolean('is_stale')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('netbox_context_circuits');
    }
};
