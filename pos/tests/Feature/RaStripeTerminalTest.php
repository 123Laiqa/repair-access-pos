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

/** Stripe Terminal smart readers (RA_STRIPE_TERMINAL). Stripe is faked; no real card is charged. */
class RaStripeTerminalTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'rk_test_abcdefghijklmnop1234';
    private RaShop $shop; private RaBranch $branch; private User $owner; private User $cashier; private int $product;
    private array $intents = [];
    private ?array $readerAction = null;
    private bool $cancelAllowed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Stripe Shop', 'slug' => 'stripe-shop', 'contact_email' => 'st@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Owner', 'email' => 'st-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Main', 'is_active' => true]);
        $this->cashier = User::create(['name' => 'Cashier', 'email' => 'st-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'ST-1', 'name' => 'Case', 'price_pence' => 1500, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->product, 'quantity' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function fakeStripe(): void
    {
        Http::fake(function (Request $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            if ($r->method() === 'GET' && $path === '/v1/terminal/readers') return Http::response(['data' => [['id' => 'tmr_front123', 'label' => 'Front till', 'status' => 'online', 'device_type' => 'bbpos_wisepos_e']]]);
            if ($r->method() === 'POST' && $path === '/v1/payment_intents') {
                $id = 'pi_'.Str::random(12);
                $this->intents[$id] = ['status' => 'requires_payment_method', 'amount' => (int) $r['amount'], 'currency' => $r['currency'], 'amount_received' => 0];
                return Http::response(['id' => $id, 'status' => 'requires_payment_method']);
            }
            if (preg_match('#^/v1/terminal/readers/([^/]+)/process_payment_intent$#', $path, $m)) {
                $this->readerAction = ['status' => 'in_progress', 'type' => 'process_payment_intent', 'process_payment_intent' => ['payment_intent' => $r['payment_intent']]];
                return Http::response(['id' => $m[1], 'action' => $this->readerAction]);
            }
            if (preg_match('#^/v1/terminal/readers/([^/]+)/cancel_action$#', $path, $m)) return Http::response(['id' => $m[1]]);
            if (preg_match('#^/v1/terminal/readers/([^/]+)$#', $path, $m)) return Http::response(['id' => $m[1], 'action' => $this->readerAction]);
            if (preg_match('#^/v1/payment_intents/([^/]+)/cancel$#', $path, $m)) {
                if (!$this->cancelAllowed) return Http::response(['error' => ['message' => 'in progress']], 400);
                $this->intents[$m[1]]['status'] = 'canceled';
                return Http::response(['id' => $m[1], 'status' => 'canceled']);
            }
            if (preg_match('#^/v1/payment_intents/([^/]+)$#', $path, $m)) {
                $i = $this->intents[$m[1]];
                return Http::response(['id' => $m[1], 'status' => $i['status'], 'amount' => $i['amount'], 'amount_received' => $i['amount_received'],
                    'currency' => $i['currency'], 'last_payment_error' => $i['error'] ?? null, 'latest_charge' => 'ch_1']);
            }
            return Http::response([], 404);
        });
    }

    private function addTerminal(): int
    {
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', ['provider' => 'stripe', 'name' => 'Front till', 'api_key' => self::KEY, 'terminal_id' => 'tmr_front123'])
            ->assertSessionHasNoErrors();
        return (int) DB::table('ra_card_terminals')->where('provider', 'stripe')->value('id');
    }

    private function start(int $terminal, int $amount = 1500): array
    {
        return $this->actingAs($this->cashier)->postJson('/pos/terminal-payments', ['terminal_id' => $terminal, 'branch_id' => $this->branch->id, 'amount' => $amount])->assertOk()->json();
    }

    private function payStatus(int $id): string
    {
        return $this->actingAs($this->cashier)->getJson('/pos/terminal-payments/'.$id)->assertOk()->json('status');
    }

    public function test_switched_off_by_default(): void
    {
        $this->actingAs($this->owner)->get('/pos/settings/card-terminals')->assertOk()->assertDontSee('Stripe Terminal');
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', ['provider' => 'stripe', 'api_key' => self::KEY])->assertSessionHasErrors('provider');
        config(['ra_stripe_terminal.enabled' => true]);
        $terminal = $this->addTerminal();
        config(['ra_stripe_terminal.enabled' => false]);
        Http::fake();
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments', ['terminal_id' => $terminal, 'branch_id' => $this->branch->id, 'amount' => 500])
            ->assertStatus(422)->assertJsonPath('errors.terminal.0', 'Stripe Terminal is switched off.');
        Http::assertNothingSent();
    }

    public function test_key_and_reader_are_checked_and_key_is_encrypted(): void
    {
        config(['ra_stripe_terminal.enabled' => true]);
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', ['provider' => 'stripe', 'api_key' => 'pk_test_publishable123456'])->assertSessionHasErrors('api_key');
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', ['provider' => 'stripe', 'api_key' => self::KEY, 'terminal_id' => 'reader-1'])->assertSessionHasErrors('terminal_id');
        $this->actingAs($this->cashier)->post('/pos/settings/card-terminals', ['provider' => 'stripe', 'api_key' => self::KEY])->assertForbidden();
        $this->fakeStripe();
        $id = $this->addTerminal();
        $this->assertStringNotContainsString(self::KEY, (string) DB::table('ra_card_terminals')->value('encrypted_settings'));
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals/'.$id.'/readers')->assertSessionHas('message', 'Connected to Stripe. 1 reader(s) found.');
        $this->actingAs($this->owner)->get('/pos/settings/card-terminals')->assertSee('Test key: no real cards are charged.')->assertDontSee(self::KEY);
    }

    public function test_payment_counts_only_when_stripe_shows_it_succeeded_and_completes_the_sale(): void
    {
        config(['ra_stripe_terminal.enabled' => true]);
        $this->fakeStripe();
        $j = $this->start($this->addTerminal());
        $this->assertSame('stripe', $j['provider']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/payment_intents') && $r->hasHeader('Authorization', 'Bearer '.self::KEY)
            && (int) $r['amount'] === 1500 && $r['currency'] === 'gbp' && $r['payment_method_types'] === ['card_present'] && $r->hasHeader('Idempotency-Key'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/terminal/readers/tmr_front123/process_payment_intent'));
        $this->assertSame('pending', $this->payStatus($j['id']));
        $pi = array_key_last($this->intents);
        $this->intents[$pi]['status'] = 'succeeded';
        $this->intents[$pi]['amount_received'] = 1500;
        $this->assertSame('successful', $this->payStatus($j['id']));
        $this->actingAs($this->cashier)->post('/pos/checkout', ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'payment_method' => 'card_recorded', 'terminal_payment_id' => $j['id'], 'items' => [['product_id' => $this->product, 'quantity' => 1]]])
            ->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('ra_terminal_payments')->where('id', $j['id'])->value('ra_sale_id'));
    }

    public function test_decline_wrong_amount_reader_failure_and_cancel(): void
    {
        config(['ra_stripe_terminal.enabled' => true]);
        $this->fakeStripe();
        $terminal = $this->addTerminal();

        $a = $this->start($terminal);
        $this->intents[array_key_last($this->intents)]['error'] = ['message' => 'Your card was declined.'];
        $this->assertSame('failed', $this->payStatus($a['id']));
        $this->assertStringContainsString('declined', (string) DB::table('ra_terminal_payments')->where('id', $a['id'])->value('failure_reason'));

        $b = $this->start($terminal);
        $pi = array_key_last($this->intents);
        $this->intents[$pi]['status'] = 'succeeded';
        $this->intents[$pi]['amount_received'] = 100;
        $this->assertSame('failed', $this->payStatus($b['id']));

        $c = $this->start($terminal);
        $this->readerAction['status'] = 'failed';
        $this->readerAction['failure_message'] = 'Card removed too early';
        $this->assertSame('failed', $this->payStatus($c['id']));

        $d = $this->start($terminal);
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments/'.$d['id'].'/cancel')->assertSuccessful();
        $this->assertSame('cancelled', DB::table('ra_terminal_payments')->where('id', $d['id'])->value('status'));

        // Card already being read: the cancel is refused and the payment keeps waiting for Stripe's result.
        $e = $this->start($terminal);
        $this->cancelAllowed = false;
        $this->readerAction = null;
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments/'.$e['id'].'/cancel')->assertStatus(422);
        $this->assertSame('pending', DB::table('ra_terminal_payments')->where('id', $e['id'])->value('status'));
    }
}
