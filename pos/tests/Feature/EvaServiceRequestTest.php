<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BrowserAssist\EvaLedger;
use Illuminate\Support\Str;
use App\Services\Eva\ReservedMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EvaServiceRequestTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/pos/ai-feature-chat/service';
    private const INPUT = ['category' => 'app', 'message' => 'Please add a repair progress screen to my app.'];
    private User $owner;
    private User $manager;
    private User $developer;
    private User $reviewer;
    private ReservedMessages $fake;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        config(['ra_ai_feature_chat.shops' => '24,25', 'ra_ai_feature_chat.service_trial' => true,
            'services.crm.url' => 'https://crm.example.test', 'services.crm.secret' => 'fixture',
            'services.crm.installation' => 'test', 'ra_starter_menus.enabled' => true, 'ra_layouts.repair_shops' => 'all']);
        foreach ([24, 25] as $shop) {
            DB::table('ra_shops')->insert(['id' => $shop, 'name' => "Sample $shop", 'slug' => "sample-$shop",
                'contact_email' => "$shop@example.test", 'status' => 'approved', 'menu_style' => 'starter_retail']);
        }
        $this->owner = $this->person(24, 'owner');
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => 24, 'name' => 'Synthetic', 'is_active' => true]);
        $team = ['branch' => $branch];
        foreach (['manager', 'developer', 'reviewer'] as $slot) {
            $this->$slot = $this->person(24, $slot === 'manager' ? 'manager' : 'staff');
            $team[$slot] = $this->$slot->id;
            DB::table('ra_branch_user')->insert(['ra_shop_id' => 24, 'ra_branch_id' => $branch, 'user_id' => $team[$slot]]);
        }
        config(['ra_ai_feature_chat.review_teams' => [24 => $team],
            'eva_browser.enabled' => true, 'eva_browser.credit_confirmed' => true,
            'eva_browser.global' => 5 * EvaLedger::HOLD, 'eva_browser.crm' => 3 * EvaLedger::HOLD,
            'eva_browser.shops' => [24 => ['budget' => 3 * EvaLedger::HOLD, 'ms' => 30000]]]);
        $this->actingAs($this->owner);
        $this->fake = new class implements ReservedMessages {
            public array $calls = [];
            public string $type = 'text';
            public bool $stop = false;
            public array $usage = ['input_tokens' => 15, 'output_tokens' => 7];

            public function messages(int $shop, string $requestId, array $payload): array
            {
                abort_if($this->stop, 429);
                $this->calls[] = [$shop, $requestId, $payload];
                return ['model' => 'claude-sonnet-5-6', 'usage' => $this->usage, 'stop_reason' => 'end_turn', 'content' => [['type' => $this->type, 'text' => 'Show repair progress.']]];
            }
        };
        app()->instance(ReservedMessages::class, $this->fake);
    }

    private function person(int $shop, string $role): User
    {
        return User::forceCreate(['name' => 'Sample', 'email' => uniqid().'@example.test', 'password' => bcrypt('fixture'),
            'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function preview(array $extra = []): string
    {
        return $this->postJson(self::BASE.'/preview', $extra + self::INPUT)->assertOk()
            ->assertJsonPath('summary', 'Show repair progress.')->assertSee('AI answers need verification')->json('id');
    }

    private function confirm(string $id, array $extra = [])
    {
        return $this->postJson(self::BASE."/$id/confirm", $extra + ['confirmation' => 'yes']);
    }

    public function test_review_receipt_and_scoped_status(): void
    {
        Http::fakeSequence()->push(['data' => ['id' => 'T-24']], 201)
            ->push(['data' => ['id' => 'T-24', 'status' => 'resolved', 'invoice' => 'private']])
            ->pushStatus(503)->push(['data' => ['id' => 'T-25', 'status' => 'open']]);
        $id = $this->preview();
        foreach (['preview', "$id/confirm", "$id/review"] as $path) {
            $this->assertSame('person', \App\Services\Connector\Requests::needs($this->owner, 'POST', self::BASE.'/'.$path));
        }
        $this->assertSame([24, $id], array_slice($this->fake->calls[0], 0, 2));
        $this->assertSame(self::INPUT['message'], $this->fake->calls[0][2]['messages'][0]['content']);
        $this->getJson(self::BASE."/$id")->assertNotFound();
        foreach (['no', true, 1, null] as $no) $this->confirm($id, ['confirmation' => $no])->assertStatus(422);
        $this->confirm($id, ['message' => 'changed'])->assertStatus(422);
        Http::assertNothingSent();
        $this->assertDatabaseMissing('ra_audit_logs', ['action' => 'eva.service_received']);
        $this->confirm($id)->assertOk()->assertJsonPath('ref', 'T-24');
        $this->confirm($id)->assertOk()->assertJsonPath('ref', 'T-24');
        Http::assertSentCount(1);
        $this->get('/pos/ai-feature-chat')->assertOk()->assertSee('Check T-24');
        Http::assertSent(fn ($r) => $r->url() === 'https://crm.example.test/api/v1/portal/tickets'
            && $r->hasHeader('Idempotency-Key', $id) && $r['category'] === 'app'
            && str_contains($r['description'], self::INPUT['message']) && !str_contains($r['description'], 'Show repair progress.'));
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'eva.service_received')->count());
        $this->actingAs($this->person(25, 'owner'))->getJson(self::BASE."/$id")->assertNotFound();
        $this->actingAs($this->owner)->getJson(self::BASE."/$id")->assertExactJson(['ref' => 'T-24', 'status' => 'resolved']);
        $this->getJson(self::BASE."/$id")->assertStatus(502);
        $this->getJson(self::BASE."/$id")->assertStatus(502);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_connector_reads_only_the_receipt_and_cannot_confirm(): void
    {
        Http::fakeSequence()->push(['data' => ['id' => 'T-24']])
            ->push(['data' => ['id' => 'T-24', 'status' => 'open', 'internal_notes' => 'private']]);
        $id = $this->preview();
        $link = (object) ['id' => 17, 'active_branch_id' => null];
        $path = self::BASE."/$id";
        $attempt = \App\Services\Connector\Runner::run($this->owner, $link, 'POST', "$path/confirm", ['confirmation' => 'yes'], ['json' => true]);
        $this->assertSame(403, $attempt['status']);
        Http::assertNothingSent();
        $this->confirm($id)->assertOk();
        $reply = \App\Services\Connector\Runner::run($this->owner, $link, 'GET', $path, [], ['json' => true]);
        $this->assertSame(['ref' => 'T-24', 'status' => 'open'], $reply['json']);
    }

    public function test_permissions_tampering_and_expiry(): void
    {
        Http::fake();
        $id = $this->preview();
        foreach ([24, 25] as $shop) {
            $this->actingAs($this->person($shop, 'owner'));
            $this->confirm($id)->assertNotFound();
        }
        $this->actingAs($this->person(24, 'manager'));
        $this->confirm($id)->assertForbidden();
        $this->actingAs($this->owner);
        DB::table('users')->where('id', $this->owner->id)->update(['ra_role' => 'manager']);
        $this->confirm($id)->assertForbidden();
        DB::table('users')->where('id', $this->owner->id)->update(['ra_role' => 'owner']);
        $this->travel(11)->minutes();
        $this->confirm($id)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_disabled_untrusted_and_stopped(): void
    {
        Http::fake();
        config(['ra_ai_feature_chat.service_trial' => false]);
        $this->postJson(self::BASE.'/preview', self::INPUT)->assertNotFound();
        config(['ra_ai_feature_chat.service_trial' => true]);
        foreach ([['shop_id' => 25], ['category' => 'billing'], ['message' => 'bank balance'], ['layout' => 'unknown']] as $bad) {
            $this->postJson(self::BASE.'/preview', $bad + self::INPUT)->assertStatus(422);
        }
        $this->assertSame([], $this->fake->calls);
        $this->fake->type = 'tool_use';
        $this->postJson(self::BASE.'/preview', self::INPUT)->assertStatus(502);
        $this->fake->stop = true;
        $this->postJson(self::BASE.'/preview', self::INPUT)->assertStatus(429);
        Http::assertNothingSent();
    }

    public function test_retry_and_layout_proposal(): void
    {
        Http::fakeSequence()->pushStatus(503)->push(['data' => ['id' => 'T-26']]);
        $this->get('/pos/ai-feature-chat')->assertOk()->assertSee('Send for review');
        $layout = \App\Services\RaShopLayouts::offered(24, 'ra_layouts2.list')[0];
        $id = $this->preview(['category' => 'storefront_change', 'layout' => $layout]);
        $this->confirm($id)->assertStatus(502);
        $this->confirm($id)->assertOk();
        foreach (Http::recorded() as [$r]) {
            $this->assertTrue($r->hasHeader('Idempotency-Key', $id));
            $this->assertStringContainsString("Proposed layout: $layout", $r['description']);
        }
        $this->assertDatabaseMissing('ra_shop_layouts', ['ra_shop_id' => 24]);
        $this->preview(['category' => 'other']);
    }

    public function test_native_review_is_scoped_and_requires_the_same_tested_branch(): void
    {
        Http::fakeSequence()->push(['data' => ['id' => 'T-24']]);
        $id = $this->preview();
        $this->confirm($id)->assertOk();
        $path = self::BASE."/$id/review";
        $commit = str_repeat('a', 40);
        $step = fn ($user, $action, $sha = null) => $this->actingAs($user)->postJson($path,
            ['action' => $action, 'commit' => $sha, 'confirmation' => 'yes']);
        $this->actingAs($this->manager)->getJson(self::BASE.'/queue')->assertJsonPath('0.state', 'submitted')
            ->assertDontSee('progress');
        $this->actingAs($this->person(25, 'owner'))->getJson(self::BASE.'/queue')->assertExactJson([]);
        $this->actingAs($this->person(24, 'staff'))->getJson(self::BASE.'/queue')->assertForbidden();
        $step($this->person(25, 'manager'), 'assign')->assertNotFound();
        $step($this->person(24, 'manager'), 'assign')->assertForbidden();
        $step($this->owner, 'approve_owner', $commit)->assertStatus(409);
        $step($this->manager, 'assign')->assertJsonPath('branch', "review/eva-$id");
        $step($this->manager, 'assign')->assertStatus(409);
        $step($this->reviewer, 'submit_tests', $commit)->assertForbidden();
        $step($this->developer, 'submit_tests', $commit)->assertStatus(409);
        $proof = ['branch' => 'main', 'developer' => $this->developer->id, 'commit' => $commit, 'passed' => true];
        $key = "ra_ai_feature_chat.review_evidence.24.$id";
        config([$key => $proof]);
        $step($this->developer, 'submit_tests', $commit)->assertStatus(409);
        $proof['branch'] = "review/eva-$id";
        config([$key => $proof]);
        $step($this->developer, 'submit_tests', $commit)->assertJsonPath('state', 'tested');
        $step($this->developer, 'approve_staff', $commit)->assertForbidden();
        $step($this->reviewer, 'approve_staff', $commit)->assertJsonPath('state', 'staff_reviewed');
        $step($this->owner, 'approve_owner', str_repeat('b', 40))->assertStatus(409);
        $step($this->owner, 'approve_owner', $commit)->assertJsonPath('state', 'reviewed');
        $this->getJson(self::BASE.'/queue')->assertJsonPath('0.state', 'reviewed');
        $this->assertSame(4, DB::table('ra_audit_logs')->where('action', 'eva.service_review')->count());
        Http::assertSentCount(1);
    }

    public function test_roster_branch_and_owner_revocation_block_handoff(): void
    {
        Http::fakeSequence()->push(['data' => ['id' => 'T-24']]);
        $id = $this->preview();
        $member = DB::table('ra_branch_user')->where('user_id', $this->developer->id);
        $row = $member->first();
        $member->delete();
        $this->confirm($id)->assertForbidden();
        $this->postJson(self::BASE.'/preview', self::INPUT)->assertForbidden();
        $this->assertCount(1, $this->fake->calls);
        Http::assertNothingSent();
        DB::table('ra_branch_user')->insert((array) $row);
        $this->confirm($id)->assertOk();
        DB::table('users')->where('id', $this->owner->id)->update(['ra_status' => 'inactive']);
        $this->actingAs($this->manager)->postJson(self::BASE."/$id/review", ['action' => 'assign', 'confirmation' => 'yes'])
            ->assertForbidden();
    }

    public function test_shared_budget_caps_and_stopped_gate_block_dispatch(): void
    {
        Http::fake();
        $post = fn () => $this->postJson(self::BASE.'/preview', self::INPUT);
        foreach (['eva_browser.global', 'eva_browser.crm', 'eva_browser.shops.24.budget', 'eva_browser.credit_confirmed', 'eva_browser.enabled'] as $field) {
            $original = config($field);
            config([$field => null]);
            $post()->assertStatus(503);
            config([$field => $original]);
        }
        config(['eva_browser.crm' => EvaLedger::HOLD - 1]);
        $post()->assertStatus(429);
        config(['eva_browser.crm' => EvaLedger::HOLD, 'eva_browser.shops.24.budget' => EvaLedger::HOLD - 1]);
        $post()->assertStatus(429);
        $this->assertSame([], $this->fake->calls);
        $this->assertSame(0, EvaLedger::rows()->count());
        config(['eva_browser.shops.24.budget' => EvaLedger::HOLD]);
        $id = $this->preview();
        $row = EvaLedger::rows()->where('approval', $id)->first();
        $this->assertSame('metered', $row->phase);
        $this->assertSame(100, $row->micro_usd);
        $this->assertSame(0, $row->tab_ms + $row->cloud_ms);
        $post()->assertStatus(429);
        DB::table('ra_eva_browser_gate')->update(['stopped' => true]);
        $this->confirm($id)->assertStatus(503);
        $post()->assertStatus(503);
        $this->assertCount(1, $this->fake->calls);
        Http::assertNothingSent();
    }

    public function test_replay_and_reduced_caps_never_redispatch_or_create_a_ticket(): void
    {
        Http::fake();
        $id = $this->preview();
        $session = EvaLedger::rows()->where('approval', $id)->value('session_id');
        foreach ([
            fn () => \App\Services\Eva\ServiceDraft::summarize($this->owner, $id, 'different text'),
            fn () => EvaLedger::settle($session, ['input_tokens' => 1, 'output_tokens' => 1]),
        ] as $replay) {
            try {
                $replay();
                $this->fail('Duplicate dispatch or settlement');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
        }
        $this->assertCount(1, $this->fake->calls);
        $this->assertSame(100, (int) EvaLedger::rows()->sum('micro_usd'));
        config(['eva_browser.shops.24.budget' => 99]);
        $this->confirm($id)->assertStatus(429);
        Http::assertNothingSent();
    }

    public function test_unknown_usage_holds_and_overrun_stops_both_modes(): void
    {
        Http::fake();
        $this->fake->usage = [];
        $this->postJson(self::BASE.'/preview', self::INPUT)->assertStatus(502);
        $this->assertSame(EvaLedger::HOLD, (int) EvaLedger::rows()->where('phase', 'reserved')->sum('micro_usd'));
        $this->fake->usage = ['input_tokens' => 15, 'output_tokens' => 129];
        $this->postJson(self::BASE.'/preview', self::INPUT)->assertStatus(429);
        $this->assertSame(1, EvaLedger::rows()->where('phase', 'blocked')->count());
        $this->assertTrue((bool) DB::table('ra_eva_browser_gate')->value('stopped'));
        Http::assertNothingSent();
    }

    public function test_browser_and_crm_share_shop_but_keep_distinct_reserves(): void
    {
        Http::fake();
        config(['eva_browser.crm' => EvaLedger::HOLD, 'eva_browser.global' => 2 * EvaLedger::HOLD,
            'eva_browser.ms' => 60000, 'eva_browser.shops.24.budget' => EvaLedger::HOLD]);
        $this->preview();
        EvaLedger::rows()->insert(['session_id' => 1, 'owner_id' => $this->owner->id, 'ra_shop_id' => 24,
            'mode' => 'tab', 'kind' => 'read_page', 'approval' => Str::uuid(), 'target' => 'https://example.test/demo', 'phase' => 'approved']);
        $reserve = fn () => EvaLedger::locked(fn () => EvaLedger::reserve(
            EvaLedger::rows()->where('session_id', 1)->first(), config('eva_browser.shops.24')));
        try {
            $reserve();
            $this->fail('The CRM usage must consume shared shop credit');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            $this->assertSame(429, $e->getStatusCode());
        }
        config(['eva_browser.shops.24.budget' => EvaLedger::HOLD + 100]);
        $reserve();
        $this->assertSame(EvaLedger::HOLD + 100, (int) EvaLedger::rows()->sum('micro_usd'));
    }
}
