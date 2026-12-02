<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\RaBranch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaW108SelfReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_recorder_cannot_approve_own_evidence(): void
    {
        $shop = RaShop::create([
            'name' => 'W108 Review Test',
            'slug' => 'w108-review-test',
            'contact_email' => 'w108-review@example.test',
            'status' => 'approved',
        ]);

        $branch = RaBranch::create([
            'ra_shop_id' => $shop->id,
            'name' => 'Main',
            'is_active' => true,
        ]);

        $owner = User::create([
            'name' => 'W108 Owner',
            'email' => 'w108-owner@example.test',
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
            'status' => 'ready_for_collection',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)->post(
            route('ra.w108.identity.record', ['id' => $repair]),
            [
                'recipient_name' => 'Test Customer',
                'recipient_relation' => 'customer',
                'verification_method' => 'in_person_known',
                'evidence_reference' => 'W108-SELF-REVIEW',
                'notes' => 'Synthetic identity evidence only',
                'ack' => '1',
            ]
        )->assertRedirect();

        $entry = DB::table('ra_repair_collection_identity_checks')
            ->where('ra_repair_id', $repair)
            ->first();

        $this->assertNotNull($entry);
        $this->assertSame('pending_review', $entry->status);

        $this->actingAs($owner)->post(
            route('ra.w108.identity.review', [
                'id' => $repair,
                'entry' => $entry->id,
            ]),
            [
                'decision' => 'verify',
                'decision_note' => 'Attempted self approval',
                'ack' => '1',
            ]
        )->assertForbidden();

        $this->assertDatabaseHas('ra_repair_collection_identity_checks', [
            'id' => $entry->id,
            'status' => 'pending_review',
            'reviewed_by' => null,
        ]);
    }
}
