<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Trade credit: sell on account, limits, overdue blocks, part payments, statements, roles, shops. Synthetic data only. */
class RaTradeCreditTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $cashier; private int $product; private int $customer;

    protected function setUp(): void
    {
        putenv('RA_FINANCIAL_ACTIONS_ENABLED=true');
        putenv('RA_TRADE_CREDIT=true');
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->shop = RaShop::create(['name' => 'TC Shop', 'slug' => 'tc-shop', 'contact_email' => 'tc@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'TC Owner', 'email' => 'tc-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'TC Branch', 'is_active' => true]);
        $this->cashier = User::create(['name' => 'TC Cashier', 'email' => 'tc-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'TC-1', 'name' => 'Screen', 'price_pence' => 5000, 'cost_pence' => 2000, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->product, 'quantity' => 50, 'created_at' => now(), 'updated_at' => now()]);
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Trade Buyer Ltd', 'phone' => '07000000001', 'email' => 'buyer@example.test', 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        putenv('RA_FINANCIAL_ACTIONS_ENABLED');
        putenv('RA_TRADE_CREDIT');
        putenv('RA_TRADE_CREDIT_EMAILS');
        parent::tearDown();
    }

    private function switchOn(): void
    {
        DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $this->shop->id, 'feature' => 'trade-credit'], ['enabled' => true]);
    }

    private function open(array $extra = []): void
    {
        $this->actingAs($this->owner)->post('/pos/credit-accounts', $extra + ['customer_id' => $this->customer, 'terms_days' => 30, 'limit' => '200.00', 'block_when_overdue' => 1])
            ->assertRedirect('/pos/credit-accounts/'.$this->customer);
    }

    private function sell(int $qty = 1, ?User $as = null, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->cashier)->post('/pos/checkout', $extra + ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'customer_id' => $this->customer, 'payment_method' => 'on_account', 'items' => [['product_id' => $this->product, 'quantity' => $qty]]]);
    }

    private function pay(string $amount, ?string $token = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->cashier)->post('/pos/credit-accounts/'.$this->customer.'/payments', ['payment_token' => $token ?? (string) Str::uuid(),
            'amount' => $amount, 'method' => 'bank_transfer_recorded', 'reference' => 'BACS 1', 'confirmed_received' => 1]);
    }

    public function test_switched_off_by_default(): void
    {
        $this->actingAs($this->owner)->get('/pos/credit-accounts')->assertForbidden();
        $this->sell()->assertForbidden();
        $this->assertSame(0, DB::table('ra_sales')->count());
        // The shop switch alone is not enough while the platform switch is off.
        $this->switchOn();
        config(['ra_trade_credit.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/credit-accounts')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/checkout')->assertOk()->assertDontSee('On account (trade credit)');
    }

    public function test_cashier_sells_on_account_and_invoice_is_due_by_terms(): void
    {
        $this->switchOn();
        $this->open();
        $this->actingAs($this->cashier)->get('/pos/checkout')->assertOk()->assertSee('On account (trade credit)');
        $this->sell(2)->assertRedirect();
        $sale = DB::table('ra_sales')->first();
        $this->assertSame('split_recorded', $sale->payment_method);
        $this->assertSame(0, (int) $sale->paid_pence);
        $inv = DB::table('ra_credit_invoices')->first();
        $this->assertSame((int) $sale->id, (int) $inv->ra_sale_id);
        $this->assertSame(now()->addDays(30)->toDateString(), $inv->due_on);
        $this->assertSame(48, (int) DB::table('ra_stocks')->value('quantity'));
        $this->actingAs($this->cashier)->get('/pos/credit-accounts/'.$this->customer)->assertOk()
            ->assertSee('Trade Buyer Ltd')->assertSee('£'.number_format($sale->total_pence / 100, 2));
    }

    public function test_needs_customer_with_open_account(): void
    {
        $this->switchOn();
        $this->sell(1, null, ['customer_id' => null])->assertSessionHasErrors('customer_id');
        $this->sell()->assertSessionHasErrors('payment_method');
        $this->open();
        $this->actingAs($this->owner)->post('/pos/credit-accounts/'.$this->customer, ['terms_days' => 30, 'limit' => '', 'enabled' => 0])->assertRedirect();
        $this->sell()->assertSessionHasErrors('payment_method');
        $this->assertSame(0, DB::table('ra_sales')->count());
    }

    public function test_credit_limit_is_enforced(): void
    {
        $this->switchOn();
        $this->open(['limit' => '80.00']);
        $this->sell(1)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertLessThanOrEqual(8000, (int) DB::table('ra_sales')->sum('total_pence'));
        $this->sell(1)->assertSessionHasErrors('payment_method');
        $this->assertSame(1, DB::table('ra_sales')->count());
        // An empty limit means no limit.
        $this->actingAs($this->owner)->post('/pos/credit-accounts/'.$this->customer, ['terms_days' => 30, 'limit' => '', 'enabled' => 1, 'block_when_overdue' => 1])->assertRedirect();
        $this->assertNull(DB::table('ra_credit_accounts')->value('limit_pence'));
        $this->sell(3)->assertSessionHasNoErrors();
    }

    public function test_overdue_balance_blocks_new_sales_until_paid(): void
    {
        $this->switchOn();
        $this->open(['limit' => '']);
        $this->sell()->assertSessionHasNoErrors();
        DB::table('ra_credit_invoices')->update(['due_on' => now()->subDays(3)->toDateString()]);
        $this->sell()->assertSessionHasErrors('payment_method');
        $owed = (int) DB::table('ra_sales')->value('total_pence');
        $this->pay(number_format($owed / 100, 2, '.', ''))->assertRedirect()->assertSessionHasNoErrors();
        $this->sell()->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('ra_credit_invoices')->count());
    }

    public function test_payment_spreads_oldest_first_and_retry_is_one_payment(): void
    {
        $this->switchOn();
        $this->open(['limit' => '']);
        $this->sell(1)->assertSessionHasNoErrors();
        $this->sell(1)->assertSessionHasNoErrors();
        [$first, $second] = DB::table('ra_credit_invoices')->orderBy('id')->pluck('ra_sale_id')->all();
        DB::table('ra_credit_invoices')->where('ra_sale_id', $second)->update(['due_on' => now()->addDays(40)->toDateString()]);
        $each = (int) DB::table('ra_sales')->where('id', $first)->value('total_pence');
        $part = $each + 1000;
        $token = (string) Str::uuid();
        $this->pay(number_format($part / 100, 2, '.', ''), $token)->assertRedirect()->assertSessionHasNoErrors();
        $this->pay(number_format($part / 100, 2, '.', ''), $token)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_credit_receipts')->count());
        $tender = app(\App\Services\RaRetailTenderService::class);
        $this->assertSame(0, $tender->current($this->shop->id, $first)['balance_due_pence']);
        $this->assertSame($each - 1000, $tender->current($this->shop->id, $second)['balance_due_pence']);
        // Paying more than is owed is refused.
        $this->pay('999999.00')->assertSessionHasErrors('amount');
        // Statement shows invoices and payments with the running balance.
        $this->actingAs($this->cashier)->get('/pos/credit-accounts/'.$this->customer.'/statement')->assertOk()
            ->assertSee('Statement of account')->assertSee('Sale #'.$first)->assertSee('£'.number_format(($each - 1000) / 100, 2));
    }

    public function test_aged_debt_ledger_and_debtors_balance_for_managers_only(): void
    {
        $this->switchOn();
        $this->open(['limit' => '']);
        $this->sell(1)->assertSessionHasNoErrors();
        $this->sell(2)->assertSessionHasNoErrors();
        [$first, $second] = DB::table('ra_credit_invoices')->orderBy('id')->pluck('ra_sale_id')->all();
        $a = (int) DB::table('ra_sales')->where('id', $first)->value('total_pence');
        $b = (int) DB::table('ra_sales')->where('id', $second)->value('total_pence');
        DB::table('ra_credit_invoices')->where('ra_sale_id', $first)->update(['due_on' => now()->subDays(75)->toDateString()]);
        $report = app(\App\Services\RaTradeCredit::class)->agedDebt($this->shop->id);
        $this->assertSame([$a, $b, $a + $b], [$report['totals']['61_90'], $report['totals']['current'], $report['totals']['total']]);
        $this->actingAs($this->cashier)->get('/pos/credit-accounts/reports/aged-debt')->assertForbidden();
        $this->actingAs($this->cashier)->get('/pos/credit-accounts/reports/ledger')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/credit-accounts/reports/aged-debt')->assertOk()->assertSee('Trade Buyer Ltd')->assertSee('61–90 days');
        $csv = $this->actingAs($this->owner)->get('/pos/credit-accounts/reports/aged-debt?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Trade Buyer Ltd",'.number_format($b / 100, 2, '.', '').',0.00,0.00,'.number_format($a / 100, 2, '.', ''), $csv);
        $this->pay(number_format($a / 100, 2, '.', ''))->assertSessionHasNoErrors();
        $today = now()->toDateString();
        $l = app(\App\Services\RaTradeCredit::class)->ledger($this->shop->id, $today, $today);
        $this->assertSame([0, $a + $b, $a, $b], [$l['opening_pence'], $l['invoiced'], $l['received'], $l['closing_pence']]);
        $tomorrow = now()->addDay()->toDateString();
        $this->assertSame($b, app(\App\Services\RaTradeCredit::class)->ledger($this->shop->id, $tomorrow, $tomorrow)['opening_pence']);
        $this->actingAs($this->owner)->get('/pos/credit-accounts/reports/ledger?from='.$today.'&to='.$today)->assertOk()->assertSee('Trade debtors (balance sheet)')->assertSee('Payment');
        $this->actingAs($this->owner)->get('/pos/credit-accounts/reports/ledger?from='.$today.'&to='.$today.'&format=csv')->assertOk();
        // Staff phone app lookup (read only).
        $lookup = app(\App\Services\RaTradeCredit::class)->lookup($this->shop->id, 'trade buyer');
        $this->assertSame([$b, true], [$lookup[0]['owed_pence'], $lookup[0]['can_sell']]);
        $this->assertSame([], app(\App\Services\RaTradeCredit::class)->lookup($this->shop->id, 'nobody'));
    }

    public function test_cashier_cannot_open_or_change_accounts(): void
    {
        $this->switchOn();
        $this->actingAs($this->cashier)->post('/pos/credit-accounts', ['customer_id' => $this->customer, 'terms_days' => 30])->assertForbidden();
        $this->open();
        $this->actingAs($this->cashier)->post('/pos/credit-accounts/'.$this->customer, ['terms_days' => 7, 'enabled' => 1])->assertForbidden();
        $this->assertSame(30, (int) DB::table('ra_credit_accounts')->value('terms_days'));
        $this->actingAs($this->owner)->post('/pos/credit-accounts', ['customer_id' => $this->customer, 'terms_days' => 45])->assertSessionHasErrors('terms_days');
    }

    public function test_other_shops_cannot_see_or_use_accounts(): void
    {
        $this->switchOn();
        $this->open();
        $this->sell()->assertSessionHasNoErrors();
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-tc', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'O Owner', 'email' => 'o-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $other->id, 'feature' => 'trade-credit', 'enabled' => true]);
        $this->actingAs($otherOwner)->get('/pos/credit-accounts')->assertOk()->assertDontSee('Trade Buyer Ltd');
        $this->actingAs($otherOwner)->get('/pos/credit-accounts/'.$this->customer)->assertNotFound();
        $this->actingAs($otherOwner)->get('/pos/credit-accounts/'.$this->customer.'/statement')->assertNotFound();
        $this->actingAs($otherOwner)->post('/pos/credit-accounts', ['customer_id' => $this->customer, 'terms_days' => 30])->assertNotFound();
        $this->actingAs($otherOwner)->post('/pos/credit-accounts/'.$this->customer.'/payments', ['payment_token' => (string) Str::uuid(), 'amount' => '1.00', 'method' => 'cash', 'confirmed_received' => 1])->assertNotFound();
        $this->assertSame(0, DB::table('ra_credit_receipts')->count());
    }

    public function test_reminders_do_not_email_while_switch_is_off(): void
    {
        Mail::fake();
        $this->switchOn();
        $this->open(['limit' => '']);
        $this->sell()->assertSessionHasNoErrors();
        DB::table('ra_credit_invoices')->update(['due_on' => now()->subDays(10)->toDateString()]);
        $this->artisan('ra:trade-credit-reminders')->expectsOutput('Trade credit emails are switched off.')->assertExitCode(0);
        $this->artisan('ra:trade-credit-reminders --dry-run')->expectsOutputToContain('Would remind customer')->assertExitCode(0);
        $this->assertNull(DB::table('ra_credit_invoices')->value('reminded_at'));
        config(['ra_trade_credit.emails' => true]);
        $this->artisan('ra:trade-credit-reminders')->expectsOutput('Reminders sent: 1')->assertExitCode(0);
        $this->assertNotNull(DB::table('ra_credit_invoices')->value('reminded_at'));
    }
}
