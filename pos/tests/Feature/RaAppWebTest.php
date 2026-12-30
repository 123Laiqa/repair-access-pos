<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\{RaAppWeb, RaMobileStaff};
use App\Services\AgentPro\EvaVoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** The POS's own pages, Eva and the AI view inside the phone app. Made-up shops only. */
class RaAppWebTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/staff';
    private User $a; private User $b; private int $phone = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->a = $this->person('a'); $this->b = $this->person('b');
        config(['ra_mobile_staff.enabled' => true, 'ra_mobile_staff.full_app' => true, 'ra_mobile_staff.app_pages_shops' => 'all', 'ra_mobile_staff.app_eva' => true, 'ra_mobile_staff.read_only_shops' => '0', 'ra_agent_chat.shops' => 'all', 'ra_support_chat.enabled' => true, 'ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => 'all', 'ra_eva_hands.shops' => 'all']);
    }

    private function person(string $n, string $role = 'owner', ?int $shop = null): User
    {
        $shop ??= (int) RaShop::create(['name' => "Sample $n", 'slug' => "app-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::forceCreate(['name' => "Sample $n", 'email' => "$n-$role@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active', 'mfa_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', 'mfa_enabled_at' => now()]);
    }

    private function phone(User $u, ?int $branch = null): self
    {
        $token = 'ramob_'.Str::random(48);
        $this->phone = DB::table('ra_mobile_sessions')->insertGetId(['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'token_hash' => hash('sha256', $token), 'credential_stamp' => RaMobileStaff::stamp($u->fresh()), 'active_branch_id' => $branch,
            'device_name' => 'Test phone', 'platform' => 'android', 'expires_at' => now()->addDay(), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    /** What the app does: swap the phone's sign-in for a pass, then open the page with it. */
    private function enter(User $u, string $to = '/pos', ?int $branch = null)
    {
        $pass = $this->phone($u, $branch)->postJson(self::API.'/web-pass', ['to' => $to])->assertOk()->json('pass');
        $this->flushHeaders(); $this->app['auth']->forgetGuards();
        return $this->get('/pos/app-open', [RaAppWeb::HEADER => $pass]);
    }

    public function test_off_until_switched_on_and_only_for_owners_and_managers(): void
    {
        $this->assertSame('0', (require config_path('ra_mobile_staff.php'))['app_pages_shops']);
        $this->assertSame(['pages' => true, 'eva' => true, 'ai' => false, 'look' => false], $this->phone($this->a)->getJson(self::API.'/setup')->assertOk()->json('app'));
        config(['ra_mobile_staff.app_pages_shops' => (string) $this->b->ra_shop_id]);
        $this->assertFalse($this->phone($this->a)->getJson(self::API.'/setup')->json('app.pages'));
        $this->phone($this->a)->postJson(self::API.'/web-pass', ['to' => '/pos'])->assertNotFound();
        $this->phone($this->a)->getJson(self::API.'/pages')->assertNotFound();
        $counter = $this->person('b2', 'cashier', (int) $this->b->ra_shop_id);
        $this->assertFalse($this->phone($counter)->getJson(self::API.'/setup')->json('app.eva'));
        $this->phone($counter)->postJson(self::API.'/web-pass', ['to' => '/pos'])->assertNotFound();
        $this->flushHeaders();
        $this->postJson(self::API.'/web-pass', ['to' => '/pos'])->assertUnauthorized();
    }

    public function test_a_pass_opens_one_page_once_and_its_session_ends_with_the_phone(): void
    {
        $b = (int) DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->a->ra_shop_id, 'name' => 'Market Hall', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $pass = $this->phone($this->a, $b)->postJson(self::API.'/web-pass', ['to' => '/pos/customers?q=x'])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('pass');
        $this->flushHeaders(); $this->app['auth']->forgetGuards();
        $this->get('/pos/app-open', [RaAppWeb::HEADER => str_repeat('a', 64)])->assertUnauthorized();
        $this->get('/pos/app-open?pass='.$pass)->assertUnauthorized(); // never in an address
        $this->get('/pos/app-open', [RaAppWeb::HEADER => $pass])->assertRedirect('/pos/customers?q=x')->assertSessionHas(['ra_active_branch_id' => $b, 'ra_mfa_passed' => $this->a->id]);
        $this->flushHeaders();
        $this->get('/pos/customers')->assertOk()->assertSee('.sidebar,.topbar{display:none!important}', false);
        // The same phone opens another page: the session carries on, so a call with Eva is not cut off.
        $token = session()->token();
        $this->app['auth']->forgetGuards();
        $next = RaAppWeb::pass($this->a, DB::table('ra_mobile_sessions')->find($this->phone), '/pos/repairs');
        $this->get('/pos/app-open', [RaAppWeb::HEADER => $next])->assertRedirect('/pos/repairs');
        $this->assertSame($token, session()->token());
        $this->flushHeaders(); $this->app['auth']->forgetGuards();
        // Used once.
        $this->get('/pos/app-open', [RaAppWeb::HEADER => $next])->assertUnauthorized();
        $this->flushHeaders();
        // Another shop's records stay out of reach, as on the web.
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->b->ra_shop_id, 'name' => 'Sample', 'created_at' => now(), 'updated_at' => now()]);
        $theirs = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->b->ra_shop_id, 'ra_customer_id' => $c, 'ra_branch_id' => (int) DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->b->ra_shop_id, 'name' => 'B', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]), 'device_model' => 'Sample', 'device_brand' => 'Sample', 'fault' => 'x', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/pos/repairs/'.$theirs)->assertStatus(404);
        // Signing the phone out ends the page too.
        DB::table('ra_mobile_sessions')->where('id', $this->phone)->update(['revoked_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->get('/pos/customers')->assertUnauthorized()->assertSee('This page has closed.');
        $this->app['auth']->forgetGuards();
        $this->get('/pos/customers')->assertRedirect(route('login'));
    }

    public function test_a_pass_runs_out_and_only_opens_our_own_pages(): void
    {
        foreach (['https://example.test/pos', '//example.test/pos', '/admin', '/pos/../admin//x', '/posx', '/pos/a b', '/pos\\x', '/pos/app-open', '/pos?next=//example.test'] as $bad) $this->assertNull(RaAppWeb::path($bad), $bad);
        foreach (['/pos', '/pos/agent', '/pos/prices?tab=buy#x', '/account/phones', '/help'] as $good) $this->assertSame($good, RaAppWeb::path($good));
        $this->phone($this->a)->postJson(self::API.'/web-pass', ['to' => 'https://example.test'])->assertStatus(422);
        $pass = $this->phone($this->a)->postJson(self::API.'/web-pass', ['to' => '/pos'])->json('pass');
        $this->travel(2)->minutes();
        $this->flushHeaders(); $this->app['auth']->forgetGuards();
        $this->get('/pos/app-open', [RaAppWeb::HEADER => $pass])->assertUnauthorized();
        // A password change ends it.
        $pass = $this->phone($this->a)->postJson(self::API.'/web-pass', ['to' => '/pos'])->json('pass');
        $this->a->forceFill(['password' => bcrypt('other')])->save();
        $this->flushHeaders(); $this->app['auth']->forgetGuards();
        $this->get('/pos/app-open', [RaAppWeb::HEADER => $pass])->assertUnauthorized();
    }

    public function test_look_only_opens_every_page_and_saves_nothing(): void
    {
        config(['ra_mobile_staff.read_only_shops' => (string) $this->a->ra_shop_id, 'ra_eva_reminders.shops' => 'all', 'ra_eva_shop_notes.shops' => 'all']);
        $this->enter($this->a, '/pos/agent')->assertRedirect('/pos/agent');
        $this->flushHeaders();
        $this->get('/pos/agent')->assertOk();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        // The last one is for the parts website's visitors: it has no session, so nobody is signed in there.
        $may = ['ra.eva.start', 'ra.eva.labels', 'ra.eva.words', 'ra.eva.end', 'ra.agent.send', 'ra.agent.task', 'ra.agent.view', 'ra.mfa.verify', 'ra.lock.on', 'ra.lock.open', 'ra.logout', 'ra.spt.part-view'];
        $before = DB::table('ra_audit_logs')->count(); $tried = 0;
        foreach (app('router')->getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true) || !preg_match('#^(pos|account)(/|$)#', $route->uri()) || in_array($route->getName(), $may, true)) continue;
            $r = $this->json($route->methods()[0], '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri()));
            if ($r->status() === 404 || $r->status() === 405) continue; // the sample "1" does not fit this address
            $this->assertSame([403, 'look_only'], [$r->status(), $r->json('error')], $route->uri());
            $tried++;
        }
        $this->assertGreaterThan(500, $tried);
        $this->assertSame($before, DB::table('ra_audit_logs')->count());
        $this->post('/pos/customers', ['name' => 'Sample'])->assertForbidden()->assertSee('Look only: nothing was changed.');
        $this->get('/pos/app-management/spt/sync')->assertForbidden();
        // Eva is told, and has no tool that keeps anything.
        $this->postJson('/pos/eva/labels', ['texts' => ['Customers']])->assertOk();
        $said = json_encode(EvaVoice::setup($this->a, 'm', 'live'));
        $this->assertStringContainsString('This phone is look only', $said);
        $this->assertStringNotContainsString('"remember"', $said);
        // The same person on a computer is not affected.
        $this->flushSession();
        $this->actingAs($this->a)->withSession(['ra_mfa_passed' => $this->a->id]);
        $this->assertNotSame(403, $this->post('/pos/customers', ['name' => 'Sample'])->status());
        $this->assertStringNotContainsString('This phone is look only', json_encode(EvaVoice::setup($this->a, 'm', 'live')));
    }

    public function test_an_ordinary_shop_can_save_and_gets_its_own_list_of_pages(): void
    {
        $pages = collect($this->phone($this->a)->getJson(self::API.'/pages')->assertOk()->json('pages'));
        $this->assertGreaterThan(60, $pages->count());
        $this->assertSame('/pos/customers', $pages->firstWhere('id', 'ra.customers')['path']);
        $this->assertSame($pages->count(), $pages->pluck('path')->unique()->count());
        $manager = collect($this->phone($this->person('a2', 'manager', (int) $this->a->ra_shop_id))->getJson(self::API.'/pages')->assertOk()->json('pages'));
        $this->assertLessThan($pages->count(), $manager->count());
        $this->enter($this->a, '/pos/customers');
        $this->flushHeaders();
        $r = $this->post('/pos/agent/view', ['view' => 'ai'])->assertRedirect('/pos/agent');
        $this->app['auth']->forgetGuards();
        $this->assertTrue($this->phone($this->a)->getJson(self::API.'/setup')->json('app.ai'));
    }

    public function test_the_app_has_no_pages_where_a_shop_pays_us_and_the_website_keeps_them(): void
    {
        config(['ra_marketing.enabled' => true, 'ra_marketing.plans' => true, 'ra_storefront_themes.enabled' => true]);
        $sells = ['/pos/settings/plan', '/pos/billing', '/pos/billing/how-you-pay', '/pos/subscriptions', '/pos/marketing/plans', '/pos/services', '/pos/online-platforms', '/pos/website/themes', '/pos/website/themes/own-sky/1.0.0/use'];
        $names = fn () => array_keys(EvaVoice::pages($this->a->fresh()));
        $this->actingAs($this->a)->withSession(['ra_mfa_passed' => $this->a->id]);
        foreach (['/pos/billing', '/pos/marketing/plans', '/pos/website/themes'] as $p) $this->get($p)->assertOk();
        $this->assertContains('Marketing plans', $names()); $this->assertContains('Website themes', $names());
        $this->get('/pos')->assertDontSee('a[href*="/pos/billing"]', false);

        $listed = array_column($this->phone($this->a)->getJson(self::API.'/pages')->assertOk()->json('pages'), 'path');
        $this->assertContains('/pos/repairs', $listed); foreach ($sells as $p) $this->assertNotContains($p, $listed);
        $this->flushHeaders(); session()->flush();
        foreach (['/pos/billing', '/pos/billing?paid=1', '/pos/website/themes'] as $p) { $this->enter($this->a, $p)->assertRedirect($p); $this->get($p)->assertForbidden()->assertSee("This page is not in the app.", false)->assertDontSee('£'); }
        foreach ($sells as $p) $this->get($p)->assertForbidden();
        $this->post('/pos/marketing/plans', ['plan_id' => 1])->assertForbidden(); $this->postJson('/pos/wallet/subscriptions')->assertForbidden()->assertJsonPath('error', 'not_in_app');
        $this->get('/pos')->assertOk()->assertSee('a[href*="/pos/billing"]', false); $this->get('/pos/store-credit')->assertDontSee("is not in the app", false);
        request()->setLaravelSession(session()->driver());
        $this->assertNotContains('Marketing plans', $names()); $this->assertNotContains('Website themes', $names());
        $eva = json_encode(EvaVoice::setup($this->a->fresh(), 'm', 'live'), JSON_UNESCAPED_UNICODE); $this->assertStringContainsString('In the phone app', $eva); $this->assertStringNotContainsString('£20 a month', $eva);
    }

    /** Everything that could show her on, so the scans below look at the fullest version of each page. */
    private function everyEvaSwitch(): void
    {
        config(['ra_mobile_staff.app_eva' => false, 'ra_marketing.enabled' => true, 'ra_marketing.plans' => true, 'ra_marketing.screens' => 'all', 'ra_social_screens.shops' => 'all', 'ra_facebook_sell.shops' => 'all', 'ra_my_email.shops' => 'all', 'ra_logins.shops' => 'all',
            'ra_eva_reminders.shops' => 'all', 'ra_eva_shop_notes.shops' => 'all', 'ra_live_chat.enabled' => true, 'ra_shop_jobs.shops' => 'all', 'ra_grow.academy' => 'all', 'ra_price_page.shops' => 'all', 'ra_storefront_themes.enabled' => true, 'ra_videos.shops' => 'all', 'ra_ai_feature_chat.shops' => RaShop::pluck('id')->implode(','), 'ra_grow.tips' => 'all', 'ra_grow.videos' => 'all']);
        foreach (RaShop::pluck('id') as $id) if (!DB::table('ra_branches')->where('ra_shop_id', $id)->exists()) DB::table('ra_branches')->insert(['ra_shop_id' => $id, 'name' => 'Main', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach (User::all() as $u) DB::table('ra_login_vaults')->insert(['user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'recovery_check' => str_repeat('a', 64), 'recovery_wrap' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** What a person sees or hears read out on a page: words, labels, hints and titles, not addresses or styles. */
    private function words(string $html): string
    {
        $html = preg_replace(['~<style\b.*?</style>~is', '~<!--.*?-->~s'], ' ', $html);
        preg_match_all('~\b(?:aria-label|title|placeholder|alt|value)="([^"]*)"~i', $html, $m);
        return html_entity_decode(strip_tags(preg_replace('~<script\b.*?</script>~is', ' ', $html)).' '.implode(' ', $m[1]), ENT_QUOTES);
    }

    /** Opens every page in the app's list and returns the ones that name her. */
    private function naming(User $u): array
    {
        $r = $this->phone($u)->getJson(self::API.'/pages')->assertOk();
        $this->assertDoesNotMatchRegularExpression('/\beva\b/i', $r->content());
        $list = array_column($r->json('pages'), 'path'); $this->assertGreaterThan(40, count($list));
        $this->enter($u); $this->flushHeaders();
        $bad = []; $read = 0;
        foreach (['/pos', ...$list] as $p) {
            $page = $this->get($p);
            $this->assertNotSame('This page is not in the app.', $page->exception?->getMessage()); $this->assertNotSame(500, $page->status(), $p);
            if ($page->isOk() && preg_match('/.{0,40}(?:\bEva\b|POS AI chat|[Mm]ake a video|[Vv]ideo maker|Growth Centre|AI banner|AI [Pp]lan|AI \+ Human).{0,40}/', $this->words((string) $page->content()), $m)) $bad[] = "$p: $m[0]";
            $read += (int) $page->isOk();
        }
        $this->assertGreaterThan(count($list) * 0.8, $read); // the rest are switched off in a sample shop
        return $bad;
    }

    public function test_without_eva_an_ordinary_shops_app_has_none_of_her_and_the_web_keeps_her(): void
    {
        $this->assertFalse((require config_path('ra_mobile_staff.php'))['app_eva']); // off until the owner says so
        $this->everyEvaSwitch();
        $this->assertSame(['pages' => true, 'eva' => false, 'ai' => false, 'look' => false], $this->phone($this->a)->getJson(self::API.'/setup')->assertOk()->json('app'));
        DB::table('ra_agent_people')->insert(['user_id' => $this->a->id, 'ra_shop_id' => $this->a->ra_shop_id, 'view' => 'ai', 'updated_at' => now()]);
        $this->assertFalse($this->phone($this->a)->getJson(self::API.'/setup')->json('app.ai')); // chosen on the web, still not here
        $this->assertSame([], $this->naming($this->a));
        foreach (app('router')->getRoutes() as $route) {
            if (!Str::is(['ra.eva', 'ra.eva.*', 'ra.agent', 'ra.agent.*', 'ra.ai-usage', 'ra.my_email*', 'ra.social.*', 'ra.computer', 'ra.computer.*', 'ra.live_chat.eva'], (string) $route->getName())) continue;
            $r = $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class)->json($route->methods()[0], '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri()));
            if ($r->status() !== 404 || $route->getName() === 'ra.agent') $this->assertSame([403, 'not_in_app'], [$r->status(), $r->json('error')], $route->uri());
        }
        $this->get('/pos')->assertOk()->assertSee('a[href*="/pos/agent"]', false)->assertDontSee('ra-eva-alerts.js', false)->assertDontSee('id="ra-agent"', false);
        // The same person on the web, at the same time, still has all of her.
        $this->flushSession(); $this->app['auth']->forgetGuards();
        $this->actingAs($this->a->fresh())->withSession(['ra_mfa_passed' => $this->a->id, 'ra_agent_started' => $this->a->id]);
        foreach (['/pos/agent', '/pos/eva/alerts', '/pos/eva/remembers'] as $p) $this->assertSame(200, $this->get($p)->status(), $p);
        $this->get('/pos/customers')->assertSee('ra-eva-alerts.js', false)->assertSee('What Eva remembers')->assertDontSee('a[href*="/pos/agent"]', false);
        $this->get('/pos/live-chat/settings')->assertSee('Can Eva reply?'); $this->get('/pos/logins')->assertSee('Eva can open this page');
        $this->assertArrayHasKey('What Eva remembers', EvaVoice::pages($this->a->fresh()));
    }

    public function test_without_eva_the_sample_shop_and_a_look_only_shop_have_none_of_her(): void
    {
        $sample = $this->person('sample', 'manager'); $this->everyEvaSwitch(); // Google's reviewer is a manager
        $this->assertFalse($this->phone($sample)->getJson(self::API.'/setup')->json('app.eva')); $this->assertSame([], $this->naming($sample));
        $this->flushSession(); $this->app['auth']->forgetGuards();
        config(['ra_mobile_staff.read_only_shops' => (string) $this->b->ra_shop_id, 'ra_spt_dashboard.enabled' => true, 'ra_spt_dashboard.sample_shop_ids' => [(int) $this->b->ra_shop_id]]);
        $app = $this->phone($this->b)->getJson(self::API.'/setup')->json('app'); $this->assertSame([false, true], [$app['eva'], $app['look']]);
        $this->assertSame([], $this->naming($this->b));
        // What a look-only phone was allowed to send her is refused too.
        foreach (['/pos/eva/start', '/pos/eva/end', '/pos/agent/messages', '/pos/agent/view'] as $p) $this->postJson($p)->assertForbidden()->assertJsonPath('error', 'not_in_app');
    }

    public function test_eva_is_in_an_android_version_built_with_her_and_never_in_the_public_one_without_her(): void
    {
        $this->assertSame('0', (require config_path('ra_mobile_staff.php'))['android_eva_shops']); // off until switched on
        $this->everyEvaSwitch();
        $tokens = [];
        $look = function (User $u, ?string $says, string $platform = 'android') use (&$tokens): array {
            if (!isset($tokens["$u->id-$platform"])) {
                $tokens["$u->id-$platform"] = $t = 'ramob_'.Str::random(48);
                DB::table('ra_mobile_sessions')->insert(['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'token_hash' => hash('sha256', $t), 'credential_stamp' => \App\Services\RaMobileStaff::stamp($u->fresh()),
                    'device_name' => 'Test phone', 'platform' => $platform, 'expires_at' => now()->addDay(), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            }
            // The very same sign-in every time, as when the app is updated on the phone.
            $as = ['Authorization' => 'Bearer '.$tokens["$u->id-$platform"], 'X-RA-App' => (string) $says]; $say = [];
            foreach (['/setup', '/pages'] as $p) { $this->app['auth']->forgetGuards(); $say[$p] = $this->getJson(self::API.$p, $as)->assertOk()->json(); }
            $this->app['auth']->forgetGuards();
            $this->assertSame([], array_diff(array_column($this->getJson(self::API.'/sessions', $as)->assertOk()->json('sessions'), 'platform'), ['ios', 'android']));
            $this->app['auth']->forgetGuards();
            $pass = $this->postJson(self::API.'/web-pass', ['to' => '/pos'], $as)->assertOk()->json('pass');
            $this->app['auth']->forgetGuards(); $this->flushHeaders();
            $this->get('/pos/app-open', [RaAppWeb::HEADER => $pass])->assertRedirect();
            foreach (['/pos/agent', '/pos/eva', '/pos/settings/plan', '/pos/videos'] as $p) $say[$p] = $this->get($p)->getStatusCode();
            $say['css'] = RaAppWeb::css();
            return $say;
        };
        $public = $look($this->a, null);
        $this->assertFalse($public['/setup']['app']['eva']); $this->assertSame(403, $public['/pos/agent']);
        $this->assertSame($public, $look($this->a, 'eva')); // switch off: the new version is like the public one

        config(['ra_mobile_staff.android_eva_shops' => (string) $this->a->ra_shop_id]);
        $this->assertSame($public, $look($this->a, null)); // the public version: the same answers, word for word
        $on = $look($this->a, 'eva');
        $this->assertTrue($on['/setup']['app']['eva']); $this->assertSame(200, $on['/pos/agent']);
        $more = array_diff(array_column($on['/pages']['pages'], 'path'), array_column($public['/pages']['pages'], 'path'));
        $this->assertNotEmpty($more);
        foreach ($more as $p) $this->assertMatchesRegularExpression('~^/pos/(eva|agent|ai-usage|my-emails|this-computer|marketing/)~', $p);
        $this->assertSame([403, 403], [$on['/pos/settings/plan'], $on['/pos/videos']]); // these stay on the web
        $this->assertSame($public, $look($this->a, null)); // an older version on the same sign-in loses her at once
        $this->assertSame($public, $look($this->a, 'other'));
        $this->assertFalse($look($this->b, 'eva')['/setup']['app']['eva']); // a shop that is not named
        $this->assertFalse($look($this->a, 'eva', 'ios')['/setup']['app']['eva']); // Android only
        $this->assertSame(0, DB::table('ra_mobile_sessions')->where('platform', 'like', 'ios%')->where('platform', '!=', 'ios')->count());

        config(['ra_mobile_staff.android_eva_shops' => 'all', 'ra_mobile_staff.read_only_shops' => (string) $this->b->ra_shop_id]);
        $app = $look($this->b, 'eva')['/setup']['app'];
        $this->assertSame([true, true], [$app['eva'], $app['look']]); // a look-only shop has her, look only
        $this->postJson('/pos/customers', ['name' => 'Someone'])->assertForbidden()->assertJsonPath('error', 'look_only');
        $this->phone($this->person($this->a->ra_shop_id ? 'counter-eva' : 'x', 'cashier'))->getJson(self::API.'/setup', ['X-RA-App' => 'eva'])->assertJsonPath('app.eva', false);
    }

    public function test_the_privacy_page_says_what_the_app_does(): void
    {
        config(['ra_mobile_staff.privacy_section' => true, 'ra_mobile_staff.app_eva' => false, 'ra_mobile_staff.android_eva_shops' => '0']);
        $this->get('/privacy')->assertOk()->assertSee('the app does not use it')->assertSee('and not in the phone app')->assertDontSee('in our Android app');
        config(['ra_mobile_staff.android_eva_shops' => 'all']);
        $this->get('/privacy')->assertOk()->assertDontSee('the app does not use it')->assertDontSee('and not in the phone app')->assertDontSee('on the POS website, so')->assertDontSee('@if')
            ->assertSee('Versions before 1.2.0 do not have Eva')->assertSee('is on the POS website and in our Android app. They use your microphone only while you talk to her, in a call you start')->assertSee('Google, when you talk to Eva, so that');
    }

    /** Signs in the way the app does, and gives its token. */
    private function signIn(User $u, array $phone): string
    {
        $this->flushHeaders(); $this->app['auth']->forgetGuards();
        $c = $this->postJson(self::API.'/auth/login', ['email' => $u->email, 'password' => 'x', 'device_name' => 'Test phone'] + $phone)->assertOk()->json('challenge_token');
        $code = strtoupper(Str::random(5).'-'.Str::random(5));
        $u->forceFill(['mfa_recovery_codes' => [hash('sha256', $code)]])->save();
        return $this->postJson(self::API.'/auth/mfa', ['challenge_token' => $c, 'code' => $code])->assertOk()->json('token');
    }

    public function test_only_the_iphone_test_app_gets_eva_and_only_when_her_switch_names_the_shop(): void
    {
        $this->assertSame('0', (require config_path('ra_mobile_staff.php'))['iphone_test_eva_shops']); // off until the owner says so
        $this->everyEvaSwitch();
        $look = function (User $u, array $phone): array {
            $as = ['Authorization' => 'Bearer '.$this->signIn($u, $phone)]; $say = [];
            foreach (['/setup', '/pages', '/context'] as $p) { $this->app['auth']->forgetGuards(); $say[$p] = $this->getJson(self::API.$p, $as)->assertOk()->json(); }
            unset($say['/context']['session_id'], $say['/context']['current_session_id'], $say['/context']['session']);
            $this->app['auth']->forgetGuards();
            $kinds = array_unique(array_column($this->getJson(self::API.'/sessions', $as)->assertOk()->json('sessions'), 'platform'));
            $this->assertSame([], array_diff($kinds, ['ios', 'android'])); // the app only knows these two
            $this->app['auth']->forgetGuards();
            $pass = $this->postJson(self::API.'/web-pass', ['to' => '/pos'], $as)->assertOk()->json('pass');
            $this->app['auth']->forgetGuards();
            $this->get('/pos/app-open', [RaAppWeb::HEADER => $pass])->assertRedirect();
            foreach (['/pos/agent', '/pos/eva', '/pos/settings/plan', '/pos/videos'] as $p) $say[$p] = $this->get($p)->getStatusCode();
            $say['css'] = RaAppWeb::css();
            return $say;
        };
        $android = ['platform' => 'android']; $iphone = ['platform' => 'ios']; $test = ['platform' => 'ios', 'build' => 'iphone-test'];
        $before = $look($this->a, $android);
        $this->assertFalse($before['/setup']['app']['eva']);
        $this->assertSame(403, $before['/pos/agent']);
        $this->assertSame($before, $look($this->a, $test)); // switch off: the test app is like any other

        config(['ra_mobile_staff.iphone_test_eva_shops' => (string) $this->a->ra_shop_id]);
        $this->assertSame($before, $look($this->a, $android)); // Android: the same answers, word for word
        $this->assertSame($before, $look($this->a, $android + ['build' => 'iphone-test'])); // and it cannot ask to be the test app
        $this->assertSame($before, $look($this->a, $iphone));
        $on = $look($this->a, $test);
        $this->assertTrue($on['/setup']['app']['eva']);
        $this->assertSame(200, $on['/pos/agent']);
        $more = array_diff(array_column($on['/pages']['pages'], 'path'), array_column($before['/pages']['pages'], 'path'));
        $this->assertNotEmpty($more); // her pages join the app's list, and nothing else does
        foreach ($more as $p) $this->assertMatchesRegularExpression('~^/pos/(eva|agent|ai-usage|my-emails|this-computer|marketing/)~', $p);
        $this->assertSame(403, $on['/pos/settings/plan']); // where a shop pays us stays out, with the web-only pages
        $this->assertSame(403, $on['/pos/videos']);
        $this->assertFalse($look($this->b, $test)['/setup']['app']['eva']); // a shop that is not named
        $this->assertSame($before, $look($this->a, $android)); // still, after the test app was used
    }

    public function test_the_ai_chat_video_maker_and_growth_centre_are_on_the_web_and_not_in_the_app(): void
    {
        $this->everyEvaSwitch(); $id = (int) $this->a->ra_shop_id;
        config(['ra_mobile_staff.app_eva' => true, 'ra_marketing.screens' => '0', 'ra_marketing.studio_chat' => true, 'ra_marketing.design.enabled' => true]); // these stay out whatever is decided about her
        $list = $this->phone($this->a)->getJson(self::API.'/pages')->assertOk();
        $this->assertDoesNotMatchRegularExpression('/video maker|make a video|growth centre|AI plan|AI banner|marketing designs|studio chat/i', $list->content());
        foreach (['/pos/videos', '/pos/growth', '/pos/ai-feature-chat', '/pos/marketing/studio', '/pos/marketing/designs'] as $p) $this->assertNotContains($p, array_column($list->json('pages'), 'path'));
        $this->enter($this->a); $this->flushHeaders(); $tried = 0;
        foreach (app('router')->getRoutes() as $route) {
            if (!Str::is(['ra.ai-feature-chat.*', 'ra.videos', 'ra.videos.*', 'ra.film', 'ra.film.*', 'ra.growth', 'ra.growth.*', 'ra.marketing.chat', 'ra.marketing.chat.*', 'ra.marketing.designs', 'ra.marketing.design.*'], (string) $route->getName())) continue;
            $r = $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class)->json($route->methods()[0], '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri()));
            if ($r->status() !== 404) { $tried++; $this->assertSame([403, 'not_in_app'], [$r->status(), $r->json('error')], $route->uri()); }
        }
        $this->assertGreaterThan(8, $tried);
        $this->get('/pos/manage-features')->assertOk()->assertDontSee('POS AI chat')->assertDontSee('Business Growth Centre');
        $this->get('/pos/marketing')->assertOk()->assertDontSee('AI banners')->assertDontSee('Make a video')->assertSee('posts to your social pages');
        // The website is as it was.
        $this->flushSession(); $this->app['auth']->forgetGuards(); $this->actingAs($this->a->fresh())->withSession(['ra_mfa_passed' => $this->a->id]);
        $this->get('/pos/manage-features')->assertOk()->assertSee('POS AI chat')->assertSee('Business Growth Centre');
        $this->get('/pos/marketing')->assertOk()->assertSee('Your Google Ads results, AI banners and videos, and posts to your social pages')->assertSee('Make a video');
        foreach (['/pos/videos', '/pos/ai-feature-chat', '/pos/marketing/studio', '/pos/marketing/designs'] as $p) $this->get($p)->assertOk();
    }

    public function test_without_eva_a_website_chat_and_its_settings_still_work_in_the_app(): void
    {
        $this->everyEvaSwitch(); $shop = (int) $this->a->ra_shop_id;
        DB::table('ra_live_chat_settings')->insert(['ra_shop_id' => $shop, 'enabled' => 1, 'eva_mode' => 'ask', 'eva_topics' => json_encode(['hours']), 'created_at' => now(), 'updated_at' => now()]);
        $b = (int) DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Main', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $t = (int) DB::table('ra_live_chat_threads')->insertGetId(['public_id' => Str::lower(Str::random(32)), 'visitor_key_hash' => str_repeat('a', 64), 'ra_shop_id' => $shop, 'ra_branch_id' => $b, 'channel' => 'retail', 'visitor_name' => 'Sample Visitor', 'mode' => 'human', 'status' => 'open', 'waiting' => 1, 'eva_draft' => 'We open at 9.', 'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['system', 'Eva is our automated assistant. You can ask for a person at any time.', null], ['ai', "Hi, I'm Eva, the shop's automated assistant.", 'Eva']] as $i => [$who, $say, $label]) DB::table('ra_live_chat_messages')->insert(['thread_id' => $t, 'ra_shop_id' => $shop, 'sender' => $who, 'sender_label' => $label, 'body' => $say, 'client_token' => "tok-$i", 'created_at' => now()]);
        $this->enter($this->a, '/pos/live-chat'); $this->flushHeaders();
        $this->get('/pos/live-chat')->assertOk()->assertSee('Waiting for a person')->assertDontSee('Eva has a reply');
        $page = $this->get("/pos/live-chat/$t")->assertOk()->assertSee('Automated assistant')->assertSee('This is our automated assistant.'); $this->assertStringNotContainsString('Eva', $this->words((string) $page->content()));
        $this->getJson("/pos/live-chat/$t/poll")->assertOk()->assertJsonPath('draft', null);
        $this->postJson("/pos/live-chat/$t/eva")->assertForbidden();
        // Saving the chat settings here keeps the choice made about her on the web.
        $this->post('/pos/live-chat/settings', ['enabled' => 1, 'welcome_message' => 'Hello'])->assertSessionHasNoErrors();
        $this->assertSame(['ask', '["hours"]'], array_values((array) DB::table('ra_live_chat_settings')->where('ra_shop_id', $shop)->first(['eva_mode', 'eva_topics'])));
        $this->flushSession(); $this->app['auth']->forgetGuards(); $this->actingAs($this->a->fresh())->withSession(['ra_mfa_passed' => $this->a->id]);
        $this->get("/pos/live-chat/$t")->assertSee('Eva suggests')->assertSee('We open at 9.')->assertSee('Eva is our automated assistant.');
    }
}
