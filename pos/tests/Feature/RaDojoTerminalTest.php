<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Dojo (formerly Paymentsense) card terminals. Dojo is faked or simulated; no real card is charged. */
class RaDojoTerminalTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $cashier; private int $product;
    /** @var array<string,string> Dojo session status returned by the fake, by session id */
    private array $sessions = [];
    private array $intents = [];
    private bool $cancelAllowed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Dojo Shop', 'slug' => 'dojo-shop', 'contact_email' => 'dojo@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Dojo Owner', 'email' => 'dojo-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Dojo Branch', 'is_active' => true]);
        $this->cashier = User::create(['name' => 'Dojo Cashier', 'email' => 'dojo-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'DJ-1', 'name' => 'Screen protector', 'price_pence' => 1200, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->product, 'quantity' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function fakeDojo(): void
    {
        Http::fake(function (Request $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            if ($r->method() === 'GET' && $path === '/terminals') return Http::response(['terminals' => [['id' => 'tm_front', 'name' => 'Front counter', 'status' => 'Available']]]);
            if ($r->method() === 'POST' && $path === '/payment-intents') {
                $id = 'pi_'.Str::lower(Str::random(10));
                $this->intents[$id] = ['status' => 'Created', 'amount' => $r['amount']['value'], 'currency' => $r['amount']['currencyCode']];
                return Http::response(['id' => $id, 'status' => 'Created']);
            }
            if ($r->method() === 'POST' && $path === '/terminal-sessions') {
                $id = 'ts_'.Str::lower(Str::random(10));
                $this->sessions[$id] = 'InitiateRequested';
                return Http::response(['id' => $id, 'status' => 'InitiateRequested']);
            }
            if (preg_match('#^/terminal-sessions/([^/]+)/cancel$#', $path, $m)) return $this->cancelAllowed ? Http::response(['id' => $m[1]]) : Http::response(['message' => 'Card presented'], 409);
            if (preg_match('#^/terminal-sessions/([^/]+)$#', $path, $m)) return Http::response(['id' => $m[1], 'status' => $this->sessions[$m[1]] ?? 'Expired']);
            if (preg_match('#^/payment-intents/([^/]+)$#', $path, $m)) {
                $i = $this->intents[$m[1]];
                return Http::response(['id' => $m[1], 'status' => $i['status'], 'amount' => ['value' => $i['amount'], 'currencyCode' => $i['currency']]]);
            }
            return Http::response([], 404);
        });
    }

    private function addTerminal(array $extra = []): int
    {
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', $extra + ['provider' => 'dojo', 'name' => 'Front counter',
            'api_key' => 'sk_sandbox_test_key_1234', 'terminal_id' => 'tm_front', 'sandbox' => 1])->assertSessionHasNoErrors();
        return (int) DB::table('ra_card_terminals')->where('provider', 'dojo')->value('id');
    }

    private function start(int $terminal, int $amount = 1200): array
    {
        return $this->actingAs($this->cashier)->postJson('/pos/terminal-payments', ['terminal_id' => $terminal, 'branch_id' => $this->branch->id, 'amount' => $amount])->assertOk()->json();
    }

    private function payStatus(int $id): array
    {
        return $this->actingAs($this->cashier)->getJson('/pos/terminal-payments/'.$id)->assertOk()->json();
    }

    private function onlySession(): string
    {
        return array_key_last($this->sessions);
    }

    public function test_switched_off_by_default(): void
    {
        $this->actingAs($this->owner)->get('/pos/settings/card-terminals')->assertOk()->assertDontSee('Dojo, formerly Paymentsense');
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', ['provider' => 'dojo', 'api_key' => 'k', 'terminal_id' => 'tm_front'])
            ->assertSessionHasErrors('provider');
        $this->assertSame(0, DB::table('ra_card_terminals')->count());

        // A Dojo terminal saved while the switch was on cannot take payments once it is off.
        config(['ra_dojo.enabled' => true]);
        $terminal = $this->addTerminal();
        config(['ra_dojo.enabled' => false]);
        Http::fake();
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments', ['terminal_id' => $terminal, 'branch_id' => $this->branch->id, 'amount' => 500])
            ->assertStatus(422)->assertJsonPath('errors.terminal.0', 'Dojo terminals are switched off.');
        Http::assertNothingSent();
        $this->actingAs($this->owner)->get('/pos/settings/card-terminals')->assertOk()->assertSee('Dojo, formerly Paymentsense');
    }

    public function test_payment_is_approved_only_when_dojo_shows_it_captured_and_completes_the_sale(): void
    {
        config(['ra_dojo.enabled' => true]);
        $this->fakeDojo();
        $terminal = $this->addTerminal();
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals/'.$terminal.'/readers')->assertSessionHas('message', 'Connected to Dojo. 1 terminal(s) found.');
        $this->assertStringNotContainsString('sk_sandbox_test_key_1234', (string) DB::table('ra_card_terminals')->value('encrypted_settings'));

        $j = $this->start($terminal);
        $this->assertSame('dojo', $j['provider']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/payment-intents') && $r->hasHeader('Authorization', 'Basic sk_sandbox_test_key_1234')
            && $r->hasHeader('software-house-id', 'softwareHouse1') && $r->hasHeader('reseller-id', 'reseller1') && $r->hasHeader('version', '2026-02-27')
            && $r['amount'] === ['value' => 1200, 'currencyCode' => 'GBP'] && $r['captureMode'] === 'Auto');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/terminal-sessions') && $r['terminalId'] === 'tm_front' && $r['details']['sessionType'] === 'Sale');

        $this->sessions[$this->onlySession()] = 'Initiated';
        $this->assertSame('pending', $this->payStatus($j['id'])['status']);
        // The session says captured, but the payment intent does not yet: keep waiting.
        $this->sessions[$this->onlySession()] = 'Captured';
        $this->assertSame('pending', $this->payStatus($j['id'])['status']);
        $intent = array_key_last($this->intents);
        $this->intents[$intent]['status'] = 'Captured';
        $this->assertSame('successful', $this->payStatus($j['id'])['status']);

        $this->actingAs($this->cashier)->post('/pos/checkout', ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'payment_method' => 'card_recorded', 'terminal_payment_id' => $j['id'], 'items' => [['product_id' => $this->product, 'quantity' => 1]]])
            ->assertSessionHasNoErrors();
        $sale = DB::table('ra_sales')->first();
        $this->assertNotNull($sale);
        $this->assertSame((int) $sale->id, (int) DB::table('ra_terminal_payments')->where('id', $j['id'])->value('ra_sale_id'));
    }

    public function test_wrong_amount_or_decline_is_not_approved(): void
    {
        config(['ra_dojo.enabled' => true]);
        $this->fakeDojo();
        $terminal = $this->addTerminal();
        $j = $this->start($terminal, 1200);
        $intent = array_key_last($this->intents);
        $this->intents[$intent] = ['status' => 'Captured', 'amount' => 120, 'currency' => 'GBP'];
        $this->sessions[$this->onlySession()] = 'Captured';
        $s = $this->payStatus($j['id']);
        $this->assertSame('failed', $s['status']);
        $this->assertSame('Amount or currency did not match.', $s['reason']);

        $j = $this->start($terminal, 900);
        $this->sessions[$this->onlySession()] = 'Declined';
        $this->assertSame('Card declined.', $this->payStatus($j['id'])['reason']);

        // A failed payment can't be attached to a sale.
        $this->actingAs($this->cashier)->post('/pos/checkout', ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'payment_method' => 'card_recorded', 'terminal_payment_id' => $j['id'], 'items' => [['product_id' => $this->product, 'quantity' => 1]]])
            ->assertSessionHasErrors('terminal_payment_id');
        $this->assertSame(0, DB::table('ra_sales')->count());
    }

    public function test_cancel_is_refused_once_the_card_is_read_and_webhook_rechecks_with_dojo(): void
    {
        config(['ra_dojo.enabled' => true]);
        $this->fakeDojo();
        $terminal = $this->addTerminal();
        $j = $this->start($terminal);
        $this->sessions[$this->onlySession()] = 'Initiated';
        $this->cancelAllowed = false;
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments/'.$j['id'].'/cancel')->assertStatus(422);
        $this->assertSame('pending', DB::table('ra_terminal_payments')->where('id', $j['id'])->value('status'));

        // A webhook that claims success changes nothing until Dojo itself says so.
        $token = DB::table('ra_card_terminals')->where('id', $terminal)->value('webhook_token');
        $intent = array_key_last($this->intents);
        $this->postJson('/payments/terminals/dojo/'.$token, ['event' => 'payment_intent.status_updated', 'data' => ['paymentIntentId' => $intent, 'paymentStatus' => 'Captured']])->assertNoContent();
        $this->assertSame('pending', DB::table('ra_terminal_payments')->where('id', $j['id'])->value('status'));
        $this->sessions[$this->onlySession()] = 'Captured';
        $this->intents[$intent]['status'] = 'Captured';
        $this->postJson('/payments/terminals/dojo/'.Str::random(48), ['data' => ['paymentIntentId' => $intent]])->assertNoContent();
        $this->assertSame('pending', DB::table('ra_terminal_payments')->where('id', $j['id'])->value('status'));
        $this->postJson('/payments/terminals/dojo/'.$token, ['data' => ['paymentIntentId' => $intent]])->assertNoContent();
        $this->assertSame('successful', DB::table('ra_terminal_payments')->where('id', $j['id'])->value('status'));

        // Cancel before the card is presented.
        $this->cancelAllowed = true;
        $k = $this->start($terminal);
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments/'.$k['id'].'/cancel')->assertOk()->assertJsonPath('status', 'cancelled');
    }

    public function test_simulator_handles_signature_check_decline_and_cancel_without_calling_dojo(): void
    {
        config(['ra_dojo.enabled' => true, 'ra_dojo.simulate' => true]);
        Http::fake();
        $terminal = $this->addTerminal(['sandbox' => 0]);

        $j = $this->start($terminal, 1042);
        $this->assertSame('pending', $this->payStatus($j['id'])['status']);
        $s = $this->payStatus($j['id']);
        $this->assertSame('signature', $s['action']);
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments/'.$j['id'].'/signature', ['accepted' => true])->assertOk()->assertJsonPath('status', 'successful');
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'terminal.signature_checked')->count());

        $j = $this->start($terminal, 1013);
        $this->payStatus($j['id']);
        $this->assertSame('failed', $this->payStatus($j['id'])['status']);

        $j = $this->start($terminal, 1200);
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments/'.$j['id'].'/cancel')->assertOk()->assertJsonPath('status', 'cancelled');
        Http::assertNothingSent();
    }

    public function test_live_mode_waits_for_the_software_house_id_from_dojo(): void
    {
        config(['ra_dojo.enabled' => true, 'ra_dojo.software_house_id' => null]);
        $this->fakeDojo();
        $terminal = $this->addTerminal(['sandbox' => 0]);
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments', ['terminal_id' => $terminal, 'branch_id' => $this->branch->id, 'amount' => 500])
            ->assertStatus(422);
        $this->assertSame('failed', DB::table('ra_terminal_payments')->value('status'));
        Http::assertNothingSent();
        // Another shop's cashier can't see or act on this shop's payment.
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-dj', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $outsider = User::create(['name' => 'Out', 'email' => 'out-dj@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->actingAs($outsider)->getJson('/pos/terminal-payments/'.DB::table('ra_terminal_payments')->value('id'))->assertNotFound();
    }
}
