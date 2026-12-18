<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaRepairPickupCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Repair pickup codes: expiring, single use, named collector, attempt limit, reissue. Synthetic data only. */
class RaRepairPickupCodesTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private int $repair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'PC Shop', 'slug' => 'pc-shop', 'contact_email' => 'pc@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'PC Owner', 'email' => 'pc-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'PC Branch', 'is_active' => true]);
        $customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Jo Sample', 'created_at' => now(), 'updated_at' => now()]);
        $this->repair = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_customer_id' => $customer,
            'device_brand' => 'Sample', 'device_model' => 'Phone 1', 'fault' => 'Screen', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function on(): void
    {
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop->id, 'feature' => 'repair-pickup-codes', 'enabled' => true]);
    }

    private function url(string $s = ''): string { return '/pos/repairs/'.$this->repair.'/pickup-code'.$s; }

    public function test_off_by_default(): void
    {
        $this->actingAs($this->owner)->postJson($this->url())->assertForbidden();
    }

    public function test_issue_defaults_to_customer_and_checks_named_collector(): void
    {
        $this->on();
        $issued = $this->actingAs($this->owner)->postJson($this->url())->assertCreated()->json();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $issued['code']);
        $this->assertSame('Jo Sample', $issued['collector_name']);
        $this->assertStringNotContainsString($issued['code'], json_encode(DB::table('ra_repair_pickup_codes')->first()));
        $this->actingAs($this->owner)->postJson($this->url('/check'), ['pickup_code' => $issued['code'], 'receiver_name' => 'Someone Else'])->assertStatus(422)->assertJsonPath('errors.pickup_code.0', 'This code was issued for Jo Sample. Check who is collecting.');
        $this->actingAs($this->owner)->postJson($this->url('/check'), ['pickup_code' => $issued['code'], 'receiver_name' => '  jo   sample '])->assertOk()->assertJsonPath('valid', true);
    }

    public function test_wrong_codes_lock_after_five_and_reissue_replaces_old_code(): void
    {
        $this->on();
        $first = $this->actingAs($this->owner)->postJson($this->url(), ['collector_name' => 'Jo Sample'])->json('code');
        $wrong = $first === '000000' ? '111111' : '000000';
        foreach (range(1, 4) as $i) {
            $this->actingAs($this->owner)->postJson($this->url('/check'), ['pickup_code' => $wrong, 'receiver_name' => 'Jo Sample'])->assertStatus(422)
                ->assertJsonPath('errors.pickup_code.0', 'That pickup code is not right. '.(5 - $i).' tries left.');
        }
        $this->actingAs($this->owner)->postJson($this->url('/check'), ['pickup_code' => $wrong, 'receiver_name' => 'Jo Sample'])->assertStatus(422);
        // Locked: even the right code is refused now.
        $this->actingAs($this->owner)->postJson($this->url('/check'), ['pickup_code' => $first, 'receiver_name' => 'Jo Sample'])->assertStatus(422)
            ->assertJsonPath('errors.pickup_code.0', 'Too many wrong codes. Issue a new pickup code.');
        $second = $this->actingAs($this->owner)->postJson($this->url(), ['collector_name' => 'Jo Sample'])->assertCreated()->assertJsonPath('replaced', 1)->json('code');
        if ($second !== $first) {
            $this->actingAs($this->owner)->postJson($this->url('/check'), ['pickup_code' => $first, 'receiver_name' => 'Jo Sample'])->assertStatus(422);
        }
        $this->actingAs($this->owner)->postJson($this->url('/check'), ['pickup_code' => $second, 'receiver_name' => 'Jo Sample'])->assertOk();
        $this->assertSame(['replaced', 'active'], DB::table('ra_repair_pickup_codes')->orderBy('id')->pluck('status')->all());
    }

    public function test_a_wrong_attempt_does_not_move_the_expiry(): void
    {
        $this->on();
        $code = $this->actingAs($this->owner)->postJson($this->url(), ['collector_name' => 'Jo Sample', 'valid_hours' => 24])->assertCreated()->json('code');
        $expires = (string) DB::table('ra_repair_pickup_codes')->value('expires_at');
        $this->travel(2)->seconds();
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->actingAs($this->owner)->postJson($this->url('/check'), ['pickup_code' => $wrong, 'receiver_name' => 'Jo Sample'])->assertStatus(422);
        $this->assertSame($expires, (string) DB::table('ra_repair_pickup_codes')->value('expires_at'));
        $this->actingAs($this->owner)->postJson($this->url('/check'), ['pickup_code' => $code, 'receiver_name' => 'Jo Sample'])->assertOk()->assertJsonPath('valid', true);
    }

    public function test_code_expires_and_is_single_use(): void
    {
        $this->on();
        $code = $this->actingAs($this->owner)->postJson($this->url(), ['collector_name' => 'Jo Sample', 'valid_hours' => 1])->json('code');
        $svc = app(RaRepairPickupCodes::class);
        $repair = DB::table('ra_repairs')->find($this->repair);
        $row = $svc->check($repair, $code, 'Jo Sample');
        DB::transaction(fn () => $svc->consume((int) $row->id, $this->repair, $this->owner->id));
        $this->actingAs($this->owner)->postJson($this->url('/check'), ['pickup_code' => $code, 'receiver_name' => 'Jo Sample'])->assertStatus(422)
            ->assertJsonPath('errors.pickup_code.0', 'No pickup code has been issued for this repair. Issue one first.');
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        DB::transaction(fn () => $svc->consume((int) $row->id, $this->repair, $this->owner->id));
    }

    public function test_expired_code_refused_and_other_shop_blocked(): void
    {
        $this->on();
        $code = $this->actingAs($this->owner)->postJson($this->url(), ['collector_name' => 'Jo Sample', 'valid_hours' => 1])->json('code');
        $this->travel(61)->minutes();
        $this->actingAs($this->owner)->postJson($this->url('/check'), ['pickup_code' => $code, 'receiver_name' => 'Jo Sample'])->assertStatus(422)
            ->assertJsonPath('errors.pickup_code.0', 'This pickup code has expired. Issue a new one.');
        $other = RaShop::create(['name' => 'O', 'slug' => 'o-pc', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'O', 'email' => 'o-pc@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($otherOwner)->postJson($this->url())->assertNotFound();
    }

    public function test_handover_requires_the_code_when_switched_on(): void
    {
        $this->on();
        config(['ra_w143.w84_handover_enabled' => true]);
        $this->actingAs($this->owner)->postJson('/pos/repairs/'.$this->repair.'/handover', ['receiver_name' => 'Jo Sample', 'method' => 'customer_collection',
            'payment_basis' => 'verified_invoice', 'identity_checked' => '1', 'confirmed' => '1'])->assertStatus(422)->assertJsonValidationErrors('pickup_code');
        $this->assertSame('completed', DB::table('ra_repairs')->where('id', $this->repair)->value('status'));
    }

    public function test_handover_screen_asks_for_the_code_only_when_switched_on(): void
    {
        $page = '/pos/repairs/'.$this->repair.'/qc-handover';
        $off = $this->actingAs($this->owner)->get($page);
        if ($off->isRedirect()) $off = $this->actingAs($this->owner)->get($off->headers->get('Location'));
        $off->assertOk()->assertDontSee('name="pickup_code"', false)->assertDontSee('Issue pickup code');
        $this->on();
        $on = $this->actingAs($this->owner)->get($page);
        if ($on->isRedirect()) $on = $this->actingAs($this->owner)->get($on->headers->get('Location'));
        $on->assertOk()->assertSee('name="pickup_code"', false)->assertSee('Issue pickup code')->assertSee('No pickup code issued yet.');
        $this->actingAs($this->owner)->postJson($this->url(), ['collector_name' => 'Pat Proxy'])->assertCreated();
        $again = $this->actingAs($this->owner)->get($page);
        if ($again->isRedirect()) $again = $this->actingAs($this->owner)->get($again->headers->get('Location'));
        $again->assertSee('Current code: Active · for Pat Proxy')->assertSee('Issue a new code');
    }
}
