<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaPrivacyLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Desktop POS devices: enrolment, revoke, offline window and offline sync (Q-DSK-2/3). Synthetic data only. */
class RaDesktopDevicesTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private RaBranch $other;
    private User $owner; private User $manager; private User $cashier; private User $otherManager;
    private int $case; private int $phone;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_desktop_devices.enabled' => true]);
        $this->shop = RaShop::create(['name' => 'Till Shop', 'slug' => 'till-shop', 'contact_email' => 'till@example.test', 'status' => 'approved']);
        $this->owner = $this->user('till-owner@example.test', 'owner');
        $this->manager = $this->user('till-mgr@example.test', 'manager');
        $this->cashier = $this->user('till-cash@example.test', 'cashier');
        $this->otherManager = $this->user('till-mgr2@example.test', 'manager');
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Front', 'is_active' => true]);
        $this->other = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Back', 'is_active' => true]);
        foreach ([[$this->manager, $this->branch], [$this->cashier, $this->branch], [$this->otherManager, $this->other]] as [$u, $b]) {
            DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $b->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->case = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'CS', 'name' => 'Sample Case', 'price_pence' => 1200, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->phone = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'PH', 'name' => 'Sample Phone', 'price_pence' => 20000, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->case, 'quantity' => 3, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(string $email, string $role): User
    {
        return User::create(['name' => strtok($email, '@'), 'email' => $email, 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    /** Enrol, approve and claim a till; returns its credential. */
    private function till(?User $approver = null, ?int $branch = null): string
    {
        $enrol = $this->postJson('/api/v1/desktop/enrol', ['name' => 'Counter 1', 'platform' => 'Windows'])->assertCreated()->json();
        $this->actingAs($approver ?? $this->manager)->post('/pos/devices/approve', ['pairing_code' => strtolower($enrol['pairing_code']), 'branch_id' => $branch ?? $this->branch->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/v1/desktop/enrol/claim', ['enrol_secret' => $enrol['enrol_secret']])->assertOk()->json('device_token');
        $this->assertMatchesRegularExpression('/^radev_[A-Za-z0-9_-]{48}$/', $token);
        $this->travel(1)->hours(); // offline work in these tests happens after enrolment
        return $token;
    }

    private function api(string $token)
    {
        $this->flushHeaders();
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    private function sale(array $items, ?string $uuid = null, ?string $at = null, ?int $staff = null): array
    {
        return ['client_uuid' => $uuid ?? (string) Str::uuid(), 'kind' => 'cash_sale', 'created_offline_at' => $at ?? now()->subMinutes(5)->toIso8601String(),
            'payload' => ['staff_user_id' => $staff ?? $this->cashier->id, 'tendered_pence' => 5000, 'items' => $items]];
    }

    private function stock(): int
    {
        return (int) DB::table('ra_stocks')->where('ra_branch_id', $this->branch->id)->where('ra_product_id', $this->case)->value('quantity');
    }

    public function test_api_is_off_unless_enabled(): void
    {
        config(['ra_desktop_devices.enabled' => false]);
        $this->postJson('/api/v1/desktop/enrol', ['name' => 'X'])->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/devices')->assertNotFound();
    }

    public function test_enrolment_needs_approval_and_the_credential_is_issued_once(): void
    {
        $enrol = $this->postJson('/api/v1/desktop/enrol', ['name' => 'Counter 1'])->assertCreated()->json();
        $this->postJson('/api/v1/desktop/enrol/claim', ['enrol_secret' => $enrol['enrol_secret']])->assertStatus(202)->assertJsonPath('status', 'pending');
        // A cashier cannot approve; a manager cannot approve for a branch they are not assigned to.
        $this->actingAs($this->cashier)->post('/pos/devices/approve', ['pairing_code' => $enrol['pairing_code'], 'branch_id' => $this->branch->id])->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/devices/approve', ['pairing_code' => $enrol['pairing_code'], 'branch_id' => $this->other->id])->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/devices/approve', ['pairing_code' => 'WRONG-CODE', 'branch_id' => $this->branch->id])->assertSessionHasErrors('pairing_code');
        $this->actingAs($this->manager)->post('/pos/devices/approve', ['pairing_code' => $enrol['pairing_code'], 'branch_id' => $this->branch->id])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/v1/desktop/enrol/claim', ['enrol_secret' => $enrol['enrol_secret']])->assertOk()->json('device_token');
        $this->postJson('/api/v1/desktop/enrol/claim', ['enrol_secret' => $enrol['enrol_secret']])->assertNotFound();
        $this->assertNull(DB::table('ra_devices')->value('pairing_code_hash'));
        $this->assertSame(hash('sha256', $token), DB::table('ra_devices')->value('token_hash'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'device.pairing_failed')->exists());
    }

    public function test_pairing_codes_expire(): void
    {
        $enrol = $this->postJson('/api/v1/desktop/enrol', ['name' => 'Late'])->json();
        $this->travel(16)->minutes();
        $this->actingAs($this->manager)->post('/pos/devices/approve', ['pairing_code' => $enrol['pairing_code'], 'branch_id' => $this->branch->id])->assertSessionHasErrors('pairing_code');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/desktop/enrol/claim', ['enrol_secret' => $enrol['enrol_secret']])->assertStatus(410);
    }

    public function test_a_trader_pause_stops_new_offline_cash_sales_from_the_next_check_in(): void
    {
        config(['ra_trade_invites.enabled' => true]);
        $token = $this->till();
        $this->api($token)->getJson('/api/v1/desktop/session')->assertOk()->assertJsonPath('offline_scope', ['cash_sale', 'repair_intake'])->assertJsonPath('counter_sales_paused', false);
        $trader = RaShop::create(['name' => 'Sample Trader', 'slug' => 'sample-trader-dt', 'contact_email' => 'tr@example.test', 'status' => 'approved', 'business_mode' => 'trade']);
        DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $trader->id, 'ra_shop_id' => $this->shop->id, 'pos_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->api($token)->getJson('/api/v1/desktop/session')->assertOk()->assertJsonPath('offline_scope', ['repair_intake'])->assertJsonPath('counter_sales_paused', true);
        $this->assertSame('approved', DB::table('ra_shops')->where('id', $this->shop->id)->value('status'), 'the till is paused, not the shop');
    }

    public function test_check_in_grants_the_shop_offline_window(): void
    {
        $token = $this->till();
        $this->api($token)->getJson('/api/v1/desktop/session')->assertOk()->assertJsonPath('offline_hours', 12)->assertJsonPath('branch_name', 'Front');
        $this->actingAs($this->manager)->post('/pos/devices/settings', ['offline_hours' => 4])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/devices/settings', ['offline_hours' => 6])->assertSessionHasErrors('offline_hours');
        $this->actingAs($this->owner)->post('/pos/devices/settings', ['offline_hours' => 4])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $json = $this->api($token)->getJson('/api/v1/desktop/session')->assertOk()->json();
        $this->assertSame(4, $json['offline_hours']);
        $this->assertEqualsWithDelta(now()->addHours(4)->timestamp, strtotime($json['offline_until']), 5);
        $catalogue = collect($this->api($token)->getJson('/api/v1/desktop/catalogue')->assertOk()->json('products'))->keyBy('id');
        $this->assertTrue($catalogue[$this->case]['offline_sellable']);
        $this->assertFalse($catalogue[$this->phone]['offline_sellable']);
    }

    public function test_offline_cash_sale_posts_once_and_retries_replay(): void
    {
        $token = $this->till();
        $this->api($token)->getJson('/api/v1/desktop/session')->assertOk();
        $record = $this->sale([['product_id' => $this->case, 'quantity' => 2, 'unit_pence' => 1200]]);
        $first = $this->api($token)->postJson('/api/v1/desktop/sync', ['records' => [$record]])->assertOk()->json('results.0');
        $this->assertSame('posted', $first['status']);
        $replay = $this->api($token)->postJson('/api/v1/desktop/sync', ['records' => [$record]])->assertOk()->json('results.0');
        $this->assertSame($first['sale_id'], $replay['sale_id']);
        $this->assertTrue($replay['replayed']);
        $changed = $record; $changed['payload']['items'][0]['quantity'] = 1;
        $this->assertSame('conflict', $this->api($token)->postJson('/api/v1/desktop/sync', ['records' => [$changed]])->json('results.0.status'));
        $this->assertSame(1, DB::table('ra_sales')->count());
        $sale = DB::table('ra_sales')->first();
        $this->assertSame([2400, 400, 'cash', 5000, 2600], [(int) $sale->total_pence, (int) $sale->vat_pence, $sale->payment_method, (int) $sale->tendered_pence, (int) $sale->change_pence]);
        $this->assertSame((int) $this->cashier->id, (int) $sale->user_id);
        $this->assertSame(1, $this->stock());
        $this->assertSame(-2, (int) DB::table('ra_stock_movements')->where('ra_sale_id', $sale->id)->sum('quantity_change'));
    }

    public function test_last_unit_sold_at_two_tills_is_held_for_review(): void
    {
        $a = $this->till(); $b = $this->till();
        $this->api($a)->getJson('/api/v1/desktop/session'); $this->api($b)->getJson('/api/v1/desktop/session');
        $this->api($a)->postJson('/api/v1/desktop/sync', ['records' => [$this->sale([['product_id' => $this->case, 'quantity' => 3, 'unit_pence' => 1200]])]])->assertJsonPath('results.0.status', 'posted');
        $held = $this->api($b)->postJson('/api/v1/desktop/sync', ['records' => [$this->sale([['product_id' => $this->case, 'quantity' => 1, 'unit_pence' => 1200]])]])->json('results.0');
        $this->assertSame('needs_review', $held['status']);
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(0, $this->stock());
        $outbox = (int) DB::table('ra_device_outbox')->where('status', 'needs_review')->value('id');
        // Another branch's manager cannot review it; this branch's manager posts it and stock stops at zero.
        $this->actingAs($this->otherManager)->post('/pos/devices/outbox/'.$outbox.'/review', ['action' => 'post', 'note' => 'Checked shelf'])->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/devices/outbox/'.$outbox.'/review', ['action' => 'post', 'note' => 'Counted: one extra case was in the back'])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('ra_sales')->count());
        $this->assertSame(0, $this->stock());
        $this->assertSame('posted', DB::table('ra_device_outbox')->where('id', $outbox)->value('status'));
        $this->assertStringContainsString('stock_shortfall', (string) DB::table('ra_audit_logs')->where('action', 'sale.completed')->orderByDesc('id')->value('details'));
        $this->actingAs($this->manager)->post('/pos/devices/outbox/'.$outbox.'/review', ['action' => 'post', 'note' => 'Again please'])->assertSessionHasErrors('action');
    }

    public function test_out_of_scope_and_out_of_window_work_is_rejected(): void
    {
        $token = $this->till();
        $this->api($token)->getJson('/api/v1/desktop/session');
        $results = $this->api($token)->postJson('/api/v1/desktop/sync', ['records' => [
            $this->sale([['product_id' => $this->phone, 'quantity' => 1, 'unit_pence' => 20000]]),
            ['client_uuid' => (string) Str::uuid(), 'kind' => 'refund', 'created_offline_at' => now()->toIso8601String(), 'payload' => []],
            $this->sale([['product_id' => $this->case, 'quantity' => 1, 'unit_pence' => 1200]], null, now()->addHours(13)->toIso8601String()),
            $this->sale([['product_id' => $this->case, 'quantity' => 1, 'unit_pence' => 1200]], null, null, $this->otherManager->id),
            ['client_uuid' => 'not-a-uuid', 'kind' => 'cash_sale', 'payload' => []],
        ]])->assertOk()->json('results');
        $this->assertSame(['rejected', 'rejected', 'rejected', 'rejected', 'rejected'], array_column($results, 'status'));
        $this->assertStringContainsString('Tracked devices', $results[0]['message']);
        $this->assertStringContainsString('Only cash sales and repair intake', $results[1]['message']);
        $this->assertStringContainsString('future', $results[2]['message']);
        $this->assertStringContainsString('not active at this branch', $results[3]['message']);
        // A record made after the window granted at the last check-in is refused.
        $this->travel(13)->hours();
        $late = $this->api($token)->postJson('/api/v1/desktop/sync', ['records' => [$this->sale([['product_id' => $this->case, 'quantity' => 1, 'unit_pence' => 1200]], null, now()->subMinutes(10)->toIso8601String())]])->json('results.0');
        $this->assertSame('rejected', $late['status']);
        $this->assertStringContainsString('offline window ended', $late['message']);
        $this->assertSame(0, DB::table('ra_sales')->count());
    }

    public function test_offline_repair_intake_creates_a_ticket_and_a_new_customer(): void
    {
        $token = $this->till();
        $this->api($token)->getJson('/api/v1/desktop/session');
        $result = $this->api($token)->postJson('/api/v1/desktop/sync', ['records' => [['client_uuid' => (string) Str::uuid(), 'kind' => 'repair_intake',
            'created_offline_at' => now()->subMinutes(20)->toIso8601String(), 'payload' => ['staff_user_id' => $this->cashier->id,
                'customer' => ['name' => 'Sample Customer', 'phone' => '07000 000000'], 'device_brand' => 'SampleBrand', 'device_model' => 'S1',
                'fault' => 'Cracked screen', 'quote_pence' => 8900]]]])->assertOk()->json('results.0');
        $this->assertSame('posted', $result['status']);
        $repair = DB::table('ra_repairs')->find($result['repair_id']);
        $this->assertSame([(int) $this->branch->id, 'pending', 8900], [(int) $repair->ra_branch_id, $repair->status, (int) $repair->quote_pence]);
        $this->assertSame('Sample Customer', DB::table('ra_customers')->where('id', $repair->ra_customer_id)->value('name'));
        $this->assertStringContainsString('offline', DB::table('ra_repair_events')->where('ra_repair_id', $repair->id)->value('note'));
    }

    public function test_revoked_or_locked_tills_get_nothing_accepted(): void
    {
        $token = $this->till();
        $this->api($token)->getJson('/api/v1/desktop/session')->assertOk();
        DB::table('ra_shop_locks')->insert(['ra_shop_id' => $this->shop->id, 'active_shop_id' => $this->shop->id, 'status' => 'locked', 'website_offline' => false, 'locked_by' => $this->owner->id, 'locked_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        RaPrivacyLock::flush();
        $this->api($token)->getJson('/api/v1/desktop/session')->assertStatus(423)->assertJsonPath('error', 'locked');
        $this->api($token)->postJson('/api/v1/desktop/sync', ['records' => [$this->sale([['product_id' => $this->case, 'quantity' => 1, 'unit_pence' => 1200]])]])->assertStatus(423);
        $this->assertSame(0, DB::table('ra_device_outbox')->count());
        DB::table('ra_shop_locks')->update(['active_shop_id' => null, 'status' => 'restored']);
        RaPrivacyLock::flush();
        $id = (int) DB::table('ra_devices')->value('id');
        $this->actingAs($this->otherManager)->post('/pos/devices/'.$id.'/revoke', ['reason' => 'Lost'])->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/devices/'.$id.'/revoke', ['reason' => 'Laptop stolen'])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->api($token)->getJson('/api/v1/desktop/session')->assertStatus(401)->assertJsonPath('error', 'revoked');
        $this->api($token)->postJson('/api/v1/desktop/sync', ['records' => [$this->sale([['product_id' => $this->case, 'quantity' => 1, 'unit_pence' => 1200]])]])->assertStatus(401);
        $this->assertSame(0, DB::table('ra_sales')->count());
    }

    public function test_another_shop_never_sees_or_approves_this_shops_tills(): void
    {
        $this->till();
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-till', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'Other Owner', 'email' => 'other-till@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($otherOwner)->get('/pos/devices')->assertOk()->assertDontSee('Counter 1');
        $id = (int) DB::table('ra_devices')->value('id');
        $this->actingAs($otherOwner)->post('/pos/devices/'.$id.'/revoke', ['reason' => 'Not mine'])->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/devices')->assertOk()->assertSee('Counter 1')->assertSee('Offline window');
    }

    public function test_document_printer_uses_the_receipt_role_shop_and_paired_branch(): void
    {
        $token = $this->till();
        $this->api($token)->getJson('/api/v1/desktop/session')->assertOk();
        $record = $this->sale([['product_id' => $this->case, 'quantity' => 1, 'unit_pence' => 1200]]);
        $id = $this->api($token)->postJson('/api/v1/desktop/sync', ['records' => [$record]])->assertOk()->json('results.0.sale_id');
        $this->flushHeaders();
        $url = '/pos/sales/'.$id;
        $header = ['X-Till-Printer' => (string) DB::table('ra_devices')->value('id')];
        $this->actingAs($this->owner)->getJson($url, $header)->assertNotFound();
        config(['ra_desktop_devices.document_routing' => true]);
        $this->get($url)->assertOk()->assertSee('Till printer')->assertSee('Print 80mm');
        $this->getJson($url, $header)->assertOk()->assertJson(['manage' => true, 'shop' => $this->shop->id]);
        $this->actingAs($this->cashier)->getJson($url, $header)->assertOk()->assertJson(['manage' => false]);
        $this->actingAs($this->otherManager)->getJson($url, $header)->assertForbidden();
        $this->actingAs($this->user('tech@example.test', 'technician'))->getJson($url, $header)->assertForbidden();
        $second = RaShop::create(['name' => 'Second', 'slug' => 'second', 'contact_email' => 'two@example.test', 'status' => 'approved']);
        $foreign = $this->user('two-owner@example.test', 'owner');
        $foreign->update(['ra_shop_id' => $second->id]);
        $this->actingAs($foreign)->getJson($url, $header)->assertNotFound();
        DB::table('ra_devices')->update(['ra_branch_id' => $this->other->id]);
        $this->actingAs($this->owner)->getJson($url, $header)->assertForbidden();
        DB::table('ra_devices')->update(['ra_branch_id' => $this->branch->id, 'status' => 'revoked']);
        $this->getJson($url, $header)->assertForbidden();
    }
}
