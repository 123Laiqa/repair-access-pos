<?php

namespace Tests\Feature;

use App\Http\Controllers\StorefrontAccountController;
use App\Models\User;
use App\Services\RaAccessoriesTheme;
use App\Services\RaStorefrontThemes;
use App\Services\RaThemeStore;
use App\Services\StorefrontRequests;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Accessories theme (18 Dec 2026): pricing mode per shop and theme (public / trade_only) enforced by the server,
 * the Accessories design in the Theme Store, website promo codes. Synthetic shops and sample data only.
 */
class RaAccessoriesThemeTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://pos-origin.phonelabsburnley.co.uk';
    private const HOST_A = 'www.accessories-a.example';
    private const HOST_B = 'www.accessories-b.example';
    private string $secret = 'test-secret-0123456789abcdef0123456789abcdef';
    private int $shopA; private int $branchA; private int $shopB; private int $branchB;
    private int $caseA; private int $cableA; private int $caseB; private int $listA; private int $account;
    private User $ownerA; private User $managerA; private User $cashierA; private User $ownerB;

    protected function setUp(): void
    {
        parent::setUp();
        RaFrontendSites::forgetInstalled();
        Mail::fake();
        $now = ['created_at' => now(), 'updated_at' => now()];
        [$this->shopA, $this->branchA] = $this->shop('Sample Accessories A', 'sample-acc-a', self::HOST_A);
        [$this->shopB, $this->branchB] = $this->shop('Sample Accessories B', 'sample-acc-b', self::HOST_B);
        $this->caseA = $this->accessory($this->shopA, $this->branchA, 'CASE-A', 'Sample clear case', 1200, ['trade_price_pence' => 600, 'category' => 'Cases']);
        $this->cableA = $this->accessory($this->shopA, $this->branchA, 'CABLE-A', 'Sample USB-C cable', 1000, ['website_price_pence' => 800, 'category' => 'Cables']);
        $this->caseB = $this->accessory($this->shopB, $this->branchB, 'CASE-B', 'Other shop case', 1500, ['category' => 'Cases']);
        $this->listA = DB::table('ra_price_lists')->insertGetId(['ra_shop_id' => $this->shopA, 'name' => 'Trade A', 'basis' => 'trade', 'adjust_bps' => 0, 'rounding' => 'none', 'active' => true] + $now);
        $this->account = DB::table('ra_storefront_accounts')->insertGetId(['ra_shop_id' => $this->shopA, 'email' => 'buyer@example.test', 'verified_at' => now()]);
        $mk = fn ($role, $shop) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $role.$shop.'@acc.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->ownerA = $mk('owner', $this->shopA);
        $this->managerA = $mk('manager', $this->shopA);
        $this->cashierA = $mk('cashier', $this->shopA);
        $this->ownerB = $mk('owner', $this->shopB);
        config(['ra_storefront_themes.path' => resource_path('storefront-themes')]);
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        parent::tearDown();
    }

    private function shop(string $name, string $slug, string $host): array
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => $name, 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved'] + $now);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => $name.' High St', 'is_active' => 1] + $now);
        DB::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => $slug.'-site', 'ra_shop_id' => $shop, 'default_branch_id' => $branch,
            'secret' => Crypt::encryptString($this->secret), 'status' => 'active', 'storefront_enabled' => true, 'assets_version' => 1] + $now);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $shop, 'domain' => StorefrontTenant::normalise($host), 'default_branch_id' => $branch] + $now);
        return [$shop, $branch];
    }

    private function accessory(int $shop, int $branch, string $sku, string $name, int $price, array $extra = []): int
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $id = DB::table('ra_products')->insertGetId($extra + ['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $name, 'price_pence' => $price, 'cost_pence' => 100,
            'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => true] + $now);
        $cat = DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('channel', 'accessories')->value('id')
            ?? DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Accessories', 'channel' => 'accessories', 'active' => true] + $now);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'category_id' => $cat, 'channel' => 'accessories'] + $now);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id, 'quantity' => 20] + $now);
        return $id;
    }

    private function flags(bool $on = true): void
    {
        config(['ra_accessories_theme.enabled' => $on, 'ra_trade_website.enabled' => true, 'ra_trade_website.accounts_enabled' => true,
            'ra_storefront_themes.enabled' => true, 'ra_storefront_themes.publish_enabled' => true]);
    }

    /** The shop publishes the Accessories design on its own website. */
    private function publish(int $shop, string $slug = 'accessories'): void
    {
        DB::table('ra_shop_themes')->updateOrInsert(['ra_shop_id' => $shop], ['draft_theme' => $slug, 'draft_version' => '1.0.0', 'published_theme' => $slug,
            'published_version' => '1.0.0', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function tradeOnly(int $shop): void
    {
        DB::table('ra_theme_pricing_modes')->updateOrInsert(['ra_shop_id' => $shop, 'theme_slug' => 'accessories'], ['mode' => 'trade_only', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function approve(int $account, int $shop, int $list): void
    {
        DB::table('ra_trade_buyer_accounts')->insert(['ra_shop_id' => $shop, 'storefront_account_id' => $account, 'status' => 'approved', 'company_name' => 'Sample Traders Ltd',
            'contact_name' => 'Sam Sample', 'price_list_id' => $list, 'pay_on_account' => true, 'min_order_pence' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function signed(string $method, string $uri, string $host): array
    {
        $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, $host, $method, $uri, '203.0.113.9'), $this->secret);
        return ['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9'];
    }

    private function catalogue(string $host = self::HOST_A, ?int $account = null): array
    {
        $req = $account ? $this->withSession([StorefrontAccountController::ACCOUNT => $account]) : $this;
        $res = $req->withHeaders($this->signed('GET', '/shop-catalogue.php', $host))->get(self::ORIGIN.'/shop-catalogue.php');
        $this->flushHeaders();
        $this->app['url']->forceRootUrl(config('app.url'));
        $res->assertOk();
        return $res->json();
    }

    /** A website POST through the signed bridge, as the shop's own address sends it. */
    private function sitePost(string $path, array $body, string $host = self::HOST_A, ?int $account = null)
    {
        $req = $account ? $this->withSession([StorefrontAccountController::ACCOUNT => $account]) : $this;
        $res = $req->withHeaders($this->signed('POST', $path, $host) + ['Origin' => 'https://'.$host])->postJson(self::ORIGIN.$path, $body);
        $this->flushHeaders();
        $this->app['url']->forceRootUrl(config('app.url'));
        return $res;
    }

    private function item(array $body, int $product): array
    {
        return collect($body['items'])->firstWhere('id', 'stock-'.$product) ?? [];
    }

    // ---------- flag off ----------

    public function test_flag_off_changes_nothing(): void
    {
        $this->flags(false);
        $this->publish($this->shopA);
        $this->tradeOnly($this->shopA);
        $this->assertArrayNotHasKey('accessories', collect(RaStorefrontThemes::gallery())->keyBy('slug')->all(), 'The design is not listed while the flag is off.');
        $body = $this->catalogue();
        $this->assertArrayNotHasKey('pricing', $body);
        $this->assertArrayNotHasKey('websiteAccessories', $body['shop']);
        $this->assertEquals(12, $this->item($body, $this->caseA)['price']);
        $this->assertArrayNotHasKey('wasPrice', $this->item($body, $this->cableA));
        $this->assertSame('public', RaAccessoriesTheme::effectiveMode($this->shopA, self::HOST_A));
        $this->actingAs($this->ownerA)->get('/pos/website/accessories-theme')->assertNotFound();
        $this->actingAs($this->ownerA)->post('/pos/website/accessories-theme/mode', ['theme' => 'accessories', 'mode' => 'trade_only'])->assertNotFound();
        auth()->logout();
        $this->sitePost('/storefront/account/promo', ['code' => 'X', 'items' => [['id' => 'stock-'.$this->caseA, 'qty' => 1]]])->assertNotFound();
    }

    // ---------- theme listing ----------

    public function test_accessories_theme_is_listed_as_a_standard_design_with_both_price_setups(): void
    {
        $this->flags();
        $t = collect(RaStorefrontThemes::gallery())->keyBy('slug')['accessories'] ?? null;
        $this->assertNotNull($t);
        $this->assertSame(['ready', 'trade', ['public', 'trade_only']], [$t['status'], $t['category'], $t['pricing_modes']]);
        $this->assertSame('standard', RaThemeStore::tier($t));
        $this->assertSame(['accessories'], array_keys(RaAccessoriesTheme::pricedThemes()), 'Only designs with the built-in setup offer trade prices.');

        $html = RaStorefrontThemes::template($t);
        $this->assertNotNull($html);
        foreach (['__RA_NONCE__', '__RA_COPY_JSON__', '__RA_TITLE_HTML__', "'/shop-catalogue.php'", "'/shop-request.php'", "api('trade/order'", "api('promo'", 'View prices'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertDoesNotMatchRegularExpression('/phone ?labs|burnley|data:image\/|<iframe|https?:\/\/(?!www\.w3\.org)/i', $html);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+="/', $html, 'Inline handlers are blocked by the storefront CSP.');
        $this->assertStringNotContainsString('innerHTML', $html, 'Shop values are written as text only.');
        $this->assertSame(1, substr_count($html, '<script'));

        // Published, the shop's own site serves it with the shop's settings and no merchant leftovers.
        $this->publish($this->shopA);
        $res = $this->withHeaders($this->signed('GET', '/index.html', self::HOST_A))->get(self::ORIGIN.'/index.html');
        $res->assertOk()->assertSee('<title>Sample Accessories A</title>', false)->assertSee('websiteAccessories', false)->assertDontSee('__RA_');
    }

    // ---------- price hiding ----------

    public function test_public_mode_shows_prices_and_was_prices(): void
    {
        $this->flags();
        $this->publish($this->shopA);
        $body = $this->catalogue();
        $this->assertSame(['mode' => 'public'], $body['pricing']);
        $this->assertEquals(12, $this->item($body, $this->caseA)['price']);
        $this->assertEquals(8, $this->item($body, $this->cableA)['price']);
        $this->assertEquals(10, $this->item($body, $this->cableA)['wasPrice'], 'In-store price shown as the was-price when the website price is lower.');
        $this->assertSame('public', $body['shop']['websiteAccessories']['pricingMode']);
    }

    public function test_trade_only_hides_prices_from_visitors_and_signed_in_non_trade_accounts(): void
    {
        $this->flags();
        $this->publish($this->shopA);
        $this->tradeOnly($this->shopA);
        foreach ([null, $this->account] as $who) {
            $body = $this->catalogue(self::HOST_A, $who);
            $this->assertSame(['mode' => 'trade_only', 'trade' => false], $body['pricing']);
            foreach ([$this->caseA, $this->cableA] as $p) {
                $item = $this->item($body, $p);
                $this->assertNotEmpty($item, 'Every product is still listed.');
                $this->assertArrayNotHasKey('price', $item);
                $this->assertArrayNotHasKey('trade', $item);
                $this->assertTrue($item['priceLocked']);
            }
            $json = json_encode($body['items']);
            $this->assertStringNotContainsString('"price"', $json);
            $this->assertStringNotContainsString('wasPrice', $json);
            $this->assertSame('trade_only', $body['shop']['websiteAccessories']['pricingMode']);
        }
        // A pending application is not enough.
        DB::table('ra_trade_buyer_accounts')->insert(['ra_shop_id' => $this->shopA, 'storefront_account_id' => $this->account, 'status' => 'pending',
            'company_name' => 'Pending Ltd', 'contact_name' => 'P', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertArrayNotHasKey('price', $this->item($this->catalogue(self::HOST_A, $this->account), $this->caseA));
    }

    public function test_trade_only_gives_approved_trade_accounts_their_trade_prices_ex_vat(): void
    {
        $this->flags();
        $this->publish($this->shopA);
        $this->tradeOnly($this->shopA);
        $this->approve($this->account, $this->shopA, $this->listA);
        $body = $this->catalogue(self::HOST_A, $this->account);
        $this->assertSame(['mode' => 'trade_only', 'trade' => true, 'pricesExVat' => true, 'minOrderExVat' => 0, 'payOnAccount' => true], $body['pricing']);
        $case = $this->item($body, $this->caseA);
        $this->assertArrayNotHasKey('price', $case, 'Retail prices never go out in trade-only mode.');
        $this->assertEquals(5, $case['trade']['unitExVat'], 'Trade price £6.00 incl. VAT is £5.00 ex VAT.');
        $this->assertArrayNotHasKey('priceLocked', $case);
        // The existing pay-on-account order still works for accessories.
        $this->sitePost('/storefront/account/trade/order', ['items' => [['id' => 'stock-'.$this->caseA, 'quantity' => 3]]], self::HOST_A, $this->account)
            ->assertCreated()->assertJsonPath('order.subtotalExVat', 15);
    }

    public function test_trade_only_is_per_shop_and_per_theme(): void
    {
        $this->flags();
        $this->publish($this->shopA);
        $this->publish($this->shopB);
        $this->tradeOnly($this->shopA);
        $this->approve($this->account, $this->shopA, $this->listA);
        // Shop B (public) keeps its prices, and shop A's approved account means nothing on shop B's website.
        $b = $this->catalogue(self::HOST_B, $this->account);
        $this->assertSame(['mode' => 'public'], $b['pricing']);
        $this->assertEquals(15, $this->item($b, $this->caseB)['price']);
        $this->assertEmpty($this->item($b, $this->caseA), 'No other shop\'s products.');
        // Shop B set to trade only: the shop A account is not a trade account there.
        $this->tradeOnly($this->shopB);
        $b = $this->catalogue(self::HOST_B, $this->account);
        $this->assertSame(['mode' => 'trade_only', 'trade' => false], $b['pricing']);
        $this->assertTrue($this->item($b, $this->caseB)['priceLocked']);
        // The setting belongs to the design: shop A on a design without the setup shows prices again.
        $this->publish($this->shopA, 'classic-retail');
        $this->assertSame('public', RaAccessoriesTheme::effectiveMode($this->shopA, self::HOST_A));
        $this->assertEquals(12, $this->item($this->catalogue(), $this->caseA)['price']);
    }

    public function test_trade_only_refuses_retail_orders_and_promo_checks_at_the_server(): void
    {
        $this->flags();
        $this->publish($this->shopA);
        $this->tradeOnly($this->shopA);
        $payload = ['key' => (string) Str::uuid(), 'type' => 'buy', 'method' => 'store', 'name' => 'Sam Sample', 'email' => 'sam@example.test', 'phone' => '07000000000',
            'terms' => true, 'items' => [['id' => 'stock-'.$this->caseA, 'qty' => 1, 'price' => 1200]], 'total' => 1200];
        $this->sitePost('/shop-request.php', $payload)->assertUnprocessable()->assertJsonPath('error', 'Prices on this website are for trade accounts. Sign in with an approved trade account to order.');
        $this->assertSame(0, DB::table('ra_storefront_requests')->count());
        $this->sitePost('/storefront/account/promo', ['code' => 'TEN', 'items' => [['id' => 'stock-'.$this->caseA, 'qty' => 1]]])->assertUnprocessable()
            ->assertJsonPath('errors.request.0', 'Prices on this website are for trade accounts. Sign in with an approved trade account to order.');
        $this->assertSame(20, (int) DB::table('ra_stocks')->where('ra_product_id', $this->caseA)->value('quantity'));
    }

    // ---------- POS setting ----------

    public function test_owner_or_manager_sets_the_mode_for_their_own_shop_only(): void
    {
        $this->flags();
        $this->actingAs($this->cashierA)->get('/pos/website/accessories-theme')->assertForbidden();
        $this->actingAs($this->cashierA)->post('/pos/website/accessories-theme/mode', ['theme' => 'accessories', 'mode' => 'trade_only'])->assertForbidden();
        $this->actingAs($this->managerA)->get('/pos/website/accessories-theme')->assertOk()->assertSee('Trade prices (sign up to view prices and order)');
        $this->actingAs($this->managerA)->post('/pos/website/accessories-theme/mode', ['theme' => 'classic-retail', 'mode' => 'trade_only'])->assertSessionHasErrors('theme');
        $this->actingAs($this->managerA)->post('/pos/website/accessories-theme/mode', ['theme' => 'accessories', 'mode' => 'trade_only'])->assertRedirect();
        $this->assertSame('trade_only', RaAccessoriesTheme::mode($this->shopA, 'accessories'));
        $this->assertSame('public', RaAccessoriesTheme::mode($this->shopB, 'accessories'), 'Another shop keeps the default.');
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'accessories_theme.pricing_mode')->where('ra_shop_id', $this->shopA)->exists());

        config(['ra_trade_website.accounts_enabled' => false]);
        $this->actingAs($this->ownerB)->post('/pos/website/accessories-theme/mode', ['theme' => 'accessories', 'mode' => 'trade_only'])->assertSessionHasErrors('mode');
        $this->assertSame('public', RaAccessoriesTheme::mode($this->shopB, 'accessories'));
    }

    // ---------- promo codes ----------

    private function code(int $shop, string $code, array $extra = []): int
    {
        return DB::table('ra_promo_codes')->insertGetId($extra + ['ra_shop_id' => $shop, 'code' => $code, 'kind' => 'percent', 'value' => 10, 'min_spend_pence' => 0,
            'active' => true, 'website' => true, 'created_by' => 1, 'uses' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function quoteError(int $shop, string $code, array $lines): ?string
    {
        try {
            RaAccessoriesTheme::promoQuote($shop, $code, $lines);
            return null;
        } catch (ValidationException $e) {
            return $e->errors()['promo_code'][0] ?? 'other';
        }
    }

    public function test_promo_code_validation(): void
    {
        $this->flags();
        $line = [['product_id' => $this->caseA, 'qty' => 2, 'unit_pence' => 1200]];
        $this->code($this->shopA, 'TEN');
        $this->code($this->shopA, 'TILLONLY', ['website' => false]);
        $this->code($this->shopA, 'PAUSED', ['active' => false]);
        $this->code($this->shopA, 'OLD', ['ends_on' => now()->subDays(2)->toDateString()]);
        $this->code($this->shopA, 'SOON', ['starts_on' => now()->addDays(2)->toDateString()]);
        $this->code($this->shopA, 'BIGSPEND', ['min_spend_pence' => 5000]);
        $this->code($this->shopA, 'USEDUP', ['max_uses' => 1, 'uses' => 1]);
        $this->code($this->shopA, 'CABLES', ['category' => 'Cables']);
        $this->code($this->shopA, 'POUND', ['kind' => 'amount', 'value' => 150]);
        $this->code($this->shopB, 'OTHERSHOP');

        $q = RaAccessoriesTheme::promoQuote($this->shopA, ' ten ', $line);
        $this->assertSame([2400, 240, [$this->caseA => 1080]], [$q['before'], $q['discount'], $q['units']]);
        $this->assertSame(300, RaAccessoriesTheme::promoQuote($this->shopA, 'POUND', $line)['discount'], '£1.50 off each item.');
        $this->assertSame('That promo code is not valid.', $this->quoteError($this->shopA, 'TILLONLY', $line), 'Till-only codes do not work online.');
        $this->assertSame('That promo code is not valid.', $this->quoteError($this->shopA, 'PAUSED', $line));
        $this->assertSame('That promo code is not valid.', $this->quoteError($this->shopA, 'OTHERSHOP', $line), 'Another shop\'s code.');
        $this->assertSame('That promo code is not valid.', $this->quoteError($this->shopA, 'NOPE', $line));
        $this->assertSame('That promo code has ended.', $this->quoteError($this->shopA, 'OLD', $line));
        $this->assertSame('That promo code has not started yet.', $this->quoteError($this->shopA, 'SOON', $line));
        $this->assertSame('That promo code needs a spend of £50.00.', $this->quoteError($this->shopA, 'BIGSPEND', $line));
        $this->assertSame('That promo code has been used up.', $this->quoteError($this->shopA, 'USEDUP', $line));
        $this->assertSame('That promo code does not apply to anything in this basket.', $this->quoteError($this->shopA, 'CABLES', $line));

        // Website basket check: prices come from the server, never from the browser.
        $this->sitePost('/storefront/account/promo', ['code' => 'TEN', 'items' => [['id' => 'stock-'.$this->caseA, 'qty' => 2]]])
            ->assertOk()->assertJson(['code' => 'TEN', 'subtotal' => 24, 'discount' => 2.4, 'total' => 21.6]);
        $this->sitePost('/storefront/account/promo', ['code' => 'TEN', 'items' => [['id' => 'stock-'.$this->caseB, 'qty' => 1]]])
            ->assertUnprocessable();
        $this->sitePost('/storefront/account/promo', ['code' => 'TEN', 'items' => [['id' => 'stock-'.$this->caseB, 'qty' => 1]]], self::HOST_B)
            ->assertUnprocessable()->assertJsonPath('errors.promo_code.0', 'That promo code is not valid.');
    }

    public function test_promo_code_is_applied_again_on_the_server_when_the_order_is_placed(): void
    {
        $this->flags();
        $id = $this->code($this->shopA, 'TEN', ['max_uses' => 1]);
        StorefrontTenant::use($this->shopA, $this->branchA);
        $order = fn (int $total, array $extra = []) => StorefrontRequests::submit($extra + ['key' => (string) Str::uuid(), 'type' => 'buy', 'method' => 'store', 'name' => 'Sam Sample',
            'email' => 'sam@example.test', 'phone' => '07000000000', 'terms' => true, 'items' => [['id' => 'stock-'.$this->caseA, 'qty' => 2, 'price' => 1200]],
            'total' => $total, 'promo_code' => 'TEN']);
        try {
            $order(2400);
            $this->fail('The undiscounted total must be refused.');
        } catch (ValidationException $e) {
            $this->assertSame('The total has changed. Please review the current price.', $e->errors()['request'][0]);
        }
        $this->assertSame(0, (int) DB::table('ra_promo_codes')->where('id', $id)->value('uses'), 'A refused order uses nothing.');
        $receipt = $order(2160);
        $this->assertSame(2160, $receipt['total']);
        $row = DB::table('ra_storefront_requests')->where('reference', $receipt['ref'])->first();
        $details = json_decode($row->details, true);
        $this->assertSame(['code' => 'TEN', 'promo_id' => $id, 'before_pence' => 2400, 'discount_pence' => 240], $details['promo']);
        $this->assertSame([1080, 1200], [$details['items'][0]['unit_pence'], $details['items'][0]['list_unit_pence']], 'Stored lines add up to the total for collection.');
        $this->assertSame(1, (int) DB::table('ra_promo_codes')->where('id', $id)->value('uses'));
        try {
            $order(2160);
            $this->fail('A used-up code must be refused.');
        } catch (ValidationException $e) {
            $this->assertSame('That promo code has been used up.', $e->errors()['promo_code'][0]);
        }

        // Flag off: the field is not read at all and the order is the normal one.
        config(['ra_accessories_theme.enabled' => false]);
        $plain = $order(2400);
        $this->assertSame(2400, $plain['total']);
    }

    public function test_pos_manages_website_codes_for_its_own_shop(): void
    {
        $this->flags();
        $this->actingAs($this->managerA)->post('/pos/website/accessories-theme/promos', ['code' => 'web5', 'kind' => 'percent', 'value' => 5])->assertRedirect();
        $row = DB::table('ra_promo_codes')->where('code', 'WEB5')->first();
        $this->assertSame([$this->shopA, 1], [(int) $row->ra_shop_id, (int) $row->website]);
        $this->actingAs($this->managerA)->post("/pos/website/accessories-theme/promos/{$row->id}/website", ['website' => 0])->assertRedirect();
        $this->assertSame(0, (int) DB::table('ra_promo_codes')->where('id', $row->id)->value('website'));
        $this->actingAs($this->ownerB)->post("/pos/website/accessories-theme/promos/{$row->id}/website", ['website' => 1])->assertNotFound();
        $this->assertSame(0, (int) DB::table('ra_promo_codes')->where('id', $row->id)->value('website'));
        $this->actingAs($this->managerA)->post('/pos/website/accessories-theme/settings', ['top_message' => 'Order before 3pm', 'free_delivery_from' => '50', 'promo_banner' => 'Cases sale', 'promo_banner_code' => 'WEB5'])
            ->assertSessionHasErrors('promo_banner_code');
        $this->actingAs($this->managerA)->post('/pos/website/accessories-theme/settings', ['top_message' => 'Order before 3pm', 'free_delivery_from' => '50', 'promo_banner' => 'Cases sale'])
            ->assertRedirect();
        $s = RaAccessoriesTheme::publicSettings($this->shopA, self::HOST_A);
        $this->assertSame(['Order before 3pm', 50, 'Cases sale', false], [$s['topMessage'], $s['freeDeliveryFrom'], $s['promoBanner'], $s['promoCodes']]);
    }
}
