<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaRepairAftercare as A;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Artisan, DB, Mail};
use Tests\TestCase;

class RaRepairAftercareTest extends TestCase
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
        config(['mail.default' => 'array']);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix Phones', 'slug' => 'fix-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'city' => 'Leeds', 'phone' => '0113 000 0000', 'is_active' => 1] + $now);
        $mk = fn ($role, $email, $shop = null) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop ?? $this->shop]);
        $this->owner = $mk('owner', 'owner@fix.test');
        $this->cashier = $mk('cashier', 'cashier@fix.test');
        $this->technician = $mk('technician', 'tech@fix.test');
        foreach ([$this->cashier, $this->technician] as $u) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $u->id] + $now);
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sam Sample', 'phone' => '07700 900123', 'email' => 'sam@example.test'] + $now);
        $this->repair = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_customer_id' => $this->customer,
            'created_by' => $this->owner->id, 'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'fault' => 'Cracked screen', 'status' => 'in_progress'] + $now);
    }

    private function on(): void
    {
        config(['ra_aftercare.passcodes_enabled' => true, 'ra_aftercare.waivers_enabled' => true, 'ra_aftercare.reviews_enabled' => true]);
    }

    private function moveTo(string $to): void
    {
        $from = DB::table('ra_repairs')->where('id', $this->repair)->value('status');
        DB::table('ra_repairs')->where('id', $this->repair)->update(['status' => $to]);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $this->repair, 'user_id' => $this->owner->id, 'old_status' => $from, 'new_status' => $to,
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function sentMail()
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages();
    }

    public function test_everything_is_off_by_default(): void
    {
        $this->assertFalse(A::anyOn());
        $this->actingAs($this->owner)->get("/pos/repairs/{$this->repair}/aftercare")->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/repair-forms')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/reviews')->assertForbidden();
        $this->artisan('ra:repair-aftercare')->assertSuccessful();
        $this->assertSame(0, DB::table('ra_review_requests')->count());
    }

    public function test_passcode_is_encrypted_shown_with_a_record_and_deleted_on_collection(): void
    {
        $this->on();
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/aftercare/passcode", ['kind' => 'pin', 'secret' => '12ab'])->assertSessionHasErrors('secret');
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/aftercare/passcode", ['kind' => 'pattern', 'secret' => '7 4 1 2 3'])->assertRedirect();
        $row = DB::table('ra_repair_device_access')->where('ra_repair_id', $this->repair)->first();
        $this->assertStringNotContainsString('7-4-1-2-3', $row->secret_encrypted);

        $page = $this->actingAs($this->technician)->get("/pos/repairs/{$this->repair}/aftercare")->assertOk();
        $page->assertDontSee('7-4-1-2-3');
        $this->actingAs($this->technician)->post("/pos/repairs/{$this->repair}/aftercare/passcode/show")->assertOk()->assertSee('7-4-1-2-3')
            ->assertSessionMissing('revealed')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(1, (int) DB::table('ra_repair_device_access')->where('id', $row->id)->value('views'));
        $this->assertSame((int) $this->technician->id, (int) DB::table('ra_audit_logs')->where('action', 'repair.passcode_viewed')->value('actor_id'));

        $this->moveTo('collected');
        $this->artisan('ra:repair-aftercare')->assertSuccessful();
        $row = DB::table('ra_repair_device_access')->where('id', $row->id)->first();
        $this->assertNull($row->secret_encrypted);
        $this->assertSame('repair_closed', $row->wipe_reason);
        $this->actingAs($this->owner)->post("/pos/repairs/{$this->repair}/aftercare/passcode/show")->assertNotFound();
        $this->actingAs($this->owner)->post("/pos/repairs/{$this->repair}/aftercare/passcode", ['kind' => 'pin', 'secret' => '1234'])->assertStatus(409);
    }

    public function test_passcode_wipe_runs_even_when_switched_off_later(): void
    {
        $this->on();
        A::savePasscode(DB::table('ra_repairs')->find($this->repair), 'pin', '123456', $this->owner->id);
        config(['ra_aftercare.passcodes_enabled' => false]);
        $this->moveTo('cancelled');
        $this->artisan('ra:repair-aftercare')->assertSuccessful();
        $this->assertNull(DB::table('ra_repair_device_access')->value('secret_encrypted'));
    }

    public function test_other_shops_cannot_see_the_repair(): void
    {
        $this->on();
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other', 'contact_email' => 'x@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $stranger = User::query()->forceCreate(['name' => 'Stranger', 'email' => 's@other.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $other]);
        $this->actingAs($stranger)->get("/pos/repairs/{$this->repair}/aftercare")->assertNotFound();
        $this->actingAs($stranger)->post("/pos/repairs/{$this->repair}/aftercare/passcode/show")->assertNotFound();
    }

    public function test_forms_keep_the_wording_the_customer_agreed_to(): void
    {
        $this->on();
        $this->actingAs($this->cashier)->get('/pos/repair-forms')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/repair-forms', ['title' => 'Data loss', 'body' => 'We are not responsible for data lost during the repair.',
            'active' => 1, 'required' => 1])->assertRedirect();
        $t = DB::table('ra_waiver_templates')->first();
        $repair = DB::table('ra_repairs')->find($this->repair);
        $this->assertCount(1, A::missingRequired($repair));

        $this->actingAs($this->cashier)->get("/pos/repairs/{$this->repair}/forms/{$t->id}")->assertOk()->assertSee('not responsible for data lost');
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/forms/{$t->id}", ['signed_name' => 'Sam Sample'])->assertSessionHasErrors('agree');
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/forms/{$t->id}", ['signed_name' => 'Sam  Sample', 'agree' => 1])->assertRedirect();
        $this->actingAs($this->cashier)->post("/pos/repairs/{$this->repair}/forms/{$t->id}", ['signed_name' => 'Sam Sample', 'agree' => 1])->assertStatus(409);
        $this->assertCount(0, A::missingRequired($repair));

        $this->actingAs($this->owner)->post('/pos/repair-forms', ['id' => $t->id, 'title' => 'Data loss', 'body' => 'New wording: back up your phone before handing it in.',
            'active' => 1, 'required' => 1])->assertRedirect();
        $this->assertSame(2, (int) DB::table('ra_waiver_templates')->where('id', $t->id)->value('version'));
        $signed = DB::table('ra_repair_waivers')->first();
        $this->assertSame('Sam Sample', $signed->signed_name);
        $this->assertStringContainsString('not responsible for data lost', $signed->body);
        $this->assertSame(hash('sha256', $signed->body), $signed->body_sha256);
        $this->assertCount(1, A::missingRequired($repair));
    }

    public function test_review_request_is_emailed_after_collection_with_a_stop_link(): void
    {
        $this->on();
        $this->moveTo('collected'); // before requests were turned on, so never asked
        DB::table('ra_repairs')->where('id', $this->repair)->update(['status' => 'in_progress']);
        $this->travel(1)->hours();
        $this->actingAs($this->owner)->post('/pos/reviews', ['enabled' => 1, 'channel' => 'email', 'delay_hours' => 2,
            'review_url' => 'https://g.page/r/fix-phones/review'])->assertRedirect();
        $this->travel(1)->minutes();
        $this->artisan('ra:repair-aftercare')->assertSuccessful();
        $this->assertSame(0, DB::table('ra_review_requests')->count());

        $this->moveTo('collected');
        $this->artisan('ra:repair-aftercare')->assertSuccessful();
        $this->assertSame('queued', DB::table('ra_review_requests')->value('status'));
        $this->assertCount(0, $this->sentMail());

        $this->travel(3)->hours();
        $this->artisan('ra:repair-aftercare')->assertSuccessful();
        $this->assertSame('sent', DB::table('ra_review_requests')->value('status'));
        $mail = $this->sentMail();
        $this->assertCount(1, $mail);
        $text = $mail[0]->getOriginalMessage()->getTextBody();
        $this->assertStringContainsString('https://g.page/r/fix-phones/review', $text);
        $this->assertStringContainsString('Hi Sam', $text);
        $this->artisan('ra:repair-aftercare')->assertSuccessful();
        $this->assertCount(1, $this->sentMail());

        preg_match('#(https?://\S+/pos/c/reviews/stop/\S+)#', $text, $m);
        $url = $m[1];
        $this->get(preg_replace('/signature=[^&]+/', 'signature=bad', $url))->assertForbidden();
        $this->get($url)->assertOk()->assertSee('Stop review requests');
        $this->assertTrue(A::wantsReviews($this->shop, $this->customer));
        $this->post($url)->assertOk()->assertSee('won');
        $this->assertFalse(A::wantsReviews($this->shop, $this->customer));
    }

    public function test_trustpilot_invitation_address_is_copied_only_when_its_switch_is_on(): void
    {
        $this->on();
        $form = ['enabled' => 1, 'channel' => 'email', 'delay_hours' => 0, 'review_url' => 'https://g.page/r/x', 'trustpilot_bcc' => 'fixphones.co.uk+abc123@invite.trustpilot.com'];
        // Switch off: the field is ignored and not shown.
        $this->actingAs($this->owner)->post('/pos/reviews', $form)->assertRedirect();
        $this->assertNull(DB::table('ra_review_settings')->value('trustpilot_bcc'));
        $this->actingAs($this->owner)->get('/pos/reviews')->assertOk()->assertDontSee('Trustpilot invitation address');
        config(['ra_aftercare.trustpilot_enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/reviews')->assertOk()->assertSee('Trustpilot invitation address');
        $this->actingAs($this->owner)->post('/pos/reviews', ['trustpilot_bcc' => 'someone@example.test'] + $form)->assertSessionHasErrors('trustpilot_bcc');
        $this->actingAs($this->owner)->post('/pos/reviews', $form)->assertSessionHasNoErrors();
        $this->assertSame('fixphones.co.uk+abc123@invite.trustpilot.com', DB::table('ra_review_settings')->value('trustpilot_bcc'));
        $this->travel(1)->minutes();
        $this->moveTo('collected');
        A::queueReviews();
        A::sendDue();
        $mail = $this->sentMail();
        $this->assertCount(1, $mail);
        $msg = $mail[0]->getOriginalMessage();
        $this->assertSame(['fixphones.co.uk+abc123@invite.trustpilot.com'], array_map(fn ($a) => $a->getAddress(), $msg->getBcc()));
        $this->assertSame('RA-R'.$this->repair, $msg->getHeaders()->get('X-Ra-Reference')->getBodyAsString());
        // Switching Trustpilot off stops the copy at once.
        config(['ra_aftercare.trustpilot_enabled' => false]);
        DB::table('ra_review_requests')->update(['status' => 'queued']);
        A::sendDue();
        $this->assertSame([], $this->sentMail()[1]->getOriginalMessage()->getBcc());
    }

    public function test_customers_who_said_no_or_have_no_text_consent_are_skipped(): void
    {
        $this->on();
        A::saveReviewSettings($this->shop, ['enabled' => 1, 'channel' => 'sms', 'delay_hours' => 0, 'review_url' => 'https://g.page/r/x'], $this->owner->id);
        $this->travel(1)->minutes();
        $this->moveTo('collected');
        A::queueReviews();
        A::sendDue();
        $this->assertSame('no_sms_consent', DB::table('ra_review_requests')->value('skip_reason'));

        DB::table('ra_review_requests')->delete();
        A::setReviewPreference($this->shop, $this->customer, false, 'staff', $this->owner->id);
        A::queueReviews();
        A::sendDue();
        $this->assertSame('customer_opted_out', DB::table('ra_review_requests')->value('skip_reason'));
        $this->assertSame(0, DB::table('ra_sms_outbox')->count());
    }

    public function test_review_text_goes_to_the_sms_queue_when_the_customer_agreed_to_texts(): void
    {
        $this->on();
        config(['ra_customer_comms.sms_enabled' => true]);
        A::saveReviewSettings($this->shop, ['enabled' => 1, 'channel' => 'sms', 'delay_hours' => 0, 'review_url' => 'https://g.page/r/x'], $this->owner->id);
        DB::table('ra_sms_preferences')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_repair_id' => $this->repair,
            'ra_customer_id' => $this->customer, 'phone_e164' => '+447700900123', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->travel(1)->minutes();
        $this->moveTo('collected');
        $this->artisan('ra:repair-aftercare')->assertSuccessful();
        $q = DB::table('ra_review_requests')->first();
        $this->assertSame('sent', $q->status);
        $sms = DB::table('ra_sms_outbox')->where('id', $q->ra_sms_outbox_id)->first();
        $this->assertSame('pending', $sms->status);
        $this->assertStringContainsString('https://g.page/r/x', $sms->body);
    }

    public function test_erasing_a_customer_removes_passcodes_and_names_on_forms(): void
    {
        $this->on();
        config(['ra_customer_comms.erasure_enabled' => true]);
        $repair = DB::table('ra_repairs')->find($this->repair);
        A::savePasscode($repair, 'pin', '4321', $this->owner->id);
        $t = A::saveTemplate($this->shop, null, ['title' => 'Water damage', 'body' => 'Water damaged phones may stop working during repair.', 'active' => 1], $this->owner->id);
        A::accept($repair, $t, 'Sam Sample', $this->cashier->id, '127.0.0.1');
        $this->moveTo('collected');
        \App\Services\RaCustomerErasure::erase($this->shop, $this->customer, $this->owner->id, 'REQ-1', '2026-12-15');
        $this->assertNull(DB::table('ra_repair_device_access')->value('secret_encrypted'));
        $this->assertSame('Erased customer', DB::table('ra_repair_waivers')->value('signed_name'));
        $this->assertNull(DB::table('ra_repair_waivers')->value('ip_hash'));
    }
}
