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
                $t->string('name', 80);
                $t->string('summary', 255)->nullable();
                $t->text('features')->nullable(); // one feature per line
                $t->unsignedInteger('price_pence')->nullable(); // per month; null = not set yet
                $t->unsignedSmallInteger('sort')->default(0);
                $t->boolean('active')->default(true);
                $t->timestamps();
            });
            // Draft plans for the owner to edit in Super Admin > Marketing plans. Prices stay empty until they set them.
            $now = now();
            foreach ([
                ['starter', 'Starter', 'Get your shop seen online.', "Google Business Profile posts\nFacebook and Instagram posts\nMarketing Studio chat"],
                ['growth', 'Growth', 'More posts and paid ads.', "Everything in Starter\nTikTok posts\nGoogle Ads results on your POS\nBanners and short videos"],
                ['pro', 'Pro', 'Done-with-you marketing for busy shops.', "Everything in Growth\nMonthly campaign plan\nPriority help from the Repair Access team"],
            ] as $i => [$key, $name, $summary, $features]) {
                \Illuminate\Support\Facades\DB::table('ra_marketing_plans')->insert(['key' => $key, 'name' => $name, 'summary' => $summary, 'features' => $features,
                    'price_pence' => null, 'sort' => $i, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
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
        Schema::dropIfExists('ra_website_enquiries');
        if (Schema::hasTable('ra_repair_services') && Schema::hasColumn('ra_repair_services', 'ask_quote')) {
            Schema::table('ra_repair_services', function (Blueprint $t) {
                $t->dropColumn('ask_quote');
            });
        }
    }
};
