<?php

namespace Tests\Feature;

use App\Http\Controllers\RaSeoListingsController;
use App\Models\User;
use App\Services\RaSeoListings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaSeoListingsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $branch;
    private int $branch2;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix & Go Ltd', 'slug' => 'fixgo', 'contact_email' => 'f@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Town Centre', 'address' => '12 Market St', 'city' => 'Burnley',
            'postcode' => 'BB11 1AA', 'landline' => '01282 123456', 'mobile' => '07700 900123', 'is_active' => 1] + $now);
        $this->branch2 = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Retail Park', 'is_active' => 1] + $now);
    }

    private function user(string $role, ?int $shop = null): User
    {
        static $n = 0;
        $u = User::query()->forceCreate(['name' => ucfirst($role), 'email' => $role.(++$n).'@listings.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop ?? $this->shop]);
        if ($role === 'manager') DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    public function test_nap_comparison_ignores_formatting_but_catches_real_differences(): void
    {
        $nap = RaSeoListings::nap('Fix & Go Ltd', DB::table('ra_branches')->find($this->branch));
        $same = (object) ['listed_name' => 'FIX AND GO', 'listed_address' => '12 Market Street, Burnley', 'listed_postcode' => 'bb111aa', 'listed_phone' => '+44 7700 900123'];
        $this->assertSame([], RaSeoListings::compare($nap, $same));
        $wrong = (object) ['listed_name' => 'Fix and Go Phones', 'listed_address' => '14 Market Street', 'listed_postcode' => 'BB11 1AB', 'listed_phone' => '01282 999999'];
        $issues = RaSeoListings::compare($nap, $wrong);
        $this->assertCount(4, $issues);
        $this->assertStringStartsWith('Name differs', $issues[0]);
        $this->assertSame(['Name not recorded.', 'Address not recorded.', 'Postcode not recorded.', 'Phone not recorded.'],
            RaSeoListings::compare($nap, (object) ['listed_name' => null, 'listed_address' => '', 'listed_postcode' => null, 'listed_phone' => null]));
    }

    public function test_services_are_grouped_with_from_prices(): void
    {
        $items = [
            ['channel' => 'repair', 'name' => 'iPhone 15', 'brand' => 'Apple', 'services' => [['Screen Repair', 89, 'wrench'], ['Battery', 59, 'wrench']]],
            ['channel' => 'repair', 'name' => 'Galaxy S24', 'brand' => 'Samsung', 'services' => [['screen repair', 79, 'wrench'], ['Free check', 0, 'wrench']]],
            ['channel' => 'buy', 'name' => 'Phone', 'price' => 100, 'stock' => 1],
        ];
        $s = RaSeoListings::services($items, 'Fix & Go');
        $this->assertSame(['Screen Repair', 'Battery'], array_column($s, 'name'));
        $this->assertSame(79.0, $s[0]['from']);
        $this->assertSame(2, $s[0]['models']);
        $this->assertStringContainsString('Prices from £79 at Fix & Go', $s[0]['description']);
        $this->assertLessThanOrEqual(300, mb_strlen($s[0]['description']));
        $this->assertSame("'=HYPERLINK(1)", RaSeoListingsController::cell('=HYPERLINK(1)'));
        $this->assertSame('Screen', RaSeoListingsController::cell('Screen'));
    }

    public function test_listings_screen_records_and_flags_mismatches(): void
    {
        $owner = $this->user('owner');
        $this->actingAs($owner)->get('/pos/seo/listings')->assertOk()->assertSee('Apple Business Connect')->assertSee('Use exactly:');
        $this->post('/pos/seo/listings', ['kind' => 'directory', 'branch_id' => $this->branch, 'name' => 'Yell', 'status' => 'live', 'url' => 'https://www.yell.com/biz/x',
            'listed_name' => 'Fix & Go', 'listed_address' => '12 Market Rd', 'listed_postcode' => 'BB11 1AA', 'listed_phone' => '01282 123456'])->assertRedirect();
        $this->get('/pos/seo/listings?branch='.$this->branch)->assertSee('Address differs')->assertSee('1 with details that don')->assertSee('Remove Yell record');
        $id = DB::table('ra_seo_listings')->value('id');
        $this->post('/pos/seo/listings', ['id' => $id, 'kind' => 'directory', 'branch_id' => $this->branch, 'name' => 'Yell', 'status' => 'live', 'listed_name' => 'Fix & Go',
            'listed_address' => '12 Market Street', 'listed_postcode' => 'BB11 1AA', 'listed_phone' => '01282 123456'])->assertRedirect();
        $this->get('/pos/seo/listings?branch='.$this->branch)->assertDontSee('Address differs');
        $this->assertSame(1, DB::table('ra_seo_listings')->count());
        $this->post('/pos/seo/listings', ['kind' => 'backlink', 'name' => 'Burnley FC Juniors', 'url' => 'javascript:alert(1)', 'status' => 'live'])->assertSessionHasErrors('url');
        $this->post('/pos/seo/listings', ['kind' => 'backlink', 'name' => 'Burnley FC Juniors', 'url' => 'https://club.example/sponsors', 'status' => 'live'])->assertRedirect();
        $this->get('/pos/seo/listings')->assertSee('Burnley FC Juniors');
    }

    public function test_managers_stay_in_their_branch_and_cannot_remove(): void
    {
        $owner = $this->user('owner');
        $this->actingAs($owner)->post('/pos/seo/listings', ['kind' => 'directory', 'branch_id' => $this->branch2, 'name' => 'Yell', 'status' => 'submitted'])->assertRedirect();
        $this->post('/pos/seo/listings', ['kind' => 'backlink', 'name' => 'Owner link', 'status' => 'live'])->assertRedirect();
        $ownerRow = DB::table('ra_seo_listings')->where('kind', 'directory')->value('id');
        $ownerLink = DB::table('ra_seo_listings')->where('kind', 'backlink')->value('id');
        $manager = $this->user('manager');
        $this->actingAs($manager)->get('/pos/seo/listings?branch='.$this->branch2)->assertForbidden();
        $this->post('/pos/seo/listings', ['kind' => 'directory', 'branch_id' => $this->branch2, 'name' => 'Bing Places', 'status' => 'todo'])->assertForbidden();
        $this->post('/pos/seo/listings', ['id' => $ownerRow, 'kind' => 'directory', 'branch_id' => $this->branch, 'name' => 'Yell', 'status' => 'live'])->assertNotFound();
        $this->post('/pos/seo/listings', ['id' => $ownerLink, 'kind' => 'backlink', 'name' => 'Changed', 'status' => 'live'])->assertNotFound();
        $this->post('/pos/seo/listings/'.$ownerRow.'/remove')->assertForbidden();
        $rival = $this->user('owner', DB::table('ra_shops')->insertGetId(['name' => 'Rival', 'slug' => 'rival', 'contact_email' => 'r@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]));
        DB::table('ra_branches')->insert(['ra_shop_id' => $rival->ra_shop_id, 'name' => 'R', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($rival)->post('/pos/seo/listings/'.$ownerRow.'/remove')->assertNotFound();
        $this->actingAs($rival)->get('/pos/seo/listings')->assertOk()->assertDontSee('Owner link');
        $this->actingAs($this->user('cashier'))->get('/pos/seo/listings')->assertForbidden();
        $this->assertSame(2, DB::table('ra_seo_listings')->count());
    }
}
