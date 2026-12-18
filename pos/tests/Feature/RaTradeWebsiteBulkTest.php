<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use Illuminate\Support\Facades\DB;

/**
 * Trade website 18 Dec: quick order data (SKU), order history with invoices, bulk repair booking and repair statuses.
 * Reuses the batch 2 fixtures; synthetic shops only. Runs the parent's tests too, with the bulk switch on.
 */
class RaTradeWebsiteBulkTest extends RaTradeWebsiteAccountsTest
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trade_website.bulk_enabled' => true]);
    }

    private function devices(int $n): array
    {
        return array_map(fn ($i) => ['brand' => 'Sample', 'model' => 'Phone '.$i, 'identifier' => '35000000000000'.$i, 'fault' => 'Cracked screen'], range(1, $n));
    }

    public function test_bulk_switch_off_hides_the_new_routes_only(): void
    {
        $this->applyAndApprove();
        config(['ra_trade_website.bulk_enabled' => false]);
        $this->as()->getJson($this->host.'/storefront/account/trade/orders')->assertNotFound();
        $this->as()->getJson($this->host.'/storefront/account/trade/repairs')->assertNotFound();
        $this->as()->postJson($this->host.'/storefront/account/trade/repairs', ['devices' => $this->devices(1)])->assertNotFound();
        $this->as()->getJson($this->host.'/storefront/account/trade/prices')->assertOk();
    }

    public function test_unapproved_or_signed_out_accounts_get_nothing(): void
    {
        $this->getJson($this->host.'/storefront/account/trade/orders')->assertUnauthorized();
        $this->as()->getJson($this->host.'/storefront/account/trade/orders')->assertForbidden();
        $this->as()->postJson($this->host.'/storefront/account/trade/repairs', ['devices' => $this->devices(1)])->assertForbidden();
        $this->assertSame(0, DB::table('ra_public_repair_requests')->count());
    }

    public function test_prices_carry_sku_for_quick_order(): void
    {
        $this->applyAndApprove();
        $items = collect($this->as()->getJson($this->host.'/storefront/account/trade/prices')->assertOk()->json('items'));
        $this->assertSame('SCR-1', $items->firstWhere('name', 'Sample Screen')['sku']);
    }

    public function test_orders_list_and_invoice_only_after_acceptance(): void
    {
        $this->applyAndApprove();
        $ref = $this->as()->postJson($this->host.'/storefront/account/trade/order', ['items' => [['id' => 'stock-'.$this->screen, 'quantity' => 2]], 'po_reference' => 'PO-9'])
            ->assertCreated()->json('order.reference');
        $orders = $this->as()->getJson($this->host.'/storefront/account/trade/orders')->assertOk()->json('orders');
        $this->assertSame($ref, $orders[0]['reference']);
        $this->assertFalse($orders[0]['invoice']);
        $this->assertSame('Sample Screen', $orders[0]['lines'][0]['name']);
        $this->as()->get($this->host."/storefront/account/trade/orders/$ref/invoice")->assertNotFound();

        $id = (int) DB::table('ra_trade_web_orders')->where('reference', $ref)->value('id');
        $this->actingAs($this->manager)->post("/pos/trade-website/orders/$id", ['decision' => 'accept'])->assertRedirect();
        auth()->logout();
        $this->assertTrue($this->as()->getJson($this->host.'/storefront/account/trade/orders')->json('orders.0.invoice'));
        $this->as()->get($this->host."/storefront/account/trade/orders/$ref/invoice")->assertOk()
            ->assertSee('INV-'.$ref)->assertSee('Sample Screen')->assertSee('PO-9')->assertSee('Sample Fixers Ltd')->assertHeader('X-Robots-Tag', 'noindex');

        // Another account at the same shop cannot see this order or its invoice.
        $other = DB::table('ra_storefront_accounts')->insertGetId(['ra_shop_id' => $this->shop->id, 'email' => 'other@example.test', 'verified_at' => now()]);
        $this->as($other)->get($this->host."/storefront/account/trade/orders/$ref/invoice")->assertForbidden();
    }

    public function test_bulk_repairs_land_in_the_shop_inbox_with_statuses(): void
    {
        $buyer = $this->applyAndApprove();
        $reply = $this->as()->postJson($this->host.'/storefront/account/trade/repairs', ['devices' => $this->devices(3), 'note' => 'Collect Friday'])->assertCreated()->json();
        $this->assertMatchesRegularExpression('/^TR-[A-Z0-9]{8}$/', $reply['batch']);
        $this->assertCount(3, $reply['references']);
        $rows = DB::table('ra_public_repair_requests')->where('batch_reference', $reply['batch'])->get();
        $this->assertCount(3, $rows);
        $row = $rows->first();
        $this->assertSame($this->shop->id, (int) $row->ra_shop_id);
        $this->assertSame($this->branch->id, (int) $row->ra_branch_id);
        $this->assertSame($buyer, (int) $row->trade_buyer_id);
        $this->assertSame('pending', $row->status);
        $this->assertSame('buyer@example.test', $row->customer_email);
        $this->assertStringContainsString('Collect Friday', $row->issue);

        $this->actingAs($this->owner)->post('/pos/online-repair-requests/'.$row->id.'/review', ['decision' => 'accepted', 'staff_notes' => 'Booked in'])->assertRedirect();
        auth()->logout();
        $list = collect($this->as()->getJson($this->host.'/storefront/account/trade/repairs')->assertOk()->json('repairs'));
        $this->assertCount(3, $list);
        $this->assertSame('Booking confirmed', $list->firstWhere('reference', $row->reference)['statusLabel']);
        $this->assertSame(2, $list->where('statusLabel', 'Booking received')->count());
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'trade_website.bulk_repairs')->count());
    }

    public function test_bulk_repairs_validate_and_cap(): void
    {
        $this->applyAndApprove();
        $this->as()->postJson($this->host.'/storefront/account/trade/repairs', ['devices' => [['brand' => 'Sample', 'model' => '', 'fault' => 'x']]])->assertStatus(422);
        $this->as()->postJson($this->host.'/storefront/account/trade/repairs', ['devices' => $this->devices(51)])->assertStatus(422);
        $this->assertSame(0, DB::table('ra_public_repair_requests')->count());
    }

    public function test_other_shops_cannot_see_bookings(): void
    {
        $this->applyAndApprove();
        $this->as()->postJson($this->host.'/storefront/account/trade/repairs', ['devices' => $this->devices(1)])->assertCreated();
        $shopB = RaShop::create(['name' => 'Other Shop', 'slug' => 'other-shop', 'contact_email' => 'b@example.test', 'status' => 'approved']);
        $branchB = RaBranch::create(['ra_shop_id' => $shopB->id, 'name' => 'B', 'is_active' => true]);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $shopB->id, 'domain' => 'trade-b.example.test', 'default_branch_id' => $branchB->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->as()->getJson('http://trade-b.example.test/storefront/account/trade/repairs')->assertStatus(401);
        $this->assertSame(0, DB::table('ra_public_repair_requests')->where('ra_shop_id', $shopB->id)->count());
    }
}
