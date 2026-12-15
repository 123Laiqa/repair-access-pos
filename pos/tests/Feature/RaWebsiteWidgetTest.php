<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Website\{RaAppointments, RaWebsiteWidget};
use App\Support\RaCode128;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Mail};
use Tests\TestCase;

class RaWebsiteWidgetTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00', 'Europe/London'));
        $this->shop = RaShop::create(['name' => 'Widget Shop', 'slug' => 'widget-shop', 'contact_email' => 'widget@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Widget Owner', 'email' => 'w-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->staff = User::create(['name' => 'Widget Staff', 'email' => 'w-staff@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'staff', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        DB::table('ra_branches')->where('id', $this->branch->id)->update(['hours_structured' => true, 'slot_minutes' => 60, 'slot_capacity' => 1, 'address' => '1 High St', 'postcode' => 'AB1 2CD', 'phone' => '0161 000 0000']);
        for ($d = 1; $d <= 7; $d++) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $this->branch->id, 'weekday' => $d, 'closed' => false, 'opens' => '10:00', 'closes' => '13:00', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->staff->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function on(): void
    {
        config(['ra_website_widget.widget_enabled' => true, 'ra_website_widget.appointments_enabled' => true, 'ra_website_widget.labels_enabled' => true]);
    }

    private function widget(array $extra = []): object
    {
        $this->actingAs($this->owner)->post('/pos/website/widget', $extra + ['name' => 'Main site', 'allowed_origins' => "https://www.widgetshop.co.uk\nhttps://widgetshop.co.uk/",
            'booking_enabled' => 1, 'tracker_enabled' => 1])->assertRedirect('/pos/website/widget');
        return DB::table('ra_website_widgets')->orderByDesc('id')->first();
    }

    private function token(object $w): string
    {
        return RaWebsiteWidget::formToken($w, time() - 30);
    }

    private function booking(object $w, array $extra = []): array
    {
        return $extra + ['form_token' => $this->token($w), 'branch_id' => $this->branch->id, 'appointment_at' => '2026-12-16T11:00:00+00:00',
            'customer_name' => 'Sam Patel', 'customer_phone' => '07700 900123', 'customer_email' => 'sam@example.test',
            'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'issue' => 'Cracked screen after a drop', 'consent' => 1];
    }

    public function test_everything_is_off_by_default(): void
    {
        $this->actingAs($this->owner)->get('/pos/website/widget')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/appointments')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/labels')->assertForbidden();
        $this->get('/pos/w/'.str_repeat('a', 32))->assertNotFound();
        // Slots are unchanged while appointment tools are off, even with a blocked date on file.
        DB::table('ra_branch_blocked_dates')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'blocked_on' => '2026-12-16', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertCount(3, app(\App\Services\RaWebsiteSettings::class)->slots($this->shop->id, $this->branch->id, '2026-12-16'));
    }

    public function test_owner_sets_up_a_widget_limited_to_their_websites(): void
    {
        $this->on();
        $this->actingAs($this->staff)->post('/pos/website/widget', ['name' => 'X', 'allowed_origins' => 'https://a.example', 'booking_enabled' => 1])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/website/widget', ['name' => 'X', 'allowed_origins' => 'http://insecure.example', 'booking_enabled' => 1])->assertSessionHasErrors('allowed_origins');
        $this->actingAs($this->owner)->post('/pos/website/widget', ['name' => 'X', 'allowed_origins' => 'https://192.168.1.10', 'booking_enabled' => 1])->assertSessionHasErrors('allowed_origins');
        $w = $this->widget();
        $this->assertSame(['https://www.widgetshop.co.uk', 'https://widgetshop.co.uk'], json_decode($w->allowed_origins, true));
        $this->actingAs($this->owner)->get('/pos/website/widget')->assertOk()->assertSee('/pos/w/'.$w->public_key.'.js', false);

        $this->get('/pos/w/'.$w->public_key.'.js')->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=utf-8')->assertSee('/pos/w/'.$w->public_key, false);
        $page = $this->get('/pos/w/'.$w->public_key)->assertOk()->assertSee('Book a repair at Widget Shop')->assertSee('Track a repair');
        $this->assertSame("frame-ancestors 'self' https://www.widgetshop.co.uk https://widgetshop.co.uk", $page->headers->get('Content-Security-Policy'));
        $this->assertNull($page->headers->get('X-Frame-Options'));

        $this->actingAs($this->owner)->post('/pos/website/widget/'.$w->id.'/toggle', ['active' => 0])->assertRedirect();
        $this->get('/pos/w/'.$w->public_key)->assertNotFound()->assertSee('isn\'t available', false);
    }

    public function test_customer_books_a_slot_and_the_slot_fills(): void
    {
        $this->on();
        Mail::fake();
        $w = $this->widget();
        $slots = $this->getJson('/pos/w/'.$w->public_key.'/slots?branch_id='.$this->branch->id.'&date=2026-12-16')->assertOk()->json('data');
        $this->assertSame(['10:00', '11:00', '12:00'], array_column($slots, 'time'));

        // No session cookie, no CSRF token: the signed form token is what counts.
        $this->post('/pos/w/'.$w->public_key.'/book', $this->booking($w))->assertOk()->assertSee('your booking has been sent')->assertSee('WEB-');
        $req = DB::table('ra_public_repair_requests')->first();
        $this->assertSame('pending', $req->status);
        $this->assertSame((int) $w->id, (int) $req->ra_website_widget_id);
        $this->assertSame('2026-12-16 11:00:00', $req->appointment_at);
        $this->assertSame('in_store', $req->service_method);

        $slots = $this->getJson('/pos/w/'.$w->public_key.'/slots?branch_id='.$this->branch->id.'&date=2026-12-16')->json('data');
        $this->assertSame(['10:00', '12:00'], array_column($slots, 'time'));
        $this->post('/pos/w/'.$w->public_key.'/book', $this->booking($w, ['customer_phone' => '07700 900999']))->assertStatus(422)->assertSee('no longer available');

        // Bad or missing token, honeypot, no consent.
        $this->post('/pos/w/'.$w->public_key.'/book', $this->booking($w, ['form_token' => 'nope', 'appointment_at' => '2026-12-16T12:00:00+00:00']))->assertStatus(422)->assertSee('expired');
        $this->post('/pos/w/'.$w->public_key.'/book', $this->booking($w, ['form_token' => RaWebsiteWidget::formToken($w), 'appointment_at' => '2026-12-16T12:00:00+00:00']))->assertStatus(422);
        $this->post('/pos/w/'.$w->public_key.'/book', $this->booking($w, ['website' => 'http://spam', 'appointment_at' => '2026-12-16T12:00:00+00:00']))->assertStatus(422);
        $this->post('/pos/w/'.$w->public_key.'/book', $this->booking($w, ['consent' => null, 'appointment_at' => '2026-12-16T12:00:00+00:00']))->assertStatus(422)->assertSee('Please tick the box');
        $this->assertSame(1, DB::table('ra_public_repair_requests')->count());
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'website_widget.booking')->exists());
    }

    public function test_tracker_needs_the_matching_phone_and_says_the_same_for_every_miss(): void
    {
        $this->on();
        config(['ra_customer_comms.links_enabled' => true]);
        $w = $this->widget();
        $cust = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Jo Bloggs', 'phone' => '+44 7700 900123', 'created_at' => now(), 'updated_at' => now()]);
        $repair = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_customer_id' => $cust,
            'device_brand' => 'Samsung', 'device_model' => 'S22', 'fault' => 'Battery', 'status' => 'in_progress', 'created_at' => now(), 'updated_at' => now()]);
        $miss = 'We couldn&#039;t find a repair';
        $this->post('/pos/w/'.$w->public_key.'/track', ['form_token' => $this->token($w), 'reference' => 'RA-R'.$repair, 'phone' => '07700 900000'])->assertStatus(422)->assertSee($miss, false);
        $this->post('/pos/w/'.$w->public_key.'/track', ['form_token' => $this->token($w), 'reference' => 'RA-R999999', 'phone' => '07700 900123'])->assertStatus(422)->assertSee($miss, false);
        $ok = $this->post('/pos/w/'.$w->public_key.'/track', ['form_token' => $this->token($w), 'reference' => 'ra-r'.$repair, 'phone' => '07700900123'])->assertOk();
        $ok->assertSee('Samsung S22')->assertSee('See full repair details')->assertDontSee('Jo Bloggs');

        // Another shop's repair is never found through this widget.
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $ob = RaBranch::create(['ra_shop_id' => $other->id, 'name' => 'Other', 'is_active' => true]);
        $oc = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $other->id, 'name' => 'X', 'phone' => '07700 900123', 'created_at' => now(), 'updated_at' => now()]);
        $or = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $other->id, 'ra_branch_id' => $ob->id, 'ra_customer_id' => $oc, 'device_brand' => 'X', 'device_model' => 'Y', 'fault' => 'Z', 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/pos/w/'.$w->public_key.'/track', ['form_token' => $this->token($w), 'reference' => 'RA-R'.$or, 'phone' => '07700 900123'])->assertStatus(422);

        // Too many tries from one address.
        for ($i = 0; $i < 7; $i++) $this->post('/pos/w/'.$w->public_key.'/track', ['form_token' => $this->token($w), 'reference' => 'RA-R1', 'phone' => '07700 900000']);
        $this->post('/pos/w/'.$w->public_key.'/track', ['form_token' => $this->token($w), 'reference' => 'ra-r'.$repair, 'phone' => '07700900123'])->assertStatus(422)->assertSee('Too many tries');
    }

    public function test_blocked_dates_and_daily_caps_close_slots(): void
    {
        $this->on();
        $w = $this->widget();
        $this->actingAs($this->staff)->post('/pos/appointments/blocked', ['branch_id' => $this->branch->id, 'blocked_on' => '2026-12-17'])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/appointments/blocked', ['branch_id' => $this->branch->id, 'blocked_on' => '2026-12-17', 'reason' => 'Stocktake'])->assertRedirect();
        $this->assertSame([], app(\App\Services\RaWebsiteSettings::class)->slots($this->shop->id, $this->branch->id, '2026-12-17'));

        $this->actingAs($this->owner)->post('/pos/appointments/cap', ['branch_id' => $this->branch->id, 'daily_cap' => 1])->assertRedirect();
        $this->post('/pos/w/'.$w->public_key.'/book', $this->booking($w))->assertOk();
        $this->assertSame([], $this->getJson('/pos/w/'.$w->public_key.'/slots?branch_id='.$this->branch->id.'&date=2026-12-16')->json('data'));
        $this->post('/pos/w/'.$w->public_key.'/book', $this->booking($w, ['appointment_at' => '2026-12-16T12:00:00+00:00', 'customer_phone' => '07700 900555']))->assertStatus(422);

        // A day closed after a booking was made lists that booking for staff to call.
        $this->actingAs($this->owner)->post('/pos/appointments/blocked', ['branch_id' => $this->branch->id, 'blocked_on' => '2026-12-16'])->assertRedirect();
        $this->actingAs($this->owner)->get('/pos/appointments')->assertOk()->assertSee('Bookings on closed days')->assertSee('Sam Patel');
        $id = DB::table('ra_branch_blocked_dates')->where('blocked_on', '2026-12-17')->value('id');
        $this->actingAs($this->owner)->post('/pos/appointments/blocked/'.$id.'/remove')->assertRedirect();
        $this->assertCount(3, app(\App\Services\RaWebsiteSettings::class)->slots($this->shop->id, $this->branch->id, '2026-12-17'));
    }

    public function test_reminders_go_once_and_only_for_bookings_after_switch_on(): void
    {
        $this->on();
        Mail::fake();
        $mk = fn ($ref, $at, $created, $email = 'c@example.test', $status = 'pending') => DB::table('ra_public_repair_requests')->insertGetId([
            'ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'reference' => $ref, 'customer_name' => 'C', 'customer_phone' => '07700 900123',
            'customer_email' => $email, 'device_brand' => 'Apple', 'device_model' => 'iPhone', 'issue' => 'Broken screen glass', 'status' => $status,
            'appointment_at' => $at, 'created_at' => $created, 'updated_at' => $created]);
        $old = $mk('WEB-OLD000000000', '2026-12-16 07:00:00', now()->subDay());
        $this->assertSame(['sent' => 0, 'failed' => 0], RaAppointments::sendReminders());
        $this->actingAs($this->staff)->post('/pos/appointments/reminders', ['reminders_enabled' => 1, 'reminder_hours' => 24])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/appointments/reminders', ['reminders_enabled' => 1, 'reminder_hours' => 24])->assertRedirect();
        Carbon::setTestNow(now()->addMinute());
        $mk('WEB-DUE000000000', '2026-12-16 08:00:00', now());
        $mk('WEB-FAR000000000', '2026-12-18 10:00:00', now());
        $mk('WEB-NOMAIL000000', '2026-12-16 08:30:00', now(), null);
        $mk('WEB-SOON00000000', '2026-12-15 10:00:00', now());
        $mk('WEB-CANCEL000000', '2026-12-16 08:45:00', now(), 'x@example.test', 'cancelled');
        $this->artisan('ra:appointment-reminders')->expectsOutputToContain('Reminders sent: 1')->assertSuccessful();
        $this->assertSame(['sent' => 0, 'failed' => 0], RaAppointments::sendReminders());
        $this->assertSame(1, DB::table('ra_appointment_reminders')->where('status', 'sent')->count());
        $this->assertNotNull(DB::table('ra_appointment_reminders')->where('ra_public_repair_request_id', '!=', $old)->value('sent_at'));
    }

    public function test_labels_print_barcodes_for_products_and_own_branch_repairs(): void
    {
        $this->on();
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'CASE-13', 'barcode' => '5012345678900', 'name' => 'iPhone 13 case',
            'price_pence' => 1299, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $cust = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Jo Bloggs', 'phone' => '07700 900123', 'created_at' => now(), 'updated_at' => now()]);
        $repair = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_customer_id' => $cust,
            'device_brand' => 'Google', 'device_model' => 'Pixel 7', 'fault' => 'Port', 'created_at' => now(), 'updated_at' => now()]);
        $b2 = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Other branch', 'is_active' => true]);
        $hidden = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $b2->id, 'ra_customer_id' => $cust,
            'device_brand' => 'Nokia', 'device_model' => '3310', 'fault' => 'Port', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->staff)->get('/pos/labels?q=CASE')->assertOk()->assertSee('iPhone 13 case');
        $r = $this->actingAs($this->staff)->post('/pos/labels/print', ['copies' => [$p => 3], 'repairs' => "RA-R{$repair}, RA-R{$hidden}", 'layout' => 'a4_65', 'show_price' => 1])->assertOk();
        $r->assertSee('£12.99')->assertSee('5012345678900')->assertSee('Pixel 7')->assertSee('Jo · in')->assertDontSee('Bloggs')->assertDontSee('Nokia')->assertSee('4 labels');
        $this->assertSame(4, substr_count($r->getContent(), '<svg'));
        $this->actingAs($this->staff)->post('/pos/labels/print', ['copies' => [$p => 0], 'layout' => 'a4_65'])->assertSessionHasErrors('copies');
    }

    public function test_code128_checksum_and_widths(): void
    {
        // Start B (104) + "RA" + check + stop: R=50, A=33, check (104+50*1+33*2)%103=14.
        $w = RaCode128::widths('RA');
        $this->assertSame(11 * 4 + 13, array_sum($w));
        $this->assertSame([2, 1, 1, 2, 1, 4], array_slice($w, 0, 6));   // start B
        $this->assertSame([1, 2, 2, 2, 3, 1], array_slice($w, 18, 6));  // value 14
        $this->assertSame([2, 3, 3, 1, 1, 1, 2], array_slice($w, -7));  // stop
        $this->assertFalse(RaCode128::encodable("caf\u{e9}"));
    }
}
