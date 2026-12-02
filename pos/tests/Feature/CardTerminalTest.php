<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaCardTerminals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class CardTerminalTest extends TestCase
{
    use RefreshDatabase;

    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        $shop = RaShop::create(['name' => 'Term Shop', 'slug' => 'term', 'contact_email' => 't@example.test', 'status' => 'approved']);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Main', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $owner = User::create(['name' => 'O', 'email' => 'o@term.test', 'password' => 'example-secure-password-1234', 'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop->id, 'sku' => 'CASE', 'name' => 'Case', 'price_pence' => 1200, 'vat_bps' => 2000, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop->id, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $this->s = compact('shop', 'branch', 'owner', 'product');
    }

    private function sumupTerminal(): int
    {
        $id = app(RaCardTerminals::class)->save($this->s['shop']->id, $this->s['owner']->id, ['provider' => 'sumup', 'name' => 'Till', 'api_key' => 'sup_sk_test',
            'merchant_code' => 'MTEST1', 'affiliate_key' => 'aff', 'app_id' => 'com.repairaccess']);
        $t = DB::table('ra_card_terminals')->find($id);
        $s = app(RaCardTerminals::class)->settings($t);
        $s['reader_id'] = 'rdr_1';
        DB::table('ra_card_terminals')->where('id', $id)->update(['encrypted_settings' => \Illuminate\Support\Facades\Crypt::encryptString(json_encode($s))]);
        return $id;
    }

    private function sale(array $extra = [])
    {
        return $this->actingAs($this->s['owner'])->post(route('ra.checkout.complete'), $extra + ['branch_id' => $this->s['branch'], 'checkout_token' => (string) Str::uuid(),
            'payment_method' => 'card_recorded', 'items' => [['product_id' => $this->s['product'], 'quantity' => 1]]]);
    }

    public function test_settings_are_encrypted_and_masked(): void
    {
        $id = $this->sumupTerminal();
        $row = DB::table('ra_card_terminals')->find($id);
        $this->assertStringNotContainsString('sup_sk_test', $row->encrypted_settings);
        $this->assertSame('••••test', app(RaCardTerminals::class)->maskedSettings($row)['api_key']);
        $this->actingAs($this->s['owner'])->get(route('ra.terminals'))->assertOk()->assertDontSee('sup_sk_test');
    }

    public function test_sumup_payment_flow_attaches_to_the_sale(): void
    {
        $id = $this->sumupTerminal();
        Http::fake([
            'api.sumup.com/v0.1/merchants/MTEST1/readers/rdr_1/checkout' => Http::response(['data' => ['client_transaction_id' => 'ctx-1']], 201),
            'api.sumup.com/v2.1/merchants/MTEST1/transactions*' => Http::response(['status' => 'SUCCESSFUL', 'amount' => 12.00, 'currency' => 'GBP', 'transaction_code' => 'TX1']),
        ]);
        $start = $this->actingAs($this->s['owner'])->postJson(route('ra.terminals.start'), ['terminal_id' => $id, 'branch_id' => $this->s['branch'], 'amount' => 1200])
            ->assertOk()->json();
        Http::assertSent(fn ($r) => str_contains($r->url(), '/readers/rdr_1/checkout') && $r['total_amount']['value'] === 1200
            && $r['total_amount']['currency'] === 'GBP' && $r['affiliate']['key'] === 'aff');

        $token = DB::table('ra_card_terminals')->where('id', $id)->value('webhook_token');
        $this->postJson(route('ra.terminals.sumup.webhook', $token), ['event_type' => 'solo.transaction.updated', 'payload' => ['client_transaction_id' => 'ctx-1', 'status' => 'successful']])
            ->assertNoContent();
        $this->assertSame('successful', DB::table('ra_terminal_payments')->where('id', $start['id'])->value('status'));

        $this->sale(['terminal_payment_id' => $start['id']])->assertRedirect();
        $saleId = DB::table('ra_terminal_payments')->where('id', $start['id'])->value('ra_sale_id');
        $this->assertNotNull($saleId);
        $this->assertSame(1200, (int) DB::table('ra_sales')->where('id', $saleId)->value('total_pence'));
    }

    public function test_a_forged_webhook_is_not_trusted(): void
    {
        $id = $this->sumupTerminal();
        Http::fake([
            '*/readers/rdr_1/checkout' => Http::response(['data' => ['client_transaction_id' => 'ctx-2']], 201),
            '*/transactions*' => Http::response(['status' => 'PENDING', 'amount' => 12.00, 'currency' => 'GBP']),
        ]);
        $start = $this->actingAs($this->s['owner'])->postJson(route('ra.terminals.start'), ['terminal_id' => $id, 'branch_id' => $this->s['branch'], 'amount' => 1200])->json();
        $token = DB::table('ra_card_terminals')->where('id', $id)->value('webhook_token');
        $this->postJson(route('ra.terminals.sumup.webhook', $token), ['payload' => ['client_transaction_id' => 'ctx-2', 'status' => 'successful']]);
        $this->assertSame('pending', DB::table('ra_terminal_payments')->where('id', $start['id'])->value('status'));
    }

    public function test_a_wrong_amount_from_sumup_fails_the_payment(): void
    {
        $id = $this->sumupTerminal();
        Http::fake([
            '*/readers/rdr_1/checkout' => Http::response(['data' => ['client_transaction_id' => 'ctx-3']], 201),
            '*/transactions*' => Http::response(['status' => 'SUCCESSFUL', 'amount' => 1.00, 'currency' => 'GBP']),
        ]);
        $start = $this->actingAs($this->s['owner'])->postJson(route('ra.terminals.start'), ['terminal_id' => $id, 'branch_id' => $this->s['branch'], 'amount' => 1200])->json();
        $p = DB::table('ra_terminal_payments')->find($start['id']);
        app(RaCardTerminals::class)->refreshSumup(DB::table('ra_card_terminals')->find($id), $p);
        $this->assertSame('failed', DB::table('ra_terminal_payments')->where('id', $start['id'])->value('status'));
    }

    public function test_sale_is_refused_with_an_unapproved_or_mismatched_terminal_payment(): void
    {
        $id = $this->sumupTerminal();
        $pid = DB::table('ra_terminal_payments')->insertGetId(['ra_shop_id' => $this->s['shop']->id, 'ra_branch_id' => $this->s['branch'], 'ra_card_terminal_id' => $id,
            'amount_pence' => 1200, 'reference' => 'R1', 'status' => 'pending', 'created_by' => $this->s['owner']->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->sale(['terminal_payment_id' => $pid])->assertSessionHasErrors('terminal_payment_id');
        DB::table('ra_terminal_payments')->where('id', $pid)->update(['status' => 'successful', 'amount_pence' => 999]);
        $this->sale(['terminal_payment_id' => $pid])->assertSessionHasErrors('terminal_payment_id');
        $this->assertSame(0, DB::table('ra_sales')->count());
        $this->assertSame(5, (int) DB::table('ra_stocks')->value('quantity'));
    }

    public function test_worldpay_result_reported_by_the_till(): void
    {
        $id = app(RaCardTerminals::class)->save($this->s['shop']->id, $this->s['owner']->id, ['provider' => 'worldpay', 'paypoint_ref' => 'INST001', 'pos_id' => 'POS001', 'pos_reference' => 'TILL1']);
        $start = $this->actingAs($this->s['owner'])->postJson(route('ra.terminals.start'), ['terminal_id' => $id, 'branch_id' => $this->s['branch'], 'amount' => 1200])->assertOk()->json();
        $this->assertSame('worldpay', $start['provider']);
        $this->assertStringStartsWith('wss://ipscloud.worldpay.com:443/ipc-app/payment/INST001', $start['worldpay']['url']);
        $this->actingAs($this->s['owner'])->postJson(route('ra.terminals.worldpay.result', $start['id']), ['result' => ['payments' => [[
            'paymentType' => 'sale', 'outcome' => 'succeeded', 'merchantTransactionReference' => $start['reference'], 'gatewayTransactionReference' => 'GW123456789012',
            'value' => ['amount' => 1200, 'currencyCode' => 'GBP']]]]])->assertOk()->assertJson(['status' => 'successful']);
    }

    public function test_another_shop_cannot_use_or_see_the_terminal(): void
    {
        $id = $this->sumupTerminal();
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other', 'contact_email' => 'x@example.test', 'status' => 'approved']);
        $b = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $other->id, 'name' => 'B', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $owner = User::create(['name' => 'X', 'email' => 'x@other.test', 'password' => 'example-secure-password-1234', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($owner)->postJson(route('ra.terminals.start'), ['terminal_id' => $id, 'branch_id' => $b, 'amount' => 100])->assertNotFound();
    }

    public function test_checkout_shows_the_terminal_panel(): void
    {
        $this->sumupTerminal();
        $this->actingAs($this->s['owner'])->get(route('ra.checkout'))->assertOk()->assertSee('Send amount to terminal');
    }
}
