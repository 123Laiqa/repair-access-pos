<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaCustomerErasure;
use App\Services\RaCustomerLinks;
use App\Services\RaSms;
use App\Services\RepairPay\FakeRepairPayGateway;
use App\Services\Sms\FakeSmsProvider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RaCustomerCommsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $branch;
    private int $customer;
    private int $repair;
    private User $owner;
    private User $cashier;
    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Europe/London'));
        FakeSmsProvider::$sent = [];
        FakeSmsProvider::$fail = false;
        FakeRepairPayGateway::$paid = [];
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix Phones', 'slug' => 'fix-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'city' => 'Leeds', 'phone' => '0113 000 0000', 'is_active' => 1] + $now);
        $mk = fn ($role, $email, $shop = null) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop ?? $this->shop]);
        $this->owner = $mk('owner', 'owner@fix.test');
        $this->cashier = $mk('cashier', 'cashier@fix.test');
        $this->technician = $mk('technician', 'tech@fix.test');
        foreach ([$this->cashier, $this->technician] as $u) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $u->id] + $now);
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sam Sample', 'phone' => '07700 900123', 'email' => 'sam@example.test', 'notes' => 'Prefers mornings'] + $now);
        $this->repair = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_customer_id' => $this->customer,
            'created_by' => $this->owner->id, 'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'imei_serial' => '356938035643809', 'fault' => 'Cracked screen',
            'notes' => 'Back glass chipped', 'status' => 'pending'] + $now);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $this->repair, 'user_id' => $this->owner->id, 'old_status' => null, 'new_status' => 'pending'] + $now);
    }

    private function on(): void
    {
        config(['ra_customer_comms.links_enabled' => true, 'ra_customer_comms.sms_enabled' => true, 'ra_customer_comms.pay_links_enabled' => true,
            'ra_customer_comms.erasure_enabled' => true]);
    }

    private function moveTo(string $to): void
    {
        $from = DB::table('ra_repairs')->where('id', $this->repair)->value('status');
        DB::table('ra_repairs')->where('id', $this->repair)->update(['status' => $to]);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $this->repair, 'user_id' => $this->owner->id, 'old_status' => $from, 'new_status' => $to,
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function quote(int $version = 1, int $pence = 8999, ?string $validUntil = '2026-12-29'): int
    {
        return DB::table('ra_repair_quote_versions')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_repair_id' => $this->repair,
            'version' => $version, 'amount_pence' => $pence, 'description' => 'Screen replacement', 'status' => 'awaiting_decision', 'created_by' => $this->owner->id,
            'valid_until' => $validUntil, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function token(string $url): string
    {
        return basename(parse_url($url, PHP_URL_PATH));
    }

    public function test_everything_is_off_by_default(): void
    {
        $this->assertFalse(RaCustomerLinks::available());
        $this->assertFalse(RaSms::available());
        $this->actingAs($this->owner)->get("/pos/repairs/{$this->repair}/customer-links")->assertOk()
            ->assertSee('Customer links are switched off')->assertSee('Text messages are switched off')->assertSee('Pay-by-link is switched off');
        $this->post("/pos/repairs/{$this->repair}/customer-links/quote")->assertForbidden();
        $this->post("/pos/repairs/{$this->repair}/pay-links", ['purpose' => 'deposit', 'amount' => 20])->assertForbidden();
        $this->get("/pos/customers/{$this->customer}/erase")->assertForbidden();
        $this->get('/pos/sms')->assertForbidden();
        $this->get('/pos/c/track/'.str_repeat('a', 43))->assertNotFound();
        $this->assertSame(0, DB::table('ra_repair_customer_links')->count());
        $this->artisan('ra:repair-status-sms')->assertSuccessful();
    }

    public function test_tracking_page_shows_progress_but_no_personal_details(): void
    {
        $this->on();
        $this->actingAs($this->cashier)->get("/pos/repairs/{$this->repair}/customer-links")->assertOk();
        $url = RaCustomerLinks::trackingUrl(DB::table('ra_repairs')->find($this->repair), $this->owner->id);
        $this->assertSame($url, RaCustomerLinks::trackingUrl(DB::table('ra_repairs')->find($this->repair), $this->owner->id), 'reuses the active link');
        $this->moveTo('in_progress');
        auth()->logout();
        $page = $this->get(parse_url($url, PHP_URL_PATH))->assertOk()->assertHeader('X-Robots-Tag')
            ->assertSee('iPhone 13')->assertSee('RA-R'.$this->repair)->assertSee('High Street');
        foreach (['Sam Sample', '07700', 'sam@example.test', '356938035643809', 'Back glass', 'Prefers mornings'] as $private) $page->assertDontSee($private);
        $this->get('/pos/c/track/'.str_repeat('a', 43))->assertNotFound();
        $this->get('/pos/c/track/short')->assertNotFound();
        $this->travel(91)->days();
        $this->get(parse_url($url, PHP_URL_PATH))->assertNotFound();
    }

    public function test_renewing_the_tracking_link_stops_the_old_one_and_is_for_owner_or_manager(): void
    {
        $this->on();
        $old = RaCustomerLinks::trackingUrl(DB::table('ra_repairs')->find($this->repair), $this->owner->id);
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/customer-links/track/renew")->assertForbidden();
        $this->actingAs($this->owner)->post("/pos/repairs/{$this->repair}/customer-links/track/renew")->assertRedirect();
        $this->get(parse_url($old, PHP_URL_PATH))->assertNotFound();
        $this->technician->refresh();
        $this->actingAs($this->technician)->get("/pos/repairs/{$this->repair}/customer-links")->assertForbidden();
    }

    public function test_other_shops_cannot_reach_the_repair(): void
    {
        $this->on();
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other', 'contact_email' => 'x@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $owner2 = User::query()->forceCreate(['name' => 'Other owner', 'email' => 'o2@other.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $other]);
        $this->actingAs($owner2)->get("/pos/repairs/{$this->repair}/customer-links")->assertNotFound();
        $this->post("/pos/repairs/{$this->repair}/pay-links", ['purpose' => 'deposit', 'amount' => 20])->assertNotFound();
        $this->get("/pos/customers/{$this->customer}/erase")->assertNotFound();
    }

    public function test_customer_approves_quote_by_link(): void
    {
        $this->on();
        $q = $this->quote();
        $this->moveTo('waiting_approval');
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/customer-links/quote")->assertRedirect()->assertSessionHas('quote_url');
        $url = session('quote_url');
        auth()->logout();
        $path = parse_url($url, PHP_URL_PATH);
        $this->get($path)->assertOk()->assertSee('£89.99')->assertSee('Approve');
        $this->post($path, ['decision' => 'approved', 'note' => 'Go ahead'])->assertOk()->assertSee('You approved the quote');
        $v = DB::table('ra_repair_quote_versions')->find($q);
        $this->assertSame(['approved', 'customer_link'], [$v->status, $v->decision_source]);
        $this->assertSame(8999, (int) DB::table('ra_repairs')->where('id', $this->repair)->value('quote_pence'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'repair.quote_link_decision')->exists());
        $this->post($path, ['decision' => 'rejected'])->assertNotFound();
    }

    public function test_expired_and_superseded_quotes_cannot_be_answered(): void
    {
        $this->on();
        $this->quote(1, 5000, '2026-12-20');
        $this->actingAs($this->owner)->post("/pos/repairs/{$this->repair}/customer-links/quote");
        $first = parse_url(session('quote_url'), PHP_URL_PATH);
        $this->quote(2, 6000);
        $this->post($first, ['decision' => 'approved'])->assertOk()->assertSee('already answered or replaced');
        $this->assertSame('awaiting_decision', DB::table('ra_repair_quote_versions')->where('version', 1)->value('status'));

        $this->post("/pos/repairs/{$this->repair}/customer-links/quote");
        $second = parse_url(session('quote_url'), PHP_URL_PATH);
        $this->travelTo(CarbonImmutable::parse('2026-12-30 10:00:00', 'Europe/London'));
        $this->get($second)->assertNotFound();
    }

    public function test_sms_updates_need_consent_credits_and_shop_switch(): void
    {
        $this->on();
        $this->actingAs($this->owner)->post('/pos/sms', ['enabled' => 1, 'repair_updates' => 1, 'include_tracking_link' => 1])->assertRedirect();
        $this->actingAs($this->cashier)->get('/pos/sms')->assertForbidden();
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/sms", ['enabled' => 1])->assertSessionHasErrors('consent');
        $this->post("/pos/repairs/{$this->repair}/sms", ['enabled' => 1, 'consent' => 1])->assertRedirect();
        $this->assertSame('+447700900123', DB::table('ra_sms_preferences')->value('phone_e164'));

        $this->moveTo('in_progress');
        $this->artisan('ra:repair-status-sms')->assertSuccessful();
        $this->assertSame('no_credit', DB::table('ra_sms_outbox')->value('status'));
        $this->assertSame([], FakeSmsProvider::$sent);

        DB::transaction(fn () => RaSms::adjust($this->shop, 10, 'grant', ['actor_id' => $this->owner->id, 'note' => 'test']));
        $this->moveTo('ready');
        $this->artisan('ra:repair-status-sms')->assertSuccessful();
        $this->assertCount(1, FakeSmsProvider::$sent);
        $this->assertSame('+447700900123', FakeSmsProvider::$sent[0]['to']);
        $this->assertStringContainsString('ready to collect', FakeSmsProvider::$sent[0]['body']);
        $this->assertStringContainsString('/pos/c/track/', FakeSmsProvider::$sent[0]['body']);
        $this->assertSame(10 - (int) DB::table('ra_sms_outbox')->where('status', 'sent')->value('segments'), RaSms::balance($this->shop));

        $this->artisan('ra:repair-status-sms')->assertSuccessful();
        $this->assertCount(1, FakeSmsProvider::$sent, 'never sends the same change twice');
    }

    public function test_failed_sms_gives_the_credit_back_and_turning_off_stops_texts(): void
    {
        $this->on();
        DB::table('ra_sms_settings')->insert(['ra_shop_id' => $this->shop, 'enabled' => 1, 'repair_updates' => 1, 'include_tracking_link' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::transaction(fn () => RaSms::adjust($this->shop, 5, 'grant', ['actor_id' => $this->owner->id, 'note' => 'test']));
        $this->actingAs($this->owner)->post("/pos/repairs/{$this->repair}/sms", ['enabled' => 1, 'consent' => 1]);
        FakeSmsProvider::$fail = true;
        $this->moveTo('in_progress');
        $this->artisan('ra:repair-status-sms')->assertExitCode(1);
        $this->assertSame('failed', DB::table('ra_sms_outbox')->value('status'));
        $this->assertSame(5, RaSms::balance($this->shop));
        FakeSmsProvider::$fail = false;

        $this->post("/pos/repairs/{$this->repair}/sms", ['enabled' => 0])->assertRedirect();
        $this->moveTo('ready');
        $this->artisan('ra:repair-status-sms')->assertSuccessful();
        $this->assertSame(1, DB::table('ra_sms_outbox')->count());
    }

    public function test_twilio_provider_posts_with_messaging_service(): void
    {
        config(['ra_customer_comms.sms_provider' => 'twilio', 'ra_customer_comms.twilio.account_sid' => 'AC'.str_repeat('1', 32),
            'ra_customer_comms.twilio.auth_token' => 'test-token-0123456789', 'ra_customer_comms.twilio.messaging_service_sid' => 'MG'.str_repeat('2', 32)]);
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM123'], 201)]);
        $r = RaSms::provider()->send('+447700900123', 'Hello', 'FixPhones');
        $this->assertTrue($r['ok']);
        $this->assertSame('SM123', $r['id']);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/Accounts/AC') && $req['To'] === '+447700900123' && str_starts_with($req['MessagingServiceSid'], 'MG'));

        config(['ra_customer_comms.twilio.auth_token' => '']);
        $this->assertFalse(RaSms::provider()->send('+447700900123', 'Hello', 'FixPhones')['ok']);
        Http::assertSentCount(1);
    }

    public function test_sms_segments_and_uk_numbers(): void
    {
        $this->assertSame('+447700900123', RaSms::e164('07700 900123'));
        $this->assertSame('+447700900123', RaSms::e164('+44 7700 900123'));
        $this->assertNull(RaSms::e164('0113 000 0000'));
        $this->assertNull(RaSms::e164('12345'));
        $this->assertSame(1, RaSms::segments(str_repeat('a', 160)));
        $this->assertSame(2, RaSms::segments(str_repeat('a', 161)));
        $this->assertSame(2, RaSms::segments(str_repeat('é', 10).str_repeat('😀', 35)));
        $this->assertSame(1, RaSms::segments(str_repeat('é', 160)));
        $this->assertSame(2, RaSms::segments(str_repeat('€', 81)));
    }

    public function test_super_admin_grants_credits_and_shop_cannot_go_below_zero(): void
    {
        $this->on();
        $admin = User::query()->forceCreate(['name' => 'Admin', 'email' => 'admin@ra.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($admin)->post('/admin/sms/bundles', ['name' => 'Starter', 'credits' => 500, 'price' => 25])->assertRedirect();
        $bundle = DB::table('ra_sms_bundles')->value('id');
        $this->post('/admin/sms/credits', ['shop_id' => $this->shop, 'bundle_id' => $bundle, 'note' => 'Invoice 1'])->assertRedirect();
        $this->assertSame(500, RaSms::balance($this->shop));
        $this->post('/admin/sms/credits', ['shop_id' => $this->shop, 'credits' => -600, 'note' => 'Mistake'])->assertStatus(409);
        $this->assertSame(500, RaSms::balance($this->shop));
        $this->actingAs($this->owner)->get('/admin/sms')->assertForbidden();
    }

    public function test_pay_link_is_paid_through_the_test_gateway(): void
    {
        $this->on();
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/pay-links", ['purpose' => 'deposit', 'amount' => '20.00', 'description' => 'Deposit'])
            ->assertRedirect()->assertSessionHas('pay_url');
        $path = parse_url(session('pay_url'), PHP_URL_PATH);
        $this->post("/pos/repairs/{$this->repair}/pay-links", ['purpose' => 'deposit', 'amount' => '20.00'])->assertStatus(409);
        auth()->logout();
        $this->get($path)->assertOk()->assertSee('£20.00');
        $start = $this->post($path)->assertRedirect();
        $link = DB::table('ra_repair_pay_links')->first();
        $this->assertSame('paying', $link->status);
        FakeRepairPayGateway::$paid[$link->gateway_session_id] = 2000;
        $this->get($path.'/done')->assertOk()->assertSee('Paid. Thank you.');
        $this->assertSame('paid', DB::table('ra_repair_pay_links')->value('status'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'repair.pay_link_paid')->exists());
    }

    public function test_pay_link_amount_mismatch_goes_to_review_and_cancel_only_while_open(): void
    {
        $this->on();
        $this->actingAs($this->owner)->post("/pos/repairs/{$this->repair}/pay-links", ['purpose' => 'balance', 'amount' => '50']);
        $path = parse_url(session('pay_url'), PHP_URL_PATH);
        $this->post($path);
        $link = DB::table('ra_repair_pay_links')->first();
        FakeRepairPayGateway::$paid[$link->gateway_session_id] = 100;
        $this->post("/pos/repairs/{$this->repair}/pay-links/{$link->id}/check")->assertRedirect();
        $this->assertSame('paying', DB::table('ra_repair_pay_links')->value('status'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'repair.pay_link_amount_mismatch')->exists());
        $this->post("/pos/repairs/{$this->repair}/pay-links/{$link->id}/cancel")->assertStatus(409);

        $this->post("/pos/repairs/{$this->repair}/pay-links", ['purpose' => 'deposit', 'amount' => '0.50'])->assertSessionHasErrors('amount');
        $this->post("/pos/repairs/{$this->repair}/pay-links", ['purpose' => 'deposit', 'amount' => '10']);
        $open = DB::table('ra_repair_pay_links')->where('purpose', 'deposit')->first();
        $this->post("/pos/repairs/{$this->repair}/pay-links/{$open->id}/cancel")->assertRedirect();
        $this->assertSame('cancelled', DB::table('ra_repair_pay_links')->where('id', $open->id)->value('status'));
    }

    public function test_erasure_is_blocked_by_open_repairs_then_removes_personal_data(): void
    {
        $this->on();
        $this->actingAs($this->cashier)->get("/pos/customers/{$this->customer}/erase")->assertForbidden();
        $this->actingAs($this->owner)->get("/pos/customers/{$this->customer}/erase")->assertOk()->assertSee('Can’t erase yet', false);
        $this->post("/pos/customers/{$this->customer}/erase", ['request_reference' => 'Email 12 Dec', 'request_received_on' => '2026-12-12', 'confirm' => 'ERASE'])->assertStatus(409);

        $this->moveTo('collected');
        RaCustomerLinks::trackingUrl(DB::table('ra_repairs')->find($this->repair), $this->owner->id);
        $this->post("/pos/customers/{$this->customer}/erase", ['request_reference' => 'Email 12 Dec', 'request_received_on' => '2026-12-12', 'confirm' => 'erase'])->assertSessionHasErrors('confirm');
        $this->post("/pos/customers/{$this->customer}/erase", ['request_reference' => 'Email 12 Dec', 'request_received_on' => '2026-12-12', 'confirm' => 'ERASE'])->assertRedirect();

        $c = DB::table('ra_customers')->find($this->customer);
        $this->assertSame('Erased customer '.$this->customer, $c->name);
        $this->assertNull($c->phone);
        $this->assertNull($c->email);
        $this->assertNull($c->notes);
        $this->assertNotNull($c->erased_at);
        $r = DB::table('ra_repairs')->find($this->repair);
        $this->assertNull($r->imei_serial);
        $this->assertNull($r->notes);
        $this->assertSame(0, DB::table('ra_repair_customer_links')->whereNull('revoked_at')->count());
        $this->assertSame(1, DB::table('ra_customer_erasures')->count());
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'customer.erased')->exists());
        $this->assertNotEmpty(RaCustomerErasure::preview($this->shop, $this->customer)['blockers'], 'cannot erase twice');
    }

    public function test_buttons_show_only_when_switched_on(): void
    {
        $page = route('ra.repairs.show', ['id' => \App\Support\RaRepairSlug::key($this->repair)]);
        $this->actingAs($this->owner)->get($page)->assertOk()->assertDontSee('Customer links and texts');
        $this->on();
        $this->get($page)->assertOk()->assertSee('Customer links and texts');
    }

    public function test_paypal_is_offered_only_when_switched_on_and_counts_only_a_completed_capture_for_the_right_amount(): void
    {
        $this->on();
        $captured = 0;
        \Illuminate\Support\Facades\Http::fake(function (\Illuminate\Http\Client\Request $r) use (&$captured) {
            if (!str_starts_with($r->url(), 'https://api-m.sandbox.paypal.com/')) return \Illuminate\Support\Facades\Http::response([], 404);
            if (str_ends_with($r->url(), '/v1/oauth2/token')) return $r->hasHeader('Authorization', 'Basic '.base64_encode('client_ABCDEFGHIJKLMNOPQRSTU:secret_ABCDEFGHIJKLMNOPQRSTU'))
                ? \Illuminate\Support\Facades\Http::response(['access_token' => 'A21']) : \Illuminate\Support\Facades\Http::response([], 401);
            if ($r->method() === 'POST' && str_ends_with($r->url(), '/v2/checkout/orders')) return \Illuminate\Support\Facades\Http::response(['id' => 'ORDER1', 'status' => 'PAYER_ACTION_REQUIRED',
                'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1']]], 201);
            $link = DB::table('ra_repair_pay_links')->first();
            if ($r->method() === 'GET' && str_ends_with($r->url(), '/v2/checkout/orders/ORDER1')) return \Illuminate\Support\Facades\Http::response(['id' => 'ORDER1', 'status' => 'APPROVED',
                'purchase_units' => [['custom_id' => (string) $link->id]]]);
            if (str_ends_with($r->url(), '/capture')) { $captured++; return \Illuminate\Support\Facades\Http::response(['id' => 'ORDER1', 'status' => 'COMPLETED',
                'purchase_units' => [['custom_id' => (string) $link->id, 'payments' => ['captures' => [['status' => 'COMPLETED', 'amount' => ['value' => '20.00', 'currency_code' => 'GBP']]]]]]]); }
            return \Illuminate\Support\Facades\Http::response([], 404);
        });
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/pay-links", ['purpose' => 'deposit', 'amount' => '20.00'])->assertSessionHas('pay_url');
        $path = parse_url(session('pay_url'), PHP_URL_PATH);
        // Switch off: no PayPal button, settings page refused.
        $this->actingAs($this->owner)->get('/pos/settings/paypal')->assertForbidden();
        auth()->logout();
        $this->get($path)->assertOk()->assertDontSee('Pay with PayPal');
        $this->post($path, ['method' => 'paypal'])->assertNotFound();
        config(['ra_paypal.enabled' => true]);
        // Owner only; the app is checked with PayPal before saving; not offered until ticked.
        $this->actingAs($this->cashier)->get('/pos/settings/paypal')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/settings/paypal', ['client_id' => 'client_ABCDEFGHIJKLMNOPQRSTU', 'secret' => 'wrongsecret_ABCDEFGHIJKL', 'sandbox' => 1, 'enabled' => 1])->assertSessionHasErrors('paypal');
        $this->actingAs($this->owner)->post('/pos/settings/paypal', ['client_id' => 'client_ABCDEFGHIJKLMNOPQRSTU', 'secret' => 'secret_ABCDEFGHIJKLMNOPQRSTU', 'sandbox' => 1, 'enabled' => 0])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('secret_ABCDEFGHIJKLMNOPQRSTU', (string) DB::table('ra_paypal_settings')->value('secret_encrypted'));
        auth()->logout();
        $this->get($path)->assertDontSee('Pay with PayPal');
        DB::table('ra_paypal_settings')->update(['enabled' => true]);
        $this->get($path)->assertOk()->assertSee('Pay with PayPal');
        $this->post($path, ['method' => 'paypal'])->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=ORDER1');
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v2/checkout/orders') && $r['purchase_units'][0]['amount'] === ['currency_code' => 'GBP', 'value' => '20.00']
            && $r->hasHeader('PayPal-Request-Id'));
        $this->assertSame('paypal', DB::table('ra_repair_pay_links')->value('gateway'));
        $this->get($path.'/done')->assertOk()->assertSee('Paid. Thank you.');
        $this->get($path.'/done')->assertOk();
        $this->assertSame(1, $captured, 'captured once');
        $this->assertSame('paid', DB::table('ra_repair_pay_links')->value('status'));
    }

    public function test_klarna_and_clearpay_are_offered_only_when_switched_on_and_count_only_a_capture_for_the_right_amount(): void
    {
        $this->on();
        $created = ['klarna' => 0, 'clearpay' => 0]; $captures = 0;
        $kAuth = 'Basic '.base64_encode('PK_test_user:klarna-test-password-1');
        $cAuth = 'Basic '.base64_encode('400123:clearpay-test-secret-1');
        Http::fake(function (\Illuminate\Http\Client\Request $r) use (&$created, &$captures, $kAuth, $cAuth) {
            $link = DB::table('ra_repair_pay_links')->first();
            $path = parse_url($r->url(), PHP_URL_PATH);
            if (str_starts_with($r->url(), 'https://api.playground.klarna.com/')) {
                if (!$r->hasHeader('Authorization', $kAuth)) return Http::response([], 401);
                if ($path === '/ordermanagement/v1/orders/ra-credential-check') return Http::response(['error_code' => 'NO_SUCH_ORDER'], 404);
                if ($path === '/payments/v1/sessions') { $created['klarna']++; return Http::response(['session_id' => 'KS1', 'client_token' => 'x']); }
                if ($path === '/hpp/v1/sessions' && $r->method() === 'POST') return Http::response(['session_id' => 'HPP1', 'redirect_url' => 'https://pay.playground.klarna.com/eu/hpp/payments/HPP1']);
                if ($path === '/hpp/v1/sessions/HPP1') return Http::response(['status' => 'COMPLETED', 'order_id' => 'KO1']);
                if ($path === '/ordermanagement/v1/orders/KO1') return Http::response(['order_id' => 'KO1', 'status' => 'CAPTURED', 'fraud_status' => 'ACCEPTED',
                    'order_amount' => 2000, 'captured_amount' => 2000, 'purchase_currency' => 'GBP', 'merchant_reference1' => 'ra-pay-link-'.$link->id]);
                return Http::response([], 404);
            }
            if (str_starts_with($r->url(), 'https://global-api-sandbox.clearpay.co.uk/')) {
                if (!$r->hasHeader('Authorization', $cAuth)) return Http::response([], 401);
                if ($path === '/v2/configuration') return Http::response([['type' => 'PAY_BY_INSTALLMENT']]);
                if ($path === '/v2/checkouts') { $created['clearpay']++; return Http::response(['token' => 'CPTOKEN1', 'redirectCheckoutUrl' => 'https://portal.sandbox.clearpay.co.uk/uk/checkout/?token=CPTOKEN1']); }
                if ($path === '/v2/payments/token:CPTOKEN1') return $captures ? Http::response(['status' => 'APPROVED', 'merchantReference' => 'ra-pay-link-'.$link->id,
                    'originalAmount' => ['amount' => '20.00', 'currency' => 'GBP']]) : Http::response(['errorCode' => 'not_found'], 404);
                if ($path === '/v2/payments/capture') { $captures++; return Http::response(['status' => 'APPROVED', 'merchantReference' => 'ra-pay-link-'.$link->id,
                    'originalAmount' => ['amount' => '20.00', 'currency' => 'GBP']], 201); }
                return Http::response([], 404);
            }
            return Http::response([], 404);
        });
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/pay-links", ['purpose' => 'deposit', 'amount' => '20.00'])->assertSessionHas('pay_url');
        $path = parse_url(session('pay_url'), PHP_URL_PATH);
        // Switches off: no buttons, settings refused.
        $this->actingAs($this->owner)->get('/pos/settings/pay-later/klarna')->assertForbidden();
        auth()->logout();
        $this->get($path)->assertOk()->assertDontSee('Klarna')->assertDontSee('Clearpay');
        $this->post($path, ['method' => 'klarna'])->assertNotFound();
        config(['ra_pay_later.klarna.enabled' => true, 'ra_pay_later.clearpay.enabled' => true]);
        // Owner only; checked before saving; secret encrypted; not offered until ticked.
        $this->actingAs($this->cashier)->get('/pos/settings/pay-later/klarna')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/settings/pay-later/klarna', ['account_id' => 'PK_test_user', 'secret' => 'wrong-password-123', 'sandbox' => 1, 'enabled' => 1])->assertSessionHasErrors('secret');
        $this->actingAs($this->owner)->post('/pos/settings/pay-later/klarna', ['account_id' => 'PK_test_user', 'secret' => 'klarna-test-password-1', 'sandbox' => 1, 'enabled' => 0])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/pos/settings/pay-later/clearpay', ['account_id' => '400123', 'secret' => 'clearpay-test-secret-1', 'sandbox' => 1, 'enabled' => 1])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('klarna-test-password-1', (string) DB::table('ra_pay_later_settings')->where('provider', 'klarna')->value('secret_encrypted'));
        auth()->logout();
        $this->get($path)->assertOk()->assertDontSee('Pay later with Klarna')->assertSee('Pay in 4 with Clearpay');
        $this->post($path, ['method' => 'klarna'])->assertNotFound();
        DB::table('ra_pay_later_settings')->update(['enabled' => true]);
        // Klarna: hosted page; paid when Klarna's own order for this link is captured in full.
        $this->post($path, ['method' => 'klarna'])->assertRedirect('https://pay.playground.klarna.com/eu/hpp/payments/HPP1');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments/v1/sessions') && $r['order_amount'] === 2000 && $r['purchase_currency'] === 'GBP');
        $this->assertSame(['klarna', 'HPP1'], [DB::table('ra_repair_pay_links')->value('gateway'), DB::table('ra_repair_pay_links')->value('gateway_session_id')]);
        $this->get($path.'/done')->assertOk()->assertSee('Paid. Thank you.');
        $this->assertSame('paid', DB::table('ra_repair_pay_links')->value('status'));
        // Clearpay on a second link: captured once even when the customer comes back twice.
        DB::table('ra_repair_pay_links')->delete();
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/pay-links", ['purpose' => 'balance', 'amount' => '20.00'])->assertSessionHas('pay_url');
        $path = parse_url(session('pay_url'), PHP_URL_PATH);
        auth()->logout(); $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->post($path, ['method' => 'clearpay'])->assertRedirect('https://portal.sandbox.clearpay.co.uk/uk/checkout/?token=CPTOKEN1');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v2/checkouts') && $r['amount'] === ['amount' => '20.00', 'currency' => 'GBP'] && $r['consumer']['email'] === 'sam@example.test');
        $this->get($path.'/done')->assertOk()->assertSee('Paid. Thank you.');
        DB::table('ra_repair_pay_links')->update(['status' => 'paying']); // even if asked again, the token lookup finds the earlier capture
        $this->get($path.'/done')->assertOk();
        $this->assertSame(1, $captures, 'captured once');
    }
}
