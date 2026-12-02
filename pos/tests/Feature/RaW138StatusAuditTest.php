<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaW138StatusAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_and_invalid_status_do_not_create_audit_or_history(): void
    {
        $shop = RaShop::create([
            'name' => 'W137 History Test',
            'slug' => 'w137-history-test',
            'contact_email' => 'w137@example.test',
            'status' => 'approved',
        ]);

        $branch = RaBranch::create([
            'ra_shop_id' => $shop->id,
            'name' => 'Main',
            'is_active' => true,
        ]);

        $owner = User::create([
            'name' => 'W137 Test Owner',
            'email' => 'w137-owner@example.test',
            'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shop->id,
            'ra_role' => 'owner',
            'ra_status' => 'active',
        ]);

        $customer = DB::table('ra_customers')->insertGetId([
            'ra_shop_id' => $shop->id,
            'name' => 'History Customer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $repair = DB::table('ra_repairs')->insertGetId([
            'ra_shop_id' => $shop->id,
            'ra_branch_id' => $branch->id,
            'ra_customer_id' => $customer,
            'device_brand' => 'Test Brand',
            'device_model' => 'Test Model',
            'fault' => 'Synthetic test fault',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->patch(route('ra.repairs.status', ['id' => $repair]), [
                'status' => 'diagnosing',
                'note' => 'W137 history verification',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('ra_repairs', [
            'id' => $repair,
            'status' => 'diagnosing',
        ]);

        $this->assertDatabaseHas('ra_repair_events', [
            'ra_repair_id' => $repair,
            'user_id' => $owner->id,
            'old_status' => 'pending',
            'new_status' => 'diagnosing',
            'note' => 'W137 history verification',
        ]);

        $this->assertDatabaseHas('ra_audit_logs', [
            'ra_shop_id' => $shop->id,
            'actor_id' => $owner->id,
            'action' => 'repair.status_changed',
        ]);

        $this->assertSame(1, DB::table('ra_repair_events')
            ->where('ra_repair_id', $repair)->count());
        $this->assertSame(1, DB::table('ra_audit_logs')
            ->where('ra_shop_id', $shop->id)
            ->where('action', 'repair.status_changed')->count());

        $this->actingAs($owner)
            ->patch(route('ra.repairs.status', ['id' => $repair]), [
                'status' => 'diagnosing',
                'note' => 'Duplicate W138',
            ])->assertSessionHasErrors('status');

        $this->actingAs($owner)
            ->patch(route('ra.repairs.status', ['id' => $repair]), [
                'status' => 'invalid_status_w138',
                'note' => 'Invalid W138',
            ])->assertSessionHasErrors('status');

        $this->assertDatabaseHas('ra_repairs', [
            'id' => $repair,
            'status' => 'diagnosing',
        ]);
        $this->assertSame(1, DB::table('ra_repair_events')
            ->where('ra_repair_id', $repair)->count());
        $this->assertSame(1, DB::table('ra_audit_logs')
            ->where('ra_shop_id', $shop->id)
            ->where('action', 'repair.status_changed')->count());
    }
}
