<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SEO A2: a branch's Google Business Profile as the POS keeps it. Completeness score, UK bank holiday hours,
 * rule-based recommendations and an approval queue. No Google calls: part B sends approved changes once connected.
 */
final class RaGbp
{
    /** Google category names that fit repair shops. Names must match Google's list when part B connects. */
    public const CATEGORIES = ['Mobile phone repair shop', 'Electronics repair shop', 'Computer repair service', 'Mobile phone shop',
        'Electronics store', 'Computer store', 'Used computer store', 'Video game store', 'Computer accessories store', 'Telecommunications service provider'];

    public const ATTRIBUTES = [
        'wheelchair_entrance' => 'Wheelchair-accessible entrance', 'card_payments' => 'Takes debit and credit cards',
        'contactless' => 'Takes contactless payments', 'appointments' => 'Appointments available', 'walk_ins' => 'Walk-ins welcome',
        'same_day' => 'Same-day repairs', 'onsite_services' => 'On-site services', 'free_wifi' => 'Free Wi-Fi',
        'lgbtq_friendly' => 'LGBTQ+ friendly', 'parking_nearby' => 'Parking nearby',
    ];

    public const PHOTO_KINDS = ['logo' => 'Logo', 'cover' => 'Cover photo', 'exterior' => 'Shop front (outside)', 'interior' => 'Inside the shop', 'team' => 'Team at work'];

    public const DESCRIPTION_MAX = 750;
    public const PROFILE_FIELDS = ['primary_category', 'extra_categories', 'description', 'website_url', 'booking_url', 'opening_date', 'attributes', 'photos', 'place_id'];

    public static function installed(): bool
    {
        return Schema::hasTable('ra_gbp_profiles');
    }

    public static function profile(int $shop, int $branch): object
    {
        $row = DB::table('ra_gbp_profiles')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->first();
        $p = (object) array_merge(array_fill_keys([...self::PROFILE_FIELDS, 'google_location', 'google_account'], null), (array) $row);
        foreach (['extra_categories', 'attributes', 'photos'] as $k) $p->$k = is_array($p->$k) ? $p->$k : (json_decode((string) $p->$k, true) ?: []);
        return $p;
    }

    /** Google's own "write a review" link for a Place ID, or null. */
    public static function reviewLink(?string $placeId): ?string
    {
        return $placeId && preg_match('/^[A-Za-z0-9_-]{10,200}$/D', $placeId) ? 'https://search.google.com/local/writereview?placeid='.$placeId : null;
    }

    /** England and Wales bank holidays for a year, with substitute days. One-off holidays are added by hand. */
    public static function bankHolidays(int $year): array
    {
        $d = fn (int $m, int $day) => CarbonImmutable::create($year, $m, $day);
        $out = [];
        $ny = $d(1, 1);
        $out[($ny->isWeekend() ? $ny->next(CarbonImmutable::MONDAY) : $ny)->toDateString()] = "New Year's Day".($ny->isWeekend() ? ' (substitute day)' : '');
        $easter = self::easter($year);
        $out[$easter->subDays(2)->toDateString()] = 'Good Friday';
        $out[$easter->addDay()->toDateString()] = 'Easter Monday';
        $out[$d(5, 1)->subDay()->next(CarbonImmutable::MONDAY)->toDateString()] = 'Early May bank holiday';
        $out[$d(6, 1)->previous(CarbonImmutable::MONDAY)->toDateString()] = 'Spring bank holiday';
        $out[$d(9, 1)->previous(CarbonImmutable::MONDAY)->toDateString()] = 'Summer bank holiday';
        $xmas = $d(12, 25);
        [$x, $b] = match ($xmas->dayOfWeekIso) {
            5 => [$xmas, $d(12, 28)],          // Boxing Day on Saturday
            6 => [$d(12, 27), $d(12, 28)],     // both at the weekend
            7 => [$d(12, 27), $d(12, 26)],     // Christmas on Sunday
            default => [$xmas, $d(12, 26)],
        };
        $out[$x->toDateString()] = 'Christmas Day'.($x->day !== 25 ? ' (substitute day)' : '');
        $out[$b->toDateString()] = 'Boxing Day'.($b->day !== 26 ? ' (substitute day)' : '');
        ksort($out);
        return $out;
    }

    public static function upcomingHolidays(CarbonImmutable $from, int $days = 60): array
    {
        $to = $from->addDays($days)->toDateString();
        $all = self::bankHolidays($from->year) + self::bankHolidays($from->year + 1);
        return array_filter($all, fn ($name, $date) => $date >= $from->toDateString() && $date <= $to, ARRAY_FILTER_USE_BOTH);
    }

    /** Easter Sunday (Gregorian), without the calendar extension. */
    public static function easter(int $y): CarbonImmutable
    {
        $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100; $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;
        return CarbonImmutable::create($y, intdiv($n, 31), $n % 31 + 1);
    }

    /** Everything the score and recommendations need about one branch. */
    public static function context(int $shop, object $branch, array $hosts, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now('Europe/London')->startOfDay();
        $hours = DB::table('ra_branch_hours')->where('ra_branch_id', $branch->id)->get();
        $special = DB::table('ra_gbp_special_hours')->where('ra_branch_id', $branch->id)->where('day', '>=', $today->toDateString())->orderBy('day')->get();
        $services = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', 1)->where('publish_website', 1)
            ->select('repair_name', DB::raw('count(*) as n'))->groupBy('repair_name')->orderByDesc('n')->limit(4)->pluck('repair_name')->all();
        $seo = RaSeo::installed() ? RaSeo::settings($shop) : null;
        return [
            'today' => $today,
            'shop_name' => (string) DB::table('ra_shops')->where('id', $shop)->value('name'),
            'town' => trim((string) ($branch->city ?? '')) ?: (string) ($seo->area ?? ''),
            'hours_set' => $hours->filter(fn ($h) => $h->closed || ($h->opens && $h->closes))->pluck('weekday')->unique()->count(),
            'special' => $special->keyBy(fn ($s) => (string) $s->day),
            'holidays' => self::upcomingHolidays($today),
            'socials' => DB::table('ra_shop_social_links')->where('ra_shop_id', $shop)->whereNotNull('url')->where('url', '!=', '')->count(),
            'services' => $services,
            'hosts' => $hosts,
            'seo_on' => (bool) ($seo->enabled ?? false),
            'booking_path' => (string) ($seo->booking_path ?? ''),
        ];
    }

    /** Weighted checklist out of 100. Each item says how to fix it. */
    public static function completeness(object $branch, object $p, array $ctx): array
    {
        $missingHolidays = array_diff_key($ctx['holidays'], $ctx['special']->all());
        $photos = count(array_intersect_key($p->photos, self::PHOTO_KINDS));
        $desc = trim((string) $p->description);
        $items = [
            ['primary_category', 'Main category', 10, (bool) $p->primary_category, 'Choose the category that best describes the shop, usually “Mobile phone repair shop”.', '#gbp-profile'],
            ['extra_categories', 'Extra categories', 5, count($p->extra_categories) > 0, 'Add other things you do, such as “Electronics repair shop” or “Mobile phone shop”.', '#gbp-profile'],
            ['description', 'Business description', 10, mb_strlen($desc) >= 250 && ($ctx['town'] === '' || stripos($desc, $ctx['town']) !== false),
                'Write at least 250 characters that say what you repair and where. A suggestion is ready below.', '#gbp-profile'],
            ['address', 'Address and postcode', 10, trim((string) $branch->address) !== '' && trim((string) $branch->postcode) !== '', 'Add the branch address and postcode.', 'branch'],
            ['phone', 'Phone number', 8, trim((string) ($branch->landline ?? '')) !== '' || trim((string) ($branch->mobile ?? '')) !== '', 'Add a phone number customers can call.', 'branch'],
            ['website_url', 'Website link', 7, (bool) $p->website_url, 'Link to your website, ideally this branch’s own page.', '#gbp-profile'],
            ['booking_url', 'Booking link', 5, (bool) $p->booking_url, 'Link to where customers request a repair.', '#gbp-profile'],
            ['hours', 'Opening hours for every day', 10, $ctx['hours_set'] >= 7, 'Set opening hours (or closed) for all seven days.', 'branch'],
            ['holidays', 'Bank holiday hours', 8, !$missingHolidays, 'Set hours for the next bank holidays so Google does not show you as open.', '#gbp-holidays'],
            ['attributes', 'Shop features', 5, count(array_filter($p->attributes)) >= 3, 'Tick at least three features, such as card payments or same-day repairs.', '#gbp-profile'],
            ['photos', 'Photos', 10, $photos >= 4, 'Add a logo, cover photo, shop front, inside and team photos to Google, then tick them here.', '#gbp-photos'],
            ['map', 'Map pin', 4, ($branch->latitude ?? null) !== null || trim((string) ($branch->map_profile_url ?? '')) !== '', 'Add the map location or your Google Maps link.', 'branch'],
            ['socials', 'Social links', 3, $ctx['socials'] > 0, 'Add at least one social media link in website settings.', 'site'],
            ['opening_date', 'Opening date', 2, (bool) $p->opening_date, 'Add the date the shop opened.', '#gbp-profile'],
            ['services', 'Published repair prices', 3, count($ctx['services']) > 0, 'Publish repair prices to the website so they can be listed as services.', 'repairs'],
        ];
        $out = [];
        $score = 0;
        foreach ($items as [$key, $label, $weight, $done, $fix, $where]) {
            if ($done) $score += $weight;
            $out[] = compact('key', 'label', 'weight', 'done', 'fix', 'where');
        }
        return ['score' => $score, 'items' => $out, 'missing_holidays' => $missingHolidays];
    }

    /** A plain, factual description built from POS data. The admin edits it before it is saved. */
    public static function suggestDescription(object $branch, array $ctx): string
    {
        $where = $ctx['town'] !== '' ? ' in '.$ctx['town'] : '';
        $services = $ctx['services'] ? ' We handle '.self::listing(array_map('mb_strtolower', $ctx['services'])).' and more.' : '';
        $text = $ctx['shop_name'].' '.$branch->name.' repairs phones, tablets and laptops'.$where.'.'.$services
            .' Bring your device in or request a repair online, and we will give you a clear price before any work starts.'
            .' We also sell devices and accessories. Visit us'.(trim((string) $branch->address) !== '' ? ' at '.trim((string) $branch->address) : '')
            .' or call the shop to check availability.';
        return mb_substr(trim(preg_replace('/\s+/', ' ', $text)), 0, self::DESCRIPTION_MAX);
    }

    /**
     * Rule-based recommendations. Each has either a ready change (applied after approval) or a link to fix it by hand.
     * Keys stay stable so a pending change can be matched to its recommendation.
     */
    public static function recommendations(object $branch, object $p, array $ctx, array $score): array
    {
        $recs = [];
        $site = $ctx['hosts'][0] ?? null;
        if (!$p->primary_category) {
            $recs[] = ['key' => 'primary_category', 'title' => 'Set your main category to “Mobile phone repair shop”',
                'why' => 'The main category is the strongest signal Google uses to decide which searches you appear in.',
                'change' => ['kind' => 'profile', 'payload' => ['primary_category' => 'Mobile phone repair shop'], 'summary' => 'Main category: Mobile phone repair shop']];
        }
        if (!$p->extra_categories) {
            $extra = ['Electronics repair shop', 'Mobile phone shop'];
            $recs[] = ['key' => 'extra_categories', 'title' => 'Add extra categories', 'why' => 'Extra categories let you show up for searches beyond phone repair.',
                'change' => ['kind' => 'profile', 'payload' => ['extra_categories' => $extra], 'summary' => 'Extra categories: '.implode(', ', $extra)]];
        }
        $desc = trim((string) $p->description);
        if (mb_strlen($desc) < 250 || ($ctx['town'] !== '' && stripos($desc, $ctx['town']) === false)) {
            $text = self::suggestDescription($branch, $ctx);
            $recs[] = ['key' => 'description', 'title' => $desc === '' ? 'Add a business description' : 'Improve your business description',
                'why' => 'Say what you repair and the town you are in, in plain words. Customers read it, and it helps Google match local searches.',
                'change' => ['kind' => 'profile', 'payload' => ['description' => $text], 'summary' => 'Description: '.mb_substr($text, 0, 90).'…']];
        }
        foreach ($score['missing_holidays'] as $date => $name) {
            $recs[] = ['key' => 'holiday-'.$date, 'title' => 'Set hours for '.$name.' ('.CarbonImmutable::parse($date)->format('D j M').')',
                'why' => 'Without holiday hours Google shows your normal hours, and customers may arrive to a closed shop.',
                'change' => ['kind' => 'special_hours', 'payload' => ['day' => $date, 'closed' => true, 'label' => $name, 'close_dispatch' => true],
                    'summary' => $name.' '.$date.': closed']];
        }
        if (!$p->website_url && $site) {
            $url = 'https://'.$site.($ctx['seo_on'] ? '/branches/'.RaSeo::slug((string) $branch->name) : '/');
            $recs[] = ['key' => 'website_url', 'title' => 'Link your website', 'why' => 'Profiles with a website get more clicks, and a branch page matches the listing exactly.',
                'change' => ['kind' => 'profile', 'payload' => ['website_url' => $url], 'summary' => 'Website: '.$url]];
        }
        if (!$p->booking_url && $site) {
            $path = $ctx['booking_path'] !== '' ? $ctx['booking_path'] : '/';
            $url = 'https://'.$site.$path;
            $recs[] = ['key' => 'booking_url', 'title' => 'Add a repair request link', 'why' => 'Google can show a button that takes customers straight to your repair request form.',
                'change' => ['kind' => 'profile', 'payload' => ['booking_url' => $url], 'summary' => 'Booking link: '.$url]];
        }
        if (count(array_filter($p->attributes)) < 3) {
            $recs[] = ['key' => 'attributes', 'title' => 'Tick the features your shop offers', 'why' => 'Features such as card payments and same-day repairs appear on your profile and in filters.', 'link' => '#gbp-profile'];
        }
        $photos = array_intersect_key($p->photos, self::PHOTO_KINDS);
        if (count($photos) < 4) {
            $recs[] = ['key' => 'photos', 'title' => 'Add more photos', 'why' => 'Profiles with photos get more requests for directions and more website clicks.', 'link' => '#gbp-photos'];
        } elseif (max($photos) < $ctx['today']->subDays(90)->toDateString()) {
            $recs[] = ['key' => 'photos-fresh', 'title' => 'Add a new photo', 'why' => 'No new photo for three months. Recent photos show customers the shop is active.', 'link' => '#gbp-photos'];
        }
        foreach ($score['items'] as $i) {
            if (!$i['done'] && in_array($i['key'], ['address', 'phone', 'hours', 'map'], true)) {
                $recs[] = ['key' => $i['key'], 'title' => $i['label'].' missing', 'why' => $i['fix'], 'link' => 'branch'];
            }
        }
        return $recs;
    }

    /**
     * Records a change. The owner's changes apply at once; a manager's wait for the owner.
     * Returns the change id and whether it was applied.
     */
    public static function propose(object $user, int $shop, int $branch, string $kind, array $payload, string $summary, ?string $recKey = null): array
    {
        if ($recKey) {
            $open = DB::table('ra_gbp_changes')->where('ra_branch_id', $branch)->where('rec_key', $recKey)->where('status', 'pending')->value('id');
            if ($open) return ['id' => (int) $open, 'applied' => false, 'duplicate' => true];
        }
        $id = DB::table('ra_gbp_changes')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'kind' => $kind, 'rec_key' => $recKey,
            'summary' => mb_substr($summary, 0, 255), 'payload' => json_encode($payload), 'status' => 'pending', 'requested_by' => $user->id,
            'created_at' => now(), 'updated_at' => now()]);
        if ($user->ra_role === 'owner') {
            self::approve($id, $user);
            return ['id' => $id, 'applied' => true, 'duplicate' => false];
        }
        return ['id' => $id, 'applied' => false, 'duplicate' => false];
    }

    public static function approve(int $id, object $owner, ?string $note = null): void
    {
        DB::transaction(function () use ($id, $owner, $note) {
            $c = DB::table('ra_gbp_changes')->where('id', $id)->where('ra_shop_id', $owner->ra_shop_id)->lockForUpdate()->first();
            abort_unless($c && $c->status === 'pending', 409, 'This change has already been decided.');
            $before = self::apply($c, (int) $owner->id);
            DB::table('ra_gbp_changes')->where('id', $id)->update(['status' => 'approved', 'before' => json_encode($before), 'decided_by' => $owner->id,
                'decided_at' => now(), 'decision_note' => $note, 'updated_at' => now()]);
        });
    }

    public static function reject(int $id, object $owner, ?string $note = null): void
    {
        $n = DB::table('ra_gbp_changes')->where('id', $id)->where('ra_shop_id', $owner->ra_shop_id)->where('status', 'pending')
            ->update(['status' => 'rejected', 'decided_by' => $owner->id, 'decided_at' => now(), 'decision_note' => $note, 'updated_at' => now()]);
        abort_unless($n === 1, 409, 'This change has already been decided.');
    }

    /** Applies a change to the POS copy of the profile and returns what it replaced. */
    private static function apply(object $c, int $actor): array
    {
        $data = json_decode((string) $c->payload, true) ?: [];
        $shop = (int) $c->ra_shop_id;
        $branch = (int) $c->ra_branch_id;
        if ($c->kind === 'profile') {
            $p = self::profile($shop, $branch);
            $set = array_intersect_key($data, array_flip(self::PROFILE_FIELDS));
            $before = array_intersect_key((array) $p, $set);
            foreach (['extra_categories', 'attributes', 'photos'] as $k) if (array_key_exists($k, $set)) $set[$k] = json_encode($set[$k] ?: []);
            DB::table('ra_gbp_profiles')->updateOrInsert(['ra_branch_id' => $branch],
                $set + ['ra_shop_id' => $shop, 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
            return $before;
        }
        $day = (string) ($data['day'] ?? '');
        $old = DB::table('ra_gbp_special_hours')->where('ra_branch_id', $branch)->where('day', $day)->first();
        if ($c->kind === 'special_hours_remove') {
            DB::table('ra_gbp_special_hours')->where('ra_branch_id', $branch)->where('day', $day)->delete();
            if (!empty($data['open_dispatch'])) DB::table('ra_branch_closures')->where('ra_branch_id', $branch)->where('closed_on', $day)->delete();
            return (array) $old;
        }
        $closed = (bool) ($data['closed'] ?? true);
        DB::table('ra_gbp_special_hours')->updateOrInsert(['ra_branch_id' => $branch, 'day' => $day], ['ra_shop_id' => $shop, 'closed' => $closed,
            'opens' => $closed ? null : ($data['opens'] ?? null), 'closes' => $closed ? null : ($data['closes'] ?? null),
            'label' => $data['label'] ?? null, 'created_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        // A full-day closure also stops online orders being promised for dispatch that day.
        if ($closed && !empty($data['close_dispatch']) && Schema::hasTable('ra_branch_closures')) {
            DB::table('ra_branch_closures')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'closed_on' => $day,
                'reason' => mb_substr((string) ($data['label'] ?? 'Holiday'), 0, 120), 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        }
        return (array) $old;
    }

    private static function listing(array $names): string
    {
        if (count($names) < 2) return (string) ($names[0] ?? '');
        $last = array_pop($names);
        return implode(', ', $names).' and '.$last;
    }
}
