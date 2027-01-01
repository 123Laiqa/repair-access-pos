<?php

namespace Tests\Feature;

use App\Services\RaSalesIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Http};
use Tests\TestCase;

final class RaSalesIntakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_form_is_off_and_host_scoped_then_records_demo_once(): void
    {
        Http::preventStrayRequests();
        $this->get('/sales-enquiry')->assertNotFound();
        config(['ra_sales_intake.enabled'=>true, 'ra_sales_intake.host'=>'other.example.test']);
        $this->get('/sales-enquiry')->assertNotFound();
        config(['ra_sales_intake.host'=>'localhost']);
        $this->get('/sales-enquiry?kind=demo')->assertOk()->assertSee('Request a demo');
        $d = ['business'=>'Synthetic Repairs','contact'=>'Test Person','email'=>'sample@example.test','message'=>'A demo please'];
        $this->post('/sales-enquiry', $d)->assertStatus(422);
        $this->travel(3)->seconds();
        $this->post('/sales-enquiry', $d + ['website'=>'spam'])->assertSessionHasErrors('website');
        $this->post('/sales-enquiry', $d)->assertRedirect(route('ra.sales.intake.received'));
        $this->post('/sales-enquiry', $d)->assertStatus(422);
        $row = DB::table('ra_sales_intake_outbox')->sole();
        $this->assertSame('demo', $row->kind);
        $this->assertStringNotContainsString('sample@example.test',$row->payload);
        $this->assertSame('sample@example.test',json_decode(Crypt::decryptString($row->payload),true)['email']);
    }

    public function test_actual_trial_provisioning_is_reconciled_only_after_success(): void
    {
        Http::preventStrayRequests();
        \Illuminate\Support\Facades\Mail::fake();
        config(['ra_sales_intake.enabled'=>true, 'ra_sales_intake.signup_since'=>now()->subDay()->format('Y-m-d\TH:i:s\Z'),
            'ra_trial.enabled'=>true, 'ra_trial.show_test_links'=>true, 'ra_trial.mailer'=>'array', 'ra_trial.gateway'=>'auto', 'ra_trial.schedule'=>'monthly_v1']);
        $trial = app(\App\Services\RaTrialSignup::class);
        $start = $trial->start(['shop_name'=>'Synthetic Shop','owner_name'=>'Test Person','email'=>'owner@example.test','slug'=>'synthetic-shop',
            'business_mode'=>'retail','password'=>'a-long-test-password','phone'=>'07000 000000']);
        $this->assertSame(0, RaSalesIntake::scan());
        preg_match('~/verify/([A-Za-z0-9]{48})~', $start['verify_url'], $m);
        $trial->verify($m[1]);
        $this->assertSame(0, RaSalesIntake::scan());
        DB::table('ra_trial_signups')->where('id',$start['signup']->id)->update(['status'=>'payment_ready','payment_gateway'=>'free','first_charge_on'=>now()->addDays(30)->toDateString()]);
        $done = $trial->provision($start['signup']->id);
        $this->assertSame('provisioned', $done->status);
        $this->assertSame(1, RaSalesIntake::scan());
        $row = DB::table('ra_sales_intake_outbox')->sole();
        $this->assertSame($done->public_id, $row->source_id);
        $payload = json_decode(Crypt::decryptString($row->payload),true);
        $this->assertSame(['business','contact','email','phone','business_mode','shop_id'], array_keys($payload));
        $this->assertSame($done->ra_shop_id,$payload['shop_id']);
        $this->assertSame(0, RaSalesIntake::scan());
    }

    public function test_delivery_failure_retry_and_exact_acknowledgment(): void
    {
        config(['ra_sales_intake.enabled'=>true, 'services.crm'=>['url'=>'https://crm.example.test','installation'=>'synthetic','secret'=>'synthetic-key']]);
        $id = '70ec092a-644f-4a43-ac10-b6686098f7e1';
        RaSalesIntake::queue($id, 'enquiry', ['business'=>'Example','contact'=>'Example','email'=>'test@example.test','message'=>'A request']);
        Http::preventStrayRequests();
        Http::fake(['https://crm.example.test/*'=>Http::sequence()->push([],503)->push(['source_id'=>'wrong','result'=>'recorded'])->push(['source_id'=>$id,'result'=>'review'])]);
        $this->assertSame(1,RaSalesIntake::run()['failed']);
        $this->assertSame(0,RaSalesIntake::run()['failed']);
        $this->travel(6)->minutes();
        $this->assertSame(1,RaSalesIntake::run()['failed']);
        $this->travel(11)->minutes();
        $this->assertSame(1,RaSalesIntake::run()['delivered']);
        $row=DB::table('ra_sales_intake_outbox')->sole();
        $this->assertNull($row->payload);
        $this->assertSame('review',$row->last_result);
        $this->assertSame(0,RaSalesIntake::run()['delivered']);
        Http::assertSentCount(3);
        Http::assertSent(function ($r) use ($id) {
            $ts=$r->header('X-RA-Timestamp')[0];
            return $r->data()['source_id']===$id && hash_equals(hash_hmac('sha256',"$ts\nPOST\n/api/v1/sales-intake\n".hash('sha256',$r->body()),'synthetic-key'),$r->header('X-RA-Signature')[0]);
        });
    }

    public function test_split_staff_form_through_receipt(): void
    {
        Http::preventStrayRequests();
        \Illuminate\Support\Facades\Mail::fake();
        config(['ra_portals.enabled'=>true,'ra_portals.staff_host'=>'staff.example.test',
            'ra_portals.operator_host'=>'operator.example.test','ra_sales_intake.enabled'=>'1',
            'ra_sales_intake.host'=>'staff.example.test']);
        $url = 'https://staff.example.test/sales-enquiry';
        $this->get('http://staff.example.test/sales-enquiry')->assertNotFound();
        $this->get('https://operator.example.test/sales-enquiry')->assertNotFound();
        $this->get($url)->assertOk()->assertSee($url);
        $this->travel(3)->seconds();
        $this->post($url, ['business'=>'Fixture','contact'=>'Sample','email'=>'sample@example.test',
            'message'=>'Question'])->assertRedirect($url.'/received');
        $this->get($url.'/received')->assertOk();
        $this->assertDatabaseCount('ra_sales_intake_outbox',1);
        Http::assertNothingSent();
        \Illuminate\Support\Facades\Mail::assertNothingOutgoing();
    }
}
