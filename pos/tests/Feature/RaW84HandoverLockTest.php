<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->actingAs($owner)
            ->post(route('ra.w82.handover', ['id' => 999999]), [
                'receiver_name' => 'Test Customer',
                'method' => 'customer_collection',
                'confirmed' => '1',
            ])
            ->assertStatus(423);
    }
}
