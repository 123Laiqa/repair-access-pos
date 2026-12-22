<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\EmployeeDayPlan;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkTask;
use App\Services\ClientActivityService;
use App\Services\EmployeeDayPlanner;
use App\Services\TicketService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * CRM staff app, batch 2: clients (look up, notes, follow-ups), new tickets, ticket assignment and My day.
 * Every call goes through the same services, visibility scopes and capabilities as the web CRM pages
 * (ClientController, ChatController::confirm, ChatTaskActions, EmployeeDayPlannerController). No finance, payroll, HR or admin.
 */
class MobileStaffMoreController extends Controller
{
    private const CLOSED_TICKET = ['resolved', 'closed'];

    // ---- Clients -----------------------------------------------------

    public function clients(Request $r)
    {
        $q = Client::query()->visibleTo($r->user());
        if ($s = trim((string) $r->query('q'))) {
            $s = mb_substr($s, 0, 80);
            $q->where(fn ($w) => $w->where('legal_name', 'like', "%$s%")->orWhere('trading_name', 'like', "%$s%"));
        }
        $rows = $q->orderBy('legal_name')->limit(50)->get();
        return response()->json(['clients' => $rows->map(fn (Client $c) => ['id' => $c->id, 'name' => $c->displayName(), 'status' => $c->status])->values()]);
    }

    public function client(Request $r, int $id)
    {
        $u = $r->user();
        $c = $this->visibleClient($u, $id);
        $tickets = Ticket::query()->visibleTo($u)->where('client_id', $c->id)->whereNotIn('status', self::CLOSED_TICKET)->latest('id')->limit(20)->get();
        $tasks = WorkTask::query()->visibleTo($u)->where('client_id', $c->id)->whereIn('status', ['todo', 'in_progress', 'paused', 'blocked', 'review'])->orderBy('due_at')->limit(20)->get();
        $activities = $c->activities()->latest('id')->limit(30)->get();
        return response()->json(['client' => [
            'id' => $c->id, 'name' => $c->displayName(), 'legal_name' => $c->legal_name, 'status' => $c->status,
            'open_tickets' => $tickets->map(fn (Ticket $t) => ['id' => $t->id, 'reference' => $t->reference(), 'subject' => $t->subject, 'status' => $t->status, 'priority' => $t->priority])->values(),
            'open_tasks' => $tasks->map(fn (WorkTask $t) => ['id' => $t->id, 'title' => $t->title, 'status' => $t->status, 'due_at' => $t->due_at?->toIso8601String()])->values(),
            'activity' => $activities->map(fn ($a) => ['id' => $a->id, 'type' => $a->type, 'summary' => $a->summary, 'by' => $a->actor_label,
                'next_action' => $a->next_action, 'next_action_due_at' => $a->next_action_due_at ? Carbon::parse($a->next_action_due_at)->toIso8601String() : null,
                'at' => $a->created_at?->toIso8601String()])->values(),
        ]]);
    }

    /** Internal note, or a follow-up with a date: the same record the web "add note" and the CRM assistant make. */
    public function clientNote(Request $r, int $id, ClientActivityService $activity)
    {
        $u = $r->user();
        $c = $this->visibleClient($u, $id);
        $d = $r->validate(['summary' => 'required|string|max:5000', 'due_on' => 'nullable|date_format:Y-m-d']);
        $tz = config('crm.office_timezone');
        $fields = ['channel' => 'note', 'summary' => trim($d['summary'])];
        if (!empty($d['due_on'])) {
            $date = Carbon::createFromFormat('!Y-m-d', $d['due_on'], $tz);
            if ($date->lt(now($tz)->startOfDay())) {
                return response()->json(['message' => 'Choose today or a future date.', 'errors' => ['due_on' => ['Choose today or a future date.']]], 422);
            }
            $fields['next_action'] = mb_strimwidth($fields['summary'], 0, 190);
            $fields['next_action_due_at'] = $date->utc();
        }
        $activity->log($c, $u, $fields);
        AuditLog::record('mobile.client_note', $c, ['follow_up' => !empty($d['due_on'])], $u);
        return $this->client($r, $id);
    }

    // ---- New ticket and assignment -----------------------------------

    public function ticketOptions(Request $r)
    {
        $u = $r->user();
        $priorities = config('crm.ticket.priorities') ?? [];
        return response()->json([
            'categories' => array_values(config('crm.ticket.categories') ?? []),
            'priorities' => array_map(fn ($k, $v) => ['value' => $k, 'label' => is_array($v) ? ($v[0] ?? $k) : (is_string($v) ? $v : $k)], array_keys($priorities), $priorities),
            'can_assign' => $u->can_('tickets.assign'),
            'staff' => $u->can_('tickets.assign') ? User::where('status', 'active')->orderBy('name')->get(['id', 'name'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values() : [],
        ]);
    }

    public function createTicket(Request $r, TicketService $tickets)
    {
        $u = $r->user();
        $d = $r->validate([
            'client_id' => 'required|integer',
            'category' => ['required', Rule::in(config('crm.ticket.categories') ?? [])],
            'priority' => ['required', Rule::in(array_keys(config('crm.ticket.priorities') ?? []))],
            'subject' => 'required|string|max:190', 'description' => 'required|string|max:10000',
            'idempotency_key' => 'required|uuid',
        ], ['client_id.required' => 'Choose the client.']);
        $this->visibleClient($u, (int) $d['client_id']);
        try {
            [$ticket, $created] = $tickets->create($d + ['source' => 'office'], $u);
        } catch (QueryException $e) {
            // A retried tap: the unique key kept the first one.
            $ticket = Ticket::where('created_by_user_id', $u->id)->where('idempotency_key', $d['idempotency_key'])->firstOrFail();
            $created = false;
        }
        if ($created) AuditLog::record('mobile.ticket_created', $ticket, ['via' => 'mobile'], $u);
        return response()->json(['id' => $ticket->id, 'reference' => $ticket->reference(), 'created' => $created], $created ? 201 : 200);
    }

    public function assignTicket(Request $r, int $id, TicketService $tickets)
    {
        $u = $r->user();
        abort_unless($u->can_('tickets.assign'), 403);
        $t = Ticket::query()->visibleTo($u)->whereKey($id)->first();
        abort_unless($t, 404);
        $d = $r->validate(['assigned_user_id' => 'required|integer|min:1']);
        $to = User::where('status', 'active')->find($d['assigned_user_id']);
        if (!$to) return response()->json(['message' => 'Choose an active staff member.', 'errors' => ['assigned_user_id' => ['Choose an active staff member.']]], 422);
        if ($t->assigned_user_id !== $to->id) {
            $tickets->assign($t, $to->id, $t->team_id, $u);
            AuditLog::record('mobile.ticket_assign', $t, ['to' => $to->id], $u);
        }
        return app(MobileStaffController::class)->ticket($r, $id);
    }

    // ---- My day (the web "My day" planner) ---------------------------

    public function myDay(Request $r, EmployeeDayPlanner $planner)
    {
        $u = $r->user();
        $tz = $planner->timezone($u);
        $date = $r->validate(['date' => 'sometimes|date_format:Y-m-d'])['date'] ?? CarbonImmutable::now($tz)->toDateString();
        $plan = EmployeeDayPlan::where('user_id', $u->id)->where('work_date', $date)->first();
        // Same filter as the web page: personal blocks and blocks for tasks the person still owns.
        $blocks = $plan ? $plan->blocks()->whereNot('status', 'rescheduled')->where(function ($q) use ($u) {
            $q->whereNull('source_key')->orWhere('source_key', 'like', 'personal:%')->orWhereHas('task', fn ($t) => $t->where('owner_user_id', $u->id));
        })->orderBy('starts_at')->get() : collect();
        $now = CarbonImmutable::now('UTC');
        $due = $planner->reminders($u)->pluck('id')->all();
        return response()->json([
            'date' => $date, 'timezone' => $tz, 'planned' => (bool) $plan,
            'starts_at' => $plan ? Carbon::parse($plan->starts_at)->toIso8601String() : null,
            'ends_at' => $plan ? Carbon::parse($plan->ends_at)->toIso8601String() : null,
            'focus' => $plan ? ($plan->settings['focus'] ?? null) : null,
            'blocks' => $blocks->map(fn ($b) => ['id' => $b->id, 'kind' => $b->kind, 'title' => $b->title, 'status' => $b->status, 'task_id' => $b->work_task_id,
                'starts_at' => Carbon::parse($b->starts_at)->toIso8601String(), 'ends_at' => Carbon::parse($b->ends_at)->toIso8601String(),
                'can_check_in' => $b->kind === 'work' && $b->status === 'planned' && Carbon::parse($b->starts_at)->lte($now),
                'check_in_due' => in_array($b->id, $due, true), 'note' => $b->answer_note])->values(),
        ]);
    }

    public function checkIn(Request $r, int $block, EmployeeDayPlanner $planner)
    {
        $d = $r->validate(['response' => 'required|in:done,more_time,blocked', 'minutes' => 'nullable|required_if:response,more_time|integer|between:5,240',
            'note' => 'nullable|string|max:500', 'evidence_url' => 'nullable|url:https|max:500']);
        $plan = $planner->answer($r->user(), $block, $d);
        AuditLog::record('mobile.day_check_in', $plan, ['block' => $block, 'response' => $d['response']], $r->user());
        $r->query->set('date', Carbon::parse($plan->work_date)->toDateString());
        return $this->myDay($r, $planner);
    }

    // ---- Helpers -----------------------------------------------------

    private function visibleClient(User $u, int $id): Client
    {
        $c = Client::query()->visibleTo($u)->whereKey($id)->first();
        abort_unless($c, 404);
        return $c;
    }
}
