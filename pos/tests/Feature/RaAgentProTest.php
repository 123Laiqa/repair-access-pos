<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\AgentPro\AgentPro;
use App\Services\AgentPro\AgentProSettings;
use App\Services\RaMobileStaff;
use App\Services\RaPlatformAccounts;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Repair Agent Pro (owner, 22 Dec 2026). Synthetic data; the AI companies are faked. */
class RaAgentProTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaShop $other; private User $owner; private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['ra_agent_pro.enabled' => true, 'ra_agent_pro.paid_ai' => false, 'ra_agent_pro.voice_testing' => false]);
        [$this->shop, $this->owner] = $this->makeShop('one');
        [$this->other] = $this->makeShop('two');
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->admin->forceFill(['mfa_secret' => 'JBSWY3DPEHPK3PXP', 'mfa_enabled_at' => now()])->save();
        DB::table('ra_agent_pro_shops')->insert(['ra_shop_id' => $this->shop->id, 'tier' => 'pro']);
    }

    private function makeShop(string $n): array
    {
        $s = RaShop::create(['name' => "Shop $n", 'slug' => "shop-$n", 'contact_email' => "$n@example.test", 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $s->id, 'name' => 'Main', 'is_active' => true]);
        return [$s, $this->person($s, "$n-owner@example.test", 'owner')];
    }

    private function person(RaShop $s, string $email, string $role): User
    {
        $u = User::create(['name' => 'Sam Owner', 'email' => $email, 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => $role, 'ra_status' => 'active']);
        $u->forceFill(['mfa_secret' => 'JBSWY3DPEHPK3PXP', 'mfa_enabled_at' => now()])->save();
        return $u->fresh();
    }

    private function phone(User $u): self
    {
        $t = 'ramob_'.Str::random(48);
        DB::table('ra_mobile_sessions')->insert(['user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'device_name' => 'Phone', 'platform' => 'ios', 'token_hash' => hash('sha256', $t),
            'credential_stamp' => RaMobileStaff::stamp($u), 'last_used_at' => now(), 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
        return $this->withHeader('Authorization', 'Bearer '.$t);
    }

    private function say(string $text, array $more = [])
    {
        return $this->phone($this->owner)->postJson('/api/v1/agent-pro/messages', $more + ['text' => $text, 'via' => 'text', 'key' => (string) Str::uuid()]);
    }

    private function paid(array $s = []): void
    {
        config(['ra_agent_pro.paid_ai' => true, 'ra_platform_accounts.enabled' => true]);
        RaPlatformAccounts::save('anthropic', ['api_key' => 'test-anthropic'], $this->admin->id);
        RaPlatformAccounts::save('openai', ['api_key' => 'test-openai'], $this->admin->id);
        AgentProSettings::save($s + ['anthropic_on' => 1, 'openai_on' => 1, 'openai_model' => 'sample-model', 'openai_in' => '8', 'openai_out' => '40'], $this->admin->id);
    }

    private function claude(string $text, ?array $tool = null): array
    {
        return ['content' => array_values(array_filter([['type' => 'text', 'text' => $text], $tool ? ['type' => 'tool_use', 'name' => $tool[0], 'input' => $tool[1]] : null])), 'usage' => ['input_tokens' => 1000, 'output_tokens' => 100]];
    }

    public function test_off_by_default_and_owner_only_with_a_plan(): void
    {
        $this->assertFalse((require base_path('config/ra_agent_pro.php'))['enabled']);
        $this->assertFalse((require base_path('config/ra_agent_pro.php'))['paid_ai']);
        config(['ra_agent_pro.enabled' => false]);
        $this->phone($this->owner)->getJson('/api/v1/agent-pro/me')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/agent-pro')->assertNotFound();
        config(['ra_agent_pro.enabled' => true]);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->getJson('/api/v1/agent-pro/me')->assertStatus(401);
        $this->phone($this->person($this->shop, 'm@example.test', 'manager'))->getJson('/api/v1/agent-pro/me')->assertStatus(403)->assertJsonPath('error', 'owner_only');
        $this->phone(User::where('email', 'two-owner@example.test')->first())->getJson('/api/v1/agent-pro/me')->assertStatus(403)->assertJsonPath('error', 'not_in_plan');
        $this->phone($this->owner)->getJson('/api/v1/agent-pro/me')->assertOk()->assertJsonPath('plan', 'Repair Agent Pro')->assertJsonPath('ai_companies', [])->assertJsonPath('allowance.voice_a_month', 1200)->assertJsonMissingPath('allowance.cost');
        $login = fn ($email, $pw = 'test-password-123456') => $this->flushHeaders()->postJson('/api/v1/agent-pro/auth/login', ['email' => $email, 'password' => $pw, 'device_name' => 'P', 'platform' => 'ios']);
        $login('m@example.test')->assertStatus(403)->assertJsonPath('error', 'owner_only');
        $login('m@example.test', 'wrong')->assertStatus(401);
        $login('one-owner@example.test')->assertOk()->assertJsonPath('mfa_required', true);
    }

    public function test_reads_only_this_shops_figures_without_any_ai_company(): void
    {
        foreach ([[$this->shop, 12500], [$this->shop, 2500], [$this->other, 990000]] as [$s, $p]) {
            $b = RaBranch::where('ra_shop_id', $s->id)->value('id');
            DB::table('ra_sales')->insert(['ra_shop_id' => $s->id, 'ra_branch_id' => $b, 'subtotal_pence' => $p, 'vat_pence' => 0, 'paid_pence' => $p, 'payment_method' => 'card', 'status' => 'completed', 'total_pence' => $p, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->say('How much have we taken today?')->assertOk()->assertJsonPath('reply.text', 'Today: 2 sales, £150.00 before refunds.');
        $this->assertStringContainsString('0 open', $this->say('any late repairs?')->json('reply.text'));
        // What it cannot work out is not answered with something else.
        $this->assertStringNotContainsString('£', $this->say('what was my profit last year')->json('reply.text'));
        $this->assertStringContainsString('/pos', $this->say('How do I add stock?')->json('reply.text'));
        $this->assertStringContainsString("can't answer", $this->say('Write a poem about the moon')->json('reply.text'));
    }

    public function test_a_switch_changes_only_after_a_tap_and_can_be_undone(): void
    {
        $on = fn () => (bool) RaShopFeatures::states($this->shop->id)['sound-alerts']['preferred'];
        $before = $on();
        $word = $before ? 'off' : 'on';
        $r = $this->say("Please switch $word sound alerts", ['via' => 'voice', 'seconds' => 4])->assertOk();
        $id = $r->json('reply.card.id');
        $this->assertNotNull($id, $r->content());
        $this->assertStringContainsString('Tap Yes', $this->say('yes', ['chat_id' => $r->json('chat_id')])->json('reply.text'));
        $this->assertSame($before, $on());
        // Another shop's owner cannot answer the card.
        DB::table('ra_agent_pro_shops')->insert(['ra_shop_id' => $this->other->id, 'tier' => 'pro']);
        $this->phone(User::where('email', 'two-owner@example.test')->first())->postJson("/api/v1/agent-pro/cards/$id", ['answer' => 'yes'])->assertNotFound();
        $this->phone($this->owner)->postJson("/api/v1/agent-pro/cards/$id", ['answer' => 'yes'])->assertOk()->assertJsonPath('card.status', 'done')->assertJsonPath('card.can_undo', true);
        $this->postJson("/api/v1/agent-pro/cards/$id", ['answer' => 'yes'])->assertOk();
        $this->assertSame(!$before, $on());
        $log = DB::table('ra_audit_logs')->where('action', 'feature.preference_changed')->get();
        $this->assertCount(1, $log);
        $this->assertStringContainsString('repair_agent_pro', $log[0]->details);
        $this->postJson("/api/v1/agent-pro/cards/$id", ['answer' => 'undo'])->assertOk()->assertJsonPath('card.status', 'undone');
        $this->assertSame($before, $on());
        // An old card does nothing.
        $id = $this->say("switch $word sound alerts")->json('reply.card.id');
        $this->travel(20)->minutes();
        $this->phone($this->owner)->postJson("/api/v1/agent-pro/cards/$id", ['answer' => 'yes'])->assertStatus(409);
        $this->assertSame($before, $on());
        // Payments, tax and the like are never offered.
        $this->assertNull($this->say('switch off vat controls')->json('reply.card'));
        $this->assertSame([], array_intersect(AgentProSettings::NEVER, AgentProSettings::switches()));
    }

    public function test_a_need_reaches_our_team_only_after_yes(): void
    {
        $r = $this->say('I need a website for my estate agency');
        $this->assertSame('brief', $r->json('reply.card.kind'));
        $this->assertSame(0, DB::table('ra_agent_pro_leads')->count());
        foreach ([1, 2] as $_) $this->postJson('/api/v1/agent-pro/cards/'.$r->json('reply.card.id'), ['answer' => 'yes'])->assertOk();
        $this->assertSame(1, DB::table('ra_agent_pro_leads')->count());
        $this->actingAs($this->admin)->get('/admin/agent-pro')->assertOk()->assertSee('estate agency')->assertSee('Paid AI is locked off');
    }

    public function test_allowances_repeats_private_history_and_delete(): void
    {
        $key = (string) Str::uuid();
        $a = $this->say('remember that I open at nine', ['key' => $key])->json();
        $b = $this->say('remember that I open at nine', ['key' => $key])->json();
        $this->assertSame($a['reply']['id'], $b['reply']['id']);
        $this->assertSame(1, (int) DB::table('ra_agent_pro_use')->sum('messages'));
        $this->assertStringNotContainsString('nine', json_encode([DB::table('ra_agent_pro_messages')->get(), DB::table('ra_agent_pro_chats')->get(), DB::table('ra_agent_pro_notes')->get()]));
        AgentProSettings::save(['pro_voice' => 1, 'voice_day_percent' => 100], $this->admin->id);
        $this->say('sales today', ['via' => 'voice', 'seconds' => 90])->assertOk()->assertJsonPath('allowance.voice_seconds_left', 0);
        $this->say('sales today', ['via' => 'voice', 'seconds' => 5])->assertStatus(429);
        $this->say('sales today')->assertOk();
        DB::table('ra_agent_pro_shops')->insert(['ra_shop_id' => $this->other->id, 'tier' => 'lite']);
        $this->phone(User::where('email', 'two-owner@example.test')->first())->getJson('/api/v1/agent-pro/chats/'.$a['chat_id'])->assertNotFound();
        $this->getJson('/api/v1/agent-pro/chats')->assertJsonCount(0, 'chats');
        $this->phone($this->owner)->deleteJson('/api/v1/agent-pro/chats')->assertOk();
        $this->assertSame(0, DB::table('ra_agent_pro_messages')->count() + DB::table('ra_agent_pro_notes')->count());
        $this->assertSame('call [number] or [email], £1,200 for 12 phones', AgentPro::hide('call 07700 900123 or a.b@example.test, £1,200 for 12 phones'));
    }

    public function test_paid_ai_needs_the_lock_open_and_falls_back_and_stops_at_the_cap(): void
    {
        $this->paid();
        config(['ra_agent_pro.paid_ai' => false]);
        $this->say('Plan my week')->assertOk(); // preventStrayRequests would fail this
        config(['ra_agent_pro.paid_ai' => true]);
        Http::fake(['api.anthropic.com/*' => Http::sequence()->push($this->claude('Start with the late jobs.'))->push([], 529)->push([], 529),
            'api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'Second company here.']]], 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 100]])]);
        $this->say('Plan my week, my number is 07700 900123')->assertOk()->assertJsonPath('reply.text', 'Start with the late jobs.');
        Http::assertSent(fn ($q) => !str_contains($q->body(), '900123') && str_contains($q->body(), '[number]') && !str_contains($q->body(), 'one-owner@example.test'));
        $this->assertSame(12000, (int) DB::table('ra_agent_pro_use')->sum('cost_micropence')); // 1000 x 8 + 100 x 40
        $this->say('Plan my week')->assertJsonPath('reply.text', 'Second company here.');
        AgentProSettings::save(['month_cap_pence' => 0], $this->admin->id);
        $this->assertStringContainsString('allowance', $this->say('Plan my week')->json('reply.text'));
        Http::assertSentCount(3);
    }

    public function test_the_ai_can_only_offer_what_the_owner_may_change_here(): void
    {
        $this->paid(['openai_on' => 0]);
        $on = (bool) RaShopFeatures::states($this->shop->id)['sound-alerts']['preferred'];
        Http::fake(['api.anthropic.com/*' => Http::sequence()->push($this->claude('I can do that.', ['offer_switch', ['feature' => 'sound-alerts', 'enabled' => !$on]]))
            ->push($this->claude('', ['offer_switch', ['feature' => 'retail-vat', 'enabled' => false]]))->push($this->claude('', ['offer_switch', ['feature' => 'nonsense', 'enabled' => true]]))]);
        $this->assertSame('waiting', $this->say('it is too noisy in here')->json('reply.card.status'));
        $this->assertSame($on, (bool) RaShopFeatures::states($this->shop->id)['sound-alerts']['preferred']);
        $this->assertNull($this->say('sort my taxes')->json('reply.card'));
        $this->assertNull($this->say('do something odd')->json('reply.card'));
    }

    public function test_super_admin_page_saves_and_shops_cannot_open_it(): void
    {
        $this->actingAs($this->owner)->get('/admin/agent-pro')->assertForbidden();
        $form = ['month_cap_pounds' => '12.50', 'voice_day_percent' => 20, 'first' => 'openai', 'switches' => ['gift-cards']];
        foreach (AgentProSettings::TIERS as $t => $_) $form += ["{$t}_messages" => 7, "{$t}_voice" => 8];
        $this->actingAs($this->admin)->post('/admin/agent-pro', $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1250, (int) AgentProSettings::all()['month_cap_pence']);
        $this->assertSame(['gift-cards'], AgentProSettings::switches());
        $this->assertSame(7, AgentProSettings::tier($this->shop->id)['messages']);
        $this->post('/admin/agent-pro', ['switches' => ['retail-vat']] + $form)->assertSessionHasErrors('switches.0');
        $this->post('/admin/agent-pro/shops', ['shop' => $this->shop->id, 'tier' => ''])->assertSessionHasNoErrors();
        $this->assertNull(AgentProSettings::tier($this->shop->id));
    }
}
