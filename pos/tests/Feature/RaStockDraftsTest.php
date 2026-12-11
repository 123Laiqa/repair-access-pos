<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaStockDraftRejected;
use App\Services\RaStockDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 0427 / 0438: central stock drafts → chosen branches after an exact-preview confirmation. Synthetic data only. */
class RaStockDraftsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin; private User $owner;
    private int $shop; private int $control; private int $north; private int $south; private int $east; private int $cn;
    private int $case; private int $cable; private int $phone;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_stock_drafts.enabled' => true, 'ra_stock_drafts.drive_folder_id' => 'sample-folder-1', 'ra_identity.mfa_enforce' => false]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $mk = fn ($n) => DB::table('ra_shops')->insertGetId(['name' => "Sample $n", 'slug' => "sample-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'] + $now);
        $this->shop = $mk('a'); $this->control = $mk('control');
        $br = fn ($s, $n) => DB::table('ra_branches')->insertGetId(['ra_shop_id' => $s, 'name' => $n, 'is_active' => 1] + $now);
        $this->north = $br($this->shop, 'North'); $this->south = $br($this->shop, 'South'); $this->east = $br($this->shop, 'East'); $this->cn = $br($this->control, 'North');
        $prod = fn ($s, $sku, $ser = 0) => DB::table('ra_products')->insertGetId(['ra_shop_id' => $s, 'sku' => $sku, 'name' => $sku, 'price_pence' => 1000, 'cost_pence' => 0, 'vat_bps' => 2000, 'is_active' => 1, 'serialized' => $ser] + $now);
        $this->case = $prod($this->shop, 'CASE-1'); $this->cable = $prod($this->shop, 'CABLE-1'); $this->phone = $prod($this->shop, 'PHONE-1', 1);
        $ccase = $prod($this->control, 'CASE-1');
        $stock = fn ($s, $b, $p, $q) => DB::table('ra_stocks')->insert(['ra_shop_id' => $s, 'ra_branch_id' => $b, 'ra_product_id' => $p, 'quantity' => $q] + $now);
        $stock($this->shop, $this->north, $this->case, 5); $stock($this->shop, $this->south, $this->case, 9);
        $stock($this->shop, $this->north, $this->cable, 3); $stock($this->shop, $this->east, $this->case, 4);
        $stock($this->control, $this->cn, $ccase, 7);
        $stock($this->shop, $this->north, $this->phone, 1);
        DB::table('ra_serial_units')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->north, 'ra_product_id' => $this->phone, 'serial' => '350000000000001', 'status' => 'in_stock'] + $now);
        $attempt = DB::table('ra_stripe_payment_attempts')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->north, 'checkout_token' => 'sample-token',
            'request_hash' => hash('sha256', 'sample-token'), 'mode' => 'test', 'amount_pence' => 1000, 'currency' => 'gbp', 'cart_snapshot' => '[]', 'status' => 'initiating'] + $now);
        DB::table('ra_stripe_stock_reservations')->insert(['ra_stripe_payment_attempt_id' => $attempt, 'ra_shop_id' => $this->shop, 'ra_branch_id' => $this->north, 'ra_product_id' => $this->cable, 'quantity' => 2,
            'status' => 'reserved', 'expires_at' => now()->addHour()] + $now);
        $this->admin = User::query()->forceCreate(['name' => 'Super', 'email' => 'super@example.test', 'password' => bcrypt('x'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('x'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
    }

    private function qty(int $b, int $p): int
    {
        return (int) DB::table('ra_stocks')->where('ra_branch_id', $b)->where('ra_product_id', $p)->value('quantity');
    }

    private function snapshot(): array
    {
        return DB::table('ra_stocks')->orderBy('id')->get(['ra_branch_id', 'ra_product_id', 'quantity'])->map(fn ($r) => (array) $r)->all();
    }

    private function save(string $csv, string $source = 'fixture', array $extra = [])
    {
        return $this->actingAs($this->admin)->postJson('/admin/master-catalogue/stock-drafts', ['source' => $source, 'csv' => $csv] + $extra);
    }

    private function show(int $id, array $branches)
    {
        return $this->actingAs($this->admin)->get('/admin/master-catalogue/stock-drafts/'.$id.'?'.http_build_query(['shop' => $this->shop, 'branches' => $branches]));
    }

    private function preview(int $id, array $branches): array
    {
        return app(RaStockDrafts::class)->preview(DB::table('ra_stock_drafts')->find($id), $this->shop, $branches);
    }

    private function apply(int $id, array $branches, string $fp)
    {
        return $this->actingAs($this->admin)->post('/admin/master-catalogue/stock-drafts/'.$id.'/apply', ['shop' => $this->shop, 'branches' => $branches, 'fingerprint' => $fp, 'confirm' => 1]);
    }

    public function test_flag_and_super_admin_only_and_saving_changes_no_stock(): void
    {
        config(['ra_stock_drafts.enabled' => false]);
        $this->actingAs($this->admin)->get('/admin/master-catalogue/stock-drafts')->assertNotFound();
        config(['ra_stock_drafts.enabled' => true]);
        $this->actingAs($this->owner)->get('/admin/master-catalogue/stock-drafts')->assertForbidden();
        $this->actingAs($this->owner)->postJson('/admin/master-catalogue/stock-drafts', ['source' => 'fixture', 'csv' => "sku,quantity\nCASE-1,1"])->assertForbidden();
        $before = $this->snapshot();
        $id = $this->save("sku,quantity,branch\nCASE-1,6,North\nCASE-1,2,South\nCABLE-1,3,North")->assertCreated()->json('draft_id');
        $this->assertSame($before, $this->snapshot());
        $this->actingAs($this->admin)->get('/admin/master-catalogue/stock-drafts')->assertOk()->assertSee('Stock drafts')->assertSee('Saving does not change stock');
        $this->assertSame(3, (int) DB::table('ra_stock_drafts')->where('id', $id)->value('row_count'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'catalogue.stock_draft_saved')->exists());
    }

    public function test_file_level_checks_price_list_bad_rows_and_renamed_duplicate(): void
    {
        // A price listing with a blank SKU column and no quantity column is not stock.
        $this->save("title,sku,price,grade\niPad sample,,199.00,B")->assertStatus(422)->assertJsonPath('issues.0.line', 1)
            ->assertJsonFragment(['reason' => 'The file needs a SKU column and a quantity column. Price lists and listings without stock counts cannot be imported as stock.']);
        $r = $this->save("sku,quantity,branch\n,4,North\nCASE-1,-1,North\nCASE-1,2.5,South\nCABLE-1,3,North\ncable-1,4,north")->assertStatus(422);
        $this->assertSame(['This row has no SKU.', 'Quantity must be a whole number of 0 or more.', 'Quantity must be a whole number of 0 or more.', 'Repeats row 5 for the same SKU and branch.'],
            array_column($r->json('issues'), 'reason'));
        $this->assertSame(0, DB::table('ra_stock_drafts')->count());
        $id = $this->save("sku,quantity,branch\nCASE-1,6,North\nCASE-1,2,South", 'drive', ['drive_folder_id' => 'sample-folder-1', 'file_name' => 'count.csv'])->assertCreated()->json('draft_id');
        // Same rows, different order and file name.
        $this->save("Branch,SKU,Qty\nSouth,CASE-1,2\nnorth,CASE-1,6", 'drive', ['drive_folder_id' => 'sample-folder-1', 'file_name' => 'count (1).csv'])
            ->assertStatus(409)->assertJsonPath('draft_id', $id);
        // Only the approved folder.
        $this->save("sku,quantity\nCASE-1,1", 'drive', ['drive_folder_id' => 'other-folder'])->assertStatus(422)->assertJsonPath('error', 'Files are accepted only from the approved Drive folder.');
        config(['ra_stock_drafts.drive_folder_id' => '']);
        $this->save("sku,quantity\nCASE-1,1", 'drive', ['drive_folder_id' => ''])->assertStatus(422);
        // Uploads through the form too.
        $file = UploadedFile::fake()->createWithContent('upload.csv', "sku,quantity\nCASE-1,8\n");
        $this->actingAs($this->admin)->post('/admin/master-catalogue/stock-drafts', ['file' => $file, 'name' => 'Upload'])->assertRedirect();
        $this->assertSame('upload', DB::table('ra_stock_drafts')->where('name', 'Upload')->value('source'));
    }

    public function test_preview_rows_branches_unlisted_skus_and_shop_level_problems(): void
    {
        $id = $this->save("sku,quantity,branch\nCASE-1,6,North\nCASE-1,2,South\nCASE-1,1,East")->json('draft_id');
        $p = $this->preview($id, [$this->north, $this->south]);
        $this->assertTrue($p['can_apply']);
        $this->assertSame([[5, 6, 'change'], [9, 2, 'change'], [null, 1, 'not_selected']], array_map(fn ($r) => [$r['current'], $r['proposed'], $r['status']], $p['rows']));
        $this->assertSame(['East'], $p['unchanged_branches']->pluck('name')->all());
        $this->show($id, [$this->north, $this->south])->assertOk()->assertSee('2 to change')->assertSee('Not changed: East.')->assertSee('Branch not chosen');

        // No branch column: one branch only, never copied into several.
        $solo = $this->save("sku,quantity\nCASE-1,7")->json('draft_id');
        $p = $this->preview($solo, [$this->north, $this->south]);
        $this->assertFalse($p['can_apply']);
        $this->assertSame('This row has no branch. Choose one branch for this file, or add a branch column.', $p['issues'][0]['reason']);
        $this->assertTrue($this->preview($solo, [$this->south])['can_apply']);

        // Unknown SKU, unknown branch, IMEI rules, reserved stock, repeated IMEI.
        $bad = $this->save("sku,quantity,branch,imei\nNOPE,1,North,\nCASE-1,1,Westside,\nCABLE-1,0,North,\nPHONE-1,1,North,\nPHONE-1,2,North,350000000000009\nPHONE-1,0,North,350000000000001\nPHONE-1,1,North,350000000000001x")->json('draft_id');
        $p = $this->preview($bad, [$this->north]);
        $this->assertFalse($p['can_apply']);
        $reasons = array_column($p['issues'], 'reason', 'line');
        $this->assertStringContainsString('SKU is absent from this shop', $reasons[2]);
        $this->assertSame('“Westside” is not a branch of this shop.', $reasons[3]);
        $this->assertSame('This count would remove stock reserved for an order.', $reasons[4]);
        $this->assertStringContainsString('Enter one IMEI per tracked unit', $reasons[5]);
        $this->assertStringContainsString('Enter one IMEI per tracked unit', $reasons[6]);
        // Branches of another shop are refused.
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->preview($id, [$this->cn]);
    }

    public function test_apply_writes_exact_preview_once_with_receipt_and_leaves_others_unchanged(): void
    {
        $id = $this->save("sku,quantity,branch,imei\nCASE-1,6,North,\nCASE-1,2,South,\nCABLE-1,3,North,\nPHONE-1,0,North,350000000000001\nPHONE-1,1,North,350000000000002\nCASE-1,1,East,")->json('draft_id');
        $branches = [$this->south, $this->north];
        $fp = $this->preview($id, $branches)['fingerprint'];
        $control = $this->qty($this->cn, DB::table('ra_products')->where('ra_shop_id', $this->control)->value('id'));
        // Not confirmed: nothing.
        $this->actingAs($this->admin)->post("/admin/master-catalogue/stock-drafts/$id/apply", ['shop' => $this->shop, 'branches' => $branches, 'fingerprint' => $fp])->assertSessionHasErrors('confirm');
        $this->assertSame(5, $this->qty($this->north, $this->case));
        $this->apply($id, $branches, $fp)->assertRedirect()->assertSessionHas('message', fn ($m) => str_contains($m, 'Applied in Sample a: 4 stock lines changed'));
        $this->assertSame([6, 2, 3, 4], [$this->qty($this->north, $this->case), $this->qty($this->south, $this->case), $this->qty($this->north, $this->cable), $this->qty($this->east, $this->case)]);
        $this->assertSame('removed', DB::table('ra_serial_units')->where('serial', '350000000000001')->value('status'));
        $this->assertSame($this->north, (int) DB::table('ra_serial_units')->where('serial', '350000000000002')->value('ra_branch_id'));
        $this->assertSame($control, $this->qty($this->cn, DB::table('ra_products')->where('ra_shop_id', $this->control)->value('id')));
        $app = DB::table('ra_stock_draft_applications')->first();
        $this->assertSame(4, (int) $app->changed_count);
        $this->assertSame(4, DB::table('ra_stock_movements')->where('ra_shop_id', $this->shop)->where('user_id', $this->admin->id)->count());
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'stock.draft_applied')->where('ra_shop_id', $this->shop)->exists());

        // Repeat of the same confirmation: same receipt, nothing more.
        $this->apply($id, $branches, $fp)->assertSessionHas('message', fn ($m) => str_contains($m, 'already applied'));
        $this->assertSame(1, DB::table('ra_stock_draft_applications')->count());
        $this->assertSame(6, $this->qty($this->north, $this->case));

        // Receipt: reference, shop, branches, SKU before/after, time, who.
        $csv = $this->actingAs($this->admin)->get("/admin/master-catalogue/stock-drafts/receipts/{$app->id}.csv")->assertOk()->streamedContent();
        $this->assertStringContainsString('reference,shop,branch,sku,imei,before,after,change,applied_at_utc,confirmed_by', $csv);
        $this->assertStringContainsString($app->id.',"Sample a",North,CASE-1,,5,6,1,', $csv);
        $this->assertStringContainsString('Super <super@example.test>', $csv);
        $this->actingAs($this->owner)->get("/admin/master-catalogue/stock-drafts/receipts/{$app->id}.csv")->assertForbidden();

        // The same rows again (a new draft for one branch) are refused for that branch.
        $again = $this->save("sku,quantity\nCASE-1,2")->json('draft_id');
        $p = $this->preview($again, [$this->south]);
        $this->assertFalse($p['can_apply']);
        $this->assertStringContainsString('already applied to this branch (receipt '.$app->id, $p['issues'][0]['reason']);
    }

    public function test_stale_preview_and_changed_branch_choice_change_nothing(): void
    {
        $id = $this->save("sku,quantity,branch\nCASE-1,6,North\nCASE-1,2,South")->json('draft_id');
        $fp = $this->preview($id, [$this->north, $this->south])['fingerprint'];
        DB::table('ra_stocks')->where('ra_branch_id', $this->north)->where('ra_product_id', $this->case)->update(['quantity' => 4]);
        $this->apply($id, [$this->north, $this->south], $fp)->assertSessionHas('draft_error', fn ($m) => str_contains($m, 'changed after you reviewed this preview'));
        $this->assertSame([4, 9], [$this->qty($this->north, $this->case), $this->qty($this->south, $this->case)]);
        $this->assertSame(0, DB::table('ra_stock_draft_applications')->count());
        // A preview for North only cannot be used to apply North and South.
        $fpNorth = $this->preview($id, [$this->north])['fingerprint'];
        $this->apply($id, [$this->north, $this->south], $fpNorth)->assertSessionHas('draft_error');
        $this->assertSame(9, $this->qty($this->south, $this->case));
        // Fresh review works.
        $this->apply($id, [$this->north, $this->south], $this->preview($id, [$this->north, $this->south])['fingerprint'])->assertSessionHas('message');
        $this->assertSame([6, 2], [$this->qty($this->north, $this->case), $this->qty($this->south, $this->case)]);
    }

    public function test_agent_handoff_is_preview_only_and_service_refuses_duplicates(): void
    {
        // The JSON hand-off saves a draft; it has no way to apply.
        $r = $this->save("sku,quantity,branch\nCASE-1,6,North", 'drive', ['drive_folder_id' => 'sample-folder-1', 'drive_file_id' => 'sample-file-1', 'file_name' => 'north.csv'])->assertCreated();
        $this->assertStringContainsString('No stock has changed', $r->json('note'));
        $this->assertSame(5, $this->qty($this->north, $this->case));
        $this->assertSame('sample-file-1', DB::table('ra_stock_drafts')->value('source_ref'));
        $id = DB::table('ra_stock_drafts')->value('id');
        $fp = $this->preview($id, [$this->north])['fingerprint'];
        $this->actingAs($this->admin)->postJson("/admin/master-catalogue/stock-drafts/$id/apply", ['shop' => $this->shop, 'branches' => [$this->north], 'fingerprint' => $fp, 'confirm' => 1])->assertForbidden();
        $this->assertSame(5, $this->qty($this->north, $this->case));
        $this->expectException(RaStockDraftRejected::class);
        app(RaStockDrafts::class)->create(RaStockDrafts::csvTable("sku,quantity,branch\nCASE-1,6,north"), ['source' => 'fixture'], $this->admin->id);
    }

    public function test_draft_only_agent_key_saves_drafts_from_the_folder_and_nothing_else(): void
    {
        $url = '/api/v1/stock-drafts/agent';
        $body = ['drive_folder_id' => 'sample-folder-1', 'drive_file_id' => 'sample-file-9', 'file_name' => 'valid.csv', 'csv' => "sku,quantity,branch\nCASE-1,6,North"];
        // Off until a key hash is set.
        $this->postJson($url, $body, ['Authorization' => 'Bearer rasd_sample'])->assertNotFound();
        config(['ra_stock_drafts.agent_token_sha256' => hash('sha256', 'rasd_sample')]);
        $this->postJson($url, $body)->assertStatus(401);
        $this->postJson($url, $body, ['Authorization' => 'Bearer rasd_wrong'])->assertStatus(401);
        $this->postJson($url, ['drive_folder_id' => 'other'] + $body, ['Authorization' => 'Bearer rasd_sample'])->assertStatus(422);
        $r = $this->postJson($url, $body, ['Authorization' => 'Bearer rasd_sample'])->assertCreated();
        $id = $r->json('draft_id');
        $this->assertSame(['agent', 'sample-file-9', null], [DB::table('ra_stock_drafts')->where('id', $id)->value('source'), DB::table('ra_stock_drafts')->where('id', $id)->value('source_ref'), DB::table('ra_stock_drafts')->where('id', $id)->value('created_by')]);
        // Renamed byte-identical copy and an invalid file.
        $this->postJson($url, ['file_name' => 'valid (copy).csv', 'drive_file_id' => 'sample-file-10'] + $body, ['Authorization' => 'Bearer rasd_sample'])->assertStatus(409)->assertJsonPath('draft_id', $id);
        $this->postJson($url, ['csv' => "sku,quantity\nCASE-1,abc", 'drive_file_id' => 'sample-file-11'] + $body, ['Authorization' => 'Bearer rasd_sample'])->assertStatus(422)->assertJsonPath('issues.0.line', 2);
        // The key opens nothing else: no draft pages, no apply, no receipts.
        $fp = $this->preview($id, [$this->north])['fingerprint'];
        $this->post("/admin/master-catalogue/stock-drafts/$id/apply", ['shop' => $this->shop, 'branches' => [$this->north], 'fingerprint' => $fp, 'confirm' => 1], ['Authorization' => 'Bearer rasd_sample'])->assertRedirect();
        $this->get("/admin/master-catalogue/stock-drafts/$id", ['Authorization' => 'Bearer rasd_sample'])->assertRedirect();
        $this->assertSame(5, $this->qty($this->north, $this->case));
        $this->assertSame(0, DB::table('ra_stock_draft_applications')->count());
        $this->actingAs($this->admin)->get('/admin/master-catalogue/stock-drafts')->assertSee('draft-only agent key set');
    }
}
