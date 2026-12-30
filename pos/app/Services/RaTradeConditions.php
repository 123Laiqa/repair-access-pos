<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tenant-owned Sell To Us condition definitions and their explicit model/variant prices. */
final class RaTradeConditions
{
    private function reject(string $message,string $field='condition'): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function fold(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u',' ',$text) ?? $text));
    }

    private function nameKey(string $name): string { return hash('sha256',$this->fold($name)); }

    private function flag(mixed $value): bool
    {
        $flag=filter_var($value,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
        if ($flag===null) $this->reject('Choose on or off.');
        return $flag;
    }

    private function lockShop(int $shop): void
    {
        abort_unless(DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first(['id']),404);
    }

    /** The caller keeps the shop lock through its catalogue deletion. */
    public function guardCatalogueRemoval(int $shop,string $kind,int $id,string $field='record'): void
    {
        if (!in_array($kind,['type','brand','model'],true)) throw new \InvalidArgumentException('Unknown catalogue target.');
        $this->lockShop($shop);
        if (DB::table('ra_trade_condition_scopes')->where('ra_shop_id',$shop)->where('scope_kind',$kind)->where('scope_id',$id)->lockForUpdate()->first(['id']))
            $this->reject('A Sell To Us condition uses this catalogue entry. Update its selected devices before removing it.',$field);
        if ($kind==='model' && DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('device_id',$id)->lockForUpdate()->first(['id']))
            $this->reject('This model has a Sell To Us price or price history. Keep the model and archive its offer if needed.',$field);
    }

    private function actor(int $shop,int $actor): void
    {
        abort_unless(DB::table('users')->where('id',$actor)->where('ra_shop_id',$shop)->whereNull('deleted_at')
            ->where('ra_status','active')->where('ra_role','owner')->exists(),403);
    }

    private function audit(int $shop,int $actor,string $type,array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$actor,'action'=>$type,
            'details'=>json_encode($details,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
    }

    public function reviewModels(int $shop): \Illuminate\Support\Collection
    {
        return $this->modelQuery($shop)->get()->keyBy('id');
    }

    private function modelQuery(int $shop): Builder
    {
        return DB::table('ra_catalog_devices as m')->leftJoin('ra_device_types as t',function ($j) {
            $j->on('t.id','=','m.device_type_id')->on('t.ra_shop_id','=','m.ra_shop_id');
        })->leftJoin('ra_device_brands as b',function ($j) {
            $j->on('b.id','=','m.device_brand_id')->on('b.ra_shop_id','=','m.ra_shop_id')->on('b.device_type_id','=','t.id');
        })->where('m.ra_shop_id',$shop)
            ->where(fn($q)=>$q->whereNull('m.device_type_id')->orWhereNotNull('t.id'))
            ->where(fn($q)=>$q->whereNull('m.device_brand_id')->orWhereNotNull('b.id'))
            ->select('m.id','m.model','m.active','t.id as type_id','b.id as brand_id')
            ->selectRaw('COALESCE(t.name,m.device_type) as type_name, COALESCE(b.name,m.brand) as brand_name');
    }

    private function model(int $shop,int $id,bool $lock=false): ?object
    {
        return $this->modelQuery($shop)->where('m.id',$id)->when($lock,fn($q)=>$q->lockForUpdate())->first();
    }

    private function loadDefinitions(int $shop,?int $id=null): array
    {
        $items=DB::table('ra_trade_conditions')->where('ra_shop_id',$shop)->when($id!==null,fn($q)=>$q->where('id',$id))
            ->orderBy('name')->orderBy('id')->get();
        $scopes=DB::table('ra_trade_condition_scopes')->where('ra_shop_id',$shop)->whereIn('trade_condition_id',$items->pluck('id'))
            ->orderBy('scope_kind')->orderBy('scope_id')->get()->groupBy('trade_condition_id');
        $list=[];
        foreach ($items as $v) {
            $targets=$scopes->get($v->id,collect())->map(fn($s)=>['kind'=>$s->scope_kind,'id'=>(int)$s->scope_id])->values()->all();
            $item=['id'=>(int)$v->id,'name'=>$v->name,'bullets'=>json_decode($v->bullets,true,512,JSON_THROW_ON_ERROR),
                'active'=>(bool)$v->active,'scope_mode'=>$v->scope_mode,'scopes'=>$targets];
            $item['version']=hash('sha256',json_encode([$shop,$v->revision,$item],JSON_THROW_ON_ERROR));
            $list[]=$item;
        }
        return $list;
    }

    public function definitions(int $shop): array { return $this->loadDefinitions($shop); }

    public function matches(array $condition,object $model): bool
    {
        if ($condition['scope_mode']==='global') return true;
        if ($condition['scope_mode']!=='selected') return false;
        foreach ($condition['scopes'] as $scope) {
            $value=match($scope['kind']) {'type'=>$model->type_id,'brand'=>$model->brand_id,'model'=>$model->id,default=>null};
            if ($value!==null && (int)$value===$scope['id']) return true;
        }
        return false;
    }

    public function applicable(int $shop,int $model,bool $activeOnly=true): array
    {
        $device=$this->model($shop,$model);
        if (!$device || ($activeOnly && !$device->active)) return [];
        return array_values(array_filter($this->definitions($shop),fn($def)=>(!$activeOnly||$def['active']) && $this->matches($def,$device)));
    }

    private function validTargets(int $shop,array $scopes): array
    {
        $targets=[];
        foreach ($scopes as $selection) {
            if (!is_array($selection) || !in_array($selection['kind']??null,['type','brand','model'],true)
                || !is_scalar($selection['id']??null) || !preg_match('/^[1-9][0-9]{0,17}$/D',(string)$selection['id']))
                $this->reject('Choose a valid device type, brand or model.','scopes');
            $targets[$selection['kind']][(int)$selection['id']]=true;
        }
        foreach ($targets as $kind=>$ids) {
            $ids=array_keys($ids);
            if ($kind==='model') $q=$this->modelQuery($shop)->whereIn('m.id',$ids)->select('m.id');
            elseif ($kind==='type') $q=DB::table('ra_device_types')->where('ra_shop_id',$shop)->whereIn('id',$ids)->select('id');
            else $q=DB::table('ra_device_brands as b')->join('ra_device_types as t',fn($j)=>$j->on('b.device_type_id','=','t.id')->on('b.ra_shop_id','=','t.ra_shop_id'))
                ->where('b.ra_shop_id',$shop)->whereIn('b.id',$ids)->select('b.id');
            if ($q->lockForUpdate()->get()->count()!==count($ids)) $this->reject('A selected catalogue entry is unavailable in this shop.','scopes');
        }
        return $targets;
    }

    public function save(int $shop,int $actor,array $data,?int $id=null,?string $expected=null): int
    {
        return DB::transaction(function () use($shop,$actor,$data,$id,$expected) {
            $this->lockShop($shop); $this->actor($shop,$actor);
            $old=$id===null?null:($this->loadDefinitions($shop,$id)[0]??null);
            if ($id!==null) {
                abort_unless($old,404);
                if (!$expected || !hash_equals($old['version'],$expected)) $this->reject('This condition changed. Reload it before saving.');
            }
            $name=is_string($data['name']??null)?trim($data['name']):'';
            if ($name==='' || mb_strlen($name)>80 || preg_match('/[\p{Cc}\p{Cf}]/u',$name)) $this->reject('Enter a condition name of 1–80 characters.','name');
            $key=$this->nameKey($name);
            if (DB::table('ra_trade_conditions')->where('ra_shop_id',$shop)->where('name_key',$key)->when($id!==null,fn($q)=>$q->where('id','<>',$id))->exists())
                $this->reject('This shop already has a condition with that name.','name');
            $lines=$data['bullets']??[];
            if (is_string($lines)) $lines=preg_split('/\R/u',$lines) ?: [];
            if (!is_array($lines)) $this->reject('Enter one description point per line.','bullets');
            $bullets=[];
            foreach ($lines as $line) {
                if (!is_string($line)) $this->reject('Use plain text for each description point.','bullets');
                $line=trim($line);
                if ($line==='') continue;
                if (mb_strlen($line)>500 || preg_match('/[\p{Cc}\p{Cf}]/u',$line)) $this->reject('Each description point may contain up to 500 plain-text characters.','bullets');
                $bullets[]=$line;
            }
            if (count($bullets)>30) $this->reject('Use up to 30 description points.','bullets');
            $mode=$data['scope_mode']??null; $scopes=$data['scopes']??[];
            if (!in_array($mode,['global','selected'],true) || !is_array($scopes) || ($mode==='selected')!==($scopes!==[]))
                $this->reject('Choose all devices or at least one selected device type, brand or model.','scopes');
            $targets=$this->validTargets($shop,$scopes);
            $values=['name'=>$name,'name_key'=>$key,'active'=>$this->flag($data['active']??true),'scope_mode'=>$mode,'legacy_seeded'=>false,
                'bullets'=>json_encode($bullets,JSON_THROW_ON_ERROR),'updated_at'=>now()];
            if ($id===null) $id=DB::table('ra_trade_conditions')->insertGetId($values+['ra_shop_id'=>$shop,'revision'=>1,'created_at'=>now()]);
            else DB::table('ra_trade_conditions')->where('id',$id)->where('ra_shop_id',$shop)->update($values+['revision'=>DB::raw('revision + 1')]);
            DB::table('ra_trade_condition_scopes')->where('ra_shop_id',$shop)->where('trade_condition_id',$id)->delete();
            foreach ($targets as $kind=>$ids) foreach (array_keys($ids) as $scopeId)
                DB::table('ra_trade_condition_scopes')->insert(['ra_shop_id'=>$shop,'trade_condition_id'=>$id,'scope_kind'=>$kind,'scope_id'=>$scopeId]);
            $this->audit($shop,$actor,$old?'trade_condition.updated':'trade_condition.created',['condition_id'=>$id,'scope_mode'=>$mode]);
            return (int)$id;
        },3);
    }

    public function archive(int $shop,int $actor,int $id,string $expected): void
    {
        DB::transaction(function () use($shop,$actor,$id,$expected) {
            $this->lockShop($shop); $this->actor($shop,$actor);
            $item=$this->loadDefinitions($shop,$id)[0]??null; abort_unless($item,404);
            if (!hash_equals($item['version'],$expected)) $this->reject('This condition changed. Reload it before archiving.');
            if (!$item['active']) return;
            DB::table('ra_trade_conditions')->where('ra_shop_id',$shop)->where('id',$id)
                ->update(['active'=>0,'legacy_seeded'=>false,'revision'=>DB::raw('revision + 1'),'updated_at'=>now()]);
            $this->audit($shop,$actor,'trade_condition.archived',['condition_id'=>$id]);
        },3);
    }

    public function resolveName(int $shop,int $model,string $name): array
    {
        $id=DB::table('ra_trade_conditions')->where('ra_shop_id',$shop)->where('name_key',$this->nameKey($name))->value('id');
        return $this->eligibleCondition($shop,$model,(int)$id);
    }

    private function eligibleCondition(int $shop,int $model,int $id): array
    {
        $condition=$id>0?($this->loadDefinitions($shop,$id)[0]??null):null;
        $device=$this->model($shop,$model);
        if (!$condition || !$condition['active'] || !$device || !$device->active || !$this->matches($condition,$device))
            $this->reject('Choose an active Sell To Us condition that applies to this model.','trade_condition_id');
        return $condition;
    }

    public function resolveLegacyName(int $shop,int $model,string $name,int $actor): array
    {
        return DB::transaction(function () use($shop,$model,$name,$actor) {
            $this->lockShop($shop); $this->actor($shop,$actor);
            $id=DB::table('ra_trade_conditions')->where('ra_shop_id',$shop)->where('name_key',$this->nameKey($name))->value('id');
            if (!$id) $id=$this->save($shop,$actor,['name'=>$name,'bullets'=>[],'active'=>true,'scope_mode'=>'selected',
                'scopes'=>[['kind'=>'model','id'=>$model]]]);
            return $this->eligibleCondition($shop,$model,(int)$id);
        },3);
    }

    private function spec(array $v): array
    {
        $out=[];
        foreach (['storage_gb','memory_gb'] as $k) {
            $value=$v[$k]??null;
            if ($value!==null && $value!=='') {
                if (!is_scalar($value) || !preg_match('/^\d{1,5}$/D',(string)$value) || (int)$value>65535)
                    $this->reject('Enter a valid capacity in GB.',$k);
                $value=(int)$value;
            } else $value=null;
            $out[]=$value;
        }
        $colour=$v['colour']??null;
        if ($colour!==null && (!is_string($colour) || mb_strlen($colour)>80)) $this->reject('Enter a colour of up to 80 characters.','colour');
        $out[]=$this->fold((string)$colour);
        return $out;
    }

    public function variantKey(int $model,int $conditionId,array $variant): string
    {
        return hash('sha256',json_encode([$model,$conditionId,$this->spec($variant)],JSON_THROW_ON_ERROR));
    }

    public function legacyKey(int $model,string $name,array $variant): string
    {
        return hash('sha256',json_encode([$model,$this->nameKey($name),$this->spec($variant)],JSON_THROW_ON_ERROR));
    }

    public function existingOffer(int $shop,int $model,int $conditionId,array $variant,bool $lock=false): ?object
    {
        return $this->findOffer($shop,$model,$conditionId,$variant,$lock);
    }

    private function findOffer(int $shop,int $model,int $conditionId,array $variant,bool $lock,?int $skipUnmapped=null): ?object
    {
        if ($lock) $this->lockShop($shop);
        $condition=$this->eligibleCondition($shop,$model,$conditionId);
        $key=$this->variantKey($model,$conditionId,$variant);
        $q=DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('device_id',$model)
            ->where(fn($q)=>$q->where('trade_condition_id',$conditionId)->orWhereNull('trade_condition_id'))
            ->whereNull('condition_replacement_id');
        [$storage,$memory]=$this->spec($variant);
        $rows=$q->where('storage_gb',$storage)->where('memory_gb',$memory)->when($lock,fn($q)=>$q->lockForUpdate())->get();
        $match=null;
        foreach ($rows as $v) {
            if ($skipUnmapped===(int)$v->id && $v->condition_review==='unmapped') continue;
            if ($v->trade_condition_id===null && $this->nameKey((string)$v->condition)!==$this->nameKey($condition['name'])) continue;
            if ($key!==$this->variantKey($model,$conditionId,(array)$v)) continue;
            if ($match || $v->condition_review!==null || $v->condition_variant_key!==$key)
                $this->reject('This condition price needs review in Sell To Us before it can be edited.','condition');
            $match=$v;
        }
        return $match;
    }

    public function valuationFields(int $shop,int $model,int $conditionId,array $variant,?int $exclude=null,bool $lock=false): array
    {
        if ($lock) $this->lockShop($shop);
        $cond=$this->eligibleCondition($shop,$model,$conditionId);
        $old=null;
        if ($exclude!==null) {
            $old=DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('id',$exclude)->when($lock,fn($q)=>$q->lockForUpdate())->first();
            abort_unless($old,404);
            if (in_array($old->condition_review,['ambiguous','superseded'],true)) $this->reject('Resolve this legacy price from the condition price review.');
        }
        $existing=$this->existingOffer($shop,$model,$conditionId,$variant,$lock);
        if ($existing && (int)$existing->id!==$exclude) $this->reject('A price already exists for this exact condition and variant, including Junk.');
        return ['trade_condition_id'=>$conditionId,'condition_variant_key'=>$this->variantKey($model,$conditionId,$variant),
            'condition_review'=>null,'condition_replacement_id'=>null,'grade'=>$old->grade??'','condition'=>$cond['name']];
    }

    /** Upgrade only rows which still lack the new association. Each tenant is atomically restartable. */
    public function backfillLegacy(?int $onlyShop=null): void
    {
        $shops=DB::table('ra_sell_valuations')->whereNull('trade_condition_id')->whereNull('condition_review')
            ->when($onlyShop!==null,fn($q)=>$q->where('ra_shop_id',$onlyShop))->distinct()->pluck('ra_shop_id');
        foreach ($shops as $shopId) {
            $shop=(int)$shopId;
            DB::transaction(function () use ($shop) {
                $tenant=DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first(['id']);
                $pending=DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->whereNull('trade_condition_id')->whereNull('condition_review');
                $preserve=['updated_at'=>DB::raw('updated_at')];
                if (!$tenant) { $pending->update(['condition_review'=>'unmapped']+$preserve); return; }
                $known=[]; $affected=[];
                $pending->chunkById(400,function ($rows) use($shop,&$known,&$affected,$preserve) {
                    $models=$this->modelQuery($shop)->whereIntegerInRaw('m.id',$rows->pluck('device_id')->all())->get()->keyBy('id');
                    foreach ($rows as $v) {
                        $model=$models->get($v->device_id);
                        $name=trim((string)$v->condition);
                        $rating=DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('id',$v->id);
                        if (!$model || $name==='' || mb_strlen($name)>80 || preg_match('/[\p{Cc}\p{Cf}]/u',$name)) {
                            $rating->update(['condition_review'=>'unmapped']+$preserve); continue;
                        }
                        try { $this->spec((array)$v); } catch (ValidationException) {
                            $rating->update(['condition_review'=>'unmapped']+$preserve); continue;
                        }
                        $nameKey=$this->nameKey($name);
                        if (!isset($known[$nameKey])) {
                            $q=DB::table('ra_trade_conditions')->where('ra_shop_id',$shop)->where('name_key',$nameKey);
                            $condition=$q->first();
                            if (!$condition) {
                                $id=DB::table('ra_trade_conditions')->insertGetId(['ra_shop_id'=>$shop,'name'=>$name,'name_key'=>$nameKey,
                                    'bullets'=>'[]','active'=>1,'scope_mode'=>'selected','legacy_seeded'=>1,'revision'=>1,'created_at'=>now(),'updated_at'=>now()]);
                                $condition=DB::table('ra_trade_conditions')->where('id',$id)->first();
                            }
                            $known[$nameKey]=$condition;
                        }
                        $condition=$known[$nameKey]; $id=(int)$condition->id;
                        if ($condition->legacy_seeded && $condition->scope_mode==='selected') {
                            DB::table('ra_trade_condition_scopes')->insertOrIgnore(['ra_shop_id'=>$shop,'trade_condition_id'=>$id,'scope_kind'=>'model','scope_id'=>$model->id]);
                        } else {
                            $def=$this->loadDefinitions($shop,$id)[0];
                            if (!$this->matches($def,$model)) { $rating->update(['condition_review'=>'unmapped']+$preserve); continue; }
                        }
                        $rating->update(['trade_condition_id'=>$id]+$preserve);
                        $affected[$id]=true;
                    }
                });
                foreach (array_keys($affected) as $id) {
                    $groups=[];
                    $prices=DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('trade_condition_id',$id)->whereNull('condition_replacement_id');
                    foreach ((clone $prices)->orderBy('id')->cursor() as $v) {
                        $key=$this->variantKey((int)$v->device_id,$id,(array)$v);
                        $groups[$key][]=['id'=>$v->id,'review'=>$v->condition_review,'key'=>$v->condition_variant_key];
                    }
                    foreach ($groups as $key=>$members) {
                        $first=$members[0];
                        if (count($members)>1 || $first['review']==='ambiguous') {
                            (clone $prices)->whereIntegerInRaw('id',array_column($members,'id'))
                                ->update(['condition_variant_key'=>null,'condition_review'=>'ambiguous']+$preserve);
                        } elseif ($first['key']!==$key) {
                            (clone $prices)->where('id',$first['id'])->update(['condition_variant_key'=>$key,'condition_review'=>null]+$preserve);
                        }
                    }
                }
            },3);
        }
    }

    public function conflicts(int $shop): array
    {
        $prices=DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('condition_review','ambiguous')->whereNull('condition_replacement_id')->orderBy('id')->get();
        $conditions=collect($this->definitions($shop))->keyBy('id');
        $models=$this->modelQuery($shop)->whereIntegerInRaw('m.id',$prices->pluck('device_id')->unique()->all())->get()->keyBy('id');
        $groups=[];
        foreach ($prices as $v) {
            $id=(int)$v->trade_condition_id; $model=$models->get($v->device_id); $condition=$conditions->get($id);
            if (!$model || !$condition) continue;
            $key=$this->variantKey((int)$v->device_id,$id,(array)$v);
            if (!isset($groups[$key])) $groups[$key]=['key'=>$key,'model_id'=>(int)$v->device_id,'model_name'=>$model->model,
                'model_brand'=>$model->brand_name,'model_type'=>$model->type_name,'condition_id'=>$id,'condition_name'=>$condition['name'],
                'storage_gb'=>$v->storage_gb,'memory_gb'=>$v->memory_gb,'colour'=>$v->colour,'rows'=>[]];
            $groups[$key]['rows'][]=['id'=>(int)$v->id,'grade'=>$v->grade,'condition'=>$v->condition,'offer_pence'=>(int)$v->offer_pence,
                'active'=>(bool)$v->active,'publish_website'=>(bool)$v->publish_website,'junked_at'=>$v->junked_at,'category_id'=>$v->category_id,
                'notes'=>$v->notes,'updated_at'=>$v->updated_at];
        }
        foreach ($groups as &$group) $group['version']=hash('sha256',json_encode([$shop,$conditions[$group['condition_id']]['version'],$group],JSON_THROW_ON_ERROR));
        unset($group);
        return array_values($groups);
    }

    private function unmappedDetails(object $row): array
    {
        $detail=(array)$row;
        $detail['version']=hash('sha256',json_encode($detail,JSON_THROW_ON_ERROR));
        $detail['reason']='The old model, condition scope or variant could not be matched. Select the correct model, condition and variant and enter the replacement offer.';
        return $detail;
    }

    public function unmapped(int $shop): array
    {
        return DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('condition_review','unmapped')->orderBy('id')
            ->get()->map(fn($row)=>$this->unmappedDetails($row))->all();
    }

    public function resolveUnmapped(int $shop,int $actor,int $sourceId,string $expected,int $model,int $conditionId,array $variant,int $offerPence,bool $active,bool $publish): int
    {
        if ($offerPence<0 || $offerPence>9999999999) $this->reject('Enter a valid replacement offer.','offer');
        return DB::transaction(function () use ($shop,$actor,$sourceId,$expected,$model,$conditionId,$variant,$offerPence,$active,$publish) {
            $this->lockShop($shop); $this->actor($shop,$actor);
            $old=DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('id',$sourceId)->where('condition_review','unmapped')
                ->whereNull('condition_replacement_id')->lockForUpdate()->first();
            if (!$old || !hash_equals($this->unmappedDetails($old)['version'],$expected)) $this->reject('This original price changed. Reload the price review.');
            $definition=$this->eligibleCondition($shop,$model,$conditionId);
            if ($this->findOffer($shop,$model,$conditionId,$variant,true,$sourceId))
                $this->reject('A price already exists for the selected model, condition and variant. Its price was preserved.');
            [$storage,$memory]=$this->spec($variant);
            $colour=trim((string)($variant['colour']??''));
            $new=DB::table('ra_sell_valuations')->insertGetId([
                'ra_shop_id'=>$shop,'device_id'=>$model,'trade_condition_id'=>$conditionId,'condition_variant_key'=>$this->variantKey($model,$conditionId,$variant),
                'grade'=>'','condition'=>$definition['name'],'storage_gb'=>$storage,'memory_gb'=>$memory,'colour'=>$colour===''?null:$colour,
                'offer_pence'=>$offerPence,'active'=>$active,'publish_website'=>$publish,'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('id',$sourceId)->update([
                'condition_review'=>'superseded','condition_replacement_id'=>$new,'updated_at'=>DB::raw('updated_at'),
            ]);
            $this->audit($shop,$actor,'trade_condition.price_remapped',['original_id'=>$sourceId,'replacement_id'=>$new,'offer_pence'=>$offerPence]);
            return (int)$new;
        },3);
    }

    public function resolveConflict(int $shop,int $actor,string $key,string $expected,int $offerPence,bool $active,bool $publish): int
    {
        if ($offerPence<0 || $offerPence>9999999999) $this->reject('Enter a valid replacement offer.','offer');
        return DB::transaction(function () use ($shop,$actor,$key,$expected,$offerPence,$active,$publish) {
            $this->lockShop($shop); $this->actor($shop,$actor);
            DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('condition_review','ambiguous')
                ->whereNull('condition_replacement_id')->orderBy('id')->lockForUpdate()->get(['id']);
            $group=collect($this->conflicts($shop))->firstWhere('key',$key);
            if (!$group || !hash_equals($group['version'],$expected)) $this->reject('These legacy prices changed. Reload the price review.');
            $c=$this->eligibleCondition($shop,$group['model_id'],$group['condition_id']);
            $ids=array_column($group['rows'],'id');
            $sameCategory=array_unique(array_column($group['rows'],'category_id'),SORT_REGULAR);
            $category=count($sameCategory)===1?reset($sameCategory):null;
            if ($category && !DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('id',$category)->where('active',1)->exists()) $category=null;
            $newId=DB::table('ra_sell_valuations')->insertGetId(['ra_shop_id'=>$shop,'device_id'=>$group['model_id'],'trade_condition_id'=>$c['id'],
                'condition_variant_key'=>$key,'grade'=>'','condition'=>$c['name'],'storage_gb'=>$group['storage_gb'],'memory_gb'=>$group['memory_gb'],
                'colour'=>$group['colour'],'category_id'=>$category?:null,'offer_pence'=>$offerPence,'active'=>$active,'publish_website'=>$publish,'created_at'=>now(),'updated_at'=>now()]);
            $marked=DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->whereIntegerInRaw('id',$ids)->where('condition_review','ambiguous')
                ->update(['condition_review'=>'superseded','condition_replacement_id'=>$newId,'updated_at'=>DB::raw('updated_at')]);
            if ($marked!==count($ids)) $this->reject('The source price records changed. Reload the price review.');
            $this->audit($shop,$actor,'trade_condition.price_conflict_resolved',['original_ids'=>$ids,'replacement_id'=>$newId,'offer_pence'=>$offerPence]);
            return (int)$newId;
        },3);
    }

    public function publishedOffers(int $shop,?int $valuationId=null,bool $lock=false): array
    {
        return $this->offers($shop,true,$valuationId,$lock);
    }

    public function offers(int $shop,bool $publishedOnly=true,?int $valuationId=null,bool $lock=false,?array $deviceIds=null): array
    {
        if ($lock) $this->lockShop($shop);
        $q=DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('active',1)->whereNull('junked_at')
            ->whereNull('condition_review')->whereNull('condition_replacement_id')->whereNotNull('condition_variant_key')->whereNotNull('trade_condition_id')->whereNotNull('offer_pence')
            ->when($publishedOnly,fn($q)=>$q->where('publish_website',true))
            ->when($valuationId!==null,fn($q)=>$q->where('id',$valuationId))
            ->when($deviceIds!==null,fn($q)=>$q->whereIntegerInRaw('device_id',$deviceIds))->orderBy('id');
        $prices=$q->when($lock,fn($q)=>$q->lockForUpdate())->get();
        if ($prices->isEmpty()) return [];
        $modelIds=$prices->pluck('device_id')->unique()->values()->all();
        $models=$this->modelQuery($shop)->where('m.active',1)->whereIntegerInRaw('m.id',$modelIds)
            ->when($publishedOnly,fn($q)=>$q->whereNotNull('t.id')->whereNotNull('b.id'))->get()->keyBy('id');
        $conditions=collect($this->definitions($shop))->keyBy('id');
        // Old writers could have inserted an unlinked row while a rolling deployment was in progress.
        $pending=DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->whereIntegerInRaw('device_id',$modelIds)->whereNull('condition_replacement_id')
            ->where(fn($q)=>$q->whereNull('condition_variant_key')->orWhereNotNull('condition_review'))->get();
        $unsafe=[];
        foreach ($pending as $v) {
            try {
                $unsafe[$this->legacyKey((int)$v->device_id,(string)$v->condition,(array)$v)]=true;
                if ($v->trade_condition_id) $unsafe[$this->variantKey((int)$v->device_id,(int)$v->trade_condition_id,(array)$v)]=true;
            } catch (ValidationException) { /* No representable matching variant. */ }
        }
        $items=[];
        foreach ($prices as $v) {
            $model=$models->get($v->device_id); $c=$conditions->get($v->trade_condition_id);
            if (!$model || !$c || !$c['active'] || !$this->matches($c,$model)) continue;
            $id=(int)$v->device_id;
            $key=$this->variantKey($id,$c['id'],(array)$v);
            if (!hash_equals($key,$v->condition_variant_key) || isset($unsafe[$key])
                || isset($unsafe[$this->legacyKey($id,$c['name'],(array)$v)]) || isset($unsafe[$this->legacyKey($id,(string)$v->condition,(array)$v)])) continue;
            $v->model_id=$id; $v->model_name=$model->model; $v->model_brand=$model->brand_name; $v->model_type=$model->type_name;
            $v->model_type_id=(int)$model->type_id; $v->model_brand_id=(int)$model->brand_id;
            $v->condition_name=$c['name']; $v->condition_bullets=$c['bullets']; $items[]=$v;
        }
        return $items;
    }
}
