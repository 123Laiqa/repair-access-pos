<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\BrowserAssist\EvaCloud;
use App\Services\BrowserAssist\EvaLedger;
use App\Services\RaPlatformAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class EvaBrowserTest extends TestCase
{
    use RefreshDatabase;

    private User $a;

    private User $b;

    private const URL = 'https://inventory.test/demo';

    private const API = '/api/v1/browser-assist/eva/';

    private const POS = '/pos/browser-assist/eva';

    private string $kind = 'read_page';

    private int $input = 42;

    private bool $cancel = false;

    private ?int $active = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/v1/messages' => function ($r) {
            $this->assertSame('claude-sonnet-5-6', $r['model']);
            $this->assertStringNotContainsString('inventory.test', $r->body());
            if ($this->cancel) {
                DB::table('ra_browser_assist_sessions')->where('id', $this->active)->update(['status' => 'ended']);
            }

            return Http::response(['model' => $r['model'], 'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => $this->input, 'output_tokens' => 9],
                'content' => [['type' => 'tool_use', 'name' => 'eva_step', 'input' => ['kind' => $this->kind]]]]);
        }]);
        $shops = [];
        foreach (['a', 'b'] as $name) {
            $shop = RaShop::create(['slug' => 'eva-'.$name, 'name' => 'Shop '.$name, 'contact_email' => $name.'@example.test', 'status' => 'approved']);
            $this->$name = User::create(['name' => 'Owner '.$name, 'email' => $name.'@example.test', 'password' => 'test-password-only',
                'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
            $shops[$shop->id] = ['budget' => EvaLedger::HOLD + 1000, 'ms' => 60000, 'tab_url' => self::URL, 'cloud_url' => self::URL];
        }
        config(['ra_browser_assist.enabled' => true, 'eva_browser.enabled' => true, 'eva_browser.credit_confirmed' => true,
            'eva_browser.shops' => $shops, 'eva_browser.global' => 2 * EvaLedger::HOLD + 5000, 'eva_browser.crm' => 5000, 'eva_browser.ms' => 120000,
            'eva_browser.tab' => true, 'eva_browser.cloud' => true, 'ra_support_chat.enabled' => true,
            'ra_agent_chat.shops' => (string) $this->a->ra_shop_id, 'ra_agent_pro.enabled' => true]);
        DB::table('ra_browser_assist_settings')->insert(['shops_enabled' => true, 'ai_enabled' => true]);
        RaPlatformAccounts::save('anthropic', ['api_key' => 'fake-test-only'], $this->a->id);
    }

    private function form(string $mode = 'tab'): array
    {
        return ['mode' => $mode, 'kind' => $this->kind, 'target' => self::URL, 'approval' => (string) Str::uuid(), 'approved' => true];
    }

    private function pair(?User $user = null): array
    {
        $form = $this->form();
        $r = $this->actingAs($user ?? $this->a)->postJson(self::POS, $form)->assertOk();
        $this->active = $r->json('id');
        $code = ['code' => $r->json('code')];
        $token = $this->postJson(self::API.'pair', $code)->assertOk()->json('token');

        return [$this->active, ['Authorization' => 'Bearer '.$token], $code, $form];
    }

    private function runTab(array $h, bool $control = false)
    {
        return $this->postJson(self::API.'run', ['target' => self::URL, 'view' => true, 'control' => $control], $h);
    }

    public function test_chat_to_owner_approval_to_paired_tab_and_single_result(): void
    {
        $this->actingAs($this->a)->postJson('/pos/agent/messages', ['body' => 'Eva browser', 'token' => 'token-123456'])->assertOk()->assertJsonPath('go', '/pos/browser-assist');
        $this->get('/pos/browser-assist')->assertOk()->assertSee('Approve once');
        [$id,$h,$code,$form] = $this->pair();
        $this->postJson(self::POS, $form)->assertStatus(409);
        $this->postJson(self::API.'pair', $code)->assertStatus(422);
        $this->postJson('/api/v1/browser-assist/consent', ['view' => true, 'screen' => true], $h)->assertUnauthorized();
        $this->postJson(self::API.'run', ['view' => false, 'control' => false, 'target' => self::URL], $h)->assertStatus(422);
        $this->runTab($h)->assertOk()->assertJsonPath('kind', 'read_page');
        $this->runTab($h)->assertStatus(409);
        $this->travel(2)->seconds();
        $this->postJson(self::API.'finish', ['rows' => 4], $h)->assertOk();
        $this->postJson(self::API.'finish', ['rows' => 5], $h)->assertStatus(409);
        $this->get('/pos/browser-assist/'.$id)->assertOk()->assertSee('Table rows counted: 4');
        $r = EvaLedger::rows()->first();
        $this->assertSame(174, (int) $r->micro_usd);
        $this->assertGreaterThanOrEqual(2000, $r->tab_ms);
        $this->assertEquals(0, $r->cloud_ms);
        Http::assertSentCount(1);
    }

    public function test_cloud_requires_configured_provider(): void
    {
        $this->actingAs($this->a)->postJson(self::POS, $this->form('cloud'))->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_cloud_only_accepts_count(): void
    {
        $this->actingAs($this->a);
        $fake = $this->mock(EvaCloud::class);
        $fake->shouldReceive('ready')->andReturnNull();
        $fake->shouldReceive('count')->once()->with(self::URL, \Mockery::type('int'))->andReturn(8);
        $this->postJson(self::POS, $this->form('cloud'))->assertOk()->assertJsonPath('rows', 8);
        $row = EvaLedger::rows()->first();
        $this->assertGreaterThan(0, $row->cloud_ms);
        $this->assertEquals(0, $row->tab_ms);
        $this->kind = 'scroll';
        $this->postJson(self::POS, $this->form('cloud'))->assertForbidden();
    }

    public function test_isolation_role_expiry_and_stop(): void
    {
        [$id,$h] = $this->pair();
        $this->actingAs($this->b)->get('/pos/browser-assist/'.$id)->assertNotFound();
        $this->postJson('/pos/browser-assist/'.$id.'/end')->assertNotFound();
        $this->postJson(self::API.'stop', [], $h)->assertOk();
        $this->runTab($h)->assertStatus(410);
        [, $other] = $this->pair($this->b);
        $this->travel(61)->minutes();
        $this->runTab($other)->assertStatus(410);
        [, $last] = $this->pair();
        $this->a->update(['ra_role' => 'manager']);
        $this->runTab($last)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_grants_and_tool_arguments_never_escalate(): void
    {
        $this->kind = 'scroll';
        [, $h] = $this->pair();
        $this->runTab($h)->assertForbidden();
        $this->kind = 'click';
        $this->runTab($h, true)->assertForbidden();
        $this->assertSame('metered', EvaLedger::rows()->value('phase'));
        $this->assertEquals(174, EvaLedger::rows()->value('micro_usd'));
    }

    public function test_global_reserve_and_combined_shop_time(): void
    {
        [, $h] = $this->pair();
        config(['eva_browser.global' => EvaLedger::HOLD + 4999]);
        $this->runTab($h)->assertStatus(429);
        config(['eva_browser.global' => EvaLedger::HOLD + 5000, 'eva_browser.shops.'.$this->a->ra_shop_id.'.ms' => 29999]);
        $this->runTab($h)->assertStatus(429);
        config(['eva_browser.shops.'.$this->a->ra_shop_id.'.ms' => 30000]);
        $this->runTab($h)->assertOk();
        [, $second] = $this->pair($this->b);
        $this->runTab($second)->assertStatus(429);
        Http::assertSentCount(1);
    }

    public function test_overspend_trips_durable_gate_and_stops_other_tenant(): void
    {
        [, $h] = $this->pair();
        [, $other] = $this->pair($this->b);
        $this->input = EvaLedger::MAX_INPUT + 1;
        $this->runTab($h)->assertStatus(429);
        $this->runTab($other)->assertStatus(503);
        Http::assertSentCount(1);
    }

    public function test_revocation_in_flight_still_meters_but_never_dispatches(): void
    {
        [, $h] = $this->pair();
        $this->cancel = true;
        $this->runTab($h)->assertStatus(410);
        $this->assertEquals(174, EvaLedger::rows()->value('micro_usd'));
        $this->assertSame('metered', EvaLedger::rows()->value('phase'));
    }

    public function test_pairing_scope_credit_approval_and_duration_fail_closed(): void
    {
        $this->actingAs($this->a);
        $form = $this->form();
        $this->postJson(self::POS, ['approved' => false] + $form)->assertStatus(422);
        $this->postJson(self::POS, ['target' => 'https://not-permitted.test/demo'] + $form)->assertForbidden();
        config(['eva_browser.credit_confirmed' => false]);
        $this->postJson(self::POS, $form)->assertNotFound();
        config(['eva_browser.credit_confirmed' => true]);
        $r = $this->postJson(self::POS, $form)->assertOk();
        $code = ['code' => $r->json('code')];
        $this->postJson('/api/v1/browser-assist/pair', $code)->assertStatus(422);
        $token = $this->postJson(self::API.'pair', $code)->assertOk()->json('token');
        $this->travel(31)->seconds();
        $this->runTab(['Authorization' => 'Bearer '.$token])->assertStatus(410);
        Http::assertNothingSent();
    }

    public function test_missing_usage_preserves_entire_hold_after_failure(): void
    {
        [, $h] = $this->pair();
        $this->input = 0;
        $this->runTab($h)->assertStatus(502);
        $row = EvaLedger::rows()->first();
        $this->assertSame('reserved', $row->phase);
        $this->assertEquals(EvaLedger::HOLD, $row->micro_usd);
        $this->assertEquals(EvaLedger::LEASE, $row->tab_ms);
        [, $second] = $this->pair();
        $this->runTab($second)->assertStatus(429);
        Http::assertSentCount(1);
    }

    public function test_disabled_gate_rejects_final_result_and_still_allows_stop(): void
    {
        [, $h] = $this->pair();
        $this->runTab($h)->assertOk();
        DB::table('ra_eva_browser_gate')->update(['stopped' => true]);
        $this->postJson(self::API.'finish', ['rows' => 2], $h)->assertStatus(503);
        $this->postJson(self::API.'stop', [], $h)->assertOk();
        $this->assertNull(EvaLedger::rows()->value('row_count'));
    }

    public function test_pilot_cannot_choose_unmetered_worker_or_more_than_twenty_shops(): void
    {
        $this->actingAs($this->a)->postJson('/pos/browser-assist', ['controller' => 'ai'])->assertForbidden();
        config(['eva_browser.shops' => array_fill(1, 21, ['tab_url' => self::URL])]);
        $this->postJson(self::POS, $this->form())->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_approved_control_and_integer_only_result(): void
    {
        $this->kind = 'scroll';
        [, $h] = $this->pair();
        $this->runTab($h, true)->assertOk()->assertJsonPath('kind', 'scroll');
        $this->postJson(self::API.'finish', ['rows' => 'synthetic text'], $h)->assertStatus(422);
        $this->postJson(self::API.'finish', [], $h)->assertOk();
        $this->assertSame('done', EvaLedger::rows()->value('phase'));
    }
}
