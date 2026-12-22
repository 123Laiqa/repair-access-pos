<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Google Ads campaigns drafted in the POS and created at Google only after the owner approves. Additive only.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_google_ads_campaigns')) return;
        Schema::create('ra_google_ads_campaigns', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('kind', 20);                          // phones | gaming | collection
            $t->string('status', 15)->default('draft');      // draft | creating | paused | on
            $t->unsignedInteger('daily_pence');
            $t->longText('spec');                               // exactly what the owner sees and approves
            $t->string('customer_id', 20)->nullable();
            $t->string('google_campaign', 120)->nullable();
            $t->string('google_budget', 120)->nullable();
            $t->string('last_error', 255)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->dateTime('approved_at')->nullable();
            $t->dateTime('claimed_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_google_ads_campaigns');
    }
};
