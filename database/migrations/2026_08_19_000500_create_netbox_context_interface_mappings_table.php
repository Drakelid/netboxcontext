<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('netbox_context_interface_mappings')) {
            return;
        }

        Schema::create('netbox_context_interface_mappings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('port_id')->unique();
            $table->unsignedInteger('device_id')->index();
            $table->unsignedBigInteger('netbox_interface_id')->nullable()->index();
            $table->unsignedBigInteger('netbox_device_id')->nullable()->index();
            $table->string('state', 16)->default('unmatched')->index();
            $table->string('match_method', 32)->nullable();
            $table->unsignedTinyInteger('match_confidence')->nullable();
            $table->boolean('is_manual')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->string('match_reason', 512)->nullable();
            $table->json('candidates_json')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();

            // The matcher walks one device at a time; this index keeps that
            // pass an indexed range scan rather than a table sweep.
            $table->index(['device_id', 'state'], 'nbc_ifmap_device_state_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('netbox_context_interface_mappings');
    }
};
