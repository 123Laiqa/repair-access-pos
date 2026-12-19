<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaWebsiteEnquiries;
use App\Services\StorefrontCatalogue;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Owner's list, 18 Dec 2026: repair price grid, Ask for quote, website enquiries to pos@ and step-by-step add stock. */
class RaPosToolsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $other;
    private int $branch;
    private int $device;
    private User $owner;
    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Grid Phones', 'slug' => 'grid-phones', 'contact_email' => 'g@example.test', 'status' => 'approved'] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Other Phones', 'slug' => 'other-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $mk = fn ($role, $email) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->owner = $mk('owner', 'owner@grid.test');
        $this->cashier = $mk('cashier', 'cashier@grid.test');
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Phones'] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $this->shop, 'device_type_id' => $type, 'name' => 'Sample'] + $now);
        $this->device = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $this->shop, 'brand' => 'Sample', 'model' => 'Sample Phone 1', 'active' => 1,
            'device_type_id' => $type, 'device_brand_id' => $brand] + $now);
        DB::table('ra_repair_services')->insert(['ra_shop_id' => $this->shop, 'device_brand' => 'Sample', 'device_model' => 'Sample Phone 1', 'repair_name' => 'Screen',
            'model_key' => 'sample phone 1', 'repair_key' => 'screen', 'price_pence' => 8000, 'is_active' => 1, 'publish_website' => true, 'device_id' => $this->device] + $now);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->shop, 'domain' => 'grid-phones.test'] + $now);
    }

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

    // ---- repair price grid ------------------------------------------------------------------------------------

    public function test_grid_is_off_until_switched_on_and_only_owners_and_managers_save(): void
    {
        $this->actingAs($this->owner)->get('/pos/repair-prices')->assertNotFound();
        config(['ra_pos_tools.repair_price_grid' => true]);
        // Owner, 19 Dec call: Manage Repair Prices is the price grid; this page stays for its "Ask for quote" setting.
        $this->actingAs($this->owner)->get('/pos/repair-prices')->assertRedirect(route('ra.grid.repairs'));
        config(['ra_price_grids.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/repair-prices')->assertOk()->assertSee('Sample Phone 1')->assertSee('Screen')->assertSee('80.00')->assertSee('Save all');
        $this->actingAs($this->cashier)->get('/pos/repair-prices')->assertOk()->assertDontSee('Save all');
        $this->actingAs($this->cashier)->postJson('/pos/repair-prices', ['cells' => [['device_id' => $this->device, 'repair' => 'Screen', 'price' => '1']]])->assertForbidden();
    }

    public function test_save_all_updates_prices_adds_new_repairs_and_marks_ask_for_quote(): void
    {
        config(['ra_pos_tools.repair_price_grid' => true]);
        $this->actingAs($this->owner)->postJson('/pos/repair-prices', ['cells' => [
            ['device_id' => $this->device, 'repair' => 'Screen', 'price' => '89.50'],
            ['device_id' => $this->device, 'repair' => 'Battery', 'price' => '45'],
            ['device_id' => $this->device, 'repair' => 'Water damage', 'price' => null, 'ask_quote' => true],
            ['device_id' => $this->device, 'repair' => 'Charging port', 'price' => ''],
        ]])->assertOk()->assertJson(['saved' => 3]);
        $rows = DB::table('ra_repair_services')->where('ra_shop_id', $this->shop)->orderBy('repair_name')->get()->keyBy('repair_name');
        $this->assertSame(1, DB::table('ra_repair_services')->where('repair_key', 'screen')->count());
        $this->assertSame([8950, 4500, 0], [(int) $rows['Screen']->price_pence, (int) $rows['Battery']->price_pence, (int) $rows['Water damage']->price_pence]);
        $this->assertTrue((bool) $rows['Water damage']->ask_quote);
        $this->assertFalse($rows->has('Charging port'));
        $this->assertSame(4500, (int) DB::table('ra_catalog_repair_types')->where('device_id', $this->device)->where('name', 'Battery')->value('price_pence'));

        // Another shop's model is refused.
        $foreign = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $this->other, 'brand' => 'X', 'model' => 'Y', 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->postJson('/pos/repair-prices', ['cells' => [['device_id' => $foreign, 'repair' => 'Screen', 'price' => '1']]])->assertStatus(422);

        // Website: priced repairs as before, quote-only repairs in their own list.
        StorefrontTenant::use($this->shop, $this->branch);
        $item = collect(StorefrontCatalogue::items())->firstWhere('id', 'repair-'.$this->device);
        $this->assertSame(['Battery', 'Screen'], collect($item['services'])->pluck(0)->sort()->values()->all());
        $this->assertSame(['Water damage'], $item['askQuote']);

        // Switched off: the website goes back to listing every repair with a price.
        config(['ra_pos_tools.repair_price_grid' => false]);
        $item = collect(StorefrontCatalogue::items())->firstWhere('id', 'repair-'.$this->device);
        $this->assertArrayNotHasKey('askQuote', $item);
    }

    // ---- website enquiries to pos@ ----------------------------------------------------------------------------

    public function test_enquiries_are_saved_and_mailed_to_the_pos_mailbox(): void
    {
        Mail::fake();
        try { RaWebsiteEnquiries::submit($this->shop, 'not_listed', []); $this->fail('switch off'); } catch (ValidationException) {}
        config(['ra_business_email.website_enquiries' => true]);

        try { RaWebsiteEnquiries::submit($this->shop, 'not_listed', ['name' => 'Sam', 'email' => 'nope']); $this->fail('bad email'); } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }
        $key = str_repeat('a', 20);
        $r1 = RaWebsiteEnquiries::submit($this->shop, 'not_listed', ['name' => 'Sam Sample', 'email' => 'sam@example.test', 'brand' => 'Sample',
            'model' => 'Sample Fold 9', 'message' => '<b>Screen</b> flickers', 'key' => $key]);
        $r2 = RaWebsiteEnquiries::submit($this->shop, 'not_listed', ['name' => 'Sam Sample', 'email' => 'sam@example.test', 'brand' => 'Sample',
            'model' => 'Sample Fold 9', 'message' => 'Screen flickers', 'key' => $key]);
        $this->assertSame($r1['ref'], $r2['ref']);
        $row = DB::table('ra_website_enquiries')->first();
        $this->assertSame(['pos@grid-phones.test', 'sent', 'Screen flickers'], [$row->mailed_to, $row->mail_state, $row->message]);
        $this->assertSame(1, DB::table('ra_website_enquiries')->count());

        RaWebsiteEnquiries::submit($this->shop, 'quote', ['name' => 'Ana', 'email' => 'ana@example.test', 'brand' => 'Sample', 'model' => 'Sample Phone 1', 'repair' => 'Water damage']);
        $this->assertSame(2, DB::table('ra_website_enquiries')->where('mail_state', 'sent')->count());

        // A shop with no domain keeps the enquiry so nothing is lost.
        RaWebsiteEnquiries::submit($this->other, 'contact', ['name' => 'Kim', 'email' => 'kim@example.test', 'message' => 'Open Sunday?']);
        $this->assertSame('no_mailbox', DB::table('ra_website_enquiries')->where('ra_shop_id', $this->other)->value('mail_state'));
    }

    // ---- step-by-step add stock -------------------------------------------------------------------------------

    public function test_add_stock_in_steps_for_counted_and_serialized_products(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $case = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => 'CASE-1', 'name' => 'Clear case', 'price_pence' => 1200, 'cost_pence' => 100,
            'vat_bps' => 2000, 'serialized' => false, 'is_active' => true] + $now);
        $phone = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => 'PH-1', 'name' => 'Sample handset', 'price_pence' => 20000, 'cost_pence' => 10000,
            'vat_bps' => 2000, 'serialized' => true, 'is_active' => true] + $now);

        $this->actingAs($this->owner)->get('/pos/stock/add')->assertNotFound();
        config(['ra_pos_tools.stock_wizard' => true]);
        $this->actingAs($this->cashier)->get('/pos/stock/add')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/stock/add?q=case')->assertOk()->assertSee('Clear case')->assertDontSee('Sample handset');
        $this->actingAs($this->owner)->get('/pos/stock/add?product='.$case)->assertOk()->assertSee('How many?');

        $form = ['product_id' => $case, 'branch_id' => $this->branch, 'quantity' => 5, 'reason' => 'purchase', 'box_number' => 'B2'];
        $this->actingAs($this->owner)->post('/pos/stock/add/check', $form)->assertOk()->assertSee('Stock after')->assertSee('Add to stock');
        $this->assertSame(0, DB::table('ra_stocks')->count(), 'checking changes nothing');
        $this->actingAs($this->owner)->post('/pos/stock/add', $form)->assertRedirect('/pos/stock/add');
        $this->assertSame(5, (int) DB::table('ra_stocks')->where('ra_product_id', $case)->value('quantity'));

        $this->actingAs($this->owner)->post('/pos/stock/add', ['product_id' => $phone, 'branch_id' => $this->branch, 'serials' => "IMEI-1\nIMEI-2\nIMEI-2", 'reason' => 'purchase'])
            ->assertRedirect();
        $this->assertSame(2, (int) DB::table('ra_stocks')->where('ra_product_id', $phone)->value('quantity'));
        $this->assertSame(2, DB::table('ra_serial_units')->where('ra_product_id', $phone)->count());
        $this->actingAs($this->owner)->from('/pos/stock/add')->post('/pos/stock/add', ['product_id' => $phone, 'branch_id' => $this->branch, 'serials' => 'IMEI-1', 'reason' => 'purchase'])
            ->assertSessionHasErrors('serials');
    }
}
