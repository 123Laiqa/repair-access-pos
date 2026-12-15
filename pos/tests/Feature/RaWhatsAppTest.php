<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaSms;
use App\Services\Sms\FakeSmsProvider;
use App\Services\WhatsApp\{FakeWhatsAppSender, MetaWhatsAppSender, RaWhatsApp};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class RaWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private int $customer; private int $repair; private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Europe/London'));
        FakeSmsProvider::$sent = []; FakeSmsProvider::$fail = false;
        FakeWhatsAppSender::$sent = []; FakeWhatsAppSender::$fail = false;
        RaWhatsApp::$sender = null;
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix Phones', 'slug' => 'fix-phones-wa', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'wa-owner@fix.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sam Sample', 'phone' => '07700 900123'] + $now);
        $this->repair = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_customer_id' => $this->customer,
            'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'fault' => 'Cracked screen', 'status' => 'pending'] + $now);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $this->repair, 'old_status' => null, 'new_status' => 'pending'] + $now);
    }

    protected function tearDown(): void { RaWhatsApp::$sender = null; parent::tearDown(); }

    private function on(string $channel = 'whatsapp', bool $fallback = true): void
    {
        config(['ra_customer_comms.sms_enabled' => true, 'ra_whatsapp.enabled' => true]);
        $this->actingAs($this->owner)->post('/pos/sms', ['enabled' => 1, 'repair_updates' => 1, 'include_tracking_link' => 0, 'channel' => $channel,
            'whatsapp_fallback_sms' => $fallback ? 1 : 0])->assertRedirect();
        DB::transaction(fn () => RaSms::adjust($this->shop, 10, 'grant', ['actor_id' => $this->owner->id, 'note' => 'test']));
        $this->post("/pos/repairs/{$this->repair}/sms", ['enabled' => 1, 'consent' => 1])->assertRedirect();
    }

    private function moveTo(string $to): void
    {
        $from = DB::table('ra_repairs')->where('id', $this->repair)->value('status');
        DB::table('ra_repairs')->where('id', $this->repair)->update(['status' => $to]);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $this->repair, 'old_status' => $from, 'new_status' => $to, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_settings_show_whatsapp_only_when_switched_on(): void
    {
        config(['ra_customer_comms.sms_enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/sms')->assertOk()->assertDontSee('WhatsApp');
        config(['ra_whatsapp.enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/sms')->assertOk()->assertSee('WhatsApp (1 credit a message)')->assertSee('Test mode: WhatsApp');
        $this->actingAs($this->owner)->post('/pos/sms', ['enabled' => 1, 'repair_updates' => 1, 'include_tracking_link' => 1, 'channel' => 'pigeon', 'whatsapp_fallback_sms' => 1])
            ->assertSessionHasErrors('channel');
    }

    public function test_updates_go_by_whatsapp_template_and_cost_one_credit(): void
    {
        $this->on();
        $this->moveTo('ready');
        $this->artisan('ra:repair-status-sms')->assertSuccessful();
        $this->assertSame([], FakeSmsProvider::$sent);
        $this->assertCount(1, FakeWhatsAppSender::$sent);
        $this->assertSame('+447700900123', FakeWhatsAppSender::$sent[0]['to']);
        $this->assertSame(['Fix Phones', 'Apple iPhone 13', 'RA-R'.$this->repair, 'ready to collect', 'Ask the shop if you have any questions.'], FakeWhatsAppSender::$sent[0]['values']);
        $row = DB::table('ra_sms_outbox')->first();
        $this->assertSame(['whatsapp', 'sent', 'wa-fake'], [$row->channel, $row->status, $row->provider]);
        $this->assertSame(9, RaSms::balance($this->shop));
    }

    public function test_undeliverable_whatsapp_falls_back_to_a_text_or_fails_with_a_refund(): void
    {
        $this->on();
        FakeWhatsAppSender::$fail = true;
        $this->moveTo('ready');
        $this->artisan('ra:repair-status-sms')->assertSuccessful(); // queued, WhatsApp failed, put back as a text
        $row = DB::table('ra_sms_outbox')->first();
        $this->assertSame(['sms', 'pending'], [$row->channel, $row->status]);
        $this->assertSame(10, RaSms::balance($this->shop));
        $this->artisan('ra:repair-status-sms')->assertSuccessful();
        $this->assertCount(1, FakeSmsProvider::$sent);
        $this->assertStringContainsString('ready to collect', FakeSmsProvider::$sent[0]['body']);

        DB::table('ra_sms_settings')->update(['whatsapp_fallback_sms' => false]);
        $this->moveTo('collected');
        $this->artisan('ra:repair-status-sms');
        $this->assertSame('failed', DB::table('ra_sms_outbox')->orderByDesc('id')->value('status'));
        $this->assertCount(1, FakeSmsProvider::$sent);
        $this->assertSame(10 - (int) DB::table('ra_sms_outbox')->where('status', 'sent')->value('segments'), RaSms::balance($this->shop));
    }

    public function test_meta_sender_builds_the_template_request(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.ABC']]])]);
        $s = new MetaWhatsAppSender(['graph_version' => 'v21.0', 'phone_number_id' => '1234567890', 'access_token' => str_repeat('t', 30),
            'template' => 'repair_status_update', 'language' => 'en_GB']);
        $this->assertSame(['ok' => true, 'id' => 'wamid.ABC', 'error' => null], $s->sendTemplate('+447700900123', ['A', 'B']));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://graph.facebook.com/v21.0/1234567890/messages' && $r['to'] === '447700900123'
            && $r['template']['name'] === 'repair_status_update' && $r['template']['components'][0]['parameters'][1]['text'] === 'B'
            && $r->hasHeader('Authorization', 'Bearer '.str_repeat('t', 30)));
        $this->assertFalse((new MetaWhatsAppSender([]))->sendTemplate('+447700900123', [])['ok']);
    }

    public function test_webhook_checks_the_signature_and_stop_turns_updates_off(): void
    {
        $this->on();
        config(['ra_whatsapp.provider' => 'meta', 'ra_whatsapp.meta.app_secret' => str_repeat('s', 32), 'ra_whatsapp.meta.verify_token' => str_repeat('v', 20)]);
        $this->get('/hooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=123')->assertForbidden();
        $this->get('/hooks/whatsapp?hub.mode=subscribe&hub.verify_token='.str_repeat('v', 20).'&hub.challenge=8675309')->assertOk()->assertSeeText('8675309');

        DB::table('ra_sms_outbox')->insert(['ra_shop_id' => $this->shop, 'ra_repair_id' => $this->repair, 'to_e164' => '+447700900123', 'body' => 'x', 'channel' => 'whatsapp',
            'status' => 'sent', 'provider_message_id' => 'wamid.ONE', 'created_at' => now(), 'updated_at' => now()]);
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => [
            'statuses' => [['id' => 'wamid.ONE', 'status' => 'read']],
            'messages' => [['from' => '447700900123', 'type' => 'text', 'text' => ['body' => ' stop ']]],
        ]]]]]]);
        $this->call('POST', '/hooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad'], $body)->assertForbidden();
        $this->assertTrue((bool) DB::table('ra_sms_preferences')->value('enabled'));
        $sig = 'sha256='.hash_hmac('sha256', $body, str_repeat('s', 32));
        $this->call('POST', '/hooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $sig], $body)->assertOk();
        $this->assertSame('read', DB::table('ra_sms_outbox')->where('provider_message_id', 'wamid.ONE')->value('delivery_status'));
        $this->assertFalse((bool) DB::table('ra_sms_preferences')->value('enabled'));
        $this->assertTrue(RaWhatsApp::optedOut('+447700900123'));
    }
}
