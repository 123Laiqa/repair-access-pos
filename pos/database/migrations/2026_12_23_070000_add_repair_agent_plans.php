<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 23 Dec 2026: the four Repair Agent plans in Marketing > Plans, beside the older services. Choosing one only records a
// request; nothing is charged. Prices and wording are editable in Super Admin > Marketing plans.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_marketing_plans')) return;
        $plans = [
            ['lite', 'Lite', 900, 'A helper for your POS and your first marketing.', [
                'Repair Agent: 20 messages a day and 10 voice minutes a month', 'Videos a month: 4 ready-made and 4 trend', '4 banners a month', '8 posts a month to 2 accounts',
                '10 review replies a month', 'Google Ads: daily figures in your POS', 'Google Business Profile: a check of what is missing']],
            ['standard', 'Standard', 1900, 'More help, and your Google profile filled in.', [
                'Repair Agent: 50 messages a day and 30 voice minutes a month', 'Videos a month: 8 ready-made, 6 trend and 1 made for you (up to 15 seconds)', '10 banners a month', '20 posts a month to 3 accounts',
                '30 review replies a month', 'Google Ads: daily figures, a weekly summary and account setup', 'Google Business Profile: filled in once you approve']],
            ['plus', 'Plus', 3900, 'AI runs your first Google Ads campaign.', [
                'Repair Agent: 100 messages a day and 100 voice minutes a month', 'Videos a month: 12 ready-made, 8 trend and 2 made for you (up to 15 seconds)', '20 banners a month', '40 posts a month to 4 accounts',
                '60 review replies a month', 'Google Ads: AI runs one campaign and asks before each change', 'Google Business Profile: weekly posts and a monthly tune-up', 'Listed in 10 UK directories']],
            ['pro', 'Pro', 9900, 'Everything, with the most from Repair Agent Pro.', [
                'Repair Agent Pro: 150 messages a day and 1,200 voice minutes a month', 'Videos a month: 30 ready-made, 12 trend and 3 made for you (up to 30 seconds)', '40 banners a month', '90 posts a month to 4 accounts',
                '150 review replies a month', 'Google Ads: AI runs up to 3 campaigns, with a weekly review', 'Google Business Profile: photos and offers updated every week', 'Listed in 20 directories, kept up to date']],
        ];
        foreach ($plans as $i => [$key, $name, $price, $summary, $features]) {
            DB::table('ra_marketing_plans')->insertOrIgnore(['key' => 'agent-'.$key, 'service' => 'Repair Agent plans', 'delivery' => null, 'name' => $name, 'summary' => $summary,
                'features' => implode("\n", $features), 'price_pence' => $price, 'sort' => $i, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('ra_marketing_plans')) return;
        $used = Schema::hasTable('ra_marketing_plan_requests') ? DB::table('ra_marketing_plan_requests')->pluck('plan_id')->all() : [];
        DB::table('ra_marketing_plans')->whereIn('key', ['agent-lite', 'agent-standard', 'agent-plus', 'agent-pro'])->whereNotIn('id', $used)->delete();
    }
};
