<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\{Crypt, DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Xero export against a faked Xero API. Synthetic data only; no real Xero organisation is used. */
class RaAccountingXeroTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private User $owner; private RaBranch $high; private int $product;
    private array $xero = []; private array $calls = []; private array $seenKeys = []; private bool $refuseRefresh = false; private ?string $failPut = null; private int $tokens = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_accounting.simulated' => false, 'ra_xero.enabled' => true, 'ra_xero.client_id' => 'xero-client', 'ra_xero.client_secret' => 'xero-secret']);
        $this->travelTo('2027-02-10 09:00:00');
        $this->shop = RaShop::create(['name' => 'Fix Phones', 'slug' => 'xero-shop', 'contact_email' => 'xero@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Owner', 'email' => 'xero-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->high = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'CASE-1', 'name' => 'Case', 'price_pence' => 1200, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => \App\Support\RaShopFeatures::DEFAULT_PLAN, 'feature' => 'accounting-sync']);
        DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $this->shop->id, 'feature' => 'accounting-sync'], ['enabled' => true]);
        $this->xero = ['Contacts' => [], 'Invoices' => [], 'CreditNotes' => [], 'Payments' => []];

        Http::fake(function (HttpRequest $r) {
            $this->calls[] = $r;
            $url = $r->url();
            if (str_starts_with($url, 'https://identity.xero.com/connect/revocation')) return Http::response([], 200);
            if (str_starts_with($url, 'https://identity.xero.com/connect/token')) {
                if ($r['grant_type'] === 'refresh_token' && $this->refuseRefresh) return Http::response(['error' => 'invalid_grant'], 400);
                $n = ++$this->tokens;
                return Http::response(['access_token' => "access-$n", 'refresh_token' => "refresh-$n", 'expires_in' => 1800]);
            }
            if ($url === 'https://api.xero.com/connections') {
                return Http::response([['tenantId' => 'tenant-1', 'tenantName' => 'Fix Phones Ltd', 'tenantType' => 'ORGANISATION'],
                    ['tenantId' => 'tenant-2', 'tenantName' => 'Other Ltd', 'tenantType' => 'ORGANISATION'], ['tenantId' => 'p-1', 'tenantName' => 'Practice', 'tenantType' => 'PRACTICEMANAGER']]);
            }
            $kind = substr(parse_url($url, PHP_URL_PATH), strlen('/api.xro/2.0/'));
            if ($kind === 'Accounts') return Http::response(['Accounts' => [['Code' => '200', 'Name' => 'Sales', 'Class' => 'REVENUE', 'Type' => 'REVENUE', 'Status' => 'ACTIVE', 'AccountID' => 'a-200'],
                ['Code' => '090', 'Name' => 'Business Bank', 'Class' => 'ASSET', 'Type' => 'BANK', 'Status' => 'ACTIVE', 'AccountID' => 'bank-guid-1']]]);
            if ($kind === 'TaxRates') return Http::response(['TaxRates' => [['TaxType' => 'OUTPUT2', 'Name' => '20% (VAT on Income)', 'Status' => 'ACTIVE']]]);
            if (! isset($this->xero[$kind])) return Http::response(['Message' => 'not found'], 404);
            if ($r->method() === 'GET') {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
                preg_match_all('/(\w+)=="([^"]*)"/', $q['where'] ?? '', $m, PREG_SET_ORDER);
                $items = array_values(array_filter($this->xero[$kind], function ($d) use ($m) {
                    foreach ($m as [, $field, $value]) if (($d[$field] ?? null) !== $value) return false;
                    return true;
                }));
                return Http::response([$kind => $items]);
            }
            if ($this->failPut === $kind) { $this->failPut = null; return Http::response(['Message' => 'Xero is busy'], 503); }
            $key = $r->header('Idempotency-Key')[0] ?? null;
            if ($key && isset($this->seenKeys[$key])) return Http::response([$kind => [$this->seenKeys[$key]]]);
            $doc = $r[$kind][0];
            $n = count($this->xero[$kind]) + 1;
            $doc += match ($kind) {
                'Contacts' => ['ContactID' => "contact-$n", 'ContactStatus' => 'ACTIVE'],
                'Invoices' => ['InvoiceID' => "inv-$n", 'InvoiceNumber' => "INV-000$n"],
                'CreditNotes' => ['CreditNoteID' => "cn-$n", 'CreditNoteNumber' => "CN-000$n"],
                'Payments' => ['PaymentID' => "pay-$n", 'Status' => 'AUTHORISED'],
            };
            if (isset($doc['LineItems'])) $doc['Total'] = array_sum(array_map(fn ($l) => $l['LineAmount'] + $l['TaxAmount'], $doc['LineItems']));
            $this->xero[$kind][] = $doc;
            if ($key) $this->seenKeys[$key] = $doc;
            return Http::response([$kind => [$doc]]);
        });
    }

    private function puts(string $kind): array
    {
        return array_values(array_filter($this->calls, fn ($r) => $r->method() === 'PUT' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/' . $kind)));
    }

    private function signIn(): void
    {
        $go = $this->actingAs($this->owner)->get('/pos/settings/accounting/xero/start');
        $go->assertRedirect();
        $location = $go->headers->get('Location');
        $this->assertStringStartsWith('https://login.xero.com/identity/connect/authorize?response_type=code&client_id=xero-client', $location);
        $this->assertStringContainsString('accounting.invoices', urldecode($location));
        $state = session('ra_xero_state')['value'];
        $this->actingAs($this->owner)->get('/pos/settings/accounting/xero/callback?code=the-code&state=' . $state)->assertRedirect('/pos/settings/accounting');
    }

    private function connect(): object
    {
        $this->signIn();
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'xero', 'organisation_id' => 'tenant-1', 'confirm_name' => 'Fix Phones Ltd'])->assertSessionHasNoErrors();
        DB::table('ra_accounting_connections')->update(['sync_from' => '2027-02-03']);
        $this->actingAs($this->owner)->post('/pos/settings/accounting/mappings', ['map' => ['sales' => '200', 'refunds' => '200', 'vat:2000' => 'OUTPUT2',
            'payment:card' => 'bank-guid-1', 'payment:cash' => 'bank-guid-1']])->assertSessionHasNoErrors();

        return DB::table('ra_accounting_connections')->first();
    }

    /** A card sale of £12 (20% VAT) on 8 Feb, and its refund. */
    private function dayWithRefund(): void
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
            'method' => 'card', 'status' => 'completed', 'reason' => 'Faulty', 'idempotency_key' => (string) Str::uuid(), 'completed_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
        DB::table('ra_credit_notes')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->high->id, 'ra_sale_id' => $sale, 'ra_sale_return_id' => $ret, 'ra_sale_refund_id' => $ref,
            'total_pence' => 1200, 'vat_pence' => 200, 'net_pence' => 1000, 'issued_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function sync(): void
    {
        $this->actingAs($this->owner)->post('/pos/settings/accounting/sync', ['from' => '2027-02-08', 'to' => '2027-02-08'])->assertRedirect();
    }

    public function test_xero_is_offered_only_when_set_up_and_the_organisation_must_be_confirmed(): void
    {
        config(['ra_xero.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertOk()->assertSee('Available after testing with a Xero test organisation')->assertDontSee('Sign in to Xero');
        $this->actingAs($this->owner)->get('/pos/settings/accounting/xero/start')->assertNotFound();
        config(['ra_xero.enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertSee('Sign in to Xero');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'xero', 'organisation_id' => 'tenant-1', 'confirm_name' => 'Fix Phones Ltd'])->assertSessionHasErrors('provider');

        $this->actingAs($this->owner)->get('/pos/settings/accounting/xero/start');
        $this->actingAs($this->owner)->get('/pos/settings/accounting/xero/callback?code=x&state=forged')->assertForbidden();
        $this->signIn();
        $token = collect($this->calls)->first(fn ($r) => str_contains($r->url(), '/connect/token'));
        $this->assertTrue($token->hasHeader('Authorization', 'Basic ' . base64_encode('xero-client:xero-secret')));
        $this->assertSame(['authorization_code', 'the-code', 'http://localhost/pos/settings/accounting/xero/callback'], [$token['grant_type'], $token['code'], $token['redirect_uri']]);
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertSee('Fix Phones Ltd')->assertSee('Other Ltd')->assertDontSee('Practice')
            ->assertSee('These are the organisations your Xero login can see.');

        // A Sage sign-in can't be used to connect Xero, and the other way round.
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'sage', 'organisation_id' => 'tenant-1', 'confirm_name' => 'Fix Phones Ltd'])->assertSessionHasErrors('provider');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'xero', 'organisation_id' => 'tenant-1', 'confirm_name' => 'Other Ltd'])->assertSessionHasErrors('confirm_name');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'xero', 'organisation_id' => 'tenant-1', 'confirm_name' => 'Fix Phones Ltd'])->assertSessionHasNoErrors();
        $conn = DB::table('ra_accounting_connections')->first();
        $this->assertSame(['xero', 'tenant-1'], [$conn->provider, $conn->organisation_id]);
        $this->assertStringNotContainsString('refresh-1', $conn->credentials);
        $this->assertNull(session('ra_xero_pending'));
    }

    public function test_a_day_goes_to_xero_as_invoice_payment_credit_note_and_refund_once(): void
    {
        $this->connect();
        $this->dayWithRefund();
        $this->sync();

        $this->assertCount(1, $this->puts('Contacts'));
        $inv = $this->puts('Invoices');
        $this->assertCount(1, $inv);
        $this->assertTrue($inv[0]->hasHeader('Xero-tenant-id', 'tenant-1'));
        $this->assertTrue($inv[0]->hasHeader('Authorization', 'Bearer access-1'));
        $this->assertNotEmpty($inv[0]->header('Idempotency-Key')[0] ?? null);
        $body = $inv[0]['Invoices'][0];
        $this->assertSame(['ACCREC', 'contact-1', '2027-02-08', 'RA-' . $this->high->id . '-2027-02-08', 'AUTHORISED', 'Exclusive'],
            [$body['Type'], $body['Contact']['ContactID'], $body['Date'], $body['Reference'], $body['Status'], $body['LineAmountTypes']]);
        $line = $body['LineItems'][0];
        $this->assertSame(['200', 'OUTPUT2', 10.0, 2.0], [$line['AccountCode'], $line['TaxType'], $line['LineAmount'], $line['TaxAmount']]);

        $pay = array_map(fn ($r) => $r['Payments'][0], $this->puts('Payments'));
        $this->assertSame(['inv-1', 'bank-guid-1', 12.0], [$pay[0]['Invoice']['InvoiceID'], $pay[0]['Account']['AccountID'], $pay[0]['Amount']]);
        $this->assertSame(['cn-1', 'bank-guid-1', 12.0], [$pay[1]['CreditNote']['CreditNoteID'], $pay[1]['Account']['AccountID'], $pay[1]['Amount']]);
        $this->assertSame('ACCRECCREDIT', $this->puts('CreditNotes')[0]['CreditNotes'][0]['Type']);
        $item = DB::table('ra_accounting_sync_items')->first();
        $this->assertSame(['sent', 'Xero INV-0001'], [$item->status, $item->provider_reference]);

        $this->sync();
        $this->assertCount(1, $this->puts('Invoices'));
        $this->assertCount(2, $this->puts('Payments'));
    }

    public function test_a_retry_after_a_half_finished_day_adds_only_what_is_missing(): void
    {
        $this->connect();
        $this->dayWithRefund();
        $this->failPut = 'Payments';
        $this->sync();
        $item = DB::table('ra_accounting_sync_items')->first();
        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('Xero is busy', $item->last_error);
        $this->assertCount(1, $this->xero['Invoices']);

        $this->sync();
        $this->assertSame('sent', DB::table('ra_accounting_sync_items')->value('status'));
        $this->assertCount(1, $this->xero['Invoices']);
        $this->assertCount(1, $this->xero['Contacts']);
        $this->assertCount(2, $this->xero['Payments']);
        $this->assertCount(1, $this->xero['CreditNotes']);
    }

    public function test_an_invoice_with_the_same_reference_but_other_figures_stops_the_day(): void
    {
        $this->connect();
        $this->dayWithRefund();
        $this->xero['Contacts'][] = ['ContactID' => 'contact-1', 'Name' => 'Repair Access POS sales', 'ContactStatus' => 'ACTIVE'];
        $this->xero['Invoices'][] = ['InvoiceID' => 'old', 'Type' => 'ACCREC', 'Reference' => 'RA-' . $this->high->id . '-2027-02-08', 'Status' => 'AUTHORISED', 'Total' => 99.0];
        $this->sync();
        $item = DB::table('ra_accounting_sync_items')->first();
        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('already has RA-' . $this->high->id . '-2027-02-08 with different figures', $item->last_error);
        $this->assertCount(0, $this->puts('Invoices'));
        $this->assertCount(0, $this->puts('Contacts'));
    }

    public function test_an_expired_sign_in_pauses_codes_can_be_listed_and_disconnect_revokes(): void
    {
        $this->connect();
        $this->dayWithRefund();
        DB::table('ra_accounting_connections')->update(['credentials' => Crypt::encryptString(json_encode(['access_token' => 'old', 'refresh_token' => 'refresh-1', 'expires_at' => now()->subMinute()->getTimestamp()]))]);
        $this->refuseRefresh = true;
        $this->sync();
        $this->assertSame('paused', DB::table('ra_accounting_connections')->value('status'));
        $this->assertStringContainsString('Xero sign-in has expired', DB::table('ra_accounting_sync_items')->value('last_error'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'accounting.xero_sign_in_expired')->exists());

        $this->refuseRefresh = false;
        $this->signIn();
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertSee('Signed in to Xero again. Press Resume to carry on sending.');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/status', ['action' => 'resume']);
        $this->actingAs($this->owner)->get('/pos/settings/accounting?codes=1')->assertOk()->assertSee('Revenue account codes')->assertSee('OUTPUT2')->assertSee('bank-guid-1');
        $this->sync();
        $this->assertSame('sent', DB::table('ra_accounting_sync_items')->value('status'));

        $this->actingAs($this->owner)->post('/pos/settings/accounting/status', ['action' => 'disconnect'])->assertRedirect();
        $revoke = collect($this->calls)->first(fn ($r) => str_contains($r->url(), '/connect/revocation'));
        $this->assertNotNull($revoke);
        $this->assertNull(DB::table('ra_accounting_connections')->value('credentials'));
    }
}
