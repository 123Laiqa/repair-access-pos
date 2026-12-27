<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Grow\{SeoWork, TradeJoin};
use App\Support\RaFrontendSites;
use Illuminate\Support\Facades\{DB, Http, Mail};

/** The trade form on a shop's own website, and the nightly SEO work. */
class RaGrowWebsiteTest extends RaSeoWebsiteTest
{
    private User $u; private User $rival;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); Mail::fake();
        $p = fn ($n, $shop) => User::forceCreate(['name' => $n, 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => 'owner', 'ra_status' => 'active']);
        [$this->u, $this->rival] = [$p('mine', $this->shop), $p('rival', $this->other)];
        config(['ra_grow.trade' => 'all', 'ra_grow.seo' => 'all']);
    }

    private function signedPost(string $uri, array $d)
    {
        $ts = (string) time(); $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, self::HOST, 'POST', $uri, '203.0.113.9'), $this->secret);
        return $this->withHeaders(['X-RA-Site' => self::HOST, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9'])->post(self::ORIGIN.$uri, $d);
    }

    private function asStaff(User $u): static
    {
        $this->flushHeaders(); $this->app->forgetScopedInstances();
        return $this->actingAs($u);
    }

    public function test_the_trade_link_and_form_show_only_when_the_shop_switches_them_on(): void
    {
        $this->signedGet(TradeJoin::PATH)->assertNotFound(); $this->assertStringNotContainsString('ra-trade', $this->signedGet('/')->getContent());
        DB::table('ra_trade_join')->insert(['ra_shop_id' => $this->other, 'on' => 1]); $this->signedGet(TradeJoin::PATH)->assertNotFound(); // another shop's choice
        TradeJoin::save($this->u, ['on' => 1]);
        $this->signedGet(TradeJoin::PATH)->assertOk()->assertSee('Trade account at Seo Phones')->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('ra-trade', $home = $this->signedGet('/')->getContent()); $this->assertStringContainsString('Trade customers', $home);
        TradeJoin::save($this->u, ['on' => 1, 'url' => 'https://trade.seoshop.example/']); $this->signedGet(TradeJoin::PATH)->assertNotFound(); $this->assertStringContainsString('trade.seoshop.example', $this->signedGet('/')->getContent());
        foreach (['javascript:alert(1)', 'http://trade.seoshop.example', 'https://x:y@trade.seoshop.example'] as $bad) { try { TradeJoin::save($this->u, ['on' => 1, 'url' => $bad]); $this->fail($bad); } catch (\Illuminate\Validation\ValidationException) { $this->addToAssertionCount(1); } }
    }

    public function test_a_trade_sign_up_reaches_only_that_shops_pos_and_sends_nothing(): void
    {
        TradeJoin::save($this->u, ['on' => 1]);
        $d = ['company' => 'Corner Repairs <b>', 'contact' => 'Sam', 'email' => 'Sam@corner.example', 'phone' => '01282 111222', 'wants' => ['screens', 'made-up'], 'spend' => 'Under £250', 'more' => 'iPhone 13 screens', 'agree' => 1];
        $this->signedPost(TradeJoin::PATH, ['company' => 'X'])->assertStatus(422)->assertSee('role="alert"', false); $this->assertDatabaseCount('ra_trade_signups', 0);
        $this->signedPost(TradeJoin::PATH, $d + ['website' => 'bot'])->assertOk(); $this->assertDatabaseCount('ra_trade_signups', 0);
        $this->signedPost(TradeJoin::PATH, $d)->assertOk()->assertSee('Thank you'); $this->signedPost(TradeJoin::PATH, ['phone' => '01282 999999'] + $d)->assertOk();
        $this->assertDatabaseCount('ra_trade_signups', 1); $x = DB::table('ra_trade_signups')->first(); $this->assertSame([$this->shop, 'sam@corner.example', '01282 999999', ['screens']], [(int) $x->ra_shop_id, $x->email, $x->phone, json_decode($x->needs, true)['wants']]);
        $this->assertSame([$this->u->id], DB::table('ra_user_notifications')->where('kind', 'trade-signup')->pluck('user_id')->map(fn ($i) => (int) $i)->all());
        $this->asStaff($this->u)->get('http://localhost/pos/trade-signups')->assertOk()->assertSee('Corner Repairs <b>')->assertSee('Screens');
        $this->post("http://localhost/pos/trade-signups/{$x->id}", ['status' => 'approved', 'note' => 'Rang them'])->assertRedirect(); $this->assertDatabaseHas('ra_trade_signups', ['id' => $x->id, 'status' => 'approved', 'note' => 'Rang them']);
        $this->asStaff($this->rival)->get('http://localhost/pos/trade-signups')->assertOk()->assertDontSee('Corner Repairs'); $this->post("http://localhost/pos/trade-signups/{$x->id}", ['status' => 'declined'])->assertNotFound();
        Mail::assertNothingSent(); $this->assertDatabaseMissing('ra_customers', ['email' => 'sam@corner.example']);
    }

    public function test_the_nightly_seo_work_fixes_long_words_and_every_fix_can_be_undone(): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        $long = 'Extra Long Protective Leather Wallet Case With Card Holder And Magnetic Stand For Phones';
        DB::table('ra_products')->where('id', $this->product)->update(['name' => $long]); $this->enable();
        $this->assertSame(0, SeoWork::run()); // no shop has a level
        SeoWork::set($this->shop, 'basic', (int) $this->u->id); $this->assertSame(1, SeoWork::run());
        $o = DB::table('ra_seo_overrides')->where('ra_shop_id', $this->shop)->get(); $this->assertNotEmpty($o);
        foreach ($o as $x) { $this->assertStringNotContainsString('£', $x->title.$x->description); if ($x->title) $this->assertLessThanOrEqual(\App\Services\RaSeo::TITLE_MAX, mb_strlen($x->title)); }
        $n = DB::table('ra_seo_work_log')->count(); SeoWork::run(); $this->assertSame($n, DB::table('ra_seo_work_log')->count()); // nothing to do twice
        $this->asStaff($this->u)->get('http://localhost/pos/seo/work')->assertOk()->assertSee('SEO Basic')->assertSee('Undo');
        $id = DB::table('ra_seo_work_log')->where('kind', 'page')->value('id');
        $this->asStaff($this->rival)->post("http://localhost/pos/seo/work/$id/undo")->assertNotFound();
        $key = DB::table('ra_seo_work_log')->where('id', $id)->value('ref'); $this->asStaff($this->u)->post("http://localhost/pos/seo/work/$id/undo")->assertRedirect();
        $this->assertDatabaseMissing('ra_seo_overrides', ['ra_shop_id' => $this->shop, 'page_key' => $key]); SeoWork::run(); $this->assertDatabaseMissing('ra_seo_overrides', ['ra_shop_id' => $this->shop, 'page_key' => $key]);
        $this->assertDatabaseCount('ra_gbp_posts', 0);
    }

    public function test_the_shops_own_words_are_never_touched_and_plus_only_drafts_posts(): void
    {
        Http::fake(['*' => Http::response('', 200)]); $this->enable();
        $dev = DB::table('ra_catalog_devices')->where('ra_shop_id', $this->shop)->where('model', 'iPhone 15')->value('id'); $mine = str_repeat('My own long title ', 6);
        DB::table('ra_seo_overrides')->insert(['ra_shop_id' => $this->shop, 'page_key' => "repair-$dev", 'title' => $mine, 'created_at' => now(), 'updated_at' => now()]);
        SeoWork::set($this->shop, 'plus', (int) $this->u->id); SeoWork::run(); SeoWork::run();
        $this->assertSame($mine, DB::table('ra_seo_overrides')->where('page_key', "repair-$dev")->value('title'));
        $this->assertDatabaseCount('ra_gbp_posts', 1); $this->assertDatabaseHas('ra_gbp_posts', ['ra_shop_id' => $this->shop, 'status' => 'pending']);
        $post = DB::table('ra_gbp_posts')->first(); $this->assertStringContainsString('iPhone 15', $post->body); $this->assertStringNotContainsString('£', $post->body);
        $this->travel(8)->days(); SeoWork::run(); $this->assertDatabaseCount('ra_gbp_posts', 1); // the last one still waits for the owner
        DB::table('ra_gbp_posts')->update(['status' => 'approved']); SeoWork::run(); $this->assertDatabaseCount('ra_gbp_posts', 2);
        config(['ra_grow.seo' => '0']); $this->assertSame(0, SeoWork::run());
    }
}
