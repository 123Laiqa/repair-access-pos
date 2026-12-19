<?php

namespace Tests\Feature;

use App\Console\Commands\RaSptStepCheck;
use App\Console\Commands\RaSptTabletFix;
use App\Models\RaShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 19 Dec call: move SPT iPads/Honor Pads from Phone to Tablet only, with undo; plus the model-order check. Sample data only. */
class RaSptTypeFixTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_changes_nothing_apply_moves_only_the_wrong_type_models_and_undo_puts_them_back(): void
    {
        $shop = RaShop::create(['name' => 'Sample Parts', 'slug' => 'sample-parts', 'contact_email' => 's@example.test', 'status' => 'approved'])->id;
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other', 'contact_email' => 'o@example.test', 'status' => 'approved'])->id;
        $id = fn (int $n) => str_pad(dechex($n), 24, 'a', STR_PAD_LEFT);
        $now = now(); $t = ['created_at' => $now, 'updated_at' => $now];
        $phone = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Phone'] + $t);
        $apple = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $phone, 'name' => 'Apple'] + $t);
        $ipads = DB::table('ra_device_series')->insertGetId(['ra_shop_id' => $shop, 'device_brand_id' => $apple, 'name' => 'iPads']);
        $mk = fn ($model, $series = null) => DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'brand' => 'Apple', 'model' => $model, 'device_type' => 'Phone',
            'device_type_id' => $phone, 'device_brand_id' => $apple, 'series_id' => $series, 'active' => true] + $t);
        $m1 = $mk('iPhone 13'); $m2 = $mk('iPad Air 5', $ipads); $m3 = $mk('iPad Pro 11', $ipads);
        foreach ([[$m1, 4], [$m2, 5], [$m3, 6]] as [$l, $s]) DB::table('ra_switch_links')->insert(['ra_shop_id' => $shop, 'source_system' => 'spt', 'kind' => 'model', 'source_id' => $id($s), 'local_id' => $l] + $t);
        $otherModel = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $other, 'brand' => 'Apple', 'model' => 'iPad Air 5', 'device_type' => 'Phone', 'active' => true] + $t);
        $devices = [['_id' => $id(2), 'name' => 'iPhones'], ['_id' => $id(3), 'name' => 'iPads']];
        $models = [['_id' => $id(4), 'name' => 'iPhone 13', 'brand' => $id(1), 'device' => $id(2), 'order' => 1],
            ['_id' => $id(5), 'name' => 'iPad Air 5', 'brand' => $id(1), 'device' => $id(3), 'order' => 2], ['_id' => $id(6), 'name' => 'iPad Pro 11', 'brand' => $id(1), 'device' => $id(3), 'order' => 1]];
        $snap = fn () => DB::table('ra_catalog_devices')->orderBy('id')->get()->toJson().DB::table('ra_device_brands')->orderBy('id')->get()->toJson().DB::table('ra_device_series')->orderBy('id')->get()->toJson();
        $before = $snap();

        $out = implode("\n", RaSptTabletFix::moves($shop, $devices, $models, false));
        $this->assertStringContainsString('2 models to move (preview: nothing changed)', $out);
        $this->assertStringContainsString('iPads: Phone -> Tablet (2)', $out);
        $this->assertSame($before, $snap());

        $out = implode("\n", RaSptTabletFix::moves($shop, $devices, $models, true));
        $this->assertStringContainsString('APPLIED: 2 models moved; 1 brand rows and 1 device types added; 1 series moved', $out);
        $tablet = DB::table('ra_device_types')->where('ra_shop_id', $shop)->where('name', 'Tablet')->value('id');
        $tabApple = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('device_type_id', $tablet)->value('id');
        foreach ([$m2, $m3] as $m) $this->assertEquals(['Tablet', $tablet, $tabApple], array_values((array) DB::table('ra_catalog_devices')->where('id', $m)->first(['device_type', 'device_type_id', 'device_brand_id'])));
        $this->assertEquals($phone, DB::table('ra_catalog_devices')->where('id', $m1)->value('device_type_id'));
        $this->assertEquals($tabApple, DB::table('ra_device_series')->where('id', $ipads)->value('device_brand_id'));
        $this->assertSame('Phone', DB::table('ra_catalog_devices')->where('id', $otherModel)->value('device_type'));
        $this->assertStringContainsString('0 models to move', implode("\n", RaSptTabletFix::moves($shop, $devices, $models, false)));

        // Model order: SPT order puts iPad Pro 11 first; the POS lists by name, so the iPads line differs.
        $steps = implode("\n", RaSptStepCheck::analyse($shop, [['_id' => $id(1), 'name' => 'Apple']], $devices, $models, [], []));
        $this->assertStringContainsString('Step 2 device types: MATCH', $steps);
        $this->assertStringContainsString('Step 6 model order: DIFFERS (2 SPT device lines, 1 in the same order', $steps);
        $this->assertStringContainsString('iPads (2 models): SPT starts iPad Pro 11, iPad Air 5 | POS starts iPad Air 5, iPad Pro 11', $steps);

        $this->assertSame(['UNDONE: 2 models put back.'], RaSptTabletFix::undo($shop));
        $this->assertSame($before, $snap());
        $this->assertFalse(DB::table('ra_device_types')->where('ra_shop_id', $shop)->where('name', 'Tablet')->exists());
        $this->assertSame(['Nothing to undo.'], RaSptTabletFix::undo($shop));
    }
}
