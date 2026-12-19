<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Wave 02 duplicate/concurrent sale submission: one checkout form (token) posts
 * one sale and moves stock once, however often it is submitted; a reused token
 * with different details, or from another user, never records a second sale.
 * Synthetic data only.
 */
class RaCheckoutDuplicateSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $staff; private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Dup Shop', 'slug' => 'dup-shop', 'contact_email' => 'dup@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Dup Owner', 'email' => 'dup-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->staff = User::create(['name' => 'Dup Manager', 'email' => 'dup-mgr@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Dup Branch', 'is_active' => true]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'DUP-1', 'name' => 'Dup Product', 'price_pence' => 1200, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->product, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function payload(string $token, int $qty = 2): array
    {
        return ['checkout_token' => $token, 'branch_id' => $this->branch->id, 'payment_method' => 'cash', 'tendered' => '30.00', 'items' => [['product_id' => $this->product, 'quantity' => $qty]]];
    }

    private function stock(): int
    {
        return (int) DB::table('ra_stocks')->where('ra_product_id', $this->product)->value('quantity');
    }

    public function test_repeated_submissions_record_one_sale_and_move_stock_once(): void
    {
        $token = (string) Str::uuid();
        $first = $this->actingAs($this->owner)->post('/pos/checkout', $this->payload($token))->assertRedirect();
        foreach (range(1, 3) as $_) {
            $this->actingAs($this->owner)->post('/pos/checkout', $this->payload($token))->assertRedirect($first->headers->get('Location'));
        }
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(3, $this->stock());
        $this->assertSame(1, DB::table('ra_checkout_requests')->where('token', $token)->count());
    }

    public function test_token_reused_with_changed_details_is_refused(): void
    {
        $token = (string) Str::uuid();
        $this->actingAs($this->owner)->post('/pos/checkout', $this->payload($token))->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/checkout', $this->payload($token, 1))->assertSessionHasErrors('checkout_token');
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(3, $this->stock());
    }

    public function test_token_reused_by_another_user_is_refused(): void
    {
        $token = (string) Str::uuid();
        $this->actingAs($this->owner)->post('/pos/checkout', $this->payload($token))->assertRedirect();
        $this->actingAs($this->staff)->post('/pos/checkout', $this->payload($token))->assertSessionHasErrors('checkout_token');
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(3, $this->stock());
    }

    public function test_a_new_form_is_a_new_sale_and_stock_never_goes_negative(): void
    {
        $this->actingAs($this->owner)->post('/pos/checkout', $this->payload((string) Str::uuid()))->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/checkout', $this->payload((string) Str::uuid()))->assertRedirect();
        $this->assertSame(2, DB::table('ra_sales')->count());
        $this->assertSame(1, $this->stock());
        $this->actingAs($this->owner)->post('/pos/checkout', $this->payload((string) Str::uuid()))->assertSessionHasErrors();
        $this->assertSame(2, DB::table('ra_sales')->count());
        $this->assertSame(1, $this->stock());
    }

    public function test_desktop_till_hook_runs_once_after_a_fresh_cash_sale_and_only_when_switched_on(): void
    {
        config(['ra_desktop_devices.printing' => true]);
        $token = (string) Str::uuid();
        $first = $this->actingAs($this->owner)->followingRedirects()->post('/pos/checkout', $this->payload($token));
        $first->assertOk()->assertSee("window.raTill.saleCompleted({receipt_path: '/pos/sales/", false)->assertSee('cash: true', false);
        $id = (int) DB::table('ra_sales')->value('id');
        // Opening the receipt again later never prints or opens the drawer again.
        $this->actingAs($this->owner)->get('/pos/sales/'.$id)->assertOk()->assertDontSee('window.raTill', false);
        config(['ra_desktop_devices.printing' => false]);
        $this->actingAs($this->owner)->followingRedirects()->post('/pos/checkout', $this->payload((string) Str::uuid()))->assertOk()->assertDontSee('window.raTill', false);
    }
}
