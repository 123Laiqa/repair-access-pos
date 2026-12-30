<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\RaBranch;
use App\Services\RaPaidReceiptRecovery;
use App\Services\RaStripePaymentService;
use App\Services\StorefrontRequests;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class RaPaidReceiptRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private \Illuminate\Mail\Transport\ArrayTransport $sink;

    protected function setUp(): void
    {
        parent::setUp();
        StorefrontTenant::reset();
        config(['ra_website.booking_copies_enabled'=>true,'mail.default'=>'smtp','mail.mailers.smtp.transport'=>'smtp',
            'mail.from.address'=>'shop@example.test','ra_postcode.collection_payment_shop'=>0,
            'ra_postcode.collection_payment_enabled'=>false,'ra_postcode.reviewed_merchants'=>[],
            'ra_quick_models.targets'=>'','ra_stripe.website_checkout'=>false]);
        $this->travelTo(now()->setHour(12));
        $this->sink=new \Illuminate\Mail\Transport\ArrayTransport();
        $manager=new \Illuminate\Mail\MailManager($this->app);
        $manager->extend('smtp',fn()=>$this->sink);
        Mail::swap($manager);
        $this->mock(RaStripePaymentService::class,fn($m)=>$m->shouldNotReceive('clientForShop'));
        RaShop::query()->forceCreate(['id'=>3,'name'=>'Synthetic PhoneLabs','slug'=>'synthetic-phone-labs','contact_email'=>'shop@example.test','status'=>'approved']);
        RaBranch::query()->forceCreate(['id'=>4,'ra_shop_id'=>3,'name'=>'Synthetic branch','is_active'=>true]);
        DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id'=>\App\Support\RaShopFeatures::DEFAULT_PLAN,'feature'=>'website-customer-receipts']);
        foreach (['admin@example.test','second@example.test','fixture@example.test'] as $recipient)
            DB::table('ra_booking_recipients')->insert(['ra_shop_id'=>3,'ra_branch_id'=>4,'email'=>$recipient,
                'active'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

    private function row(array $p=[],array $fields=[],bool $paidAudit=true): object
    {
        $ref='REP-'.strtoupper(bin2hex(random_bytes(6)));
        $payment=array_replace(['mode'=>'live','status'=>'paid','stripe_account'=>'acct_synthetic','host'=>'testweb.phonelabs.co.uk',
            'checkout_style'=>'elements-endive','session_id'=>'cs_live_synthetic'.bin2hex(random_bytes(4)),
            'payment_intent'=>'pi_synthetic','amount_pence'=>900,'paid_pence'=>900,'paid_at'=>now()->toIso8601String(),'choice'=>'deposit'], $p);
        $details=['method'=>'collect','collection_payment'=>$payment,'brand'=>'Fixture','model'=>'Phone','service'=>'Screen',
            'visit'=>'2030-01-01 Morning','address'=>['line1'=>'Fixture Building','postcode'=>'ZZ1 1ZZ']];
        $id=StorefrontRequests::table()->insertGetId(array_replace(['ra_shop_id'=>3,'ra_branch_id'=>4,'request_key'=>(string)Str::uuid(),
            'fingerprint'=>str_repeat('0',64),'reference'=>$ref,'kind'=>'repair','status'=>'pending','customer_name'=>'Fixture Customer',
            'customer_email'=>'fixture@example.test','customer_phone'=>'07700900000','total_pence'=>9000,'details'=>json_encode($details),
            'email_state'=>'pending','created_at'=>now()->subHour(),'updated_at'=>now()->subHour()],$fields));
        DB::table('ra_public_repair_requests')->insert(['ra_shop_id'=>3,'ra_branch_id'=>4,'reference'=>$ref,'customer_name'=>'Fixture Customer',
            'customer_phone'=>'07700900000','customer_email'=>'fixture@example.test','device_brand'=>'Fixture','device_model'=>'Phone',
            'issue'=>'Screen','status'=>'pending','payment_state'=>'part_paid','created_at'=>now(),'updated_at'=>now()]);
        if ($paidAudit) DB::table('ra_audit_logs')->insert(['actor_id'=>null,'ra_shop_id'=>3,'action'=>'collection.payment_verified',
            'details'=>json_encode(['reference'=>$ref,'paid_pence'=>900]),'created_at'=>now(),'updated_at'=>now()]);
        return StorefrontRequests::table()->find($id);
    }

    private function copy(object $r,string $recipient,string $state,?int $attempt=1): void
    {
        DB::table('ra_booking_copy_deliveries')->insert(['ra_shop_id'=>3,'ra_branch_id'=>4,'source'=>'storefront','source_id'=>$r->id,
            'recipient'=>$recipient,'state'=>$state,'receipt_attempts'=>$attempt,'receipt_claimed_at'=>now()->subHour(),
            'created_at'=>now()->subHour(),'updated_at'=>now()->subHour(),'sent_at'=>$state==='sent'?now()->subHour():null]);
    }

    private function recipients(): array
    {
        return array_map(fn($m)=>$m->getOriginalMessage()->getTo()[0]->getAddress(),$this->sink->messages()->all());
    }

    private function state(object $r): string { return StorefrontRequests::table()->find($r->id)->email_state; }

    public function test_crash_after_verified_commit_reconciles_customer_and_both_admins_once_without_host_or_method(): void
    {
        $r=$this->row();
        $this->assertTrue(RaPaidReceiptRecovery::eligible($r));
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertSame(['fixture@example.test','admin@example.test','second@example.test'],$this->recipients());
        $this->assertSame('accepted',$this->state($r));
        $this->assertNotNull(StorefrontRequests::table()->find($r->id)->receipt_recovery_done_at);
        $this->assertSame('pending',StorefrontRequests::table()->find($r->id)->status);
        $this->travel(21)->minutes();
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertCount(3,$this->recipients());
    }

    public function test_later_shops_recover_a_fresh_payment_once_but_never_an_old_backlog(): void
    {
        RaShop::query()->forceCreate(['id'=>31,'name'=>'Later shop','slug'=>'later-shop','contact_email'=>'later@example.test','status'=>'approved']);
        RaBranch::query()->forceCreate(['id'=>35,'ra_shop_id'=>31,'name'=>'Later branch','is_active'=>true]);
        DB::table('ra_booking_recipients')->insert(['ra_shop_id'=>31,'ra_branch_id'=>35,'email'=>'later-admin@example.test',
            'active'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $make=function (\Illuminate\Support\Carbon $paidAt): object {
            $r=$this->row(['host'=>'testweb.fonehutoldham.com','payment_types'=>['card'],'signed_branch'=>35,'paid_at'=>$paidAt->toIso8601String()]);
            foreach (['ra_storefront_requests','ra_public_repair_requests'] as $table)
                DB::table($table)->where('reference',$r->reference)->update(['ra_shop_id'=>31,'ra_branch_id'=>35]);
            DB::table('ra_audit_logs')->where('details->reference',$r->reference)->update(['ra_shop_id'=>31]);
            return StorefrontRequests::table()->find($r->id);
        };
        $old=$make(now()->subHours(25)); $fresh=$make(now()->subHour());
        $this->assertFalse(RaPaidReceiptRecovery::eligible($old));
        $this->assertTrue(RaPaidReceiptRecovery::eligible($fresh));
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertSame(['fixture@example.test','later-admin@example.test'],$this->recipients());
        $this->assertSame('pending',$this->state($old));
        $this->travel(21)->minutes();
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertCount(2,$this->recipients());
    }

    public function test_retry_pretransport_claim_and_failed_admin_preserves_sent_and_does_not_retry_ambiguous_sending(): void
    {
        $r=$this->row([],['email_state'=>'claimed','receipt_attempts'=>1,'receipt_claimed_at'=>now()->subHour()]);
        $this->copy($r,'admin@example.test','sent');
        $this->copy($r,'second@example.test','failed');
        $ambiguous=$this->row([],['email_state'=>'sending','receipt_attempts'=>1,'receipt_claimed_at'=>now()->subHour()]);
        $this->copy($ambiguous,'admin@example.test','sending');
        $this->copy($ambiguous,'second@example.test','sent');
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertSame(['fixture@example.test','second@example.test'],$this->recipients());
        $this->assertSame('accepted',$this->state($r));
        $this->assertSame('uncertain',$this->state($ambiguous));
        $this->assertSame('uncertain',DB::table('ra_booking_copy_deliveries')->where('source_id',$ambiguous->id)->where('recipient','admin@example.test')->value('state'));
    }

    public function test_known_failure_retries_after_backoff_and_preserves_other_recipient(): void
    {
        $r=$this->row();
        $fail=true;
        Event::listen(\Illuminate\Mail\Events\MessageSending::class,function($event) use (&$fail) {
            if ($fail && $event->message->getTo()[0]->getAddress()==='fixture@example.test') {
                $fail=false; throw new \RuntimeException('Synthetic pretransport mail failure');
            }
        });
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertSame('failed',$this->state($r));
        $this->assertSame(['admin@example.test','second@example.test'],$this->recipients());
        $this->travel(6)->minutes();
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertCount(2,$this->recipients());
        $this->travel(15)->minutes();
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertSame(['admin@example.test','second@example.test','fixture@example.test'],$this->recipients());
        $this->assertSame('accepted',$this->state($r));
    }

    public function test_after_transport_callback_exception_is_ambiguous_and_never_retried(): void
    {
        $r=$this->row();
        Event::listen(\Illuminate\Mail\Events\MessageSent::class,function($event) {
            if ($event->message->getTo()[0]->getAddress()==='fixture@example.test')
                throw new \RuntimeException('Synthetic failure after acceptance');
        });
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertSame('uncertain',$this->state($r));
        $this->assertSame(['fixture@example.test','admin@example.test','second@example.test'],$this->recipients());
        $this->travel(21)->minutes();
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertCount(3,$this->recipients());
    }

    public function test_invalid_amount_host_audit_and_wrong_branch_are_not_retried(): void
    {
        $invalid=[
            $this->row(['host'=>'phonelabs.co.uk']),
            $this->row(['paid_pence'=>901]),
            $this->row([],[],false),
            $this->row([],['ra_branch_id'=>999]),
        ];
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertSame([],$this->recipients());
        foreach($invalid as $r) $this->assertSame('pending',$this->state($r));
        $this->assertSame(0,DB::table('ra_booking_copy_deliveries')->count());
    }

    public function test_upgrade_preserves_existing_accepted_and_sent_states(): void
    {
        $r=$this->row([],['email_state'=>'accepted','email_sent_at'=>now()]);
        $this->copy($r,'admin@example.test','sent');
        $migration=require database_path('migrations/2026_12_31_140000_add_paid_receipt_recovery_claims.php');
        $migration->down(); $migration->up();
        $this->assertSame('accepted',$this->state($r));
        $this->assertSame('sent',DB::table('ra_booking_copy_deliveries')->where('source_id',$r->id)->value('state'));
        $this->artisan('ra:collection-payment-reconcile')->assertSuccessful();
        $this->assertSame(['second@example.test'],$this->recipients());
    }
}
