<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{PhoneSale, PhoneStock, PhoneTrade};
use App\Services\Reports\RaSaleCosts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http, Mail};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Phones by IMEI and the bulk sale. Made-up shops and made-up IMEIs. */
class RaPhoneTradeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $other; private RaBranch $branch; private RaBranch $away;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); Mail::fake();
        [$this->owner, $this->branch] = $this->shop('one');
        [$this->other, $this->away] = $this->shop('two');
        config(['ra_phone_trade.shops' => $this->owner->ra_shop_id.','.$this->other->ra_shop_id]);
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "Phone Shop $n", 'slug' => "phones-$n", 'contact_email' => "$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "phones-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    /** A valid made-up IMEI. */
    private function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
        $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    private function row(int $n, array $more = []): array
    {
        return $more + ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128', 'grade' => 'A', 'colour' => 'Blue', 'imei' => $this->imei($n), 'purchase' => '180', 'sale' => '250', 'info' => '', 'tax' => ''];
    }

    private function stock(array $rows, array $d = [], ?User $u = null, ?RaBranch $b = null): object
    {
        $u ??= $this->owner; $b ??= $this->branch;
        return PhoneStock::save((int) $u->ra_shop_id, (int) $b->id, (int) $u->id, $rows, $d + ['new_supplier' => 'Test Supplier', 'reference' => 'INV-1', 'received_on' => '2026-12-20', 'request_key' => (string) Str::uuid()]);
    }

    private function sell(array $lines, array $d = [], ?User $u = null)
    {
        return $this->actingAs($u ?? $this->owner)->postJson('/pos/phones/sale', $d + ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'pay' => 'card', 'sale_type' => 'Wholesale', 'lines' => $lines, 'expect' => 0]);
    }

    private function customer(string $n = 'Buyer'): int
    {
        return DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->owner->ra_shop_id, 'name' => $n, 'phone' => '07000000001', 'address' => '2 Test Road', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_it_is_off_by_default_and_closed_to_other_roles_and_shops(): void
    {
        $this->assertSame('0', (require config_path('ra_phone_trade.php'))['shops']);
        $pages = ['', '/items', '/add', '/deliveries', '/costs', '/find', '/sale'];
        foreach ($pages as $p) $this->actingAs($this->owner)->get('/pos/phones'.$p)->assertOk();
        $this->actingAs($this->owner)->get('/pos/phones')->assertSee('Bulk sale');
        foreach (['cashier', 'technician'] as $role) $this->actingAs($this->person($role, $role, (int) $this->owner->ra_shop_id))->get('/pos/phones')->assertForbidden();
        $b = $this->stock([$this->row(1)]);
        $unit = DB::table('ra_serial_units')->value('id');
        $this->actingAs($this->other)->get("/pos/phones/deliveries/$b->id")->assertNotFound();
        $this->actingAs($this->other)->get('/pos/phones')->assertDontSee($this->imei(1));
        $this->actingAs($this->other)->get('/pos/phones/find?q='.$this->imei(1))->assertOk()->assertSee('No phone with');
        $this->actingAs($this->other)->postJson("/pos/phones/unit/$unit", ['what' => 'sale', 'value' => '1'])->assertNotFound();
        $this->actingAs($this->other)->post('/pos/phones/labels', ['units' => (string) $unit, 'copies' => 1, 'layout' => 'roll_50x25'])->assertNotFound();
        $this->actingAs($this->other)->post('/pos/phones/costs', ['imeis' => $this->imei(1), 'cost' => '5', 'what' => 'Screen'])->assertSessionHasErrors('imeis');
        $this->actingAs($this->other)->postJson('/pos/phones/sale/find', ['q' => $this->imei(1), 'branch_id' => $this->away->id])->assertOk()->assertJsonCount(0, 'rows');
        $this->actingAs($this->other)->postJson('/pos/phones/sale/find', ['q' => $this->imei(1), 'branch_id' => $this->branch->id])->assertForbidden();
        config(['ra_phone_trade.shops' => '0']);
        foreach ($pages as $p) $this->actingAs($this->owner)->get('/pos/phones'.$p)->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/inventory')->assertOk()->assertDontSee('Phones by IMEI');
    }

    public function test_excel_delivery_checks_every_row_and_saves_all_or_none(): void
    {
        $this->stock([$this->row(9)]);
        $csv = "Manufacturer,Model,Storage,Grade,Color,Serial No,Cost,Sell Price,Notes\n"
            .'Apple,Apple iPhone 14,256GB,B,Black,'.$this->imei(1).',"£1,200.50",1500,New battery'."\n".'Samsung,Galaxy S22,128,A,White,'.$this->imei(2).",150,210,\n"
            .'Apple,iPhone 14,256 GB,B,Black,123,1,2,'."\n".'Apple,iPhone 14,256GB,B,Black,'.$this->imei(1).",1,2,\n".'Apple,iPhone 13,128,A,Blue,'.$this->imei(9).",1,2,\n".',iPhone 14,,,,'.$this->imei(3).",abc,2,\n";
        $in = ['branch_id' => $this->branch->id, 'received_on' => '2026-12-21', 'new_supplier' => 'test  SUPPLIER', 'reference' => 'X1', 'how' => 'file'];
        $page = $this->actingAs($this->owner)->post('/pos/phones/add/check', $in + ['file' => UploadedFile::fake()->createWithContent('phones.csv', $csv)])->assertOk()->assertSee('2 ready, 4 to fix')->assertSee('is not a valid IMEI')->assertSee('on the list twice')->assertSee('already in your stock')->assertSee('Type the make.')->assertSee('like 120 or 120.50');
        $this->assertSame(1, DB::table('ra_serial_units')->count());
        preg_match('/name="key" value="([^"]+)"/', $page->getContent(), $m);
        $save = $in + ['key' => $m[1]];
        $this->post('/pos/phones/add', $save)->assertSessionHasErrors('phones');
        $this->assertSame(1, DB::table('ra_serial_units')->count());
        $this->post('/pos/phones/add', $save + ['leave_out' => 1])->assertRedirect();
        $this->post('/pos/phones/add', $save + ['leave_out' => 1])->assertRedirect(); // pressed twice
        $this->assertSame(3, DB::table('ra_serial_units')->count());
        $this->assertSame(2, DB::table('ra_phone_batches')->count());
        $this->assertSame(1, DB::table('ra_po_suppliers')->count());
        $p = DB::table('ra_phone_products')->where('model', 'iPhone 14')->first();
        $this->assertSame(['Apple', '256GB', 'B', 'Black'], [$p->make, $p->capacity, $p->grade, $p->colour]);
        $this->assertSame(120050, (int) DB::table('ra_unit_details as d')->join('ra_serial_units as u', 'u.id', '=', 'd.ra_serial_unit_id')->where('u.serial', $this->imei(1))->value('d.purchase_pence'));
        $this->assertSame(1, (int) DB::table('ra_stocks')->where('ra_product_id', $p->ra_product_id)->value('quantity'));
        $this->assertSame(0, (int) DB::table('ra_products')->where('id', $p->ra_product_id)->value('publish_website'));
        $this->get('/pos/phones?f[model]=iPhone+14&f[supplier]=test')->assertOk()->assertSee($this->imei(1))->assertDontSee($this->imei(2))->assertSee('New battery');
        $this->get('/pos/phones?format=xlsx')->assertOk();
        $this->assertStringContainsString("1200.50", $this->get('/pos/phones?format=csv')->streamedContent());
        $this->get('/pos/phones/add/example')->assertOk();
    }

    public function test_paste_uses_the_same_product_again_and_lots_of_phones_fit(): void
    {
        $this->stock(array_map(fn ($n) => $this->row($n), range(1, 120)));
        $this->stock([$this->row(200, ['make' => 'APPLE', 'model' => 'apple  iphone 13', 'capacity' => '128 gb'])]);
        $this->assertSame(1, DB::table('ra_phone_products')->count());
        $this->assertSame(121, (int) DB::table('ra_stocks')->value('quantity'));
        $lines = array_map(fn ($n) => ['s' => $this->imei($n), 'p' => '199.99'], range(1, 120));
        $r = $this->sell($lines, ['expect' => 19999 * 120])->assertOk();
        $sale = DB::table('ra_sales')->first();
        $this->assertSame(19999 * 120, (int) $sale->total_pence);
        $this->assertSame(120, DB::table('ra_sale_lines')->count());
        $this->assertSame(1, (int) DB::table('ra_stocks')->value('quantity'));
        $this->get($r->json('url'))->assertOk()->assertSee($this->imei(120));
    }

    public function test_extra_costs_and_info_count_in_profit_and_history(): void
    {
        $this->stock([$this->row(1), $this->row(2)]);
        $this->actingAs($this->owner)->post('/pos/phones/costs', ['imeis' => $this->imei(1)."\n".$this->imei(3), 'cost' => '20', 'what' => 'Screen'])->assertSessionHasErrors('imeis');
        $this->assertSame(0, DB::table('ra_unit_costs')->count());
        $this->post('/pos/phones/costs', ['imeis' => $this->imei(1).' '.$this->imei(2), 'cost' => '20.50', 'what' => 'Screen', 'info' => 'New screen'])->assertSessionHasNoErrors();
        $this->post('/pos/phones/costs', ['imeis' => $this->imei(1), 'cost' => '4', 'what' => 'Mistake'])->assertSessionHasNoErrors();
        $this->delete('/pos/phones/costs/'.DB::table('ra_unit_costs')->max('id'))->assertSessionHasNoErrors();
        $unit = DB::table('ra_serial_units')->where('serial', $this->imei(1))->value('id');
        $this->postJson("/pos/phones/unit/$unit", ['what' => 'sale', 'value' => '265'])->assertOk()->assertJson(['sale' => '265.00', 'info' => 'New screen']);
        $this->postJson("/pos/phones/unit/$unit", ['what' => 'sale', 'value' => 'lots'])->assertStatus(422);
        $this->postJson('/pos/phones/sale/find', ['q' => $this->imei(1), 'branch_id' => $this->branch->id])->assertOk()->assertJson(['rows' => [['p' => 26500, 'cost' => 20050, 'info' => 'New screen']]]);
        $this->sell([['s' => $this->imei(1), 'p' => '260']], ['expect' => 26000])->assertOk();
        RaSaleCosts::stamp();
        $this->assertSame(20050, (int) DB::table('ra_sale_line_costs')->value('unit_cost_pence'));
        $this->get('/pos/phones/find?q='.$this->imei(1))->assertOk()->assertSee('Test Supplier')->assertSee('£200.50')->assertSee('New screen')->assertSee('Mistake')->assertSee('Wholesale')->assertSee('£260.00');
        $this->delete('/pos/phones/costs/'.DB::table('ra_unit_costs')->min('id'))->assertSessionHasErrors('cost');
        $this->postJson("/pos/phones/unit/$unit", ['what' => 'sale', 'value' => '1'])->assertStatus(422);
        // Bought back later: the old sale keeps its cost and the new stay starts clean.
        $this->stock([$this->row(1, ['purchase' => '150'])], ['reference' => 'INV-2', 'received_on' => '2026-12-27']);
        RaSaleCosts::stamp();
        $this->assertSame(20050, (int) DB::table('ra_sale_line_costs')->value('unit_cost_pence'));
        $u = PhoneStock::dress((int) $this->owner->ra_shop_id, PhoneStock::query((int) $this->owner->ra_shop_id, [$this->branch->id])->where('u.id', $unit)->get())->first();
        $this->assertSame([15000, 0, 'in_stock', 25000], [$u->purchase, $u->extra, $u->status, $u->price]);
        $this->get('/pos/phones/costs')->assertOk()->assertSee('£41.00');
    }

    public function test_discount_charge_note_and_ways_to_pay(): void
    {
        $this->stock([$this->row(1), $this->row(2), $this->row(3)]);
        $case = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->owner->ra_shop_id, 'sku' => 'CASE', 'name' => 'Clear case', 'price_pence' => 500, 'cost_pence' => 100, 'vat_bps' => 0, 'serialized' => 0, 'is_active' => 1, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->owner->ra_shop_id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $case, 'quantity' => 200, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->postJson('/pos/phones/sale/find', ['q' => ';clear', 'branch_id' => $this->branch->id])->assertJson(['pick' => true, 'rows' => [['i' => $case, 'max' => 200]]]);
        $lines = [['s' => $this->imei(1), 'p' => '100'], ['s' => $this->imei(2), 'p' => '99.99'], ['i' => $case, 'q' => 150, 'p' => '0.33']];
        $goods = 10000 + 9999 + 150 * 33;
        $d = ['discount' => '10', 'discount_type' => 'pounds', 'charge' => '7.50', 'charge_name' => 'Delivery', 'note' => "Two boxes\n<b>care</b>", 'pay' => 'split', 'cash' => '50', 'bank' => '100'];
        $this->sell($lines, $d + ['expect' => $goods - 1000 + 750])->assertStatus(422)->assertJsonValidationErrors('customer_id');
        $this->sell($lines, $d + ['expect' => $goods, 'customer_id' => $this->customer()])->assertStatus(422)->assertJsonValidationErrors('expect');
        $this->assertSame(0, DB::table('ra_sales')->count());
        $token = (string) Str::uuid(); $c = $this->customer('Trade buyer');
        $all = $d + ['expect' => $goods - 1000 + 750, 'customer_id' => $c, 'token' => $token];
        $url = $this->sell($lines, $all)->assertOk()->json('url');
        $this->assertSame($url, $this->sell($lines, $all)->assertOk()->json('url')); // sent twice
        $this->assertSame(1, DB::table('ra_sales')->count());
        $s = DB::table('ra_sales')->first();
        $this->assertSame([$goods - 250, 15000], [(int) $s->total_pence, (int) $s->paid_pence]);
        $this->assertSame((int) $s->total_pence, (int) DB::table('ra_sale_lines')->sum('line_pence'));
        $this->assertSame(0, DB::table('ra_sale_lines')->whereColumn('line_pence', '!=', DB::raw('unit_pence * quantity'))->count());
        $this->assertSame(50, (int) DB::table('ra_stocks')->where('ra_product_id', $case)->value('quantity'));
        $this->assertSame(150, (int) DB::table('ra_sale_lines')->where('ra_product_id', $case)->sum('quantity'));
        $this->get($url)->assertOk()->assertSee('Delivery')->assertSee('£10.00 off')->assertSee('Two boxes')->assertDontSee('<b>care</b>', false)->assertSee('Trade buyer');
        $e = DB::table('ra_sale_extras')->first();
        $this->assertSame(['Wholesale', 1000, 750], [$e->sale_type, (int) $e->discount_pence, (int) $e->charge_pence]);
        // Cash with change, a percentage off, and a phone that is already sold.
        $this->sell([['s' => $this->imei(3), 'p' => '200']], ['discount' => '12.5', 'discount_type' => 'percent', 'pay' => 'cash', 'cash' => '180', 'expect' => 17500])->assertOk();
        $this->assertSame([17500, 500], array_map('intval', (array) DB::table('ra_sales')->orderByDesc('id')->first(['total_pence', 'change_pence']) ? array_values((array) DB::table('ra_sales')->orderByDesc('id')->first(['total_pence', 'change_pence'])) : []));
        $this->sell([['s' => $this->imei(3), 'p' => '200']], ['expect' => 20000])->assertStatus(422);
        $this->sell([['s' => $this->imei(3), 'p' => '']])->assertStatus(422);
        $this->sell([['i' => $case, 'q' => 51, 'p' => '1']], ['expect' => 5100])->assertStatus(422);
    }

    public function test_a_discount_is_shared_out_to_the_penny(): void
    {
        foreach ([[[333, 333, 334], 100], [[1, 1, 1], 2], [[99999, 1], 50000], [[500], 499]] as [$t, $off]) {
            $x = PhoneSale::spread($t, $off);
            $this->assertSame(array_sum($t) - $off, array_sum($x));
            $this->assertGreaterThanOrEqual(0, min($x));
        }
    }

    public function test_vat_types_on_each_line(): void
    {
        $shop = (int) $this->owner->ra_shop_id;
        DB::table('ra_tax_settings')->insert(['ra_shop_id' => $shop, 'vat_registration_status' => 'registered', 'vat_number' => 'GB123456789', 'margin_scheme_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branch_tax_settings')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $this->branch->id, 'vat_registration_status' => 'registered', 'tax_treatment' => 'margin_preparation', 'vat_number' => 'GB123456789', 'created_at' => now(), 'updated_at' => now()]);
        $rows = [$this->row(1, ['tax' => 'Margin']), $this->row(2, ['tax' => 'Standard']), $this->row(3, ['purchase' => '3000'])];
        $this->assertStringContainsString('Tax must be', PhoneStock::check($shop, [$this->row(5, ['tax' => 'huh'])])['rows'][0]['why']);
        try { $this->stock($rows); $this->fail('margin needs who sold it'); } catch (\Illuminate\Validation\ValidationException $e) { $this->assertStringContainsString('Margin phones need', $e->getMessage()); }
        $b = $this->stock($rows, ['supplier_type' => 'eligible_margin_dealer']);
        $c = $this->customer();
        $margin = ['s' => $this->imei(1), 'p' => '240', 't' => 'margin'];
        $this->sell([$margin], ['expect' => 24000, 'customer_id' => $c])->assertStatus(422); // not confirmed yet
        $manager = $this->person('boss', 'manager', $shop);
        $this->actingAs($manager)->post("/pos/phones/deliveries/$b->id/margin", ['sure' => 1])->assertForbidden();
        $this->actingAs($this->owner)->post("/pos/phones/deliveries/$b->id/margin")->assertSessionHasErrors('sure');
        $this->post("/pos/phones/deliveries/$b->id/margin", ['sure' => 1])->assertSessionHasNoErrors();
        $this->postJson('/pos/phones/sale/find', ['q' => $this->imei(1), 'branch_id' => $this->branch->id])->assertJson(['rows' => [['tax' => 'margin']]]);
        $this->sell([['t' => 'standard'] + $margin], ['expect' => 24000, 'customer_id' => $c])->assertStatus(422);
        // Extra costs never lower the margin: VAT is a sixth of £240 less £180.
        PhoneStock::add($shop, [$this->branch->id], (int) $this->owner->id, [$this->imei(1)], 2000, 'Screen', null);
        $this->sell([$margin, ['s' => $this->imei(2), 'p' => '120', 't' => 'standard']], ['expect' => 36000, 'customer_id' => $c])->assertOk();
        $this->assertSame([1000, 2000], DB::table('ra_sale_lines')->orderBy('id')->pluck('vat_pence')->map(fn ($v) => (int) $v)->all());
        // Reverse charge: customer, their VAT number and £5,000 before VAT.
        $rev = fn ($p, $d = []) => $this->sell([['s' => $this->imei(3), 'p' => $p, 't' => 'reverse']], $d + ['expect' => (int) ((float) $p * 100), 'customer_id' => $c, 'customer_vat' => 'GB 987 654 321']);
        $rev('5000', ['customer_vat' => ''])->assertStatus(422)->assertJsonValidationErrors('customer_vat');
        $rev('4999.99')->assertStatus(422)->assertJsonValidationErrors('lines');
        $url = $rev('5000')->assertOk()->json('url');
        $s = DB::table('ra_sales')->orderByDesc('id')->first();
        $this->assertSame([500000, 0], [(int) $s->total_pence, (int) $s->vat_pence]);
        $this->get($url)->assertSee('section 55A')->assertSee('£1,000.00')->assertSee('GB987654321');
    }

    public function test_labels_and_the_browser_cannot_set_a_till_price(): void
    {
        $this->stock([$this->row(1, ['info' => 'Box 4'])]);
        $unit = DB::table('ra_serial_units')->first();
        $this->actingAs($this->owner)->post('/pos/phones/labels', ['units' => (string) $unit->id, 'copies' => 3, 'layout' => 'roll_50x25', 'price' => 1, 'info' => 1])->assertOk()->assertSee('3 labels')->assertSee('£250.00')->assertSee('Box 4')->assertSee('iPhone 13 128GB');
        $this->post('/pos/phones/labels', ['units' => (string) $unit->id, 'copies' => 1, 'layout' => 'roll_50x25'])->assertOk()->assertDontSee('£250.00');
        // The ordinary till ignores price fields that only a bulk sale may set.
        $this->post('/pos/checkout', ['branch_id' => $this->branch->id, 'checkout_token' => (string) Str::uuid(), 'payment_method' => 'card_recorded', 'own' => ['lines' => [['p' => 1, 'tax' => null]]], 'items' => [['product_id' => $unit->ra_product_id, 'quantity' => 1, 'serial' => $unit->serial, 'p' => 1, 'unit_pence' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(25000, (int) DB::table('ra_sales')->value('total_pence'));
        $this->assertSame(0, DB::table('ra_sale_extras')->count());
    }
}
