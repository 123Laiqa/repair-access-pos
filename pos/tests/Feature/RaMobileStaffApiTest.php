<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaPrivacyLock;
use App\Services\RaTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** 0110 staff mobile API foundation: sign-in with two-step, context switcher, revocation. Synthetic data only. */
class RaMobileStaffApiTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
    private RaShop $shop; private RaBranch $front; private RaBranch $back; private RaBranch $store;
    private User $owner; private User $cashier; private User $tech; private User $noMfa;
    private int $step = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_mobile_staff.enabled' => true]);
        $this->shop = RaShop::create(['name' => 'Mobile Shop', 'slug' => 'mobile-shop', 'contact_email' => 'm@example.test', 'status' => 'approved']);
        $this->front = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Front', 'is_active' => true]);
        $this->back = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Back', 'is_active' => true]);
        $this->store = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Store', 'is_active' => true]);
        DB::table('ra_branches')->where('id', $this->store->id)->update(['is_warehouse' => true]);
        $this->owner = $this->user('m-owner@example.test', 'owner');
        $this->cashier = $this->user('m-cash@example.test', 'cashier', [$this->front]);
        $this->tech = $this->user('m-tech@example.test', 'technician', [$this->front, $this->back]);
        $this->noMfa = $this->user('m-nomfa@example.test', 'cashier', [$this->front], false);
    }

    private function user(string $email, string $role, array $branches = [], bool $mfa = true): User
    {
        $u = User::create(['name' => strtok($email, '@'), 'email' => $email, 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
        if ($mfa) $u->forceFill(['mfa_secret' => self::SECRET, 'mfa_enabled_at' => now(), 'mfa_recovery_codes' => [hash('sha256', 'ABCDE-12345')]])->save();
        foreach ($branches as $b) DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $b->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function code(): string
    {
        // Each sign-in in a test uses the next 30-second window, so a code is never reused.
        $this->travel(31)->seconds();
        $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = '';
        foreach (str_split(self::SECRET) as $c) $bits .= str_pad(decbin(strpos($alpha, $c)), 5, '0', STR_PAD_LEFT);
        $key = implode('', array_map(fn ($b) => chr(bindec($b)), str_split($bits, 8)));
        $h = hash_hmac('sha1', pack('J', intdiv(now()->timestamp, 30)), $key, true);
        $o = ord($h[19]) & 15;
        return str_pad((string) (((ord($h[$o]) & 0x7f) << 24 | ord($h[$o + 1]) << 16 | ord($h[$o + 2]) << 8 | ord($h[$o + 3])) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function signIn(User $u, string $platform = 'ios'): string
    {
        $challenge = $this->postJson('/api/v1/staff/auth/login', ['email' => $u->email, 'password' => 'test-password-123456', 'device_name' => 'Test phone', 'platform' => $platform])
            ->assertOk()->assertJsonPath('mfa_required', true)->json('challenge_token');
        return $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $challenge, 'code' => $this->code()])->assertOk()->json('token');
    }

    private function api(string $token)
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_off_unless_enabled(): void
    {
        config(['ra_mobile_staff.enabled' => false]);
        $this->postJson('/api/v1/staff/auth/login', ['email' => 'x@example.test', 'password' => 'x', 'device_name' => 'p', 'platform' => 'ios'])->assertNotFound();
    }

    public function test_sign_in_needs_password_and_two_step_for_every_role(): void
    {
        $this->postJson('/api/v1/staff/auth/login', ['email' => $this->cashier->email, 'password' => 'wrong-password', 'device_name' => 'p', 'platform' => 'ios'])
            ->assertStatus(401)->assertJsonPath('error', 'invalid_credentials');
        $this->postJson('/api/v1/staff/auth/login', ['email' => $this->noMfa->email, 'password' => 'test-password-123456', 'device_name' => 'p', 'platform' => 'android'])
            ->assertStatus(403)->assertJsonPath('error', 'mfa_setup_required');
        $challenge = $this->postJson('/api/v1/staff/auth/login', ['email' => $this->cashier->email, 'password' => 'test-password-123456', 'device_name' => 'Counter phone', 'platform' => 'android'])->json('challenge_token');
        foreach (range(1, 5) as $_) $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $challenge, 'code' => '000000'])->assertStatus(422);
        // After five wrong codes the challenge is dead, even with the right code.
        $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $challenge, 'code' => $this->code()])->assertStatus(401);
        $this->assertSame(0, DB::table('ra_mobile_sessions')->count());
        // A recovery code works once.
        $c2 = $this->postJson('/api/v1/staff/auth/login', ['email' => $this->cashier->email, 'password' => 'test-password-123456', 'device_name' => 'Counter phone', 'platform' => 'android'])->json('challenge_token');
        $token = $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $c2, 'code' => 'abcde-12345'])->assertOk()->json('token');
        $this->assertMatchesRegularExpression('/^ramob_[A-Za-z0-9_-]{48}$/', $token);
        $this->assertSame(hash('sha256', $token), DB::table('ra_mobile_sessions')->value('token_hash'));
        $c3 = $this->postJson('/api/v1/staff/auth/login', ['email' => $this->cashier->email, 'password' => 'test-password-123456', 'device_name' => 'x', 'platform' => 'ios'])->json('challenge_token');
        $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $c3, 'code' => 'ABCDE-12345'])->assertStatus(422);
    }

    public function test_a_code_used_once_cannot_sign_in_again(): void
    {
        $code = $this->code();
        $c1 = $this->postJson('/api/v1/staff/auth/login', ['email' => $this->tech->email, 'password' => 'test-password-123456', 'device_name' => 'a', 'platform' => 'ios'])->json('challenge_token');
        $c2 = $this->postJson('/api/v1/staff/auth/login', ['email' => $this->tech->email, 'password' => 'test-password-123456', 'device_name' => 'b', 'platform' => 'ios'])->json('challenge_token');
        $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $c1, 'code' => $code])->assertOk();
        $this->postJson('/api/v1/staff/auth/mfa', ['challenge_token' => $c2, 'code' => $code])->assertStatus(422);
    }

    public function test_trade_credit_lookup_only_when_the_shop_uses_it(): void
    {
        $cash = $this->signIn($this->cashier, 'android');
        $this->api($cash)->getJson('/api/v1/staff/credit-accounts')->assertNotFound();
        config(['ra_trade_credit.enabled' => true]);
        DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $this->shop->id, 'feature' => 'trade-credit'], ['enabled' => true]);
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Sample Trade Ltd', 'phone' => '07000000009', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_credit_accounts')->insert(['ra_shop_id' => $this->shop->id, 'ra_customer_id' => $c, 'enabled' => true, 'terms_days' => 30, 'limit_pence' => 10000,
            'block_when_overdue' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->api($cash)->getJson('/api/v1/staff/credit-accounts?q=sample')->assertOk()
            ->assertJsonPath('accounts.0.name', 'Sample Trade Ltd')->assertJsonPath('accounts.0.credit_left_pence', 10000)->assertJsonPath('accounts.0.can_sell', true);
    }

    public function test_push_tokens_and_alerts_go_to_owners_and_managers_once(): void
    {
        $owner = $this->signIn($this->owner);
        $cash = $this->signIn($this->cashier, 'android');
        $tok = fn ($n) => 'ExponentPushToken['.str_repeat($n, 22).']';
        $this->api($owner)->postJson('/api/v1/staff/push-token', ['token' => $tok('a')])->assertNotFound();
        config(['ra_mobile_staff.push' => true]);
        // Switched on but no Expo project ID in Super Admin yet: still off, and the app is told nothing.
        $this->api($owner)->postJson('/api/v1/staff/push-token', ['token' => $tok('a')])->assertNotFound();
        $this->api($owner)->getJson('/api/v1/staff/context')->assertJsonPath('app.push_project_id', null)->assertJsonPath('app.printing', false);
        config(['ra_mobile_staff.printing' => true]);
        $this->api($owner)->getJson('/api/v1/staff/context')->assertJsonPath('app.printing', true);
        \App\Services\RaPlatformAccounts::save('expo', ['project_id' => 'A1B2C3D4-0000-4000-8000-00000000abcd', 'access_token' => 'expo-'.str_repeat('k', 30)], $this->owner->id);
        $this->api($owner)->getJson('/api/v1/staff/context')->assertJsonPath('app.push_project_id', 'a1b2c3d4-0000-4000-8000-00000000abcd');
        $this->api($owner)->postJson('/api/v1/staff/push-token', ['token' => 'not-a-token'])->assertStatus(422);
        $this->api($owner)->postJson('/api/v1/staff/push-token', ['token' => $tok('a')])->assertOk()->assertJsonPath('alerts', true);
        $this->api($cash)->postJson('/api/v1/staff/push-token', ['token' => $tok('b')])->assertOk()->assertJsonPath('alerts', false);
        $cust = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Push Sample', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_repairs')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->front->id, 'ra_customer_id' => $cust, 'device_brand' => 'Apple', 'device_model' => 'iPhone 12',
            'fault' => 'Screen', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Http::fake(['exp.host/*' => \Illuminate\Support\Facades\Http::response(['data' => [['status' => 'ok']]])]);
        $this->assertSame(1, \App\Services\RaMobilePush::run());
        $this->assertSame(0, \App\Services\RaMobilePush::run());   // each event once
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => count($req->data()) === 1 && $req->data()[0]['to'] === $tok('a') && $req->data()[0]['title'] === 'New repair'
            && $req->data()[0]['channelId'] === 'shop-alerts' && $req->hasHeader('Authorization', 'Bearer expo-'.str_repeat('k', 30)));

        // Eva's alerts: the phone reads and changes the person's own choices; a reminder goes to that person only, silent when they want it silent.
        $this->api($cash)->getJson('/api/v1/staff/alerts')->assertNotFound();
        config(['ra_eva_reminders.shops' => (string) $this->shop->id]);
        $this->api($cash)->getJson('/api/v1/staff/alerts')->assertOk()->assertJsonPath('alerts', true)->assertJsonCount(1, 'topics')->assertJsonPath('waiting', []);
        $this->api($owner)->getJson('/api/v1/staff/alerts')->assertJsonFragment(['key' => 'repair', 'name' => 'New repairs', 'on' => true]);
        $this->api($cash)->postJson('/api/v1/staff/alerts', ['sound' => false])->assertOk()->assertJsonPath('sound', false);
        $this->api($cash)->postJson('/api/v1/staff/reminders', ['do' => 'add', 'what' => 'Lock the back door', 'minutes' => 5])->assertOk()->assertJsonPath('reminders.0.what', 'Lock the back door');
        $this->api($owner)->getJson('/api/v1/staff/alerts')->assertJsonPath('reminders', []);
        $this->travel(6)->minutes(); $this->assertSame(1, \App\Services\AgentPro\EvaReminders::run(false)); $this->assertSame(1, \App\Services\RaMobilePush::run());
        \Illuminate\Support\Facades\Http::assertSent(fn ($req) => count($req->data()) === 1 && $req->data()[0]['to'] === $tok('b') && $req->data()[0]['body'] === 'Lock the back door' && $req->data()[0]['sound'] === null && $req->data()[0]['channelId'] === 'shop-alerts-quiet');
        // New repairs switched off by the owner: nothing is sent.
        $this->api($owner)->postJson('/api/v1/staff/alerts', ['topics' => ['repair' => false]])->assertOk(); $n = count(\Illuminate\Support\Facades\Http::recorded());
        DB::table('ra_repairs')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->front->id, 'ra_customer_id' => $cust, 'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'fault' => 'Screen', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        \App\Services\RaMobilePush::run(); $this->assertCount($n, \Illuminate\Support\Facades\Http::recorded());
        config(['ra_mobile_staff.push' => false]);
        $this->assertSame(0, \App\Services\RaMobilePush::run());
    }

    public function test_offline_cash_sales_sync_once_and_photos_are_for_managers(): void
    {
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'OFF-1', 'name' => 'Sample Case', 'price_pence' => 1000, 'cost_pence' => 400,
            'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->front->id, 'ra_product_id' => $p, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $cash = $this->signIn($this->cashier, 'android');
        $sale = ['id' => (string) \Illuminate\Support\Str::uuid(), 'taken_at' => now()->subHour()->toIso8601String(), 'tendered' => '20.00', 'items' => [['product_id' => $p, 'quantity' => 2]]];
        $this->api($cash)->postJson('/api/v1/staff/sales', $sale)->assertNotFound();
        config(['ra_mobile_staff.offline_sales' => true]);
        $id = $this->api($cash)->postJson('/api/v1/staff/sales', $sale)->assertCreated()->json('sale_id');
        $this->assertSame($id, $this->api($cash)->postJson('/api/v1/staff/sales', $sale)->assertCreated()->json('sale_id'));   // resend: same sale
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(['cash', 2000], [DB::table('ra_sales')->value('payment_method'), (int) DB::table('ra_sales')->value('total_pence')]);
        $this->assertSame(3, (int) DB::table('ra_stocks')->where('ra_product_id', $p)->value('quantity'));
        $this->api($cash)->postJson('/api/v1/staff/sales', ['taken_at' => now()->subDays(5)->toIso8601String(), 'id' => (string) \Illuminate\Support\Str::uuid()] + $sale)->assertStatus(422);
        $this->api($cash)->postJson('/api/v1/staff/sales', ['items' => [['product_id' => $p, 'quantity' => 99]], 'id' => (string) \Illuminate\Support\Str::uuid()] + $sale)->assertStatus(422);
        $this->api($cash)->post('/api/v1/staff/stock/'.$p.'/photo', [])->assertForbidden();
    }

    public function test_context_follows_role_branch_and_features(): void
    {
        $owner = $this->signIn($this->owner);
        $ctx = $this->api($owner)->getJson('/api/v1/staff/context')->assertOk()->json();
        $this->assertSame(['Back', 'Front', 'Store'], array_column($ctx['branches'], 'name'));
        $this->assertTrue($ctx['needs_branch_choice']);
        $this->assertSame([], $ctx['tiles']);
        $ctx = $this->api($owner)->postJson('/api/v1/staff/context/branch', ['branch_id' => $this->store->id])->assertOk()->json();
        $this->assertSame('warehouse', $ctx['home']);
        $ctx = $this->api($owner)->postJson('/api/v1/staff/context/branch', ['branch_id' => $this->front->id])->assertOk()->json();
        $this->assertSame('overview', $ctx['home']);
        $this->assertContains('sales_today', $ctx['tiles']);

        $cash = $this->signIn($this->cashier, 'android');
        $ctx = $this->api($cash)->getJson('/api/v1/staff/context')->assertOk()->json();
        $this->assertSame([(int) $this->front->id], array_column($ctx['branches'], 'id'));
        $this->assertSame((int) $this->front->id, $ctx['active_branch_id']); // only one branch: chosen for them
        $this->assertSame('counter', $ctx['home']);
        $this->assertNotContains('sales_today', $ctx['tiles']);
        $this->api($cash)->postJson('/api/v1/staff/context/branch', ['branch_id' => $this->back->id])->assertForbidden();

        $tech = $this->signIn($this->tech);
        $ctx = $this->api($tech)->postJson('/api/v1/staff/context/branch', ['branch_id' => $this->back->id])->assertOk()->json();
        $this->assertSame('jobs', $ctx['home']);
        $this->api($tech)->postJson('/api/v1/staff/context/branch', ['branch_id' => $this->store->id])->assertForbidden();
    }

    public function test_phone_card_payments_are_checked_with_stripe_before_the_sale(): void
    {
        $key = 'rk_test_'.str_repeat('m', 20);
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => 'CARD-1', 'name' => 'Sample Charger', 'price_pence' => 1250, 'cost_pence' => 400,
            'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->front->id, 'ra_product_id' => $p, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
        config(['ra_stripe_terminal.enabled' => true]);
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', ['provider' => 'stripe', 'name' => 'Phones', 'api_key' => $key, 'location_id' => 'bad'])
            ->assertSessionHasErrors('location_id');
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', ['provider' => 'stripe', 'name' => 'Phones', 'api_key' => $key, 'terminal_id' => 'tmr_counter1', 'location_id' => 'tml_front123'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/pos/settings/card-terminals', ['provider' => 'stripe', 'name' => 'Back only', 'api_key' => $key, 'ra_branch_id' => $this->back->id, 'location_id' => 'tml_back1234'])
            ->assertSessionHasNoErrors();
        [$t, $backOnly] = DB::table('ra_card_terminals')->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->app['auth']->forgetGuards();
        $cash = $this->signIn($this->cashier);
        // Off: switch not on yet.
        $this->api($cash)->getJson('/api/v1/staff/card/setup')->assertNotFound();
        $this->assertFalse($this->api($cash)->getJson('/api/v1/staff/context')->json('app.card_payments'));
        config(['ra_mobile_staff.card_payments' => true]);
        $this->assertTrue($this->api($cash)->getJson('/api/v1/staff/context')->json('app.card_payments'));
        $this->assertSame([['id' => $t, 'name' => 'Phones', 'location_id' => 'tml_front123', 'test_mode' => true]], $this->api($cash)->getJson('/api/v1/staff/card/setup')->assertOk()->json('terminals'));

        $state = ['status' => 'requires_payment_method'];
        \Illuminate\Support\Facades\Http::fake(function ($req) use (&$state) {
            $u = $req->url();
            if (str_contains($u, '/v1/terminal/connection_tokens')) return \Illuminate\Support\Facades\Http::response(['secret' => 'pst_test_sample']);
            if (str_ends_with($u, '/v1/payment_intents') && $req->method() === 'POST') return \Illuminate\Support\Facades\Http::response(['id' => 'pi_phone1', 'client_secret' => 'pi_phone1_secret_x']);
            if (str_contains($u, '/cancel_action')) return \Illuminate\Support\Facades\Http::response(['error' => 'should not be called'], 500);
            if (str_contains($u, '/v1/payment_intents/pi_phone1')) return \Illuminate\Support\Facades\Http::response($state + ['amount_received' => 2500, 'currency' => 'gbp']);
            return \Illuminate\Support\Facades\Http::response([], 404);
        });
        $this->assertSame(['secret' => 'pst_test_sample', 'location_id' => 'tml_front123'], $this->api($cash)->postJson('/api/v1/staff/card/token', ['terminal_id' => $t])->assertOk()->json());
        $this->api($cash)->postJson('/api/v1/staff/card/token', ['terminal_id' => $backOnly])->assertStatus(422);
        $pay = $this->api($cash)->postJson('/api/v1/staff/card/payments', ['terminal_id' => $t, 'amount' => 2500])->assertCreated()->json();
        $this->assertSame('pi_phone1_secret_x', $pay['client_secret']);
        $sale = ['id' => (string) \Illuminate\Support\Str::uuid(), 'payment_id' => $pay['id'], 'items' => [['product_id' => $p, 'quantity' => 2]]];
        // The phone cannot claim it is paid: Stripe has not taken it yet.
        $this->api($cash)->postJson('/api/v1/staff/card/sales', $sale)->assertStatus(422)->assertJsonPath('error', 'not_paid');
        $this->assertSame(0, DB::table('ra_sales')->count());
        $state = ['status' => 'succeeded'];
        $this->api($cash)->getJson('/api/v1/staff/card/payments/'.$pay['id'])->assertOk()->assertJsonPath('status', 'successful');
        // The basket must match the amount taken.
        $this->api($cash)->postJson('/api/v1/staff/card/sales', ['items' => [['product_id' => $p, 'quantity' => 1]], 'id' => (string) \Illuminate\Support\Str::uuid()] + $sale)->assertStatus(422);
        $id = $this->api($cash)->postJson('/api/v1/staff/card/sales', $sale)->assertCreated()->json('sale_id');
        $this->assertSame([$id, 'card_recorded', 2500], [(int) DB::table('ra_terminal_payments')->value('ra_sale_id'), DB::table('ra_sales')->value('payment_method'), (int) DB::table('ra_sales')->value('total_pence')]);
        // The same payment cannot pay for a second sale.
        $this->api($cash)->postJson('/api/v1/staff/card/sales', ['id' => (string) \Illuminate\Support\Str::uuid()] + $sale)->assertStatus(422);
        $this->assertSame(1, DB::table('ra_sales')->count());

        // Cancelling a phone payment never touches the counter reader.
        $state = ['status' => 'requires_payment_method'];
        \Illuminate\Support\Facades\Http::fake(function ($req) {
            $u = $req->url();
            if (str_contains($u, '/cancel_action')) return \Illuminate\Support\Facades\Http::response(['error' => 'should not be called'], 500);
            if (str_ends_with($u, '/v1/payment_intents') && $req->method() === 'POST') return \Illuminate\Support\Facades\Http::response(['id' => 'pi_phone2', 'client_secret' => 'pi_phone2_secret_x']);
            if (str_contains($u, '/pi_phone2/cancel')) return \Illuminate\Support\Facades\Http::response(['status' => 'canceled']);
            return \Illuminate\Support\Facades\Http::response(['status' => 'requires_payment_method']);
        });
        $second = $this->api($cash)->postJson('/api/v1/staff/card/payments', ['terminal_id' => $t, 'amount' => 900])->assertCreated()->json('id');
        $this->api($cash)->postJson('/api/v1/staff/card/payments/'.$second.'/cancel')->assertOk()->assertJsonPath('status', 'cancelled');
        \Illuminate\Support\Facades\Http::assertNotSent(fn ($req) => str_contains($req->url(), '/cancel_action'));
        // Another branch's phone cannot see this branch's payments.
        $this->travel(61)->seconds();   // past the sign-in rate limit
        $this->app['auth']->forgetGuards();
        $tech = $this->signIn($this->tech);
        $this->api($tech)->postJson('/api/v1/staff/context/branch', ['branch_id' => $this->back->id])->assertOk();
        $this->api($tech)->getJson('/api/v1/staff/card/payments/'.$second)->assertNotFound();
        $this->assertSame([$backOnly, $t], array_column($this->api($tech)->getJson('/api/v1/staff/card/setup')->json('terminals'), 'id'));
    }

    public function test_account_changes_end_every_phone_session(): void
    {
        $t1 = $this->signIn($this->cashier);
        $t2 = $this->signIn($this->tech);
        $t3 = $this->signIn($this->owner);
        $this->cashier->forceFill(['password' => Hash::make('a-new-password-123456')])->save();
        $this->api($t1)->getJson('/api/v1/staff/context')->assertStatus(401);
        $this->assertSame('account_changed', DB::table('ra_mobile_sessions')->where('user_id', $this->cashier->id)->value('revoke_reason'));
        $this->tech->forceFill(['ra_role' => 'cashier'])->save();
        $this->api($t2)->getJson('/api/v1/staff/context')->assertStatus(401);
        $this->owner->forceFill(['mfa_secret' => null, 'mfa_enabled_at' => null])->save();
        $this->api($t3)->getJson('/api/v1/staff/context')->assertStatus(401);
    }

    public function test_idle_and_absolute_expiry(): void
    {
        $t = $this->signIn($this->cashier);
        $this->travel(15)->days();
        $this->api($t)->getJson('/api/v1/staff/context')->assertStatus(401);
        $this->assertSame('expired', DB::table('ra_mobile_sessions')->value('revoke_reason'));
    }

    public function test_privacy_lock_blocks_phones(): void
    {
        $t = $this->signIn($this->cashier);
        DB::table('ra_shop_locks')->insert(['ra_shop_id' => $this->shop->id, 'active_shop_id' => $this->shop->id, 'status' => 'locked', 'website_offline' => false, 'locked_by' => $this->owner->id, 'locked_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        RaPrivacyLock::flush();
        $this->api($t)->getJson('/api/v1/staff/context')->assertStatus(423);
    }

    public function test_people_sign_out_their_own_phones_and_the_owner_any_in_the_shop(): void
    {
        $cash = $this->signIn($this->cashier);
        $tech = $this->signIn($this->tech);
        $techSession = (int) DB::table('ra_mobile_sessions')->where('user_id', $this->tech->id)->value('id');
        // A cashier cannot sign out someone else's phone, from the app or the web.
        $this->api($cash)->postJson('/api/v1/staff/sessions/'.$techSession.'/revoke')->assertNotFound();
        $this->app['auth']->forgetGuards(); $this->flushHeaders();
        $this->actingAs($this->cashier)->post('/account/phones/'.$techSession.'/sign-out')->assertNotFound();
        $this->actingAs($this->cashier)->get('/account/phones')->assertOk()->assertSee('Test phone')->assertDontSee('m-tech');
        $this->actingAs($this->owner)->get('/account/phones')->assertOk()->assertSee('m-tech')->assertSee('m-cash');
        $this->actingAs($this->owner)->post('/account/phones/'.$techSession.'/sign-out')->assertRedirect();
        $this->api($tech)->getJson('/api/v1/staff/context')->assertStatus(401);
        // Sign out from the app itself.
        $this->api($cash)->postJson('/api/v1/staff/auth/logout')->assertOk();
        $this->api($cash)->getJson('/api/v1/staff/context')->assertStatus(401);
        $this->assertSame(2, DB::table('ra_audit_logs')->where('action', 'mobile.session_revoked')->count());
    }

    public function test_another_shops_owner_cannot_see_or_end_these_sessions(): void
    {
        $this->signIn($this->cashier);
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-m', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $otherOwner = User::create(['name' => 'Other Owner', 'email' => 'other-m@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $id = (int) DB::table('ra_mobile_sessions')->value('id');
        $this->actingAs($otherOwner)->get('/account/phones')->assertOk()->assertDontSee('m-cash');
        $this->actingAs($otherOwner)->post('/account/phones/'.$id.'/sign-out')->assertNotFound();
        $this->assertNull(DB::table('ra_mobile_sessions')->value('revoked_at'));
    }
}
