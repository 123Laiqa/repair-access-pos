<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// SEO A2: Google Business Profile details kept in the POS per branch, holiday hours and an approval queue.
// Nothing here talks to Google; part B adds the connection behind its own switch.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_gbp_profiles')) Schema::create('ra_gbp_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id')->unique();
            $t->string('primary_category', 80)->nullable();
            $t->json('extra_categories')->nullable();
            $t->text('description')->nullable();          // Google allows 750 characters
            $t->string('website_url', 255)->nullable();
            $t->string('booking_url', 255)->nullable();
            $t->date('opening_date')->nullable();
            $t->json('attributes')->nullable();           // key => true
            $t->json('photos')->nullable();               // kind => date ticked
            $t->string('google_location', 120)->nullable(); // set by part B once connected
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->index('ra_shop_id');
        });
        if (!Schema::hasTable('ra_gbp_special_hours')) Schema::create('ra_gbp_special_hours', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->date('day');
            $t->boolean('closed')->default(true);
            $t->string('opens', 5)->nullable();
            $t->string('closes', 5)->nullable();
            $t->string('label', 80)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_branch_id', 'day']);
        });
        if (!Schema::hasTable('ra_gbp_changes')) Schema::create('ra_gbp_changes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('kind', 30);                       // profile, special_hours, special_hours_remove
            $t->string('rec_key', 60)->nullable();        // recommendation that produced it
            $t->string('summary', 255);
            $t->json('payload');
            $t->json('before')->nullable();
            $t->string('status', 12)->default('pending'); // pending, approved, rejected
            $t->string('google_state', 16)->default('not_connected'); // part B: queued, sent, failed
            $t->unsignedBigInteger('requested_by')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 255)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_gbp_changes');
        Schema::dropIfExists('ra_gbp_special_hours');
        Schema::dropIfExists('ra_gbp_profiles');
    }
};
