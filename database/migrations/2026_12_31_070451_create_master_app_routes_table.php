<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Routes reported by license clients (gemilang/license-client) through the heartbeat.
 *
 * One row per (app_code, route_name or uri). Rows that disappear from a later manifest are
 * flagged stale rather than deleted, so a lock that no longer matches anything stays visible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_app_routes', function (Blueprint $table) {
            $table->id();
            $table->string('app_code', 50)->index();
            $table->string('route_key', 255);
            $table->string('route_name', 255)->nullable()->index();
            $table->string('uri', 255);
            $table->string('methods', 100)->nullable();
            $table->string('controller', 255)->nullable();
            $table->string('group_prefix', 100)->index();
            $table->boolean('is_stale')->default(false)->index();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['app_code', 'route_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_app_routes');
    }
};
