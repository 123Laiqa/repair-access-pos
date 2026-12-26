<?php

namespace App\Services\Marketing\Social;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Three ideas at a time: what worked for a shop being watched, what the shop's own POS shows, and a tip people like. */
final class Ideas
{
    public const FROM = ['seen' => ['A shop you watch', 'star'], 'own' => ['Your own POS', 'screen'], 'tip' => ['A handy tip', 'bulb']];

    /** @return list<array{key:string, from:string, why:string, draft:array}> */
    public static function three(int $shop): array
    {
        $day = CarbonImmutable::now('Europe/London'); $no = DB::table('ra_idea_passes')->where('ra_shop_id', $shop)->pluck('from_key')->concat(DB::table('ra_week_posts')->where('ra_shop_id', $shop)->where('day', '>=', $day->subDays(21)->toDateString())->pluck('from_key'))->filter()->flip();
        $try = function (string $key, string $from, string $why) use ($shop, $no) { $d = isset($no[$key]) ? null : Drafts::make($shop, $key); return $d ? ['key' => $key, 'from' => $from, 'why' => $why, 'draft' => $d] : null; };
        $seen = []; $own = []; $tips = [];
        foreach (WatchShops::list($shop)->filter(fn ($w) => !empty($w->figures['best']['topic']) && ($w->figures['usual'] ?? 0) > 0 && $w->figures['best']['likes'] > $w->figures['usual'])->sortByDesc(fn ($w) => $w->figures['best']['likes'] / $w->figures['usual']) as $w) {
            if ($i = $try("seen:$w->id:{$w->figures['best']['topic']}", 'seen', $w->name.($w->town ? " in $w->town" : '').' got '.number_format($w->figures['best']['likes']).' likes for a post about '.mb_strtolower(Drafts::TOPICS[$w->figures['best']['topic']]).'. They usually get about '.number_format($w->figures['usual']).'.')) $seen[] = $i;
            if (count($seen) > 2) break;
        }
        foreach (Facts::phones($shop) as $p) if ($i = $try("phone:$p->id", 'own', $p->stock == 1 ? 'You have one on the shelf, with a price.' : "You have $p->stock on the shelf, with a price.")) { $own[] = $i; break; }
        foreach (Facts::offers($shop, $day->toDateString()) as $o) if ($i = $try("offer:$o->id", 'own', "You made the code $o->code. A post tells people it is there.")) { $own[] = $i; break; }
        $did = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('created_at', '>=', now()->subDays(60))->whereNotNull('ra_repair_service_id')->groupBy('ra_repair_service_id')->selectRaw('ra_repair_service_id id, COUNT(*) n')->pluck('n', 'id');
        foreach (Facts::repairs($shop) as $r) { if (count($own) > 3) break; if ($i = $try("repair:$r->id", 'own', ($n = $did[$r->id] ?? 0) ? "You did $n of these in the last 60 days." : 'It is on your price list, and nobody has booked one lately.')) $own[] = $i; }
        $keys = array_keys(Drafts::TIPS); foreach (range(0, count($keys) - 1) as $n) if ($i = $try('tip:'.$keys[($shop + (int) $day->format('W') + $n) % count($keys)], 'tip', 'A care tip helps people and needs no photo.')) $tips[] = $i;
        $out = array_filter([array_shift($seen), array_shift($own), array_shift($tips)]);

        return array_slice([...$out, ...$seen, ...$own, ...$tips], 0, 3);
    }

    public static function pass(User $u, string $key): void
    {
        DB::table('ra_idea_passes')->insertOrIgnore(['ra_shop_id' => $u->ra_shop_id, 'from_key' => mb_substr($key, 0, 80), 'created_at' => now(), 'updated_at' => now()]);
    }
}
