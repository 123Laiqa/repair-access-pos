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

/** Sage Accounting export against a faked Sage API. Synthetic data only; no real Sage account is used. */
class RaAccountingSageTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private User $owner; private RaBranch $high; private int $product;
    private array $sage = []; private array $calls = []; private bool $refuseRefresh = false; private ?string $failPost = null; private int $tokens = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_accounting.simulated' => false, 'ra_sage.enabled' => true, 'ra_sage.client_id' => 'client-abc', 'ra_sage.client_secret' => 'secret-xyz']);
        $this->travelTo('2027-02-10 09:00:00');
        $this->shop = RaShop::create(['name' => 'Fix Phones', 'slug' => 'sage-shop', 'contact_email' => 'sage@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Owner', 'email' => 'sage-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->high = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'High Street', 'is_active' => true]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'CASE-1', 'name' => 'Case', 'price_pence' => 1200, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => \App\Support\RaShopFeatures::DEFAULT_PLAN, 'feature' => 'accounting-sync']);
        DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $this->shop->id, 'feature' => 'accounting-sync'], ['enabled' => true]);
        $this->sage = ['contacts' => [], 'sales_invoices' => [], 'sales_credit_notes' => [], 'contact_payments' => []];

        Http::fake(function (HttpRequest $r) {
            $this->calls[] = $r;
            $url = $r->url();
            if (str_starts_with($url, 'https://oauth.accounting.sage.com/revoke')) return Http::response([], 200);
            if (str_starts_with($url, 'https://oauth.accounting.sage.com/token')) {
                if ($r['grant_type'] === 'refresh_token' && $this->refuseRefresh) return Http::response(['error' => 'invalid_grant'], 400);
                $n = ++$this->tokens;
                return Http::response(['access_token' => "access-$n", 'refresh_token' => "refresh-$n", 'expires_in' => 300]);
            }
            $path = parse_url($url, PHP_URL_PATH);
            $kind = substr($path, strlen('/v3.1/'));
            if ($kind === 'businesses') return Http::response([['id' => 'biz-1', 'name' => 'Fix Phones Ltd'], ['id' => 'biz-2', 'name' => 'Other Ltd']]);
            if (in_array($kind, ['ledger_accounts', 'tax_rates', 'bank_accounts'], true)) {
                return Http::response(['$items' => [['id' => $kind . '-id-1', 'displayed_as' => ucfirst($kind) . ' one']]]);
            }
            if (! isset($this->sage[$kind])) return Http::response(['$message' => 'not found'], 404);
            if ($r->method() === 'GET') return Http::response(['$items' => array_values($this->sage[$kind])]);
            if ($this->failPost === $kind) { $this->failPost = null; return Http::response([['$message' => 'Sage is busy']], 500); }
            $body = array_values($r->data())[0];
            $id = $kind . '-' . (count($this->sage[$kind]) + 1);
            $doc = ['id' => $id] + $body + ($kind === 'sales_invoices' ? ['invoice_number' => 'SI-' . (count($this->sage[$kind]) + 1)] : []);
            $this->sage[$kind][] = $doc;
            return Http::response($doc, 201);
        });
    }

    private function posts(string $kind): array
    {
        return array_values(array_filter($this->calls, fn ($r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/' . $kind)));
    }

    private function signIn(): void
    {
        $go = $this->actingAs($this->owner)->get('/pos/settings/accounting/sage/start');
        $go->assertRedirect();
        $this->assertStringStartsWith('https://www.sageone.com/oauth2/auth/central?filter=apiv3.1&response_type=code&client_id=client-abc', $go->headers->get('Location'));
        $state = session('ra_sage_state')['value'];
        $this->actingAs($this->owner)->get('/pos/settings/accounting/sage/callback?code=the-code&state=' . $state)->assertRedirect('/pos/settings/accounting');
    }

    private function connect(): object
    {
        $this->signIn();
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'sage', 'organisation_id' => 'biz-1', 'confirm_name' => 'Fix Phones Ltd'])->assertSessionHasNoErrors();
        DB::table('ra_accounting_connections')->update(['sync_from' => '2027-02-03']);
        $this->actingAs($this->owner)->post('/pos/settings/accounting/mappings', ['map' => ['sales' => 'ledger-4000', 'refunds' => 'ledger-4000', 'vat:2000' => 'GB_STANDARD',
            'payment:card' => 'bank-card', 'payment:cash' => 'bank-cash']])->assertSessionHasNoErrors();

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

    public function test_sage_is_offered_only_when_set_up_and_the_business_must_be_confirmed(): void
    {
        config(['ra_sage.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertOk()->assertSee('Sage Accounting')->assertSee('Available once Repair Access has a Sage developer app')->assertDontSee('Sign in to Sage');
        $this->actingAs($this->owner)->get('/pos/settings/accounting/sage/start')->assertNotFound();
        config(['ra_sage.enabled' => true]);
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertSee('Sign in to Sage');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'sage', 'organisation_id' => 'biz-1', 'confirm_name' => 'Fix Phones Ltd'])->assertSessionHasErrors('provider');

        $this->actingAs($this->owner)->get('/pos/settings/accounting/sage/start');
        $this->actingAs($this->owner)->get('/pos/settings/accounting/sage/callback?code=x&state=forged')->assertForbidden();
        $this->signIn();
        $token = collect($this->calls)->first(fn ($r) => str_contains($r->url(), '/token'));
        $this->assertSame(['authorization_code', 'the-code', 'http://localhost/pos/settings/accounting/sage/callback'], [$token['grant_type'], $token['code'], $token['redirect_uri']]);
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertSee('Fix Phones Ltd')->assertSee('Other Ltd');

        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'sage', 'organisation_id' => 'biz-1', 'confirm_name' => 'Other Ltd'])->assertSessionHasErrors('confirm_name');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/connect', ['provider' => 'sage', 'organisation_id' => 'biz-1', 'confirm_name' => 'Fix Phones Ltd'])->assertSessionHasNoErrors();
        $conn = DB::table('ra_accounting_connections')->first();
        $this->assertSame(['sage', 'biz-1', '2027-02-10'], [$conn->provider, $conn->organisation_id, substr($conn->sync_from, 0, 10)]);
        $this->assertStringNotContainsString('refresh-1', $conn->credentials);
        $this->assertSame('refresh-1', json_decode(Crypt::decryptString($conn->credentials), true)['refresh_token']);
        $this->assertNull(session('ra_sage_pending'));
    }

    public function test_a_day_goes_to_sage_as_invoice_receipt_credit_note_and_refund_once(): void
    {
        $this->connect();
        $this->dayWithRefund();
        $this->sync();

        $this->assertCount(1, $this->posts('contacts'));
        $inv = $this->posts('sales_invoices');
        $this->assertCount(1, $inv);
        $this->assertTrue($inv[0]->hasHeader('X-Business', 'biz-1'));
        $this->assertTrue($inv[0]->hasHeader('Authorization', 'Bearer access-1'));
        $line = $inv[0]['sales_invoice']['invoice_lines'][0];
        $this->assertSame(['ledger-4000', 'GB_STANDARD', 10.0, 2.0], [$line['ledger_account_id'], $line['tax_rate_id'], $line['net_amount'], $line['tax_amount']]);
        $this->assertSame(['contacts-1', '2027-02-08', 'RA-' . $this->high->id . '-2027-02-08'], [$inv[0]['sales_invoice']['contact_id'], $inv[0]['sales_invoice']['date'], $inv[0]['sales_invoice']['reference']]);

        $pay = array_map(fn ($r) => $r['contact_payment'], $this->posts('contact_payments'));
        $this->assertSame(['CUSTOMER_RECEIPT', 'bank-card', 12.0, 'sales_invoices-1'], [$pay[0]['transaction_type_id'], $pay[0]['bank_account_id'], $pay[0]['total_amount'], $pay[0]['allocated_artefacts'][0]['artefact_id']]);
        $this->assertSame(['CUSTOMER_REFUND', 'bank-card', 12.0, 'sales_credit_notes-1'], [$pay[1]['transaction_type_id'], $pay[1]['bank_account_id'], $pay[1]['total_amount'], $pay[1]['allocated_artefacts'][0]['artefact_id']]);
        $this->assertCount(1, $this->posts('sales_credit_notes'));
        $item = DB::table('ra_accounting_sync_items')->first();
        $this->assertSame(['sent', 'Sage SI-1'], [$item->status, $item->provider_reference]);

        $this->sync();
        $this->assertCount(1, $this->posts('sales_invoices'));
        $this->assertCount(2, $this->posts('contact_payments'));
    }

    public function test_a_retry_after_a_half_finished_day_adds_only_what_is_missing(): void
    {
        $this->connect();
        $this->dayWithRefund();
        $this->failPost = 'contact_payments';
        $this->sync();
        $item = DB::table('ra_accounting_sync_items')->first();
        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('Sage is busy', $item->last_error);
        $this->assertCount(1, $this->sage['sales_invoices']);

        $this->sync();
        $this->assertSame('sent', DB::table('ra_accounting_sync_items')->value('status'));
        $this->assertCount(1, $this->sage['sales_invoices']); // found by its reference and posting key, not made twice
        $this->assertCount(1, $this->sage['contacts']);
        $this->assertCount(2, $this->sage['contact_payments']);
        $this->assertCount(1, $this->sage['sales_credit_notes']);
    }

    public function test_an_invoice_with_the_same_reference_but_other_figures_is_not_duplicated(): void
    {
        $this->connect();
        $this->dayWithRefund();
        $this->sage['contacts'][] = ['id' => 'contacts-1', 'reference' => 'RA-POS'];
        $this->sage['sales_invoices'][] = ['id' => 'old', 'reference' => 'RA-' . $this->high->id . '-2027-02-08', 'notes' => 'Repair Access POS daily summary. Key something-else'];
        $this->sync();
        $item = DB::table('ra_accounting_sync_items')->first();
        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('already has RA-' . $this->high->id . '-2027-02-08 with different figures', $item->last_error);
        $this->assertCount(0, $this->posts('sales_invoices'));
        $this->assertCount(0, $this->posts('contacts')); // the existing POS customer was reused
    }

    public function test_tokens_refresh_and_an_expired_sign_in_pauses_until_signed_in_again(): void
    {
        $conn = $this->connect();
        $this->dayWithRefund();
        $expire = fn () => DB::table('ra_accounting_connections')->update(['credentials' => Crypt::encryptString(json_encode(['access_token' => 'old', 'refresh_token' => 'refresh-1', 'expires_at' => now()->subMinute()->getTimestamp()]))]);

        $expire();
        $this->refuseRefresh = true;
        $this->sync();
        $c = DB::table('ra_accounting_connections')->first();
        $this->assertSame('paused', $c->status);
        $this->assertStringContainsString('Sage sign-in has expired', DB::table('ra_accounting_sync_items')->value('last_error'));
        $this->assertCount(0, $this->posts('sales_invoices'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'accounting.sage_sign_in_expired')->exists());

        $this->refuseRefresh = false;
        $this->signIn(); // signing in again keeps the connection and mapping
        $this->actingAs($this->owner)->get('/pos/settings/accounting')->assertSee('Signed in to Sage again. Press Resume to carry on sending.');
        $this->assertSame(1, DB::table('ra_accounting_connections')->count());
        $this->assertSame('ledger-4000', DB::table('ra_accounting_mappings')->where('local_key', 'sales')->value('remote_code'));
        $this->actingAs($this->owner)->post('/pos/settings/accounting/status', ['action' => 'resume']);

        $expire();
        $this->sync();
        $this->assertSame('sent', DB::table('ra_accounting_sync_items')->value('status'));
        $saved = json_decode(Crypt::decryptString(DB::table('ra_accounting_connections')->value('credentials')), true);
        $this->assertSame('refresh-3', $saved['refresh_token']); // refreshed tokens are kept for next time
    }

    public function test_account_ids_can_be_listed_and_disconnect_revokes_the_sign_in(): void
    {
        $this->connect();
        $this->actingAs($this->owner)->get('/pos/settings/accounting?sage_codes=1')->assertOk()->assertSee('Ledger_accounts one')->assertSee('tax_rates-id-1')->assertSee('bank_accounts-id-1');
        $this->actingAs($this->owner)->post('/pos/settings/accounting/status', ['action' => 'disconnect'])->assertRedirect();
        $revoke = collect($this->calls)->first(fn ($r) => str_contains($r->url(), '/revoke'));
        $this->assertSame('refresh-1', $revoke['token']);
        $c = DB::table('ra_accounting_connections')->first();
        $this->assertSame('disconnected', $c->status);
        $this->assertNull($c->credentials);
    }
}
