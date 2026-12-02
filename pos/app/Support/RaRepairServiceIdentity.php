<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RaRepairServiceIdentity
{
    public static function key(string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)));
    }

    public static function textIdentity(string $brand, string $model): string
    {
        return self::key($brand)."\0".self::key($model);
    }

    public static function catalogueDeviceId(int $shop, string $brand, string $model): ?int
    {
        $ids = self::catalogueDeviceIds($shop,$brand,$model);
        return count($ids)===1 ? $ids[0] : null;
    }

    public static function catalogueDeviceIds(int $shop, string $brand, string $model): array
    {
        // Use identical Unicode and whitespace comparisons on MySQL and SQLite.
        $target = self::textIdentity($brand,$model);
        $matches = [];
        foreach (DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->orderBy('id')->cursor() as $row) {
            if (self::textIdentity($row->brand,$row->model) !== $target) continue;
            $matches[] = (int)$row->id;
            if (count($matches)>1) break;
        }
        return $matches;
    }

    public static function query(int $shop, object $device, string $repairName): Builder
    {
        $repairKey=self::key($repairName);
        $deviceRows=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('device_id',$device->id);
        $canonical=(clone $deviceRows)->where('repair_key',$repairKey);
        if ((clone $canonical)->exists()) return $canonical;
        $prior=(clone $deviceRows)->get(['id','repair_name'])->filter(fn($r)=>self::key($r->repair_name)===$repairKey);
        if ($prior->count()>1) throw ValidationException::withMessages(['repair_name'=>'Review the duplicate names already bound to this model.']);
        if ($prior->isNotEmpty()) return $deviceRows->where('id',$prior->first()->id);
        $legacy=self::legacy($shop,$device->brand,$device->model,$repairName);
        if ($legacy && self::catalogueDeviceId($shop,$device->brand,$device->model)===(int)$device->id) {
            return DB::table('ra_repair_services')->where('ra_shop_id',$shop)->whereNull('device_id')->where('id',$legacy->id);
        }
        return $canonical;
    }

    public static function legacy(int $shop, string $brand, string $model, string $repairName): ?object
    {
        $found=null;
        $identity=self::textIdentity($brand,$model);
        $repairKey=self::key($repairName);
        foreach (DB::table('ra_repair_services')->where('ra_shop_id',$shop)->whereNull('device_id')->orderBy('id')->cursor() as $row) {
            if (self::textIdentity($row->device_brand,$row->device_model)!==$identity || self::key($row->repair_name)!==$repairKey) continue;
            if ($found) throw ValidationException::withMessages(['repair_name'=>'More than one historical counter service matches. Review these prices before editing.']);
            $found=$row;
        }
        return $found;
    }

    public static function save(int $shop, object $device, string $name, array $values): int
    {
        DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('id',$device->id)->lockForUpdate()->firstOrFail();
        $query=self::query($shop,$device,$name);
        $row=$query->lockForUpdate()->first();
        $data=['device_id'=>$device->id,'model_key'=>self::key($device->model),'repair_key'=>self::key($name),
            'device_brand'=>$device->brand,'device_model'=>$device->model,'repair_name'=>$name,'updated_at'=>now()]+$values;
        if ($row) {
            DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$row->id)->update($data);
            return (int)$row->id;
        }
        return DB::table('ra_repair_services')->insertGetId(['ra_shop_id'=>$shop,'created_at'=>now()]+$data);
    }
}
