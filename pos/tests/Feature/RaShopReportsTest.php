<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\Reports\RaSaleCosts;
use App\Services\Reports\RaShopReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Detailed reports and expenses. Synthetic data only. */
class RaShopReportsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $manager; private int $case; private int $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-15 12:00:00');
        [$this->shop, $this->owner, $this->a] = $this->make('rep');
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Rep Two', 'is_active' => true]);
        $this->manager = User::create(['name' => 'Rep Manager', 'email' => 'rep-m@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'user_id' => $this->manager->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->case = $this->product('CASE', 'Clear case', 'Cases', 1200, 300);
        $this->phone = $this->product('PHONE', 'Used phone', 'Phones', 12000, 9999);
    }

    private function make(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug).' Shop', 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $o = User::create(['name' => ucfirst($slug).' Owner', 'email' => $slug.'-o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        foreach (['expenses', 'shop-reports'] as $f) DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $s->id, 'feature' => $f, 'enabled' => true]);
        return [$s, $o, RaBranch::create(['ra_shop_id' => $s->id, 'name' => ucfirst($slug).' One', 'is_active' => true])];
    }

    private function product(string $sku, string $name, string $cat, int $price, int $cost): int
    {
        return DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => $sku, 'name' => $name, 'category' => $cat, 'price_pence' => $price, 'cost_pence' => $cost, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** One line; VAT is a sixth of the price. */
    private function sale(int $product, int $qty, int $unit, string $at = '2026-07-14 10:00:00', ?RaBranch $branch = null, ?int $unitId = null, ?int $customer = null): array
    {
        $t = $qty * $unit; $v = intdiv($t, 6);
        $s = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => ($branch ?? $this->a)->id, 'user_id' => $this->owner->id, 'ra_customer_id' => $customer, 'subtotal_pence' => $t - $v, 'vat_pence' => $v, 'total_pence' => $t, 'paid_pence' => $t, 'change_pence' => 0, 'payment_method' => 'cash', 'status' => 'completed', 'created_at' => $at, 'updated_at' => $at]);
        DB::table('ra_payments')->insert(['ra_sale_id' => $s, 'method' => 'cash', 'amount_pence' => $t, 'created_at' => $at, 'updated_at' => $at]);
        $p = DB::table('ra_products')->find($product);
        return [$s, DB::table('ra_sale_lines')->insertGetId(['ra_sale_id' => $s, 'ra_product_id' => $product, 'ra_serial_unit_id' => $unitId, 'product_name' => $p->name, 'sku' => $p->sku, 'quantity' => $qty, 'unit_pence' => $unit, 'line_pence' => $t, 'vat_bps' => 2000, 'vat_pence' => $v, 'created_at' => $at, 'updated_at' => $at])];
    }

    private function row(string $table, array $d): int
    {
        return DB::table($table)->insertGetId($d + ['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'created_at' => '2026-07-14 11:00:00', 'updated_at' => now()]);
    }

    private function creditOne(int $sale, int $line, int $qty, int $amount, bool $restock): void
    {
        $vat = intdiv($amount, 6);
        $at = ['ra_branch_id' => DB::table('ra_sales')->where('id', $sale)->value('ra_branch_id')];
        $ret = $this->row('ra_sale_returns', $at + ['ra_sale_id' => $sale, 'created_by' => $this->owner->id, 'status' => 'refunded', 'reason' => 'x']);
        DB::table('ra_sale_return_lines')->insert(['ra_sale_return_id' => $ret, 'ra_sale_line_id' => $line, 'quantity' => $qty, 'amount_pence' => $amount, 'vat_pence' => $vat, 'restock' => $restock, 'condition' => 'good', 'created_at' => now(), 'updated_at' => now()]);
        $ref = $this->row('ra_sale_refunds', $at + ['ra_sale_id' => $sale, 'ra_sale_return_id' => $ret, 'created_by' => $this->owner->id, 'amount_pence' => $amount, 'method' => 'cash', 'status' => 'completed', 'reason' => 'x', 'idempotency_key' => (string) Str::uuid(), 'completed_at' => '2026-07-14 12:00:00']);
        $this->row('ra_credit_notes', $at + ['ra_sale_id' => $sale, 'ra_sale_return_id' => $ret, 'ra_sale_refund_id' => $ref, 'total_pence' => $amount, 'vat_pence' => $vat, 'net_pence' => $amount - $vat, 'issued_at' => '2026-07-14 12:00:00']);
    }

    private function figures(?array $branches = null, string $from = '2026-07-01', string $to = '2026-07-15'): array
    {
        return app(RaShopReports::class)->figures($this->shop->id, $from, $to, $branches);
    }

    public function test_off_by_default_roles_and_shops(): void
    {
        DB::table('ra_feature_preferences')->where('ra_shop_id', $this->shop->id)->delete();
        foreach (['/pos/reports/all', '/pos/reports/view/items', '/pos/expenses'] as $p) $this->actingAs($this->owner)->get($p)->assertForbidden();
        foreach (['expenses', 'shop-reports'] as $f) DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop->id, 'feature' => $f, 'enabled' => true]);
        $this->actingAs($this->manager)->get('/pos/reports/all')->assertOk()->assertDontSee('Profit and loss')->assertSee('Sales by item');
        $this->get('/pos/reports/view/profit')->assertForbidden();
        $this->get('/pos/reports/view/items?branch='.$this->b->id)->assertForbidden();
        $this->get('/pos/reports/view/nonsense')->assertNotFound();
    }

    public function test_profit_adds_up_and_past_costs_never_move(): void
    {
        [$s, $l] = $this->sale($this->case, 5, 1200);                 // £50 net, cost £15
        $this->creditOne($s, $l, 2, 2400, true);                      // -£20 net, £6 cost back
        [$s2, $l2] = $this->sale($this->case, 1, 1200, '2026-07-14 13:00:00', $this->b);
        $this->creditOne($s2, $l2, 1, 1200, false);                   // broken: money back, cost lost
        RaSaleCosts::stamp();
        DB::table('ra_products')->where('id', $this->case)->update(['cost_pence' => 900]);
        $rep = $this->row('ra_repairs', ['created_by' => $this->owner->id, 'device_brand' => 'A', 'device_model' => 'B', 'fault' => 'Screen', 'quote_pence' => 6000, 'status' => 'collected'] + $this->customerFor());
        $this->row('ra_repair_parts', ['ra_repair_id' => $rep, 'ra_product_id' => $this->case, 'quantity' => 2, 'unit_cost_pence' => 250, 'user_id' => $this->owner->id, 'request_key' => (string) Str::uuid(), 'movement_id' => $this->row('ra_stock_movements', ['ra_product_id' => $this->case, 'user_id' => $this->owner->id, 'quantity_change' => -2, 'reason' => 'repair_part'])]);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $rep, 'user_id' => $this->owner->id, 'old_status' => 'completed', 'new_status' => 'collected', 'created_at' => '2026-07-14 09:00:00', 'updated_at' => now()]);
        $f = $this->figures();
        $this->assertSame([6000, 3000, 3000, 1200, 500], [$f['sales_net'], $f['credits_net'], $f['income'], $f['cost'], $f['parts']]);
        $this->assertSame(1300, $f['gross_profit']);
        $this->assertStringContainsString('1 finished repair priced at £60.00', implode(' ', $f['notes']));
        // One branch only.
        $this->assertSame([3000, 900], [$this->figures([$this->a->id])['income'], $this->figures([$this->a->id])['cost']]);
        $html = $this->actingAs($this->owner)->get('/pos/reports/view/profit?from=2026-07-01&to=2026-07-15')->assertOk()->assertSee('Gross profit')->assertSee('£13.00');
        $csv = $this->get('/pos/reports/view/items?from=2026-07-01&to=2026-07-15&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Clear case",CASE,6,3,30,12,18,60', $csv);
        $this->assertStringStartsWith('PK', $this->get('/pos/reports/view/items?format=xlsx')->assertOk()->streamedContent());
    }

    private function customerFor(): array
    {
        return ['ra_customer_id' => DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Sample Person', 'first_source' => 'referral', 'created_at' => now(), 'updated_at' => now()])];
    }

    public function test_device_cost_and_estimates(): void
    {
        $unit = $this->row('ra_serial_units', ['ra_product_id' => $this->phone, 'serial' => '490154203237518', 'status' => 'sold']);
        $this->row('ra_catalog_buy_intakes', ['product_id' => $this->phone, 'created_by' => $this->owner->id, 'serial_unit_id' => $unit, 'imei_serial' => '490154203237518', 'acquisition_pence' => 4000, 'payment_method' => 'cash', 'status' => 'completed'] + ['customer_id' => $this->customerFor()['ra_customer_id']]);
        [$s] = $this->sale($this->phone, 1, 12000, '2026-07-14 10:00:00', null, $unit);
        DB::table('ra_serial_units')->where('id', $unit)->update(['ra_sale_id' => $s]);
        $this->sale($this->case, 1, 1200, '2026-07-02 10:00:00'); // first seen long after it was sold
        $f = $this->figures();
        $this->assertSame(4300, $f['cost']);
        $this->assertStringContainsString('1 older sold line uses', implode(' ', $f['notes']));
        $r = app(RaShopReports::class)->build('tradeins', $this->shop->id, '2026-07-01', '2026-07-15', null);
        $this->assertSame([4000, 12000, 6000], array_slice($r['rows'][0], 5, 3));
    }

    public function test_invoice_counts_unless_already_sold_at_the_till(): void
    {
        $rep = $this->row('ra_repairs', ['created_by' => $this->owner->id, 'device_brand' => 'A', 'device_model' => 'B', 'fault' => 'x', 'quote_pence' => 6000, 'status' => 'collected'] + $this->customerFor());
        $cols = \Illuminate\Support\Facades\Schema::getColumnListing('ra_repair_issued_invoices');
        DB::statement(DB::getDriverName() === 'sqlite' ? 'PRAGMA defer_foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS = 0'); // the draft and approval rows are not needed here
        $this->row('ra_repair_issued_invoices', array_intersect_key(['ra_repair_id' => $rep, 'ra_customer_id' => DB::table('ra_customers')->value('id'), 'ra_repair_invoice_draft_id' => 1, 'ra_repair_charge_authorization_id' => 1, 'issued_by' => $this->owner->id, 'invoice_sequence' => 1, 'invoice_number' => 'T-1',
            'gross_pence' => 6000, 'net_pence' => 5000, 'vat_pence' => 1000, 'vat_treatment' => 'standard', 'tax_reason' => 'x', 'currency' => 'GBP', 'customer_name_snapshot' => 'S', 'repair_description_snapshot' => 'x', 'status' => 'issued', 'issued_at' => '2026-07-14 10:00:00'], array_flip($cols)));
        if (DB::getDriverName() !== 'sqlite') DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        $this->assertSame(5000, $this->figures()['income']);
        [$s] = $this->sale($this->case, 1, 6000);
        $this->row('ra_repair_sale_links', ['ra_repair_id' => $rep, 'ra_sale_id' => $s, 'linked_by' => $this->owner->id, 'evidence_reference' => 'x', 'reason' => 'x']);
        $this->assertSame(5000, $this->figures()['income']);
    }

    public function test_every_report_opens_empty_and_full(): void
    {
        $open = function () {
            foreach (RaShopReports::LIST as $k => $d) $this->actingAs($this->owner)->get("/pos/reports/view/$k?from=2026-07-01&to=2026-07-15")->assertOk()->assertSee($d[0]);
        };
        $open();
        $c = $this->customerFor()['ra_customer_id'];
        [$s, $l] = $this->sale($this->case, 2, 1200, '2026-07-14 23:30:00', null, null, $c); // 00:30 on the 15th in the UK
        $this->creditOne($s, $l, 1, 1200, true);
        $this->row('ra_repairs', ['ra_customer_id' => $c, 'created_by' => $this->owner->id, 'device_brand' => 'Sample', 'device_model' => 'One', 'fault' => 'No power', 'quote_pence' => 4500, 'status' => 'received']);
        $this->row('ra_stocks', ['ra_product_id' => $this->case, 'quantity' => 4]);
        $this->row('ra_stock_movements', ['ra_product_id' => $this->case, 'user_id' => $this->owner->id, 'quantity_change' => -1, 'reason' => 'stock_count']);
        $this->row('ra_cash_sessions', ['opened_by' => $this->owner->id, 'status' => 'open', 'opening_pence' => 5000, 'opened_at' => '2026-07-14 08:00:00']);
        $open();
        $b = fn ($k) => app(RaShopReports::class)->build($k, $this->shop->id, '2026-07-15', '2026-07-15', null);
        $this->assertSame([['Wed 15 Jul 2026', 1, 2400, 0, 2400, 400]], $b('revenue')['rows']);
        $this->assertSame([['Cash', 1, 2400, 0, 2400]], $b('payments')['rows']);
        $this->assertSame(['Referral', 1, 1, 2400, 0], $b('sources')['rows'][0]);
        $this->assertSame(['Cases', 1, 4, 1200, 4800], $b('stock')['rows'][0]);
    }

    public function test_stars_are_personal(): void
    {
        $this->actingAs($this->owner)->post('/pos/reports/view/items/star');
        $this->get('/pos/reports/all')->assertSee('Starred');
        $this->actingAs($this->manager)->get('/pos/reports/all')->assertDontSee('Starred');
        $this->actingAs($this->owner)->post('/pos/reports/view/items/star');
        $this->assertSame(0, DB::table('ra_report_favourites')->count());
    }

    public function test_expenses(): void
    {
        $this->actingAs($this->owner)->get('/pos/expenses')->assertOk()->assertSee('Rent');
        $cat = DB::table('ra_expense_categories')->where('name', 'Rent')->value('id');
        $body = ['paid_to' => 'Sample Landlord', 'category_id' => $cat, 'total' => '120.00', 'vat' => '20', 'spent_on' => '2026-07-10', 'method' => 'bank', 'request_key' => (string) Str::uuid()];
        $this->post('/pos/expenses', $body)->assertSessionHasNoErrors();
        $this->post('/pos/expenses', $body); // sent twice
        $this->assertSame(1, DB::table('ra_expenses')->count());
        $new = fn ($x) => ['request_key' => (string) Str::uuid()] + $x + $body;
        $this->post('/pos/expenses', $new(['vat' => '120']))->assertSessionHasErrors('vat');
        $this->post('/pos/expenses', $new(['spent_on' => '2026-07-16']))->assertSessionHasErrors('spent_on');
        $this->assertSame([10000, -10000], [$this->figures()['expenses_total'], $this->figures()['net_profit']]);
        // A manager sees and records their own branch only, never whole-shop costs.
        $this->get('/pos/expenses'); // clears the typed-in values kept after the last error
        $this->actingAs($this->manager)->get('/pos/expenses')->assertOk()->assertDontSee('Sample Landlord');
        $this->post('/pos/expenses', $new([]))->assertSessionHasErrors('branch_id');
        $this->post('/pos/expenses', $new(['branch_id' => $this->b->id]))->assertForbidden();
        $this->post('/pos/expenses', $new(['branch_id' => $this->a->id]))->assertSessionHasNoErrors();
        $this->delete('/pos/expenses/'.DB::table('ra_expenses')->min('id'))->assertForbidden();
        $this->post('/pos/expenses/categories', ['name' => 'Mine'])->assertForbidden();
        // A till cash out becomes one expense, with the till's own amount.
        $cash = $this->row('ra_cash_entries', ['type' => 'cash_out', 'amount_pence' => -750, 'actor_id' => $this->owner->id, 'reason' => 'Milk', 'source_id' => 1]);
        $this->get('/pos/expenses?cash='.$cash)->assertOk()->assertSee('£7.50');
        $this->post('/pos/expenses', $new(['cash_entry_id' => $cash, 'total' => '999', 'vat' => null]))->assertSessionHasNoErrors();
        $this->assertSame(750, (int) DB::table('ra_expenses')->where('ra_cash_entry_id', $cash)->value('total_pence'));
        $this->post('/pos/expenses', $new(['cash_entry_id' => $cash, 'vat' => null]))->assertSessionHasErrors('cash_entry_id');
        $id = DB::table('ra_expenses')->where('ra_cash_entry_id', $cash)->value('id');
        [, $other] = $this->make('reptwo');
        $this->actingAs($other)->delete("/pos/expenses/$id")->assertNotFound();
        $this->actingAs($this->manager)->delete("/pos/expenses/$id")->assertSessionHasNoErrors();
        $this->post('/pos/expenses', $new(['cash_entry_id' => $cash, 'vat' => null]))->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/pos/expenses/categories', ['name' => 'rent'])->assertSessionHasErrors('name');
        $this->post('/pos/expenses/categories', ['name' => 'Coffee'])->assertSessionHasNoErrors();
    }
}
