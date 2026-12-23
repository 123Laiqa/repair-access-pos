<?php

namespace App\Http\Controllers;

use App\Services\RaGiftCards;
use App\Services\RaStaffHours;
use App\Services\Tickets\RaRepairCalculator as Calc;
use App\Services\Tickets\RaTicketTools as T;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Ticket statuses, bulk changes, rush, pins, timers, private comments, the due-date calendar and the price calculator. */
class RaTicketToolsController extends Controller
{
    private const ALL = ['owner', 'manager', 'cashier', 'technician'];

    public function __construct(private RaGiftCards $access) {}

    private function actor(Request $r, array $roles = self::ALL): array
    {
        [$shop, $ids] = $this->access->actor($r->user(), $roles);
        abort_unless(T::enabled($shop), 403, 'Ticket extras are switched off for this shop.');
        return [$shop, $ids->all()];
    }

    /** Tickets this person may work on: their branches, and only their own jobs for technicians. */
    private function tickets(Request $r, int $shop, array $branches)
    {
        return DB::table('ra_repairs as r')->where('r.ra_shop_id', $shop)->whereIn('r.ra_branch_id', $branches)
            ->when($r->user()->ra_role === 'technician', fn ($q) => $q->where('r.assigned_to', $r->user()->id));
    }

    private function ticket(Request $r, int $id, array $roles = self::ALL): object
    {
        [$shop, $branches] = $this->actor($r, $roles);
        return $this->tickets($r, $shop, $branches)->where('r.id', $id)->first(['r.*']) ?? abort(404);
    }

    private function technicians(int $shop, array $branches)
    {
        return DB::table('users as u')->join('ra_branch_user as x', 'x.user_id', '=', 'u.id')->where('u.ra_shop_id', $shop)->where('u.ra_role', 'technician')->where('u.ra_status', 'active')->whereNull('u.deleted_at')
            ->where('x.ra_shop_id', $shop)->whereIn('x.ra_branch_id', $branches);
    }

    public function bulk(Request $r)
    {
        [$shop, $branches] = $this->actor($r, ['owner', 'manager', 'cashier']);
        $d = $r->validate(['ids' => 'required|array|min:1|max:100', 'ids.*' => 'integer', 'do' => 'required|in:status,tech,rush,unrush,due', 'status' => 'required_if:do,status|nullable|string|max:20', 'tech' => 'nullable|integer', 'due_date' => 'required_if:do,due|nullable|date_format:Y-m-d|after_or_equal:today'],
            ['ids.required' => 'Tick at least one ticket first.', 'status.required_if' => 'Choose a status.', 'due_date.required_if' => 'Choose a date.']);
        $custom = null;
        if ($d['do'] === 'status') {
            $custom = T::pick($shop, $d['status']);
            if (!$custom) throw ValidationException::withMessages(['status' => 'Choose a status.']);
            if ($custom->stage === 'collected') throw ValidationException::withMessages(['status' => 'Collection is recorded on each ticket, so the handover checks are done.']);
        }
        $tech = (int) ($d['tech'] ?? 0) ?: null;
        $done = 0;
        $skipped = [];
        DB::transaction(function () use ($r, $d, $shop, $branches, $custom, $tech, &$done, &$skipped) {
            foreach ($this->tickets($r, $shop, $branches)->whereIn('r.id', $d['ids'])->orderBy('r.id')->lockForUpdate()->get(['r.*']) as $t) {
                $ok = match ($d['do']) {
                    // A collected job has left the shop; it is not reopened from a list.
                    'status' => $t->status !== 'collected' && T::move($r->user(), $t, $custom->stage, $custom, 'Changed with other tickets.'),
                    'tech' => $this->assign($r, $shop, $t, $tech),
                    'due' => $this->setDue($r, $t, $d['due_date']),
                    default => $this->rush($r, $t, $d['do'] === 'rush'),
                };
                $ok ? $done++ : $skipped[] = '#RA-R'.$t->id;
            }
            T::audit($r->user(), 'repair.bulk_'.$d['do'], ['repair_ids' => array_map('intval', $d['ids']), 'changed' => $done, 'status' => $custom->name ?? null, 'assigned_to' => $tech]);
        });
        return back()->with('message', $done.' '.($done === 1 ? 'ticket' : 'tickets').' updated.'.($skipped ? ' Not changed: '.implode(', ', array_slice($skipped, 0, 10)).(count($skipped) > 10 ? ' and more' : '').'.' : ''));
    }

    private function assign(Request $r, int $shop, object $t, ?int $tech): bool
    {
        if ((int) $t->assigned_to === (int) $tech || ($tech && !$this->technicians($shop, [(int) $t->ra_branch_id])->where('u.id', $tech)->exists())) return false;
        DB::table('ra_repairs')->where('id', $t->id)->update(['assigned_to' => $tech, 'updated_at' => now()]);
        $name = fn ($id) => $id ? (DB::table('users')->where('id', $id)->value('name') ?? 'Staff') : 'Unassigned queue';
        T::event($r->user(), $t, $t->status, 'Technician assignment: '.$name($t->assigned_to).' → '.$name($tech));
        return true;
    }

    private function rush(Request $r, object $t, bool $on): bool
    {
        if ((bool) (T::extra((int) $t->id)->rush ?? false) === $on) return false;
        T::saveExtra((int) $t->ra_shop_id, (int) $t->id, ['rush' => $on]);
        T::event($r->user(), $t, $t->status, $on ? 'Marked as a rush job.' : 'No longer a rush job.');
        return true;
    }

    private function setDue(Request $r, object $t, ?string $date): bool
    {
        $was = $t->due_date ? substr((string) $t->due_date, 0, 10) : null;
        if ($was === $date) return false;
        DB::table('ra_repairs')->where('id', $t->id)->update(['due_date' => $date, 'updated_at' => now()]);
        $say = fn ($d) => $d ? CarbonImmutable::parse($d)->format('j M Y') : 'not set';
        T::event($r->user(), $t, $t->status, 'Due date: '.$say($was).' to '.$say($date).'.');
        return true;
    }

    public function details(Request $r, int $repair)
    {
        $t = $this->ticket($r, $repair);
        $d = $r->validate(['rush' => 'nullable|boolean', 'task_type' => ['nullable', Rule::in(array_keys(T::TASKS))], 'due_date' => 'nullable|date_format:Y-m-d|after:2000-01-01']);
        DB::transaction(function () use ($r, $t, $d) {
            $this->rush($r, $t, $r->boolean('rush'));
            if ($r->user()->ra_role !== 'technician') $this->setDue($r, $t, $d['due_date'] ?? null);
            T::saveExtra((int) $t->ra_shop_id, (int) $t->id, ['task_type' => $d['task_type'] ?? null]);
        });
        return back()->with('message', 'Job details saved.');
    }

    public function due(Request $r, int $repair)
    {
        $t = $this->ticket($r, $repair, ['owner', 'manager', 'cashier']);
        $d = $r->validate(['due_date' => 'required|date_format:Y-m-d|after:2000-01-01']);
        DB::transaction(fn () => $this->setDue($r, $t, $d['due_date']));
        return $r->expectsJson() ? response()->json(['ok' => true]) : back()->with('message', 'Due date saved.');
    }

    public function pin(Request $r, int $repair)
    {
        $t = $this->ticket($r, $repair);
        $on = !(T::extra($repair)->pinned_at ?? null);
        T::saveExtra((int) $t->ra_shop_id, $repair, ['pinned_at' => $on ? now() : null]);
        return back()->with('message', $on ? 'Pinned to the top of the list.' : 'Unpinned.');
    }

    public function timer(Request $r, int $repair)
    {
        $t = $this->ticket($r, $repair);
        $d = $r->validate(['do' => 'required|in:start,stop']);
        T::timer($r->user(), $t, $d['do'] === 'start');
        return back()->with('message', $d['do'] === 'start' ? 'Timer started.' : 'Timer stopped.');
    }

    public function comment(Request $r, int $repair)
    {
        $t = $this->ticket($r, $repair);
        $d = $r->validate(['body' => 'required|string|max:1000'], ['body.required' => 'Write a comment first.']);
        DB::table('ra_repair_comments')->insert(['ra_shop_id' => $t->ra_shop_id, 'ra_repair_id' => $repair, 'user_id' => $r->user()->id, 'body' => trim($d['body']), 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Comment added. Only staff can see it.');
    }

    public function calendar(Request $r)
    {
        [$shop, $ids] = $this->actor($r);
        $d = $r->validate(['month' => 'nullable|date_format:Y-m', 'branch' => 'nullable|integer', 'tech' => 'nullable|integer']);
        $today = CarbonImmutable::now(RaStaffHours::TZ)->startOfDay();
        $month = isset($d['month']) ? CarbonImmutable::createFromFormat('!Y-m', $d['month'], RaStaffHours::TZ) : $today->startOfMonth();
        $branch = (int) ($d['branch'] ?? 0) ?: null;
        abort_if($branch && !in_array($branch, $ids, true), 403);
        $tech = $r->user()->ra_role === 'technician' ? null : ((int) ($d['tech'] ?? 0) ?: null);
        $from = $month->startOfWeek(CarbonImmutable::MONDAY);
        $to = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);
        $open = $this->tickets($r, $shop, $branch ? [$branch] : $ids)->when($tech, fn ($q) => $q->where('r.assigned_to', $tech))->whereNotIn('r.status', T::CLOSED)->leftJoin('ra_repair_extras as x', 'x.ra_repair_id', '=', 'r.id');
        $day = $today->toDateString();
        $counts = ['overdue' => (clone $open)->where('r.due_date', '<', $day)->where('r.status', '!=', 'ready')->count(), 'due' => (clone $open)->whereDate('r.due_date', $day)->count(), 'rush' => (clone $open)->where('x.rush', true)->count(), 'none' => (clone $open)->whereNull('r.due_date')->count()];
        $jobs = $open->join('ra_customers as c', 'c.id', '=', 'r.ra_customer_id')->leftJoin('users as u', 'u.id', '=', 'r.assigned_to')->whereDate('r.due_date', '>=', $from->toDateString())->whereDate('r.due_date', '<=', $to->toDateString())
            ->orderByDesc('x.rush')->orderBy('r.id')->limit(600)->get(['r.id', 'r.device_brand', 'r.device_model', 'r.fault', 'r.status', 'r.due_date', 'x.rush', 'x.ra_ticket_status_id', 'c.name as customer', 'u.name as technician'])->groupBy(fn ($j) => substr((string) $j->due_date, 0, 10));
        return view('ra.tickets.calendar', compact('month', 'from', 'to', 'today', 'jobs', 'counts', 'branch', 'tech') + ['branches' => DB::table('ra_branches')->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id'),
            'technicians' => $this->technicians($shop, $ids)->distinct()->orderBy('u.name')->pluck('u.name', 'u.id'), 'statuses' => T::statuses($shop), 'move' => $r->user()->ra_role !== 'technician']);
    }

    public function statuses(Request $r)
    {
        [$shop] = $this->actor($r, ['owner', 'manager']);
        $rows = T::statuses($shop);
        return view('ra.tickets.statuses', ['rows' => $rows, 'used' => DB::table('ra_repair_extras')->where('ra_shop_id', $shop)->whereNotNull('ra_ticket_status_id')->groupBy('ra_ticket_status_id')->selectRaw('ra_ticket_status_id, COUNT(*) n')->pluck('n', 'ra_ticket_status_id')]);
    }

    public function saveStatus(Request $r, ?int $status = null)
    {
        $this->actor($r, ['owner', 'manager']);
        $d = $r->validate(['name' => 'required|string|max:40', 'colour' => ['required', Rule::in(array_keys(T::COLOURS))], 'stage' => [$status ? 'nullable' : 'required', Rule::in(array_keys(T::STAGES))]]);
        T::saveStatus($r->user(), $status, $d['name'], $d['colour'], $d['stage'] ?? null);
        return redirect()->route('ra.tickets.statuses')->with('message', 'Status saved.');
    }

    public function removeStatus(Request $r, int $status)
    {
        $this->actor($r, ['owner', 'manager']);
        T::removeStatus($r->user(), $status);
        return redirect()->route('ra.tickets.statuses')->with('message', 'Status removed.');
    }

    public function orderStatuses(Request $r)
    {
        $this->actor($r, ['owner', 'manager']);
        $d = $r->validate(['ids' => 'required|array|max:60', 'ids.*' => 'integer']);
        T::order($r->user(), $d['ids']);
        return $r->expectsJson() ? response()->json(['ok' => true]) : redirect()->route('ra.tickets.statuses')->with('message', 'Order saved.');
    }

    private function calcShop(Request $r): int
    {
        [$shop] = $this->access->actor($r->user(), ['owner', 'manager']);
        abort_unless(Calc::enabled($shop), 403, 'The repair price calculator is switched off for this shop.');
        return $shop;
    }

    private const MONEY = 'regex:/^\d{1,5}(\.\d{1,2})?$/';

    public function calculator(Request $r)
    {
        $shop = $this->calcShop($r);
        $d = $r->validate(['part' => ['nullable', self::MONEY], 'minutes' => 'nullable|integer|min:0|max:1440', 'find' => 'nullable|string|max:80'], ['part.regex' => 'Enter an amount such as 24.99.']);
        $s = Calc::settings($shop);
        $sum = Calc::price($s, (int) round((float) ($d['part'] ?? 0) * 100), (int) ($d['minutes'] ?? 0));
        if ($r->expectsJson()) return response()->json($sum);
        $like = '%'.addcslashes(trim($d['find'] ?? ''), '%_\\').'%';
        $services = trim($d['find'] ?? '') === '' ? collect() : DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', true)
            ->where(fn ($q) => $q->where('device_model', 'like', $like)->orWhere('repair_name', 'like', $like)->orWhere('device_brand', 'like', $like))->orderBy('device_model')->orderBy('repair_name')->limit(100)->get(['id', 'device_brand', 'device_model', 'repair_name', 'price_pence']);
        return view('ra.tickets.calculator', compact('s', 'sum', 'services') + ['part' => $d['part'] ?? '', 'minutes' => $d['minutes'] ?? '', 'find' => $d['find'] ?? '',
            'parts' => DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', true)->where('cost_pence', '>', 0)->orderBy('name')->limit(500)->get(['name', 'sku', 'cost_pence'])]);
    }

    public function saveCalculator(Request $r)
    {
        $shop = $this->calcShop($r);
        $d = $r->validate(['hour' => ['required', self::MONEY], 'markup' => 'required|numeric|min:0|max:1000', 'least' => ['required', self::MONEY], 'add_vat' => 'nullable|boolean', 'rounding' => ['required', Rule::in(array_keys(Calc::ROUNDING))]]);
        $row = ['hour_pence' => (int) round($d['hour'] * 100), 'markup_bps' => (int) round($d['markup'] * 100), 'least_pence' => (int) round($d['least'] * 100), 'add_vat' => $r->boolean('add_vat'), 'rounding' => $d['rounding'], 'updated_at' => now()];
        DB::table('ra_repair_calculator_settings')->updateOrInsert(['ra_shop_id' => $shop], $row);
        T::audit($r->user(), 'repair_calculator.settings', $row);
        return redirect()->route('ra.tickets.calculator')->with('message', 'Your rates are saved.');
    }

    /** Put the worked-out price on one repair in the shop's own price list. Nothing else changes. */
    public function applyPrice(Request $r)
    {
        $shop = $this->calcShop($r);
        $d = $r->validate(['service_id' => 'required|integer', 'price' => ['required', self::MONEY]], ['service_id.required' => 'Choose a repair.', 'price.regex' => 'Enter an amount such as 24.99.']);
        $pence = (int) round($d['price'] * 100);
        $name = DB::transaction(function () use ($r, $shop, $d, $pence) {
            $s = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', true)->where('id', $d['service_id'])->lockForUpdate()->first() ?? abort(404);
            DB::table('ra_repair_services')->where('id', $s->id)->update(['price_pence' => $pence, 'updated_at' => now()]);
            if ($s->device_id) DB::table('ra_catalog_repair_types')->where('ra_shop_id', $shop)->where('device_id', $s->device_id)->where('name', $s->repair_name)->update(['price_pence' => $pence, 'updated_at' => now()]);
            T::audit($r->user(), 'repair_calculator.price_applied', ['service_id' => $s->id, 'from_pence' => $s->price_pence, 'to_pence' => $pence]);
            return trim($s->device_brand.' '.$s->device_model).', '.$s->repair_name;
        });
        return redirect()->route('ra.tickets.calculator')->with('message', $name.' is now £'.number_format($pence / 100, 2).'.');
    }
}
