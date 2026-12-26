<?php

namespace App\Services\Marketing\Social;

use App\Models\User;
use App\Services\AgentPro\EvaVoice;
use App\Services\Marketing\Screens\Screens;
use Illuminate\Support\Facades\{DB, Schema};

/** Which shops have Eva's social screens, and the counts beside them in the menu. */
final class Social
{
    public static function on(int $shop): bool
    {
        static $yes = false; // only a yes is remembered
        return $shop > 0 && EvaVoice::named((string) config('ra_social_screens.shops'), $shop) && Screens::on($shop) && ($yes = $yes || Schema::hasTable('ra_buyer_messages'));
    }

    public static function for(?User $u): bool
    {
        return Screens::for($u) && self::on((int) $u->ra_shop_id);
    }

    /** The three lines under Summary. The number is what waits for a yes or an answer. */
    public static function menu(User $u): array
    {
        if (!self::for($u)) return [];
        $line = fn ($key, $label, $icon, $route, $n) => ['key' => $key, 'label' => $label, 'icon' => $icon, 'url' => route($route, [], false), 'off' => false, 'n' => $n];
        return [...(FacebookSell::for($u) ? [$line('sell', 'Sell on Facebook', 'bag', 'ra.social.sell', 0)] : []), $line('week', 'Week plan', 'cal', 'ra.social.week', WeekPlan::waiting((int) $u->ra_shop_id)), $line('ideas', 'Post ideas', 'bulb', 'ra.social.ideas', 0),
            $line('buyers', 'Buyer messages', 'bag', 'ra.social.buyers', BuyerMessages::waiting($u))];
    }

    public static function log(int $actor, ?int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
