<?php

namespace App\Services\Tickets;

use App\Models\User;
use App\Services\RaStaffHours;
use App\Support\RaShopFeatures;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Ticket extras (switch ticket-tools). The nine built-in stages stay in ra_repairs.status, so customer messages, collection
 * checks and reports are unchanged. A shop's own statuses are names within a stage, kept in ra_repair_extras.
 */
final class RaTicketTools
{
    public const STAGES = ['pending' => ['Pending', 'grey'], 'diagnosing' => ['Diagnosing', 'purple'], 'waiting_approval' => ['Waiting approval', 'amber'], 'waiting_parts' => ['Waiting parts', 'orange'],
        'in_progress' => ['In progress', 'blue'], 'ready' => ['Ready', 'green'], 'completed' => ['Completed', 'teal'], 'collected' => ['Collected', 'grey'], 'cancelled' => ['Cancelled', 'red']];
    /** key => [name, background, text] */
    public const COLOURS = ['grey' => ['Grey', '#e8edf2', '#33475b'], 'blue' => ['Blue', '#dfedff', '#0f4f94'], 'teal' => ['Teal', '#d9f3f1', '#0b5a56'], 'green' => ['Green', '#dcf5e4', '#14613a'],
        'amber' => ['Amber', '#fdf0cd', '#6f4c00'], 'orange' => ['Orange', '#ffe6d3', '#8a3c06'], 'red' => ['Red', '#fde2e1', '#94231f'], 'pink' => ['Pink', '#fde3f0', '#8a1c57'], 'purple' => ['Purple', '#ece5fd', '#4f2f9b'], 'brown' => ['Brown', '#efe6de', '#5e3f24']];
    public const TASKS = ['repair' => 'Repair', 'check' => 'Check only', 'warranty' => 'Warranty return', 'data' => 'Data transfer', 'unlock' => 'Unlock', 'other' => 'Other'];
    public const CLOSED = ['completed', 'collected', 'cancelled'];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_ticket_statuses') && RaShopFeatures::allows($shop, 'ticket-tools');
    }

    /** Active statuses in the shop's order. The nine stages are added the first time. */
    public static function statuses(int $shop): Collection
    {
        $q = fn () => DB::table('ra_ticket_statuses')->where('ra_shop_id', $shop)->where('active', true)->orderBy('position')->orderBy('id')->get();
        $rows = $q();
        if ($rows->isNotEmpty()) return $rows;
        DB::transaction(function () use ($shop) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            if (DB::table('ra_ticket_statuses')->where('ra_shop_id', $shop)->exists()) return;
            $i = 0;
            foreach (self::STAGES as $stage => [$name, $colour]) DB::table('ra_ticket_statuses')->insert(['ra_shop_id' => $shop, 'stage' => $stage, 'name' => $name, 'colour' => $colour, 'position' => $i++, 'is_main' => true, 'created_at' => now(), 'updated_at' => now()]);
        });
        return $q();
    }

    /** The status to show: the shop's own one if it still belongs to the ticket's stage, else the main one for that stage. */
    public static function show(Collection $statuses, string $stage, ?int $id): object
    {
        return ($id ? $statuses->first(fn ($s) => (int) $s->id === $id && $s->stage === $stage) : null)
            ?? $statuses->first(fn ($s) => $s->stage === $stage && $s->is_main)
            ?? (object) ['id' => null, 'stage' => $stage, 'name' => ucfirst(str_replace('_', ' ', $stage)), 'colour' => 'grey', 'is_main' => true];
    }

    /** "s12" from a form becomes the shop's status row; anything else is left to the ordinary stage names. */
    public static function pick(int $shop, mixed $value): ?object
    {
        return is_string($value) && preg_match('/^s(\d{1,18})$/', $value, $m) ? self::statuses($shop)->firstWhere('id', (int) $m[1]) : null;
    }

    public static function saveStatus(User $u, ?int $id, string $name, string $colour, ?string $stage): void
    {
        $shop = (int) $u->ra_shop_id;
        $all = self::statuses($shop);
        $name = trim($name);
        if ($all->first(fn ($s) => (int) $s->id !== (int) $id && mb_strtolower($s->name) === mb_strtolower($name))) throw ValidationException::withMessages(['name' => 'You already have a status with this name.']);
        if ($id) {
            abort_unless($all->firstWhere('id', $id), 404);
            DB::table('ra_ticket_statuses')->where('id', $id)->update(['name' => $name, 'colour' => $colour, 'updated_at' => now()]); // the stage never moves, tickets depend on it
        } else {
            if ($all->count() >= 40) throw ValidationException::withMessages(['name' => 'You can have up to 40 statuses.']);
            // Placed after the last status of the same stage.
            $after = (int) $all->where('stage', $stage)->max('position');
            DB::table('ra_ticket_statuses')->where('ra_shop_id', $shop)->where('position', '>', $after)->increment('position');
            $id = DB::table('ra_ticket_statuses')->insertGetId(['ra_shop_id' => $shop, 'stage' => $stage, 'name' => $name, 'colour' => $colour, 'position' => $after + 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        self::audit($u, 'ticket_status.saved', ['status_id' => $id, 'name' => $name]);
    }

    /** Tickets using a removed status show the main status of the same stage. */
    public static function removeStatus(User $u, int $id): void
    {
        $row = self::statuses((int) $u->ra_shop_id)->firstWhere('id', $id);
        abort_unless($row, 404);
        if ($row->is_main) throw ValidationException::withMessages(['status' => 'This status is built in. You can rename it but not remove it.']);
        DB::transaction(function () use ($id) {
            DB::table('ra_repair_extras')->where('ra_ticket_status_id', $id)->update(['ra_ticket_status_id' => null, 'updated_at' => now()]);
            DB::table('ra_ticket_statuses')->where('id', $id)->update(['active' => false, 'updated_at' => now()]);
        });
        self::audit($u, 'ticket_status.removed', ['status_id' => $id, 'name' => $row->name]);
    }

    public static function order(User $u, array $ids): void
    {
        $have = self::statuses((int) $u->ra_shop_id)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $ids = array_values(array_intersect(array_unique(array_map('intval', $ids)), $have));
        foreach (array_merge($ids, array_diff($have, $ids)) as $i => $id) DB::table('ra_ticket_statuses')->where('id', $id)->update(['position' => $i]);
        self::audit($u, 'ticket_status.ordered', []);
    }

    public static function extra(int $repair): ?object
    {
        return DB::table('ra_repair_extras')->where('ra_repair_id', $repair)->first();
    }

    public static function saveExtra(int $shop, int $repair, array $values): void
    {
        DB::table('ra_repair_extras')->insertOrIgnore(['ra_repair_id' => $repair, 'ra_shop_id' => $shop, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_repair_extras')->where('ra_repair_id', $repair)->update($values + ['updated_at' => now()]);
    }

    /**
     * Move a ticket, already checked and locked by the caller, to a stage and optionally one of the shop's statuses in it.
     * False when nothing would change. A change inside one stage is history only: customer messages follow stage changes.
     */
    public static function move(User $u, object $ticket, string $stage, ?object $custom, ?string $note): bool
    {
        $shop = (int) $ticket->ra_shop_id;
        $all = self::statuses($shop);
        $was = self::show($all, $ticket->status, (int) (self::extra((int) $ticket->id)->ra_ticket_status_id ?? 0) ?: null);
        $to = $custom ?? self::show($all, $stage, null);
        if ($ticket->status === $stage && (int) $was->id === (int) $to->id) return false;
        DB::table('ra_repairs')->where('id', $ticket->id)->where('ra_shop_id', $shop)->update(['status' => $stage, 'updated_at' => now()]);
        self::saveExtra($shop, (int) $ticket->id, ['ra_ticket_status_id' => $to->is_main ? null : $to->id]);
        self::event($u, $ticket, $stage, trim(($to->is_main && $was->is_main ? '' : 'Status: '.$was->name.' to '.$to->name.'. ').($note ?? '')) ?: null);
        if (in_array($stage, self::CLOSED, true)) DB::table('ra_repair_times')->where('ra_repair_id', $ticket->id)->whereNull('stopped_at')->update(['stopped_at' => now()]);
        return true;
    }

    public static function event(User $u, object $ticket, string $stage, ?string $note): void
    {
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $ticket->id, 'user_id' => $u->id, 'old_status' => $ticket->status, 'new_status' => $stage, 'note' => $note, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Extra columns, filters and pinned-first order for the tickets list. $q reads ra_repairs as r. */
    public static function list(Builder $q, Request $r, int $shop): Builder
    {
        $q->leftJoin('ra_repair_extras as x', 'x.ra_repair_id', '=', 'r.id')->addSelect(['x.rush', 'x.pinned_at', 'x.task_type', 'x.ra_ticket_status_id']);
        if ($s = self::pick($shop, $r->query('status'))) {
            $others = self::statuses($shop)->where('stage', $s->stage)->where('is_main', false)->pluck('id')->all();
            $q->where('r.status', $s->stage);
            $s->is_main ? $q->where(fn ($w) => $w->whereNull('x.ra_ticket_status_id')->orWhereNotIn('x.ra_ticket_status_id', $others)) : $q->where('x.ra_ticket_status_id', $s->id);
        }
        $days = ['today' => 0, '7' => 6, '30' => 29][$r->query('period')] ?? null;
        $today = now(RaStaffHours::TZ)->startOfDay();
        if ($days !== null) $q->where('r.created_at', '>=', $today->copy()->subDays($days)->utc());
        match ($r->query('show')) {
            'rush' => $q->where('x.rush', true)->whereNotIn('r.status', self::CLOSED),
            'overdue' => $q->where('r.due_date', '<', $today->toDateString())->whereNotIn('r.status', [...self::CLOSED, 'ready']),
            'due' => $q->whereDate('r.due_date', $today->toDateString())->whereNotIn('r.status', self::CLOSED),
            'unassigned' => $q->whereNull('r.assigned_to')->whereNotIn('r.status', self::CLOSED),
            default => null,
        };
        if (ctype_digit((string) $r->query('tech'))) $q->where('r.assigned_to', (int) $r->query('tech'));
        return $q->orderByRaw('CASE WHEN x.pinned_at IS NULL THEN 1 ELSE 0 END')->orderByDesc('x.pinned_at');
    }

    /** Start or stop this person's timer. Starting one stops any other job they were timing. */
    public static function timer(User $u, object $ticket, bool $start): void
    {
        DB::transaction(function () use ($u, $ticket, $start) {
            DB::table('users')->where('id', $u->id)->lockForUpdate()->first();
            $open = DB::table('ra_repair_times')->where('user_id', $u->id)->whereNull('stopped_at');
            if ($start && (clone $open)->where('ra_repair_id', $ticket->id)->exists()) return;
            if ($start && in_array($ticket->status, self::CLOSED, true)) throw ValidationException::withMessages(['timer' => 'This job is finished, so its timer cannot start.']);
            ($start ? $open : $open->where('ra_repair_id', $ticket->id))->update(['stopped_at' => now()]);
            if ($start) DB::table('ra_repair_times')->insert(['ra_shop_id' => $ticket->ra_shop_id, 'ra_repair_id' => $ticket->id, 'user_id' => $u->id, 'started_at' => now()]);
        });
    }

    /** @return array{seconds: int, mine: bool, people: array<string, int>} */
    public static function time(int $repair, int $user): array
    {
        $rows = DB::table('ra_repair_times as t')->leftJoin('users as u', 'u.id', '=', 't.user_id')->where('t.ra_repair_id', $repair)->get(['t.*', 'u.name']);
        $people = [];
        foreach ($rows as $r) $people[$r->name ?? 'Staff'] = ($people[$r->name ?? 'Staff'] ?? 0) + max(0, (strtotime($r->stopped_at ?? (string) now()) - strtotime($r->started_at)));
        return ['seconds' => array_sum($people), 'mine' => $rows->contains(fn ($r) => (int) $r->user_id === $user && !$r->stopped_at), 'people' => $people];
    }

    public static function hm(int $s): string
    {
        return $s < 60 ? ($s ? 'Under a minute' : 'No time yet') : trim(($s >= 3600 ? intdiv($s, 3600).'h ' : '').intdiv($s % 3600, 60).'m');
    }

    public static function audit(User $u, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
