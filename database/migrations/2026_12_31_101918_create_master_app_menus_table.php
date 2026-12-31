<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sidebar menus reported by license clients: what users actually see, each resolved to the route
 * that serves it. Locking a menu locks the route group behind it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_app_menus', function (Blueprint $table) {
            $table->id();
            $table->string('app_code', 50)->index();
            $table->string('path', 255);
            $table->string('label', 150);
            $table->string('parent', 150)->nullable();
            $table->string('section', 150)->nullable();
            $table->string('route_name', 255)->nullable();
            $table->string('uri', 255)->nullable();
            $table->string('controller', 255)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['app_code', 'path']);
        });

        Schema::table('license_installations', function (Blueprint $table) {
            $table->string('menu_manifest_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_app_menus');
        Schema::table('license_installations', function (Blueprint $table) {
            $table->dropColumn('menu_manifest_hash');
        });
    }
};
