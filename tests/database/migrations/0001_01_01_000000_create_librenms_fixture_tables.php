<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The slice of the LibreNMS schema the plugin reads, for the standalone suite.
 *
 * Column names and types follow LibreNMS's own migrations (see
 * 2018_07_03_091314_create_ports_table.php and its devices counterpart) so a
 * query that works here works there. Guarded with hasTable so the integration
 * run against a real LibreNMS skips it entirely.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('devices')) {
            Schema::create('devices', function (Blueprint $table): void {
                $table->increments('device_id');
                $table->string('hostname', 128)->index();
                $table->string('sysName', 128)->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('overwrite_ip', 45)->nullable();
                $table->string('hardware', 128)->nullable();
                $table->string('serial', 128)->nullable();
                $table->string('os', 128)->nullable();
                $table->string('version', 128)->nullable();
                $table->boolean('status')->default(1);
                $table->boolean('disabled')->default(0);
                $table->boolean('ignore')->default(0);
            });
        }

        if (! Schema::hasTable('ports')) {
            Schema::create('ports', function (Blueprint $table): void {
                $table->increments('port_id');
                $table->unsignedInteger('device_id')->default(0)->index();
                $table->integer('ifIndex')->nullable();
                $table->string('ifName')->nullable();
                $table->string('ifDescr')->nullable()->index();
                $table->string('ifAlias')->nullable();
                $table->string('ifType')->nullable();
                $table->bigInteger('ifSpeed')->nullable();
                $table->integer('ifHighSpeed')->nullable();
                $table->integer('ifMtu')->nullable();
                $table->string('ifOperStatus', 16)->nullable();
                $table->string('ifAdminStatus', 16)->nullable();
                $table->boolean('ignore')->default(0);
                $table->boolean('disabled')->default(0);
                $table->boolean('deleted')->default(0);
            });
        }

        // LibreNMS's discovered-neighbour table, written by LLDP/CDP discovery
        // and only ever read by this plugin. Columns follow LibreNMS's own
        // create_links_table migration.
        if (! Schema::hasTable('links')) {
            Schema::create('links', function (Blueprint $table): void {
                $table->increments('id');
                $table->boolean('active')->default(0);
                $table->unsignedInteger('local_port_id')->nullable()->index();
                $table->unsignedInteger('local_device_id')->default(0)->index();
                $table->string('protocol', 11)->nullable();
                $table->string('remote_hostname', 128)->nullable();
                $table->unsignedInteger('remote_device_id')->default(0)->index();
                $table->string('remote_port', 128)->nullable();
                $table->unsignedInteger('remote_port_id')->nullable()->index();
                $table->string('remote_platform', 256)->nullable();
                $table->string('remote_version', 256)->nullable();
            });
        }

        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table): void {
                $table->increments('user_id');
                $table->string('username')->unique();
                $table->string('realname')->nullable();
                $table->boolean('enabled')->default(1);
            });
        }
    }

    public function down(): void
    {
        // The fixture only creates tables it did not find, and the standalone
        // suite throws the whole database away between runs, so there is
        // nothing here worth the risk of dropping a real LibreNMS table.
    }
};
