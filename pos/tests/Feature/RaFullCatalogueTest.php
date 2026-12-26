<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Services\Catalogue\FullCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaFullCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private function add(int $parent, string $kind, string $name, array $more = []): int
    {
        return DB::table('ra_master_catalogue')->insertGetId($more + ['parent_id' => $parent, 'kind' => $kind, 'name' => $name, 'published' => false]);
    }

    public function test_the_list_is_clean(): void
    {
        $n = 0;
        foreach (FullCatalogue::list() as $type => $brands) foreach ($brands as $brand => $models) foreach ($models as $m => $y) {
            $n++;
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9][A-Za-z0-9 .+()\-]{0,60}$/', $m, "$type $brand");
            $this->assertTrue($y === null || ($y >= 2004 && $y <= 2026), "$m $y");
        }
        $this->assertGreaterThan(1700, $n);
        // Everything on the older checked list is on this one, under the same name.
        foreach (require database_path('data/ra_device_catalogue_2026.php') as $r) $this->assertContains(strtolower($r[3]), array_map('strtolower', array_keys(FullCatalogue::list()[$r[0]][$r[1]])));
    }

    public function test_it_adds_what_is_missing_keeps_what_is_there_and_can_be_undone(): void
    {
        DB::table('ra_master_catalogue')->delete();
        $type = $this->add(0, 'type', 'Mobile Phones', ['published' => true, 'image_url' => 'https://example.test/p.jpg']);
        $brand = $this->add($type, 'brand', 'Samsung', ['published' => true]);
        $series = $this->add($brand, 'series', 'Galaxy S Series');
        $s24 = $this->add($series, 'model', 'Galaxy S24 Plus', ['image_url' => 'https://example.test/s24.jpg', 'credit' => 'Someone']);
        $own = $this->add($brand, 'model', 'My own entry');
        $shop = RaShop::create(['name' => 'S', 'slug' => 's', 'contact_email' => 's@example.test', 'status' => 'approved']);
        $before = DB::table('ra_catalog_devices')->count();

        $log = (new FullCatalogue)->load();
        $n = count(FullCatalogue::list(), COUNT_RECURSIVE);
        $this->assertSame(1, DB::table('ra_master_catalogue')->where('kind', 'model')->whereIn('name', ['Galaxy S24 Plus', 'Galaxy S24+'])->count());
        $row = DB::table('ra_master_catalogue')->find($s24);
        $this->assertSame(['Galaxy S24 Plus', $series, 1, 2024, 'https://example.test/s24.jpg'], [$row->name, (int) $row->parent_id, (int) $row->published, (int) $row->release_year, $row->image_url]);
        $this->assertSame(1, (int) DB::table('ra_master_catalogue')->where('id', $series)->value('published'));
        $this->assertSame(0, (int) DB::table('ra_master_catalogue')->where('id', $own)->value('published'));
        $this->assertSame($n + 2, DB::table('ra_master_catalogue')->count());
        $this->assertSame(2, DB::table('ra_master_catalogue')->where('kind', 'model')->whereIn('name', ['Galaxy A17', 'Galaxy A17 5G'])->count());
        $this->assertSame($before, DB::table('ra_catalog_devices')->count());

        // A second load changes nothing.
        $again = (new FullCatalogue)->load();
        $this->assertSame([[], [], []], array_values($again));

        // Undo keeps what a shop took and everything that was there before.
        $taken = DB::table('ra_master_catalogue')->where('name', 'Steam Deck')->first();
        DB::table('ra_catalog_devices')->insert(['ra_shop_id' => $shop->id, 'brand' => 'Valve', 'model' => 'Steam Deck', 'master_id' => $taken->id, 'created_at' => now(), 'updated_at' => now()]);
        (new FullCatalogue)->undo($log);
        $this->assertSame(5 + 3, DB::table('ra_master_catalogue')->count());
        $this->assertSame(0, (int) DB::table('ra_master_catalogue')->where('id', $s24)->value('published'));
        $this->assertSame(1, (int) DB::table('ra_master_catalogue')->where('id', $taken->id)->value('published'));
    }

    public function test_a_catalogue_with_its_own_long_list_gets_no_second_copy_of_a_model(): void
    {
        DB::table('ra_master_catalogue')->delete();
        $type = $this->add(0, 'type', 'Mobile Phones', ['published' => true]); $models = [];
        $long = function (string $brand, array $names) use ($type, &$models) {
            $b = $this->add($type, 'brand', $brand, ['published' => true]);
            foreach ([...$names, ...array_map(fn ($i) => "Old $i", range(1, 25))] as $i => $n) $models[$n] = $this->add($b, 'model', $n, ['published' => true, 'sort_order' => 3000 + $i]);
            return $b;
        };
        $one = $long('OnePlus', ['15', '12', 'Nord 3 5G']); $sam = $long('Samsung', ['Galaxy A57', 'Galaxy J5', 'Galaxy S III', 'Galaxy A17 5G']); $long('BlackBerry', ['9320 Curve']);
        $redmi = $long('Redmi', ['Note 13 Pro']); $mi = $long('Xiaomi', ['14 Ultra']);
        (new FullCatalogue)->load();
        $names = fn (int $b) => DB::table('ra_master_catalogue')->where('parent_id', $b)->orderBy('sort_order')->orderBy('id')->pluck('name');
        foreach ([$one => ['OnePlus 15', 'OnePlus 12', 'Nord 3'], $sam => ['Galaxy A57 5G', 'Galaxy S3', 'Galaxy A17']] as $b => $not) foreach ($not as $n) $this->assertNotContains($n, $names($b), $n);
        $this->assertSame(['15', '13R', '13'], array_values(array_intersect($names($one)->all(), ['15', '13R', '13'])));   // written as that brand is, beside its neighbour
        $this->assertContains('Galaxy A52', $names($sam)); $this->assertContains('10C', $names($redmi)); $this->assertNotContains('Redmi 10C', $names($mi));
        $this->assertSame(0, DB::table('ra_master_catalogue')->where('kind', 'brand')->where('name', 'Xiaomi Redmi')->where('parent_id', $type)->count());
        $this->assertSame(0, DB::table('ra_master_catalogue')->where('name', 'Curve 9320')->count());
        $this->assertSame([3000, 2025], [(int) DB::table('ra_master_catalogue')->where('id', $models['15'])->value('sort_order'), (int) DB::table('ra_master_catalogue')->where('id', $models['15'])->value('release_year')]);
        $this->assertSame([[], [], []], array_values((new FullCatalogue)->load()));
    }

    public function test_the_command_only_counts_unless_told_to_save(): void
    {
        $was = DB::table('ra_master_catalogue')->count();
        $this->artisan('ra:full-catalogue')->expectsOutputToContain('Only counted')->assertSuccessful();
        $this->assertSame($was, DB::table('ra_master_catalogue')->count());
        $this->artisan('ra:full-catalogue', ['--apply' => true])->expectsOutputToContain('To undo')->assertSuccessful();
        $this->assertGreaterThan(1700, DB::table('ra_master_catalogue')->where('kind', 'model')->where('published', true)->count());
        array_map('unlink', glob(storage_path('app/catalogue/load-*.json')));
    }

    public function test_a_shop_finds_a_model_by_type_and_brand_newest_first(): void
    {
        (new FullCatalogue)->load();
        $shop = RaShop::create(['name' => 'S', 'slug' => 's', 'contact_email' => 's@example.test', 'status' => 'approved']);
        $owner = \App\Models\User::forceCreate(['name' => 'O', 'email' => 'o@example.test', 'password' => 'x', 'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $names = fn (array $q) => $this->actingAs($owner)->get(route('ra.master.available', $q))->assertOk()->viewData('entries')->pluck('name')->all();
        $id = fn (string $t) => DB::table('ra_master_catalogue')->where('kind', 'type')->where('name', $t)->value('id');
        $this->assertContains('iPhone Duo', array_slice($names(['pick' => 'model']), 0, 6));
        $this->assertSame(['Apple Watch Ultra 4', 'Apple Watch Series 12'], array_slice($names(['pick' => 'model', 'device_type' => $id('Smart Watches')]), 0, 2));
        $this->assertSame('PlayStation 5 Pro', $names(['pick' => 'model', 'device_type' => $id('Game Consoles'), 'brand' => 'Sony'])[0]);
        $this->assertContains('Valve', $names(['pick' => 'brand', 'device_type' => $id('Game Consoles')]));
        $this->assertSame([], array_filter($names(['pick' => 'model', 'brand' => 'Google']), fn ($n) => !preg_match('/Pixel|Nexus|Fitbit/', $n)));
        $names(['pick' => 'model', 'brand' => ['x'], 'device_type' => 'zz']);
        $this->assertSame(0, DB::table('ra_catalog_devices')->where('ra_shop_id', $shop->id)->count());
    }
}
