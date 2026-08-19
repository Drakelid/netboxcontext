<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Runtime settings, including the NetBox API token.
 *
 * LibreNMS's own plugin settings are a plaintext JSON column on the plugins
 * table, which is not somewhere an API token belongs. Secrets live here with
 * `is_encrypted` set and the value passed through Laravel's encrypter, so a
 * database dump does not hand over NetBox access.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('netbox_context_settings')) {
            return;
        }

        Schema::create('netbox_context_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 128)->unique();
            $table->text('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('netbox_context_settings');
    }
};
