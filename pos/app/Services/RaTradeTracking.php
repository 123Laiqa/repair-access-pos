<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Retail <-> trade tracking (18 Dec 2026), behind RA_TRADE_TRACKING_ENABLED (off by default).
 *
 * One board per shop with two sides:
 *  - Buying: trade repair jobs this shop sent and trade orders (parts, accessories, devices) it placed.
 *  - Selling: trade repair jobs this shop received as a provider and trade orders it received as a trader.
 * Each row shows the stage it has reached, the other shop and the latest update, and opens the job or order.
 *
 * Also here: delivery stages for accepted trade orders (packed, dispatched with courier and tracking number,
 * delivered), trade job tracking details (IMEI, courier, tracking number, link to the sending shop's own
 * repair ticket), the customer update from a trade job (writes the linked repair's status through the same
 * repair event row staff create, so the shop's existing customer status-email rules apply unchanged), and
 * alerts on warranty, quality and dispute cases. Nothing here takes payment or moves stock.
 */
final class RaTradeTracking
{
    public const JOB_STAGES = ['sent' => 'Sent', 'accepted' => 'Accepted', 'repairing' => 'In repair', 'returning' => 'Ready to return', 'completed' => 'Completed'];
    public const ORDER_STAGES = ['sent' => 'Sent', 'accepted' => 'Accepted', 'packed' => 'Packed', 'dispatched' => 'Dispatched', 'delivered' => 'Delivered'];
    public const NEXT_ORDER_STAGE = [null => 'packed', 'packed' => 'dispatched', 'dispatched' => 'delivered'];
    public const TYPES = ['repair' => 'Repairs', 'part' => 'Parts', 'accessory' => 'Accessories', 'device' => 'Devices'];
    /** Retail repair status offered for each trade job status when updating the customer. */
    public const CUSTOMER_STATUS = ['accepted' => 'diagnosing', 'diagnosing' => 'diagnosing', 'in_progress' => 'in_progress',
        'ready_to_return' => 'in_progress', 'completed' => 'ready'];
    public const RETAIL_STATUSES = ['pending', 'diagnosing', 'waiting_approval', 'waiting_parts', 'in_progress', 'ready', 'completed', 'cancelled'];

    public static function enabled(): bool
    {
        return (bool) config('ra_trade_tracking.enabled') && Schema::hasTable('ra_trade_order_events')
            && Schema::hasColumn('ra_trade_jobs', 'retail_repair_id');
    }

    public static function ordersInstalled(): bool
    {
        return Schema::hasTable('ra_trade_orders') && Schema::hasColumn('ra_trade_orders', 'fulfilment_status');
    }

    /** Trade provider applications owned by this shop (how a shop receives trade jobs). */
    public static function providerIds(int $shop): array
    {
        return DB::table('ra_trade_provider_applications')->where('ra_shop_id', $shop)->where('status', 'approved')->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    public static function jobStage(string $status): ?string
    {
        return match ($status) {
            'awaiting_provider', 'awaiting_quote', 'quote_sent', 'quote_rejected', 'approved', 'requested' => 'sent',
            'accepted' => 'accepted',
            'diagnosing', 'in_progress' => 'repairing',
            'ready_to_return' => 'returning',
            'completed' => 'completed',
            default => null,   // cancelled
        };
    }

    public static function orderStage(object $o): ?string
    {
        if ($o->status === 'requested') return 'sent';
        if ($o->status !== 'accepted') return null;   // rejected or cancelled
        return $o->fulfilment_status ?: 'accepted';
    }

    /**
     * Rows for one side of the board. $side: buying or selling. $type: all, repair, part, accessory, device.
     * $state: open (default), closed, all.
     */
    public static function board(int $shop, string $side, string $type = 'all', string $state = 'open', int $limit = 200): array
    {
        $rows = [];
        if ($type === 'all' || $type === 'repair') {
            $q = DB::table('ra_trade_jobs as j')->join('ra_trade_provider_applications as a', 'a.id', '=', 'j.provider_application_id')
                ->join('ra_shops as s', 's.id', '=', 'j.sender_shop_id')
                ->select('j.*', 'a.business_name as provider_name', 's.name as sender_name');
            if ($side === 'buying') $q->where('j.sender_shop_id', $shop);
            else $q->whereIn('j.provider_application_id', self::providerIds($shop) ?: [-1]);
            if ($state === 'open') $q->whereNotIn('j.status', ['completed', 'cancelled']);
            elseif ($state === 'closed') $q->whereIn('j.status', ['completed', 'cancelled']);
            $jobs = $q->orderByDesc('j.updated_at')->limit($limit)->get();
            $last = DB::table('ra_trade_job_events')->whereIn('job_id', $jobs->pluck('id')->all() ?: [0])
                ->orderBy('id')->get()->keyBy('job_id');
            foreach ($jobs as $j) {
                $e = $last->get($j->id);
                $rows[] = ['kind' => 'repair', 'type' => 'Repair', 'id' => (int) $j->id, 'ref' => 'Job #'.$j->id,
                    'other' => $side === 'buying' ? $j->provider_name : $j->sender_name,
                    'what' => trim($j->device_type.' — '.$j->repair_name), 'status' => ucwords(str_replace('_', ' ', $j->status)),
                    'stage' => self::jobStage($j->status), 'stages' => self::JOB_STAGES, 'closed' => in_array($j->status, ['completed', 'cancelled'], true),
                    'tracking' => $j->tracking_number ? trim(($j->courier ? $j->courier.' ' : '').$j->tracking_number) : null,
                    'latest' => $e ? ($e->note ?: ucwords(str_replace('_', ' ', $e->kind))) : null,
                    'updated_at' => (string) $j->updated_at, 'url' => route('ra.trade.jobs.show', $j->id)];
            }
        }
        if ($type !== 'repair' && self::ordersInstalled()) {
            $q = DB::table('ra_trade_orders as o')->join('ra_shops as b', 'b.id', '=', 'o.buyer_shop_id')->join('ra_shops as t', 't.id', '=', 'o.trader_shop_id')
                ->select('o.*', 'b.name as buyer_name', 't.name as trader_name')
                ->where($side === 'buying' ? 'o.buyer_shop_id' : 'o.trader_shop_id', $shop);
            if ($state === 'open') $q->where(fn ($x) => $x->where('o.status', 'requested')->orWhere(fn ($y) => $y->where('o.status', 'accepted')->where(fn ($z) => $z->whereNull('o.fulfilment_status')->orWhere('o.fulfilment_status', '!=', 'delivered'))));
            elseif ($state === 'closed') $q->where(fn ($x) => $x->whereIn('o.status', ['rejected', 'cancelled'])->orWhere('o.fulfilment_status', 'delivered'));
            if ($type !== 'all') $q->whereExists(fn ($x) => $x->selectRaw('1')->from('ra_trade_order_lines as l')->whereColumn('l.trade_order_id', 'o.id')->where('l.line', $type));
            $orders = $q->orderByDesc('o.updated_at')->limit($limit)->get();
            $lines = DB::table('ra_trade_order_lines')->whereIn('trade_order_id', $orders->pluck('id')->all() ?: [0])->get()->groupBy('trade_order_id');
            $events = DB::table('ra_trade_order_events')->whereIn('trade_order_id', $orders->pluck('id')->all() ?: [0])->orderBy('id')->get()->keyBy('trade_order_id');
            foreach ($orders as $o) {
                $ls = $lines->get($o->id, collect());
                $kinds = $ls->pluck('line')->unique()->values()->all();
                $label = count($kinds) === 1 ? (self::TYPES[$kinds[0]] ?? 'Order') : 'Mixed order';
                $e = $events->get($o->id);
                $stage = self::orderStage($o);
                $rows[] = ['kind' => 'order', 'type' => $label, 'id' => (int) $o->id, 'ref' => 'Order #'.$o->id,
                    'other' => $side === 'buying' ? $o->trader_name : $o->buyer_name,
                    'what' => $ls->count().' line'.($ls->count() === 1 ? '' : 's').' · £'.number_format($o->total_pence / 100, 2),
                    'status' => $stage ? self::ORDER_STAGES[$stage] : RaTradeBuying::STATUSES[$o->status] ?? ucfirst($o->status),
                    'stage' => $stage, 'stages' => self::ORDER_STAGES, 'closed' => $stage === null || $stage === 'delivered',
                    'tracking' => $o->tracking_number ? trim(($o->courier ? $o->courier.' ' : '').$o->tracking_number) : null,
                    'latest' => $e ? ($e->note ?: self::ORDER_STAGES[$e->stage] ?? null) : ($o->trader_note ?: $o->buyer_note),
                    'updated_at' => (string) $o->updated_at, 'url' => route('ra.trade.tracking.order', $o->id)];
            }
        }
        usort($rows, fn ($a, $b) => strcmp($b['updated_at'], $a['updated_at']));
        return $rows;
    }

    /** Counts for the board header: open items on each side. */
    public static function counts(int $shop): array
    {
        return ['buying' => count(self::board($shop, 'buying')), 'selling' => count(self::board($shop, 'selling'))];
    }

    /** The order with names, lines and a dated timeline, or 404 unless this shop is the buyer or the trader. */
    public static function order(int $shop, int $id): object
    {
        $o = DB::table('ra_trade_orders as o')->join('ra_shops as b', 'b.id', '=', 'o.buyer_shop_id')->join('ra_shops as t', 't.id', '=', 'o.trader_shop_id')
            ->where('o.id', $id)->where(fn ($q) => $q->where('o.buyer_shop_id', $shop)->orWhere('o.trader_shop_id', $shop))
            ->select('o.*', 'b.name as buyer_name', 't.name as trader_name')->first();
        abort_unless($o, 404);
        $o->lines = DB::table('ra_trade_order_lines')->where('trade_order_id', $id)->orderBy('id')->get();
        $timeline = RaTradeBuying::timeline($o);
        foreach (DB::table('ra_trade_order_events as e')->leftJoin('users as u', 'u.id', '=', 'e.actor_id')->where('e.trade_order_id', $id)
            ->orderBy('e.id')->select('e.*', 'u.name as actor_name')->get() as $e) {
            $what = (self::ORDER_STAGES[$e->stage] ?? ucfirst($e->stage)).($e->actor_name ? ' · '.$e->actor_name : '');
            if ($e->tracking_number) $what .= ' · '.trim(($e->courier ? $e->courier.' ' : '').$e->tracking_number);
            $timeline[] = ['at' => $e->created_at, 'what' => $what, 'note' => $e->note];
        }
        usort($timeline, fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));
        $o->timeline = $timeline;
        $o->stage = self::orderStage($o);
        $o->is_buyer = (int) $o->buyer_shop_id === $shop;
        $o->is_trader = (int) $o->trader_shop_id === $shop;
        return $o;
    }

    /**
     * Move an accepted order one delivery stage on. The trader packs and dispatches; either side may mark it
     * delivered once it was dispatched (the buyer confirms receipt).
     */
    public static function advanceOrder(int $shop, int $actor, int $id, array $d): object
    {
        return DB::transaction(function () use ($shop, $actor, $id, $d) {
            $o = DB::table('ra_trade_orders')->where('id', $id)->lockForUpdate()->first();
            abort_unless($o && ((int) $o->buyer_shop_id === $shop || (int) $o->trader_shop_id === $shop), 404);
            if ($o->status !== 'accepted') throw ValidationException::withMessages(['stage' => 'Only accepted orders have delivery stages.']);
            $next = self::NEXT_ORDER_STAGE[$o->fulfilment_status] ?? null;
            if (!$next || ($d['stage'] ?? null) !== $next) throw ValidationException::withMessages(['stage' => 'This order cannot move to that stage now.']);
            $isTrader = (int) $o->trader_shop_id === $shop;
            if (!$isTrader && $next !== 'delivered') throw ValidationException::withMessages(['stage' => 'Only the supplier can pack or dispatch this order.']);
            $courier = trim((string) ($d['courier'] ?? '')) ?: null;
            $tracking = trim((string) ($d['tracking_number'] ?? '')) ?: null;
            $set = ['fulfilment_status' => $next, 'updated_at' => now()];
            if ($next === 'dispatched') {
                $set['courier'] = $courier;
                $set['tracking_number'] = $tracking;
            }
            DB::table('ra_trade_orders')->where('id', $id)->update($set);
            DB::table('ra_trade_order_events')->insert(['trade_order_id' => $id, 'actor_id' => $actor, 'actor_shop_id' => $shop, 'stage' => $next,
                'note' => trim((string) ($d['note'] ?? '')) ?: null, 'courier' => $next === 'dispatched' ? $courier : null,
                'tracking_number' => $next === 'dispatched' ? $tracking : null, 'created_at' => now(), 'updated_at' => now()]);
            $other = $isTrader ? (int) $o->buyer_shop_id : (int) $o->trader_shop_id;
            $msg = 'Trade order #'.$id.' is now '.strtolower(self::ORDER_STAGES[$next]).'.';
            if ($next === 'dispatched' && $tracking) $msg .= ' Tracking: '.trim(($courier ? $courier.' ' : '').$tracking).'.';
            self::queueOrderMail($id, $other, 'Trade order #'.$id.' '.strtolower(self::ORDER_STAGES[$next]), $msg);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'trade_order.'.$next,
                'details' => json_encode(['order_id' => $id]), 'created_at' => now(), 'updated_at' => now()]);
            return DB::table('ra_trade_orders')->where('id', $id)->first();
        });
    }

    /** Active owner (and manager) emails of a shop, owner first. */
    public static function shopEmails(int $shop, bool $managers = false): array
    {
        $roles = $managers ? ['owner', 'manager'] : ['owner'];
        return DB::table('users')->where('ra_shop_id', $shop)->whereIn('ra_role', $roles)->where('ra_status', 'active')->whereNull('deleted_at')
            ->orderByRaw("case when ra_role = 'owner' then 0 else 1 end")->pluck('email')
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->values()->all();
    }

    private static function queueOrderMail(int $orderId, int $shop, string $subject, string $message): void
    {
        foreach (self::shopEmails($shop) as $email) {
            DB::table('ra_trade_order_mail_outbox')->insert(['trade_order_id' => $orderId, 'recipient_email' => $email, 'subject' => $subject,
                'body' => $message."\n\nSign in to Repair Access to view the trade order.", 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Extra recipient for trade job alerts to the sending shop: the person who sent the job, when it is not the owner. */
    public static function jobCreatorEmail(object $job): ?string
    {
        if (!self::enabled() || empty($job->created_by)) return null;
        $u = DB::table('users')->where('id', $job->created_by)->where('ra_shop_id', $job->sender_shop_id)->where('ra_status', 'active')->first();
        return $u && $u->ra_role !== 'owner' && filter_var($u->email, FILTER_VALIDATE_EMAIL) ? $u->email : null;
    }

    /** In-POS notification and queued email to the other party of a trade job (used for case alerts). */
    public static function jobAlert(object $job, string $party, string $title, string $message): void
    {
        DB::table('ra_trade_job_notifications')->insert(['job_id' => $job->id, 'recipient_shop_id' => $party === 'sender' ? (int) $job->sender_shop_id : null,
            'recipient_provider_application_id' => $party === 'provider' ? (int) $job->provider_application_id : null,
            'title' => $title, 'message' => $message, 'created_at' => now()]);
        $emails = [];
        if ($party === 'provider') {
            $emails[] = (string) (DB::table('ra_trade_provider_applications')->where('id', $job->provider_application_id)->value('contact_email') ?? '');
        } else {
            $emails = array_merge(self::shopEmails((int) $job->sender_shop_id), [self::jobCreatorEmail($job)]);
        }
        foreach (array_unique(array_filter($emails, fn ($e) => $e && filter_var($e, FILTER_VALIDATE_EMAIL))) as $email) {
            DB::table('ra_trade_mail_outbox')->insert(['job_id' => $job->id, 'recipient_email' => $email, 'subject' => $title,
                'body' => $message."\n\nSign in to Repair Access to view the trade job. Do not reply with customer details.",
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Alert the other party when a warranty, quality or dispute case is opened or changes status. */
    public static function caseAlert(object $job, int $actorShop, string $title, string $message): void
    {
        if (!self::enabled()) return;
        $party = (int) $job->sender_shop_id === $actorShop ? 'provider' : 'sender';
        self::jobAlert($job, $party, $title, $message);
    }

    /** The sending shop's open repair tickets it can link to a trade job. */
    public static function linkableRepairs(int $shop, int $limit = 100)
    {
        return DB::table('ra_repairs as r')->leftJoin('ra_customers as c', 'c.id', '=', 'r.ra_customer_id')->where('r.ra_shop_id', $shop)
            ->whereNotIn('r.status', ['collected', 'cancelled'])->orderByDesc('r.id')->limit($limit)
            ->select('r.id', 'r.device_brand', 'r.device_model', 'r.imei_serial', 'r.status', 'c.name as customer_name')->get();
    }

    /** Save IMEI, courier, tracking number (either party) and the repair link (sending shop only). */
    public static function saveJobDetails(object $job, bool $sender, int $actor, array $d): void
    {
        $set = ['updated_at' => now()];
        foreach (['imei', 'courier', 'tracking_number'] as $k) if (array_key_exists($k, $d)) $set[$k] = trim((string) $d[$k]) ?: null;
        if ($sender && array_key_exists('retail_repair_id', $d)) {
            $rid = $d['retail_repair_id'] ? (int) $d['retail_repair_id'] : null;
            if ($rid) {
                $r = DB::table('ra_repairs')->where('id', $rid)->where('ra_shop_id', $job->sender_shop_id)->first();
                if (!$r) throw ValidationException::withMessages(['retail_repair_id' => 'Choose one of your own repair tickets.']);
                if (empty($set['imei']) && empty($job->imei) && $r->imei_serial && preg_match('/^\d{14,16}$/', $r->imei_serial)) $set['imei'] = $r->imei_serial;
            }
            $set['retail_repair_id'] = $rid;
        }
        DB::transaction(function () use ($job, $actor, $set) {
            DB::table('ra_trade_jobs')->where('id', $job->id)->update($set);
            $changed = array_keys(array_diff_key($set, ['updated_at' => 1]));
            $note = 'Tracking details updated: '.implode(', ', array_map(fn ($k) => str_replace(['retail_repair_id', '_'], ['repair link', ' '], $k), $changed)).'.';
            DB::table('ra_trade_job_events')->insert(['job_id' => $job->id, 'actor_id' => $actor, 'kind' => 'tracking', 'from_status' => $job->status,
                'to_status' => $job->status, 'note' => $note, 'details' => json_encode(array_intersect_key($set, array_flip(['courier', 'tracking_number']))),
                'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /**
     * Update the end customer from a trade job: set the linked repair ticket's status and record a repair event,
     * exactly as a status change by staff does, so the shop's own customer status-email rules decide what is sent.
     */
    public static function updateCustomer(object $job, int $actor, array $d): void
    {
        if (!$job->retail_repair_id) throw ValidationException::withMessages(['status' => 'Link this trade job to your repair ticket first.']);
        if (!in_array($d['status'] ?? null, self::RETAIL_STATUSES, true)) throw ValidationException::withMessages(['status' => 'Choose a repair status.']);
        DB::transaction(function () use ($job, $actor, $d) {
            $r = DB::table('ra_repairs')->where('id', $job->retail_repair_id)->where('ra_shop_id', $job->sender_shop_id)->lockForUpdate()->first();
            abort_unless($r, 404);
            if ($r->status === $d['status']) throw ValidationException::withMessages(['status' => 'The repair already has that status.']);
            if (in_array($r->status, ['collected', 'cancelled'], true)) throw ValidationException::withMessages(['status' => 'This repair is closed.']);
            DB::table('ra_repairs')->where('id', $r->id)->update(['status' => $d['status'], 'updated_at' => now()]);
            DB::table('ra_repair_events')->insert(['ra_repair_id' => $r->id, 'user_id' => $actor, 'old_status' => $r->status, 'new_status' => $d['status'],
                'note' => trim((string) ($d['note'] ?? '')) ?: 'Update from trade job #'.$job->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_trade_jobs')->where('id', $job->id)->update(['customer_updated_at' => now()]);
            DB::table('ra_trade_job_events')->insert(['job_id' => $job->id, 'actor_id' => $actor, 'kind' => 'customer_update', 'from_status' => $job->status,
                'to_status' => $job->status, 'note' => 'Repair ticket #'.$r->id.' set to '.str_replace('_', ' ', $d['status']).' for the customer.',
                'details' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $job->sender_shop_id, 'action' => 'repair.status_changed',
                'details' => json_encode(['repair_id' => $r->id, 'from' => $r->status, 'to' => $d['status'], 'trade_job_id' => $job->id]), 'created_at' => now(), 'updated_at' => now()]);
        });
    }
}
