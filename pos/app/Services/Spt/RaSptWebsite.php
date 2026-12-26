<?php

namespace App\Services\Spt;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * SPT Manchester's website designs: section switches (Parts, Accessories, Phones) and the owner's confirmed
 * request to put one design on sptmanchester.co.uk, or undo the last switch.
 *
 * The POS never writes to SPT's hosting itself. It publishes settings at /pos/spt-site/settings.json; the site's own
 * scripts read them: spt-live.php (sections) and spt-apply.php (a waiting switch or undo, once per ticket).
 * After a switch the site writes spt-design.json, which this reads back to show what is live.
 */
class RaSptWebsite
{
    public const DESIGNS = [
        'partscounter' => ['name' => 'Parts Counter', 'host' => 'testweb.sptmanchester.co.uk'],
        'mobilefun' => ['name' => 'Gadget Hub', 'host' => 'testweb2.sptmanchester.co.uk'],
        'sentrix' => ['name' => 'Wholesale Pro', 'host' => 'testweb3.sptmanchester.co.uk'],
        'surgery' => ['name' => 'Repair Lab', 'host' => 'testweb4.sptmanchester.co.uk'],
        'iparts' => ['name' => 'Parts Express', 'host' => 'testweb5.sptmanchester.co.uk'],
        'replacebase' => ['name' => 'Fix Supply', 'host' => 'testweb6.sptmanchester.co.uk'],
        'promise' => ['name' => 'Backed', 'host' => 'testweb1.sptmanchester.co.uk'],
        'finder' => ['name' => 'Three Taps', 'host' => 'testweb7.sptmanchester.co.uk'],
        'workbench' => ['name' => 'Workbench', 'host' => 'testweb8.sptmanchester.co.uk'],
        'stockboard' => ['name' => 'Stock Board', 'host' => 'testweb9.sptmanchester.co.uk'],
    ];
    public const SECTIONS = ['parts' => 'Parts', 'accessories' => 'Accessories', 'phones' => 'Phones'];
    /** A request the site has not picked up in this time lapses: the owner asks again. */
    public const REQUEST_MINUTES = 30;

    public static function available(): bool
    {
        return Schema::hasTable('ra_spt_website');
    }

    public static function switchEnabled(): bool
    {
        return (bool) config('ra_spt.site_switch_enabled');
    }

    /** The SPT shop: the first allowlisted dashboard shop. */
    public static function shop(): ?int
    {
        $ids = config('ra_spt.shop_ids', []);
        return $ids ? (int) $ids[0] : null;
    }

    public static function row(int $shop): ?object
    {
        return self::available() ? DB::table('ra_spt_website')->where('ra_shop_id', $shop)->first() : null;
    }

    /** Saved switches only; the site keeps its own defaults for anything not saved. */
    public static function sections(int $shop): array
    {
        $s = json_decode((string) (self::row($shop)->sections ?? ''), true);
        return is_array($s) ? array_intersect_key(array_map('boolval', $s), self::SECTIONS) : [];
    }

    public function saveSections(int $shop, int $userId, array $on): void
    {
        $sections = [];
        foreach (array_keys(self::SECTIONS) as $k) $sections[$k] = in_array($k, $on, true);
        $this->upsert($shop, ['sections' => json_encode($sections)]);
        $this->audit($shop, $userId, 'spt.website-sections', $sections);
    }

    /** Owner confirmed (a pop-up on the test website, then a yes here): record the request, then nudge the site to pick it up now. */
    public function request(int $shop, int $userId, string $action, ?string $design): array
    {
        if (!self::switchEnabled()) return [false, 'Switching the live website is turned off for now.'];
        if ($action === 'switch' && !isset(self::DESIGNS[$design])) return [false, 'Choose one of the designs.'];
        $ticket = bin2hex(random_bytes(16));
        $this->upsert($shop, ['request_action' => $action, 'request_design' => $action === 'switch' ? $design : null, 'request_ticket' => $ticket,
            'requested_by' => $userId, 'requested_at' => now()]);
        $this->audit($shop, $userId, 'spt.website-'.$action, ['design' => $design, 'ticket' => substr($ticket, 0, 8)]);
        try {
            Http::timeout(60)->get((string) config('ra_spt.site_applier_url'));
        } catch (\Throwable $e) {
            Log::warning('SPT website applier not reached', ['reason' => mb_substr($e->getMessage(), 0, 80)]);
        }
        $this->refresh($shop);
        $row = self::row($shop);
        if ($row && $row->request_ticket === null) {
            return [true, $action === 'switch' ? 'Done: '.self::DESIGNS[$design]['name'].' is now on sptmanchester.co.uk. The previous website is backed up; Undo puts it back.'
                : 'Done: the previous website is back on sptmanchester.co.uk.'];
        }
        return [true, 'Sent. The website picks this up within a minute; this page shows when it is live.'];
    }

    /** Reads spt-design.json from the site; a matching ticket means the request is done. */
    public function refresh(int $shop): void
    {
        $row = self::row($shop);
        if (!$row) return;
        try {
            $res = Http::timeout(8)->acceptJson()->get(rtrim((string) config('ra_spt.site_url'), '/').'/spt-design.json');
            $j = $res->successful() ? $res->json() : null;
        } catch (\Throwable) {
            $j = null;
        }
        if (!is_array($j) || !is_string($j['design'] ?? null)) return;
        $set = ['live_design' => mb_substr($j['design'], 0, 30)];
        if ($row->request_ticket && hash_equals($row->request_ticket, (string) ($j['ticket'] ?? ''))) {
            $set += ['request_action' => null, 'request_design' => null, 'request_ticket' => null, 'live_at' => now()];
        }
        DB::table('ra_spt_website')->where('id', $row->id)->update($set + ['updated_at' => now()]);
    }

    /** What /pos/spt-site/settings.json publishes: sections always; a request only while switching is on and fresh. */
    public static function publicSettings(): array
    {
        $shop = self::shop();
        $row = $shop ? self::row($shop) : null;
        $request = null;
        if ($row && $row->request_ticket && self::switchEnabled() && $row->requested_at
            && now()->diffInMinutes($row->requested_at, true) < self::REQUEST_MINUTES) {
            $request = ['action' => $row->request_action, 'design' => $row->request_design, 'ticket' => $row->request_ticket];
        }
        $out = ['sections' => (object) ($shop ? self::sections($shop) : []), 'request' => $request];
        if ($shop && ($name = \Illuminate\Support\Facades\DB::table('ra_shops')->where('id', $shop)->value('name')) !== null) {
            // The shop's own logo and name for every design, and who may see trade prices.
            try {
                $logo = \App\Services\RaThemeShop::branding($shop)['logo_url'] ?? null;
            } catch (\Throwable) {
                $logo = null;   // branding tables not there yet: the designs keep their own logo
            }
            $out += ['shopName' => (string) $name, 'logo' => is_string($logo) && str_starts_with($logo, 'https://') ? $logo : null,
                'priceAccess' => \App\Services\RaTradeBuyers::websitePriceAccess($shop)];
        }
        return $out;
    }

    private function upsert(int $shop, array $set): void
    {
        DB::table('ra_spt_website')->updateOrInsert(['ra_shop_id' => $shop], $set + ['updated_at' => now(), 'created_at' => now()]);
    }

    private function audit(int $shop, int $userId, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $userId, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
