<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// PayPal for pay-by-link (RA_PAYPAL) and Mailchimp audience sync (RA_MAILCHIMP). Additive only; both off by default.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_paypal_settings')) Schema::create('ra_paypal_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops')->cascadeOnDelete();
            $t->string('client_id', 120);
            $t->text('secret_encrypted');
            $t->boolean('sandbox')->default(true);
            $t->boolean('enabled')->default(false);
            $t->timestamp('checked_at')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_mailchimp_connections')) Schema::create('ra_mailchimp_connections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops')->cascadeOnDelete();
            $t->text('api_key_encrypted');
            $t->string('data_centre', 10);
            $t->string('list_id', 20);
            $t->string('list_name', 120)->nullable();
            $t->boolean('active')->default(false);
            $t->timestamp('last_run_at')->nullable();
            $t->timestamp('pulled_until')->nullable();
            $t->string('last_error', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        if (Schema::hasTable('ra_newsletter_subscribers') && !Schema::hasColumn('ra_newsletter_subscribers', 'mailchimp_status')) {
            Schema::table('ra_newsletter_subscribers', function (Blueprint $t) {
                $t->string('mailchimp_status', 20)->nullable();
                $t->timestamp('mailchimp_synced_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_newsletter_subscribers', 'mailchimp_status')) {
            Schema::table('ra_newsletter_subscribers', fn (Blueprint $t) => $t->dropColumn(['mailchimp_status', 'mailchimp_synced_at']));
        }
        Schema::dropIfExists('ra_mailchimp_connections');
        Schema::dropIfExists('ra_paypal_settings');
    }
};
