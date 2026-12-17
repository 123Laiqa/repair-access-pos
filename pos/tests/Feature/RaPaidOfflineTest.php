<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPaidOffline;
use App\Services\RaSubscriptions;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Paid offline customers (owner's request, 17 Dec 2026): a domain listed in Super Admin signs up without the online
 * card step, and a shop with Paid offline on is never charged automatically. Synthetic data only.
 */
class RaPaidOfflineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-01-01 09:00', 'Europe/London'));
        config(['ra_trial.enabled' => true, 'ra_trial.show_test_links' => true, 'ra_trial.mailer' => 'array', 'ra_trial.gateway' => 'simulated',
            'ra_trial.schedule' => 'advance_v2', 'ra_trial.billing_enabled' => true, 'mail.mailers.array' => ['transport' => 'array']]);
        $this->admin = User::query()->forceCreate(['name' => 'Admin', 'email' => 'admin-'.Str::random(6).'@example.test', 'password' => bcrypt('x-synthetic'),
            'ra_role' => 'super_admin', 'ra_status' => 'active']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function startSignup(string $email, string $slug, ?string $domain): string
    {
        $this->post('/start-trial', ['shop_name' => 'Synthetic '.$slug, 'slug' => $slug, 'business_mode' => 'retail', 'owner_name' => 'Sam Sample',
            'email' => $email, 'phone' => '07000 000000', 'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password',
            'terms' => '1'] + ($domain ? ['domain' => $domain] : []))->assertRedirect(route('ra.trial.sent'));
        preg_match('~/start-trial/verify/([A-Za-z0-9]{48})~', $this->get(route('ra.trial.sent'))->getContent(), $m);
        $this->assertNotEmpty($m);
        return '/start-trial/verify/'.$m[1];
    }

    private function plan(string $email): ?object
    {
        $shop = DB::table('ra_trial_signups')->where('email', $email)->value('ra_shop_id');
        return $shop ? DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->first() : null;
    }

    private function cardPlanShop(string $name): int
    {
        $shop = DB::table('ra_shops')->insertGetId(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => 'x@example.test', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_shop_plans')->insert(RaSubscriptions::planColumns(CarbonImmutable::parse('2027-01-01', 'Europe/London')) + [
            'ra_shop_id' => $shop, 'plan' => 'pos_monthly', 'status' => 'trialing', 'monthly_pence' => 2000, 'trial_ends_on' => '2027-01-30',
            'first_charge_on' => '2027-01-08', 'payment_gateway' => 'simulated', 'payment_mode' => 'simulated', 'payment_method_ref' => 'pm_sim_x',
            'payment_method_label' => 'Test card', 'terms_version' => '2026-12-14', 'created_at' => now(), 'updated_at' => now()]);
        return $shop;
    }

    public function test_pilot_domain_is_listed_and_signs_up_without_the_card_step(): void
    {
        $this->assertTrue(DB::table(RaPaidOffline::TABLE)->where('domain', 'sptmanchester.co.uk')->where('enabled', true)->exists());

        $verify = $this->startSignup('owner@sptmanchester.example.test', 'spt-manchester', 'https://www.SPTManchester.co.uk/');
        $this->get($verify)->assertRedirect(route('ra.trial.welcome'));
        $this->assertAuthenticated();

        $s = DB::table('ra_trial_signups')->where('email', 'owner@sptmanchester.example.test')->first();
        $this->assertSame('provisioned', $s->status);
        $this->assertSame('offline', $s->payment_gateway);
        $this->assertNull($s->payment_ref, 'no card session was started');
        $plan = $this->plan($s->email);
        $this->assertTrue((bool) $plan->paid_offline);
        $this->assertSame('offline', $plan->payment_mode);
        $this->assertNull($plan->payment_method_ref);
        $this->get(route('ra.trial.welcome'))->assertOk()->assertSee('id="welcome-paid-offline"', false)->assertDontSee('First payment');
        $this->get(route('ra.subscriptions.index'))->assertOk()->assertSee('id="sub-paid-offline"', false);

        $entry = DB::table(RaPaidOffline::TABLE)->where('domain', 'sptmanchester.co.uk')->first();
        $this->assertSame((int) $s->ra_shop_id, (int) $entry->ra_shop_id, 'the listing is used up by this shop');
        $this->assertNotNull($entry->used_at);

        // Never collected automatically: not on day 8, not at renewal.
        foreach (['2027-01-08', '2027-02-20', '2027-03-20'] as $day) {
            $this->assertSame([], app(RaSubscriptions::class)->due(CarbonImmutable::parse($day, 'Europe/London')));
            $this->assertSame([], app(\App\Services\RaTrialBilling::class)->due(CarbonImmutable::parse($day, 'Europe/London')));
        }
        Carbon::setTestNow(Carbon::parse('2027-01-08 10:30', 'Europe/London'));
        $this->artisan('ra:trial-billing')->assertSuccessful();
        $this->assertSame(0, DB::table('ra_shop_plan_charges')->where('ra_shop_id', $s->ra_shop_id)->count());
    }

    public function test_a_listing_lets_one_shop_through_and_others_use_the_card_step(): void
    {
        $this->get($this->startSignup('first@sptmanchester.example.test', 'spt-one', 'sptmanchester.co.uk'))->assertRedirect(route('ra.trial.welcome'));
        $this->post('/logout');
        auth()->logout();

        $verify = $this->startSignup('second@example.test', 'spt-two', 'sptmanchester.co.uk');
        $id = DB::table('ra_trial_signups')->where('email', 'second@example.test')->value('public_id');
        $this->get($verify)->assertRedirect(route('ra.trial.payment', ['signup' => $id]));
        $this->get(route('ra.trial.payment', ['signup' => $id]))->assertOk()->assertSee('name="charge_terms"', false);
        $this->assertSame('verified', DB::table('ra_trial_signups')->where('public_id', $id)->value('status'));
    }

    public function test_unlisted_switched_off_or_wrong_email_signups_use_the_card_step(): void
    {
        $this->actingAs($this->admin)->post(route('ra.admin.billing.offline.add'), ['domain' => 'offline-shop.co.uk', 'email' => 'Owner@Offline-Shop.example.test'])
            ->assertRedirect(route('ra.admin.billing.offline'));
        $off = DB::table(RaPaidOffline::TABLE)->where('domain', 'offline-shop.co.uk')->first();
        auth()->logout();

        foreach ([['someone@example.test', 'unlisted-shop', 'unlisted-shop.co.uk'], ['intruder@example.test', 'intruder-shop', 'offline-shop.co.uk'],
                  ['nodomain@example.test', 'nodomain-shop', null]] as [$email, $slug, $domain]) {
            $verify = $this->startSignup($email, $slug, $domain);
            $id = DB::table('ra_trial_signups')->where('email', $email)->value('public_id');
            $this->get($verify)->assertRedirect(route('ra.trial.payment', ['signup' => $id]));
        }
        $this->assertNull(DB::table(RaPaidOffline::TABLE)->where('id', $off->id)->value('ra_shop_id'));

        // Switched off in Super Admin: even the right email goes to the card step.
        $this->actingAs($this->admin)->post(route('ra.admin.billing.offline.entry', $off->id), ['enabled' => '0'])->assertRedirect();
        auth()->logout();
        $verify = $this->startSignup('owner@offline-shop.example.test', 'offline-shop', 'offline-shop.co.uk');
        $id = DB::table('ra_trial_signups')->where('email', 'owner@offline-shop.example.test')->value('public_id');
        $this->get($verify)->assertRedirect(route('ra.trial.payment', ['signup' => $id]));

        // Switched back on: the payment page lets the matching owner through.
        $this->actingAs($this->admin)->post(route('ra.admin.billing.offline.entry', $off->id), ['enabled' => '1'])->assertRedirect();
        auth()->logout();
        $this->get(route('ra.trial.payment', ['signup' => $id]))->assertRedirect(route('ra.trial.welcome'));
        $this->assertTrue((bool) $this->plan('owner@offline-shop.example.test')->paid_offline);
    }

    public function test_only_super_admin_manages_paid_offline_and_it_stops_and_restarts_billing_for_a_shop(): void
    {
        $shop = $this->cardPlanShop('Card Shop');
        $owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner-'.Str::random(6).'@example.test', 'password' => bcrypt('x-synthetic'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->actingAs($owner)->get(route('ra.admin.billing.offline'))->assertForbidden();
        $this->actingAs($owner)->post(route('ra.admin.billing.offline.shop'), ['shop' => $shop, 'enabled' => '1'])->assertForbidden();
        $this->actingAs($owner)->post(route('ra.admin.billing.offline.add'), ['domain' => 'x.co.uk'])->assertForbidden();

        $day8 = CarbonImmutable::parse('2027-01-08', 'Europe/London');
        $this->assertCount(1, app(RaSubscriptions::class)->due($day8));

        $this->actingAs($this->admin)->get(route('ra.admin.billing'))->assertOk()->assertSee('id="paid-offline-link"', false);
        $this->actingAs($this->admin)->get(route('ra.admin.billing.offline'))->assertOk()->assertSee('sptmanchester.co.uk')->assertSee('Card Shop');
        $this->actingAs($this->admin)->post(route('ra.admin.billing.offline.shop'), ['shop' => $shop, 'enabled' => '1'])->assertRedirect(route('ra.admin.billing.offline'));
        $this->assertTrue((bool) DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->value('paid_offline'));
        $this->assertSame([], app(RaSubscriptions::class)->due($day8));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'paid_offline.on')->where('ra_shop_id', $shop)->exists());

        $entry = DB::table(RaPaidOffline::TABLE)->where('ra_shop_id', $shop)->value('id');
        $this->actingAs($this->admin)->get(route('ra.admin.billing.offline'))->assertOk()->assertSee('Turn off');
        $this->actingAs($this->admin)->post(route('ra.admin.billing.offline.entry', $entry), ['enabled' => '0'])->assertRedirect();
        $this->assertFalse((bool) DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->value('paid_offline'));
        $this->assertCount(1, app(RaSubscriptions::class)->due($day8));

        // Bad input is refused and changes nothing.
        $this->actingAs($this->admin)->post(route('ra.admin.billing.offline.add'), ['domain' => 'demo.sptmanchester.co.uk'])->assertSessionHasErrors('domain');
        $this->actingAs($this->admin)->post(route('ra.admin.billing.offline.add'), ['domain' => 'sptmanchester.co.uk'])->assertSessionHasErrors('domain');
        $this->actingAs($this->admin)->post(route('ra.admin.billing.offline.shop'), ['shop' => 999999, 'enabled' => '1'])->assertNotFound();
    }
}
