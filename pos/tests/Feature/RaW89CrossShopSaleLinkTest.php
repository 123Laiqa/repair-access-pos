<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaW89CrossShopSaleLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_cannot_link_another_shops_sale_to_its_repair(): void
    {
        $shops = [];

        foreach (['a', 'b'] as $suffix) {
            $shop = RaShop::create([
                'name' => 'W89 Test Shop '.$suffix,
                'slug' => 'w89-test-'.$suffix,
                'contact_email' => 'w89-'.$suffix.'@example.test',
                'status' => 'approved',
            ]);

            $branch = RaBranch::create([
                'ra_shop_id' => $shop->id,
                'name' => 'Main '.$suffix,
                'is_active' => true,
            ]);

            $customerId = DB::table('ra_customers')->insertGetId([
                'ra_shop_id' => $shop->id,
                'name' => 'Customer '.$suffix,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $shops[$suffix] = [$shop, $branch, $customerId];
        }

        [$shopA, $branchA, $customerA] = $shops['a'];
        [$shopB, $branchB, $customerB] = $shops['b'];

        $owner = User::create([
            'name' => 'W89 Owner A',
            'email' => 'w89-owner-a@example.test',
            'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shopA->id,
            'ra_role' => 'owner',
            'ra_status' => 'active',
        ]);

        $repairId = DB::table('ra_repairs')->insertGetId([
            'ra_shop_id' => $shopA->id,
            'ra_branch_id' => $branchA->id,
            'ra_customer_id' => $customerA,
            'device_brand' => 'Test Brand',
            'device_model' => 'Test Model',
            'fault' => 'Synthetic test fault',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $foreignSaleId = DB::table('ra_sales')->insertGetId([
            'ra_shop_id' => $shopB->id,
            'ra_branch_id' => $branchB->id,
            'ra_customer_id' => $customerB,
            'subtotal_pence' => 1000,
            'vat_pence' => 200,
            'total_pence' => 1200,
            'paid_pence' => 1200,
            'payment_method' => 'cash',
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->from(route('ra.w89.repair_sale_link.show', ['id' => $repairId]))
            ->post(route('ra.w89.repair_sale_link.store', ['id' => $repairId]), [
                'sale_id' => $foreignSaleId,
                'evidence_reference' => 'W89-SECURITY-TEST',
                'reason' => 'Testing cross shop sale isolation in memory only.',
                'attest' => '1',
            ])
            ->assertSessionHasErrors('sale_id');

        $this->assertDatabaseCount('ra_repair_sale_links', 0);
    }
}
