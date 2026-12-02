<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaW84CollectedStatusBypassTest extends TestCase
{
    use RefreshDatabase;

    public function test_collected_status_is_blocked_without_verified_handover(): void
    {
        $shop = RaShop::create([
            'name' => 'W84 Status Security Test',
            'slug' => 'w84-status-security-test',
            'contact_email' => 'w84-status@example.test',
            'status' => 'approved',
        ]);

        $branch = RaBranch::create([
            'ra_shop_id' => $shop->id,
            'name' => 'Main',
            'is_active' => true,
        ]);

        $owner = User::create([
            'name' => 'W84 Test Owner',
            'email' => 'w84-test-owner@example.test',
            'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shop->id,
            'ra_role' => 'owner',
            'ra_status' => 'active',
        ]);

        $customer = DB::table('ra_customers')->insertGetId([
            'ra_shop_id' => $shop->id,
            'name' => 'Test Customer',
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
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertDatabaseCount('ra_repair_handovers', 0);

        $this->actingAs($owner)
            ->patch(route('ra.repairs.status', ['id' => $repair]), [
                'status' => 'collected',
                'note' => 'Synthetic bypass verification',
            ])
            ->assertStatus(423);

        $this->assertDatabaseHas('ra_repairs', [
            'id' => $repair,
            'status' => 'completed',
        ]);

        $this->assertDatabaseCount('ra_repair_handovers', 0);
    }
}
