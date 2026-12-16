<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Signup auto-setup (16 Dec 2026). Additive: two new tables and one nullable column on ra_trial_signups.
 * Rollback drops exactly these. Behind RA_HOSTING_AUTOSETUP_ENABLED (off).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_trial_signups', 'domain')) {
            Schema::table('ra_trial_signups', function (Blueprint $table) {
                $table->string('domain', 190)->nullable();
            });
        }
        if (!Schema::hasTable('ra_reseller_domains')) {
            Schema::create('ra_reseller_domains', function (Blueprint $table) {
                $table->id();
                $table->string('domain', 190);
                $table->string('source', 20)->default('manual'); // manual | reseller (listed by the driver)
                $table->string('note', 300)->nullable();
                $table->unsignedBigInteger('added_by')->nullable();
                $table->timestamps();
                $table->unique('domain', 'ra_reseller_domains_domain_uq');
            });
        }
        if (!Schema::hasTable('ra_hosting_setups')) {
            Schema::create('ra_hosting_setups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('ra_shop_id')->constrained('ra_shops', 'id', 'ra_hosting_setups_shop_fk')->cascadeOnDelete();
                $table->unsignedBigInteger('ra_trial_signup_id')->nullable();
                $table->unsignedBigInteger('ra_frontend_site_id')->nullable();
                $table->string('domain', 190);
                $table->string('pos_host', 190);
                // queued | waiting_for_operator | done | failed | cancelled
                $table->string('status', 30)->default('queued');
                $table->string('driver', 30)->default('manual');
                $table->string('last_message', 500)->nullable();
                $table->unsignedInteger('attempts')->default(0);
                $table->dateTime('completed_at')->nullable();
                $table->unsignedBigInteger('completed_by')->nullable();
                $table->timestamps();
                $table->unique('pos_host', 'ra_hosting_setups_host_uq');
                $table->unique('ra_trial_signup_id', 'ra_hosting_setups_signup_uq');
                $table->index('status', 'ra_hosting_setups_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_hosting_setups');
        Schema::dropIfExists('ra_reseller_domains');
        if (Schema::hasColumn('ra_trial_signups', 'domain')) {
            Schema::table('ra_trial_signups', function (Blueprint $table) {
                $table->dropColumn('domain');
            });
        }
    }
};
