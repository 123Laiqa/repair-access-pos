<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    private const TABLE = 'ra_repair_services';

    public function up(): void
    {
        if (!Schema::hasColumn(self::TABLE,'device_id')) {
            Schema::table(self::TABLE, fn(Blueprint $t) => $t->foreignId('device_id')->nullable()->constrained('ra_catalog_devices')->restrictOnDelete());
        }
        if (!Schema::hasColumn(self::TABLE,'legacy_identity_only'))
            Schema::table(self::TABLE, fn(Blueprint $t) => $t->unsignedTinyInteger('legacy_identity_only')->nullable()->virtualAs('CASE WHEN device_id IS NULL THEN 1 ELSE NULL END'));
        if (!Schema::hasColumn('ra_catalog_devices','device_type_scope'))
            Schema::table('ra_catalog_devices', fn(Blueprint $t) => $t->unsignedBigInteger('device_type_scope')->virtualAs('COALESCE(device_type_id, 0)'));
        if (!Schema::hasIndex('ra_catalog_devices','ra_catalog_device_type_unique'))
            Schema::table('ra_catalog_devices', fn(Blueprint $t) => $t->unique(['ra_shop_id','brand','model','device_type_scope'],'ra_catalog_device_type_unique'));
        if (Schema::hasIndex('ra_catalog_devices','ra_catalog_device_unique'))
            Schema::table('ra_catalog_devices', fn(Blueprint $t) => $t->dropUnique('ra_catalog_device_unique'));
        // Install replacements before dropping the old uniqueness rule, also on nontransactional MySQL DDL.
        if (!Schema::hasIndex(self::TABLE,'ra_repair_service_device_unique'))
            Schema::table(self::TABLE, fn(Blueprint $t) => $t->unique(['ra_shop_id','device_id','repair_key'],'ra_repair_service_device_unique'));
        if (!Schema::hasIndex(self::TABLE,'ra_repair_service_brand_unique'))
            Schema::table(self::TABLE, fn(Blueprint $t) => $t->unique(['ra_shop_id','device_brand','model_key','repair_key','legacy_identity_only'],'ra_repair_service_brand_unique'));
        if (Schema::hasIndex(self::TABLE,'ra_repair_service_unique'))
            Schema::table(self::TABLE, fn(Blueprint $t) => $t->dropUnique('ra_repair_service_unique'));

        $key=static fn(string $v) => mb_strtolower(preg_replace('/\s+/u',' ',trim($v)));
        foreach (DB::table(self::TABLE)->distinct()->pluck('ra_shop_id') as $shop) {
            $map=[];
            foreach (DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->get(['id','brand','model']) as $device) {
                $name=$key($device->brand)."\0".$key($device->model);
                $map[$name]=array_key_exists($name,$map)?null:(int)$device->id;
            }
            $matches=[];
            $services=DB::table(self::TABLE)->where('ra_shop_id',$shop)->get(['id','device_id','device_brand','device_model','repair_name','repair_key']);
            foreach ($services as $row) {
                $device=$row->device_id??$map[$key($row->device_brand)."\0".$key($row->device_model)]??null;
                if (!$device) continue;
                $pair=$device."\0".$key($row->repair_name);
                $matches[$pair]=array_key_exists($pair,$matches)?null:[$row,$device];
            }
            foreach ($matches as $match) {
                if (!$match) continue;
                [$row,$device]=$match;
                if ($row->device_id!==null) continue;
                DB::table(self::TABLE)->where('ra_shop_id',$shop)->where('id',$row->id)->whereNull('device_id')
                    ->update(['device_id'=>$device]);
            }
        }
    }

    public function down(): void
    {
        // Restoring the old index could discard or collapse valid independent prices. Refuse before changing the schema.
        if (DB::table(self::TABLE)->groupBy('ra_shop_id','model_key','repair_key')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot restore model-only uniqueness while different brands have the same model and service.');
        }
        if (DB::table('ra_catalog_devices')->groupBy('ra_shop_id','brand','model')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot restore type-blind model uniqueness while two device types have matching brands and models.');
        }
        if (!Schema::hasIndex(self::TABLE,'ra_repair_service_unique'))
            Schema::table(self::TABLE, fn(Blueprint $t) => $t->unique(['ra_shop_id','model_key','repair_key'],'ra_repair_service_unique'));
        if (!Schema::hasIndex('ra_catalog_devices','ra_catalog_device_unique'))
            Schema::table('ra_catalog_devices', fn(Blueprint $t) => $t->unique(['ra_shop_id','brand','model'],'ra_catalog_device_unique'));
        Schema::table(self::TABLE, function (Blueprint $t) {
            $t->dropUnique('ra_repair_service_brand_unique');
            $t->dropUnique('ra_repair_service_device_unique');
        });
        Schema::table(self::TABLE, fn(Blueprint $t) => $t->dropColumn('legacy_identity_only'));
        Schema::table(self::TABLE, fn(Blueprint $t) => $t->dropConstrainedForeignId('device_id'));
        Schema::table('ra_catalog_devices', fn(Blueprint $t) => $t->dropUnique('ra_catalog_device_type_unique'));
        Schema::table('ra_catalog_devices', fn(Blueprint $t) => $t->dropColumn('device_type_scope'));
    }
};
