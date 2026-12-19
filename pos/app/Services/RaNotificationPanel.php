<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * The bell's compact panel: one welcome for the shop owner and unread website orders the person may already open.
 * It makes no sound. Sounds stay in each person's Sound settings and, while this panel is on, start silent.
 */
final class RaNotificationPanel
{
    /** Kinds a person can choose to show in the bell, with the default. */
    public const KINDS = [
        'website-order' => ['name' => 'New website orders', 'hint' => 'Collection and delivery orders placed on your website that you haven\'t opened yet.', 'default' => true],
    ];
    private const SHOP_ROLES = ['owner', 'manager', 'cashier', 'technician', 'staff'];
    private const ORDER_ROLES = ['owner', 'manager', 'staff', 'cashier'];

    public static function enabled(): bool
    {
        return (bool) config('ra_notification_panel.enabled')
            && Schema::hasTable('ra_user_notifications') && Schema::hasTable('ra_user_notification_prefs');
    }

    public static function available(?User $u): bool
    {
        return self::enabled() && $u && !$u->trashed() && $u->ra_status === 'active' && $u->ra_shop_id
            && in_array($u->ra_role, self::SHOP_ROLES, true);
    }

    /** Whether each kind shows in this person's bell. */
    public static function prefs(User $u): array
    {
        $saved = DB::table('ra_user_notification_prefs')->where('user_id', $u->id)->pluck('in_bell', 'kind');
        $out = [];
        foreach (self::KINDS as $kind => $def) $out[$kind] = isset($saved[$kind]) ? (bool) $saved[$kind] : $def['default'];
        return $out;
    }

    public static function savePrefs(User $u, array $inBell): void
    {
        foreach (array_keys(self::KINDS) as $kind) {
            DB::table('ra_user_notification_prefs')->updateOrInsert(['user_id' => $u->id, 'kind' => $kind],
                ['in_bell' => !empty($inBell[$kind]), 'updated_at' => now(), 'created_at' => now()]);
        }
    }

    /** The shop owner gets one welcome. The unique key makes a retry or a second tab a no-op. */
    public static function ensureWelcome(User $u): void
    {
        if ($u->ra_role !== 'owner') return;
        DB::table('ra_user_notifications')->insertOrIgnore([
            'user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'kind' => 'welcome', 'dedupe_key' => 'welcome',
            'title' => 'Welcome to Repair Access',
            'body' => 'Your shop is set up. Start with your dashboard, then add your first repair or sale.',
            'path' => '/pos',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private static function tradeInvites(User $u): bool
    {
        return in_array($u->ra_role, ['owner', 'manager'], true) && Route::has('ra.trade-invites.index')
            && RaTradeInvites::enabled() && RaTradeInvites::isTrader((int) $u->ra_shop_id);
    }

    private static function ordersAllowed(User $u): bool
    {
        return in_array($u->ra_role, self::ORDER_ROLES, true) && Route::has('ra.storefront.inbox')
            && Schema::hasTable('ra_storefront_order_reads')
            && RaShopFeatures::allows((int) $u->ra_shop_id, 'website-order-alerts');
    }

    private static function unreadOrders(User $u)
    {
        return StorefrontRequests::visibleTo($u)->where('kind', 'buy')->where('status', 'pending')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_storefront_order_reads as marker')
                ->whereColumn('marker.ra_shop_id', 'ra_storefront_requests.ra_shop_id')
                ->whereColumn('marker.request_id', 'ra_storefront_requests.id')
                ->where('marker.user_id', $u->id));
    }

    /** ['items' => [...], 'unread' => n] with the newest first. */
    public static function panel(User $u): array
    {
        self::ensureWelcome($u);
        $limit = max(1, (int) config('ra_notification_panel.limit', 8));
        $items = [];
        foreach (DB::table('ra_user_notifications')->where('user_id', $u->id)->whereNull('read_at')
            ->orderByDesc('id')->limit($limit)->get() as $n) {
            $item = ['kind' => $n->kind, 'title' => $n->title, 'body' => $n->body,
                'url' => route('ra.notifications.open', $n->id), 'at' => $n->created_at];
            // Owner, 19 Dec call: a trader's welcome carries an "Invite a shop" button.
            if ($n->kind === 'welcome' && self::tradeInvites($u)) {
                $item['action'] = ['label' => '✉ Invite a shop', 'url' => route('ra.trade-invites.index').'#invite'];
            }
            $items[] = $item;
        }
        $unread = DB::table('ra_user_notifications')->where('user_id', $u->id)->whereNull('read_at')->count();
        if (self::prefs($u)['website-order'] && self::ordersAllowed($u)) {
            $orders = self::unreadOrders($u);
            $unread += (clone $orders)->count();
            foreach ($orders->orderByDesc('id')->limit($limit)->get(['id', 'reference', 'created_at']) as $o) {
                $items[] = ['kind' => 'website-order', 'title' => 'New website order '.$o->reference,
                    'body' => 'Open your website requests to accept or reply.',
                    'url' => route('ra.storefront.inbox', ['unread' => 1]), 'at' => $o->created_at];
            }
        }
        usort($items, fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
        return ['items' => array_slice($items, 0, $limit), 'unread' => $unread];
    }

    /** Marks this person's own notification read and returns where it leads, on this site only. */
    public static function open(User $u, int $id): string
    {
        $n = DB::table('ra_user_notifications')->where('user_id', $u->id)->where('id', $id)->first();
        abort_unless($n, 404);
        if (!$n->read_at) DB::table('ra_user_notifications')->where('id', $id)->update(['read_at' => now(), 'updated_at' => now()]);
        $path = (string) $n->path;
        return str_starts_with($path, '/') && !str_starts_with($path, '//') && !str_contains($path, '\\') ? $path : '/pos';
    }

    /** Clears the bell: own notifications, and the same per-order read markers the website inbox uses. */
    public static function readAll(User $u): void
    {
        DB::table('ra_user_notifications')->where('user_id', $u->id)->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);
        if (self::prefs($u)['website-order'] && self::ordersAllowed($u)) {
            foreach (self::unreadOrders($u)->get(['id', 'ra_shop_id']) as $o) {
                DB::table('ra_storefront_order_reads')->insertOrIgnore(['ra_shop_id' => $o->ra_shop_id,
                    'user_id' => $u->id, 'request_id' => $o->id, 'read_at' => now()]);
            }
        }
    }
}
