<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaW140RepairIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_other_shop_cannot_read_or_change_repair(): void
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


        $otherShop = RaShop::create([
            'name' => 'W140 Other Shop',
            'slug' => 'w140-other-shop',
            'contact_email' => 'w140-other@example.test',
            'status' => 'approved',
        ]);

        $otherOwner = User::create([
            'name' => 'W140 Other Owner',
            'email' => 'w140-other-owner@example.test',
            'password' => 'example-secure-password-1234',
            'ra_shop_id' => $otherShop->id,
            'ra_role' => 'owner',
            'ra_status' => 'active',
        ]);

        $this->actingAs($otherOwner)
            ->get(route('ra.repairs.show', [
                'id' => $repair,
            ]))
            ->assertNotFound();

        $this->actingAs($otherOwner)
            ->patch(route('ra.repairs.status', [
                'id' => $repair,
            ]), [
                'status' => 'diagnosing',
                'note' => 'W140 unauthorized update',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('ra_repairs', [
            'id' => $repair,
            'status' => 'pending',
        ]);

        $this->assertDatabaseCount('ra_repair_events', 0);

        $this->assertSame(0, DB::table('ra_audit_logs')
            ->where('action', 'repair.status_changed')
            ->count());
    }

    public function test_unassigned_branch_manager_is_denied(): void
    {
        $this->assertUnassignedStaffDenied('manager');
    }

    public function test_unassigned_technician_is_denied(): void
    {
        $this->assertUnassignedStaffDenied('technician');
    }

    private function assertUnassignedStaffDenied(string $role): void
    {
        $shop = RaShop::create([
            'name' => 'W140 Staff Shop '.$role,
            'slug' => 'w140-staff-'.$role,
            'contact_email' => 'w140-'.$role.'@example.test',
            'status' => 'approved',
        ]);
        $branch = RaBranch::create([
            'ra_shop_id' => $shop->id,
            'name' => 'Main',
            'is_active' => true,
        ]);
        $staff = User::create([
            'name' => 'W140 Unassigned '.$role,
            'email' => 'w140-unassigned-'.$role.'@example.test',
            'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shop->id,
            'ra_role' => $role,
            'ra_status' => 'active',
        ]);
        $customer = DB::table('ra_customers')->insertGetId([
            'ra_shop_id' => $shop->id,
            'name' => 'W140 Customer',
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

        $this->actingAs($staff)
            ->get(route('ra.repairs.show', ['id' => $repair]))
            ->assertNotFound();

        $this->actingAs($staff)
            ->patch(route('ra.repairs.status', ['id' => $repair]), [
                'status' => 'diagnosing',
                'note' => 'Unauthorized W140',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('ra_repairs', [
            'id' => $repair,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('ra_repair_events', 0);
    }

}
