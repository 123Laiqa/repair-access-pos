<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Signup for shops whose domain is already in our WHM reseller account (17 Dec 2026). Additive only:
 * new nullable columns on ra_hosting_setups (ownership check, testweb, step report, main-site snapshot),
 * a publish log for "Go live to main domain", and eNom settings. Rollback drops exactly these.
 * Everything stays behind RA_HOSTING_AUTOSETUP_ENABLED, RA_HOSTING_PUBLISH_ENABLED and RA_ENOM_ENABLED (all off).
 */
return new class extends Migration
{
    private array $setupColumns = ['testweb_host', 'testweb_site_id', 'verification_status', 'verification_method', 'verification_token',
        'verification_note', 'verified_at', 'verified_by', 'cpanel_user', 'steps', 'main_snapshot', 'locked_until'];

    public function up(): void
    {
        if (Schema::hasTable('ra_hosting_setups') && !Schema::hasColumn('ra_hosting_setups', 'verification_status')) {
            Schema::table('ra_hosting_setups', function (Blueprint $table) {
                $table->string('testweb_host', 190)->nullable();
                $table->unsignedBigInteger('testweb_site_id')->nullable();
                // pending | verified | review | rejected. Nothing is changed on the hosting until verified.
                $table->string('verification_status', 20)->nullable();
                $table->string('verification_method', 20)->nullable(); // contact_email | dns_txt | operator
                $table->string('verification_token', 64)->nullable();  // public: goes in the shop's DNS TXT record
                $table->string('verification_note', 300)->nullable();
                $table->dateTime('verified_at')->nullable();
                $table->unsignedBigInteger('verified_by')->nullable();
                $table->string('cpanel_user', 64)->nullable();
                $table->text('steps')->nullable();         // JSON step report
                $table->text('main_snapshot')->nullable(); // JSON: main site and mail as found before any change
                $table->dateTime('locked_until')->nullable();
                $table->index('cpanel_user', 'ra_hosting_setups_cpuser_idx');
            });
        }
        if (!Schema::hasTable('ra_hosting_publishes')) {
            Schema::create('ra_hosting_publishes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ra_hosting_setup_id');
                $table->unsignedBigInteger('ra_shop_id');
                // requested | backed_up | published | rolled_back | failed
                $table->string('status', 20)->default('requested');
                $table->unsignedBigInteger('requested_by')->nullable();
                $table->string('backup_path', 300)->nullable();
                $table->text('steps')->nullable();
                $table->string('last_message', 500)->nullable();
                $table->unsignedBigInteger('frontend_site_id')->nullable();
                $table->timestamps();
                $table->index(['ra_hosting_setup_id', 'status'], 'ra_hosting_publishes_setup_idx');
            });
        }
        if (!Schema::hasTable('ra_enom_settings')) {
            Schema::create('ra_enom_settings', function (Blueprint $table) {
                $table->id();
                $table->string('environment', 10)->default('test'); // test | live
                $table->string('reseller_uid', 100)->nullable();
                $table->text('api_token_encrypted')->nullable();   // never shown again after saving
                $table->boolean('real_registrations_authorised')->default(false);
                $table->unsignedBigInteger('authorised_by')->nullable();
                $table->dateTime('authorised_at')->nullable();
                $table->dateTime('last_verified_at')->nullable();
                $table->string('last_verified_environment', 10)->nullable();
                $table->string('last_verify_message', 300)->nullable();
                $table->dateTime('test_signup_ok_at')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('ra_domain_orders')) {
            Schema::create('ra_domain_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ra_trial_signup_id')->nullable();
                $table->unsignedBigInteger('ra_shop_id')->nullable();
                $table->string('domain', 190);
                $table->string('environment', 10);
                // requested | test_registered | awaiting_authorisation | registered | failed
                $table->string('status', 30)->default('requested');
                $table->string('provider_ref', 100)->nullable();
                $table->string('last_message', 500)->nullable();
                $table->timestamps();
                $table->unique('ra_trial_signup_id', 'ra_domain_orders_signup_uq');
            });
        }
        if (Schema::hasTable('ra_trial_signups') && !Schema::hasColumn('ra_trial_signups', 'domain_choice')) {
            Schema::table('ra_trial_signups', function (Blueprint $table) {
                $table->string('domain_choice', 10)->nullable(); // existing | new
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_trial_signups', 'domain_choice')) {
            Schema::table('ra_trial_signups', fn (Blueprint $t) => $t->dropColumn('domain_choice'));
        }
        Schema::dropIfExists('ra_domain_orders');
        Schema::dropIfExists('ra_enom_settings');
        Schema::dropIfExists('ra_hosting_publishes');
        if (Schema::hasColumn('ra_hosting_setups', 'verification_status')) {
            Schema::table('ra_hosting_setups', function (Blueprint $table) {
                $table->dropIndex('ra_hosting_setups_cpuser_idx');
                $table->dropColumn($this->setupColumns);
            });
        }
    }
};
