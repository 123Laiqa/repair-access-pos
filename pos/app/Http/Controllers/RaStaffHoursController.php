<?php

namespace App\Http\Controllers;

use App\Services\RaStaffHours as H;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Staff hours: clock in and out, timesheets, productivity, activity log and pay records. */
class RaStaffHoursController extends Controller
{
    private const MANAGE = ['owner', 'manager'];

    public function __construct(private H $hours) {}

    public function mine(Request $r)
    {
        $u = $r->user();
        $branches = $this->hours->actor($u);
        $week = $this->week($r);
        return view('ra.hours.mine', ['branches' => $branches, 'open' => $this->hours->openShift((int) $u->id), 'week' => $week,
            'shifts' => $this->hours->shifts((int) $u->ra_shop_id, $week['from'], $week['to'], [(int) $u->id]), 'people' => $this->hours->pinPeople($u), 'hasPin' => $this->hours->hasPin($u)]);
    }

    public function clock(Request $r)
    {
        $this->hours->actor($r->user());
        $d = $r->validate(['action' => 'required|in:in,out,break,back', 'branch_id' => 'nullable|integer']);
        $this->hours->clock($r->user(), $d['action'], isset($d['branch_id']) ? (int) $d['branch_id'] : null, (int) $r->user()->id);
        return redirect()->route('ra.hours')->with('message', $this->said($d['action'], 'You are'));
    }

    public function clockPin(Request $r)
    {
        $branches = $this->hours->actor($r->user());
        $d = $r->validate(['user_id' => 'required|integer', 'pin' => 'required|string|max:6', 'action' => 'required|in:in,out,break,back', 'branch_id' => 'nullable|integer']);
        $who = $this->hours->byPin($r->user(), (int) $d['user_id'], $d['pin']);
        $branch = isset($d['branch_id']) ? (int) $d['branch_id'] : null;
        if ($branch && !$branches->has($branch)) throw ValidationException::withMessages(['branch_id' => 'Choose one of your branches.']);
        $this->hours->clock($who, $d['action'], $branch, (int) $r->user()->id, 'pin');
        return redirect()->route('ra.hours')->with('message', $this->said($d['action'], $who->name.' is'));
    }

    private function said(string $action, string $who): string
    {
        return $who.' '.['in' => 'clocked in', 'out' => 'clocked out', 'break' => 'on a break', 'back' => 'back from a break'][$action].' at '.CarbonImmutable::now(H::TZ)->format('H:i').'.';
    }

    public function setPin(Request $r)
    {
        $this->hours->actor($r->user());
        $d = $r->validate(['pin' => 'required|string', 'pin_confirmation' => 'required|same:pin', 'password' => 'required|string|max:200'], ['pin_confirmation.same' => 'The two PINs do not match.']);
        $this->hours->setPin($r->user(), $d['pin'], $d['password']);
        return redirect()->route('ra.hours')->with('message', 'PIN saved. You can now clock in on any till at your branch.');
    }

    /** Team, period and branch filters shared by the timesheet, its download and productivity. */
    private function scope(Request $r): array
    {
        $u = $r->user();
        $branches = $this->hours->actor($u, self::MANAGE);
        $week = $this->week($r);
        $branch = $r->integer('branch') ?: null;
        abort_if($branch && !$branches->has($branch), 403);
        $team = $this->hours->team($u, true);
        return [$u, $branches, $week, $branch, $team, $branch ? [$branch] : ($u->ra_role === 'owner' ? null : $branches->keys()->all())];
    }

    public function team(Request $r)
    {
        [$u, $branches, $week, $branch, $team, $ids] = $this->scope($r);
        $shifts = $this->hours->shifts((int) $u->ra_shop_id, $week['from'], $week['to'], $team->keys()->all(), $ids);
        $now = DB::table('ra_staff_shifts as s')->join('users as u', 'u.id', '=', 's.user_id')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')->where('s.ra_shop_id', $u->ra_shop_id)
            ->whereNotNull('s.open_user_id')->whereIn('s.user_id', $team->keys())->when($ids !== null, fn ($q) => $q->whereIn('s.ra_branch_id', $ids))->orderBy('s.started_at')->get(['s.*', 'u.name as person', 'b.name as branch']);
        return view('ra.hours.team', ['branches' => $branches, 'branch' => $branch, 'week' => $week, 'shifts' => $shifts, 'now' => $now,
            'editable' => $shifts->pluck('user_id')->unique()->filter(fn ($id) => $this->hours->canEdit($u, (int) $id))->flip()]);
    }

    public function download(Request $r)
    {
        [$u, , $week, , $team, $ids] = $this->scope($r);
        $rows = [['Name', 'Branch', 'Date', 'Start', 'Finish', 'Break (minutes)', 'Worked (hours)', 'Worked']];
        foreach ($this->hours->shifts((int) $u->ra_shop_id, $week['from'], $week['to'], $team->keys()->all(), $ids) as $s) {
            $rows[] = [$s->person, $s->branch, $s->day, H::local($s->started_at)->format('H:i'), $s->ended_at ? H::local($s->ended_at)->format('H:i') : 'Still in',
                intdiv((int) $s->break_seconds, 60), number_format($s->minutes / 60, 2, '.', ''), H::hm($s->minutes)];
        }
        return $this->csv('timesheet-'.$week['from'].'-to-'.$week['to'].'.csv', $rows);
    }

    public function editShift(Request $r, ?int $shift = null)
    {
        $u = $r->user();
        $branches = $this->hours->actor($u, self::MANAGE);
        $s = $shift ? $this->hours->find($u, $shift) : null;
        return view('ra.hours.shift', ['times' => $this->hours->timesBreaks((int) $u->ra_shop_id), 's' => $s, 'branches' => $branches, 'edits' => $s ? $this->hours->edits((int) $s->id) : collect(),
            'person' => $s ? DB::table('users')->where('id', $s->user_id)->value('name') : null,
            'team' => $this->hours->team($u)->filter(fn ($p) => $this->hours->canEdit($u, (int) $p->id))]);
    }

    public function saveShift(Request $r, ?int $shift = null)
    {
        $u = $r->user();
        $this->hours->actor($u, self::MANAGE);
        $s = $shift ? $this->hours->find($u, $shift) : null;
        $d = $r->validate(['user_id' => [$s ? 'nullable' : 'required', 'integer'], 'branch_id' => 'required|integer', 'start' => 'required|date_format:Y-m-d\TH:i', 'end' => 'required|date_format:Y-m-d\TH:i',
            'break_minutes' => 'nullable|integer|min:0|max:720', 'break_from' => 'nullable|date_format:H:i', 'break_to' => 'nullable|date_format:H:i', 'reason' => 'required|string|max:200'], ['reason.required' => 'Say why you are changing these hours.']);
        $id = $this->hours->saveShift($u, $s, $d);
        $day = H::local((string) DB::table('ra_staff_shifts')->where('id', $id)->value('started_at'))->toDateString();
        return redirect()->route('ra.hours.team', ['week' => $day])->with('message', $s ? 'Shift updated.' : 'Shift added.');
    }

    public function removeShift(Request $r, int $shift)
    {
        $this->hours->actor($r->user(), self::MANAGE);
        $s = $this->hours->find($r->user(), $shift);
        $d = $r->validate(['reason' => 'required|string|max:200'], ['reason.required' => 'Say why you are removing this shift.']);
        $this->hours->removeShift($r->user(), $s, $d['reason']);
        return redirect()->route('ra.hours.team', ['week' => H::local($s->started_at)->toDateString()])->with('message', 'Shift removed. Its history is kept.');
    }

    public function productivity(Request $r)
    {
        [$u, $branches, , $branch, $team, $ids] = $this->scope($r);
        [$from, $to] = $this->dates($r);
        return view('ra.hours.productivity', ['rows' => $this->hours->productivity((int) $u->ra_shop_id, $from, $to, $team, $ids), 'from' => $from, 'to' => $to, 'branches' => $branches, 'branch' => $branch]);
    }

    public function activity(Request $r)
    {
        $u = $r->user();
        $this->hours->actor($u, ['owner']);
        [$from, $to] = $this->dates($r);
        $team = $this->hours->team($u, true);
        $person = $r->integer('person') ?: null;
        abort_if($person && !$team->has($person), 404);
        return view('ra.hours.activity', ['rows' => $this->hours->activity((int) $u->ra_shop_id, $from, $to, $person), 'from' => $from, 'to' => $to, 'team' => $team, 'person' => $person]);
    }

    public function pay(Request $r)
    {
        $u = $r->user();
        $this->hours->actor($u, ['owner']);
        $shop = (int) $u->ra_shop_id;
        return view('ra.hours.pay', ['team' => $this->hours->team($u), 'rates' => $this->hours->rates($shop), 'last' => CarbonImmutable::now(H::TZ)->subMonthNoOverflow(),
            'runs' => DB::table('ra_staff_pay_runs as r')->leftJoin('ra_staff_pay_lines as l', 'l.ra_staff_pay_run_id', '=', 'r.id')->where('r.ra_shop_id', $shop)
                ->groupBy('r.id', 'r.from_date', 'r.to_date', 'r.status')->orderByDesc('r.from_date')->orderByDesc('r.id')->limit(60)
                ->selectRaw('r.id, r.from_date, r.to_date, r.status, COUNT(l.id) people, SUM(l.total_pence) total, SUM(CASE WHEN l.paid_on IS NOT NULL THEN 1 ELSE 0 END) paid')->get()]);
    }

    public function saveRate(Request $r)
    {
        $this->hours->actor($r->user(), ['owner']);
        $d = $r->validate(['user_id' => 'required|integer', 'hourly' => ['required', 'regex:/^\d{1,3}(\.\d{1,2})?$/'], 'starts_on' => 'required|date_format:Y-m-d'], ['hourly.regex' => 'Enter an amount such as 12.50.']);
        $this->hours->saveRate($r->user(), (int) $d['user_id'], self::pence($d['hourly']), $d['starts_on']);
        return redirect()->route('ra.hours.pay')->with('message', 'Hourly rate saved.');
    }

    public function createRun(Request $r)
    {
        $this->hours->actor($r->user(), ['owner']);
        $d = $r->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        return redirect()->route('ra.hours.run', $this->hours->createRun($r->user(), $d['from'], $d['to']))->with('message', 'Pay worked out. Check the figures before you pay anyone.');
    }

    public function run(Request $r, int $run)
    {
        $this->hours->actor($r->user(), ['owner']);
        return view('ra.hours.run', ['run' => $this->hours->run((int) $r->user()->ra_shop_id, $run)]);
    }

    public function downloadRun(Request $r, int $run)
    {
        $this->hours->actor($r->user(), ['owner']);
        $p = $this->hours->run((int) $r->user()->ra_shop_id, $run);
        $m = fn ($v) => number_format($v / 100, 2, '.', '');
        $rows = [['Name', 'Hours', 'Pay for hours', 'Commission', 'Extra', 'Extra note', 'Total before tax', 'Paid on', 'How', 'Reference']];
        foreach ($p->lines as $l) $rows[] = [$l->person, number_format($l->minutes / 60, 2, '.', ''), $m($l->hours_pence), $m($l->commission_pence), $m($l->extra_pence), $l->extra_note, $m($l->total_pence),
            $l->paid_on ? substr((string) $l->paid_on, 0, 10) : '', H::PAY_METHODS[$l->paid_method] ?? '', $l->paid_reference];
        return $this->csv('pay-'.substr((string) $p->from_date, 0, 10).'-to-'.substr((string) $p->to_date, 0, 10).'.csv', $rows);
    }

    public function cancelRun(Request $r, int $run)
    {
        $this->hours->actor($r->user(), ['owner']);
        $this->hours->cancelRun($r->user(), $run);
        return redirect()->route('ra.hours.pay')->with('message', 'Pay run cancelled. The hours can be changed again.');
    }

    public function line(Request $r, int $run, int $line, string $what)
    {
        $u = $r->user();
        $this->hours->actor($u, ['owner']);
        if ($what === 'extra') {
            $d = $r->validate(['extra' => ['required', 'regex:/^-?\d{1,6}(\.\d{1,2})?$/'], 'extra_note' => 'nullable|string|max:200'], ['extra.regex' => 'Enter an amount such as 50 or -20.50.']);
            $this->hours->setExtra($u, $run, $line, str_starts_with($d['extra'], '-') ? -self::pence(substr($d['extra'], 1)) : self::pence($d['extra']), $d['extra_note'] ?? null);
        } elseif ($what === 'paid') {
            $d = $r->validate(['paid_on' => 'required|date_format:Y-m-d|before_or_equal:'.CarbonImmutable::now(H::TZ)->toDateString(), 'method' => ['required', Rule::in(array_keys(H::PAY_METHODS))], 'reference' => 'nullable|string|max:80']);
            $this->hours->markPaid($u, $run, $line, $d);
        } else $this->hours->undoPaid($u, $run, $line);
        return redirect()->route('ra.hours.run', $run)->with('message', ['extra' => 'Extra amount saved.', 'paid' => 'Marked as paid.', 'unpaid' => 'Marked as not paid.'][$what]);
    }

    private static function pence(string $amount): int
    {
        [$whole, $frac] = array_pad(explode('.', $amount), 2, '');
        return (int) $whole * 100 + (int) str_pad($frac, 2, '0');
    }

    /** The Monday to Sunday week holding ?week=YYYY-MM-DD, or this week. */
    private function week(Request $r): array
    {
        $d = $r->validate(['week' => 'nullable|date_format:Y-m-d']);
        $mon = CarbonImmutable::parse($d['week'] ?? CarbonImmutable::now(H::TZ)->toDateString())->startOfWeek();
        return ['from' => $mon->toDateString(), 'to' => $mon->addDays(6)->toDateString(), 'days' => array_map(fn ($i) => $mon->addDays($i), range(0, 6)),
            'prev' => $mon->subWeek()->toDateString(), 'next' => $mon->addWeek()->toDateString()];
    }

    /** ?from and ?to, or this month so far. */
    private function dates(Request $r): array
    {
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $now = CarbonImmutable::now(H::TZ);
        $to = $d['to'] ?? $now->toDateString();
        $from = $d['from'] ?? min($to, $now->startOfMonth()->toDateString());
        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > 370) throw ValidationException::withMessages(['from' => 'Choose a period of up to a year.']);
        return [$from, $to];
    }

    private function csv(string $name, array $rows)
    {
        // A leading =, +, - or @ would run as a formula in a spreadsheet; plain numbers are left alone.
        $safe = fn ($v) => is_string($v) && $v !== '' && !is_numeric($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
        return response()->streamDownload(function () use ($rows, $safe) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            foreach ($rows as $row) fputcsv($f, array_map($safe, $row), ',', '"', '');
            fclose($f);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
