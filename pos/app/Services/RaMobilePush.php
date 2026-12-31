<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Push notifications for the admin phone app (RA_MOBILE_PUSH, off): a new repair, an item running low at a branch,
 * and a trade order received. Sent through Expo's push service to the phones of the shop's owners and managers.
 * Each event is pushed once (ra_mobile_push_log).
 */
final class RaMobilePush
{
    public const URL = 'https://exp.host/--/api/v2/push/send';
    public const ROLES = ['owner', 'manager'];

    public static function enabled(): bool
    {
        return (bool) config('ra_mobile_staff.enabled') && (bool) config('ra_mobile_staff.push') && Schema::hasTable('ra_mobile_push_tokens')
            && self::projectId() !== null;
    }

    /** The Expo project the phone app registers its push tokens with, entered in Super Admin → Accounts. */
    public static function projectId(): ?string
    {
        $id = trim((string) (RaPlatformAccounts::get('expo', 'project_id') ?? ''));
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id) ? strtolower($id) : null;
    }

    public static function register(User $u, string $token, string $platform): void
    {
        if (!preg_match('/^(ExponentPushToken|ExpoPushToken)\[[A-Za-z0-9_-]{10,100}\]$/', $token)) {
            throw ValidationException::withMessages(['token' => 'That is not a push token from this app.']);
        }
        DB::table('ra_mobile_push_tokens')->updateOrInsert(['token' => $token], ['user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id,
            'platform' => $platform === 'ios' ? 'ios' : 'android', 'last_seen_at' => now(), 'updated_at' => now(), 'created_at' => now()]);
    }

    public static function forget(User $u, string $token): void
    {
        DB::table('ra_mobile_push_tokens')->where('user_id', $u->id)->where('token', $token)->delete();
    }

    /** Events from the last day that have not been pushed yet. */
    public static function pending(): array
    {
        $since = now()->subDay();
        $out = [];
        foreach (DB::table('ra_repairs')->where('created_at', '>=', $since)->orderBy('id')->limit(500)->get(['id', 'ra_shop_id', 'device_brand', 'device_model']) as $r) {
            $out[] = ['shop' => (int) $r->ra_shop_id, 'kind' => 'repair', 'ref' => (string) $r->id, 'title' => 'New repair',
                'body' => trim(($r->device_brand ?? '').' '.($r->device_model ?? '')) ?: 'A repair was booked in.', 'data' => ['repair_id' => (int) $r->id]];
        }
        $low = (int) config('ra_mobile_staff.low_stock_at', 1);
        $rows = DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')
            ->where('p.is_active', true)->where('s.quantity', '<=', $low)->where('s.updated_at', '>=', $since)
            ->limit(500)->get(['s.ra_shop_id', 's.ra_branch_id', 's.ra_product_id', 's.quantity', 'p.name', 'b.name as branch']);
        foreach ($rows as $r) {
            $out[] = ['shop' => (int) $r->ra_shop_id, 'kind' => 'low_stock', 'ref' => $r->ra_branch_id.'-'.$r->ra_product_id.'-'.now()->toDateString(),
                'title' => 'Low stock', 'body' => $r->name.': '.(int) $r->quantity.' left at '.$r->branch, 'data' => ['product_id' => (int) $r->ra_product_id]];
        }
        if (Schema::hasTable('ra_trade_orders')) {
            foreach (DB::table('ra_trade_orders as o')->join('ra_shops as b', 'b.id', '=', 'o.buyer_shop_id')->where('o.status', 'requested')
                ->where('o.created_at', '>=', $since)->limit(500)->get(['o.id', 'o.trader_shop_id', 'o.total_pence', 'b.name']) as $o) {
                $out[] = ['shop' => (int) $o->trader_shop_id, 'kind' => 'trade_order', 'ref' => (string) $o->id, 'title' => 'New trade order',
                    'body' => $o->name.' ordered £'.number_format($o->total_pence / 100, 2).'.', 'data' => ['trade_order_id' => (int) $o->id]];
            }
        }
        if (RaPageHelp::enabled()) {
            foreach (DB::table('ra_page_help_requests')->where('status', 'pending')->where('created_at', '>=', $since)->where('expires_at', '>', now())->limit(500)->get(['id', 'ra_shop_id', 'place', 'words']) as $q) {
                $out[] = ['shop' => (int) $q->ra_shop_id, 'kind' => 'page_help', 'ref' => (string) $q->id, 'title' => 'Can we work on your '.RaPageHelp::PLACES[$q->place].'?',
                    'body' => $q->words, 'data' => ['page_help_id' => (int) $q->id], 'roles' => ['owner']]; // only the owner can answer
            }
        }
        if (Schema::hasTable('ra_marketing_reminders')) array_push($out, ...\App\Services\Marketing\Screens\StaffReminders::pushes($since));
        array_push($out, ...\App\Services\AgentPro\EvaReminders::pushes($since));
        array_push($out, ...\App\Services\Connector\Requests::pushes($since));
        $done = DB::table('ra_mobile_push_log')->where('created_at', '>=', $since->copy()->subDay())->get(['ra_shop_id', 'kind', 'ref'])
            ->map(fn ($l) => $l->ra_shop_id.'|'.$l->kind.'|'.$l->ref)->flip();
        return array_values(array_filter($out, fn ($e) => !isset($done[$e['shop'].'|'.$e['kind'].'|'.$e['ref']])));
    }

    /** Sends what is pending. Returns how many events were pushed. */
    public static function run(): int
    {
        if (!self::enabled()) return 0;
        $n = 0;
        foreach (self::pending() as $e) {
            if (!DB::table('ra_mobile_push_log')->insertOrIgnore(['ra_shop_id' => $e['shop'], 'kind' => $e['kind'], 'ref' => $e['ref'], 'created_at' => now(), 'updated_at' => now()])) continue;
            $tokens = DB::table('ra_mobile_push_tokens as t')->join('users as u', 'u.id', '=', 't.user_id')->where('t.ra_shop_id', $e['shop'])
                ->where('u.ra_shop_id', $e['shop'])->where('u.ra_status', 'active')->whereNull('u.deleted_at')
                ->when(isset($e['user']), fn ($q) => $q->where('u.id', $e['user']), fn ($q) => $q->whereIn('u.ra_role', $e['roles'] ?? self::ROLES))->pluck('t.user_id', 't.token')->all();
            // Each person's own alert and sound choices, where that page is switched on.
            $said = \App\Services\AgentPro\EvaReminders::live() ? array_map([\App\Services\AgentPro\EvaReminders::class, 'choices'], array_combine($ids = array_unique(array_values($tokens)), $ids)) : [];
            $tokens = array_filter($tokens, fn ($id) => !isset($said[$id]) || \App\Services\AgentPro\EvaReminders::wants($said[$id], preg_replace('/^eva-/', '', $e['kind'])));
            if (!$tokens) continue;
            $messages = array_map(fn ($t, $id) => ['to' => $t, 'title' => $e['title'], 'body' => mb_substr($e['body'], 0, 178), 'data' => $e['data'] + ['kind' => $e['kind']], 'priority' => 'high']
                + (($said[$id]['sound'] ?? true) ? ['sound' => 'default', 'channelId' => 'shop-alerts'] : ['sound' => null, 'channelId' => 'shop-alerts-quiet']), array_keys($tokens), $tokens);
            foreach (array_chunk($messages, 100) as $chunk) {
                $token = RaPlatformAccounts::get('expo', 'access_token');
                $r = Http::timeout(15)->acceptJson()->when($token, fn ($h) => $h->withToken((string) $token))->post(self::URL, $chunk);
                // A phone that uninstalled the app answers DeviceNotRegistered: forget its token.
                foreach ((array) $r->json('data') as $i => $res) {
                    if (($res['details']['error'] ?? null) === 'DeviceNotRegistered') DB::table('ra_mobile_push_tokens')->where('token', $chunk[$i]['to'] ?? '')->delete();
                }
            }
            DB::table('ra_mobile_push_log')->where('ra_shop_id', $e['shop'])->where('kind', $e['kind'])->where('ref', $e['ref'])->update(['sent' => count($tokens), 'updated_at' => now()]);
            $n++;
        }
        return $n;
    }
}
