<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Warranty claims keep original coverage dates and take an eligible branch assignee. Synthetic data only. */
class RaWarrantyCoverageAssigneeTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private RaBranch $other; private User $owner; private User $tech; private User $farTech; private int $repair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 6, 1)->setTime(10, 0));
        $this->shop = RaShop::create(['name' => 'WC Shop', 'slug' => 'wc-shop', 'contact_email' => 'wc@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Owner', 'email' => 'wc-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Main', 'is_active' => true]);
        $this->other = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Other', 'is_active' => true]);
        $this->tech = User::create(['name' => 'Tess Tech', 'email' => 'wc-t@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'technician', 'ra_status' => 'active']);
        $this->farTech = User::create(['name' => 'Far Tech', 'email' => 'wc-f@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'technician', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert([
            ['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->tech->id, 'created_at' => now(), 'updated_at' => now()],
            ['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->other->id, 'user_id' => $this->farTech->id, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Cus Tomer', 'created_at' => now(), 'updated_at' => now()]);
        $this->repair = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_customer_id' => $customer,
            'device_brand' => 'Sample', 'device_model' => 'Phone', 'fault' => 'Battery', 'status' => 'completed', 'warranty_days' => 90, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $this->repair, 'old_status' => 'in_progress', 'new_status' => 'completed', 'created_at' => '2026-06-01 10:00:00', 'updated_at' => now()]);
    }

    private function claim(array $extra = [])
    {
        return $this->actingAs($this->owner)->postJson('/pos/repairs/'.$this->repair.'/warranty-claims', $extra + ['issue' => 'Battery drains quickly again.']);
    }

    public function test_claim_keeps_original_coverage_even_if_policy_changes_later(): void
    {
        $this->travelTo(now()->setDate(2026, 7, 1));
        $c = $this->claim()->assertCreated()->json();
        $this->assertSame(['2026-06-01', '2026-08-30', 'completed'], [substr($c['warranty_starts_on'], 0, 10), substr($c['warranty_ends_on'], 0, 10), $c['coverage_basis']]);
        $this->assertSame(90, (int) $c['warranty_days']);
        $this->assertTrue((bool) $c['within_warranty']);
        DB::table('ra_repairs')->where('id', $this->repair)->update(['warranty_days' => 30]);
        $saved = DB::table('ra_repair_warranty_claims')->find($c['id']);
        $this->assertSame(90, (int) $saved->warranty_days);
        $this->assertSame('2026-08-30', substr((string) $saved->warranty_ends_on, 0, 10));
        // Collection date takes priority when recorded.
        $this->travelTo(now()->setDate(2026, 12, 1));
        $late = $this->claim()->assertCreated()->json();
        $this->assertFalse((bool) $late['within_warranty']);
        $this->assertSame(30, (int) $late['warranty_days']);
    }

    public function test_assignee_must_be_eligible_branch_staff(): void
    {
        $this->claim(['assigned_to' => $this->farTech->id])->assertStatus(422);
        $c = $this->claim(['assigned_to' => $this->tech->id])->assertCreated()->json();
        $this->assertSame($this->tech->id, (int) $c['assigned_to']);
        $url = '/pos/repairs/'.$this->repair.'/warranty-claims/'.$c['id'].'/assign';
        $this->actingAs($this->owner)->postJson($url, ['assigned_to' => $this->farTech->id])->assertStatus(422);
        // A technician cannot assign (refused as forbidden or hidden).
        $this->assertContains($this->actingAs($this->tech)->postJson($url, ['assigned_to' => $this->tech->id])->status(), [403, 404]);
        $this->actingAs($this->owner)->postJson($url, ['assigned_to' => $this->owner->id])->assertOk();
        $this->actingAs($this->owner)->postJson($url, ['assigned_to' => null])->assertOk()->assertJsonPath('assigned_to', null);
        $names = array_column($this->actingAs($this->owner)->getJson('/pos/repairs/'.\App\Support\RaRepairSlug::key($this->repair).'/warranty-claims')->assertOk()->json('assignees'), 'name');
        $this->assertSame(['Owner', 'Tess Tech'], $names);
        $this->actingAs($this->owner)->get('/pos/repairs/'.\App\Support\RaRepairSlug::key($this->repair).'/warranty-claims')->assertOk()->assertSee('covered 2026-06-01 to 2026-08-30');
        // Finalised claims cannot be reassigned.
        DB::table('ra_repair_warranty_claims')->where('id', $c['id'])->update(['status' => 'resolved']);
        $this->actingAs($this->owner)->postJson($url, ['assigned_to' => $this->tech->id])->assertStatus(409);
    }
}
