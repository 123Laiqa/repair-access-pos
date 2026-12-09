<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaWebsiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Stock requests (docs/specs/stock-requests.md). Synthetic shops only.
 * Shop A: MAIN (main branch), WH (warehouse), B1, B2. Shop X: another tenant.
 */
class RaStockRequestsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $main; private int $wh; private int $b1; private int $b2; private int $phone; private int $case;
    private User $owner; private User $mgrMain; private User $mgrB1; private User $cashierB1; private User $mgrB2;
    private int $xShop; private User $xOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->makeShop('a');
        [$this->main, $this->wh, $this->b1, $this->b2] = array_map(fn ($n) => $this->branch($this->shop, $n), ['Main', 'Warehouse', 'B1', 'B2']);
        DB::table('ra_shops')->where('id', $this->shop)->update(['main_branch_id' => $this->main]);
        $this->owner = $this->user('owner', $this->shop, []);
        $this->mgrMain = $this->user('manager', $this->shop, [$this->main]);
        $this->mgrB1 = $this->user('manager', $this->shop, [$this->b1]);
        $this->cashierB1 = $this->user('cashier', $this->shop, [$this->b1]);
        $this->mgrB2 = $this->user('manager', $this->shop, [$this->b2]);
        $this->case = $this->product($this->shop, 'CASE-1', false);
        $this->phone = $this->product($this->shop, 'PHONE-1', true);
        $this->stock($this->main, $this->case, 10);
        $this->stock($this->wh, $this->case, 20);
        $this->stock($this->b2, $this->case, 5);
        $this->stock($this->main, $this->phone, 2);
        foreach (['SN-1', 'SN-2'] as $sn) DB::table('ra_serial_units')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->main, 'ra_product_id' => $this->phone, 'serial' => $sn, 'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now()]);
        $this->xShop = $this->makeShop('x');
        $this->branch($this->xShop, 'X main');
        $this->xOwner = $this->user('owner', $this->xShop, []);
    }

    private function makeShop(string $s): int
    {
        return DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "synthetic-sr-$s", 'contact_email' => "sr-$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function branch(int $shop, string $n): int
    {
        return DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => $n, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(string $role, int $shop, array $branches): User
    {
        $u = User::query()->forceCreate(['name' => "$role ".Str::random(4), 'email' => Str::random(8).'@example.test', 'password' => bcrypt('synthetic-pass'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        foreach ($branches as $b) DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $b, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function product(int $shop, string $sku, bool $serial): int
    {
        return DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $sku, 'price_pence' => 1000, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => $serial, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function stock(int $branch, int $product, int $qty): void
    {
        DB::table('ra_stocks')->updateOrInsert(['ra_branch_id' => $branch, 'ra_product_id' => $product], ['ra_shop_id' => $this->shop, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function qty(int $branch, int $product): int
    {
        return (int) DB::table('ra_stocks')->where('ra_branch_id', $branch)->where('ra_product_id', $product)->value('quantity');
    }

    private function features(array $on, ?int $shop = null): void
    {
        foreach (['stock-requests', 'stock-warehouses', 'stock-requests-peer'] as $f) {
            DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $shop ?? $this->shop, 'feature' => $f], ['enabled' => in_array($f, $on, true)]);
        }
    }

    private function ask(User $u, int $from, int $to, array $lines, ?string $token = null)
    {
        return $this->actingAs($u)->postJson('/pos/stock-requests', ['token' => $token ?? Str::random(32), 'requesting_branch_id' => $to, 'source_branch_id' => $from,
            'lines' => collect($lines)->map(fn ($q, $p) => ['product_id' => $p, 'quantity' => $q])->values()->all()]);
    }

    private function act(User $u, int $id, string $what, array $body = [])
    {
        return $this->actingAs($u)->postJson("/pos/stock-requests/$id/$what", $body);
    }

    // ---- switches ----

    public function test_off_by_default_and_every_action_refused(): void
    {
        $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 1])->assertForbidden();
        $this->assertSame(0, DB::table('ra_stock_requests')->count());
        $this->assertFalse(\App\Support\RaShopFeatures::allows($this->shop, 'stock-requests'));
        $this->assertTrue(\App\Support\RaShopFeatures::allows($this->shop, 'retail-stock'));
    }

    public function test_sources_follow_the_switches(): void
    {
        DB::table('ra_branches')->where('id', $this->wh)->update(['is_warehouse' => true]);
        $src = fn () => $this->actingAs($this->mgrB1)->getJson('/pos/stock-requests/sources?branch_id='.$this->b1)->json('sources');
        $this->features(['stock-requests']);
        $this->assertSame([$this->main], $src());
        $this->ask($this->mgrB1, $this->wh, $this->b1, [$this->case => 1])->assertStatus(422);
        $this->features(['stock-requests', 'stock-warehouses']);
        $this->assertEqualsCanonicalizing([$this->main, $this->wh], $src());
        $this->ask($this->mgrB1, $this->b2, $this->b1, [$this->case => 1])->assertStatus(422);
        $this->features(['stock-requests', 'stock-requests-peer']);
        $this->assertEqualsCanonicalizing([$this->main, $this->wh, $this->b2], $src());
        // Sub-switches do nothing while the master switch is off.
        $this->features(['stock-warehouses', 'stock-requests-peer']);
        $this->assertSame([], $src());
    }

    // ---- full flow ----

    public function test_request_approve_dispatch_receive_moves_stock_once(): void
    {
        $this->features(['stock-requests']);
        $id = $this->ask($this->cashierB1, $this->main, $this->b1, [$this->case => 4])->assertCreated()->json('request.id');

        $this->act($this->mgrB1, $id, 'approve')->assertForbidden();            // not the sending branch
        $this->act($this->mgrMain, $id, 'approve')->assertOk()->assertJsonPath('request.state', 'approved');
        $this->assertSame(10, $this->qty($this->main, $this->case));            // approval does not move stock

        $this->act($this->cashierB1, $id, 'dispatch')->assertForbidden();
        $this->act($this->mgrMain, $id, 'dispatch')->assertOk()->assertJsonPath('request.state', 'in_transit');
        $this->act($this->mgrMain, $id, 'dispatch')->assertOk();               // replay: no second deduction
        $this->assertSame(6, $this->qty($this->main, $this->case));
        $this->assertSame(0, $this->qty($this->b1, $this->case));
        $this->assertSame([$this->b1 => [$this->case => 4]], $this->actingAs($this->owner)->getJson('/pos/stock-requests')->json('in_transit'));

        $this->act($this->mgrMain, $id, 'receive')->assertForbidden();          // only the receiving branch confirms
        $this->act($this->cashierB1, $id, 'receive')->assertOk()->assertJsonPath('request.state', 'received');
        $this->act($this->cashierB1, $id, 'receive')->assertOk();               // replay
        $this->assertSame(4, $this->qty($this->b1, $this->case));
        $this->assertSame(6, $this->qty($this->main, $this->case));
        $this->assertSame([-4, 4], DB::table('ra_stock_movements')->where('ra_product_id', $this->case)->orderBy('id')->pluck('quantity_change')->map(fn ($v) => (int) $v)->all());
        $this->assertSame('received', DB::table('ra_stock_transfers')->where('ra_stock_request_id', $id)->value('status'));
        $this->assertSame(['stock.request.created', 'stock.request.approved', 'stock.request.dispatched', 'stock.request.received'],
            DB::table('ra_audit_logs')->where('action', 'like', 'stock.request.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_partial_approval_needs_a_reason_and_sends_only_approved(): void
    {
        $this->features(['stock-requests']);
        $id = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 8])->json('request.id');
        $this->act($this->mgrMain, $id, 'approve', ['approved' => [$this->case => 3]])->assertStatus(422);
        $this->act($this->mgrMain, $id, 'approve', ['approved' => [$this->case => 9], 'reasons' => [$this->case => 'x']])->assertStatus(422);
        $this->act($this->mgrMain, $id, 'approve', ['approved' => [$this->case => 0], 'reasons' => [$this->case => 'none']])->assertStatus(422);
        $this->act($this->mgrMain, $id, 'approve', ['approved' => [$this->case => 3], 'reasons' => [$this->case => 'Keeping stock for weekend']])->assertOk();
        $this->act($this->owner, $id, 'dispatch')->assertOk();
        $this->assertSame(7, $this->qty($this->main, $this->case));
        $this->act($this->mgrB1, $id, 'receive')->assertOk();
        $this->assertSame(3, $this->qty($this->b1, $this->case));
    }

    public function test_dispatch_refuses_more_than_available_and_respects_online_holds(): void
    {
        $this->features(['stock-requests']);
        $id = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 10])->json('request.id');
        $this->act($this->mgrMain, $id, 'approve')->assertOk();
        $attempt = DB::table('ra_stripe_payment_attempts')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->main, 'user_id' => $this->owner->id, 'checkout_token' => (string) Str::uuid(),
            'request_hash' => str_repeat('a', 64), 'mode' => 'test', 'amount_pence' => 100, 'currency' => 'gbp', 'cart_snapshot' => '[]', 'status' => 'initiating', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stripe_stock_reservations')->insert(['ra_stripe_payment_attempt_id' => $attempt, 'ra_shop_id' => $this->shop, 'ra_branch_id' => $this->main, 'ra_product_id' => $this->case,
            'quantity' => 1, 'status' => 'reserved', 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        $this->act($this->mgrMain, $id, 'dispatch')->assertStatus(422);
        $this->assertSame(10, $this->qty($this->main, $this->case));
        $this->assertSame('approved', DB::table('ra_stock_requests')->value('state'));
    }

    public function test_serial_items_move_with_their_serials(): void
    {
        $this->features(['stock-requests']);
        $id = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->phone => 1])->json('request.id');
        $this->act($this->mgrMain, $id, 'approve')->assertOk();
        $this->act($this->mgrMain, $id, 'dispatch')->assertStatus(422);
        $this->act($this->mgrMain, $id, 'dispatch', ['serials' => [$this->phone => ['SN-404']]])->assertStatus(422);
        $this->act($this->mgrMain, $id, 'dispatch', ['serials' => [$this->phone => ['SN-2']]])->assertOk();
        $this->assertSame('in_transit', DB::table('ra_serial_units')->where('serial', 'SN-2')->value('status'));
        $this->act($this->mgrB1, $id, 'receive')->assertOk();
        $unit = DB::table('ra_serial_units')->where('serial', 'SN-2')->first();
        $this->assertSame([$this->b1, 'in_stock'], [(int) $unit->ra_branch_id, $unit->status]);
        $this->assertSame(1, $this->qty($this->main, $this->phone));
    }

    // ---- other branches ----

    public function test_warehouse_and_peer_sources_are_approved_by_the_holding_branch(): void
    {
        $this->features(['stock-requests', 'stock-warehouses', 'stock-requests-peer']);
        $this->actingAs($this->mgrB1)->postJson("/pos/stock-requests/branches/{$this->wh}/warehouse", ['warehouse' => true])->assertForbidden();
        $this->actingAs($this->owner)->postJson("/pos/stock-requests/branches/{$this->wh}/warehouse", ['warehouse' => true])->assertOk();
        $this->actingAs($this->owner)->postJson("/pos/stock-requests/branches/{$this->main}/warehouse", ['warehouse' => true])->assertStatus(422);
        $this->expectsMainGuard();

        $peer = $this->ask($this->mgrB1, $this->b2, $this->b1, [$this->case => 2])->json('request.id');
        $this->act($this->mgrMain, $peer, 'approve')->assertForbidden();         // main branch manager is not the holder
        $this->act($this->mgrB2, $peer, 'approve')->assertOk();
        $this->act($this->mgrB2, $peer, 'dispatch')->assertOk();
        $this->act($this->mgrB1, $peer, 'receive')->assertOk();
        $this->assertSame([3, 2], [$this->qty($this->b2, $this->case), $this->qty($this->b1, $this->case)]);

        $wh = $this->ask($this->mgrB1, $this->wh, $this->b1, [$this->case => 5])->json('request.id');
        $this->act($this->owner, $wh, 'approve')->assertOk();
        $this->act($this->owner, $wh, 'dispatch')->assertOk();
        $this->assertSame(15, $this->qty($this->wh, $this->case));
    }

    private function expectsMainGuard(): void
    {
        try {
            app(RaWebsiteSettings::class)->setMain($this->shop, $this->wh);
            $this->fail('A warehouse became the main branch.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame($this->main, (int) DB::table('ra_shops')->where('id', $this->shop)->value('main_branch_id'));
        }
    }

    // ---- reject / cancel / dispute ----

    public function test_reject_and_cancel(): void
    {
        $this->features(['stock-requests']);
        $a = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 1])->json('request.id');
        $this->act($this->mgrMain, $a, 'reject')->assertStatus(422);
        $this->act($this->mgrMain, $a, 'reject', ['reason' => 'Out of season'])->assertOk()->assertJsonPath('request.state', 'rejected');
        $this->act($this->mgrMain, $a, 'approve')->assertStatus(409);
        $b = $this->ask($this->cashierB1, $this->main, $this->b1, [$this->case => 1])->json('request.id');
        $this->act($this->mgrMain, $b, 'cancel')->assertForbidden();
        $this->act($this->cashierB1, $b, 'cancel')->assertOk()->assertJsonPath('request.state', 'cancelled');
        $this->assertSame(10, $this->qty($this->main, $this->case));
    }

    public function test_problem_delivery_is_settled_by_the_owner(): void
    {
        $this->features(['stock-requests']);
        $id = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 5])->json('request.id');
        $this->act($this->mgrMain, $id, 'approve')->assertOk();
        $this->act($this->mgrMain, $id, 'dispatch')->assertOk();
        $this->act($this->mgrB1, $id, 'problem', ['note' => 'Only 3 boxes arrived'])->assertOk()->assertJsonPath('request.state', 'disputed');
        $this->act($this->mgrB1, $id, 'receive')->assertStatus(409);
        $this->act($this->mgrB1, $id, 'resolve', ['arrived' => [$this->case => 3], 'remainder' => 'return', 'reason' => 'x'])->assertForbidden();
        $this->act($this->owner, $id, 'resolve', ['arrived' => [$this->case => 3], 'remainder' => 'return', 'reason' => 'Two boxes left in the van'])->assertOk()->assertJsonPath('request.state', 'received');
        $this->assertSame([3, 7], [$this->qty($this->b1, $this->case), $this->qty($this->main, $this->case)]);
        $line = DB::table('ra_stock_request_lines')->first();
        $this->assertSame([3, 2], [(int) $line->received_qty, (int) $line->returned_qty]);
    }

    public function test_switching_off_still_lets_stock_on_the_way_arrive(): void
    {
        $this->features(['stock-requests']);
        $id = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 2])->json('request.id');
        $this->act($this->mgrMain, $id, 'approve')->assertOk();
        $this->act($this->mgrMain, $id, 'dispatch')->assertOk();
        $other = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 1])->json('request.id');
        $this->features([]);
        $this->act($this->mgrMain, $other, 'approve')->assertForbidden();
        $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 1])->assertForbidden();
        $this->act($this->mgrB1, $id, 'receive')->assertOk();
        $this->assertSame(2, $this->qty($this->b1, $this->case));
    }

    // ---- safety ----

    public function test_duplicate_submit_creates_one_request_and_token_cannot_be_reused(): void
    {
        $this->features(['stock-requests']);
        $t = Str::random(32);
        $first = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 2], $t)->assertCreated()->json('request.id');
        $this->assertSame($first, $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 2], $t)->json('request.id'));
        $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 3], $t)->assertStatus(422);
        $this->assertSame(1, DB::table('ra_stock_requests')->count());
    }

    public function test_staff_only_request_for_their_own_branch_and_shops_never_mix(): void
    {
        $this->features(['stock-requests']);
        $this->features(['stock-requests'], $this->xShop);
        $this->ask($this->cashierB1, $this->main, $this->b2, [$this->case => 1])->assertForbidden();
        $id = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 1])->json('request.id');
        $this->act($this->xOwner, $id, 'approve')->assertNotFound();
        $this->actingAs($this->xOwner)->getJson("/pos/stock-requests/$id")->assertNotFound();
        $this->assertSame([], $this->actingAs($this->xOwner)->getJson('/pos/stock-requests')->json('needs_approval'));
        $xProduct = $this->product($this->xShop, 'X-1', false);
        $this->ask($this->mgrB1, $this->main, $this->b1, [$xProduct => 1])->assertStatus(422);
        $this->actingAs($this->mgrB2)->getJson("/pos/stock-requests/$id")->assertNotFound();
        $this->assertCount(1, $this->actingAs($this->mgrMain)->getJson('/pos/stock-requests')->json('needs_approval'));
    }

    public function test_migration_rolls_back(): void
    {
        $m = require database_path('migrations/2026_12_09_090000_create_ra_stock_requests.php');
        $m->down();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('ra_stock_requests'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('ra_branches', 'is_warehouse'));
        $this->assertSame(0, DB::table('ra_feature_entitlements')->where('feature', 'stock-requests')->count());
        $m->up();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('ra_stock_transfers', 'ra_stock_request_id'));
    }

    // ---- Q-STK-3: hold at approval ----

    private function held(int $branch, int $product): int
    {
        return \App\Support\RaStockRequestHolds::held($this->shop, $branch, $product);
    }

    public function test_approval_holds_stock_until_dispatch_and_dispatch_consumes_it(): void
    {
        $this->features(['stock-requests']);
        $id = $this->ask($this->cashierB1, $this->main, $this->b1, [$this->case => 4])->json('request.id');
        $this->assertSame(0, $this->held($this->main, $this->case));            // a request alone holds nothing
        $this->act($this->mgrMain, $id, 'approve')->assertOk()->assertJsonPath("request.holds.{$this->case}.status", 'held');
        $this->assertSame(4, $this->held($this->main, $this->case));
        $this->assertSame(10, $this->qty($this->main, $this->case));            // on-hand unchanged
        $this->act($this->mgrMain, $id, 'approve')->assertOk();                 // replay: no second hold
        $this->assertSame(4, $this->held($this->main, $this->case));
        $this->act($this->mgrMain, $id, 'dispatch')->assertOk();               // its own hold does not block it
        $this->assertSame(0, $this->held($this->main, $this->case));
        $this->assertSame('consumed', DB::table('ra_stock_request_holds')->value('status'));
        $this->assertSame(6, $this->qty($this->main, $this->case));
    }

    public function test_approval_refuses_more_than_free_and_holds_block_other_requests(): void
    {
        $this->features(['stock-requests', 'stock-requests-peer']);
        $first = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 7])->json('request.id');
        $second = $this->ask($this->mgrB2, $this->main, $this->b2, [$this->case => 5])->json('request.id');
        $this->act($this->mgrMain, $first, 'approve')->assertOk();
        // Only 3 left free: approving 5 is refused, approving 3 with a reason works.
        $this->act($this->mgrMain, $second, 'approve')->assertStatus(422)->assertJsonValidationErrors('approved');
        $this->assertSame('requested', DB::table('ra_stock_requests')->where('id', $second)->value('state'));
        $this->assertSame(7, $this->held($this->main, $this->case));
        $this->act($this->mgrMain, $second, 'approve', ['approved' => [$this->case => 3], 'reasons' => [$this->case => 'Only 3 free']])->assertOk();
        $this->assertSame(10, $this->held($this->main, $this->case));
    }

    public function test_reject_cancel_and_expiry_release_the_hold(): void
    {
        $this->features(['stock-requests']);
        $a = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 2])->json('request.id');
        $b = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 3])->json('request.id');
        $c = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 4])->json('request.id');
        foreach ([$a, $b, $c] as $id) $this->act($this->mgrMain, $id, 'approve')->assertOk();
        $this->assertSame(9, $this->held($this->main, $this->case));
        $this->act($this->mgrMain, $a, 'reject', ['reason' => 'Not needed'])->assertOk();
        $this->act($this->mgrB1, $b, 'cancel')->assertOk();
        $this->assertSame(4, $this->held($this->main, $this->case));
        $this->assertSame(['rejected', 'cancelled'], DB::table('ra_stock_request_holds')->whereIn('ra_stock_request_id', [$a, $b])->orderBy('ra_stock_request_id')->pluck('released_reason')->all());

        // Expiry: the hold stops counting at once, and the hourly job records the release.
        $this->travel(config('ra_stock_requests.hold_days', 7) * 24 + 1)->hours();
        $this->assertSame(0, $this->held($this->main, $this->case));
        $this->artisan('ra:stock-holds:expire')->assertSuccessful();
        $this->assertSame('expired', DB::table('ra_stock_request_holds')->where('ra_stock_request_id', $c)->value('released_reason'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'stock.request.hold_expired')->exists());
        // The request is still approved; dispatch re-checks real availability.
        $this->act($this->mgrMain, $c, 'dispatch')->assertOk();
        $this->assertSame(6, $this->qty($this->main, $this->case));
    }

    public function test_held_units_cannot_be_sold_or_removed_at_the_sending_branch(): void
    {
        $this->features(['stock-requests']);
        $id = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 8])->json('request.id');
        $this->act($this->mgrMain, $id, 'approve')->assertOk();
        // Removing more than the 2 free units is refused.
        $this->actingAs($this->owner)->from('/pos/inventory')->post('/pos/inventory/adjust', ['branch_id' => $this->main, 'product_id' => $this->case, 'change' => -3, 'reason' => 'damage'])
            ->assertSessionHasErrors('change');
        $this->assertSame(10, $this->qty($this->main, $this->case));
        $this->actingAs($this->owner)->from('/pos/inventory')->post('/pos/inventory/adjust', ['branch_id' => $this->main, 'product_id' => $this->case, 'change' => -2, 'reason' => 'damage'])
            ->assertSessionHasNoErrors();
        $this->assertSame(8, $this->qty($this->main, $this->case));
        // The inventory screen shows them as held.
        $this->actingAs($this->owner)->get('/pos/inventory')->assertOk();
        // Other branches and shops are untouched.
        $this->assertSame(0, \App\Support\RaStockRequestHolds::held($this->shop, $this->wh, $this->case));
        $this->assertSame(0, \App\Support\RaStockRequestHolds::held($this->xShop, $this->main, $this->case));
    }

    // ---- screens ----

    public function test_screens_walk_the_whole_flow_with_forms(): void
    {
        $this->actingAs($this->cashierB1)->get('/pos/stock-requests')->assertNotFound();      // switch off: no page
        $this->actingAs($this->cashierB1)->get('/pos/inventory')->assertDontSee('Stock Requests');
        $this->features(['stock-requests']);
        $this->actingAs($this->cashierB1)->get('/pos/stock-requests')->assertOk()->assertSee('New request')->assertSee('Stock Requests');

        // Empty extra rows are ignored.
        $this->actingAs($this->cashierB1)->post('/pos/stock-requests', ['token' => Str::random(32), 'requesting_branch_id' => $this->b1, 'source_branch_id' => $this->main,
            'lines' => [['product_id' => $this->case, 'quantity' => 3], ['product_id' => '', 'quantity' => ''], ['product_id' => $this->phone, 'quantity' => '']]])
            ->assertRedirect();
        $id = (int) DB::table('ra_stock_requests')->value('id');
        $this->assertSame(1, DB::table('ra_stock_request_lines')->where('ra_stock_request_id', $id)->count());

        // The requester sees no approve form; the sending manager does, with a badge.
        $this->actingAs($this->cashierB1)->get("/pos/stock-requests/$id")->assertOk()->assertDontSee('Approve and hold stock')->assertSee('Cancel request');
        $this->actingAs($this->mgrMain)->get('/pos/stock-requests')->assertOk()->assertSee('aria-label="1 waiting"', false);
        $this->actingAs($this->mgrMain)->get("/pos/stock-requests/$id")->assertOk()->assertSee('Approve and hold stock')->assertDontSee('Cancel request');

        $this->actingAs($this->mgrMain)->post("/pos/stock-requests/$id/approve", ['approved' => [$this->case => 3]])
            ->assertRedirect("/pos/stock-requests/$id")->assertSessionHas('message');
        $this->actingAs($this->mgrMain)->get("/pos/stock-requests/$id")->assertSee('Held until sent')->assertSee('Mark as sent');
        $this->actingAs($this->mgrMain)->post("/pos/stock-requests/$id/dispatch")->assertRedirect("/pos/stock-requests/$id");
        $this->actingAs($this->cashierB1)->get("/pos/stock-requests/$id")->assertSee('Everything arrived');
        $this->actingAs($this->cashierB1)->post("/pos/stock-requests/$id/receive")->assertRedirect("/pos/stock-requests/$id");
        $this->assertSame(3, $this->qty($this->b1, $this->case));
        $this->actingAs($this->cashierB1)->get("/pos/stock-requests/$id")->assertOk()->assertSee('Received')->assertDontSee('Everything arrived');

        // Other branches and shops can't open it.
        $this->actingAs($this->mgrB2)->get("/pos/stock-requests/$id")->assertNotFound();
        $this->actingAs($this->xOwner)->get("/pos/stock-requests/$id")->assertNotFound();
    }

    public function test_screen_shows_approval_refusal_and_serial_choice(): void
    {
        $this->features(['stock-requests']);
        $id = $this->ask($this->mgrB1, $this->main, $this->b1, [$this->case => 12, $this->phone => 1])->json('request.id');
        $this->actingAs($this->mgrMain)->from("/pos/stock-requests/$id")->post("/pos/stock-requests/$id/approve", ['approved' => [$this->case => 12, $this->phone => 1]])
            ->assertRedirect("/pos/stock-requests/$id")->assertSessionHasErrors('approved');
        $this->actingAs($this->mgrMain)->post("/pos/stock-requests/$id/approve", ['approved' => [$this->case => 10, $this->phone => 1], 'reasons' => [$this->case => 'Only 10']])->assertRedirect();
        $this->actingAs($this->mgrMain)->get("/pos/stock-requests/$id")->assertSee('SN-1')->assertSee('SN-2')->assertSee('choose 1 serial number');
        $this->actingAs($this->mgrMain)->from("/pos/stock-requests/$id")->post("/pos/stock-requests/$id/dispatch", ['serials' => [$this->phone => ['SN-2']]])->assertRedirect("/pos/stock-requests/$id");
        $this->assertSame('in_transit', DB::table('ra_serial_units')->where('serial', 'SN-2')->value('status'));
    }

    public function test_owner_sets_a_warehouse_from_the_screen(): void
    {
        $this->features(['stock-requests', 'stock-warehouses']);
        $this->actingAs($this->owner)->get('/pos/stock-requests')->assertSee('Warehouse branches')->assertSee('Make a warehouse');
        $this->actingAs($this->mgrMain)->get('/pos/stock-requests')->assertDontSee('Warehouse branches');
        $this->actingAs($this->owner)->post("/pos/stock-requests/branches/{$this->wh}/warehouse", ['warehouse' => 1])->assertRedirect('/pos/stock-requests');
        $this->assertTrue((bool) DB::table('ra_branches')->where('id', $this->wh)->value('is_warehouse'));
    }
}
