<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaW95W108W110IsolationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $shops = [];

        foreach (['a', 'b'] as $suffix) {
            $shop = RaShop::create([
                'name' => 'Security Test '.$suffix,
                'slug' => 'security-test-'.$suffix,
                'contact_email' => 'security-'.$suffix.'@example.test',
                'status' => 'approved',
            ]);

            $branch = RaBranch::create([
                'ra_shop_id' => $shop->id,
                'name' => 'Main '.$suffix,
                'is_active' => true,
            ]);

            $customer = DB::table('ra_customers')->insertGetId([
                'ra_shop_id' => $shop->id,
                'name' => 'Customer '.$suffix,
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
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $shops[$suffix] = [$shop, $repair];
        }

        $owner = User::create([
            'name' => 'Security Owner A',
            'email' => 'security-owner-a@example.test',
            'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shops['a'][0]->id,
            'ra_role' => 'owner',
            'ra_status' => 'active',
        ]);

        return [$owner, $shops['b'][1]];
    }

    public function test_w95_cross_shop_receipt_record_is_denied(): void
    {
        [$owner, $foreignRepair] = $this->fixture();

        $this->actingAs($owner)
            ->post(route('ra.w95.receipt_review.record', ['id' => $foreignRepair]), [
                'amount_pence' => 1200,
                'payment_method' => 'cash',
                'evidence_reference' => 'CROSS-SHOP-W95',
                'ack' => '1',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('ra_repair_receipt_reviews', 0);
    }

    public function test_w108_cross_shop_identity_record_is_denied(): void
    {
        [$owner, $foreignRepair] = $this->fixture();

        $this->actingAs($owner)
            ->post(route('ra.w108.identity.record', ['id' => $foreignRepair]), [
                'recipient_name' => 'Test Customer',
                'recipient_relation' => 'customer',
                'verification_method' => 'in_person_known',
                'evidence_reference' => 'CROSS-SHOP-W108',
                'notes' => 'Synthetic identity test evidence',
                'ack' => '1',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('ra_repair_collection_identity_checks', 0);
    }

    public function test_w110_cross_shop_invoice_allocation_is_denied(): void
    {
        [$owner, $foreignRepair] = $this->fixture();

        $this->actingAs($owner)
            ->post(route('ra.w110.allocations.allocate', ['id' => $foreignRepair]), [
                'receipt_id' => 999999,
                'evidence_note' => 'Synthetic cross-shop allocation test',
                'ack' => '1',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('ra_repair_invoice_allocations', 0);
    }
}
