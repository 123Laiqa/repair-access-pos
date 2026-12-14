<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Trade POS batch 3 (staging approval 14 Dec): invited shops book trade repairs only with their inviting provider. Synthetic data only. */
class RaTradeInvitedRepairsTest extends TestCase
{
    use RefreshDatabase;

    protected RaShop $trader; protected User $traderOwner; protected RaShop $rival; protected RaShop $shop; protected User $buyer; protected RaShop $plain; protected User $plainOwner;
    protected int $traderProvider; protected int $rivalProvider; protected int $traderService; protected int $rivalService;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trade_invites.enabled' => true]);
        $this->trader = $this->makeShop('Sample Repair Trader', 'trade');
        $this->traderOwner = $this->user('owner', $this->trader->id);
        $this->rival = $this->makeShop('Other Repair Trader', 'both');
        $this->shop = $this->makeShop('Sample Invited Shop', 'retail');
        $this->buyer = $this->user('owner', $this->shop->id);
        $this->plain = $this->makeShop('Sample Independent Shop', 'retail');
        $this->plainOwner = $this->user('owner', $this->plain->id);
        DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $this->trader->id, 'ra_shop_id' => $this->shop->id, 'pos_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        [$this->traderProvider, $this->traderService] = $this->provider($this->trader, 'Sample Repair Trader Workshop', 4500, false);
        [$this->rivalProvider, $this->rivalService] = $this->provider($this->rival, 'Other Workshop', 3900, true);
    }

    protected function makeShop(string $name, string $mode): RaShop
    {
        return RaShop::create(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => Str::slug($name).'@example.test', 'status' => 'approved', 'business_mode' => $mode]);
    }

    protected function user(string $role, int $shop): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    /** An approved provider with one fixed-price screen repair and shop drop off. */
    protected function provider(RaShop $shop, string $name, int $price, bool $listed): array
    {
        $id = DB::table('ra_trade_provider_applications')->insertGetId(['ra_shop_id' => $shop->id, 'application_type' => 'existing_shop', 'business_name' => $name,
            'contact_name' => 'Sample', 'contact_email' => Str::slug($name).'@example.test', 'contact_phone' => '0100 000 000', 'workshop_address' => '1 Sample Street',
            'city' => 'Sampleton', 'postcode' => 'ZZ1 1ZZ', 'specialisms' => 'Screens', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_trade_provider_profiles')->insert(['application_id' => $id, 'ra_shop_id' => $shop->id, 'is_listed' => $listed, 'created_at' => now(), 'updated_at' => now()]);
        $svc = DB::table('ra_trade_provider_services')->insertGetId(['application_id' => $id, 'device_type' => 'Phone', 'repair_name' => 'Screen '.$name,
            'pricing_type' => 'fixed', 'price_pence' => $price, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_trade_provider_methods')->insert(['application_id' => $id, 'method' => 'shop_drop_off', 'enabled' => true, 'charge_pence' => 0, 'created_at' => now(), 'updated_at' => now()]);
        return [$id, $svc];
    }

    protected function book(User $as, int $provider, int $service)
    {
        return $this->actingAs($as)->post('/pos/trade/jobs/create/'.$provider, ['service_id' => $service, 'method' => 'shop_drop_off', 'customer_reference' => 'SAMPLE-1']);
    }

    public function test_invited_shop_sees_and_books_only_its_inviting_provider_at_its_prices(): void
    {
        $this->actingAs($this->buyer)->get('/pos/trade/providers')->assertOk()
            ->assertSee('who invited your shop')->assertSee('Sample Repair Trader Workshop')   // shown even though not publicly listed
            ->assertDontSee('Other Workshop');
        $this->actingAs($this->buyer)->get('/pos/trade/jobs/create/'.$this->rivalProvider)->assertNotFound();
        $this->book($this->buyer, $this->rivalProvider, $this->rivalService)->assertNotFound();
        $this->book($this->buyer, $this->traderProvider, $this->rivalService)->assertStatus(422);   // another provider's service
        $this->assertSame(0, DB::table('ra_trade_jobs')->count());

        $this->actingAs($this->buyer)->get('/pos/trade/jobs/create/'.$this->traderProvider)->assertOk()->assertSee('Screen Sample Repair Trader Workshop');
        $this->book($this->buyer, $this->traderProvider, $this->traderService)->assertRedirect();
        $job = DB::table('ra_trade_jobs')->first();
        $this->assertSame($this->traderProvider, (int) $job->provider_application_id);
        $this->assertSame(4500, (int) $job->service_price_pence);   // the provider's own trade repair price
        $this->assertSame($this->shop->id, (int) $job->sender_shop_id);
        $this->actingAs($this->traderOwner)->get('/pos/invited-shops')->assertOk()->assertSee('can book trade repairs only with you')->assertSee('Set your trade repair prices');
    }

    public function test_other_shops_are_unchanged_and_providers_stay_separate(): void
    {
        // a shop that was not invited still sees the public directory only (listed providers) and can book them
        $this->actingAs($this->plainOwner)->get('/pos/trade/providers')->assertOk()->assertSee('Other Workshop')
            ->assertDontSee('Sample Repair Trader Workshop')->assertDontSee('who invited your shop');
        $this->book($this->plainOwner, $this->rivalProvider, $this->rivalService)->assertRedirect();
        $this->book($this->plainOwner, $this->traderProvider, $this->traderService)->assertNotFound();   // unlisted stays private
        $this->book($this->buyer, $this->traderProvider, $this->traderService)->assertRedirect();

        // the rival provider never sees the invited shop's job
        $rivalOwner = $this->user('owner', $this->rival->id);
        $jobId = (int) DB::table('ra_trade_jobs')->where('sender_shop_id', $this->shop->id)->value('id');
        $this->actingAs($rivalOwner)->get('/pos/trade/jobs/'.$jobId)->assertForbidden();
        $this->actingAs($this->traderOwner)->get('/pos/trade/jobs/'.$jobId)->assertOk();
    }

    public function test_no_trade_repairs_when_the_inviter_offers_none_and_feature_off_restores_old_behaviour(): void
    {
        DB::table('ra_trade_provider_applications')->where('id', $this->traderProvider)->update(['status' => 'suspended']);
        $this->actingAs($this->buyer)->get('/pos/trade/providers')->assertOk()->assertDontSee('Other Workshop');
        $this->book($this->buyer, $this->rivalProvider, $this->rivalService)->assertNotFound();

        config(['ra_trade_invites.enabled' => false]);
        $this->actingAs($this->buyer)->get('/pos/trade/providers')->assertOk()->assertSee('Other Workshop')->assertDontSee('who invited your shop');
        $this->book($this->buyer, $this->rivalProvider, $this->rivalService)->assertRedirect();
    }
}
