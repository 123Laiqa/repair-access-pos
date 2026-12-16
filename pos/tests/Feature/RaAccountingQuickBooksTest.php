<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** QuickBooks Online export against a faked QuickBooks API. Synthetic data only; no real QuickBooks company is used. */
class RaAccountingQuickBooksTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://sandbox-quickbooks.api.intuit.com/v3/company/4620816365';
    private RaShop $shop; private User $owner; private RaBranch $high; private int $product;
    private array $qb = []; private array $calls = []; private array $seen = []; private ?string $failPost = null; private string $country = 'GB';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_accounting.simulated' => false, 'ra_quickbooks.enabled' => true, 'ra_quickbooks.client_id' => 'qb-client', 'ra_quickbooks.client_secret' => 'qb-secret',
            'ra_quickbooks.api' => 'https://sandbox-quickbooks.api.intuit.com']);
        $this->travelTo('2027-02-10 09:00:00');
        $this->shop = RaShop::create(['name' => 'Fix Phones', 'slug' => 'qb-shop', 'contact_email' => 'qb@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Owner', 'email' => 'qb-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->high = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'CASE-1', 'name' => 'Case', 'price_pence' => 1200, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => \App\Support\RaShopFeatures::DEFAULT_PLAN, 'feature' => 'accounting-sync']);
        DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $this->shop->id, 'feature' => 'accounting-sync'], ['enabled' => true]);
        $this->qb = ['Customer' => [], 'Item' => [], 'Invoice' => [], 'Payment' => [], 'RefundReceipt' => [], 'CreditMemo' => []];

        Http::fake(function (HttpRequest $r) {
            $this->calls[] = $r;
            $url = $r->url();
            if (str_starts_with($url, 'https://developer.api.intuit.com/v2/oauth2/tokens/revoke')) return Http::response([], 200);
            if (str_starts_with($url, 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer')) {
                return Http::response(['access_token' => 'qb-access', 'refresh_token' => 'qb-refresh', 'expires_in' => 3600]);
            }
            if (! str_starts_with($url, self::API)) return Http::response(['Fault' => ['Error' => [['Message' => 'wrong company']]]], 403);
            $path = parse_url($url, PHP_URL_PATH);
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            if (str_contains($path, '/companyinfo/')) return Http::response(['CompanyInfo' => ['CompanyName' => 'Fix Phones Ltd', 'Country' => $this->country]]);
            if (str_ends_with($path, '/query')) {
                $sql = $q['query'];
                if (str_contains($sql, 'from Account')) return Http::response(['QueryResponse' => ['Account' => [
                    ['Id' => '79', 'Name' => 'Sales', 'AccountType' => 'Income'], ['Id' => '35', 'Name' => 'Business Current', 'AccountType' => 'Bank']]]]);
                if (str_contains($sql, 'from TaxCode')) return Http::response(['QueryResponse' => ['TaxCode' => [['Id' => '20', 'Name' => '20.0% S']]]]);
                preg_match('/from (\w+)/', $sql, $e);
                preg_match_all("/(\w+) = '([^']*)'/", $sql, $m, PREG_SET_ORDER);
                $rows = array_values(array_filter($this->qb[$e[1]], function ($d) use ($m) {
                    foreach ($m as [, $f, $v]) if ((string) (is_array($d[$f] ?? null) ? $d[$f]['value'] : ($d[$f] ?? '')) !== $v) return false;
                    return true;
                }));
                return Http::response(['QueryResponse' => $rows ? [$e[1] => $rows] : []]);
            }
            $map = ['customer' => 'Customer', 'item' => 'Item', 'invoice' => 'Invoice', 'payment' => 'Payment', 'refundreceipt' => 'RefundReceipt', 'creditmemo' => 'CreditMemo'];
            $entity = $map[basename($path)] ?? null;
            if (! $entity) return Http::response([], 404);
            if ($this->failPost === $entity) { $this->failPost = null; return Http::response(['Fault' => ['Error' => [['Message' => 'QuickBooks is busy']]]], 503); }
            if (isset($q['requestid'], $this->seen[$q['requestid']])) return Http::response([$entity => $this->seen[$q['requestid']]]);
            $doc = $r->data() + ['Id' => (string) (count($this->qb[$entity]) + 1)];
            if (isset($doc['Line'][0]['SalesItemLineDetail'])) {
                $doc['TotalAmt'] = round(array_sum(array_map(fn ($l) => $l['Amount'] * ($l['SalesItemLineDetail']['TaxCodeRef']['value'] === '20' ? 1.2 : 1), $doc['Line'])), 2);
            }
            $this->qb[$entity][] = $doc;
            if (isset($q['requestid'])) $this->seen[$q['requestid']] = $doc;
            return Http::response([$entity => $doc]);
        });
    }

    private function posts(string $path): array
    {
        return array_values(array_filter($this->calls, fn ($r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/' . $path)));
    }

    private function signIn(string $realm = '4620816365')
    {
        $go = $this->actingAs($this->owner)->get('/pos/settings/accounting/quickbooks/start');
        $this->assertStringStartsWith('https://appcenter.intuit.com/connect/oauth2?client_id=qb-client', $go->headers->get('Location'));
        $state = session('ra_quickbooks_state')['value'];
        return $this->actingAs($this->owner)->get('/pos/settings/accounting/quickbooks/callback?code=the-code&realmId=' . $realm . '&state=' . $state);
    }

    private function connect(): void
    {
        $this->signIn()->assertRedirect('/pos/settings/accounting');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'quickbooks', 'organisation_id' => '4620816365', 'confirm_name' => 'Fix Phones Ltd'])->assertSessionHasNoErrors();
        DB::table('ra_accounting_connections')->update(['sync_from' => '2027-02-03']);
        $this->actingAs($this->owner)->post('/pos/settings/accounting/mappings', ['map' => ['sales' => '79', 'refunds' => '79', 'vat:2000' => '20',
            'payment:card' => '35', 'payment:cash' => '35']])->assertSessionHasNoErrors();
    }

    /** A card sale of £12 (20% VAT) on 8 Feb and its refund, paid back by the given method. */
    private function dayWithRefund(string $method = 'card'): void
    {
        $at = '2027-02-08 10:00:00';
        $sale = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->high->id, 'subtotal_pence' => 1000, 'vat_pence' => 200, 'total_pence' => 1200,
            'paid_pence' => 1200, 'payment_method' => 'card', 'status' => 'completed', 'created_at' => $at, 'updated_at' => $at]);
        $line = DB::table('ra_sale_lines')->insertGetId(['ra_sale_id' => $sale, 'ra_product_id' => $this->product, 'product_name' => 'Case', 'sku' => 'CASE-1', 'quantity' => 1, 'unit_pence' => 1200,
            'line_pence' => 1200, 'vat_bps' => 2000, 'vat_pence' => 200, 'created_at' => $at, 'updated_at' => $at]);
        DB::table('ra_payments')->insert(['ra_sale_id' => $sale, 'method' => 'card', 'amount_pence' => 1200, 'created_at' => $at, 'updated_at' => $at]);
        $at = '2027-02-08 17:00:00';
        $ret = DB::table('ra_sale_returns')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->high->id, 'ra_sale_id' => $sale, 'status' => 'completed', 'reason' => 'Faulty', 'created_at' => $at, 'updated_at' => $at]);
        DB::table('ra_sale_return_lines')->insert(['ra_sale_return_id' => $ret, 'ra_sale_line_id' => $line, 'quantity' => 1, 'amount_pence' => 1200, 'vat_pence' => 200, 'created_at' => $at, 'updated_at' => $at]);
        $ref = DB::table('ra_sale_refunds')->insertGetId(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->high->id, 'ra_sale_id' => $sale, 'ra_sale_return_id' => $ret, 'amount_pence' => 1200,
            'method' => $method, 'status' => 'completed', 'reason' => 'Faulty', 'idempotency_key' => (string) Str::uuid(), 'completed_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
        DB::table('ra_credit_notes')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->high->id, 'ra_sale_id' => $sale, 'ra_sale_return_id' => $ret, 'ra_sale_refund_id' => $ref,
            'total_pence' => 1200, 'vat_pence' => 200, 'net_pence' => 1000, 'issued_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function sync(): void
    {
        $this->actingAs($this->owner)->post('/pos/settings/accounting/sync', ['from' => '2027-02-08', 'to' => '2027-02-08'])->assertRedirect();
    }

    public function test_quickbooks_is_offered_only_when_set_up_and_only_for_a_uk_company(): void
    {
        config(['ra_quickbooks.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertOk()->assertSee('Available once Repair Access has an Intuit developer app')->assertDontSee('Sign in to QuickBooks');
        $this->actingAs($this->owner)->get('/pos/settings/accounting/quickbooks/start')->assertNotFound();
        config(['ra_quickbooks.enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertSee('Sign in to QuickBooks');

        $this->country = 'US';
        $this->signIn()->assertSessionHasErrors('provider');
        $this->assertNotNull(collect($this->calls)->first(fn ($r) => str_contains($r->url(), '/tokens/revoke')), 'tokens revoked when no UK company');
        $this->country = 'GB';
        $this->signIn()->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertSee('Fix Phones Ltd')->assertSee('These are the organisations your QuickBooks login can see.');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'quickbooks', 'organisation_id' => '4620816365', 'confirm_name' => 'Fix Phones'])->assertSessionHasErrors('confirm_name');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'quickbooks', 'organisation_id' => '4620816365', 'confirm_name' => 'Fix Phones Ltd'])->assertSessionHasNoErrors();
        $conn = DB::table('ra_accounting_connections')->first();
        $this->assertSame(['quickbooks', '4620816365'], [$conn->provider, $conn->organisation_id]);
        $this->assertStringNotContainsString('qb-refresh', $conn->credentials);
        $this->actingAs($this->owner)->get('/pos/settings/accounting?codes=1')->assertSee('Business Current')->assertSee('20.0% S');
    }

    public function test_a_day_goes_as_invoice_payment_and_refund_receipt_once(): void
    {
        $this->connect();
        $this->dayWithRefund();
        $this->sync();

        $item = DB::table('ra_accounting_sync_items')->first();
        $this->assertSame(['sent', 'QuickBooks RA-' . $this->high->id . '-2027-02-08'], [$item->status, $item->provider_reference]);
        $inv = $this->posts('invoice');
        $this->assertCount(1, $inv);
        $this->assertTrue($inv[0]->hasHeader('Authorization', 'Bearer qb-access'));
        parse_str((string) parse_url($inv[0]->url(), PHP_URL_QUERY), $q);
        $this->assertNotEmpty($q['requestid']);
        $body = $inv[0]->data();
        $this->assertSame(['1', '2027-02-08', 'TaxExcluded', 10.0, '20', '1'], [$body['CustomerRef']['value'], $body['TxnDate'], $body['GlobalTaxCalculation'],
            $body['Line'][0]['Amount'], $body['Line'][0]['SalesItemLineDetail']['TaxCodeRef']['value'], $body['Line'][0]['SalesItemLineDetail']['ItemRef']['value']]);
        $this->assertSame('79', $this->qb['Item'][0]['IncomeAccountRef']['value']);
        $pay = $this->posts('payment')[0]->data();
        $this->assertSame([12.0, '35', '1', 'Invoice'], [$pay['TotalAmt'], $pay['DepositToAccountRef']['value'], $pay['Line'][0]['LinkedTxn'][0]['TxnId'], $pay['Line'][0]['LinkedTxn'][0]['TxnType']]);
        $rr = $this->posts('refundreceipt')[0]->data();
        $this->assertSame(['RA-' . $this->high->id . '-2027-02-08-CN', '35'], [$rr['DocNumber'], $rr['DepositToAccountRef']['value']]);
        $this->assertCount(0, $this->posts('creditmemo'));

        $this->sync();
        $this->assertCount(1, $this->posts('invoice'));
        $this->assertCount(1, $this->posts('payment'));
    }

    public function test_a_retry_after_a_half_finished_day_adds_only_what_is_missing(): void
    {
        $this->connect();
        $this->dayWithRefund();
        $this->failPost = 'RefundReceipt';
        $this->sync();
        $item = DB::table('ra_accounting_sync_items')->first();
        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('QuickBooks is busy', $item->last_error);

        $this->sync();
        $this->assertSame('sent', DB::table('ra_accounting_sync_items')->value('status'));
        $this->assertSame([1, 1, 1, 1, 1], [count($this->qb['Customer']), count($this->qb['Item']), count($this->qb['Invoice']), count($this->qb['Payment']), count($this->qb['RefundReceipt'])]);
    }

    public function test_an_invoice_with_other_figures_or_refunds_paid_two_ways_stop_the_day(): void
    {
        $this->connect();
        $this->dayWithRefund('card');
        $this->dayWithRefund('cash');
        $this->sync();
        $this->assertStringContainsString('paid out more than one way', DB::table('ra_accounting_sync_items')->value('last_error'));
        $this->assertCount(0, $this->posts('invoice'));

        // Back to one refund method: an invoice already there with other figures stops the day.
        $cash = DB::table('ra_sale_refunds')->where('method', 'cash')->first();
        DB::table('ra_credit_notes')->where('ra_sale_refund_id', $cash->id)->delete();
        DB::table('ra_sale_refunds')->where('id', $cash->id)->delete();
        DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $cash->ra_sale_return_id)->delete();
        DB::table('ra_sale_returns')->where('id', $cash->ra_sale_return_id)->delete();
        $this->qb['Customer'][] = ['Id' => '1', 'DisplayName' => 'Repair Access POS sales'];
        $this->qb['Invoice'][] = ['Id' => '9', 'DocNumber' => 'RA-' . $this->high->id . '-2027-02-08', 'TotalAmt' => 99.0];
        $this->sync();
        $this->assertStringContainsString('already has RA-' . $this->high->id . '-2027-02-08 with different figures', DB::table('ra_accounting_sync_items')->value('last_error'));
        $this->assertCount(0, $this->posts('invoice'));
    }
}
