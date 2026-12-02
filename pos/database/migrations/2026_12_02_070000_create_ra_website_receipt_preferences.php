<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_website_receipt_preferences', function (Blueprint $table) {
            $table->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->boolean('enabled')->default(true);
            $table->string('subject_prefix', 70)->nullable();
            $table->text('message')->nullable();
            $table->unsignedInteger('revision');
            $table->timestamps();
            $table->primary(['ra_shop_id', 'kind']);
        });
        // Shops already receive the three confirmations. Preserve each existing plan's access.
        DB::table('ra_feature_plans')->orderBy('id')->eachById(function ($plan) {
            DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => $plan->id, 'feature' => 'website-customer-receipts']);
        });
    }

    public function down(): void
    {
        DB::table('ra_feature_entitlements')->where('feature', 'website-customer-receipts')->delete();
        DB::table('ra_feature_preferences')->where('feature', 'website-customer-receipts')->delete();
        Schema::dropIfExists('ra_website_receipt_preferences');
    }
};
