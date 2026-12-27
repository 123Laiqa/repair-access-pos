<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\Prices\RaPriceModels as M;
use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
use App\Services\StorefrontCatalogue;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Tests\TestCase;

/** Manage device types, brands and models from the price page. Made-up shops only. */
class RaPriceModelsTest extends TestCase
{
    use RefreshDatabase;

    private array $now;

    private function shop(string $name, array $models, bool $on = true): object
    {
        config(['ra_price_grids.enabled' => true, 'ra_identity.mfa_enforce' => false]);
        $this->now = $n = ['created_at' => now()->subMonth(), 'updated_at' => now()];
        $shop = (int) RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved'])->id;
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1] + $n);
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Phone'] + $n);
        $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'name' => 'Apple'] + $n);
        $m = [];
        foreach ($models as $x) {
            $m[$x] = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'device_brand_id' => $brand, 'device_type' => 'Phone', 'brand' => 'Apple', 'model' => $x, 'active' => 1] + $n);
            DB::table('ra_repair_services')->insert(['ra_shop_id' => $shop, 'device_id' => $m[$x], 'device_brand' => 'Apple', 'device_model' => $x, 'repair_name' => 'Battery', 'model_key' => str($x)->slug(), 'repair_key' => 'battery', 'price_pence' => 5000, 'is_active' => 1, 'publish_website' => 1] + $n);
        }
        if ($on) config(['ra_price_page.shops' => preg_replace('/^0?,/', '', config('ra_price_page.shops').','.$shop)]);
        $u = fn ($role) => User::query()->forceCreate(['name' => $role, 'email' => "$role-$shop@fix.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        return (object) ['id' => $shop, 'branch' => $branch, 'type' => $type, 'brand' => $brand, 'm' => $m, 'owner' => $u('owner'), 'cashier' => $u('cashier')];
    }

    private function names(object $s): array
    {
        return Sheet::models($s->id)->pluck('model')->all();
    }

    private function web(object $s): array
    {
        StorefrontTenant::use($s->id, $s->branch, 'x.example.test');
        $items = StorefrontCatalogue::items(true);
        StorefrontTenant::reset();
        return array_column(array_filter($items, fn ($x) => $x['channel'] === 'repair'), 'name');
    }

    private function save(object $s, array $d, int $status = 200)
    {
        return $this->actingAs($s->owner)->postJson('/pos/prices/manage/models', $d + ['brand' => $s->brand])->assertStatus($status);
    }

    public function test_newest_comes_first_and_the_shops_own_order_is_kept_for_the_prices_and_the_website(): void
    {
        $s = $this->shop('Order Shop', ['iPhone 13', 'iPhone 8', 'iPhone 16', 'iPhone 14 Pro Max', 'iPhone 14']);
        $this->assertSame($newest = ['iPhone 16', 'iPhone 14 Pro Max', 'iPhone 14', 'iPhone 13', 'iPhone 8'], $this->names($s));
        $this->assertSame($newest, $this->web($s));
        // The shop puts iPhone 13 at the top.
        $all = implode(',', $s->m); $own = implode(',', [$s->m['iPhone 13'], $s->m['iPhone 16'], $s->m['iPhone 14 Pro Max'], $s->m['iPhone 14'], $s->m['iPhone 8']]);
        $this->save($s, ['on' => $all, 'moved' => 'own', 'order' => $own]);
        $this->assertSame(['iPhone 13', 'iPhone 16', 'iPhone 14 Pro Max', 'iPhone 14', 'iPhone 8'], $this->names($s));
        // Added later: a new one at the top of the newer phones, an older one beside its year. The moved one stays put.
        $this->actingAs($s->owner)->postJson('/pos/prices/manage/models/add', ['brand' => $s->brand, 'name' => 'iPhone 18 Pro', 'year' => 2026])->assertOk();
        $this->postJson('/pos/prices/manage/models/add', ['brand' => $s->brand, 'name' => 'iPhone 15'])->assertOk();
        $this->assertSame(['iPhone 18 Pro', 'iPhone 13', 'iPhone 16', 'iPhone 15', 'iPhone 14 Pro Max', 'iPhone 14', 'iPhone 8'], $this->names($s));
        $this->assertSame(['iPhone 13', 'iPhone 16', 'iPhone 14 Pro Max', 'iPhone 14', 'iPhone 8'], $this->web($s));
        // The page shows the same order and can go back to newest first.
        $this->get('/pos/prices/manage/models?brand='.$s->brand)->assertOk()->assertSee('Back to prices');
        $page = M::models($s->id, $s->brand);
        $this->assertTrue($page['moved']);
        $this->assertSame([2026, true, true], [$page['rows'][0]['y'], $page['rows'][0]['new'], $page['rows'][0]['none']]);
        $this->save($s, ['on' => implode(',', DB::table('ra_catalog_devices')->where('ra_shop_id', $s->id)->pluck('id')->all()), 'moved' => 'newest']);
        $this->assertSame(['iPhone 18 Pro', 'iPhone 16', 'iPhone 15', 'iPhone 14 Pro Max', 'iPhone 14', 'iPhone 13', 'iPhone 8'], $this->names($s));
    }

    public function test_unticking_hides_and_ticking_brings_back_with_the_prices_kept(): void
    {
        $s = $this->shop('Tick Shop', ['iPhone 13', 'iPhone 14']);
        $this->save($s, ['on' => (string) $s->m['iPhone 14'], 'moved' => 'same']);
        $this->assertSame(['iPhone 14'], $this->names($s));
        $this->assertSame(['iPhone 14'], $this->web($s));
        $this->assertSame(2, DB::table('ra_repair_services')->where('ra_shop_id', $s->id)->where('is_active', 1)->count());
        $this->save($s, ['on' => implode(',', $s->m), 'moved' => 'same']);
        $this->assertSame(['iPhone 14', 'iPhone 13'], $this->web($s));
        // A brand, then a device type.
        $this->actingAs($s->owner)->postJson('/pos/prices/manage/brands', ['type' => $s->type, 'on' => [], 'names' => []])->assertStatus(422);
        $this->postJson('/pos/prices/manage/brands', ['type' => $s->type, 'on' => [], 'names' => ['Samsung']])->assertOk();
        $this->assertSame([], $this->names($s));
        $this->assertSame([], $this->web($s));
        $this->postJson('/pos/prices/manage/brands', ['type' => $s->type, 'on' => [$s->brand]])->assertOk();
        $this->assertSame(['iPhone 14', 'iPhone 13'], $this->web($s));
        $this->postJson('/pos/prices/manage/types', ['on' => [], 'names' => ['Tablets']])->assertOk();
        $this->assertSame([], $this->web($s));
        $this->get('/pos/prices')->assertOk();
        $this->assertSame(2, DB::table('ra_catalog_devices')->where('ra_shop_id', $s->id)->where('active', 1)->count());
    }

    public function test_our_own_models_are_offered_unticked_and_a_tick_adds_them_once(): void
    {
        $s = $this->shop('Catalogue Shop', ['iPhone 13']);
        $put = fn ($kind, $name, $parent, $x = []) => DB::table('ra_master_catalogue')->updateOrInsert(['kind' => $kind, 'name' => $name, 'parent_id' => $parent], ['published' => 1] + $x) ? (int) DB::table('ra_master_catalogue')->where(['kind' => $kind, 'name' => $name, 'parent_id' => $parent])->value('id') : 0;
        DB::table('ra_master_catalogue')->update(['published' => 0]);
        $b = $put('brand', 'Apple', $put('type', 'Mobile Phones', 0));
        $put('model', 'iPhone 13', $b); $new = $put('model', 'iPhone 17', $b, ['release_year' => 2025]);
        DB::table('ra_master_catalogue')->insert(['kind' => 'model', 'name' => 'Hidden draft', 'parent_id' => $b, 'published' => 0]);
        $rows = collect(M::models($s->id, $s->brand)['rows']);
        $this->assertSame([['m'.$new, 'iPhone 17', false], [(string) $s->m['iPhone 13'], 'iPhone 13', true]], $rows->map(fn ($x) => [$x['id'], $x['n'], $x['on']])->all());
        foreach ([1, 2] as $again) $this->save($s, ['on' => 'm'.$new.','.$s->m['iPhone 13'], 'moved' => 'same'], $again === 1 ? 200 : 200);
        $this->assertSame(1, DB::table('ra_catalog_devices')->where(['ra_shop_id' => $s->id, 'model' => 'iPhone 17', 'master_id' => $new])->count());
        $this->assertSame(['iPhone 17', 'iPhone 13'], $this->names($s));
        $this->save($s, ['on' => 'm999999', 'moved' => 'same'], 404);
        // A model typed twice is the same model.
        $this->actingAs($s->owner)->postJson('/pos/prices/manage/models/add', ['brand' => $s->brand, 'name' => 'IPHONE 13'])->assertOk()->assertJson(['id' => $s->m['iPhone 13']]);
    }

    public function test_a_picture_is_the_shops_own_and_reaches_only_its_website(): void
    {
        Storage::fake('local');
        $s = $this->shop('Picture Shop', ['iPhone 13']); $other = $this->shop('Other Shop', ['iPhone 13']);
        $file = fn () => UploadedFile::fake()->image('a.png', 80, 52);
        $go = fn ($u, $x, $id, $d) => $this->actingAs($u)->post("/pos/prices/manage/$x/$id/picture", $d, ['Accept' => 'application/json']);
        $all = $go($s->owner, 'types', $s->type, ['use' => 'all', 'picture' => $file()])->assertOk()->json('pic.all');
        $sell = $go($s->owner, 'types', $s->type, ['use' => 'sell', 'picture' => $file()])->assertOk()->json('pic');
        $this->assertSame([$all, true], [$sell['all'], $sell['sell'] !== $all]);
        $this->get(parse_url($all, PHP_URL_PATH))->assertOk();
        $this->web($s);
        $this->assertSame(['types' => ['Phone' => $sell]], StorefrontCatalogue::$pictures);
        $this->web($other);
        $this->assertSame([], StorefrontCatalogue::$pictures);
        // Not another shop's, not a script, and taking it away removes the file.
        $go($other->owner, 'types', $s->type, ['use' => 'all', 'picture' => $file()])->assertNotFound();
        $go($s->owner, 'types', $s->type, ['use' => 'all', 'picture' => UploadedFile::fake()->createWithContent('a.png', '<?php echo 1;')])->assertStatus(422);
        $go($s->owner, 'types', $s->type, ['use' => 'all'])->assertOk()->assertExactJson(['pic' => []]);
        $this->assertSame([], Storage::disk('local')->allFiles('website-media'));
    }

    public function test_other_shops_other_roles_and_shops_not_on_the_page_are_kept_out(): void
    {
        $s = $this->shop('First Shop', ['iPhone 13']); $x = $this->shop('Second Shop', ['iPhone 13']); $off = $this->shop('Off Shop', ['iPhone 13', 'iPhone 14'], false);
        $this->actingAs($s->cashier)->get('/pos/prices/manage/models')->assertNotFound();
        $this->actingAs($off->owner)->get('/pos/prices/manage/types')->assertNotFound();
        $this->actingAs($s->owner)->postJson('/pos/prices/manage/models', ['brand' => $x->brand, 'on' => '', 'moved' => 'same'])->assertNotFound();
        $this->postJson('/pos/prices/manage/models', ['brand' => $s->brand, 'on' => (string) $x->m['iPhone 13'], 'moved' => 'same'])->assertNotFound();
        $this->postJson('/pos/prices/manage/brands', ['type' => $x->type, 'on' => [$x->brand]])->assertNotFound();
        $this->postJson('/pos/prices/manage/types', ['on' => [$s->type, $x->type]])->assertNotFound();
        $this->postJson('/pos/prices/manage/models/'.$x->m['iPhone 13'].'/year', ['year' => 2021])->assertNotFound();
        $this->postJson('/pos/prices/manage/brands/add', ['name' => 'Nokia', 'type' => $x->type])->assertNotFound();
        $this->assertSame(['iPhone 13'], $this->names($x));
        // A shop that is not on the page keeps the order it had.
        DB::table('ra_catalog_devices')->where('id', $off->m['iPhone 13'])->update(['page_position' => 1]);
        $this->assertSame(['iPhone 14', 'iPhone 13'], $this->names($off));
        $this->web($off);
        $this->assertFalse(StorefrontCatalogue::$ordered);
    }
}
