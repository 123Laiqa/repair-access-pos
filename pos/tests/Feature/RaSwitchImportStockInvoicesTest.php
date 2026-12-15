<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Moving products, stock and past invoices over from another POS. Synthetic data only. */
class RaSwitchImportStockInvoicesTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_identity.mfa_enforce' => false, 'ra_switch_import.enabled' => true]);
        $this->travelTo('2027-01-20 10:00:00');
        $this->shop = RaShop::create(['name' => 'Fix Phones', 'slug' => 'switch-stock-shop', 'contact_email' => 'stock@example.test', 'status' => 'approved']);
        $this->branch = RaBranch::create(['name' => 'High Street', 'ra_shop_id' => $this->shop->id, 'is_active' => true]);
        $this->owner = User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('synthetic-password-12'),
            'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
    }

    // Square item library export: the stock column carries the location name.
    private const SQUARE = "Token,Item Name,Variation Name,SKU,Categories,Price,Default Unit Cost,Tax - VAT (20%),Current Quantity High Street,GTIN\n"
        ."SQ1,USB-C cable,1m,CAB-1,Accessories,£9.99,2.10,20,14,5012345678900\n"
        ."SQ2,Screen protector,iPhone 13,PROT-13,Accessories > Glass,7.50,0.80,20,-3,\n"
        ."SQ3,Phone case,Regular,CASE-1,Cases,abc,1,20,2,\n"
        ."SQ4,Existing charger,Regular,CHG-OLD,Chargers,19.99,5,20,8,\n"
        ."SQ5,Duplicate cable,Regular,CAB-1,Accessories,4.99,1,20,1,\n";

    public function test_square_products_and_stock_are_previewed_and_imported_once(): void
    {
        $existing = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'chg-old', 'name' => 'Charger', 'price_pence' => 2500,
            'cost_pence' => 0, 'vat_bps' => 2000, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->get(route('ra.switch.template', 'products'))->assertOk();
        $id = $this->upload('products', 'square', self::SQUARE);
        $import = DB::table('ra_switch_imports')->find($id);
        $mapping = json_decode($import->mapping, true);
        $headings = json_decode($import->headings, true);
        $this->assertSame('Current Quantity High Street', $headings[$mapping['quantity']]);
        $this->assertSame('GTIN', $headings[$mapping['barcode']]);

        $page = $this->get(route('ra.switch.show', $id))->assertOk()->assertSee('USB-C cable - 1m')->assertSee('price and stock stay as they are', false);
        $plan = $page->viewData('plan');
        $this->assertSame(['new' => 2, 'matched' => 1, 'already' => 0, 'problems' => 2], $plan['counts']);
        $this->assertDatabaseCount('ra_products', 1);

        $this->post(route('ra.switch.confirm', $id), ['confirmed' => '1', 'version' => $page->viewData('version')])
            ->assertSessionHas('message', 'Imported 2 products (14 items in stock), 1 products matched to ones you already had.');
        $cable = DB::table('ra_products')->where('sku', 'CAB-1')->first();
        $this->assertSame('USB-C cable - 1m', $cable->name);
        $this->assertSame(999, (int) $cable->price_pence);
        $this->assertSame(210, (int) $cable->cost_pence);
        $this->assertSame(2000, (int) $cable->vat_bps);
        $this->assertSame('5012345678900', $cable->barcode);
        $this->assertFalse((bool) $cable->publish_website);
        $this->assertSame(14, (int) DB::table('ra_stocks')->where('ra_product_id', $cable->id)->where('ra_branch_id', $this->branch->id)->value('quantity'));
        $this->assertDatabaseHas('ra_stock_movements', ['ra_product_id' => $cable->id, 'quantity_change' => 14, 'reason' => 'switch_import']);
        $glass = DB::table('ra_products')->where('sku', 'PROT-13')->first();
        $this->assertSame('Glass', $glass->category);
        $this->assertSame(0, (int) DB::table('ra_stocks')->where('ra_product_id', $glass->id)->value('quantity'));
        $this->assertSame(2500, (int) DB::table('ra_products')->where('id', $existing)->value('price_pence'));
        $this->assertSame(0, DB::table('ra_stocks')->where('ra_product_id', $existing)->count());
        $this->assertSame(3, DB::table('ra_switch_links')->where('kind', 'product')->count());

        $again = $this->upload('products', 'square', self::SQUARE);
        $this->assertSame(3, $this->get(route('ra.switch.show', $again))->viewData('plan')['counts']['already']);
    }

    public function test_products_need_a_branch_of_this_shop(): void
    {
        $other = RaShop::create(['name' => 'Other', 'slug' => 'switch-other', 'contact_email' => 'other@example.test', 'status' => 'approved']);
        $otherBranch = RaBranch::create(['name' => 'Elsewhere', 'ra_shop_id' => $other->id, 'is_active' => true]);
        $this->actingAs($this->owner)->post(route('ra.switch.upload'), ['kind' => 'products', 'source_system' => 'shopify',
            'file' => UploadedFile::fake()->createWithContent('p.csv', self::SQUARE)])->assertSessionHasErrors('branch_id');
        $this->post(route('ra.switch.upload'), ['kind' => 'products', 'source_system' => 'shopify', 'branch_id' => $otherBranch->id,
            'file' => UploadedFile::fake()->createWithContent('p.csv', self::SQUARE)])->assertStatus(403);
        $this->assertDatabaseCount('ra_switch_imports', 0);
    }

    // One row per invoice line, as many POS sales exports give it.
    private const INVOICES = "Invoice Number,Customer,Email,Date,Item,Qty,Line Total,Total,Amount Paid,Status,Notes\n"
        ."INV-1,Ann Example,ann@example.test,03/11/2026,Screen repair,1,89.00,99.00,99.00,Paid,Warranty 90 days\n"
        ."INV-1,Ann Example,ann@example.test,03/11/2026,Glass protector,1,10.00,99.00,99.00,Paid,\n"
        ."INV-2,New Person,new@example.test,05/11/2026,Battery,1,45,45,0,Unpaid,\n"
        ."INV-3,,,06/11/2026,Cable,2,19.98,19.98,19.98,Paid,\n"
        ."INV-4,Bad Date,bad@example.test,32/13/2026,Cable,1,5,5,5,Paid,\n"
        ."INV-5,Future,future@example.test,01/02/2028,Cable,1,5,5,5,Paid,\n";

    public function test_past_invoices_are_kept_as_history_without_touching_sales(): void
    {
        $ann = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Ann Example', 'email' => 'ann@example.test',
            'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner);
        $this->post(route('ra.switch.upload'), ['kind' => 'invoices', 'source_system' => 'repairshopr',
            'file' => UploadedFile::fake()->createWithContent('invoices.csv', self::INVOICES)])->assertSessionHasNoErrors();
        $id = (int) DB::table('ra_switch_imports')->max('id');
        $this->assertNull(DB::table('ra_switch_imports')->where('id', $id)->value('ra_branch_id'));

        $page = $this->get(route('ra.switch.show', $id))->assertOk()->assertSee('INV-1')->assertSee('Walk-in')->assertSee('history', false);
        $plan = $page->viewData('plan');
        $this->assertSame(['new' => 3, 'matched' => 0, 'already' => 0, 'problems' => 2], $plan['counts']);

        $this->post(route('ra.switch.confirm', $id), ['confirmed' => '1', 'version' => $page->viewData('version')])
            ->assertSessionHas('message', 'Imported 1 new customers, 3 past invoices.');
        $first = DB::table('ra_switch_invoices')->where('source_id', 'INV-1')->first();
        $this->assertSame($ann, (int) $first->ra_customer_id);
        $this->assertSame(9900, (int) $first->total_pence);
        $this->assertSame(9900, (int) $first->paid_pence);
        $this->assertStringContainsString('1 x Screen repair - £89.00', $first->items);
        $this->assertStringContainsString('1 x Glass protector - £10.00', $first->items);
        $new = DB::table('ra_customers')->where('email', 'new@example.test')->first();
        $this->assertStringContainsString('Brought over from RepairShopr with invoice INV-2', $new->notes);
        $this->assertNull(DB::table('ra_switch_invoices')->where('source_id', 'INV-3')->value('ra_customer_id'));
        $this->assertDatabaseCount('ra_sales', 0);

        $this->get(route('ra.switch.invoices'))->assertOk()->assertSee('INV-2')->assertSee('New Person')->assertSee('£45.00');
        $this->get(route('ra.switch.invoices', ['q' => 'Ann']))->assertOk()->assertSee('INV-1')->assertDontSee('INV-2');

        $this->post(route('ra.switch.upload'), ['kind' => 'invoices', 'source_system' => 'repairshopr',
            'file' => UploadedFile::fake()->createWithContent('invoices.csv', self::INVOICES)]);
        $again = (int) DB::table('ra_switch_imports')->max('id');
        $this->assertSame(3, $this->get(route('ra.switch.show', $again))->viewData('plan')['counts']['already']);
    }

    public function test_another_shops_invoices_are_not_listed(): void
    {
        $other = RaShop::create(['name' => 'Other', 'slug' => 'switch-other-2', 'contact_email' => 'o2@example.test', 'status' => 'approved']);
        DB::table('ra_switch_invoices')->insert(['ra_shop_id' => $other->id, 'source_system' => 'other', 'source_id' => 'SECRET-9',
            'total_pence' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->get(route('ra.switch.invoices'))->assertOk()->assertDontSee('SECRET-9');
    }

    public function test_all_twenty_competitor_systems_are_offered(): void
    {
        $page = $this->actingAs($this->owner)->get(route('ra.switch.index'))->assertOk();
        foreach (['RepairDesk', 'RepairShopr', 'Orderry', 'Square', 'Shopify', 'Lightspeed', 'Zettle', 'Epos Now'] as $name) $page->assertSee($name, false);
        $this->assertCount(21, $page->viewData('systems'));
    }

    private function upload(string $kind, string $system, string $csv): int
    {
        $this->post(route('ra.switch.upload'), ['kind' => $kind, 'source_system' => $system, 'branch_id' => $this->branch->id,
            'file' => UploadedFile::fake()->createWithContent($kind.'.csv', $csv)])->assertSessionHasNoErrors();
        return (int) DB::table('ra_switch_imports')->max('id');
    }
}
