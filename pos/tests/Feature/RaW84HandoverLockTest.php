<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaW84HandoverLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_shop_owner_cannot_record_customer_handover(): void
    {
        $shop = RaShop::create([
            'name' => 'W84 Security Test Shop',
            'slug' => 'w84-security-test',
            'contact_email' => 'w84@example.test',
            'status' => 'approved',
        ]);

        $owner = User::create([
            'name' => 'W84 Test Owner',
            'email' => 'w84-owner@example.test',
            'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shop->id,
            'ra_role' => 'owner',
            'ra_status' => 'active',
        ]);

        config(['ra_w143.w84_handover_enabled' => false]);
        $branch = RaBranch::create(['ra_shop_id' => $shop->id, 'name' => 'Test branch', 'is_active' => true]);
        $customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Synthetic customer']);
        $repair = DB::table('ra_repairs')->insertGetId([
            'ra_shop_id' => $shop->id, 'ra_branch_id' => $branch->id, 'ra_customer_id' => $customer,
            'device_brand' => 'Test', 'device_model' => 'Test device', 'fault' => 'Synthetic fault', 'status' => 'completed',
        ]);

        $this->actingAs($owner)
            ->post(route('ra.w82.handover', ['id' => $repair]), [
                'receiver_name' => 'Test Customer',
                'method' => 'customer_collection',
                'confirmed' => '1',
            ])
            ->assertStatus(423);
        $this->assertDatabaseCount('ra_repair_handovers', 0);
        $this->assertDatabaseHas('ra_repairs', ['id' => $repair, 'status' => 'completed']);
    }
}
