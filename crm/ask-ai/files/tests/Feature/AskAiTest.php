<?php

namespace Tests\Feature;

use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;

/** Ask AI: private staff chats answered by our own server. Synthetic people, a pretend server. */
class AskAiTest extends TestCase
{
    use RefreshDatabase;

    private const RUN = '11111111-1111-4111-8111-111111111111';
    private User $admin; private User $amy; private User $ben;

    protected function setUp(): void
    {
        parent::setUp();
        config(['crm.mfa.enforce' => false]);
        $make = fn (string $n) => User::create(['name' => $n, 'email' => strtolower($n).'@example.test', 'status' => 'active', 'password' => 'fixture-password-1', 'timezone' => 'UTC']);
        [$this->admin, $this->amy, $this->ben] = [$make('Admin'), $make('Amy'), $make('Ben')];
        RoleAssignment::create(['user_id' => $this->admin->id, 'role' => 'owner']);
        RoleAssignment::create(['user_id' => $this->amy->id, 'role' => 'follow_up']);
        RoleAssignment::create(['user_id' => $this->ben->id, 'role' => 'follow_up']);
    }

    private function on(): void
    {
        $this->actingAs($this->admin)->post('/admin/ask-ai', ['on' => 1, 'notes' => 'House notes', 'fingerprint' => hash('sha256', 'server-token')])->assertSessionHasNoErrors();
    }

    private function server(string $path, array $body = [], string $token = 'server-token')
    {
        return $this->withToken($token)->postJson('/api/v1/ask-ai/'.$path, $body + ['run_id' => self::RUN]);
    }

    public function test_off_until_an_administrator_switches_it_on_and_other_pages_still_work(): void
    {
        $this->actingAs($this->amy)->get('/ask-ai')->assertNotFound();
        $this->actingAs($this->amy)->get('/')->assertOk()->assertDontSee('Ask AI');
        $this->actingAs($this->amy)->get('/admin/ask-ai')->assertForbidden();
        $this->actingAs($this->amy)->post('/admin/ask-ai', ['on' => 1, 'notes' => 'x'])->assertForbidden();
        $this->server('claim')->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/ask-ai', ['notes' => 'x', 'fingerprint' => 'the-real-token'])->assertSessionHasErrors('fingerprint');
        $this->on();
        $this->actingAs($this->amy)->get('/')->assertOk()->assertSee('Ask AI');
        $this->actingAs($this->amy)->get('/ask-ai')->assertOk()->assertSee('not connected right now');
        $this->actingAs($this->admin)->get('/admin/ask-ai')->assertOk()->assertSee('House notes')->assertDontSee(hash('sha256', 'server-token'));
    }

    public function test_a_question_is_collected_answered_and_stays_private(): void
    {
        $this->on();
        $this->actingAs($this->amy)->postJson('/ask-ai', ['text' => 'Hi'])->assertStatus(503);
        $this->assertSame(0, DB::table('ask_ai_messages')->count());
        $this->server('claim', [], 'wrong')->assertUnauthorized();
        $this->server('claim')->assertNoContent();   // the server has checked in
        $chat = $this->actingAs($this->amy)->postJson('/ask-ai', ['text' => 'Ten video ideas'])->assertCreated()->json('chat');
        $this->postJson('/ask-ai', ['text' => 'Again', 'chat' => $chat])->assertStatus(409);
        $job = $this->server('claim')->assertOk()->json();
        $this->assertSame([['role' => 'system', 'content' => 'House notes'], ['role' => 'user', 'content' => 'Ten video ideas']], $job['messages']);
        $this->server('claim')->assertNoContent();   // not handed out twice
        $this->server($job['id'].'/answer', ['run_id' => '22222222-2222-4222-8222-222222222222', 'text' => 'x'])->assertJson(['saved' => false]);
        $this->server($job['id'].'/answer', ['text' => "<think>hmm, secret thoughts</think>\n1. Screen swap <b>fast</b>", 'model' => 'deepseek-r1'])->assertJson(['saved' => true]);
        $m = $this->actingAs($this->amy)->getJson("/ask-ai/$chat/messages")->assertOk()->json('messages');
        $this->assertSame(['done', '1. Screen swap <b>fast</b>'], [$m[1]['status'], $m[1]['body']]);
        $this->get("/ask-ai/$chat")->assertOk()->assertSee('1. Screen swap <b>fast</b>')->assertDontSee('secret thoughts');
        // The next question carries the conversation so far.
        $this->postJson('/ask-ai', ['text' => 'More', 'chat' => $chat])->assertCreated();
        $this->assertCount(4, $this->server('claim')->json('messages'));
        // Nobody else, not even an administrator, can open or add to it.
        foreach ([$this->ben, $this->admin] as $u) {
            $this->actingAs($u)->get("/ask-ai/$chat")->assertNotFound();
            $this->actingAs($u)->getJson("/ask-ai/$chat/messages")->assertNotFound();
            $this->actingAs($u)->postJson('/ask-ai', ['text' => 'x', 'chat' => $chat])->assertNotFound();
            $this->actingAs($u)->post("/ask-ai/$chat/delete")->assertNotFound();
        }
        $this->actingAs($this->amy)->post("/ask-ai/$chat/delete")->assertRedirect('/ask-ai');
        $this->assertSame(0, DB::table('ask_ai_messages')->count());
    }

    public function test_lost_questions_are_retried_then_closed_and_the_daily_limit_holds(): void
    {
        $this->on();
        $this->server('claim');
        $chat = $this->actingAs($this->amy)->postJson('/ask-ai', ['text' => 'One'])->json('chat');
        $this->server('claim')->assertOk();
        $this->travel(7)->minutes();
        $id = $this->server('claim')->assertOk()->json('id');     // the first run went quiet
        $this->travel(9)->minutes();
        $this->assertSame('failed', $this->actingAs($this->amy)->getJson("/ask-ai/$chat/messages")->json('messages.1.status'));
        $this->server("$id/answer", ['text' => 'late'])->assertJson(['saved' => false]);
        $row = ['ask_ai_chat_id' => $chat, 'role' => 'user', 'body' => 'x', 'status' => 'sent', 'created_at' => now(), 'updated_at' => now()];
        DB::table('ask_ai_messages')->insert(array_fill(0, 60, $row));
        $this->actingAs($this->amy)->postJson('/ask-ai', ['text' => 'Too many'])->assertStatus(429);
        $this->actingAs($this->ben)->postJson('/ask-ai', ['text' => 'Mine is fine'])->assertCreated();
    }
}
