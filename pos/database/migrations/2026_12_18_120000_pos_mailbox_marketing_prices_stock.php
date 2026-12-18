<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner's 18 Dec 2026 POS list (mailbox, marketing, repair price grid, stock). Additive only; every screen that uses
 * these tables is behind its own switch, off by default.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Repair price grid: a price cell can be set to "Ask for quote" instead of a fixed price.
        if (Schema::hasTable('ra_repair_services') && !Schema::hasColumn('ra_repair_services', 'ask_quote')) {
            Schema::table('ra_repair_services', function (Blueprint $t) {
                $t->boolean('ask_quote')->default(false);
            });
        }

        // Website enquiries (quote requests, "can't find my device", contact) that go to the shop's pos@ mailbox.
        if (!Schema::hasTable('ra_website_enquiries')) {
            Schema::create('ra_website_enquiries', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_shop_id')->index();
                $t->string('kind', 20); // quote | not_listed | contact
                $t->string('reference', 20);
                $t->string('request_key', 64)->nullable();
                $t->string('brand', 100)->nullable();
                $t->string('model', 130)->nullable();
                $t->string('repair', 180)->nullable();
                $t->text('message')->nullable();
                $t->string('customer_name', 160);
                $t->string('customer_email', 190);
                $t->string('customer_phone', 40)->nullable();
                $t->string('mailed_to', 190)->nullable();
                $t->string('mail_state', 20)->default('waiting'); // waiting | sent | no_mailbox | failed
                $t->timestamp('mailed_at')->nullable();
                $t->timestamps();
                $t->unique(['ra_shop_id', 'reference']);
                $t->unique(['ra_shop_id', 'request_key']);
            });
        }

        // Marketing plans. Prices stay empty until the owner of Repair Access sets them in Super Admin.
        if (!Schema::hasTable('ra_marketing_plans')) {
            Schema::create('ra_marketing_plans', function (Blueprint $t) {
                $t->id();
                $t->string('key', 40)->unique();
                $t->string('service', 80)->nullable(); // e.g. Local SEO; plans with the same service are shown together
                $t->string('delivery', 20)->nullable(); // AI | Human | AI + Human
                $t->string('name', 80);
                $t->string('summary', 255)->nullable();
                $t->text('features')->nullable(); // one feature per line
                $t->unsignedInteger('price_pence')->nullable(); // per month; null = not set yet
                $t->unsignedSmallInteger('sort')->default(0);
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
            // Draft marketing prices from Dot (18 Dec 2026), awaiting the owner's review: GBP per shop per month, one row per service and delivery
            // level. A shop can choose one service or combine several. Ad spend is separate and paid by the shop.
            $now = now();
            $services = [
                ['google-ads', 'Google Ads management', [7900, 17900, 13900], "One existing Search campaign\nWeekly checks\nOne monthly report\nAd spend is separate and paid by the shop\nNew campaign builds, tracking repairs and policy appeals are quoted separately"],
                ['local-seo', 'Local SEO', [6900, 19900, 14900], "One location\nGoogle Business Profile and local listing review\nUp to two page recommendations\nOne monthly report"],
                ['social', 'Social media management', [5900, 15900, 11900], "Eight original posts a month across up to two agreed channels\nCaptions\nScheduling where connected\nMonthly summary"],
                ['graphics', 'Banners and graphics', [2900, 8900, 5900], "Four static designs a month\nOne size each\nOne revision round"],
                ['videos', 'Short videos and reels', [4900, 14900, 9900], "Two edits a month, up to 30 seconds each\nMade from shop-supplied material\nCaptions\nOne revision round"],
            ];
            $levels = [['ai', 'AI'], ['human', 'Human'], ['ai-human', 'AI + Human']];
            $sort = 0;
            foreach ($services as [$key, $name, $prices, $features]) {
                foreach ($levels as $i => [$lk, $label]) {
                    \Illuminate\Support\Facades\DB::table('ra_marketing_plans')->insert(['key' => $key.'-'.$lk, 'service' => $name, 'delivery' => $label,
                        'name' => $name.' ('.$label.')', 'summary' => null, 'features' => $features, 'price_pence' => $prices[$i],
                        'sort' => $sort++, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
        if (!Schema::hasTable('ra_marketing_plan_requests')) {
            Schema::create('ra_marketing_plan_requests', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_shop_id')->index();
                $t->foreignId('plan_id');
                $t->foreignId('requested_by');
                $t->string('status', 12)->default('requested'); // requested | subscribed | cancelled
                $t->unsignedInteger('price_pence')->nullable(); // the price shown when the shop chose the plan
                $t->foreignId('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->timestamps();
            });
        }

        // Super Admin > Mailbox settings: price per mailbox and free trial. Charging stays off (RA_MAILBOX_CHARGING_ENABLED),
        // so shops create mailboxes free until prices are turned on.
        if (!Schema::hasTable('ra_mailbox_pricing')) {
            Schema::create('ra_mailbox_pricing', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('price_pence')->nullable(); // per mailbox per month; null = not set
                $t->unsignedSmallInteger('trial_days')->default(0);
                $t->foreignId('updated_by')->nullable();
                $t->timestamps();
            });
        }

        // Google Ads "Control my budget": the daily amount the shop wants to spend. Stored only; nothing is sent to Google here.
        if (!Schema::hasTable('ra_marketing_ad_budgets')) {
            Schema::create('ra_marketing_ad_budgets', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_shop_id')->unique();
                $t->unsignedInteger('daily_pence'); // 0 = stop all ads
                $t->foreignId('set_by');
                $t->timestamps();
            });
        }

        // Marketing Studio chat window.
        if (!Schema::hasTable('ra_marketing_studio_chats')) {
            Schema::create('ra_marketing_studio_chats', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ra_shop_id')->index();
                $t->foreignId('user_id');
                $t->string('title', 120);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_marketing_studio_messages')) {
            Schema::create('ra_marketing_studio_messages', function (Blueprint $t) {
                $t->id();
                $t->foreignId('chat_id')->index();
                $t->foreignId('ra_shop_id')->index();
                $t->string('role', 10); // user | assistant
                $t->text('body');
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_marketing_studio_messages');
        Schema::dropIfExists('ra_marketing_studio_chats');
        Schema::dropIfExists('ra_marketing_plan_requests');
        Schema::dropIfExists('ra_marketing_plans');
        Schema::dropIfExists('ra_marketing_ad_budgets');
        Schema::dropIfExists('ra_mailbox_pricing');
        Schema::dropIfExists('ra_website_enquiries');
        if (Schema::hasTable('ra_repair_services') && Schema::hasColumn('ra_repair_services', 'ask_quote')) {
            Schema::table('ra_repair_services', function (Blueprint $t) {
                $t->dropColumn('ask_quote');
            });
        }
    }
};
