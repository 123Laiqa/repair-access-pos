<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Spreadsheet edits for existing shop-local Buy and Accessories catalogue records. */
final class RaRetailProductSheet
{
    public const NEW_PRODUCTS_HELP = 'For a new SKU, use Inventory → Stock spreadsheets → Import new products.';
    private const COMMON = ['sku','name','price_gbp','cost_gbp','website_price_gbp','category_id','category_name','barcode','brand',
        'vat_percent','active','website_visible'];
    private const DEVICE = ['model_id','model_path','grade','condition','colour','storage_gb','memory_gb'];
    private const ACCESSORY = ['model_ids','model_paths','accessory_type','compatibility','connector','wattage'];
    private const PRODUCT_FIELDS = ['name','price_pence','cost_pence','website_price_pence','barcode','vat_bps','is_active','publish_website'];
    private const DETAILS = ['brand','grade','condition','colour','storage_gb','memory_gb','accessory_type','compatibility','connector','wattage','extra_specs'];

    public function headings(string $kind): array
    {
        if (!in_array($kind,['buy','accessories'],true)) $this->invalid('Choose Buy or Accessories.');
        return [...self::COMMON,...($kind==='buy' ? self::DEVICE : self::ACCESSORY),'extra_specs_json','row_version'];
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['row'=>$message]);
    }

    private function products(int $shop,string $kind): Builder
    {
        return DB::table('ra_products as p')->join('ra_catalog_product_details as d',function ($join) {
            $join->on('d.product_id','=','p.id')->on('d.ra_shop_id','=','p.ra_shop_id');
        })->where('p.ra_shop_id',$shop)->where('d.channel',$kind)
            ->select('p.id as product_id','p.sku','p.category as legacy_category','d.category_id','d.device_id')
            ->addSelect(array_map(fn($k)=>'p.'.$k,self::PRODUCT_FIELDS))
            ->addSelect(array_map(fn($k)=>'d.'.$k,self::DETAILS))
            ->whereNotExists(function ($q) use ($kind) {
                $table=$kind==='buy' ? 'ra_retail_junk' : 'ra_accessory_junk';
                $q->selectRaw('1')->from($table.' as j')->whereColumn('j.product_id','p.id')->whereColumn('j.ra_shop_id','p.ra_shop_id');
            });
    }

    private function categories(int $shop): Builder
    {
        return DB::table('ra_catalog_categories as c')->leftJoin('ra_catalog_categories as parent',function ($join) {
            $join->on('parent.id','=','c.parent_id')->on('parent.ra_shop_id','=','c.ra_shop_id');
        })->where('c.ra_shop_id',$shop)->select('c.id','c.name','parent.name as parent_name','c.active','c.parent_id','parent.active as parent_active');
    }

    private function activeCategories(int $shop): Builder
    {
        return $this->categories($shop)->where('c.active',1)
            ->where(fn($q)=>$q->whereNull('c.parent_id')->orWhere('parent.active',1))
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('ra_category_junk as j')->where('j.ra_shop_id',$shop)
                ->where(fn($w)=>$w->whereColumn('j.category_id','c.id')->orWhereColumn('j.category_id','c.parent_id')));
    }

    private function models(int $shop): Builder
    {
        return DB::table('ra_catalog_devices as m')->leftJoin('ra_device_types as t',function ($join) {
            $join->on('t.id','=','m.device_type_id')->on('t.ra_shop_id','=','m.ra_shop_id');
        })->leftJoin('ra_device_brands as b',function ($join) {
            $join->on('b.id','=','m.device_brand_id')->on('b.ra_shop_id','=','m.ra_shop_id')->on('b.device_type_id','=','m.device_type_id');
        })->where('m.ra_shop_id',$shop)->select('m.id','m.model','m.active','m.device_brand_id','m.device_type_id')
            ->selectRaw('COALESCE(t.name,m.device_type) as type_name, COALESCE(b.name,m.brand) as brand_name');
    }

    private function eligibleModels(int $shop): Builder
    {
        return $this->models($shop)->where('m.active',1)->whereNotNull('t.id')->whereNotNull('b.id');
    }

    private function categoryPath(object $c): string
    {
        return implode(' / ',array_filter([(string)$c->parent_name,(string)$c->name],fn($s)=>$s!==''));
    }

    private function modelPath(object $m): string
    {
        return implode(' / ',array_filter([(string)$m->type_name,(string)$m->brand_name,(string)$m->model],fn($s)=>$s!==''));
    }

    private function money(int $pence): string
    {
        return intdiv($pence,100).'.'.str_pad((string)($pence%100),2,'0',STR_PAD_LEFT);
    }

    private function pence(string $text,string $field): int
    {
        if (!preg_match('/^([0-9]{1,7})(?:\.([0-9]{1,2}))?$/D',$text,$m)) $this->invalid("Enter {$field} in pounds with up to two decimal places.");
        $pence=((int)$m[1])*100+(int)str_pad($m[2]??'',2,'0');
        if ($pence>100000000 || ($field==='website_price_gbp' && $pence===0)) $this->invalid("Invalid {$field} amount. A website override must be positive; CLEAR removes it.");
        return $pence;
    }

    /** Load references for a page of products together. Re-read referenced rows inside the confirmation transaction. */
    private function states(int $shop,string $kind,array $records,bool $lock=false): array
    {
        $productIds=array_column($records,'product_id');
        $links=$kind==='accessories' ? DB::table('ra_accessory_model_links')->where('ra_shop_id',$shop)->whereIn('product_id',$productIds)
            ->orderBy('device_id')->when($lock,fn($q)=>$q->lockForUpdate())->get(['product_id','device_id'])->groupBy('product_id') : collect();
        $categoryIds=array_values(array_unique(array_filter(array_column($records,'category_id'))));
        $categories=$this->categories($shop)->whereIn('c.id',$categoryIds)->when($lock,fn($q)=>$q->lockForUpdate())->get()->keyBy('id');
        $modelIds=$kind==='buy' ? array_values(array_filter(array_column($records,'device_id'))) : $links->flatten(1)->pluck('device_id')->unique()->values()->all();
        $models=$this->models($shop)->whereIn('m.id',$modelIds)->when($lock,fn($q)=>$q->lockForUpdate())->get()->keyBy('id');
        $states=[];
        foreach ($records as $r) {
            $ids=$kind==='buy' ? ($r->device_id ? [(int)$r->device_id] : []) : $links->get($r->product_id,collect())->pluck('device_id')->map(fn($id)=>(int)$id)->values()->all();
            $cat=$categories->get($r->category_id);
            $row=['sku'=>$r->sku,'name'=>$r->name,'price_gbp'=>$this->money((int)$r->price_pence),'cost_gbp'=>$this->money((int)$r->cost_pence),
                'website_price_gbp'=>$r->website_price_pence===null?'':$this->money((int)$r->website_price_pence),
                'category_id'=>$cat?(string)$cat->id:'','category_name'=>$cat?$this->categoryPath($cat):'','barcode'=>(string)$r->barcode,'brand'=>(string)$r->brand,
                'vat_percent'=>(string) ((int)$r->vat_bps / 100),'active'=>$r->is_active?'1':'0','website_visible'=>$r->publish_website?'1':'0'];
            $known=array_values(array_filter($ids,fn($id)=>$models->has($id)));
            $paths=array_map(fn($id)=>$this->modelPath($models[$id]),$known);
            if ($kind==='buy') {
                $row+=['model_id'=>implode('|',$known),'model_path'=>implode(' | ',$paths)];
                foreach (['grade','condition','colour','storage_gb','memory_gb'] as $k) $row[$k]=(string)$r->$k;
            } else {
                $row+=['model_ids'=>implode('|',$known),'model_paths'=>implode(' | ',$paths)];
                foreach (['accessory_type','compatibility','connector','wattage'] as $k) $row[$k]=(string)$r->$k;
            }
            $row['extra_specs_json']=(string)$r->extra_specs;
            $row['row_version']=hash('sha256',json_encode([$shop,$kind,(int)$r->product_id,$r->legacy_category,$r->category_id,$ids,$row],JSON_THROW_ON_ERROR));
            $states[]=['record'=>$r,'ids'=>$ids,'row'=>$row];
        }
        return $states;
    }

    public function rows(string $kind,int $shop): iterable
    {
        $this->headings($kind);
        $after=0;
        do {
            $page=$this->products($shop,$kind)->where('p.id','>',$after)->orderBy('p.id')->limit(200)->get()->all();
            foreach ($this->states($shop,$kind,$page) as $state) {
                $after=(int)$state['record']->product_id;
                yield $state['row'];
            }
        } while (count($page)===200);
    }

    private function matchRef(int $shop,string $type,string $value,bool $numeric,bool $lock): object
    {
        $category=$type==='category';
        $q=$category?$this->activeCategories($shop):$this->eligibleModels($shop);
        $q->when($lock,fn($q)=>$q->lockForUpdate());
        if ($numeric) {
            if (!preg_match('/^[1-9][0-9]{0,17}$/D',$value)) $this->invalid("Invalid {$type} ID.");
            $q->where($category?'c.id':'m.id',(int)$value);
        } else {
            $parts=array_map('trim',explode(' / ',$value));
            $name=array_pop($parts);
            $q->where($category?'c.name':'m.model',$name);
            if ($category && $parts) $q->where('parent.name',array_pop($parts));
            if (!$category && $parts) $q->where('b.name',array_pop($parts));
            if (!$category && $parts) $q->where('t.name',array_pop($parts));
            if ($parts) $this->invalid("Use the full {$type} path shown in the export or its shop ID.");
        }
        $matches=$q->limit(2)->get();
        if ($matches->count()!==1) $this->invalid("The {$type} is unavailable or ambiguous. Choose an active entry in this shop by its ID or full path.");
        return $matches->first();
    }

    /** IDs and readable paths are alternatives. An exported, unchanged companion column doesn't veto an edit. */
    private function resolveRefs(int $shop,string $type,array $input,array $base,string $idKey,string $nameKey,bool $multiple,bool $lock): ?array
    {
        $specified=[];
        foreach ([$idKey=>true,$nameKey=>false] as $key=>$numeric) {
            $value=trim((string)($input[$key]??''));
            if ($value==='' || $value===$base[$key]) continue;
            if ($multiple && strcasecmp('GENERAL',$value)===0) { $specified[$key]=[]; continue; }
            $values=$multiple?array_map('trim',explode('|',$value)):[$value];
            $ids=[];
            foreach ($values as $val) {
                if ($val==='') $this->invalid("Remove an empty {$type} from the reference list.");
                $ref=$this->matchRef($shop,$type,$val,$numeric,$lock);
                if (isset($ids[$ref->id])) $this->invalid("The same {$type} appears twice.");
                $ids[$ref->id]=$ref;
            }
            ksort($ids,SORT_NUMERIC);
            $specified[$key]=$ids;
        }
        if (!$specified) return null;
        if (count($specified)===2 && array_keys($specified[$idKey])!==array_keys($specified[$nameKey])) $this->invalid("The {$type} IDs and paths identify different records.");
        return array_values(reset($specified));
    }

    private function plan(string $kind,int $shop,array $input,bool $lock): array
    {
        $headings=$this->headings($kind);
        foreach ($input as $key=>$value) {
            if (!in_array($key,$headings,true) || (!is_scalar($value) && $value!==null)) $this->invalid("Unsupported product column or value: {$key}.");
        }
        $sku=trim((string)($input['sku']??''));
        if ($sku==='' || mb_strlen($sku)>100) $this->invalid('Enter the existing product SKU. '.self::NEW_PRODUCTS_HELP);
        $r=$this->products($shop,$kind)->where('p.sku',$sku)->when($lock,fn($q)=>$q->lockForUpdate())->first();
        if (!$r) $this->invalid("SKU is unavailable in this shop’s {$kind} catalogue. ".self::NEW_PRODUCTS_HELP);
        $state=$this->states($shop,$kind,[$r],$lock)[0];
        $base=$state['row']; $product=[]; $details=[]; $links=null;
        foreach (['name'=>180,'barcode'=>120,'brand'=>100,'grade'=>40,'condition'=>80,'colour'=>80,'accessory_type'=>80,'compatibility'=>180,'connector'=>80,'wattage'=>40] as $key=>$length) {
            $raw=(string)($input[$key]??'');
            if (trim($raw)==='' || $raw===($base[$key]??'')) continue;
            $value=trim($raw);
            if (mb_strlen($value)>$length || preg_match('/[\p{Cc}\p{Cf}]/u',$value)) $this->invalid("Invalid text or length for {$key}.");
            if ($value!==($base[$key]??'')) {
                if ($key==='name'||$key==='barcode') $product[$key]=$value;
                else $details[$key]=$value;
            }
        }
        foreach (['price_gbp'=>'price_pence','cost_gbp'=>'cost_pence','website_price_gbp'=>'website_price_pence'] as $field=>$column) {
            $value=trim((string)($input[$field]??''));
            if ($value==='' || $value===$base[$field]) continue;
            $pence=$field==='website_price_gbp' && strcasecmp($value,'CLEAR')===0 ? null : $this->pence($value,$field);
            if ($pence!==($r->$column===null?null:(int)$r->$column)) $product[$column]=$pence;
        }
        foreach (['active'=>'is_active','website_visible'=>'publish_website'] as $field=>$col) {
            $value=trim(strtolower((string)($input[$field]??'')));
            if ($value==='' || $value===$base[$field]) continue;
            if (!in_array($value,['0','1','no','yes'],true)) $this->invalid("Use yes or no for {$field}.");
            $on=in_array($value,['1','yes'],true)?1:0;
            if ($on!==(int)$r->$col) $product[$col]=$on;
        }
        $vat=trim((string)($input['vat_percent']??''));
        if ($vat!=='' && $vat!==$base['vat_percent']) {
            if (!in_array($vat,['0','5','20'],true)) $this->invalid('VAT must be 0, 5 or 20.');
            $product['vat_bps']=(int)$vat*100;
        }
        foreach (['storage_gb','memory_gb'] as $key) {
            $v=trim((string)($input[$key]??''));
            if ($v==='' || $v===($base[$key]??'')) continue;
            if (!preg_match('/^[0-9]{1,5}$/D',$v) || (int)$v>65535) $this->invalid("Invalid {$key} quantity.");
            if ($r->$key===null || (int)$r->$key!==(int)$v) $details[$key]=(int)$v;
        }
        $json=(string)($input['extra_specs_json']??'');
        if ($json!=='' && $json!==$base['extra_specs_json']) {
            try { $obj=json_decode($json,false,128,JSON_THROW_ON_ERROR); }
            catch (\JsonException) { $this->invalid('Extra specs must be a JSON object.'); }
            if (strlen($json)>2000 || !is_object($obj)) $this->invalid('Use a JSON object up to 2,000 bytes for extra specs.');
            $normalized=json_encode($obj,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            if ($r->extra_specs===null || json_decode($r->extra_specs)!=$obj) $details['extra_specs']=$normalized;
        }
        $category=$this->resolveRefs($shop,'category',$input,$base,'category_id','category_name',false,$lock);
        if ($category!==null && (int)$r->category_id!==(int)$category[0]->id) {
            if (mb_strlen($category[0]->name)>100) $this->invalid('The category name exceeds the product category field.');
            $details['category_id']=(int)$category[0]->id;
            $product['category']=$category[0]->name;
        }
        $many=$kind==='accessories';
        $models=$this->resolveRefs($shop,'model',$input,$base,$many?'model_ids':'model_id',$many?'model_paths':'model_path',$many,$lock);
        if ($models!==null) {
            $ids=array_map(fn($m)=>(int)$m->id,$models);
            if ($ids!==$state['ids']) {
                if ($many) $links=$ids;
                else {
                    $details['device_id']=$ids[0];
                    if (isset($details['brand']) && strcasecmp($details['brand'],$models[0]->brand_name)!==0) $this->invalid('Device brand conflicts with the selected model.');
                    $details['brand']=$models[0]->brand_name;
                }
            }
        }
        if (!$many && isset($details['brand']) && !isset($details['device_id']) && $r->device_id) {
            $model=$this->models($shop)->where('m.id',$r->device_id)->when($lock,fn($q)=>$q->lockForUpdate())->first();
            if (!$model || strcasecmp($model->brand_name,$details['brand'])!==0) $this->invalid('Device brand must match its linked model.');
            if ($model->brand_name===$r->brand) unset($details['brand']); else $details['brand']=$model->brand_name;
        }
        $action=($product||$details||$links!==null)?'update':'unchanged';
        $version=trim((string)($input['row_version']??''));
        if ($version!=='' && !preg_match('/^[a-f0-9]{64}$/D',$version)) $this->invalid('Invalid exported row version.');
        if ($version!=='' && $action!=='unchanged' && !hash_equals($base['row_version'],$version)) $this->invalid('The product changed since export. Download its current details before editing.');
        return ['result'=>['key'=>mb_strtolower($r->sku),'fingerprint'=>$base['row_version'],'action'=>$action,'label'=>$r->sku.' · '.$r->name],
            'id'=>(int)$r->product_id,'product'=>$product,'details'=>$details,'links'=>$links,'prior_links'=>$state['ids']];
    }

    public function preview(string $kind,int $shop,array $row): array
    {
        return $this->plan($kind,$shop,$row,false)['result'];
    }

    public function write(string $kind,int $shop,array $row,string $expected): array
    {
        return DB::transaction(function () use ($kind,$shop,$row,$expected) {
            $plan=$this->plan($kind,$shop,$row,true);
            if (!hash_equals($expected,$plan['result']['fingerprint'])) $this->invalid('The product changed after preview. Preview the file again.');
            if ($plan['result']['action']==='unchanged') return $plan['result'];
            $scope=['ra_shop_id'=>$shop,'product_id'=>$plan['id']]; $now=now();
            if ($plan['product']) DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$plan['id'])->update($plan['product']+['updated_at'=>$now]);
            if ($plan['details']) DB::table('ra_catalog_product_details')->where($scope)->where('channel',$kind)->update($plan['details']+['updated_at'=>$now]);
            if ($plan['links']!==null) {
                $remove=array_diff($plan['prior_links'],$plan['links']);
                if ($remove) DB::table('ra_accessory_model_links')->where($scope)->whereIn('device_id',$remove)->delete();
                foreach (array_diff($plan['links'],$plan['prior_links']) as $model)
                    DB::table('ra_accessory_model_links')->insert($scope+['device_id'=>$model,'created_at'=>$now,'updated_at'=>$now]);
            }
            return $plan['result'];
        });
    }
}
