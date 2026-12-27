<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\Prices\{RaFindAccessories as Find, RaPriceAccessories as A, RaPriceSearch as Search};
use App\Services\Platform\RaWebhooks;
use App\Services\SiteCopy\SiteRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

/** Prices page pictures of 27 Dec 2026: suggested and trade prices for accessories, Find accessories, and a shop's own price search. Made-up shops, websites and prices. */
class RaAccessorySuggestTest extends TestCase
{
    use RefreshDatabase;

    private const U = '/pos/prices/accessories';
    private const TERMS = '<html><body><h1>Terms of sale</h1><p>'."These terms cover what you buy from us. By placing an order you agree to them. You have thirty days to return an item in the condition you got it in, and we refund you within fourteen days. Our repairs have a six month warranty. Our liability is limited to the price you paid. The law of England and Wales applies. If something goes wrong please call us and we will put it right as soon as we can, or give you your money back if we can't.".'</p></body></html>';
    private array $opened = [];

    protected function setUp(): void
    {
        parent::setUp();
        RaWebhooks::$resolver = fn () => ['93.184.216.34'];
    }

    protected function tearDown(): void
    {
        RaWebhooks::$resolver = null;
        parent::tearDown();
    }

    private function shop(string $name, string $mode = 'retail', bool $start = true): object
    {
        config(['ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false, 'ra_price_page.shops' => 'all']);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = (int) RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved', 'business_mode' => $mode])->id;
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $u = fn ($role) => User::query()->forceCreate(['name' => $role, 'email' => "$role-$shop@fix.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Phone'] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'name' => 'Apple'] + $now);
        $m = [];
        foreach (['iPhone 16', 'iPhone 17', 'iPhone 17 Pro'] as $x) $m[$x] = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'device_brand_id' => $brand, 'device_type' => 'Phone', 'brand' => 'Apple', 'model' => $x, 'active' => 1] + $now);
        $owner = $u('owner'); if ($start) A::start($shop, $owner->id);
        return (object) ['id' => $shop, 'owner' => $owner, 'cashier' => $u('cashier'), 'm' => $m, 'brand' => $brand];
    }

    private function item(object $s, string $name, int $pence, ?int $trade = null): int
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $s->id, 'name' => $name, 'sku' => 'S'.crc32($name.$s->id), 'category' => 'Accessories', 'price_pence' => $pence, 'trade_price_pence' => $trade, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'publish_website' => 1] + $now);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $s->id, 'product_id' => $id, 'channel' => 'accessories'] + $now);
        return $id;
    }

    private function market(string $item, string $model, array $p, string $brand = 'iphone'): void
    {
        DB::table('ra_market_accessory_prices')->insert(['item_key' => $item, 'brand_key' => $model ? $brand : '', 'model_key' => $model, 'low_pence' => $p[0], 'medium_pence' => $p[1], 'high_pence' => $p[2], 'created_at' => now(), 'updated_at' => now()]);
    }

    private function cat(object $s, string $name): int
    {
        foreach (A::categories($s->id) as $c) { if ($c['n'] === $name) return $c['id']; foreach ($c['subs'] as $id => $n) if ($n === $name) return $id; }
        $this->fail("No category $name");
    }

    private function page(object $s, string $cat, string $more = ''): array
    {
        return $this->actingAs($s->owner)->getJson(self::U.'?cat='.$this->cat($s, $cat).$more)->assertOk()->json();
    }

    public function test_suggestions_stand_beside_their_own_kind_and_model_and_a_missing_one_stays_missing(): void
    {
        $s = $this->shop('Sample Suggest Shop', 'retail', false);
        $bank = $this->item($s, 'Power Bank 10000mAh', 2400); $this->item($s, 'Power Bank 20000mAh', 3400); A::start($s->id, $s->owner->id);
        $this->market('silicone case', 'iphone 17', [1500, 2000, 2800]); $this->market('cable usb-c', '', [600, 1000, 1500]); $this->market('power bank 10,000 mah', '', [1800, 2500, 3800]);
        $j = $this->page($s, 'Cases and covers', '&view=suggested');
        $sil = $this->cat($s, 'Silicone case');
        $this->assertSame(["c$sil|{$s->m['iPhone 17']}" => [1500, 2000, 2800]], $j['m']);
        $this->assertSame([$this->cat($s, 'Cable') => 1000], collect($this->page($s, 'Chargers')['m'])->mapWithKeys(fn ($p, $k) => [(int) substr($k, 1) => $p[1]])->all());
        $this->assertSame([$bank => [1800, 2500, 3800]], $this->page($s, 'Power banks')['m']);
        // The choice of view is remembered, and the page itself opens.
        $this->actingAs($s->owner)->get(self::U.'?view=suggested')->assertOk()->assertCookie('ra_prices_view', 'suggested')->assertSee('Find accessories')->assertSee('Suggested prices');
        $this->assertSame([true, true, true, true, false], collect($j['cats'])->whereIn('n', ['Cases and covers', 'Screen protectors', 'Chargers', 'Headphones', 'Speakers'])->pluck('common')->all());
    }

    public function test_filling_empty_prices_waits_for_go_live_and_keeps_what_is_there(): void
    {
        $s = $this->shop('Sample Fill Shop', 'retail', false); $o = $this->shop('Other Fill Shop');
        $mine = $this->item($s, 'iPhone 16 Silicone Case', 1700); A::start($s->id, $s->owner->id);
        foreach (['iphone 16', 'iphone 17'] as $m) $this->market('silicone case', $m, [1500, 2000, 2800]);
        $send = ['level' => 'medium', 'cat' => $this->cat($s, 'Cases and covers'), 'brand' => $s->brand];
        $this->actingAs($s->owner)->postJson(self::U.'/fill', $send + ['go' => false])->assertOk()->assertExactJson(['count' => 1]);
        $this->assertSame(0, DB::table('ra_price_changes')->count());
        $this->postJson(self::U.'/fill', $send + ['go' => true])->assertExactJson(['count' => 1]);
        $this->postJson(self::U.'/fill', $send + ['go' => true])->assertExactJson(['count' => 0]);
        $this->assertSame([1, 1, 1700], [DB::table('ra_price_changes')->where('ra_shop_id', $s->id)->where('price_pence', 2000)->count(), DB::table('ra_products')->where('ra_shop_id', $s->id)->count(), (int) DB::table('ra_products')->where('id', $mine)->value('price_pence')]);
        $this->actingAs($s->cashier)->postJson(self::U.'/fill', $send + ['go' => true])->assertNotFound();
        $this->actingAs($o->owner)->postJson(self::U.'/fill', $send + ['go' => true])->assertStatus(422);
    }

    public function test_trade_prices_are_for_the_shops_eyes_and_an_invited_shop_sees_only_its_own_trader(): void
    {
        config(['ra_trade_invites.enabled' => true, 'ra_trade_invites.buying' => true]);
        $s = $this->shop('Sample Buying Shop'); $a = $this->shop('First Trader', 'trade'); $b = $this->shop('Second Trader', 'trade');
        foreach ([[$a, 400], [$b, 300]] as [$t, $p]) { $this->item($t, 'iPhone 17 Silicone Case', 1200, $p); DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $t->id, 'ra_shop_id' => $s->id, 'kind' => 'supplier', 'pos_enabled' => true, 'offer_accessories' => true, 'created_at' => now(), 'updated_at' => now()]); }
        $j = $this->page($s, 'Cases and covers', '&view=suggested'); $k = 'c'.$this->cat($s, 'Silicone case').'|'.$s->m['iPhone 17'];
        $this->assertSame(["t$a->id" => [400, false], "t$b->id" => [300, false]], $j['trade']['prices'][$k]);
        // The trader who set this shop up sells accessories: from then on nothing of the other one is sent.
        DB::table('ra_trade_shop_links')->where('trader_shop_id', $a->id)->update(['kind' => 'invited']);
        $j = $this->page($s, 'Cases and covers', '&view=suggested');
        $this->assertSame([true, ["t$a->id" => [400, false]]], [$j['trade']['one'], $j['trade']['prices'][$k]]); $this->assertStringNotContainsString('Second Trader', json_encode($j));
        $this->assertCount(1, $j['trade']['prices']);
        $this->assertSame([], $this->page($s, 'Cases and covers', '&view=table')['trade']['sellers']);
        $this->assertSame([], $this->page($this->shop('Not Linked Shop'), 'Cases and covers', '&view=suggested')['trade']['sellers']);
    }

    public function test_find_accessories_ticks_and_unticks_without_deleting_anything(): void
    {
        $s = $this->shop('Sample Find Shop', 'retail', false); $o = $this->shop('Other Find Shop');
        $case = $this->item($s, 'iPhone 17 Silicone Case', 1800); A::start($s->id, $s->owner->id);
        $before = DB::table('ra_products')->where('id', $case)->first();
        $this->actingAs($s->owner)->get(self::U.'/find?model='.$s->m['iPhone 17'])->assertOk()->assertSee('Find accessories')->assertSee('Back to prices');
        $k = 'Cases and covers|Silicone case|'; $bank = 'Power banks||Power bank 10,000 mAh'; $m = ['brand' => $s->brand, 'model' => $s->m['iPhone 17']];
        $on = fn () => collect(Find::page($s->id, \App\Services\RepairPrices\RaRepairPriceSheet::models($s->id)->where('id', $s->m['iPhone 17'])->values()))->pluck('on', 'k');
        $this->assertSame([true, false], [$on()[$k], $on()[$bank]]);
        $this->postJson(self::U.'/find', ['on' => [$bank], 'off' => [$k]] + $m)->assertOk()->assertJson(['hidden' => 1]);
        $this->assertSame([false, true], [$on()[$k], $on()[$bank]]);
        // Hiding waits for Go live; the product, its price and its place are all still there.
        $this->assertEquals($before, DB::table('ra_products')->where('id', $case)->first());
        $this->assertSame([1, 0], [(int) DB::table('ra_price_changes')->where('ra_shop_id', $s->id)->value('hidden'), DB::table('ra_price_changes')->where('ra_shop_id', '!=', $s->id)->count()]);
        $rows = collect($this->page($s, 'Cases and covers')['rows'])->pluck('off', 'k');
        $this->assertSame([$this->cat($s, 'Silicone case')], $rows[$s->m['iPhone 17']]); $this->assertSame([], $rows[$s->m['iPhone 16']]);
        $list = $this->page($s, 'Power banks'); $this->assertSame('Power bank 10,000 mAh', collect($list['items'])->first()['r']);
        $this->postJson(self::U.'/find', ['on' => [$k], 'off' => []] + $m)->assertOk()->assertJson(['shown' => 1]);
        $this->assertSame([], collect($this->page($s, 'Cases and covers')['rows'])->pluck('off', 'k')[$s->m['iPhone 17']]);
        // Only the plug that fits the chosen phone is offered.
        $this->assertSame(['USB-C', 'Lightning', 'USB-C', 'USB-C', 'Lightning', null], array_map(fn ($m) => Find::plugOf((object) ['model' => $m]), ['iPhone 17', 'iPhone 14 Pro', 'iPhone Air', 'iPhone 16e', 'iPhone SE (2022)', 'Galaxy S24']));
        $this->assertStringNotContainsString('Lightning', $on()->keys()->implode(' '));
        $this->postJson(self::U.'/find', ['on' => ['Made up|thing|'], 'off' => []])->assertStatus(422);
        $this->actingAs($o->owner)->postJson(self::U.'/find', ['on' => [$k], 'off' => []] + $m)->assertStatus(422);
        $this->actingAs($s->cashier)->get(self::U.'/find')->assertNotFound();
    }

    private function websites(array $sites): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($r) use ($sites) {
            $this->assertSame('GET', $r->method()); $h = parse_url($r->url(), PHP_URL_HOST); $p = parse_url($r->url(), PHP_URL_PATH) ?: '/'; $this->opened[] = $h.$p;
            $b = $sites[$h][$p] ?? null;
            return $b === null ? Http::response('no', 404) : (is_int($b) ? Http::response('x', $b) : Http::response($b, 200));
        });
    }

    public function test_eva_answers_from_a_websites_own_rules_and_says_so_when_she_cannot_tell(): void
    {
        $home = '<a href="/our-terms">Terms and conditions</a>';
        $this->websites([
            'good.example' => ['/' => $home, '/our-terms' => self::TERMS, '/robots.txt' => "User-agent: *\nDisallow: /basket"],
            'robots.example' => ['/' => $home, '/our-terms' => self::TERMS, '/robots.txt' => "User-agent: *\nDisallow: /"],
            'words.example' => ['/' => $home, '/our-terms' => str_replace('Our repairs', 'You must not copy or reproduce any part of this website. Our repairs', self::TERMS)],
            'scrape.example' => ['/' => $home, '/our-terms' => str_replace('Our repairs', 'Automated tools, robots and scraping are not welcome. Our repairs', self::TERMS)],
            'silent.example' => ['/' => '<p>Hello</p>'], 'broken.example' => ['/' => $home, '/our-terms' => self::TERMS, '/robots.txt' => 503], 'gone.example' => [],
        ]);
        $s = $this->shop('Sample Asking Shop'); $this->actingAs($s->owner);
        $ask = fn ($w) => $this->postJson('/pos/prices/search/repairs/ask', ['website' => $w])->assertOk()->json();
        $this->assertSame(['ok' => true, 'host' => 'good.example', 'say' => Search::SAY['yes']], $ask('https://www.Good.example/prices?x=1'));
        foreach (['robots.example' => 'no', 'words.example' => 'no', 'scrape.example' => 'no', 'silent.example' => 'unsure', 'broken.example' => 'unsure', 'gone.example' => 'closed'] as $h => $a) $this->assertSame([false, Search::SAY[$a]], [($x = $ask($h))['ok'], $x['say']], $h);
        $this->assertSame(Search::SAY['not'], $ask('localhost')['say']);
        $this->assertNotContains('robots.example/', $this->opened);
        // Only a website she said yes to can be started, and only by the shop that asked.
        $save = fn ($w) => $this->postJson('/pos/prices/search/repairs', ['sites' => $w, 'every' => 'month', 'fill' => false]);
        $save(['words.example'])->assertStatus(422); $save(['good.example'])->assertOk()->assertJson(['on' => true, 'reads' => false]);
        $this->assertSame(0, DB::table('ra_price_searches')->where('tab', '!=', 'repairs')->count());
        $o = $this->shop('Another Asking Shop'); $this->actingAs($o->owner); $save(['good.example'])->assertStatus(422);
        $this->actingAs($s->cashier); $save(['good.example'])->assertNotFound();
        \App\Services\RaCommercialSettings::save(['price_search_max_sites' => 1], $s->owner->id);
        $this->actingAs($s->owner); $save(['good.example', 'words.example'])->assertStatus(422);
        // Switched off for shops: nothing is due, so nothing is read.
        $this->assertNull(Search::due());
        $n = count($this->opened); $this->artisan('ra:own-price-search')->assertSuccessful(); $this->assertCount($n, $this->opened);
    }

    public function test_robots_rules_name_us_first_and_the_longest_rule_wins(): void
    {
        $r = SiteRules::parse("User-agent: *\nDisallow: /\n\nUser-agent: RepairAccess\nDisallow: /shop\nAllow: /shop/prices\n");
        $this->assertSame([true, false, true], [SiteRules::allowed($r, '/x'), SiteRules::allowed($r, '/shop/x'), SiteRules::allowed($r, '/shop/prices')]);
        $this->assertFalse(SiteRules::allowed(SiteRules::parse("User-agent: a\nUser-agent: *\nDisallow: /*.pdf$"), '/x.pdf'));
        $this->assertTrue(SiteRules::allowed(SiteRules::parse("User-agent: *\nDisallow:"), '/x'));
    }

    public function test_a_timed_check_fills_the_average_as_waiting_prices_only_and_replaces_our_words(): void
    {
        $page = fn (int $case, int $screen) => ['/' => '<a href="/our-terms">Terms</a><a href="/prices">Prices</a><a href="/private/x">x</a>', '/our-terms' => self::TERMS, '/robots.txt' => "User-agent: *\nDisallow: /private",
            '/prices' => '<script type="application/ld+json">'.json_encode(['@type' => 'Product', 'name' => 'iPhone 17 Silicone Case', 'sku' => 'A', 'offers' => ['price' => (string) $case, 'priceCurrency' => 'GBP']]).'</script><script type="application/ld+json">'.json_encode(['@type' => 'Product', 'name' => 'iPhone 17 Battery Replacement', 'sku' => 'B', 'offers' => ['price' => (string) $screen, 'priceCurrency' => 'GBP']]).'</script>'];
        $this->websites(['one.example' => $page(14, 60), 'two.example' => $page(20, 80)]);
        $s = $this->shop('Sample Timed Shop'); $o = $this->shop('Sample Quiet Shop'); $this->actingAs($s->owner);
        $this->market('silicone case', 'iphone 17', [1100, 1200, 1300]);
        foreach (['accessories', 'repairs'] as $tab) {
            foreach (['one.example', 'two.example'] as $h) $this->assertTrue($this->postJson("/pos/prices/search/$tab/ask", ['website' => $h])->json('ok'));
            $this->postJson("/pos/prices/search/$tab", ['sites' => ['one.example', 'two.example'], 'every' => 'week', 'fill' => $tab === 'accessories'])->assertOk();
        }
        $sil = 'c'.$this->cat($s, 'Silicone case').'|'.$s->m['iPhone 17'];
        // Not read yet: our own prices still show, with our own words.
        $j = $this->page($s, 'Cases and covers'); $this->assertSame([1100, 1200, 1300], $j['m'][$sil]); $this->assertNull($j['search']['shown']);
        config(['ra_price_page.own_search.shops' => (string) $s->id]);
        while ($d = Search::due()) $this->assertSame(2, Search::run($d)['sites']);
        $j = $this->page($s, 'Cases and covers'); $this->assertSame([$sil => [1400, 1700, 2000]], $j['m']); $this->assertSame('week', $j['search']['shown']);
        $this->assertNotContains('one.example/private/x', $this->opened);
        // The average waits. No product was made, and nothing is live.
        $this->assertSame([1700, 0, 0], [(int) DB::table('ra_price_changes')->where('ra_shop_id', $s->id)->where('tab', 'accessories')->value('price_pence'), DB::table('ra_products')->where('ra_shop_id', $s->id)->count(), DB::table('ra_price_changes')->where('ra_shop_id', $s->id)->where('tab', 'repairs')->count()]);
        $r = $this->getJson('/pos/prices?model='.$s->m['iPhone 17'])->assertOk()->json();
        $this->assertSame([6000, 7000, 8000], collect($r['rows'][0]['rows'][0]['cells'])->firstWhere('k', 'battery')['m']);
        $this->assertSame([1100, 1200, 1300], $this->page($o, 'Cases and covers')['m']['c'.$this->cat($o, 'Silicone case').'|'.$o->m['iPhone 17']]);
        // Back to ours.
        $this->actingAs($s->owner)->postJson('/pos/prices/search/accessories/stop')->assertOk();
        $this->assertSame([1100, 1200, 1300], $this->page($s, 'Cases and covers')['m'][$sil]);
        $this->assertSame([1200, 1200, 1200], Search::three([1200, 1200, 9900]));
    }
}
