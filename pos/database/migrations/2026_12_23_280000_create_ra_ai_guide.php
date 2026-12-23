<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// AI use and limits page for shops, and its "How it works" wording. Additive; the switch stays off.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_ai_guide', function (Blueprint $t) {
            $t->string('name', 30)->primary();
            $t->text('value');
            $t->unsignedBigInteger('updated_by');
            $t->timestamps();
        });
        if (Schema::hasTable('ra_feature_entitlements')) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => 'ai-usage']);
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->where('feature', 'ai-usage')->delete();
            DB::table('ra_feature_entitlements')->where('feature', 'ai-usage')->delete();
        }
        Schema::dropIfExists('ra_ai_guide');
    }
};
