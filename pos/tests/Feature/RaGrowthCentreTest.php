<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaGrowthCentre;
use App\Services\RaPlatformStore;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Business Growth Centre: delivery models per service, configured/private/unpublished prices, snapshots, billing, CRM once. */
class RaGrowthCentreTest extends TestCase
{
    use RefreshDatabase;

    private int $shopA; private int $shopB; private User $ownerA; private User $ownerB; private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $mk = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "syn-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->shopA = $mk('a'); $this->shopB = $mk('b');
        $u = fn ($s, $role, $e) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $e, 'password' => bcrypt('synthetic-' . $e), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $s]);
        $this->ownerA = $u($this->shopA, 'owner', 'a@example.test');
        $this->ownerB = $u($this->shopB, 'owner', 'b@example.test');
        $this->admin = $u(null, 'super_admin', 'sa@example.test');
        // The feature is off by default; give both shops a plan that includes it.
        $plan = DB::table('ra_feature_plans')->insertGetId(['name' => 'Growth test plan']);
        foreach (array_keys(RaShopFeatures::DEFINITIONS) as $f) DB::table('ra_feature_entitlements')->insert(['plan_id' => $plan, 'feature' => $f]);
        foreach ([$this->shopA, $this->shopB] as $s) DB::table('ra_feature_shop_plans')->insert(['ra_shop_id' => $s, 'plan_id' => $plan]);
    }

    private function offer(array $in): void
    {
        $this->actingAs($this->admin)->post('/admin/growth/offers', $in + ['tax_treatment' => 'standard_rated', 'effective_from' => now('Europe/London')->toDateString(), 'published' => 1])->assertSessionHasNoErrors();
    }

    private function enable(string $key, array $modes = ['ai', 'human', 'hybrid']): void
    {
        $this->actingAs($this->admin)->post("/admin/growth/services/{$key}", ['enabled' => 1, 'modes' => $modes])->assertRedirect();
    }

    public function test_feature_flag_and_seeded_catalogue(): void
    {
        $this->assertSame(10, DB::table('ra_growth_services')->count());
        $this->actingAs($this->ownerA)->get('/pos/growth')->assertOk()->assertSee('No services are available yet');
        // Shops outside the plan are refused; nothing priced in code.
        DB::table('ra_feature_shop_plans')->where('ra_shop_id', $this->shopB)->delete();
        $this->actingAs($this->ownerB)->get('/pos/growth')->assertForbidden();
        $this->assertSame(0, DB::table('ra_growth_offers')->count());
        $this->actingAs($this->ownerA)->get('/admin/growth')->assertForbidden();
    }

    public function test_pricing_private_offer_unpublished_and_mixed_models(): void
    {
        $this->enable('social'); $this->enable('google_ads', ['human', 'hybrid']); $this->enable('seo');
        $this->offer(['service_key' => 'social', 'mode' => 'ai', 'price' => '79', 'inclusions' => '12 posts a month']);
        $this->offer(['service_key' => 'social', 'mode' => 'human', 'price' => '149']);
        $this->offer(['service_key' => 'google_ads', 'mode' => 'hybrid', 'price' => '199']);
        $this->offer(['service_key' => 'google_ads', 'mode' => 'hybrid', 'price' => '150', 'ra_shop_id' => $this->shopB]); // private for B
        $this->offer(['service_key' => 'seo', 'mode' => 'ai', 'price' => '60', 'published' => 0]);                       // draft only
        $g = app(RaGrowthCentre::class);
        // Mixed delivery models on different lines of one selection.
        $qa = $g->quote($this->shopA, ['social' => 'ai', 'google_ads' => 'hybrid']);
        $this->assertSame(7900 + 19900, $qa['monthly_total_pence']);
        $this->assertSame(['AI Plan', 'AI + Human Plan'], array_column($qa['lines'], 'mode_name'));
        $qb = $g->quote($this->shopB, ['google_ads' => 'hybrid']);
        $this->assertSame(15000, $qb['monthly_total_pence']);   // private offer applies only to B
        $this->assertTrue($qb['lines'][0]['private']);
        // Unpublished price: request-for-quote, not zero.
        $qs = $g->quote($this->shopA, ['seo' => 'ai']);
        $this->assertTrue($qs['lines'][0]['quote_only']);
        $this->assertTrue($qs['has_quote_lines']);
        // A plan the service does not offer is refused.
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $g->quote($this->shopA, ['google_ads' => 'ai']);
    }

    public function test_accept_snapshot_idempotent_and_price_change_safe(): void
    {
        $this->enable('social');
        $this->offer(['service_key' => 'social', 'mode' => 'human', 'price' => '149']);
        $page = $this->actingAs($this->ownerA)->post('/pos/growth/review', ['selection' => ['social' => 'human']])->assertOk()->assertSee('£149.00')->assertSee('Confirm selection');
        $hash = RaGrowthCentre::hash(app(RaGrowthCentre::class)->quote($this->shopA, ['social' => 'human']));
        $payload = ['selection' => ['social' => 'human'], 'hash' => $hash, 'key' => 'grow-test-1', 'agree' => 1];
        $this->actingAs($this->ownerA)->post('/pos/growth/accept', $payload)->assertRedirect(route('ra.growth'));
        $this->actingAs($this->ownerA)->post('/pos/growth/accept', $payload)->assertRedirect(route('ra.growth')); // retry
        $this->assertSame(1, DB::table('ra_growth_agreements')->count());
        $a = DB::table('ra_growth_agreements')->first();
        $this->assertSame('awaiting_billing', $a->status); // no platform card billing configured: honest state
        // Price changes after review are caught; accepted agreements keep their snapshot.
        $this->offer(['service_key' => 'social', 'mode' => 'human', 'price' => '199']);
        $this->actingAs($this->ownerA)->post('/pos/growth/accept', ['selection' => ['social' => 'human'], 'hash' => $hash, 'key' => 'grow-test-2', 'agree' => 1])->assertSessionHasErrors('selection');
        $this->assertSame(14900, json_decode(DB::table('ra_growth_agreements')->first()->lines, true)[0]['price_pence']);
        // Another shop cannot reuse or see the agreement.
        $hashB = RaGrowthCentre::hash(app(RaGrowthCentre::class)->quote($this->shopB, ['social' => 'human']));
        $this->actingAs($this->ownerB)->post('/pos/growth/accept', ['hash' => $hashB] + $payload)->assertStatus(409);
        $this->actingAs($this->ownerB)->get('/pos/growth')->assertDontSee('£149.00');
    }

    public function test_card_checkout_webhook_and_one_crm_record(): void
    {
        $this->enable('social');
        $this->offer(['service_key' => 'social', 'mode' => 'ai', 'price' => '79']);
        config(['services.crm.url' => 'https://crm.example.test', 'services.crm.installation' => 'pos-a', 'services.crm.secret' => 'x-secret-0123456789']);
        Http::fake(['crm.example.test/*' => Http::response(['data' => ['reference' => 'T-000777']], 201)]);
        $captured = [];
        RaPlatformStore::$stripeFactory = function () use (&$captured) {
            return new class($captured) {
                public object $checkout;
                public function __construct(array &$cap) { $this->checkout = new class($cap) { public object $sessions; public function __construct(array &$cap) { $this->sessions = new class($cap) {
                    private array $cap; public function __construct(array &$cap) { $this->cap = &$cap; }
                    public function create(array $p, array $o = []) { $this->cap[] = [$p, $o]; return (object) ['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.test/cs_test_1']; } }; } }; }
            };
        };
        try {
            $hash = RaGrowthCentre::hash(app(RaGrowthCentre::class)->quote($this->shopA, ['social' => 'ai']));
            $payload = ['selection' => ['social' => 'ai'], 'hash' => $hash, 'key' => 'grow-pay-1', 'agree' => 1];
            $this->actingAs($this->ownerA)->post('/pos/growth/accept', $payload)->assertRedirect('https://checkout.stripe.test/cs_test_1');
            $this->assertSame('subscription', $captured[0][0]['mode']);
            $this->assertSame('month', $captured[0][0]['line_items'][0]['price_data']['recurring']['interval']);
            $this->assertSame(7900, $captured[0][0]['line_items'][0]['price_data']['unit_amount']);
            $this->assertSame('grow-pay-1', $captured[0][1]['idempotency_key']);
            $a = DB::table('ra_growth_agreements')->first();
            $this->assertSame('pending_payment', $a->status);
            $this->assertSame('sent', $a->crm_status);
            $this->assertSame('T-000777', $a->crm_ref);
            Http::assertSent(fn ($r) => str_ends_with($r->url(), '/growth/agreements') && $r->header('Idempotency-Key')[0] === 'grow-pay-1');
            // Verified webhook activates once; a duplicate changes nothing.
            $store = app(RaPlatformStore::class);
            $evt = ['id' => 'cs_test_1', 'payment_status' => 'paid', 'subscription' => 'sub_1', 'metadata' => ['ra_growth_agreement_id' => (string) $a->id]];
            $store->handle('checkout.session.completed', $evt);
            $store->handle('checkout.session.completed', $evt);
            $this->assertSame('active', DB::table('ra_growth_agreements')->value('status'));
            $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'growth.paid')->count());
            $store->handle('invoice.payment_failed', ['subscription' => 'sub_1']);
            $this->assertSame('payment_failed', DB::table('ra_growth_agreements')->value('status'));
            $store->handle('invoice.paid', ['subscription' => 'sub_1']);
            $this->assertSame('active', DB::table('ra_growth_agreements')->value('status'));
            $store->handle('customer.subscription.deleted', ['id' => 'sub_1']);
            $this->assertSame('cancelled', DB::table('ra_growth_agreements')->value('status'));
        } finally {
            RaPlatformStore::$stripeFactory = null;
        }
    }

    public function test_marketplace_opens_website_and_marketing_tabs(): void
    {
        $this->enable('website'); $this->enable('social'); $this->enable('support');
        $hub = $this->actingAs($this->ownerA)->get('/pos/marketplace')->assertOk();
        $hub->assertSee('Website Services')->assertSee('Marketing Services')->assertSee('tab=website', false)->assertSee('tab=marketing', false);
        $this->actingAs($this->ownerA)->get('/pos/growth?tab=website')->assertOk()->assertSee('Website development and maintenance')->assertDontSee('Social media management');
        $this->actingAs($this->ownerA)->get('/pos/growth?tab=marketing')->assertOk()->assertSee('Social media management')->assertDontSee('Website development and maintenance');
        $this->actingAs($this->ownerA)->get('/pos/growth')->assertOk()->assertSee('Customer support')->assertSee('Other services');
    }
}
