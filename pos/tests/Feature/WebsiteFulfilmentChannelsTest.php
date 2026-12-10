<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\StorefrontRequests;
use App\Services\WebsiteFulfilment;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

// DEL-2: per-channel collection/Royal Mail with fee payer, and Sell to Us by post with an owner-chosen postage payer.
class WebsiteFulfilmentChannelsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private int $case; private int $postage;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->shop = RaShop::create(['name' => 'Gamma Phones', 'slug' => 'gamma', 'contact_email' => 'g@example.test', 'status' => 'approved']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Gamma High St', 'is_active' => true]);
        $this->owner = User::create(['name' => 'Gamma Owner', 'email' => 'gamma-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $cat = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Cases', 'channel' => 'accessories', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->case = $this->product('CASE-1', 'Sample Case', 1500, true);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $this->shop->id, 'product_id' => $this->case, 'category_id' => $cat, 'channel' => 'accessories', 'brand' => 'Generic', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->case, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $this->postage = $this->product('POST-RM', 'Royal Mail postage', 0, false);
        StorefrontTenant::use($this->shop->id, $this->branch->id);
    }

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

    private function product(string $sku, string $name, int $price, bool $web): int
    {
        return DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => $sku, 'name' => $name, 'price_pence' => $price,
            'cost_pence' => 0, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => $web, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function save(array $over = [])
    {
        $base = ['editing' => 1, 'channels' => 1, 'dispatch' => $this->branch->id, 'tariff' => array_key_first(WebsiteFulfilment::tariffs()), 'parcel_limit' => 3,
            'all' => 1, 'postage' => 'POST-RM', 'buy_collection' => 1, 'accessories_collection' => 1, 'accessories_standard' => 1, 'accessories_payer' => 'customer', 'buy_payer' => 'customer'];
        return $this->actingAs($this->owner)->post('/pos/settings/website/fulfilment', array_filter(array_merge($base, $over), fn ($v) => $v !== null));
    }

    private function order(string $method, array $extra = []): array
    {
        return StorefrontRequests::submit(array_merge(['key' => (string) Str::uuid(), 'type' => 'buy', 'name' => 'Sam Sample', 'email' => 'sam@example.test',
            'phone' => '07000 000000', 'terms' => 1, 'method' => $method, 'items' => [['id' => 'stock-'.$this->case, 'qty' => 1, 'price' => 1500]]], $extra));
    }

    private function address(): array { return ['house' => '1', 'street' => 'Sample Road', 'town' => 'Burnley', 'postcode' => 'BB11 1AA', 'extra' => null]; }

    private function rejects(callable $f, string $text): void
    {
        try { $f(); $this->fail('Expected rejection: '.$text); }
        catch (ValidationException $e) { $this->assertStringContainsString($text, json_encode($e->errors())); }
    }

    public function test_legacy_rows_keep_existing_behaviour(): void
    {
        DB::table('ra_website_fulfilment')->insert(['ra_shop_id' => $this->shop->id, 'enabled' => true, 'dispatch_branch_id' => $this->branch->id, 'free_delivery' => true,
            'tariff' => array_key_first(WebsiteFulfilment::tariffs()), 'parcel_limit' => 2, 'excluded_areas' => '[]', 'all_products' => true, 'products' => '[]', 'trade_disabled' => '[]']);
        $p = WebsiteFulfilment::profile($this->shop->id);
        $this->assertSame(['collection' => true, 'standard' => true, 'feePayer' => 'shop'], $p['channels']['accessories']);
        $this->assertSame(0, $p['delivery']['fee']);
        $this->assertNull($p['sellPostal']);
    }

    public function test_customer_paid_delivery_adds_one_postage_line(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $fee = WebsiteFulfilment::profile($this->shop->id)['delivery']['fee'];
        $this->assertGreaterThan(0, $fee);
        $r = $this->order('delivery', ['address' => $this->address(), 'total' => 1500 + $fee]);
        $this->assertSame(1500 + $fee, $r['total']);
        $d = json_decode(DB::table('ra_storefront_requests')->where('reference', $r['ref'])->value('details'), true);
        $this->assertSame(['customer', $fee, 0], [$d['shipping_fee_payer'], $d['shipping_pence'], $d['shop_shipping_pence']]);
    }

    public function test_shop_paid_delivery_is_free_for_the_customer_and_recorded_as_shop_cost(): void
    {
        $this->save(['accessories_payer' => 'shop', 'postage' => null])->assertSessionHasNoErrors();
        $p = WebsiteFulfilment::profile($this->shop->id);
        $this->assertSame(0, $p['delivery']['fee']);
        $this->assertNull($p['delivery']['postage']);
        $this->rejects(fn () => $this->order('delivery', ['address' => $this->address(), 'total' => 1500 + $p['delivery']['tariff_fee']]), 'total has changed');
        $r = $this->order('delivery', ['address' => $this->address(), 'total' => 1500]);
        $d = json_decode(DB::table('ra_storefront_requests')->where('reference', $r['ref'])->value('details'), true);
        $this->assertSame(['shop', 0, $p['delivery']['tariff_fee']], [$d['shipping_fee_payer'], $d['shipping_pence'], $d['shop_shipping_pence']]);
        $this->assertCount(1, $d['items'], 'no postage line when the shop pays');
    }

    public function test_methods_switched_off_per_channel_are_refused(): void
    {
        $this->save(['accessories_collection' => null])->assertSessionHasNoErrors();
        $this->rejects(fn () => $this->order('store', ['total' => 1500]), 'Collection is not offered');
        $this->save(['accessories_standard' => null, 'accessories_collection' => 1])->assertSessionHasNoErrors();
        $this->assertNull(WebsiteFulfilment::profile($this->shop->id)['delivery']);
        $this->rejects(fn () => $this->order('delivery', ['address' => $this->address(), 'total' => 1500]), 'no longer available');
        $this->assertSame(1500, $this->order('store', ['total' => 1500])['total']);
    }

    public function test_settings_validation(): void
    {
        $this->save(['postage' => null])->assertSessionHasErrors('postage');
        $this->save(['buy_collection' => null, 'accessories_collection' => null, 'accessories_standard' => null])->assertSessionHasErrors('channels');
        $this->save(['sell_post' => 1, 'sell_payer' => 'customer', 'sell_fee' => 0])->assertSessionHasErrors('sell_fee');
        $other = RaBranch::create(['ra_shop_id' => RaShop::create(['name' => 'Other', 'slug' => 'other', 'contact_email' => 'o@example.test', 'status' => 'approved'])->id, 'name' => 'Elsewhere', 'is_active' => true]);
        $this->save(['sell_post' => 1, 'sell_branch' => $other->id])->assertSessionHasErrors('sell_branch');
    }

    public function test_mixed_basket_is_free_only_when_every_channel_is_shop_paid(): void
    {
        $policy = ['tariff_fee' => 399, 'channels' => ['buy' => ['payer' => 'shop'], 'accessories' => ['payer' => 'customer']]];
        $this->assertSame(['customer' => 399, 'shop' => 0, 'payer' => 'customer'], WebsiteFulfilment::parcelCharge($policy, ['buy', 'accessories']));
        $this->assertSame(['customer' => 0, 'shop' => 399, 'payer' => 'shop'], WebsiteFulfilment::parcelCharge($policy, ['buy']));
    }

    public function test_sell_by_post_shop_paid_shows_no_price(): void
    {
        $this->save(['sell_post' => 1, 'sell_payer' => 'shop', 'sell_fee' => '3.50', 'sell_eta' => '1 to 2 working days'])->assertSessionHasNoErrors();
        $offer = WebsiteFulfilment::profile($this->shop->id)['sellPostal'];
        $this->assertSame(['service' => 'Royal Mail', 'eta' => '1 to 2 working days', 'feePayer' => 'shop', 'feePence' => null, 'settlement' => null], $offer);
        $this->assertStringNotContainsString('350', json_encode($offer));
        $sell = fn ($postage) => StorefrontRequests::submit(['key' => (string) Str::uuid(), 'type' => 'sell', 'name' => 'Sam Sample', 'email' => 'sam@example.test',
            'phone' => '07000 000000', 'terms' => 1, 'ownership' => 1, 'method' => 'post', 'model' => 'sell-999', 'payout' => 'bank', 'total' => 10000,
            'address' => $this->address()] + ($postage === null ? [] : ['postage' => $postage]));
        $this->rejects(fn () => $sell(350), 'postage charge has changed');
        // Postage accepted; the request then reaches the (absent) sample trade offer.
        $this->rejects(fn () => $sell(null), 'no longer available');
    }

    public function test_sell_by_post_customer_paid_requires_the_shown_price_and_is_off_by_default(): void
    {
        $sell = fn ($postage, $extra = []) => StorefrontRequests::submit(array_merge(['key' => (string) Str::uuid(), 'type' => 'sell', 'name' => 'Sam Sample', 'email' => 'sam@example.test',
            'phone' => '07000 000000', 'terms' => 1, 'ownership' => 1, 'method' => 'post', 'model' => 'sell-999', 'payout' => 'bank', 'total' => 10000,
            'address' => $this->address(), 'postage' => $postage], $extra));
        $this->save()->assertSessionHasNoErrors();
        $this->assertNull(WebsiteFulfilment::profile($this->shop->id)['sellPostal']);
        $this->rejects(fn () => $sell(0), 'not available');
        $this->save(['sell_post' => 1, 'sell_payer' => 'customer', 'sell_fee' => '3.50'])->assertSessionHasNoErrors();
        $offer = WebsiteFulfilment::profile($this->shop->id)['sellPostal'];
        $this->assertSame([350, 'deducted_from_payout'], [$offer['feePence'], $offer['settlement']]);
        $this->rejects(fn () => $sell(0), 'postage charge has changed');
        $this->rejects(fn () => $sell(350), 'no longer available');
        $this->rejects(fn () => $sell(350, ['visit' => '2030-01-01 10:00']), 'visit');
        $this->rejects(fn () => StorefrontRequests::submit(['key' => (string) Str::uuid(), 'type' => 'buy', 'name' => 'Sam Sample', 'email' => 'sam@example.test',
            'phone' => '07000 000000', 'terms' => 1, 'method' => 'post', 'total' => 1500, 'address' => $this->address(),
            'items' => [['id' => 'stock-'.$this->case, 'qty' => 1, 'price' => 1500]]]), 'only for Sell to Us');
    }

    public function test_settings_page_renders_for_the_owner_only(): void
    {
        $this->actingAs($this->owner)->get('/pos/settings/website/fulfilment')->assertOk()->assertSee('How customers get their order')->assertSee('Sell to Us by post');
        $cashier = User::create(['name' => 'C', 'email' => 'c@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->actingAs($cashier)->get('/pos/settings/website/fulfilment')->assertForbidden();
    }
}
