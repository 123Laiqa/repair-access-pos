<?php

namespace Tests\Feature;

use App\Models\{RaShop, RaBranch, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RaW141ReservationProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(bool $serialized = false, int $quantity = 5): array
    {
        $suffix = strtolower(Str::random(10));
        $shop = RaShop::create([
            'name' => 'W141 '.$suffix, 'slug' => 'w141-'.$suffix,
            'contact_email' => $suffix.'@example.test', 'status' => 'approved',
        ]);
        $owner = User::create([
            'name' => 'W141 Owner', 'email' => 'w141-'.$suffix.'@example.test',
            'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active',
        ]);
        $branch = RaBranch::create([
            'ra_shop_id' => $shop->id, 'name' => 'Main', 'is_active' => true,
        ]);
        $product = DB::table('ra_products')->insertGetId([
            'ra_shop_id' => $shop->id, 'sku' => 'W141-'.$suffix,
            'name' => 'W141 Test Product', 'price_pence' => 1200,
            'cost_pence' => 300, 'vat_bps' => 2000,
            'serialized' => $serialized, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ra_stocks')->insert([
            'ra_shop_id' => $shop->id, 'ra_branch_id' => $branch->id,
            'ra_product_id' => $product, 'quantity' => $quantity,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$shop, $owner, $branch, $product];
    }

    private function reserve($shop, $owner, $branch, int $product, int $quantity, ?string $serial = null, bool $expired = false): void
    {
        $token = (string) Str::uuid();
        $attempt = DB::table('ra_stripe_payment_attempts')->insertGetId([
            'ra_shop_id' => $shop->id, 'ra_branch_id' => $branch->id,
            'user_id' => $owner->id, 'checkout_token' => $token,
            'request_hash' => hash('sha256', $token), 'mode' => 'test',
            'amount_pence' => 1200 * $quantity, 'currency' => 'gbp',
            'cart_snapshot' => json_encode([['product_id' => $product, 'quantity' => $quantity]]),
            'status' => 'initiating', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ra_stripe_stock_reservations')->insert([
            'ra_stripe_payment_attempt_id' => $attempt,
            'ra_shop_id' => $shop->id, 'ra_branch_id' => $branch->id,
            'ra_product_id' => $product, 'serial' => $serial,
            'quantity' => $quantity, 'status' => 'reserved',
            'expires_at' => $expired ? now()->subHour() : now()->addHour(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sale($owner, $branch, int $product, int $quantity, ?string $serial = null)
    {
        return $this->actingAs($owner)->from('/pos/checkout')->post('/pos/checkout', [
            'checkout_token' => (string) Str::uuid(), 'branch_id' => $branch->id,
            'payment_method' => 'card_recorded',
            'items' => [['product_id' => $product, 'quantity' => $quantity, 'serial' => $serial]],
        ]);
    }

    public function test_pos_rejects_quantity_held_by_online_reservation(): void
    {
        [$shop, $owner, $branch, $product] = $this->fixture(false, 5);
        $this->reserve($shop, $owner, $branch, $product, 4);
        $this->sale($owner, $branch, $product, 2)
            ->assertRedirect('/pos/checkout')->assertSessionHasErrors('items');
        $this->assertDatabaseCount('ra_sales', 0);
        $this->assertDatabaseHas('ra_stocks', ['ra_product_id' => $product, 'quantity' => 5]);
    }

    public function test_pos_rejects_reserved_imei_even_when_other_stock_exists(): void
    {
        [$shop, $owner, $branch, $product] = $this->fixture(true, 2);
        foreach (['W141-IMEI-A', 'W141-IMEI-B'] as $serial) {
            DB::table('ra_serial_units')->insert([
                'ra_shop_id' => $shop->id, 'ra_branch_id' => $branch->id,
                'ra_product_id' => $product, 'serial' => $serial,
                'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->reserve($shop, $owner, $branch, $product, 1, 'W141-IMEI-A');
        $this->sale($owner, $branch, $product, 1, 'W141-IMEI-A')
            ->assertRedirect('/pos/checkout')->assertSessionHasErrors('items');
        $this->assertDatabaseCount('ra_sales', 0);
        $this->assertDatabaseHas('ra_serial_units', ['serial' => 'W141-IMEI-A', 'status' => 'in_stock']);
    }

    public function test_negative_adjustment_cannot_consume_reserved_quantity(): void
    {
        [$shop, $owner, $branch, $product] = $this->fixture(false, 5);
        $this->reserve($shop, $owner, $branch, $product, 4);
        $this->actingAs($owner)->from('/pos/inventory')->post('/pos/inventory/adjust', [
            'branch_id' => $branch->id, 'product_id' => $product,
            'change' => -2, 'reason' => 'correction',
        ])->assertRedirect('/pos/inventory')->assertSessionHasErrors('change');
        $this->assertDatabaseHas('ra_stocks', ['ra_product_id' => $product, 'quantity' => 5]);
    }

    public function test_negative_adjustment_cannot_remove_reserved_imei(): void
    {
        [$shop, $owner, $branch, $product] = $this->fixture(true, 1);
        DB::table('ra_serial_units')->insert([
            'ra_shop_id' => $shop->id, 'ra_branch_id' => $branch->id,
            'ra_product_id' => $product, 'serial' => 'W141-HELD',
            'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->reserve($shop, $owner, $branch, $product, 1, 'W141-HELD');
        $this->actingAs($owner)->from('/pos/inventory')->post('/pos/inventory/adjust', [
            'branch_id' => $branch->id, 'product_id' => $product,
            'change' => -1, 'serial' => 'W141-HELD', 'reason' => 'correction',
        ])->assertRedirect('/pos/inventory')->assertSessionHasErrors();
        $this->assertDatabaseHas('ra_serial_units', ['serial' => 'W141-HELD', 'status' => 'in_stock']);
        $this->assertDatabaseHas('ra_stocks', ['ra_product_id' => $product, 'quantity' => 1]);
    }

    public function test_unreserved_quantity_can_still_be_sold(): void
    {
        [$shop, $owner, $branch, $product] = $this->fixture(false, 5);
        $this->reserve($shop, $owner, $branch, $product, 3);
        $this->sale($owner, $branch, $product, 2)->assertRedirect();
        $this->assertDatabaseCount('ra_sales', 1);
        $this->assertDatabaseHas('ra_stocks', ['ra_product_id' => $product, 'quantity' => 3]);
    }

    public function test_expired_but_unreleased_reservation_remains_protected(): void
    {
        [$shop, $owner, $branch, $product] = $this->fixture(false, 1);
        $this->reserve($shop, $owner, $branch, $product, 1, null, true);
        $this->sale($owner, $branch, $product, 1)
            ->assertRedirect('/pos/checkout')->assertSessionHasErrors('items');
        $this->assertDatabaseCount('ra_sales', 0);
    }
}
