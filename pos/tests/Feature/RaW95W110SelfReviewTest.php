<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\RaBranch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaW95W110SelfReviewTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $shop = RaShop::create([
            'name' => 'Review Security Test',
            'slug' => 'review-security-test',
            'contact_email' => 'review-security@example.test',
            'status' => 'approved',
        ]);

        $branch = RaBranch::create([
            'ra_shop_id' => $shop->id,
            'name' => 'Main',
            'is_active' => true,
        ]);

        $owner = User::create([
            'name' => 'Review Owner',
            'email' => 'review-owner@example.test',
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
            'quote_pence' => 1200,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $draft = DB::table('ra_repair_invoice_drafts')->insertGetId([
            'ra_shop_id' => $shop->id,
            'ra_branch_id' => $branch->id,
            'ra_repair_id' => $repair,
            'ra_customer_id' => $customer,
            'created_by' => $owner->id,
            'quote_snapshot_pence' => 1200,
            'currency' => 'GBP',
            'status' => 'draft_unapproved',
            'quote_snapshotted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $authorization = DB::table('ra_repair_charge_authorizations')->insertGetId([
            'ra_shop_id' => $shop->id,
            'ra_branch_id' => $branch->id,
            'ra_repair_id' => $repair,
            'ra_repair_invoice_draft_id' => $draft,
            'authorized_by' => $owner->id,
            'authorized_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $receipt = DB::table('ra_repair_receipt_reviews')->insertGetId([
            'ra_shop_id' => $shop->id,
            'ra_branch_id' => $branch->id,
            'ra_repair_id' => $repair,
            'ra_repair_charge_authorization_id' => $authorization,
            'recorded_by' => $owner->id,
            'amount_pence' => 1200,
            'payment_method' => 'cash',
            'evidence_reference' => 'SELF-REVIEW-RECEIPT',
            'status' => 'pending_review',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact(
            'shop', 'branch', 'owner', 'customer',
            'repair', 'draft', 'authorization', 'receipt'
        );
    }

    public function test_w95_receipt_recorder_cannot_review_own_entry(): void
    {
        $f = $this->fixture();

        $this->actingAs($f['owner'])->post(
            route('ra.w95.receipt_review.review', [
                'id' => $f['repair'],
                'entry' => $f['receipt'],
            ]),
            ['decision' => 'verify', 'ack' => '1']
        )->assertForbidden();

        $this->assertDatabaseHas('ra_repair_receipt_reviews', [
            'id' => $f['receipt'],
            'status' => 'pending_review',
            'reviewed_by' => null,
        ]);
    }

    public function test_w110_allocator_cannot_review_own_allocation(): void
    {
        $f = $this->fixture();

        $invoice = DB::table('ra_repair_issued_invoices')->insertGetId([
            'ra_shop_id' => $f['shop']->id,
            'ra_branch_id' => $f['branch']->id,
            'ra_repair_id' => $f['repair'],
            'ra_customer_id' => $f['customer'],
            'ra_repair_invoice_draft_id' => $f['draft'],
            'ra_repair_charge_authorization_id' => $f['authorization'],
            'issued_by' => $f['owner']->id,
            'invoice_sequence' => 1,
            'invoice_number' => 'TEST-INV-001',
            'gross_pence' => 1200,
            'net_pence' => 1000,
            'vat_pence' => 200,
            'vat_treatment' => 'standard',
            'currency' => 'GBP',
            'customer_name_snapshot' => 'Test Customer',
            'repair_description_snapshot' => 'Synthetic test repair',
            'status' => 'issued',
            'issued_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $allocation = DB::table('ra_repair_invoice_allocations')->insertGetId([
            'ra_shop_id' => $f['shop']->id,
            'ra_branch_id' => $f['branch']->id,
            'ra_repair_id' => $f['repair'],
            'ra_repair_issued_invoice_id' => $invoice,
            'ra_repair_receipt_review_id' => $f['receipt'],
            'allocated_by' => $f['owner']->id,
            'amount_pence' => 1200,
            'status' => 'pending_review',
            'evidence_note' => 'Synthetic allocation test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($f['owner'])->post(
            route('ra.w110.allocations.review', [
                'id' => $f['repair'],
                'entry' => $allocation,
            ]),
            [
                'decision' => 'accept',
                'review_note' => 'Attempted self approval',
                'ack' => '1',
            ]
        )->assertForbidden();

        $this->assertDatabaseHas('ra_repair_invoice_allocations', [
            'id' => $allocation,
            'status' => 'pending_review',
            'reviewed_by' => null,
        ]);
    }
}
