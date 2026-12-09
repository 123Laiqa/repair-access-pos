<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Branch and shop boundaries for the counter repair booking screen, which
 * technicians can now open for the branches they are assigned to.
 * Synthetic shops, branches and people only.
 */
class RaCounterBookingAccessTest extends TestCase
{
    use RefreshDatabase;

    private int $shopA; private int $shopB; private int $a1; private int $a2; private int $b1;
    private User $owner; private User $tech; private User $unassignedTech; private User $techB;

    protected function setUp(): void
    {
        parent::setUp();
        $shop = fn ($s) => DB::table('ra_shops')->insertGetId(['name' => "Synthetic $s", 'slug' => "syn-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $branch = fn ($s, $n) => DB::table('ra_branches')->insertGetId(['ra_shop_id' => $s, 'name' => $n, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->shopA = $shop('a'); $this->shopB = $shop('b');
        $this->a1 = $branch($this->shopA, 'Alpha One'); $this->a2 = $branch($this->shopA, 'Alpha Two'); $this->b1 = $branch($this->shopB, 'Beta One');
        $u = fn ($s, $role, $e) => User::query()->forceCreate(['name' => ucfirst($role).' '.$e, 'email' => $e, 'password' => bcrypt('synthetic-'.$e), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $s]);
        $this->owner = $u($this->shopA, 'owner', 'oa@example.test');
        $this->tech = $u($this->shopA, 'technician', 'ta@example.test');
        $this->unassignedTech = $u($this->shopA, 'technician', 'tu@example.test');
        $this->techB = $u($this->shopB, 'technician', 'tb@example.test');
        $assign = fn ($s, $b, $user) => DB::table('ra_branch_user')->insert(['ra_shop_id' => $s, 'ra_branch_id' => $b, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        $assign($this->shopA, $this->a2, $this->tech);
        $assign($this->shopB, $this->b1, $this->techB);
    }

    private function booking(int $branchId): array
    {
        return ['branch_id' => $branchId, 'service_id' => 1, 'repair_price' => '10.00', 'customer_name' => 'Synthetic Customer', 'fulfilment_mode' => 'shop_drop_off'];
    }

    public function test_assigned_technician_sees_only_their_branch(): void
    {
        $html = $this->actingAs($this->tech)->get(route('ra.fast_repair'))->assertOk()->getContent();
        $radio = fn ($id) => 'name="branch_id" value="'.$id.'"';
        $this->assertStringContainsString($radio($this->a2), $html);
        $this->assertStringNotContainsString($radio($this->a1), $html);
        $this->assertStringNotContainsString($radio($this->b1), $html);
    }

    public function test_technician_without_a_branch_is_refused(): void
    {
        $this->actingAs($this->unassignedTech)->get(route('ra.fast_repair'))->assertForbidden();
    }

    public function test_technician_cannot_book_into_unassigned_or_other_shop_branch(): void
    {
        $this->actingAs($this->tech)->postJson(route('ra.fast_repair.create'), $this->booking($this->a1))->assertForbidden();
        $this->actingAs($this->tech)->postJson(route('ra.fast_repair.create'), $this->booking($this->b1))->assertForbidden();
        $this->actingAs($this->techB)->postJson(route('ra.fast_repair.create'), $this->booking($this->a2))->assertForbidden();
        $this->assertDatabaseCount('ra_repairs', 0);
    }

    public function test_customer_search_hides_walk_in_placeholder_and_other_shops(): void
    {
        $customer = fn ($s, $name) => DB::table('ra_customers')->insertGetId(['ra_shop_id' => $s, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        $placeholder = $customer($this->shopA, 'Walk-in customer');
        $real = $customer($this->shopA, 'Walker Synthetic');
        $customer($this->shopB, 'Walker Other Shop');
        DB::table('ra_counter_walk_in_customers')->insert(['ra_shop_id' => $this->shopA, 'ra_customer_id' => $placeholder, 'created_at' => now(), 'updated_at' => now()]);

        $ids = collect($this->actingAs($this->owner)
            ->getJson(route('ra.fast_repair', ['customer_search' => 'Walk', 'branch_id' => $this->a1]))
            ->assertOk()->json())->pluck('id')->all();
        $this->assertSame([$real], $ids);

        $this->actingAs($this->tech)
            ->getJson(route('ra.fast_repair', ['customer_search' => 'Walk', 'branch_id' => $this->a1]))
            ->assertForbidden();
    }
}
