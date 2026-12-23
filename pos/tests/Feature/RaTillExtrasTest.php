<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\Reports\RaShopReports;
use App\Services\Till\RaTillExtras as X;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Quick items, bills, unlocks, special orders and repairs at the till. Synthetic data only; nothing is paid or unlocked. */
class RaTillExtrasTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $cashier; private int $customer; private int $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-15 12:00:00');
        [$this->shop, $this->owner, $this->a] = $this->make('till');
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'Two', 'is_active' => true]);
        $this->cashier = $this->staff('cashier');
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sample Person', 'created_at' => now(), 'updated_at' => now()]);
        $this->case = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => 'CASE', 'name' => 'Sample case', 'price_pence' => 1200, 'cost_pence' => 400, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $this->case, 'quantity' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function make(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $o = User::create(['name' => ucfirst($slug).' Owner', 'email' => $slug.'-o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $s->id, 'feature' => 'till-extras', 'enabled' => true]);
        return [$s->id, $o, RaBranch::create(['ra_shop_id' => $s->id, 'name' => ucfirst($slug).' One', 'is_active' => true])];
    }

    private function staff(string $role, string $n = ''): User
    {
        $u = User::create(['name' => 'Till '.$role.$n, 'email' => "till-$role$n@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => $role, 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function repair(array $d = []): int
    {
        return DB::table('ra_repairs')->insertGetId($d + ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_customer_id' => $this->customer, 'created_by' => $this->owner->id, 'device_brand' => 'Sample', 'device_model' => 'One', 'fault' => 'Screen', 'quote_pence' => 6000, 'status' => 'ready', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function add(array $d, ?User $u = null)
    {
        return $this->actingAs($u ?? $this->cashier)->postJson('/pos/checkout/extras', $d + ['branch_id' => $this->a->id]);
    }

    private function ids($response): array { return array_column($response->assertOk()->json('items'), 'id'); }

    private function sell(array $ids, array $d = [], ?User $u = null)
    {
        $items = array_map(fn ($i) => is_array($i) ? $i : ['product_id' => $i, 'quantity' => 1], $ids);
        return $this->actingAs($u ?? $this->cashier)->post(route('ra.checkout.complete'), $d + ['branch_id' => $this->a->id, 'customer_id' => $this->customer, 'checkout_token' => (string) Str::uuid(), 'payment_method' => 'card_recorded', 'items' => $items]);
    }

    private function sale(): object { return DB::table('ra_sales')->latest('id')->first(); }

    public function test_off_means_the_till_is_unchanged(): void
    {
        $id = $this->ids($this->add(['kind' => 'quick', 'name' => 'Clean', 'price' => '5']))[0];
        DB::table('ra_feature_preferences')->delete();
        $this->actingAs($this->owner)->get('/pos/checkout')->assertOk()->assertDontSee('Pay a bill')->assertDontSee('id="tx"', false);
        foreach (['/pos/checkout/jobs', '/pos/checkout/quick-items'] as $p) $this->get($p)->assertForbidden();
        $this->add(['kind' => 'quick', 'name' => 'Clean', 'price' => '5'])->assertForbidden();
        $this->sell([$id])->assertSessionHasErrors('items');
        $this->sell([$this->case])->assertSessionHasNoErrors();
        $this->assertSame(9, (int) DB::table('ra_stocks')->value('quantity'));
    }

    public function test_both_till_pages_show_the_buttons(): void
    {
        foreach ([true, false] as $simple) {
            config(['ra_layouts.simple_checkout' => $simple]);
            $this->actingAs($this->owner)->get('/pos/checkout')->assertOk()->assertSee('Pay a bill')->assertSee('id="tx"', false)->assertSee('Repair ticket');
        }
    }

    public function test_bill_is_passed_on_and_only_the_fee_is_income(): void
    {
        $ids = $this->ids($this->add(['kind' => 'bill', 'provider' => 'Sample Energy', 'account' => '123', 'price' => '40.00', 'fee' => '1.20']));
        $this->assertCount(2, $ids);
        $this->sell([...$ids, $this->case])->assertSessionHasNoErrors();
        $sale = $this->sale();
        // VAT on the fee and the case only: 20p + £2.00.
        $this->assertSame([5320, 220, 5320], [(int) $sale->total_pence, (int) $sale->vat_pence, (int) $sale->paid_pence]);
        $lines = DB::table('ra_sale_lines as l')->join('ra_sale_line_costs as c', 'c.ra_sale_line_id', '=', 'l.id')->orderBy('l.id')->pluck('c.unit_cost_pence', 'l.sku')->all();
        $this->assertSame(4000, (int) $lines['RA-TILL-BILL']);
        $this->assertSame(0, (int) $lines['RA-TILL-FEE']);
        $this->assertSame(4000, X::passedOn((int) $sale->id));
        foreach (['/pos/checkout', '/pos/products', route('ra.sales.show', $sale->id)] as $p) $this->get($p)->assertOk()->assertDontSee('RA-TILL-BILL');
        $this->assertFalse((bool) DB::table('ra_products')->where('sku', 'RA-TILL-BILL')->value('is_active'));
        $this->assertSame(9, (int) DB::table('ra_stocks')->sum('quantity'));
        $this->assertSame(1, DB::table('ra_stocks')->count());
        $this->get(route('ra.sales.show', $sale->id))->assertOk()->assertSee('Bill payment: Sample Energy, ref 123');
        // The line cannot be sold twice.
        $this->sell($ids)->assertSessionHasErrors('items');
        $this->assertSame(1, DB::table('ra_sales')->count());
    }

    public function test_discounts_never_touch_a_bill(): void
    {
        config(['ra_till_discounts.enabled' => true]);
        if (!\App\Services\RaTillDiscounts::available()) $this->markTestSkipped('Till discounts are not available.');
        $ids = $this->ids($this->add(['kind' => 'bill', 'provider' => 'Sample Energy', 'account' => '123', 'price' => '40.00'], $this->owner));
        $items = [['product_id' => $ids[0], 'quantity' => 1], ['product_id' => $this->case, 'quantity' => 1]];
        $this->postJson(route('ra.checkout.amount_due'), ['items' => $items, 'discount_percent' => 10, 'discount_reason' => 'Regular customer'])->assertOk()->assertJson(['base_pence' => 5200, 'discount_pence' => 120, 'total_pence' => 5080]);
        $this->sell([...$ids, $this->case], ['discount_percent' => 10, 'discount_reason' => 'Regular customer'], $this->owner)->assertSessionHasNoErrors();
        $this->assertSame(5080, (int) $this->sale()->total_pence);
        $this->assertSame(120, (int) DB::table('ra_sale_discounts')->value('discount_pence'));
    }

    public function test_quick_items_saved_and_typed(): void
    {
        $this->actingAs($this->owner)->post('/pos/checkout/quick-items', ['name' => 'Data transfer', 'price' => '15', 'cost' => '2', 'vat' => 2000])->assertSessionHasNoErrors();
        $this->post('/pos/checkout/quick-items', ['name' => 'Odd job', 'price' => '', 'vat' => 0])->assertSessionHasNoErrors();
        [$a, $b] = X::quickItems($this->shop)->all();
        $this->get('/pos/checkout')->assertSee('Data transfer');
        $this->get('/pos/checkout/quick-items')->assertOk()->assertSee('Odd job');
        $x = $this->ids($this->add(['kind' => 'quick', 'preset' => $a->id, 'price' => '1']))[0]; // the saved price wins
        $this->add(['kind' => 'quick', 'preset' => $b->id])->assertStatus(422);
        $y = $this->ids($this->add(['kind' => 'quick', 'preset' => $b->id, 'price' => '7.50']))[0];
        $this->add(['kind' => 'quick', 'price' => '7.50'])->assertStatus(422);
        $this->sell([['product_id' => $x, 'quantity' => 2], $y])->assertSessionHasNoErrors();
        $this->assertSame([3750, 500], [(int) $this->sale()->total_pence, (int) $this->sale()->vat_pence]);
        $this->actingAs($this->cashier)->get('/pos/checkout/quick-items')->assertForbidden();
        [, $other] = $this->make('other');
        $this->actingAs($other)->post("/pos/checkout/quick-items/{$a->id}", ['name' => 'Mine', 'vat' => 0])->assertNotFound();
        $this->delete("/pos/checkout/quick-items/{$a->id}")->assertNotFound();
        $this->actingAs($this->owner)->delete("/pos/checkout/quick-items/{$a->id}")->assertSessionHasNoErrors();
        $this->assertCount(1, X::quickItems($this->shop));
    }

    public function test_unlock_and_order_become_jobs(): void
    {
        $this->add(['kind' => 'unlock', 'device' => 'Sample One', 'imei' => '123456789012345', 'price' => '20'])->assertStatus(422)->assertJsonValidationErrors('imei');
        $u = $this->ids($this->add(['kind' => 'unlock', 'device' => 'Sample One', 'imei' => '490154203237518', 'network' => 'Sample Net', 'price' => '20', 'cost' => '8']))[0];
        // A cashier cannot set costs.
        $this->assertSame(0, (int) DB::table('ra_till_extras')->where('id', -$u)->value('cost_pence'));
        $o = $this->ids($this->add(['kind' => 'order', 'name' => 'Rear glass', 'price' => '30', 'expected' => '2026-07-20', 'supplier' => 'Sample Parts', 'cost' => '11'], $this->owner))[0];
        $this->get('/pos/checkout/jobs')->assertOk()->assertDontSee('Rear glass'); // not sold yet
        $this->sell([$u, $o])->assertSessionHasNoErrors();
        $this->assertSame(1100, (int) DB::table('ra_sale_line_costs as c')->join('ra_sale_lines as l', 'l.id', '=', 'c.ra_sale_line_id')->where('l.sku', 'RA-TILL-ORDER')->value('unit_cost_pence'));
        $this->get('/pos/checkout/jobs')->assertOk()->assertSee('490154203237518')->assertSee('20 Jul 2026')->assertSee('Sample Person');
        $this->get('/pos/checkout/jobs?kind=order')->assertSee('Rear glass')->assertDontSee('490154203237518');
        $this->assertSame(2, X::toDo($this->shop, [$this->a->id]));
        $this->post('/pos/checkout/jobs/'.-$u, ['status' => 'arrived'])->assertSessionHasErrors('status');
        $this->post('/pos/checkout/jobs/'.-$u, ['status' => 'done', 'note' => 'Code sent'])->assertSessionHasNoErrors();
        $this->get('/pos/checkout/jobs')->assertDontSee('490154203237518');
        $this->get('/pos/checkout/jobs?show=all')->assertSee('Code sent');
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'till_job.updated')->count());
        [, $other] = $this->make('other');
        $this->actingAs($other)->post('/pos/checkout/jobs/'.-$u, ['status' => 'todo'])->assertNotFound();
        $this->get('/pos/checkout/jobs?show=all')->assertDontSee('Rear glass');
    }

    public function test_repair_ticket_paid_in_parts_and_never_twice(): void
    {
        $id = $this->repair();
        $far = $this->repair(['ra_branch_id' => $this->b->id]);
        $q = fn ($v) => $this->actingAs($this->cashier)->getJson('/pos/checkout/extras/repair?branch_id='.$this->a->id.'&q='.urlencode($v));
        foreach (["#RA-R$id", "ra-r$id", (string) $id, \App\Support\RaRepairSlug::key($id)] as $v) $q($v)->assertOk()->assertJson(['id' => $id, 'due' => '60.00', 'customer' => 'Sample Person']);
        $q("$far")->assertStatus(422);
        $q((string) $this->repair(['quote_pence' => 0]))->assertStatus(422);
        $q((string) $this->repair(['status' => 'cancelled']))->assertStatus(422);
        $this->add(['kind' => 'repair', 'repair' => "$id", 'price' => '61'])->assertStatus(422);
        $part = $this->add(['kind' => 'repair', 'repair' => "$id", 'price' => '20'])->assertOk();
        $this->assertSame($this->customer, $part->json('customer.id'));
        $both = $this->ids($this->add(['kind' => 'repair', 'repair' => "$id", 'price' => '60']))[0]; // a second basket at the same time
        $two = $this->ids($this->add(['kind' => 'repair', 'repair' => (string) $this->repair(), 'price' => '60']))[0];
        $this->sell([$part->json('items.0.id'), $two])->assertSessionHasErrors('items');
        $this->sell([$part->json('items.0.id'), $this->case])->assertSessionHasNoErrors();
        $first = $this->sale();
        $this->sell([$both])->assertSessionHasErrors('items');
        $q("$id")->assertJson(['due' => '40.00']);
        $this->assertSame('ready', DB::table('ra_repairs')->where('id', $id)->value('status'));
        $this->assertSame((int) $first->id, (int) DB::table('ra_repair_sale_links')->where('ra_repair_id', $id)->value('ra_sale_id'));
        $this->assertSame(0, DB::table('ra_repair_events')->where('ra_repair_id', $id)->whereColumn('old_status', '!=', 'new_status')->count());
        $this->actingAs($this->owner)->get(route('ra.repairs.show', \App\Support\RaRepairSlug::key($id)))->assertOk()->assertSee('£20.00')->assertSee('Take £40.00 at the till');
        $rest = $this->ids($this->add(['kind' => 'repair', 'repair' => "$id", 'price' => '40']))[0];
        $this->sell([$rest])->assertSessionHasNoErrors();
        $q("$id")->assertStatus(422);
        $this->assertSame((int) $this->sale()->id, X::paidAtTill(DB::table('ra_repairs')->find($id)));
        // A refund of the case leaves the repair paid; a refund of the repair does not.
        $refund = function (int $line, int $amount) use ($first) {
            $r = DB::table('ra_sale_returns')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_sale_id' => $first->id, 'created_by' => $this->owner->id, 'status' => 'approved', 'reason' => 'Test', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_sale_return_lines')->insert(['ra_sale_return_id' => $r, 'ra_sale_line_id' => $line, 'quantity' => 1, 'amount_pence' => $amount, 'vat_pence' => 0, 'restock' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_sale_refunds')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_sale_id' => $first->id, 'ra_sale_return_id' => $r, 'created_by' => $this->owner->id, 'amount_pence' => $amount, 'method' => 'cash', 'status' => 'completed', 'reason' => 'Test', 'idempotency_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        };
        $line = fn ($sku) => (int) DB::table('ra_sale_lines')->where('ra_sale_id', $first->id)->where('sku', $sku)->value('id');
        $refund($line('CASE'), 1200);
        $this->assertSame(0, X::repairDue(DB::table('ra_repairs')->find($id)));
        $refund($line(X::REPAIR_SKU), 2000);
        $this->assertSame(2000, X::repairDue(DB::table('ra_repairs')->find($id)));
        $this->assertNull(X::paidAtTill(DB::table('ra_repairs')->find($id)));
    }

    public function test_a_repair_paid_at_the_till_can_be_handed_over_after_its_checks(): void
    {
        $id = $this->repair(['status' => 'completed']);
        $manager = $this->staff('manager');
        $hand = fn () => $this->actingAs($manager)->post(route('ra.w82.handover', $id), ['receiver_name' => 'Sample Person', 'method' => 'customer_collection', 'payment_basis' => 'verified_invoice', 'identity_checked' => 1, 'confirmed' => 1]);
        $x = $this->ids($this->add(['kind' => 'repair', 'repair' => "$id", 'price' => '60']))[0];
        $hand()->assertStatus(423);
        $this->sell([$x])->assertSessionHasNoErrors();
        $hand()->assertStatus(423); // paid, but no quality check or identity yet
        $qc = DB::table('ra_repair_qc_checks')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_repair_id' => $id, 'recorded_by' => $this->cashier->id, 'result' => 'pass', 'checks' => '{}', 'notes' => 'Fine', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_repair_qc_approvals')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_repair_id' => $id, 'ra_repair_qc_check_id' => $qc, 'approved_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $hand()->assertStatus(423);
        DB::table('ra_repair_collection_identity_checks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_repair_id' => $id, 'recorded_by' => $this->cashier->id, 'reviewed_by' => $this->owner->id, 'recipient_name' => 'Sample Person', 'recipient_relation' => 'customer', 'verification_method' => 'photo_id', 'evidence_reference' => 'TEST-1', 'notes' => 'Seen', 'status' => 'verified', 'reviewed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->get(route('ra.w82.qc.show', $id))->assertOk()->assertSee('Paid in full at the till');
        $hand()->assertRedirect();
        $this->assertSame('collected', DB::table('ra_repairs')->where('id', $id)->value('status'));
        $h = DB::table('ra_repair_handovers')->first();
        $this->assertSame(['linked_sale', (int) $this->sale()->id], [$h->payment_basis, (int) $h->ra_sale_id]);
    }

    public function test_other_shops_and_branches_cannot_use_a_line(): void
    {
        $id = $this->ids($this->add(['kind' => 'quick', 'name' => 'Clean', 'price' => '5']))[0];
        $this->add(['kind' => 'quick', 'name' => 'Clean', 'price' => '5', 'branch_id' => $this->b->id])->assertStatus(422);
        $this->sell([$id], ['branch_id' => $this->b->id], $this->owner)->assertSessionHasErrors('items');
        [, $other, $branch] = $this->make('other');
        $this->sell([$id], ['branch_id' => $branch->id, 'customer_id' => null], $other)->assertSessionHasErrors('items');
        $this->actingAs($this->staff('technician'))->postJson('/pos/checkout/extras', ['branch_id' => $this->a->id, 'kind' => 'quick', 'name' => 'Clean', 'price' => '5'])->assertForbidden();
        $this->sell([['product_id' => $id, 'quantity' => 1], ['product_id' => $id, 'quantity' => 1]])->assertSessionHasErrors('items');
        $bill = $this->ids($this->add(['kind' => 'bill', 'provider' => 'Sample', 'account' => '1', 'price' => '5']))[0];
        $this->sell([['product_id' => $bill, 'quantity' => 2]])->assertSessionHasErrors('items');
        $this->assertSame(0, DB::table('ra_sales')->count());
    }

    public function test_a_basket_can_be_kept_for_later(): void
    {
        $id = $this->ids($this->add(['kind' => 'quick', 'name' => 'Clean screen', 'price' => '5']))[0];
        $this->post(route('ra.checkout.drafts.save'), ['branch_id' => $this->a->id, 'items' => [['product_id' => $id, 'quantity' => 1], ['product_id' => $this->case, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $this->get('/pos/checkout?draft='.DB::table('ra_checkout_drafts')->value('id'))->assertOk()->assertSee('Clean screen');
        $this->sell([$id, $this->case], ['draft_id' => DB::table('ra_checkout_drafts')->value('id')])->assertSessionHasNoErrors();
        $this->assertSame(1700, (int) $this->sale()->total_pence);
    }

    public function test_profit_report_counts_a_till_repair_once(): void
    {
        $id = $this->repair(['status' => 'completed']);
        $x = $this->ids($this->add(['kind' => 'repair', 'repair' => "$id", 'price' => '60']))[0];
        $bill = $this->ids($this->add(['kind' => 'bill', 'provider' => 'Sample', 'account' => '1', 'price' => '100', 'fee' => '2.40']));
        $this->sell([$x, ...$bill])->assertSessionHasNoErrors();
        $f = app(RaShopReports::class)->figures($this->shop, '2026-07-01', '2026-07-31', null);
        // Repair £50 + fee £2 ex VAT; the £100 bill is income and cost.
        $this->assertSame(5200, $f['gross_profit']);
    }
}
