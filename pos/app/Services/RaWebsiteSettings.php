<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * S1 + S3: site identity, socials, booking recipients, branch profiles, main branch, weekly hours and slots.
 * Every read and write is scoped by ra_shop_id; callers pass the shop of the authenticated owner or the
 * resolved storefront tenant, never a shop id taken from the request body.
 */
class RaWebsiteSettings
{
    public const SOCIALS = ['facebook', 'instagram', 'linkedin', 'twitter', 'tiktok', 'youtube', 'pinterest', 'snapchat', 'google_map'];
    public const SOCIAL_HOSTS = [
        'facebook' => ['facebook.com', 'fb.com'], 'instagram' => ['instagram.com'], 'linkedin' => ['linkedin.com'],
        'twitter' => ['twitter.com', 'x.com'], 'tiktok' => ['tiktok.com'], 'youtube' => ['youtube.com', 'youtu.be'], 'pinterest' => ['pinterest.com', 'pinterest.co.uk', 'pin.it'], 'snapchat' => ['snapchat.com'],
        'google_map' => ['google.com', 'google.co.uk', 'goo.gl', 'g.page', 'maps.app.goo.gl'],
    ];
    /** Bookings in these states no longer take up a time. */
    public const SLOT_FREE = ['cancelled', 'rejected', 'declined'];
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    public const RECIPIENT_LIMIT = 10;

    // ---------- shared validation helpers ----------

    public static function httpsUrl(?string $url, string $field, array $hosts = []): ?string
    {
        $url = trim((string) $url);
        if ($url === '') return null;
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $ok = ($parts['scheme'] ?? '') === 'https' && $host !== '' && !isset($parts['user']) && !isset($parts['pass']) && strlen($url) <= 255;
        if ($ok && $hosts) {
            $ok = false;
            foreach ($hosts as $h) if ($host === $h || str_ends_with($host, '.'.$h)) $ok = true;
        }
        if (!$ok) throw ValidationException::withMessages([$field => 'Enter a full https:// link'.($hosts ? ' on '.$hosts[0] : '').'.']);
        return $url;
    }

    /** The WhatsApp link for a typed number: UK numbers as people write them, others with + and the country code. */
    public static function whatsappLink(?string $number): ?string
    {
        $number = trim((string) $number);
        if ($number === '') return null;
        $d = preg_replace('/\D/', '', $number);
        if (str_starts_with($d, '00')) $d = substr($d, 2);
        elseif ($number[0] !== '+' && str_starts_with($d, '0')) $d = '44'.substr($d, 1);
        if (str_starts_with($d, '440')) $d = '44'.substr($d, 3); // +44 (0)7700...
        if (!preg_match('/^[0-9 +().\-]{6,40}$/', $number) || !preg_match('/^[1-9]\d{8,14}$/', $d)) {
            throw ValidationException::withMessages(['whatsapp_number' => 'Enter the whole WhatsApp number, like 07700 900123.']);
        }
        return 'https://wa.me/'.$d;
    }

    /** The number inside a saved link, or '' for no link or a special one without a number. */
    public static function whatsappNumber(?string $url): string
    {
        return preg_match('~^https://(?:wa\.me/|(?:api|web)\.whatsapp\.com/send/?\?phone=)\+?(\d{8,15})/?$~', (string) $url, $m) ? '+'.$m[1] : '';
    }

    /** Allows only an iframe src on Google Maps; pasted <iframe> markup is reduced to its src. */
    public static function mapEmbedSrc(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') return null;
        if (preg_match('/<iframe[^>]*\ssrc=["\']([^"\']+)["\']/i', $value, $m)) $value = html_entity_decode($m[1]);
        $p = parse_url($value);
        $host = strtolower($p['host'] ?? '');
        $path = $p['path'] ?? '';
        $ok = ($p['scheme'] ?? '') === 'https' && in_array($host, ['www.google.com', 'maps.google.com', 'www.google.co.uk'], true)
            && str_starts_with($path, '/maps/embed') && strlen($value) <= 500;
        if (!$ok) throw ValidationException::withMessages(['map_embed_src' => 'Paste the Google Maps "Embed a map" link or iframe.']);
        return $value;
    }

    /** Small allow-list sanitiser for branch "About" text: paragraphs, emphasis, lists, line breaks and https links. */
    public static function sanitizeHtml(?string $html): ?string
    {
        $html = trim((string) $html);
        if ($html === '') return null;
        $html = preg_replace('#<(script|style|iframe|object|embed)[^>]*>.*?</\1>#is', '', $html);
        $html = strip_tags($html, '<p><br><strong><b><em><i><u><ul><ol><li><a>');
        // Strip every attribute except a safe https href on links.
        $html = preg_replace_callback('#<(\w+)([^>]*)>#', function ($m) {
            $tag = strtolower($m[1]);
            if ($tag === 'a' && preg_match('#href\s*=\s*["\'](https://[^"\'\s<>]+)["\']#i', $m[2], $h)) {
                return '<a href="'.e($h[1]).'" rel="nofollow noopener" target="_blank">';
            }
            return '<'.$tag.'>';
        }, $html);
        return mb_substr($html, 0, 5000);
    }

    public static function normaliseEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    // ---------- S1 site settings ----------

    public function saveSite(int $shopId, array $in, ?int $actor = null): void
    {
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) throw ValidationException::withMessages(['name' => 'Business name is required.']);
        $repair = $in['repair_time_minutes'] ?? null;
        if ($repair !== null && $repair !== '' && (!ctype_digit((string) $repair) || (int) $repair < 1 || (int) $repair > 10080)) {
            throw ValidationException::withMessages(['repair_time_minutes' => 'Repair time must be between 1 minute and 7 days.']);
        }
        $rating = $in['review_rating'] ?? null;
        if ($rating !== null && $rating !== '' && (!is_numeric($rating) || $rating < 0 || $rating > 5)) {
            throw ValidationException::withMessages(['review_rating' => 'Rating must be between 0 and 5.']);
        }
        $count = $in['review_count'] ?? null;
        if ($count !== null && $count !== '' && (!ctype_digit((string) $count) || (int) $count > 10000000)) {
            throw ValidationException::withMessages(['review_count' => 'Review count must be a whole number.']);
        }
        $row = [
            'name' => $name,
            'website_url' => self::httpsUrl($in['website_url'] ?? null, 'website_url'),
            ...(array_key_exists('terms_url', $in) ? ['terms_url' => self::httpsUrl($in['terms_url'], 'terms_url')] : []),
            ...(array_key_exists('privacy_url', $in) ? ['privacy_url' => self::httpsUrl($in['privacy_url'], 'privacy_url')] : []),
            'whatsapp_url' => self::httpsUrl($in['whatsapp_url'] ?? null, 'whatsapp_url', ['wa.me', 'whatsapp.com']),
            'repair_time_minutes' => ($repair === null || $repair === '') ? null : (int) $repair,
            'warranty_text' => mb_substr(trim((string) ($in['warranty_text'] ?? '')), 0, 255) ?: null,
            'review_banner_enabled' => !empty($in['review_banner_enabled']),
            'review_rating' => ($rating === null || $rating === '') ? null : round((float) $rating, 1),
            'review_count' => ($count === null || $count === '') ? null : (int) $count,
            'review_url' => self::httpsUrl($in['review_url'] ?? null, 'review_url'),
            'updated_at' => now(),
        ];
        if ($row['review_banner_enabled'] && ($row['review_rating'] === null || $row['review_count'] === null)) {
            throw ValidationException::withMessages(['review_banner_enabled' => 'Add a rating and review count before showing the reviews banner.']);
        }
        foreach (['logo_path', 'favicon_path'] as $k) if (array_key_exists($k, $in)) $row[$k] = $in[$k];

        $socials = [];
        foreach (self::SOCIALS as $ch) {
            $url = self::httpsUrl($in['social'][$ch]['url'] ?? null, "social.$ch.url", self::SOCIAL_HOSTS[$ch]);
            $socials[$ch] = ['url' => $url, 'visible' => !empty($in['social'][$ch]['visible'])];
        }

        DB::transaction(function () use ($shopId, $row, $socials, $actor) {
            DB::table('ra_shops')->where('id', $shopId)->update($row);
            foreach ($socials as $ch => $s) {
                DB::table('ra_shop_social_links')->updateOrInsert(['ra_shop_id' => $shopId, 'channel' => $ch],
                    ['url' => $s['url'], 'visible' => $s['visible'], 'checked_at' => $s['url'] ? now() : null, 'updated_at' => now(), 'created_at' => now()]);
            }
            $this->audit($actor, $shopId, 'website.site_settings_saved', []);
        });
    }

    /** Replaces the recipient list for the shop (branchId null) or a branch override. */
    public function saveRecipients(int $shopId, ?int $branchId, array $emails, ?int $actor = null): array
    {
        if ($branchId !== null) $this->branch($shopId, $branchId);
        $clean = [];
        foreach ($emails as $i => $e) {
            $e = self::normaliseEmail((string) $e);
            if ($e === '') continue;
            if (!filter_var($e, FILTER_VALIDATE_EMAIL) || strlen($e) > 190) throw ValidationException::withMessages(["recipients.$i" => "\"$e\" is not a valid email address."]);
            $clean[$e] = true;
        }
        $clean = array_keys($clean);
        if (count($clean) > self::RECIPIENT_LIMIT) throw ValidationException::withMessages(['recipients' => 'Up to '.self::RECIPIENT_LIMIT.' booking-copy addresses.']);
        DB::transaction(function () use ($shopId, $branchId, $clean, $actor) {
            DB::table('ra_booking_recipients')->where('ra_shop_id', $shopId)
                ->when($branchId === null, fn ($q) => $q->whereNull('ra_branch_id'), fn ($q) => $q->where('ra_branch_id', $branchId))->delete();
            foreach ($clean as $e) DB::table('ra_booking_recipients')->insert(['ra_shop_id' => $shopId, 'ra_branch_id' => $branchId, 'email' => $e, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($actor, $shopId, 'website.booking_recipients_saved', ['branch_id' => $branchId, 'count' => count($clean)]);
        });
        return $clean;
    }

    /** Recipients for a booking: branch overrides replace the shop list; the customer is never included. */
    public function recipientsFor(int $shopId, ?int $branchId, ?string $customerEmail = null): array
    {
        $q = fn ($b) => DB::table('ra_booking_recipients')->where('ra_shop_id', $shopId)->where('active', 1)
            ->when($b === null, fn ($x) => $x->whereNull('ra_branch_id'), fn ($x) => $x->where('ra_branch_id', $b))->orderBy('id')->pluck('email')->all();
        $list = $branchId ? $q($branchId) : [];
        if (!$list) $list = $q(null);
        $customer = $customerEmail ? self::normaliseEmail($customerEmail) : null;
        return array_values(array_unique(array_filter($list, fn ($e) => $e !== $customer)));
    }

    // ---------- S3 branches ----------

    public function branch(int $shopId, int $branchId, bool $withTrashed = false): object
    {
        $b = DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('id', $branchId)
            ->when(!$withTrashed, fn ($q) => $q->whereNull('deleted_at'))->first();
        abort_unless($b, 404);
        return $b;
    }

    public function validateBranchProfile(array $in): array
    {
        $req = fn ($k, $max, $label) => (($v = trim((string) ($in[$k] ?? ''))) !== '' && mb_strlen($v) <= $max) ? $v : throw ValidationException::withMessages([$k => "$label is required."]);
        $opt = fn ($k, $max) => ($v = trim((string) ($in[$k] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        $email = $opt('email', 255);
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw ValidationException::withMessages(['email' => 'Enter a valid email address.']);
        $postcode = $opt('postcode', 20);
        if ($postcode !== null) {
            $postcode = RaPostcode::format($postcode);
            if ($postcode === null) throw ValidationException::withMessages(['postcode' => 'Enter a valid UK postcode.']);
        }
        $lat = $in['latitude'] ?? null; $lng = $in['longitude'] ?? null;
        $hasLat = $lat !== null && $lat !== ''; $hasLng = $lng !== null && $lng !== '';
        if ($hasLat !== $hasLng) throw ValidationException::withMessages(['latitude' => 'Enter both latitude and longitude, or neither.']);
        if ($hasLat && (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180)) {
            throw ValidationException::withMessages(['latitude' => 'Coordinates are out of range.']);
        }
        $phoneOk = fn ($v) => $v === null || preg_match('/^[0-9 +()\-]{6,40}$/', $v);
        $mobile = $opt('mobile', 40); $landline = $opt('landline', 40);
        if (!$phoneOk($mobile)) throw ValidationException::withMessages(['mobile' => 'Enter a valid phone number.']);
        if (!$phoneOk($landline)) throw ValidationException::withMessages(['landline' => 'Enter a valid phone number.']);
        $slot = (int) ($in['slot_minutes'] ?? 30);
        if (!in_array($slot, [15, 20, 30, 45, 60, 90, 120], true)) throw ValidationException::withMessages(['slot_minutes' => 'Choose a slot length.']);
        $cap = (int) ($in['slot_capacity'] ?? 1);
        if ($cap < 1 || $cap > 50) throw ValidationException::withMessages(['slot_capacity' => 'Capacity must be 1–50.']);
        return [
            'name' => $req('name', 150, 'Branch name'),
            'address' => $opt('address', 255), 'address_line2' => $opt('address_line2', 255),
            'city' => $opt('city', 100), 'postcode' => $postcode,
            'mobile' => $mobile, 'landline' => $landline,
            'phone' => $landline ?? $mobile ?? $opt('phone', 40),
            'email' => $email ? self::normaliseEmail($email) : null,
            'latitude' => $hasLat ? round((float) $lat, 6) : null, 'longitude' => $hasLng ? round((float) $lng, 6) : null,
            'about_html' => self::sanitizeHtml($in['about_html'] ?? null),
            'map_embed_src' => self::mapEmbedSrc($in['map_embed_src'] ?? null),
            'map_profile_url' => self::httpsUrl($in['map_profile_url'] ?? null, 'map_profile_url', self::SOCIAL_HOSTS['google_map']),
            'slot_minutes' => $slot, 'slot_capacity' => $cap,
        ];
    }

    /** Validates seven-day hours: [weekday => ['closed'=>bool,'opens'=>'09:00','closes'=>'17:30']]. Overnight hours are rejected. */
    public function validateHours(array $hours): array
    {
        $out = [];
        foreach (self::DAYS as $d => $label) {
            $h = $hours[$d] ?? $hours[strtolower($label)] ?? null;
            if (!is_array($h)) throw ValidationException::withMessages(["hours.$d" => "Set $label's hours or mark it closed."]);
            $closed = !empty($h['closed']);
            if ($closed) { $out[$d] = ['closed' => true, 'opens' => null, 'closes' => null]; continue; }
            $o = (string) ($h['opens'] ?? ''); $c = (string) ($h['closes'] ?? '');
            $re = '/^([01]\d|2[0-3]):[0-5]\d$/';
            if (!preg_match($re, $o) || !preg_match($re, $c)) throw ValidationException::withMessages(["hours.$d" => "$label needs an opening and closing time (HH:MM)."]);
            if ($c <= $o) throw ValidationException::withMessages(["hours.$d" => "$label closes before it opens. Overnight opening is not supported."]);
            $out[$d] = ['closed' => false, 'opens' => $o, 'closes' => $c];
        }
        return $out;
    }

    /** Shop pin: when no coordinates were typed, take them from the branch postcode (best effort, never blocks a save). */
    private function fillPin(array $data, int $shopId): array
    {
        if ($data['latitude'] === null && $data['postcode']) {
            $loc = app(RaPostcodeLookup::class)->lookup($data['postcode'], $shopId);
            if (is_array($loc)) { $data['latitude'] = round($loc['latitude'], 6); $data['longitude'] = round($loc['longitude'], 6); }
        }
        return $data;
    }

    public function createBranch(int $shopId, array $in, ?int $actor = null): int
    {
        $data = $this->fillPin($this->validateBranchProfile($in), $shopId);
        $hours = isset($in['hours']) ? $this->validateHours($in['hours']) : null;
        return DB::transaction(function () use ($shopId, $data, $hours, $in, $actor) {
            $id = DB::table('ra_branches')->insertGetId($data + ['ra_shop_id' => $shopId, 'is_active' => true, 'hours_structured' => $hours !== null, 'created_at' => now(), 'updated_at' => now()]);
            if ($hours) $this->writeHours($id, $hours);
            $this->audit($actor, $shopId, 'branch.created', ['branch_id' => $id]);
            $shopMain = DB::table('ra_shops')->where('id', $shopId)->lockForUpdate()->value('main_branch_id');
            if (!empty($in['is_main']) || !$shopMain) $this->setMain($shopId, $id, $actor);
            return $id;
        });
    }

    public function updateBranch(int $shopId, int $branchId, array $in, ?int $actor = null): void
    {
        $b = $this->branch($shopId, $branchId);
        $data = $this->validateBranchProfile($in);
        // Re-pin only when the postcode changed or no pin exists yet, so a hand-placed pin is kept.
        if ($data['latitude'] === null && ($b->latitude === null || $b->postcode !== $data['postcode'])) $data = $this->fillPin($data, $shopId);
        elseif ($data['latitude'] === null) { $data['latitude'] = $b->latitude; $data['longitude'] = $b->longitude; }
        $hours = isset($in['hours']) ? $this->validateHours($in['hours']) : null;
        DB::transaction(function () use ($shopId, $b, $data, $hours, $in, $actor) {
            DB::table('ra_branches')->where('id', $b->id)->update($data + ($hours ? ['hours_structured' => true] : []) + ['updated_at' => now()]);
            if ($hours) $this->writeHours($b->id, $hours);
            $this->audit($actor, $shopId, 'branch.updated', ['branch_id' => $b->id]);
            if (!empty($in['is_main'])) $this->setMain($shopId, $b->id, $actor);
        });
    }

    private function writeHours(int $branchId, array $hours): void
    {
        foreach ($hours as $d => $h) {
            DB::table('ra_branch_hours')->updateOrInsert(['ra_branch_id' => $branchId, 'weekday' => $d],
                ['closed' => $h['closed'], 'opens' => $h['opens'], 'closes' => $h['closes'], 'updated_at' => now(), 'created_at' => now()]);
        }
    }

    /**
     * The main branch is a single column on the shop row, so "exactly one" holds structurally. The shop row is
     * locked first, so two concurrent changes serialise and the last committed one wins cleanly.
     */
    public function setMain(int $shopId, int $branchId, ?int $actor = null): void
    {
        DB::transaction(function () use ($shopId, $branchId, $actor) {
            $previous = DB::table('ra_shops')->where('id', $shopId)->lockForUpdate()->value('main_branch_id');
            $b = DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('id', $branchId)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($b, 404);
            if (!$b->is_active) throw ValidationException::withMessages(['is_main' => 'Activate this branch before making it the main branch.']);
            if (!empty($b->is_warehouse)) throw ValidationException::withMessages(['is_main' => 'A warehouse cannot be the main branch.']);
            DB::table('ra_shops')->where('id', $shopId)->update(['main_branch_id' => $branchId, 'updated_at' => now()]);
            if ((int) $previous !== $branchId) $this->audit($actor, $shopId, 'branch.main_changed', ['from' => $previous, 'to' => $branchId]);
        });
    }

    /** Guard used by deactivate/archive: the main branch cannot be switched off until another is chosen. */
    public function assertNotMain(int $shopId, int $branchId): void
    {
        if ((int) DB::table('ra_shops')->where('id', $shopId)->value('main_branch_id') === $branchId) {
            throw ValidationException::withMessages(['branch' => 'Choose another main branch before deactivating or archiving this one.']);
        }
    }

    /** Main branch for a domain: an active domain default branch overrides the shop main branch. */
    public function mainBranchId(int $shopId, ?string $domain = null): ?int
    {
        $active = fn ($id) => $id && \App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('id', $id)->where('ra_shop_id', $shopId)->where('is_active', 1)->whereNull('deleted_at'))->exists();
        if ($domain) {
            $d = DB::table('ra_storefront_domains')->where('ra_shop_id', $shopId)->where('domain', strtolower($domain))->value('default_branch_id');
            if ($active($d)) return (int) $d;
        }
        $m = DB::table('ra_shops')->where('id', $shopId)->value('main_branch_id');
        return $active($m) ? (int) $m : null;
    }

    public function hours(int $branchId): array
    {
        $rows = DB::table('ra_branch_hours')->where('ra_branch_id', $branchId)->get()->keyBy('weekday');
        $out = [];
        foreach (self::DAYS as $d => $label) {
            $r = $rows[$d] ?? null;
            $out[$d] = ['day' => $label, 'closed' => $r ? (bool) $r->closed : true, 'opens' => $r->opens ?? null, 'closes' => $r->closes ?? null];
        }
        return $out;
    }

    /** Public, shop-scoped profile for the storefront: identity, visible socials, main branch and active branches. */
    public function publicSite(int $shopId, ?string $domain = null): array
    {
        $shop = DB::table('ra_shops')->where('id', $shopId)->first();
        abort_unless($shop, 404);
        $mainId = $this->mainBranchId($shopId, $domain);
        $branches = \App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('is_active', 1)->whereNull('deleted_at'))->orderBy('name')->get();
        $fmt = fn ($b) => [
            'id' => (int) $b->id, 'name' => $b->name, 'is_main' => (int) $b->id === $mainId,
            'address_line1' => $b->address, 'address_line2' => $b->address_line2, 'city' => $b->city, 'postcode' => $b->postcode,
            'mobile' => $b->mobile, 'landline' => $b->landline, 'email' => $b->email,
            'latitude' => $b->latitude !== null ? (float) $b->latitude : null, 'longitude' => $b->longitude !== null ? (float) $b->longitude : null,
            'about_html' => $b->about_html, 'map_embed_src' => $b->map_embed_src, 'map_profile_url' => $b->map_profile_url,
            'image' => $b->image_path ? url('/website-media/'.$b->image_path) : null,
            'hours' => $b->hours_structured ? array_values($this->hours($b->id)) : null,
            'hours_text' => $b->hours_structured ? null : $b->opening_hours,
        ];
        $socials = DB::table('ra_shop_social_links')->where('ra_shop_id', $shopId)->where('visible', 1)->whereNotNull('url')->pluck('url', 'channel');
        $main = $branches->firstWhere('id', $mainId);
        return [
            'name' => $shop->name,
            'logo' => $shop->logo_path ? url('/website-media/'.$shop->logo_path) : null,
            'favicon' => $shop->favicon_path ? url('/website-media/'.$shop->favicon_path) : null,
            'website_url' => $shop->website_url, 'whatsapp_url' => $shop->whatsapp_url,
            'repair_time_minutes' => $shop->repair_time_minutes, 'warranty' => $shop->warranty_text,
            'reviews' => $shop->review_banner_enabled ? ['rating' => (float) $shop->review_rating, 'count' => (int) $shop->review_count, 'url' => $shop->review_url] : null,
            'socials' => $socials,
            'main_branch' => $main ? $fmt($main) : null,
            'branches' => $branches->map($fmt)->values()->all(),
        ];
    }

    /**
     * Bookable slots for a branch on a date (shop timezone, Europe/London). Slots must end by closing time,
     * past slots are hidden, and a slot is full when bookings at that time reach the branch capacity.
     */
    public function slots(int $shopId, int $branchId, string $date, ?Carbon $now = null): array
    {
        $b = $this->branch($shopId, $branchId);
        if (!$b->is_active) return [];
        $tz = 'Europe/London';
        $now = ($now ?? now())->copy()->setTimezone($tz);
        try { $day = Carbon::createFromFormat('!Y-m-d', $date, $tz); } catch (\Throwable) { throw ValidationException::withMessages(['date' => 'Use YYYY-MM-DD.']); }
        if ($day->lt($now->copy()->startOfDay()) || $day->gt($now->copy()->addDays(60))) return [];
        if (!$b->hours_structured) return [];
        // Batch 7: dates the shop blocked return no slots (no change while appointment tools are switched off).
        if (\App\Services\Website\RaAppointments::closedOn($shopId, (int) $b->id, $day->format('Y-m-d'))) return [];
        $h = DB::table('ra_branch_hours')->where('ra_branch_id', $b->id)->where('weekday', $day->isoWeekday())->first();
        if (!$h || $h->closed || !$h->opens || !$h->closes) return [];
        $start = Carbon::parse($date.' '.$h->opens, $tz);
        $close = Carbon::parse($date.' '.$h->closes, $tz);
        $taken = DB::table('ra_public_repair_requests')->where('ra_shop_id', $shopId)->where('ra_branch_id', $b->id)
            ->whereNotIn('status', self::SLOT_FREE)
            ->whereBetween('appointment_at', [$start->copy()->utc(), $close->copy()->utc()])
            ->pluck('appointment_at')->map(fn ($t) => Carbon::parse($t, 'UTC')->setTimezone($tz)->format('H:i'))->countBy();
        // Two-way calendars (RA_CALENDAR_TWO_WAY): other events in the branch's calendar block the slots they overlap.
        $busy = \App\Services\Connections\RaGoogleCalendar::busy((int) $b->id, $start, $close)
            ->map(fn ($x) => [Carbon::parse($x->starts_at, 'UTC'), Carbon::parse($x->ends_at, 'UTC')]);
        $slots = [];
        for ($t = $start->copy(); $t->copy()->addMinutes($b->slot_minutes)->lte($close); $t->addMinutes($b->slot_minutes)) {
            if ($t->lte($now)) continue;
            $used = $taken[$t->format('H:i')] ?? 0;
            $end = $t->copy()->addMinutes($b->slot_minutes);
            $blocked = $busy->contains(fn ($x) => $x[0]->lt($end) && $x[1]->gt($t));
            $slots[] = ['time' => $t->format('H:i'), 'starts_at' => $t->toIso8601String(), 'available' => $used < $b->slot_capacity && !$blocked];
        }
        // Batch 7: a branch that reached its daily booking cap shows every slot as full.
        if ($slots && \App\Services\Website\RaAppointments::capReached($shopId, (int) $b->id, $day->format('Y-m-d'))) {
            $slots = array_map(fn ($s) => ['available' => false] + $s, $slots);
        }
        return $slots;
    }

    public function assertSlot(int $shopId, int $branchId, string $startsAt): Carbon
    {
        try { $t = Carbon::parse($startsAt)->setTimezone('Europe/London'); } catch (\Throwable) { throw ValidationException::withMessages(['appointment_at' => 'Choose a valid time slot.']); }
        $match = collect($this->slots($shopId, $branchId, $t->format('Y-m-d')))->firstWhere('time', $t->format('H:i'));
        if (!$match || !$match['available']) throw ValidationException::withMessages(['appointment_at' => 'That time slot is no longer available. Please choose another.']);
        return $t->utc();
    }

    /** Free visit times ("HH:MM", UK time) for each of the next $days dates, from the branch's own opening hours. */
    public function visitTimes(int $shopId, int $branchId, string $from, int $days = 7): array
    {
        $b = $this->branch($shopId, $branchId);
        try { $day = Carbon::createFromFormat('!Y-m-d', $from, 'Europe/London'); } catch (\Throwable) { throw ValidationException::withMessages(['from' => 'Use YYYY-MM-DD.']); }
        $out = [];
        for ($i = 0; $i < $days; $i++, $day->addDay()) {
            $date = $day->format('Y-m-d');
            $out[$date] = $b->hours_structured ? array_values(array_column(array_filter($this->slots($shopId, $branchId, $date), fn ($s) => $s['available']), 'time')) : [];
        }
        return ['hours' => (bool) $b->hours_structured, 'days' => $out];
    }

    /**
     * Hold a visit time ("YYYY-MM-DD HH:MM", UK time) for a website request; returns it in UTC. Call inside the
     * transaction that saves the request: the branch row is locked first, so two people can't take the last place.
     */
    public function claimVisit(int $shopId, int $branchId, string $visit): Carbon
    {
        $b = DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('id', $branchId)->whereNull('deleted_at')->lockForUpdate()->first();
        if (!$b || !$b->is_active) throw ValidationException::withMessages(['visit' => 'This branch is no longer available.']);
        if (!$b->hours_structured) throw ValidationException::withMessages(['visit' => 'This branch does not take visit times online yet. Please contact the shop to arrange your visit.']);
        $t = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $visit, new \DateTimeZone('Europe/London'));
        if (!$t || $t->format('Y-m-d H:i') !== $visit) throw ValidationException::withMessages(['visit' => 'Choose a valid visit time.']);
        $slot = $this->assertSlot($shopId, $branchId, $t->format(DATE_ATOM));
        $used = DB::table('ra_public_repair_requests')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
            ->where('appointment_at', $slot->format('Y-m-d H:i:s'))->whereNotIn('status', self::SLOT_FREE)->lockForUpdate()->get(['id'])->count();
        if ($used >= (int) $b->slot_capacity) throw ValidationException::withMessages(['visit' => 'That time slot is no longer available. Please choose another.']);
        return $slot;
    }

    /** Reserve one real available capacity unit in the chosen collection window; the customer never receives a precise appointment promise. */
    public function claimCollectionWindow(int $shopId, int $branchId, string $date, string $window): Carbon
    {
        $b = DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('id', $branchId)->whereNull('deleted_at')->lockForUpdate()->first();
        if (!$b || !$b->is_active || !$b->hours_structured) throw ValidationException::withMessages(['visit' => 'Collection time is unavailable.']);
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('Europe/London'));
        if (!$day || $day->format('Y-m-d') !== $date) throw ValidationException::withMessages(['visit' => 'Choose a valid collection date.']);
        foreach ($this->slots($shopId, $branchId, $date) as $slot) {
            $hour = (int) substr($slot['time'], 0, 2);
            $group = $hour < 12 ? 'morning' : ($hour < 17 ? 'afternoon' : 'evening');
            if ($slot['available'] && $group === $window) return $this->claimVisit($shopId, $branchId, $date.' '.$slot['time']);
        }
        throw ValidationException::withMessages(['visit' => 'That collection time window is no longer available. Choose another.']);
    }

    /** The shop's own terms and privacy pages for the website checkout; null for one that has not been added. */
    public static function policies(int $shopId): array
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('ra_shops', 'terms_url')) return ['terms' => null, 'privacy' => null];
        $s = DB::table('ra_shops')->where('id', $shopId)->first(['terms_url', 'privacy_url']);
        $ok = fn ($u) => is_string($u) && filter_var($u, FILTER_VALIDATE_URL) && str_starts_with($u, 'https://') ? $u : null;
        return ['terms' => $ok($s->terms_url ?? null), 'privacy' => $ok($s->privacy_url ?? null)];
    }

    private function audit(?int $actor, int $shopId, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shopId, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
