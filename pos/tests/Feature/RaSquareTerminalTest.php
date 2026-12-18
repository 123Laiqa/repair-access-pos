<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Square Terminal (RA_SQUARE_TERMINAL). Square is faked; no real card is charged. */
class RaSquareTerminalTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'EAAAEtestSquareAccessToken123456';
    private RaShop $shop; private RaBranch $branch; private User $owner; private User $cashier; private int $product;
    private array $checkouts = [];
    private array $payments = [];
    private bool $cancelAllowed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Square Shop', 'slug' => 'square-shop', 'contact_email' => 'sq@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Owner', 'email' => 'sq-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Main', 'is_active' => true]);
        $this->cashier = User::create(['name' => 'Cashier', 'email' => 'sq-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'SQ-1', 'name' => 'Case', 'price_pence' => 1500, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $this->product, 'quantity' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function fakeSquare(): void
    {
        Http::fake(function (Request $r) {
            if (!str_starts_with($r->url(), 'https://connect.squareupsandbox.com/')) return Http::response([], 404);
            if (!$r->hasHeader('Authorization', 'Bearer '.self::TOKEN) || !$r->hasHeader('Square-Version')) return Http::response([], 401);
            $path = parse_url($r->url(), PHP_URL_PATH);
            if ($path === '/v2/devices/codes') return Http::response(['device_codes' => [['device_id' => 'device:995CS', 'name' => 'Front till', 'status' => 'PAIRED']]]);
            if ($r->method() === 'POST' && $path === '/v2/terminals/checkouts') {
                $id = 'chk_'.Str::random(8);
                $this->checkouts[$id] = ['status' => 'PENDING', 'amount' => $r['checkout']['amount_money']['amount'], 'payment_ids' => []];
                return Http::response(['checkout' => ['id' => $id, 'status' => 'PENDING']]);
            }
            if (preg_match('#^/v2/terminals/checkouts/([^/]+)/cancel$#', $path, $m)) {
                if (!$this->cancelAllowed) return Http::response(['errors' => [['code' => 'BAD_REQUEST']]], 400);
                $this->checkouts[$m[1]]['status'] = 'CANCELED';
                return Http::response(['checkout' => ['id' => $m[1], 'status' => 'CANCELED']]);
            }
            if (preg_match('#^/v2/terminals/checkouts/([^/]+)$#', $path, $m)) {
                $c = $this->checkouts[$m[1]];
                return Http::response(['checkout' => ['id' => $m[1], 'status' => $c['status'], 'payment_ids' => $c['payment_ids'], 'cancel_reason' => $c['reason'] ?? null]]);
            }
            if (preg_match('#^/v2/payments/([^/]+)$#', $path, $m)) return Http::response(['payment' => $this->payments[$m[1]]]);
            return Http::response([], 404);
        });
    }

    private function addTerminal(): int
    {
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', ['provider' => 'square', 'name' => 'Front till', 'api_key' => self::TOKEN,
            'terminal_id' => 'device:995CS', 'sandbox' => 1])->assertSessionHasNoErrors();
        return (int) DB::table('ra_card_terminals')->where('provider', 'square')->value('id');
    }

    private function start(int $terminal, int $amount = 1500): array
    {
        return $this->actingAs($this->cashier)->postJson('/pos/terminal-payments', ['terminal_id' => $terminal, 'branch_id' => $this->branch->id, 'amount' => $amount])->assertOk()->json();
    }

    private function payStatus(int $id): string
    {
        return $this->actingAs($this->cashier)->getJson('/pos/terminal-payments/'.$id)->assertOk()->json('status');
    }

    private function complete(string $checkout, int $amount, string $currency = 'GBP'): void
    {
        $pid = 'pay_'.Str::random(6);
        $this->payments[$pid] = ['id' => $pid, 'status' => 'COMPLETED', 'total_money' => ['amount' => $amount, 'currency' => $currency]];
        $this->checkouts[$checkout]['status'] = 'COMPLETED';
        $this->checkouts[$checkout]['payment_ids'] = [$pid];
    }

    public function test_switched_off_by_default_and_token_is_checked_and_encrypted(): void
    {
        $this->actingAs($this->owner)->get('/pos/settings/card-terminals')->assertOk()->assertDontSee('Square Terminal');
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', ['provider' => 'square', 'api_key' => self::TOKEN])->assertSessionHasErrors('provider');
        config(['ra_square.terminal_enabled' => true]);
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', ['provider' => 'square', 'api_key' => 'short'])->assertSessionHasErrors('api_key');
        $this->actingAs($this->cashier)->post('/pos/settings/card-terminals', ['provider' => 'square', 'api_key' => self::TOKEN])->assertForbidden();
        $this->fakeSquare();
        $id = $this->addTerminal();
        $this->assertStringNotContainsString(self::TOKEN, (string) DB::table('ra_card_terminals')->value('encrypted_settings'));
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals/'.$id.'/readers')->assertSessionHas('message', 'Connected to Square. 1 Terminal(s) found.');
        $this->actingAs($this->owner)->get('/pos/settings/card-terminals')->assertOk()->assertDontSee(self::TOKEN);
        config(['ra_square.terminal_enabled' => false]);
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments', ['terminal_id' => $id, 'branch_id' => $this->branch->id, 'amount' => 500])
            ->assertStatus(422)->assertJsonPath('errors.terminal.0', 'Square Terminal is switched off.');
    }

    public function test_payment_counts_only_when_squares_payment_matches_and_completes_the_sale(): void
    {
        config(['ra_square.terminal_enabled' => true]);
        $this->fakeSquare();
        $j = $this->start($this->addTerminal());
        $this->assertSame('square', $j['provider']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v2/terminals/checkouts') && $r['checkout']['amount_money'] === ['amount' => 1500, 'currency' => 'GBP']
            && $r['checkout']['device_options']['device_id'] === 'device:995CS' && strlen((string) $r['idempotency_key']) > 10);
        $this->assertSame('pending', $this->payStatus($j['id']));
        $this->complete(array_key_last($this->checkouts), 1500);
        $this->assertSame('successful', $this->payStatus($j['id']));
        $this->actingAs($this->cashier)->post('/pos/checkout', ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'payment_method' => 'card_recorded', 'terminal_payment_id' => $j['id'], 'items' => [['product_id' => $this->product, 'quantity' => 1]]])
            ->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('ra_terminal_payments')->where('id', $j['id'])->value('ra_sale_id'));
    }

    public function test_wrong_amount_cancelled_on_terminal_and_cancel_at_the_till(): void
    {
        config(['ra_square.terminal_enabled' => true]);
        $this->fakeSquare();
        $t = $this->addTerminal();
        $a = $this->start($t);
        $this->complete(array_key_last($this->checkouts), 100);
        $this->assertSame('failed', $this->payStatus($a['id']));
        $b = $this->start($t);
        $this->checkouts[array_key_last($this->checkouts)] += ['reason' => 'BUYER_CANCELED'];
        $this->checkouts[array_key_last($this->checkouts)]['status'] = 'CANCELED';
        $this->assertSame('failed', $this->payStatus($b['id']));
        $c = $this->start($t);
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments/'.$c['id'].'/cancel')->assertSuccessful();
        $this->assertSame('cancelled', DB::table('ra_terminal_payments')->where('id', $c['id'])->value('status'));
        $this->cancelAllowed = false;
        $d = $this->start($t);
        $this->actingAs($this->cashier)->postJson('/pos/terminal-payments/'.$d['id'].'/cancel')->assertStatus(422);
        $this->assertSame('pending', DB::table('ra_terminal_payments')->where('id', $d['id'])->value('status'));
    }
}
