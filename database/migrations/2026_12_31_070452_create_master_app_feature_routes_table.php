<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which routes a licensed feature (FLK) covers, and which routes are explicitly free.
 *
 * action=require: the route needs the FLK of master_app_feature_id.
 * action=allow:   the route stays open even if a broader pattern locks it ("Bebas").
 * The identity columns are captured when the rule is made, so renaming one of name / uri /
 * controller later does not release the route.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_app_feature_routes', function (Blueprint $table) {
            $table->id();
            $table->string('app_code', 50)->index();
            $table->unsignedBigInteger('master_app_feature_id')->nullable()->index();
            $table->string('pattern', 255);
            $table->string('action', 10)->default('require');
            $table->json('identities')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['app_code', 'pattern']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_app_feature_routes');
    }
};
