<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\Prices\RaPriceAccessories as A;
use App\Services\StorefrontCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Accessories on the one price page (26 Dec 2026): the shop's categories, waiting prices, going live and the website. Made-up data only. */
class RaPriceAccessoriesTest extends TestCase
{
    use RefreshDatabase;

    private const U = '/pos/prices/accessories';

    private function shop(string $name): object
    {
        config(['ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = (int) RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved'])->id;
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $u = fn ($role) => User::query()->forceCreate(['name' => $role, 'email' => "$role-$shop@fix.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Phone'] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'name' => 'Apple'] + $now);
        $m = [];
        foreach (['iPhone 15', 'iPhone 16', 'iPhone 17'] as $x) $m[$x] = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'device_brand_id' => $brand, 'device_type' => 'Phone', 'brand' => 'Apple', 'model' => $x, 'active' => 1] + $now);
        config(['ra_price_page.shops' => preg_replace('/^0?,/', '', config('ra_price_page.shops').','.$shop)]);
        return (object) ['id' => $shop, 'owner' => $u('owner'), 'cashier' => $u('cashier'), 'm' => $m, 'branch' => $branch];
    }

    private function item(object $s, string $name, int $pence, bool $online = true, int $stock = 2): int
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $s->id, 'name' => $name, 'sku' => 'S'.crc32($name.$s->id), 'category' => 'Accessories', 'price_pence' => $pence, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'publish_website' => $online] + $now);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $s->id, 'product_id' => $id, 'channel' => 'accessories'] + $now);
        if ($stock) $this->stock($s, $id, $stock);
        return $id;
    }

    private function stock(object $s, int $id, int $n): void
    {
        DB::table('ra_stocks')->updateOrInsert(['ra_shop_id' => $s->id, 'ra_branch_id' => $s->branch, 'ra_product_id' => $id], ['quantity' => $n, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function cell(object $s, array $d, int $status = 200)
    {
        return $this->actingAs($s->owner)->postJson(self::U.'/cell', $d)->assertStatus($status);
    }

    private function live(object $s): int
    {
        $after = 0; $done = 0; $start = true;
        do {
            $j = $this->actingAs($s->owner)->postJson(self::U.'/live', ['after' => $after, 'start' => $start])->assertOk()->json();
            $this->assertSame([], $j['failed']);
            $after = $j['after']; $done += $j['done']; $start = false;
        } while ($j['left']);
        return $done;
    }

    private function cat(object $s, string $name): int
    {
        foreach (A::categories($s->id) as $c) { if ($c['n'] === $name) return $c['id']; foreach ($c['subs'] as $id => $n) if ($n === $name) return $id; }
        $this->fail("No category $name");
    }

    private function website(object $s): array
    {
        config(['ra_storefront.shop_id' => $s->id]);
        \App\Support\StorefrontTenant::use($s->id, $s->branch, 'x.example.test');
        try { return collect(StorefrontCatalogue::items(true))->where('channel', 'accessories')->values()->all(); } finally { \App\Support\StorefrontTenant::reset(); }
    }

    public function test_the_usual_categories_take_in_what_the_shop_already_has_without_changing_a_price(): void
    {
        $s = $this->shop('Sample Case Shop');
        $case = $this->item($s, 'iPhone 16 iPhone 17 Silicone Case', 1800); $cable = $this->item($s, 'USB-C to USB-C Cable 1m', 1000); $odd = $this->item($s, 'Sticker sheet', 300);
        $this->actingAs($s->owner)->get(self::U)->assertOk()->assertSee('Use these categories');
        $this->post(self::U.'/start')->assertRedirect(self::U);
        $x = A::items($s->id);
        $this->assertSame([$this->cat($s, 'Silicone case'), $this->cat($s, 'Cable'), null], [$x[$case]['c'], $x[$cable]['c'], $x[$odd]['c']]);
        $this->assertEqualsCanonicalizing([$s->m['iPhone 16'], $s->m['iPhone 17']], $x[$case]['models']);
        $this->assertSame([300, 1000, 1800], DB::table('ra_products')->where('ra_shop_id', $s->id)->orderBy('price_pence')->pluck('price_pence')->map(fn ($p) => (int) $p)->all());
        $this->get(self::U.'?cat=none')->assertOk()->assertSee('Sticker sheet');
        $n = DB::table('ra_catalog_categories')->count();
        $this->post(self::U.'/start');
        $this->assertSame($n, DB::table('ra_catalog_categories')->count());
    }

    public function test_one_item_in_two_boxes_has_one_price_and_an_empty_box_becomes_one_item_when_it_goes_live(): void
    {
        $s = $this->shop('Sample Draft Shop');
        $case = $this->item($s, 'iPhone 16 iPhone 17 Silicone Case', 1800);
        A::start($s->id, $s->owner->id);
        $j = $this->actingAs($s->owner)->getJson(self::U.'?cat='.$this->cat($s, 'Cases and covers'))->assertOk()->json();
        $sil = $this->cat($s, 'Silicone case');
        $this->assertSame([[$case], [$case]], collect($j['rows'])->map(fn ($r) => $r['cells'][$sil] ?? null)->filter()->values()->all());
        $this->cell($s, ['ids' => [$case], 'price' => '19.99'])->assertJson(['waiting' => 1, 'items' => [$case => ['p' => 1999, 'ch' => true]]]);
        $box = ['c' => $this->cat($s, 'Tough case'), 'r' => (string) $s->m['iPhone 15']];
        $this->cell($s, $box + ['hidden' => true], 422);
        $this->cell($s, $box + ['price' => 'abc'], 422);
        $this->cell($s, $box + ['price' => '22'])->assertJson(['waiting' => 2]);
        $this->cell($s, $box + ['price' => ''])->assertJson(['waiting' => 1]);
        $this->cell($s, $box + ['price' => '23']);
        $this->cell($s, ['c' => $this->cat($s, 'Cable'), 'r' => 'Micro USB', 'price' => '8']);
        $this->cell($s, ['c' => $this->cat($s, 'Over-ear'), 'r' => 'Kids headphones', 'new' => true, 'price' => '18']);
        $this->assertSame([1, 1800], [DB::table('ra_products')->where('ra_shop_id', $s->id)->count(), (int) DB::table('ra_products')->where('id', $case)->value('price_pence')]);
        $this->get(self::U.'/check')->assertOk()->assertSee('Put Accessories live')->assertSee('Tough case, iPhone 15')->assertSee('None in stock');
        $this->assertSame(4, $this->live($s));
        $p = DB::table('ra_products')->where('ra_shop_id', $s->id)->pluck('price_pence', 'name')->map(fn ($v) => (int) $v)->all();
        ksort($p);
        $this->assertSame(['Cable, Micro USB' => 800, 'Kids headphones' => 1800, 'Tough case, iPhone 15' => 2300, 'iPhone 16 iPhone 17 Silicone Case' => 1999], $p);
        $this->assertSame(0, $this->live($s));
        // The same box again changes that item, it never makes a second one.
        $this->cell($s, $box + ['price' => '25']);
        $this->live($s);
        $this->assertSame([4, 2500], [DB::table('ra_products')->where('ra_shop_id', $s->id)->count(), (int) DB::table('ra_products')->where('name', 'Tough case, iPhone 15')->value('price_pence')]);
        $this->cell($s, ['c' => $this->cat($s, 'Over-ear'), 'r' => 'kids  headphones', 'new' => true, 'price' => '9'], 422);
    }

    public function test_the_website_follows_the_shops_categories_and_hides_quotes_and_hidden_ones(): void
    {
        $s = $this->shop('Sample Website Shop');
        $case = $this->item($s, 'iPhone 16 iPhone 17 Silicone Case', 1800); $bare = $this->item($s, 'Rugged armour case', 2500); $cable = $this->item($s, 'USB-C to USB-C Cable 1m', 1000); $gone = $this->item($s, 'Lightning Cable 1m', 900);
        // The website has never shown an accessory without a category.
        $this->assertSame([], $this->website($s));
        $this->assertSame([], StorefrontCatalogue::$accessories);
        A::start($s->id, $s->owner->id);
        A::up($s->id, $s->owner->id, $this->cat($s, 'Screen protectors'));
        $w = collect($this->website($s))->keyBy('id');
        $this->assertSame(['Cases and covers', 'Silicone case', false], [$w["stock-$case"]['cat'], $w["stock-$case"]['type'], $w["stock-$case"]['universal']]);
        $this->assertFalse($w["stock-$bare"]['universal']);
        $this->assertTrue($w["stock-$cable"]['universal']);
        $this->assertSame(['Screen protectors', 'Cases and covers', 'Chargers'], array_slice(array_column(StorefrontCatalogue::$accessories['list'], 'n'), 0, 3));
        $this->assertSame(['iPhone 17', 'iPhone 16'], array_column(StorefrontCatalogue::$accessories['phones'], 'name'));
        $this->cell($s, ['ids' => [$gone], 'hidden' => true]); $this->cell($s, ['ids' => [$cable], 'quote' => true]);
        $this->assertCount(4, $this->website($s));
        $this->live($s);
        $this->assertEqualsCanonicalizing(["stock-$case", "stock-$bare"], array_column($this->website($s), 'id'));
        $q = StorefrontCatalogue::$quotes;
        $this->assertSame(['USB-C to USB-C Cable 1m'], array_column($q, 'name'));
        $this->assertArrayNotHasKey('price', $q[0]);
    }

    public function test_categories_can_be_renamed_and_added_but_not_emptied_by_accident(): void
    {
        $s = $this->shop('Sample Names Shop');
        $case = $this->item($s, 'iPhone 16 Silicone Case', 1800);
        A::start($s->id, $s->owner->id);
        $c = A::categories($s->id)[$this->cat($s, 'Cases and covers')];
        $subs = fn (array $x) => array_map(fn ($id, $n) => ['id' => $id, 'n' => $n], array_keys($x), $x);
        $post = fn (array $d) => $this->actingAs($s->owner)->postJson(self::U.'/categories', $d);
        $sil = $this->cat($s, 'Silicone case');
        $post(['id' => $c['id'], 'name' => 'Phone cases', 'goes' => 'model', 'subs' => $subs(array_diff_key($c['subs'], [$sil => 1]))])->assertStatus(422)->assertSee('Silicone case has 1 item in it');
        $this->assertSame('Cases and covers', A::categories($s->id)[$c['id']]['n']);
        $new = [$sil => 'Soft case'] + array_diff_key($c['subs'], [$this->cat($s, 'Wallet case') => 1, $sil => 1]);
        $post(['id' => $c['id'], 'name' => 'Phone cases', 'goes' => 'model', 'subs' => [...$subs($new), ['id' => 0, 'n' => 'Kids case']]])->assertOk();
        $now = A::categories($s->id)[$c['id']];
        $this->assertSame(['Phone cases', ['Soft case', 'Clear case', 'Tough case', 'Magnetic case', 'Kids case']], [$now['n'], array_values($now['subs'])]);
        $this->assertSame('Soft case', DB::table('ra_products')->where('id', $case)->value('category'));
        $post(['name' => 'phone cases', 'goes' => 'any', 'subs' => []])->assertStatus(422);
        $id = $post(['name' => 'Memory cards', 'goes' => 'any', 'subs' => []])->assertOk()->json('id');
        $this->assertSame($id, array_key_last(A::categories($s->id)));
        $this->postJson(self::U."/item/$case", ['name' => 'iPhone 15 Soft Case', 'c' => $sil, 'models' => (string) $s->m['iPhone 15']])->assertOk();
        $x = A::items($s->id)[$case];
        $this->assertSame(['iPhone 15 Soft Case', [$s->m['iPhone 15']]], [$x['n'], $x['models']]);
    }

    public function test_other_shops_and_till_staff_cannot_touch_it(): void
    {
        $s = $this->shop('Sample First Shop'); $o = $this->shop('Sample Other Shop');
        $mine = $this->item($s, 'iPhone 16 Silicone Case', 1800);
        A::start($s->id, $s->owner->id); A::start($o->id, $o->owner->id);
        $this->cell($o, ['ids' => [$mine], 'price' => '1'], 422);
        $this->cell($o, ['c' => $this->cat($s, 'Clear case'), 'r' => (string) $o->m['iPhone 15'], 'price' => '1'], 422);
        $this->cell($o, ['c' => $this->cat($o, 'Clear case'), 'r' => (string) $s->m['iPhone 15'], 'price' => '1'], 422);
        $this->postJson(self::U."/item/$mine", ['name' => 'Taken', 'c' => $this->cat($o, 'Clear case')])->assertStatus(422);
        $this->postJson(self::U.'/categories', ['id' => $this->cat($s, 'Chargers'), 'name' => 'Taken', 'goes' => 'any', 'subs' => []])->assertStatus(422);
        $this->postJson(self::U.'/categories/'.$this->cat($s, 'Chargers').'/up')->assertStatus(422);
        $this->assertStringNotContainsString('Silicone Case', $this->get(self::U.'?q=silicone')->assertOk()->getContent());
        $this->actingAs($s->cashier)->get(self::U)->assertNotFound();
        $this->postJson(self::U.'/cell', ['ids' => [$mine], 'price' => '1'])->assertNotFound();
        config(['ra_price_page.shops' => (string) $o->id]);
        $this->actingAs($s->owner)->get(self::U)->assertNotFound();
        $this->assertSame(1800, (int) DB::table('ra_products')->where('id', $mine)->value('price_pence'));
    }
}
