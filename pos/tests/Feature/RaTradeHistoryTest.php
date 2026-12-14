<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Staging brief 14 Dec: full trade order history on both sides, and trade repair tracking seen the same by the
 * retailer and its inviting provider. Two synthetic retailer/provider pairs. Tracking never charges, invoices or moves stock.
 */
class RaTradeHistoryTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{trader: RaShop, traderOwner: User, shop: RaShop, buyer: User}> */
    protected array $pairs = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trade_invites.enabled' => true, 'ra_trade_invites.buying' => true]);
        foreach ([1, 2] as $n) {
            $trader = $this->makeShop("Sample Trader {$n}", 'trade');
            $shop = $this->makeShop("Sample Retailer {$n}", 'retail');
            DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $trader->id, 'ra_shop_id' => $shop->id, 'pos_enabled' => true, 'offer_parts' => true, 'created_at' => now(), 'updated_at' => now()]);
            $this->pairs[$n] = ['trader' => $trader, 'traderOwner' => $this->user('owner', $trader->id), 'shop' => $shop, 'buyer' => $this->user('owner', $shop->id)];
        }
    }

    protected function makeShop(string $name, string $mode): RaShop
    {
        return RaShop::create(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => Str::slug($name).'@example.test', 'status' => 'approved', 'business_mode' => $mode]);
    }

    protected function user(string $role, int $shop): User
    {
        return User::create(['name' => ucfirst($role).' '.$shop, 'email' => $role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    /** Synthetic orders for one pair, one per day going back from 1 Dec 2026, cycling through the statuses. */
    protected function seedOrders(int $pair, int $count): void
    {
        $p = $this->pairs[$pair];
        $statuses = ['requested', 'accepted', 'rejected', 'cancelled'];
        for ($i = 0; $i < $count; $i++) {
            $at = now()->setDate(2026, 12, 1)->setTime(10, 0)->subDays($i);
            $status = $statuses[$i % 4];
            $id = DB::table('ra_trade_orders')->insertGetId(['trader_shop_id' => $p['trader']->id, 'buyer_shop_id' => $p['shop']->id, 'placed_by' => $p['buyer']->id,
                'request_key' => Str::random(30), 'status' => $status, 'lines_count' => 1, 'total_pence' => 1000 + $i, 'buyer_note' => "Pair {$pair} note {$i}",
                'trader_note' => in_array($status, ['accepted', 'rejected'], true) ? "Reply {$i}" : null,
                'decided_at' => in_array($status, ['accepted', 'rejected'], true) ? $at->copy()->addHour() : null,
                'cancelled_at' => $status === 'cancelled' ? $at->copy()->addHours(2) : null, 'created_at' => $at, 'updated_at' => $at]);
            DB::table('ra_trade_order_lines')->insert(['trade_order_id' => $id, 'ra_product_id' => 1, 'line' => 'part', 'sku' => "P{$pair}-{$i}", 'name' => "Pair {$pair} part {$i}",
                'quantity' => 1, 'unit_price_pence' => 1000 + $i, 'line_total_pence' => 1000 + $i, 'created_at' => $at, 'updated_at' => $at]);
        }
    }

    public function test_full_history_is_paginated_searchable_and_filtered_on_both_sides(): void
    {
        $this->seedOrders(1, 60);
        $this->seedOrders(2, 5);
        $p = $this->pairs[1];
        $first = (int) DB::table('ra_trade_orders')->where('buyer_shop_id', $p['shop']->id)->min('id');   // newest date
        $oldest = (int) DB::table('ra_trade_orders')->where('buyer_shop_id', $p['shop']->id)->max('id');  // 60 days back

        // more than 50: nothing is capped, the oldest order is on page 3 of 25
        $this->actingAs($p['buyer'])->get('/pos/trade-buying/orders')->assertOk()->assertSee('60 orders')->assertDontSee('Pair 1 part 59');
        $this->actingAs($p['buyer'])->get('/pos/trade-buying/orders?page=3')->assertOk()->assertSee('Pair 1 part 59')->assertSee('#'.$oldest);
        $this->actingAs($p['traderOwner'])->get('/pos/invited-shops/orders')->assertOk()->assertSee('60 orders');
        $this->actingAs($p['traderOwner'])->get('/pos/invited-shops/orders?page=3')->assertOk()->assertSee('Pair 1 part 59');

        // search by reference, with or without #, on both sides; another pair's reference finds nothing
        $other = (int) DB::table('ra_trade_orders')->where('buyer_shop_id', $this->pairs[2]['shop']->id)->value('id');
        foreach (['#'.$oldest, (string) $oldest] as $ref) {
            $this->actingAs($p['buyer'])->get('/pos/trade-buying/orders?ref='.urlencode($ref))->assertOk()->assertSee('1 order')->assertSee('Pair 1 part 59');
            $this->actingAs($p['traderOwner'])->get('/pos/invited-shops/orders?ref='.urlencode($ref))->assertOk()->assertSee('1 order')->assertSee('Pair 1 part 59');
        }
        $this->actingAs($p['buyer'])->get('/pos/trade-buying/orders?ref='.$other)->assertOk()->assertSee('0 orders')->assertDontSee('Pair 2');
        $this->actingAs($p['buyer'])->get('/pos/trade-buying/orders?ref=abc')->assertOk()->assertSee('0 orders');

        // status, date range, and both together
        $this->actingAs($p['buyer'])->get('/pos/trade-buying/orders?status=accepted')->assertOk()->assertSee('15 orders');
        $this->actingAs($p['traderOwner'])->get('/pos/invited-shops/orders?status=cancelled')->assertOk()->assertSee('15 orders');
        $this->actingAs($p['buyer'])->get('/pos/trade-buying/orders?from=2026-11-22&to=2026-12-01')->assertOk()->assertSee('10 orders');
        $this->actingAs($p['traderOwner'])->get('/pos/invited-shops/orders?from=2026-11-22&to=2026-12-01&status=requested')->assertOk()->assertSee('3 orders');
        $this->actingAs($p['buyer'])->get('/pos/trade-buying/orders?from=2027-01-01')->assertOk()->assertSee('0 orders')->assertSee('No orders match');
        $this->actingAs($p['buyer'])->get('/pos/trade-buying/orders?status=bogus&from=not-a-date')->assertOk()->assertSee('60 orders'); // ignored, not an error
        // filters survive paging
        $this->actingAs($p['buyer'])->get('/pos/trade-buying/orders?status=accepted')->assertOk()->assertDontSee('page=2', false);
        $this->actingAs($p['buyer'])->get('/pos/trade-buying/orders?from=2026-10-01')->assertOk()->assertSee('from=2026-10-01&amp;page=2', false);

        // the other pair sees only its own 5
        $q = $this->pairs[2];
        $this->actingAs($q['buyer'])->get('/pos/trade-buying/orders')->assertOk()->assertSee('5 orders')->assertDontSee('Pair 1 part');
        $this->actingAs($q['traderOwner'])->get('/pos/invited-shops/orders')->assertOk()->assertSee('5 orders')->assertDontSee('Pair 1 part');
    }

    public function test_both_sides_see_the_same_order_and_dated_timeline_without_side_effects(): void
    {
        $p = $this->pairs[1];
        $pid = DB::table('ra_products')->insertGetId(['ra_shop_id' => $p['trader']->id, 'sku' => 'SCR-1', 'name' => 'Sample Screen', 'category' => 'Parts', 'price_pence' => 5000,
            'trade_price_pence' => 3000, 'cost_pence' => 0, 'vat_bps' => 2000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(9, 15));
        $this->actingAs($p['buyer'])->post('/pos/trade-buying/orders', ['qty' => [$pid => 2], 'request_key' => Str::random(30), 'buyer_note' => 'Need by Friday'])->assertSessionHasNoErrors();
        $id = (int) DB::table('ra_trade_orders')->value('id');
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(11, 40));
        $this->actingAs($p['traderOwner'])->post("/pos/invited-shops/orders/{$id}/decision", ['decision' => 'accepted', 'trader_note' => 'Packed today'])->assertSessionHasNoErrors();
        DB::table('ra_products')->where('id', $pid)->update(['trade_price_pence' => 9999]);   // later price change

        foreach ([[$p['buyer'], '/pos/trade-buying/orders'], [$p['traderOwner'], '/pos/invited-shops/orders']] as [$who, $url]) {
            $this->actingAs($who)->get($url)->assertOk()
                ->assertSee('#'.$id)->assertSee('Sample Screen')->assertSee('£30.00')->assertSee('£60.00')->assertSee('Accepted')
                ->assertSeeInOrder(['10 Dec 2026 09:15', 'Sent to Sample Trader 1', 'Need by Friday', '10 Dec 2026 11:40', 'Accepted by Sample Trader 1', 'Packed today'])
                ->assertDontSee('£99.99');
        }
        // unrelated pair: no access to the order or its answer
        $q = $this->pairs[2];
        $this->actingAs($q['buyer'])->get('/pos/trade-buying/orders?ref='.$id)->assertOk()->assertSee('0 orders');
        $this->actingAs($q['traderOwner'])->get('/pos/invited-shops/orders?ref='.$id)->assertOk()->assertSee('0 orders');
        $this->actingAs($q['traderOwner'])->post("/pos/invited-shops/orders/{$id}/decision", ['decision' => 'rejected'])->assertNotFound();
        $this->actingAs($q['buyer'])->post("/pos/trade-buying/orders/{$id}/cancel")->assertNotFound();
        // tracking alone: no sale, stock movement or customer record
        $this->assertSame(0, DB::table('ra_sales')->count());
        $this->assertSame(0, DB::table('ra_stocks')->count());
        $this->assertSame(0, DB::table('ra_customers')->count());
    }

    public function test_repair_job_reference_and_history_match_for_the_retailer_and_its_provider(): void
    {
        $jobs = [];
        foreach ($this->pairs as $n => $p) {
            $app = DB::table('ra_trade_provider_applications')->insertGetId(['ra_shop_id' => $p['trader']->id, 'application_type' => 'existing_shop', 'business_name' => "Workshop {$n}",
                'contact_name' => 'Sample', 'contact_email' => "workshop{$n}@example.test", 'contact_phone' => '0100', 'workshop_address' => '1 Sample St', 'city' => 'Sampleton',
                'postcode' => 'ZZ1 1ZZ', 'specialisms' => 'Screens', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_trade_provider_profiles')->insert(['application_id' => $app, 'ra_shop_id' => $p['trader']->id, 'is_listed' => true, 'created_at' => now(), 'updated_at' => now()]);
            $svc = DB::table('ra_trade_provider_services')->insertGetId(['application_id' => $app, 'device_type' => 'Phone', 'repair_name' => "Screen {$n}", 'pricing_type' => 'fixed',
                'price_pence' => 4000 + $n, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_trade_provider_methods')->insert(['application_id' => $app, 'method' => 'shop_drop_off', 'enabled' => true, 'charge_pence' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->actingAs($p['buyer'])->post("/pos/trade/jobs/create/{$app}", ['service_id' => $svc, 'method' => 'shop_drop_off', 'customer_reference' => "REF-{$n}"])->assertRedirect();
            $jobs[$n] = (int) DB::table('ra_trade_jobs')->where('sender_shop_id', $p['shop']->id)->value('id');
        }
        $p = $this->pairs[1]; $job = $jobs[1];
        $this->actingAs($p['traderOwner'])->post("/pos/trade/jobs/{$job}/status", ['status' => 'accepted', 'note' => 'Booked in'])->assertRedirect();
        $this->actingAs($p['traderOwner'])->post("/pos/trade/jobs/{$job}/status", ['status' => 'in_progress', 'note' => 'Screen fitted'])->assertRedirect();

        $events = DB::table('ra_trade_job_events')->where('job_id', $job)->orderBy('id')->pluck('to_status')->all();
        $this->assertSame(['awaiting_provider', 'accepted', 'in_progress'], $events);
        foreach ([$p['buyer'], $p['traderOwner']] as $who) {
            $this->actingAs($who)->get("/pos/trade/jobs/{$job}")->assertOk()->assertSee('#'.$job)
                ->assertSeeInOrder(['Booked in', 'Screen fitted'])->assertSee('In Progress');
        }
        // the lists: outgoing for the retailer, incoming for the provider, with the status filter
        $this->actingAs($p['buyer'])->get('/pos/trade/jobs?status=in_progress')->assertOk()->assertSee('Screen 1');
        $this->actingAs($p['traderOwner'])->get('/pos/trade/jobs?direction=incoming&status=in_progress')->assertOk()->assertSee('Screen 1')->assertDontSee('Screen 2');
        $this->actingAs($p['buyer'])->get('/pos/trade/jobs?status=completed')->assertOk()->assertDontSee('Screen 1');

        // unrelated pair: no access either way
        $q = $this->pairs[2];
        $this->actingAs($q['buyer'])->get("/pos/trade/jobs/{$job}")->assertForbidden();
        $this->actingAs($q['traderOwner'])->get("/pos/trade/jobs/{$job}")->assertForbidden();
        $this->actingAs($q['traderOwner'])->post("/pos/trade/jobs/{$job}/status", ['status' => 'ready_to_return'])->assertForbidden();
        $this->actingAs($p['traderOwner'])->get("/pos/trade/jobs/{$jobs[2]}")->assertForbidden();
        // tracking alone: no sale, invoice draft or stock
        $this->assertSame(0, DB::table('ra_sales')->count());
        $this->assertSame(0, DB::table('ra_stocks')->count());
    }
}
