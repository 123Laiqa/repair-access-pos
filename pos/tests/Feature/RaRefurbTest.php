<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaRefurbTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private int $used; private int $gradeA; private int $screen; private User $owner; private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix Phones', 'slug' => 'fix-phones-rf', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'rf-owner@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->tech = User::query()->forceCreate(['name' => 'Tech', 'email' => 'rf-tech@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'technician', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->tech->id] + $now);
        $this->used = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'iPhone 12 bought in', 'sku' => 'IP12-IN', 'serialized' => 1, 'price_pence' => 0] + $now);
        $this->gradeA = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'iPhone 12 Grade A', 'sku' => 'IP12-A', 'serialized' => 1, 'price_pence' => 32900] + $now);
        $this->screen = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'iPhone 12 screen', 'sku' => 'SCR-12', 'serialized' => 0, 'price_pence' => 9000, 'cost_pence' => 4500] + $now);
        DB::table('ra_stocks')->insert([['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $this->used, 'quantity' => 1] + $now,
            ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $this->screen, 'quantity' => 5] + $now]);
        $unit = DB::table('ra_serial_units')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $this->used, 'serial' => '350000000000011', 'status' => 'in_stock'] + $now);
        $customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Seller Sample', 'phone' => '07700 900111'] + $now);
        DB::table('ra_catalog_buy_intakes')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'product_id' => $this->used, 'customer_id' => $customer,
            'created_by' => $this->owner->id, 'serial_unit_id' => $unit, 'imei_serial' => '350000000000011', 'acquisition_pence' => 15000, 'payment_method' => 'bank'] + $now);
        config(['ra_refurb.enabled' => true]);
    }

    private function stock(int $product): int
    {
        return (int) DB::table('ra_stocks')->where('ra_product_id', $product)->where('ra_branch_id', $this->branch)->value('quantity');
    }

    private function allChecks(string $v = 'pass'): array
    {
        return array_fill_keys(array_keys(config('ra_refurb.checks')), $v);
    }

    public function test_device_is_refurbished_graded_and_put_back_on_sale_by_a_second_person(): void
    {
        $this->actingAs($this->tech)->post('/pos/refurb', ['serial' => '350000000000011'])->assertRedirect();
        $job = DB::table('ra_refurb_jobs')->first();
        $this->assertSame([15000, 'refurbishing', 0], [(int) $job->acquisition_pence, DB::table('ra_serial_units')->value('status'), $this->stock($this->used)]);
        $this->actingAs($this->tech)->post('/pos/refurb', ['serial' => '350000000000011'])->assertSessionHasErrors('serial'); // not in stock any more

        $url = "/pos/refurb/{$job->id}";
        $this->post("{$url}/grade", ['grade' => 'A'])->assertSessionHasErrors('grade'); // wipe first
        $this->post("{$url}/wipe", ['method' => 'Factory reset', 'reference' => 'WIPE-0001', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->post("{$url}/grade", ['grade' => 'A'])->assertSessionHasErrors('grade'); // tests first
        $this->post("{$url}/checks", ['checks' => ['display' => 'fail'] + $this->allChecks()])->assertSessionHasNoErrors();
        $this->post("{$url}/grade", ['grade' => 'A'])->assertSessionHasErrors('grade'); // failed test: D only
        $this->post("{$url}/part", ['sku' => 'SCR-12', 'quantity' => 1])->assertSessionHasNoErrors();
        $this->assertSame(4, $this->stock($this->screen));
        $this->post("{$url}/checks", ['checks' => $this->allChecks()]);
        $this->post("{$url}/grade", ['grade' => 'A', 'notes' => 'New screen', 'labour' => '20.00'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('cost so far £215.00', false);

        $this->post("{$url}/release", ['product_id' => $this->gradeA, 'confirm' => 1])->assertSessionHasErrors('job'); // same person who started
        $this->actingAs($this->owner)->post("{$url}/release", ['product_id' => $this->screen, 'confirm' => 1])->assertSessionHasErrors('product_id');
        $this->actingAs($this->owner)->post("{$url}/release", ['product_id' => $this->gradeA, 'confirm' => 1])->assertSessionHasNoErrors();
        $unit = DB::table('ra_serial_units')->first();
        $this->assertSame(['in_stock', $this->gradeA, 'A'], [$unit->status, (int) $unit->ra_product_id, $unit->grade]);
        $this->assertSame([0, 1], [$this->stock($this->used), $this->stock($this->gradeA)]);
        $this->assertSame('done', DB::table('ra_refurb_jobs')->value('status'));
        $audit = json_decode(DB::table('ra_audit_logs')->where('action', 'refurb.released')->value('details'), true);
        $this->assertSame(21500, $audit['cost_pence']);
        $this->actingAs($this->owner)->post("{$url}/part", ['sku' => 'SCR-12', 'quantity' => 1])->assertSessionHasErrors('job');
    }

    public function test_locked_or_blacklisted_devices_cannot_be_graded_for_sale_and_can_be_written_off(): void
    {
        $this->actingAs($this->tech)->post('/pos/refurb', ['serial' => '350000000000011']);
        $id = DB::table('ra_refurb_jobs')->value('id');
        $this->post("/pos/refurb/{$id}/wipe", ['method' => 'Factory reset', 'reference' => 'W-2', 'confirm' => 1]);
        $this->post("/pos/refurb/{$id}/checks", ['checks' => ['locks' => 'fail'] + $this->allChecks()]);
        $this->post("/pos/refurb/{$id}/grade", ['grade' => 'D'])->assertSessionHasErrors('grade');
        $this->post("/pos/refurb/{$id}/scrap", ['reason' => 'iCloud locked'])->assertForbidden();
        $this->actingAs($this->owner)->post("/pos/refurb/{$id}/scrap", ['reason' => 'iCloud locked'])->assertSessionHasNoErrors();
        $this->assertSame('scrapped', DB::table('ra_serial_units')->value('status'));
        $this->assertSame(0, $this->stock($this->used));
    }

    public function test_access_is_limited_to_the_shop_branch_and_roles(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $cashier = User::query()->forceCreate(['name' => 'C', 'email' => 'rf-c@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'cashier', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->actingAs($cashier)->get('/pos/refurb')->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/refurb', ['serial' => '350000000000011']);
        $id = DB::table('ra_refurb_jobs')->value('id');
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other-rf', 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        $outsider = User::query()->forceCreate(['name' => 'Out', 'email' => 'rf-out@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $other]);
        $this->actingAs($outsider)->get("/pos/refurb/{$id}")->assertNotFound();
        $this->actingAs($outsider)->post('/pos/refurb', ['serial' => '350000000000011'])->assertSessionHasErrors('serial');
        $elsewhere = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Market St', 'is_active' => 1] + $now);
        $tech2 = User::query()->forceCreate(['name' => 'T2', 'email' => 'rf-t2@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'technician', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $elsewhere, 'user_id' => $tech2->id] + $now);
        $this->actingAs($tech2)->get("/pos/refurb/{$id}")->assertForbidden();
        config(['ra_refurb.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/refurb')->assertNotFound();
    }
}
