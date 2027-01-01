<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_eva_browser_gate', function (Blueprint $t) {
            $t->integer('id')->primary();
            $t->boolean('stopped')->default(false);
            $t->unsignedBigInteger('revision')->default(0);
        });
        DB::table('ra_eva_browser_gate')->insert(['id' => 1]);
        Schema::create('ra_eva_browser_usage', function (Blueprint $t) {
            $t->unsignedBigInteger('session_id')->primary();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('owner_id');
            $t->uuid('approval')->unique();
            $t->string('mode', 8);
            $t->string('kind', 16);
            $t->string('target', 255);
            $t->string('phase', 16);
            $t->unsignedBigInteger('micro_usd')->default(0);
            foreach (['input_tokens', 'output_tokens', 'cache_creation_input_tokens', 'cache_read_input_tokens', 'tab_ms', 'cloud_ms'] as $field) {
                $t->unsignedBigInteger($field)->default(0);
            }
            $t->unsignedBigInteger('started_ms')->nullable();
            $t->unsignedBigInteger('deadline_ms')->nullable();
            $t->unsignedInteger('row_count')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_eva_browser_usage');
        Schema::dropIfExists('ra_eva_browser_gate');
    }
};
