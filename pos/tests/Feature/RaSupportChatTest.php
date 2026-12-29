<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Repair Agent support chat in the POS (switch off by default). Synthetic shops and people only. */
class RaSupportChatTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $otherShop; private User $owner; private User $cashier; private User $other; private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Chat Phones', 'slug' => 'chat-phones', 'contact_email' => 'a@example.test', 'status' => 'approved'] + $now);
        $this->otherShop = DB::table('ra_shops')->insertGetId(['name' => 'Other Phones', 'slug' => 'other-phones', 'contact_email' => 'b@example.test', 'status' => 'approved'] + $now);
        $make = fn ($role, $shop, $tag) => User::query()->forceCreate(['name' => ucfirst($role).' '.$tag, 'email' => "support-$tag@example.test",
            'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $make('owner', $this->shop, 'owner');
        $this->cashier = $make('cashier', $this->shop, 'cashier');
        $this->other = $make('owner', $this->otherShop, 'other');
        $this->admin = $make('super_admin', null, 'admin');
    }

    private function send(User $u, string $body, string $token = 'token-0001')
    {
        return $this->actingAs($u)->postJson('/pos/support-chat', ['body' => $body, 'client_token' => $token]);
    }

    public function test_switched_off_by_default(): void
    {
        $this->actingAs($this->owner)->getJson('/pos/support-chat')->assertNotFound();
        $this->send($this->owner, 'Hello')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/support-chats')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos')->assertDontSee('id="ra-agent"', false);
    }

    public function test_shop_user_chats_with_support_and_retries_do_not_duplicate(): void
    {
        config(['ra_support_chat.enabled' => true]);
        $this->actingAs($this->owner)->getJson('/pos/support-chat')->assertOk()->assertJson(['agentName' => 'Repair Agent', 'status' => null, 'messages' => []]);
        $r = $this->send($this->owner, "How do I print a label?\nThanks")->assertCreated();
        $this->assertSame(['system', 'shop', 'system'], array_column($r->json('messages'), 'sender'));
        $this->assertStringContainsString("don't share passwords", $r->json('messages.0.body'));
        $this->send($this->owner, "How do I print a label?\nThanks")->assertCreated(); // same token: retry
        $this->assertSame(1, DB::table('ra_support_chat_messages')->where('sender', 'shop')->count());
        $t = DB::table('ra_support_chat_threads')->first();
        $this->assertSame(1, (int) $t->support_unread);

        // Super Admin sees it, replies once (idempotent), the shop user gets the reply and an unread count.
        $this->actingAs($this->admin)->get('/admin/support-chats')->assertOk()->assertSee('Chat Phones')->assertSee('1 new')->assertSee('(1 new)');
        $this->actingAs($this->admin)->get("/admin/support-chats/{$t->id}")->assertOk()->assertSee('How do I print a label?');
        $this->assertSame(0, (int) DB::table('ra_support_chat_threads')->value('support_unread'));
        foreach ([1, 2] as $_) $this->actingAs($this->admin)->post("/admin/support-chats/{$t->id}/reply", ['body' => 'Open Labels, then Print.', 'client_token' => 'reply-0001'])->assertRedirect();
        $this->assertSame(1, DB::table('ra_support_chat_messages')->where('sender', 'support')->count());
        $state = $this->actingAs($this->owner)->getJson('/pos/support-chat')->assertOk();
        $this->assertSame(1, $state->json('unread'));
        $this->assertSame('Repair Access support', collect($state->json('messages'))->firstWhere('sender', 'support')['label']);
        $this->assertTrue($state->json('online'));
        $this->actingAs($this->owner)->getJson('/pos/support-chat?read=1')->assertOk();
        $this->assertSame(0, $this->actingAs($this->owner)->getJson('/pos/support-chat')->json('unread'));

        // Closing keeps the history readable; the next message starts a new conversation.
        $this->actingAs($this->admin)->post("/admin/support-chats/{$t->id}/close")->assertRedirect();
        $this->assertSame('closed', $this->actingAs($this->owner)->getJson('/pos/support-chat')->json('status'));
        $this->actingAs($this->admin)->post("/admin/support-chats/{$t->id}/reply", ['body' => 'Late', 'client_token' => 'reply-0002'])->assertStatus(409);
        $this->send($this->owner, 'One more question', 'token-0002')->assertCreated()->assertJson(['status' => 'open']);
        $this->assertSame(2, DB::table('ra_support_chat_threads')->count());
    }

    public function test_users_see_only_their_own_conversations_and_only_super_admin_answers(): void
    {
        config(['ra_support_chat.enabled' => true]);
        $this->send($this->owner, 'Owner question')->assertCreated();
        $this->assertSame([], $this->actingAs($this->cashier)->getJson('/pos/support-chat')->json('messages'));
        $this->assertSame([], $this->actingAs($this->other)->getJson('/pos/support-chat')->json('messages'));
        $t = DB::table('ra_support_chat_threads')->first();
        $this->actingAs($this->owner)->get('/admin/support-chats')->assertForbidden();
        $this->actingAs($this->owner)->post("/admin/support-chats/{$t->id}/reply", ['body' => 'x', 'client_token' => 'reply-0003'])->assertForbidden();
        $this->actingAs($this->admin)->getJson('/pos/support-chat')->assertForbidden();
        // A support-access session (Soft Access staff signed in as the shop) can't use it.
        DB::table('users')->where('id', $this->cashier->id)->update(['ra_support_grant_id' => 1]);
        $this->actingAs($this->cashier->fresh())->getJson('/pos/support-chat')->assertForbidden();
    }

    public function test_messages_are_checked(): void
    {
        config(['ra_support_chat.enabled' => true]);
        $this->send($this->owner, '   ')->assertStatus(422);
        $this->send($this->owner, str_repeat('a', 2001))->assertStatus(422);
        $this->assertSame(0, DB::table('ra_support_chat_threads')->count());
    }

    private function answer(User $u, string $body): string
    {
        return (string) collect($this->send($u, $body, bin2hex(random_bytes(8)))->assertCreated()->json('messages'))->last()['body'];
    }

    public function test_it_answers_at_once_from_guides_and_pages_until_a_person_replies(): void
    {
        config(['ra_support_chat.enabled' => true, 'ra_help_guides.enabled' => true, 'ra_pos_tools.stock_wizard' => true, 'ra_website_widget.labels_enabled' => true]);
        $this->assertStringContainsString('What do you need help with?', $this->answer($this->owner, 'hi'));
        $this->assertStringContainsString('Book Repair: /pos/repairs/fast/new', $this->answer($this->owner, 'How do I book a repair?'));
        $this->assertStringContainsString('Add stock: /pos/stock/add', $this->answer($this->owner, 'How do I add stock?'));
        $this->assertStringContainsString('labels: /pos/labels', $this->answer($this->owner, 'where can I print labels'));
        $this->assertStringNotContainsString('/pos/', $this->answer($this->owner, 'Why is the sky blue?'));
        $this->assertStringContainsString('A person will reply', $this->answer($this->owner, 'I want to speak to a person'));
        // Only approved guides are used, and a cashier isn't sent to pages for managers.
        \App\Services\RaHelpGuides::ensureStarter($this->admin->id);
        $this->assertStringNotContainsString('/pos/help/', $this->answer($this->owner, 'email reports'));
        \App\Services\RaHelpGuides::approve((int) DB::table('ra_help_articles')->value('id'), $this->admin->id, null);
        $this->assertStringContainsString('/pos/help/email-reports', $this->answer($this->owner, 'email reports'));
        $this->assertStringNotContainsString('/pos/staff', $this->answer($this->cashier, 'add a staff login'));
        // Every question still waits for support, and once a person answers, the instant replies stop.
        $t = DB::table('ra_support_chat_threads')->where('user_id', $this->owner->id)->first();
        $this->assertSame(8, (int) $t->support_unread);
        $this->actingAs($this->admin)->post("/admin/support-chats/{$t->id}/reply", ['body' => 'Hello, it is Sam.', 'client_token' => 'reply-0009']);
        $this->assertSame('How do I add stock?', $this->answer($this->owner, 'How do I add stock?'));
    }

    public function test_every_page_it_suggests_opens_with_switches_on_and_off(): void
    {
        config(['ra_support_chat.enabled' => true]);
        $manager = User::query()->forceCreate(['name' => 'M', 'email' => 'support-m@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $tech = User::query()->forceCreate(['name' => 'T', 'email' => 'support-t@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'technician', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        foreach ([false, true] as $on) {
            config(['ra_pos_tools.stock_wizard' => $on, 'ra_pos_tools.repair_price_grid' => $on, 'ra_marketing.enabled' => $on, 'ra_platform_tools.integrations_directory' => $on, 'ra_website_widget.labels_enabled' => $on]);
            foreach ([$this->owner, $manager, $this->cashier, $tech] as $u) {
                $pages = \App\Services\RaSupportAnswers::pages($u);
                $this->assertNotEmpty($pages);
                foreach ($pages as [$name]) $this->assertSame(200, $this->actingAs($u)->followingRedirects()->get(route($name))->getStatusCode(), "$name for {$u->ra_role}, switches ".($on ? 'on' : 'off'));
            }
        }
    }
}
