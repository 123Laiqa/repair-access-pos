<?php

namespace App\Services\Marketing\Social;

use App\Services\RaWebsiteSettings;
use App\Services\Website\RaAppointments;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Schema};

/** What Eva may say: only things the POS really holds. A missing price, count or time stays missing. */
final class Facts
{
    public static function shop(int $shop): object
    {
        return DB::table('ra_shops')->find($shop);
    }

    public static function branch(int $shop, ?int $id = null): ?object
    {
        $id ??= app(RaWebsiteSettings::class)->mainBranchId($shop);
        $q = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at');

        return ($id ? (clone $q)->where('id', $id)->first() : null) ?? $q->orderBy('id')->first();
    }

    /** Is the shop shut that day? Null when the shop has not saved its opening hours. */
    public static function closed(int $shop, ?object $branch, string $day): ?bool
    {
        if (!$branch) return null;
        if (RaAppointments::closedOn($shop, (int) $branch->id, $day)) return true;
        if (Schema::hasTable('ra_branch_closures') && DB::table('ra_branch_closures')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->whereDate('closed_on', $day)->exists()) return true;
        $h = DB::table('ra_branch_hours')->where('ra_branch_id', $branch->id)->where('weekday', CarbonImmutable::parse($day)->isoWeekday())->first();

        return $h ? (bool) $h->closed || !$h->opens : null;
    }

    /** Days shut out of the usual pattern in the next fortnight, such as a bank holiday. @return list<string> */
    public static function specialClosures(int $shop, ?object $branch, CarbonImmutable $from): array
    {
        if (!$branch) return [];
        $a = $from->toDateString(); $b = $from->addDays(14)->toDateString(); $days = collect();
        if (RaAppointments::available()) $days = $days->concat(DB::table('ra_branch_blocked_dates')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->whereBetween('blocked_on', [$a, $b])->pluck('blocked_on'));
        if (Schema::hasTable('ra_branch_closures')) $days = $days->concat(DB::table('ra_branch_closures')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->whereBetween('closed_on', [$a, $b])->pluck('closed_on'));

        return $days->map(fn ($d) => substr((string) $d, 0, 10))->unique()->sort()->values()->all();
    }

    /** A capital at the start of a sentence; iPhone and iPad keep their own small i. */
    public static function cap(string $s): string { return preg_match('/^i[A-Z]/', $s) ? $s : ucfirst($s); }

    /** Discounts the shop has already agreed: its own live codes. */
    public static function offers(int $shop, string $day): \Illuminate\Support\Collection
    {
        if (!Schema::hasTable('ra_promo_codes')) return collect();
        return DB::table('ra_promo_codes')->where('ra_shop_id', $shop)->where('active', 1)->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $day))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $day))->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('uses', '<', 'max_uses'))->orderByDesc('id')->limit(10)->get();
    }

    /** Repairs with a real price, the ones booked most lately first. */
    public static function repairs(int $shop, int $n = 12): \Illuminate\Support\Collection
    {
        $often = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('created_at', '>=', now()->subDays(60))->whereNotNull('ra_repair_service_id')->groupBy('ra_repair_service_id')->selectRaw('ra_repair_service_id id, COUNT(*) n')->orderByDesc('n')->limit(40)->pluck('n', 'id');
        $q = fn () => DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', 1)->where('ask_quote', 0)->where('price_pence', '>', 0);

        return $q()->whereIn('id', $often->keys())->get()->sortByDesc(fn ($r) => $often[$r->id])->concat($q()->orderByDesc('id')->limit($n)->get())->unique('id')->take($n)->values();
    }

    /** Phones on the shelf with a price and a place on the website. */
    public static function phones(int $shop, int $n = 6): \Illuminate\Support\Collection
    {
        return DB::table('ra_products as p')->join('ra_stocks as s', 's.ra_product_id', '=', 'p.id')->where('p.ra_shop_id', $shop)->where('s.ra_shop_id', $shop)->where('p.is_active', 1)->where('p.serialized', 1)->where('p.publish_website', 1)
            ->where('p.ask_quote', 0)->where('p.price_pence', '>', 0)->groupBy('p.id', 'p.name', 'p.price_pence', 'p.website_price_pence')->havingRaw('SUM(s.quantity) > 0')->orderByDesc('p.id')->limit($n)
            ->get(['p.id', 'p.name', 'p.price_pence', 'p.website_price_pence', DB::raw('SUM(s.quantity) as stock')]);
    }

    public static function pounds(int $pence): string
    {
        return '£'.number_format($pence / 100, $pence % 100 ? 2 : 0);
    }

    public static function repairName(object $r): string
    {
        $m = trim($r->device_model); $b = trim($r->device_brand); $name = preg_match('/screen|display|lcd/i', $r->repair_name) ? 'screen' : (preg_match('/batter/i', $r->repair_name) ? 'battery' : trim(preg_replace('/\b(repair|replacement)\b/i', '', $r->repair_name)));

        return trim((stripos($m, $b) === 0 || strcasecmp($b, 'Apple') === 0 ? $m : "$b $m").' '.mb_strtolower(mb_substr($name, 0, 1)).mb_substr($name, 1));
    }

    /** 19:00 as 7 PM, 15:30 as 3:30 PM. */
    public static function clock(string $time): string
    {
        return CarbonImmutable::parse($time)->format(str_ends_with($time, ':00') ? 'g A' : 'g:i A');
    }
}
