<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPaymentMethods;
use App\Services\RaServiceQuote;
use App\Services\RaWebsiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Brief S-01…S-11 rows not covered by RaWebsiteSettingsS5Test: booking a non-main
 * branch, closed days, main-branch contact, booking-copy emails (once each, never
 * to the customer, never on replay), disabled methods at submit, waived charges,
 * main-branch changes keeping history, and audit/secret redaction.
 * Two synthetic shops: A (A1 main, A2) and B (B1). No real data.
 */
class RaWebsiteSettingsS5GapsTest extends TestCase
{
    use RefreshDatabase;

    private int $shopA; private int $shopB; private int $a1; private int $a2; private int $b1;
    private User $ownerA;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['mail.default' => 'array']);
        $shop = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "synthetic-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $branch = fn ($shop, $n) => DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => $n, 'city' => 'Testtown', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->shopA = $shop('a'); $this->shopB = $shop('b');
        $this->a1 = $branch($this->shopA, 'Branch A1'); $this->a2 = $branch($this->shopA, 'Branch A2'); $this->b1 = $branch($this->shopB, 'Branch B1');
        DB::table('ra_shops')->where('id', $this->shopA)->update(['main_branch_id' => $this->a1]);
        DB::table('ra_shops')->where('id', $this->shopB)->update(['main_branch_id' => $this->b1]);
        $this->ownerA = User::query()->forceCreate(['name' => 'Owner A', 'email' => 'owner-a@example.test', 'password' => bcrypt('synthetic-pass-a'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shopA]);

        $site = app(RaWebsiteSettings::class);
        // A1 open every day; A2 closed on Tuesday (day 2) and Sunday.
        $site->updateBranch($this->shopA, $this->a1, ['name' => 'Branch A1', 'mobile' => '07000 000001', 'hours' => $this->week([]), 'slot_minutes' => 60, 'slot_capacity' => 1]);
        $site->updateBranch($this->shopA, $this->a2, ['name' => 'Branch A2', 'mobile' => '07000 000002', 'hours' => $this->week([2, 7]), 'slot_minutes' => 60, 'slot_capacity' => 1]);
        $q = app(RaServiceQuote::class);
        $q->saveMethods($this->shopA, ['repair' => ['in_store' => ['enabled' => 1, 'charge_enabled' => 0], 'postal' => ['enabled' => 0]]]);
        $q->saveCharges($this->shopA, ['in_store_repair' => ['price' => '7.50', 'active' => 1], 'postal_repair' => ['price' => '9.99', 'active' => 1]]);
        app(RaPaymentMethods::class)->save($this->shopA, ['methods' => ['pay_at_store' => 1], 'workflow' => ['repair' => ['pay_at_store' => 1]]]);
        Carbon::setTestNow(Carbon::parse('2026-12-07 07:00', 'Europe/London')); // Monday
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function week(array $closed): array
    {
        $h = [];
        foreach (range(1, 7) as $d) $h[$d] = in_array($d, $closed, true) ? ['closed' => 1] : ['opens' => '09:00', 'closes' => '12:00'];
        return $h;
    }

    private function token(int $shop, string $scope): string
    {
        $t = 'ra122_'.substr(str_repeat(bin2hex(random_bytes(24)), 2), 0, 48);
        DB::table('ra_api_clients')->insert(['ra_shop_id' => $shop, 'name' => 'test', 'token_hash' => hash('sha256', $t), 'scope' => $scope, 'created_at' => now(), 'updated_at' => now()]);
        return $t;
    }

    private function book(string $token, string $id, array $extra = [])
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson('/api/v1/bookings', array_merge([
            'external_booking_id' => $id, 'branch_id' => $this->a2, 'customer_name' => 'Test Customer', 'customer_phone' => '07000000000',
            'customer_email' => 'customer@example.test', 'device_brand' => 'Generic', 'device_model' => 'Model 1', 'issue' => 'Screen cracked after a drop',
            'service_method' => 'in_store', 'appointment_at' => '2026-12-07T10:00:00+00:00', 'payment_method' => 'pay_at_store',
        ], $extra));
    }

    /** @return list<array{to:string,subject:string}> */
    private function sentMail(): array
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => [
            'to' => $m->getOriginalMessage()->getTo()[0]->getAddress(),
            'subject' => $m->getOriginalMessage()->getSubject(),
        ])->values()->all();
    }

    // S-03 / S-11: a non-main branch is booked and kept; the main branch stays the public contact
    public function test_booking_a_non_main_branch_keeps_main_contact(): void
    {
        $w = $this->token($this->shopA, 'bookings:write');
        $this->book($w, 'ext-a2')->assertCreated();
        $bk = DB::table('ra_public_repair_requests')->where('ra_shop_id', $this->shopA)->first();
        $this->assertSame($this->a2, (int) $bk->ra_branch_id);
        $this->assertSame(0, (int) $bk->fee_pence); // in-store charge switched off (waived)
        $this->assertSame('due', $bk->payment_state);

        $site = app(RaWebsiteSettings::class)->publicSite($this->shopA);
        $this->assertSame($this->a1, $site['main_branch']['id']);
        // Changing A1's phone changes the public default contact; the A2 booking is untouched.
        app(RaWebsiteSettings::class)->updateBranch($this->shopA, $this->a1, ['name' => 'Branch A1', 'mobile' => '07000 999999', 'hours' => $this->week([])]);
        $site = app(RaWebsiteSettings::class)->publicSite($this->shopA);
        $this->assertStringContainsString('07000 999999', json_encode($site['main_branch']));
        $this->assertSame($this->a2, (int) DB::table('ra_public_repair_requests')->find($bk->id)->ra_branch_id);
    }

    // S-03: closed day at the chosen branch is refused; another shop's branch is refused
    public function test_closed_day_and_foreign_branch_are_refused(): void
    {
        $w = $this->token($this->shopA, 'bookings:write');
        $this->book($w, 'ext-tue', ['appointment_at' => '2026-12-08T10:00:00+00:00'])->assertStatus(422); // A2 closed Tuesday
        $this->book($w, 'ext-a1-tue', ['branch_id' => $this->a1, 'appointment_at' => '2026-12-08T10:00:00+00:00'])->assertCreated();
        $this->assertNotSame(201, $this->book($w, 'ext-b1', ['branch_id' => $this->b1])->status());
        $this->assertSame(0, DB::table('ra_public_repair_requests')->where('ra_branch_id', $this->b1)->count());
    }

    // S-09: a switched-off method is rejected when the booking is submitted
    public function test_disabled_method_is_rejected_at_submit(): void
    {
        $w = $this->token($this->shopA, 'bookings:write');
        $this->book($w, 'ext-postal', ['service_method' => 'postal', 'appointment_at' => null])->assertStatus(422);
        $this->assertSame(0, DB::table('ra_public_repair_requests')->count());
    }

    // S-05: one copy per intended recipient, branch override first, never to the customer, never again on replay
    public function test_booking_copies_go_once_to_each_recipient(): void
    {
        config(['ra_website.booking_copies_enabled' => true]);
        $site = app(RaWebsiteSettings::class);
        $site->saveRecipients($this->shopA, null, ['shop@example.test']);
        $site->saveRecipients($this->shopA, $this->a2, ['a2-desk@example.test', 'A2-Desk@example.test', 'customer@example.test', 'manager@example.test']);
        $site->saveRecipients($this->shopB, null, ['other-shop@example.test']);
        $w = $this->token($this->shopA, 'bookings:write');

        $this->book($w, 'ext-copy')->assertCreated();
        $this->book($w, 'ext-copy')->assertOk()->assertJsonPath('meta.replayed', true);

        $sent = $this->sentMail();
        $this->assertSame(['a2-desk@example.test', 'manager@example.test'], array_column($sent, 'to'));
        $this->assertStringContainsString('Branch A2', $sent[0]['subject']);
        $this->assertSame(2, DB::table('ra_booking_copy_deliveries')->where('state', 'sent')->count());

        // A1 has no override: falls back to the shop list.
        $this->book($w, 'ext-copy-a1', ['branch_id' => $this->a1])->assertCreated();
        $all = $this->sentMail();
        $this->assertSame('shop@example.test', $all[array_key_last($all)]['to'] ?? null);
        $this->assertNotContains('other-shop@example.test', array_column($this->sentMail(), 'to'));
    }

    public function test_booking_copies_are_off_unless_enabled(): void
    {
        config(['ra_website.booking_copies_enabled' => false]);
        app(RaWebsiteSettings::class)->saveRecipients($this->shopA, null, ['shop@example.test']);
        $this->book($this->token($this->shopA, 'bookings:write'), 'ext-off')->assertCreated();
        $this->assertSame([], $this->sentMail());
    }

    public function test_a_failing_mail_transport_never_blocks_the_booking(): void
    {
        config(['ra_website.booking_copies_enabled' => true, 'mail.default' => 'failing', 'mail.mailers.failing' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);
        app(RaWebsiteSettings::class)->saveRecipients($this->shopA, null, ['shop@example.test']);
        $this->book($this->token($this->shopA, 'bookings:write'), 'ext-fail', ['branch_id' => $this->a1])->assertCreated();
        $this->assertSame('failed', DB::table('ra_booking_copy_deliveries')->value('state'));
    }

    // S-04: changing the main branch keeps earlier bookings on their own branch
    public function test_main_change_keeps_booking_history(): void
    {
        $w = $this->token($this->shopA, 'bookings:write');
        $this->book($w, 'ext-hist', ['branch_id' => $this->a1])->assertCreated();
        app(RaWebsiteSettings::class)->setMain($this->shopA, $this->a2);
        $this->assertSame($this->a1, (int) DB::table('ra_public_repair_requests')->value('ra_branch_id'));
        $this->assertSame($this->a2, (int) DB::table('ra_shops')->where('id', $this->shopA)->value('main_branch_id'));
        // A later branch never silently replaces the main branch.
        app(RaWebsiteSettings::class)->createBranch($this->shopA, ['name' => 'Branch A3', 'hours' => $this->week([])]);
        $this->assertSame($this->a2, (int) DB::table('ra_shops')->where('id', $this->shopA)->value('main_branch_id'));
    }

    // Audit evidence: actor and shop recorded; secrets never stored in audit details
    public function test_settings_changes_are_audited_without_secrets(): void
    {
        config(['ra_stripe.checkout_enabled' => true, 'ra_financial.actions_enabled' => true, 'ra_stripe.mode' => 'test']);
        DB::table('ra_stripe_settings')->insert(['ra_shop_id' => $this->shopA, 'mode' => 'test', 'publishable_key' => 'pk_test_synthetic', 'secret_key_encrypted' => Crypt::encryptString('sk_test_synthetic'),
            'webhook_secret_encrypted' => Crypt::encryptString('whsec_synthetic'), 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->ownerA)->post('/pos/website/settings/payments', ['methods' => ['card' => 1, 'pay_at_store' => 1], 'workflow' => ['repair' => ['card' => 1]], 'klarna_secret_key' => 'sk_test_klarnaauditsecret'])->assertSessionHasNoErrors();
        $this->actingAs($this->ownerA)->post('/pos/website/settings/site', ['name' => 'Synthetic A Repairs', 'recipients' => 'ops@example.test'])->assertSessionHasNoErrors();
        $rows = DB::table('ra_audit_logs')->where('ra_shop_id', $this->shopA)->get();
        $actions = $rows->pluck('action')->all();
        $this->assertContains('website.payment_methods_saved', $actions);
        $this->assertContains('website.site_settings_saved', $actions);
        $this->assertTrue($rows->where('action', 'website.site_settings_saved')->every(fn ($r) => (int) $r->actor_id === $this->ownerA->id));
        $this->assertStringNotContainsString('klarnaauditsecret', $rows->pluck('details')->implode(' '));
        $this->assertStringNotContainsString('sk_test_synthetic', $rows->pluck('details')->implode(' '));
    }
    // Storefront path: same service, same once-per-recipient guarantee on resubmission
    public function test_storefront_copies_are_sent_once_per_request(): void
    {
        config(['ra_website.booking_copies_enabled' => true]);
        app(RaWebsiteSettings::class)->saveRecipients($this->shopA, $this->a1, ['a1-desk@example.test']);
        $copies = app(\App\Services\RaBookingCopies::class);
        $send = fn () => $copies->send($this->shopA, $this->a1, 'storefront', 41, 'REP-SYNTH', 'repair', 'customer@example.test', ['Total' => '£0.00']);
        $this->assertSame(1, $send());
        $this->assertSame(0, $send());
        // The same numeric id from another source is a different booking.
        $this->assertSame(1, $copies->send($this->shopA, $this->a1, 'api', 41, 'RA-SYNTH', 'repair', null, []));
        $this->assertCount(2, $this->sentMail());
    }

    public function test_booking_copy_migration_rolls_back(): void
    {
        $m = require database_path('migrations/2026_12_08_120000_create_ra_booking_copy_deliveries.php');
        $m->down();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('ra_booking_copy_deliveries'));
        config(['ra_website.booking_copies_enabled' => true]);
        $this->assertSame(0, app(\App\Services\RaBookingCopies::class)->send($this->shopA, null, 'api', 1, 'X', 'repair', null, []));
        $m->up();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('ra_booking_copy_deliveries'));
    }
    // Stock requests: a warehouse never appears on, or takes bookings from, the public website
    public function test_warehouse_is_hidden_from_public_site_and_bookings(): void
    {
        DB::table('ra_branches')->where('id', $this->a2)->update(['is_warehouse' => true]);
        $ids = array_column(app(RaWebsiteSettings::class)->publicSite($this->shopA)['branches'] ?? [], 'id');
        $this->assertContains($this->a1, $ids);
        $this->assertNotContains($this->a2, $ids);
        \App\Support\StorefrontTenant::use($this->shopA);
        $this->assertNotContains($this->a2, \App\Support\StorefrontTenant::branches()->pluck('id')->map(fn ($v) => (int) $v)->all());
        \App\Support\StorefrontTenant::reset();
        $this->book($this->token($this->shopA, 'bookings:write'), 'ext-wh')->assertForbidden();
        $this->assertSame(0, DB::table('ra_public_repair_requests')->count());
        $this->book($this->token($this->shopA, 'bookings:write'), 'ext-a1-ok', ['branch_id' => $this->a1])->assertCreated();
    }
}
