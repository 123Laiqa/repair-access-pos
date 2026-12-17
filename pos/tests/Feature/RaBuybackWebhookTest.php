<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Platform\RaWebhooks;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

// Remaining POS changes (17 Dec): "Customer Buyback Completed" outgoing webhook for Google Sheets via Zapier or Make.
class RaBuybackWebhookTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private int $product; private int $customer; private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00:00', 'Europe/London'));
        RaWebhooks::$resolver = fn ($host) => ['93.184.216.34'];
        config(['ra_platform_tools.webhooks_enabled' => true]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Buy Phones', 'slug' => 'buy-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner@buy.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => 'IP13', 'name' => 'iPhone 13 128GB', 'price_pence' => 40000,
            'cost_pence' => 0, 'vat_bps' => 0, 'serialized' => true, 'is_active' => true] + $now);
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sam Seller', 'phone' => '07700 900123', 'email' => 'sam@example.test'] + $now);
    }

    protected function tearDown(): void
    {
        RaWebhooks::$resolver = null;
        parent::tearDown();
    }

    private function buyback(string $status = 'recorded', ?int $shop = null, ?int $branch = null, ?int $product = null, ?int $customer = null): int
    {
        return DB::table('ra_catalog_buy_intakes')->insertGetId(['ra_shop_id' => $shop ?? $this->shop, 'ra_branch_id' => $branch ?? $this->branch,
            'product_id' => $product ?? $this->product, 'customer_id' => $customer ?? $this->customer, 'created_by' => $this->owner->id,
            'imei_serial' => '356938035643809', 'acquisition_pence' => 18000, 'payment_method' => 'bank_transfer', 'status' => $status,
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function endpoint(array $events = ['buyback.completed'], bool $details = false): int
    {
        return RaWebhooks::saveEndpoint($this->shop, ['url' => 'https://hooks.example.com/sheets', 'events' => $events, 'include_customer_details' => $details], $this->owner->id)['id'];
    }

    public function test_the_event_is_offered_and_old_buybacks_are_not_backfilled(): void
    {
        $this->assertArrayHasKey('buyback.completed', RaWebhooks::EVENTS);
        $this->buyback();
        $this->endpoint();
        $this->assertSame(0, RaWebhooks::collect(), 'Buybacks from before the endpoint existed are never sent.');
    }

    public function test_a_committed_buyback_is_sent_once_without_contact_details_or_imei(): void
    {
        $this->endpoint();
        $id = $this->buyback();
        $this->assertSame(1, RaWebhooks::collect());
        $this->assertSame(0, RaWebhooks::collect(), 'A rerun does not queue it again.');
        $row = DB::table('ra_webhook_deliveries')->first();
        $this->assertSame('buyback.completed:'.$id, $row->event_key, 'Stable event id for de-duplication downstream.');

        Http::fake(fn () => Http::response('ok', 200));
        RaWebhooks::deliverDue();
        Http::assertSent(function (HttpRequest $req) use ($id) {
            $body = json_decode($req->body(), true);
            return $body['data']['buyback']['id'] === $id && $body['data']['buyback']['paid_pence'] === 18000
                && $body['data']['buyback']['device'] === 'iPhone 13 128GB'
                && array_keys($body['data']['customer']) === ['id']
                && !str_contains($req->body(), '356938035643809') && !str_contains($req->body(), 'sam@example.test');
        });
    }

    public function test_a_held_buyback_waits_until_it_is_released(): void
    {
        $this->endpoint();
        $held = $this->buyback('pending_verification');
        $later = $this->buyback();
        $this->assertSame(1, RaWebhooks::collect(), 'The committed one goes now; the held one is not sent.');
        $this->assertFalse(DB::table('ra_webhook_deliveries')->where('event_key', 'buyback.completed:'.$held)->exists());

        DB::table('ra_catalog_buy_intakes')->where('id', $held)->update(['status' => 'recorded', 'updated_at' => now()]);
        $this->assertSame(1, RaWebhooks::collect(), 'Released: sent now, and the later one is not sent twice.');
        $this->assertSame(1, DB::table('ra_webhook_deliveries')->where('event_key', 'buyback.completed:'.$later)->count());
        $this->assertSame(0, RaWebhooks::collect());
    }

    public function test_a_hold_older_than_two_weeks_no_longer_blocks_the_cursor(): void
    {
        $this->endpoint();
        $held = $this->buyback('pending_verification');
        RaWebhooks::collect();
        $this->travel(15)->days();
        $next = $this->buyback();
        $this->assertSame(1, RaWebhooks::collect());
        $this->assertSame($next, (int) DB::table('ra_webhook_cursors')->where('ra_shop_id', $this->shop)->where('source', 'buybacks')->value('last_id'));
        $this->assertFalse(DB::table('ra_webhook_deliveries')->where('event_key', 'buyback.completed:'.$held)->exists());
    }

    public function test_endpoints_that_did_not_choose_the_event_and_other_shops_get_nothing(): void
    {
        $this->endpoint(['sale.completed']);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other-buy', 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        $ob = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $other, 'name' => 'Other St', 'is_active' => 1] + $now);
        RaWebhooks::saveEndpoint($other, ['url' => 'https://hooks.example.com/other', 'events' => ['buyback.completed']], null);
        $this->buyback();
        $this->assertSame(0, RaWebhooks::collect());
    }

    public function test_samples_for_zapier_use_the_same_shape(): void
    {
        $this->buyback();
        $samples = RaWebhooks::samples($this->shop, 'buyback.completed', false);
        $this->assertCount(1, $samples);
        $this->assertSame(['id'], array_keys($samples[0]['data']['customer']));
        $this->assertArrayNotHasKey('imei', $samples[0]['data']['buyback']);
    }
}
