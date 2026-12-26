<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\AgentPro\{AgentProSettings, AiGuide};
use App\Services\{RaPlatformAccounts, RaResell};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** A shop's AI use and limits, and the "How it works" wording that only names AIs which are really connected. */
final class RaAiGuideTest extends TestCase
{
    use RefreshDatabase;

    private array $u = [];
    private int $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['ra_agent_pro.enabled' => true, 'ra_agent_pro.paid_ai' => false, 'ra_platform_accounts.enabled' => true]);
        foreach (['one', 'two'] as $n) {
            $s = RaShop::create(['name' => "Shop $n", 'slug' => "shop-$n", 'contact_email' => "$n@example.test", 'status' => 'approved']);
            RaBranch::create(['ra_shop_id' => $s->id, 'name' => 'Main', 'is_active' => true]);
            foreach (['owner', 'manager', 'cashier', 'technician'] as $r) $this->u["$n-$r"] = $this->person($r, "$n-$r@example.test", $s->id);
            if ($n === 'one') $this->shop = $s->id;
            DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $s->id, 'feature' => 'ai-usage'], ['enabled' => 1]);
        }
        $this->u['admin'] = $this->person('super_admin', 'admin@example.test', null);
    }

    private function person(string $role, string $email, ?int $shop): User
    {
        return User::query()->forceCreate(['name' => 'Sam', 'email' => $email, 'password' => bcrypt('test-password-123456'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active', 'mfa_secret' => 'JBSWY3DPEHPK3PXP', 'mfa_enabled_at' => now()]);
    }

    private function as(string $who): self
    {
        $this->app['auth']->forgetGuards();
        return $this->actingAs($this->u[$who]);
    }

    private function connect(string $p): void
    {
        RaPlatformAccounts::save($p, ['api_key' => 'sk-test-only-1234567890'], $this->u['admin']->id);
        AgentProSettings::save(["{$p}_on" => 1, "{$p}_model" => 'test-small', "{$p}_in" => '8', "{$p}_out" => '40', "{$p}_strong_model" => 'test-big', "{$p}_strong_in" => '80', "{$p}_strong_out" => '400'], $this->u['admin']->id);
    }

    public function test_only_owners_and_managers_with_the_switch_on_see_it(): void
    {
        foreach (['owner', 'manager'] as $r) $this->as("one-$r")->get(route('ra.ai-usage'))->assertOk()->assertSee('no AI package yet')->assertSee('Not available yet');
        foreach (['one-cashier', 'one-technician', 'admin'] as $r) $this->as($r)->get(route('ra.ai-usage'))->assertForbidden();
        DB::table('ra_feature_preferences')->where('ra_shop_id', $this->shop)->where('feature', 'ai-usage')->update(['enabled' => 0]);
        $this->as('one-owner')->get(route('ra.ai-usage'))->assertForbidden();
        $this->as('one-owner')->get(route('ra.admin.ai-guide'))->assertForbidden();
        $this->as('one-owner')->post(route('ra.admin.ai-guide.save'), ['intro' => 'x'])->assertForbidden();
    }

    public function test_it_shows_this_shops_use_and_what_is_left(): void
    {
        config(['ra_agent_pro.voice_testing' => false]);
        DB::table('ra_agent_pro_shops')->insert(['ra_shop_id' => $this->shop, 'tier' => 'standard']); // 50 a day, 30 minutes a month
        DB::table('ra_agent_pro_shops')->insert(['ra_shop_id' => $this->u['two-owner']->ra_shop_id, 'tier' => 'lite']);
        $use = fn (int $shop, int $m, int $v) => DB::table('ra_agent_pro_use')->insert(['ra_shop_id' => $shop, 'day' => now()->toDateString(), 'messages' => $m, 'voice_seconds' => $v, 'created_at' => now(), 'updated_at' => now()]);
        $use($this->shop, 12, 300);
        $use($this->u['two-owner']->ra_shop_id, 25, 0);
        $this->as('one-owner')->get(route('ra.ai-usage'))->assertOk()->assertSee('Repair Agent Standard')->assertSee('38 left')->assertSee('12 of 50 messages used today')
            ->assertSee('25 left')->assertSee('5 of 30 minutes used this month')->assertSee('up to 1 more minute today')->assertDontSee('20 of 20');
        $this->as('two-owner')->get(route('ra.ai-usage'))->assertOk()->assertSee('0 left')->assertSee('20 of 20 messages')->assertSee('starts again tomorrow')->assertSee('Answers from your own POS still work');
        DB::table('ra_agent_pro_use')->where('ra_shop_id', $this->shop)->update(['cost_micropence' => 5000 * 1_000_000]);
        $this->as('one-owner')->get(route('ra.ai-usage'))->assertOk()->assertSee('paused until next month');
    }

    public function test_videos_come_from_the_service_the_shop_uses(): void
    {
        config(['ra_platform_accounts.resell_enabled' => true]);
        $this->as('one-owner')->get(route('ra.services'))->assertOk()->assertSee('How it works')->assertSee(route('ra.ai-usage'));
        $this->assertSame('Not available yet.', collect(AiGuide::use($this->shop)['meters'])->firstWhere('name', 'Videos')['note']);
        $slot = array_keys(RaPlatformAccounts::SLOTS['higgsfield']['fields']);
        RaPlatformAccounts::save('higgsfield', array_fill_keys($slot, 'test-value-1234567890'), $this->u['admin']->id);
        RaResell::saveService('video', ['enabled' => true, 'price_pence' => 0, 'default_cap' => 10, 'terms_confirmed' => true], $this->u['admin']->id);
        RaResell::setShop($this->shop, 'video', true, $this->u['one-owner']->id);
        RaResell::consume($this->shop, 'video', 3);
        $this->as('one-owner')->get(route('ra.ai-usage'))->assertOk()->assertSee('3 of 10 videos used this month');
    }

    public function test_shops_only_read_about_ais_that_are_connected(): void
    {
        $page = fn () => $this->as('one-owner')->get(route('ra.ai-usage'))->assertOk();
        $page()->assertSee('No AI company is connected yet')->assertDontSee('Claude')->assertDontSee('Gemini')->assertDontSee('Grok')->assertDontSee('router');
        $this->connect('anthropic');
        $page()->assertDontSee('Everyday questions'); // saved, but paid AI is still locked off
        config(['ra_agent_pro.paid_ai' => true]);
        $page()->assertSee('Everyday questions: Claude.')->assertSee('router')->assertDontSee('another one is tried')->assertDontSee('Gemini')->assertDontSee('Grok')->assertDontSee('coding');
        $this->connect('openai');
        $page()->assertSee('another one is tried');
        AgentProSettings::save(['first' => 'openai'], $this->u['admin']->id);
        $page()->assertSee('Everyday questions: OpenAI.');
    }

    public function test_super_admin_changes_the_wording(): void
    {
        config(['ra_agent_pro.paid_ai' => true]);
        $this->connect('anthropic');
        $this->as('admin')->get(route('ra.admin.ai-guide'))->assertOk()->assertSee('Not connected, hidden')->assertSee('Videos: Grok.');
        $this->as('admin')->post(route('ra.admin.ai-guide.save'), ['price' => 'Costs less.'])->assertSessionHasErrors('price_checked');
        $this->as('admin')->post(route('ra.admin.ai-guide.save'), ['intro' => '<b>Hello</b> shops', 'why' => '', 'price' => 'Costs less.', 'price_checked' => '2026-12-01', 'everyday' => 'Quick ones go to {ai}.', 'strong' => '', 'video' => 'Films: Grok.'])->assertSessionHasNoErrors();
        $this->as('one-owner')->get(route('ra.ai-usage'))->assertOk()->assertSee('<b>Hello</b> shops')->assertDontSee('<b>Hello</b> shops', false)->assertSee('Quick ones go to Claude.')
            ->assertDontSee('Harder questions')->assertDontSee('Films')->assertDontSee('separate account')->assertSee('Costs less. (Prices checked 1 December 2026.)');
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'ai_guide.saved')->count());
        Http::assertNothingSent();
    }
}
