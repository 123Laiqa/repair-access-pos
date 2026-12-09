<?php

namespace Tests\Feature;

use App\Models\User;
use App\Http\Controllers\RaLookupController;
use App\Services\RaTodayActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** POS-05 IMEI lookup + Box/Row, POS-06/07 today's sales and bookings, POS-08 Overview first screen. Two synthetic shops. */
class RaPosOverviewLookupTest extends TestCase
{
    use RefreshDatabase;

    private int $shopA; private int $shopB; private int $a1; private int $a2; private int $b1; private int $phone; private int $case;
    private User $owner; private User $cashier; private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'Europe/London'));
        $shop = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "syn-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $branch = fn ($s, $n) => DB::table('ra_branches')->insertGetId(['ra_shop_id' => $s, 'name' => $n, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->shopA = $shop('a'); $this->shopB = $shop('b');
        $this->a1 = $branch($this->shopA, 'Alpha One'); $this->a2 = $branch($this->shopA, 'Alpha Two'); $this->b1 = $branch($this->shopB, 'Beta One');
        DB::table('ra_shops')->where('id', $this->shopA)->update(['main_branch_id' => $this->a1]);
        $u = fn ($s, $role, $e) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $e, 'password' => bcrypt('synthetic-' . $e), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $s]);
        $this->owner = $u($this->shopA, 'owner', 'oa@example.test');
        $this->cashier = $u($this->shopA, 'cashier', 'ca@example.test');
        $this->ownerB = $u($this->shopB, 'owner', 'ob@example.test');
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $this->a2, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $p = fn ($s, $name, $sku, $ser, $price) => DB::table('ra_products')->insertGetId(['ra_shop_id' => $s, 'sku' => $sku, 'name' => $name, 'barcode' => $sku === 'CASE-001' ? '0012345678905' : null,
            'price_pence' => $price, 'cost_pence' => 0, 'vat_bps' => 2000, 'serialized' => $ser, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->phone = $p($this->shopA, 'iPhone 14 Pro Max 128GB', 'IP14PM-128', 1, 65000);
        $this->case = $p($this->shopA, 'Clear case iPhone 14', 'CASE-001', 0, 1299);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function unit(int $shop, int $branch, int $product, string $serial, string $status = 'in_stock', ?int $sale = null): int
    {
        return DB::table('ra_serial_units')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'serial' => $serial, 'status' => $status, 'ra_sale_id' => $sale, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function look(User $u, string $q)
    {
        return $this->actingAs($u)->getJson('/pos/lookup?q=' . urlencode($q))->assertOk();
    }

    public function test_imei_lookup_exact_text_masked_scoped_and_linked(): void
    {
        $this->unit($this->shopA, $this->a1, $this->phone, '012345678901234');            // in stock, leading zero
        $sale = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $this->a1, 'user_id' => $this->owner->id, 'subtotal_pence' => 65000, 'vat_pence' => 0,
            'total_pence' => 65000, 'paid_pence' => 65000, 'change_pence' => 0, 'payment_method' => 'card', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
        $this->unit($this->shopA, $this->a1, $this->phone, '356789012345678', 'sold', $sale);   // sold
        $cust = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shopA, 'name' => 'Test Customer', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_repairs')->insert(['ra_customer_id' => $cust, 'ra_shop_id' => $this->shopA, 'ra_branch_id' => $this->a2, 'device_brand' => 'Samsung', 'device_model' => 'Galaxy S23', 'imei_serial' => '35 111122 223333 4',
            'fault' => 'Screen', 'status' => 'in_repair', 'quote_pence' => 9900, 'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]); // older record with spaces
        $this->unit($this->shopB, $this->b1, $this->phone, '490154203237518');               // another shop

        $r = $this->look($this->owner, '012345678901234')->json();
        $this->assertCount(1, $r['results']);
        $this->assertSame('In stock', $r['results'][0]['status']);
        $this->assertSame('Alpha One', $r['results'][0]['branch']);
        $this->assertSame('•••••••••••1234', $r['results'][0]['identifier']); // masked, last four only
        $this->assertStringNotContainsString('012345678901234', json_encode($r));
        // Scanner / pasted input with separators finds the same unit; dropping the leading zero does not.
        $this->assertCount(1, $this->look($this->owner, '01234 567890-1234')->json('results'));
        $this->assertSame([], array_filter($this->look($this->owner, '12345678901234')->json('results'), fn ($x) => $x['type'] !== 'product'));
        $sold = $this->look($this->owner, '356789012345678')->json('results.0');
        $this->assertSame('Sold', $sold['status']);
        $this->assertSame(route('ra.sales.show', $sale), $sold['url']);
        $rep = $this->look($this->owner, '351111222233334')->json('results.0');
        $this->assertSame('repair', $rep['type']);
        $this->assertSame('Alpha Two', $rep['branch']);
        // Another shop's IMEI: no match.
        $none = $this->look($this->owner, '490154203237518')->json();
        $this->assertSame([], $none['results']);
        $this->assertStringContainsString('No match', $none['summary']);
        // Branch scope: the cashier only works at Alpha Two, so the Alpha One unit is invisible to them.
        $this->assertSame([], $this->look($this->cashier, '012345678901234')->json('results'));
        $this->assertCount(1, $this->look($this->cashier, '351111222233334')->json('results'));
        // Guests cannot search.
        auth()->logout();
        $this->getJson('/pos/lookup?q=012345678901234')->assertUnauthorized();
    }

    public function test_product_search_sku_barcode_and_box_row_per_branch(): void
    {
        $s1 = DB::table('ra_stocks')->insertGetId(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $this->a1, 'ra_product_id' => $this->case, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $s2 = DB::table('ra_stocks')->insertGetId(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $this->a2, 'ra_product_id' => $this->case, 'quantity' => 2, 'created_at' => now(), 'updated_at' => now()]);
        // Same SKU in two branches kept in different boxes; leading zeros kept; blanks independent.
        $this->actingAs($this->owner)->post('/pos/stock-location', ['kind' => 'stock', 'id' => $s1, 'box_number' => '007', 'row_number' => ''])->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/stock-location', ['kind' => 'stock', 'id' => $s2, 'box_number' => '12', 'row_number' => '03'])->assertRedirect();
        $this->assertSame('007', DB::table('ra_stocks')->where('id', $s1)->value('box_number'));
        $this->assertNull(DB::table('ra_stocks')->where('id', $s1)->value('row_number'));
        $r = $this->look($this->owner, 'CASE-001')->json('results.0');
        $this->assertSame('In stock (7)', $r['status']);
        $this->assertStringContainsString('Alpha One: Box 007', $r['location']);
        $this->assertStringContainsString('Alpha Two: Box 12 · Row 03', $r['location']);
        $this->assertSame('Clear case iPhone 14', $this->look($this->owner, '0012345678905')->json('results.0.title')); // barcode
        $this->assertSame('Clear case iPhone 14', $this->look($this->owner, 'clear case')->json('results.0.title'));   // name
        // Cashier: cannot edit locations; owner of another shop cannot touch this stock.
        $this->actingAs($this->cashier)->post('/pos/stock-location', ['kind' => 'stock', 'id' => $s2, 'box_number' => '99'])->assertForbidden();
        $this->actingAs($this->ownerB)->post('/pos/stock-location', ['kind' => 'stock', 'id' => $s1, 'box_number' => '99'])->assertNotFound();
        // Stock entry form accepts Box/Row.
        $this->actingAs($this->owner)->post('/pos/inventory/adjust', ['branch_id' => $this->a1, 'product_id' => $this->phone, 'change' => 1, 'serial' => '000111222333444',
            'reason' => 'purchase', 'box_number' => '01', 'row_number' => 'A'])->assertSessionHasNoErrors();
        $this->assertSame('01', DB::table('ra_serial_units')->where('serial', '000111222333444')->value('box_number'));
        $this->assertSame('Box 01 · Row A', $this->look($this->owner, '000111222333444')->json('results.0.location'));
    }

    public function test_overview_first_screen_cards_pass_active_branch(): void
    {
        $html = $this->actingAs($this->owner)->get('/pos')->assertOk()->getContent();
        foreach (['Stock In', 'Stock Out', 'Book Repair', 'Search IMEI, SKU or product'] as $t) $this->assertStringContainsString($t, $html);
        $this->assertStringContainsString(route('ra.fast_repair', ['branch' => $this->a1]), html_entity_decode($html)); // main branch by default
        // Switching the working branch changes what the cards pass on.
        $this->actingAs($this->owner)->post('/pos/active-branch', ['branch_id' => $this->a2])->assertRedirect();
        $html = html_entity_decode($this->actingAs($this->owner)->get('/pos')->getContent());
        $this->assertStringContainsString(route('ra.checkout', ['branch' => $this->a2]), $html);
        $this->assertStringContainsString(route('ra.catalog.index', ['tab' => 'intakes', 'branch' => $this->a2]), $html);
        // A branch the user cannot work at is refused.
        $this->actingAs($this->owner)->post('/pos/active-branch', ['branch_id' => $this->b1])->assertForbidden();
        $this->actingAs($this->cashier)->post('/pos/active-branch', ['branch_id' => $this->a1])->assertForbidden();
        // The repair form preselects the passed branch.
        $this->actingAs($this->owner)->get(route('ra.fast_repair', ['branch' => $this->a2]))->assertOk()->assertSee('value="' . $this->a2 . '" selected', false);
        // Cashier: Stock In is shown but unavailable, with the reason.
        $this->actingAs($this->cashier)->get('/pos')->assertOk()->assertSee('Owner or manager access needed');
    }

    public function test_today_sales_sources_bookings_and_local_day(): void
    {
        $sale = fn ($branch, $total, $at, $status = 'completed') => DB::table('ra_sales')->insertGetId(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $branch, 'user_id' => $this->owner->id,
            'subtotal_pence' => $total, 'vat_pence' => 0, 'total_pence' => $total, 'paid_pence' => $total, 'change_pence' => 0, 'payment_method' => 'cash', 'status' => $status,
            'created_at' => Carbon::parse($at, 'Europe/London')->utc(), 'updated_at' => now()]);
        $sale($this->a1, 2900, '2026-12-07 09:15');
        $web = $sale($this->a1, 28900, '2026-12-07 11:00');
        $sale($this->a1, 9999, '2026-12-06 23:30');   // yesterday (UK)
        $sale($this->a2, 1500, '2026-12-07 00:10');   // just after midnight UK = still today
        $sale($this->a1, 5000, '2026-12-07 10:00', 'refunded');
        $req = DB::table('ra_storefront_requests')->insertGetId(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $this->a1, 'request_key' => 'k1', 'fingerprint' => 'f1', 'reference' => 'ORD-ABC123',
            'kind' => 'buy', 'status' => 'pending', 'customer_name' => 'Web Buyer', 'customer_email' => 'web@example.test', 'customer_phone' => '07700900001', 'total_pence' => 28900, 'details' => '{}', 'email_state' => 'sent', 'created_at' => now()->subHours(3), 'updated_at' => now()]);
        DB::table('ra_storefront_invoice_notices')->insert(['ra_shop_id' => $this->shopA, 'request_id' => $req, 'sale_id' => $web, 'document_sha256' => str_repeat('a', 64), 'recipient' => 'x@example.test',
            'subject' => 's', 'body' => 'b', 'status' => 'sent', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([1, 2] as $i) DB::table('ra_marketplace_orders')->insertOrIgnore(['ra_shop_id' => $this->shopA, 'platform' => 'backmarket', 'external_order_id' => 'BM-9', 'remote_state' => 'paid',
            'status' => 'new', 'total_pence' => 19900, 'currency' => 'GBP', 'payload' => '{}', 'stock_deducted' => 0, 'ordered_at' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_public_repair_requests')->insert(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $this->a1, 'reference' => 'WEB-1', 'customer_name' => 'Booker', 'customer_phone' => '07700900000',
            'device_brand' => 'Apple', 'device_model' => 'iPhone 12', 'issue' => 'Battery replacement', 'status' => 'pending', 'appointment_at' => Carbon::parse('2026-12-07 16:00', 'Europe/London')->utc(), 'created_at' => now()->subDay(), 'updated_at' => now()]);

        $t = app(RaTodayActivity::class)->build($this->shopA, [$this->a1, $this->a2]);
        $this->assertSame(2900 + 28900 + 1500 + 19900, $t['total_pence']); // refunded and yesterday excluded; BM once
        $this->assertSame(1, $t['counts']['website']);   // web order paid at the till shows once, as Website
        $this->assertSame(2, $t['counts']['in_store'] - 1); // 3 in-store rows incl. the refunded one
        $this->assertSame(1, $t['counts']['backmarket']);
        $this->assertSame(0, $t['counts']['app']);
        $this->assertSame('not connected', $t['status']['app']);
        $this->assertCount(1, $t['bookings']);
        $this->assertSame('16:00', $t['bookings'][0]['time']);
        $webRow = collect($t['rows'])->firstWhere('source', 'website');
        $this->assertStringContainsString('ORD-ABC123', $webRow['reference']);
        // Branch permissions: the cashier's view excludes Alpha One.
        $c = app(RaTodayActivity::class)->build($this->shopA, [$this->a2]);
        $this->assertSame(1500 + 19900, $c['total_pence']);
        // Filter and page render.
        $this->actingAs($this->owner)->get('/pos?source=website')->assertOk()->assertSee('ORD-ABC123')->assertSee('Today’s appointments and bookings', false);
        $this->actingAs($this->owner)->get('/pos?source=ebay')->assertOk()->assertSee('eBay is not connected');
    }

    // POS-07: refunds completed today show once, under the original sale's source, and totals are net.
    public function test_today_refunds_are_net_and_follow_the_original_source(): void
    {
        $sale = fn ($branch, $total) => DB::table('ra_sales')->insertGetId(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $branch, 'user_id' => $this->owner->id,
            'subtotal_pence' => $total, 'vat_pence' => 0, 'total_pence' => $total, 'paid_pence' => $total, 'change_pence' => 0, 'payment_method' => 'cash', 'status' => 'completed',
            'created_at' => now()->subHours(2), 'updated_at' => now()]);
        $s1 = $sale($this->a1, 10000); $s2 = $sale($this->a2, 4000);
        $refund = fn ($saleId, $branch, $amount, $status, $at) => DB::table('ra_sale_refunds')->insert(['ra_shop_id' => $this->shopA, 'ra_branch_id' => $branch, 'ra_sale_id' => $saleId,
            'created_by' => $this->owner->id, 'amount_pence' => $amount, 'method' => 'cash', 'status' => $status, 'reference' => 'RF-'.$saleId.$status, 'reason' => 'test',
            'idempotency_key' => uniqid('', true), 'completed_at' => $at, 'created_at' => now(), 'updated_at' => now()]);
        $refund($s1, $this->a1, 2500, 'completed', now()->subHour());
        $refund($s1, $this->a1, 1000, 'pending', null);                                   // not completed: ignored
        $refund($s2, $this->a2, 4000, 'completed', Carbon::parse('2026-12-06 22:00', 'Europe/London')->utc()); // yesterday
        $t = app(RaTodayActivity::class)->build($this->shopA, [$this->a1, $this->a2]);
        $this->assertSame(10000 + 4000 - 2500, $t['total_pence']);
        $this->assertSame(2500, $t['refunds_pence']);
        $this->assertSame(2, $t['sales_count']);
        $row = collect($t['rows'])->firstWhere('status', 'Refund');
        $this->assertSame(['in_store', -2500], [$row['source'], $row['amount_pence']]);
        $this->assertSame(0, app(RaTodayActivity::class)->build($this->shopA, [$this->a2])['refunds_pence']);
    }

    public function test_mask_and_normalise(): void
    {
        $this->assertSame('35111122223333 4' === '' ? '' : '351111222233334', RaLookupController::normalise('35-111122 2233334'));
        $this->assertSame('•••5678', RaLookupController::mask('1235678'));
    }
}
