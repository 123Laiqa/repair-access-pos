<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\StorefrontCatalogue;
use App\Services\StorefrontRequests;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StorefrontMultiShopTest extends TestCase
{
    use RefreshDatabase;

    private array $a;
    private array $b;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        StorefrontTenant::reset();
        $this->a = $this->shop('alpha', ['Main Street', 'Second Branch']);
        $this->b = $this->shop('beta', ['Only Branch']);
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        parent::tearDown();
    }

    private function shop(string $slug, array $branchNames): array
    {
        $shop = RaShop::create(['name' => ucfirst($slug).' Phones', 'slug' => $slug, 'contact_email' => "$slug@example.test", 'status' => 'approved']);
        $branches = [];
        foreach ($branchNames as $name) {
            $branches[] = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop->id, 'name' => $name, 'address' => "1 $name", 'postcode' => 'AB1 2CD',
                'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $category = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Cables', 'channel' => 'accessories',
            'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop->id, 'sku' => "CAB-$slug", 'name' => ucfirst($slug).' Cable',
            'price_pence' => 900, 'publish_website' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop->id, 'product_id' => $product, 'channel' => 'accessories',
            'category_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop->id, 'ra_branch_id' => $branches[0], 'ra_product_id' => $product,
            'quantity' => 4, 'created_at' => now(), 'updated_at' => now()]);
        $owner = User::create(['name' => 'Owner', 'email' => "owner-$slug@example.test", 'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $shop->id, 'domain' => "$slug.example.test", 'created_at' => now(), 'updated_at' => now()]);
        return ['shop' => $shop, 'branches' => $branches, 'product' => $product, 'owner' => $owner];
    }

    private function buy(array $s): array
    {
        return ['key' => (string) Str::uuid(), 'type' => 'buy', 'name' => 'Sam Buyer', 'email' => 'sam@example.test', 'phone' => '07700 900123',
            'terms' => '1', 'method' => 'store', 'total' => 900, 'items' => [['id' => 'stock-'.$s['product'], 'qty' => 1, 'price' => 900]]];
    }

    public function test_domain_selects_the_shop_and_its_catalogue(): void
    {
        $this->assertTrue(StorefrontTenant::resolveHost('alpha.example.test'));
        $this->assertSame($this->a['shop']->id, StorefrontTenant::shop());
        $ids = collect(StorefrontCatalogue::items())->pluck('id');
        $this->assertTrue($ids->contains('stock-'.$this->a['product']));
        $this->assertFalse($ids->contains('stock-'.$this->b['product']));

        $this->assertTrue(StorefrontTenant::resolveHost('WWW.Beta.Example.Test:443'));
        $this->assertSame($this->b['shop']->id, StorefrontTenant::shop());
        $this->assertSame(['stock-'.$this->b['product']], collect(StorefrontCatalogue::items())->pluck('id')->all());
    }

    public function test_unknown_domains_are_refused_and_the_pilot_host_uses_the_fallback_shop(): void
    {
        $this->assertFalse(StorefrontTenant::resolveHost('random.example.test'));
        config(['ra_storefront.fallback_hosts' => ['pilot.example.test'], 'ra_storefront.fallback_shop' => $this->b['shop']->id,
            'ra_storefront.fallback_branch' => $this->b['branches'][0]]);
        $this->assertTrue(StorefrontTenant::resolveHost('pilot.example.test'));
        $this->assertSame($this->b['shop']->id, StorefrontTenant::shop());
    }

    public function test_public_profile_lists_the_shop_and_its_branches(): void
    {
        StorefrontTenant::resolveHost('alpha.example.test');
        $profile = StorefrontTenant::publicProfile();
        $this->assertSame('Alpha Phones', $profile['name']);
        $this->assertSame($this->a['branches'][0], $profile['mainBranchId']);
        $this->assertSame(['Main Street', 'Second Branch'], array_column($profile['branches'], 'name'));
    }

    public function test_orders_are_recorded_for_the_domains_shop_and_main_branch(): void
    {
        StorefrontTenant::resolveHost('alpha.example.test');
        $result = StorefrontRequests::submit($this->buy($this->a) + ['branch' => $this->a['branches'][1]]);
        $row = StorefrontRequests::table()->where('reference', $result['ref'])->first();
        $this->assertSame($this->a['shop']->id, (int) $row->ra_shop_id);
        $this->assertSame($this->a['branches'][0], (int) $row->ra_branch_id);
        $this->assertSame(3, (int) DB::table('ra_stocks')->where('ra_product_id', $this->a['product'])->value('quantity'));
    }

    public function test_one_shops_website_cannot_order_another_shops_products(): void
    {
        StorefrontTenant::resolveHost('alpha.example.test');
        $this->expectException(ValidationException::class);
        StorefrontRequests::submit($this->buy($this->b));
    }

    public function test_main_branch_can_be_chosen_per_domain(): void
    {
        DB::table('ra_storefront_domains')->where('domain', 'alpha.example.test')->update(['default_branch_id' => $this->a['branches'][1]]);
        StorefrontTenant::resolveHost('alpha.example.test');
        $this->assertSame($this->a['branches'][1], StorefrontTenant::branch());
    }

    public function test_owner_can_add_change_and_remove_a_domain(): void
    {
        $owner = $this->a['owner'];
        $this->actingAs($owner)->post(route('ra.website.domains.store'), ['domain' => 'https://WWW.Alpha-Shop.co.uk/', 'default_branch_id' => $this->a['branches'][1]])
            ->assertRedirect();
        $row = DB::table('ra_storefront_domains')->where('domain', 'alpha-shop.co.uk')->first();
        $this->assertNotNull($row);
        $this->assertSame($this->a['branches'][1], (int) $row->default_branch_id);

        $this->actingAs($owner)->post(route('ra.website.domains.update', $row->id), ['default_branch_id' => $this->a['branches'][0]])->assertRedirect();
        $this->assertSame($this->a['branches'][0], (int) DB::table('ra_storefront_domains')->where('id', $row->id)->value('default_branch_id'));

        $this->actingAs($owner)->get(route('ra.website.domains'))->assertOk()->assertSee('alpha-shop.co.uk');
        $this->actingAs($owner)->post(route('ra.website.domains.destroy', $row->id))->assertRedirect();
        $this->assertFalse(DB::table('ra_storefront_domains')->where('id', $row->id)->exists());
    }

    public function test_domains_are_unique_validated_and_owner_only(): void
    {
        $this->actingAs($this->a['owner'])->post(route('ra.website.domains.store'), ['domain' => 'beta.example.test'])->assertSessionHasErrors('domain');
        $this->actingAs($this->a['owner'])->post(route('ra.website.domains.store'), ['domain' => 'not a domain'])->assertSessionHasErrors('domain');
        $this->actingAs($this->a['owner'])->post(route('ra.website.domains.store'), ['domain' => 'x.example.test', 'default_branch_id' => $this->b['branches'][0]])
            ->assertSessionHasErrors('default_branch_id');

        $cashier = User::create(['name' => 'Cashier', 'email' => 'cashier-alpha@example.test', 'password' => 'example-secure-password-1234',
            'ra_shop_id' => $this->a['shop']->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->actingAs($cashier)->get(route('ra.website.domains'))->assertForbidden();

        $betaDomain = DB::table('ra_storefront_domains')->where('domain', 'beta.example.test')->value('id');
        $this->actingAs($this->a['owner'])->post(route('ra.website.domains.destroy', $betaDomain))->assertNotFound();
    }

    public function test_website_name_can_differ_from_the_legal_shop_name(): void
    {
        DB::table('ra_storefront_domains')->where('domain', 'alpha.example.test')->update(['display_name' => 'Alpha']);
        StorefrontTenant::resolveHost('alpha.example.test');
        $this->assertSame('Alpha', StorefrontTenant::publicProfile()['name']);
        StorefrontTenant::resolveHost('beta.example.test');
        $this->assertSame('Beta Phones', StorefrontTenant::publicProfile()['name']);
    }
}
