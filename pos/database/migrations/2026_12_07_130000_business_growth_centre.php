<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business Growth Centre foundation (feature-flagged): ten services, each offered as AI Plan, Human Plan or AI + Human Plan
 * with versioned, Super-Admin-configured prices (no prices in code), private offers per shop, and accepted agreements
 * that snapshot exactly what the shop accepted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_growth_services', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->unique();
            $t->string('name', 120);
            $t->text('description');
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('enabled')->default(false);
            $t->json('modes_enabled')->nullable(); // subset of ai, human, hybrid
            $t->timestamps();
        });
        Schema::create('ra_growth_offers', function (Blueprint $t) {
            $t->id();
            $t->string('service_key', 40);
            $t->string('mode', 10); // ai, human, hybrid
            $t->unsignedBigInteger('ra_shop_id')->nullable(); // set = private offer for that shop only
            $t->unsignedInteger('version');
            $t->unsignedInteger('price_pence')->nullable(); // null = quote on request
            $t->string('currency', 3)->default('GBP');
            $t->string('tax_treatment', 30)->default('standard_rated');
            $t->string('frequency', 120)->nullable();
            $t->text('inclusions')->nullable();
            $t->string('limits', 255)->nullable();
            $t->string('turnaround', 120)->nullable();
            $t->string('approvals', 255)->nullable();
            $t->boolean('published')->default(false);
            $t->date('effective_from');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['service_key', 'mode', 'ra_shop_id']);
        });
        Schema::create('ra_growth_agreements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('status', 24); // quote_requested, awaiting_billing, pending_payment, active, cancelled, payment_failed
            $t->json('lines');        // snapshot: service, mode, offer id + version, price, inclusions, limits
            $t->unsignedInteger('monthly_total_pence')->default(0);
            $t->string('currency', 3)->default('GBP');
            $t->unsignedBigInteger('accepted_by');
            $t->timestamp('accepted_at');
            $t->string('idempotency_key', 80)->unique();
            $t->string('stripe_session_id', 120)->nullable();
            $t->string('stripe_subscription_id', 120)->nullable();
            $t->string('crm_status', 20)->default('pending'); // pending, sent, failed
            $t->string('crm_ref', 40)->nullable();
            $t->unsignedSmallInteger('crm_attempts')->default(0);
            $t->timestamp('crm_synced_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
        $services = [
            ['google_ads', 'Google Ads management', 'Campaign checks, budget and bid suggestions, call and lead reporting. Changes that raise spend always need your approval.'],
            ['seo', 'SEO management', 'Technical checks, local search visibility, keyword research and monthly reports from your own Search Console and Analytics.'],
            ['social', 'Social media management', 'A weekly content calendar, captions, banners and reels prepared from your shop, offers and stock — published after approval.'],
            ['design', 'Graphic design and banner creation', 'Posts, banners and printed material in your brand colours and sizes, with previews and revisions.'],
            ['video', 'Video and reel creation', 'Short videos and reels for social channels, with previews and revisions.'],
            ['website', 'Website development and maintenance', 'Changes and fixes to your website, tested on a preview before anything goes live.'],
            ['support', 'Customer support', 'Help answering your customers’ questions within agreed hours and rules.'],
            ['sales', 'Sales and lead generation', 'Finding and following up local business leads with consent-aware outreach.'],
            ['admin', 'Business administration', 'Help with admin tasks, follow-ups and summaries.'],
            ['hr_invoices', 'HR management and invoice follow-ups', 'Rota, leave and invoice-reminder admin. Decisions about people and money stay with you.'],
        ];
        foreach ($services as $i => [$k, $n, $d]) {
            DB::table('ra_growth_services')->insertOrIgnore(['key' => $k, 'name' => $n, 'description' => $d, 'sort' => $i, 'enabled' => false,
                'modes_enabled' => json_encode(['ai', 'human', 'hybrid']), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_growth_agreements');
        Schema::dropIfExists('ra_growth_offers');
        Schema::dropIfExists('ra_growth_services');
    }
};
