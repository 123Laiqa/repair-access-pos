<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaPlatformAccounts;
use App\Services\RaResell;
use App\Services\RaSms;
use App\Services\WhatsApp\FakeWhatsAppSender;
use App\Services\WhatsApp\RaWhatsApp;
use App\Services\WhatsApp\RaWhatsAppNumbers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Each shop's own WhatsApp number, the monthly limit with 80% warning, and replies in the POS inbox. Synthetic data, fake Meta. */
class RaWhatsAppShopNumbersTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $other; private User $owner; private User $cashier; private User $otherOwner; private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        FakeWhatsAppSender::$sent = []; FakeWhatsAppSender::$fail = false;
        RaWhatsApp::$sender = null; RaWhatsAppNumbers::$sender = null;
        config(['ra_whatsapp.shop_numbers' => true, 'ra_whatsapp.enabled' => true, 'ra_whatsapp.provider' => 'fake',
            'ra_customer_comms.sms_enabled' => true, 'ra_platform_accounts.enabled' => true]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'WA Shop', 'slug' => 'wa-shop', 'contact_email' => 'wa@example.test', 'status' => 'approved'] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'WA Other', 'slug' => 'wa-other', 'contact_email' => 'wo@example.test', 'status' => 'approved'] + $now);
        $mk = fn ($shop, $role, $email) => User::query()->forceCreate(['name' => $role, 'email' => $email, 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $mk($this->shop, 'owner', 'wa-owner@example.test');
        $this->cashier = $mk($this->shop, 'cashier', 'wa-cash@example.test');
        $this->otherOwner = $mk($this->other, 'owner', 'wo-owner@example.test');
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sam Sample', 'phone' => '07700900123'] + $now);
        $admin = User::query()->forceCreate(['name' => 'SA', 'email' => 'wa-sa@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        RaPlatformAccounts::save('meta', ['app_id' => '1234567890', 'business_id' => '222333', 'embedded_signup_config_id' => '998877',
            'app_secret' => str_repeat('s', 32), 'system_user_token' => str_repeat('t', 40), 'webhook_verify_token' => str_repeat('v', 24)], $admin->id);
        RaResell::saveService('whatsapp', ['enabled' => 1, 'price_pence' => 5, 'default_cap' => 5], $admin->id);
    }

    protected function tearDown(): void { RaWhatsAppNumbers::$sender = null; parent::tearDown(); }

    private function connect(): void
    {
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'EAAG'.str_repeat('x', 30)]),
            'graph.facebook.com/*/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*' => Http::response(['display_phone_number' => '+44 7700 900000']),
        ]);
        $this->actingAs($this->owner)->post('/pos/whatsapp/connect', ['code' => 'one-time-code', 'waba_id' => '5550001', 'phone_number_id' => '6660001'])
            ->assertRedirect('/pos/whatsapp');
    }

    private function inbound(string $id, string $text, string $pid = '6660001', string $from = '447700900123'): void
    {
        RaWhatsApp::handleWebhook(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => $pid],
            'messages' => [['id' => $id, 'from' => $from, 'type' => 'text', 'text' => ['body' => $text]]]]]]]]]);
    }

    public function test_switched_off_and_role_checks(): void
    {
        config(['ra_whatsapp.shop_numbers' => false]);
        $this->actingAs($this->owner)->get('/pos/whatsapp')->assertNotFound();
        config(['ra_whatsapp.shop_numbers' => true]);
        $this->actingAs($this->owner)->get('/pos/whatsapp')->assertOk()->assertSee('Connect WhatsApp')->assertSee('998877');
        $this->actingAs($this->cashier)->get('/pos/whatsapp')->assertOk()->assertDontSee('Connect WhatsApp');
        $this->actingAs($this->cashier)->post('/pos/whatsapp/connect', ['code' => 'x', 'waba_id' => '5550001', 'phone_number_id' => '6660001'])->assertForbidden();
    }

    public function test_owner_connects_the_shops_number_and_it_cannot_be_taken_by_another_shop(): void
    {
        $this->connect();
        $n = RaWhatsAppNumbers::number($this->shop);
        $this->assertSame(['6660001', '+44 7700 900000'], [$n->phone_number_id, $n->display_phone]);
        $this->assertStringNotContainsString('EAAG', (string) $n->token_encrypted);   // stored encrypted
        Http::assertSent(fn ($req) => str_contains($req->url(), '5550001/subscribed_apps'));
        $this->actingAs($this->otherOwner)->post('/pos/whatsapp/connect', ['code' => 'c2', 'waba_id' => '5550002', 'phone_number_id' => '6660001'])
            ->assertSessionHasErrors('whatsapp');
        $this->actingAs($this->owner)->post('/pos/whatsapp/disconnect')->assertRedirect();
        $this->assertNull(RaWhatsAppNumbers::number($this->shop));
    }

    public function test_replies_land_in_the_right_inbox_and_staff_answer_within_24_hours_up_to_the_monthly_limit(): void
    {
        $this->connect();
        DB::table('ra_resell_shop_services')->insert(['ra_shop_id' => $this->shop, 'service' => 'whatsapp', 'enabled' => true, 'cap' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->inbound('wamid.IN1', 'Is my phone ready?');
        $this->inbound('wamid.IN1', 'Is my phone ready?');   // Meta retries: stored once
        $this->inbound('wamid.IN2', 'Hello other shop', '7770009');   // unknown number, no earlier message: dropped
        $this->assertSame(1, DB::table('ra_whatsapp_messages')->count());
        $msg = DB::table('ra_whatsapp_messages')->first();
        $this->assertSame([$this->shop, $this->customer, '+447700900123'], [(int) $msg->ra_shop_id, (int) $msg->ra_customer_id, $msg->phone_e164]);
        $this->actingAs($this->cashier)->get('/pos/whatsapp')->assertOk()->assertSee('Sam Sample')->assertSee('1 new');
        $this->actingAs($this->otherOwner)->get('/pos/whatsapp/+447700900123')->assertNotFound();
        $this->actingAs($this->cashier)->get('/pos/whatsapp/+447700900123')->assertOk()->assertSee('Is my phone ready?')->assertSee('Send reply');
        $this->assertNotNull(DB::table('ra_whatsapp_messages')->value('read_at'));
        $this->actingAs($this->cashier)->post('/pos/whatsapp/+447700900123', ['body' => 'Yes, ready to collect'])->assertSessionHas('status');
        $this->assertSame('Yes, ready to collect', FakeWhatsAppSender::$sent[0]['text']);
        $this->post('/pos/whatsapp/+447700900123', ['body' => 'Two'])->assertSessionHas('status');
        // Third message reaches 100% of 3 (over 80%): one warning is recorded.
        $this->post('/pos/whatsapp/+447700900123', ['body' => 'Three'])->assertSessionHas('status');
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'whatsapp.limit_warning')->count());
        $this->post('/pos/whatsapp/+447700900123', ['body' => 'Four'])->assertSessionHasErrors('body');
        $this->assertCount(3, FakeWhatsAppSender::$sent);
        $this->get('/pos/whatsapp')->assertSee('limit is reached');
        // Outside the 24-hour window replies are refused.
        $this->travel(25)->hours();
        DB::table('ra_resell_shop_services')->update(['cap' => 5]);
        $this->post('/pos/whatsapp/+447700900123', ['body' => 'Late'])->assertSessionHasErrors('body');
    }

    public function test_repair_updates_use_the_shops_own_number_and_pause_at_the_limit(): void
    {
        $this->connect();
        DB::table('ra_resell_shop_services')->insert(['ra_shop_id' => $this->shop, 'service' => 'whatsapp', 'enabled' => true, 'cap' => 1, 'created_at' => now(), 'updated_at' => now()]);
        RaWhatsAppNumbers::$sender = new FakeWhatsAppSender();
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'B', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $repair = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch, 'ra_customer_id' => $this->customer, 'device_brand' => 'Apple',
            'device_model' => 'iPhone 13', 'fault' => 'Screen', 'status' => 'ready', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_sms_settings')->updateOrInsert(['ra_shop_id' => $this->shop], ['enabled' => true, 'repair_updates' => true, 'channel' => 'whatsapp', 'whatsapp_fallback_sms' => false]);
        DB::table('ra_sms_preferences')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch, 'ra_repair_id' => $repair, 'ra_customer_id' => $this->customer, 'phone_e164' => '+447700900123',
            'enabled' => true, 'last_event_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::transaction(fn () => RaSms::adjust($this->shop, 10, 'grant', ['actor_id' => $this->owner->id, 'note' => 'test']));
        foreach (['wamid.Q1', 'wamid.Q2'] as $i => $x) {
            $ev = DB::table('ra_repair_events')->insertGetId(['ra_repair_id' => $repair, 'old_status' => 'pending', 'new_status' => 'ready', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_sms_outbox')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch, 'ra_repair_id' => $repair, 'ra_repair_event_id' => $ev,
                'ra_customer_id' => $this->customer, 'to_e164' => '+447700900123', 'body' => 'Ready', 'segments' => 1, 'status' => 'pending', 'channel' => 'whatsapp',
                'created_at' => now(), 'updated_at' => now()]);
        }
        RaSms::deliver(10);
        $rows = DB::table('ra_sms_outbox')->orderBy('id')->get();
        $this->assertSame(['sent', 'failed'], $rows->pluck('status')->all());
        $this->assertStringContainsString('limit is reached', (string) $rows[1]->last_error);
        $this->assertCount(1, FakeWhatsAppSender::$sent);
    }
}
