<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaStaffHours;
use App\Services\Till\RaTillCare as T;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Notes and coins, till names, screen lock, suggestions, warranty search and restocking fee. Synthetic data only. */
class RaTillCareTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'test-password-123456';
    private int $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $cashier; private int $case; private int $film;

    protected function setUp(): void
    {
        putenv('RA_FINANCIAL_ACTIONS_ENABLED=true'); // the cash and refund routes are read as the app starts
        parent::setUp();
        [$this->shop, $this->owner, $this->a] = $this->make('care');
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop, 'name' => 'Two', 'is_active' => true]);
        $this->cashier = $this->staff('cashier');
        $this->case = $this->product('CASE', 'Sample case', 1200, 'Cases');
        $this->film = $this->product('FILM', 'Sample film', 999, 'Films');
    }

    protected function tearDown(): void
    {
        putenv('RA_FINANCIAL_ACTIONS_ENABLED');
        parent::tearDown();
    }

    private function make(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $o = User::create(['name' => ucfirst($slug).' Owner', 'email' => $slug.'-o@example.test', 'password' => self::PASS, 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        foreach (['till-care', 'till-extras'] as $f) DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $s->id, 'feature' => $f, 'enabled' => true]);
        return [$s->id, $o, RaBranch::create(['ra_shop_id' => $s->id, 'name' => ucfirst($slug).' One', 'is_active' => true])];
    }

    private function staff(string $role, string $n = '', ?int $branch = null): User
    {
        $u = User::create(['name' => 'Care '.$role.$n, 'email' => "care-$role$n@example.test", 'password' => self::PASS, 'ra_shop_id' => $this->shop, 'ra_role' => $role, 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch ?? $this->a->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function product(string $sku, string $name, int $price, string $cat, int $qty = 10): int
    {
        $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => $sku, 'name' => $name, 'category' => $cat, 'price_pence' => $price, 'cost_pence' => 400, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $id, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    private function care(array $d): void { DB::table('ra_till_care')->updateOrInsert(['ra_shop_id' => $this->shop], $d); }

    private function pin(User $u, string $pin): void { app(RaStaffHours::class)->setPin($u, $pin, self::PASS); }

    public function test_off_changes_nothing(): void
    {
        DB::table('ra_feature_preferences')->where('feature', 'till-care')->delete();
        $this->actingAs($this->owner);
        foreach (['/pos/till-setup', '/pos/checkout/warranty', '/pos/my-pin'] as $p) $this->get($p)->assertForbidden();
        $this->post('/pos/lock')->assertForbidden();
        $this->get('/pos/financial')->assertOk()->assertDontSee('Count notes and coins');
        $this->get('/pos/checkout')->assertOk()->assertDontSee('Lock screen')->assertDontSee('tc-sg', false);
    }

    public function test_note_and_coin_count_must_match_the_amount(): void
    {
        $this->actingAs($this->owner)->post('/pos/till-setup/tills', ['branch' => $this->a->id, 'name' => 'Front counter'])->assertSessionHasNoErrors();
        $till = DB::table('ra_till_names')->value('id');
        $this->get('/pos/financial')->assertOk()->assertSee('Count notes and coins')->assertSee('Front counter');
        $open = fn (array $d) => $this->postJson(route('ra.financial.cash.open'), $d + ['branch_id' => $this->a->id]);
        $open(['opening_amount' => '50.00', 'counts' => [2000 => 2]])->assertStatus(422);
        $open(['opening_amount' => '40.00', 'counts' => [300 => 2]])->assertStatus(422);
        $this->assertSame(0, DB::table('ra_cash_sessions')->count()); // a wrong count opens nothing
        $id = $open(['opening_amount' => '41.50', 'counts' => [2000 => 2, 100 => 1, 50 => 1, 1 => ''], 'till_name_id' => $till])->assertCreated()->json('session_id');
        $this->postJson(route('ra.financial.cash.close', $id), ['counted_amount' => '40.00', 'counts' => [1000 => 3]])->assertStatus(422);
        $this->assertSame('open', DB::table('ra_cash_sessions')->value('status'));
        $this->postJson(route('ra.financial.cash.close', $id), ['counted_amount' => '40.00', 'counts' => [2000 => 2]])->assertOk()->assertJson(['variance_pence' => -150]);
        $this->get(route('ra.financial.cash.report', $id))->assertOk()->assertSee('Notes and coins')->assertSee('2 = £40.00')->assertSee('Front counter');
        // Amounts typed by hand still work, and a till from another branch is refused.
        $this->postJson(route('ra.financial.cash.open'), ['branch_id' => $this->b->id, 'opening_amount' => '10.00', 'till_name_id' => $till])->assertStatus(422);
        $open(['opening_amount' => '10.00'])->assertCreated();
        $this->assertSame(2, DB::table('ra_cash_counts')->count());
    }

    public function test_locked_screen_refuses_everything_until_unlocked(): void
    {
        $this->pin($this->cashier, '482915');
        $this->actingAs($this->cashier)->postJson('/pos/lock')->assertOk();
        $this->get('/pos/checkout')->assertRedirect(route('ra.lock'));
        $this->getJson('/pos/checkout/lookup?branch_id='.$this->a->id.'&q=CASE')->assertStatus(423);
        $this->post(route('ra.checkout.complete'), ['branch_id' => $this->a->id])->assertRedirect(route('ra.lock'));
        $this->assertSame(0, DB::table('ra_sales')->count());
        $this->get('/pos/locked')->assertOk()->assertSee('Your PIN or password')->assertSee('Care cashier')->assertDontSee('Sample case');
        $this->postJson('/pos/unlock', ['secret' => '000000'])->assertStatus(422);
        $this->get('/pos/checkout')->assertRedirect(route('ra.lock'));
        $this->postJson('/pos/unlock', ['secret' => '482915'])->assertOk();
        $this->get('/pos/checkout')->assertOk()->assertSee('Lock screen');
        $this->postJson('/pos/lock')->assertOk();
        $this->postJson('/pos/unlock', ['secret' => self::PASS])->assertOk();
        // Five wrong tries stop even the right PIN.
        $this->postJson('/pos/lock')->assertOk();
        foreach (range(1, 5) as $i) $this->postJson('/pos/unlock', ['secret' => 'nope'])->assertStatus(422);
        $this->postJson('/pos/unlock', ['secret' => '482915'])->assertStatus(422)->assertSee('Too many wrong tries');
        // The owner switching the feature off frees the screen.
        DB::table('ra_feature_preferences')->where('feature', 'till-care')->delete();
        $this->app->forgetScopedInstances();
        $this->get('/pos/checkout')->assertOk();
    }

    public function test_pin_hands_the_till_down_but_never_up(): void
    {
        $manager = $this->staff('manager'); $far = $this->staff('cashier', '2', $this->b->id); $coded = $this->staff('technician');
        foreach ([[$this->owner, '482915'], [$manager, '482916'], [$this->cashier, '482917'], [$far, '482918'], [$coded, '482919']] as [$u, $p]) $this->pin($u, $p);
        $coded->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($manager)->withSession(['ra_mfa_passed' => $manager->id])->postJson('/pos/lock')->assertOk();
        $this->get('/pos/locked')->assertSee('Care cashier')->assertDontSee('Care Owner')->assertDontSee('Care cashier2')->assertDontSee('Care technician');
        foreach ([[$this->owner, '482915'], [$far, '482918'], [$coded, '482919']] as [$u, $p]) $this->postJson('/pos/change-person', ['user_id' => $u->id, 'pin' => $p])->assertStatus(422);
        $this->postJson('/pos/change-person', ['user_id' => $this->cashier->id, 'pin' => '111112'])->assertStatus(422);
        $this->assertAuthenticatedAs($manager);
        $this->postJson('/pos/change-person', ['user_id' => $this->cashier->id, 'pin' => '482917'])->assertOk();
        $this->assertAuthenticatedAs($this->cashier);
        $this->assertNull(session(T::LOCKED)); $this->assertNull(session('ra_mfa_passed'));
        $this->get('/pos/till-setup')->assertForbidden();
        // And a cashier cannot use a PIN to become the manager.
        $this->postJson('/pos/lock')->assertOk();
        $this->postJson('/pos/change-person', ['user_id' => $manager->id, 'pin' => '482916'])->assertStatus(422);
        $this->assertAuthenticatedAs($this->cashier);
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'screen.person_changed')->count());
    }

    public function test_settings_and_suggestions(): void
    {
        $manager = $this->staff('manager');
        $this->actingAs($manager)->get('/pos/till-setup')->assertOk()->assertSee('Only the owner can change these.');
        $this->post('/pos/till-setup', ['lock_minutes' => 5])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/till-setup', ['lock_minutes' => 7])->assertSessionHasErrors('lock_minutes');
        $this->post('/pos/till-setup', ['lock_minutes' => 5, 'restock' => '12.5', 'suggest' => 1])->assertSessionHasNoErrors();
        $this->assertSame([5, 1250, 1], array_map('intval', array_values((array) DB::table('ra_till_care')->first(['lock_minutes', 'restock_bps', 'suggest']))));
        $add = fn (array $d) => $this->post('/pos/till-setup/suggestions', $d);
        $add(['when_kind' => 'product', 'when_product' => 'CASE', 'offer' => 'nothing'])->assertSessionHasErrors('offer');
        $add(['when_kind' => 'product', 'when_product' => 'CASE', 'offer' => 'CASE'])->assertSessionHasErrors('offer');
        $add(['when_kind' => 'category', 'offer' => 'FILM'])->assertSessionHasErrors('when_category');
        $add(['when_kind' => 'category', 'when_category' => 'Cases', 'offer' => 'FILM', 'message' => 'Add a film?'])->assertSessionHasNoErrors();
        $this->get('/pos/till-setup')->assertOk()->assertSee('Anything in Cases')->assertSee('Sample film');
        $this->actingAs($this->cashier);
        $ask = fn (array $ids) => $this->getJson('/pos/checkout/suggest?'.http_build_query(['branch' => $this->a->id, 'ids' => $ids]))->assertOk()->json('suggestion');
        $this->assertSame('FILM', $ask([$this->case])['sku']);
        $this->assertNull($ask([$this->case, $this->film])); // already in the basket
        DB::table('ra_stocks')->where('ra_product_id', $this->film)->update(['quantity' => 0]);
        $this->assertNull($ask([$this->case]));
        DB::table('ra_stocks')->where('ra_product_id', $this->film)->update(['quantity' => 5]);
        $this->getJson('/pos/checkout/suggest?branch='.$this->b->id.'&ids[]='.$this->case)->assertStatus(422);
        $this->get('/pos/checkout')->assertOk()->assertSee('id="tc-sg"', false)->assertSee('Warranty claim');
        [$s2, $o2] = $this->make('other');
        $rule = DB::table('ra_till_suggestions')->value('id');
        $this->actingAs($o2)->delete('/pos/till-setup/suggestions/'.$rule)->assertNotFound();
        $this->actingAs($this->owner)->delete('/pos/till-setup/suggestions/'.$rule)->assertRedirect();
        $this->actingAs($this->cashier); $this->assertNull($ask([$this->case]));
    }

    private function approvedReturn(): object
    {
        $this->actingAs($this->owner)->post(route('ra.checkout.complete'), ['branch_id' => $this->a->id, 'checkout_token' => (string) Str::uuid(), 'payment_method' => 'card_recorded', 'items' => [['product_id' => $this->case, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->latest('id')->first(); $line = DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->first();
        $this->post('/pos/returns', ['sale_id' => $sale->id, 'reason' => 'Unwanted', 'reason_category' => 'unwanted', 'receipt_verified' => '1', 'items' => [['sale_line_id' => $line->id, 'quantity' => 1]]])->assertRedirect();
        $return = DB::table('ra_sale_returns')->latest('id')->first();
        $rl = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $return->id)->first();
        $this->post('/pos/returns/lines/'.$rl->id.'/condition', ['condition' => 'good', 'notes' => 'ok'])->assertRedirect();
        $this->fee($return->id, '1.00')->assertSessionHasErrors('fee'); // not approved yet
        $this->post('/pos/returns/'.$return->id.'/approve', ['condition_verified' => '1'])->assertRedirect();
        return $return;
    }

    private function fee(int $return, string $fee, array $d = ['agreed' => 1]) { return $this->post("/pos/returns/$return/restocking-fee", $d + ['fee' => $fee, 'reason' => 'Opened, changed mind']); }

    private function refund(int $return, int $pence) { return $this->postJson("/pos/returns/$return/refund-request", ['method' => 'card_recorded', 'amount_pence' => $pence, 'idempotency_key' => (string) Str::uuid()]); }

    public function test_restocking_fee_lowers_the_refund_and_cannot_change_after(): void
    {
        $this->care(['restock_bps' => 1000]);
        $id = $this->approvedReturn()->id;
        $page = $this->get('/pos/returns')->assertOk()->assertSee('Restocking fee (optional)');
        $this->assertStringContainsString('value="1.20"', $page->getContent()); // the usual 10%
        $this->fee($id, '2.00', [])->assertSessionHasErrors('agreed');
        $this->fee($id, '12.00')->assertSessionHasErrors('fee');
        $this->fee($id, '2.00')->assertSessionHasNoErrors();
        $this->get('/pos/returns')->assertOk()->assertSee('Available £10.00');
        $this->refund($id, 1001)->assertStatus(409);
        $this->refund($id, 1000)->assertCreated();
        $this->refund($id, 1)->assertStatus(409); // the fee is not left over as money owed
        $this->fee($id, '1.00')->assertSessionHasErrors('fee');
        $refund = DB::table('ra_sale_refunds')->first();
        $this->postJson('/pos/refunds/'.$refund->id.'/complete', ['settlement_reference' => 'CARD-1', 'settlement_evidence' => 'Card machine slip', 'confirmed_externally' => '1'])->assertOk();
        $this->assertSame(1000, (int) DB::table('ra_credit_notes')->sum('total_pence'));
        $f = app(\App\Services\Reports\RaShopReports::class)->figures($this->shop, now()->toDateString(), now()->toDateString(), null);
        $this->assertSame(1000, $f['credits_gross']); // so the £2 stays in the shop's income
        // Another shop, a cashier and a switched-off shop are refused; an agreed fee still counts when switched off.
        $second = $this->approvedReturn()->id; $this->fee($second, '3.00')->assertSessionHasNoErrors();
        [, $o2] = $this->make('other');
        $this->actingAs($o2); $this->fee($second, '1.00')->assertNotFound();
        $this->actingAs($this->cashier); $this->fee($second, '1.00')->assertForbidden();
        DB::table('ra_feature_preferences')->where('feature', 'till-care')->delete();
        $this->actingAs($this->owner); $this->fee($second, '1.00')->assertForbidden();
        $this->refund($second, 1200)->assertStatus(409);
        $this->get('/pos/returns')->assertOk()->assertSee('already taken off');
        $this->refund($second, 900)->assertCreated();
    }

    public function test_warranty_search_stays_in_the_persons_branches(): void
    {
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sample Person', 'phone' => '07000000001', 'created_at' => now(), 'updated_at' => now()]);
        $make = function (RaBranch $b, string $model, string $status = 'collected') use ($c) {
            $id = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $b->id, 'ra_customer_id' => $c, 'created_by' => $this->owner->id, 'device_brand' => 'Sample', 'device_model' => $model, 'imei_serial' => '3500000000'.$b->id, 'fault' => 'Screen', 'status' => $status, 'quote_pence' => 5000, 'warranty_days' => 90, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_repair_events')->insert(['ra_repair_id' => $id, 'user_id' => $this->owner->id, 'old_status' => 'repairing', 'new_status' => 'completed', 'created_at' => now()->subDays(10), 'updated_at' => now()]);
            return $id;
        };
        $mine = $make($this->a, 'Alpha'); $make($this->b, 'Beta'); $make($this->a, 'Gamma', 'repairing');
        $this->actingAs($this->cashier)->get('/pos/checkout/warranty?q=Sample+Person')->assertOk()->assertSee('Alpha')->assertSee('In warranty')->assertDontSee('Beta')->assertDontSee('Gamma')->assertSee('Ask a technician');
        $this->get('/pos/checkout/warranty')->assertOk()->assertSee('Search for the repair');
        $this->get('/pos/checkout/warranty?q=RA-R'.$mine)->assertSee('Alpha');
        $this->actingAs($this->owner)->get('/pos/checkout/warranty?q=0700')->assertSee('Alpha')->assertSee('Beta')->assertSee('Start or see claim');
        $this->get('/pos/checkout/warranty?q=%25%25')->assertDontSee('Alpha');
    }

    public function test_report_printer_checks_current_shop_and_terminal(): void
    {
        config(['ra_desktop_devices.enabled' => true, 'ra_desktop_devices.document_routing' => true]);
        $id = $this->actingAs($this->owner)->postJson(route('ra.financial.cash.open'), [
            'branch_id' => $this->a->id, 'opening_amount' => '0.00',
        ])->assertCreated()->json('session_id');
        $url = route('ra.financial.cash.report', $id);
        $device = DB::table('ra_devices')->insertGetId([
            'ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'name' => 'Fixture', 'status' => 'active',
        ]);
        $header = ['X-Till-Printer' => (string) $device];
        $this->get($url)->assertOk()->assertSee('Till printer · A4')->assertDontSee('Till printer · 80 mm')->assertSee('Print report');
        $this->getJson($url, $header)->assertOk()->assertJson(['device' => $device, 'manage' => true]);
        [, $foreign] = $this->make('foreign');
        $this->actingAs($foreign)->getJson($url, $header)->assertNotFound();
        $this->actingAs($this->cashier)->getJson($url, $header)->assertOk()->assertJson(['manage' => false]);
        config(['ra_desktop_devices.document_routing' => false]);
        $this->get($url)->assertOk()->assertDontSee('Till printer · A4')->assertSee('Print report');
    }
}
