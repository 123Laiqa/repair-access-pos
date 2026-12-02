<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_website_home_sections', function (Blueprint $table) {
            $table->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $table->string('section', 32);
            $table->boolean('manual')->default(false);
            $table->json('product_ids');
            $table->unsignedInteger('revision');
            $table->timestamps();
            $table->primary(['ra_shop_id', 'section']);
        });
        DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => 1, 'feature' => 'website-merchandising']);
    }

    public function down(): void
    {
        DB::table('ra_feature_entitlements')->where('feature', 'website-merchandising')->delete();
        DB::table('ra_feature_preferences')->where('feature', 'website-merchandising')->delete();
        Schema::dropIfExists('ra_website_home_sections');
    }
};
