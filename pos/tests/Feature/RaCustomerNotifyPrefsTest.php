<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\{RaCustomerNotifyPrefs, RaSms};
use App\Services\Sms\FakeSmsProvider;
use App\Services\WhatsApp\{FakeWhatsAppSender, RaWhatsApp};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Mail};
use Tests\TestCase;

class RaCustomerNotifyPrefsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private int $customer; private int $repair; private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00', 'Europe/London'));
        FakeSmsProvider::$sent = []; FakeSmsProvider::$fail = false;
        FakeWhatsAppSender::$sent = []; FakeWhatsAppSender::$fail = false;
        RaWhatsApp::$sender = null;
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix Phones', 'slug' => 'fix-phones-np', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'np-owner@fix.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sam Sample', 'phone' => '07700 900123', 'email' => 'sam@example.test'] + $now);
        $this->repair = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_customer_id' => $this->customer,
            'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'fault' => 'Cracked screen', 'status' => 'pending'] + $now);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $this->repair, 'old_status' => null, 'new_status' => 'pending'] + $now);
        config(['ra_customer_notify.enabled' => true]);
    }

    protected function tearDown(): void { RaWhatsApp::$sender = null; parent::tearDown(); }

    private function smsOn(string $channel = 'sms'): void
    {
        config(['ra_customer_comms.sms_enabled' => true, 'ra_whatsapp.enabled' => true]);
        $this->actingAs($this->owner)->post('/pos/sms', ['enabled' => 1, 'repair_updates' => 1, 'include_tracking_link' => 0, 'channel' => $channel, 'whatsapp_fallback_sms' => 1])->assertRedirect();
        DB::transaction(fn () => RaSms::adjust($this->shop, 10, 'grant', ['actor_id' => $this->owner->id, 'note' => 'test']));
        $this->post("/pos/repairs/{$this->repair}/sms", ['enabled' => 1, 'consent' => 1])->assertRedirect();
    }

    private function moveTo(string $to): void
    {
        $from = DB::table('ra_repairs')->where('id', $this->repair)->value('status');
        DB::table('ra_repairs')->where('id', $this->repair)->update(['status' => $to]);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $this->repair, 'old_status' => $from, 'new_status' => $to, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function choose(array $choice): void
    {
        $this->actingAs($this->owner)->post("/pos/customers/{$this->customer}/notify-prefs", $choice)
            ->assertRedirect(route('ra.customer-records.show', $this->customer));
    }

    public function test_staff_save_choices_on_the_customer_record_with_an_audit_and_shop_scope(): void
    {
        $this->actingAs($this->owner)->get(route('ra.customer-records.show', $this->customer))->assertOk()->assertSee('Repair updates')->assertSee('Save repair update choices');
        $this->choose(['email' => 1, 'sms' => 0, 'whatsapp' => 0]);
        $this->assertSame(['email' => true, 'sms' => false, 'whatsapp' => false], RaCustomerNotifyPrefs::get($this->shop, $this->customer));
        $audit = json_decode(DB::table('ra_audit_logs')->where('action', 'customer.notify_prefs_changed')->value('details'), true);
        $this->assertSame(['email' => true, 'sms' => true, 'whatsapp' => true], $audit['before']);
        $this->assertFalse($audit['after']['sms']);

        $now = ['created_at' => now(), 'updated_at' => now()];
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other-np', 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        $theirs = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $other, 'name' => 'Theirs', 'phone' => '07700 900999'] + $now);
        $this->post("/pos/customers/{$theirs}/notify-prefs", ['email' => 0])->assertNotFound();
        $this->assertSame(0, DB::table('ra_customer_notify_prefs')->where('ra_customer_id', $theirs)->count());

        config(['ra_customer_notify.enabled' => false]);
        $this->post("/pos/customers/{$this->customer}/notify-prefs", ['email' => 0])->assertNotFound();
        $this->get(route('ra.customer-records.show', $this->customer))->assertOk()->assertDontSee('Save repair update choices');
        $this->assertTrue(RaCustomerNotifyPrefs::allows($this->shop, $this->customer, 'sms')); // switched off = unchanged behaviour
    }

    public function test_whatsapp_off_sends_a_text_and_sms_off_sends_nothing(): void
    {
        $this->smsOn('whatsapp');
        $this->choose(['email' => 1, 'sms' => 1, 'whatsapp' => 0]);
        $this->moveTo('ready');
        $this->artisan('ra:repair-status-sms')->assertSuccessful();
        $this->assertSame([], FakeWhatsAppSender::$sent);
        $this->assertCount(1, FakeSmsProvider::$sent);

        $this->choose(['email' => 1, 'sms' => 0, 'whatsapp' => 0]);
        $this->moveTo('collected');
        $this->artisan('ra:repair-status-sms')->assertSuccessful();
        $this->assertCount(1, FakeSmsProvider::$sent);
        $this->assertSame(1, DB::table('ra_sms_outbox')->count());
    }

    public function test_a_queued_text_is_cancelled_when_the_customer_turns_texts_off(): void
    {
        $this->smsOn();
        $this->moveTo('ready');
        RaSms::scan(10);
        $this->assertSame('pending', DB::table('ra_sms_outbox')->value('status'));
        $this->choose(['email' => 1, 'sms' => 0, 'whatsapp' => 1]);
        $balance = RaSms::balance($this->shop);
        $this->artisan('ra:repair-status-sms')->assertSuccessful();
        $this->assertSame([], FakeSmsProvider::$sent);
        $this->assertNotSame('sent', DB::table('ra_sms_outbox')->value('status'));
        $this->assertSame($balance, RaSms::balance($this->shop));
    }

    public function test_a_failed_whatsapp_does_not_fall_back_to_a_text_the_customer_turned_off(): void
    {
        $this->smsOn('whatsapp');
        $this->choose(['email' => 1, 'sms' => 0, 'whatsapp' => 1]);
        FakeWhatsAppSender::$fail = true;
        $this->moveTo('ready');
        $this->artisan('ra:repair-status-sms');
        $this->artisan('ra:repair-status-sms');
        $this->assertSame([], FakeSmsProvider::$sent);
        $this->assertSame('failed', DB::table('ra_sms_outbox')->value('status'));
    }

    public function test_status_email_is_cancelled_when_the_customer_turned_email_off(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $now = ['created_at' => now(), 'updated_at' => now()];
        DB::table('ra_repair_email_preferences')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_repair_id' => $this->repair,
            'ra_customer_id' => $this->customer, 'recipient_email' => 'sam@example.test', 'enabled' => 1, 'last_event_id' => 999999] + $now);
        $event = DB::table('ra_repair_events')->where('ra_repair_id', $this->repair)->value('id');
        $id = DB::table('ra_repair_email_outbox')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_repair_id' => $this->repair,
            'ra_repair_event_id' => $event, 'recipient_email' => 'sam@example.test', 'subject' => 'Update', 'body' => 'x', 'status' => 'pending'] + $now);
        $this->choose(['email' => 0, 'sms' => 1, 'whatsapp' => 1]);
        $this->artisan('ra:repair-status-email')->assertSuccessful();
        $row = DB::table('ra_repair_email_outbox')->find($id);
        $this->assertSame('cancelled', $row->status);
        $this->assertSame('Customer turned off email repair updates.', $row->last_error);
        Mail::assertNothingSent();
    }

    public function test_status_email_uses_the_shops_design_only_when_design_sending_is_on(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'array']]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        DB::table('ra_repair_email_preferences')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_repair_id' => $this->repair,
            'ra_customer_id' => $this->customer, 'recipient_email' => 'sam@example.test', 'enabled' => 1, 'last_event_id' => 999999] + $now);
        $this->moveTo('ready');
        $event = DB::table('ra_repair_events')->where('ra_repair_id', $this->repair)->max('id');
        $send = function () use ($event, $now) {
            DB::table('ra_repair_email_outbox')->delete();
            DB::table('ra_repair_email_outbox')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_repair_id' => $this->repair,
                'ra_repair_event_id' => $event, 'recipient_email' => 'sam@example.test', 'subject' => 'Update', 'body' => 'x', 'status' => 'pending'] + $now);
            $transport = app('mail.manager')->mailer('smtp')->getSymfonyTransport();
            $transport->flush();
            $this->artisan('ra:repair-status-email')->assertSuccessful();
            return [DB::table('ra_repair_email_outbox')->value('status'), $transport->messages()->count() ? $transport->messages()->first()->getOriginalMessage()->getHtmlBody() : ''];
        };
        // Switch off (default): the plain status email is unchanged.
        [$status, $html] = $send();
        $this->assertSame('sent', $status);
        $this->assertStringNotContainsString('ready for collection', strtolower(strip_tags($html)));
        // Designs on: the shop's chosen design and colour are used.
        config(['ra_email_designs.enabled' => true, 'ra_email_designs.sending' => true]);
        \App\Services\Email\RaEmailDesigns::save($this->shop, $this->owner->id, 'ready_for_collection', 'bold', '#B91C1C', true);
        [$status, $html] = $send();
        $this->assertSame('sent', $status);
        $this->assertStringContainsString('Fix Phones', $html);
        $this->assertStringContainsString('iPhone 13', $html);
        $this->assertStringContainsStringIgnoringCase('#B91C1C', $html);
        // The shop turned that email off: nothing is sent.
        \App\Services\Email\RaEmailDesigns::save($this->shop, $this->owner->id, 'ready_for_collection', 'bold', null, false);
        [$status, $html] = $send();
        $this->assertSame('cancelled', $status);
        $this->assertSame('', $html);
    }
}
