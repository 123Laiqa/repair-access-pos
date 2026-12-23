<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaBuying as B;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Buying tools. Synthetic data only. */
class RaBuyingTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $manager; private int $supplier; private int $p; private int $q;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-15 12:00:00');
        [$this->shop, $this->owner, $this->a] = $this->make('buy');
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'Buy Two', 'is_active' => true]);
        $this->manager = $this->staff('manager');
        $this->supplier = $this->supplier($this->shop, 'Sample Parts');
        [$this->p, $this->q] = [$this->product('Screen'), $this->product('Battery')];
        $this->stock($this->p, 1, 4);
        $this->stock($this->q, 9, 4);
    }

    private function make(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $o = User::create(['name' => ucfirst($slug).' Owner', 'email' => $slug.'-o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $s->id, 'feature' => 'buying-tools', 'enabled' => true]);
        return [$s->id, $o, RaBranch::create(['ra_shop_id' => $s->id, 'name' => ucfirst($slug).' One', 'is_active' => true])];
    }

    private function staff(string $role): User
    {
        $u = User::create(['name' => 'Buy '.$role, 'email' => "buy-$role@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => $role, 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function supplier(int $shop, string $name): int
    {
        return DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $shop, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function product(string $name): int
    {
        return DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => strtoupper($name), 'name' => $name, 'price_pence' => 5000, 'cost_pence' => 2000, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function stock(int $p, int $n, int $least): void
    {
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $p, 'quantity' => $n, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stock_thresholds')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $p, 'minimum_quantity' => $least, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function add(string $to, array $items, array $with = [])
    {
        return $this->post('/pos/purchase-orders/low-stock', $with + ['branch' => $this->a->id, 'to' => $to, 'items' => $items]);
    }

    public function test_low_stock_goes_on_an_order_and_is_not_suggested_twice(): void
    {
        $this->actingAs($this->owner)->get('/pos/purchase-orders/low-stock')->assertOk()->assertSee('1 left')->assertDontSee('Battery');
        $this->assertSame(7, B::low($this->shop, $this->a->id)->sole()->suggest);
        $this->add('supplier-'.$this->supplier, [$this->p => ['on' => 1, 'quantity' => 5, 'cost' => '18.50'], $this->q => ['quantity' => 3, 'cost' => 'x']])->assertSessionHasNoErrors();
        $o = DB::table('ra_purchase_orders')->sole();
        $this->assertSame(['draft', 'PO-'.str_pad($o->id, 6, '0', STR_PAD_LEFT)], [$o->status, $o->reference]);
        $l = DB::table('ra_purchase_order_lines')->sole();
        $this->assertSame([5, 1850], [(int) $l->quantity, (int) $l->unit_cost_pence]);
        $low = B::low($this->shop, $this->a->id)->sole();
        $this->assertSame([5, 2, 'Sample Parts', 1850], [$low->coming, $low->suggest, $low->supplier, $low->cost]);
        // The same product on the same draft adds up. Stock never moves.
        $this->add('draft-'.$o->id, [$this->p => ['on' => 1, 'quantity' => 2, 'cost' => '19']])->assertSessionHasNoErrors();
        $this->assertSame([1, 7], [DB::table('ra_purchase_order_lines')->count(), (int) DB::table('ra_purchase_order_lines')->value('quantity')]);
        $this->assertSame(1, (int) DB::table('ra_stocks')->where('ra_product_id', $this->p)->value('quantity'));
        // Goods received stop counting as on the way.
        DB::table('ra_goods_receipts')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_purchase_order_id' => $o->id, 'ra_purchase_order_line_id' => $l->id, 'ra_product_id' => $this->p, 'received_by' => $this->owner->id, 'quantity' => 4, 'idempotency_key' => 'k', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(3, B::low($this->shop, $this->a->id)->sole()->coming);
        DB::table('ra_purchase_orders')->update(['status' => 'submitted']);
        $this->add('draft-'.$o->id, [$this->p => ['on' => 1, 'quantity' => 2, 'cost' => '19']])->assertSessionHasErrors('draft');
        $this->add('supplier-'.$this->supplier, [])->assertSessionHasErrors('items');
        $this->add('', [$this->p => ['on' => 1, 'quantity' => 2, 'cost' => '19']])->assertSessionHasErrors('to');
    }

    public function test_values_cards_filters_and_payment_details(): void
    {
        $this->actingAs($this->owner);
        $this->add('supplier-'.$this->supplier, [$this->p => ['on' => 1, 'quantity' => 5, 'cost' => '20']]);
        $id = DB::table('ra_purchase_orders')->value('id');
        $this->post("/pos/purchase-orders/$id/details", ['courier' => 'Sample Courier', 'tracking' => 'T1', 'shipping' => '6', 'discount' => '10', 'paid' => '50', 'pay_by' => '2026-07-30'])->assertSessionHasNoErrors();
        $value = fn () => B::values(DB::table('ra_purchase_orders')->get())[$id];
        $this->assertSame([11600, 5000, 0], $value()); // a draft is not owed yet
        DB::table('ra_purchase_orders')->update(['status' => 'submitted', 'submitted_at' => now(), 'expected_delivery_on' => '2026-07-10']);
        $this->assertSame([11600, 5000, 6600], $value());
        $c = B::cards($this->shop, [$this->a->id]);
        $this->assertSame([0, 1, 1, 6600], [$c['draft'][1], $c['waiting'][1], $c['late'][1], $c['owed'][2]]);
        $this->assertSame(0, B::cards($this->shop, [$this->b->id])['waiting'][1]);
        $this->get('/pos/purchase-orders')->assertOk()->assertSee('£116.00')->assertSee('£66.00 to pay')->assertSee('New product');
        $this->get('/pos/purchase-orders?status=draft')->assertSee('No purchase orders match');
        $this->get('/pos/purchase-orders?q=PO-&supplier='.$this->supplier)->assertDontSee('No purchase orders match');
        $this->get("/pos/purchase-orders/$id")->assertOk()->assertSee('Sample Courier')->assertSee('30 Jul 2026');
        $this->get("/pos/purchase-orders/$id/print")->assertOk()->assertDontSee('Sample Courier');
        $this->get('/pos/purchase-orders/suppliers')->assertOk()->assertSee('£66.00');
        $this->post("/pos/purchase-orders/$id/details", ['paid' => '-5'])->assertSessionHasErrors('paid');
    }

    public function test_new_product_suppliers_and_returns(): void
    {
        $this->actingAs($this->manager);
        $this->postJson('/pos/purchase-orders/products', ['name' => 'New cable', 'cost' => '2.50', 'price' => '9.99', 'vat' => 2000])->assertCreated()->assertJson(['cost' => '2.50']);
        $this->assertSame([250, 999, 1], array_map('intval', array_values((array) DB::table('ra_products')->where('name', 'New cable')->first(['cost_pence', 'price_pence', 'is_active']))));
        $this->postJson('/pos/purchase-orders/products', ['name' => 'Copy', 'sku' => 'SCREEN', 'cost' => '1', 'price' => '2', 'vat' => 0])->assertStatus(422);
        $this->post('/pos/purchase-orders/suppliers/'.$this->supplier, ['name' => 'Renamed Parts', 'phone' => '0100'])->assertSessionHasNoErrors();
        $this->get('/pos/purchase-orders/suppliers')->assertSee('Renamed Parts');
        $this->add('supplier-'.$this->supplier, [$this->p => ['on' => 1, 'quantity' => 5, 'cost' => '20']]);
        $o = DB::table('ra_purchase_orders')->sole();
        foreach ([$this->a->id => 'Cracked on arrival', $this->b->id => 'Other branch fault'] as $branch => $why) DB::table('ra_supplier_rmas')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch, 'ra_purchase_order_id' => $o->id, 'ra_purchase_order_line_id' => 1, 'ra_product_id' => $this->p, 'created_by' => $this->owner->id, 'status' => 'requested', 'quantity' => 1, 'reason' => $why, 'request_key' => $why, 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/pos/purchase-orders/returns')->assertOk()->assertSee('Cracked on arrival')->assertDontSee('Other branch fault');
        $this->get('/pos/purchase-orders/returns?status=dispatched')->assertDontSee('Cracked on arrival');
    }

    public function test_other_shops_branches_roles_and_switch(): void
    {
        $this->actingAs($this->owner);
        $this->add('supplier-'.$this->supplier, [$this->p => ['on' => 1, 'quantity' => 5, 'cost' => '20']]);
        $id = DB::table('ra_purchase_orders')->value('id');
        $this->actingAs($this->manager)->get('/pos/purchase-orders/low-stock?branch='.$this->b->id)->assertForbidden();
        $this->add('supplier-'.$this->supplier, [$this->p => ['on' => 1, 'quantity' => 1, 'cost' => '1']], ['branch' => $this->b->id])->assertSessionHasErrors('branch');
        [$os, $other, $ob] = $this->make('other');
        $this->actingAs($other);
        $this->post("/pos/purchase-orders/$id/details", ['paid' => '1'])->assertNotFound();
        $this->post('/pos/purchase-orders/suppliers/'.$this->supplier, ['name' => 'X'])->assertNotFound();
        $theirs = $this->supplier($os, 'Theirs');
        $this->add('supplier-'.$this->supplier, [$this->p => ['on' => 1, 'quantity' => 1, 'cost' => '1']], ['branch' => $ob->id])->assertSessionHasErrors('to');
        $this->add('supplier-'.$theirs, [$this->p => ['on' => 1, 'quantity' => 1, 'cost' => '1']], ['branch' => $ob->id])->assertSessionHasErrors('items');
        $this->add('draft-'.$id, [$this->p => ['on' => 1, 'quantity' => 1, 'cost' => '1']], ['branch' => $ob->id])->assertSessionHasErrors();
        $this->assertSame(1, DB::table('ra_purchase_orders')->count());
        $this->actingAs($this->staff('cashier'))->get('/pos/purchase-orders/low-stock')->assertForbidden();
        DB::table('ra_feature_preferences')->delete();
        $this->actingAs($this->owner);
        foreach (['low-stock', 'suppliers', 'returns'] as $u) $this->get('/pos/purchase-orders/'.$u)->assertForbidden();
        $this->get('/pos/purchase-orders')->assertOk()->assertDontSee('New product')->assertDontSee('es-tabs', false);
        $this->get("/pos/purchase-orders/$id")->assertOk()->assertDontSee('Delivery and payment');
    }
}
