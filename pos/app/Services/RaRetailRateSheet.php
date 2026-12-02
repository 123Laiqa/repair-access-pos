<?php

namespace App\Services;

use App\Support\RaRepairServiceIdentity;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RaRetailRateSheet
{
    private const MODEL_FIELDS = ['model_id', 'device_type', 'brand', 'model'];

    public function headings(string $kind): array
    {
        return match ($kind) {
            'repair' => [...self::MODEL_FIELDS, 'service', 'price', 'category_id', 'active', 'publish_website', 'row_version'],
            'trade' => [...self::MODEL_FIELDS, 'condition', 'offer', 'storage_gb', 'memory_gb', 'colour', 'category_id', 'notes', 'active', 'publish_website', 'row_version'],
            default => throw new \InvalidArgumentException('Unknown price list'),
        };
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    private function models(int $shop): Builder
    {
        return DB::table('ra_catalog_devices as m')
            ->join('ra_device_brands as b', function ($join) {
                $join->on('b.id', '=', 'm.device_brand_id')->on('b.ra_shop_id', '=', 'm.ra_shop_id')
                    ->on('b.device_type_id', '=', 'm.device_type_id');
            })
            ->join('ra_device_types as t', function ($join) {
                $join->on('t.id', '=', 'm.device_type_id')->on('t.ra_shop_id', '=', 'm.ra_shop_id');
            })
            ->where('m.ra_shop_id', $shop)->select('m.id', 'm.model', 'b.name as brand', 't.name as device_type', 'm.active');
    }

    private function resolveModel(int $shop, array $fields, bool $lock): object
    {
        $query = $this->models($shop);
        if (isset($fields['model_id'])) {
            $query->where('m.id', $this->integer($fields['model_id'], 'model_id', 1));
        } elseif (!isset($fields['device_type'], $fields['brand'], $fields['model'])) {
            $this->reject('model_id', 'Enter a shop model ID or the complete device type, brand and model.');
        }
        foreach (['device_type' => 't.name', 'brand' => 'b.name', 'model' => 'm.model'] as $field => $column) {
            if (isset($fields[$field])) {
                $query->whereRaw('LOWER(TRIM('.$column.')) = ?', [$this->key($fields[$field])]);
            }
        }
        if ($lock) $query->lockForUpdate();
        $matches = $query->limit(2)->get();
        if ($matches->count() !== 1 || !(bool)$matches->first()->active) {
            $this->reject('model_id', 'Select one active model in this shop. Check the ID, device type, brand and model name.');
        }
        return $matches->first();
    }

    private function integer(string $value, string $field, int $minimum = 0, int $maximum = PHP_INT_MAX): int
    {
        if (!preg_match('/^(0|[1-9][0-9]{0,17})$/D', $value) || (int)$value < $minimum || (int)$value > $maximum) {
            $this->reject($field, 'Enter a whole number in the permitted range for '.$field.'.');
        }
        return (int)$value;
    }

    private function money(array $fields, string $field, int $maxPence): int
    {
        $value = $fields[$field] ?? '';
        if (!preg_match('/^([0-9]{1,8})(?:\.([0-9]{1,2}))?$/D', $value, $matches)) {
            $this->reject($field, 'Enter '.$field.' in pounds, with up to two decimal places.');
        }
        $amount = (int)$matches[1] * 100 + (int)str_pad($matches[2] ?? '', 2, '0');
        if ($amount > $maxPence) $this->reject($field, 'Amount exceeds the permitted maximum.');
        return $amount;
    }

    private function text(array $row, string $field, int $max, bool $required = true): ?string
    {
        $value = $row[$field] ?? null;
        if (($value === null && $required) || ($value !== null && mb_strlen($value) > $max)) {
            $this->reject($field, 'Enter a valid '.$field.' of up to '.$max.' characters.');
        }
        return $value;
    }

    private function flag(array $row, string $field, bool $default): bool
    {
        if (!isset($row[$field])) return $default;
        return match ($this->key($row[$field])) {
            '1', 'true', 'yes' => true,
            '0', 'false', 'no' => false,
            default => $this->reject($field, 'Use 1 or 0 for '.$field.'.'),
        };
    }

    private function category(int $shop, array $fields, $previous, bool $lock): ?int
    {
        if (!isset($fields['category_id'])) return $previous === null ? null : (int)$previous;
        $id = $this->integer($fields['category_id'], 'category_id');
        if ($id === 0) return null;
        $query = DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $id);
        if ((int)$previous !== $id) {
            $query->where('active', true)->whereNotIn('id', DB::table('ra_category_junk')->where('ra_shop_id', $shop)->select('category_id'));
        }
        if ($lock) $query->lockForUpdate();
        if (!$query->first()) $this->reject('category_id', 'Choose an active category from this shop.');
        return $id;
    }

    private function single(Builder $query, string $field, bool $lock): ?object
    {
        if ($lock) $query->lockForUpdate();
        $rows = $query->limit(2)->get();
        if ($rows->count() > 1) $this->reject($field, 'Multiple existing records match. Resolve the duplicate in the catalogue first.');
        return $rows->first();
    }

    private function trade(int $shop, object $model, array $row, bool $lock): array
    {
        $domain = app(RaTradeConditions::class);
        $name = $row['condition'] ?? $row['grade'] ?? '';
        if ($name==='') $this->reject('condition','Enter an active trade-in condition for this model.');
        $condition = $domain->resolveName($shop, (int)$model->id, $name);
        $conditionId = (int)$condition['id'];
        $variant = [];
        foreach (['storage_gb', 'memory_gb'] as $field) {
            $variant[$field] = isset($row[$field]) ? $this->integer($row[$field], $field, 0, 65535) : null;
        }
        $variant['colour'] = $this->text($row, 'colour', 80, false);
        $old = $domain->existingOffer($shop, (int)$model->id, $conditionId, $variant, $lock);
        if ($old && $old->junked_at !== null) $this->reject('model_id', 'This valuation is in Junk. Restore it in Sell To Us first.');
        if (isset($row['grade']) && $this->key($row['grade']) !== $this->key($name) && $this->key($row['grade']) !== $this->key($condition['name'])
            && (!$old || $this->key($row['grade']) !== $this->key((string)$old->grade))) {
            $this->reject('condition','The old grade and condition identify different offers. Use one managed condition in the current template.');
        }
        $notes = $this->text($row, 'notes', 3000, false);
        if ($old && ($notes === null || trim((string)$old->notes) === $notes)) $notes = $old->notes;
        $fields = ['offer_pence' => $this->money($row, 'offer', 9999999999),
            'category_id' => $this->category($shop, $row, $old->category_id ?? null, $lock),
            'active' => (int)$this->flag($row, 'active', (bool)($old->active ?? true)),
            'publish_website' => (int)$this->flag($row, 'publish_website', (bool)($old->publish_website ?? false)),
            'notes' => $notes];
        $identity = [$domain->variantKey((int)$model->id, $conditionId, $variant)];
        $insert = ['ra_shop_id'=>$shop, 'device_id'=>$model->id] + $variant;
        if (!$old) $insert += $domain->valuationFields($shop, (int)$model->id, $conditionId, $variant, null, $lock);
        $detail = implode(' · ', array_filter([$condition['name'], ...array_values($variant)], fn($value) => $value !== null));
        return [$identity, [['ra_sell_valuations', $old, $fields, $insert]], $detail, (object)['version'=>$condition['version']]];
    }

    private function repair(int $shop, object $model, array $row, bool $lock): array
    {
        $service = $this->text($row, 'service', 160);
        if (mb_strlen($model->model) > 130 || mb_strlen($model->brand) > 100) {
            $this->reject('model_id', 'The model or brand exceeds the counter service length limit.');
        }
        $repairKey = RaRepairServiceIdentity::key($service);
        $types = DB::table('ra_catalog_repair_types')->where('ra_shop_id', $shop)->where('device_id', $model->id);
        if ($lock) $types->lockForUpdate();
        $matches = $types->get()->filter(fn($entry) => RaRepairServiceIdentity::key($entry->name) === $repairKey);
        if ($matches->count() > 1) $this->reject('service', 'More than one existing repair price matches. Resolve the duplicate first.');
        $catalogue = $matches->first();
        $counter = $this->single(RaRepairServiceIdentity::query($shop, $model, $service), 'service', $lock);
        if (!$counter && !isset($row['model_id']) && RaRepairServiceIdentity::legacy($shop, $model->brand, $model->model, $service)) {
            $this->reject('model_id', 'An older service has an ambiguous device link. Enter the exact model ID to create its separate price.');
        }
        if ($counter && DB::table('ra_counter_repair_junk')->where('ra_shop_id', $shop)->where('repair_service_id', $counter->id)->exists()) {
            $this->reject('service', 'This counter service is in Junk. Restore it before importing prices.');
        }
        $price = $this->money($row, 'price', 10000000);
        $catalogueCategory = $this->category($shop, $row, $catalogue ? $catalogue->category_id : ($counter->category_id ?? null), $lock);
        $counterCategory = $this->category($shop, $row, $counter ? $counter->category_id : ($catalogue->category_id ?? null), $lock);
        $catalogueData = ['price_pence' => $price, 'category_id' => $catalogueCategory];
        $counterData = ['price_pence' => $price, 'category_id' => $counterCategory, 'device_id' => (int)$model->id,
            'is_active' => (int)$this->flag($row, 'active', (bool)($counter->is_active ?? !$catalogue)),
            'publish_website' => (int)$this->flag($row, 'publish_website', (bool)($counter->publish_website ?? false))];
        return [[$repairKey], [
            ['ra_catalog_repair_types', $catalogue, $catalogueData, ['ra_shop_id'=>$shop, 'device_id'=>$model->id, 'name'=>$service]],
            ['ra_repair_services', $counter, $counterData, ['ra_shop_id'=>$shop, 'device_brand'=>$model->brand,
                'device_model'=>$model->model, 'model_key'=>RaRepairServiceIdentity::key($model->model), 'repair_key'=>$repairKey, 'repair_name'=>$service]],
        ], $service];
    }

    private function differences(?object $old, array $fields): array
    {
        if (!$old) return $fields;
        return array_filter($fields, static function($value, $key) use ($old) {
            return $value === null || $old->$key === null ? $value !== $old->$key : (string)$old->$key !== (string)$value;
        }, ARRAY_FILTER_USE_BOTH);
    }

    private function identityHashes(string $kind, int $shop, int $modelId, array $identity, array $previous): array
    {
        $key = hash('sha256', json_encode([$shop, $kind, $modelId, $identity], JSON_THROW_ON_ERROR));
        foreach ($previous as $table => $record) {
            $previous[$table] = $record ? (array)$record : null;
            if ($record) ksort($previous[$table]);
        }
        return [$key, hash('sha256', json_encode([$key, $previous], JSON_THROW_ON_ERROR))];
    }

    /** Recreate the old export signature from the original fields of an unambiguously resolved valuation. */
    private function legacyTradeVersion(int $shop, object $record): string
    {
        $original=(array)$record;
        unset($original['trade_condition_id'], $original['condition_variant_key'], $original['condition_review'], $original['condition_replacement_id']);
        $oldIdentity=['grade'=>$this->key($record->grade), 'condition'=>$this->key($record->condition),
            'storage_gb'=>$record->storage_gb===null ? null : (int)$record->storage_gb,
            'memory_gb'=>$record->memory_gb===null ? null : (int)$record->memory_gb,
            'colour'=>$record->colour===null || trim($record->colour)==='' ? null : $this->key($record->colour)];
        [, $version]=$this->identityHashes('trade',$shop,(int)$record->device_id,$oldIdentity,['ra_sell_valuations'=>(object)$original]);
        return $version;
    }

    private function plan(string $kind, int $shop, array $input, bool $lock): array
    {
        $row = [];
        $columns=$this->headings($kind);
        if ($kind==='trade') $columns[]='grade';
        foreach ($columns as $column) {
            if (isset($input[$column]) && !is_scalar($input[$column])) $this->reject($column, 'Use one spreadsheet cell per field.');
            $value = $input[$column] ?? '';
            $value = is_bool($value) ? ($value ? '1' : '0') : trim((string)$value);
            if ($value !== '') $row[$column] = $value;
        }
        $model = $this->resolveModel($shop, $row, $lock);
        $plan=$kind === 'repair' ? $this->repair($shop, $model, $row, $lock) : $this->trade($shop, $model, $row, $lock);
        [$identity, $records, $detail]=$plan;
        $previous = [];
        $exists = false; $changed = false;
        foreach ($records as [$table, $old, $fields]) {
            $previous[$table] = $old;
            $exists = $exists || $old !== null;
            $changed = $changed || !$old || $this->differences($old, $fields) !== [];
        }
        $legacyVersion=null;
        if ($kind==='trade') {
            $previous['condition_definition']=$plan[3];
            if (isset($row['grade']) && $records[0][1]) $legacyVersion=$this->legacyTradeVersion($shop,$records[0][1]);
        }
        [$key, $version] = $this->identityHashes($kind, $shop, (int)$model->id, $identity, $previous);
        if (isset($row['row_version'])) {
            if (!$exists || (!hash_equals($version, $row['row_version']) && ($legacyVersion===null || !hash_equals($legacyVersion,$row['row_version'])))) {
                $this->reject('row_version', 'This exported price or its identifying fields have changed. Export a fresh sheet.');
            }
            if ($kind === 'repair') {
                // A read-only round trip must not create missing historic mirror rows or replace divergent old pricing.
                [$catalogueRow, $serviceRow] = $records;
                $public = $serviceRow[1];
                $current = $public ?? $catalogueRow[1];
                $requested = $serviceRow[2];
                $changed = (int)$current->price_pence !== $requested['price_pence']
                    || (string)($current->category_id ?? '') !== (string)($requested['category_id'] ?? '')
                    || (int)($public->is_active ?? 0) !== $requested['is_active']
                    || (int)($public->publish_website ?? 0) !== $requested['publish_website'];
                if (!$changed) $records = [];
            }
        }
        $description = ['key'=>$key, 'fingerprint'=>$version,
            'action'=>!$exists ? 'create' : ($changed ? 'update' : 'unchanged'), 'label'=>$model->brand.' '.$model->model.' · '.$detail];
        return [$description, $records];
    }

    public function preview(string $kind, int $shop, array $row): array
    {
        return $this->plan($kind, $shop, $row, false)[0];
    }

    public function write(string $kind, int $shop, array $row, string $expected): array
    {
        return DB::transaction(function () use($kind, $shop, $row, $expected) {
            $owner = DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            if (!$owner) $this->reject('model_id', 'The shop is unavailable.');
            [$description, $records] = $this->plan($kind, $shop, $row, true);
            if (!hash_equals($description['fingerprint'], $expected)) $this->reject('file', 'The catalogue changed after preview. Preview the file again.');
            foreach ($records as [$table, $old, $fields, $insert]) {
                if ($old && !$this->differences($old, $fields)) continue;
                if ($table === 'ra_repair_services') {
                    $device = (object)['id'=>$fields['device_id'], 'brand'=>$insert['device_brand'], 'model'=>$insert['device_model']];
                    RaRepairServiceIdentity::save($shop, $device, $old->repair_name ?? $insert['repair_name'], $fields);
                } elseif (!$old) {
                    DB::table($table)->insert($fields + $insert + ['created_at'=>now(), 'updated_at'=>now()]);
                } elseif ($changed = $this->differences($old, $fields)) {
                    DB::table($table)->where('ra_shop_id', $shop)->where('id', $old->id)->update($changed + ['updated_at'=>now()]);
                }
            }
            return $description;
        }, 3);
    }

    private function pounds(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string)($amount % 100), 2, '0', STR_PAD_LEFT);
    }

    private function modelFields(?object $model, $id, string $brand = '', string $name = ''): array
    {
        return ['model_id'=>$id ?? '', 'device_type'=>$model->device_type ?? '',
            'brand'=>$model->brand ?? $brand, 'model'=>$model->model ?? $name];
    }

    public function rows(string $kind, int $shop): iterable
    {
        $this->headings($kind);
        $models = $this->models($shop)->get()->keyBy('id');
        if ($kind === 'trade') {
            $domain=app(RaTradeConditions::class);
            $conditions=[];
            $valuations = DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->whereNull('junked_at')
                ->whereNotNull('trade_condition_id')->whereNotNull('condition_variant_key')
                ->whereNull('condition_review')->whereNull('condition_replacement_id');
            foreach ($valuations->orderBy('id')->cursor() as $v) {
                $model = $models->get($v->device_id);
                if (!$model || !$model->active) continue;
                $conditions[$model->id]??=collect($domain->applicable($shop,(int)$model->id))->keyBy('id');
                $condition=$conditions[$model->id]->get($v->trade_condition_id);
                if (!$condition) continue;
                $identity=[$domain->variantKey((int)$model->id,(int)$condition['id'],(array)$v)];
                [, $version] = $this->identityHashes('trade', $shop, (int)$model->id, $identity,
                    ['ra_sell_valuations'=>$v,'condition_definition'=>(object)['version'=>$condition['version']]]);
                yield $this->modelFields($model, $v->device_id) + [
                    'condition'=>$condition['name'], 'offer'=>$this->pounds((int)$v->offer_pence),
                    'storage_gb'=>$v->storage_gb ?? '', 'memory_gb'=>$v->memory_gb ?? '', 'colour'=>$v->colour ?? '',
                    'category_id'=>$v->category_id ?? '', 'notes'=>$v->notes ?? '', 'active'=>(int)$v->active,
                    'publish_website'=>(int)$v->publish_website, 'row_version'=>$version,
                ];
            }
            return;
        }

        $catalogue = DB::table('ra_catalog_repair_types')->where('ra_shop_id', $shop)->orderBy('id')->get()->keyBy('id');
        $catalogueKeys = [];
        foreach ($catalogue as $entry) {
            $catalogueKeys[$entry->device_id][RaRepairServiceIdentity::key($entry->name)] = $entry->id;
        }
        $legacyModels = [];
        foreach ($models as $model) $legacyModels[RaRepairServiceIdentity::textIdentity($model->brand, $model->model)][] = $model->id;
        $services = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->orderBy('id');
        $junk = DB::table('ra_counter_repair_junk')->where('ra_shop_id', $shop)->pluck('repair_service_id')->flip();
        $seen = [];
        foreach ($services->cursor() as $service) {
            $matching = $legacyModels[RaRepairServiceIdentity::textIdentity($service->device_brand, $service->device_model)] ?? [];
            $id = $service->device_id ?? (count($matching) === 1 ? $matching[0] : null);
            $entry = $catalogueKeys[$id][RaRepairServiceIdentity::key($service->repair_name)] ?? null;
            if ($entry !== null) $seen[$entry] = true;
            $model = $models->get($id);
            if ($junk->has($service->id) || !$model || !$model->active) continue;
            [, $version] = $this->identityHashes('repair', $shop, (int)$id, [RaRepairServiceIdentity::key($service->repair_name)],
                ['ra_catalog_repair_types'=>$catalogue->get($entry), 'ra_repair_services'=>$service]);
            yield $this->modelFields($model, $id, $service->device_brand, $service->device_model) + [
                'service'=>$service->repair_name, 'price'=>$this->pounds((int)$service->price_pence),
                'category_id'=>$service->category_id ?? '', 'active'=>(int)$service->is_active,
                'publish_website'=>(int)$service->publish_website, 'row_version'=>$version,
            ];
        }
        foreach ($catalogue as $entry) {
            $model = $models->get($entry->device_id);
            if (isset($seen[$entry->id]) || !$model || !$model->active) continue;
            [, $version] = $this->identityHashes('repair', $shop, (int)$model->id, [RaRepairServiceIdentity::key($entry->name)],
                ['ra_catalog_repair_types'=>$entry, 'ra_repair_services'=>null]);
            yield $this->modelFields($model, $entry->device_id) + [
                'service'=>$entry->name, 'price'=>$this->pounds((int)$entry->price_pence),
                'category_id'=>$entry->category_id ?? '', 'active'=>0, 'publish_website'=>0, 'row_version'=>$version,
            ];
        }
    }
}
