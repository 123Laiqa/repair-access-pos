<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * SEO A3b: promotion suggestions from the shop's own sales and repairs, owner approval, and Google posts.
 * An approved promotion becomes an approved Google offer post. Promotions are not applied at the till yet:
 * staff honour them by hand until checkout support is approved.
 */
final class RaGbpPosts
{
    public const BODY_MAX = 1500;
    public const TITLE_MAX = 58;
    public const TYPES = ['update' => 'Update', 'offer' => 'Offer', 'event' => 'Event'];
    public const CTAS = ['LEARN_MORE' => 'Learn more', 'BOOK' => 'Book', 'ORDER' => 'Order online', 'SHOP' => 'Buy'];
    public const KINDS = ['percent' => '% off', 'amount' => '£ off', 'extra' => 'Something extra (free item or service)'];

    /** Google rejects posts that contain phone numbers; the call button covers that. */
    public static function hasPhoneNumber(string $text): bool
    {
        return (bool) preg_match('/(?:\+44\s?|\b0)(?:\d[\s\-]?){9,10}\b/', $text);
    }

    /** Ready-to-edit promotion ideas for one branch, from its own trading pattern and the calendar. */
    public static function suggestions(int $shop, object $branch, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now('Europe/London')->startOfDay();
        $out = [];

        // 1. Quiet weekday: the open day with clearly less trade than the others over the last eight weeks.
        $since = $today->subDays(56);
        $dates = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->where('status', 'completed')
            ->where('created_at', '>=', $since)->pluck('created_at')
            ->merge(DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->where('status', '!=', 'cancelled')
                ->where('created_at', '>=', $since)->pluck('created_at'));
        $closed = DB::table('ra_branch_hours')->where('ra_branch_id', $branch->id)->where('closed', 1)->pluck('weekday')->map(fn ($d) => (int) $d)->all();
        $open = array_values(array_diff(DB::table('ra_branch_hours')->where('ra_branch_id', $branch->id)->exists() ? range(1, 7) : range(1, 6), $closed));
        if ($dates->count() >= 20 && count($open) >= 3) {
            $per = array_fill_keys($open, 0);
            foreach ($dates as $d) {
                $w = CarbonImmutable::parse($d, 'UTC')->setTimezone('Europe/London')->isoWeekday();
                if (isset($per[$w])) $per[$w]++;
            }
            $avg = array_sum($per) / count($per);
            asort($per);
            $quiet = array_key_first($per);
            if ($avg > 0 && $per[$quiet] < 0.6 * $avg) {
                $day = CarbonImmutable::create(2026, 1, 4 + $quiet)->format('l'); // 5 Jan 2026 is a Monday
                $start = $today->next($quiet);
                $out[] = ['key' => 'quiet-'.$quiet, 'title' => $day.' repair offer: 10% off',
                    'why' => $day.'s are your quietest day ('.$per[$quiet].' sales and repairs in 8 weeks against an average of '.round($avg).'). An offer can fill the gap.',
                    'offer_kind' => 'percent', 'value' => 10, 'applies_to' => 'All repairs booked in on a '.$day,
                    'starts_on' => $start->toDateString(), 'ends_on' => $start->addWeeks(4)->toDateString(), 'terms' => 'Repairs booked in on '.$day.'s only. One discount per repair.'];
            }
        }

        // 2. Slow stock: in stock here for 60+ days with no sale at this branch.
        $slowSince = $today->subDays(60);
        $sold = DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->where('s.ra_shop_id', $shop)->where('s.ra_branch_id', $branch->id)
            ->where('s.created_at', '>=', $slowSince)->whereNotNull('l.ra_product_id')->distinct()->pluck('l.ra_product_id');
        $slow = DB::table('ra_stocks as st')->join('ra_products as p', 'p.id', '=', 'st.ra_product_id')
            ->where('st.ra_shop_id', $shop)->where('st.ra_branch_id', $branch->id)->where('st.quantity', '>', 0)->where('p.ra_shop_id', $shop)
            ->where('p.price_pence', '>', 0)->where('p.created_at', '<', $slowSince)->whereNotIn('p.id', $sold)
            ->orderByRaw('st.quantity * p.price_pence desc')->limit(5)->get(['p.name', 'st.quantity', 'p.price_pence']);
        if ($slow->count() >= 2) {
            $names = $slow->pluck('name')->map(fn ($n) => (string) $n)->all();
            $out[] = ['key' => 'slow-stock', 'title' => 'Clearance: 15% off selected items',
                'why' => count($names).' items have not sold here in 60 days: '.implode(', ', $names).'. A short offer frees the cash.',
                'offer_kind' => 'percent', 'value' => 15, 'applies_to' => mb_substr(implode(', ', $names), 0, 160),
                'starts_on' => $today->addDay()->toDateString(), 'ends_on' => $today->addDays(15)->toDateString(), 'terms' => 'While stocks last. Selected items only.'];
        }

        // 3. Calendar moments 10 to 45 days away.
        foreach (self::moments($today) as $m) {
            $lead = $today->diffInDays($m['date'], false);
            if ($lead < 10 || $lead > 45) continue;
            $out[] = ['key' => $m['key'].'-'.$m['date']->year, 'title' => $m['title'], 'why' => $m['why'].' ('.$m['date']->format('j M').').',
                'offer_kind' => $m['kind'], 'value' => $m['value'], 'applies_to' => $m['applies_to'],
                'starts_on' => max($m['date']->subDays($m['run']), $today)->toDateString(), 'ends_on' => $m['date']->toDateString(), 'terms' => $m['terms']];
        }
        return $out;
    }

    private static function moments(CarbonImmutable $today): array
    {
        $out = [];
        foreach ([$today->year, $today->year + 1] as $y) {
            $easter = RaGbp::easter($y);
            $list = [
                ['valentines', CarbonImmutable::create($y, 2, 14), 'Valentine’s: 10% off phone cases', 'Cases and accessories make easy gifts', 'percent', 10, 'Phone cases and accessories', 10, 'In store while stocks last.'],
                ['mothers-day', $easter->subDays(21), 'Mother’s Day: 10% off battery replacements', 'A new battery is a practical gift', 'percent', 10, 'Battery replacements', 14, 'Selected models. One discount per repair.'],
                ['fathers-day', CarbonImmutable::create($y, 6, 1)->subDay()->next(CarbonImmutable::SUNDAY)->addWeeks(2), 'Father’s Day: 10% off battery replacements', 'A new battery is a practical gift', 'percent', 10, 'Battery replacements', 14, 'Selected models. One discount per repair.'],
                ['back-to-school', CarbonImmutable::create($y, 9, 1), 'Back to school: 10% off laptop and tablet repairs', 'Students need working devices for the new term', 'percent', 10, 'Laptop and tablet repairs', 21, 'Show a valid student or school ID.'],
                ['black-friday', CarbonImmutable::create($y, 11, 1)->subDay()->next(CarbonImmutable::FRIDAY)->addWeeks(3), 'Black Friday: 15% off accessories', 'Shoppers expect Black Friday deals', 'percent', 15, 'All accessories', 4, 'In store while stocks last.'],
                ['christmas', CarbonImmutable::create($y, 12, 24), 'Christmas: free screen protector with any screen repair', 'Busy gifting season, and new phones need protecting', 'extra', null, 'Screen repairs', 21, 'One free screen protector per screen repair, subject to availability.'],
            ];
            foreach ($list as [$key, $date, $title, $why, $kind, $value, $applies, $run, $terms]) {
                $out[] = ['key' => $key, 'date' => $date, 'title' => $title, 'why' => $why, 'kind' => $kind, 'value' => $value, 'applies_to' => $applies, 'run' => $run, 'terms' => $terms];
            }
        }
        return $out;
    }

    /** Google offer post text for an approved promotion. */
    public static function offerText(object $promo, string $shopName, string $branchName): string
    {
        $what = match ($promo->offer_kind) {
            'percent' => $promo->value.'% off '.mb_strtolower($promo->applies_to),
            'amount' => '£'.RaSeo::money($promo->value / 100).' off '.mb_strtolower($promo->applies_to),
            default => $promo->applies_to,
        };
        $text = $promo->title.'. '.ucfirst($what).' at '.$shopName.' '.$branchName.', '.CarbonImmutable::parse($promo->starts_on)->format('j M')
            .' to '.CarbonImmutable::parse($promo->ends_on)->format('j M Y').'.';
        return mb_substr($text, 0, self::BODY_MAX);
    }

    public static function proposePromotion(object $user, int $shop, int $branch, array $d, ?string $recKey): array
    {
        $id = DB::table('ra_seo_promotions')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'rec_key' => $recKey,
            'title' => $d['title'], 'offer_kind' => $d['offer_kind'], 'value' => $d['value'] ?? null, 'applies_to' => $d['applies_to'],
            'starts_on' => $d['starts_on'], 'ends_on' => $d['ends_on'], 'terms' => $d['terms'] ?? null, 'status' => 'pending',
            'requested_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        if ($user->ra_role === 'owner') self::decidePromotion($id, $user, true);
        return ['id' => $id, 'applied' => $user->ra_role === 'owner'];
    }

    /** Approving a promotion also creates its Google offer post, approved by the same owner. */
    public static function decidePromotion(int $id, object $owner, bool $approve, ?string $note = null): void
    {
        DB::transaction(function () use ($id, $owner, $approve, $note) {
            $p = DB::table('ra_seo_promotions')->where('id', $id)->where('ra_shop_id', $owner->ra_shop_id)->lockForUpdate()->first();
            abort_unless($p && $p->status === 'pending', 409, 'This promotion has already been decided.');
            DB::table('ra_seo_promotions')->where('id', $id)->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $owner->id,
                'decided_at' => now(), 'decision_note' => $note, 'updated_at' => now()]);
            if (!$approve) return;
            $shopName = (string) DB::table('ra_shops')->where('id', $p->ra_shop_id)->value('name');
            $branchName = (string) DB::table('ra_branches')->where('id', $p->ra_branch_id)->value('name');
            DB::table('ra_gbp_posts')->insert(['ra_shop_id' => $p->ra_shop_id, 'ra_branch_id' => $p->ra_branch_id, 'type' => 'offer', 'title' => $p->title,
                'body' => self::offerText($p, $shopName, $branchName), 'starts_on' => $p->starts_on, 'ends_on' => $p->ends_on, 'terms' => $p->terms,
                'ra_seo_promotion_id' => $p->id, 'status' => 'approved', 'requested_by' => $p->requested_by, 'decided_by' => $owner->id, 'decided_at' => now(),
                'created_at' => now(), 'updated_at' => now()]);
        });
    }

    public static function proposePost(object $user, int $shop, int $branch, array $d): array
    {
        $owner = $user->ra_role === 'owner';
        $id = DB::table('ra_gbp_posts')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'type' => $d['type'], 'title' => $d['title'] ?? null,
            'body' => $d['body'], 'starts_on' => $d['starts_on'] ?? null, 'ends_on' => $d['ends_on'] ?? null, 'coupon' => $d['coupon'] ?? null, 'terms' => $d['terms'] ?? null,
            'cta_type' => $d['cta_type'] ?? null, 'cta_url' => $d['cta_url'] ?? null, 'media_id' => $d['media_id'] ?? null, 'status' => $owner ? 'approved' : 'pending',
            'requested_by' => $user->id, 'decided_by' => $owner ? $user->id : null, 'decided_at' => $owner ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
        return ['id' => $id, 'applied' => $owner];
    }

    public static function decidePost(int $id, object $owner, bool $approve, ?string $note = null): void
    {
        $n = DB::table('ra_gbp_posts')->where('id', $id)->where('ra_shop_id', $owner->ra_shop_id)->where('status', 'pending')
            ->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $owner->id, 'decided_at' => now(), 'decision_note' => $note, 'updated_at' => now()]);
        abort_unless($n === 1, 409, 'This post has already been decided.');
    }
}

