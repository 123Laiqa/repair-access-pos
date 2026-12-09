<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaWebsiteRenewal;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Q-WEB-3: 14-day grace after a failed website renewal, then a neutral page on the public website only. */
class RaWebsiteRenewalTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaShop $other; private User $owner; private User $manager; private User $cashier; private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_website_renewal.enforce' => true]);
        RaWebsiteRenewal::flush();
        $this->travelTo('2027-03-01 10:00:00');
        $this->shop = RaShop::create(['name' => 'Renew Shop', 'slug' => 'renew-shop', 'contact_email' => 'renew@example.test', 'status' => 'approved']);
        $this->other = RaShop::create(['name' => 'Other Shop', 'slug' => 'renew-other', 'contact_email' => 'other@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        RaBranch::create(['ra_shop_id' => $this->other->id, 'name' => 'Market', 'is_active' => true]);
        $mk = fn ($e, $shop, $role) => User::create(['name' => $e, 'email' => "$e@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
        $this->owner = $mk('renew-owner', $this->shop->id, 'owner');
        $this->manager = $mk('renew-manager', $this->shop->id, 'manager');
        $this->cashier = $mk('renew-cashier', $this->shop->id, 'cashier');
        $this->staff = $mk('renew-staff', null, 'super_admin');
    }

    private function apiKey(int $shop): string
    {
        $token = 'ra122_' . rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
        DB::table('ra_api_clients')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => null, 'name' => 'Renewal test', 'token_hash' => hash('sha256', $token), 'scope' => 'branches:read', 'created_at' => now(), 'updated_at' => now()]);
        return $token;
    }

    private function record(string $outcome, array $extra = [], ?int $shop = null)
    {
        return $this->actingAs($this->staff)->post(route('ra.admin.website_renewals.record', $shop ?? $this->shop->id),
            $extra + ['outcome' => $outcome, 'note' => 'Synthetic test reference']);
    }

    private function storefrontServes(int $shop): bool
    {
        try {
            StorefrontTenant::use($shop);
            return true;
        } catch (HttpResponseException $e) {
            $this->assertSame(503, $e->getResponse()->getStatusCode());
            $this->assertStringContainsString('Temporarily unavailable', $e->getResponse()->getContent());
            $this->assertStringNotContainsString('payment', strtolower($e->getResponse()->getContent()));
            return false;
        } finally {
            StorefrontTenant::reset();
            RaWebsiteRenewal::flush();
        }
    }

    public function test_shops_without_a_subscription_are_never_affected(): void
    {
        $this->assertSame('none', app(RaWebsiteRenewal::class)->status($this->shop->id));
        $this->assertTrue($this->storefrontServes($this->shop->id));
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->apiKey($this->shop->id)])->getJson('/api/v1/branches')->assertOk();
    }

    public function test_failed_renewal_gives_fourteen_days_then_only_the_website_goes_offline(): void
    {
        $token = $this->apiKey($this->shop->id);
        $this->record('failed')->assertSessionHasNoErrors();
        $row = app(RaWebsiteRenewal::class)->row($this->shop->id);
        $this->assertSame('past_due', $row->status);
        $this->assertSame('2027-03-15 10:00:00', (string) $row->grace_ends_at);
        // grace: website still online; owner and manager warned; cashier not
        $this->assertTrue($this->storefrontServes($this->shop->id));
        $this->withHeaders(['Authorization' => 'Bearer ' . $token])->getJson('/api/v1/branches')->assertOk();
        $this->flushHeaders();
        $this->actingAs($this->owner)->followingRedirects()->get(route('ra.home'))->assertOk()->assertSee('Your website renewal payment did not go through')->assertSee('Monday 15 March')->assertSee('Your POS keeps working');
        $this->actingAs($this->manager)->followingRedirects()->get(route('ra.home'))->assertOk()->assertSee('Your website renewal payment did not go through');
        $this->actingAs($this->cashier)->followingRedirects()->get(route('ra.home'))->assertOk()->assertDontSee('Your website renewal payment');

        // one minute before the end of grace: still online
        $this->travelTo('2027-03-15 09:59:00');
        RaWebsiteRenewal::flush();
        $this->assertTrue($this->storefrontServes($this->shop->id));
        // grace over: neutral page on the public website, API keys answer 503
        $this->travelTo('2027-03-15 10:00:00');
        RaWebsiteRenewal::flush();
        $this->assertFalse($this->storefrontServes($this->shop->id));
        $this->withHeaders(['Authorization' => 'Bearer ' . $token])->getJson('/api/v1/branches')->assertStatus(503)->assertExactJson(['message' => 'Service unavailable.']);
        $this->assertSame(1, DB::table('ra_website_subscription_events')->where('to_status', 'suspended')->where('source', 'system')->count());
        // the POS keeps working for everyone in the shop
        $this->flushHeaders();
        foreach ([$this->owner, $this->manager, $this->cashier] as $u) {
            $this->actingAs($u)->followingRedirects()->get(route('ra.home'))->assertOk();
        }
        $this->actingAs($this->owner)->followingRedirects()->get(route('ra.home'))->assertSee('Temporarily unavailable');
        // another shop is unaffected
        $this->assertTrue($this->storefrontServes($this->other->id));
        $this->withHeaders(['Authorization' => 'Bearer ' . $this->apiKey($this->other->id)])->getJson('/api/v1/branches')->assertOk();
    }

    public function test_payment_restores_the_website_at_once(): void
    {
        $this->record('failed');
        $this->travel(15)->days();
        RaWebsiteRenewal::flush();
        $this->assertFalse($this->storefrontServes($this->shop->id));
        $this->record('paid', ['paid_until' => now()->addMonth()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('active', app(RaWebsiteRenewal::class)->status($this->shop->id));
        $this->assertTrue($this->storefrontServes($this->shop->id));
        $this->actingAs($this->owner)->followingRedirects()->get(route('ra.home'))->assertDontSee('Temporarily unavailable');
        $this->assertSame(['website_renewal.failed', 'website_renewal.paid'], DB::table('ra_audit_logs')->where('action', 'like', 'website_renewal.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_grace_is_never_restarted_and_provider_events_are_idempotent(): void
    {
        $svc = app(RaWebsiteRenewal::class);
        $svc->paymentFailed($this->shop->id, 'provider', null, 'evt_synthetic_1');
        $this->travel(10)->days();
        $svc->paymentFailed($this->shop->id, 'provider', null, 'evt_synthetic_2');   // a second failure does not extend grace
        $svc->paymentFailed($this->shop->id, 'provider', null, 'evt_synthetic_1');   // a repeat is ignored
        $this->assertSame('2027-03-15 10:00:00', (string) $svc->row($this->shop->id)->grace_ends_at);
        $this->assertSame(1, DB::table('ra_website_subscription_events')->count());
        $svc->paymentRecorded($this->shop->id, 'provider', null, 'evt_synthetic_3', '2027-04-11');
        $svc->paymentRecorded($this->shop->id, 'provider', null, 'evt_synthetic_3');
        $this->assertSame(2, DB::table('ra_website_subscription_events')->count());
        $this->assertSame('active', $svc->status($this->shop->id));
    }

    public function test_enforcement_off_records_state_but_keeps_websites_online(): void
    {
        config(['ra_website_renewal.enforce' => false]);
        $this->record('failed');
        $this->travel(20)->days();
        RaWebsiteRenewal::flush();
        $this->assertSame('suspended', app(RaWebsiteRenewal::class)->status($this->shop->id));
        $this->assertTrue($this->storefrontServes($this->shop->id));
        $this->actingAs($this->staff)->get(route('ra.admin.website_renewals'))->assertOk()->assertSee('Enforcement is off on this server');
    }

    public function test_only_super_admin_can_record_and_input_is_checked(): void
    {
        $this->actingAs($this->owner)->get(route('ra.admin.website_renewals'))->assertForbidden();
        $this->actingAs($this->owner)->post(route('ra.admin.website_renewals.record', $this->shop->id), ['outcome' => 'paid', 'paid_until' => '2027-04-01', 'note' => 'Self service'])->assertForbidden();
        $this->record('paid')->assertSessionHasErrors('paid_until');
        $this->record('failed', ['note' => 'x'])->assertSessionHasErrors('note');
        $this->record('paid', ['paid_until' => '2027-02-01'])->assertSessionHasErrors('paid_until');
        $this->record('failed', [], 999999)->assertSessionHasErrors('shop');
        $this->assertSame(0, DB::table('ra_website_subscriptions')->count());
        $this->actingAs($this->staff)->get(route('ra.admin.website_renewals'))->assertOk()->assertSee('Renew Shop')->assertSee('No website subscription');
    }

    public function test_migration_rolls_back_cleanly(): void
    {
        $m = require database_path('migrations/2026_12_10_070000_create_ra_website_subscriptions.php');
        $m->down();
        $this->assertFalse(RaWebsiteRenewal::installed());
        $this->assertFalse(RaWebsiteRenewal::websiteOffline($this->shop->id));
        $this->assertTrue($this->storefrontServes($this->shop->id));
        $this->actingAs($this->owner)->followingRedirects()->get(route('ra.home'))->assertOk();
        $m->up();
        $this->assertTrue(RaWebsiteRenewal::installed());
    }
}
