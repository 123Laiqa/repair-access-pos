<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaCatalogueCardsTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $name): array
    {
        $shop = RaShop::create(['name' => $name, 'slug' => strtolower($name), 'contact_email' => "$name@example.test", 'status' => 'approved'])->id;
        $user = User::query()->forceCreate(['name' => 'Demo Manager', 'email' => "manager-$shop@example.test", 'password' => bcrypt(fake()->uuid()), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $base = ['ra_shop_id' => $shop, 'created_at' => now(), 'updated_at' => now()];
        foreach (['Phone', 'Tablet'] as $type) {
            $tid = DB::table('ra_device_types')->insertGetId(['name' => $type] + $base);
            foreach (['Aurora', 'Ember', 'Lumen'] as $brand) {
                $bid = DB::table('ra_device_brands')->insertGetId(['name' => $brand, 'device_type_id' => $tid] + $base);
                foreach (['One', 'One Plus', 'Two', 'Two Mini', 'Three', 'Three Pro'] as $model) {
                    $mid = DB::table('ra_catalog_devices')->insertGetId(['device_type_id' => $tid, 'device_brand_id' => $bid,
                        'device_type' => $type, 'brand' => $brand, 'model' => "$name $type $model", 'active' => 1] + $base);
                }
            }
        }
        return [$user, $tid, $bid, $mid];
    }

    public function test_cards_are_opt_in_and_only_render_the_current_shops_choices(): void
    {
        [$a, $ownType, $ownBrand, $ownModel] = $this->fixture('Nova');
        [$b, $type, $brand, $model] = $this->fixture('Distant');
        config(['ra_price_grids.enabled' => true, 'ra_spt.price_grid_all_shops' => true,
            'ra_identity.mfa_enforce' => false, 'ra_price_page.shops' => "$a->ra_shop_id,$b->ra_shop_id"]);
        $paths = ['/pos/catalog-manager/devices', '/pos/prices/repairs', '/pos/prices/buy', '/pos/prices/sell',
            '/pos/prices/manage/brands', '/pos/prices/manage/models', '/pos/price-grid'];
        foreach ($paths as $path) {
            $this->actingAs($a)->get($path)->assertOk()->assertDontSee('ra-catalogue-cards.js');
        }
        config(['ra_price_page.card_shops' => (string) $a->ra_shop_id]);
        foreach ($paths as $path) {
            $this->actingAs($b)->get($path)->assertOk()->assertDontSee('ra-catalogue-cards.js')->assertDontSee('Nova Phone');
            $response = $this->actingAs($a)->get($path)->assertOk()->assertSee('ra-catalogue-cards.js')->assertDontSee('Distant Tablet')->assertDontSee('Distant Phone');
            if (!str_ends_with($path, '/brands')) $response->assertSee('Nova Phone');
        }
        $this->actingAs($a)->get("/pos/prices/manage/models?type=$type&brand=$brand&model=$model")
            ->assertOk()->assertDontSee('Distant Tablet')->assertSee('Nova Phone');
        $this->get('/pos/prices/manage/types')->assertOk()->assertSee('Device types')->assertDontSee('ra-catalogue-cards.js');
        $this->get("/pos/prices/repairs?model=$ownModel")->assertOk()
            ->assertViewHas('data', fn ($d) => $d['type'] === $ownType && $d['brand'] === $ownBrand && $d['model'] === $ownModel);
        $this->get("/pos/prices/repairs?model=$model")->assertOk()->assertDontSee('Distant Tablet');
        DB::table('ra_shops')->where('id', $a->ra_shop_id)->update(['catalogue_level_order' => 'brand', 'catalogue_series_enabled' => true]);
        $series = DB::table('ra_device_series')->insertGetId(['ra_shop_id' => $a->ra_shop_id, 'device_brand_id' => $ownBrand, 'name' => 'Zenith']);
        DB::table('ra_catalog_devices')->where('id', $ownModel)->update(['series_id' => $series]);
        $library = $this->get("/pos/catalog-manager/devices?type=$ownType&brand=$ownBrand&model=$ownModel")
            ->assertOk()->assertSee('catalogBrandName')->assertSee('Zenith')->assertDontSee('Distant Tablet');
        $this->get('/pos/price-grid?brand=lumen&device=zenith')->assertOk()->assertSee('Nova Tablet Three Pro')->assertDontSee('Nova Phone One');
        $a->ra_role = 'cashier';
        $this->actingAs($a)->get('/pos/catalog-manager/devices')->assertOk()->assertDontSee('ra-catalogue-cards.js');
        $this->assertDatabaseCount('ra_catalog_devices', 72);
        $this->assertDatabaseCount('ra_stocks', 0);
        $this->assertDatabaseCount('ra_products', 0);
    }
}
