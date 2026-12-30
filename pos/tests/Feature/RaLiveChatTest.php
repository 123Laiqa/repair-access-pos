<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaLiveChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Website live chat (17 Dec 2026 brief). Synthetic shops, people and prices only. */
class RaLiveChatTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $main; private RaBranch $second;
    private User $owner; private User $manager; private User $cashier; private User $secondCashier;
    private string $host = 'http://chat-a.example.test';
    private string $token = 'worker-token-0123456789abcdef0123456789';
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_live_chat.enabled' => true, 'ra_live_chat.quote_api_enabled' => true]);
        $this->shop = RaShop::create(['name' => 'Sample Repairs', 'slug' => 'sample-repairs', 'contact_email' => 'shop@example.test', 'status' => 'approved']);
        $this->main = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        $this->second = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Market Hall', 'is_active' => true]);
        $this->owner = $this->user('owner', $this->shop->id);
        $this->manager = $this->user('manager', $this->shop->id, [$this->main->id]);
        $this->cashier = $this->user('cashier', $this->shop->id, [$this->main->id]);
        $this->secondCashier = $this->user('cashier', $this->shop->id, [$this->second->id], 'b');
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->shop->id, 'domain' => 'chat-a.example.test', 'default_branch_id' => $this->main->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->settings(['enabled' => 1]);
    }

    private function user(string $role, int $shop, array $branches = [], string $prefix = ''): User
    {
        $u = User::create(['name' => ucfirst($role).' Person', 'email' => $prefix.$role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        foreach ($branches as $b) DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $b, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function settings(array $in): void
    {
        DB::table('ra_live_chat_settings')->updateOrInsert(['ra_shop_id' => $this->shop->id], $in + ['ai_channels' => json_encode(['retail', 'trade']), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function start(string $message = 'Hello, is my phone ready?', ?string $host = null): array
    {
        $r = $this->postJson(($host ?? $this->host).'/storefront/account/chat/threads', ['name' => 'Sam Sample', 'email' => 'sam@example.test', 'message' => $message, 'client_token' => 'tok-start-'.str_repeat('a', 8).(++$this->n)]);
        $r->assertCreated();
        return [$r->json('thread'), $r->json('key'), $r];
    }

    private function thread(string $public): object { return DB::table('ra_live_chat_threads')->where('public_id', $public)->first(); }

    private function ai(): array { return ['Authorization' => 'Bearer '.$this->token]; }

    private function enableAi(): void
    {
        config(['ra_live_chat.ai_available' => true, 'ra_live_chat.ai_worker_token' => $this->token]);
        $this->actingAs($this->owner)->post('/pos/live-chat/settings', ['enabled' => 1, 'ai_replies_enabled' => 1, 'ai_channels' => ['retail']])->assertRedirect();
        auth()->logout();
    }

    public function test_master_switch_off_hides_everything(): void
    {
        config(['ra_live_chat.enabled' => false]);
        $this->getJson($this->host.'/storefront/account/chat/status')->assertNotFound();
        $this->get($this->host.'/storefront/account/chat/widget.js')->assertNotFound();
        $this->postJson($this->host.'/storefront/account/chat/threads', ['name' => 'A', 'message' => 'B', 'client_token' => 'tok-0123456789abcdef'])->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/live-chat')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/live-chat/settings')->assertNotFound();
        auth()->logout();
        $this->postJson('/api/live-chat/ai/jobs/claim', [], $this->ai())->assertNotFound();
        $this->assertSame(0, DB::table('ra_live_chat_threads')->count());
    }

    public function test_shop_setting_controls_the_website_widget(): void
    {
        $this->settings(['enabled' => 0]);
        $this->getJson($this->host.'/storefront/account/chat/status')->assertNotFound();
        $this->assertFalse(RaLiveChat::liveFor($this->shop->id));
        $this->settings(['enabled' => 1]);
        $this->getJson($this->host.'/storefront/account/chat/status')->assertOk()->assertJson(['enabled' => true, 'online' => false, 'automated' => false])->assertJsonStructure(['csrf', 'note']);
        $this->get($this->host.'/storefront/account/chat/widget.js')->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=UTF-8');
        $this->getJson('http://unknown.example.test/storefront/account/chat/status')->assertNotFound();
    }

    public function test_visitor_starts_a_chat_and_only_sees_their_own(): void
    {
        [$id, $key, $r] = $this->start();
        $r->assertJsonPath('mode', 'human');
        $bodies = array_column($r->json('messages'), 'body');
        $this->assertStringContainsString('offline', $bodies[0], 'nobody online, so the welcome says so honestly');
        $this->assertSame('Hello, is my phone ready?', $bodies[1]);
        $t = $this->thread($id);
        $this->assertSame($this->main->id, (int) $t->ra_branch_id);
        $this->assertSame('retail', $t->channel);
        $this->assertNotSame($key, $t->visitor_key_hash, 'only a hash of the key is stored');

        $this->getJson($this->host."/storefront/account/chat/threads/$id", ['X-Chat-Key' => $key])->assertOk()->assertJsonCount(2, 'messages');
        $this->getJson($this->host."/storefront/account/chat/threads/$id", ['X-Chat-Key' => 'wrong-key'])->assertNotFound();
        $this->getJson($this->host."/storefront/account/chat/threads/$id")->assertNotFound();
        [$other, $otherKey] = $this->start('Second visitor');
        $this->getJson($this->host."/storefront/account/chat/threads/$other", ['X-Chat-Key' => $key])->assertNotFound();
        $this->postJson($this->host."/storefront/account/chat/threads/$id/messages", ['body' => 'Hi again', 'client_token' => 'tok-retry-0123456789'], ['X-Chat-Key' => $key])->assertCreated();
        $this->postJson($this->host."/storefront/account/chat/threads/$id/messages", ['body' => 'Hi again', 'client_token' => 'tok-retry-0123456789'], ['X-Chat-Key' => $key])->assertCreated();
        $this->assertSame(2, DB::table('ra_live_chat_messages')->where('thread_id', $t->id)->where('sender', 'visitor')->count(), 'a retried send is stored once');
        $this->postJson($this->host."/storefront/account/chat/threads/$id/messages", ['body' => '<script>alert(1)</script>', 'client_token' => 'tok-xss-0123456789ab'], ['X-Chat-Key' => $key])->assertCreated();

        // Another shop's website cannot open this conversation even with the key.
        $otherShop = RaShop::create(['name' => 'Other Shop', 'slug' => 'other-shop', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $ob = RaBranch::create(['ra_shop_id' => $otherShop->id, 'name' => 'Other', 'is_active' => true]);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $otherShop->id, 'domain' => 'chat-b.example.test', 'default_branch_id' => $ob->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_live_chat_settings')->insert(['ra_shop_id' => $otherShop->id, 'enabled' => 1, 'ai_channels' => '["retail"]', 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson("http://chat-b.example.test/storefront/account/chat/threads/$id", ['X-Chat-Key' => $key])->assertNotFound();
    }

    public function test_staff_see_only_their_branches_and_shop(): void
    {
        [$id, $key] = $this->start();
        $t = $this->thread($id);
        $this->actingAs($this->owner)->get('/pos/live-chat')->assertOk()->assertSee('Sam Sample')->assertSee('1 new');
        $this->actingAs($this->cashier)->get("/pos/live-chat/{$t->id}")->assertOk()->assertSee('Hello, is my phone ready?');
        $this->actingAs($this->secondCashier)->get('/pos/live-chat')->assertOk()->assertDontSee('Sam Sample');
        $this->actingAs($this->secondCashier)->get("/pos/live-chat/{$t->id}")->assertNotFound();
        $this->actingAs($this->secondCashier)->post("/pos/live-chat/{$t->id}/reply", ['body' => 'Hi', 'client_token' => str_repeat('z', 20)])->assertNotFound();

        $otherShop = RaShop::create(['name' => 'Other Shop', 'slug' => 'other-shop', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $otherShop->id, 'name' => 'Other', 'is_active' => true]);
        $stranger = $this->user('owner', $otherShop->id, [], 'x');
        $this->actingAs($stranger)->get("/pos/live-chat/{$t->id}")->assertNotFound();
        $this->actingAs($stranger)->get('/pos/live-chat')->assertOk()->assertDontSee('Sam Sample');

        // Reply, then the visitor sees it with the team member's first name only.
        $this->actingAs($this->cashier)->postJson("/pos/live-chat/{$t->id}/reply", ['body' => 'Yes, it is ready to collect.', 'client_token' => str_repeat('r', 24)])->assertCreated();
        auth()->logout();
        $msgs = $this->getJson($this->host."/storefront/account/chat/threads/$id", ['X-Chat-Key' => $key])->json('messages');
        $last = end($msgs);
        $this->assertSame('Cashier (team)', $last['label']);
        $this->assertSame('Yes, it is ready to collect.', $last['body']);
        $t = $this->thread($id);
        $this->assertSame($this->cashier->id, (int) $t->assigned_user_id, 'first reply assigns the conversation');
        $this->assertFalse((bool) $t->waiting);
        $this->assertStringNotContainsString('cashier'.$this->shop->id.'@example.test', json_encode($msgs), 'staff emails never reach the website');

        // Assignment is limited to staff who can see the branch.
        $this->actingAs($this->owner)->post("/pos/live-chat/{$t->id}/assign", ['user_id' => $this->secondCashier->id])->assertSessionHasErrors();
        $this->actingAs($this->owner)->post("/pos/live-chat/{$t->id}/status", ['status' => 'closed'])->assertRedirect();
        $this->assertSame('closed', $this->thread($id)->status);
    }

    public function test_settings_are_owner_only_and_ai_cannot_be_switched_on_until_available(): void
    {
        $this->actingAs($this->manager)->get('/pos/live-chat/settings')->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/live-chat/settings', ['enabled' => 0])->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/live-chat/settings')->assertOk()->assertSee('AI Chat Replies')->assertSee('aren\'t available yet', false);
        $this->actingAs($this->owner)->post('/pos/live-chat/settings', ['enabled' => 1, 'ai_replies_enabled' => 1, 'ai_channels' => ['retail']])->assertSessionHasErrors('ai_replies_enabled');
        $this->assertFalse(RaLiveChat::settings($this->shop->id)->ai_replies_enabled);
        $this->actingAs($this->owner)->post('/pos/live-chat/settings', ['enabled' => 1, 'welcome_message' => 'Hi from the team'])->assertRedirect();
        $this->assertSame('Hi from the team', RaLiveChat::settings($this->shop->id)->welcome_message);
        $this->assertDatabaseHas('ra_live_chat_audit', ['ra_shop_id' => $this->shop->id, 'action' => 'settings_saved', 'user_id' => $this->owner->id]);
    }

    public function test_ai_worker_needs_the_token(): void
    {
        config(['ra_live_chat.ai_available' => true, 'ra_live_chat.ai_worker_token' => '']);
        $this->postJson('/api/live-chat/ai/jobs/claim', [], $this->ai())->assertNotFound();
        config(['ra_live_chat.ai_worker_token' => $this->token]);
        $this->postJson('/api/live-chat/ai/jobs/claim', [], ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
        $this->postJson('/api/live-chat/ai/jobs/claim')->assertUnauthorized();
        $this->postJson('/api/live-chat/ai/jobs/claim', [], $this->ai())->assertOk()->assertExactJson(['jobs' => []]);
    }

    public function test_ai_reply_flow_disclosure_idempotency_and_staff_takeover(): void
    {
        $this->enableAi();
        [$id, $key, $r] = $this->start('How much is a screen?');
        $r->assertJsonPath('mode', 'ai');
        $this->assertStringContainsString('automated assistant', $r->json('messages.0.body'));
        $jobs = $this->postJson('/api/live-chat/ai/jobs/claim', [], $this->ai())->assertOk()->json('jobs');
        $this->assertCount(1, $jobs);
        $this->assertStringNotContainsString('Sam Sample', json_encode($jobs), 'no visitor name or email goes to the model');
        $this->assertStringNotContainsString('sam@example.test', json_encode($jobs));
        $job = $jobs[0]['job'];
        $reply = ['body' => 'A screen is usually about an hour.', 'idempotency_key' => 'key-0123456789abcdef'];
        $this->postJson("/api/live-chat/ai/jobs/$job/reply", $reply, $this->ai())->assertCreated()->assertJsonPath('message.label', 'Automated assistant');
        $this->postJson("/api/live-chat/ai/jobs/$job/reply", $reply, $this->ai())->assertCreated();
        $this->postJson("/api/live-chat/ai/jobs/$job/reply", ['idempotency_key' => 'key-different-012345'] + $reply, $this->ai())->assertStatus(409)->assertJson(['status' => 'conflict']);
        $this->assertSame(1, DB::table('ra_live_chat_messages')->where('sender', 'ai')->count(), 'a retry never posts twice');

        // Next question: staff take over while the model is answering; the late answer is refused.
        $this->postJson($this->host."/storefront/account/chat/threads/$id/messages", ['body' => 'And the battery?', 'client_token' => 'tok-batt-0123456789'], ['X-Chat-Key' => $key])->assertCreated();
        $job2 = $this->postJson('/api/live-chat/ai/jobs/claim', [], $this->ai())->json('jobs.0.job');
        $t = $this->thread($id);
        $this->actingAs($this->cashier)->postJson("/pos/live-chat/{$t->id}/reply", ['body' => 'I can help with that.', 'client_token' => str_repeat('s', 24)])->assertCreated();
        auth()->logout();
        $this->postJson("/api/live-chat/ai/jobs/$job2/reply", ['body' => 'Late answer', 'idempotency_key' => 'key-late-0123456789ab'], $this->ai())->assertStatus(409)->assertJson(['status' => 'dropped']);
        $this->assertSame('human', $this->thread($id)->mode);
        $this->assertSame(0, DB::table('ra_live_chat_messages')->where('body', 'Late answer')->count());
        $this->postJson($this->host."/storefront/account/chat/threads/$id/messages", ['body' => 'Thanks', 'client_token' => 'tok-thanks-012345678'], ['X-Chat-Key' => $key])->assertCreated();
        $this->assertSame(0, DB::table('ra_live_chat_ai_jobs')->where('status', 'queued')->count(), 'once staff have taken over, the model is not asked again');
    }

    public function test_ai_timeout_customer_request_and_switching_off_hand_back_to_staff(): void
    {
        $this->enableAi();
        [$id] = $this->start('Question one');
        $job = $this->postJson('/api/live-chat/ai/jobs/claim', [], $this->ai())->json('jobs.0.job');
        $this->travel(60)->seconds();
        $this->artisan('ra:live-chat-maintain')->assertSuccessful();
        $t = $this->thread($id);
        $this->assertSame('human', $t->mode);
        $this->assertSame('ai_timeout', $t->handoff_reason);
        $this->assertTrue((bool) $t->waiting);
        $this->postJson("/api/live-chat/ai/jobs/$job/reply", ['body' => 'Too late', 'idempotency_key' => 'key-toolate-01234567'], $this->ai())->assertStatus(409);

        [$id2] = $this->start('Can I talk to a real person please?');
        $this->assertSame('human', $this->thread($id2)->mode);
        $this->assertSame('customer_request', $this->thread($id2)->handoff_reason);

        [$id3] = $this->start('Question three');
        $this->assertSame(1, DB::table('ra_live_chat_ai_jobs')->where('thread_id', $this->thread($id3)->id)->where('status', 'queued')->count());
        $this->actingAs($this->owner)->post('/pos/live-chat/settings', ['enabled' => 1, 'ai_replies_enabled' => 0])->assertRedirect();
        auth()->logout();
        $this->assertSame('human', $this->thread($id3)->mode);
        $this->assertSame(0, DB::table('ra_live_chat_ai_jobs')->whereIn('status', ['queued', 'claimed'])->count());
        $this->postJson('/api/live-chat/ai/jobs/claim', [], $this->ai())->assertExactJson(['jobs' => []]);
    }

    private function catalogue(): array
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $s = $this->shop->id;
        $ids = [];
        foreach (['Phones' => ['Apple' => ['iPhone 17 Pro Max', 'iPhone 17 Pro', 'iPhone 9 Hidden', 'iPhone 8 Quote']], 'Tablets' => ['Apple' => ['iPad 6']]] as $typeName => $brands) {
            $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $s, 'name' => $typeName] + $now);
            foreach ($brands as $brandName => $models) {
                $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $s, 'device_type_id' => $type, 'name' => $brandName] + $now);
                foreach ($models as $model) {
                    $ids[$model] = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $s, 'brand' => $brandName, 'model' => $model, 'active' => 1, 'device_type_id' => $type, 'device_brand_id' => $brand] + $now);
                }
            }
        }
        $svc = function (string $model, string $repair, int $pence) use ($s, $ids, $now) {
            return DB::table('ra_repair_services')->insertGetId(['ra_shop_id' => $s, 'device_brand' => 'Apple', 'device_model' => $model, 'repair_name' => $repair,
                'model_key' => strtolower($model), 'repair_key' => strtolower($repair), 'price_pence' => $pence, 'is_active' => 1, 'publish_website' => 1, 'device_id' => $ids[$model]] + $now);
        };
        $svc('iPhone 17 Pro Max', 'Screen Replacement', 32900);
        $svc('iPhone 17 Pro Max', 'Battery Replacement', 8900);
        $svc('iPhone 17 Pro', 'Screen Replacement', 29900);
        $svc('iPad 6', 'Screen Replacement', 8900);
        $svc('iPhone 9 Hidden', 'Screen Replacement', 5000);
        DB::table('ra_repair_web_hidden_models')->insert(['ra_shop_id' => $s, 'device_id' => $ids['iPhone 9 Hidden']]);
        DB::table('ra_shop_quote_offers')->insert(['ra_shop_id' => $s, 'device_id' => $ids['iPhone 8 Quote'], 'service' => 'Water Damage', 'service_key' => 'water damage', 'published' => 1] + $now);
        return $ids;
    }

    public function test_quote_lookup_uses_the_website_prices_for_this_branch(): void
    {
        $this->catalogue();
        $q = fn (array $p) => $this->getJson($this->host.'/storefront/account/chat/quote?'.http_build_query($p))->assertOk();
        $q(['device' => 'iPhone 17 Pro Max', 'repair' => 'screen'])->assertJson(['status' => 'price', 'device' => 'Apple iPhone 17 Pro Max', 'repair' => 'Screen Replacement',
            'price' => ['amount' => 329, 'currency' => 'GBP', 'basis' => 'retail_inc_vat'], 'branch' => 'High Street']);
        $q(['device' => 'ipad 6', 'repair' => 'screen'])->assertJson(['status' => 'price', 'price' => ['amount' => 89]]);
        $q(['device' => 'iPhone 17', 'repair' => 'screen'])->assertJson(['status' => 'ambiguous', 'question' => 'device']);
        $q(['device' => 'iPhone 17 Pro Max'])->assertJson(['status' => 'ambiguous', 'question' => 'repair']);
        $q(['device' => 'iPhone 9 Hidden', 'repair' => 'screen'])->assertJson(['status' => 'missing']);
        $q(['device' => 'iPhone 8 Quote', 'repair' => 'water damage'])->assertJson(['status' => 'ask_for_quote']);
        $q(['part' => 'screen'])->assertJson(['status' => 'unavailable', 'reason' => 'trade_only']);
        $body = $this->getJson($this->host.'/storefront/account/chat/quote?device=iPhone+9+Hidden')->getContent();
        $this->assertStringNotContainsString('50', $body, 'a hidden model\'s price is never shown');

        // A branch rule switches the second branch's price; the lookup follows the branch from the domain.
        DB::table('ra_storefront_domains')->where('domain', 'chat-a.example.test')->update(['default_branch_id' => $this->second->id]);
        $q(['device' => 'iPhone 17 Pro Max', 'repair' => 'screen'])->assertJson(['status' => 'price', 'branch' => 'Market Hall']);

        config(['ra_live_chat.quote_api_enabled' => false]);
        $this->getJson($this->host.'/storefront/account/chat/quote?device=iPad+6')->assertNotFound();
    }

    public function test_worker_quote_is_scoped_to_the_claimed_thread(): void
    {
        $this->catalogue();
        $this->enableAi();
        $this->start('How much for an iPad 6 screen?');
        $job = $this->postJson('/api/live-chat/ai/jobs/claim', [], $this->ai())->json('jobs.0.job');
        $this->getJson("/api/live-chat/ai/jobs/$job/quote?device=iPad+6&repair=screen", $this->ai())->assertOk()->assertJson(['status' => 'price', 'price' => ['amount' => 89]]);
        $this->getJson("/api/live-chat/ai/jobs/$job/quote?part=screen", $this->ai())->assertOk()->assertJson(['status' => 'unavailable']);
        $this->getJson('/api/live-chat/ai/jobs/999999/quote?device=iPad+6', $this->ai())->assertNotFound();
    }

    public function test_storefront_home_includes_the_widget_only_when_live(): void
    {
        $secret = 'test-secret-0123456789abcdef0123456789abcdef';
        $host = 'www.chatshop.example';
        DB::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => 'www-chatshop-example', 'ra_shop_id' => $this->shop->id, 'default_branch_id' => $this->main->id,
            'secret' => \Illuminate\Support\Facades\Crypt::encryptString($secret), 'status' => 'active', 'storefront_enabled' => true, 'assets_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $home = function () use ($secret, $host) {
            $ts = (string) time();
            $sig = hash_hmac('sha256', \App\Support\RaFrontendSites::signatureBase($ts, $host, 'GET', '/index.html', '203.0.113.9'), $secret);
            $r = $this->withHeaders(['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9'])->get('https://pos-origin.phonelabsburnley.co.uk/index.html');
            $this->flushHeaders();
            $this->app['url']->forceRootUrl(config('app.url'));
            return $r->assertOk()->getContent();
        };
        $this->settings(['enabled' => 0]);
        $this->assertStringNotContainsString('chat/widget.js', $home());
        $this->settings(['enabled' => 1]);
        $on = $home();
        $this->assertMatchesRegularExpression('#<script nonce="[^"]+" src="/storefront/account/chat/widget.js" defer></script>\s*</body>#i', $on);
        $this->assertSame(1, substr_count($on, 'chat/widget.js'));
        config(['ra_live_chat.enabled' => false]);
        $this->assertStringNotContainsString('chat/widget.js', $home());
    }

    public function test_a_website_served_through_the_bridge_reaches_chat_too(): void
    {
        $secret = 'test-secret-0123456789abcdef0123456789abcdef';
        $host = 'www.chatshop.example';
        DB::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => 'www-chatshop-example', 'ra_shop_id' => $this->shop->id, 'default_branch_id' => $this->main->id,
            'secret' => \Illuminate\Support\Facades\Crypt::encryptString($secret), 'status' => 'active', 'storefront_enabled' => true, 'assets_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $ts = (string) time();
        $sig = hash_hmac('sha256', \App\Support\RaFrontendSites::signatureBase($ts, $host, 'GET', '/storefront/account/chat/status', '203.0.113.9'), $secret);
        $r = $this->withHeaders(['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9', 'Accept' => 'application/json'])->get('https://pos-origin.phonelabsburnley.co.uk/storefront/account/chat/status');
        $r->assertOk()->assertJson(['enabled' => true]);
    }

    /** A request as the shop website's forwarder sends it: signed for that address. */
    private function onWebsite(string $host, string $method, string $uri, array $body = [], array $headers = [])
    {
        $secret = 'test-secret-0123456789abcdef0123456789abcdef';
        if (!DB::table('ra_frontend_sites')->where('host', $host)->exists()) {
            $shop = str_contains($host, 'other') ? $this->otherShop() : $this->shop;
            DB::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => \Illuminate\Support\Str::slug($host), 'ra_shop_id' => $shop->id,
                'default_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $shop->id)->orderBy('id')->value('id'),
                'secret' => \Illuminate\Support\Facades\Crypt::encryptString($secret), 'status' => 'active', 'storefront_enabled' => true, 'assets_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        auth()->logout();
        $ts = (string) time();
        $signed = ['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Client-IP' => '203.0.113.9', 'Accept' => 'application/json',
            'X-RA-Sig' => hash_hmac('sha256', \App\Support\RaFrontendSites::signatureBase($ts, $host, $method, $uri, '203.0.113.9'), $secret)];
        $this->flushHeaders();
        return $this->json($method, 'https://pos-origin.phonelabsburnley.co.uk'.$uri, $body, $headers + $signed);
    }

    private ?RaShop $other = null;

    private function otherShop(): RaShop
    {
        if ($this->other) return $this->other;
        $this->other = RaShop::create(['name' => 'Other Repairs', 'slug' => 'other-repairs', 'contact_email' => 'other@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $this->other->id, 'name' => 'Other Branch', 'is_active' => true]);
        DB::table('ra_live_chat_settings')->insert(['ra_shop_id' => $this->other->id, 'enabled' => 1, 'ai_channels' => json_encode(['retail']), 'created_at' => now(), 'updated_at' => now()]);
        return $this->other;
    }

    public function test_a_test_website_chat_reaches_only_its_own_shop_and_the_reply_reaches_the_visitor(): void
    {
        $mine = 'testweb.chatshop.example';
        $theirs = 'testweb.othershop.example';
        $start = $this->onWebsite($mine, 'POST', '/storefront/account/chat/threads', ['name' => 'Sam Sample', 'message' => 'Do you fix screens?', 'client_token' => 'tok-testweb-0000001'])->assertCreated();
        [$public, $key] = [$start->json('thread'), $start->json('key')];
        $t = $this->thread($public);
        $this->assertSame($this->shop->id, (int) $t->ra_shop_id);

        $otherOwner = $this->user('owner', $this->otherShop()->id);
        $this->actingAs($otherOwner)->get('http://localhost/pos/live-chat')->assertOk()->assertDontSee('Sam Sample');
        $this->actingAs($otherOwner)->get('http://localhost/pos/live-chat/'.$t->id)->assertNotFound();
        $this->actingAs($otherOwner)->post('http://localhost/pos/live-chat/'.$t->id.'/reply', ['body' => 'Not mine', 'client_token' => 'tok-other-00000001'])->assertNotFound();
        $this->assertSame([], \App\Services\AgentChat\RaAgentChat::web($otherOwner));
        $this->onWebsite($theirs, 'GET', '/storefront/account/chat/threads/'.$public, [], ['X-Chat-Key' => $key])->assertNotFound();

        $this->actingAs($this->owner)->get('http://localhost/pos/live-chat')->assertOk()->assertSee('Sam Sample');
        $this->assertSame('Sam Sample', \App\Services\AgentChat\RaAgentChat::web($this->owner)[0]['title']);
        $this->actingAs($this->owner)->postJson('http://localhost/pos/live-chat/'.$t->id.'/reply', ['body' => 'Yes we do.', 'client_token' => 'tok-reply-00000001'])->assertSuccessful();
        $seen = $this->onWebsite($mine, 'GET', '/storefront/account/chat/threads/'.$public, [], ['X-Chat-Key' => $key])->assertOk();
        $this->assertContains('Yes we do.', array_column($seen->json('messages'), 'body'));
    }

    public function test_admins_answer_first_and_the_owner_hands_work_to_eva_later_in_the_shops_own_settings(): void
    {
        DB::table('ra_branches')->where('id', $this->main->id)->update(['address' => '1 Sample Street', 'postcode' => 'M1 1AA', 'hours_structured' => 1]);
        for ($d = 1; $d <= 7; $d++) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $this->main->id, 'weekday' => $d, 'closed' => false, 'opens' => '09:00', 'closes' => '17:00']);
        $ask = 'What are your opening hours?';
        [$public] = $this->start($ask);
        $t = $this->thread($public);
        $this->assertSame(0, DB::table('ra_live_chat_messages')->where('thread_id', $t->id)->where('sender', 'ai')->count());
        $this->actingAs($this->manager)->post('http://localhost/pos/live-chat/'.$t->id.'/reply', ['body' => 'Nine to five.', 'client_token' => 'tok-manager-000001'])->assertRedirect();
        $this->assertSame(1, DB::table('ra_live_chat_messages')->where('thread_id', $t->id)->where('sender', 'staff')->count());

        // The same form as Website management, Site settings, "Website chat".
        $form = ['short' => 1, 'enabled' => 1, 'eva_mode' => 'auto', 'eva_topics' => ['hours']];
        $this->actingAs($this->manager)->post('http://localhost/pos/live-chat/settings', $form)->assertForbidden();
        $this->actingAs($this->owner)->post('http://localhost/pos/live-chat/settings', $form)->assertRedirect();
        auth()->logout();
        [$second] = $this->start($ask);
        $this->assertSame(1, DB::table('ra_live_chat_messages')->where('thread_id', $this->thread($second)->id)->where('sender', 'ai')->count());

        $this->actingAs($this->owner)->post('http://localhost/pos/live-chat/settings', ['eva_mode' => 'off', 'eva_topics' => []] + $form)->assertRedirect();
        auth()->logout();
        [$third] = $this->start($ask);
        $this->assertSame(0, DB::table('ra_live_chat_messages')->where('thread_id', $this->thread($third)->id)->where('sender', 'ai')->count());
    }

    public function test_chat_can_be_kept_to_test_addresses_so_main_websites_stay_as_they_are(): void
    {
        config(['ra_live_chat.test_addresses_only' => true]);
        $this->onWebsite('testweb.chatshop.example', 'GET', '/storefront/account/chat/status')->assertOk()->assertJson(['enabled' => true]);
        $this->onWebsite('www.chatshop.example', 'GET', '/storefront/account/chat/status')->assertNotFound();
        $this->onWebsite('www.chatshop.example', 'POST', '/storefront/account/chat/threads', ['name' => 'A', 'message' => 'B', 'client_token' => 'tok-0123456789abcdef'])->assertNotFound();
        $this->getJson($this->host.'/storefront/account/chat/status')->assertNotFound(); // a registered main domain
        config(['ra_live_chat.test_addresses_only' => false]);
        $this->onWebsite('www.chatshop.example', 'GET', '/storefront/account/chat/status')->assertOk();
        // A preview-only address refuses every message, so it shows no chat button that could only fail.
        DB::table('ra_frontend_sites')->where('host', 'testweb.chatshop.example')->update(['preview_only' => 1]);
        $this->onWebsite('testweb.chatshop.example', 'GET', '/storefront/account/chat/status')->assertNotFound();
    }

    public function test_pages_built_outside_the_home_template_carry_the_chat_only_when_it_is_on(): void
    {
        foreach (['ra/website/online-paid', 'ra/website/collection-paid', 'ra/website/payment-status', 'ra/trade-site/page', 'ra/seo/page'] as $view) {
            $this->assertStringContainsString("@include('ra.live_chat._tag')", file_get_contents(resource_path('views/'.$view.'.blade.php')), $view);
        }
        $page = fn () => view('ra.website.online-paid', ['state' => 'paid', 'ref' => 'ORD-000000000000', 'mode' => 'test'])->render();
        \App\Support\StorefrontTenant::reset();
        $this->assertStringNotContainsString('chat/widget.js', $page());
        \App\Support\StorefrontTenant::use($this->shop->id, $this->main->id, 'chat-a.example.test');
        $this->assertStringContainsString('src="/storefront/account/chat/widget.js"', $page());
        $this->settings(['enabled' => 0]);
        $this->assertStringNotContainsString('chat/widget.js', $page());
        \App\Support\StorefrontTenant::reset();
    }

    public function test_widget_status_names_repair_agent_with_short_messages(): void
    {
        $s = $this->getJson($this->host.'/storefront/account/chat/status')->assertOk();
        $s->assertJson(['agentName' => 'Repair Agent', 'automated' => false]);
        $this->assertCount(3, $s->json('tips'));
        $this->assertSame("Hi, I'm Repair Agent. How can we help?", $s->json('tips.0'));
        $this->settings(['welcome_message' => 'Welcome to Sample Repairs!']);
        $this->assertSame('Welcome to Sample Repairs!', $this->getJson($this->host.'/storefront/account/chat/status')->json('tips.0'));
    }

    public function test_repair_agent_asks_the_owner_before_replying(): void
    {
        // Not offered while AI replies are unavailable on the platform.
        $this->actingAs($this->owner)->get('/pos/live-chat')->assertOk()->assertDontSee('data-agent-request', false);
        $this->actingAs($this->owner)->post('/pos/live-chat/agent-request', ['decision' => 'allow'])->assertNotFound();
        config(['ra_live_chat.ai_available' => true]);
        $this->actingAs($this->manager)->get('/pos/live-chat')->assertOk()->assertDontSee('data-agent-request', false);
        $this->actingAs($this->manager)->post('/pos/live-chat/agent-request', ['decision' => 'allow'])->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/live-chat')->assertOk()->assertSee('Repair Agent would like to reply to your website chats');
        // "Not now" hides the request; nothing changes.
        $this->actingAs($this->owner)->post('/pos/live-chat/agent-request', ['decision' => 'later'])->assertRedirect();
        $this->assertFalse(RaLiveChat::settings($this->shop->id)->ai_replies_enabled);
        $this->actingAs($this->owner)->get('/pos/live-chat')->assertDontSee('data-agent-request', false);
        // Allow turns AI replies on and keeps the shop's other settings.
        $this->settings(['offline_message' => 'Back at nine.']);
        $this->actingAs($this->owner)->post('/pos/live-chat/agent-request', ['decision' => 'allow'])->assertRedirect();
        $s = RaLiveChat::settings($this->shop->id);
        $this->assertTrue($s->ai_replies_enabled && $s->enabled);
        $this->assertSame('Back at nine.', $s->offline_message);
        $this->assertSame(['retail', 'trade'], $s->ai_channels);
        $this->assertTrue($this->getJson($this->host.'/storefront/account/chat/status')->json('automated'));
    }

    // ---- Eva on the website chat (29 Dec 2026) ----

    private function eva(string $mode, array $topics = ['price', 'link', 'hours']): void
    {
        $this->actingAs($this->owner)->post('/pos/live-chat/settings', ['short' => 1, 'enabled' => 1, 'eva_mode' => $mode, 'eva_topics' => $topics])->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function say(string $id, string $key, string $body): void
    {
        $this->postJson($this->host."/storefront/account/chat/threads/$id/messages", ['body' => $body, 'client_token' => 'tok-say-'.str_repeat('b', 8).(++$this->n)], ['X-Chat-Key' => $key])->assertCreated();
    }

    private function last(string $id): object { return DB::table('ra_live_chat_messages')->where('thread_id', $this->thread($id)->id)->orderByDesc('id')->first(); }

    public function test_eva_is_off_until_the_owner_allows_her(): void
    {
        // A shop that never opened the chat settings can still open both pages.
        DB::table('ra_live_chat_settings')->delete();
        $this->actingAs($this->owner)->get('/pos/website/settings/site')->assertOk()->assertSee('id="live-chat"', false);
        $this->actingAs($this->owner)->get('/pos/live-chat/settings')->assertOk();
        auth()->logout();
        $this->settings(['enabled' => 1]);
        $this->catalogue();
        [$id] = $this->start('How much is an iPhone 17 Pro Max screen?');
        $this->assertSame(0, DB::table('ra_live_chat_messages')->where('sender', 'ai')->count());
        $this->assertNull($this->thread($id)->eva_draft);
        $this->actingAs($this->manager)->post('/pos/live-chat/settings', ['short' => 1, 'enabled' => 1, 'eva_mode' => 'auto', 'eva_topics' => ['price']])->assertForbidden();
        // The short form in Website settings keeps the messages set in Live Chat settings.
        $this->settings(['offline_message' => 'Back at nine.']);
        $this->eva('ask');
        $this->assertSame('Back at nine.', RaLiveChat::settings($this->shop->id)->offline_message);
        $this->actingAs($this->owner)->post('/pos/live-chat/settings', ['short' => 1, 'enabled' => 1, 'eva_mode' => 'auto'])->assertSessionHasErrors('eva_topics');
        $this->actingAs($this->owner)->get('/pos/website/settings/site')->assertOk()->assertSee('id="live-chat"', false)->assertSee('Can Eva reply?');
        $this->actingAs($this->owner)->get('/pos/live-chat/settings')->assertOk()->assertSee('Can Eva reply?');
    }

    public function test_eva_answers_a_website_price_with_the_booking_page(): void
    {
        $ids = $this->catalogue();
        $this->eva('auto');
        [$id, $key, $r] = $this->start('Hi, how much is an iphone17 pro max screen please?');
        $r->assertJson(['eva' => true, 'mode' => 'human']);
        $m = $this->last($id);
        $this->assertSame(['ai', 'Eva'], [$m->sender, $m->sender_label]);
        $this->assertStringContainsString('Apple iPhone 17 Pro Max, Screen Replacement: £329.', $m->body);
        $this->assertStringContainsString('https://chat-a.example.test/#/repair/product/repair-'.$ids['iPhone 17 Pro Max'].'?service=Screen%20Replacement', $m->body);
        $t = $this->thread($id);
        $this->assertFalse((bool) $t->waiting); $this->assertSame(0, (int) $t->staff_unread); $this->assertTrue((bool) $t->ai_disclosed);
        // The same phone is remembered, then a different one.
        $this->say($id, $key, 'and the battery?');
        $this->assertStringContainsString('£89.', $this->last($id)->body);
        $this->say($id, $key, 'what about the iPad 6 screen');
        $this->assertStringContainsString('iPad 6, Screen Replacement: £89.', $this->last($id)->body);
        // Never the shorter model's price, a hidden price, or a repair with no price: those go to the team, once told.
        $this->say($id, $key, 'price for iPhone 9 Hidden screen');
        $this->assertStringContainsString("passed this to our team", $this->last($id)->body);
        $this->assertTrue((bool) $this->thread($id)->waiting);
        $this->say($id, $key, 'iPhone 17 Pro Max camera price?');
        $this->assertSame('visitor', $this->last($id)->sender);
        $this->assertStringNotContainsString('£50', DB::table('ra_live_chat_messages')->pluck('body')->join(' '));
    }

    public function test_eva_asks_which_model_and_leaves_other_things_to_people(): void
    {
        $this->catalogue();
        $this->eva('auto');
        [$id, $key] = $this->start('cracked screen on my iPhone 17, how much?');
        $m = $this->last($id)->body;
        $this->assertStringContainsString('Which model is it?', $m); $this->assertStringContainsString('iPhone 17 Pro Max', $m); $this->assertStringNotContainsString('£', $m);
        $this->say($id, $key, 'its the 17 pro');
        $this->assertStringContainsString('iPhone 17 Pro, Screen Replacement: £299.', $this->last($id)->body);
        $this->travel(11)->minutes();
        [$id] = $this->start('iPhone 17 Air screen price');
        $this->assertStringNotContainsString('£', $this->last($id)->body);
        foreach (['Is my iPhone 17 Pro ready?', 'I want a refund for my iPhone 17 Pro Max screen', 'Do you sell iPhone 17 Pro Max?', 'Can I speak to a person', 'My dog ate it'] as $q) {
            $this->travel(11)->minutes();
            [$id] = $this->start($q);
            $this->assertSame(0, DB::table('ra_live_chat_messages')->where('thread_id', $this->thread($id)->id)->where('sender', 'ai')->count(), $q);
            $this->assertTrue((bool) $this->thread($id)->waiting, $q);
        }
    }

    public function test_eva_stops_when_a_person_joins_or_is_asked_for(): void
    {
        $this->catalogue();
        $this->eva('auto');
        [$id, $key] = $this->start('iPad 6 screen price?');
        $this->actingAs($this->cashier)->postJson('/pos/live-chat/'.$this->thread($id)->id.'/reply', ['body' => 'Hello, Sam', 'client_token' => 'tok-staff-abcdefgh1'])->assertCreated();
        auth()->logout();
        $this->say($id, $key, 'iPhone 17 Pro screen price?');
        $this->assertSame('visitor', $this->last($id)->sender);
        $this->assertStringContainsString('£299', $this->thread($id)->eva_draft);
        [$id, $key] = $this->start('iPad 6 screen price?');
        $this->postJson($this->host."/storefront/account/chat/threads/$id/person", [], ['X-Chat-Key' => $key])->assertOk();
        $this->assertSame('customer_request', $this->thread($id)->handoff_reason);
        $this->say($id, $key, 'iPhone 17 Pro screen price?');
        $this->assertSame('visitor', $this->last($id)->sender);
    }

    public function test_ask_me_first_waits_for_a_tap(): void
    {
        $this->catalogue();
        $this->eva('ask');
        [$id, $key] = $this->start('iPad 6 screen price?');
        $t = $this->thread($id);
        $this->assertSame(0, DB::table('ra_live_chat_messages')->where('sender', 'ai')->count());
        $this->assertStringContainsString('£89', $t->eva_draft);
        $this->actingAs($this->secondCashier)->post("/pos/live-chat/$t->id/eva", ['seen' => md5($t->eva_draft)])->assertNotFound();
        $this->actingAs($this->cashier)->get("/pos/live-chat/$t->id")->assertOk()->assertSee('Eva suggests');
        $this->actingAs($this->cashier)->get('/pos/live-chat')->assertSee('Eva has a reply ready');
        $this->actingAs($this->cashier)->postJson("/pos/live-chat/$t->id/eva", ['seen' => 'old'])->assertStatus(409);
        $this->actingAs($this->cashier)->postJson("/pos/live-chat/$t->id/eva", ['seen' => md5($t->eva_draft)])->assertCreated()->assertJsonPath('message.label', 'Eva (automated)');
        $this->assertNull($this->thread($id)->eva_draft);
        $this->assertFalse((bool) $this->thread($id)->waiting);
        // A topic that is not ticked is only suggested, also when she replies by herself.
        $this->eva('auto', ['hours']);
        [$id] = $this->start('iPad 6 screen price?');
        $this->assertStringContainsString('£89', $this->thread($id)->eva_draft);
        // Switching her off clears what is waiting.
        $this->eva('off');
        $this->assertNull($this->thread($id)->eva_draft);
    }

    public function test_eva_gives_opening_hours_only_when_the_shop_filled_them_in(): void
    {
        $this->eva('auto');
        [$id] = $this->start('What time are you open on Saturday?');
        $this->assertSame(0, DB::table('ra_live_chat_messages')->where('sender', 'ai')->count());
        DB::table('ra_branches')->where('id', $this->main->id)->update(['address' => '1 Sample Street', 'postcode' => 'M1 1AA', 'hours_structured' => 1]);
        for ($d = 1; $d <= 7; $d++) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $this->main->id, 'weekday' => $d, 'closed' => $d === 7, 'opens' => $d === 7 ? null : '09:00', 'closes' => $d === 7 ? null : '17:30']);
        [$id] = $this->start('What time are you open on Saturday?');
        $this->assertStringContainsString('Saturday: 09:00 to 17:30', $this->last($id)->body);
        $this->assertStringContainsString('Sunday: closed', $this->last($id)->body);
    }

    public function test_website_chats_are_listed_in_the_ai_view_for_the_right_branch(): void
    {
        [$id] = $this->start('Hello there, can you help');
        $w = \App\Services\AgentChat\RaAgentChat::web($this->cashier);
        $this->assertSame(['Sam Sample', true, '/pos/live-chat/'.$this->thread($id)->id], [$w[0]['title'], $w[0]['new'], $w[0]['url']]);
        $this->assertSame([], \App\Services\AgentChat\RaAgentChat::web($this->secondCashier));
        $this->assertTrue(RaLiveChat::staffOnline($this->shop->id, $this->main->id));
    }
}
