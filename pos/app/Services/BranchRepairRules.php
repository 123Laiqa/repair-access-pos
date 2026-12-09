<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class BranchRepairRules
{
    public const SCOPES = ['type' => 'Device types', 'brand' => 'Brands', 'model' => 'Models', 'service' => 'Repair services'];

    public static function options(int $shop, string $scope, string $query = '', ?array $ids = null): Collection
    {
        [$table, $columns] = match ($scope) {
            'type' => ['ra_device_types', ['name']],
            'brand' => ['ra_device_brands', ['name']],
            'model' => ['ra_catalog_devices', ['brand','model']],
            'service' => ['ra_repair_services', ['device_brand','device_model','repair_name']],
        };
        $rows = DB::table($table.' as t')->where('t.ra_shop_id', $shop)->select('t.id');
        foreach ($columns as $column) $rows->addSelect('t.'.$column);
        if ($scope === 'brand') {
            $rows->join('ra_device_types as dt','dt.id','=','t.device_type_id')
                ->where('dt.ra_shop_id',$shop)->addSelect('dt.name as device_type');
        }
        if ($scope === 'service') $rows->addSelect('t.price_pence');
        if ($ids !== null) $rows->whereIn('t.id',$ids);
        else {
            foreach (preg_split('/\s+/', trim($query), -1, PREG_SPLIT_NO_EMPTY) as $part) {
                $rows->where(function ($q) use ($columns, $part) {
                    foreach ($columns as $column) $q->orWhere('t.'.$column, 'like', '%'.$part.'%');
                });
            }
            $rows->limit(60);
        }
        return $rows->orderBy('t.'.$columns[0])->orderBy('t.id')->get()->mapWithKeys(function ($row) use ($columns) {
            $parts = array_map(fn($c) => $row->$c, $columns);
            if (isset($row->device_type)) $parts[] = $row->device_type;
            if (isset($row->price_pence)) $parts[] = '£'.number_format($row->price_pence/100,2);
            return [(int)$row->id => implode(' · ',array_filter($parts))];
        });
    }

    public static function index(int $shop): Collection
    {
        return DB::table('ra_branch_repair_rules')->where('ra_shop_id',$shop)->get()
            ->keyBy(fn($r) => "$r->ra_branch_id:$r->scope:$r->target_id");
    }

    public static function prices(Collection $rules, object $model, object $service, array $branches): array
    {
        $prices = [];
        $targets = ['type'=>$model->device_type_id,'brand'=>$model->device_brand_id,'model'=>$model->id,'service'=>$service->id];
        foreach ($branches as $branch) {
            foreach ($targets as $scope => $id) {
                if ($rules->get("$branch:$scope:$id")?->disabled) continue 2;
            }
            $override = $rules->get("$branch:service:$service->id");
            $prices[$branch] = (int)($override->price_pence ?? $service->price_pence);
        }
        return $prices;
    }
}
