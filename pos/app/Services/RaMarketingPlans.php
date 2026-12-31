<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marketing plans and the Studio chat (owner's list, 18 Dec 2026, item 2).
 * A shop asks for a plan; nothing is charged here. Super Admin marks the request as subscribed once payment is
 * arranged. Until then every Studio chat reply asks the shop to connect and subscribe.
 */
final class RaMarketingPlans
{
    public const NOT_SUBSCRIBED = 'Please connect and subscribe to a plan.';

    public const SAMPLE_PROMPTS = [
        'Design me a banner for 20% off screen repairs',
        'Make me a short video of a battery swap',
        'Write a Facebook post for our Saturday opening hours',
        'Plan a week of Instagram posts',
    ];

    /** Read-only chats that explain the Studio. Shown in the sidebar for every shop. */
    public const STARTER_CHATS = [
        'welcome' => ['What is Marketing Studio?', [
            ['user', 'What can Marketing Studio do for my shop?'],
            ['assistant', "Ask here for banners, short videos and posts for Facebook, Instagram, TikTok and Google. I write them in your shop's name, you check them, and nothing is posted until you say so."],
        ]],
        'plans' => ['How plans work', [
            ['user', 'Do I need a plan?'],
            ['assistant', 'Yes. Pick a plan on the Plans tab first. Once Repair Access switches your plan on, this chat starts making designs and posts for you.'],
        ]],
        'connect' => ['Connecting your pages', [
            ['user', 'How do I connect my Facebook page?'],
            ['assistant', 'On the Marketing overview, press Connect on the Facebook card and sign in with Facebook yourself. Repair Access never sees your password.'],
        ]],
    ];

    public static function plansOn(): bool
    {
        return RaMarketing::enabled() && (bool) config('ra_marketing.plans') && Schema::hasTable('ra_marketing_plans');
    }

    public static function chatOn(): bool
    {
        return RaMarketing::enabled() && (bool) config('ra_marketing.studio_chat') && Schema::hasTable('ra_marketing_studio_chats');
    }

    public static function adsSampleOn(): bool
    {
        return RaMarketing::enabled() && (bool) config('ra_marketing.google_ads_sample');
    }

    public static function channelCardsOn(): bool
    {
        return RaMarketing::enabled() && (bool) config('ra_marketing.channel_cards');
    }

    public static function plans(bool $activeOnly = true)
    {
        return DB::table('ra_marketing_plans')->when($activeOnly, fn ($q) => $q->where('active', true))->orderBy('sort')->orderBy('id')->get();
    }

    public static function latestRequest(int $shop): ?object
    {
        if (!Schema::hasTable('ra_marketing_plan_requests')) return null;
        return DB::table('ra_marketing_plan_requests')->where('ra_shop_id', $shop)->whereIn('status', ['requested', 'subscribed'])->orderByDesc('id')->first();
    }

    /** Every open request (requested or subscribed) for the shop, newest first. A shop can combine several services. */
    public static function openRequests(int $shop)
    {
        if (!Schema::hasTable('ra_marketing_plan_requests')) return collect();
        return DB::table('ra_marketing_plan_requests')->where('ra_shop_id', $shop)->whereIn('status', ['requested', 'subscribed'])->orderByDesc('id')->get();
    }

    /** The service a plan belongs to; plans without one stand alone. */
    public static function serviceOf(object $plan): string
    {
        return (string) (($plan->service ?? null) ?: $plan->name);
    }

    /** The plans a shop picks one of. */
    public static function sameService(object $plan): array
    {
        return DB::table('ra_marketing_plans')->get()->filter(fn ($p) => self::serviceOf($p) === self::serviceOf($plan))->pluck('id')->all();
    }

    /** Saves the shop's choice of a plan. Nothing is charged here. */
    public static function choose(int $shop, object $plan, int $actor): void
    {
        DB::transaction(function () use ($shop, $plan, $actor) {
            // Shops can combine services: a new choice only replaces a pending choice for the same service.
            $old = DB::table('ra_marketing_plan_requests')->where('ra_shop_id', $shop)->where('status', 'requested')->whereIn('plan_id', self::sameService($plan))->pluck('id')->all();
            DB::table('ra_marketing_plan_requests')->whereIn('id', $old)->update(['status' => 'cancelled', 'updated_at' => now()]);
            RaBankTransfer::drop($old, $actor);
            DB::table('ra_marketing_plan_requests')->insert(['ra_shop_id' => $shop, 'plan_id' => $plan->id, 'requested_by' => $actor, 'status' => 'requested',
                'price_pence' => $plan->price_pence, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    public static function subscribed(int $shop): bool
    {
        if (RaKeepFree::on()) return true;   // Keep it free: the Studio works for every shop
        return Schema::hasTable('ra_marketing_plan_requests')
            && DB::table('ra_marketing_plan_requests')->where('ra_shop_id', $shop)->where('status', 'subscribed')->exists();
    }

    /** The reply the Studio gives today. AI keys are added later in Super Admin, so a subscribed shop gets a holding reply. */
    public static function reply(int $shop): string
    {
        return self::subscribed($shop)
            ? 'Thanks, I have saved your request. The Repair Access team is finishing the Studio set-up and will switch on replies here soon.'
            : self::NOT_SUBSCRIBED;
    }

    public const ADS_SAMPLE_CAMPAIGNS = ['Phone repairs, Burnley (sample)', 'Screen repairs, Lancashire (sample)', 'All campaigns'];

    /**
     * Ten sample rows for the Google Ads window. Caller numbers are from Ofcom's drama range
     * (07700 900000 to 07700 900999), which reaches no one. Dates are always "yesterday".
     */
    public static function adsSampleRows(): array
    {
        $day = now()->subDay();
        $rows = [
            ['09:14', 'iphone screen repair near me', 'BB11, Burnley', 'call', '07700 900142', 192, 62],
            ['09:47', 'samsung battery replacement', 'BB10, Burnley', 'directions', null, null, 55],
            ['10:22', 'phone repair burnley', 'BB12, Padiham', 'call', '07700 900387', 108, 58],
            ['11:05', 'cracked ipad screen fix', 'BB5, Accrington', 'call', '07700 900051', 270, 67],
            ['12:31', 'phone shop open now', 'BB11, Burnley', 'directions', null, null, 51],
            ['13:58', 'iphone 15 back glass repair', 'BB9, Nelson', 'call', '07700 900729', 125, 70],
            ['15:16', 'water damaged phone repair', 'BB4, Rawtenstall', 'call', '07700 900264', 341, 64],
            ['16:40', 'sell my old iphone', 'BB11, Burnley', 'directions', null, null, 53],
            ['17:22', 'pixel charging port repair', 'BB8, Colne', 'call', '07700 900918', 52, 57],
            ['18:09', 'same day phone repair', 'BB10, Burnley', 'call', '07700 900603', 157, 66],
        ];
        return array_map(fn ($r) => ['date' => $day->format('j M'), 'time' => $r[0], 'keyword' => $r[1], 'area' => $r[2], 'action' => $r[3],
            'caller' => $r[4], 'seconds' => $r[5], 'cost_pence' => $r[6]], $rows);
    }
}
