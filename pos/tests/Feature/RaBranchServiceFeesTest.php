<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPaymentMethods;
use App\Services\RaServiceQuote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Q19: flat fees by shop or branch, itemised postal return (customer pays by default). Synthetic data only. */
class RaBranchServiceFeesTest extends TestCase
{
    use RefreshDatabase;

    private int $shopA; private int $shopB; private int $a1; private int $a2; private int $b1;
    private User $ownerA; private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $shop = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "synthetic-fee-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $branch = fn ($shop, $n) => DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => $n, 'city' => 'Testtown', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->shopA = $shop('a'); $this->shopB = $shop('b');
        $this->a1 = $branch($this->shopA, 'High Street'); $this->a2 = $branch($this->shopA, 'Market Hall'); $this->b1 = $branch($this->shopB, 'Other shop branch');
        $u = fn ($s, $e) => User::query()->forceCreate(['name' => 'Owner', 'email' => $e, 'password' => bcrypt('synthetic-pass-'.$e), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $s]);
        $this->ownerA = $u($this->shopA, 'fee-owner-a@example.test'); $this->ownerB = $u($this->shopB, 'fee-owner-b@example.test');
        $this->base = [
            'methods' => ['repair' => ['postal' => ['enabled' => 1, 'charge_enabled' => 1], 'collection' => ['enabled' => 1, 'charge_enabled' => 1], 'on_site' => ['enabled' => 1, 'charge_enabled' => 1], 'in_store' => ['enabled' => 1, 'charge_enabled' => 1]]],
            'charges' => [
                'postal_repair' => ['price' => '5.00', 'active' => 1], 'collection_repair' => ['price' => '15.00', 'active' => 1],
                'on_site_repair' => ['price' => '30.00', 'active' => 1], 'postal_return' => ['label' => 'Return postage', 'price' => '4.50', 'active' => 1],
            ],
        ];
        $this->save([])->assertSessionHasNoErrors();
    }

    private array $base = [];

    /** The services form is always submitted whole; merge the change into the full form. */
    private function save(array $extra, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->ownerA)->post('/pos/website/settings/services', array_replace_recursive($this->base, $extra));
    }

    private function q(): RaServiceQuote { return app(RaServiceQuote::class); }

    public function test_postal_return_is_its_own_line_and_customer_pays_by_default(): void
    {
        $this->assertSame('customer', DB::table('ra_shops')->where('id', $this->shopA)->value('postal_return_payer'));
        $q = $this->q()->quote($this->shopA, 'repair', 'postal');
        $this->assertSame(950, $q['fee_pence']);
        $this->assertSame(['named_charge', 'postal_return'], array_column($q['snapshot']['parts'], 'type'));
        $this->assertSame('Return postage', $q['snapshot']['parts'][1]['label']);
        $this->assertSame('customer', $q['snapshot']['postal_return_payer']);
        // return postage only applies to postal repairs
        $this->assertSame(1500, $this->q()->quote($this->shopA, 'repair', 'collection')['fee_pence']);
        $this->assertNotContains('postal_return', array_column($this->q()->quote($this->shopA, 'repair', 'collection')['snapshot']['parts'], 'type'));
    }

    public function test_shop_can_pay_return_postage_which_shows_as_included(): void
    {
        $this->save(['postal_return_payer' => 'shop'])->assertSessionHasNoErrors();
        $q = $this->q()->quote($this->shopA, 'repair', 'postal');
        $this->assertSame(500, $q['fee_pence']);
        $line = $q['snapshot']['parts'][1];
        $this->assertSame(['postal_return', 'shop', 0, 450], [$line['type'], $line['payer'], $line['price_pence'], $line['list_price_pence']]);
        $this->save(['postal_return_payer' => 'nobody'])->assertSessionHasErrors('postal_return_payer');
        // switching the charge off removes the line; switching charging off for the method removes it too
        $this->save(['postal_return_payer' => 'shop', 'charges' => ['postal_return' => ['active' => 0]]]);
        $this->assertSame(['named_charge'], array_column($this->q()->quote($this->shopA, 'repair', 'postal')['snapshot']['parts'], 'type'));
    }

    public function test_branch_prices_override_the_shop_price_and_blank_falls_back(): void
    {
        $this->save(['branch_charges' => [
            $this->a2 => ['collection_repair' => '20.00', 'on_site_repair' => '0', 'postal_repair' => '', 'postal_return' => '3.00'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(1500, $this->q()->quote($this->shopA, 'repair', 'collection', ['branch_id' => $this->a1])['fee_pence']);
        $c = $this->q()->quote($this->shopA, 'repair', 'collection', ['branch_id' => $this->a2]);
        $this->assertSame(2000, $c['fee_pence']);
        $this->assertSame('branch', $c['snapshot']['parts'][0]['source']);
        $this->assertSame($this->a2, $c['snapshot']['branch_id']);
        $this->assertSame(0, $this->q()->quote($this->shopA, 'repair', 'on_site', ['branch_id' => $this->a2])['fee_pence']); // free at that branch
        $p = $this->q()->quote($this->shopA, 'repair', 'postal', ['branch_id' => $this->a2]);
        $this->assertSame(800, $p['fee_pence']); // shop postal £5 + branch return £3
        $this->assertSame(['shop', 'branch'], array_column($p['snapshot']['parts'], 'source'));
        // another shop's branch id is ignored, not used
        $this->assertSame(1500, $this->q()->quote($this->shopA, 'repair', 'collection', ['branch_id' => $this->b1])['fee_pence']);
        // clearing the box returns to the shop price
        $this->save(['branch_charges' => [$this->a2 => ['collection_repair' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(1500, $this->q()->quote($this->shopA, 'repair', 'collection', ['branch_id' => $this->a2])['fee_pence']);
        // an inactive shop charge is not revived by a branch price
        $this->save(['branch_charges' => [$this->a2 => ['collection_repair' => '20.00']]]);
        $this->save(['branch_charges' => [$this->a2 => ['collection_repair' => '20.00']], 'charges' => ['collection_repair' => ['active' => 0]]]);
        $this->assertSame(0, $this->q()->quote($this->shopA, 'repair', 'collection', ['branch_id' => $this->a2])['fee_pence']);
    }

    public function test_branch_prices_are_validated_and_isolated_per_shop(): void
    {
        $this->save(['branch_charges' => [$this->a1 => ['collection_repair' => '-2']]])->assertSessionHasErrors("branch_charges.{$this->a1}.collection_repair");
        $this->save(['branch_charges' => [$this->a1 => ['in_store_repair' => '2']]])->assertSessionHasErrors('branch_charges');
        $this->save(['branch_charges' => [$this->b1 => ['collection_repair' => '1']]])->assertSessionHasErrors('branch_charges');
        $this->save(['branch_charges' => [$this->a1 => ['collection_repair' => '1']]], $this->ownerB)->assertSessionHasErrors('branch_charges');
        $this->assertSame(0, DB::table('ra_branch_service_charges')->count());
        $this->save(['branch_charges' => [$this->a1 => ['collection_repair' => '12.00']]])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'website.branch_service_charges_saved')->count());
    }

    public function test_quote_api_is_itemised_before_confirmation_and_booking_snapshots_lines(): void
    {
        $this->save(['branch_charges' => [$this->a1 => ['postal_return' => '6.00']]]);
        app(RaPaymentMethods::class)->save($this->shopA, ['methods' => ['pay_at_store' => 1], 'workflow' => ['repair' => ['pay_at_store' => 1]]]);
        $token = fn ($scope) => tap('ra122_'.substr(str_repeat(bin2hex(random_bytes(24)), 2), 0, 48), fn ($t) => DB::table('ra_api_clients')->insert(['ra_shop_id' => $this->shopA, 'name' => 'test', 'token_hash' => hash('sha256', $t), 'scope' => $scope, 'created_at' => now(), 'updated_at' => now()]));
        $read = $token('branches:read');
        $data = $this->withHeaders(['Authorization' => 'Bearer '.$read])->getJson("/api/v1/website/quote?workflow=repair&method=postal&branch_id={$this->a1}")->assertOk()->json('data');
        $this->assertSame(1100, $data['fee_pence']);
        $this->assertSame([500, 600], array_column($data['breakdown'], 'price_pence'));
        $this->assertSame('customer', $data['breakdown'][1]['payer']);
        $write = $token('bookings:write');
        $this->withHeaders(['Authorization' => 'Bearer '.$write])->postJson('/api/v1/bookings', [
            'external_booking_id' => 'fee-1', 'branch_id' => $this->a1, 'customer_name' => 'Test Customer', 'customer_phone' => '07000000000',
            'device_brand' => 'Generic', 'device_model' => 'Model 1', 'issue' => 'Screen cracked after a drop', 'service_method' => 'postal', 'payment_method' => 'pay_at_store',
        ])->assertCreated();
        $bk = DB::table('ra_public_repair_requests')->where('ra_shop_id', $this->shopA)->first();
        $this->assertSame(1100, (int) $bk->fee_pence);
        $snap = json_decode($bk->fee_snapshot, true);
        $this->assertSame(['named_charge', 'postal_return'], array_column($snap['parts'], 'type'));
        // later price changes never alter the booking
        $this->save(['branch_charges' => [$this->a1 => ['postal_return' => '9.00']]]);
        $this->assertSame(1100, json_decode(DB::table('ra_public_repair_requests')->find($bk->id)->fee_snapshot, true)['total_pence']);
    }

    public function test_settings_page_shows_branch_prices_and_return_postage(): void
    {
        $this->actingAs($this->ownerA)->get('/pos/website/settings/services')->assertOk()
            ->assertSee('Return postage')->assertSee('Branch prices')->assertSee('Market Hall')->assertDontSee('Other shop branch');
        $this->actingAs($this->ownerA)->getJson("/pos/website/settings/services/quote?workflow=repair&method=postal&branch_id={$this->a1}")->assertOk()->assertJsonPath('fee_pence', 950);
    }

    public function test_migration_rolls_back_cleanly(): void
    {
        $this->artisan('migrate:rollback', ['--path' => ['database/migrations/2026_12_10_050000_add_branch_service_fees.php']])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('ra_branch_service_charges'));
        $this->assertFalse(Schema::hasColumn('ra_shops', 'postal_return_payer'));
        $this->assertSame(950, $this->q()->quote($this->shopA, 'repair', 'postal', ['branch_id' => $this->a1])['fee_pence']); // customer pays by default
        $this->actingAs($this->ownerA)->get('/pos/website/settings/services')->assertOk();
        $this->artisan('migrate', ['--path' => ['database/migrations/2026_12_10_050000_add_branch_service_fees.php']])->assertSuccessful();
    }
}
