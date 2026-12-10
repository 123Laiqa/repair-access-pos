<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RaRepairServiceIdentity as K;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 1210 / 1249: Super Admin price drafts → one shop's prices, and the read-only stock preview by branch. Synthetic data only. */
class RaPriceDraftsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin; private User $owner;
    private int $a; private int $b; private int $solo; private int $a1; private int $a2; private int $b1; private int $solo1;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_price_drafts.enabled' => true, 'ra_identity.mfa_enforce' => false]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = fn ($n) => DB::table('ra_shops')->insertGetId(['name' => "Sample $n", 'slug' => "sample-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'] + $now);
        $this->a = $shop('a'); $this->b = $shop('control'); $this->solo = $shop('solo');
        $branch = fn ($s, $n) => DB::table('ra_branches')->insertGetId(['ra_shop_id' => $s, 'name' => $n, 'is_active' => 1] + $now);
        $this->a1 = $branch($this->a, 'North'); $this->a2 = $branch($this->a, 'South'); $this->b1 = $branch($this->b, 'North'); $this->solo1 = $branch($this->solo, 'Only Store');
        foreach ([$this->a, $this->b] as $s) {
            $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $s, 'name' => 'Phones'] + $now);
            $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $s, 'device_type_id' => $type, 'name' => 'Sample'] + $now);
            $dev = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $s, 'brand' => 'Sample', 'model' => 'Sample Phone 1', 'active' => 1, 'device_type_id' => $type, 'device_brand_id' => $brand] + $now);
            DB::table('ra_repair_services')->insert(['ra_shop_id' => $s, 'device_brand' => 'Sample', 'device_model' => 'Sample Phone 1', 'repair_name' => 'Screen',
                'model_key' => K::key('Sample Phone 1'), 'repair_key' => K::key('Screen'), 'price_pence' => 8000, 'is_active' => 1, 'device_id' => $dev] + $now);
            DB::table('ra_repair_services')->insert(['ra_shop_id' => $s, 'device_brand' => 'Sample', 'device_model' => 'Sample Phone 1', 'repair_name' => 'Battery',
                'model_key' => K::key('Sample Phone 1'), 'repair_key' => K::key('Battery'), 'price_pence' => 4000, 'is_active' => 1, 'device_id' => $dev] + $now);
            DB::table('ra_products')->insert(['ra_shop_id' => $s, 'sku' => 'SAMPLE-CASE', 'name' => 'Sample case', 'price_pence' => 1000, 'cost_pence' => 400, 'vat_bps' => 2000, 'is_active' => 1] + $now);
            DB::table('ra_products')->insert(['ra_shop_id' => $s, 'sku' => 'SAMPLE-PHONE', 'name' => 'Sample phone', 'price_pence' => 20000, 'cost_pence' => 0, 'vat_bps' => 2000, 'is_active' => 1, 'serialized' => 1] + $now);
            foreach ([64, 128] as $gb) DB::table('ra_sell_valuations')->insert(['ra_shop_id' => $s, 'device_id' => $dev, 'storage_gb' => $gb, 'grade' => 'Good', 'offer_pence' => 10000 + $gb] + $now);
        }
        foreach ([[$this->a1, 5], [$this->a2, 9], [$this->b1, 7]] as [$br, $q]) {
            $s = DB::table('ra_branches')->where('id', $br)->value('ra_shop_id');
            DB::table('ra_stocks')->insert(['ra_shop_id' => $s, 'ra_branch_id' => $br, 'ra_product_id' => DB::table('ra_products')->where('ra_shop_id', $s)->where('sku', 'SAMPLE-CASE')->value('id'), 'quantity' => $q] + $now);
        }
        $this->admin = User::query()->forceCreate(['name' => 'Super', 'email' => 'super@example.test', 'password' => bcrypt('x'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('x'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->a]);
    }

    private function rows(): array
    {
        return ['source' => 'fixture', 'label' => 'Sample December prices', 'rows' => [
            ['type' => 'repair', 'brand' => 'Sample', 'model' => 'Sample Phone 1', 'repair' => 'Screen', 'price_pence' => 8999],
            ['type' => 'repair', 'model' => 'sample phone 1', 'repair' => 'BATTERY', 'price_pence' => 4000],
            ['type' => 'sale', 'sku' => 'SAMPLE-CASE', 'price' => 'retail', 'price_pence' => 1299, 'quantity' => 3],
            ['type' => 'sale', 'sku' => 'SAMPLE-CASE', 'price' => 'web', 'price_pence' => 1199],
            ['type' => 'buyback', 'model' => 'Sample Phone 1', 'storage_gb' => 128, 'grade' => 'Good', 'price_pence' => 15000],
            ['type' => 'buyback', 'model' => 'Sample Phone 1', 'grade' => 'Good', 'price_pence' => 9000],
            ['type' => 'sale', 'sku' => 'NOT-HERE', 'price' => 'retail', 'price_pence' => 500],
        ]];
    }

    private function prices(int $shop): array
    {
        return [
            'screen' => (int) DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('repair_key', 'screen')->value('price_pence'),
            'battery' => (int) DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('repair_key', 'battery')->value('price_pence'),
            'case' => (int) DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', 'SAMPLE-CASE')->value('price_pence'),
            'caseWeb' => DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', 'SAMPLE-CASE')->value('website_price_pence'),
            'bb128' => (int) DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->where('storage_gb', 128)->value('offer_pence'),
            'bb64' => (int) DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->where('storage_gb', 64)->value('offer_pence'),
        ];
    }

    private function draft(): int
    {
        $this->actingAs($this->admin)->postJson(route('ra.price-drafts.store'), $this->rows())->assertCreated();
        return (int) DB::table('ra_price_drafts')->max('id');
    }

    public function test_off_by_default_and_super_admin_only(): void
    {
        config(['ra_price_drafts.enabled' => false]);
        $this->actingAs($this->admin)->get(route('ra.price-drafts'))->assertNotFound();
        $this->actingAs($this->admin)->get(route('ra.admin.stock-preview'))->assertNotFound();
        config(['ra_price_drafts.enabled' => true]);
        $this->actingAs($this->owner)->get(route('ra.price-drafts'))->assertForbidden();
        $this->actingAs($this->owner)->postJson(route('ra.price-drafts.store'), $this->rows())->assertForbidden();
        $this->actingAs($this->owner)->get(route('ra.admin.stock-preview'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('ra.price-drafts'))->assertOk()->assertSee('Price drafts');
        $this->actingAs($this->admin)->get(route('ra.master.manage'))->assertOk()->assertSee('Price drafts')->assertSee('Stock preview');
    }

    public function test_saving_a_draft_changes_nothing_and_rejects_bad_rows(): void
    {
        $before = [$this->prices($this->a), $this->prices($this->b)];
        $id = $this->draft();
        $d = DB::table('ra_price_drafts')->find($id);
        $this->assertSame(7, (int) $d->row_count);
        $this->assertSame(1, (int) $d->stock_rows_ignored);
        $this->assertStringNotContainsString('quantity', $d->rows);
        $this->assertSame($before, [$this->prices($this->a), $this->prices($this->b)]);
        $this->actingAs($this->admin)->postJson(route('ra.price-drafts.store'), ['rows' => [['type' => 'repair', 'model' => 'X', 'price_pence' => 100], ['type' => 'sale', 'sku' => 'A', 'price' => 'cost', 'price_pence' => 1], ['type' => 'fee', 'price_pence' => 1], ['type' => 'sale', 'sku' => 'A', 'price_pence' => 12.5]]])
            ->assertStatus(422)->assertJsonPath('errors.rows.0', 'Row 1: repair rows need model and repair.');
        $this->assertSame(1, DB::table('ra_price_drafts')->count());
    }

    public function test_preview_shows_old_new_per_type_and_flags(): void
    {
        $id = $this->draft();
        $res = $this->actingAs($this->admin)->get(route('ra.price-drafts.show', ['id' => $id, 'shop' => $this->a]))->assertOk();
        $res->assertSee('4 to change')->assertSee('1 already the same')->assertSee('1 not found')->assertSee('1 need more detail');
        $p = $res->viewData('preview');
        $by = collect($p['lines'])->keyBy('row');
        $this->assertSame(['change', 8000, 8999], [$by[1]['status'], $by[1]['old'], $by[1]['new']]);
        $this->assertSame('same', $by[2]['status']);
        $this->assertSame(['change', 1000, 1299], [$by[3]['status'], $by[3]['old'], $by[3]['new']]);
        $this->assertSame(['change', null], [$by[4]['status'], $by[4]['old']]);
        $this->assertStringContainsString('fallback', $by[4]['note']);
        $this->assertSame(['change', 10128, 15000], [$by[5]['status'], $by[5]['old'], $by[5]['new']]);
        $this->assertSame('ambiguous', $by[6]['status']);
        $this->assertSame('unmatched', $by[7]['status']);
        $res->assertSee('North, South')->assertSee('no branch-level prices');
        // Below-cost warning for a sale price.
        $this->actingAs($this->admin)->postJson(route('ra.price-drafts.store'), ['rows' => [['type' => 'sale', 'sku' => 'SAMPLE-CASE', 'price' => 'retail', 'price_pence' => 300]]]);
        $low = $this->actingAs($this->admin)->get(route('ra.price-drafts.show', ['id' => $id + 1, 'shop' => $this->a]))->viewData('preview');
        $this->assertStringContainsString('Below the cost price', $low['lines'][0]['note']);
    }

    public function test_apply_changes_one_shop_once_and_records_old_and_new(): void
    {
        $id = $this->draft();
        $control = $this->prices($this->b);
        $p = $this->actingAs($this->admin)->get(route('ra.price-drafts.show', ['id' => $id, 'shop' => $this->a]))->viewData('preview');
        // Must tick the confirmation.
        $this->actingAs($this->admin)->post(route('ra.price-drafts.apply', $id), ['shop' => $this->a, 'fingerprint' => $p['fingerprint']])->assertSessionHasErrors('confirm');
        $this->actingAs($this->admin)->post(route('ra.price-drafts.apply', $id), ['shop' => $this->a, 'fingerprint' => $p['fingerprint'], 'confirm' => 1])->assertRedirect()->assertSessionHas('message');
        $after = $this->prices($this->a);
        $this->assertSame(8999, $after['screen']);
        $this->assertSame(4000, $after['battery']);
        $this->assertSame(1299, $after['case']);
        $this->assertSame(1199, (int) $after['caseWeb']);
        $this->assertSame(15000, $after['bb128']);
        $this->assertSame(10064, $after['bb64'], 'ambiguous row skipped');
        $this->assertSame($control, $this->prices($this->b), 'control shop unchanged');
        $this->assertSame([5, 9, 7], DB::table('ra_stocks')->orderBy('id')->pluck('quantity')->map(fn ($q) => (int) $q)->all(), 'stock untouched');
        $app = DB::table('ra_price_draft_applications')->first();
        $this->assertSame(4, (int) $app->changed_count);
        $this->assertSame($this->admin->id, (int) $app->applied_by);
        $changes = collect(json_decode($app->changes, true))->keyBy('row');
        $this->assertSame([8000, 8999], [$changes[1]['old'], $changes[1]['new']]);
        $this->assertDatabaseHas('ra_audit_logs', ['actor_id' => $this->admin->id, 'ra_shop_id' => $this->a, 'action' => 'catalogue.shop_prices_applied']);
        // Second apply to the same shop is refused.
        $this->actingAs($this->admin)->post(route('ra.price-drafts.apply', $id), ['shop' => $this->a, 'fingerprint' => $p['fingerprint'], 'confirm' => 1])->assertSessionHasErrors('apply');
        $this->assertSame(1, DB::table('ra_price_draft_applications')->count());
        $this->actingAs($this->admin)->get(route('ra.price-drafts.show', ['id' => $id, 'shop' => $this->a]))->assertSee('already applied')->assertSee('£80.00 → £89.99');
    }

    public function test_apply_refuses_a_stale_preview(): void
    {
        $id = $this->draft();
        $p = $this->actingAs($this->admin)->get(route('ra.price-drafts.show', ['id' => $id, 'shop' => $this->b]))->viewData('preview');
        DB::table('ra_repair_services')->where('ra_shop_id', $this->b)->where('repair_key', 'screen')->update(['price_pence' => 8500]);
        $this->actingAs($this->admin)->post(route('ra.price-drafts.apply', $id), ['shop' => $this->b, 'fingerprint' => $p['fingerprint'], 'confirm' => 1])->assertSessionHasErrors('apply');
        $this->assertSame(1000, $this->prices($this->b)['case']);
        $this->assertSame(0, DB::table('ra_price_draft_applications')->count());
    }

    public function test_stock_preview_splits_by_branch_and_never_changes_stock(): void
    {
        $this->actingAs($this->admin)->get(route('ra.admin.stock-preview', ['shop' => $this->a]))->assertOk()->assertSee('North')->assertSee('South')->assertSee('SAMPLE-CASE');
        $csv = UploadedFile::fake()->createWithContent('mixed.csv', "sku,quantity,branch,imei\nSAMPLE-CASE,6,North,\nSAMPLE-CASE,2,South,\nSAMPLE-CASE,4,,\nSAMPLE-CASE,1,Elsewhere,\nSAMPLE-PHONE,1,North,350000000000009\n");
        $r = $this->actingAs($this->admin)->post(route('ra.admin.stock-preview.check'), ['shop' => $this->a, 'file' => $csv])->assertRedirect();
        $page = $this->actingAs($this->admin)->get($r->headers->get('Location'))->assertOk();
        $prev = $page->viewData('preview');
        $this->assertSame(['North', 'South'], array_values(array_map(fn ($g) => $g['name'], $prev['groups'])));
        $north = collect($prev['groups'][$this->a1]['lines'])->keyBy('sku');
        $this->assertSame([5, 6], [$north['SAMPLE-CASE']['before'], $north['SAMPLE-CASE']['after']]);
        $this->assertSame([9, 2], [$prev['groups'][$this->a2]['lines'][0]['before'], $prev['groups'][$this->a2]['lines'][0]['after']]);
        $this->assertStringContainsString('IMEI', $north['SAMPLE-PHONE']['note']);
        $this->assertCount(2, $prev['rejected']);
        $page->assertSee('Row 4: no branch given.')->assertSee('branch &quot;Elsewhere&quot; is not in this shop', false);
        $file = $this->actingAs($this->admin)->get(route('ra.admin.stock-preview.file', [$page->viewData('token'), $this->a2]))->assertOk();
        $this->assertStringContainsString("SAMPLE-CASE,2", $file->streamedContent());
        $this->assertStringNotContainsString("SAMPLE-CASE,6", $file->streamedContent());
        $this->assertSame([5, 9, 7], DB::table('ra_stocks')->orderBy('id')->pluck('quantity')->map(fn ($q) => (int) $q)->all(), 'nothing written');
        // Multi-branch shop without a branch column: refused, not spread.
        $noBranch = UploadedFile::fake()->createWithContent('total.csv', "sku,quantity\nSAMPLE-CASE,10\n");
        $this->actingAs($this->admin)->post(route('ra.admin.stock-preview.check'), ['shop' => $this->a, 'file' => $noBranch])->assertSessionHasErrors('file');
        // Single-location shop: uses its one named location.
        DB::table('ra_products')->insert(['ra_shop_id' => $this->solo, 'sku' => 'SOLO-1', 'name' => 'Solo item', 'price_pence' => 100, 'cost_pence' => 0, 'vat_bps' => 2000, 'created_at' => now(), 'updated_at' => now()]);
        $solo = UploadedFile::fake()->createWithContent('solo.csv', "sku,quantity\nSOLO-1,3\n");
        $r = $this->actingAs($this->admin)->post(route('ra.admin.stock-preview.check'), ['shop' => $this->solo, 'file' => $solo])->assertRedirect();
        $this->actingAs($this->admin)->get($r->headers->get('Location'))->assertSee('One location')->assertSee('Only Store');
        // A preview token cannot be read for another shop.
        $this->actingAs($this->admin)->get(route('ra.admin.stock-preview', ['shop' => $this->b, 'preview' => $page->viewData('token')]))->assertOk()->assertDontSee('mixed.csv');
    }
}
