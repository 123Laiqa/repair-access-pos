<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaRetailStripeCheckout;
use App\Services\RaStripePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Tests\TestCase;

/**
 * Stripe switches on with the publishable key and secret key alone. The webhook signing secret is an
 * optional, recommended extra. Without it, a paid checkout is posted exactly once when the customer
 * returns from Stripe. No network call is made: the provider is stubbed with synthetic objects.
 */
class RaStripeTwoKeysTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://pos.example.test', 'ra_stripe.mode' => 'test',
            'ra_stripe.checkout_enabled' => true, 'ra_financial.actions_enabled' => true]);
        $this->shop = RaShop::create(['name' => 'TK Shop', 'slug' => 'tk-shop', 'contact_email' => 'tk@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'TK Owner', 'email' => 'tk-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'TK Branch', 'is_active' => true]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'TK-1', 'name' => 'Cable', 'price_pence' => 900, 'cost_pence' => 200, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->product, 'quantity' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function saveTwoKeys(): void
    {
        $this->actingAs($this->owner)->post('/pos/settings/stripe', [
            'publishable_key' => 'pk_test_synthetic123', 'secret_key' => 'sk_test_synthetic123',
        ])->assertRedirect(route('ra.stripe.settings'));
    }

    private function enable(): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->post('/pos/stripe-settings/enabled', ['mode' => 'test', 'enabled' => 1, 'acceptance_confirmed' => 1]);
    }

    public function test_two_keys_without_webhook_are_ready_and_can_be_enabled(): void
    {
        $this->saveTwoKeys();
        $ready = app(RaStripePaymentService::class)->localReadiness($this->shop->id, 'test');
        $this->assertSame('missing', $ready['credentials']['webhook_secret']);
        $this->assertFalse($ready['webhook_configured']);
        $this->assertSame([], $ready['activation_blockers']);
        $this->assertTrue($ready['can_enable']);

        $this->enable()->assertRedirect(route('ra.stripe.settings'));
        $this->assertTrue((bool) DB::table('ra_stripe_settings')->where('ra_shop_id', $this->shop->id)->where('mode', 'test')->value('enabled'));
        $this->assertTrue(app(RaStripePaymentService::class)->creationAvailable($this->shop->id));
        app(RaStripePaymentService::class)->assertCreation($this->shop->id, 'test'); // no exception without a webhook
    }

    public function test_settings_page_labels_the_webhook_optional(): void
    {
        $this->saveTwoKeys();
        $this->actingAs($this->owner)->get('/pos/settings/stripe')->assertOk()
            ->assertSee('(optional, recommended)')
            ->assertSee('Not saved (optional, recommended)')
            ->assertSee('Enable approved Test payments')
            ->assertDontSee('Webhook signing secret has not been saved');
    }

    public function test_secret_key_is_still_required_to_enable(): void
    {
        DB::table('ra_stripe_settings')->insert(['ra_shop_id' => $this->shop->id, 'mode' => 'test', 'publishable_key' => 'pk_test_synthetic123',
            'enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->enable()->assertStatus(409);
        $this->assertFalse((bool) DB::table('ra_stripe_settings')->where('ra_shop_id', $this->shop->id)->value('enabled'));
    }

    public function test_a_saved_but_broken_webhook_secret_still_blocks(): void
    {
        $this->saveTwoKeys();
        DB::table('ra_stripe_settings')->where('ra_shop_id', $this->shop->id)->update(['webhook_secret_encrypted' => Crypt::encryptString('not-a-whsec')]);
        $ready = app(RaStripePaymentService::class)->localReadiness($this->shop->id, 'test');
        $this->assertFalse($ready['can_enable']);
        $this->enable()->assertStatus(409);
    }

    public function test_a_valid_webhook_is_still_accepted_and_reported(): void
    {
        $this->actingAs($this->owner)->post('/pos/settings/stripe', [
            'publishable_key' => 'pk_test_synthetic123', 'secret_key' => 'sk_test_synthetic123', 'webhook_secret' => 'whsec_synthetic123',
        ])->assertRedirect(route('ra.stripe.settings'));
        $ready = app(RaStripePaymentService::class)->localReadiness($this->shop->id, 'test');
        $this->assertTrue($ready['webhook_configured']);
        $this->assertTrue($ready['can_enable']);
        $this->enable()->assertRedirect(route('ra.stripe.settings'));
        app(RaStripePaymentService::class)->assertCreation($this->shop->id, 'test');
    }

    /** A pending attempt bound to a synthetic Checkout Session, created without any provider call. */
    private function pendingAttempt(): object
    {
        $this->saveTwoKeys();
        $this->enable();
        $this->partialMock(RaStripePaymentService::class, function ($m) {
            $m->shouldReceive('createCheckout')->andThrow(ValidationException::withMessages(['payment' => 'offline test']));
        });
        $attempt = app(RaRetailStripeCheckout::class)->start($this->shop->id, $this->branch->id, $this->owner->id, null,
            [['product_id' => $this->product, 'quantity' => 1, 'serial' => '']], (string) Str::uuid());
        DB::table('ra_stripe_payment_attempts')->where('id', $attempt->id)->update([
            'status' => 'checkout_pending', 'stripe_checkout_session_id' => 'cs_test_tk'.$attempt->id, 'last_error' => null]);
        return DB::table('ra_stripe_payment_attempts')->where('id', $attempt->id)->first();
    }

    private function paidSession(object $a): Session
    {
        $meta = app(RaStripePaymentService::class)->metadata($a);
        $amount = (int) $a->amount_pence;
        return Session::constructFrom(['id' => $a->stripe_checkout_session_id, 'object' => 'checkout.session', 'livemode' => false,
            'mode' => 'payment', 'amount_total' => $amount, 'currency' => 'gbp', 'client_reference_id' => (string) $a->id,
            'status' => 'complete', 'payment_status' => 'paid', 'metadata' => $meta, 'expires_at' => now()->addMinutes(30)->timestamp,
            'payment_intent' => ['id' => 'pi_tk'.$a->id, 'object' => 'payment_intent', 'livemode' => false, 'currency' => 'gbp',
                'amount' => $amount, 'amount_received' => $amount, 'status' => 'succeeded', 'metadata' => $meta,
                'latest_charge' => ['id' => 'ch_tk'.$a->id, 'object' => 'charge', 'payment_intent' => 'pi_tk'.$a->id, 'livemode' => false,
                    'currency' => 'gbp', 'amount' => $amount, 'amount_captured' => $amount, 'paid' => true, 'captured' => true,
                    'status' => 'succeeded', 'refunded' => false, 'amount_refunded' => 0, 'disputed' => false]]]);
    }

    private function returnUrl(object $a): string
    {
        return '/payments/stripe/'.$this->shop->id.'/test/return/'.$a->checkout_token;
    }

    public function test_return_without_webhook_posts_the_sale_exactly_once(): void
    {
        $a = $this->pendingAttempt();
        $session = $this->paidSession($a);
        $calls = 0;
        $this->partialMock(RaStripePaymentService::class, function ($m) use ($session, &$calls) {
            $m->shouldReceive('retrieve')->andReturnUsing(function () use ($session, &$calls) { $calls++; return $session; });
        });

        $this->get($this->returnUrl($a))->assertOk()->assertSee('Payment confirmed');
        $done = DB::table('ra_stripe_payment_attempts')->where('id', $a->id)->first();
        $this->assertSame('completed', $done->status);
        $this->assertNotNull($done->ra_sale_id);
        $this->assertSame(1, DB::table('ra_sales')->where('ra_shop_id', $this->shop->id)->where('payment_method', 'stripe')->count());

        // Refreshing the page, staff pressing Check payment, or a late webhook never posts a second sale.
        $this->get($this->returnUrl($a))->assertOk()->assertSee('Payment confirmed');
        $this->assertSame(1, $calls, 'A completed payment is not checked again from the public page.');
        app(RaRetailStripeCheckout::class)->reconcile($a->id);
        $this->assertSame(1, DB::table('ra_sales')->where('ra_shop_id', $this->shop->id)->where('payment_method', 'stripe')->count());
        $this->assertSame('completed', DB::table('ra_stripe_payment_attempts')->where('id', $a->id)->value('status'));
    }

    public function test_return_while_unpaid_stays_pending_and_posts_nothing(): void
    {
        $a = $this->pendingAttempt();
        $open = Session::constructFrom(['id' => $a->stripe_checkout_session_id, 'object' => 'checkout.session', 'livemode' => false,
            'mode' => 'payment', 'amount_total' => (int) $a->amount_pence, 'currency' => 'gbp', 'client_reference_id' => (string) $a->id,
            'status' => 'open', 'payment_status' => 'unpaid', 'metadata' => app(RaStripePaymentService::class)->metadata($a), 'payment_intent' => null,
            'expires_at' => now()->addMinutes(30)->timestamp]);
        $this->partialMock(RaStripePaymentService::class, fn ($m) => $m->shouldReceive('retrieve')->andReturn($open));
        $this->get($this->returnUrl($a))->assertOk()->assertSee('Payment confirmation pending');
        $this->assertSame('checkout_pending', DB::table('ra_stripe_payment_attempts')->where('id', $a->id)->value('status'));
        $this->assertSame(0, DB::table('ra_sales')->where('ra_shop_id', $this->shop->id)->count());
    }

    public function test_return_never_changes_state_when_keys_cannot_be_used(): void
    {
        $a = $this->pendingAttempt();
        DB::table('ra_stripe_settings')->where('ra_shop_id', $this->shop->id)->update(['secret_key_encrypted' => null]);
        $this->partialMock(RaStripePaymentService::class, fn ($m) => $m->shouldReceive('retrieve')->never());
        $this->get($this->returnUrl($a))->assertOk()->assertSee('Payment confirmation pending');
        $this->assertSame('checkout_pending', DB::table('ra_stripe_payment_attempts')->where('id', $a->id)->value('status'));
    }

    public function test_unknown_return_token_is_not_found(): void
    {
        $this->get('/payments/stripe/'.$this->shop->id.'/test/return/'.Str::uuid())->assertNotFound();
    }
}
