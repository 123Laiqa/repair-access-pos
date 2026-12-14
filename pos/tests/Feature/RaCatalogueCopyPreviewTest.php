<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Read-only catalogue/stock copy preview between two synthetic shops. Nothing is written to the database. */
class RaCatalogueCopyPreviewTest extends TestCase
{
    use RefreshDatabase;

    private int $from; private int $to; private int $fromBranch; private int $toBranch; private string $out;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->from = DB::table('ra_shops')->insertGetId(['name' => 'Sample Source', 'slug' => 'sample-source', 'contact_email' => 's@example.test', 'status' => 'approved'] + $now);
        $this->to = DB::table('ra_shops')->insertGetId(['name' => 'Sample Target', 'slug' => 'sample-target', 'contact_email' => 't@example.test', 'status' => 'approved'] + $now);
        $this->fromBranch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->from, 'name' => 'Source', 'is_active' => 1] + $now);
        $this->toBranch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->to, 'name' => 'Target', 'is_active' => 1] + $now);
        $cat = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $this->from, 'name' => 'Accessories', 'channel' => 'accessories', 'active' => 1] + $now);
        $add = function (string $sku, string $name, int $q, array $o = []) use ($cat, $now) {
            $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->from, 'sku' => $sku, 'name' => $name, 'price_pence' => $o['price'] ?? 999,
                'serialized' => $o['serialized'] ?? false, 'is_active' => 1, 'publish_website' => 1] + $now);
            if (!($o['nocat'] ?? false)) DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $this->from, 'product_id' => $id, 'category_id' => $cat, 'channel' => 'accessories'] + $now);
            DB::table('ra_stocks')->insert(['ra_shop_id' => $this->from, 'ra_branch_id' => $this->fromBranch, 'ra_product_id' => $id, 'quantity' => $q] + $now);
        };
        for ($i = 1; $i <= 12; $i++) $add('CASE-'.$i, 'Sample case '.$i, 10);
        $add('CABLE-1', 'Sample USB-C cable', 7);
        $add('QA-WEB-CASE-01', 'Web case', 10);
        $add('CHG-1', 'TEST charger', 3);
        $add('IP16P-256-BLK-b', 'Samsung', 4);
        $add('NOCAT-1', 'Sample glass', 5, ['nocat' => true]);
        $add('PHONE-1', 'Sample Phone 12', 2, ['serialized' => true]);
        $add('DUP-1', 'Sample duplicate', 6);
        DB::table('ra_products')->insert(['ra_shop_id' => $this->to, 'sku' => 'dup-1', 'name' => 'Target own', 'price_pence' => 100, 'is_active' => 1] + $now);
        $this->out = sys_get_temp_dir().'/ra-copy-preview-'.bin2hex(random_bytes(4)).'.csv';
    }

    protected function tearDown(): void
    {
        @unlink($this->out);
        parent::tearDown();
    }

    private function rows(): array
    {
        $lines = array_map('str_getcsv', file($this->out, FILE_IGNORE_NEW_LINES));
        $head = array_shift($lines);
        $out = [];
        foreach ($lines as $l) { $r = array_combine($head, $l); $out[$r['sku']] = $r; }
        return $out;
    }

    public function test_preview_sorts_rows_and_writes_nothing(): void
    {
        $tables = ['ra_products', 'ra_stocks', 'ra_catalog_product_details', 'ra_catalog_categories', 'ra_stock_movements'];
        $before = array_map(fn ($t) => DB::table($t)->count(), $tables);
        $this->artisan('ra:catalogue-copy-preview', ['from' => $this->from, 'to' => $this->to, 'branch' => $this->toBranch, '--out' => $this->out])
            ->expectsOutputToContain('Preview only. Nothing was written to the database.')
            ->expectsOutputToContain('Products: 19 · ready 1 · review 15 · excluded 2 · conflict 1')
            ->expectsOutputToContain('Proposed opening units (ready rows only): 7')
            ->assertSuccessful();
        $this->assertSame($before, array_map(fn ($t) => DB::table($t)->count(), $tables), 'no writes');
        $r = $this->rows();
        $this->assertSame(['ready', '7', ''], [$r['CABLE-1']['status'], $r['CABLE-1']['proposed_opening_quantity'], $r['CABLE-1']['reasons']]);
        $this->assertSame(['review', '0', 'unverified_default_quantity_10'], [$r['CASE-3']['status'], $r['CASE-3']['proposed_opening_quantity'], $r['CASE-3']['reasons']]);
        $this->assertSame(['excluded', 'qa_or_test_row'], [$r['QA-WEB-CASE-01']['status'], $r['QA-WEB-CASE-01']['reasons']]);
        $this->assertSame('excluded', $r['CHG-1']['status']);
        $this->assertSame(['review', 'generic_name'], [$r['IP16P-256-BLK-b']['status'], $r['IP16P-256-BLK-b']['reasons']]);
        $this->assertSame('missing_category;missing_channel', $r['NOCAT-1']['reasons']);
        $this->assertSame('device_without_model;serialized_needs_one_imei_per_unit', $r['PHONE-1']['reasons']);
        $this->assertSame(['conflict', '0'], [$r['DUP-1']['status'], $r['DUP-1']['proposed_opening_quantity']]);
    }

    public function test_refuses_a_branch_of_another_shop_and_the_same_shop(): void
    {
        $this->artisan('ra:catalogue-copy-preview', ['from' => $this->from, 'to' => $this->to, 'branch' => $this->fromBranch, '--out' => $this->out])->assertFailed();
        $this->artisan('ra:catalogue-copy-preview', ['from' => $this->to, 'to' => $this->to, 'branch' => $this->toBranch, '--out' => $this->out])->assertFailed();
        $this->assertFileDoesNotExist($this->out);
    }

    private function preview(array $accept = []): string
    {
        $this->artisan('ra:catalogue-copy-preview', ['from' => $this->from, 'to' => $this->to, 'branch' => $this->toBranch, '--out' => $this->out, '--accept-reason' => $accept])
            ->assertSuccessful();
        return hash_file('sha256', $this->out);
    }

    public function test_owner_accepted_reason_becomes_ready_in_the_preview(): void
    {
        $this->artisan('ra:catalogue-copy-preview', ['from' => $this->from, 'to' => $this->to, 'branch' => $this->toBranch, '--out' => $this->out,
            '--accept-reason' => ['unverified_default_quantity_10']])
            ->expectsOutputToContain('Accepted by the owner: unverified_default_quantity_10')
            ->expectsOutputToContain('Products: 19 · ready 13 · review 3 · excluded 2 · conflict 1')
            ->expectsOutputToContain('Proposed opening units (ready rows only): 127')->assertSuccessful();
    }

    public function test_apply_needs_the_approved_file_and_copies_without_touching_the_source(): void
    {
        $sha = $this->preview(['unverified_default_quantity_10']);
        $sourceProducts = DB::table('ra_products')->where('ra_shop_id', $this->from)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $sourceStock = DB::table('ra_stocks')->where('ra_shop_id', $this->from)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $args = ['preview' => $this->out, 'from' => $this->from, 'to' => $this->to, 'branch' => $this->toBranch];
        $this->artisan('ra:catalogue-copy-apply', $args)->assertFailed();
        $this->artisan('ra:catalogue-copy-apply', $args + ['--approved-sha' => str_repeat('a', 64)])->assertFailed();
        file_put_contents($this->out, file_get_contents($this->out)."\nEXTRA,row");   // edited after approval
        $this->artisan('ra:catalogue-copy-apply', $args + ['--approved-sha' => $sha])->assertFailed();
        $this->assertSame(1, DB::table('ra_products')->where('ra_shop_id', $this->to)->count(), 'nothing applied from an edited file');

        $sha = $this->preview(['unverified_default_quantity_10']);
        $this->artisan('ra:catalogue-copy-apply', $args + ['--approved-sha' => $sha])
            ->expectsOutputToContain('Copied 13 products and 127 opening units into shop #'.$this->to)->assertSuccessful();
        $this->assertSame(14, DB::table('ra_products')->where('ra_shop_id', $this->to)->count());
        $this->assertSame(127, (int) DB::table('ra_stocks')->where('ra_shop_id', $this->to)->where('ra_branch_id', $this->toBranch)->sum('quantity'));
        $this->assertSame(0, DB::table('ra_products')->where('ra_shop_id', $this->to)->whereIn('sku', ['QA-WEB-CASE-01', 'CHG-1', 'IP16P-256-BLK-b', 'NOCAT-1', 'PHONE-1'])->count());
        $this->assertSame('Target own', DB::table('ra_products')->where('ra_shop_id', $this->to)->where('sku', 'dup-1')->value('name'), 'target product untouched');
        // Every new detail points at a category owned by the target shop.
        $cats = DB::table('ra_catalog_product_details as d')->join('ra_catalog_categories as c', 'c.id', '=', 'd.category_id')
            ->where('d.ra_shop_id', $this->to)->pluck('c.ra_shop_id')->unique()->values()->all();
        $this->assertSame([(int) $this->to], array_map('intval', $cats));
        // The source shop is exactly as it was: copy, not transfer.
        $this->assertSame($sourceProducts, DB::table('ra_products')->where('ra_shop_id', $this->from)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all());
        $this->assertSame($sourceStock, DB::table('ra_stocks')->where('ra_shop_id', $this->from)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all());
        $this->assertSame(0, DB::table('ra_stock_movements')->where('ra_shop_id', $this->from)->count());
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'catalogue.copy_applied')->count());
        // Repeating it creates nothing more.
        $this->artisan('ra:catalogue-copy-apply', $args + ['--approved-sha' => $sha])->expectsOutputToContain('Copied 0 products and 0 opening units')->assertSuccessful();
        $this->assertSame(14, DB::table('ra_products')->where('ra_shop_id', $this->to)->count());
    }

    public function test_apply_skips_rows_whose_source_count_changed_after_the_preview(): void
    {
        $sha = $this->preview();
        DB::table('ra_stocks')->where('ra_product_id', DB::table('ra_products')->where('sku', 'CABLE-1')->value('id'))->update(['quantity' => 6]);
        $this->artisan('ra:catalogue-copy-apply', ['preview' => $this->out, 'from' => $this->from, 'to' => $this->to, 'branch' => $this->toBranch, '--approved-sha' => $sha])
            ->expectsOutputToContain('skipped CABLE-1: source_quantity_changed')->assertSuccessful();
        $this->assertSame(1, DB::table('ra_products')->where('ra_shop_id', $this->to)->count());
    }
}
