<?php
namespace PhoneSyndicateImport;

use App\Services\RaRetailRateSheet;
use App\Support\RaRepairServiceIdentity as Identity;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ShopRepairImport
{
    private const TYPE_ALIASES = [
        'mobile phones'=>['phones','phone','mobile phone','smartphones'],
        'tablets'=>['tablet'],
        'games consoles'=>['consoles','games console','gaming consoles','game consoles'],
    ];
    private int $virtual = -1;
    private array $types = [];
    private array $brands = [];
    private array $models = [];
    private array $known = [];
    private array $legacy = [];
    private array $modelCache = [];
    private array $messages = [];
    private array $decisions = [];
    private array $stats = ['types'=>0,'brands'=>0,'models'=>0,'rates_created'=>0,'rates_matched'=>0,
        'rates_conflicting'=>0,'duplicates_after_model_match'=>0,'source_conflicts_after_model_match'=>0,'models_for_review'=>0,'fixed_rows_deferred'=>0,'quote_rows'=>0,'from_rows'=>0,'model_only'=>0];

    private function __construct(private int $shop, private bool $write, bool $lock)
    {
        foreach (['ra_device_types'=>'types','ra_device_brands'=>'brands','ra_catalog_devices'=>'models'] as $table=>$property) {
            $query=DB::table($table)->where('ra_shop_id',$shop)->orderBy('id');
            // Share the same hierarchy locks as a point-of-sale import. All rows in these reads belong to this shop.
            if ($lock) $query->lockForUpdate();
            $this->$property=$query->get()->all();
        }
        $junk=DB::table('ra_counter_repair_junk')->where('ra_shop_id',$shop)->pluck('repair_service_id')->flip();
        foreach (['ra_catalog_repair_types'=>'catalog','ra_repair_services'=>'counter'] as $table=>$slot) {
            $query=DB::table($table)->where('ra_shop_id',$shop)->orderBy('id');
            if ($lock) $query->lockForUpdate();
            foreach ($query->get() as $row) {
                if (!$row->device_id) {
                    if ($slot==='counter') {
                        $this->legacy[self::label($row->device_brand,$row->device_model)][Identity::key($row->repair_name)] = true;
                    }
                    continue;
                }
                $label=Identity::key($slot==='counter' ? $row->repair_name : $row->name);
                if ($slot==='counter') $row->in_import_junk=$junk->has($row->id);
                $this->known[(int)$row->device_id][$label][$slot][]=$row;
            }
        }
    }

    /** Compare the model within its own brand and type; tolerate a redundant manufacturer prefix. */
    private static function label(string $brand,string $model): string
    {
        $brand=Identity::key($brand); $model=Identity::key($model);
        if (str_starts_with($model,$brand.' ')) $model=substr($model,strlen($brand)+1);
        return $brand."\0".$model;
    }

    public static function read(string $file): array
    {
        if (!is_file($file) || filesize($file)>8*1024*1024) throw new RuntimeException('Choose a CSV under 8 MiB.');
        $fh=fopen($file,'rb');
        try {
            $h=fgetcsv($fh,0,',','"','');
            if (!$h) throw new RuntimeException('CSV headings are missing.');
            $h[0]=preg_replace('/^\xEF\xBB\xBF/', '', $h[0]);
            $required=['category','brand','model','service','price_gbp','price_status','source_url'];
            if (array_diff($required,$h) || count(array_unique($h))!==count($h)) throw new RuntimeException('Unexpected CSV header.');
            $data=[]; $number=1;
            while (($values=fgetcsv($fh,0,',','"',''))!==false) {
                $number++;
                if (count($values)===1 && trim((string)$values[0])==='') continue;
                if (count($values)!==count($h) || $number>30001) throw new RuntimeException("Unexpected CSV structure at row $number.");
                $r=array_map(static fn($s)=>trim((string)$s),array_combine($h,$values));
                foreach (['category'=>100,'brand'=>100,'model'=>130,'service'=>160] as $field=>$max) {
                    if (!mb_check_encoding($r[$field],'UTF-8') || mb_strlen($r[$field])>$max
                        || preg_match('/[[:cntrl:]]/u',$r[$field]) || ($field!=='service' && $r[$field]==='')) {
                        throw new RuntimeException("Invalid $field at row $number.");
                    }
                }
                $price=$r['price_gbp']; $status=$r['price_status'];
                if (!in_array($status,['fixed','from','quote','model_only'],true)
                    || ($r['service']==='')!==($status==='model_only')) throw new RuntimeException("Unexpected status/service at row $number.");
                $pence=null;
                if (in_array($status,['fixed','from'],true)) {
                    if (!preg_match('/^([0-9]{1,6})(?:\.([0-9]{1,2}))?$/D',$price,$match)) throw new RuntimeException("Invalid price at row $number.");
                    $pence=100*(int)$match[1]+(int)str_pad($match[2]??'',2,'0');
                    if ($pence>10000000) throw new RuntimeException("Unsupported counter price at row $number.");
                } elseif ($price!=='') throw new RuntimeException("Unexpected amount at row $number.");
                $url=parse_url($r['source_url']);
                if (!filter_var($r['source_url'], FILTER_VALIDATE_URL) || !is_array($url)
                    || !in_array(strtolower($url['host']??''),['phonesyndicate.co.uk','www.phonesyndicate.co.uk'],true)
                    || !in_array($url['scheme']??'',['https','http'],true) || isset($url['user']) || isset($url['pass']) || isset($url['port'])) {
                    throw new RuntimeException("Unexpected source at row $number.");
                }
                $key=implode("\0",array_map([Identity::class,'key'],[$r['category'],$r['brand'],$r['model'],$r['service']]));
                $r['pence']=$pence; $r['line']=$number;
                if (isset($data[$key])) {
                    if ($data[$key]['pence']!==$pence || $data[$key]['price_status']!==$status || $data[$key]['source_url']!==$r['source_url']) {
                        throw new RuntimeException("Conflicting source values for rows {$data[$key]['line']} and $number.");
                    }
                    continue;
                }
                $data[$key]=$r;
            }
            if (!$data) throw new RuntimeException('The CSV has no entries.');
            return array_values($data);
        } finally {fclose($fh);}
    }

    public static function run(array $rows, string $mode, int $shopId, string $shopName, ?int $actor=null, ?string $token=null): array
    {
        if (!in_array($mode,['check','apply','verify'],true) || $shopId<1 || $shopName==='') throw new RuntimeException('Invalid mode or destination.');
        return DB::transaction(function() use($rows,$mode,$shopId,$shopName,$actor,$token) {
            $apply=$mode==='apply';
            $lookup=DB::table('ra_shops')->where('id',$shopId)->where('status','approved');
            if ($apply) $lookup->lockForUpdate();
            $shop=$lookup->first(['id','name']);
            if (!$shop || $shop->name!==$shopName) throw new RuntimeException('Shop ID and exact approved shop name must match.');
            if ($apply && !DB::table('users')->where('ra_shop_id',$shopId)->where('id',$actor)
                ->whereIn('ra_role',['owner','manager'])->where('ra_status','active')->whereNull('deleted_at')->lockForUpdate()->first(['id'])) {
                throw new RuntimeException('Apply requires the ID of an active owner or manager of this shop.');
            }
            $plan=(new self($shopId,false,$apply))->process($rows,$shop->name);
            if (!$apply) return $plan;
            if (!is_string($token) || !hash_equals($plan['review_token'],$token)) throw new RuntimeException('Dataset or existing catalogue changed. Run check again.');
            $s=$plan['counts'];
            if (!($s['models']+$s['rates_created'])) return $plan+['postcheck'=>$s];
            $result=(new self($shopId,true,true))->process($rows,$shop->name);
            $post=(new self($shopId,false,true))->process($rows,$shop->name);
            if ($post['counts']['models'] || $post['counts']['rates_created'] || $post['counts']['types'] || $post['counts']['brands']
                || $post['counts']['rates_matched']!==$s['rates_matched']+$s['rates_created']) throw new RuntimeException('Post-import readback failed. Transaction rolled back.');
            DB::table('ra_audit_logs')->insert(['actor_id'=>$actor,'ra_shop_id'=>$shopId,'action'=>'catalogue_csv.phonesyndicate_private',
                'details'=>json_encode(['review_token'=>$token,'counts'=>$result['counts']],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
            return $result+['postcheck'=>$post['counts']];
        },3);
    }

    private function lookup(array $rows,string $name,string $field='name'): array
    {
        return array_values(array_filter($rows,static fn($x)=>Identity::key($x->$field)===Identity::key($name)));
    }

    private function make(string $table,array $fields): object
    {
        $values=['ra_shop_id'=>$this->shop]+$fields+['updated_at'=>now(),'created_at'=>now()];
        return (object)(['id'=>$this->write ? DB::table($table)->insertGetId($values) : $this->virtual--]+$values);
    }

    /** Validate ambiguous/inactive/legacy entries before creating any missing parent. */
    private function resolve(array $r): object
    {
        [$name,$brand,$model]=[$r['category'],$r['brand'],$r['model']];
        $types=$this->lookup($this->types,$name);
        if (!$types) {
            foreach (self::TYPE_ALIASES[Identity::key($name)]??[] as $alias) {
                $types=array_merge($types,$this->lookup($this->types,$alias));
            }
        }
        if (count($types)>1) throw new \DomainException('multiple matching device types');
        $type=$types[0]??null;
        $brands=$type ? $this->lookup(array_filter($this->brands,fn($b)=>(int)$b->device_type_id===(int)$type->id),$brand) : [];
        if (count($brands)>1) throw new \DomainException('multiple matching brand entries');
        $maker=$brands[0]??null;
        $label=self::label($brand,$model);
        $matches=[];
        foreach ($this->models as $device) {
            if (self::label($device->brand,$device->model)!==$label) continue;
            if (!$device->device_type_id || !$device->device_brand_id) throw new \DomainException('incomplete existing device hierarchy');
            if ($type && (int)$device->device_type_id===(int)$type->id) {
                if (!$maker || (int)$device->device_brand_id!==(int)$maker->id) throw new \DomainException('conflicting existing device brand');
                $matches[]=$device;
            }
        }
        if (count($matches)>1) throw new \DomainException('multiple matching models');
        if ($matches) {
            if (!(int)$matches[0]->active) throw new \DomainException('model already exists but is inactive');
            return $matches[0];
        }
        if (isset($this->legacy[$label])) {
            throw new \DomainException('new model could reassign historical services without model IDs');
        }
        if (!$type) {
            $type=$this->make('ra_device_types',['name'=>$name]);
            $this->types[]=$type; $this->stats['types']++;
        }
        if (!$maker) {
            $maker=$this->make('ra_device_brands',['name'=>$brand,'device_type_id'=>$type->id]);
            $this->brands[]=$maker; $this->stats['brands']++;
        }
        $device=$this->make('ra_catalog_devices',['device_type_id'=>$type->id,'device_brand_id'=>$maker->id,'series_id'=>null,
            'category_id'=>null,'device_type'=>$type->name,'brand'=>$maker->name,'model'=>$model,'active'=>1]);
        $this->models[]=$device; $this->stats['models']++;
        return $device;
    }

    private function note(array $r,string $reason): void
    {
        $this->messages[]=['row'=>$r['line'],'category'=>$r['category'],'brand'=>$r['brand'],'model'=>$r['model'],
            'service'=>$r['service'],'reason'=>$reason];
    }

    /** Resolve source quotes against real shop rows. No business or data rows are written. */
    public static function resolvedQuotes(array $rows, int $shopId, string $shopName): array
    {
        return DB::transaction(function () use ($rows,$shopId,$shopName) {
            $verified=self::run($rows,'verify',$shopId,$shopName);
            $nodes=[];
            foreach ($verified['models'] as $node) {
                $nodes[implode("\0",[$node['category'],$node['brand'],$node['model']])]=$node;
            }
            $priced=[];
            foreach (['ra_repair_services'=>'repair_name','ra_catalog_repair_types'=>'name'] as $table=>$field) {
                foreach (DB::table($table)->where('ra_shop_id',$shopId)->whereNotNull('device_id')->get(['device_id',$field]) as $rate) {
                    $priced[$rate->device_id."\0".Identity::key($rate->$field)]=true;
                }
            }
            $legacy=[];
            foreach (DB::table('ra_repair_services')->where('ra_shop_id',$shopId)->whereNull('device_id')->get(['repair_name','device_brand','device_model']) as $old) {
                $legacy[self::label($old->device_brand,$old->device_model)][Identity::key($old->repair_name)] = true;
            }
            $offers=[];$skipped=0;$result=[];
            foreach ($rows as $r) {
                if ($r['price_status']==='model_only') continue;
                $path=implode("\0",array_map([Identity::class,'key'],[$r['category'],$r['brand'],$r['model']]));
                $node=$nodes[$path]??null;
                if (empty($node['model_id'])) {
                    if ($r['price_status']==='quote') $skipped++;
                    continue;
                }
                $key=$node['model_id']."\0".Identity::key($r['service']);
                $offers[$key][$r['price_status']][] = [$node,$r];
            }
            foreach ($offers as $key=>$variants) {
                if (empty($variants['quote'])) continue;
                if (isset($priced[$key]) || count($variants)>1) { $skipped+=count($variants['quote']); continue; }
                [$node,$r]=$variants['quote'][0];
                if (isset($legacy[self::label($node['brand_name'],$node['model_name'])][Identity::key($r['service'])])) {
                    $skipped+=count($variants['quote']); continue;
                }
                $result[]=['target_id'=>$shopId,'target_name'=>$shopName,'device_type'=>$node['type_name'],
                    'brand'=>$node['brand_name'],'model'=>$node['model_name'],'device_id'=>$node['model_id'],
                    'service'=>$r['service'],'price_status'=>'quote','source_url'=>$r['source_url']];
            }
            return ['rows'=>$result,'skipped'=>$skipped];
        });
    }

    private function process(array $rows,string $name): array
    {
        $paths = [];
        $resolvedOffers = [];
        foreach ($rows as $i => $r) {
            $path=implode("\0",array_map([Identity::class,'key'],[$r['category'],$r['brand'],$r['model']]));
            if (!array_key_exists($path,$this->modelCache)) {
                try {
                    $model=$this->resolve($r); $this->modelCache[$path]=$model;
                    $this->decisions[]=['model',$path,$model->id];
                } catch (\DomainException $e) {
                    $this->modelCache[$path]=null;
                    $this->decisions[]=['defer',$path,$e->getMessage()];
                    $this->stats['models_for_review']++; $this->note($r,$e->getMessage());
                }
            }
            $paths[$i] = $path;
            $model = $this->modelCache[$path];
            if ($model && $r['price_status'] !== 'model_only') {
                $offerKey = $model->id."\0".Identity::key($r['service']);
                $variant = $r['price_status'].'|'.($r['pence'] ?? '');
                $resolvedOffers[$offerKey][$variant] = true;
            }
        }
        $handled = [];
        foreach ($rows as $i => $r) {
            $path = $paths[$i];
            $status=$r['price_status'];
            if ($status!=='fixed') {
                $this->stats[$status==='model_only' ? $status : $status.'_rows']++;
                continue;
            }
            $model=$this->modelCache[$path];
            if (!$model) { $this->stats['fixed_rows_deferred']++; continue; }
            $key=Identity::key($r['service']);
            $offerKey = $model->id."\0".$key;
            if (count($resolvedOffers[$offerKey]) > 1) {
                $this->stats['source_conflicts_after_model_match']++;
                $this->note($r, 'conflicting source offers resolve to the same model and service; both retained for review');
                continue;
            }
            if (isset($handled[$offerKey])) {
                $this->stats['duplicates_after_model_match']++;
                continue;
            }
            $handled[$offerKey] = true;
            if (isset($this->legacy[self::label($model->brand,$model->model)][$key])) {
                $this->stats['fixed_rows_deferred']++;
                $this->note($r, 'a historical service with the same device and repair name has no model ID; retained for review');
                $this->decisions[]=['legacy_service',$path,$key];
                continue;
            }
            $known=$this->known[$model->id][$key]??[];
            if ($known) {
                $catalog=$known['catalog']??[]; $counter=$known['counter']??[];
                $matched=count($catalog)===1 && count($counter)===1 && !$counter[0]->in_import_junk && (int)$counter[0]->is_active
                    && (int)$catalog[0]->price_pence===$r['pence'] && (int)$counter[0]->price_pence===$r['pence'];
                $this->stats[$matched ? 'rates_matched' : 'rates_conflicting']++;
                if (!$matched) $this->note($r,'existing rate differs or is inactive, unpaired or in Junk; retained');
                $this->decisions[]=[$matched ? 'matched' : 'conflicting',$path,$key,
                    array_map(fn($item)=>[$item->id,$item->price_pence],$catalog),
                    array_map(fn($item)=>[$item->id,$item->price_pence,$item->is_active,$item->publish_website,$item->in_import_junk],$counter)];
                continue;
            }
            if ($this->write) {
                $rate=app(RaRetailRateSheet::class);
                $fields=['model_id'=>(string)$model->id,'service'=>$r['service'],'price'=>$r['price_gbp'],'active'=>'1','publish_website'=>'0'];
                $plan=$rate->preview('repair',$this->shop,$fields);
                if ($plan['action']!=='create') throw new RuntimeException("Existing entry changed for row {$r['line']}. Run check again.");
                $rate->write('repair',$this->shop,$fields,$plan['fingerprint']);
                $created=DB::table('ra_repair_services')->where('ra_shop_id',$this->shop)->where('device_id',$model->id)->where('repair_key',$key)
                    ->where('price_pence',$r['pence'])->where('is_active',1)->where('publish_website',0)->exists();
                if (!$created) throw new RuntimeException("Private POS rate readback failed for row {$r['line']}.");
            }
            $this->stats['rates_created']++;
            $this->decisions[]=['new',$path,$key];
        }
        $mappings=[];
        $typeNames=array_column($this->types,'name','id');
        $brandNames=array_column($this->brands,'name','id');
        foreach ($this->modelCache as $path=>$model) {
            [$category,$brand,$label]=explode("\0",$path);
            $mappings[]=['category'=>$category,'brand'=>$brand,'model'=>$label,
                'model_id'=>$model && $model->id>0 ? (int)$model->id : null,
                'type_name'=>$model ? $typeNames[$model->device_type_id] : null,
                'brand_name'=>$model ? $brandNames[$model->device_brand_id] : null,
                'model_name'=>$model?->model];
        }
        return ['shop_id'=>$this->shop,'shop_name'=>$name,'counts'=>$this->stats,'review'=>$this->messages,'models'=>$mappings,
            'review_token'=>hash('sha256',json_encode([$this->shop,$name,$rows,$this->decisions],JSON_THROW_ON_ERROR))];
    }
}
