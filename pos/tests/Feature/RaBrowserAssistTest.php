<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Browser assist: nothing is seen or controlled without the customer's separate view and control permissions. */
class RaBrowserAssistTest extends TestCase
{
    use RefreshDatabase;

    private const IMG = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQ==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['ra_browser_assist.enabled' => true]);
    }

    private function user(string $role, string $slug = 'ba-shop'): User
    {
        $shop = $role === 'super_admin' ? null : RaShop::firstOrCreate(['slug' => $slug], ['name' => 'Shop '.$slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        return User::create(['name' => $role.' '.$slug, 'email' => $role.'.'.$slug.'@ba.example.test', 'password' => 'test-password-123456',
            'ra_shop_id' => $shop?->id, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function settings(array $s): void
    {
        DB::table('ra_browser_assist_settings')->insert($s + ['created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{0:int,1:string} session id and code */
    private function start(User $u, string $controller = 'staff', string $base = 'admin'): array
    {
        $this->actingAs($u)->post("/$base/browser-assist", ['controller' => $controller, 'label' => 'Help with set-up'])->assertRedirect();
        $id = (int) DB::table('ra_browser_assist_sessions')->max('id');
        return [$id, session('ra_ba_code')];
    }

    private function pair(string $code): string
    {
        return $this->postJson('/api/v1/browser-assist/pair', ['code' => $code])->assertOk()->json('token');
    }

    private function dev(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }

    public function test_everything_404s_while_switched_off(): void
    {
        config(['ra_browser_assist.enabled' => false]);
        $this->actingAs($this->user('super_admin'))->get('/admin/browser-assist')->assertNotFound();
        $this->postJson('/api/v1/browser-assist/pair', ['code' => 'ABCDEFGH'])->assertNotFound();
    }

    public function test_pairing_shares_nothing_until_the_customer_allows_view_then_control(): void
    {
        $admin = $this->user('super_admin');
        [$id, $code] = $this->start($admin);
        $this->assertSame(8, strlen($code));
        $this->actingAs($admin)->get("/admin/browser-assist/$id")->assertOk()->assertSee(substr($code, 0, 4));
        $token = $this->pair($code);
        $this->postJson('/api/v1/browser-assist/pair', ['code' => $code])->assertStatus(422); // single use

        // Paired, nothing allowed: no frames, no commands of any kind.
        $this->postJson('/api/v1/browser-assist/frame', ['image' => self::IMG], $this->dev($token))->assertStatus(422);
        $this->actingAs($admin)->post("/admin/browser-assist/$id/command", ['kind' => 'read_page'])->assertSessionHasErrors('kind');
        $this->actingAs($admin)->post("/admin/browser-assist/$id/command", ['kind' => 'navigate', 'url' => 'https://example.test'])->assertSessionHasErrors('kind');

        // View only: frames and reading allowed, control refused.
        $this->postJson('/api/v1/browser-assist/consent', ['view' => true, 'control' => false], $this->dev($token))->assertOk()->assertJsonPath('session.can_control', false);
        $this->postJson('/api/v1/browser-assist/frame', ['image' => self::IMG], $this->dev($token))->assertNoContent();
        $this->actingAs($admin)->getJson("/admin/browser-assist/$id/state")->assertJsonPath('frame.image', self::IMG)->assertJsonPath('can_view', true);
        $this->actingAs($admin)->post("/admin/browser-assist/$id/command", ['kind' => 'click', 'selector' => '#buy'])->assertSessionHasErrors('kind');
        $this->actingAs($admin)->post("/admin/browser-assist/$id/command", ['kind' => 'read_page'])->assertSessionHasNoErrors();
        $cmds = $this->getJson('/api/v1/browser-assist/commands', $this->dev($token))->assertOk()->json('commands');
        $this->assertSame(['read_page'], array_column($cmds, 'kind'));
        $this->postJson('/api/v1/browser-assist/commands/'.$cmds[0]['id'].'/result', ['ok' => true, 'result' => 'Page text'], $this->dev($token))->assertNoContent();

        // Control asked without view is not granted.
        $this->postJson('/api/v1/browser-assist/consent', ['view' => false, 'control' => true], $this->dev($token))->assertJsonPath('session.can_control', false)->assertJsonPath('session.can_view', false);
        $this->actingAs($admin)->getJson("/admin/browser-assist/$id/state")->assertJsonPath('frame', null);

        // View and control: control commands flow.
        $this->postJson('/api/v1/browser-assist/consent', ['view' => true, 'control' => true], $this->dev($token))->assertJsonPath('session.can_control', true);
        $this->actingAs($admin)->post("/admin/browser-assist/$id/command", ['kind' => 'navigate', 'url' => 'https://example.test/a'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/admin/browser-assist/$id/command", ['kind' => 'navigate', 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('payload');

        // Taking control back refuses what was queued and nothing more is delivered.
        $this->postJson('/api/v1/browser-assist/consent', ['view' => true, 'control' => false], $this->dev($token));
        $this->assertSame([], $this->getJson('/api/v1/browser-assist/commands', $this->dev($token))->json('commands'));
        $this->assertSame('refused', DB::table('ra_browser_assist_commands')->where('kind', 'navigate')->value('status'));

        // The customer ends it: the token stops working for actions, the helper sees "ended".
        $this->postJson('/api/v1/browser-assist/end', [], $this->dev($token))->assertNoContent();
        $this->actingAs($admin)->getJson("/admin/browser-assist/$id/state")->assertJsonPath('status', 'ended')->assertJsonPath('can_view', false);
        $this->postJson('/api/v1/browser-assist/consent', ['view' => true, 'control' => true], $this->dev($token))->assertStatus(410);
        $this->assertTrue(DB::table('ra_browser_assist_events')->where('session_id', $id)->where('action', 'control_allowed')->exists());
    }

    public function test_codes_expire_and_bad_tokens_are_refused(): void
    {
        [, $code] = $this->start($this->user('super_admin'));
        [, $used] = $this->start($this->user('super_admin', 'second'));
        $this->pair($used);
        $this->postJson('/api/v1/browser-assist/pair', ['code' => $used])->assertStatus(422);
        $this->travel(11)->minutes();
        $this->postJson('/api/v1/browser-assist/pair', ['code' => $code])->assertStatus(422);
        $this->getJson('/api/v1/browser-assist/state', $this->dev(str_repeat('x', 48)))->assertUnauthorized();
    }

    public function test_shops_need_super_admin_permission_and_stay_inside_their_own_shop(): void
    {
        $owner = $this->user('owner', 'shop-a');
        $other = $this->user('owner', 'shop-b');
        $this->actingAs($owner)->get('/pos/browser-assist')->assertForbidden();
        $this->settings(['shops_enabled' => true]);
        $this->actingAs($this->user('cashier', 'shop-a'))->get('/pos/browser-assist')->assertForbidden();
        $this->actingAs($owner)->get('/admin/browser-assist')->assertForbidden();
        [$id] = $this->start($owner, 'staff', 'pos');
        $this->actingAs($owner)->get("/pos/browser-assist/$id")->assertOk();
        $this->actingAs($other)->get("/pos/browser-assist/$id")->assertNotFound();
        $this->actingAs($this->user('super_admin'))->get("/admin/browser-assist/$id")->assertNotFound();
    }

    public function test_the_repair_agent_needs_super_admin_permission_its_token_and_the_customers_permission(): void
    {
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->post('/admin/browser-assist', ['controller' => 'ai'])->assertSessionHasErrors('controller');
        $this->settings(['ai_enabled' => true]);
        $ai = str_repeat('a', 40);
        config(['ra_browser_assist.ai_token' => $ai]);
        [$id, $code] = $this->start($admin, 'ai');
        $token = $this->pair($code);
        $this->assertTrue($this->getJson('/api/v1/browser-assist/state', $this->dev($token))->json('session.ai'));
        $h = ['Authorization' => 'Bearer '.$ai, 'Accept' => 'application/json'];
        $this->postJson("/api/v1/browser-assist/ai/sessions/$id/commands", ['kind' => 'read_page'], ['Authorization' => 'Bearer wrong', 'Accept' => 'application/json'])->assertUnauthorized();
        $this->postJson("/api/v1/browser-assist/ai/sessions/$id/commands", ['kind' => 'read_page'], $h)->assertStatus(422);
        $this->postJson('/api/v1/browser-assist/consent', ['view' => true, 'control' => true], $this->dev($token));
        $this->postJson("/api/v1/browser-assist/ai/sessions/$id/commands", ['kind' => 'type', 'selector' => '#q', 'text' => 'screen'], $h)->assertCreated();
        $this->assertTrue($this->getJson('/api/v1/browser-assist/commands', $this->dev($token))->json('commands.0.by_ai'));
        // A person cannot drive a Repair Agent session, and the agent cannot drive a staff session.
        $this->actingAs($admin)->post("/admin/browser-assist/$id/command", ['kind' => 'read_page'])->assertForbidden();
        [$staffId] = $this->start($admin);
        $this->postJson("/api/v1/browser-assist/ai/sessions/$staffId/commands", ['kind' => 'read_page'], $h)->assertNotFound();
    }

    public function test_internal_ollama_browser_stays_off_until_the_gpu_server_switch(): void
    {
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->get('/admin/browser-assist')->assertOk()->assertSee('Internal Ollama browser')->assertSee('on hold');
        $this->actingAs($admin)->post('/admin/browser-assist/settings', ['internal_browser_on' => 1, 'internal_browser_url' => 'https://browser.example.test'])->assertSessionHasErrors('internal_browser_on');
        $this->actingAs($admin)->post('/admin/browser-assist/settings', ['internal_browser_url' => 'https://browser.example.test', 'internal_browser_domains' => "example.test\nnot a domain"])->assertSessionHasNoErrors();
        $this->assertSame('example.test', DB::table('ra_browser_assist_settings')->value('internal_browser_domains'));
        config(['ra_browser_assist.internal_browser_hardware' => true]);
        $this->actingAs($admin)->post('/admin/browser-assist/settings', ['internal_browser_on' => 1])->assertSessionHasNoErrors();
        $this->assertTrue((bool) DB::table('ra_browser_assist_settings')->value('internal_browser_on'));
        $owner = $this->user('owner');
        $this->actingAs($owner)->post('/pos/browser-assist/settings', ['shops_enabled' => 1])->assertForbidden();
    }

    public function test_shops_follow_the_server_default_until_super_admin_saves_a_choice(): void
    {
        $owner = $this->user('owner');
        config(['ra_browser_assist.shops_default' => true]);
        $this->actingAs($owner)->get('/pos/browser-assist')->assertOk();
        $this->actingAs($this->user('super_admin'))->post('/admin/browser-assist/settings', ['shops_enabled' => 0])->assertSessionHasNoErrors();
        $this->actingAs($owner)->get('/pos/browser-assist')->assertForbidden();
    }

    public function test_the_whole_screen_needs_its_own_permission_and_private_pages_clear_the_picture(): void
    {
        $admin = $this->user('super_admin');
        [$id, $code] = $this->start($admin);
        $token = $this->pair($code);
        $h = $this->dev($token);
        $frame = '/api/v1/browser-assist/frame';
        $this->postJson('/api/v1/browser-assist/consent', ['view' => true, 'control' => false], $h)->assertJsonPath('session.can_screen', false);
        $this->postJson($frame, ['image' => self::IMG, 'source' => 'screen'], $h)->assertStatus(422);
        $this->postJson('/api/v1/browser-assist/consent', ['view' => true, 'control' => true, 'screen' => true], $h)->assertJsonPath('session.can_screen', true);
        $this->postJson($frame, ['image' => self::IMG, 'source' => 'screen'], $h)->assertNoContent();
        $this->postJson($frame, ['image' => self::IMG], $h)->assertNoContent();
        $this->actingAs($admin)->getJson("/admin/browser-assist/$id/state")->assertJsonPath('screen.image', self::IMG)->assertJsonPath('frame.image', self::IMG);
        // A password box appears: the last picture goes at once and the helper is told why.
        $this->postJson($frame, ['note' => 'private'], $h)->assertNoContent();
        $this->actingAs($admin)->getJson("/admin/browser-assist/$id/state")->assertJsonPath('frame.image', null)->assertJsonPath('frame.note', 'private');
        // Clicking on the picture and typing into the box that was clicked.
        $this->actingAs($admin)->postJson("/admin/browser-assist/$id/command", ['kind' => 'click', 'fx' => 0.5, 'fy' => 0.25])->assertOk();
        $this->actingAs($admin)->postJson("/admin/browser-assist/$id/command", ['kind' => 'type', 'text' => 'customers'])->assertOk();
        $this->actingAs($admin)->postJson("/admin/browser-assist/$id/command", ['kind' => 'click', 'fx' => 3, 'fy' => 0])->assertStatus(422);
        $this->assertEquals(['fx' => 0.5, 'fy' => 0.25], $this->getJson('/api/v1/browser-assist/commands', $h)->json('commands.0.payload'));
        // One stop takes back everything.
        $this->postJson('/api/v1/browser-assist/consent', ['view' => false, 'control' => true, 'screen' => true], $h)->assertJsonPath('session.can_screen', false)->assertJsonPath('session.can_control', false);
        $this->actingAs($admin)->getJson("/admin/browser-assist/$id/state")->assertJsonPath('screen', null)->assertJsonPath('frame', null);
        $this->assertSame(1, DB::table('ra_browser_assist_events')->where('action', 'screen_stopped')->count());
    }

    private function trial(): array
    {
        $this->settings(['ai_enabled' => true, 'shops_enabled' => true]);
        DB::statement('CREATE TEMPORARY TABLE eva_test_budget (id INTEGER PRIMARY KEY, stopped INTEGER, usage TEXT)');
        DB::table('eva_test_budget')->insert(['id' => 1, 'usage' => '{}', 'stopped' => 0]);
        $a = $this->user('owner', 'trial-a');
        $b = $this->user('manager', 'trial-b');
        $assist = app(\App\Services\RaBrowserAssist::class);
        $open = function ($user) use ($assist) {
            [, $code] = $assist->create($user, 'ai', null);
            [$session] = $assist->pair($code);
            return $assist->consent($session, true, true);
        };
        $cap = ['tokens' => 400, 'tab_ms' => 1000, 'cloud_ms' => 2000];
        config(['ra_browser_assist.eva_trial' => true, 'ra_browser_assist.trial_limits' => [
            'global' => $cap, 'crm_tokens' => 100, 'request_tokens' => 200,
            'shops' => [$a->ra_shop_id => ['tokens' => 200] + $cap, $b->ra_shop_id => $cap],
        ]]);
        return [app(\App\Services\BrowserAssist\EvaTrial::class), $a, $open($a), $b, $open($b), $assist];
    }

    private function reply(string $kind = 'read_page'): array
    {
        return ['model' => 'claude-sonnet-5-6', 'stop_reason' => 'tool_use',
            'usage' => ['input_tokens' => 30, 'output_tokens' => 40, 'cache_creation_input_tokens' => 10, 'cache_read_input_tokens' => 20],
            'content' => [['type' => 'tool_use', 'name' => 'eva_step', 'input' => ['kind' => $kind]]]];
    }

    private function denied(int $status, callable $attempt): void
    {
        try {
            $attempt();
            $this->fail('Expected denial');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_trial_separates_tenants_modes_and_reserves_crm(): void
    {
        [$trial, $a, $sa, $b, $sb] = $this->trial();
        $this->denied(403, fn () => $trial->simulate($a, $sb->id, 'tab_ms', $this->reply(), 1, false));
        $this->denied(429, fn () => $trial->simulate($b, $sb->id, 'cloud_ms', $this->reply(), 2001, false));
        $this->assertSame('read_page', $trial->simulate($a, $sa->id, 'tab_ms', $this->reply(), 500, false));
        $this->denied(403, fn () => $trial->simulate($a, $sa->id, 'cloud_ms', $this->reply(), 1, false));
        $this->denied(429, fn () => $trial->simulate($a, $sa->id, 'tab_ms', $this->reply(), 1, false));
        $this->assertSame('scroll', $trial->simulate($b, $sb->id, 'cloud_ms', $this->reply('scroll'), 900, true));
        $this->denied(429, fn () => $trial->simulate($b, $sb->id, 'cloud_ms', $this->reply(), 1, false));
        $usage = json_decode(DB::table('eva_test_budget')->value('usage'), true);
        $this->assertSame(200, $usage['global']['tokens']);
        $this->assertSame(500, $usage[$a->ra_shop_id]['tab_ms']);
        $this->assertSame(900, $usage[$b->ra_shop_id]['cloud_ms']);
        $this->assertArrayNotHasKey('cloud_ms', $usage[$a->ra_shop_id]);
        $this->assertSame(40, $usage['global']['cache_read_input_tokens']);
    }

    public function test_trial_rechecks_roles_consent_expiry_and_kill_switch(): void
    {
        [$trial, $a, $sa, $b, $sb, $assist] = $this->trial();
        $run = fn () => $trial->simulate($a, $sa->id, 'tab_ms', $this->reply('scroll'), 1, true);
        $shops = config('ra_browser_assist.trial_limits.shops');
        config(['ra_browser_assist.trial_limits.shops' => array_fill(1, 21, [])]);
        $this->denied(403, $run);
        config(['ra_browser_assist.trial_limits.shops' => $shops]);
        DB::table('eva_test_budget')->update(['stopped' => 1]);
        $this->denied(429, $run);
        DB::table('eva_test_budget')->update(['stopped' => 0]);
        $this->assertSame('{}', DB::table('eva_test_budget')->value('usage'));
        $assist->consent($sa, false, false);
        $this->denied(403, $run);
        $this->assertFalse($assist->find($sa->id)->can_view);
        $b->update(['ra_role' => 'cashier']);
        $this->denied(403, fn () => $trial->simulate($b, $sb->id, 'cloud_ms', $this->reply(), 1, false));
        $this->travel(61)->minutes();
        $this->denied(403, $run);
        $this->assertSame('expired', $assist->find($sa->id)->status);
    }

    public function test_trial_denies_unapproved_and_sensitive_steps_even_if_control_was_granted(): void
    {
        [$trial, $a, $sa, $b, $sb] = $this->trial();
        $this->denied(403, fn () => $trial->simulate($a, $sa->id, 'tab_ms', $this->reply('scroll'), 5, false));
        $this->denied(403, fn () => $trial->simulate($b, $sb->id, 'cloud_ms', $this->reply('type'), 5, true));
        $this->assertSame(200, json_decode(DB::table('eva_test_budget')->value('usage'), true)['global']['tokens']);
    }

    public function test_overrun_halts_both_modes(): void
    {
        [$trial, $a, $sa, $b, $sb] = $this->trial();
        $bad = $this->reply();
        $bad['usage']['input_tokens'] = 250;
        $this->denied(429, fn () => $trial->simulate($a, $sa->id, 'tab_ms', $bad, 1, false));
        $this->assertEquals(1, DB::table('eva_test_budget')->value('stopped'));
        $this->denied(429, fn () => $trial->simulate($b, $sb->id, 'cloud_ms', $this->reply(), 1, false));
    }

    public function test_missing_usage_and_revoked_result_fail_closed(): void
    {
        [$trial, $a, $sa, , , $assist] = $this->trial();
        $this->denied(502, fn () => $trial->simulate($a, $sa->id, 'tab_ms', [], 1, false));
        $this->assertSame(200, json_decode(DB::table('eva_test_budget')->value('usage'), true)['global']['tokens']);
        $command = $assist->queue($sa, null, true, 'read_page', []);
        $assist->deliver($sa);
        $assist->consent($sa, false, false);
        $this->denied(404, fn () => $assist->result($sa, $command->id, true, 'discard'));
    }

    public function test_trial_request_and_control_are_narrow_even_after_pairing(): void
    {
        [$trial, $a, $sa, $b, $sb, $assist] = $this->trial();
        $request = $trial::request();
        $this->assertSame('claude-sonnet-5-6', $request['model']);
        $this->assertSame(['read_page', 'scroll'], $request['tools'][0]['input_schema']['properties']['kind']['enum']);
        $assist->consent($sa, true, false);
        $this->denied(403, fn () => $trial->simulate($a, $sa->id, 'tab_ms', $this->reply('scroll'), 1, true));
        $reply = $this->reply();
        $reply['content'][0]['input']['text'] = 'synthetic';
        $this->denied(403, fn () => $trial->simulate($b, $sb->id, 'cloud_ms', $reply, 1, true));
        $this->assertStringNotContainsString('synthetic', DB::table('eva_test_budget')->value('usage'));
    }
}
