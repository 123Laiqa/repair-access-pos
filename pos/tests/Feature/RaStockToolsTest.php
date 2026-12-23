<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\Stock\RaStockTools as S;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Stock tools: value cards, columns, checked adjustments, product changes, places and refurbishment batches. Synthetic data only. */
class RaStockToolsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $manager; private User $cashier; private int $case; private int $phone;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->shop, $this->owner, $this->a] = $this->make('stk');
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'Second', 'is_active' => true]);
        $this->manager = $this->staff('manager'); $this->cashier = $this->staff('cashier');
        $this->case = $this->product('CASE', ['name' => 'Sample case', 'barcode' => '5012345678900']); $this->phone = $this->product('PH', ['name' => 'Sample phone', 'serialized' => 1, 'price_pence' => 20000, 'cost_pence' => 10000]);
        $this->stock($this->case, $this->a->id, 5); $this->stock($this->case, $this->b->id, 2);
        $this->actingAs($this->owner);
    }

    private function make(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $o = User::create(['name' => ucfirst($slug).' Owner', 'email' => $slug.'-o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $s->id, 'feature' => 'stock-tools', 'enabled' => true]);
        return [$s->id, $o, RaBranch::create(['ra_shop_id' => $s->id, 'name' => ucfirst($slug).' One', 'is_active' => true])];
    }

    private function staff(string $role): User
    {
        $u = User::create(['name' => 'Stk '.$role, 'email' => "stk-$role@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => $role, 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function product(string $sku, array $d = [], ?int $shop = null): int
    {
        return DB::table('ra_products')->insertGetId($d + ['ra_shop_id' => $shop ?? $this->shop, 'sku' => $sku, 'name' => $sku, 'price_pence' => 1200, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function stock(int $p, int $branch, int $n, array $d = []): void
    {
        DB::table('ra_stocks')->insert($d + ['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch, 'ra_product_id' => $p, 'quantity' => $n, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function unit(string $serial, array $d = []): void
    {
        DB::table('ra_serial_units')->insert($d + ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $this->phone, 'serial' => $serial, 'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function n(int $p, ?int $b = null): int { return (int) DB::table('ra_stocks')->where('ra_product_id', $p)->where('ra_branch_id', $b ?? $this->a->id)->value('quantity'); }

    public function test_off_changes_nothing(): void
    {
        DB::table('ra_feature_preferences')->where('feature', 'stock-tools')->delete();
        foreach (['adjust', 'find', 'changes', 'places'] as $u) $this->get('/pos/stock-tools/'.$u)->assertForbidden();
        $this->get('/pos/products')->assertOk()->assertDontSee('Choose columns')->assertDontSee('Stock at cost')->assertSee('Record stock adjustment');
        $this->get('/pos/inventory')->assertOk()->assertSee('Record stock movement')->assertDontSee('Stock Tools');
        $this->edit(['price' => '15.00']);
        $this->assertSame(0, DB::table('ra_product_changes')->count());
    }

    private function edit(array $d) { return $this->patch('/pos/products/'.$this->case, $d + ['name' => 'Sample case', 'sku' => 'CASE', 'barcode' => '5012345678900', 'price' => '12.00', 'cost' => '3.00', 'vat_bps' => 2000, 'is_active' => 1])->assertSessionHasNoErrors(); }

    public function test_product_changes_are_kept_from_any_screen(): void
    {
        $this->actingAs($this->manager)->edit([]); // nothing different
        $this->assertSame(0, DB::table('ra_product_changes')->count());
        $this->edit(['price' => '15.00', 'name' => 'Better case', 'is_active' => 0]);
        $c = DB::table('ra_product_changes')->sole();
        $this->assertEquals([$this->manager->id, $this->case], [$c->user_id, $c->ra_product_id]);
        $this->assertEquals(['name' => ['Sample case', 'Better case'], 'price_pence' => [1200, 1500], 'is_active' => [1, 0]], json_decode($c->changes, true));
        $this->get('/pos/stock-tools/changes')->assertOk()->assertSee('£12.00')->assertSee('£15.00')->assertSee('Stk manager');
        // The new price typed while receiving stock is recorded too.
        $this->save(['price' => '18.00', 'change' => 1]); $this->assertSame(2, DB::table('ra_product_changes')->count());
        $this->get('/pos/stock-tools/changes?product='.$this->case)->assertOk()->assertSee('Stock in and out')->assertSee('£18.00');
        [, $other] = $this->make('els'); $this->actingAs($other)->get('/pos/stock-tools/changes?product='.$this->case)->assertNotFound();
        $this->get('/pos/stock-tools/changes')->assertDontSee('Better case');
        $this->actingAs($this->cashier)->get('/pos/stock-tools/changes')->assertForbidden();
    }

    /** One reviewed line, saved. */
    private function save(array $l, array $d = [])
    {
        return $this->post('/pos/stock-tools/adjust', $d + ['branch' => $this->a->id, 'reason' => 'correction', 'lines' => [$l + ['product' => $this->case, 'change' => 1, 'now' => $this->n($l['product'] ?? $this->case)]]]);
    }

    public function test_adjustments_are_checked_first_and_saved_together(): void
    {
        $cable = $this->product('CAB', ['name' => 'Sample cable']); $this->stock($cable, $this->a->id, 10); $this->unit('IMEI-1'); $this->stock($this->phone, $this->a->id, 1);
        $lines = [['product' => $this->case, 'change' => -2], ['product' => $cable, 'change' => 4], ['product' => $this->phone, 'change' => 1, 'serial' => 'IMEI-2'], ['product' => $this->phone, 'change' => -1, 'serial' => 'IMEI-1']];
        $this->post('/pos/stock-tools/review', ['branch' => $this->a->id, 'reason' => 'correction', 'note' => 'Shelf check', 'lines' => $lines])->assertOk()->assertSee('5 → 3')->assertSee('10 → 14')->assertSee('1 → 2')->assertSee('2 → 1')->assertSee('Shelf check');
        $this->assertSame([5, 10], [$this->n($this->case), $this->n($cable)]); // nothing saved by looking
        $now = [5, 10, 1, 2]; foreach ($lines as $i => &$l) $l['now'] = $now[$i]; unset($l);
        $go = ['branch' => $this->a->id, 'reason' => 'correction', 'note' => 'Shelf check', 'lines' => $lines];
        $this->post('/pos/stock-tools/adjust', $go)->assertSessionHasNoErrors();
        $this->assertSame([3, 14, 1], [$this->n($this->case), $this->n($cable), $this->n($this->phone)]);
        $this->assertSame(['removed', 'in_stock'], DB::table('ra_serial_units')->orderBy('serial')->pluck('status')->all());
        $this->post('/pos/stock-tools/adjust', $go)->assertSessionHasErrors('lines'); // pressed twice
        $this->assertSame([1, 3, 4], [DB::table('ra_stock_adjustments')->count(), $this->n($this->case), DB::table('ra_stock_movements')->count()]);
        $this->get('/pos/stock-tools/adjust')->assertOk()->assertSee('Shelf check')->assertSee('5 → 3');
        // A problem on any line saves none of them, and the list comes back.
        $this->post('/pos/stock-tools/adjust', ['branch' => $this->a->id, 'reason' => 'damage', 'lines' => [['product' => $cable, 'change' => 1, 'now' => 14], ['product' => $this->case, 'change' => -9, 'now' => 3]]])->assertRedirect(route('ra.stock-tools.adjust', ['branch' => $this->a->id]))->assertSessionHasErrors('lines');
        $this->assertSame(14, $this->n($cable)); $this->get('/pos/stock-tools/adjust')->assertSee('"change":-9', false)->assertSee('Sample case');
        $this->post('/pos/stock-tools/adjust', $go + ['do' => 'back'])->assertRedirect(); $this->assertSame(14, $this->n($cable));
    }

    public function test_adjustment_rules(): void
    {
        $r = fn (array $lines, array $d = []) => $this->post('/pos/stock-tools/review', $d + ['branch' => $this->a->id, 'reason' => 'correction', 'lines' => $lines]);
        $r([])->assertSessionHasErrors('lines'); $r([['product' => $this->case, 'change' => 0]])->assertSessionHasErrors('lines.0.change');
        $r([['product' => $this->case, 'change' => 1], ['product' => $this->case, 'change' => 2]])->assertSessionHasErrors('lines');
        $r([['product' => $this->phone, 'change' => 2, 'serial' => 'X']])->assertSessionHasErrors('lines'); $r([['product' => $this->phone, 'change' => 1]])->assertSessionHasErrors('lines');
        [$s2, $o2, $b2] = $this->make('two'); $theirs = $this->product('T', [], $s2);
        $r([['product' => $theirs, 'change' => 1]])->assertSessionHasErrors('lines'); $r([['product' => $this->case, 'change' => 1]], ['branch' => $b2->id])->assertSessionHasErrors('branch');
        $r([['product' => $this->case, 'change' => -9]])->assertOk()->assertSee('There isn’t enough stock');
        // The old one-product form goes through the same check.
        $this->post('/pos/stock-tools/review', ['branch_id' => $this->a->id, 'product_id' => $this->case, 'change' => '3', 'reason' => 'purchase', 'price' => '14.50', 'box_number' => '007'])->assertOk()->assertSee('5 → 8')->assertSee('£14.50')->assertSee('Box 007');
        $this->save(['change' => 3, 'price' => '14.50', 'box' => '007'], ['reason' => 'purchase'])->assertSessionHasNoErrors();
        $this->assertSame([8, 1450, '007'], [$this->n($this->case), (int) DB::table('ra_products')->where('id', $this->case)->value('price_pence'), DB::table('ra_stocks')->where('ra_branch_id', $this->a->id)->where('ra_product_id', $this->case)->value('box_number')]);
        // Managers only touch their own branches; cashiers can't adjust.
        $this->actingAs($this->manager); $r([['product' => $this->case, 'change' => 1]], ['branch' => $this->b->id])->assertSessionHasErrors('branch');
        $this->actingAs($this->cashier); $r([['product' => $this->case, 'change' => 1]])->assertForbidden(); $this->save([])->assertForbidden();
        $this->actingAs($this->owner)->getJson('/pos/stock-tools/find?q=5012345678900&branch='.$this->a->id)->assertOk()->assertJsonPath('0.id', $this->case)->assertJsonPath('0.exact', true)->assertJsonPath('0.n', 8);
    }

    public function test_value_cards_and_columns(): void
    {
        DB::table('ra_stock_thresholds')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->b->id, 'ra_product_id' => $this->case, 'minimum_quantity' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $v = S::value($this->shop, [$this->a->id, $this->b->id]); $this->assertSame([7, 2100, 8400, 1, 1], [$v->units, $v->cost, $v->retail, $v->none, $v->low]);
        $this->assertSame([1500, 0], [S::value($this->shop, [$this->a->id])->cost, S::value($this->shop, [$this->a->id])->low]);
        $this->get('/pos/products')->assertOk()->assertSee('£21.00')->assertSee('Availability')->assertDontSee('<th>Profit each', false);
        $this->post('/pos/stock-tools/columns', ['columns' => ['stock', 'margin', 'cost', 'nope']])->assertRedirect();
        $this->get('/pos/products')->assertSee('<th>Profit each, after VAT</th>', false)->assertSee('£7.00')->assertDontSee('<th>Availability</th>', false);
        // Costs never reach other staff, whatever they save.
        $this->actingAs($this->cashier)->post('/pos/stock-tools/columns', ['columns' => ['stock', 'cost', 'barcode']]);
        $this->get('/pos/products')->assertOk()->assertSee('<th>Barcode</th>', false)->assertDontSee('Cost price')->assertDontSee('Stock at cost')->assertDontSee('£3.00');
    }

    public function test_places(): void
    {
        DB::table('ra_stocks')->where('ra_product_id', $this->case)->update(['box_number' => 'B1']); $this->unit('IMEI-1', ['box_number' => 'B1']);
        $this->post('/pos/stock-tools/places', ['branch' => $this->a->id])->assertSessionHasErrors('box');
        $this->post('/pos/stock-tools/places', ['branch' => $this->a->id, 'box' => 'B9', 'note' => 'Back room'])->assertSessionHasNoErrors();
        $this->get('/pos/stock-tools/places?branch='.$this->a->id)->assertOk()->assertSee('2 products, 6 in stock')->assertSee('Back room');
        $this->post('/pos/stock-tools/places/move', ['branch' => $this->a->id, 'from_box' => 'B1', 'box' => 'B9', 'row' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['B9', 'B1'], [DB::table('ra_stocks')->where('ra_branch_id', $this->a->id)->value('box_number'), DB::table('ra_stocks')->where('ra_branch_id', $this->b->id)->value('box_number')]);
        $id = DB::table('ra_stock_places')->where('box_number', 'B9')->value('id'); $this->assertSame('B9', DB::table('ra_serial_units')->value('box_number'));
        $this->post("/pos/stock-tools/places/$id/delete")->assertSessionHasErrors('box');
        DB::table('ra_stocks')->update(['box_number' => null]); DB::table('ra_serial_units')->update(['status' => 'sold']);
        [, $o2] = $this->make('two'); $this->actingAs($o2)->post("/pos/stock-tools/places/$id/delete")->assertNotFound();
        $this->actingAs($this->owner)->post("/pos/stock-tools/places/$id/delete")->assertSessionHasNoErrors(); $this->assertSame(0, DB::table('ra_stock_places')->count());
        $this->actingAs($this->manager)->get('/pos/stock-tools/places?branch='.$this->b->id)->assertForbidden();
    }

    public function test_refurb_batches(): void
    {
        $this->get('/pos/stock-tools/refurb')->assertNotFound();
        config(['ra_refurb.enabled' => true]);
        $this->unit('IMEI-1'); $this->unit('IMEI-2'); $this->unit('IMEI-3', ['ra_branch_id' => $this->b->id]); $this->stock($this->phone, $this->a->id, 2);
        $new = fn (string $s) => $this->post('/pos/stock-tools/refurb', ['name' => 'Week 3', 'branch' => $this->a->id, 'serials' => $s]);
        $new('NOPE')->assertSessionHasErrors('serials'); $this->assertSame(0, DB::table('ra_refurb_batches')->count());
        $new("IMEI-1\nIMEI-1\nIMEI-3")->assertSessionHasNoErrors(); $id = DB::table('ra_refurb_batches')->value('id');
        $this->get("/pos/stock-tools/refurb/$id")->assertOk()->assertSee('IMEI-1')->assertSee('at a branch you cannot manage');
        $this->post("/pos/stock-tools/refurb/$id/devices", ['serials' => 'IMEI-2']); $this->assertSame([2, 0], [DB::table('ra_refurb_batch_jobs')->count(), $this->n($this->phone)]);
        DB::table('ra_refurb_jobs')->where('serial', 'IMEI-1')->update(['status' => 'done']);
        $this->get('/pos/stock-tools/refurb')->assertOk()->assertSee('1 of 2 finished'); $this->get('/pos/refurb')->assertOk()->assertSee('Refurb batches');
        [, $o2] = $this->make('two'); $this->actingAs($o2)->get("/pos/stock-tools/refurb/$id")->assertNotFound(); $this->actingAs($this->cashier)->get('/pos/stock-tools/refurb')->assertForbidden();
    }
}
