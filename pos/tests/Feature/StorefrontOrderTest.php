<?php

namespace Tests\Feature;

use App\Services\StorefrontRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StorefrontOrderTest extends TestCase
{
    use RefreshDatabase;

    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        \App\Support\StorefrontTenant::reset();
        $shop = \App\Support\StorefrontTenant::fallbackShop();
        $branch = \App\Support\StorefrontTenant::fallbackBranch();
        DB::table('ra_shops')->insert(['id' => $shop, 'name' => '5G Connect', 'slug' => '5g', 'contact_email' => 'shop@example.test',
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branches')->insert(['id' => $branch, 'ra_shop_id' => $shop, 'name' => 'Smethwick', 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        $category = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Chargers', 'channel' => 'accessories',
            'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => 'CHG-1', 'name' => 'USB-C Charger',
            'price_pence' => 1500, 'publish_website' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $this->product, 'channel' => 'accessories',
            'category_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $this->product,
            'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function order(array $overrides = []): array
    {
        return array_replace_recursive(['key' => (string) Str::uuid(), 'type' => 'buy', 'name' => 'Sam Buyer', 'email' => 'sam@example.test',
            'phone' => '07700 900123', 'terms' => '1', 'method' => 'store', 'total' => 3000,
            'items' => [['id' => 'stock-'.$this->product, 'qty' => 2, 'price' => 1500]]], $overrides);
    }

    private function stock(): int
    {
        return (int) DB::table('ra_stocks')->where('ra_product_id', $this->product)->value('quantity');
    }

    public function test_catalogue_lists_published_in_stock_products(): void
    {
        $item = collect(\App\Services\StorefrontCatalogue::items())->firstWhere('id', 'stock-'.$this->product);
        $this->assertNotNull($item);
        $this->assertSame(5, $item['stock']);
        $this->assertEquals(15.0, $item['price']);
    }

    public function test_collection_order_reserves_stock_and_records_the_server_price(): void
    {
        $result = StorefrontRequests::submit($this->order());

        $this->assertStringStartsWith('ORD-', $result['ref']);
        $this->assertSame(3000, $result['total']);
        $this->assertSame(3, $this->stock());
        $row = StorefrontRequests::table()->where('reference', $result['ref'])->first();
        $this->assertSame('pending', $row->status);
        $this->assertSame(1500, json_decode($row->details, true)['items'][0]['unit_pence']);
    }

    public function test_repeating_the_same_request_key_does_not_take_stock_twice(): void
    {
        $order = $this->order();
        $first = StorefrontRequests::submit($order);
        $second = StorefrontRequests::submit($order);

        $this->assertSame($first['ref'], $second['ref']);
        $this->assertSame(3, $this->stock());
        $this->assertSame(1, StorefrontRequests::table()->count());
    }

    public function test_a_changed_price_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        try {
            StorefrontRequests::submit($this->order(['total' => 2000, 'items' => [['price' => 1000]]]));
        } finally {
            $this->assertSame(5, $this->stock());
        }
    }

    public function test_ordering_more_than_is_in_stock_is_rejected(): void
    {
        DB::table('ra_stocks')->where('ra_product_id', $this->product)->update(['quantity' => 1]);
        $this->expectException(ValidationException::class);
        StorefrontRequests::submit($this->order());
    }

    public function test_staff_cancellation_returns_stock(): void
    {
        $result = StorefrontRequests::submit($this->order());
        $row = StorefrontRequests::table()->where('reference', $result['ref'])->first();

        StorefrontRequests::review($row, 'cancelled', 1);

        $this->assertSame(5, $this->stock());
        $this->assertSame('cancelled', StorefrontRequests::table()->where('id', $row->id)->value('status'));
    }





    public function test_the_app_uses_its_own_price_and_the_website_does_not(): void
    {
        DB::table('ra_products')->where('id', $this->product)->update(['website_price_pence' => 1400, 'app_price_pence' => 1300]);
        try {
            \App\Services\StorefrontCatalogue::$channel = 'app';
            $this->assertEquals(13.0, collect(\App\Services\StorefrontCatalogue::items())->firstWhere('id', 'stock-'.$this->product)['price']);
        } finally {
            \App\Services\StorefrontCatalogue::$channel = 'web';
        }
        $this->assertEquals(14.0, collect(\App\Services\StorefrontCatalogue::items())->firstWhere('id', 'stock-'.$this->product)['price']);
    }
}
