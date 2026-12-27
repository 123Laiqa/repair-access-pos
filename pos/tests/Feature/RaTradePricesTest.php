<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\{RaTradeBuying, RaTradeInvites, RaTradeSupplierLinks};
use App\Services\Prices\RaTradePrices as T;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Trade prices, for traders (picture of 27 Dec 2026). Made-up shops, levels and prices. */
class RaTradePricesTest extends TestCase
{
    use RefreshDatabase;

    private const U = '/pos/price-lists/trade';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false, 'ra_price_page.shops' => 'all', 'ra_trade_invites.enabled' => true, 'ra_trade_invites.buying' => true]);
    }

    private function shop(string $name, string $mode): object
    {
        $id = (int) RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved', 'business_mode' => $mode])->id;
        DB::table('ra_branches')->insert(['ra_shop_id' => $id, 'name' => 'Main', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $u = fn ($role) => User::query()->forceCreate(['name' => $role, 'email' => "$role-$id@fix.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $id]);
        return (object) ['id' => $id, 'owner' => $u('owner'), 'cashier' => $u('cashier')];
    }

    private function trader(string $name = 'Sample Parts Trader'): object
    {
        $s = $this->shop($name, 'trade'); $now = ['ra_shop_id' => $s->id, 'created_at' => now(), 'updated_at' => now()];
        $type = DB::table('ra_device_types')->insertGetId(['name' => 'Phone'] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId(['device_type_id' => $type, 'name' => 'Apple'] + $now);
        foreach (['iPhone 13', 'iPhone 14'] as $m) $s->m[$m] = DB::table('ra_catalog_devices')->insertGetId(['device_type_id' => $type, 'device_brand_id' => $brand, 'device_type' => 'Phone', 'brand' => 'Apple', 'model' => $m, 'active' => 1] + $now);
        foreach (['Bulk level', 'VIP'] as $l) $s->l[$l] = DB::table('ra_price_lists')->insertGetId(['name' => $l, 'basis' => 'trade', 'adjust_bps' => 0, 'rounding' => 'none', 'active' => 1] + $now);
        $s->p = $this->product($s, 'iPhone 13 Soft OLED', 'iPhone 13');
        return $s;
    }

    private function product(object $s, string $name, ?string $model, string $channel = 'parts', array $more = []): int
    {
        $now = ['ra_shop_id' => $s->id, 'created_at' => now(), 'updated_at' => now()];
        $id = DB::table('ra_products')->insertGetId($more + ['name' => $name, 'sku' => 'S'.crc32($name), 'category' => ucfirst($channel), 'price_pence' => 5900, 'trade_price_pence' => 4500, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => $channel === 'devices' ? 1 : 0, 'is_active' => 1] + $now);
        DB::table('ra_catalog_product_details')->insert(['product_id' => $id, 'channel' => $channel, 'device_id' => $model ? $s->m[$model] : null] + $now);
        return $id;
    }

    private function link(object $t, object $s, ?int $level = null): object
    {
        DB::table('ra_trade_shop_links')->insert(['trader_shop_id' => $t->id, 'ra_shop_id' => $s->id, 'kind' => 'supplier', 'pos_enabled' => 1, 'offer_parts' => 1, 'price_list_id' => $level, 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_trade_shop_links')->where('ra_shop_id', $s->id)->first();
    }

    public function test_each_level_has_its_own_column_and_each_shop_pays_only_its_own(): void
    {
        $t = $this->trader(); $a = $this->shop('Shop On VIP', 'retail'); $b = $this->shop('Shop On Wholesale', 'retail'); $c = $this->shop('Shop With No Level', 'retail');
        foreach ([[$a, $t->l['VIP']], [$b, $t->l['Bulk level']], [$c, null]] as [$s, $l]) $this->link($t, $s, $l);
        $save = fn ($col, $v) => $this->actingAs($t->owner)->postJson(self::U.'/cell', ['product' => $t->p, 'column' => $col, 'value' => $v]);
        $save('l'.$t->l['VIP'], '£33')->assertOk()->assertExactJson(['own' => 3300, 'now' => 3300]); $save('l'.$t->l['Bulk level'], '38.50')->assertExactJson(['own' => 3850, 'now' => 3850]);
        $save('web', '59')->assertExactJson(['own' => 5900, 'now' => 5900]);
        $page = $this->get(self::U)->assertOk()->assertSeeInOrder(['Trade prices', 'Each shop sees only the prices of its own level.', '1 shop has no level yet', 'Bulk level', '1 shop', 'VIP', 'Website', 'Your own customers', 'iPhone 13', 'Soft OLED'])->assertSee('value="£38.50"', false)->assertDontSee('App prices')->getContent();
        $this->assertStringContainsString('aria-label="VIP price, iPhone 13, Soft OLED"', $page);
        $pays = fn ($s) => app(RaTradeBuying::class)::catalogue(DB::table('ra_trade_shop_links')->where('ra_shop_id', $s->id)->first())->pluck('unit_pence')->all();
        $this->assertSame([[3300], [3850], [4500]], [$pays($a), $pays($b), $pays($c)]);
        // What a connected shop opens holds its own price, and no level's name or price of another.
        foreach (['/pos/trade-buying', '/pos/trade-supplier'] as $u) $this->actingAs($a->owner)->get($u)->assertOk()->assertDontSee('Bulk level')->assertDontSee('38.50')->assertDontSee('45.00');
        // Emptied: the level goes back to its rule. The part itself is untouched.
        $save('l'.$t->l['VIP'], '')->assertExactJson(['own' => null, 'now' => 4500]);
        foreach (['0', 'abc', '-4', '12.345'] as $bad) $save('web', $bad)->assertStatus(422);
        $this->assertSame([5900, 4500, 5900], array_map('intval', array_values((array) DB::table('ra_products')->where('id', $t->p)->first(['price_pence', 'trade_price_pence', 'website_price_pence']))));
        // The shop without a level gets one; what it may order stays.
        $pick = fn ($s, $l) => $this->actingAs($t->owner)->postJson(self::U.'/pick', ['shop' => $s, 'level' => $l]);
        $pick($c->id, $t->l['VIP'])->assertOk()->assertExactJson(['left' => 0]);
        $this->assertSame(1, (int) DB::table('ra_trade_shop_links')->where('ra_shop_id', $c->id)->value('offer_parts'));
        $this->assertStringNotContainsString('VIP', DB::table('ra_audit_logs')->where('ra_shop_id', $c->id)->pluck('details')->implode(' '));
        $o = $this->trader('Another Trader'); $pick($c->id, $o->l['VIP'])->assertStatus(422);
        $this->actingAs($o->owner)->postJson(self::U.'/pick', ['shop' => $c->id, 'level' => $o->l['VIP']])->assertStatus(422);
        $this->postJson(self::U.'/cell', ['product' => $t->p, 'column' => 'web', 'value' => '1'])->assertStatus(422);
        $this->postJson(self::U.'/cell', ['product' => $o->p, 'column' => 'l'.$t->l['VIP'], 'value' => '1'])->assertStatus(422);
    }

    public function test_only_a_traders_owner_or_manager_opens_it_and_an_app_shop_only_looks(): void
    {
        $t = $this->trader(); $r = $this->shop('Plain Repair Shop', 'retail');
        $this->actingAs($t->cashier)->get(self::U)->assertNotFound(); $this->actingAs($r->owner)->get(self::U)->assertNotFound();
        config(['ra_spt.shop_ids' => [$t->id]]);
        $this->actingAs($t->owner)->get(self::U)->assertOk()->assertSee('You can look at these prices here.')->assertSee('readonly', false)->assertDontSee('Add a price level')->assertDontSee('data-act="name"', false);
        $n = DB::table('ra_products')->count();
        foreach ([['cell', ['product' => $t->p, 'column' => 'web', 'value' => '9']], ['name', ['product' => $t->p, 'part' => 'New name']], ['add', ['tab' => 'parts', 'model' => $t->m['iPhone 13'], 'part' => 'Battery', 'price' => '9']], ['level', ['name' => 'Gold']], ['pick', ['shop' => $r->id, 'level' => $t->l['VIP']]]] as [$to, $d]) $this->postJson(self::U.'/'.$to, $d)->assertForbidden();
        $this->assertSame([$n, 'iPhone 13 Soft OLED', null], [DB::table('ra_products')->count(), DB::table('ra_products')->where('id', $t->p)->value('name'), DB::table('ra_products')->where('id', $t->p)->value('website_price_pence')]);
    }

    public function test_tabs_filters_names_and_new_rows(): void
    {
        $t = $this->trader(); $this->product($t, 'iPhone 14 Battery', 'iPhone 14'); $this->product($t, 'USB-C Cable 1m', null, 'accessories'); $this->product($t, 'iPhone 14 128GB', 'iPhone 14', 'devices');
        $names = fn (string $tab, array $in = []) => array_map(fn ($r) => $r['model'].'|'.$r['part'], T::page($t->id, $tab, $in)['rows']);
        $this->assertSame([['iPhone 14|Battery', 'iPhone 13|Soft OLED'], ['iPhone 14|128GB'], ['|USB-C Cable 1m']], [$names('parts'), $names('phones'), $names('accessories')]);
        $this->assertSame([['iPhone 13|Soft OLED'], ['iPhone 14|Battery'], []], [$names('parts', ['model' => 'iphone 13']), $names('parts', ['q' => '14 batt']), $names('parts', ['q' => 'cable'])]);
        $this->actingAs($t->owner);
        $this->postJson(self::U.'/name', ['product' => $t->p, 'part' => 'OLED with frame'])->assertOk()->assertExactJson(['name' => 'iPhone 13 OLED with frame']);
        $add = fn ($d) => $this->postJson(self::U.'/add', $d + ['tab' => 'parts', 'model' => $t->m['iPhone 13'], 'part' => 'Back glass', 'price' => '24']);
        $id = $add([])->assertOk()->json('id'); $add([])->assertStatus(422); $add(['part' => 'Port', 'price' => '0'])->assertStatus(422); $add(['part' => 'Port', 'model' => 0])->assertStatus(422);
        $p = DB::table('ra_products')->find($id); $this->assertSame(['iPhone 13 Back glass', 2400, 0, 0], [$p->name, (int) $p->price_pence, (int) $p->publish_website, (int) DB::table('ra_stocks')->where('ra_product_id', $id)->sum('quantity')]);
        $this->postJson(self::U.'/level', ['name' => 'Gold'])->assertOk(); $this->postJson(self::U.'/level', ['name' => 'gold'])->assertStatus(422);
        // Web and app prices are kept apart, with a switch only for a trader who has both.
        $this->get(self::U)->assertDontSee('App prices');
        $this->postJson(self::U.'/level', ['name' => 'App Gold', 'app' => true])->assertOk(); DB::table('ra_products')->where('id', $t->p)->update(['app_price_pence' => 5100]);
        $col = fn (bool $app) => array_column(T::page($t->id, 'parts', $app ? ['prices' => 'app'] : [])['columns'], 'n');
        $this->assertSame([['Bulk level', 'VIP', 'Gold', 'Website'], ['App Gold', 'App']], [$col(false), $col(true)]);
        $this->get(self::U.'?prices=app')->assertOk()->assertSee('App prices')->assertSee('value="£51"', false);
    }

    public function test_a_level_picked_with_the_invite_goes_to_the_new_shop(): void
    {
        $t = $this->trader(); $o = $this->trader('Another Trader'); $this->actingAs($t->owner)->get('/pos/invited-shops')->assertOk()->assertSee('Pick later');
        $try = fn ($l) => app(RaTradeInvites::class)->invite($t->id, $t->owner->id, ['price_list_id' => $l]);
        [$i, $url] = $try($t->l['VIP']); $this->assertSame($t->l['VIP'], (int) $i->price_list_id);
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->assertStringNotContainsString('VIP', $this->get($url)->getContent());
        auth()->logout();
        $done = app(RaTradeInvites::class)->accept($token, ['shop_name' => 'New Shop', 'owner_name' => 'Sam', 'email' => 'new@example.test', 'phone' => '01610000000', 'address' => '1 High St', 'city' => 'Leeds', 'postcode' => 'LS1 1AA', 'password' => 'a-Long-pass-1!', 'password_confirmation' => 'a-Long-pass-1!', 'offer_pence' => (int) $i->offer_monthly_pence, 'accept_terms' => '1']);
        $this->assertSame($t->l['VIP'], (int) DB::table('ra_trade_shop_links')->where('ra_shop_id', $done->ra_shop_id)->value('price_list_id'));
        $this->expectException(\Illuminate\Validation\ValidationException::class); $try($o->l['VIP']);
    }
}
