<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkTask;
use App\Services\TicketService;
use App\Services\Totp;
use App\Services\WorkTaskService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * CRM staff app (pilot): assigned tasks, follow-ups and support tickets.
 * Reuses the web CRM's sign-in, two-step codes, capabilities, visibility scopes and services; never widens access.
 * Finance, payroll, HR and admin are deliberately not exposed here.
 */
class MobileStaffController extends Controller
{
    private const OPEN_TASK = ['todo', 'in_progress', 'paused', 'blocked', 'review'];

    /** Changes when the password or two-step secret changes, which signs every phone out. */
    public static function stamp(User $u): string
    {
        return hash('sha256', $u->password.'|'.$u->mfa_secret);
    }

    public function login(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string|max:200', 'device_name' => 'nullable|string|max:80', 'platform' => 'required|in:android,ios,web']);
        $key = 'login:' . strtolower($d['email']) . '|' . $r->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) return response()->json(['error' => 'too_many', 'message' => 'Too many attempts. Try again in a minute.'], 429);
        $user = User::where('email', $d['email'])->where('status', 'active')->first();
        if (!$user || !Hash::check($d['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            return response()->json(['error' => 'invalid', 'message' => 'Those details did not match an active account.'], 422);
        }
        RateLimiter::clear($key);
        if (!$user->hasMfa()) return response()->json(['error' => 'mfa_setup_required', 'message' => 'Set up two-step sign-in in the CRM on the web first, then sign in here.'], 403);
        $raw = Str::random(48);
        DB::table('crm_mobile_tokens')->where('user_id', $user->id)->where('kind', 'challenge')->delete();
        DB::table('crm_mobile_tokens')->insert(['user_id' => $user->id, 'kind' => 'challenge', 'token_hash' => hash('sha256', $raw), 'device_name' => $d['device_name'] ?? null,
            'platform' => $d['platform'], 'expires_at' => now()->addMinutes(5), 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['challenge' => $raw, 'expires_in' => 300]);
    }

    public function mfa(Request $r)
    {
        $d = $r->validate(['challenge' => 'required|string|max:100', 'code' => 'required|string|max:20']);
        $row = DB::table('crm_mobile_tokens')->where('token_hash', hash('sha256', $d['challenge']))->where('kind', 'challenge')->first();
        if (!$row || now()->greaterThan($row->expires_at) || $row->attempts >= 5) {
            if ($row) DB::table('crm_mobile_tokens')->where('id', $row->id)->delete();
            return response()->json(['error' => 'expired', 'message' => 'Sign-in timed out. Start again.'], 422);
        }
        $user = User::where('id', $row->user_id)->where('status', 'active')->first();
        if (!$user || !$user->hasMfa()) return response()->json(['error' => 'expired', 'message' => 'Sign-in timed out. Start again.'], 422);
        $code = trim($d['code']);
        $ok = false;
        $step = Totp::verify($user->mfa_secret, $code);
        if ($step !== null && $step > (int) $user->mfa_last_step) {
            $user->forceFill(['mfa_last_step' => $step])->save();
            $ok = true;
        } elseif ($step === null) {
            $codes = $user->mfa_recovery_codes ?? [];
            foreach ($codes as $i => $hash) {
                if (Hash::check(strtoupper($code), $hash)) {
                    unset($codes[$i]);
                    $user->forceFill(['mfa_recovery_codes' => array_values($codes)])->save();
                    AuditLog::record('auth.recovery_code_used', $user, ['remaining' => count($codes), 'via' => 'mobile'], $user);
                    $ok = true;
                    break;
                }
            }
        }
        if (!$ok) {
            DB::table('crm_mobile_tokens')->where('id', $row->id)->increment('attempts');
            return response()->json(['error' => 'bad_code', 'message' => 'That code is not right.'], 422);
        }
        $raw = Str::random(64);
        DB::transaction(function () use ($row, $user, $raw) {
            DB::table('crm_mobile_tokens')->where('id', $row->id)->delete();
            DB::table('crm_mobile_tokens')->insert(['user_id' => $user->id, 'kind' => 'session', 'token_hash' => hash('sha256', $raw), 'stamp' => self::stamp($user), 'device_name' => $row->device_name,
                'platform' => $row->platform, 'expires_at' => now()->addDays((int) config('crm_mobile.session_days', 30)), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $user->forceFill(['last_login_at' => now()])->save();
        });
        AuditLog::record('auth.login', $user, ['via' => 'mobile', 'platform' => $row->platform], $user);
        return response()->json(['token' => $raw, 'user' => $this->me($user)]);
    }

    public function logout(Request $r)
    {
        DB::table('crm_mobile_tokens')->where('id', $r->attributes->get('crm_mobile_token_id'))->update(['revoked_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function home(Request $r)
    {
        $u = $r->user();
        $tasks = WorkTask::query()->visibleTo($u)->where('owner_user_id', $u->id)->whereIn('status', self::OPEN_TASK);
        return response()->json([
            'user' => $this->me($u),
            'counts' => [
                'tasks' => (clone $tasks)->count(),
                'tasks_overdue' => (clone $tasks)->where('due_at', '<', now())->count(),
                'reviews' => $this->reviewQuery($u)->count(),
                'follow_ups_due' => $this->followUpQuery($u)->where('next_callback_at', '<=', now()->endOfDay())->count(),
                'tickets' => Ticket::query()->visibleTo($u)->where('assigned_user_id', $u->id)->whereNotIn('status', ['resolved', 'closed'])->count(),
            ],
        ]);
    }

    // ---- Tasks ---------------------------------------------------------

    public function tasks(Request $r)
    {
        $u = $r->user();
        $view = $r->query('view', 'mine');
        $q = match ($view) {
            'review' => $this->reviewQuery($u),
            'done' => WorkTask::query()->visibleTo($u)->where('owner_user_id', $u->id)->where('status', 'done')->where('completed_at', '>=', now()->subDays(14)),
            default => WorkTask::query()->visibleTo($u)->where('owner_user_id', $u->id)->whereIn('status', self::OPEN_TASK),
        };
        return response()->json(['view' => $view, 'tasks' => $q->with(['client', 'branch'])->orderBy('due_at')->limit(100)->get()->map(fn ($t) => $this->taskRow($t))->values()]);
    }

    public function task(Request $r, int $id)
    {
        $t = $this->visibleTask($r->user(), $id);
        $t->load(['client', 'branch', 'owner', 'reviewer']);
        $tpl = config("crm.work.templates.{$t->kind}.{$t->template}") ?? [];
        return response()->json(['task' => $this->taskRow($t) + [
            'instructions' => $t->instructions, 'evidence_type' => $tpl['evidence'] ?? 'note', 'evidence_url' => $t->evidence_url, 'evidence_note' => $t->evidence_note,
            'owner' => $t->owner?->name, 'reviewer' => $t->reviewer?->name, 'minutes_spent' => $t->actualMinutes(), 'actions' => $this->taskActions($r->user(), $t),
        ]]);
    }

    public function taskAction(Request $r, int $id, WorkTaskService $svc)
    {
        $u = $r->user();
        $t = $this->visibleTask($u, $id);
        $a = $r->validate(['action' => 'required|in:start,pause,block,finish,approve,return'])['action'];
        match ($a) {
            'start' => $svc->start($t, $u),
            'pause' => $svc->pause($t, $u),
            'block' => $svc->pause($t, $u, $r->validate(['blocker' => 'required|string|max:500'])['blocker']),
            'finish' => $svc->finish($t, $u, $r->input('evidence_url'), $r->input('evidence_note')),
            'approve' => $svc->review($t, $u, true),
            'return' => $svc->review($t, $u, false, $r->validate(['note' => 'required|string|max:480'])['note']),
        };
        AuditLog::record('mobile.work_action', $t, ['action' => $a], $u);
        return $this->task($r, $id);
    }

    // ---- Follow-ups (lead callbacks) ----------------------------------

    public function followUps(Request $r)
    {
        $rows = $this->followUpQuery($r->user())->orderBy('next_callback_at')->limit(100)->get();
        return response()->json(['follow_ups' => $rows->map(fn (Lead $l) => [
            'id' => $l->id, 'company' => $l->company, 'contact_name' => $l->contact_name, 'status' => $l->status, 'next_action' => $l->next_action,
            'next_callback_at' => $l->next_callback_at?->toIso8601String(), 'overdue' => $l->next_callback_at?->isPast() ?? false,
            // Same rule as the web call queue: no number unless calling is permitted.
            'phone' => ($l->calling_permission === 'yes' && !$l->do_not_call && !$l->suppressed) ? $l->phone : null,
        ])->values()]);
    }

    // ---- Tickets -------------------------------------------------------

    public function tickets(Request $r)
    {
        $u = $r->user();
        $view = $r->query('view', 'mine');
        $q = Ticket::query()->visibleTo($u)->with(['client', 'assignee']);
        match ($view) {
            'open' => $q->whereNotIn('status', ['resolved', 'closed']),
            'unassigned' => $q->whereNull('assigned_user_id')->whereNotIn('status', ['resolved', 'closed']),
            'closed' => $q->whereIn('status', ['resolved', 'closed'])->where('updated_at', '>=', now()->subDays(30)),
            default => $q->where('assigned_user_id', $u->id)->whereNotIn('status', ['resolved', 'closed']),
        };
        $rows = $q->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->orderBy('response_due_at')->limit(100)->get();
        return response()->json(['view' => $view, 'tickets' => $rows->map(fn ($t) => $this->ticketRow($t))->values()]);
    }

    public function ticket(Request $r, int $id)
    {
        $u = $r->user();
        $t = $this->visibleTicket($u, $id);
        $t->load(['client', 'branch', 'assignee', 'team', 'messages.author']);
        $msgs = $u->can_('tickets.internal') ? $t->messages : $t->messages->where('visibility', 'client');
        $canWork = $u->can_('tickets.work') || $t->assigned_user_id === $u->id;
        return response()->json(['ticket' => $this->ticketRow($t) + [
            'description' => $t->description, 'category' => $t->category, 'branch' => $t->branch?->name, 'team' => $t->team?->name,
            'messages' => $msgs->map(fn ($m) => ['id' => $m->id, 'visibility' => $m->visibility, 'body' => $m->body, 'author' => $m->author?->name ?? 'Shop',
                'at' => $m->created_at?->toIso8601String()])->values(),
            'can_work' => $canWork, 'can_note' => $canWork && $u->can_('tickets.internal'),
            'next_statuses' => $canWork ? (config('crm.ticket.transitions')[$t->status] ?? []) : [],
        ]]);
    }

    public function ticketStatus(Request $r, int $id, TicketService $svc)
    {
        $u = $r->user();
        $t = $this->workableTicket($u, $id);
        $svc->transition($t, $r->validate(['status' => ['required', Rule::in(config('crm.ticket.statuses'))]])['status'], $u);
        AuditLog::record('mobile.ticket_status', $t, ['status' => $t->status], $u);
        return $this->ticket($r, $id);
    }

    public function ticketMessage(Request $r, int $id, TicketService $svc)
    {
        $u = $r->user();
        $t = $this->workableTicket($u, $id);
        $d = $r->validate(['body' => 'required|string|max:10000', 'visibility' => ['required', Rule::in(['internal', 'client'])]]);
        if ($d['visibility'] === 'internal') abort_unless($u->can_('tickets.internal'), 403);
        $svc->addMessage($t, $d['body'], $d['visibility'], $u);
        return $this->ticket($r, $id);
    }

    // ---- Helpers -------------------------------------------------------

    private function me(User $u): array
    {
        $labels = config('crm.roles');
        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email,
            'roles' => array_values(array_map(fn ($r) => $labels[$r][0] ?? $r, $u->roles())),
            'can' => ['review_work' => $u->can_('team.workload'), 'internal_notes' => $u->can_('tickets.internal'), 'work_tickets' => $u->can_('tickets.work'), 'assign_tickets' => $u->can_('tickets.assign'),
                // Which web-only sections to offer as links on the phone (the web page still checks access).
                'leads' => $u->can_('leads.create') || $u->can_('leads.work') || $u->can_('leads.view_all'), 'reports' => $u->can_('reports.view'), 'tips' => $u->can_('tips.manage'),
                'releases' => $u->can_('releases.work') || $u->can_('releases.qa') || $u->can_('releases.approve') || $u->can_('product.backlog')]];
    }

    private function reviewQuery(User $u)
    {
        return WorkTask::query()->visibleTo($u)->where('status', 'review')
            ->where(fn ($w) => $w->where('reviewer_user_id', $u->id)->orWhereRaw('? = 1', [(int) $u->can_('team.workload')]));
    }

    private function followUpQuery(User $u)
    {
        return Lead::query()->visibleTo($u)->where('owner_user_id', $u->id)->whereNotNull('next_callback_at')->whereNotIn('status', ['won', 'lost']);
    }

    private function visibleTask(User $u, int $id): WorkTask
    {
        $t = WorkTask::query()->visibleTo($u)->whereKey($id)->first();
        abort_unless($t, 404);
        return $t;
    }

    private function visibleTicket(User $u, int $id): Ticket
    {
        $t = Ticket::query()->visibleTo($u)->whereKey($id)->first();
        abort_unless($t, 404);
        return $t;
    }

    private function workableTicket(User $u, int $id): Ticket
    {
        $t = $this->visibleTicket($u, $id);
        abort_unless($u->can_('tickets.work') || $t->assigned_user_id === $u->id, 403);
        return $t;
    }

    private function taskActions(User $u, WorkTask $t): array
    {
        $mine = $t->owner_user_id === $u->id || $t->lead_user_id === $u->id;
        $a = [];
        if ($mine && in_array($t->status, ['todo', 'paused', 'blocked'], true)) $a[] = 'start';
        if ($mine && $t->status === 'in_progress') array_push($a, 'pause', 'block');
        if ($mine && $t->isOpen() && $t->status !== 'review') $a[] = 'finish';
        if ($t->status === 'review' && ($t->reviewer_user_id === $u->id || $u->can_('team.workload')) && !($t->owner_user_id === $u->id && !$u->can_('team.workload'))) array_push($a, 'approve', 'return');
        return $a;
    }

    private function taskRow(WorkTask $t): array
    {
        return ['id' => $t->id, 'title' => $t->title, 'status' => $t->status, 'kind' => $t->kind, 'client' => $t->client?->trading_name ?? $t->client?->legal_name,
            'branch' => $t->branch?->name, 'due_at' => $t->due_at?->toIso8601String(), 'overdue' => $t->due_at ? $t->isOverdue() : false,
            'estimate_minutes' => $t->estimate_minutes, 'blocker' => $t->blocker, 'needs_review' => (bool) $t->needs_review];
    }

    private function ticketRow(Ticket $t): array
    {
        $open = !in_array($t->status, ['resolved', 'closed'], true);
        return ['id' => $t->id, 'reference' => $t->reference(), 'subject' => $t->subject, 'status' => $t->status, 'priority' => $t->priority,
            'client' => $t->client?->trading_name ?? $t->client?->legal_name, 'assignee' => $t->assignee?->name,
            'response_due_at' => $t->response_due_at?->toIso8601String(), 'overdue' => $open && !$t->first_responded_at && $t->response_due_at && $t->response_due_at->isPast()];
    }
}
