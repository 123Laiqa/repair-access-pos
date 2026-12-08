<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaRetailStripeCheckout;
use App\Services\RaStripePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Shop-controlled payment link lifetime. No provider call is made: creation is stubbed to fail offline. */
class RaPaymentLinkExpiryTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://pos.example.test', 'ra_stripe.mode' => 'test']);
        $this->shop = RaShop::create(['name' => 'PL Shop', 'slug' => 'pl-shop', 'contact_email' => 'pl@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'PL Owner', 'email' => 'pl-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'PL Branch', 'is_active' => true]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'PL-1', 'name' => 'Cable', 'price_pence' => 900, 'cost_pence' => 200, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->product, 'quantity' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $this->partialMock(RaStripePaymentService::class, function ($m) {
            $m->shouldReceive('assertCreation')->andReturnNull();
            $m->shouldReceive('createCheckout')->andThrow(ValidationException::withMessages(['payment' => 'offline test']));
        });
        $this->travelTo(now()->startOfMinute());
    }

    private function start(): object
    {
        return app(RaRetailStripeCheckout::class)->start($this->shop->id, $this->branch->id, $this->owner->id, null,
            [['product_id' => $this->product, 'quantity' => 1, 'serial' => '']], (string) Str::uuid());
    }

    private function expiry(object $attempt): int
    {
        return json_decode(DB::table('ra_stripe_payment_attempts')->where('id', $attempt->id)->value('provider_create_payload'), true)['expires_at'];
    }

    public function test_unconfigured_shop_keeps_the_45_minute_default(): void
    {
        $a = $this->start();
        $this->assertSame(now()->addMinutes(45)->timestamp, $this->expiry($a));
        $this->assertSame(now()->addMinutes(45)->toDateTimeString(), (string) DB::table('ra_stripe_stock_reservations')->value('expires_at'));
    }

    public function test_owner_setting_applies_to_new_links_only_and_stock_hold_matches(): void
    {
        $old = $this->start();
        $this->actingAs($this->owner)->postJson('/pos/stripe-settings/link-expiry', ['payment_link_minutes' => 240])
            ->assertOk()->assertJsonPath('effective_minutes', 240);
        $new = $this->start();
        $this->assertSame(now()->addMinutes(45)->timestamp, $this->expiry($old));
        $this->assertSame(now()->addMinutes(240)->timestamp, $this->expiry($new));
        $this->assertSame(now()->addMinutes(240)->toDateTimeString(),
            (string) DB::table('ra_stripe_stock_reservations')->where('ra_stripe_payment_attempt_id', $new->id)->value('expires_at'));
        // Clearing restores the default.
        $this->actingAs($this->owner)->postJson('/pos/stripe-settings/link-expiry', ['payment_link_minutes' => null])->assertOk()->assertJsonPath('effective_minutes', 45);
    }

    public function test_provider_limits_and_owner_only(): void
    {
        $this->actingAs($this->owner)->postJson('/pos/stripe-settings/link-expiry', ['payment_link_minutes' => 20])->assertStatus(422);
        $this->actingAs($this->owner)->postJson('/pos/stripe-settings/link-expiry', ['payment_link_minutes' => 1500])->assertStatus(422);
        $manager = User::create(['name' => 'M', 'email' => 'pl-m@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        $this->actingAs($manager)->postJson('/pos/stripe-settings/link-expiry', ['payment_link_minutes' => 60])->assertForbidden();
        // A stored out-of-range value is clamped to what the provider accepts.
        DB::table('ra_shops')->where('id', $this->shop->id)->update(['payment_link_minutes' => 5000]);
        $this->assertSame(1380, app(RaStripePaymentService::class)->linkMinutes($this->shop->id));
    }

    public function test_settings_page_shows_and_saves_the_link_lifetime(): void
    {
        $this->actingAs($this->owner)->get('/pos/settings/stripe')->assertOk()->assertSee('How long payment links stay open')->assertSee('Currently: 45 minutes.');
        $this->actingAs($this->owner)->post('/pos/stripe-settings/link-expiry', ['payment_link_minutes' => 120])->assertRedirect(route('ra.stripe.settings'));
        $this->actingAs($this->owner)->get('/pos/settings/stripe')->assertSee('<option value="120" selected>2 hours</option>', false)->assertSee('Currently: 120 minutes.');
    }
}
