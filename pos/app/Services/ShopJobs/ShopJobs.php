<?php

namespace App\Services\ShopJobs;

use App\Models\RaBranch;
use App\Models\User;
use App\Services\AgentPro\EvaVoice;
use App\Services\RaEmailTemplates;
use App\Services\RaKeepFree;
use App\Services\RaPrivacyLock;
use App\Services\RaRepairAftercare;
use App\Services\Reports\RaShopDashboard;
use App\Services\RaSms;
use App\Services\RaStaffHours as H;
use App\Services\RaWebsiteSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Five set jobs in every Repair Agent plan (owner, 27 Dec 2026; RA_SHOP_JOBS_SHOPS, off). Every figure comes from the POS. The AI may
 * only suggest wording (JobWords) and never sees a customer. Every query here names one shop.
 */
final class ShopJobs
{
    public const JOBS = [
        'collect' => ['Collection reminders', 'Emails customers whose repair is ready and still in the shop, after 1, 7 and 30 days.'],
        'stock' => ['Low stock alerts', 'Tells you when an item falls to your level, with a list of what to reorder. It never orders.'],
        'summary' => ['Daily summary', 'At closing time: sales, repairs booked in and finished, repairs running late, and cash taken.'],
        'late' => ['Late repair messages', 'Finds repairs past their promised date and writes a message. Staff read it and tap Send.'],
        'reviews' => ['Review requests', 'After a repair is collected, asks the customer for a Google review with your own link.'],
    ];
    public const PLANS = ['agent-lite' => 'Eva Lite', 'agent-standard' => 'Eva Standard', 'agent-plus' => 'Eva Plus', 'agent-pro' => 'Eva Pro'];
    /** Jobs that write to customers, and the email template each one uses. The shop can change the words. */
    public const TEMPLATES = ['collect' => 'collection_reminder', 'late' => 'repair_delay', 'reviews' => 'review_request'];
    public const DAYS = [1, 7, 30];
    private const DONE = ['ready', 'completed', 'collected', 'cancelled'];
    private const TIERS = ['lite' => 'agent-lite', 'standard' => 'agent-standard', 'premium' => 'agent-plus', 'pro' => 'agent-pro', 'pro_plus' => 'agent-pro'];

    /* ---- Who may use what ---- */

    public static function live(): bool
    {
        return !in_array(trim((string) config('ra_shop_jobs.shops')), ['', '0'], true) && Schema::hasTable('ra_shop_job_runs');
    }

    public static function open(int $shop): bool
    {
        return self::live() && EvaVoice::named((string) config('ra_shop_jobs.shops'), $shop);
    }

    /** Plan => jobs it includes. A job is in every plan until Super Admin takes it out. */
    public static function inPlans(): array
    {
        $off = DB::table('ra_shop_job_plans')->where('enabled', false)->get()->map(fn ($r) => $r->plan.'|'.$r->job)->all();
        $out = [];
        foreach (self::PLANS as $p => $_) $out[$p] = array_values(array_filter(array_keys(self::JOBS), fn ($j) => !in_array("$p|$j", $off, true)));
        return $out;
    }

    /** The shop's Repair Agent plan, or null. */
    public static function plan(int $shop): ?string
    {
        if (Schema::hasTable('ra_marketing_plan_requests') && $k = DB::table('ra_marketing_plan_requests as q')->join('ra_marketing_plans as p', 'p.id', '=', 'q.plan_id')
            ->where('q.ra_shop_id', $shop)->where('q.status', 'subscribed')->whereIn('p.key', array_keys(self::PLANS))->orderByDesc('q.id')->value('p.key')) return $k;
        $tier = Schema::hasTable('ra_agent_pro_shops') ? DB::table('ra_agent_pro_shops')->where('ra_shop_id', $shop)->value('tier') : null;
        return self::TIERS[$tier] ?? null;
    }

    /** Jobs this shop may switch on. While Keep it free is on a shop needs no plan. */
    public static function allowed(int $shop): array
    {
        if (!self::open($shop)) return [];
        $in = self::inPlans(); $plan = self::plan($shop);
        if ($plan) return $in[$plan];
        return RaKeepFree::on() ? array_values(array_intersect(array_keys(self::JOBS), array_merge(...array_values($in)))) : [];
    }

    public static function allows(int $shop, string $job): bool
    {
        return in_array($job, self::allowed($shop), true);
    }

    /** Owners and managers set the jobs up. */
    public static function manages(?object $u): bool
    {
        return $u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true) && self::open((int) $u->ra_shop_id)
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists();
    }

    /** Anyone who works on repairs may read and send a delay message. */
    public static function repairs(?object $u): bool
    {
        return $u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager', 'cashier', 'technician', 'staff'], true) && self::on((int) $u->ra_shop_id, 'late')
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists();
    }

    /** Null for a normal shop. For a shop that is only trying the jobs out: its own address, or '' when it has none, and then nothing is sent. */
    public static function ownAddress(int $shop): ?string
    {
        if (!EvaVoice::named((string) config('ra_shop_jobs.own_address_shops'), $shop)) return null;
        $to = trim((string) DB::table('ra_shops')->where('id', $shop)->value('contact_email'));
        return filter_var($to, FILTER_VALIDATE_EMAIL) ? $to : '';
    }

    public const TRYING = 'You are trying this out, so it came to your own address. In a real shop the customer gets it.';

    /* ---- What the shop chose ---- */

    public static function job(int $shop, string $job): object
    {
        $r = DB::table('ra_shop_jobs')->where('ra_shop_id', $shop)->where('job', $job)->first();
        $set = (array) json_decode($r->settings ?? '', true);
        $j = (object) ['enabled' => (bool) ($r->enabled ?? false), 'enabled_at' => $r->enabled_at ?? null, 'state' => (array) json_decode($r->state ?? '', true),
            'settings' => $set + match ($job) { 'collect' => ['days' => self::DAYS, 'channel' => 'email'], 'stock' => ['level' => 0], 'summary' => ['time' => null], default => [] }];
        // Review requests keep their own settings page and rows, so a shop is never asked twice.
        if ($job === 'reviews') { $s = RaRepairAftercare::reviewSettings($shop); $j->enabled = (bool) $s->enabled; $j->enabled_at = $s->enabled_at; $j->settings = ['link' => $s->review_url, 'hours' => (int) $s->delay_hours]; }
        return $j;
    }

    public static function on(int $shop, string $job): bool
    {
        return self::allows($shop, $job) && self::job($shop, $job)->enabled;
    }

    /** Text messages need a real provider and are charged to the shop, so never while Keep it free is on. */
    public static function texts(): bool
    {
        return RaSms::available() && config('ra_customer_comms.sms_provider') === 'twilio' && !RaKeepFree::on();
    }

    public static function save(object $u, string $job, array $in): void
    {
        $shop = (int) $u->ra_shop_id; abort_unless(self::manages($u) && self::allows($shop, $job), 403);
        $on = !empty($in['enabled']);
        if ($job === 'reviews') {
            $was = RaRepairAftercare::reviewSettings($shop);
            DB::transaction(function () use ($shop, $on, $was, $in, $u) {
                RaRepairAftercare::saveReviewSettings($shop, ['enabled' => $on, 'channel' => $was->channel, 'delay_hours' => $in['hours'] ?? $was->delay_hours, 'review_url' => $in['link'] ?? null, 'trustpilot_bcc' => $was->trustpilot_bcc ?? null], (int) $u->id);
                $branch = (int) app(RaWebsiteSettings::class)->mainBranchId($shop);
                if ($on && !RaRepairAftercare::reviewUrl($shop, $branch)) throw ValidationException::withMessages(['link' => 'Add your Google review link first.']);
            });
            return;
        }
        $set = match ($job) {
            'collect' => ['days' => array_values(array_intersect(self::DAYS, array_map('intval', (array) ($in['days'] ?? [])))), 'channel' => ($in['channel'] ?? '') === 'sms' && self::texts() ? 'sms' : 'email'],
            'stock' => ['level' => max(0, min(1000, (int) ($in['level'] ?? 0)))],
            'summary' => ['time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($in['time'] ?? '')) ? $in['time'] : null],
            default => [],
        };
        if ($job === 'collect' && $on && !$set['days']) throw ValidationException::withMessages(['days' => 'Choose at least one day.']);
        $was = self::job($shop, $job);
        DB::table('ra_shop_jobs')->updateOrInsert(['ra_shop_id' => $shop, 'job' => $job], ['enabled' => $on, 'enabled_at' => $on ? ($was->enabled ? $was->enabled_at : now()) : null,
            'settings' => json_encode($set), 'updated_by' => $u->id, 'updated_at' => now(), 'created_at' => now()] + ($on && !$was->enabled ? ['state' => null] : []));
        self::log($shop, (int) $u->id, 'shop_jobs.saved', ['job' => $job, 'on' => $on] + $set);
    }

    /* ---- The background run, every ten minutes ---- */

    /** @return array<string, int> how many things each job did */
    public static function run(): array
    {
        $n = array_fill_keys(array_keys(self::JOBS), 0);
        if (!self::live()) return $n;
        $shut = RaPrivacyLock::lockedShops(); // a shut shop does nothing until it opens again
        foreach (DB::table('ra_shop_jobs as j')->join('ra_shops as s', 's.id', '=', 'j.ra_shop_id')->where('s.status', 'approved')->where('j.enabled', true)->whereNotIn('s.id', $shut)->orderBy('s.id')->get(['s.id', 'j.job']) as $r) {
            $shop = (int) $r->id;
            if (!self::on($shop, $r->job)) continue;
            try {
                $n[$r->job] += match ($r->job) { 'collect' => self::collect($shop), 'stock' => self::stock($shop), 'summary' => self::summary($shop), 'late' => self::late($shop), default => 0 };
            } catch (\Throwable $e) {
                report(new \RuntimeException("Shop job {$r->job} failed for shop {$shop} (".class_basename($e).')')); // one shop's trouble never stops the next shop
            }
        }
        $n['reviews'] = RaRepairAftercare::queueReviews(); RaRepairAftercare::sendDue();
        return $n;
    }

    /** Ready and not collected: a reminder on each chosen day, counted from when it was marked ready. */
    private static function collect(int $shop): int
    {
        $hour = (int) CarbonImmutable::now(H::TZ)->format('G');
        if ($hour < (int) config('ra_shop_jobs.from_hour') || $hour >= (int) config('ra_shop_jobs.to_hour')) return 0;
        $j = self::job($shop, 'collect'); $n = 0;
        $rows = DB::table('ra_repairs as r')->join('ra_repair_events as e', fn ($q) => $q->on('e.ra_repair_id', '=', 'r.id')->where('e.new_status', 'ready'))
            ->where('r.ra_shop_id', $shop)->where('r.status', 'ready')->groupBy('r.id')->havingRaw('MAX(e.created_at) >= ?', [now()->subDays(max(self::DAYS) + 4)])
            ->selectRaw('r.id, MAX(e.created_at) as ready_at, MAX(e.id) as event')->orderBy('r.id')->limit(1000)->get();
        foreach ($rows as $row) foreach ($j->settings['days'] as $day) {
            $at = CarbonImmutable::parse($row->ready_at)->addDays($day);
            // Only days that fall after the job was switched on, and never a pile of old ones.
            if ($at->isFuture() || $at->lt(now()->subDays(3)) || $at->lt(CarbonImmutable::parse($j->enabled_at))) continue;
            $r = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $row->id)->first();
            if ($id = self::claim($shop, 'collect', "{$row->id}:{$row->event}:{$day}", $r, $j->settings['channel'])) $n += self::deliver($id) ? 1 : 0;
        }
        return $n;
    }

    /** Products at or under their level, whole shop, by branch. One alert when something new joins the list. */
    private static function stock(int $shop): int
    {
        $rows = self::low($shop); $keys = $rows->map(fn ($r) => $r->ra_branch_id.'-'.$r->id)->all();
        $j = self::job($shop, 'stock'); $new = array_diff($keys, $j->state['ids'] ?? []);
        $today = CarbonImmutable::now(H::TZ)->toDateString();
        // At most one a day: what turns up later today waits for tomorrow's.
        if ($new && ($j->state['on'] ?? null) === $today) return 0;
        DB::table('ra_shop_jobs')->where('ra_shop_id', $shop)->where('job', 'stock')->update(['state' => json_encode(['ids' => $keys, 'on' => $new ? $today : ($j->state['on'] ?? null)])]);
        if (!$new) return 0;
        $many = $rows->pluck('branch')->unique()->count() > 1;
        $line = fn ($r) => ($many ? $r->branch.': ' : '').$r->name.($r->sku ? " ({$r->sku})" : '').". {$r->n} left, your level is {$r->least}.".($r->suggest ? " Order {$r->suggest}." : '').($r->coming ? " {$r->coming} already on order." : '');
        $c = count($new); $title = $c === 1 ? '1 item is running low' : "$c items are running low";
        $more = max(0, $rows->count() - 60);
        return self::tell($shop, 'stock', $today, $title, "Nothing has been ordered. This list is only a suggestion.\n\n".$rows->take(60)->map(fn ($r) => '- '.$line($r))->implode("\n").($more ? "\n\nAnd $more more." : ''));
    }

    public static function low(int $shop): \Illuminate\Support\Collection
    {
        $level = (int) self::job($shop, 'stock')->settings['level'];
        $rows = DB::table('ra_products as p')->join('ra_branches as b', fn ($q) => $q->where('b.ra_shop_id', $shop)->where('b.is_active', 1)->whereNull('b.deleted_at'))
            ->leftJoin('ra_stocks as s', fn ($q) => $q->on('s.ra_product_id', '=', 'p.id')->on('s.ra_branch_id', '=', 'b.id'))
            ->leftJoin('ra_stock_thresholds as t', fn ($q) => $q->on('t.ra_product_id', '=', 'p.id')->on('t.ra_branch_id', '=', 'b.id'))
            ->where('p.ra_shop_id', $shop)->where('p.is_active', 1)
            // The item's own level first. The shop's one level is for items it has stocked and given no level.
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('t.minimum_quantity', '>', 0)->whereRaw('COALESCE(s.quantity,0) <= t.minimum_quantity'))
                ->when($level, fn ($q) => $q->orWhere(fn ($q) => $q->whereRaw('COALESCE(t.minimum_quantity,0) = 0')->whereNotNull('s.id')->where('s.quantity', '<=', $level))))
            ->orderByRaw('COALESCE(s.quantity,0)')->orderBy('p.name')->limit(500)
            ->selectRaw('p.id, p.name, p.sku, b.id as ra_branch_id, b.name as branch, COALESCE(s.quantity,0) as n, COALESCE(t.minimum_quantity,0) as least')->get();
        $open = $rows->isEmpty() ? collect() : DB::table('ra_purchase_order_lines as l')->join('ra_purchase_orders as o', 'o.id', '=', 'l.ra_purchase_order_id')->where('o.ra_shop_id', $shop)->whereNotIn('o.status', ['draft', 'cancelled', 'received', 'closed'])
            ->whereIn('l.ra_product_id', $rows->pluck('id'))->get(['l.id', 'l.ra_product_id', 'l.quantity', 'o.ra_branch_id']);
        $got = $open->isEmpty() ? collect() : DB::table('ra_goods_receipts')->where('ra_shop_id', $shop)->whereIn('ra_purchase_order_line_id', $open->pluck('id'))->groupBy('ra_purchase_order_line_id')->selectRaw('ra_purchase_order_line_id as id, SUM(quantity) as n')->pluck('n', 'id');
        return $rows->each(function ($r) use ($open, $got, $level) {
            $r->least = (int) $r->least ?: $level;
            $r->coming = (int) $open->where('ra_product_id', $r->id)->where('ra_branch_id', $r->ra_branch_id)->sum(fn ($l) => max(0, $l->quantity - (int) ($got[$l->id] ?? 0)));
            $r->suggest = max(0, 2 * $r->least - (int) $r->n - $r->coming);
        });
    }

    /** When today's summary is due: the shop's own time, else the last branch to close. Null on a day the shop is shut. */
    public static function closing(int $shop, ?CarbonImmutable $now = null): ?CarbonImmutable
    {
        $now ??= CarbonImmutable::now(H::TZ);
        if ($t = self::job($shop, 'summary')->settings['time']) return $now->setTimeFromTimeString($t);
        $hours = DB::table('ra_branch_hours as h')->join('ra_branches as b', 'b.id', '=', 'h.ra_branch_id')->where('b.ra_shop_id', $shop)->where('b.is_active', 1)->whereNull('b.deleted_at')->get(['h.weekday', 'h.closed', 'h.closes']);
        // Hours saved but every day shut means nobody filled them in.
        if ($hours->every(fn ($h) => $h->closed || !$h->closes)) return $now->setTimeFromTimeString((string) config('ra_shop_jobs.closing'));
        $t = $hours->filter(fn ($h) => (int) $h->weekday === $now->isoWeekday() && !$h->closed && $h->closes)->max('closes');
        return $t ? $now->setTimeFromTimeString($t) : null;
    }

    private static function summary(int $shop): int
    {
        $now = CarbonImmutable::now(H::TZ); $at = self::closing($shop, $now);
        if (!$at || $now->lt($at) || $now->gte($at->addHours(3)) || $at->lt(CarbonImmutable::parse(self::job($shop, 'summary')->enabled_at))) return 0;
        $day = $at->toDateString();
        if (DB::table('ra_shop_job_runs')->where('ra_shop_id', $shop)->where('job', 'summary')->where('ref', $day)->exists()) return 0;
        $f = self::figures($shop, $day); $gbp = fn (int $p) => ($p < 0 ? '-' : '').'£'.number_format(abs($p) / 100, 2);
        $lines = ['Sales: '.$gbp($f['sales']), 'Repairs booked in: '.$f['booked'], 'Repairs finished: '.$f['finished'], 'Repairs running late: '.$f['late'], 'Cash taken: '.$gbp($f['cash'])];
        $words = JobWords::summary($shop, $lines);
        return self::tell($shop, 'summary', $day, 'Your day: '.$at->format('l j F'), ($words ? $words."\n\n" : '').implode("\n", array_map(fn ($l) => '- '.$l, $lines)));
    }

    /** @return array{sales: int, booked: int, finished: int, late: int, cash: int} */
    public static function figures(int $shop, string $day): array
    {
        $a = app(RaShopDashboard::class)->actuals($shop, $day, $day, null); [$from, $to] = H::range($day, $day);
        $in = DB::table('ra_payments as y')->join('ra_sales as s', 's.id', '=', 'y.ra_sale_id')->where('s.ra_shop_id', $shop)->where('s.status', 'completed')->where('y.method', 'cash')->where('y.created_at', '>=', $from)->where('y.created_at', '<', $to)->sum('y.amount_pence');
        $out = DB::table('ra_sale_refunds')->where('ra_shop_id', $shop)->where('status', 'completed')->where('method', 'cash')->where('completed_at', '>=', $from)->where('completed_at', '<', $to)->sum('amount_pence');
        return ['sales' => (int) $a['sales'], 'booked' => (int) $a['repairs_in'], 'finished' => (int) $a['repairs_done'], 'late' => self::overdue($shop, $day)->count(), 'cash' => (int) $in - (int) $out];
    }

    private static function overdue(int $shop, string $today)
    {
        return DB::table('ra_repairs as r')->where('r.ra_shop_id', $shop)->whereNotNull('r.due_date')->whereDate('r.due_date', '<', $today)->whereNotIn('r.status', self::DONE);
    }

    /** Past the promised date: a draft for each, and one line in the bell. Nothing goes to a customer until a person taps Send. */
    private static function late(int $shop): int
    {
        $today = CarbonImmutable::now(H::TZ)->toDateString(); $n = 0;
        $rows = self::overdue($shop, $today)->whereDate('r.due_date', '>=', CarbonImmutable::parse($today)->subDays(60)->toDateString())->orderBy('r.due_date')->limit(300)->get(['r.*']);
        $live = $rows->map(fn ($r) => self::lateRef($r))->all();
        // Finished, cancelled or given a new date: that draft is not needed any more.
        foreach (DB::table('ra_shop_job_runs')->where('ra_shop_id', $shop)->where('job', 'late')->where('status', 'draft')->get(['id', 'ref']) as $d) {
            if (!in_array($d->ref, $live, true)) DB::table('ra_shop_job_runs')->where('id', $d->id)->where('status', 'draft')->update(['status' => 'skipped', 'reason' => 'no_longer_late', 'updated_at' => now()]);
        }
        foreach ($rows as $r) if (self::claim($shop, 'late', self::lateRef($r), $r, 'email', 'draft')) $n++;
        if ($n) self::bell($shop, ['owner', 'manager', 'technician', 'staff'], 'late', now()->format('YmdHi'), $n === 1 ? '1 repair is late' : "$n repairs are late", 'A message to the customer is written. Read it and tap Send.', '/pos/shop-jobs/late');
        return $n;
    }

    private static function lateRef(object $r): string
    {
        return $r->id.':'.substr((string) $r->due_date, 0, 10);
    }

    /* ---- Messages to customers ---- */

    /** One row for each message, made before it is sent, so two runs can never send it twice. */
    private static function claim(int $shop, string $job, string $ref, object $r, string $channel, string $status = 'sending'): ?int
    {
        $row = ['ra_shop_id' => $shop, 'job' => $job, 'ref' => $ref];
        if (!DB::table('ra_shop_job_runs')->insertOrIgnore($row + ['ra_branch_id' => $r->ra_branch_id, 'ra_repair_id' => $r->id, 'ra_customer_id' => $r->ra_customer_id, 'status' => $status, 'channel' => $channel, 'created_at' => now(), 'updated_at' => now()])) return null;
        return (int) DB::table('ra_shop_job_runs')->where($row)->value('id');
    }

    /** The shop's own copy of the template, or ours. */
    public static function template(int $shop, string $job): array
    {
        $own = DB::table('ra_email_templates')->where('ra_shop_id', $shop)->where('base_key', self::TEMPLATES[$job])->orderByDesc('id')->value('id');
        return app(RaEmailTemplates::class)->find($shop, $own ? 'shop:'.$own : 'platform:'.self::TEMPLATES[$job]);
    }

    /** What the POS fills in for one repair. */
    public static function values(int $shop, object $repair, ?object $customer): array
    {
        $b = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('id', $repair->ra_branch_id)->first();
        $name = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        $address = implode(', ', array_filter([$b?->address, $b?->city, $b?->postcode]));
        return ['customer_name' => explode(' ', trim((string) $customer?->name))[0] ?: 'there', 'shop_name' => $name, 'branch_name' => (string) $b?->name, 'branch_phone' => (string) $b?->phone, 'branch_email' => (string) $b?->email,
            'branch_address' => $address, 'device' => trim($repair->device_brand.' '.$repair->device_model) ?: 'device', 'repair' => (string) $repair->fault, 'ticket_ref' => 'RA-R'.$repair->id,
            'signature' => implode("\n", array_filter([$name, $address, $b?->phone, $b?->email])), 'opening_hours' => RaEmailTemplates::shopValues($shop)['opening_hours'] ?? ''];
    }

    /** @return array{subject: string, text: string, html: string} */
    public static function letter(int $shop, string $job, object $repair, ?object $customer): array
    {
        return RaEmailTemplates::render(self::template($shop, $job), self::values($shop, $repair, $customer), 'blank', '', $shop);
    }

    /** Sends one claimed row. Everything is looked at again first. */
    private static function deliver(int $id, ?string $text = null, ?int $by = null): bool
    {
        $q = DB::table('ra_shop_job_runs')->where('id', $id)->first(); $shop = (int) $q->ra_shop_id;
        $end = function (string $status, ?string $why = null, array $more = []) use ($id) { DB::table('ra_shop_job_runs')->where('id', $id)->update(['status' => $status, 'reason' => $why, 'updated_at' => now()] + $more); return $status === 'sent'; };
        $r = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $q->ra_repair_id)->first();
        $c = $r ? DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $r->ra_customer_id)->first() : null;
        if (!$r || ($q->job === 'collect' ? $r->status !== 'ready' : in_array($r->status, self::DONE, true))) return $end('skipped', 'repair_moved_on');
        if (!$c || $c->erased_at) return $end('skipped', 'customer_erased');
        $m = self::letter($shop, $q->job, $r, $c); $name = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        if ($text !== null) { $m['text'] = $text; $m['html'] = RaEmailTemplates::layout('<p>'.nl2br(e($text), false).'</p>', $name); }
        $own = self::ownAddress($shop);
        if ($q->channel === 'sms' && $own === null) {
            $pref = Schema::hasTable('ra_sms_preferences') ? DB::table('ra_sms_preferences')->where('ra_repair_id', $r->id)->where('enabled', true)->first() : null; $to = RaSms::e164($c->phone);
            if (!self::texts() || !$pref || !$to || $pref->phone_e164 !== $to) return $end('skipped', 'no_sms_consent');
            $body = "$name: your ".self::values($shop, $r, $c)['device'].' is ready to collect. Reply STOP to opt out.';
            DB::table('ra_sms_outbox')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $r->ra_branch_id, 'ra_repair_id' => $r->id, 'ra_customer_id' => $c->id, 'to_e164' => $to, 'body' => $body, 'segments' => RaSms::segments($body), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            return $end('sent', null, ['body' => $body, 'sent_at' => now()]);
        }
        $to = $own ?? (string) $c->email;
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return $end('skipped', 'no_email');
        $reply = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('id', $r->ra_branch_id)->value('email');
        try {
            self::mail($to, ($own === null ? '' : 'Test: ').$m['subject'], $own === null ? $m['html'] : '<p>'.e(self::TRYING).'</p>'.$m['html'], ($own === null ? '' : self::TRYING."\n\n").$m['text'], $name, $reply);
        } catch (\Throwable $e) {
            report(new \RuntimeException("Shop job message $id was not sent (".class_basename($e).')'));
            return $end('failed', 'mail_server');
        }
        return $end('sent', null, ['subject' => mb_substr($m['subject'], 0, 250), 'body' => $m['text'], 'sent_by' => $by, 'sent_at' => now()]);
    }

    public static function mail(string $to, string $subject, string $html, string $text, string $from, ?string $reply = null): void
    {
        Mail::html($html, function ($m) use ($to, $subject, $text, $from, $reply) {
            $m->to($to)->subject($subject)->from((string) config('mail.from.address'), $from);
            if ($reply && filter_var($reply, FILTER_VALIDATE_EMAIL)) $m->replyTo($reply, $from);
            $m->getSymfonyMessage()->text($text);
        });
    }

    /* ---- Late repairs: the drafts staff see ---- */

    public static function drafts(User $u): \Illuminate\Support\Collection
    {
        $shop = (int) $u->ra_shop_id;
        return DB::table('ra_shop_job_runs')->where('ra_shop_id', $shop)->where('job', 'late')->where('status', 'draft')->whereIn('ra_branch_id', RaBranch::availableTo($u)->pluck('id'))->orderBy('id')->limit(100)->get()->map(function ($d) use ($shop) {
            $d->repair = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $d->ra_repair_id)->first();
            $d->customer = $d->repair ? DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $d->repair->ra_customer_id)->first() : null;
            $d->text = $d->repair ? self::letter($shop, 'late', $d->repair, $d->customer)['text'] : '';
            return $d;
        })->filter(fn ($d) => $d->repair)->values();
    }

    /** A person tapped Send (or Not needed). A new promised date is saved on the repair and told to the customer. */
    public static function answer(User $u, int $id, bool $send, string $text = '', ?string $date = null): bool
    {
        abort_unless(self::repairs($u), 403); $shop = (int) $u->ra_shop_id;
        $d = DB::table('ra_shop_job_runs')->where('ra_shop_id', $shop)->where('job', 'late')->where('id', $id)->whereIn('ra_branch_id', RaBranch::availableTo($u)->pluck('id'))->first();
        abort_unless($d, 404);
        if (!DB::table('ra_shop_job_runs')->where('id', $id)->where('status', 'draft')->update(['status' => $send ? 'sending' : 'skipped', 'reason' => $send ? null : 'not_needed', 'sent_by' => $u->id, 'updated_at' => now()])) throw ValidationException::withMessages(['text' => 'That message was already dealt with.']);
        if (!$send) return false;
        if ($date) $text = trim($text)."\n\nWe now expect it to be ready on ".CarbonImmutable::parse($date)->format('l j F').'.';
        $ok = self::deliver($id, trim($text), (int) $u->id);
        // The date changes only when the customer was told it.
        if ($ok && $date) DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $d->ra_repair_id)->update(['due_date' => $date, 'updated_at' => now()]);
        self::log($shop, (int) $u->id, 'shop_jobs.late_answered', ['run_id' => $id, 'repair_id' => $d->ra_repair_id, 'sent' => $ok, 'new_date' => $ok ? $date : null]);
        return $ok;
    }

    /* ---- Telling the shop ---- */

    /** The bell for owners and managers, and an email to the owner. */
    private static function tell(int $shop, string $job, string $ref, string $title, string $body): int
    {
        if (!DB::table('ra_shop_job_runs')->insertOrIgnore(['ra_shop_id' => $shop, 'job' => $job, 'ref' => $ref, 'status' => 'sent', 'channel' => 'email', 'subject' => $title, 'body' => $body, 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now()])) return 0;
        $id = DB::table('ra_shop_job_runs')->where('ra_shop_id', $shop)->where('job', $job)->where('ref', $ref)->value('id');
        self::bell($shop, ['owner', 'manager'], $job, $ref, $title, 'Tap to read it.', '/pos/shop-jobs/'.$id);
        $html = RaEmailTemplates::layout('<p>'.nl2br(e($body), false).'</p>', $title);
        $own = self::ownAddress($shop);
        foreach ($own === null ? User::query()->where('ra_shop_id', $shop)->where('ra_status', 'active')->where('ra_role', 'owner')->pluck('email') : [$own] as $to) {
            if (!filter_var((string) $to, FILTER_VALIDATE_EMAIL)) continue;
            try { self::mail($to, $title, $html, $body, 'Repair Access'); } catch (\Throwable $e) { report(new \RuntimeException("Shop job $job email to the owner was not sent (".class_basename($e).')')); }
        }
        return 1;
    }

    private static function bell(int $shop, array $roles, string $job, string $key, string $title, string $body, string $path): void
    {
        if (!Schema::hasTable('ra_user_notifications')) return;
        foreach (User::query()->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereIn('ra_role', $roles)->pluck('id') as $id) {
            DB::table('ra_user_notifications')->insertOrIgnore(['user_id' => $id, 'ra_shop_id' => $shop, 'kind' => 'shop-job', 'dedupe_key' => mb_substr("job-$job-$key", 0, 60), 'title' => $title, 'body' => $body, 'path' => $path, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public static function erase(int $customer): void
    {
        if (Schema::hasTable('ra_shop_job_runs')) DB::table('ra_shop_job_runs')->where('ra_customer_id', $customer)->update(['subject' => null, 'body' => null, 'status' => DB::raw("CASE WHEN status = 'draft' THEN 'skipped' ELSE status END"), 'updated_at' => now()]);
    }

    public static function log(?int $shop, int $user, string $action, array $d): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => $action, 'details' => json_encode($d), 'created_at' => now(), 'updated_at' => now()]);
    }
}
