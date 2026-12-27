<?php

namespace App\Services\Grow;

use App\Support\RaFrontendSites;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A "Trade customers" link on the shop's website, and the sign-up form behind it. Sign-ups go to that shop's POS only. */
final class TradeJoin
{
    public const PATH = '/storefront/account/trade-join';
    public const WANTS = ['screens' => 'Screens', 'batteries' => 'Batteries', 'parts' => 'Other parts', 'phones' => 'Used phones', 'accessories' => 'Accessories', 'repairs' => 'Repairs done for us'];
    public const SPEND = ['Under £250', '£250 to £1,000', '£1,000 to £5,000', 'Over £5,000', 'Not sure yet'];
    public const GET = ['Collect from you', 'Delivered to us', 'Either'];
    public const STATUS = ['new' => 'New', 'talking' => 'Talking to them', 'approved' => 'Approved', 'declined' => 'Declined'];

    public static function settings(int $shop): object
    {
        return DB::table('ra_trade_join')->where('ra_shop_id', $shop)->first() ?? (object) ['on' => false, 'url' => null, 'intro' => null];
    }

    /** Where the website's link goes, or null when it shows none. */
    public static function link(int $shop): ?string
    {
        if (!Grow::shop('trade', $shop)) return null;
        $s = self::settings($shop);
        return $s->on ? ($s->url ?: self::PATH) : null;
    }

    public static function save(object $u, array $d): void
    {
        $url = trim((string) ($d['url'] ?? '')) ?: null;
        if ($url && (!filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER) || !RaFrontendSites::validHost((string) parse_url($url, PHP_URL_HOST))))
            throw ValidationException::withMessages(['url' => 'Type the whole address, starting with https://']);
        DB::table('ra_trade_join')->updateOrInsert(['ra_shop_id' => $u->ra_shop_id], ['on' => (bool) ($d['on'] ?? false), 'url' => $url, 'intro' => trim((string) ($d['intro'] ?? '')) ?: null, 'created_at' => now(), 'updated_at' => now()]);
        Grow::audit($u, 'trade.join_saved', ['on' => (bool) ($d['on'] ?? false), 'own_site' => (bool) $url]);
    }

    /** One waiting sign-up for each email: sending the form again brings the first one up to date. */
    public static function join(int $shop, array $d): void
    {
        $needs = ['wants' => array_values(array_intersect(array_keys(self::WANTS), (array) ($d['wants'] ?? []))), 'brands' => $d['brands'] ?? null, 'spend' => $d['spend'] ?? null, 'get' => $d['get'] ?? null, 'more' => $d['more'] ?? null];
        $row = ['company' => trim($d['company']), 'contact' => trim($d['contact']), 'phone' => trim($d['phone']), 'address' => $d['address'] ?? null, 'company_number' => $d['company_number'] ?? null,
            'vat_number' => $d['vat_number'] ?? null, 'needs' => json_encode($needs), 'updated_at' => now()];
        $email = strtolower(trim($d['email']));
        DB::transaction(function () use ($shop, $email, $row) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $old = DB::table('ra_trade_signups')->where('ra_shop_id', $shop)->where('email', $email)->whereIn('status', ['new', 'talking'])->value('id');
            if ($old) { DB::table('ra_trade_signups')->where('id', $old)->update($row); return; }
            $id = DB::table('ra_trade_signups')->insertGetId($row + ['ra_shop_id' => $shop, 'email' => $email, 'created_at' => now()]);
            foreach (DB::table('users')->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereNull('deleted_at')->whereNull('ra_support_grant_id')->whereIn('ra_role', ['owner', 'manager'])->pluck('id') as $user)
                DB::table('ra_user_notifications')->insertOrIgnore(['user_id' => $user, 'ra_shop_id' => $shop, 'kind' => 'trade-signup', 'dedupe_key' => "trade-signup-$id", 'title' => 'New trade sign-up', 'body' => mb_substr($row['company'], 0, 120).' would like a trade account.', 'path' => '/pos/trade-signups', 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    public static function decide(object $u, int $id, string $status, ?string $note): void
    {
        $n = DB::table('ra_trade_signups')->where('ra_shop_id', $u->ra_shop_id)->where('id', $id)->update(['status' => $status, 'note' => $note, 'decided_by' => $u->id, 'decided_at' => now(), 'updated_at' => now()]);
        abort_unless($n, 404);
        Grow::audit($u, 'trade.signup', ['signup' => $id, 'status' => $status]);
    }

    /** The website's designs draw their pages in the browser, so the link is put back whenever the page is drawn again. */
    public static function script(int $shop, string $nonce): string
    {
        if (!$url = self::link($shop)) return '';
        $url = json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        return '<script nonce="'.$nonce.'">(()=>{const put=()=>{if(document.getElementById("ra-trade"))return;const p=document.createElement("p"),a=document.createElement("a"),f=[...document.querySelectorAll("footer")].pop();p.id="ra-trade";p.style.cssText="margin:0;padding:14px 16px;text-align:center";a.href='.$url
            .';a.textContent="Trade customers";a.style.cssText="color:inherit;font-weight:600;text-decoration:underline;display:inline-block;padding:10px";p.append(a);(f||document.body).append(p)};put();new MutationObserver(put).observe(document.body,{childList:true,subtree:true})})()</script>';
    }
}
