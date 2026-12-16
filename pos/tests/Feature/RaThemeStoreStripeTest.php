<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPlatformStore;
use App\Services\RaStorefrontThemes;
use App\Services\RaThemeStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Theme Store on Stripe Checkout (platform account) with a fake Stripe client: no network, no money.
 * Plus the gallery publishing roles (decision 16 Dec).
 */
class RaThemeStoreStripeTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $other; private User $owner; private User $rival; private User $admin; private string $tmp;
    private object $fake;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->tmp = sys_get_temp_dir().'/ra-theme-stripe-'.bin2hex(random_bytes(4));
        foreach (['bright-repair' => 'Bright Repair', 'gold-trade' => 'Gold Trade'] as $slug => $name) {
            @mkdir("{$this->tmp}/$slug/1.0.0", 0777, true);
            file_put_contents("{$this->tmp}/$slug/1.0.0/manifest.json", json_encode(['slug' => $slug, 'version' => '1.0.0', 'name' => $name, 'category' => 'retail',
                'contract' => 'ra-storefront-v1', 'template' => 'index.html', 'status' => 'ready', 'description' => 'Sample', 'source' => 'Test']));
            file_put_contents("{$this->tmp}/$slug/1.0.0/index.html", '<html><head></head><body><script nonce="__RA_NONCE__">const RA=__RA_COPY_JSON__;</script></body></html>');
        }
        config(['ra_storefront_themes.enabled' => true, 'ra_storefront_themes.shop_enabled' => true, 'ra_storefront_themes.store_enabled' => true,
            'ra_storefront_themes.gateway' => 'stripe', 'ra_storefront_themes.path' => $this->tmp, 'ra_storefront_themes.sites_domain' => null]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample Stripe Phones', 'slug' => 'sample-stripe', 'contact_email' => 's@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->shop, 'name' => 'Sample Branch', 'is_active' => 1] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Sample Other', 'slug' => 'sample-other', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $mk = fn ($role, $email, $shop) => User::query()->forceCreate(['name' => ucfirst($role).' '.$email, 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $mk('owner', 'owner@stripe-theme.test', $this->shop);
        $this->rival = $mk('owner', 'rival@stripe-theme.test', $this->other);
        $this->admin = $mk('super_admin', 'admin@stripe-theme.test', null);
        RaThemeStore::$gateway = null;
        $this->fake = new class {
            public array $created = []; public array $sessions = []; public array $refundCalls = []; public object $refunds;
            public object $checkout;
            public function __construct()
            {
                $f = $this;
                $this->checkout = (object) ['sessions' => new class($f) {
                    public function __construct(private $f) {}
                    public function create(array $p, array $o = []) { $id = 'cs_test_'.count($this->f->created); $this->f->created[] = ['params' => $p, 'opts' => $o];
                        $this->f->sessions[$id] = ['id' => $id, 'payment_status' => 'unpaid', 'status' => 'open', 'currency' => 'gbp',
                            'amount_total' => array_sum(array_map(fn ($l) => $l['price_data']['unit_amount'], $p['line_items'])), 'payment_intent' => 'pi_'.$id,
                            'metadata' => $p['metadata']];
                        return (object) ['id' => $id, 'url' => 'https://checkout.stripe.test/'.$id]; }
                    public function retrieve(string $id, array $p = []) { return $this->f->sessions[$id]; }
                }];
                $this->refunds = new class($f) {
                    public function __construct(private $f) {}
                    public function create(array $p, array $o = []) { $this->f->refundCalls[] = $p + ['key' => $o['idempotency_key'] ?? null]; return (object) ['id' => 're_'.count($this->f->refundCalls)]; }
                };
            }
        };
        $fake = $this->fake;
        RaPlatformStore::$stripeFactory = fn () => $fake;
    }

    protected function tearDown(): void
    {
        RaPlatformStore::$stripeFactory = null;
        exec('rm -rf '.escapeshellarg($this->tmp));
        parent::tearDown();
    }

    private function t(string $slug): array
    {
        return RaStorefrontThemes::find($slug, '1.0.0');
    }

    public function test_stripe_checkout_charges_the_quoted_amounts_and_holds_the_design_until_the_page_expires(): void
    {
        RaThemeStore::setPrice('gold-trade', 5000, $this->admin->id, 'premium');
        $r = $this->actingAs($this->owner)->post('/pos/website/themes/gold-trade/1.0.0/use', ['confirm' => '1', 'total' => 90000]);
        $r->assertRedirect('https://checkout.stripe.test/cs_test_0');
        $p = $this->fake->created[0]['params'];
        $this->assertSame(['payment', 'gbp'], [$p['mode'], $p['currency']]);
        $this->assertSame([85000, 5000], array_map(fn ($l) => $l['price_data']['unit_amount'], $p['line_items']));
        $this->assertStringStartsWith('ra-theme-order-', $this->fake->created[0]['opts']['idempotency_key']);
        $o = DB::table('ra_theme_orders')->first();
        $this->assertSame(['stripe_test', 'cs_test_0'], [$o->provider, $o->provider_ref]);
        $this->assertGreaterThan(now()->addMinutes(31)->getTimestamp(), strtotime($o->hold_expires_at));
        $this->assertGreaterThanOrEqual(now()->addMinutes(30)->getTimestamp(), $p['expires_at']);
        // A repeat click reopens the same Stripe page.
        $this->actingAs($this->owner)->post('/pos/website/themes/gold-trade/1.0.0/use', ['confirm' => '1', 'total' => 90000])->assertRedirect('https://checkout.stripe.test/cs_test_0');
        $this->assertCount(1, $this->fake->created);

        // Back from Stripe before the webhook: the server asks Stripe, never trusts the URL.
        $this->actingAs($this->owner)->get('/pos/website/themes/checkout-return?order='.$o->id.'&ref=cs_test_0')->assertSessionHas('message');
        $this->assertSame('pending', DB::table('ra_theme_orders')->value('status'));
        $this->fake->sessions['cs_test_0']['payment_status'] = 'paid';
        $this->fake->sessions['cs_test_0']['status'] = 'complete';
        $this->actingAs($this->rival)->get('/pos/website/themes/checkout-return?order='.$o->id.'&ref=cs_test_0')->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/website/themes/checkout-return?order='.$o->id.'&ref=cs_test_0');
        $o = DB::table('ra_theme_orders')->first();
        $this->assertSame(['paid', 'pi_cs_test_0'], [$o->status, $o->payment_ref]);
        $this->assertSame('payment', RaThemeStore::licence($this->shop)->source);
        // The webhook arriving afterwards changes nothing.
        app(RaPlatformStore::class)->handle('checkout.session.completed', $this->fake->sessions['cs_test_0']);
        $this->assertSame(1, DB::table('ra_theme_payment_events')->count());
        $this->assertSame(1, DB::table('ra_website_licences')->count());
    }

    public function test_webhook_fulfils_once_and_rejects_a_wrong_amount_or_expired_page(): void
    {
        $out = RaThemeStore::checkout($this->shop, $this->owner->id, $this->t('bright-repair'));
        $s = $this->fake->sessions['cs_test_0'];
        // Wrong amount: never fulfilled.
        app(RaPlatformStore::class)->handle('checkout.session.completed', ['amount_total' => 100, 'payment_status' => 'paid'] + $s);
        $this->assertSame('pending', DB::table('ra_theme_orders')->value('status'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'themes.payment_amount_mismatch')->exists());

        // Expired page: the hold is released.
        RaThemeStore::checkout($this->other, $this->rival->id, $this->t('gold-trade'));
        app(RaPlatformStore::class)->handle('checkout.session.expired', ['status' => 'expired'] + $this->fake->sessions['cs_test_1']);
        $this->assertSame('failed', DB::table('ra_theme_orders')->where('ra_shop_id', $this->other)->value('status'));
        $this->assertFalse(DB::table('ra_theme_claims')->where('theme_slug', 'gold-trade')->exists());

        // A genuine signed webhook through the real endpoint.
        DB::table('ra_platform_stripe_settings')->insert(['mode' => 'test', 'webhook_secret_encrypted' => Crypt::encryptString('whsec_testsecret1234'),
            'charging_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        $body = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'checkout.session.completed',
            'data' => ['object' => ['object' => 'checkout.session', 'payment_status' => 'paid', 'status' => 'complete'] + $s]]);
        $ts = time();
        $sig = 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, 'whsec_testsecret1234');
        $this->call('POST', '/payments/platform/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
        $this->call('POST', '/payments/platform/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
        $this->assertSame('paid', DB::table('ra_theme_orders')->where('ra_shop_id', $this->shop)->value('status'));
        $this->assertSame(1, DB::table('ra_theme_claims')->where('ra_shop_id', $this->shop)->where('status', 'sold')->count());
        $this->call('POST', '/payments/platform/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$ts.',v1=bad', 'CONTENT_TYPE' => 'application/json'], $body)
            ->assertStatus(400);
    }

    public function test_live_keys_are_refused_until_live_theme_payments_are_approved_and_refunds_go_to_stripe_once(): void
    {
        RaPlatformStore::$stripeFactory = null;
        DB::table('ra_platform_stripe_settings')->insert(['mode' => 'live', 'secret_key_encrypted' => Crypt::encryptString('sk_live_'.str_repeat('a', 24)),
            'charging_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull(\App\Services\ThemeStore\StripeThemeGateway::mode(app(\App\Services\RaPlatformBilling::class)));
        $this->actingAs($this->owner)->post('/pos/website/themes/bright-repair/1.0.0/use', ['confirm' => '1', 'total' => 85000])->assertSessionHasErrors('theme');
        config(['ra_storefront_themes.live_payments' => true]);
        $this->assertSame('live', \App\Services\ThemeStore\StripeThemeGateway::mode(app(\App\Services\RaPlatformBilling::class)));
        config(['ra_storefront_themes.live_payments' => false]);

        $fake = $this->fake;
        RaPlatformStore::$stripeFactory = fn () => $fake;
        $id = DB::table('ra_theme_orders')->insertGetId(['ra_shop_id' => $this->shop, 'theme_slug' => 'bright-repair', 'version' => '1.0.0', 'licence_pence' => 85000,
            'total_pence' => 85000, 'kind' => 'first', 'status' => 'needs_refund', 'provider' => 'stripe_test', 'provider_ref' => 'cs_x', 'payment_ref' => 'pi_x',
            'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->post("/admin/theme-orders/$id/refund", ['confirm' => '1'])->assertForbidden();
        $rr = $this->actingAs($this->admin)->post("/admin/theme-orders/$id/refund", ['confirm' => '1']);
        $rr->assertSessionHasNoErrors()->assertSessionHas('message');
        $this->actingAs($this->admin)->post("/admin/theme-orders/$id/refund", ['confirm' => '1'])->assertSessionHasErrors('refund');
        $this->assertCount(1, $this->fake->refundCalls);
        $this->assertSame(['pi_x', 'ra-theme-refund-'.$id], [$this->fake->refundCalls[0]['payment_intent'], $this->fake->refundCalls[0]['key']]);
        $this->assertSame('refunded', DB::table('ra_theme_orders')->where('id', $id)->value('status'));
    }

    public function test_gallery_roles_publisher_publishes_drafter_only_drafts_and_checks_and_history_records_actor_and_version(): void
    {
        $dev = User::query()->forceCreate(['name' => 'Sample Developer', 'email' => 'dev@platform.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => null]);
        $agent = User::query()->forceCreate(['name' => 'Sample CRM Agent', 'email' => 'agent@platform.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => null]);
        // Nobody without a role, and shop staff can never be given one.
        $this->actingAs($dev)->get('/admin/theme-catalogue')->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/theme-gallery-roles', ['email' => 'owner@stripe-theme.test', 'role' => 'publisher'])->assertSessionHasErrors('email');
        $this->actingAs($this->owner)->post('/admin/theme-gallery-roles', ['email' => 'dev@platform.test', 'role' => 'publisher'])->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/theme-gallery-roles', ['email' => 'dev@platform.test', 'role' => 'publisher'])->assertSessionHas('message');
        $this->actingAs($this->admin)->post('/admin/theme-gallery-roles', ['email' => 'agent@platform.test', 'role' => 'drafter'])->assertSessionHas('message');

        // Drafter: cannot change a published theme, can save a draft of an unlisted theme but not publish it, can run checks.
        $this->actingAs($agent)->get('/admin/theme-catalogue')->assertOk()->assertDontSee('Website licences')->assertDontSee('Gallery roles</h2>', false);
        $this->actingAs($agent)->post('/admin/theme-catalogue/gold-trade', ['filters' => ['retail_repair']])->assertSessionHasErrors('listed');
        $this->actingAs($this->admin)->post('/admin/theme-catalogue/gold-trade', ['filters' => ['retail_repair']]);   // unlisted
        $this->actingAs($agent)->post('/admin/theme-catalogue/gold-trade', ['filters' => ['retail_repair', 'retail_website']])->assertSessionHasNoErrors();
        $this->actingAs($agent)->post('/admin/theme-catalogue/gold-trade', ['listed' => '1', 'filters' => ['retail_repair']])->assertSessionHasErrors('listed');
        $this->assertFalse((bool) DB::table('ra_theme_catalogue')->where('slug', 'gold-trade')->value('listed'));
        $this->actingAs($agent)->post('/admin/theme-catalogue/gold-trade/check')->assertSessionHas('theme_check');
        $this->actingAs($agent)->post('/admin/theme-catalogue/gold-trade/price', ['price' => '20', 'tier' => 'premium'])->assertForbidden();
        $this->actingAs($agent)->post('/admin/theme-licences', ['shop' => $this->shop, 'note' => 'x'])->assertForbidden();

        // Publisher: publishes, but cannot touch prices, licences, refunds or roles.
        $this->actingAs($dev)->post('/admin/theme-catalogue/gold-trade', ['listed' => '1', 'filters' => ['retail_repair']])->assertSessionHasNoErrors();
        $this->assertTrue((bool) DB::table('ra_theme_catalogue')->where('slug', 'gold-trade')->value('listed'));
        $this->actingAs($dev)->post('/admin/theme-catalogue/gold-trade/price', ['price' => '20', 'tier' => 'premium'])->assertForbidden();
        $this->actingAs($dev)->post('/admin/theme-gallery-roles', ['email' => 'agent@platform.test', 'role' => 'publisher'])->assertForbidden();

        $h = DB::table('ra_theme_publications')->orderBy('id')->get();
        $this->assertSame(['unpublished', 'draft_saved', 'checked', 'published'], $h->pluck('action')->all());
        $this->assertSame(['super_admin', 'drafter', 'drafter', 'publisher'], $h->pluck('actor_role')->all());
        $this->assertSame([$dev->id, '1.0.0'], [(int) $h->last()->actor_id, $h->last()->version]);
        $this->actingAs($this->admin)->get('/admin/theme-catalogue')->assertOk()->assertSee('Publication history')->assertSee('Sample Developer');

        $this->actingAs($this->admin)->post('/admin/theme-gallery-roles/'.$dev->id.'/remove');
        $this->actingAs($dev)->get('/admin/theme-catalogue')->assertForbidden();
    }
}
