<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_master_catalogue')) {
            Schema::create('ra_master_catalogue', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('parent_id')->default(0);
                $t->string('kind', 12);
                $t->string('name', 150);
                $t->unsignedInteger('sort_order')->default(100);
                $t->boolean('published')->default(false);
                $t->text('image_url')->nullable();
                $t->text('credit')->nullable();
                $t->text('source_url')->nullable();
                $t->unique(['parent_id','kind','name']);
            });
        }
        foreach (['ra_device_types','ra_device_brands','ra_device_series','ra_catalog_devices'] as $table) {
            if (!Schema::hasColumn($table, 'master_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->unsignedBigInteger('master_id')->nullable();
                    $t->unique(['ra_shop_id','master_id']);
                });
            }
        }
        // Pilot entries start as drafts. This migration creates no merchant records.
        foreach (require database_path('data/ra_catalogue_pilot.php') as [$kind,$parent,$name,$order,$image,$author,$source]) {
            $parentId = $parent === null ? 0 : $ids[$parent];
            $key = ['parent_id'=>$parentId,'kind'=>$kind,'name'=>$name];
            DB::table('ra_master_catalogue')->insertOrIgnore($key + ['sort_order'=>$order,'image_url'=>$image,'credit'=>$author,'source_url'=>$source]);
            $ids[($parent ? $parent.'/' : '').$name] = DB::table('ra_master_catalogue')->where($key)->value('id');
        }
    }

    public function down(): void
    {
        foreach (['ra_device_types','ra_device_brands','ra_device_series','ra_catalog_devices'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropUnique(['ra_shop_id','master_id']);
                $t->dropColumn('master_id');
            });
        }
        Schema::dropIfExists('ra_master_catalogue');
    }
};
