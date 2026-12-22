<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaCustomerRecords;
use App\Services\RaPlatformAccounts;
use App\Services\RaResell;
use App\Services\WhatsApp\FakeWhatsAppSender;
use App\Services\WhatsApp\RaWhatsApp;
use App\Services\WhatsApp\RaWhatsAppNumbers;
use App\Services\WhatsApp\RaWhatsAppPromos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * One-go list 4b: separate customer numbers, unticked marketing opt-in at the counter, owner-approved WhatsApp offers,
 * stop links and Business app coexistence. Synthetic data, fake Meta sender.
 */
class RaWhatsAppExtrasTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private User $owner; private User $manager;
    private int $ann; private int $ben; private int $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        FakeWhatsAppSender::$sent = []; FakeWhatsAppSender::$fail = false;
        RaWhatsApp::$sender = null; RaWhatsAppNumbers::$sender = null;
        config(['ra_whatsapp.own_number_paid_by' => 'resold', 'ra_whatsapp.shop_numbers' => true, 'ra_whatsapp.enabled' => true, 'ra_whatsapp.provider' => 'fake',
            'ra_whatsapp.customer_numbers' => true, 'ra_whatsapp.promos' => true, 'ra_marketing_consent.counter_optin' => true,
            'ra_platform_accounts.enabled' => true]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Offer Shop', 'slug' => 'offer-shop', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Main', 'is_active' => 1] + $now);
        $mk = fn ($role, $email) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->owner = $mk('owner', 'offer-owner@example.test');
        $this->manager = $mk('manager', 'offer-manager@example.test');
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->manager->id] + $now);
        $c = fn ($name, $extra) => DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => $name] + $extra + $now);
        $this->ann = $c('Ann Sample', ['phone' => '01282 000111', 'mobile' => '07700 900111', 'whatsapp' => '07700 900222', 'email' => 'ann@example.test']);
        $this->ben = $c('Ben Sample', ['phone' => '07700900333']);
        $this->cat = $c('Cat Sample', ['phone' => '07700900444']);
        $admin = User::query()->forceCreate(['name' => 'SA', 'email' => 'offer-sa@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        RaPlatformAccounts::save('meta', ['app_id' => '1234567890', 'business_id' => '222333', 'embedded_signup_config_id' => '998877',
            'app_secret' => str_repeat('s', 32), 'system_user_token' => str_repeat('t', 40), 'webhook_verify_token' => str_repeat('v', 24)], $admin->id);
        RaResell::saveService('whatsapp', ['enabled' => 1, 'price_pence' => 5, 'default_cap' => 100], $admin->id);
        RaResell::setShop($this->shop, 'whatsapp', true, $this->owner->id);
        DB::table('ra_whatsapp_numbers')->insert(['ra_shop_id' => $this->shop, 'waba_id' => '5550001', 'phone_number_id' => '6660001',
            'display_phone' => '+44 7700 900000', 'token_encrypted' => Crypt::encryptString('EAAG'.str_repeat('x', 30)), 'status' => 'connected',
            'connected_by' => $this->owner->id] + $now);
    }

    protected function tearDown(): void { RaWhatsAppNumbers::$sender = null; parent::tearDown(); }

    private function optIn(int $customer): array
    {
        $req = Request::create('/');
        $req->setUserResolver(fn () => $this->owner);
        return app(RaCustomerRecords::class)->counterOptIn($req, $this->shop, $customer, 'till');
    }

    public function test_numbers_pick_the_right_contact_and_the_marketing_box_is_unticked_and_only_records_a_yes(): void
    {
        $this->assertSame('07700 900222', RaCustomerRecords::contactRaw(DB::table('ra_customers')->find($this->ann), 'marketing_whatsapp'));
        $this->assertSame('07700 900111', RaCustomerRecords::contactRaw(DB::table('ra_customers')->find($this->ann), 'marketing_sms'));
        $this->assertSame('07700900333', RaCustomerRecords::contactRaw(DB::table('ra_customers')->find($this->ben), 'marketing_whatsapp'));
        // Repair updates on WhatsApp go to the separate WhatsApp number.
        $this->assertSame('+447700900222', RaWhatsAppNumbers::destination((object) ['ra_shop_id' => $this->shop, 'ra_customer_id' => $this->ann, 'to_e164' => '+441282000111']));
        config(['ra_whatsapp.customer_numbers' => false]);
        $this->assertSame('+441282000111', RaWhatsAppNumbers::destination((object) ['ra_shop_id' => $this->shop, 'ra_customer_id' => $this->ann, 'to_e164' => '+441282000111']));
        config(['ra_whatsapp.customer_numbers' => true]);

        // Booking form shows an unticked box; booking without ticking it records nothing.
        $this->actingAs($this->owner)->get('/pos/repairs?advanced=1')->assertOk()->assertSee('name="marketing_opt_in" value="1"', false)->assertDontSee('name="marketing_opt_in" value="1" checked', false);
        $book = ['branch_id' => $this->branch, 'device_brand' => 'Sample', 'device_model' => 'Phone 1', 'fault' => 'Cracked screen', 'quote' => '10.00'];
        $this->actingAs($this->owner)->post('/pos/repairs', $book + ['customer_id' => $this->ben])->assertRedirect();
        $this->assertNull(app(RaCustomerRecords::class)->marketingContact($this->shop, $this->ben, 'marketing_whatsapp'));
        // Ticking it records agreement for each channel the customer has a contact for.
        $this->actingAs($this->owner)->post('/pos/repairs', $book + ['customer_id' => $this->ann, 'marketing_opt_in' => '1'])->assertRedirect();
        $rec = app(RaCustomerRecords::class);
        $this->assertSame('07700900222', $rec->marketingContact($this->shop, $this->ann, 'marketing_whatsapp'));
        $this->assertSame('07700900111', $rec->marketingContact($this->shop, $this->ann, 'marketing_sms'));
        $this->assertSame('ann@example.test', $rec->marketingContact($this->shop, $this->ann, 'marketing_email'));
        $this->assertSame([], $this->optIn($this->ann)); // already agreed: no duplicate records

        // Switched off: no box, nothing recorded.
        config(['ra_marketing_consent.counter_optin' => false, 'ra_whatsapp.promos' => false]);
        $this->actingAs($this->owner)->get('/pos/repairs?advanced=1')->assertOk()->assertDontSee('name="marketing_opt_in"', false);
        $this->actingAs($this->owner)->post('/pos/repairs', $book + ['customer_id' => $this->cat, 'marketing_opt_in' => '1'])->assertRedirect();
        $this->assertSame(0, DB::table('ra_customer_record_events')->where('ra_customer_id', $this->cat)->count());

        // Customer page shows the separate number fields and the marketing summary.
        config(['ra_marketing_consent.counter_optin' => true]);
        $this->actingAs($this->owner)->get('/pos/customer-records/'.$this->ann)->assertOk()->assertSee('WhatsApp number (if different)')->assertSee('WhatsApp messages: On');
    }

    public function test_offers_need_the_owners_approval_go_only_to_customers_who_agreed_and_carry_a_stop_link(): void
    {
        $this->optIn($this->ann);
        $this->optIn($this->ben);
        DB::table('ra_whatsapp_opt_outs')->insert(['phone_e164' => '+447700900333', 'created_at' => now(), 'updated_at' => now()]); // Ben replied STOP
        // Cat never agreed.

        $this->actingAs($this->manager)->post('/pos/whatsapp-offers', ['kind' => 'discount', 'title' => 'Winter', 'offer' => "10% off screen repairs\nthis week"])
            ->assertSessionHasErrors('discount_code');
        $this->actingAs($this->manager)->post('/pos/whatsapp-offers', ['kind' => 'discount', 'title' => 'Winter', 'offer' => "10% off screen repairs\nthis week", 'discount_code' => 'WINTER10'])->assertRedirect();
        $p = DB::table('ra_whatsapp_promos')->first();
        $this->assertSame('10% off screen repairs this week', $p->offer);
        $pv = RaWhatsAppPromos::preview($this->shop, $p);
        $this->assertSame(1, $pv['audience']);
        $this->actingAs($this->manager)->get('/pos/whatsapp-offers/'.$p->id)->assertOk()->assertSee('Only the shop owner can approve');
        $this->actingAs($this->manager)->post('/pos/whatsapp-offers/'.$p->id.'/approve', ['hash' => $pv['hash'], 'confirm' => 1])->assertForbidden();
        RaWhatsAppPromos::run();
        $this->assertSame([], FakeWhatsAppSender::$sent, 'nothing is sent before approval');

        // A stale preview can't be approved.
        $this->actingAs($this->owner)->post('/pos/whatsapp-offers/'.$p->id.'/approve', ['hash' => str_repeat('a', 64), 'confirm' => 1])->assertSessionHasErrors('promo');
        $this->actingAs($this->owner)->post('/pos/whatsapp-offers/'.$p->id.'/approve', ['hash' => $pv['hash'], 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['approved', 1], [DB::table('ra_whatsapp_promos')->value('status'), (int) DB::table('ra_whatsapp_promos')->value('audience')]);
        // Approval is single use and the wording is locked.
        $this->actingAs($this->owner)->post('/pos/whatsapp-offers/'.$p->id.'/approve', ['hash' => $pv['hash'], 'confirm' => 1])->assertSessionHasErrors('promo');
        $this->actingAs($this->owner)->post('/pos/whatsapp-offers/'.$p->id, ['kind' => 'promotion', 'title' => 'Changed', 'offer' => 'Something else'])->assertStatus(409);

        $this->assertSame(['sent' => 1], RaWhatsAppPromos::run());
        $msg = FakeWhatsAppSender::$sent[0];
        $this->assertSame(['+447700900222', 'shop_offer'], [$msg['to'], $msg['template']]);
        $this->assertSame(['Offer Shop', '10% off screen repairs this week Use code WINTER10.'], [$msg['values'][0], $msg['values'][1]]);
        $this->assertStringContainsString('/marketing/stop/'.$this->ann.'/whatsapp/', $msg['values'][2]);
        $this->assertSame(['sent', 1], [DB::table('ra_whatsapp_promos')->value('status'), (int) DB::table('ra_whatsapp_promos')->value('sent')]);
        $this->assertSame(1, RaResell::forShop($this->shop)['whatsapp']['used'], 'each offer message counts against the monthly limit');
        $this->assertSame(0, (int) RaWhatsAppPromos::run()['sent'], 'a sent offer never goes twice');

        // The stop link withdraws WhatsApp offers only; a forged link is refused.
        $stop = parse_url($msg['values'][2], PHP_URL_PATH);
        $this->get(preg_replace('#/[a-f0-9]{32}$#', '/'.str_repeat('0', 32), $stop))->assertNotFound();
        $this->get($stop)->assertOk()->assertSee('Stop WhatsApp offers')->assertSee('own repairs and orders will still arrive');
        $this->post($stop)->assertOk()->assertSee('Done.');
        $rec = app(RaCustomerRecords::class);
        $this->assertNull($rec->marketingContact($this->shop, $this->ann, 'marketing_whatsapp'));
        $this->assertNotNull($rec->marketingContact($this->shop, $this->ann, 'marketing_sms'));
        $this->assertFalse(RaWhatsApp::optedOut('+447700900222'), 'repair updates still allowed');

        // An offer approved before a customer stops skips them at send time.
        $this->optIn($this->cat);
        $id2 = RaWhatsAppPromos::save($this->shop, $this->owner->id, ['kind' => 'promotion', 'title' => 'Spring', 'offer' => 'Free case with any repair']);
        $p2 = RaWhatsAppPromos::find($this->shop, $id2);
        RaWhatsAppPromos::approve($this->shop, $this->owner->id, $id2, RaWhatsAppPromos::preview($this->shop, $p2)['hash']);
        RaWhatsApp::handleWebhook(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '6660001'],
            'messages' => [['id' => 'wamid.IN1', 'from' => '447700900444', 'type' => 'button', 'button' => ['text' => 'Stop promotions']]]]]]]]]);
        RaWhatsAppPromos::run();
        $this->assertSame('skipped', DB::table('ra_whatsapp_promo_recipients')->where('ra_whatsapp_promo_id', $id2)->value('status'));
        $this->assertFalse(RaWhatsApp::optedOut('+447700900444'), '"Stop promotions" leaves repair updates on');
        $this->assertCount(1, FakeWhatsAppSender::$sent);
    }

    public function test_switched_off_pages_and_coexistence_echoes(): void
    {
        config(['ra_whatsapp.promos' => false]);
        $this->actingAs($this->owner)->get('/pos/whatsapp-offers')->assertNotFound();
        config(['ra_marketing_consent.counter_optin' => false]);
        $this->assertArrayNotHasKey('marketing_whatsapp', RaCustomerRecords::channels());
        config(['ra_whatsapp.promos' => true]);
        $this->actingAs($this->owner)->get('/pos/whatsapp-offers')->assertOk()->assertSee('WhatsApp offers');

        $echo = ['entry' => [['changes' => [['field' => 'smb_message_echoes', 'value' => ['metadata' => ['phone_number_id' => '6660001'],
            'message_echoes' => [['id' => 'wamid.ECHO1', 'from' => '447700900000', 'to' => '447700900333', 'type' => 'text', 'text' => ['body' => 'Your phone is ready']]]]]]]]];
        RaWhatsApp::handleWebhook($echo);
        $this->assertSame(0, DB::table('ra_whatsapp_messages')->count(), 'echoes ignored while coexistence is off');
        config(['ra_whatsapp.coexistence' => true]);
        RaWhatsApp::handleWebhook($echo);
        RaWhatsApp::handleWebhook($echo);
        $m = DB::table('ra_whatsapp_messages')->sole();
        $this->assertSame(['out', 'Your phone is ready', $this->ben], [$m->direction, $m->body, (int) $m->ra_customer_id]);
        $this->assertSame('whatsapp_business_app_onboarding', RaWhatsAppNumbers::signupConfig()['feature_type']);
    }
}
