<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\RaSellerIds as S;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Tests\TestCase;

class RaSellerIdsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private int $buy; private User $owner; private User $manager; private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['ra_identity.mfa_enforce' => false]);
        [$this->shop, $this->branch, $this->owner, $this->manager, $this->customer, $this->buy] = $this->make('Sample Phones');
        config(['ra_seller_id.shops' => (string) $this->shop]);
    }

    private function make(string $name): array
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = (int) RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved'])->id;
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $u = fn ($role) => $this->user($role, $shop);
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Sample Seller'] + $now);
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => 'iPhone 13', 'sku' => 'S'.$shop, 'category' => 'Devices', 'price_pence' => 1, 'cost_pence' => 0, 'serialized' => 1, 'is_active' => 1] + $now);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $p, 'channel' => 'buy', 'brand' => 'Apple'] + $now);
        $owner = $u('owner');
        $this->actingAs($owner)->post('/pos/catalog/buy-intakes', ['product_id' => $p, 'branch_id' => $branch, 'customer_id' => $c, 'serial' => 'SN-'.$shop, 'acquisition_price' => '100', 'payment_method' => 'cash', 'seller_ownership_declared' => 1, 'seller_declaration_reference' => 'DECL-1234'])->assertRedirect()->assertSessionHasNoErrors();
        return [$shop, $branch, $owner, $u('manager'), $c, (int) DB::table('ra_catalog_buy_intakes')->where('ra_shop_id', $shop)->value('id')];
    }

    private function user(string $role, int $shop): User
    {
        return User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role-$shop-".uniqid().'@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
    }

    private function at(string $more = '', ?int $buy = null): string { return '/pos/bought-devices/'.($buy ?? $this->buy).'/seller'.$more; }
    private function pic(): UploadedFile { return UploadedFile::fake()->image('id.jpg', 2600, 1500); }
    private function row(): object { return S::row($this->shop, $this->buy); }
    private function files(): int { return count(Storage::disk('local')->allFiles('ra_seller_ids')); }
    private function sign(): string { $i = imagecreatetruecolor(60, 30); ob_start(); imagepng($i); return 'data:image/png;base64,'.base64_encode(ob_get_clean()); }

    private function filled(): void
    {
        $this->actingAs($this->owner)->postJson($this->at('/told'), ['signature' => $this->sign()])->assertOk();
        foreach (['id', 'person'] as $k) $this->postJson($this->at("/$k"), ['picture' => $this->pic()])->assertOk();
    }

    public function test_it_is_off_unless_the_shop_is_named_and_only_owner_and_managers_get_in(): void
    {
        $this->actingAs($this->owner)->get($this->at())->assertOk()->assertSee('Tell the seller first')->assertSee('Sample Phones would like to keep a picture of your ID')->assertSee('deleted after 2 years');
        $this->actingAs($this->owner)->get('/pos/catalog?tab=intakes')->assertOk()->assertSee('<th>Seller ID</th>', false);
        foreach (['cashier', 'technician'] as $role) $this->actingAs($this->user($role, $this->shop))->get($this->at())->assertForbidden();
        [, , $other] = $this->make('Other Phones');
        config(['ra_seller_id.shops' => 'all']);
        foreach (['', '/id', '/state'] as $p) $this->actingAs($other)->get($this->at($p))->assertNotFound();
        $this->actingAs($other)->postJson($this->at('/link'))->assertNotFound();
        config(['ra_seller_id.shops' => '0']);
        $this->actingAs($this->owner)->get($this->at())->assertNotFound();
        $this->get('/pos/bought-devices/seller-id-settings')->assertNotFound();
        $this->get('/pos/catalog?tab=intakes')->assertOk()->assertDontSee('<th>Seller ID</th>', false);
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->get($this->at())->assertRedirect();
    }

    public function test_buying_a_device_works_without_it_and_offers_it_after(): void
    {
        $this->assertSame(0, DB::table('ra_seller_ids')->count());
        $p = DB::table('ra_products')->where('ra_shop_id', $this->shop)->value('id');
        $this->actingAs($this->owner)->followingRedirects()->post('/pos/catalog/buy-intakes', ['product_id' => $p, 'branch_id' => $this->branch, 'customer_id' => $this->customer, 'serial' => 'SN-NEXT', 'acquisition_price' => '90', 'payment_method' => 'cash', 'seller_ownership_declared' => 1, 'seller_declaration_reference' => 'DECL-1234'])
            ->assertOk()->assertSee('Add the seller', false)->assertSee($this->at('', DB::table('ra_catalog_buy_intakes')->max('id')), false);
    }

    public function test_nothing_is_stored_before_the_seller_is_told_and_what_is_stored_is_encrypted(): void
    {
        $this->actingAs($this->owner)->postJson($this->at('/id'), ['picture' => $this->pic()])->assertStatus(422);
        $this->postJson($this->at('/told'), [])->assertStatus(422);
        $this->postJson($this->at('/told'), ['signature' => 'data:image/png;base64,'.base64_encode('not a picture')])->assertStatus(422);
        $this->assertSame(0, $this->files());
        $this->filled();
        $this->assertSame(3, $this->files());
        $r = $this->row();
        $this->assertSame('signed', $r->notice_how);
        $this->assertStringContainsString('deleted after 2 years', $r->notice_text);
        $this->assertTrue(now()->addMonths(24)->diffInMinutes($r->keep_until, true) < 2);
        foreach (Storage::disk('local')->allFiles('ra_seller_ids') as $f) $this->assertFalse(@getimagesizefromstring(Storage::disk('local')->get($f)));
        $this->postJson($this->at('/id'), ['picture' => UploadedFile::fake()->create('id.pdf', 20, 'application/pdf')])->assertStatus(422);
        $this->postJson($this->at('/id'), ['picture' => $this->pic()])->assertOk(); // taken again: the old one goes
        $this->assertSame(3, $this->files());
        $this->post($this->at('/signature'))->assertStatus(405);
    }

    public function test_opening_is_recorded_and_a_picture_is_never_kept_by_the_browser(): void
    {
        $this->filled();
        $this->actingAs($this->manager)->get($this->at('/id'))->assertNotFound(); // not on this branch
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->manager->id]);
        $res = $this->get($this->at('/id'));
        $res->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertSame(1800, getimagesizefromstring($res->getContent())[0]);
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'seller_id.opened')->where('actor_id', $this->manager->id)->count());
        $this->actingAs($this->owner)->get($this->at())->assertOk()->assertSee('Opened by: Manager')->assertSee('See the signature');
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'seller_id.opened')->count());
    }

    public function test_the_phone_can_add_but_never_look_and_its_link_runs_out(): void
    {
        $url = $this->actingAs($this->owner)->postJson($this->at('/link'))->assertOk()->json('url');
        $path = parse_url($url, PHP_URL_PATH);
        $this->app['auth']->forgetGuards(); $this->flushSession();
        $this->get($path)->assertOk()->assertSee('Tell the seller first')->assertDontSee('Sample Seller')->assertDontSee('iPhone 13');
        $this->postJson("$path/id", ['picture' => $this->pic()])->assertStatus(422);
        $this->postJson("$path/told", ['ok' => true])->assertOk();
        $this->postJson("$path/person", ['picture' => $this->pic()])->assertOk();
        $this->assertContains($this->get("$path/person")->status(), [404, 405]);
        $this->assertSame((int) $this->owner->id, (int) $this->row()->added_by);
        $this->actingAs($this->owner)->getJson($this->at('/state'))->assertOk()->assertJson(['told' => true, 'opened' => true, 'id' => null, 'expired' => false]);
        $this->travel(16)->minutes();
        $this->get($path)->assertStatus(410)->assertSee('This link has run out');
        $this->postJson("$path/id", ['picture' => $this->pic()])->assertStatus(410);
        $new = parse_url($this->postJson($this->at('/link'))->json('url'), PHP_URL_PATH);
        config(['ra_seller_id.shops' => '0']);
        $this->get($new)->assertStatus(410);
        $this->get('/pos/seller-photo/'.str_repeat('a', 40))->assertStatus(410);
    }

    public function test_they_go_by_themselves_when_the_time_is_up_even_with_the_feature_off(): void
    {
        $this->filled();
        config(['ra_seller_id.shops' => '0']);
        $this->travel(23)->months();
        $this->artisan('ra:seller-ids-tidy')->assertSuccessful();
        $this->assertSame(3, $this->files());
        $this->travel(32)->days();
        $this->artisan('ra:seller-ids-tidy')->expectsOutput('Seller records deleted: 1')->assertSuccessful();
        $this->assertSame(0, $this->files());
        $r = $this->row();
        $this->assertNull($r->id_file); $this->assertNull($r->notice_text); $this->assertSame('Time was up', $r->deleted_why);
        $this->assertSame(1, DB::table('ra_catalog_buy_intakes')->where('id', $this->buy)->count());
    }

    public function test_the_owner_sets_the_time_and_a_shorter_one_asks_first(): void
    {
        $this->filled();
        $set = '/pos/bought-devices/seller-id-settings';
        $this->actingAs($this->manager)->get($set)->assertForbidden();
        $this->actingAs($this->owner)->get($set)->assertOk()->assertSee('2 years');
        $this->post($set, ['months' => 7])->assertSessionHasErrors('months');
        $until = $this->row()->keep_until;
        $this->post($set, ['months' => 60])->assertSessionHas('message');
        $this->assertSame($until, $this->row()->keep_until); // this seller was told two years
        $this->travel(4)->months();
        $this->post($set, ['months' => 3])->assertSessionHas('seller_ask');
        $this->assertSame(60, S::months($this->shop));
        $this->get($set)->assertSee('1 seller will be deleted');
        $this->post($set, ['months' => 3, 'sure' => 1])->assertSessionHas('message');
        $this->assertSame(1, S::tidy());
        $this->assertSame(0, $this->files());
    }

    public function test_deleting_by_hand_and_erasing_the_customer_remove_the_files(): void
    {
        $this->filled();
        $this->actingAs($this->owner)->delete($this->at())->assertRedirect();
        $this->assertSame(0, $this->files());
        $this->get($this->at())->assertOk()->assertSee('were deleted on')->assertSee('Tell the seller first');
        $this->filled();
        $this->assertSame(1, S::wipeForCustomer($this->shop, $this->customer, (int) $this->owner->id));
        $this->assertSame(0, $this->files());
        $this->assertSame('Customer data erased', $this->row()->deleted_why);
    }
}
