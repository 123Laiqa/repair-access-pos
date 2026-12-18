<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Retail <-> trade tracking (18 Dec 2026). Synthetic data only. */
class RaTradeTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected RaShop $retail; protected User $retailOwner; protected User $retailManager;
    protected RaShop $trader; protected User $traderOwner;
    protected RaShop $other; protected User $otherOwner;
    protected int $provider; protected int $service; protected int $repair; protected int $otherRepair;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trade_tracking.enabled' => true, 'ra_trade_tracking.mail_auto_send' => false]);
        $this->retail = $this->shop('Sample Retail Shop', 'retail');
        $this->retailOwner = $this->user('owner', $this->retail->id);
        $this->retailManager = $this->user('manager', $this->retail->id);
        $this->trader = $this->shop('Sample Trade Workshop', 'trade');
        $this->traderOwner = $this->user('owner', $this->trader->id);
        $this->other = $this->shop('Sample Other Shop', 'retail');
        $this->otherOwner = $this->user('owner', $this->other->id);

        $this->provider = DB::table('ra_trade_provider_applications')->insertGetId(['ra_shop_id' => $this->trader->id, 'application_type' => 'existing_shop',
            'business_name' => 'Sample Trade Workshop', 'contact_name' => 'Sample', 'contact_email' => 'workshop@example.test', 'contact_phone' => '0100 000 000',
            'workshop_address' => '1 Sample Street', 'city' => 'Sampleton', 'postcode' => 'ZZ1 1ZZ', 'specialisms' => 'Screens', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_trade_provider_profiles')->insert(['application_id' => $this->provider, 'ra_shop_id' => $this->trader->id, 'is_listed' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->service = DB::table('ra_trade_provider_services')->insertGetId(['application_id' => $this->provider, 'device_type' => 'Phone', 'repair_name' => 'Screen',
            'pricing_type' => 'fixed', 'price_pence' => 4500, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_trade_provider_methods')->insert(['application_id' => $this->provider, 'method' => 'postal_repair', 'enabled' => true, 'charge_pence' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->repair = $this->repairFor($this->retail->id);
        $this->otherRepair = $this->repairFor($this->other->id);
    }

    private function shop(string $name, string $mode): RaShop
    {
        return RaShop::create(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => Str::slug($name).'@example.test', 'status' => 'approved', 'business_mode' => $mode]);
    }

    private function user(string $role, int $shop): User
    {
        return User::create(['name' => ucfirst($role).' '.$shop, 'email' => $role.$shop.'@example.test', 'password' => 'test-password-123456',
            'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function repairFor(int $shop): int
    {
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Main', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Sample Customer', 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_customer_id' => $customer, 'device_brand' => 'Apple',
            'device_model' => 'iPhone 13', 'imei_serial' => '356938035643809', 'fault' => 'Cracked screen', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sendJob(User $as): int
    {
        $this->actingAs($as)->post('/pos/trade/jobs/create/'.$this->provider, ['service_id' => $this->service, 'method' => 'postal_repair', 'customer_reference' => 'SAMPLE-1'])->assertRedirect();
        return (int) DB::table('ra_trade_jobs')->max('id');
    }

    private function order(string $status = 'accepted'): int
    {
        $id = DB::table('ra_trade_orders')->insertGetId(['trader_shop_id' => $this->trader->id, 'buyer_shop_id' => $this->retail->id, 'placed_by' => $this->retailOwner->id,
            'request_key' => (string) Str::uuid(), 'status' => $status, 'lines_count' => 1, 'total_pence' => 1299, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_trade_order_lines')->insert(['trade_order_id' => $id, 'ra_product_id' => 1, 'line' => 'accessory', 'sku' => 'CASE-1', 'name' => 'Sample case',
            'quantity' => 1, 'unit_price_pence' => 1299, 'line_total_pence' => 1299, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    public function test_everything_is_hidden_while_the_flag_is_off(): void
    {
        config(['ra_trade_tracking.enabled' => false]);
        $job = $this->sendJob($this->retailOwner);
        $this->actingAs($this->retailOwner)->get('/pos/trade/tracking')->assertNotFound();
        $this->actingAs($this->retailOwner)->post('/pos/trade/tracking/jobs/'.$job.'/details', ['imei' => '356938035643809'])->assertNotFound();
        $this->actingAs($this->retailOwner)->get('/pos/trade/jobs/'.$job)->assertOk()->assertDontSee('Update your customer')->assertDontSee('Save tracking details');
        // Only the owner is emailed, as before.
        $this->assertSame(['workshop@example.test'], DB::table('ra_trade_mail_outbox')->pluck('recipient_email')->all());
    }

    public function test_board_shows_each_side_its_own_jobs_and_orders(): void
    {
        $job = $this->sendJob($this->retailManager);
        $order = $this->order();
        $this->actingAs($this->retailManager)->get('/pos/trade/tracking')->assertOk()
            ->assertSee('Job #'.$job)->assertSee('Order #'.$order)->assertSee('Sample Trade Workshop')->assertSee('Accessories');
        $this->actingAs($this->traderOwner)->get('/pos/trade/tracking?side=selling')->assertOk()
            ->assertSee('Job #'.$job)->assertSee('Order #'.$order)->assertSee('Sample Retail Shop');
        $this->actingAs($this->traderOwner)->get('/pos/trade/tracking?side=buying')->assertOk()->assertDontSee('Job #'.$job);
        $this->actingAs($this->otherOwner)->get('/pos/trade/tracking')->assertOk()->assertDontSee('Job #'.$job)->assertDontSee('Order #'.$order);
        $this->actingAs($this->otherOwner)->get('/pos/trade/tracking?side=selling')->assertOk()->assertDontSee('Order #'.$order);
        $this->actingAs($this->retailManager)->get('/pos/trade/tracking?type=part')->assertOk()->assertDontSee('Order #'.$order)->assertDontSee('Job #'.$job);
        $this->actingAs($this->retailManager)->get('/pos/trade/tracking?type=repair')->assertOk()->assertDontSee('Order #'.$order);
        $cashier = $this->user('cashier', $this->retail->id);
        $this->actingAs($cashier)->get('/pos/trade/tracking')->assertForbidden();
    }

    public function test_order_moves_through_delivery_stages_with_tracking_and_emails_are_queued(): void
    {
        $order = $this->order();
        $this->actingAs($this->retailOwner)->post('/pos/trade/tracking/orders/'.$order.'/stage', ['stage' => 'packed'])->assertSessionHasErrors('stage');
        $this->actingAs($this->traderOwner)->post('/pos/trade/tracking/orders/'.$order.'/stage', ['stage' => 'dispatched'])->assertSessionHasErrors('stage');
        $this->actingAs($this->traderOwner)->post('/pos/trade/tracking/orders/'.$order.'/stage', ['stage' => 'packed'])->assertRedirect();
        $this->actingAs($this->traderOwner)->post('/pos/trade/tracking/orders/'.$order.'/stage', ['stage' => 'dispatched', 'courier' => 'Royal Mail', 'tracking_number' => 'AB123456789GB'])->assertRedirect();
        $this->actingAs($this->otherOwner)->get('/pos/trade/tracking/orders/'.$order)->assertNotFound();
        $this->actingAs($this->otherOwner)->post('/pos/trade/tracking/orders/'.$order.'/stage', ['stage' => 'delivered'])->assertNotFound();
        $this->actingAs($this->retailOwner)->get('/pos/trade/tracking/orders/'.$order)->assertOk()->assertSee('Royal Mail AB123456789GB')->assertSee('Mark as received');
        $this->actingAs($this->retailOwner)->post('/pos/trade/tracking/orders/'.$order.'/stage', ['stage' => 'delivered', 'note' => 'All arrived'])->assertRedirect();
        $this->assertSame('delivered', DB::table('ra_trade_orders')->where('id', $order)->value('fulfilment_status'));
        $this->assertSame(3, DB::table('ra_trade_order_events')->where('trade_order_id', $order)->count());
        $this->assertSame(['owner'.$this->retail->id.'@example.test', 'owner'.$this->retail->id.'@example.test', 'owner'.$this->trader->id.'@example.test'],
            DB::table('ra_trade_order_mail_outbox')->orderBy('id')->pluck('recipient_email')->all());
        $this->actingAs($this->retailOwner)->get('/pos/trade/tracking')->assertDontSee('Order #'.$order);   // delivered is closed
        $this->actingAs($this->retailOwner)->get('/pos/trade/tracking?state=closed')->assertSee('Order #'.$order);

        $waiting = $this->order('requested');
        $this->actingAs($this->traderOwner)->post('/pos/trade/tracking/orders/'.$waiting.'/stage', ['stage' => 'packed'])->assertSessionHasErrors('stage');
    }

    public function test_job_tracking_details_and_repair_link_are_scoped(): void
    {
        $job = $this->sendJob($this->retailOwner);
        $this->actingAs($this->retailOwner)->post('/pos/trade/tracking/jobs/'.$job.'/details', ['retail_repair_id' => $this->otherRepair])->assertSessionHasErrors('retail_repair_id');
        $this->actingAs($this->retailOwner)->post('/pos/trade/tracking/jobs/'.$job.'/details', ['imei' => '12AB'])->assertSessionHasErrors('imei');
        $this->actingAs($this->retailOwner)->post('/pos/trade/tracking/jobs/'.$job.'/details', ['retail_repair_id' => $this->repair, 'courier' => 'DPD', 'tracking_number' => '1234 5678'])->assertRedirect();
        $row = DB::table('ra_trade_jobs')->find($job);
        $this->assertSame($this->repair, (int) $row->retail_repair_id);
        $this->assertSame('356938035643809', $row->imei);   // taken from the linked ticket
        // The provider may add courier details but cannot change the retail link.
        $this->actingAs($this->traderOwner)->post('/pos/trade/tracking/jobs/'.$job.'/details', ['tracking_number' => 'RET-9', 'retail_repair_id' => $this->otherRepair])->assertRedirect();
        $row = DB::table('ra_trade_jobs')->find($job);
        $this->assertSame('RET-9', $row->tracking_number);
        $this->assertSame($this->repair, (int) $row->retail_repair_id);
        $this->actingAs($this->otherOwner)->post('/pos/trade/tracking/jobs/'.$job.'/details', ['tracking_number' => 'X'])->assertForbidden();
        $this->actingAs($this->traderOwner)->get('/pos/trade/jobs/'.$job)->assertOk()->assertSee('Save tracking details')->assertDontSee('Update your customer');
    }

    public function test_customer_update_writes_the_linked_repair_status_event(): void
    {
        $job = $this->sendJob($this->retailOwner);
        $this->actingAs($this->retailOwner)->post('/pos/trade/tracking/jobs/'.$job.'/customer', ['status' => 'in_progress'])->assertSessionHasErrors('status');
        $this->actingAs($this->retailOwner)->post('/pos/trade/tracking/jobs/'.$job.'/details', ['retail_repair_id' => $this->repair]);
        $this->actingAs($this->traderOwner)->post('/pos/trade/tracking/jobs/'.$job.'/customer', ['status' => 'ready'])->assertForbidden();
        $this->actingAs($this->retailOwner)->post('/pos/trade/tracking/jobs/'.$job.'/customer', ['status' => 'collected'])->assertSessionHasErrors('status');
        $this->actingAs($this->retailOwner)->post('/pos/trade/tracking/jobs/'.$job.'/customer', ['status' => 'in_progress'])->assertRedirect();
        $this->assertSame('in_progress', DB::table('ra_repairs')->where('id', $this->repair)->value('status'));
        $event = DB::table('ra_repair_events')->where('ra_repair_id', $this->repair)->latest('id')->first();
        $this->assertSame('pending', $event->old_status);
        $this->assertSame('in_progress', $event->new_status);
        $this->assertSame('pending', DB::table('ra_repairs')->where('id', $this->otherRepair)->value('status'));
        $this->assertNotNull(DB::table('ra_trade_jobs')->where('id', $job)->value('customer_updated_at'));
    }

    public function test_job_creator_is_emailed_and_cases_alert_the_other_shop(): void
    {
        $job = $this->sendJob($this->retailManager);
        $this->actingAs($this->traderOwner)->post('/pos/trade/jobs/'.$job.'/status', ['status' => 'accepted'])->assertRedirect();
        $this->assertEqualsCanonicalizing(['workshop@example.test', 'owner'.$this->retail->id.'@example.test', 'manager'.$this->retail->id.'@example.test'],
            DB::table('ra_trade_mail_outbox')->pluck('recipient_email')->all());

        $this->actingAs($this->retailManager)->post('/pos/trade/jobs/'.$job.'/cases', ['type' => 'warranty', 'subject' => 'Screen flicker', 'description' => 'Screen flickers after the repair.'])->assertRedirect();
        $this->assertSame(1, DB::table('ra_trade_job_notifications')->where('recipient_provider_application_id', $this->provider)->where('title', 'like', 'New warranty case%')->count());
        $case = (int) DB::table('ra_trade_cases')->max('id');
        $this->actingAs($this->traderOwner)->post('/pos/trade/jobs/'.$job.'/cases/'.$case, ['status' => 'in_review', 'note' => 'Looking at it'])->assertRedirect();
        $this->assertSame(1, DB::table('ra_trade_job_notifications')->where('recipient_shop_id', $this->retail->id)->where('title', 'like', 'Case update%')->count());
    }

    public function test_auto_send_only_runs_while_its_flag_is_on(): void
    {
        Mail::fake();
        $this->sendJob($this->retailOwner);
        Artisan::call('ra:trade-send-mail', ['--auto' => true]);
        $this->assertSame(0, DB::table('ra_trade_mail_outbox')->where('status', 'sent')->count());
        config(['ra_trade_tracking.mail_auto_send' => true]);
        $order = $this->order();
        $this->actingAs($this->traderOwner)->post('/pos/trade/tracking/orders/'.$order.'/stage', ['stage' => 'packed']);
        Artisan::call('ra:trade-send-mail', ['--auto' => true]);
        $this->assertSame(0, DB::table('ra_trade_mail_outbox')->where('status', 'pending')->count());
        $this->assertSame(0, DB::table('ra_trade_order_mail_outbox')->where('status', 'pending')->count());
        $this->assertSame(1, DB::table('ra_trade_order_mail_outbox')->where('status', 'sent')->count());
    }
}
