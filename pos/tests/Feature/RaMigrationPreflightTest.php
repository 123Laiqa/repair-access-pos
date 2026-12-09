<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class RaMigrationPreflightTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop;
    private RaBranch $branch;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_identity.mfa_enforce' => false]);
        $this->shop = $this->shop('migration-owner');
        $this->branch = RaBranch::create(['name' => 'Main', 'ra_shop_id' => $this->shop->id, 'is_active' => true]);
        $this->owner = $this->user('owner');
    }

    public function test_owner_can_validate_and_reconcile_a_five_file_sample_without_importing_it(): void
    {
        $this->actingAs($this->owner)->get(route('ra.migration.index'))->assertOk()->assertSee('POS migration review');
        $this->get(route('ra.migration.template', 'stock'))->assertOk()->assertDownload('migration-stock.csv');
        $this->post(route('ra.migration.preview'), [
            'source' => 'Test CSV export',
            'branch_map' => [$this->branch->id => 'MAIN'],
            'customers' => $this->csv("source_id,name\n0001,Synthetic Client\n"),
            'catalogue' => $this->csv("source_id,sku,name\n0002,ITEM-1,Synthetic phone\n"),
            'stock' => $this->csv("source_id,product_source_id,source_branch,quantity,imei\n0003,0002,MAIN,1,012345678901234\n"),
            'repairs' => $this->csv("source_id,customer_source_id,source_branch,device_model,status,deposit_pence\n0004,0001,MAIN,Synthetic phone,ready,1499\n"),
            'transactions' => $this->csv("source_id,source_branch,type,total_pence,vat_scheme\n0005,MAIN,sale,9999,margin\n0006,MAIN,refund,1000,\n"),
        ])->assertOk()->assertViewHas('report', function ($report) {
            return $report['error_count'] === 0
                && $report['totals'] === ['stock_quantity' => 1, 'deposits_pence' => 1499, 'sales_pence' => 9999, 'refunds_pence' => 1000, 'vat_unavailable' => 2];
        });
        $this->assertDatabaseCount('ra_customers', 0);
        $this->assertDatabaseCount('ra_products', 0);
        $this->assertDatabaseCount('ra_repairs', 0);
        $this->assertDatabaseCount('ra_sales', 0);
    }

    public function test_unmapped_branches_duplicate_stock_and_missing_catalogue_links_are_flagged(): void
    {
        $this->actingAs($this->owner)->post(route('ra.migration.preview'), [
            'source' => 'Test export',
            'branch_map' => [$this->branch->id => 'MAIN'],
            'catalogue' => $this->csv("source_id,sku,name\n1,ITEM-1,Device\n"),
            'stock' => $this->csv("source_id,product_source_id,source_branch,quantity,imei\n1,1,MAIN,1,012345678901234\n2,1,MAIN,1,012345678901234\n3,1,OTHER,1,\n4,999,MAIN,1,\n"),
        ])->assertOk()->assertViewHas('report', fn ($report) => $report['error_count'] === 4 && $report['totals']['stock_quantity'] === 0);
    }

    public function test_preview_rejects_sensitive_columns_and_other_shop_branch_mapping(): void
    {
        $peerShop = $this->shop('migration-peer');
        $peer = RaBranch::create(['name' => 'Peer branch', 'ra_shop_id' => $peerShop->id, 'is_active' => true]);
        $this->actingAs($this->owner)->post(route('ra.migration.preview'), [
            'source' => 'Test', 'branch_map' => [$peer->id => 'PEER'], 'customers' => $this->csv("source_id,name\n1,Test\n"),
        ])->assertForbidden();
        $this->post(route('ra.migration.preview'), [
            'source' => 'Test', 'customers' => $this->csv("source_id,name,payment_token\n1,Test,synthetic-placeholder\n"),
        ])->assertSessionHasErrors('customers');
    }

    public function test_nonowners_cannot_open_or_submit_the_migration_review(): void
    {
        $this->actingAs($this->user('cashier'))->get(route('ra.migration.index'))->assertForbidden();
        $this->post(route('ra.migration.preview'), ['source' => 'Test', 'customers' => $this->csv("source_id,name\n1,Test\n")])
            ->assertForbidden();
    }

    private function user(string $role): User
    {
        return User::forceCreate([
            'name' => ucfirst($role), 'email' => $role.'@example.test', 'password' => bcrypt('synthetic-password-12'),
            'ra_shop_id' => $this->shop->id, 'ra_role' => $role, 'ra_status' => 'active',
        ]);
    }

    private function shop(string $slug): RaShop
    {
        return RaShop::create(['name' => $slug, 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('sample.csv', $content);
    }
}
