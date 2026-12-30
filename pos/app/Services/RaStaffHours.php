<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaShopFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Staff hours: clock in and out, breaks, timesheets, and a record of what each person was paid.
 * Nothing here sends money or works out income tax or National Insurance.
 * Times are stored in UTC; days, weeks and pay periods follow UK time.
 */
final class RaStaffHours
{
    public const TZ = 'Europe/London';
    public const ROLES = ['owner', 'manager', 'cashier', 'technician'];
    public const LONG_SHIFT_HOURS = 16; // an open shift older than this was probably never clocked out
    public const PAY_METHODS = ['bank' => 'Bank transfer', 'cash' => 'Cash', 'cheque' => 'Cheque', 'payroll' => 'Through payroll software', 'other' => 'Other'];

    public function __construct(private RaStaffCommissions $commissions, private RaDesktopDevices $pins) {}

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_staff_shifts') && RaShopFeatures::allows($shop, 'staff-hours');
    }

    public static function available(?User $u): bool
    {
        return $u && $u->ra_shop_id && empty($u->ra_support_grant_id) && in_array($u->ra_role, self::ROLES, true) && self::enabled((int) $u->ra_shop_id);
    }

    /** Checks the person, the shop and the switch. Returns the branches they may use (id => name). */
    public function actor(?User $u, array $roles = self::ROLES): Collection
    {
        if (!$u || !$u->ra_shop_id || $u->ra_status !== 'active' || $u->trashed() || $u->ra_support_grant_id || !in_array($u->ra_role, $roles, true)
            || !DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists()) throw new HttpException(403, 'Not allowed.');
        if (!self::enabled((int) $u->ra_shop_id)) throw new HttpException(403, 'Staff hours are switched off for this shop.');
        return $this->branches($u);
    }

    public function branches(User $u): Collection
    {
        $q = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', true)->whereNull('deleted_at');
        if ($u->ra_role !== 'owner') $q->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->select('ra_branch_id'));
        return $q->orderBy('name')->pluck('name', 'id');
    }

    /** People this person can see: an owner sees everyone, a manager the staff of their branches. */
    public function team(User $actor, bool $withFormer = false): Collection
    {
        $q = User::query()->where('ra_shop_id', $actor->ra_shop_id)->whereIn('ra_role', self::ROLES)->whereNull('ra_support_grant_id');
        $withFormer ? $q->withTrashed() : $q->where('ra_status', 'active');
        if ($actor->ra_role !== 'owner') $q->where('ra_role', '!=', 'owner')->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $actor->ra_shop_id)
            ->whereIn('ra_branch_id', $this->branches($actor)->keys())->select('user_id'));
        return $q->orderBy('name')->get(['id', 'name', 'ra_role', 'ra_status', 'deleted_at'])->keyBy('id');
    }

    // ---- Clocking -------------------------------------------------------------------------------

    public function openShift(int $user): ?object
    {
        return DB::table('ra_staff_shifts')->where('open_user_id', $user)->first();
    }

    /** Phone traders see when each break was, not only how long. Everybody else keeps the total alone. */
    public function timesBreaks(int $shop): bool
    {
        return \App\Services\Phones\PhoneTrade::shop($shop) && Schema::hasTable('ra_staff_shift_breaks');
    }

    public function clock(User $who, string $action, ?int $branch, int $actor, string $source = 'self'): object
    {
        $shop = (int) $who->ra_shop_id;
        return DB::transaction(function () use ($who, $action, $branch, $actor, $source, $shop) {
            User::whereKey($who->id)->lockForUpdate()->first();
            $now = now()->startOfSecond();
            $open = DB::table('ra_staff_shifts')->where('open_user_id', $who->id)->lockForUpdate()->first();
            $fail = fn (string $m) => throw ValidationException::withMessages(['clock' => $m]);
            if ($action === 'in') {
                if ($open) $fail($who->name.' is already clocked in.');
                $mine = $this->branches($who);
                $branch ??= $mine->count() === 1 ? (int) $mine->keys()->first() : null;
                if (!$branch || !$mine->has($branch)) $fail('Choose a branch '.$who->name.' works at.');
                $id = DB::table('ra_staff_shifts')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $who->id, 'started_at' => $now,
                    'open_user_id' => $who->id, 'source' => $source, 'created_by' => $actor, 'created_at' => $now, 'updated_at' => $now]);
                return DB::table('ra_staff_shifts')->find($id);
            }
            if (!$open) $fail($who->name.' is not clocked in.');
            $onBreak = $open->break_started_at !== null;
            $breakSoFar = $onBreak ? max(0, (int) CarbonImmutable::parse($open->break_started_at)->diffInSeconds($now)) : 0;
            $set = match ($action) {
                'break' => $onBreak ? $fail($who->name.' is already on a break.') : ['break_started_at' => $now],
                'back' => !$onBreak ? $fail($who->name.' is not on a break.') : ['break_started_at' => null, 'break_seconds' => $open->break_seconds + $breakSoFar],
                'out' => ['ended_at' => $now, 'open_user_id' => null, 'break_started_at' => null, 'break_seconds' => $open->break_seconds + $breakSoFar],
                default => abort(422),
            };
            DB::table('ra_staff_shifts')->where('id', $open->id)->update($set + ['updated_at' => $now]);
            if ($onBreak && $action !== 'break' && $this->timesBreaks($shop)) DB::table('ra_staff_shift_breaks')->insert(['ra_shop_id' => $shop, 'ra_staff_shift_id' => $open->id, 'started_at' => $open->break_started_at, 'ended_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            return DB::table('ra_staff_shifts')->find($open->id);
        }, 3);
    }

    /** Someone else on the same till, proved by their own six-digit PIN. Five wrong tries locks that person out for 15 minutes. */
    public function byPin(User $signedIn, int $userId, string $pin): User
    {
        $who = $this->pinPeople($signedIn)->firstWhere('id', $userId);
        if (!$who) throw ValidationException::withMessages(['user_id' => 'Choose a person from the list.']);
        $key = 'ra-hours-pin:'.$userId;
        if (RateLimiter::tooManyAttempts($key, 5)) throw ValidationException::withMessages(['pin' => 'Too many wrong tries. Wait 15 minutes, or sign in with a password.']);
        RateLimiter::hit($key, 900);
        $row = DB::table('ra_till_pins')->where('user_id', $userId)->where('ra_shop_id', $signedIn->ra_shop_id)->first();
        if (!$row || !preg_match('/^[0-9]{6}$/D', $pin) || !hash_equals((string) $row->verifier, hash_pbkdf2('sha256', $pin, hex2bin($row->salt), (int) $row->iterations, 64))) {
            throw ValidationException::withMessages(['pin' => 'That PIN is not right.']);
        }
        RateLimiter::clear($key);
        return User::findOrFail($userId);
    }

    /** Active people with a PIN who share a branch with whoever is signed in on this till. */
    public function pinPeople(User $signedIn): Collection
    {
        $branches = $this->branches($signedIn)->keys();
        return DB::table('ra_till_pins as p')->join('users as u', 'u.id', '=', 'p.user_id')->where('u.ra_shop_id', $signedIn->ra_shop_id)
            ->where('u.ra_status', 'active')->whereNull('u.deleted_at')->where('u.id', '!=', $signedIn->id)->whereIn('u.ra_role', self::ROLES)
            ->where(fn ($q) => $q->where('u.ra_role', 'owner')->orWhereIn('u.id', DB::table('ra_branch_user')->where('ra_shop_id', $signedIn->ra_shop_id)
                ->whereIn('ra_branch_id', $branches)->select('user_id')))
            ->orderBy('u.name')->get(['u.id', 'u.name']);
    }

    public function setPin(User $u, string $pin, string $password): void
    {
        $this->pins->setPin($u, $pin, $password, self::ROLES);
    }

    public function hasPin(User $u): bool
    {
        return $this->pins->hasPin($u) !== null;
    }

    // ---- Timesheets -----------------------------------------------------------------------------

    /** UK dates, both included, as a UTC range [from, to). */
    public static function range(string $from, string $to): array
    {
        return [CarbonImmutable::parse($from, self::TZ)->startOfDay()->utc(), CarbonImmutable::parse($to, self::TZ)->startOfDay()->addDay()->utc()];
    }

    public static function local(string $utc): CarbonImmutable
    {
        return CarbonImmutable::parse($utc, 'UTC')->setTimezone(self::TZ);
    }

    /** Worked minutes without breaks. An open shift counts up to now. */
    public static function minutes(object $s): int
    {
        $end = CarbonImmutable::parse($s->ended_at ?? now(), 'UTC');
        $break = (int) $s->break_seconds + ($s->break_started_at ? max(0, (int) CarbonImmutable::parse($s->break_started_at, 'UTC')->diffInSeconds($end)) : 0);
        return max(0, intdiv((int) CarbonImmutable::parse($s->started_at, 'UTC')->diffInSeconds($end) - $break, 60));
    }

    public static function hm(int $minutes): string
    {
        return intdiv($minutes, 60).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
    }

    /** A shift belongs to the UK day it started on. */
    public function shifts(int $shop, string $from, string $to, ?array $users = null, ?array $branches = null): Collection
    {
        [$a, $b] = self::range($from, $to);
        $q = DB::table('ra_staff_shifts as s')->join('users as u', 'u.id', '=', 's.user_id')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')
            ->where('s.ra_shop_id', $shop)->whereNull('s.removed_at')->where('s.started_at', '>=', $a)->where('s.started_at', '<', $b);
        if ($users !== null) $q->whereIn('s.user_id', $users);
        if ($branches !== null) $q->whereIn('s.ra_branch_id', $branches);
        return $q->orderBy('s.started_at')->get(['s.*', 'u.name as person', 'b.name as branch'])->each(function ($s) {
            $s->minutes = self::minutes($s);
            $s->day = self::local($s->started_at)->toDateString();
            $s->forgotten = !$s->ended_at && CarbonImmutable::parse($s->started_at, 'UTC')->lt(now()->subHours(self::LONG_SHIFT_HOURS));
        });
    }

    /** Owners can change anyone's hours. Managers can change their branch staff, never their own, another manager's or the owner's. */
    public function canEdit(User $actor, int $target, ?int $branch = null): bool
    {
        if ($actor->ra_role === 'owner') return User::withTrashed()->whereKey($target)->where('ra_shop_id', $actor->ra_shop_id)->exists();
        if ($actor->ra_role !== 'manager' || $target === (int) $actor->id) return false;
        $t = $this->team($actor)->get($target);
        return $t && !in_array($t->ra_role, ['owner', 'manager'], true) && ($branch === null || $this->branches($actor)->has($branch));
    }

    public function find(User $actor, int $id): object
    {
        $s = DB::table('ra_staff_shifts')->where('ra_shop_id', $actor->ra_shop_id)->whereNull('removed_at')->where('id', $id)->first();
        abort_unless($s, 404);
        abort_unless($this->canEdit($actor, (int) $s->user_id, (int) $s->ra_branch_id), 403);
        return $s;
    }

    /** Adds a missed shift or corrects one. Every change keeps the old times, who changed them and why. */
    public function saveShift(User $actor, ?object $shift, array $d): int
    {
        $user = $shift ? (int) $shift->user_id : (int) $d['user_id'];
        $branch = (int) $d['branch_id'];
        abort_unless($this->canEdit($actor, $user, $branch) && $this->branches($actor)->has($branch), 403);
        $start = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $d['start'], self::TZ)->utc()->startOfMinute();
        $end = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $d['end'], self::TZ)->utc()->startOfMinute();
        $break = (int) ($d['break_minutes'] ?? 0) * 60;
        $bad = fn (string $k, string $m) => throw ValidationException::withMessages([$k => $m]);
        $times = $this->timesBreaks((int) $actor->ra_shop_id); $from = $to = null;
        if ($times && (!empty($d['break_from']) || !empty($d['break_to']))) {
            if (empty($d['break_from']) || empty($d['break_to'])) $bad('break_to', 'Type when the break started and when it ended.');
            $at = function (string $t) use ($start) { $x = $start->setTimezone(self::TZ)->setTimeFromTimeString($t); return ($x->lt($start) ? $x->addDay() : $x)->utc(); }; // after midnight on a late shift
            [$from, $to] = [$at($d['break_from']), $at($d['break_to'])];
            if ($to->lte($from) || $to->gt($end)) $bad('break_to', 'The break must be inside the shift.');
            $break = (int) $from->diffInSeconds($to);
        }
        if ($end->lte($start)) $bad('end', 'The finish time must be after the start time.');
        if ($start->diffInHours($end) > 24) $bad('end', 'A shift can be up to 24 hours long.');
        if ($end->gt(now()->addMinute())) $bad('end', 'The finish time is in the future.');
        if ($break >= $start->diffInSeconds($end)) $bad('break_minutes', 'The break is longer than the shift.');
        return DB::transaction(function () use ($actor, $shift, $user, $branch, $start, $end, $break, $d, $bad, $from, $to) {
            $shop = (int) $actor->ra_shop_id;
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            User::withTrashed()->whereKey($user)->lockForUpdate()->first();
            $old = $shift ? DB::table('ra_staff_shifts')->where('id', $shift->id)->whereNull('removed_at')->lockForUpdate()->first() : null;
            abort_if($shift && !$old, 409, 'This shift has been removed.');
            if ($old) $this->assertNotInPayRun($shop, self::local($old->started_at)->toDateString());
            $this->assertNotInPayRun($shop, self::local((string) $start)->toDateString());
            $clash = DB::table('ra_staff_shifts')->where('user_id', $user)->whereNull('removed_at')->when($old, fn ($q) => $q->where('id', '!=', $old->id))
                ->where('started_at', '<', $end)->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $start))->exists();
            if ($clash) $bad('start', 'These times overlap another shift for the same person.');
            $row = ['ra_branch_id' => $branch, 'started_at' => $start, 'ended_at' => $end, 'break_seconds' => $break, 'break_started_at' => null,
                'open_user_id' => null, 'updated_at' => now()];
            $id = $old ? (int) $old->id : (int) DB::table('ra_staff_shifts')->insertGetId($row + ['ra_shop_id' => $shop, 'user_id' => $user, 'source' => 'manual',
                'created_by' => $actor->id, 'created_at' => now()]);
            if ($old) DB::table('ra_staff_shifts')->where('id', $id)->update($row);
            if ($from) { DB::table('ra_staff_shift_breaks')->where('ra_staff_shift_id', $id)->delete(); DB::table('ra_staff_shift_breaks')->insert(['ra_shop_id' => $shop, 'ra_staff_shift_id' => $id, 'started_at' => $from, 'ended_at' => $to, 'created_at' => now(), 'updated_at' => now()]); }
            $this->recordEdit($actor, $id, $old ? 'changed' : 'added', $old, DB::table('ra_staff_shifts')->find($id), $d['reason']);
            return $id;
        }, 3);
    }

    public function removeShift(User $actor, object $shift, string $reason): void
    {
        DB::transaction(function () use ($actor, $shift, $reason) {
            DB::table('ra_shops')->where('id', $actor->ra_shop_id)->lockForUpdate()->first();
            $old = DB::table('ra_staff_shifts')->where('id', $shift->id)->whereNull('removed_at')->lockForUpdate()->first();
            abort_unless($old, 409, 'This shift has already been removed.');
            $this->assertNotInPayRun((int) $actor->ra_shop_id, self::local($old->started_at)->toDateString());
            DB::table('ra_staff_shifts')->where('id', $old->id)->update(['removed_at' => now(), 'open_user_id' => null, 'updated_at' => now()]);
            $this->recordEdit($actor, (int) $old->id, 'removed', $old, null, $reason);
        }, 3);
    }

    private function recordEdit(User $actor, int $id, string $action, ?object $before, ?object $after, string $reason): void
    {
        $pick = fn (?object $s) => $s ? json_encode(['branch' => (int) $s->ra_branch_id, 'start' => (string) $s->started_at, 'end' => $s->ended_at ? (string) $s->ended_at : null, 'break_seconds' => (int) $s->break_seconds]) : null;
        DB::table('ra_staff_shift_edits')->insert(['ra_shop_id' => $actor->ra_shop_id, 'ra_staff_shift_id' => $id, 'actor_id' => $actor->id, 'action' => $action,
            'before' => $pick($before), 'after' => $pick($after), 'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($actor, 'staff_hours.shift_'.$action, ['shift_id' => $id, 'user_id' => (int) ($after ?? $before)->user_id]);
    }

    public function edits(int $shift): Collection
    {
        return DB::table('ra_staff_shift_edits as e')->leftJoin('users as u', 'u.id', '=', 'e.actor_id')->where('e.ra_staff_shift_id', $shift)
            ->orderByDesc('e.id')->get(['e.*', 'u.name as actor']);
    }

    private function audit(User $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor->id, 'ra_shop_id' => $actor->ra_shop_id, 'action' => $action, 'details' => json_encode($details),
            'created_at' => now(), 'updated_at' => now()]);
    }

    // ---- Pay ------------------------------------------------------------------------------------

    public function saveRate(User $owner, int $user, int $hourlyPence, string $startsOn): void
    {
        if (!$this->team($owner)->has($user)) throw ValidationException::withMessages(['user_id' => 'Choose someone from your team.']);
        DB::transaction(function () use ($owner, $user, $hourlyPence, $startsOn) {
            DB::table('ra_shops')->where('id', $owner->ra_shop_id)->lockForUpdate()->first();
            $used = DB::table('ra_staff_pay_lines as l')->join('ra_staff_pay_runs as r', 'r.id', '=', 'l.ra_staff_pay_run_id')
                ->where('l.user_id', $user)->where('r.status', 'open')->where('r.to_date', '>=', $startsOn)->max('r.to_date');
            if ($used) throw ValidationException::withMessages(['starts_on' => 'Pay is already worked out up to '.CarbonImmutable::parse($used)->format('j M Y').'. Start the new rate after that date, or cancel the pay run first.']);
            DB::table('ra_staff_pay_rates')->updateOrInsert(['user_id' => $user, 'starts_on' => $startsOn],
                ['ra_shop_id' => $owner->ra_shop_id, 'hourly_pence' => $hourlyPence, 'created_by' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($owner, 'staff_hours.rate_saved', ['user_id' => $user, 'starts_on' => $startsOn]);
        }, 3);
    }

    /** Newest first, per person. */
    public function rates(int $shop): Collection
    {
        return DB::table('ra_staff_pay_rates')->where('ra_shop_id', $shop)->orderByDesc('starts_on')->get()
            ->each(fn ($r) => $r->starts_on = substr((string) $r->starts_on, 0, 10))->groupBy('user_id');
    }

    /** What each person earned between two dates, before anything is saved. */
    public function workOut(int $shop, string $from, string $to): array
    {
        $rates = $this->rates($shop);
        $lines = [];
        $blank = ['minutes' => 0, 'unpriced_minutes' => 0, 'pence_minutes' => 0, 'commission_pence' => 0];
        foreach ($this->shifts($shop, $from, $to) as $s) {
            $l = $lines[$s->user_id] ?? $blank;
            $rate = ($rates[$s->user_id] ?? collect())->first(fn ($r) => $r->starts_on <= $s->day);
            $l['minutes'] += $s->minutes;
            $rate ? $l['pence_minutes'] += $s->minutes * (int) $rate->hourly_pence : $l['unpriced_minutes'] += $s->minutes;
            $lines[$s->user_id] = $l;
        }
        if ($this->commissions->enabled($shop)) {
            [$a, $b] = self::range($from, $to);
            foreach ($this->commissions->report($shop, $a, $b)['employees'] as $e) {
                if ($e['net_pence'] === 0) continue;
                $lines[$e['user_id']] = $lines[$e['user_id']] ?? $blank;
                $lines[$e['user_id']]['commission_pence'] = $e['net_pence'];
            }
        }
        return array_map(function ($l) {
            $l['hours_pence'] = (int) round($l['pence_minutes'] / 60);
            unset($l['pence_minutes']);
            return $l + ['total_pence' => $l['hours_pence'] + $l['commission_pence']];
        }, $lines);
    }

    public function createRun(User $owner, string $from, string $to): int
    {
        $bad = fn (string $m) => throw ValidationException::withMessages(['from' => $m]);
        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > 61) $bad('Choose a period of up to two months.');
        if ($to >= CarbonImmutable::now(self::TZ)->toDateString()) $bad('Choose a period that has finished, so no more hours can be added to it.');
        return DB::transaction(function () use ($owner, $from, $to, $bad) {
            $shop = (int) $owner->ra_shop_id;
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $clash = DB::table('ra_staff_pay_runs')->where('ra_shop_id', $shop)->where('status', 'open')->where('from_date', '<=', $to)->where('to_date', '>=', $from)->first();
            if ($clash) $bad('These dates overlap the pay run for '.CarbonImmutable::parse($clash->from_date)->format('j M').' to '.CarbonImmutable::parse($clash->to_date)->format('j M Y').'.');
            $open = $this->shifts($shop, $from, $to)->whereNull('ended_at');
            if ($open->isNotEmpty()) $bad('Someone is still clocked in for this period: '.$open->pluck('person')->unique()->implode(', ').'. Clock them out or correct the shift first.');
            $lines = $this->workOut($shop, $from, $to);
            if (!$lines) $bad('There are no hours or commission in this period.');
            $id = DB::table('ra_staff_pay_runs')->insertGetId(['ra_shop_id' => $shop, 'from_date' => $from, 'to_date' => $to, 'status' => 'open', 'created_by' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($lines as $user => $l) DB::table('ra_staff_pay_lines')->insert($l + ['ra_shop_id' => $shop, 'ra_staff_pay_run_id' => $id, 'user_id' => $user, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($owner, 'staff_hours.pay_run_created', ['pay_run_id' => $id, 'from' => $from, 'to' => $to]);
            return (int) $id;
        }, 3);
    }

    public function run(int $shop, int $id): object
    {
        $run = DB::table('ra_staff_pay_runs')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($run, 404);
        $run->lines = DB::table('ra_staff_pay_lines as l')->join('users as u', 'u.id', '=', 'l.user_id')->where('l.ra_staff_pay_run_id', $id)->orderBy('u.name')->get(['l.*', 'u.name as person']);
        return $run;
    }

    /** Bonus or deduction while the line is unpaid. */
    public function setExtra(User $owner, int $run, int $line, int $pence, ?string $note): void
    {
        $this->changeLine($owner, $run, $line, 'extra_saved', function ($l) use ($pence, $note) {
            if ($pence !== 0 && !$note) throw ValidationException::withMessages(['extra_note' => 'Say what the extra amount is for.']);
            return ['extra_pence' => $pence, 'extra_note' => $pence === 0 ? null : $note, 'total_pence' => $l->hours_pence + $l->commission_pence + $pence];
        });
    }

    /** Records a payment already made outside the POS. */
    public function markPaid(User $owner, int $run, int $line, array $d): void
    {
        $this->changeLine($owner, $run, $line, 'paid_recorded', fn () => ['paid_on' => $d['paid_on'], 'paid_method' => $d['method'], 'paid_reference' => $d['reference'] ?? null, 'paid_recorded_by' => $owner->id]);
    }

    public function undoPaid(User $owner, int $run, int $line): void
    {
        $this->changeLine($owner, $run, $line, 'paid_undone', fn () => ['paid_on' => null, 'paid_method' => null, 'paid_reference' => null, 'paid_recorded_by' => null], true);
    }

    private function changeLine(User $owner, int $run, int $line, string $what, callable $set, bool $paid = false): void
    {
        DB::transaction(function () use ($owner, $run, $line, $what, $set, $paid) {
            $r = DB::table('ra_staff_pay_runs')->where('ra_shop_id', $owner->ra_shop_id)->where('id', $run)->lockForUpdate()->first();
            abort_unless($r, 404);
            abort_unless($r->status === 'open', 409, 'This pay run was cancelled.');
            $l = DB::table('ra_staff_pay_lines')->where('ra_staff_pay_run_id', $run)->where('id', $line)->lockForUpdate()->first();
            abort_unless($l, 404);
            abort_if(($l->paid_on !== null) !== $paid, 409, $paid ? 'This is not marked as paid.' : 'This is already marked as paid.');
            DB::table('ra_staff_pay_lines')->where('id', $line)->update($set($l) + ['updated_at' => now()]);
            $this->audit($owner, 'staff_hours.'.$what, ['pay_run_id' => $run, 'user_id' => (int) $l->user_id]);
        }, 3);
    }

    /** Cancelling frees the hours so they can be corrected and worked out again. Not once anyone is marked as paid. */
    public function cancelRun(User $owner, int $id): void
    {
        DB::transaction(function () use ($owner, $id) {
            $r = DB::table('ra_staff_pay_runs')->where('ra_shop_id', $owner->ra_shop_id)->where('id', $id)->lockForUpdate()->first();
            abort_unless($r, 404);
            abort_unless($r->status === 'open', 409, 'This pay run is already cancelled.');
            abort_if(DB::table('ra_staff_pay_lines')->where('ra_staff_pay_run_id', $id)->whereNotNull('paid_on')->exists(), 409, 'Someone in this pay run is marked as paid. Undo that first.');
            DB::table('ra_staff_pay_runs')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            $this->audit($owner, 'staff_hours.pay_run_cancelled', ['pay_run_id' => $id]);
        }, 3);
    }

    /** Hours inside a pay run are fixed for everyone, so a late addition can't go unpaid unnoticed. */
    private function assertNotInPayRun(int $shop, string $day): void
    {
        if (DB::table('ra_staff_pay_runs')->where('ra_shop_id', $shop)->where('status', 'open')->where('from_date', '<=', $day)->where('to_date', '>=', $day)->exists()) {
            throw ValidationException::withMessages(['start' => 'Pay is already worked out for that day. The owner can cancel the pay run to change it.']);
        }
    }

    // ---- Productivity and activity --------------------------------------------------------------

    /** Hours, sales and finished repairs per person. Branches null means every branch. */
    public function productivity(int $shop, string $from, string $to, Collection $team, ?array $branches): array
    {
        [$a, $b] = self::range($from, $to);
        $in = fn ($q, string $col) => $branches === null ? $q : $q->whereIn($col, $branches);
        $hours = $this->shifts($shop, $from, $to, $team->keys()->all(), $branches)->groupBy('user_id')->map->sum('minutes');
        $sales = $in(DB::table('ra_sales')->where('ra_shop_id', $shop)->where('status', 'completed')->where('created_at', '>=', $a)->where('created_at', '<', $b), 'ra_branch_id')
            ->groupBy('user_id')->selectRaw('user_id, COUNT(*) n, SUM(total_pence) p')->get()->keyBy('user_id');
        $refunds = $in(DB::table('ra_sale_refunds as f')->join('ra_sales as s', 's.id', '=', 'f.ra_sale_id')->where('f.ra_shop_id', $shop)->where('f.status', 'completed')
            ->where('f.completed_at', '>=', $a)->where('f.completed_at', '<', $b), 's.ra_branch_id')->groupBy('s.user_id')->selectRaw('s.user_id, SUM(f.amount_pence) p')->pluck('p', 'user_id');
        $booked = $in(DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('created_at', '>=', $a)->where('created_at', '<', $b), 'ra_branch_id')
            ->groupBy('created_by')->selectRaw('created_by, COUNT(*) n')->pluck('n', 'created_by');
        // A repair counts once, for whoever it is assigned to, or else whoever marked it finished.
        $finished = $in(DB::table('ra_repair_events as e')->join('ra_repairs as r', 'r.id', '=', 'e.ra_repair_id')->where('r.ra_shop_id', $shop)
            ->whereIn('e.new_status', ['ready', 'completed'])->where('e.created_at', '>=', $a)->where('e.created_at', '<', $b), 'r.ra_branch_id')
            ->orderBy('e.id')->get(['r.id', 'r.assigned_to', 'e.user_id'])->unique('id')->countBy(fn ($r) => (int) ($r->assigned_to ?: $r->user_id));
        $out = [];
        foreach ($team as $id => $u) {
            $m = (int) ($hours[$id] ?? 0); $net = (int) ($sales[$id]->p ?? 0) - (int) ($refunds[$id] ?? 0);
            $row = ['person' => $u->name, 'minutes' => $m, 'sales' => (int) ($sales[$id]->n ?? 0), 'net_pence' => $net, 'booked' => (int) ($booked[$id] ?? 0),
                'finished' => (int) ($finished[$id] ?? 0), 'per_hour_pence' => $m >= 60 ? (int) round($net * 60 / $m) : null];
            if ($m || $row['sales'] || $net || $row['booked'] || $row['finished']) $out[] = $row;
        }
        usort($out, fn ($x, $y) => $y['net_pence'] <=> $x['net_pence'] ?: strcmp($x['person'], $y['person']));
        return $out;
    }

    public function activity(int $shop, string $from, string $to, ?int $user)
    {
        [$a, $b] = self::range($from, $to);
        return DB::table('ra_audit_logs as l')->join('users as u', 'u.id', '=', 'l.actor_id')->where('l.ra_shop_id', $shop)->where('u.ra_shop_id', $shop)
            ->where('l.created_at', '>=', $a)->where('l.created_at', '<', $b)->when($user, fn ($q) => $q->where('l.actor_id', $user))
            ->orderByDesc('l.id')->select(['l.id', 'l.action', 'l.created_at', 'u.name as person'])->simplePaginate(50)->withQueryString();
    }

    /** "staff_hours.shift_changed" => ["Staff hours", "Shift changed"]. */
    public static function words(string $action): array
    {
        $p = explode('.', $action, 2);
        $w = fn (string $s) => ucfirst(trim(preg_replace('/[^a-z0-9]+/i', ' ', $s)));
        return count($p) === 2 ? [$w($p[0]), $w($p[1])] : ['Other', $w($p[0])];
    }
}
