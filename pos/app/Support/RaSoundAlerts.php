<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sound alerts reuse the existing notification events (website orders, repair updates, complaint updates and
 * trade-job notifications). Each event has a stable id ("kind:row id") so a browser plays it at most once, however
 * many tabs are open. Visual alerts are not touched by anything here.
 */
class RaSoundAlerts
{
    /** Safe defaults: only events someone has to act on make a sound until the owner changes it. */
    public const EVENTS = [
        'website-order' => ['name' => 'New website order', 'hint' => 'A customer placed a collection order on your website.', 'default' => true, 'tone' => 'order'],
        'repair-booking' => ['name' => 'New repair booking', 'hint' => 'A customer booked a repair on your website.', 'default' => true, 'tone' => 'order'],
        'stock-request' => ['name' => 'Stock request for you', 'hint' => 'A branch asked your branch for stock, or your request was approved, rejected or sent.', 'default' => true, 'tone' => 'soft'],
        'complaint' => ['name' => 'Complaint update', 'hint' => 'A customer complaint was opened, assigned, escalated or answered.', 'default' => true, 'tone' => 'alert'],
        'repair-update' => ['name' => 'Repair status change', 'hint' => 'Someone else moved a repair to a new status.', 'default' => false, 'tone' => 'soft'],
        'trade-job' => ['name' => 'Trade job notification', 'hint' => 'A trade job you sent or provide was updated.', 'default' => false, 'tone' => 'soft'],
    ];
    public const VOLUMES = ['low', 'medium', 'high'];
    private const SHOP_ROLES = ['owner', 'manager', 'cashier', 'technician', 'staff'];
    private const PER_KIND = 20;
    /** Where each kind's events live. The cursor follows the newest row of the whole table, so events that only become
     *  visible later (a new branch for this person, say) are never played as a backlog. */
    private const TABLES = ['website-order' => 'ra_storefront_requests', 'repair-booking' => 'ra_storefront_requests', 'stock-request' => 'ra_audit_logs',
        'repair-update' => 'ra_repair_events', 'trade-job' => 'ra_trade_job_notifications', 'complaint' => 'ra_customer_complaint_events'];

    public static function available(?User $u): bool
    {
        if (!$u || $u->trashed() || $u->ra_status !== 'active' || !Schema::hasTable('ra_user_sound_prefs')) return false;
        if ($u->ra_role === 'super_admin') return (bool) config('ra_sounds.admin_enabled');
        if (!$u->ra_shop_id || !in_array($u->ra_role, self::SHOP_ROLES, true)) return false;
        if (!DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists()) return false;
        return RaShopFeatures::allows((int) $u->ra_shop_id, 'sound-alerts');
    }

    /** The event kinds this person can already see as visual notifications. */
    public static function kinds(User $u): array
    {
        $kinds = [];
        $shop = (int) $u->ra_shop_id;
        if ($u->ra_role !== 'super_admin') {
            if (in_array($u->ra_role, ['owner', 'manager', 'staff', 'cashier'], true) && Schema::hasTable('ra_storefront_order_reads')
                && RaShopFeatures::allows($shop, 'website-order-alerts')) $kinds[] = 'website-order';
            if (in_array($u->ra_role, ['owner', 'manager', 'staff'], true) && Schema::hasTable('ra_storefront_requests')
                && RaShopFeatures::allows($shop, 'retail-website')) $kinds[] = 'repair-booking';
            if (in_array($u->ra_role, ['owner', 'manager', 'cashier', 'technician'], true)) $kinds[] = 'repair-update';
            if (Schema::hasTable('ra_stock_requests') && RaShopFeatures::allows($shop, 'stock-requests')) $kinds[] = 'stock-request';
            if (in_array($u->ra_role, ['owner', 'manager'], true) && Schema::hasTable('ra_trade_job_notifications')) $kinds[] = 'trade-job';
        }
        if (Schema::hasTable('ra_customer_complaint_events') && RaW118ModuleAccess::allows($u, 'notifications')) $kinds[] = 'complaint';
        return array_values(array_filter(array_keys(self::EVENTS), fn ($k) => in_array($k, $kinds, true)));
    }

    public static function prefs(User $u): array
    {
        $row = DB::table('ra_user_sound_prefs')->where('user_id', $u->id)->first();
        $events = $row && $row->events ? (array) json_decode($row->events, true) : [];
        return ['muted' => (bool) ($row->muted ?? false), 'volume' => $row->volume ?? 'medium',
            'events' => array_filter($events, fn ($v, $k) => isset(self::EVENTS[$k]) && is_bool($v), ARRAY_FILTER_USE_BOTH)];
    }

    /** Owner defaults: [branch id (0 = whole shop)][event] => bool. */
    public static function defaults(int $shop): array
    {
        $out = [];
        if (!$shop) return $out;
        foreach (DB::table('ra_sound_defaults')->where('ra_shop_id', $shop)->get() as $r) $out[(int) $r->ra_branch_id][$r->event] = (bool) $r->enabled;
        return $out;
    }

    /** What the shop decides for an event in a branch, before the person's own choice. */
    public static function shopSays(array $defaults, string $event, int $branch): bool
    {
        // With the bell panel on, alerts start silent until the owner or the person picks a sound.
        return $defaults[$branch][$event] ?? $defaults[0][$event]
            ?? (\App\Services\RaNotificationPanel::enabled() ? false : self::EVENTS[$event]['default']);
    }

    public static function plays(array $prefs, array $defaults, string $event, int $branch): bool
    {
        if ($prefs['muted']) return false;
        return $prefs['events'][$event] ?? self::shopSays($defaults, $event, $branch);
    }

    /**
     * New events since the cursor. Without a cursor only the cursor is returned, so opening a page never
     * plays a backlog. Events the person caused themselves, or has already read, never make a sound.
     */
    public static function feed(User $u, array $cursor): array
    {
        $prefs = self::prefs($u);
        $defaults = self::defaults((int) $u->ra_shop_id);
        $next = [];
        $events = [];
        foreach (self::kinds($u) as $kind) {
            $q = self::scope($u, $kind);
            $next[$kind] = (int) DB::table(self::TABLES[$kind])->max('id');
            if (!array_key_exists($kind, $cursor)) continue;
            $after = max(0, (int) $cursor[$kind]);
            $rows = self::fresh($u, $kind, $q)->where('e.id', '>', $after)->orderBy('e.id')->limit(self::PER_KIND)->get(['e.id', 'branch_id']);
            foreach ($rows as $r) {
                $events[] = ['id' => $kind . ':' . $r->id, 'kind' => $kind, 'tone' => self::EVENTS[$kind]['tone'],
                    'sound' => self::plays($prefs, $defaults, $kind, (int) $r->branch_id)];
            }
            if ($rows->count() === self::PER_KIND) $next[$kind] = (int) $rows->last()->id; // catch up next poll
        }
        return ['cursor' => (object) $next, 'events' => $events, 'muted' => $prefs['muted'], 'volume' => $prefs['volume']];
    }

    /** Every event of this kind the person may see, as e.id + branch_id. Mirrors each inbox's own scope. */
    private static function scope(User $u, string $kind)
    {
        $shop = (int) $u->ra_shop_id;
        $branches = fn () => DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)
            ->when($u->ra_role !== 'owner', fn ($b) => $b->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $shop)->where('user_id', $u->id)->select('ra_branch_id')))
            ->select('id');
        switch ($kind) {
            case 'website-order':
                return DB::table('ra_storefront_requests as e')->select('e.id', 'e.ra_branch_id as branch_id')
                    ->where('e.ra_shop_id', $shop)->whereIn('e.ra_branch_id', $branches())->where('e.kind', 'buy')->where('e.status', 'pending');
            case 'repair-booking':
                return DB::table('ra_storefront_requests as e')->select('e.id', 'e.ra_branch_id as branch_id')
                    ->where('e.ra_shop_id', $shop)->whereIn('e.ra_branch_id', $branches())->where('e.kind', 'repair')->where('e.status', 'pending');
            case 'stock-request':
                // Stock request steps are written to the audit log with the request id; each row is one stable event.
                // New requests go to whoever approves at the sending branch; replies go to the requesting branch.
                $mine = $branches()->pluck('id')->map(fn ($v) => (int) $v)->all() ?: [-1];
                $approve = in_array($u->ra_role, ['owner', 'manager'], true) ? $mine : [-1]; // owners: every branch; managers: their own
                return DB::table('ra_audit_logs as e')
                    ->join('ra_stock_requests as r', 'r.id', '=', DB::raw("json_extract(e.details, '$.request_id')"))
                    ->where('e.ra_shop_id', $shop)->where('r.ra_shop_id', $shop)
                    ->where(fn ($w) => $w->where(fn ($x) => $x->where('e.action', 'stock.request.created')->whereIn('r.source_branch_id', $approve))
                        ->orWhere(fn ($x) => $x->whereIn('e.action', ['stock.request.approved', 'stock.request.rejected', 'stock.request.dispatched'])->whereIn('r.requesting_branch_id', $mine)))
                    ->selectRaw("e.id, case when e.action = 'stock.request.created' then r.source_branch_id else r.requesting_branch_id end as branch_id");
            case 'repair-update':
                return DB::table('ra_repair_events as e')->join('ra_repairs as r', 'r.id', '=', 'e.ra_repair_id')
                    ->select('e.id', 'r.ra_branch_id as branch_id')->where('r.ra_shop_id', $shop)->whereIn('r.ra_branch_id', $branches())
                    ->where(fn ($w) => $w->whereNull('e.old_status')->orWhereColumn('e.old_status', '!=', 'e.new_status'));
            case 'trade-job':
                $providers = DB::table('ra_trade_provider_applications')->where('ra_shop_id', $shop)->where('status', 'approved')->pluck('id')->all() ?: [-1];
                return DB::table('ra_trade_job_notifications as e')->join('ra_trade_jobs as j', 'j.id', '=', 'e.job_id')
                    ->selectRaw('e.id, 0 as branch_id')
                    ->where(fn ($q) => $q->where(fn ($x) => $x->where('e.recipient_shop_id', $shop)->where('j.sender_shop_id', $shop))
                        ->orWhere(fn ($x) => $x->whereIn('e.recipient_provider_application_id', $providers)->whereIn('j.provider_application_id', $providers)));
            case 'complaint':
                $q = DB::table('ra_customer_complaint_events as e')->join('ra_customer_complaints as c', 'c.id', '=', 'e.ra_customer_complaint_id')
                    ->whereIn('e.event_type', ['created', 'assigned', 'respond', 'resolve', 'reopen', 'escalate', 'close', 'follow_up', 'sla_ack']);
                if ($u->ra_role === 'super_admin') return $q->selectRaw('e.id, 0 as branch_id')->whereNotNull('c.escalated_at');
                $q->select('e.id', 'c.ra_branch_id as branch_id')->where('c.ra_shop_id', $shop)->where('e.platform_private', 0);
                if (in_array($u->ra_role, ['manager', 'cashier'], true)) {
                    $q->whereExists(fn ($s) => $s->selectRaw('1')->from('ra_branch_user as bu')->whereColumn('bu.ra_branch_id', 'c.ra_branch_id')
                        ->whereColumn('bu.ra_shop_id', 'c.ra_shop_id')->where('bu.user_id', $u->id));
                }
                return $q;
        }
        throw new \InvalidArgumentException($kind);
    }

    /** Only unread events that someone else caused. */
    private static function fresh(User $u, string $kind, $q)
    {
        $q = clone $q;
        switch ($kind) {
            case 'website-order':
                return $q->whereNotExists(fn ($s) => $s->selectRaw('1')->from('ra_storefront_order_reads as m')
                    ->whereColumn('m.request_id', 'e.id')->whereColumn('m.ra_shop_id', 'e.ra_shop_id')->where('m.user_id', $u->id));
            case 'repair-update':
                return $q->where(fn ($w) => $w->whereNull('e.user_id')->orWhere('e.user_id', '!=', $u->id))
                    ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('ra_repair_notification_reads as m')
                        ->whereColumn('m.ra_repair_event_id', 'e.id')->where('m.user_id', $u->id));
            case 'trade-job':
                return $q->whereNull('e.read_at');
            case 'stock-request':
                return $q->where('e.actor_id', '!=', $u->id);
            case 'complaint':
                return $q->where('e.actor_id', '!=', $u->id)
                    ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('ra_complaint_notification_reads as m')
                        ->whereColumn('m.ra_customer_complaint_event_id', 'e.id')->where('m.user_id', $u->id));
        }
        return $q;
    }
}
