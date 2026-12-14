<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_shop_verifications')) {
            Schema::create('ra_shop_verifications', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id')->index();
                $t->string('source', 20);            // register, trial, recheck
                $t->string('provider', 30);          // sandbox only
                $t->string('status', 20);            // verified, failed, needs_review
                $t->string('company_number', 20)->nullable();
                $t->string('postcode', 12)->nullable();
                $t->json('checks')->nullable();      // evidence lines shown to Super Admin
                $t->string('reference', 80)->nullable();
                $t->string('outcome', 30)->nullable(); // auto_approved, left_pending
                $t->unsignedBigInteger('requested_by')->nullable();
                $t->timestamps();
            });
        }
        if (Schema::hasTable('ra_trial_signups')) {
            Schema::table('ra_trial_signups', function (Blueprint $t) {
                if (!Schema::hasColumn('ra_trial_signups', 'company_number')) $t->string('company_number', 20)->nullable();
                if (!Schema::hasColumn('ra_trial_signups', 'business_postcode')) $t->string('business_postcode', 12)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_shop_verifications');
        if (Schema::hasTable('ra_trial_signups')) {
            Schema::table('ra_trial_signups', function (Blueprint $t) {
                foreach (['company_number', 'business_postcode'] as $c) if (Schema::hasColumn('ra_trial_signups', $c)) $t->dropColumn($c);
            });
        }
    }
};
