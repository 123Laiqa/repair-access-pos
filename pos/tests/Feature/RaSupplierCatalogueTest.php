<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SupplierCatalogue\FakeSupplierFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaSupplierCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private int $supA; private int $supB; private User $owner;

    private string $storageDir;

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->storageDir));
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Previews are written under storage; keep them out of the working tree.
        $this->storageDir = sys_get_temp_dir().'/ra-supplier-storage-'.bin2hex(random_bytes(4));
        mkdir($this->storageDir.'/app/private', 0777, true);
        $this->app->useStoragePath($this->storageDir);
        FakeSupplierFeed::$rows = null;
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix Phones', 'slug' => 'fix-phones-sc', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'sc-owner@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->supA = DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sample Parts Ltd'] + $now);
        $this->supB = DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Example Spares'] + $now);
        config(['ra_supplier_catalogue.enabled' => true]);
    }

    private function csv(string $body): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('prices.csv', $body);
    }

    private function import(int $supplier, string $body): string
    {
        $res = $this->actingAs($this->owner)->post('/pos/supplier-catalogue/import', ['supplier_id' => $supplier, 'file' => $this->csv($body)])->assertRedirect();
        return basename(parse_url($res->headers->get('Location'), PHP_URL_PATH));
    }

    private function apply(string $token): void
    {
        $sha = $this->get("/pos/supplier-catalogue/import/{$token}")->viewData('diff')['sha256'];
        $this->post("/pos/supplier-catalogue/import/{$token}", ['sha256' => $sha, 'confirm' => 1])->assertRedirect(route('ra.supplier-catalogue.index'));
    }

    public function test_price_list_is_previewed_then_applied_and_hidden_rows_keep_links(): void
    {
        $token = $this->import($this->supA, "\xEF\xBB\xBFSKU,Description,Trade Price,Stock,Compatible\nSP-13-OLED,iPhone 13 OLED screen,£65.00,12,iPhone 13\nSP-13-BAT,iPhone 13 battery,14.5,2,iPhone 13\nBAD,No price,,1,\n");
        $page = $this->get("/pos/supplier-catalogue/import/{$token}")->assertOk()->assertSee('2 new')->assertSee('Row 4: cost is not a price like 12.50.');
        $this->assertSame(0, DB::table('ra_supplier_catalogue_items')->count()); // preview changes nothing
        $this->post("/pos/supplier-catalogue/import/{$token}", ['sha256' => str_repeat('0', 64), 'confirm' => 1])->assertSessionHasErrors('file');
        $this->apply($token);
        $this->assertSame(['in_stock', 'low'], DB::table('ra_supplier_catalogue_items')->orderBy('supplier_sku', 'desc')->pluck('stock_status')->all());
        $this->assertSame(1450, (int) DB::table('ra_supplier_catalogue_items')->where('supplier_sku', 'SP-13-BAT')->value('cost_pence'));

        DB::table('ra_supplier_catalogue_items')->where('supplier_sku', 'SP-13-BAT')->update(['ra_product_id' => 999]);
        $token = $this->import($this->supA, "sku,name,cost\nSP-13-OLED,iPhone 13 OLED screen,60.00\n");
        $this->get("/pos/supplier-catalogue/import/{$token}")->assertSee('0 new · 1 changed · 1 no longer listed', false)->assertSee('£65.00')->assertSee('£60.00');
        $this->apply($token);
        $bat = DB::table('ra_supplier_catalogue_items')->where('supplier_sku', 'SP-13-BAT')->first();
        $this->assertSame([0, 999], [(int) $bat->active, (int) $bat->ra_product_id]);
        $this->assertSame(2, DB::table('ra_supplier_catalogue_imports')->count());
    }

    public function test_search_across_suppliers_and_create_one_draft_order_per_supplier(): void
    {
        $this->apply($this->import($this->supA, "sku,name,cost,stock,compatible\nSP-13-OLED,iPhone 13 OLED screen,65.00,in stock,iPhone 13\n"));
        $this->apply($this->import($this->supB, "sku,name,cost,stock,compatible\nEX-13-OLED,OLED display assembly,59.00,out,iPhone 13\nEX-S22,S22 back,9,yes,Galaxy S22\n"));
        $existing = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Our 13 OLED', 'sku' => 'OUR-13', 'barcode' => 'SP-13-OLED', 'price_pence' => 12000, 'serialized' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $res = $this->get('/pos/supplier-catalogue?q=iPhone 13')->assertOk()->assertSee('Sample Parts Ltd')->assertSee('Example Spares')->assertDontSee('S22 back');
        $results = $res->viewData('results');
        $this->assertSame('SP-13-OLED', $results->first()->supplier_sku); // out-of-stock parts listed last
        $ids = $results->pluck('id', 'supplier_sku');

        $this->post('/pos/supplier-catalogue/order', ['branch_id' => $this->branch, 'qty' => [$ids['SP-13-OLED'] => 3, $ids['EX-13-OLED'] => 2]])
            ->assertRedirect(route('ra.po.index'))->assertSessionHas('message');
        $orders = DB::table('ra_purchase_orders')->orderBy('id')->get();
        $this->assertCount(2, $orders);
        $this->assertSame(['draft', 'draft'], $orders->pluck('status')->all());
        $lines = DB::table('ra_purchase_order_lines')->orderBy('id')->get();
        $this->assertSame([$existing, 3, 6500], [(int) $lines[0]->ra_product_id, (int) $lines[0]->quantity, (int) $lines[0]->unit_cost_pence]);
        $new = DB::table('ra_products')->where('id', $lines[1]->ra_product_id)->first();
        $this->assertSame(['EX-13-OLED', 'OLED display assembly', 5900], [$new->sku, $new->name, (int) $new->cost_pence]);
        $this->assertSame($new->id, DB::table('ra_supplier_catalogue_items')->where('supplier_sku', 'EX-13-OLED')->value('ra_product_id'));
        $this->assertSame(0, DB::table('ra_stock_movements')->count());

        $this->post('/pos/supplier-catalogue/order', ['branch_id' => $this->branch, 'qty' => [$ids['SP-13-OLED'] => 0]])->assertSessionHasErrors('items');
    }

    public function test_feed_is_a_test_stand_in_and_access_is_limited(): void
    {
        $this->actingAs($this->owner)->post("/pos/supplier-catalogue/feed/{$this->supA}")->assertNotFound(); // no feed configured
        config(['ra_supplier_catalogue.feed' => 'fake']);
        $this->post("/pos/supplier-catalogue/feed/{$this->supA}")->assertSessionHas('message', 'Sample Parts Ltd updated from the test feed: 3 new, 0 changed.');
        $this->assertSame('feed', DB::table('ra_supplier_catalogue_imports')->value('source'));

        $now = ['created_at' => now(), 'updated_at' => now()];
        $cashier = User::query()->forceCreate(['name' => 'C', 'email' => 'sc-c@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'cashier', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->actingAs($cashier)->get('/pos/supplier-catalogue')->assertForbidden();
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other-sc', 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        $outsider = User::query()->forceCreate(['name' => 'Out', 'email' => 'sc-out@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $other]);
        $this->actingAs($outsider)->post("/pos/supplier-catalogue/feed/{$this->supA}")->assertNotFound();
        $this->actingAs($outsider)->get('/pos/supplier-catalogue?q=Sample')->assertOk()->assertDontSee('Sample iPhone 13');
        $item = DB::table('ra_supplier_catalogue_items')->value('id');
        $otherBranch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $other, 'name' => 'Theirs', 'is_active' => 1] + $now);
        $this->actingAs($outsider)->post('/pos/supplier-catalogue/order', ['branch_id' => $otherBranch, 'qty' => [$item => 1]])->assertSessionHasErrors('items');
        $token = $this->import($this->supA, "sku,name,cost\nA,B,1\n");
        $this->actingAs($outsider)->get("/pos/supplier-catalogue/import/{$token}")->assertNotFound();
        config(['ra_supplier_catalogue.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/supplier-catalogue')->assertNotFound();
    }
}
