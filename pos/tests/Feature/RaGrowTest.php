<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\{AgentPro, AgentProSettings, EvaVoice, FirstYearGifts};
use App\Services\Grow\{Academy, OwnDomain, Tips};
use App\Services\RaCommercialSettings as Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http, Mail, Storage};
use Tests\TestCase;

/** Six ideas from the owner's call: tips, academy, own address, video store and first-year gifts. Made-up shops; no outside service is called. */
class RaGrowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $other; private User $till; private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); Mail::fake(); Storage::fake('local');
        [$this->owner, $this->other] = [$this->person('one'), $this->person('two')];
        $this->till = $this->person('till', 'cashier', (int) $this->owner->ra_shop_id);
        $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'grow-admin@example.test', 'password' => bcrypt('x'), 'ra_role' => 'super_admin', 'ra_status' => 'active', 'mfa_secret' => 'x', 'mfa_enabled_at' => now()]);
        $on = $this->owner->ra_shop_id.','.$this->other->ra_shop_id;
        config(['ra_grow.tips' => $on, 'ra_grow.academy' => $on, 'ra_grow.domain' => $on, 'ra_grow.trade' => $on, 'ra_grow.videos' => $on, 'ra_videos.shops' => $on]);
    }

    private function person(string $n, string $role = 'owner', ?int $shop = null): User
    {
        $shop ??= RaShop::create(['name' => "Grow Shop $n", 'slug' => "grow-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::forceCreate(['name' => "Person $n", 'email' => "grow-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    /** What Eva is told about this shop. */
    private function guide(User $u): string
    {
        return (string) (new \ReflectionMethod(EvaVoice::class, 'shopGuide'))->invoke(null, $u);
    }

    private function admin()
    {
        return $this->actingAs($this->admin)->withSession(['ra_mfa_passed' => true, 'mfa_passed' => true]);
    }

    public function test_everything_is_off_by_default_and_only_for_owners_and_managers_of_named_shops(): void
    {
        foreach (require base_path('config/ra_grow.php') as $v) $this->assertSame('0', $v);
        foreach (['/pos/academy', '/pos/website-address', '/pos/trade-signups'] as $p) {
            $this->actingAs($this->owner)->get($p)->assertOk();
            $this->actingAs($this->till)->get($p)->assertForbidden();
        }
        config(['ra_grow.academy' => '0', 'ra_grow.domain' => (string) $this->other->ra_shop_id, 'ra_grow.trade' => '0', 'ra_grow.videos' => '0']);
        foreach (['/pos/academy', '/pos/website-address', '/pos/trade-signups', '/pos/videos/store/1', '/pos/seo/work'] as $p) $this->actingAs($this->owner)->get($p)->assertNotFound();
        foreach (['/admin/shop-growth', '/admin/academy'] as $p) $this->actingAs($this->owner)->get($p)->assertForbidden();
        $this->actingAs($this->owner)->get('/pos')->assertDontSee('Choose your own website address');
    }

    public function test_the_domain_reminder_can_be_skipped_and_nothing_is_bought(): void
    {
        $shop = (int) $this->owner->ra_shop_id;
        $this->actingAs($this->owner)->get('/pos/academy')->assertSee('Choose your own website address');
        $this->actingAs($this->till)->get('/pos')->assertDontSee('Choose your own website address');
        $this->actingAs($this->owner)->from('/pos/academy')->post('/pos/website-address/later')->assertRedirect('/pos/academy');
        $this->get('/pos/academy')->assertDontSee('Choose your own website address');
        $this->flushSession(); $this->actingAs($this->owner)->get('/pos/academy')->assertSee('Choose your own website address');
        $this->post('/pos/website-address', ['domain' => 'not a name!'])->assertSessionHasErrors('domain');
        $this->post('/pos/website-address', ['domain' => 'https://www.Mikes Phones.co.uk/shop'])->assertRedirect('/pos/website-address');
        $this->assertDatabaseHas('ra_domain_choices', ['ra_shop_id' => $shop, 'domain' => 'mikesphones.co.uk', 'status' => 'asked']);
        $this->get('/pos/website-address')->assertSee('mikesphones.co.uk')->assertSee('Waiting for us to check');
        $this->get('/pos/academy')->assertDontSee('Choose your own website address');
        $id = DB::table('ra_domain_choices')->value('id');
        $this->admin()->get('/admin/shop-growth')->assertOk()->assertSee('mikesphones.co.uk');
        $this->admin()->post("/admin/shop-growth/domain/$id", ['status' => 'taken'])->assertRedirect();
        $this->flushSession(); $this->actingAs($this->owner)->get('/pos/academy')->assertSee('Choose your own website address');
        DB::table('ra_shops')->where('id', $shop)->update(['website_url' => 'https://mike.example']);
        $this->get('/pos/academy')->assertDontSee('Choose your own website address');
        $this->assertTrue(OwnDomain::has($shop)); $this->assertFalse(OwnDomain::has((int) $this->other->ra_shop_id));
    }

    public function test_one_central_training_and_each_shop_keeps_its_own_lessons(): void
    {
        $central = count(require resource_path('grow/lessons.php'));
        $this->assertSame($central, DB::table('ra_academy_lessons')->whereNull('ra_shop_id')->count()); Academy::fill(); $this->assertSame($central, DB::table('ra_academy_lessons')->count());
        foreach (['Marketing', 'Google profile', 'Being found (SEO)', 'UK prices', 'Your town'] as $t) $this->actingAs($this->owner)->get('/pos/academy')->assertSee($t);
        $this->post('/pos/academy', ['topic' => 'shop', 'title' => 'How we say hello', 'body' => 'Smile and say the shop name.'])->assertRedirect();
        $mine = (int) DB::table('ra_academy_lessons')->where('title', 'How we say hello')->value('id');
        $this->get("/pos/academy/$mine")->assertOk()->assertSee('Smile and say'); $this->get('/pos/academy')->assertSee('How we say hello');
        $this->post("/pos/academy/$mine/done")->assertRedirect(); $this->get('/pos/academy')->assertSee('You have finished 1 of '.($central + 1));
        $this->actingAs($this->other)->get('/pos/academy')->assertDontSee('How we say hello'); $this->get("/pos/academy/$mine")->assertNotFound(); $this->delete("/pos/academy/$mine")->assertNotFound();
        $this->post('/pos/academy', ['id' => $mine, 'topic' => 'shop', 'title' => 'x', 'body' => 'Taken over by another shop.'])->assertNotFound();
        $shared = (int) DB::table('ra_academy_lessons')->where('key', 'mk-who')->value('id');
        $this->post('/pos/academy', ['id' => $shared, 'topic' => 'marketing', 'title' => 'x', 'body' => 'Changed for everyone by a shop.'])->assertNotFound(); $this->delete("/pos/academy/$shared")->assertNotFound();
        $this->assertStringContainsString('How we say hello', $this->guide($this->owner)); $this->assertStringNotContainsString('How we say hello', $this->guide($this->other));
        $this->admin()->post('/admin/academy', ['id' => $shared, 'topic' => 'marketing', 'title' => 'Who comes in', 'body' => 'New words for every shop.', 'live' => 1])->assertRedirect();
        $this->actingAs($this->other)->get("/pos/academy/$shared")->assertSee('New words for every shop.');
        $this->admin()->post('/admin/academy', ['id' => $shared, 'topic' => 'marketing', 'title' => 'Who comes in', 'body' => 'New words for every shop.']);
        $this->actingAs($this->other)->get("/pos/academy/$shared")->assertNotFound();
        $this->actingAs($this->owner)->delete("/pos/academy/$mine")->assertRedirect(); $this->assertDatabaseMissing('ra_academy_lessons', ['id' => $mine]);
    }

    public function test_a_tip_each_day_and_one_day_a_week_about_what_we_offer(): void
    {
        $day = CarbonImmutable::parse('2026-01-05', 'Europe/London'); $n = count(require resource_path('grow/tips.php')); $ours = 0; $seen = [];
        $offer = array_column(Tips::services(), 'title');
        for ($i = 0; $i < 7 * 5; $i++) { $t = Tips::daily($day->addDays($i)); if (in_array($t['title'], $offer, true)) { $ours++; $this->assertSame(6, $i % 7); } else $seen[] = $t['title']; }
        $this->assertSame($offer ? 5 : 0, $ours); $this->assertGreaterThanOrEqual(min($n, 28), count(array_unique($seen)));
        $this->actingAs($this->owner)->get('/pos/daily-tips')->assertOk()->assertSee(Tips::daily()['title']);
        $this->assertStringContainsString("Today's marketing tip", $this->guide($this->owner));
        DB::table('ra_growth_services')->updateOrInsert(['key' => 'grow-x'], ['name' => 'Sample service', 'description' => 'We do it for you.', 'enabled' => 1, 'sort' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $said = json_encode(Tips::services()); $this->assertStringContainsString('Sample service', $said); $this->assertStringNotContainsString('£', json_encode(Tips::services(), JSON_UNESCAPED_UNICODE)); // no price published, so none said
        config(['ra_grow.tips' => '0']); $this->get('/pos/daily-tips')->assertOk()->assertDontSee("Today's tip. A new one", false);
    }

    public function test_the_monthly_google_summary_is_for_each_branch_and_says_what_waits(): void
    {
        $shop = (int) $this->owner->ra_shop_id;
        foreach ([[$shop, 'Mill Lane'], [(int) $this->other->ra_shop_id, 'Far Road']] as [$s, $b]) DB::table('ra_branches')->insert(['ra_shop_id' => $s, 'name' => $b, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->get('/pos/daily-tips')->assertOk()->assertSee('Google profile this month')->assertSee('About 200 views a month is fine')->assertDontSee('Far Road');
        $this->assertDatabaseHas('ra_gbp_monthly', ['ra_shop_id' => $shop, 'month' => now('Europe/London')->format('Y-m')]);
        $this->assertDatabaseMissing('ra_gbp_monthly', ['ra_shop_id' => $this->other->ra_shop_id]);
    }

    private function video(User $u): int
    {
        $id = (int) $this->actingAs($u)->postJson('/pos/videos', ['template' => 'happy-customer'])->assertOk()->json('id');
        DB::table('ra_videos')->where('id', $id)->update(['final_mime' => 'video/mp4', 'final_bytes' => 5]);
        return $id;
    }

    public function test_a_shared_clip_needs_consent_and_our_check_before_other_shops_see_it(): void
    {
        $id = $this->video($this->owner); $clip = str_pad(pack('N', 24).'ftypisom'.pack('N', 512).'isomiso2'.pack('N', 8).'mdat', 3000, 'x');
        $send = fn (array $x = []) => $this->post("/pos/videos/$id/offer", $x + ['piece' => UploadedFile::fake()->createWithContent('piece', $clip), 'at' => 0, 'last' => 1, 'title' => 'Happy lady', 'agreed' => 1], ['Accept' => 'application/json']);
        $send(['agreed' => 0])->assertStatus(422); $this->assertDatabaseCount('ra_video_shares', 0);
        $send()->assertOk(); $send()->assertStatus(409);
        $s = (int) DB::table('ra_video_shares')->value('id'); $this->assertDatabaseHas('ra_video_shares', ['id' => $s, 'status' => 'waiting', 'agreed_by' => $this->owner->id]);
        $this->get("/pos/videos/store/$s")->assertOk(); $this->get('/pos/videos')->assertSee('Happy lady');
        $this->actingAs($this->other)->get("/pos/videos/store/$s")->assertNotFound(); $this->get('/pos/videos')->assertDontSee('Happy lady'); $this->post("/pos/videos/$id/offer", ['piece' => UploadedFile::fake()->createWithContent('piece', $clip), 'at' => 0, 'last' => 1, 'title' => 'x', 'agreed' => 1])->assertNotFound();
        $this->admin()->get('/admin/shop-growth')->assertSee('Happy lady'); $this->admin()->get("/admin/shop-growth/video/$s")->assertOk(); $this->admin()->post("/admin/shop-growth/video/$s", ['do' => 'live'])->assertRedirect();
        $copy = $this->video($this->other); $this->get("/pos/videos/store/$s")->assertOk(); $this->get('/pos/videos')->assertSee('Happy lady')->assertDontSee('Grow Shop one');
        $this->postJson("/pos/videos/store/$s/used", ['video' => $id])->assertNotFound(); // not theirs
        $this->postJson("/pos/videos/store/$s/used", ['video' => $copy])->assertOk(); $this->postJson("/pos/videos/store/$s/used", ['video' => $copy])->assertOk();
        $this->assertDatabaseHas('ra_video_shares', ['id' => $s, 'uses' => 1]);
        $this->deleteJson("/pos/videos/store/$s")->assertNotFound();
        $this->actingAs($this->owner)->deleteJson("/pos/videos/store/$s")->assertOk(); $this->actingAs($this->other)->get("/pos/videos/store/$s")->assertNotFound();
        $this->assertFalse(Storage::disk('local')->exists("videos/{$this->owner->ra_shop_id}/$id-share")); $this->assertDatabaseHas('ra_videos', ['id' => $copy]);
        $this->actingAs($this->owner); $send()->assertOk(); $this->delete("/pos/videos/$id"); $this->assertDatabaseHas('ra_video_shares', ['id' => $s, 'status' => 'down']);
        $this->assertDatabaseCount('ra_video_share_uses', 1); Mail::assertNothingSent();
    }

    public function test_first_year_gifts(): void
    {
        config(['ra_agent_pro.enabled' => true]);
        $shop = (int) $this->owner->ra_shop_id; $all = AgentProSettings::all(); $keys = array_keys(AgentProSettings::TIERS);
        DB::table('ra_agent_pro_shops')->insert(['ra_shop_id' => $shop, 'tier' => $keys[0], 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame([], FirstYearGifts::weeks($shop)); $plain = AgentProSettings::tier($shop); $this->assertArrayNotHasKey('gift', $plain); // no launch date, no gifts
        DB::table('ra_commercial_settings')->updateOrInsert(['key' => 'gifts_launch_on'], ['value' => '2026-03-01']);
        $count = fn (string $joined) => DB::table('ra_shops')->where('id', $shop)->update(['created_at' => $joined]) >= 0 ? array_count_values(array_column(FirstYearGifts::weeks($shop), 'kind')) : [];
        $this->assertSame(['upgrade' => 3, 'double' => 2], collect($count('2026-10-05 10:00:00'))->sortDesc()->all());     // after six months
        $this->assertSame(['upgrade' => 5, 'double' => 3], collect($count('2026-08-31 10:00:00'))->sortDesc()->all());     // the last day of the first six
        $this->assertSame(['upgrade' => 5, 'double' => 3], collect($count('2025-01-01 10:00:00'))->sortDesc()->all());     // here before launch: the year starts on launch day
        $w = FirstYearGifts::weeks($shop); $this->assertSame('2026-05-01', $w[0]['from']->toDateString()); $this->assertSame('2026-05-07', $w[0]['to']->toDateString());
        foreach ($w as $i => $x) if ($i) $this->assertTrue($x['from']->gt($w[$i - 1]['to']), 'Gift weeks never overlap.');
        $up = collect($w)->firstWhere('kind', 'upgrade'); $two = collect($w)->firstWhere('kind', 'double');
        $this->travelTo($up['from']->setTime(12, 0)); $t = AgentProSettings::tier($shop); $this->assertSame(max($plain['messages'], (int) $all[$keys[1].'_messages']), $t['messages']); $this->assertSame($plain['key'], $t['key']); $this->assertStringContainsString('Free week on', $t['gift']);
        $this->travelTo($two['to']->setTime(23, 0)); $this->assertSame($plain['messages'] * 2, AgentProSettings::tier($shop)['messages']);
        $this->travelTo($two['to']->addDay()->setTime(1, 0)); $this->assertSame($plain['messages'], AgentProSettings::tier($shop)['messages']);
        $this->assertNotEmpty(FirstYearGifts::daysPast($shop));
        DB::table('ra_agent_pro_shops')->where('ra_shop_id', $shop)->update(['tier' => end($keys)]);
        $top = AgentProSettings::tier($shop); $this->travelTo($up['from']->setTime(9, 0)); $this->assertSame($top['messages'] * 2, AgentProSettings::tier($shop)['messages']); // nothing above the top plan
        $this->assertSame([], FirstYearGifts::show((int) $this->other->ra_shop_id)); // no plan, nothing promised
    }

    public function test_the_launch_day_is_saved_in_super_admin(): void
    {
        $this->admin()->get('/admin/commercial-settings')->assertOk()->assertSee('First-year gifts');
        $this->assertNull(Money::get('gifts_launch_on'));
        Money::save(['gifts_launch_on' => '2027-01-15'], (int) $this->admin->id); $this->assertSame('2027-01-15', Money::get('gifts_launch_on'));
        $this->admin()->get('/admin/commercial-settings')->assertSee('2027-01-15');
    }
}
