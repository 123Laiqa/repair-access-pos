<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\Prices\{RaPriceGrades as Grades, RaPricePage as Page};
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use App\Services\StorefrontCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** One price page (26 Dec 2026): typed prices wait, then go live on the till and the website together. Made-up data only. */
class RaPricePageTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $name, bool $on = true): array
    {
        config(['ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = (int) RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved'])->id;
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $u = fn ($role) => User::query()->forceCreate(['name' => $role, 'email' => "$role-$shop@fix.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Phone'] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'name' => 'Apple'] + $now);
        $m = [];
        foreach (['iPhone 13', 'iPhone 12', 'iPhone 14', 'iPhone 15', 'iPhone 16'] as $x) $m[$x] = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'device_brand_id' => $brand, 'device_type' => 'Phone', 'brand' => 'Apple', 'model' => $x, 'active' => 1] + $now);
        if ($on) config(['ra_price_page.shops' => preg_replace('/^0?,/', '', config('ra_price_page.shops').','.$shop)]);
        return [(object) ['id' => $shop, 'owner' => $u('owner'), 'manager' => $u('manager'), 'cashier' => $u('cashier'), 'm' => $m, 'brand' => $brand, 'type' => $type, 'branch' => $branch], $m];
    }

    private function cell($u, string $tab, array $d, int $status = 200)
    {
        return $this->actingAs($u)->postJson("/pos/prices/$tab/cell", $d)->assertStatus($status);
    }

    private function live($u, string $tab): array
    {
        $after = 0; $done = 0; $failed = []; $start = true;
        do {
            $j = $this->actingAs($u)->postJson("/pos/prices/$tab/live", ['after' => $after, 'start' => $start])->assertOk()->json();
            $after = $j['after']; $done += $j['done']; $failed = [...$failed, ...$j['failed']]; $start = false;
        } while ($j['left']);
        return [$done, $failed];
    }

    private function key(int $shop, string $tab, string $label): string
    {
        foreach (Page::columns($shop, $tab) as $k => $c) if ($c['label'] === $label) return $k;
        $this->fail("No column $label");
    }

    public function test_a_typed_repair_price_waits_and_then_reaches_the_till_and_the_website_together(): void
    {
        [$s, $m] = $this->shop('Sample Page Shop');
        $page = $this->actingAs($s->manager)->get('/pos/prices')->assertOk()->assertSee('Customers buy from you')->assertSee('Customers sell to you');
        $this->assertStringContainsString('iPhone 13', $page->getContent());
        $at = ['d' => $m['iPhone 13'], 'r' => 'Battery'];
        $this->cell($s->manager, 'repairs', $at + ['price' => '£59'])->assertJson(['waiting' => 1, 'cell' => ['p' => 5900, 'ch' => true]]);
        $this->assertSame(0, DB::table('ra_repair_services')->count());
        // Emptying the box takes the change back.
        $this->cell($s->manager, 'repairs', $at + ['price' => ''])->assertJson(['waiting' => 0]);
        $this->cell($s->manager, 'repairs', $at + ['price' => '59.50']);
        $this->cell($s->owner, 'repairs', ['d' => $m['iPhone 12'], 'r' => 'Water damage', 'quote' => true])->assertJson(['cell' => ['p' => null, 'q' => true]]);
        $this->cell($s->owner, 'repairs', ['d' => $m['iPhone 12'], 'r' => 'Battery', 'price' => '49']);
        $this->cell($s->owner, 'repairs', ['d' => $m['iPhone 12'], 'r' => 'Battery', 'hidden' => true])->assertJson(['cell' => ['p' => 4900, 'h' => true], 'waiting' => 3]);
        $this->actingAs($s->owner)->get('/pos/prices/repairs/check')->assertOk()->assertSee('Put Repairs live')->assertSee('You hid this price');
        $this->assertSame([3, []], $this->live($s->owner, 'repairs'));
        $r = DB::table('ra_repair_services')->where('ra_shop_id', $s->id)->get()->keyBy(fn ($x) => $x->device_id.$x->repair_name);
        $this->assertSame([5950, 1, 0], [(int) $r[$m['iPhone 13'].'Battery']->price_pence, (int) $r[$m['iPhone 13'].'Battery']->publish_website, (int) $r[$m['iPhone 13'].'Battery']->ask_quote]);
        $this->assertSame([4900, 0], [(int) $r[$m['iPhone 12'].'Battery']->price_pence, (int) $r[$m['iPhone 12'].'Battery']->publish_website]);
        $this->assertSame(1, (int) $r[$m['iPhone 12'].'Water damage']->ask_quote);
        $this->assertSame(0, Page::waiting($s->id)['repairs']);
        // Same as live = nothing waits; a wrong price is refused; undo clears.
        $this->cell($s->owner, 'repairs', $at + ['price' => '59.50'])->assertJson(['waiting' => 0]);
        foreach (['abc', '0', '-4', '20000'] as $bad) $this->cell($s->owner, 'repairs', $at + ['price' => $bad], 422);
        $this->cell($s->owner, 'repairs', $at + ['price' => '70'])->assertJson(['waiting' => 1]);
        $this->actingAs($s->owner)->post('/pos/prices/repairs/undo')->assertRedirect();
        $this->assertSame([0, 5950], [Page::waiting($s->id)['repairs'], (int) DB::table('ra_repair_services')->where('id', $r[$m['iPhone 13'].'Battery']->id)->value('price_pence')]);
    }

    public function test_a_repair_said_slightly_differently_keeps_the_shops_own_name(): void
    {
        [$s, $m] = $this->shop('Sample Names Shop'); [$o] = $this->shop('Other Names Shop');
        $this->cell($s->owner, 'repairs', ['d' => $m['iPhone 13'], 'r' => 'Budget screen', 'price' => '95']); // still a draft
        $this->cell($o->owner, 'repairs', ['d' => $o->m['iPhone 13'], 'r' => 'Rear lens', 'price' => '20']);
        foreach (['budget display' => 'Budget screen', 'the Budget Screens repair' => 'Budget screen', 'Screen budget' => 'Budget screen', 'Original screen' => 'Original screen', 'Budget' => 'Budget', 'back lens' => 'back lens', 'price' => 'price'] as $said => $name) $this->assertSame($name, Page::knownRepair($s->id, $said));
        $n = fn ($add) => array_column($this->actingAs($s->owner)->getJson('/pos/prices/repairs?model='.$m['iPhone 14'].'&add[]='.urlencode($add))->assertOk()->json('columns'), 'n');
        $this->assertContains('Budget screen', $n('budget display')); $this->assertNotContains('budget display', $n('budget display')); $this->assertContains('Water damage', $n('Water damage'));
    }

    public function test_only_owners_and_managers_of_a_chosen_shop_and_never_another_shops_models(): void
    {
        [$s, $m] = $this->shop('Sample Guard Shop');
        [$o, $om] = $this->shop('Sample Off Shop', false);
        $this->actingAs($s->cashier)->get('/pos/prices')->assertNotFound();
        $this->actingAs($o->owner)->get('/pos/prices')->assertNotFound();
        $this->cell($o->owner, 'repairs', ['d' => $om['iPhone 13'], 'r' => 'Battery', 'price' => '10'], 404);
        $this->cell($s->owner, 'repairs', ['d' => $om['iPhone 13'], 'r' => 'Battery', 'price' => '10'], 422);
        config(['ra_price_page.shops' => $s->id.','.$o->id]);
        $this->actingAs($o->owner)->get('/pos/prices/buy')->assertOk();
        $this->cell($s->owner, 'buy', ['d' => $m['iPhone 13'], 'g' => 128, 'key' => $this->key($o->id, 'buy', 'Grade A'), 'price' => '10'], 422);
        // A sell column is not a buy one; names and words are the owner's.
        $this->cell($s->owner, 'buy', ['d' => $m['iPhone 13'], 'g' => 128, 'key' => $this->key($s->id, 'sell', 'Good'), 'price' => '10'], 422);
        $this->actingAs($s->manager)->postJson('/pos/prices/buy/column', ['name' => 'D'])->assertForbidden();
        $this->assertSame(0, DB::table('ra_price_changes')->count());
        // The earlier screens lead to this page.
        $this->actingAs($s->owner)->get('/pos/grids/repairs?q=13')->assertRedirect('/pos/prices/repairs?q=13');
        $this->actingAs($s->owner)->get('/pos/grids/devices?tab=sell')->assertRedirect('/pos/prices/buy');
        $this->actingAs($s->owner)->get('/pos/grids/devices')->assertRedirect('/pos/prices/sell');
    }

    public function test_buy_and_sell_go_live_with_grades_quotes_colours_and_words(): void
    {
        [$s, $m] = $this->shop('Sample Grades Shop');
        $this->actingAs($s->owner)->get('/pos/prices/buy')->assertOk()->assertSee('Customers are buying from you');
        $this->actingAs($s->owner)->get('/pos/prices/sell')->assertOk()->assertSee('Customers are selling to you');
        $this->assertSame(['Grade A', 'Grade B', 'Grade C'], array_values(array_column(Page::columns($s->id, 'buy'), 'label')));
        $this->assertSame(['Excellent', 'Good', 'Fair', 'Faulty'], array_values(array_column(Page::columns($s->id, 'sell'), 'label')));
        [$a, $good, $faulty] = [$this->key($s->id, 'buy', 'Grade A'), $this->key($s->id, 'sell', 'Good'), $this->key($s->id, 'sell', 'Faulty')];
        $d = $m['iPhone 13'];

        $sell = ['d' => $d, 'g' => 128];
        $this->cell($s->owner, 'sell', $sell + ['key' => $good, 'price' => '200']);
        $this->cell($s->owner, 'sell', $sell + ['key' => $faulty, 'price' => '60']);
        $this->cell($s->owner, 'sell', $sell + ['key' => $faulty, 'quote' => true]);
        $this->assertSame([2, []], $this->live($s->owner, 'sell'));
        $v = DB::table('ra_sell_valuations')->where('ra_shop_id', $s->id)->get()->keyBy('trade_condition_id');
        $this->assertSame([20000, 1, 0], [(int) $v[(int) substr($good, 1)]->offer_pence, (int) $v[(int) substr($good, 1)]->publish_website, (int) $v[(int) substr($good, 1)]->ask_quote]);
        $this->assertSame(1, (int) $v[(int) substr($faulty, 1)]->ask_quote);

        $buy = ['d' => $d, 'g' => 128, 'key' => $a];
        $this->cell($s->owner, 'buy', $buy + ['c' => 'Pink', 'price' => '310'], 422);
        $this->cell($s->owner, 'buy', $buy + ['price' => '300'])->assertJson(['cell' => ['p' => 30000]]);
        $this->cell($s->owner, 'buy', $buy + ['c' => 'Midnight', 'price' => '320'])->assertJson(['waiting' => 2, 'cell' => ['col' => ['Midnight' => ['p' => 32000]]]]);
        $this->actingAs($s->owner)->get('/pos/prices/buy/check')->assertOk()->assertSee('None in stock');
        $this->assertSame([2, []], $this->live($s->owner, 'buy'));
        $p = DB::table('ra_products as p')->join('ra_catalog_product_details as x', 'x.product_id', '=', 'p.id')->where('p.ra_shop_id', $s->id)->get(['p.*', 'x.colour', 'x.category_id', 'x.condition']);
        $this->assertEqualsCanonicalizing([30000, 32000], $p->pluck('price_pence')->map(fn ($x) => (int) $x)->all());
        $this->assertTrue($p->every(fn ($x) => $x->category_id));
        $this->assertSame(1, (int) $p->firstWhere('colour', null)->publish_website);

        // One in stock: on the website, with the grade and its own words for this brand.
        DB::table('ra_stocks')->insert(['ra_shop_id' => $s->id, 'ra_branch_id' => $s->branch, 'ra_product_id' => $p->firstWhere('colour', null)->id, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($s->owner)->postJson('/pos/prices/buy/words', ['type' => $s->type, 'brand' => $s->brand, 'rows' => array_map(fn ($k, $c) => ['key' => $k, 'name' => $c['name'], 'words' => $c['name'] === 'A' ? 'Looks new.' : 'Some marks.'], array_keys($c = Page::columns($s->id, 'buy')), $c)])->assertOk();
        $this->assertSame('Looks new.', Grades::words($s->id, 'buy', $s->type, $s->brand)[$a]);
        $this->assertNotSame('Looks new.', Grades::words($s->id, 'buy', $s->type, 0)[$a]);
        \App\Support\StorefrontTenant::use($s->id, $s->branch, 'x.example.test');
        $items = collect(StorefrontCatalogue::items(true));
        $this->assertSame(['Grade A', 'Looks new.', 300], [$items->firstWhere('channel', 'buy')['grade'], $items->firstWhere('channel', 'buy')['gradeWords'], (int) $items->firstWhere('channel', 'buy')['price']]);
        // A quote-only price is shown as such, without a figure, and can't be booked or bought.
        $this->assertSame(['Good'], $items->where('channel', 'sell')->pluck('condition')->values()->all());
        $q = collect(StorefrontCatalogue::$quotes);
        $this->assertSame([['Faulty', false]], $q->map(fn ($x) => [$x['condition'], isset($x['price'])])->all());
        $this->assertNull(DB::transaction(fn () => StorefrontCatalogue::selectedTradeOffer($q[0]['id'])));
        \App\Support\StorefrontTenant::reset();
        $this->cell($s->owner, 'buy', $buy + ['quote' => true]);
        $this->live($s->owner, 'buy');
        \App\Support\StorefrontTenant::use($s->id, $s->branch, 'x.example.test');
        $this->assertNull(collect(StorefrontCatalogue::items(true))->firstWhere('channel', 'buy'));
        $this->assertContains('buy', array_column(StorefrontCatalogue::$quotes, 'channel'));
        \App\Support\StorefrontTenant::reset();
        $this->cell($s->owner, 'buy', $buy + ['quote' => false]);
        $this->actingAs($s->owner)->postJson('/pos/prices/buy/column', ['key' => $a, 'name' => 'Pristine'])->assertOk();
        $this->assertSame(30000, Page::rows($s->id, 'buy', Models::models($s->id)->where('id', $d)->values())[$d][0]['cells'][$a]['p']);
        $this->assertSame('Pristine', Page::columns($s->id, 'buy')[$a]['label']);
    }

    public function test_the_check_points_out_odd_prices_and_a_sell_price_above_the_shops_own_buy_price(): void
    {
        [$s, $m] = $this->shop('Sample Check Shop');
        foreach (['iPhone 12' => 80, 'iPhone 13' => 90, 'iPhone 14' => 100, 'iPhone 15' => 110, 'iPhone 16' => 740] as $x => $p) $this->cell($s->owner, 'repairs', ['d' => $m[$x], 'r' => 'Screen', 'price' => (string) $p]);
        $c = Page::check($s->id, 'repairs');
        $this->assertSame([5, 1, 'iPhone 16, Screen'], [$c['ready'], $c['odds'], $c['odd'][0]['n']]);
        $this->cell($s->owner, 'repairs', $c['odd'][0]['at'] + ['checked' => true]);
        $this->assertSame([0, 5], [Page::check($s->id, 'repairs')['odds'], Page::waiting($s->id)['repairs']]);
        $this->actingAs($s->owner)->get('/pos/prices/buy');
        $this->cell($s->owner, 'buy', ['d' => $m['iPhone 13'], 'g' => 128, 'key' => $this->key($s->id, 'buy', 'Grade A'), 'price' => '300']);
        $this->cell($s->owner, 'sell', ['d' => $m['iPhone 13'], 'g' => 128, 'key' => $this->key($s->id, 'sell', 'Excellent'), 'price' => '330']);
        $this->assertStringContainsString('lose money', Page::check($s->id, 'sell')['odd'][0]['why']);
    }

    public function test_prices_a_shop_keeps_off_its_website_stay_off_and_a_first_go_live_takes_them_along(): void
    {
        [$s, $m] = $this->shop('Sample Hidden Shop');
        $add = fn ($d, $n, $p, $web) => DB::table('ra_repair_services')->insert(['ra_shop_id' => $s->id, 'device_id' => $d, 'device_brand' => 'Apple', 'device_model' => array_search($d, $m), 'model_key' => mb_strtolower(array_search($d, $m)), 'repair_name' => $n, 'repair_key' => \App\Support\RaRepairServiceIdentity::key($n), 'price_pence' => $p, 'is_active' => 1, 'publish_website' => $web, 'created_at' => now(), 'updated_at' => now()]);
        $add($m['iPhone 13'], 'Battery', 5000, 0); $add($m['iPhone 12'], 'Battery', 4500, 0);
        $this->assertTrue(Page::fresh($s->id, 'repairs'));
        $this->assertSame([2, []], $this->live($s->owner, 'repairs'));
        $this->assertSame(2, DB::table('ra_repair_services')->where('publish_website', 1)->count());
        $add($m['iPhone 14'], 'Battery', 6000, 0);
        $this->assertTrue(Page::rows($s->id, 'repairs', Models::models($s->id))[$m['iPhone 14']][0]['cells'][\App\Support\RaRepairServiceIdentity::key('Battery')]['h']);
        $this->cell($s->owner, 'repairs', ['d' => $m['iPhone 13'], 'r' => 'Battery', 'price' => '55']);
        $this->live($s->owner, 'repairs');
        $this->assertSame(0, (int) DB::table('ra_repair_services')->where('device_id', $m['iPhone 14'])->value('publish_website'));
    }

    public function test_a_repair_column_is_renamed_for_the_whole_brand_and_never_onto_another(): void
    {
        [$s, $m] = $this->shop('Sample Names Shop');
        foreach (['Screen' => 80, 'Battery' => 40] as $n => $p) foreach (['iPhone 12', 'iPhone 13'] as $x) $this->cell($s->owner, 'repairs', ['d' => $m[$x], 'r' => $n, 'price' => (string) $p]);
        $this->live($s->owner, 'repairs');
        $this->cell($s->owner, 'repairs', ['d' => $m['iPhone 14'], 'r' => 'Screen', 'price' => '95']);
        $name = fn ($d, $x) => $this->actingAs($s->manager)->postJson('/pos/prices/repairs/column', ['brand' => $s->brand] + $d)->assertStatus($x);
        $name(['key' => 'Screen', 'name' => 'Battery'], 422);
        $name(['key' => 'Screen', 'name' => 'OLED screen'], 200);
        $this->assertSame(2, DB::table('ra_repair_services')->where('repair_name', 'OLED screen')->count());
        $this->assertSame([1, []], $this->live($s->owner, 'repairs'));
        $this->assertSame(3, DB::table('ra_repair_services')->where('repair_name', 'OLED screen')->count());
        $name(['name' => 'oled  SCREEN'], 422);
        $name(['name' => 'Speaker'], 200);
        $all = Models::models($s->id);
        $this->assertContains('Speaker', Page::repairColumns($s->id, Page::rows($s->id, 'repairs', $all), $all));
        $name(['name' => 'Speaker'], 422);
    }

    public function test_filling_empty_prices_waits_too_and_leaves_the_shops_own(): void
    {
        [$s, $m] = $this->shop('Sample Fill Shop');
        foreach (['iphone 13', 'iphone 12'] as $x) DB::table('ra_market_repair_prices')->insert(['brand_key' => 'iphone', 'model_key' => $x, 'repair_key' => 'battery', 'low_pence' => 3000, 'medium_pence' => 4000, 'high_pence' => 5000, 'created_at' => now(), 'updated_at' => now()]);
        $this->cell($s->owner, 'repairs', ['d' => $m['iPhone 13'], 'r' => 'Battery', 'price' => '77']);
        $ask = fn ($go) => $this->actingAs($s->owner)->postJson('/pos/prices/repairs/fill', ['level' => 'medium', 'go' => $go, 'brand' => $s->brand])->assertOk()->json('count');
        $this->assertSame([1, 1], [$ask(false), $ask(true)]);
        $this->assertSame([2, 0], [Page::waiting($s->id)['repairs'], DB::table('ra_repair_services')->count()]);
        $this->actingAs($s->owner)->get('/pos/prices/repairs?view=suggested')->assertOk();
        $this->actingAs($s->owner)->get('/pos/prices/repairs?view=suggested&empty=1')->assertOk();
    }
}
