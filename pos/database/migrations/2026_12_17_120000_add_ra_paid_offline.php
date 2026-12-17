<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Paid offline" customers (owner's request, 17 Dec 2026). Super Admin lists a customer by domain (and optionally
 * email); a signup that matches goes through without the online card step, and its plan is never charged
 * automatically. Additive only. The existing-domain pilot shop (sptmanchester.co.uk) is switched on here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_paid_offline_customers')) {
            Schema::create('ra_paid_offline_customers', function (Blueprint $t) {
                $t->id();
                $t->string('domain', 190)->nullable();
                $t->string('email', 255)->nullable();
                $t->unsignedBigInteger('ra_shop_id')->nullable();
                $t->boolean('enabled')->default(true);
                $t->string('note', 255)->nullable();
                $t->unsignedBigInteger('changed_by')->nullable();
                $t->timestamp('used_at')->nullable();
                $t->timestamps();
                $t->unique('domain', 'ra_paid_offline_domain_uq');
                $t->unique('ra_shop_id', 'ra_paid_offline_shop_uq');
                $t->index('email', 'ra_paid_offline_email_idx');
            });
        }
        foreach (['ra_shop_plans', 'ra_trial_signups'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'paid_offline')) {
                Schema::table($table, fn (Blueprint $t) => $t->boolean('paid_offline')->default(false));
            }
        }
        // The owner gave the exact POS owner (17 Dec review): never a domain-only listing. If a shop already uses the
        // domain (existing shop on live), signups are refused by RaShopDomains and the listing is never used.
        DB::table('ra_paid_offline_customers')->insertOrIgnore(['domain' => 'sptmanchester.co.uk', 'email' => 'pos@sptmanchester.co.uk',
            'enabled' => true, 'note' => 'Existing-domain pilot shop (owner, 17 Dec 2026)', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        foreach (['ra_shop_plans', 'ra_trial_signups'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'paid_offline')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('paid_offline'));
            }
        }
        Schema::dropIfExists('ra_paid_offline_customers');
    }
};
