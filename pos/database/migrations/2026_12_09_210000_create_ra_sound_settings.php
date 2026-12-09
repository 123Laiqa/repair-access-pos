<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Sound alerts: shop and branch defaults set by the owner, and each person's own choices.
// Additive; the sound-alerts switch stays off until a shop turns it on. Visual alerts are unchanged.
return new class extends Migration
{
    private const FEATURES = ['sound-alerts'];

    public function up(): void
    {
        Schema::create('ra_sound_defaults', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->unsignedBigInteger('ra_branch_id')->default(0); // 0 = whole shop
            $t->string('event', 32);
            $t->boolean('enabled');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_branch_id', 'event']);
        });
        Schema::create('ra_user_sound_prefs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('users');
            $t->unsignedBigInteger('ra_shop_id')->nullable();
            $t->boolean('muted')->default(false);
            $t->string('volume', 8)->default('medium');
            $t->json('events')->nullable(); // {"repair-update": false, ...}; missing = follow the shop default
            $t->timestamps();
        });
        if (Schema::hasTable('ra_feature_entitlements')) {
            foreach (self::FEATURES as $f) DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => $f]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ra_feature_entitlements')) {
            DB::table('ra_feature_preferences')->whereIn('feature', self::FEATURES)->delete();
            DB::table('ra_feature_entitlements')->whereIn('feature', self::FEATURES)->delete();
        }
        Schema::dropIfExists('ra_user_sound_prefs');
        Schema::dropIfExists('ra_sound_defaults');
    }
};
