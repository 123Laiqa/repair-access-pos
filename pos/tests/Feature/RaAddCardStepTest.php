<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaKeepFree;
use App\Services\RaPlatformStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 18 Dec build list item 10: shops that signed up free can save a card (setup mode, never charged). Synthetic data only. */
class RaAddCardStepTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private User $owner; private User $manager; public array $stripe = ['sessions' => [], 'customers' => [], 'complete' => false];

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample Free Shop', 'slug' => 'sample-free', 'contact_email' => 'free@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('synthetic-123456'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->manager = User::query()->forceCreate(['name' => 'Manager', 'email' => 'manager@example.test', 'password' => bcrypt('synthetic-123456'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        DB::table('ra_shop_plans')->insert(['ra_shop_id' => $this->shop, 'status' => 'trialing', 'monthly_pence' => 2000, 'trial_ends_on' => now()->addMonth()->toDateString(),
            'first_charge_on' => now()->addMonth()->toDateString(), 'payment_gateway' => 'free', 'payment_mode' => 'simulated', 'payment_method_label' => RaKeepFree::LABEL,
            'terms_version' => 'v1', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_platform_stripe_settings')->insert(['mode' => 'test', 'secret_key_encrypted' => Crypt::encryptString('sk_test_'.str_repeat('q', 20)),
            'charging_enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $t = $this;
        RaPlatformStore::$stripeFactory = fn () => new class($t) {
            public $customers; public $checkout;
            public function __construct($t)
            {
                $this->customers = new class($t) { public function __construct(private $t) {} public function create(array $p, array $o = []) { $this->t->stripe['customers'][] = [$p, $o]; return (object) ['id' => 'cus_test_free1']; } };
                $this->checkout = (object) ['sessions' => new class($t) {
                    public function __construct(private $t) {}
                    public function create(array $p, array $o = []) { $this->t->stripe['sessions'][] = $p; return (object) ['id' => 'cs_test_add1', 'url' => 'https://checkout.stripe.test/add1']; }
                    public function retrieve(string $id, array $p = []) {
                        $done = $this->t->stripe['complete'];
                        return (object) ['id' => $id, 'status' => $done ? 'complete' : 'open', 'customer' => 'cus_test_free1', 'metadata' => (object) $this->t->stripe['sessions'][0]['metadata'],
                            'setup_intent' => (object) ['status' => $done ? 'succeeded' : 'requires_payment_method', 'payment_method' => (object) ['id' => 'pm_test_9', 'card' => (object) ['brand' => 'visa', 'last4' => '4242']]]];
                    }
                }];
            }
        };
    }

    protected function tearDown(): void
    {
        RaPlatformStore::$stripeFactory = null;
        parent::tearDown();
    }

    public function test_off_by_default(): void
    {
        $this->actingAs($this->owner)->get('/pos/settings/plan')->assertOk()->assertDontSee('plan-add-card', false)->assertSee('Free while testing');
        $this->actingAs($this->owner)->post('/pos/settings/plan/card')->assertSessionHasErrors('card');
        $this->assertSame([], $this->stripe['sessions']);
    }

    public function test_free_signup_saves_a_card_in_setup_mode_and_nothing_is_charged(): void
    {
        config(['ra_trial.add_card_step' => true]);
        RaKeepFree::set(true, $this->owner->id);
        $this->actingAs($this->owner)->get('/pos/settings/plan')->assertOk()->assertSee('Add a card')->assertSee('Nothing is charged today or while Repair Access keeps it free');
        $this->actingAs($this->manager)->post('/pos/settings/plan/card')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/settings/plan/card')->assertRedirect('https://checkout.stripe.test/add1');
        $s = $this->stripe['sessions'][0];
        $this->assertSame(['setup', 'cus_test_free1', (string) $this->shop], [$s['mode'], $s['customer'], $s['metadata']['ra_shop_plan']]);
        $this->assertArrayNotHasKey('line_items', $s);
        $this->assertSame('ra-shop-cus-'.$this->shop, $this->stripe['customers'][0][1]['idempotency_key']);

        // Not finished at Stripe: nothing saved. A forged reference is refused.
        $this->actingAs($this->owner)->get('/pos/settings/plan/card/done?ref=cs_test_add1')->assertSessionHas('message', 'The card was not saved. Please try again.');
        $this->stripe['complete'] = true;
        $this->actingAs($this->owner)->get('/pos/settings/plan/card/done?ref=cs_test_other')->assertSessionHas('message', 'The card was not saved. Please try again.');
        $this->actingAs($this->owner)->get('/pos/settings/plan/card/done?ref=cs_test_add1')->assertSessionHas('message', 'Your card has been saved.');
        $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $this->shop)->first();
        $this->assertSame(['stripe_test', 'test', 'pm_test_9', 'Visa ending 4242', 'cus_test_free1', 'trialing'],
            [$plan->payment_gateway, $plan->payment_mode, $plan->payment_method_ref, $plan->payment_method_label, $plan->payment_customer_ref, $plan->status]);
        $this->assertSame(0, DB::table('ra_shop_plan_charges')->count());
        $this->actingAs($this->owner)->get('/pos/settings/plan')->assertOk()->assertDontSee('plan-add-card', false)->assertSee('Update card')->assertSee('Visa ending 4242');
    }

    public function test_cancelled_and_paid_offline_plans_get_no_card_step(): void
    {
        config(['ra_trial.add_card_step' => true]);
        DB::table('ra_shop_plans')->update(['payment_gateway' => 'offline']);
        $this->actingAs($this->owner)->get('/pos/settings/plan')->assertOk()->assertDontSee('plan-add-card', false);
        DB::table('ra_shop_plans')->update(['payment_gateway' => 'free', 'status' => 'cancelled', 'cancelled_at' => now()]);
        $this->actingAs($this->owner)->get('/pos/settings/plan')->assertOk()->assertDontSee('plan-add-card', false);
        $this->assertSame([], $this->stripe['sessions']);
    }
}
