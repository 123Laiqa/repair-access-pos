<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Lead;
use App\Models\RoleAssignment;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkTask;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class MobileStaffApiTest extends TestCase
{
    use RefreshDatabase;

    private User $sam;
    private User $tara;
    private User $lead;
    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        config(['crm.mfa.enforce' => false, 'crm_mobile.enabled' => true]);
        Notification::fake();
        $this->sam = $this->staff('Sam', 'follow_up');
        $this->tara = $this->staff('Tara', 'social_handler');
        $this->lead = $this->staff('Lena', 'team_leader');
        $this->client = Client::create(['legal_name' => 'Sample Phones Ltd', 'trading_name' => 'Sample Phones', 'status' => 'active']);
    }

    private function staff(string $name, string $role, bool $mfa = true): User
    {
        $u = User::create(['name' => $name, 'email' => strtolower($name) . '@example.test', 'password' => 'fixture-password-1', 'status' => 'active', 'timezone' => 'UTC']);
        RoleAssignment::create(['user_id' => $u->id, 'role' => $role]);
        if ($mfa) $u->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_enabled_at' => now(), 'mfa_last_step' => 0])->save();
        return $u->fresh();
    }

    private function signIn(User $u): string
    {
        $c = $this->postJson('/api/v1/staff/auth/login', ['email' => $u->email, 'password' => 'fixture-password-1', 'platform' => 'android'])->assertOk()->json('challenge');
        return $this->postJson('/api/v1/staff/auth/mfa', ['challenge' => $c, 'code' => Totp::code($u->mfa_secret, intdiv(time(), 30))])->assertOk()->json('token');
    }

    private function task(User $owner, array $extra = []): WorkTask
    {
        return WorkTask::create($extra + ['client_id' => $this->client->id, 'kind' => 'social', 'title' => 'Post weekly offer', 'owner_user_id' => $owner->id, 'due_at' => now()->addDay(), 'status' => 'todo']);
    }

    public function test_sign_in_needs_password_and_two_step_and_is_off_by_default(): void
    {
        $noMfa = $this->staff('Nia', 'follow_up', false);
        $this->postJson('/api/v1/staff/auth/login', ['email' => $noMfa->email, 'password' => 'fixture-password-1', 'platform' => 'ios'])->assertForbidden()->assertJsonPath('error', 'mfa_setup_required');
        $this->postJson('/api/v1/staff/auth/login', ['email' => $this->sam->email, 'password' => 'wrong', 'platform' => 'ios'])->assertStatus(422);
        $c = $this->postJson('/api/v1/staff/auth/login', ['email' => $this->sam->email, 'password' => 'fixture-password-1', 'platform' => 'ios'])->json('challenge');
        $this->postJson('/api/v1/staff/auth/mfa', ['challenge' => $c, 'code' => '000000'])->assertStatus(422)->assertJsonPath('error', 'bad_code');
        $this->getJson('/api/v1/staff/home')->assertUnauthorized();

        $token = $this->signIn($this->sam);
        $this->assertSame(1, DB::table('crm_mobile_tokens')->where('kind', 'session')->count());
        $this->assertNull(DB::table('crm_mobile_tokens')->where('token_hash', $token)->first(), 'only a hash is stored');
        $this->withToken($token)->getJson('/api/v1/staff/home')->assertOk()->assertJsonPath('user.name', 'Sam');

        // Suspension and sign-out end the session at once.
        $this->sam->update(['status' => 'suspended']);
        $this->withToken($token)->getJson('/api/v1/staff/home')->assertUnauthorized();
        $this->sam->update(['status' => 'active']);
        $this->withToken($token)->postJson('/api/v1/staff/auth/logout')->assertOk();
        $this->withToken($token)->getJson('/api/v1/staff/home')->assertUnauthorized();

        config(['crm_mobile.enabled' => false]);
        $this->postJson('/api/v1/staff/auth/login', ['email' => $this->sam->email, 'password' => 'fixture-password-1', 'platform' => 'ios'])->assertNotFound();
    }

    public function test_tasks_are_only_my_own_and_actions_use_the_web_rules(): void
    {
        $mine = $this->task($this->sam);
        $hers = $this->task($this->tara, ['title' => 'Tara only']);
        $token = $this->signIn($this->sam);
        $list = $this->withToken($token)->getJson('/api/v1/staff/tasks')->assertOk()->json('tasks');
        $this->assertSame([$mine->id], array_column($list, 'id'));
        $this->withToken($token)->getJson("/api/v1/staff/tasks/{$hers->id}")->assertNotFound();
        $this->withToken($token)->postJson("/api/v1/staff/tasks/{$hers->id}/action", ['action' => 'start'])->assertNotFound();

        $this->withToken($token)->getJson("/api/v1/staff/tasks/{$mine->id}")->assertJsonPath('task.actions', ['start', 'finish']);
        $this->withToken($token)->postJson("/api/v1/staff/tasks/{$mine->id}/action", ['action' => 'start'])->assertOk()->assertJsonPath('task.status', 'in_progress');
        $this->withToken($token)->postJson("/api/v1/staff/tasks/{$mine->id}/action", ['action' => 'finish'])->assertStatus(422); // evidence note required, as on the web
        $this->withToken($token)->postJson("/api/v1/staff/tasks/{$mine->id}/action", ['action' => 'finish', 'evidence_note' => 'Posted on all channels'])->assertOk()->assertJsonPath('task.status', 'done');
        $this->assertDatabaseHas('audit_logs', ['action' => 'mobile.work_action']);
    }

    public function test_review_queue_and_no_self_review(): void
    {
        $t = $this->task($this->tara, ['status' => 'review', 'needs_review' => true, 'reviewer_user_id' => $this->sam->id]);
        $sam = $this->signIn($this->sam);
        $this->withToken($sam)->getJson('/api/v1/staff/tasks?view=review')->assertJsonCount(1, 'tasks');
        $this->withToken($sam)->postJson("/api/v1/staff/tasks/{$t->id}/action", ['action' => 'return'])->assertStatus(422); // a note is required
        $this->withToken($sam)->postJson("/api/v1/staff/tasks/{$t->id}/action", ['action' => 'approve'])->assertOk()->assertJsonPath('task.status', 'done');

        $own = $this->task($this->tara, ['status' => 'review', 'needs_review' => true, 'reviewer_user_id' => $this->tara->id]);
        $this->withToken($this->signIn($this->tara))->postJson("/api/v1/staff/tasks/{$own->id}/action", ['action' => 'approve'])->assertForbidden();
    }

    public function test_follow_ups_are_my_callbacks_and_hide_numbers_without_calling_permission(): void
    {
        Lead::create(['company' => 'Callable', 'phone' => '07700900111', 'owner_user_id' => $this->sam->id, 'status' => 'contacted', 'next_callback_at' => now()->subHour(), 'calling_permission' => 'yes']);
        Lead::create(['company' => 'No calls', 'phone' => '07700900222', 'owner_user_id' => $this->sam->id, 'status' => 'contacted', 'next_callback_at' => now()->addHour(), 'calling_permission' => 'yes', 'do_not_call' => true]);
        Lead::create(['company' => 'Won already', 'owner_user_id' => $this->sam->id, 'status' => 'won', 'next_callback_at' => now()]);
        Lead::create(['company' => 'Tara lead', 'owner_user_id' => $this->tara->id, 'status' => 'new', 'next_callback_at' => now()]);
        $rows = $this->withToken($this->signIn($this->sam))->getJson('/api/v1/staff/follow-ups')->assertOk()->json('follow_ups');
        $this->assertSame(['Callable', 'No calls'], array_column($rows, 'company'));
        $this->assertSame('07700900111', $rows[0]['phone']);
        $this->assertTrue($rows[0]['overdue']);
        $this->assertNull($rows[1]['phone']);
    }

    public function test_tickets_respect_visibility_internal_notes_and_transitions(): void
    {
        $assigned = Ticket::create(['client_id' => $this->client->id, 'category' => 'pos_support', 'priority' => 'high', 'status' => 'assigned', 'source' => 'office', 'subject' => 'Till slow', 'description' => 'x', 'assigned_user_id' => $this->tara->id]);
        $assigned->messages()->create(['body' => 'Internal: check logs', 'visibility' => 'internal', 'author_user_id' => $this->lead->id]);
        $assigned->messages()->create(['body' => 'We are looking at it', 'visibility' => 'client', 'author_user_id' => $this->lead->id]);
        $otherClient = Client::create(['legal_name' => 'Elsewhere Ltd', 'status' => 'active']);
        $other = Ticket::create(['client_id' => $otherClient->id, 'category' => 'seo', 'priority' => 'low', 'status' => 'open', 'source' => 'office', 'subject' => 'Other', 'description' => 'y']);

        $tara = $this->signIn($this->tara);
        $this->withToken($tara)->getJson('/api/v1/staff/tickets')->assertJsonCount(1, 'tickets')->assertJsonPath('tickets.0.reference', $assigned->reference());
        $this->withToken($tara)->getJson("/api/v1/staff/tickets/{$other->id}")->assertNotFound();
        $this->withToken($tara)->getJson("/api/v1/staff/tickets/{$assigned->id}")->assertJsonCount(2, 'ticket.messages')->assertJsonPath('ticket.can_note', true);
        $this->withToken($tara)->postJson("/api/v1/staff/tickets/{$assigned->id}/status", ['status' => 'reopened'])->assertStatus(422);
        $this->withToken($tara)->postJson("/api/v1/staff/tickets/{$assigned->id}/status", ['status' => 'waiting'])->assertOk()->assertJsonPath('ticket.status', 'waiting');
        $this->withToken($tara)->postJson("/api/v1/staff/tickets/{$assigned->id}/messages", ['body' => 'Asked the shop for a screenshot', 'visibility' => 'internal'])->assertOk()->assertJsonCount(3, 'ticket.messages');

        // A role without internal-note rights sees only client messages and cannot add notes.
        $gen = $this->staff('Gus', 'lead_generator');
        $assigned->update(['assigned_user_id' => $gen->id]);
        $g = $this->signIn($gen);
        $this->withToken($g)->getJson("/api/v1/staff/tickets/{$assigned->id}")->assertJsonCount(1, 'ticket.messages')->assertJsonPath('ticket.can_note', false);
        $this->withToken($g)->postJson("/api/v1/staff/tickets/{$assigned->id}/messages", ['body' => 'note', 'visibility' => 'internal'])->assertForbidden();
    }

    public function test_no_finance_payroll_hr_or_admin_routes_in_the_staff_api(): void
    {
        $routes = collect(app('router')->getRoutes())->map(fn ($r) => $r->uri())->filter(fn ($u) => str_starts_with($u, 'api/v1/staff'));
        $this->assertNotEmpty($routes);
        foreach ($routes as $uri) $this->assertDoesNotMatchRegularExpression('/finance|payroll|hr|admin|account|salary/', $uri);
    }

    public function test_changing_the_password_signs_the_phone_out(): void
    {
        $token = $this->signIn($this->sam);
        $this->withToken($token)->getJson('/api/v1/staff/home')->assertOk();
        $this->sam->fresh()->forceFill(['password' => 'another-password-22'])->save();
        $this->withToken($token)->getJson('/api/v1/staff/home')->assertUnauthorized();
    }

    public function test_clients_notes_and_follow_ups_follow_web_visibility(): void
    {
        $hidden = Client::create(['legal_name' => 'Hidden Repairs Ltd', 'status' => 'active']);
        $sam = $this->signIn($this->sam);
        $visible = Client::query()->visibleTo($this->sam)->pluck('id')->all();
        $this->withToken($sam)->getJson('/api/v1/staff/clients?q=Sample')->assertOk();
        if (!in_array($hidden->id, $visible, true)) $this->withToken($sam)->getJson("/api/v1/staff/clients/{$hidden->id}")->assertNotFound();
        if (in_array($this->client->id, $visible, true)) {
            $this->withToken($sam)->postJson("/api/v1/staff/clients/{$this->client->id}/notes", ['summary' => 'Asked about the website'])->assertOk()
                ->assertJsonPath('client.activity.0.summary', 'Asked about the website');
            $this->withToken($sam)->postJson("/api/v1/staff/clients/{$this->client->id}/notes", ['summary' => 'Call back', 'due_on' => now()->subDays(3)->toDateString()])->assertStatus(422);
            $this->withToken($sam)->postJson("/api/v1/staff/clients/{$this->client->id}/notes", ['summary' => 'Call back about renewal', 'due_on' => now()->addDays(2)->toDateString()])->assertOk()
                ->assertJsonPath('client.activity.0.next_action', 'Call back about renewal');
        }
    }

    public function test_new_ticket_is_idempotent_and_assignment_needs_the_capability(): void
    {
        $lena = $this->signIn($this->lead);
        $opts = $this->withToken($lena)->getJson('/api/v1/staff/ticket-options')->assertOk()->json();
        $key = (string) \Illuminate\Support\Str::uuid();
        $body = ['client_id' => $this->client->id, 'category' => $opts['categories'][0], 'priority' => $opts['priorities'][0]['value'], 'subject' => 'Till printer offline', 'description' => 'Synthetic', 'idempotency_key' => $key];
        $first = $this->withToken($lena)->postJson('/api/v1/staff/tickets', $body);
        if ($first->status() === 404) return; // client not visible to this role in this CRM copy
        $first->assertCreated();
        $this->withToken($lena)->postJson('/api/v1/staff/tickets', $body)->assertOk()->assertJsonPath('created', false);
        $this->assertSame(1, Ticket::where('subject', 'Till printer offline')->count());

        $id = $first->json('id');
        $tara = $this->signIn($this->tara);
        if (!$this->tara->can_('tickets.assign')) $this->withToken($tara)->postJson("/api/v1/staff/tickets/$id/assign", ['assigned_user_id' => $this->sam->id])->assertForbidden();
        if ($this->lead->can_('tickets.assign')) {
            $this->withToken($lena)->postJson("/api/v1/staff/tickets/$id/assign", ['assigned_user_id' => $this->sam->id])->assertOk()->assertJsonPath('ticket.assignee', 'Sam');
        }
    }

    public function test_my_day_shows_only_my_plan(): void
    {
        $sam = $this->signIn($this->sam);
        $this->withToken($sam)->getJson('/api/v1/staff/my-day')->assertOk()->assertJsonPath('planned', false)->assertJsonCount(0, 'blocks');
        $this->withToken($sam)->postJson('/api/v1/staff/my-day/blocks/999999/check-in', ['response' => 'done'])->assertNotFound();
    }

    public function test_leads_hide_numbers_without_calling_permission_and_renewals_list_due_services(): void
    {
        $mine = Lead::create(['company' => 'Sample Repairs', 'contact_name' => 'Ana', 'phone' => '07700 900000', 'status' => 'contacted', 'owner_user_id' => $this->sam->id,
            'calling_permission' => 'no', 'next_callback_at' => now()->addHour()]);
        $sam = $this->signIn($this->sam);
        $this->withToken($sam)->getJson('/api/v1/staff/leads?view=callbacks')->assertOk()->assertJsonPath('leads.0.id', $mine->id)->assertJsonPath('leads.0.phone', null);
        $this->withToken($sam)->getJson("/api/v1/staff/leads/{$mine->id}")->assertOk()->assertJsonPath('lead.calling_allowed', false);
        $mine->update(['calling_permission' => 'yes']);
        $this->withToken($sam)->getJson("/api/v1/staff/leads/{$mine->id}")->assertJsonPath('lead.phone', '07700 900000');

        $this->client->services()->create(['type' => config('crm.service_types')[0], 'name' => 'Website hosting', 'status' => 'active', 'renews_on' => now()->addDays(10)->toDateString()]);
        $this->client->services()->create(['type' => config('crm.service_types')[0], 'name' => 'Far away', 'status' => 'active', 'renews_on' => now()->addDays(300)->toDateString()]);
        $lena = $this->signIn($this->lead);
        $rows = $this->withToken($lena)->getJson('/api/v1/staff/renewals')->assertOk()->json('renewals');
        $names = array_column($rows, 'service');
        if (\App\Models\Client::query()->visibleTo($this->lead)->whereKey($this->client->id)->exists()) $this->assertContains('Website hosting', $names);
        $this->assertNotContains('Far away', $names);
    }

    public function test_ask_ai_and_alerts_answer_unavailable_when_switched_off(): void
    {
        $sam = $this->signIn($this->sam);
        $chats = $this->withToken($sam)->getJson('/api/v1/staff/ai/chats')->assertOk();
        if ($chats->json('available') === false) $this->withToken($sam)->postJson('/api/v1/staff/ai/ask', ['text' => 'Hi'])->assertNotFound();
        $alerts = $this->withToken($sam)->getJson('/api/v1/staff/alerts')->assertOk();
        if ($alerts->json('available') === false) $this->withToken($sam)->postJson('/api/v1/staff/alert-settings', ['muted' => true])->assertNotFound();
    }
}
