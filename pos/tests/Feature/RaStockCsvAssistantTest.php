<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// 0755 Stock CSV assistant: a helper's suggested mapping feeds the existing stock-count preview → confirm path.
class RaStockCsvAssistantTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $a; private RaBranch $b; private User $owner; private User $manager;
    private int $case; private int $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Stock Test Shop', 'slug' => 'stock-test', 'contact_email' => 's@example.test', 'status' => 'approved']);
        $this->a = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Branch A', 'is_active' => true]);
        $this->b = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Branch B', 'is_active' => true]);
        $this->owner = $this->user('owner', 'stock-owner@example.test');
        $this->manager = $this->user('manager', 'stock-manager@example.test');
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'user_id' => $this->manager->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->case = $this->product('SAMPLE-CASE', false);
        $this->phone = $this->product('SAMPLE-PHONE', true);
        foreach ([$this->a->id => 5, $this->b->id => 9] as $branch => $qty) $this->stock($branch, $this->case, $qty);
        $this->stock($this->a->id, $this->phone, 1);
        DB::table('ra_serial_units')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $this->phone, 'serial' => '350000000000001', 'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(string $role, string $email): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $email, 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function product(string $sku, bool $serial): int
    {
        return DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => $sku, 'name' => $sku, 'price_pence' => 1000, 'cost_pence' => 0, 'vat_bps' => 2000,
            'serialized' => $serial, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function stock(int $branch, int $product, int $qty): void
    {
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function qty(int $branch, int $product): int
    {
        return (int) DB::table('ra_stocks')->where('ra_branch_id', $branch)->where('ra_product_id', $product)->value('quantity');
    }

    private function columns(string $csv, ?string $proposal = null, ?User $as = null, ?int $branch = null)
    {
        return $this->actingAs($as ?? $this->owner)->post('/pos/inventory/files/columns', ['branch_id' => $branch ?? $this->a->id,
            'file' => UploadedFile::fake()->createWithContent('count.csv', $csv), 'proposed_map' => $proposal]);
    }

    private function preview(string $csv, string $proposal, ?User $as = null)
    {
        $c = $this->columns($csv, $proposal, $as)->assertOk();
        $chosen = $c->viewData('chosen');
        return $this->actingAs($as ?? $this->owner)->post('/pos/inventory/files/preview', ['token' => $c->viewData('token'),
            'map' => ['sku' => $chosen['sku'], 'quantity' => $chosen['quantity'], 'imei' => $chosen['imei'] ?? null], 'duplicates' => 'reject']);
    }

    private const MAP = '{"sku":"Item code","quantity":"Counted","imei":"Device ID"}';

    public function test_strict_mapping_preselects_only_exact_headers(): void
    {
        $r = $this->columns("Item code,Counted,Device ID\nSAMPLE-CASE,7,\n", self::MAP)->assertOk()->assertSee('Shop</strong> Stock Test Shop', false);
        $this->assertSame(['sku' => 0, 'quantity' => 1, 'imei' => 2], array_intersect_key($r->viewData('chosen'), array_flip(['sku', 'quantity', 'imei'])));
        $this->assertSame([], $r->viewData('proposal')['problems']);

        $bad = $this->columns("Item code,Counted,Counted\nSAMPLE-CASE,7,7\n", '{"sku":"Item code","quantity":"Counted","price":"Item code"}')->assertOk();
        $problems = implode(' ', $bad->viewData('proposal')['problems']);
        $this->assertStringContainsString('unknown field "price"', $problems);
        $this->assertStringContainsString('appears more than once', $problems);
        $this->assertArrayNotHasKey('quantity', $bad->viewData('chosen'));

        $this->assertStringContainsString('could not be read', implode(' ', $this->columns("a,b\n1,2\n", 'not json')->viewData('proposal')['problems']));
        $this->assertStringContainsString('one column for two fields', implode(' ', $this->columns("Item code,Counted\nX,1\n", '{"sku":"Item code","quantity":"item code"}')->viewData('proposal')['problems']));
    }

    public function test_preview_shows_current_and_proposed_without_writing_then_confirm_posts_once(): void
    {
        $p = $this->preview("Item code,Counted,Device ID\nSAMPLE-CASE,7,\n", self::MAP)->assertOk()->assertSee('Confirm stock counts');
        $rows = $p->viewData('rows');
        $this->assertSame([5, 7], [$rows[0]['current'], $rows[0]['quantity']]);
        $this->assertSame(5, $this->qty($this->a->id, $this->case), 'no write before confirmation');
        $this->assertSame(0, DB::table('ra_stock_file_batches')->count());

        $token = $p->viewData('token');
        $this->actingAs($this->owner)->post('/pos/inventory/files/confirm', ['token' => $token])->assertRedirect()->assertSessionHas('message', fn ($m) => str_contains($m, 'Stock counts recorded'));
        $this->assertSame(7, $this->qty($this->a->id, $this->case));
        $this->assertSame(9, $this->qty($this->b->id, $this->case), 'other branch untouched');
        $this->assertSame(1, $this->qty($this->a->id, $this->phone), 'unlisted SKU unchanged');
        $batch = DB::table('ra_stock_file_batches')->first();
        $this->actingAs($this->owner)->get('/pos/inventory/files/receipts/'.$batch->id.'/csv')->assertOk();

        $this->actingAs($this->owner)->post('/pos/inventory/files/confirm', ['token' => $token])->assertSessionHas('message', 'This stock count was already recorded.');
        $this->assertSame(7, $this->qty($this->a->id, $this->case), 'repeat confirm does not write again');
        $this->assertSame(1, DB::table('ra_stock_file_batches')->count());
    }

    public function test_bad_rows_block_the_preview(): void
    {
        $issues = fn (string $csv) => collect($this->preview($csv, self::MAP)->viewData('issues'))->pluck('reason')->implode(' | ');
        $this->assertStringContainsString('SKU is absent', $issues("Item code,Counted,Device ID\nNOT-A-SKU,1,\n"));
        $this->assertStringContainsString('Repeats row', $issues("Item code,Counted,Device ID\nSAMPLE-CASE,3,\nSAMPLE-CASE,4,\n"));
        $this->assertStringContainsString('non-negative whole number', $issues("Item code,Counted,Device ID\nSAMPLE-CASE,-2,\n"));
        $this->assertStringContainsString('non-negative whole number', $issues("Item code,Counted,Device ID\nSAMPLE-CASE,,\n"));
        $this->assertStringContainsString('non-negative whole number', $issues("Item code,Counted,Device ID\nSAMPLE-CASE,2.5,\n"));
        // Tracked device: IMEI required, quantity 0/1 only, IMEI must belong to this branch and product.
        $this->assertStringContainsString('one IMEI per tracked unit', $issues("Item code,Counted,Device ID\nSAMPLE-PHONE,1,\n"));
        $this->assertStringContainsString('Leave IMEI blank', $issues("Item code,Counted,Device ID\nSAMPLE-CASE,1,350000000000001\n"));
        DB::table('ra_serial_units')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->b->id, 'ra_product_id' => $this->phone, 'serial' => '350000000000002', 'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertStringContainsString('unavailable at the selected branch', $issues("Item code,Counted,Device ID\nSAMPLE-PHONE,1,350000000000002\n"));
        $this->assertStringContainsString('Repeats row', $issues("Item code,Counted,Device ID\nSAMPLE-PHONE,1,350000000000001\nSAMPLE-PHONE,0,350000000000001\n"));
        $this->assertSame(5, $this->qty($this->a->id, $this->case));
    }

    public function test_reserved_stock_cannot_be_counted_away(): void
    {
        $attempt = DB::table('ra_stripe_payment_attempts')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'user_id' => $this->owner->id,
            'checkout_token' => (string) \Illuminate\Support\Str::uuid(), 'request_hash' => str_repeat('b', 64), 'mode' => 'test', 'amount_pence' => 4000, 'currency' => 'gbp',
            'cart_snapshot' => '[]', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stripe_stock_reservations')->insert(['ra_stripe_payment_attempt_id' => $attempt, 'ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $this->case,
            'serial' => null, 'quantity' => 4, 'status' => 'reserved', 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        $issues = collect($this->preview("Item code,Counted,Device ID\nSAMPLE-CASE,2,\n", self::MAP)->viewData('issues'))->pluck('reason')->implode(' ');
        $this->assertStringContainsString('reserved for an order', $issues);
    }

    public function test_stale_preview_is_rejected_on_confirm(): void
    {
        $token = $this->preview("Item code,Counted,Device ID\nSAMPLE-CASE,7,\n", self::MAP)->viewData('token');
        DB::table('ra_stocks')->where('ra_branch_id', $this->a->id)->where('ra_product_id', $this->case)->update(['quantity' => 6]); // a sale or count after preview
        $this->actingAs($this->owner)->post('/pos/inventory/files/confirm', ['token' => $token])->assertSessionHasErrors();
        $this->assertSame(6, $this->qty($this->a->id, $this->case));
        $this->assertSame(0, DB::table('ra_stock_file_batches')->count());
    }

    public function test_branch_and_role_scope(): void
    {
        // Manager assigned to branch A only.
        $this->columns("Item code,Counted\nSAMPLE-CASE,1\n", null, $this->manager, $this->b->id)->assertForbidden();
        $this->columns("Item code,Counted\nSAMPLE-CASE,1\n", null, $this->manager)->assertOk();
        // Staff cannot use it.
        $this->columns("Item code,Counted\nSAMPLE-CASE,1\n", null, $this->user('staff', 'stock-staff@example.test'))->assertForbidden();
        // Another shop's owner cannot use this shop's branch or this shop's preview.
        $other = RaShop::create(['name' => 'Other Shop', 'slug' => 'other-stock', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $other->id, 'name' => 'Other A', 'is_active' => true]);
        $otherOwner = User::create(['name' => 'O', 'email' => 'other-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->columns("Item code,Counted\nSAMPLE-CASE,1\n", null, $otherOwner)->assertForbidden();
        $token = $this->preview("Item code,Counted,Device ID\nSAMPLE-CASE,7,\n", self::MAP)->viewData('token');
        $this->actingAs($otherOwner)->post('/pos/inventory/files/confirm', ['token' => $token])->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/inventory/files/confirm', ['token' => $token])->assertForbidden(); // bound to the person who previewed
        $this->assertSame(5, $this->qty($this->a->id, $this->case));
    }

    public function test_assistant_card_is_on_the_stock_page(): void
    {
        $this->actingAs($this->owner)->get('/pos/inventory/files')->assertOk()->assertSee('Stock CSV assistant')
            ->assertSee('Products that are not listed in the file stay unchanged.')->assertSee('Stock Test Shop');
    }
}
