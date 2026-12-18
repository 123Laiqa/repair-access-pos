<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 18 Dec build list item 6: SEO plans in Marketing → Plans. Basic £10 and Plus £20 a month (owner's prices); the AEO, GEO and
// AI Overviews plans have no price yet, so they show "Price to be confirmed" until Super Admin sets one. Choosing a plan only
// records a request; nothing is charged. Prices and wording are editable in Super Admin → Marketing plans.
return new class extends Migration {
    private const KEYS = ['seo-basic', 'seo-plus', 'ai-search-aeo', 'ai-search-geo', 'ai-search-overviews'];

    public function up(): void
    {
        if (!Schema::hasTable('ra_marketing_plans')) return;
        $now = now();
        $plans = [
            ['seo-basic', 'SEO', 'SEO Basic', 1000, 'Get found on Google: your website pages, listings and Google Business Profile, kept up to date.',
                "Automatic pages for every repair, product and branch\nSitemap and Google schema kept up to date\nPage titles and descriptions checked each month\nOne monthly SEO report"],
            ['seo-plus', 'SEO', 'SEO Plus', 2000, 'Get found on Google: your website pages, listings and Google Business Profile, kept up to date.',
                "Everything in SEO Basic\nGoogle Business Profile checked and kept up to date\nDirectory listings checked so your name, address and phone match\nLinks to your site from trusted local directories tracked\nOne monthly report with what changed"],
            ['ai-search-aeo', 'AI search', 'AEO: answer engines', null, 'Help AI search tools find and recommend your shop: answer engines, AI chat search and Google AI Overviews.',
                "Question-and-answer content for your top repairs\nFAQ schema on your pages\nMonthly check of how answers mention your shop"],
            ['ai-search-geo', 'AI search', 'GEO: AI chat search', null, 'Help AI search tools find and recommend your shop: answer engines, AI chat search and Google AI Overviews.',
                "Clear facts about your shop, prices and areas on your pages\nConsistent details across listings that AI tools read\nMonthly check of AI answers for your area"],
            ['ai-search-overviews', 'AI search', 'AI Overviews', null, 'Help AI search tools find and recommend your shop: answer engines, AI chat search and Google AI Overviews.',
                "Pages written to answer common repair questions\nSchema and page structure Google can summarise\nMonthly check of AI Overviews for your main searches"],
        ];
        foreach ($plans as $i => [$key, $service, $name, $price, $summary, $features]) {
            if (DB::table('ra_marketing_plans')->where('key', $key)->exists()) continue;
            DB::table('ra_marketing_plans')->insert(['key' => $key, 'service' => $service, 'delivery' => null, 'name' => $name, 'summary' => $summary,
                'features' => $features, 'price_pence' => $price, 'sort' => 50 + $i, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('ra_marketing_plans')) return;
        // Only remove the rows nobody has asked for yet.
        $used = Schema::hasTable('ra_marketing_plan_requests') ? DB::table('ra_marketing_plan_requests')->pluck('plan_id')->all() : [];
        DB::table('ra_marketing_plans')->whereIn('key', self::KEYS)->whereNotIn('id', $used)->delete();
    }
};
