<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Marketing\Screens\StaffReminders;
use App\Services\Marketing\Social\{BuyerMessages, Drafts, Ideas, WatchShops, WeekPlan};
use App\Services\RaPlatformAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Crypt, DB, Http, Storage};
use Tests\TestCase;

class RaSocialScreensTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private User $owner; private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-28 09:00:00', 'Europe/London')); // a Monday
        config(['ra_marketing.screens' => 'all', 'ra_social_screens.shops' => 'all', 'ra_marketing.enabled' => true, 'ra_marketing.social.enabled' => true]); Storage::fake('local'); Http::preventStrayRequests();
        [$this->shop, $this->branch] = $this->shop('Fix Corner', 'fix-corner'); $this->owner = $this->user('owner', 'Oona Boss', $this->shop, $this->branch); $this->manager = $this->user('manager', 'Max Lead', $this->shop, $this->branch);
        foreach (range(1, 7) as $d) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $this->branch, 'weekday' => $d, 'closed' => $d === 7, 'opens' => $d === 7 ? null : '09:00', 'closes' => $d === 7 ? null : '17:30', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branches')->where('id', $this->branch)->update(['hours_structured' => 1]);
        StaffReminders::rules($this->shop);
    }

    private function shop(string $name, string $slug): array
    {
        $n = ['created_at' => now(), 'updated_at' => now()]; $s = DB::table('ra_shops')->insertGetId(['name' => $name, 'slug' => $slug, 'contact_email' => "$slug@example.test", 'status' => 'approved'] + $n);
        return [$s, DB::table('ra_branches')->insertGetId(['ra_shop_id' => $s, 'name' => 'Main', 'city' => 'Bolton', 'is_active' => 1] + $n)];
    }

    private function user(string $role, string $name, ?int $shop, ?int $branch): User
    {
        $u = User::query()->forceCreate(['name' => $name, 'email' => str_replace(' ', '.', strtolower($name)).$shop.'@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        if ($branch) DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function service(string $model, string $name, int $pence, array $x = []): int
    {
        return DB::table('ra_repair_services')->insertGetId($x + ['model_key' => strtolower($model), 'repair_key' => strtolower($name), 'ra_shop_id' => $this->shop, 'device_brand' => str_contains($model, 'iPhone') ? 'Apple' : 'Samsung', 'device_model' => $model, 'repair_name' => $name, 'price_pence' => $pence, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function connect(string $platform): void
    {
        DB::table('ra_marketing_connections')->insert(['ra_shop_id' => $this->shop, 'platform' => $platform, 'provider' => 'fake', 'status' => 'active', 'account_id' => '1', 'account_name' => 'Fix Corner', 'token_encrypted' => Crypt::encryptString('x'), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function week(): \Illuminate\Support\Collection
    {
        $this->actingAs($this->owner)->get('/pos/marketing/week')->assertOk();
        return DB::table('ra_week_posts')->where('ra_shop_id', $this->shop)->orderBy('day')->get();
    }

    public function test_switched_off_shops_other_roles_and_other_shops_see_nothing(): void
    {
        $this->service('iPhone 13', 'Screen replacement', 7900); $p = $this->week()->first();
        [$s2, $b2] = $this->shop('Other', 'other'); $o2 = $this->user('owner', 'Olga Two', $s2, $b2);
        $this->actingAs($o2)->get("/pos/marketing/week?post=$p->id")->assertNotFound(); $this->post("/pos/marketing/week/$p->id", ['do' => 'yes'])->assertNotFound(); $this->get("/pos/marketing/week/$p->id/picture")->assertNotFound();
        $t = BuyerMessages::receive($this->shop, 'facebook', 'message', 'p1', 'Priya S', 'Can I bring my iPhone 13 in today?', 'm1', now()->toImmutable()); $this->get("/pos/marketing/buyers?who=$t")->assertNotFound(); $this->post("/pos/marketing/buyers/$t", ['do' => 'move', 'label' => 'else'])->assertNotFound();
        $cash = $this->user('cashier', 'Cy Till', $this->shop, $this->branch); $this->actingAs($cash)->get('/pos/marketing/week')->assertForbidden(); $this->actingAs($cash)->get('/pos/marketing/buyers')->assertForbidden();
        config(['ra_social_screens.shops' => '0']);
        foreach (['week', 'ideas', 'shops', 'buyers'] as $x) $this->actingAs($this->owner)->get("/pos/marketing/$x")->assertNotFound();
        $this->get('/pos/marketing/summary')->assertOk()->assertDontSee('Buyer messages'); $this->assertNull(BuyerMessages::receive($this->shop, 'facebook', 'message', 'p2', 'X', 'hello', 'm2', now()->toImmutable()));
    }

    public function test_the_week_is_written_once_from_real_facts_on_open_days(): void
    {
        $sv = $this->service('iPhone 13', 'Screen replacement', 7900); $this->service('Galaxy S22', 'Battery', 0, ['ask_quote' => 1]);
        DB::table('ra_branch_closures')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'closed_on' => '2027-01-01', 'reason' => 'New Year', 'created_at' => now(), 'updated_at' => now()]);
        $posts = $this->week(); $days = $posts->map(fn ($p) => substr($p->day, 0, 10));
        $this->assertGreaterThanOrEqual(3, $posts->count()); $this->assertLessThanOrEqual(5, $posts->count()); $this->assertNotContains('2027-01-01', $days); $this->assertNotContains('2027-01-03', $days);
        $price = $posts->firstWhere('from_key', "repair:$sv"); $this->assertStringContainsString('£79', $price->words); $this->assertStringContainsString('iPhone 13 screen', $price->words); $this->assertFalse($posts->contains(fn ($p) => str_contains($p->words, 'S22') || str_contains($p->words, '% off')));
        $this->assertTrue($posts->contains('kind', 'before_after')); $this->assertCount($posts->count(), $this->week());
        $this->actingAs($this->owner)->get('/pos/marketing/week')->assertSee('Shop closed')->assertSee('Your week of posts')->assertSee('Week plan');
        DB::table('ra_promo_codes')->insert(['ra_shop_id' => $this->shop, 'code' => 'NEW15', 'created_by' => $this->owner->id, 'kind' => 'percent', 'value' => 15, 'active' => 1, 'ends_on' => '2027-02-01', 'uses' => 0, 'created_at' => now(), 'updated_at' => now()]);
        WeekPlan::open($this->owner, WeekPlan::monday('2027-01-04')); $this->assertTrue(DB::table('ra_week_posts')->where('kind', 'offer')->where('words', 'like', '%15% off%NEW15%')->exists());
    }

    public function test_only_the_owners_yes_sends_a_post_and_only_to_connected_places(): void
    {
        $this->service('iPhone 13', 'Screen replacement', 7900); $p = $this->week()->firstWhere('kind', 'tip'); $url = "/pos/marketing/week/$p->id";
        $this->actingAs($this->manager)->post($url, ['do' => 'yes'])->assertForbidden();
        $this->actingAs($this->owner)->post($url, ['do' => 'yes'])->assertSessionHasErrors('targets'); $this->assertSame(0, DB::table('ra_social_posts')->count());
        $this->connect('facebook'); $this->connect('instagram'); $this->post($url, ['do' => 'yes'])->assertSessionHasNoErrors()->assertRedirectContains('post=');
        $s = DB::table('ra_social_posts')->first(); $this->assertSame('approved', $s->status); $this->assertSame($p->words, $s->caption); $this->assertSame('2026-12-28 19:00', CarbonImmutable::parse($s->publish_after)->tz('Europe/London')->format('Y-m-d H:i'));
        $row = DB::table('ra_week_posts')->find($p->id); $this->assertSame('yes', $row->status); $this->get("$url/picture")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->post($url, ['do' => 'yes'])->assertSessionHasErrors(); $this->post($url, ['do' => 'shorter'])->assertSessionHasErrors(); $this->assertSame(1, DB::table('ra_social_posts')->count());
        $this->post($url, ['do' => 'undo'])->assertSessionHasNoErrors(); $this->assertSame('rejected', DB::table('ra_social_posts')->value('status')); $this->assertSame('draft', DB::table('ra_week_posts')->find($p->id)->status);
        $this->post($url, ['do' => 'yes'])->assertSessionHasNoErrors(); $this->travel(11)->hours(); \App\Services\RaMarketing::publishDue(); $this->post($url, ['do' => 'undo'])->assertSessionHasErrors(); $this->get('/pos/marketing/week')->assertSee('It went out');
    }

    public function test_a_changed_price_stops_the_yes_and_quick_changes_stay_true(): void
    {
        $sv = $this->service('iPhone 13', 'Screen replacement', 7900); $p = $this->week()->firstWhere('from_key', "repair:$sv"); $url = "/pos/marketing/week/$p->id"; $this->connect('facebook'); DB::table('ra_week_posts')->where('id', $p->id)->update(['targets' => json_encode(['facebook'])]); $this->actingAs($this->owner);
        foreach (['shorter', 'friendlier', 'picture', 'time'] as $do) { $was = DB::table('ra_week_posts')->find($p->id); $this->post($url, ['do' => $do])->assertSessionHasNoErrors(); $this->assertNotEquals($was, DB::table('ra_week_posts')->find($p->id), $do); }
        $this->assertStringContainsString('£79', DB::table('ra_week_posts')->find($p->id)->words);
        DB::table('ra_repair_services')->where('id', $sv)->update(['is_active' => 0]); $this->post($url, ['do' => 'yes'])->assertSessionHasErrors('post'); $this->assertSame(0, DB::table('ra_social_posts')->count());
        DB::table('ra_repair_services')->where('id', $sv)->update(['is_active' => 1, 'price_pence' => 8900]); $this->post($url, ['do' => 'yes'])->assertSessionHasErrors('post'); // the words still say £79
        $this->post($url, ['do' => 'skip'])->assertSessionHasNoErrors(); $this->assertSame('skipped', DB::table('ra_week_posts')->find($p->id)->status);
    }

    public function test_before_and_after_waits_for_the_shops_own_photo_and_tiktok_for_a_choice(): void
    {
        $p = $this->week()->firstWhere('kind', 'before_after'); $url = "/pos/marketing/week/$p->id"; $this->connect('instagram'); $this->connect('facebook'); $this->connect('tiktok'); $this->actingAs($this->owner);
        $this->post($url, ['do' => 'yes'])->assertSessionHasErrors('photo'); $this->post("$url/photo", ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
        $this->post("$url/photo", ['photo' => UploadedFile::fake()->image('fix.jpg', 900, 700)])->assertSessionHasNoErrors(); $this->get("$url/picture")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->post("$url/save", ['title' => 'Before and after', 'words' => 'Our bench today.', 'day' => '2026-12-30', 'time' => '18:00', 'targets' => ['tiktok']])->assertSessionHasNoErrors();
        $this->post($url, ['do' => 'yes'])->assertSessionHasErrors('tiktok_who'); $this->post($url, ['do' => 'yes', 'tiktok_who' => 'me'])->assertSessionHasNoErrors(); $this->assertSame(['tiktok'], json_decode(DB::table('ra_social_posts')->value('targets'), true));
        $this->post('/pos/marketing/week/add')->assertRedirect(); $own = DB::table('ra_week_posts')->orderByDesc('id')->first(); $this->assertSame('own', $own->kind); $this->post("/pos/marketing/week/$own->id", ['do' => 'yes'])->assertSessionHasErrors('post');
        $this->post("/pos/marketing/week/$own->id/save", ['title' => 'x', 'words' => 'y', 'day' => '2026-12-27', 'time' => '18:00', 'targets' => ['facebook']])->assertSessionHasErrors('time');
    }

    public function test_the_best_hour_needs_enough_of_the_shops_own_posts(): void
    {
        $post = fn ($h, $likes) => ['timestamp' => "2026-12-10T$h:15:00+0000", 'like_count' => $likes, 'comments_count' => 0]; $this->assertNull(WeekPlan::hourFrom([$post('12', 90), $post('12', 80)]));
        $this->assertSame('12:00', WeekPlan::hourFrom([...array_fill(0, 3, $post('12', 90)), ...array_fill(0, 8, $post('18', 20)), $post('03', 9999)])['time']);
    }

    public function test_ideas_come_from_watched_shops_the_pos_and_tips_and_nothing_is_copied(): void
    {
        $sv = $this->service('iPhone 13', 'Battery', 4500);
        $fig = WatchShops::figures(['followers_count' => 5000, 'media' => ['data' => [['timestamp' => now()->subDays(3)->toIso8601String(), 'like_count' => 900, 'comments_count' => 3, 'permalink' => 'https://www.instagram.com/p/abc/', 'caption' => 'SECRET WORDS battery swap'], ['timestamp' => now()->subDays(5)->toIso8601String(), 'like_count' => 100, 'permalink' => 'javascript:alert(1)', 'caption' => 'Hello'], ['timestamp' => now()->subDays(6)->toIso8601String(), 'like_count' => 120, 'permalink' => 'https://www.instagram.com/p/def/', 'caption' => 'x']]]]);
        $this->assertSame(120, $fig['usual']); $this->assertSame('battery', $fig['best']['topic']); $this->assertStringNotContainsString('SECRET', json_encode($fig)); $this->assertStringNotContainsString('javascript', json_encode($fig));
        $w = DB::table('ra_watch_shops')->insertGetId(['name' => 'Northgate', 'town' => 'Leeds', 'instagram' => 'northgate', 'status' => 'kept', 'figures' => json_encode($fig), 'read_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $three = Ideas::three($this->shop); $this->assertCount(3, $three); $this->assertSame("seen:$w:battery", $three[0]['key']); $this->assertStringContainsString('£45', $three[0]['draft']['words']); $this->assertStringContainsString('900 likes', $three[0]['why']);
        $this->actingAs($this->owner)->get('/pos/marketing/ideas')->assertOk()->assertSee('Northgate')->assertSee('Use this idea?');
        $this->post('/pos/marketing/week/add', ['key' => "seen:$w:battery"])->assertRedirectContains('post='); $this->post('/pos/marketing/week/add', ['key' => "seen:$w:battery"]); $this->assertSame(1, DB::table('ra_week_posts')->where('from_key', "seen:$w:battery")->count());
        $this->post('/pos/marketing/week/add', ['key' => 'repair:999999'])->assertSessionHasErrors(); $key = Ideas::three($this->shop)[0]['key']; $this->post('/pos/marketing/ideas/pass', ['key' => $key])->assertRedirect(); $this->assertNotContains($key, array_column(Ideas::three($this->shop), 'key'));
        $this->travel(31)->days(); $this->assertNull(WatchShops::list($this->shop)->first()->figures); WatchShops::readDue(); $this->assertNull(DB::table('ra_watch_shops')->find($w)->figures);
    }

    public function test_links_are_read_strictly(): void
    {
        foreach (['https://www.instagram.com/Fone.Corner/?hl=en' => ['instagram', 'fone.corner'], 'tiktok.com/@fonecorner' => ['tiktok', 'fonecorner'], 'facebook.com/FoneCorner' => ['facebook', 'fonecorner'], 'https://m.facebook.com/profile.php?id=100064111222333' => ['facebook', '100064111222333'], 'https://www.facebook.com/people/Fone-Corner/100064111222333/' => ['facebook', '100064111222333'], 'https://fonecorner.example.com/about' => ['website', 'https://fonecorner.example.com']] as $in => $out) $this->assertSame($out, WatchShops::link($in), $in);
        foreach (['https://www.instagram.com/p/abc/', 'https://facebook.com/groups/1', 'https://localhost/x', 'http://127.0.0.1/', 'javascript:alert(1)', 'hello there'] as $bad) { try { WatchShops::link($bad); $this->fail($bad); } catch (\Illuminate\Validation\ValidationException) { $this->addToAssertionCount(1); } }
    }

    public function test_a_shop_changes_only_its_own_list(): void
    {
        $shared = DB::table('ra_watch_shops')->insertGetId(['name' => 'Northgate', 'instagram' => 'northgate', 'status' => 'kept', 'created_at' => now(), 'updated_at' => now()]); DB::table('ra_watch_shops')->insert(['name' => 'Waiting', 'instagram' => 'waiting', 'status' => 'new', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->post('/pos/marketing/shops', ['link' => 'instagram.com/millane'])->assertRedirect(); $mine = (int) DB::table('ra_watch_shops')->where('ra_shop_id', $this->shop)->value('id');
        $this->get('/pos/marketing/shops')->assertOk()->assertSee('Millane')->assertSee('Northgate')->assertDontSee('Waiting'); $this->post("/pos/marketing/shops/$mine", ['do' => 'link', 'link' => 'tiktok.com/@millane'])->assertSessionHasNoErrors(); $this->get("/pos/marketing/shops?shop=$mine&on=tiktok")->assertSee('tiktok-embed'); $this->get("/pos/marketing/shops?shop=$mine")->assertDontSee('embed.js');
        $this->post("/pos/marketing/shops/$shared", ['do' => 'link', 'link' => 'tiktok.com/@other1'])->assertNotFound();
        [$s2, $b2] = $this->shop('Other', 'other'); $o2 = $this->user('owner', 'Olga Two', $s2, $b2); $this->actingAs($o2)->post("/pos/marketing/shops/$mine", ['do' => 'remove']); $this->assertNotNull(DB::table('ra_watch_shops')->find($mine)); $this->get('/pos/marketing/shops')->assertDontSee('Millane');
        $this->actingAs($this->owner)->post("/pos/marketing/shops/$shared", ['do' => 'remove']); $this->assertNull(WatchShops::seen($this->shop, $shared)); $this->assertNotNull(WatchShops::seen($s2, $shared)); $this->post('/pos/marketing/shops', ['link' => 'instagram.com/northgate']); $this->assertNotNull(WatchShops::seen($this->shop, $shared));
    }

    public function test_messages_are_sorted_by_plain_rules(): void
    {
        foreach (['Can I bring my iPhone 13 in today? The screen is smashed.' => 'book', 'Is the iPhone 12 in your window still for sale?' => 'buy', 'How much for an S22 battery? I’m free tomorrow.' => 'book', 'How much for a Samsung tablet screen?' => 'price', 'Thanks!' => 'else', 'Where is my order' => 'else', 'No thanks, got it fixed elsewhere' => 'else', 'Do you have any iPhone 11 in stock' => 'buy'] as $said => $label) $this->assertSame($label, BuyerMessages::label($said)[0], $said);
        $this->service('iPhone 13', 'Screen replacement', 7900); $this->service('iPhone 13 Pro', 'Screen replacement', 12900); $this->service('Galaxy S22', 'Battery replacement', 4900); $this->service('Galaxy S22 Ultra', 'Battery replacement', 6900);
        $this->assertSame(7900, (int) BuyerMessages::service($this->shop, 'iphone 13 screen smashed')[0]->price_pence); $this->assertSame(12900, (int) BuyerMessages::service($this->shop, 'my 13 pro screen is cracked, iphone')[0]->price_pence); $this->assertSame(4900, (int) BuyerMessages::service($this->shop, 'S22 battery?')[0]->price_pence);
        foreach (['iphone 13 pro max screen', 'iphone 13', 'screen please', 'iphone 13 camera'] as $q) { [$s, $ask] = BuyerMessages::service($this->shop, $q); $this->assertNull($s, $q); $this->assertNotEmpty($ask); }
    }

    public function test_a_buyer_is_answered_and_booked_only_by_a_tap_and_the_job_is_linked(): void
    {
        $sv = $this->service('iPhone 13', 'Screen replacement', 7900); $t = BuyerMessages::receive($this->shop, 'facebook', 'message', 'p1', 'Priya S', 'Can I bring my iPhone 13 in today? The screen is smashed.', 'm1', now()->toImmutable()); BuyerMessages::receive($this->shop, 'facebook', 'message', 'p1', 'Priya S', 'Can I bring my iPhone 13 in today? The screen is smashed.', 'm1', now()->toImmutable());
        $this->assertSame(1, DB::table('ra_buyer_messages')->count()); $this->assertSame(1, BuyerMessages::waiting($this->owner));
        $this->actingAs($this->owner)->get('/pos/marketing/buyers')->assertOk()->assertSee('Priya')->assertSee('£79')->assertSee('Hi Priya, yes, we can help. An iPhone 13 screen repair is £79. Is 9:30 AM or 10 AM today better for you?')->assertSee('Reply by 9:00 AM tomorrow');
        $this->post("/pos/marketing/buyers/$t", ['do' => 'reply', 'reply' => 'Hello'])->assertSessionHasErrors('reply'); // no real Facebook connection: nothing is pretended
        $this->assertSame(0, DB::table('ra_buyer_messages')->where('direction', 'out')->count()); $this->get("/pos/marketing/buyers?who=$t&book=1")->assertOk()->assertSee('Yes, book it');
        $key = (string) \Str::uuid(); $d = ['key' => $key, 'service' => $sv, 'name' => 'Priya S', 'phone' => '07700900111', 'day' => '2026-12-28', 'time' => '15:30', 'branch' => $this->branch];
        $this->post("/pos/marketing/buyers/$t/book", $d)->assertSessionHasNoErrors()->assertRedirectContains('repairs'); $this->post("/pos/marketing/buyers/$t/book", $d)->assertRedirect(); $this->assertSame(1, DB::table('ra_repairs')->count());
        $r = DB::table('ra_repairs')->first(); $this->assertSame(7900, (int) $r->quote_pence); $c = DB::table('ra_repair_channels')->where('ra_repair_id', $r->id)->first(); $this->assertSame(['facebook', 'message'], [$c->channel, $c->how]);
        $this->assertCount(0, StaffReminders::waiting($this->shop, [$this->branch])); $this->assertSame(0, BuyerMessages::waiting($this->owner)); $this->travel(100)->days(); $this->assertSame(1, BuyerMessages::forget()); $this->assertSame(0, DB::table('ra_buyer_messages')->count());
    }

    public function test_moved_people_stay_put_and_late_replies_are_refused(): void
    {
        $t = BuyerMessages::receive($this->shop, 'instagram', 'message', 'p1', 'jordan_k7', 'How much for an iPhone 9 screen?', 'm1', now()->toImmutable()); $this->actingAs($this->manager)->post("/pos/marketing/buyers/$t", ['do' => 'move', 'label' => 'else'])->assertSessionHasNoErrors();
        $this->travel(1)->hours(); BuyerMessages::receive($this->shop, 'instagram', 'message', 'p1', 'jordan_k7', 'Can I book in?', 'm2', now()->toImmutable()); $this->assertSame('else', DB::table('ra_buyer_threads')->value('label'));
        $this->travel(25)->hours(); $this->get("/pos/marketing/buyers?who=$t")->assertSee('Too late to reply here'); $this->post("/pos/marketing/buyers/$t", ['do' => 'reply', 'reply' => 'Hi'])->assertSessionHasErrors('reply');
    }

    public function test_whatsapp_messages_come_in_and_leave_with_the_customer(): void
    {
        config(['ra_whatsapp.shop_numbers' => true]);
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Mo Ali', 'created_at' => now(), 'updated_at' => now()]); $n = DB::table('ra_whatsapp_messages');
        foreach ([[$this->shop, '+447700900123', $c], [$this->shop, '+447700900124', null]] as [$s, $ph, $cid]) (clone $n)->insert(['ra_shop_id' => $s, 'phone_e164' => $ph, 'ra_customer_id' => $cid, 'direction' => 'in', 'body' => 'Is the iPhone 12 in your window still for sale?', 'status' => 'received', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->get('/pos/marketing/buyers')->assertOk()->assertSee('Mo Ali')->assertSee('Wants to buy')->assertSee('+447700900124'); $this->assertSame(2, DB::table('ra_buyer_threads')->where('label', 'buy')->count());
        \App\Services\RaCustomerErasure::erase($this->shop, $c, $this->owner->id, 'REF-1', now()->toDateString()); $this->assertSame(['+447700900124'], DB::table('ra_buyer_threads')->pluck('person_key')->all());
    }

    public function test_super_admin_keeps_and_rejects_and_a_search_costs_nothing_while_off(): void
    {
        $sa = $this->user('super_admin', 'Sue Per', null, null); $u = '/admin/research/shops-to-watch'; $this->actingAs($sa)->get($u)->assertNotFound(); config(['ra_social_screens.watch_admin' => true, 'ra_platform_accounts.enabled' => true]); $this->actingAs($this->owner)->get($u)->assertForbidden();
        $this->actingAs($sa)->get($u)->assertOk()->assertSee('Off, no key yet')->assertSee('Example shop 3'); $this->post($u, ['name' => 'Rapid Cell', 'instagram' => 'instagram.com/rapidcell'])->assertSessionHasNoErrors(); $id = (int) DB::table('ra_watch_shops')->value('id');
        $this->assertNull(WatchShops::seen($this->shop, $id)); $this->post("$u/$id", ['do' => 'rejected'])->assertSessionHasErrors('reason'); $this->post("$u/$id", ['do' => 'kept']); $this->assertNotNull(WatchShops::seen($this->shop, $id));
        $this->post("$u/$id", ['do' => 'rejected', 'reason' => 'uk']); $this->assertNull(WatchShops::seen($this->shop, $id)); $this->post($u, ['instagram' => 'instagram.com/rapidcell'])->assertSessionHasErrors('instagram'); $this->get("$u?show=rejected")->assertSee('Not in the UK'); $this->assertStringContainsString('Not in the UK: 1', WatchShops::brief());
        $this->post("$u/settings", ['do' => 'looks', 'kind' => 'Phone shop', 'where' => 'Leeds', 'followers' => 2500, 'posts' => 1])->assertSessionHasNoErrors(); $this->assertSame(2500, WatchShops::settings()->looks_for['followers']);
        $this->post("$u/settings", ['do' => 'search', 'search_on' => 1, 'limit' => 5])->assertSessionHasErrors('search'); $this->assertSame(0, WatchShops::find());
        RaPlatformAccounts::save(WatchShops::SLOT, ['provider' => 'Any Co', 'address' => 'https://search.example.com/v1?q={q}', 'key_name' => 'X-Key', 'api_key' => 'top-secret-key'], $sa->id); $this->assertSame(0, WatchShops::find()); // a key alone switches nothing on
        $this->get($u)->assertOk()->assertDontSee('top-secret-key')->assertSee('Any Co'); Http::assertNothingSent(); $this->assertStringNotContainsString('top-secret', (string) DB::table('ra_platform_accounts')->value('secrets_encrypted')); $this->artisan('ra:shops-to-watch')->assertSuccessful();
    }

    public function test_the_weekly_reading_keeps_numbers_only(): void
    {
        DB::table('ra_research_connections')->insert(['ra_shop_id' => null, 'user_id' => $this->owner->id, 'provider' => 'meta', 'token_encrypted' => Crypt::encryptString('tok'), 'ig_business_id' => '99', 'account_name' => 'RA', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('ra_watch_shops')->insertGetId(['name' => 'N', 'instagram' => 'northgate', 'status' => 'kept', 'created_at' => now(), 'updated_at' => now()]); $two = DB::table('ra_watch_shops')->insertGetId(['name' => 'Mine', 'ra_shop_id' => $this->shop, 'instagram' => 'northgate', 'status' => 'kept', 'created_at' => now(), 'updated_at' => now()]);
        Http::fake(['*' => Http::response(['business_discovery' => ['followers_count' => 1310, 'media' => ['data' => [['timestamp' => now()->subDay()->toIso8601String(), 'like_count' => 71, 'caption' => 'Before and after, call Dave', 'permalink' => 'https://www.instagram.com/p/a/']]]]])]);
        $this->assertSame(1, WatchShops::readDue()['read']); $this->assertSame(0, WatchShops::readDue()['read']); Http::assertSentCount(1); foreach ([$id, $two] as $x) { $f = DB::table('ra_watch_shops')->find($x)->figures; $this->assertStringContainsString('1310', $f); $this->assertStringNotContainsString('Dave', $f); }
    }
}
