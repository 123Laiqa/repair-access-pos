<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\AgentPro\EvaVoice;
use App\Services\Marketing\Social\FacebookSell;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http, Storage};
use Tests\TestCase;

/** Sell on Facebook: written from the shop's own stock, posted by the person, and nothing that reaches Facebook. */
class RaFacebookSellTest extends TestCase
{
    use RefreshDatabase;

    private User $a; private int $shop; private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); Storage::fake('local'); $this->a = $this->person('owner', 'owner'); $this->shop = (int) $this->a->ra_shop_id; $all = (string) $this->shop;
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Main', 'city' => 'Bolton', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        config(['ra_marketing.enabled' => true, 'ra_marketing.screens' => 'all', 'ra_social_screens.shops' => 'all', 'ra_facebook_sell.shops' => $all, 'ra_agent_pro.enabled' => true, 'ra_platform_accounts.enabled' => true, 'ra_agent_pro.voice_shops' => $all, 'ra_support_chat.enabled' => true, 'ra_agent_chat.shops' => $all, 'ra_eva_hands.shops' => $all]);
    }

    private function person(string $n, string $role, ?int $shop = null): User
    {
        $shop ??= RaShop::create(['name' => "Sample $n", 'slug' => "fs-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::forceCreate(['name' => "Sample $n", 'email' => "$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function phone(string $name, int $pence, array $d = [], int $stock = 1): int
    {
        $n = ['created_at' => now(), 'updated_at' => now()]; $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => 'S'.crc32($name), 'name' => $name, 'price_pence' => $pence, 'cost_pence' => 12345, 'serialized' => 1, 'is_active' => 1] + $n);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $id, 'quantity' => $stock] + $n);
        if ($d) DB::table('ra_catalog_product_details')->insert($d + ['ra_shop_id' => $this->shop, 'product_id' => $id, 'channel' => 'retail'] + $n);
        return $id;
    }

    private function eva(array $d) { return $this->actingAs($this->a)->postJson('/pos/marketing/sell/eva', $d); }

    public function test_off_by_default_and_closed_to_other_staff_and_other_shops(): void
    {
        $this->assertSame('0', (string) (require base_path('config/ra_facebook_sell.php'))['shops']);
        $id = FacebookSell::write($this->a, $this->phone('iPhone 13', 27900))->id;
        $this->actingAs($this->person('till', 'cashier', $this->shop))->get('/pos/marketing/sell')->assertForbidden();
        $other = $this->person('other', 'owner'); config(['ra_facebook_sell.shops' => 'all']);
        $this->actingAs($other)->get("/pos/marketing/sell/$id")->assertNotFound(); $this->post("/pos/marketing/sell/$id", ['do' => 'listed'])->assertNotFound(); $this->post("/pos/marketing/sell/$id/photos")->assertNotFound();
        $this->post('/pos/marketing/sell', ['phone' => DB::table('ra_products')->value('id')])->assertSessionHasErrors('phone');
        config(['ra_facebook_sell.shops' => '0']); $this->actingAs($this->a)->get('/pos/marketing/sell')->assertNotFound(); $this->eva(['phone' => 'iPhone 13'])->assertNotFound();
        $this->get('/pos/marketing/summary')->assertOk()->assertDontSee('Sell on Facebook'); $this->assertStringNotContainsString('facebook_listing', json_encode(EvaVoice::setup($this->a, 'x', 'live')));
    }

    public function test_the_listing_says_only_what_the_pos_holds(): void
    {
        $p = $this->phone('iPhone 13 IMEI 356789012345678', 27900, ['condition' => 'Very good', 'colour' => 'Blue', 'storage_gb' => 128]); $this->phone('Galaxy S22', 20000, [], 0); $this->phone('No price', 0);
        $this->actingAs($this->a)->get('/pos/marketing/sell')->assertOk()->assertSee('iPhone 13')->assertDontSee('356789012345678')->assertDontSee('Galaxy S22')->assertDontSee('No price');
        $this->post('/pos/marketing/sell', ['phone' => $p])->assertRedirect(); $this->post('/pos/marketing/sell', ['phone' => $p]); $this->assertDatabaseCount('ra_facebook_listings', 1);
        $l = DB::table('ra_facebook_listings')->first(); $this->assertSame('iPhone 13 128GB Blue', $l->title); $this->assertSame(27900, (int) $l->price_pence); $this->assertSame('good', $l->condition); $this->assertNotNull($l->page_at); $this->assertNull($l->listed_at);
        $this->assertStringContainsString('Condition: very good.', $l->words); $this->assertStringContainsString('Bolton', $l->words); foreach (['356789', '123.45', 'battery', 'warranty'] as $no) $this->assertStringNotContainsStringIgnoringCase($no, $l->words);
        $this->get("/pos/marketing/sell/$l->id")->assertOk()->assertSee('£279')->assertSee('pretend Page')->assertSee('facebook.com/marketplace/create', false)->assertSee('noopener noreferrer', false);
        // A new price is shown, never slipped in; writing it again takes it. A sold phone says so.
        DB::table('ra_products')->where('id', $p)->update(['price_pence' => 25900]); $this->get("/pos/marketing/sell/$l->id")->assertSee('is now £259'); $this->post('/pos/marketing/sell', ['phone' => $p, 'again' => 1]); $this->get("/pos/marketing/sell/$l->id")->assertDontSee('is now');
        $this->post("/pos/marketing/sell/$l->id", ['do' => 'listed'])->assertRedirect(); DB::table('ra_stocks')->update(['quantity' => 0]); $this->get("/pos/marketing/sell/$l->id")->assertSee('Take it off Facebook'); $this->get('/pos/marketing/sell')->assertSee('take it off Facebook');
        $this->assertSame(0, DB::table('ra_social_posts')->count());
    }

    public function test_words_and_photos_are_the_persons_own(): void
    {
        $id = FacebookSell::write($this->a, $this->phone('Pixel 7', 19900))->id; $u = "/pos/marketing/sell/$id"; $this->actingAs($this->a);
        $this->post($u, ['title' => '', 'words' => 'x'])->assertSessionHasErrors('title'); $this->post($u, ['title' => 'Pixel 7', 'words' => 'x', 'condition' => 'mint'])->assertSessionHasErrors('condition');
        $this->post($u, ['title' => 'Google Pixel 7', 'words' => 'Unlocked <b>', 'condition' => 'fair'])->assertSessionHasNoErrors(); $this->get($u)->assertSee('Unlocked &lt;b&gt;', false);
        $this->post("$u/photos", ['photos' => [UploadedFile::fake()->create('x.pdf', 5)]])->assertSessionHasErrors();
        $this->post("$u/photos", ['photos' => [UploadedFile::fake()->image('a.jpg', 300, 300), UploadedFile::fake()->image('b.png', 300, 300)]])->assertSessionHasNoErrors();
        [$one, $two] = FacebookSell::find($this->shop, $id)->photos; $this->get("$u/photos/$one")->assertOk()->assertHeader('Content-Type', 'image/jpeg'); $this->assertStringContainsString('attachment', $this->get("$u/photos/$one?save=1")->headers->get('Content-Disposition'));
        $this->post("$u/photos/$one/off")->assertRedirect(); $this->get("$u/photos/$one")->assertNotFound(); $this->assertSame([$two], FacebookSell::find($this->shop, $id)->photos);
        $this->post("$u/photos", ['photos' => array_map(fn ($i) => UploadedFile::fake()->image("$i.jpg", 20, 20), range(1, 10))])->assertSessionHasErrors('photos');
        $this->post($u, ['do' => 'page_off']); $this->get($u)->assertSee('on the Page.')->assertSee('Put it on the Page');
    }

    public function test_eva_writes_it_from_what_was_said_and_asks_when_unsure(): void
    {
        $a = $this->phone('iPhone 13', 27900, ['colour' => 'Blue', 'storage_gb' => 128]); $this->phone('iPhone 13 Pro', 38900); $this->phone('iPhone 14', 35000, ['colour' => 'Black']); $this->phone('iPhone 14 256GB', 39900);
        $this->eva(['phone' => 'iPhone 15'])->assertOk()->assertJsonStructure(['error']); $this->eva(['phone' => 'the iPhone 14'])->assertOk()->assertJsonCount(2, 'phones')->assertJsonMissingPath('url'); $this->assertDatabaseCount('ra_facebook_listings', 0);
        $r = $this->eva(['phone' => 'my iPhone 13', 'extra' => 'battery health 89%, unlocked'])->assertOk(); $l = DB::table('ra_facebook_listings')->first(); $this->assertSame($a, (int) $l->ra_product_id);
        $this->assertStringContainsString('Battery health 89%, unlocked.', $l->words); $this->assertStringContainsString('not on Facebook', $r['result']); $this->assertSame("/pos/marketing/sell/$l->id", $r['url']); $this->assertStringNotContainsString('123', $r['result'].'');
        $this->post("/pos/marketing/sell/$l->id", ['title' => 'Mine', 'words' => 'My words']); $this->eva(['phone' => 'iPhone 13 128 GB', 'extra' => 'with a charger'])->assertOk(); $this->assertSame("My words\nWith a charger.", DB::table('ra_facebook_listings')->value('words'));
        $set = json_encode(EvaVoice::setup($this->a, 'x', 'live')); $this->assertStringContainsString('facebook_listing', $set); $this->assertStringContainsString('Selling a phone on Facebook', $set);
    }
}
