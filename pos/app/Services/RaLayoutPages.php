<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaActiveBranch;
use App\Support\RaRepairSlug;
use App\Support\RaShopFeatures;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the second edition of the POS layouts shows on the first page, the repairs list and the till. Reads only, inside the branches (and, for a technician, the jobs) this person may see. */
final class RaLayoutPages
{
    public const DONE = ['completed', 'collected', 'cancelled'];
    /** Stage buttons: name, colour, statuses. */
    public const STAGES = [
        'booked' => ['Booked in', '#b26a00', ['pending', 'diagnosing']],
        'waiting' => ['Waiting', '#b3261e', ['waiting_approval', 'waiting_parts']],
        'repair' => ['In repair', '#283593', ['in_progress']],
        'ready' => ['Ready', '#1b6e3c', ['ready']],
    ];
    public const COLUMNS = ['job' => 'Job', 'customer' => 'Customer', 'device' => 'Device', 'fault' => 'Fault', 'stage' => 'Stage', 'staff' => 'Staff', 'branch' => 'Branch', 'due' => 'Due', 'price' => 'Price'];

    public static function counter(User $u): bool
    {
        return in_array($u->ra_role, ['owner', 'manager', 'cashier'], true);
    }

    private static function branches(User $u): array
    {
        return RaActiveBranch::allowed($u)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    public static function today(): string
    {
        return now('Europe/London')->toDateString();
    }

    public static function jobs(User $u): Builder
    {
        $q = DB::table('ra_repairs as r')->join('ra_customers as c', 'c.id', '=', 'r.ra_customer_id')->join('ra_branches as b', 'b.id', '=', 'r.ra_branch_id')
            ->leftJoin('users as t', 't.id', '=', 'r.assigned_to')->where('r.ra_shop_id', $u->ra_shop_id)->whereIn('r.ra_branch_id', self::branches($u))
            ->select('r.*', 'c.name as customer_name', 'b.name as branch_name', 't.name as staff_name');
        return $u->ra_role === 'technician' ? $q->where('r.assigned_to', $u->id) : $q;
    }

    public static function stage(Builder $q, string $stage, ?User $u = null): Builder
    {
        return match (true) {
            isset(self::STAGES[$stage]) => $q->whereIn('r.status', self::STAGES[$stage][2]),
            $stage === 'open' => $q->whereNotIn('r.status', self::DONE),
            $stage === 'late' => $q->whereNotIn('r.status', [...self::DONE, 'ready'])->whereNotNull('r.due_date')->whereDate('r.due_date', '<', self::today()),
            $stage === 'today' => $q->whereNotIn('r.status', [...self::DONE, 'ready'])->whereDate('r.due_date', self::today()),
            $stage === 'mine' && $u !== null => $q->whereNotIn('r.status', self::DONE)->where('r.assigned_to', $u->id),
            $stage === 'done' => $q->whereIn('r.status', self::DONE),
            default => $q,
        };
    }

    /** Counts for every stage button, in one query. */
    public static function counts(Builder $jobs, User $u): array
    {
        $n = array_fill_keys(['open', 'late', 'today', 'mine', 'booked', 'waiting', 'repair', 'ready', 'done', 'all'], 0) + ['money' => 0];
        $day = self::today();
        foreach ((clone $jobs)->select('r.status', 'r.assigned_to')->selectRaw('substr(r.due_date, 1, 10) as due, count(*) as n, sum(r.quote_pence) as money')->groupBy('r.status', 'r.assigned_to', DB::raw('substr(r.due_date, 1, 10)'))->get() as $x) {
            $n['all'] += $x->n;
            foreach (self::STAGES as $k => [, , $in]) if (in_array($x->status, $in, true)) $n[$k] += $x->n;
            if (in_array($x->status, self::DONE, true)) { $n['done'] += $x->n; continue; }
            $n['open'] += $x->n; $n['money'] += (int) $x->money;
            if ((int) $x->assigned_to === (int) $u->id) $n['mine'] += $x->n;
            if ($x->status !== 'ready' && $x->due) { if ($x->due < $day) $n['late'] += $x->n; elseif ($x->due === $day) $n['today'] += $x->n; }
        }
        return $n;
    }

    public static function stageName(string $status): string
    {
        return ['pending' => 'Booked in', 'diagnosing' => 'Checking', 'waiting_approval' => 'Waiting for a yes', 'waiting_parts' => 'Waiting for part', 'in_progress' => 'In repair', 'ready' => 'Ready',
            'completed' => 'Finished', 'collected' => 'Collected', 'cancelled' => 'Cancelled'][$status] ?? ucfirst(str_replace('_', ' ', $status));
    }

    /** Puts the words for its stage on each job: the shop's own status name where it uses its own. */
    public static function names(Collection $rows, int $shop, bool $tools): void
    {
        $all = $tools && $rows->isNotEmpty() ? Tickets\RaTicketTools::statuses($shop) : null;
        foreach ($rows as $r) {
            $own = $all && ($r->ra_ticket_status_id ?? null) ? Tickets\RaTicketTools::show($all, $r->status, (int) $r->ra_ticket_status_id) : null;
            $r->stage_name = $own->name ?? self::stageName($r->status);
        }
    }

    public static function colour(string $status): string
    {
        foreach (self::STAGES as [, $c, $in]) if (in_array($status, $in, true)) return $c;
        return '#4b5563';
    }

    /** @return array{0: string, 1: bool} words for the due day, and whether it is late */
    public static function due(object $r): array
    {
        if (!$r->due_date) return ['', false];
        $d = substr((string) $r->due_date, 0, 10); $day = self::today();
        $late = $d < $day && !in_array($r->status, [...self::DONE, 'ready'], true);
        $words = $d === $day ? 'Today' : ($d === now('Europe/London')->addDay()->toDateString() ? 'Tomorrow' : \Carbon\Carbon::parse($d)->format(substr($d, 0, 4) === substr($day, 0, 4) ? 'D j M' : 'j M Y'));
        return [($late ? 'Late: ' : '').$words, $late];
    }

    /** The day and time in the words of the Repair counter and Work list. @return array{0: string, 1: bool} */
    public static function when(object $r): array
    {
        if (in_array($r->status, [...self::DONE, 'ready'], true)) return [$r->status === 'ready' ? 'To collect' : self::stageName($r->status), false];
        [$words, $late] = self::due($r);
        if ($late) {
            $n = (int) round(\Carbon\Carbon::parse(substr((string) $r->due_date, 0, 10), 'UTC')->diffInDays(\Carbon\Carbon::parse(self::today(), 'UTC')));
            return [$n === 1 ? '1 day late' : "$n days late", true];
        }
        if ($words === '' || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', (string) ($r->due_time ?? ''), $m)) return [$words, false];
        $time = ((int) $m[1] % 12 ?: 12).($m[2] === '00' ? '' : ':'.$m[2]).((int) $m[1] < 12 ? ' AM' : ' PM');
        return [$words === 'Today' ? 'By '.$time : $words.', '.$time, false];
    }

    /** Booked, Parts, Repair, Ready: 0 to 3, or 4 once the job is finished. */
    public static function step(string $status): int
    {
        foreach (array_values(self::STAGES) as $i => [, , $in]) if (in_array($status, $in, true)) return $i;
        return 4;
    }

    /** Adds what is left to pay and the one button each job needs next. Nothing is worked out here that the till or the ticket does not already say. */
    public static function acts(Collection $rows, User $u): Collection
    {
        $f = RaShopFeatures::states((int) $u->ra_shop_id); $counter = self::counter($u);
        $tills = $counter && ($f['retail-checkout']['enabled'] ?? false) && Till\RaTillExtras::enabled((int) $u->ra_shop_id) && Schema::hasTable('ra_repair_sale_links');
        foreach ($rows as $r) {
            $priced = (int) $r->quote_pence > 0;
            $r->left = $tills && $priced ? Till\RaTillExtras::repairDue($r) : null;
            $r->paid = $r->left === 0;
            $r->act = match (true) {
                $r->status === 'ready' && $r->paid => 'hand',
                $r->status === 'ready' && $tills && Till\RaTillExtras::repairProblem($r) === null => 'pay',
                self::next($r->status) !== null => 'next',
                default => 'open',
            };
        }
        return $rows;
    }

    /** Ready to collect, late and due today: how many, and the first few of each. */
    private static function lanes(User $u): array
    {
        $n = self::counts(self::jobs($u), $u); $out = [];
        foreach (['ready' => 'Ready to collect', 'late' => 'Late', 'today' => 'Due today'] as $k => $name) {
            $rows = self::acts(self::stage(self::jobs($u), $k)->orderBy('r.due_date')->orderByRaw('case when r.due_time is null then 1 else 0 end')->orderBy('r.due_time')->orderBy('r.id')->limit(4)->get(), $u);
            $out[$k] = ['name' => $name, 'n' => $n[$k], 'rows' => $k === 'late' ? self::texts($rows, $u) : $rows];
        }
        return $out;
    }

    /** Where a message to each customer would open. Staff read it and send it themselves; nothing is sent from here. */
    public static function texts(Collection $rows, User $u): Collection
    {
        if (!self::counter($u) || $rows->isEmpty()) return $rows;
        $shop = (int) $u->ra_shop_id; $name = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        $cols = RaCustomerRecords::numbersAvailable() ? ['mobile', 'phone'] : ['phone'];
        $people = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereIn('id', $rows->pluck('ra_customer_id'))->get(array_merge(['id'], $cols))->keyBy('id');
        $number = WhatsApp\RaWhatsAppNumbers::number($shop);
        foreach ($rows as $r) {
            $to = null;
            foreach ($cols as $c) $to ??= RaSms::e164($people[$r->ra_customer_id]->{$c} ?? null);
            if (!$to) continue;
            $chat = $number && DB::table('ra_whatsapp_messages')->where('ra_shop_id', $shop)->where('phone_e164', $to)->where('direction', 'in')->where('created_at', '>', now()->subHours(24))->exists();
            $first = explode(' ', trim($r->customer_name))[0];
            $r->text = ['to' => $to, 'first' => $first, 'chat' => $chat ? route('ra.whatsapp.thread', $to) : null,
                'words' => "Hi $first, your {$r->device_brand} {$r->device_model} repair (job {$r->id}) is taking longer than we planned. We are sorry for the wait. We will message you as soon as it is ready. $name"];
        }
        return $rows;
    }

    /** The repairs this shop books most, by its own names. A shop with no bookings yet gets none. @return list<string> */
    public static function mostBooked(User $u): array
    {
        return DB::table('ra_repair_booking_lines')->where('ra_shop_id', $u->ra_shop_id)->whereIn('ra_branch_id', self::branches($u))->where('created_at', '>=', now()->subDays(180))
            ->groupBy('repair_name')->orderByRaw('count(*) desc')->orderBy('repair_name')->limit(5)->pluck('repair_name')->all();
    }

    public static function link(object $r): string
    {
        return route('ra.repairs.show', RaRepairSlug::key($r->id));
    }

    /** The next step a job can take from the list; handing over has its own checked page. */
    public static function next(string $status): ?array
    {
        return match ($status) {
            'pending', 'diagnosing', 'waiting_approval', 'waiting_parts' => ['in_progress', 'Start repair'],
            'in_progress' => ['ready', 'Move to Ready'],
            default => null,
        };
    }

    /** The job beside the list: money, last steps and this customer's other repairs. */
    public static function job(User $u, int $id): ?array
    {
        $r = self::jobs($u)->where('r.id', $id)->first();
        if (!$r) return null;
        $tills = Till\RaTillExtras::enabled((int) $u->ra_shop_id) && Schema::hasTable('ra_repair_sale_links') && self::counter($u);
        $past = self::jobs($u)->where('r.ra_customer_id', $r->ra_customer_id)->where('r.id', '!=', $r->id)->orderByDesc('r.id')->limit(5)->get();
        return ['r' => $r, 'past' => $past, 'jobs' => self::jobs($u)->where('r.ra_customer_id', $r->ra_customer_id)->count(),
            'spent' => self::counter($u) ? (int) DB::table('ra_sales')->where('ra_shop_id', $u->ra_shop_id)->whereIn('ra_branch_id', self::branches($u))->where('ra_customer_id', $r->ra_customer_id)->where('status', 'completed')->sum('total_pence') : null,
            'since' => substr((string) DB::table('ra_customers')->where('id', $r->ra_customer_id)->value('created_at'), 0, 4),
            'paid' => $tills ? Till\RaTillExtras::repairPaid($r) : null, 'pay' => $tills && Till\RaTillExtras::repairProblem($r) === null,
            'events' => DB::table('ra_repair_events')->where('ra_repair_id', $r->id)->orderByDesc('id')->limit(4)->get(['new_status', 'note', 'created_at'])];
    }

    /** Best sellers of the last 90 days, for the Popular buttons on the till. @return list<int> */
    public static function popular(int $shop, array $branches): array
    {
        return DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)
            ->where('s.status', 'completed')->where('s.created_at', '>=', now()->subDays(90))->groupBy('l.ra_product_id')->orderByRaw('sum(l.quantity) desc')->orderBy('l.ra_product_id')
            ->limit(24)->pluck('l.ra_product_id')->map(fn ($v) => (int) $v)->all();
    }

    /** The blocks a first page may show this person, each with its data. A block they may not see is left out. */
    public static function home(User $u, array $rows): array
    {
        $f = RaShopFeatures::states((int) $u->ra_shop_id); $on = fn (string $k) => $f[$k]['enabled'] ?? false;
        $repairs = $on('retail-repairs') && in_array($u->ra_role, ['owner', 'manager', 'cashier', 'technician'], true);
        $sells = self::counter($u) && $on('retail-checkout'); $boss = in_array($u->ra_role, ['owner', 'manager'], true);
        $may = ['buttons' => true, 'groups' => true, 'find' => true, 'counts' => $repairs || $sells, 'jobs' => $repairs, 'fixing' => $repairs, 'lanes' => $repairs, 'attention' => $repairs, 'diary' => $repairs, 'team' => $repairs && $boss,
            'sales' => $sells, 'unpaid' => $sells, 'chart' => $sells && $boss, 'low' => $boss && $on('retail-stock')];
        $out = [];
        foreach ($rows as $row) {
            $blocks = [];
            foreach ($row as $b) {
                [$name, $n] = explode(':', $b.':0');
                if (!($may[$name] ?? false)) continue;
                $blocks[] = ['name' => $name, 'n' => (int) $n, 'data' => match ($name) {
                    'counts' => self::figures($u, $repairs, $sells, (int) $n ?: 6),
                    'jobs' => self::stage(self::jobs($u), 'open')->orderByDesc('r.id')->limit(8)->get(),
                    'fixing' => self::mostBooked($u),
                    'lanes' => self::lanes($u),
                    'attention' => self::attention($u),
                    'diary' => self::diary($u),
                    'team' => self::team($u),
                    'sales' => self::sales($u)->orderByDesc('s.id')->limit(8)->get(),
                    'unpaid' => self::sales($u)->whereColumn('s.paid_pence', '<', 's.total_pence')->orderBy('s.id')->limit(8)->get(),
                    'chart' => self::week($u),
                    'low' => self::low($u),
                    default => null,
                }];
            }
            if ($blocks) $out[] = $blocks;
        }
        // A layout that starts with repairs still has something to press where a shop has repairs switched off.
        return $out ?: [[['name' => 'buttons', 'n' => 6, 'data' => null]]];
    }

    private static function sales(User $u): Builder
    {
        return DB::table('ra_sales as s')->leftJoin('ra_customers as c', 'c.id', '=', 's.ra_customer_id')->where('s.ra_shop_id', $u->ra_shop_id)->whereIn('s.ra_branch_id', self::branches($u))
            ->where('s.status', 'completed')->select('s.id', 's.total_pence', 's.paid_pence', 's.created_at', 'c.name as customer_name');
    }

    private static function figures(User $u, bool $repairs, bool $sells, int $n): array
    {
        $out = [];
        if ($repairs) {
            $c = self::counts(self::jobs($u), $u);
            foreach (['open' => 'Open repairs', 'ready' => 'Ready to collect', 'late' => 'Late', 'waiting' => 'Waiting', 'today' => 'Due today', 'repair' => 'In repair'] as $k => $name)
                $out[] = [$name, number_format($c[$k]), route("ra.repairs", ["stage" => $k]), $k === 'late' && $c[$k] > 0];
        }
        if ($sells) {
            $day = self::sales($u)->whereDate('s.created_at', today());
            $sale = [['Sales today', '£'.number_format((clone $day)->sum('s.total_pence') / 100, 2), route('ra.invoices.index'), false], ['Receipts today', number_format((clone $day)->count()), route('ra.invoices.index'), false]];
            array_splice($out, $n > 6 ? 0 : 1, 0, $n > 6 || !$out ? $sale : [$sale[0]]);
        }
        return array_slice($out, 0, $n);
    }

    /** Late, ready and waiting for a yes: the jobs somebody has to act on. */
    private static function attention(User $u): Collection
    {
        return self::jobs($u)->where(fn ($q) => $q->whereIn('r.status', ['ready', 'waiting_approval'])
            ->orWhere(fn ($x) => $x->whereNotIn('r.status', [...self::DONE, 'ready'])->whereNotNull('r.due_date')->whereDate('r.due_date', '<', self::today())))
            ->orderByRaw('case when r.due_date is null then 1 else 0 end')->orderBy('r.due_date')->orderBy('r.id')->limit(8)->get();
    }

    /** Open jobs by the day they are due: today and the next six days, with late ones under today. */
    private static function diary(User $u): array
    {
        $jobs = self::stage(self::jobs($u), 'open')->where('r.status', '!=', 'ready')->whereNotNull('r.due_date')->whereDate('r.due_date', '<=', now('Europe/London')->addDays(6)->toDateString())->orderBy('r.due_date')->orderBy('r.id')->limit(80)->get();
        $out = [];
        for ($i = 0; $i < 7; $i++) {
            $d = now('Europe/London')->addDays($i);
            $out[] = [$i === 0 ? 'Today' : $d->format('D j M'), $jobs->filter(fn ($r) => $i === 0 ? substr($r->due_date, 0, 10) <= $d->toDateString() : substr($r->due_date, 0, 10) === $d->toDateString())->values()];
        }
        return $out;
    }

    private static function team(User $u): Collection
    {
        $day = self::today();
        return self::stage(self::jobs($u), 'open')->reorder()->get()->groupBy(fn ($r) => $r->staff_name ?: 'Nobody yet')->map(fn ($g, $name) => ['name' => $name, 'open' => $g->count(),
            'ready' => $g->where('status', 'ready')->count(), 'late' => $g->filter(fn ($r) => $r->status !== 'ready' && $r->due_date && substr($r->due_date, 0, 10) < $day)->count()])->sortByDesc('open')->values()->take(8);
    }

    private static function week(User $u): array
    {
        $by = self::sales($u)->where('s.created_at', '>=', today()->subDays(6))->get()->groupBy(fn ($s) => substr($s->created_at, 0, 10))->map(fn ($g) => (int) $g->sum('total_pence'));
        return collect(range(6, 0))->map(fn ($i) => [today()->subDays($i)->format('D'), (int) ($by[today()->subDays($i)->toDateString()] ?? 0)])->all();
    }

    private static function low(User $u): Collection
    {
        return DB::table('ra_stocks as k')->join('ra_products as p', 'p.id', '=', 'k.ra_product_id')->join('ra_branches as b', 'b.id', '=', 'k.ra_branch_id')->where('k.ra_shop_id', $u->ra_shop_id)
            ->whereIn('k.ra_branch_id', self::branches($u))->where('p.is_active', 1)->where('k.quantity', '<=', 3)->orderBy('k.quantity')->orderBy('p.name')->limit(8)->get(['p.name', 'k.quantity', 'b.name as branch_name']);
    }
}
