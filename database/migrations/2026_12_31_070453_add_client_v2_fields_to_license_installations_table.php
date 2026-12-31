<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('license_installations', function (Blueprint $table) {
            $table->string('client_version', 30)->nullable()->after('app_version');
            $table->unsignedSmallInteger('client_protocol')->nullable()->after('client_version');
            $table->string('declared_domain')->nullable()->after('domain');
            $table->timestamp('cron_last_tick_at')->nullable()->after('last_heartbeat_at');
            $table->timestamp('last_success_at')->nullable()->after('cron_last_tick_at');
            $table->string('route_manifest_hash', 64)->nullable();
            $table->string('package_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('license_installations', function (Blueprint $table) {
            $table->dropColumn(['client_version', 'client_protocol', 'declared_domain', 'cron_last_tick_at', 'last_success_at', 'route_manifest_hash', 'package_hash']);
        });
    }
};
