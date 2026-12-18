<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Reloadable gift cards: issue, reload, partial redemption, refund to card, retries. Synthetic data only. */
class RaGiftCardsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $cashier; private int $product;

    protected function setUp(): void
    {
        // The refund / cash-session routes this test drives sit behind ra_financial.actions_enabled,
        // which is off by default. Routes are registered while the app boots, so the flag has to be
        // set before parent::setUp(), and is cleared again in tearDown so other tests are unaffected.
        putenv('RA_FINANCIAL_ACTIONS_ENABLED=true');
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'GC Shop', 'slug' => 'gc-shop', 'contact_email' => 'gc@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'GC Owner', 'email' => 'gc-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'GC Branch', 'is_active' => true]);
        $this->cashier = User::create(['name' => 'GC Cashier', 'email' => 'gc-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'GC-1', 'name' => 'Case', 'price_pence' => 1200, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->product, 'quantity' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        putenv('RA_FINANCIAL_ACTIONS_ENABLED');
        parent::tearDown();
    }

    private function switchOn(): void
    {
        DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $this->shop->id, 'feature' => 'gift-cards'], ['enabled' => true]);
    }

    private function issue(array $extra = []): array
    {
        return $this->actingAs($this->cashier)->postJson('/pos/gift-cards', $extra + ['branch_id' => $this->branch->id, 'amount' => '20.00', 'method' => 'cash', 'idempotency_key' => (string) Str::uuid()])
            ->assertCreated()->json();
    }

    private function sell(string $code, int $qty, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->cashier)->post('/pos/checkout', $extra + ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'payment_method' => 'gift_card', 'gift_card_code' => $code, 'items' => [['product_id' => $this->product, 'quantity' => $qty]]]);
    }

    private function balance(int $id): int
    {
        return (int) DB::table('ra_gift_cards')->where('id', $id)->value('balance_pence');
    }

    public function test_switched_off_by_default(): void
    {
        $this->actingAs($this->cashier)->postJson('/pos/gift-cards', ['branch_id' => $this->branch->id, 'amount' => '20.00', 'method' => 'cash', 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->actingAs($this->cashier)->post('/pos/checkout', ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'payment_method' => 'gift_card', 'gift_card_code' => 'ABCDEFGH', 'items' => [['product_id' => $this->product, 'quantity' => 1]]])->assertForbidden();
        $this->assertSame(0, DB::table('ra_sales')->count());
    }

    public function test_issue_returns_code_once_stores_only_hash_and_retry_is_one_card(): void
    {
        $this->switchOn();
        $key = (string) Str::uuid();
        $body = ['branch_id' => $this->branch->id, 'amount' => '20.00', 'method' => 'cash', 'idempotency_key' => $key];
        $first = $this->actingAs($this->cashier)->postJson('/pos/gift-cards', $body)->assertCreated()->json();
        $this->assertSame(16, strlen($first['code']));
        $this->assertSame(2000, $first['balance_pence']);
        $again = $this->actingAs($this->cashier)->postJson('/pos/gift-cards', $body)->assertOk()->json();
        $this->assertNull($again['code']);
        $this->assertSame(1, DB::table('ra_gift_cards')->count());
        $this->assertSame(1, DB::table('ra_gift_card_entries')->count());
        $this->assertStringNotContainsString($first['code'], json_encode(DB::table('ra_gift_cards')->first()));
        // Cash taken for the card is in the till ledger once.
        $this->assertSame(2000, (int) DB::table('ra_cash_entries')->where('type', 'gift_card_cash')->sum('amount_pence'));
        // Lookup by code, with spaces or lower case.
        $this->actingAs($this->cashier)->getJson('/pos/gift-cards/lookup?code='.urlencode(strtolower(chunk_split($first['code'], 4, ' '))))
            ->assertOk()->assertJsonPath('balance_pence', 2000);
    }

    public function test_reload_and_custom_code_uniqueness(): void
    {
        $this->switchOn();
        $card = $this->issue(['code' => 'PRINTED-0001']);
        $this->assertSame('PRINTED0001', $card['code']);
        $this->actingAs($this->cashier)->postJson('/pos/gift-cards', ['code' => 'printed0001', 'branch_id' => $this->branch->id, 'amount' => '5.00', 'method' => 'card_recorded', 'idempotency_key' => (string) Str::uuid()])
            ->assertStatus(422);
        $key = (string) Str::uuid();
        foreach ([1, 2] as $_) {
            $this->actingAs($this->cashier)->postJson('/pos/gift-cards/'.$card['id'].'/reload', ['branch_id' => $this->branch->id, 'amount' => '10.00', 'method' => 'card_recorded', 'idempotency_key' => $key])->assertOk();
        }
        $this->assertSame(3000, $this->balance($card['id']));
    }

    public function test_partial_redemption_keeps_the_rest_on_the_card_and_retry_redeems_once(): void
    {
        $this->switchOn();
        $card = $this->issue();
        $token = (string) Str::uuid();
        $payload = ['checkout_token' => $token];
        $this->sell($card['code'], 1, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->sell($card['code'], 1, $payload)->assertRedirect();
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(800, $this->balance($card['id']));
        $sale = DB::table('ra_sales')->first();
        $this->assertSame('gift_card', $sale->payment_method);
        $this->assertSame(1200, (int) $sale->paid_pence);
        $this->assertSame(1, DB::table('ra_gift_card_entries')->where('type', 'redeem')->count());
    }

    public function test_card_short_of_total_needs_a_second_method_and_cash_rest_goes_to_the_till(): void
    {
        $this->switchOn();
        $card = $this->issue(); // £20, basket £24
        $this->sell($card['code'], 2)->assertSessionHasErrors('gift_card_rest_method');
        $this->assertSame(2000, $this->balance($card['id']));
        $this->sell($card['code'], 2, ['gift_card_rest_method' => 'cash', 'tendered' => '5.00'])->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->first();
        $this->assertSame(0, $this->balance($card['id']));
        $this->assertSame(2400, (int) $sale->paid_pence);
        $this->assertSame(100, (int) $sale->change_pence);
        $this->assertSame([2000, 400], DB::table('ra_payments')->where('ra_sale_id', $sale->id)->orderBy('id')->pluck('amount_pence')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(400, (int) DB::table('ra_cash_entries')->where('type', 'cash_sale')->where('source_id', $sale->id)->value('amount_pence'));
        // Empty card is refused.
        $this->sell($card['code'], 1)->assertSessionHasErrors('gift_card_code');
    }

    public function test_refund_goes_back_to_the_original_card_up_to_what_it_paid(): void
    {
        $this->switchOn();
        $card = $this->issue();
        $this->sell($card['code'], 1)->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->first();
        $line = DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->first();
        $this->actingAs($this->owner)->post('/pos/returns', ['sale_id' => $sale->id, 'reason' => 'Unwanted', 'reason_category' => 'unwanted',
            'receipt_verified' => '1', 'items' => [['sale_line_id' => $line->id, 'quantity' => 1]]])->assertRedirect();
        $return = DB::table('ra_sale_returns')->first();
        $rl = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $return->id)->first();
        $this->actingAs($this->owner)->post('/pos/returns/lines/'.$rl->id.'/condition', ['condition' => 'good', 'notes' => 'ok'])->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/returns/'.$return->id.'/approve', ['condition_verified' => '1'])->assertRedirect();
        $key = (string) Str::uuid();
        $this->actingAs($this->owner)->postJson('/pos/returns/'.$return->id.'/refund-request', ['method' => 'gift_card', 'amount_pence' => 1200, 'idempotency_key' => $key])->assertSuccessful();
        $refund = DB::table('ra_sale_refunds')->first();
        $this->assertSame(800, $this->balance($card['id'])); // nothing moves until completed
        $confirm = ['settlement_reference' => 'GC-TEST', 'settlement_evidence' => 'Restored to card', 'confirmed_externally' => '1'];
        $this->actingAs($this->owner)->postJson('/pos/refunds/'.$refund->id.'/complete', $confirm)->assertOk();
        $this->actingAs($this->owner)->postJson('/pos/refunds/'.$refund->id.'/complete', $confirm)->assertOk();
        $this->assertSame(2000, $this->balance($card['id']));
        $this->assertSame(1, DB::table('ra_gift_card_entries')->where('type', 'refund')->count());
        $this->assertSame(0, DB::table('ra_cash_entries')->where('type', 'cash_refund')->count());
    }

    public function test_returns_page_offers_the_card_back_only_for_card_paid_sales_and_409_reads_clearly(): void
    {
        $this->switchOn();
        $card = $this->issue();
        $this->sell($card['code'], 1)->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->first();
        $line = DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->first();
        $this->actingAs($this->owner)->post('/pos/returns', ['sale_id' => $sale->id, 'reason' => 'Unwanted', 'reason_category' => 'unwanted',
            'receipt_verified' => '1', 'items' => [['sale_line_id' => $line->id, 'quantity' => 1]]])->assertRedirect();
        $return = DB::table('ra_sale_returns')->first();
        // Approving before inspection is refused with a readable page, not a bare error screen.
        $this->actingAs($this->owner)->post('/pos/returns/'.$return->id.'/approve', ['condition_verified' => '1'])
            ->assertStatus(409)->assertSee('All returned products must be inspected before approval.')->assertDontSee('Oops');
        $rl = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $return->id)->first();
        $this->actingAs($this->owner)->post('/pos/returns/lines/'.$rl->id.'/condition', ['condition' => 'good', 'notes' => 'ok'])->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/returns/'.$return->id.'/approve', ['condition_verified' => '1'])->assertRedirect();
        $receipt = 'RA-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT);
        $this->actingAs($this->owner)->get('/pos/returns?receipt='.$receipt)->assertOk()
            ->assertSee('<option value="gift_card">', false)->assertDontSee('<option value="loyalty_points">', false);
    }

    public function test_gift_card_refund_refused_for_a_cash_sale(): void
    {
        $this->switchOn();
        $this->actingAs($this->cashier)->post('/pos/checkout', ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'payment_method' => 'cash', 'tendered' => '12.00', 'items' => [['product_id' => $this->product, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->first();
        $line = DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->first();
        $this->actingAs($this->owner)->post('/pos/returns', ['sale_id' => $sale->id, 'reason' => 'Unwanted', 'reason_category' => 'unwanted',
            'receipt_verified' => '1', 'items' => [['sale_line_id' => $line->id, 'quantity' => 1]]])->assertRedirect();
        $return = DB::table('ra_sale_returns')->first();
        $rl = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $return->id)->first();
        $this->actingAs($this->owner)->post('/pos/returns/lines/'.$rl->id.'/condition', ['condition' => 'good', 'notes' => 'ok'])->assertRedirect();
        $this->actingAs($this->owner)->post('/pos/returns/'.$return->id.'/approve', ['condition_verified' => '1'])->assertRedirect();
        $this->actingAs($this->owner)->postJson('/pos/returns/'.$return->id.'/refund-request', ['method' => 'gift_card', 'amount_pence' => 1200, 'idempotency_key' => (string) Str::uuid()])->assertStatus(409);
    }

    public function test_other_shop_cannot_see_or_use_the_card_and_only_owner_voids(): void
    {
        $this->switchOn();
        $card = $this->issue();
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-gc', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'O', 'email' => 'o-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $other->id, 'feature' => 'gift-cards', 'enabled' => true]);
        $this->actingAs($otherOwner)->getJson('/pos/gift-cards/lookup?code='.$card['code'])->assertNotFound();
        $this->actingAs($otherOwner)->getJson('/pos/gift-cards/'.$card['id'])->assertNotFound();
        $this->actingAs($this->cashier)->postJson('/pos/gift-cards/'.$card['id'].'/void', ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->owner)->postJson('/pos/gift-cards/'.$card['id'].'/void', ['reason' => 'Lost'])->assertOk()->assertJsonPath('status', 'void');
        $this->assertSame(0, $this->balance($card['id']));
        $this->sell($card['code'], 1)->assertSessionHasErrors('gift_card_code');
    }
}
