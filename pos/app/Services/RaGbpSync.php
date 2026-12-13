<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * SEO part B: turns approved POS changes and posts into Google Business Profile API calls. Runs only when the owner
 * presses "Send to Google" (no scheduler). Only approved rows are sent; the location body is built from the POS copy
 * as it is now, so the latest approved value wins.
 */
final class RaGbpSync
{
    /**
     * Google category ids for RaGbp::CATEGORIES. Check against the Business Information categories.list call
     * (regionCode GB) once API access is granted; an unmapped category is left for the owner to set by hand.
     */
    public const CATEGORY_IDS = [
        'Mobile phone repair shop' => 'gcid:mobile_phone_repair_shop', 'Electronics repair shop' => 'gcid:electronics_repair_shop',
        'Computer repair service' => 'gcid:computer_repair_service', 'Mobile phone shop' => 'gcid:cell_phone_store',
        'Electronics store' => 'gcid:electronics_store', 'Computer store' => 'gcid:computer_store', 'Used computer store' => 'gcid:used_computer_store',
        'Video game store' => 'gcid:video_game_store', 'Computer accessories store' => 'gcid:computer_accessories_store',
        'Telecommunications service provider' => 'gcid:telecommunications_service_provider',
    ];

    /** POS profile field => Google update mask. Fields not listed have no API route and stay "copy by hand". */
    public const MASKS = [
        'description' => 'profile.description', 'website_url' => 'websiteUri', 'primary_category' => 'categories',
        'extra_categories' => 'categories', 'opening_date' => 'openInfo.openingDate',
    ];

    private const UNSENT = ['not_connected', 'queued', 'failed'];

    /** What the panel shows before sending. */
    public static function pending(int $shop, int $branch): array
    {
        return [
            'changes' => DB::table('ra_gbp_changes')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('status', 'approved')
                ->whereIn('google_state', self::UNSENT)->count(),
            'posts' => DB::table('ra_gbp_posts')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('status', 'approved')
                ->whereIn('google_state', self::UNSENT)->count(),
        ];
    }

    /** Sends one branch. Returns counts: sent, manual, failed, expired, and an error message if the profile call failed. */
    public static function sendBranch(int $shop, int $branch, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now('Europe/London')->startOfDay();
        $out = ['sent' => 0, 'manual' => 0, 'failed' => 0, 'expired' => 0, 'error' => null];
        $p = RaGbp::profile($shop, $branch);
        $location = (string) ($p->google_location ?? '');
        if (!preg_match(RaGbpApi::LOCATION_RE, $location)) {
            $out['error'] = 'Link this branch to its Google location first.';
            return $out;
        }
        $max = (int) config('ra_gbp.max_per_send', 25);

        $changes = DB::table('ra_gbp_changes')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('status', 'approved')
            ->whereIn('google_state', self::UNSENT)->orderBy('id')->limit($max)->get();
        $mask = [];
        $sendable = [];
        foreach ($changes as $c) {
            $m = self::masksFor($c);
            if ($m) { $mask = array_merge($mask, $m); $sendable[] = $c->id; }
            else {
                self::mark('ra_gbp_changes', $c->id, 'manual', null);
                $out['manual']++;
            }
        }
        $mask = array_values(array_unique($mask));
        if ($mask) {
            [$body, $mask, $skipped] = self::locationBody($shop, $branch, $p, $mask, $today);
            $error = $mask ? RaGbpApi::patchLocation($shop, $location, $body, $mask) : ($skipped ?: 'Nothing to send.');
            foreach ($sendable as $id) self::mark('ra_gbp_changes', $id, $error ? 'failed' : 'sent', $error);
            $out[$error ? 'failed' : 'sent'] += count($sendable);
            $out['error'] = $error;
        }

        $account = self::accountFor($shop, $location);
        $posts = DB::table('ra_gbp_posts')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('status', 'approved')
            ->whereIn('google_state', self::UNSENT)->orderBy('id')->limit($max)->get();
        foreach ($posts as $post) {
            if ($post->ends_on && (string) $post->ends_on < $today->toDateString()) {
                self::mark('ra_gbp_posts', $post->id, 'expired', null);
                $out['expired']++;
                continue;
            }
            if (!$account) {
                self::mark('ra_gbp_posts', $post->id, 'failed', 'Google account for this location not found. Link the branch again.');
                $out['failed']++;
                continue;
            }
            [$name, $error] = RaGbpApi::createPost($shop, $account, $location, self::postBody($post, $today));
            self::mark('ra_gbp_posts', $post->id, $error ? 'failed' : 'sent', $error, $name);
            $out[$error ? 'failed' : 'sent']++;
            $out['error'] ??= $error;
        }
        return $out;
    }

    /** Update masks a change needs, or [] when nothing in it can go through the API. */
    public static function masksFor(object $c): array
    {
        if (in_array($c->kind, ['special_hours', 'special_hours_remove'], true)) return ['specialHours'];
        if ($c->kind !== 'profile') return [];
        $payload = json_decode((string) $c->payload, true) ?: [];
        return array_values(array_unique(array_intersect_key(self::MASKS, $payload)));
    }

    /** [body, mask actually sendable, reason when a field had to be dropped]. */
    public static function locationBody(int $shop, int $branch, object $p, array $mask, CarbonImmutable $today): array
    {
        $body = [];
        $keep = [];
        $skipped = null;
        foreach ($mask as $m) {
            switch ($m) {
                case 'profile.description':
                    $body['profile'] = ['description' => (string) $p->description];
                    $keep[] = $m;
                    break;
                case 'websiteUri':
                    $body['websiteUri'] = (string) $p->website_url;
                    $keep[] = $m;
                    break;
                case 'categories':
                    $primary = self::CATEGORY_IDS[(string) $p->primary_category] ?? null;
                    if (!$primary) { $skipped = 'The main category has no Google id yet. Set it by hand.'; break; }
                    $extra = array_values(array_filter(array_map(fn ($n) => self::CATEGORY_IDS[$n] ?? null, $p->extra_categories)));
                    $body['categories'] = ['primaryCategory' => ['name' => 'categories/'.$primary],
                        'additionalCategories' => array_map(fn ($id) => ['name' => 'categories/'.$id], array_slice($extra, 0, 9))];
                    $keep[] = $m;
                    break;
                case 'openInfo.openingDate':
                    if (!$p->opening_date) { $skipped = 'Removing the opening date must be done by hand.'; break; }
                    $body['openInfo'] = ['openingDate' => self::date(CarbonImmutable::parse($p->opening_date))];
                    $keep[] = $m;
                    break;
                case 'specialHours':
                    $body['specialHours'] = ['specialHourPeriods' => self::specialPeriods($branch, $today)];
                    $keep[] = $m;
                    break;
            }
        }
        return [$body, $keep, $skipped];
    }

    /** Every upcoming special day for the branch. Google replaces the whole list, so all of them are sent each time. */
    public static function specialPeriods(int $branch, CarbonImmutable $today): array
    {
        return DB::table('ra_gbp_special_hours')->where('ra_branch_id', $branch)->where('day', '>=', $today->toDateString())->orderBy('day')->get()
            ->map(function ($s) {
                $d = self::date(CarbonImmutable::parse($s->day));
                return $s->closed || !$s->opens || !$s->closes ? ['startDate' => $d, 'closed' => true]
                    : ['startDate' => $d, 'openTime' => self::time($s->opens), 'endDate' => $d, 'closeTime' => self::time($s->closes)];
            })->values()->all();
    }

    /** Google v4 LocalPost. Photos are not sent yet (they need a public image URL). */
    public static function postBody(object $post, CarbonImmutable $today): array
    {
        $topic = ['update' => 'STANDARD', 'offer' => 'OFFER', 'event' => 'EVENT'][$post->type] ?? 'STANDARD';
        $body = ['languageCode' => 'en-GB', 'summary' => mb_substr((string) $post->body, 0, 1500), 'topicType' => $topic];
        if ($topic !== 'STANDARD') {
            $start = $post->starts_on ? CarbonImmutable::parse($post->starts_on) : $today;
            $end = $post->ends_on ? CarbonImmutable::parse($post->ends_on) : $start;
            $body['event'] = ['title' => mb_substr((string) ($post->title ?: 'Offer'), 0, 58), 'schedule' => ['startDate' => self::date($start), 'endDate' => self::date($end)]];
        }
        if ($topic === 'OFFER') {
            $body['offer'] = array_filter(['couponCode' => $post->coupon ?: null, 'termsConditions' => $post->terms ?: null]);
        } elseif ($post->cta_type && $post->cta_url && in_array($post->cta_type, ['LEARN_MORE', 'BOOK', 'ORDER', 'SHOP'], true)) {
            $body['callToAction'] = ['actionType' => $post->cta_type, 'url' => $post->cta_url];
        }
        return $body;
    }

    private static function accountFor(int $shop, string $location): ?string
    {
        $a = (string) DB::table('ra_gbp_profiles')->where('ra_shop_id', $shop)->where('google_location', $location)->value('google_account');
        return preg_match(RaGbpApi::ACCOUNT_RE, $a) ? $a : null;
    }

    private static function mark(string $table, int $id, string $state, ?string $error, ?string $name = null): void
    {
        $set = ['google_state' => $state, 'google_error' => $error ? mb_substr($error, 0, 255) : null, 'updated_at' => now()];
        if ($state === 'sent') $set['google_sent_at'] = now();
        if ($name !== null && $table === 'ra_gbp_posts') $set['google_name'] = mb_substr($name, 0, 200);
        DB::table($table)->where('id', $id)->update($set);
    }

    private static function date(CarbonImmutable $d): array
    {
        return ['year' => $d->year, 'month' => $d->month, 'day' => $d->day];
    }

    private static function time(string $hm): array
    {
        [$h, $m] = array_map('intval', explode(':', $hm) + [1 => 0]);
        return ['hours' => $h, 'minutes' => $m];
    }
}
