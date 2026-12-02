<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaRepairHandoverTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $slug): array
    {
        $shop = RaShop::create(['name' => "Shop $slug", 'slug' => $slug, 'contact_email' => "$slug@example.test", 'status' => 'approved']);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Main', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $owner = User::create(['name' => 'Owner', 'email' => "owner-$slug@example.test", 'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $cashier = User::create(['name' => 'Cashier', 'email' => "cashier-$slug@example.test", 'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop->id, 'ra_branch_id' => $branch, 'user_id' => $cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Customer', 'created_at' => now(), 'updated_at' => now()]);
        return compact('shop', 'branch', 'owner', 'cashier', 'customer');
    }

    private function repair(array $s, string $status = 'completed', int $quote = 5000, bool $qcApproved = true): int
    {
        $id = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $s['shop']->id, 'ra_branch_id' => $s['branch'], 'ra_customer_id' => $s['customer'],
            'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'fault' => 'Screen', 'quote_pence' => $quote, 'status' => $status,
            'created_at' => now(), 'updated_at' => now()]);
        if ($qcApproved) {
            $check = DB::table('ra_repair_qc_checks')->insertGetId(['ra_shop_id' => $s['shop']->id, 'ra_branch_id' => $s['branch'], 'ra_repair_id' => $id,
                'recorded_by' => $s['owner']->id, 'result' => 'pass', 'checks' => '{}', 'notes' => 'All good', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_repair_qc_approvals')->insert(['ra_shop_id' => $s['shop']->id, 'ra_branch_id' => $s['branch'], 'ra_repair_id' => $id,
                'ra_repair_qc_check_id' => $check, 'approved_by' => $s['owner']->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        return $id;
    }

    private function paySale(array $s, int $repair, int $total): int
    {
        $sale = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $s['shop']->id, 'ra_branch_id' => $s['branch'], 'subtotal_pence' => $total,
            'vat_pence' => 0, 'total_pence' => $total, 'paid_pence' => $total, 'payment_method' => 'cash', 'status' => 'completed',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_repair_sale_links')->insert(['ra_shop_id' => $s['shop']->id, 'ra_branch_id' => $s['branch'], 'ra_repair_id' => $repair,
            'ra_sale_id' => $sale, 'linked_by' => $s['owner']->id, 'evidence_reference' => 'TEST', 'reason' => 'Repair payment',
            'created_at' => now(), 'updated_at' => now()]);
        return $sale;
    }

    private function form(array $overrides = []): array
    {
        return $overrides + ['receiver_name' => 'Jane Customer', 'method' => 'customer_collection', 'payment_basis' => 'paid_sale',
            'identity_checked' => '1', 'confirmed' => '1'];
    }

    public function test_paid_repair_can_be_handed_over_and_becomes_collected(): void
    {
        $s = $this->shop('paid');
        $repair = $this->repair($s);
        $sale = $this->paySale($s, $repair, 5000);

        $this->actingAs($s['cashier'])->post(route('ra.w82.handover', $repair), $this->form())->assertRedirect();

        $this->assertSame('collected', DB::table('ra_repairs')->where('id', $repair)->value('status'));
        $handover = DB::table('ra_repair_handovers')->where('ra_repair_id', $repair)->first();
        $this->assertSame($sale, (int) $handover->ra_sale_id);
        $this->assertSame('paid_sale', $handover->payment_basis);
        $this->assertSame(5000, (int) $handover->amount_due_pence);
        $this->assertTrue(DB::table('ra_repair_events')->where('ra_repair_id', $repair)->where('new_status', 'collected')->exists());
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'repair.handed_over')->exists());
    }

    public function test_handover_is_refused_when_no_sale_covers_the_amount_due(): void
    {
        $s = $this->shop('unpaid');
        $repair = $this->repair($s, quote: 5000);
        $this->paySale($s, $repair, 4000);

        $this->actingAs($s['owner'])->post(route('ra.w82.handover', $repair), $this->form())->assertStatus(422);
        $this->assertSame('completed', DB::table('ra_repairs')->where('id', $repair)->value('status'));
    }

    public function test_voided_sale_does_not_count_as_payment(): void
    {
        $s = $this->shop('voided');
        $repair = $this->repair($s);
        $sale = $this->paySale($s, $repair, 5000);
        DB::table('ra_sale_voids')->insert(['ra_shop_id' => $s['shop']->id, 'ra_sale_id' => $sale, 'requested_by' => $s['owner']->id,
            'status' => 'approved', 'reason' => 'Mistake', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($s['owner'])->post(route('ra.w82.handover', $repair), $this->form())->assertStatus(422);
    }

    public function test_only_owner_or_manager_can_release_without_payment(): void
    {
        $s = $this->shop('nocharge');
        $repair = $this->repair($s);

        $this->actingAs($s['cashier'])->post(route('ra.w82.handover', $repair),
            $this->form(['payment_basis' => 'no_charge', 'notes' => 'Warranty']))->assertForbidden();

        $this->actingAs($s['owner'])->post(route('ra.w82.handover', $repair),
            $this->form(['payment_basis' => 'no_charge', 'notes' => 'Warranty return']))->assertRedirect();
        $this->assertSame('collected', DB::table('ra_repairs')->where('id', $repair)->value('status'));
    }

    public function test_no_charge_requires_a_reason(): void
    {
        $s = $this->shop('reason');
        $repair = $this->repair($s);

        $this->actingAs($s['owner'])->post(route('ra.w82.handover', $repair), $this->form(['payment_basis' => 'no_charge']))
            ->assertSessionHasErrors('notes');
    }

    public function test_recipient_identity_check_is_required(): void
    {
        $s = $this->shop('identity');
        $repair = $this->repair($s);
        $this->paySale($s, $repair, 5000);

        $form = $this->form();
        unset($form['identity_checked']);
        $this->actingAs($s['owner'])->post(route('ra.w82.handover', $repair), $form)->assertSessionHasErrors('identity_checked');
    }

    public function test_incomplete_repairs_cannot_be_handed_over(): void
    {
        $s = $this->shop('incomplete');
        $inProgress = $this->repair($s, status: 'in_progress');
        $this->paySale($s, $inProgress, 5000);
        $this->actingAs($s['owner'])->post(route('ra.w82.handover', $inProgress), $this->form())->assertStatus(422);
    }

    public function test_quality_check_is_optional(): void
    {
        $s = $this->shop('noqc');
        $repair = $this->repair($s, qcApproved: false);
        $this->paySale($s, $repair, 5000);

        $this->actingAs($s['cashier'])->post(route('ra.w82.handover', $repair), $this->form())->assertRedirect();
        $this->assertSame('collected', DB::table('ra_repairs')->where('id', $repair)->value('status'));
        $this->assertNull(DB::table('ra_repair_handovers')->where('ra_repair_id', $repair)->value('ra_repair_qc_approval_id'));
    }

    public function test_a_failed_latest_quality_check_blocks_handover(): void
    {
        $s = $this->shop('failqc');
        $repair = $this->repair($s, qcApproved: false);
        $this->paySale($s, $repair, 5000);
        DB::table('ra_repair_qc_checks')->insert(['ra_shop_id' => $s['shop']->id, 'ra_branch_id' => $s['branch'], 'ra_repair_id' => $repair,
            'recorded_by' => $s['owner']->id, 'result' => 'fail', 'checks' => '{}', 'notes' => 'Screen flickers', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($s['owner'])->post(route('ra.w82.handover', $repair), $this->form())->assertStatus(422);
    }

    public function test_payment_can_be_taken_at_collection(): void
    {
        $s = $this->shop('paynow');
        $repair = $this->repair($s, quote: 6000);

        $this->actingAs($s['cashier'])->post(route('ra.w82.handover', $repair),
            $this->form(['payment_basis' => 'pay_now', 'payment_method' => 'card_recorded']))->assertRedirect();

        $this->assertSame('collected', DB::table('ra_repairs')->where('id', $repair)->value('status'));
        $handover = DB::table('ra_repair_handovers')->where('ra_repair_id', $repair)->first();
        $sale = DB::table('ra_sales')->find($handover->ra_sale_id);
        $this->assertSame('pay_now', $handover->payment_basis);
        $this->assertSame(6000, (int) $sale->total_pence);
        $this->assertSame(1000, (int) $sale->vat_pence);
        $this->assertSame('card_recorded', $sale->payment_method);
        $this->assertSame('completed', $sale->status);
        $this->assertSame(6000, (int) DB::table('ra_payments')->where('ra_sale_id', $sale->id)->value('amount_pence'));
        $this->assertTrue(DB::table('ra_repair_sale_links')->where('ra_repair_id', $repair)->where('ra_sale_id', $sale->id)->exists());
        $product = DB::table('ra_products')->where('ra_shop_id', $s['shop']->id)->where('sku', 'RA-REPAIR-SERVICE')->first();
        $this->assertSame(0, (int) $product->is_active);
        $this->assertSame(0, (int) $product->publish_website);
    }

    public function test_paying_at_collection_only_charges_the_remaining_balance(): void
    {
        $s = $this->shop('deposit');
        $repair = $this->repair($s, quote: 8000);
        $this->paySale($s, $repair, 2000);

        $this->actingAs($s['cashier'])->post(route('ra.w82.handover', $repair),
            $this->form(['payment_basis' => 'pay_now', 'payment_method' => 'cash']))->assertRedirect();

        $saleId = DB::table('ra_repair_handovers')->where('ra_repair_id', $repair)->value('ra_sale_id');
        $this->assertSame(6000, (int) DB::table('ra_sales')->where('id', $saleId)->value('total_pence'));
    }

    public function test_paying_at_collection_needs_a_payment_method(): void
    {
        $s = $this->shop('paymethod');
        $repair = $this->repair($s);
        $this->actingAs($s['cashier'])->post(route('ra.w82.handover', $repair), $this->form(['payment_basis' => 'pay_now']))
            ->assertSessionHasErrors('payment_method');
    }

    public function test_unregistered_vat_shop_charges_no_vat(): void
    {
        $s = $this->shop('novat');
        DB::table('ra_tax_settings')->insert(['ra_shop_id' => $s['shop']->id, 'vat_registration_status' => 'unregistered', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branch_tax_settings')->insert(['ra_shop_id' => $s['shop']->id, 'ra_branch_id' => $s['branch'], 'tax_treatment' => 'not_registered',
            'vat_registration_status' => 'unregistered', 'created_at' => now(), 'updated_at' => now()]);
        $repair = $this->repair($s, quote: 6000);

        $this->actingAs($s['owner'])->post(route('ra.w82.handover', $repair),
            $this->form(['payment_basis' => 'pay_now', 'payment_method' => 'cash']))->assertRedirect();
        $saleId = DB::table('ra_repair_handovers')->where('ra_repair_id', $repair)->value('ra_sale_id');
        $this->assertSame(0, (int) DB::table('ra_sales')->where('id', $saleId)->value('vat_pence'));
    }

    public function test_handover_cannot_be_recorded_twice(): void
    {
        $s = $this->shop('twice');
        $repair = $this->repair($s);
        $this->paySale($s, $repair, 5000);
        $this->actingAs($s['owner'])->post(route('ra.w82.handover', $repair), $this->form())->assertRedirect();
        $this->actingAs($s['owner'])->post(route('ra.w82.handover', $repair), $this->form())->assertStatus(422);
        $this->assertSame(1, DB::table('ra_repair_handovers')->where('ra_repair_id', $repair)->count());
    }

    public function test_another_shop_cannot_hand_over_the_repair(): void
    {
        $a = $this->shop('shop-a');
        $b = $this->shop('shop-b');
        $repair = $this->repair($a);
        $this->paySale($a, $repair, 5000);

        $this->actingAs($b['owner'])->post(route('ra.w82.handover', $repair), $this->form())->assertNotFound();
        $this->assertSame('completed', DB::table('ra_repairs')->where('id', $repair)->value('status'));
    }

    public function test_status_dropdown_still_cannot_set_collected_directly(): void
    {
        $s = $this->shop('dropdown');
        $repair = $this->repair($s);
        $this->actingAs($s['owner'])->patch(route('ra.repairs.status', $repair), ['status' => 'collected'])->assertStatus(423);
    }
}
