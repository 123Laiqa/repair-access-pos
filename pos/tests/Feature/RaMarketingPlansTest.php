<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaMarketingPlans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner's list, 18 Dec 2026: channel cards, marketing plans, Studio chat, Back buttons and the sidebar highlight. */
class RaMarketingPlansTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private User $owner;
    private User $manager;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Promo Phones', 'slug' => 'promo-phones', 'contact_email' => 'p@example.test', 'status' => 'approved'] + $now);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Market Street', 'is_active' => 1] + $now);
        $mk = fn ($role, $email, $shop) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $mk('owner', 'owner@promo.test', $this->shop);
        $this->manager = $mk('manager', 'manager@promo.test', $this->shop);
        $this->admin = $mk('super_admin', 'admin@ra.test', null);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch, 'user_id' => $this->manager->id] + $now);
        config(['ra_marketing.enabled' => true]);
    }

    public function test_new_pages_stay_off_until_switched_on(): void
    {
        $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/marketing/studio')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/marketing/plans')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/marketing')->assertOk()->assertDontSee('Your channels')->assertDontSee('Studio chat');
    }

    public function test_channel_cards_show_each_service_with_a_connect_button(): void
    {
        config(['ra_marketing.channel_cards' => true, 'ra_marketing.social.enabled' => true]);
        $r = $this->actingAs($this->owner)->get('/pos/marketing')->assertOk()->assertSee('Your channels')
            ->assertSee('Facebook page')->assertSee('Instagram')->assertSee('TikTok')->assertSee('Google Business Profile')->assertSee('← Back');
        $this->assertStringContainsString(route('ra.marketing.connect', 'facebook'), $r->getContent());
        $this->actingAs($this->manager)->get('/pos/marketing')->assertOk()->assertSee('The shop owner can connect it.');
    }

    public function test_plans_without_a_price_cannot_be_chosen_and_choosing_charges_nothing(): void
    {
        config(['ra_marketing.plans' => true]);
        // Owner-approved prices: five services, each AI / Human / AI + Human, plus SEO Basic, SEO Plus and the four Repair Agent plans.
        $this->assertSame(21, DB::table('ra_marketing_plans')->whereNotNull('price_pence')->count());
        $this->assertSame([7900, 17900, 13900], DB::table('ra_marketing_plans')->where('service', 'Google Ads management')->orderBy('sort')->pluck('price_pence')->map(fn ($p) => (int) $p)->all());
        $this->assertSame([2900, 8900, 5900], DB::table('ra_marketing_plans')->where('service', 'Banners and graphics')->orderBy('sort')->pluck('price_pence')->map(fn ($p) => (int) $p)->all());
        $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertOk()->assertSee('Local SEO')->assertSee('AI + Human')->assertSee('£199')
            ->assertSee('Ad spend is separate and paid by the shop')->assertSee('Request a quote');

        // A plan with no price can't be chosen.
        $starter = DB::table('ra_marketing_plans')->where('key', 'local-seo-ai')->first();
        DB::table('ra_marketing_plans')->where('id', $starter->id)->update(['price_pence' => null]);
        $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertOk()->assertSee('Price to be confirmed')->assertSee('← Back to Marketing Studio');
        $this->actingAs($this->owner)->from('/pos/marketing/plans')->post('/pos/marketing/plans', ['plan_id' => $starter->id])->assertSessionHasErrors('plan_id');

        // Super Admin sets a price; the owner chooses; Super Admin marks it subscribed.
        $this->actingAs($this->owner)->post('/admin/marketing/plans', ['id' => $starter->id, 'name' => 'Starter', 'price' => '29.99'])->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/marketing/plans', ['id' => $starter->id, 'name' => 'Local SEO (AI)', 'service' => 'Local SEO', 'delivery' => 'AI', 'price' => '29.99', 'active' => 1])->assertRedirect();
        $this->assertSame(2999, (int) DB::table('ra_marketing_plans')->where('id', $starter->id)->value('price_pence'));
        $this->actingAs($this->manager)->post('/pos/marketing/plans', ['plan_id' => $starter->id])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/marketing/plans', ['plan_id' => $starter->id])->assertRedirect()->assertSessionHas('message', fn ($m) => str_contains($m, 'nothing is charged'));
        $req = DB::table('ra_marketing_plan_requests')->first();
        $this->assertSame(['requested', 2999], [$req->status, (int) $req->price_pence]);
        $this->assertFalse(RaMarketingPlans::subscribed($this->shop));
        $this->actingAs($this->admin)->get('/admin/marketing/plans')->assertOk()->assertSee('Promo Phones')->assertSee('Mark subscribed');
        $this->actingAs($this->admin)->post('/admin/marketing/plan-requests/'.$req->id, ['status' => 'subscribed'])->assertRedirect();
        $this->assertTrue(RaMarketingPlans::subscribed($this->shop));

        // Combining services: a second service keeps the first; switching delivery within a service replaces only that pending choice.
        $ads = DB::table('ra_marketing_plans')->where('key', 'google-ads-ai')->value('id');
        $adsHuman = DB::table('ra_marketing_plans')->where('key', 'google-ads-human')->value('id');
        $this->actingAs($this->owner)->post('/pos/marketing/plans', ['plan_id' => $ads])->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/marketing/plans', ['plan_id' => $adsHuman])->assertRedirect();
        $this->assertSame('subscribed', DB::table('ra_marketing_plan_requests')->where('id', $req->id)->value('status'));
        $this->assertSame('cancelled', DB::table('ra_marketing_plan_requests')->where('plan_id', $ads)->value('status'));
        $this->assertSame([17900], DB::table('ra_marketing_plan_requests')->where('status', 'requested')->pluck('price_pence')->map(fn ($p) => (int) $p)->all());
        $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertOk()->assertSee('Your plan')->assertSee('Chosen');
    }

    public function test_repair_agent_plans_show_first_and_their_prices_are_editable(): void
    {
        config(['ra_marketing.plans' => true]);
        $get = fn () => $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertOk();
        $get()->assertSeeInOrder(['Eva plans', 'Eva Lite', '£9.99', 'Eva: 20 messages a day', 'Eva Standard', '£19.99', 'Eva Plus', '£39.99', 'Eva Pro', '£99.99', 'Single services', 'Google Ads management'])
            ->assertSee('1,200 voice minutes')->assertSee('Extra videos: £1 if')->assertSee('or £3 if')->assertDontSee('Free for now');
        \App\Services\RaKeepFree::set(true, $this->admin->id);
        $get()->assertSee('Free for now: nothing is charged');
        $id = fn ($k) => DB::table('ra_marketing_plans')->where('key', $k)->value('id');
        $this->post('/pos/marketing/plans', ['plan_id' => $id('agent-lite')])->assertRedirect();
        $this->post('/pos/marketing/plans', ['plan_id' => $id('agent-pro')])->assertRedirect();
        $this->assertSame([$id('agent-pro')], DB::table('ra_marketing_plan_requests')->where('status', 'requested')->pluck('plan_id')->all());   // one Repair Agent plan at a time
        $this->actingAs($this->admin)->post('/admin/marketing/plans', ['id' => $id('agent-plus'), 'name' => 'Eva Plus', 'service' => 'Eva plans', 'price' => '45', 'active' => 1])->assertRedirect();
        DB::table('ra_commercial_settings')->updateOrInsert(['key' => 'agent_extra_video_unique_pence'], ['value' => '350']);
        $get()->assertSee('£45')->assertSee('or £3.50 if')->assertSee('Chosen');
        $this->actingAs($this->manager)->get('/pos/marketing/plans')->assertOk()->assertSee('Eva plans')->assertDontSee('Choose Eva Lite');
    }

    public function test_the_eva_names_and_prices_leave_hand_changes_and_older_choices_alone(): void
    {
        config(['ra_marketing.plans' => true]);
        $m = require database_path('migrations/2026_12_31_210000_name_the_plans_eva_and_set_their_prices.php'); $rows = fn () => DB::table('ra_marketing_plans')->where('key', 'like', 'agent-%')->orderBy('sort')->get()->map(fn ($p) => [$p->name, (int) $p->price_pence, $p->service])->all();
        $new = [['Eva Lite', 999, 'Eva plans'], ['Eva Standard', 1999, 'Eva plans'], ['Eva Plus', 3999, 'Eva plans'], ['Eva Pro', 9999, 'Eva plans']]; $this->assertSame($new, $rows());
        $words = DB::table('ra_marketing_plans')->where('key', 'agent-pro')->first(['features', 'summary']); $this->assertStringStartsWith("Eva: 150 messages a day and 1,200 voice minutes a month\nVideos a month: 30", $words->features); $this->assertStringNotContainsString('Repair Agent', $words->features.$words->summary);
        // As on a system that is in use: the plans as they were first set, changed, then put back.
        foreach (['lite' => 900, 'standard' => 1900, 'plus' => 3900, 'pro' => 9900] as $k => $was) DB::table('ra_marketing_plans')->where('key', 'agent-'.$k)->update(['name' => ucfirst($k), 'price_pence' => $was, 'service' => 'Repair Agent plans']);
        $m->up(); $this->assertSame($new, $rows()); $m->down(); $this->assertSame([['Lite', 900, 'Repair Agent plans'], ['Standard', 1900, 'Repair Agent plans'], ['Plus', 3900, 'Repair Agent plans'], ['Pro', 9900, 'Repair Agent plans']], $rows());
        $m->down(); $this->assertSame('Lite', $rows()[0][0]); // nothing left to put back
        // The shop asked at £9, and Super Admin had changed one price, one name and one text by hand.
        $id = fn ($k) => DB::table('ra_marketing_plans')->where('key', $k)->value('id');
        $this->actingAs($this->owner)->post('/pos/marketing/plans', ['plan_id' => $id('agent-lite')]);
        DB::table('ra_marketing_plans')->where('key', 'agent-plus')->update(['price_pence' => 4500]); DB::table('ra_marketing_plans')->where('key', 'agent-pro')->update(['name' => 'Everything plan', 'features' => 'Repair Agent does it all']);
        $m->up(); $this->assertSame([$new[0], $new[1], ['Eva Plus', 4500, 'Eva plans'], ['Everything plan', 9999, 'Eva plans']], $rows());
        $this->assertSame('Repair Agent does it all', DB::table('ra_marketing_plans')->where('key', 'agent-pro')->value('features'));
        $this->assertSame(['agent-plus' => ['price_pence'], 'agent-pro' => ['name', 'features']], json_decode(DB::table('ra_audit_logs')->where('action', 'marketing.eva_plans')->orderByDesc('id')->value('details'), true)['left']);
        $this->assertSame(900, (int) DB::table('ra_marketing_plan_requests')->value('price_pence'));
        $this->get('/pos/marketing/plans')->assertSeeInOrder(['Eva Lite', '£9 <small>', 'Eva Standard', '£19.99 <small>'], false);
        $m->up(); $this->assertSame([$new[0], $new[1]], array_slice($rows(), 0, 2)); // again changes nothing
    }

    public function test_seo_and_ai_search_plans_are_listed_and_editable_in_super_admin(): void
    {
        config(['ra_marketing.plans' => true]);
        $this->assertSame([1000, 2000], DB::table('ra_marketing_plans')->where('service', 'SEO')->orderBy('sort')->pluck('price_pence')->map(fn ($p) => (int) $p)->all());
        $this->assertSame(3, DB::table('ra_marketing_plans')->where('service', 'AI search')->whereNull('price_pence')->count());
        $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertOk()->assertSee('SEO Basic')->assertSee('£10')->assertSee('SEO Plus')->assertSee('£20')
            ->assertSee('AEO: answer engines')->assertSee('GEO: AI chat search')->assertSee('AI Overviews')->assertSee('Price to be confirmed');

        // No price yet: can't be chosen.
        $geo = DB::table('ra_marketing_plans')->where('key', 'ai-search-geo')->value('id');
        $this->actingAs($this->owner)->from('/pos/marketing/plans')->post('/pos/marketing/plans', ['plan_id' => $geo])->assertSessionHasErrors('plan_id');

        // Super Admin sets a price; then it can be requested (recorded only, nothing charged).
        $this->actingAs($this->admin)->post('/admin/marketing/plans', ['id' => $geo, 'name' => 'GEO: AI chat search', 'service' => 'AI search', 'price' => '15', 'active' => 1])->assertRedirect();
        $this->assertSame(1500, (int) DB::table('ra_marketing_plans')->where('id', $geo)->value('price_pence'));
        $this->actingAs($this->owner)->post('/pos/marketing/plans', ['plan_id' => $geo])->assertRedirect()->assertSessionHas('message', fn ($m) => str_contains($m, 'nothing is charged'));
        $this->assertSame('requested', DB::table('ra_marketing_plan_requests')->where('plan_id', $geo)->value('status'));

        $basic = DB::table('ra_marketing_plans')->where('key', 'seo-basic')->value('id');
        $this->actingAs($this->manager)->post('/admin/marketing/plans', ['id' => $basic, 'name' => 'SEO Basic', 'price' => '1'])->assertForbidden();
        $this->assertSame(1000, (int) DB::table('ra_marketing_plans')->where('id', $basic)->value('price_pence'));
    }

    public function test_studio_chat_asks_to_subscribe_until_the_shop_is_on_a_plan(): void
    {
        config(['ra_marketing.studio_chat' => true]);
        $this->actingAs($this->owner)->get('/pos/marketing/studio')->assertOk()->assertSee('What is Marketing Studio?')->assertSee('Design me a banner', false);
        $this->actingAs($this->owner)->post('/pos/marketing/studio', ['message' => 'Design me a banner'])->assertRedirect();
        $chat = DB::table('ra_marketing_studio_chats')->first();
        $this->assertSame(['Design me a banner', RaMarketingPlans::NOT_SUBSCRIBED],
            DB::table('ra_marketing_studio_messages')->where('chat_id', $chat->id)->orderBy('id')->pluck('body')->all());
        $this->actingAs($this->owner)->get('/pos/marketing/studio/'.$chat->id)->assertOk()->assertSee(RaMarketingPlans::NOT_SUBSCRIBED);
        // Another person in the shop can't open or post into it.
        $this->actingAs($this->manager)->get('/pos/marketing/studio/'.$chat->id)->assertNotFound();
        $this->actingAs($this->manager)->post('/pos/marketing/studio', ['message' => 'x', 'chat_id' => $chat->id])->assertNotFound();
    }

    public function test_marketing_pages_keep_marketing_highlighted_in_the_starter_menu(): void
    {
        config(['ra_starter_menus.enabled' => true, 'ra_marketing.plans' => true]);
        DB::table('ra_shops')->where('id', $this->shop)->update(['menu_style' => 'starter_retail']);
        $html = $this->actingAs($this->owner)->get('/pos/marketing/plans')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/href="[^"]*\/pos\/menu\/marketing"[^>]*aria-current="page" data-ra-section-active="1"/', $html);
        $this->assertStringContainsString(route('ra.starter.section', ['section' => 'marketing']), $html);
    }
}
