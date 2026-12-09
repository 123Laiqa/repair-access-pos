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
 * 0104 bulk sales: several tracked devices of one product in one counter sale,
 * the pasted IMEI check, and per-staff saved carts. Synthetic data only.
 */
class RaBulkSalesTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private RaBranch $other;
    private User $owner; private User $cashier; private User $cashier2;
    private int $phone; private int $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Bulk Shop', 'slug' => 'bulk-shop', 'contact_email' => 'bulk@example.test', 'status' => 'approved']);
        $this->owner = $this->user('bulk-owner@example.test', 'owner');
        $this->cashier = $this->user('bulk-cash@example.test', 'cashier');
        $this->cashier2 = $this->user('bulk-cash2@example.test', 'cashier');
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Front Branch', 'is_active' => true]);
        $this->other = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Back Branch', 'is_active' => true]);
        foreach ([$this->cashier, $this->cashier2] as $u) {
            DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->phone = $this->product('PH-1', 'Sample Phone', 25000, true);
        $this->case = $this->product('CS-1', 'Sample Case', 1500, false);
        $this->stock($this->branch->id, $this->phone, 4);
        $this->stock($this->branch->id, $this->case, 10);
        $this->stock($this->other->id, $this->phone, 1);
        foreach (['350000000000001', '350000000000002', '350000000000003', '350000000000004'] as $s) $this->unit($this->branch->id, $this->phone, $s);
        $this->unit($this->other->id, $this->phone, '350000000000009');
        $this->unit($this->branch->id, $this->phone, '350000000000008', 'sold');
    }

    private function user(string $email, string $role): User
    {
        return User::create(['name' => ucfirst(strtok($email, '@')), 'email' => $email, 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function product(string $sku, string $name, int $price, bool $serial): int
    {
        return DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => $sku, 'name' => $name, 'price_pence' => $price, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => $serial, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function stock(int $branch, int $product, int $qty): void
    {
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function unit(int $branch, int $product, string $serial, string $status = 'in_stock'): void
    {
        DB::table('ra_serial_units')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'serial' => $serial, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sale(array $items, ?string $token = null, array $extra = []): array
    {
        return $extra + ['checkout_token' => $token ?? (string) Str::uuid(), 'branch_id' => $this->branch->id, 'payment_method' => 'card_recorded', 'items' => $items];
    }

    private function phones(array $serials): array
    {
        return array_map(fn ($s) => ['product_id' => $this->phone, 'quantity' => 1, 'serial' => $s], $serials);
    }

    private function qty(int $branch, int $product): int
    {
        return (int) DB::table('ra_stocks')->where('ra_branch_id', $branch)->where('ra_product_id', $product)->value('quantity');
    }

    public function test_several_devices_and_accessories_post_as_one_invoice(): void
    {
        $items = array_merge($this->phones(['350000000000001', '350000000000002', '350000000000003']), [['product_id' => $this->case, 'quantity' => 3, 'serial' => '']]);
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale($items))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('ra_sales')->count());
        $sale = DB::table('ra_sales')->first();
        $this->assertSame(3 * 25000 + 3 * 1500, (int) $sale->total_pence);
        $this->assertSame(4, DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->count());
        $this->assertSame((int) $sale->total_pence, (int) DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->sum('line_pence'));
        $this->assertSame((int) $sale->vat_pence, (int) DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->sum('vat_pence'));
        $this->assertSame(1, $this->qty($this->branch->id, $this->phone));
        $this->assertSame(7, $this->qty($this->branch->id, $this->case));
        $this->assertSame(3, DB::table('ra_serial_units')->where('ra_sale_id', $sale->id)->where('status', 'sold')->count());
        $this->assertSame(4, DB::table('ra_stock_movements')->where('ra_sale_id', $sale->id)->where('reason', 'sale')->count());
        $this->assertSame(-6, (int) DB::table('ra_stock_movements')->where('ra_sale_id', $sale->id)->sum('quantity_change'));
    }

    public function test_retry_with_the_same_form_cannot_double_post(): void
    {
        $token = (string) Str::uuid();
        $payload = $this->sale($this->phones(['350000000000001', '350000000000002']), $token);
        $first = $this->actingAs($this->cashier)->post('/pos/checkout', $payload)->assertRedirect();
        $this->actingAs($this->cashier)->post('/pos/checkout', $payload)->assertRedirect($first->headers->get('Location'));
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(2, $this->qty($this->branch->id, $this->phone));
        // The same form with a changed IMEI list is refused, not posted again.
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale($this->phones(['350000000000003', '350000000000004']), $token))->assertSessionHasErrors('checkout_token');
        $this->assertSame(1, DB::table('ra_sales')->count());
    }

    public function test_duplicate_or_unavailable_imeis_are_refused_without_a_sale(): void
    {
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale($this->phones(['350000000000001', '350000000000001'])))->assertSessionHasErrors('items');
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale($this->phones(['350000000000001', ''])))->assertSessionHasErrors('items');
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale($this->phones(['350000000000001', '350000000000008'])))->assertSessionHasErrors('items');
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale($this->phones(['350000000000001', '350000000000009'])))->assertSessionHasErrors('items');
        $this->assertSame(0, DB::table('ra_sales')->count());
        $this->assertSame(4, $this->qty($this->branch->id, $this->phone));
        $this->assertSame(0, DB::table('ra_serial_units')->where('status', 'sold')->whereNotNull('ra_sale_id')->count());
    }

    public function test_untracked_products_still_appear_once_and_stock_is_checked_for_the_whole_cart(): void
    {
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale([
            ['product_id' => $this->case, 'quantity' => 1, 'serial' => 'A'], ['product_id' => $this->case, 'quantity' => 1, 'serial' => 'B'],
        ]))->assertSessionHasErrors('items');
        // Stock of 4 phones, but only the units count: a fifth serial does not exist.
        DB::table('ra_stocks')->where('ra_branch_id', $this->branch->id)->where('ra_product_id', $this->phone)->update(['quantity' => 2]);
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale($this->phones(['350000000000001', '350000000000002', '350000000000003'])))->assertSessionHasErrors('items');
        $this->assertSame(0, DB::table('ra_sales')->count());
    }

    public function test_imei_check_reports_each_problem(): void
    {
        DB::table('ra_stripe_stock_reservations')->insert($this->reservation('350000000000004'));
        $other = RaShop::create(['name' => 'Other Shop', 'slug' => 'other-shop', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherBranch = RaBranch::create(['ra_shop_id' => $other->id, 'name' => 'Theirs', 'is_active' => true]);
        $otherProduct = DB::table('ra_products')->insertGetId(['ra_shop_id' => $other->id, 'sku' => 'X', 'name' => 'Theirs', 'price_pence' => 1, 'cost_pence' => 1, 'vat_bps' => 0, 'serialized' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_serial_units')->insert(['ra_shop_id' => $other->id, 'ra_branch_id' => $otherBranch->id, 'ra_product_id' => $otherProduct, 'serial' => '359999999999999', 'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now()]);

        $list = "350000000000001\n350000000000001\n350000000000002, 350000000000003\n350000000000008\n350000000000009\n350000000000004\n359999999999999\n123";
        $json = $this->actingAs($this->cashier)->postJson('/pos/checkout/imei-check', ['branch_id' => $this->branch->id, 'serials' => $list, 'in_cart' => ['350000000000002']])
            ->assertOk()->json();
        $statuses = array_column($json['rows'], 'status', null);
        $this->assertSame(['ok', 'duplicate', 'in_cart', 'ok', 'unavailable', 'other_branch', 'reserved', 'not_found', 'not_found'], $statuses);
        $this->assertSame('Sample Phone', $json['rows'][0]['name']);
        $this->assertArrayNotHasKey('name', $json['rows'][7]); // another shop's device is never described
        $this->assertSame(2, $json['ready']);
    }

    private function reservation(string $serial): array
    {
        $cols = \Illuminate\Support\Facades\Schema::getColumnListing('ra_stripe_stock_reservations');
        $row = ['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->phone,
            'serial' => $serial, 'quantity' => 1, 'status' => 'reserved', 'created_at' => now(), 'updated_at' => now()];
        $token = (string) Str::uuid();
        $row['ra_stripe_payment_attempt_id'] = DB::table('ra_stripe_payment_attempts')->insertGetId(['ra_shop_id' => $this->shop->id,
            'ra_branch_id' => $this->branch->id, 'user_id' => $this->owner->id, 'checkout_token' => $token, 'request_hash' => hash('sha256', $token),
            'mode' => 'test', 'amount_pence' => 25000, 'currency' => 'gbp', 'cart_snapshot' => json_encode([['product_id' => $this->phone, 'quantity' => 1]]),
            'status' => 'initiating', 'created_at' => now(), 'updated_at' => now()]);
        if (in_array('expires_at', $cols, true)) $row['expires_at'] = now()->addHour();
        return $row;
    }

    public function test_imei_check_is_limited_to_assigned_branches(): void
    {
        $this->actingAs($this->cashier)->postJson('/pos/checkout/imei-check', ['branch_id' => $this->other->id, 'serials' => '350000000000009'])->assertForbidden();
        $this->actingAs($this->owner)->postJson('/pos/checkout/imei-check', ['branch_id' => $this->other->id, 'serials' => '350000000000009'])
            ->assertOk()->assertJsonPath('rows.0.status', 'ok');
    }

    public function test_saved_carts_are_private_to_their_author_and_visible_to_the_owner(): void
    {
        $items = array_merge($this->phones(['350000000000001', '350000000000002']), [['product_id' => $this->case, 'quantity' => 2, 'serial' => '']]);
        $id = $this->actingAs($this->cashier)->postJson('/pos/checkout/drafts', ['branch_id' => $this->branch->id, 'label' => 'Trade order', 'items' => $items])
            ->assertOk()->json('draft_id');
        $this->actingAs($this->cashier2)->getJson('/pos/checkout/drafts')->assertOk()->assertJsonCount(0, 'drafts');
        $this->actingAs($this->cashier2)->get('/pos/checkout?draft='.$id)->assertNotFound();
        $this->actingAs($this->cashier2)->postJson('/pos/checkout/drafts/'.$id.'/discard')->assertNotFound();
        $this->actingAs($this->cashier2)->postJson('/pos/checkout/drafts', ['branch_id' => $this->branch->id, 'draft_id' => $id, 'items' => $items])->assertStatus(422);
        $this->actingAs($this->owner)->getJson('/pos/checkout/drafts')->assertOk()->assertJsonCount(1, 'drafts')->assertJsonPath('drafts.0.label', 'Trade order');
        $this->actingAs($this->cashier)->get('/pos/checkout?draft='.$id)->assertOk()->assertSee('Saved cart reopened: Trade order')->assertSee('350000000000002');
        // A saved cart holds no stock.
        $this->assertSame(4, $this->qty($this->branch->id, $this->phone));
        // Another shop's owner never sees it.
        $otherShop = RaShop::create(['name' => 'Other', 'slug' => 'other', 'contact_email' => 'x@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'Other Owner', 'email' => 'other-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $otherShop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($otherOwner)->getJson('/pos/checkout/drafts')->assertJsonCount(0, 'drafts');
        $this->actingAs($otherOwner)->get('/pos/checkout?draft='.$id)->assertNotFound();
    }

    public function test_drafts_need_an_assigned_branch_and_can_be_discarded(): void
    {
        $this->actingAs($this->cashier)->postJson('/pos/checkout/drafts', ['branch_id' => $this->other->id, 'items' => $this->phones(['350000000000009'])])->assertForbidden();
        $id = $this->actingAs($this->cashier)->postJson('/pos/checkout/drafts', ['branch_id' => $this->branch->id, 'items' => $this->phones(['350000000000001'])])->json('draft_id');
        $this->actingAs($this->cashier)->postJson('/pos/checkout/drafts/'.$id.'/discard')->assertOk();
        $this->assertSame('discarded', DB::table('ra_checkout_drafts')->where('id', $id)->value('status'));
        $this->actingAs($this->cashier)->getJson('/pos/checkout/drafts')->assertJsonCount(0, 'drafts');
    }

    public function test_completing_a_saved_cart_posts_it_once(): void
    {
        $items = $this->phones(['350000000000001', '350000000000002']);
        $id = $this->actingAs($this->cashier)->postJson('/pos/checkout/drafts', ['branch_id' => $this->branch->id, 'items' => $items])->json('draft_id');
        $token = (string) Str::uuid();
        $payload = $this->sale($items, $token, ['draft_id' => $id]);
        $this->actingAs($this->cashier)->post('/pos/checkout', $payload)->assertRedirect()->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->value('id');
        $this->assertSame('posted', DB::table('ra_checkout_drafts')->where('id', $id)->value('status'));
        $this->assertSame((int) $sale, (int) DB::table('ra_checkout_drafts')->where('id', $id)->value('ra_sale_id'));
        // Retrying the same form replays the sale; a new form for the closed draft is refused.
        $this->actingAs($this->cashier)->post('/pos/checkout', $payload)->assertRedirect();
        $this->actingAs($this->cashier)->post('/pos/checkout', $this->sale($this->phones(['350000000000003']), null, ['draft_id' => $id]))->assertSessionHasErrors('draft_id');
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(2, $this->qty($this->branch->id, $this->phone));
    }

    public function test_another_staff_members_draft_cannot_be_posted(): void
    {
        $id = $this->actingAs($this->cashier)->postJson('/pos/checkout/drafts', ['branch_id' => $this->branch->id, 'items' => $this->phones(['350000000000001'])])->json('draft_id');
        $this->actingAs($this->cashier2)->post('/pos/checkout', $this->sale($this->phones(['350000000000001']), null, ['draft_id' => $id]))->assertSessionHasErrors('draft_id');
        $this->assertSame(0, DB::table('ra_sales')->count());
        $this->assertSame('open', DB::table('ra_checkout_drafts')->where('id', $id)->value('status'));
        $this->assertSame('in_stock', DB::table('ra_serial_units')->where('serial', '350000000000001')->value('status'));
    }

    public function test_checkout_page_shows_the_bulk_imei_panel(): void
    {
        $this->actingAs($this->cashier)->get('/pos/checkout')->assertOk()->assertSee('Paste or scan several IMEIs')->assertSee('Save cart');
    }
}
