<?php

namespace App\Http\Controllers;

use App\Support\RaSpreadsheetFormActions;
use App\Support\RaStockSpreadsheet;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\InputBag;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RaSupplierFileController extends RaOperationsController
{
    use RaSpreadsheetFormActions;

    private const ROLES = ['owner', 'manager'];
    private const REQUIRED = ['sku','name','kind','category_id','price','cost','quantity'];
    private const OPTIONAL = ['model_ids','imei','source_date','vat_percent','barcode','brand','grade','condition','colour','storage_gb','memory_gb','accessory_type'];

    protected function fileIndexUrl(Request $request): string { return route('ra.supplier-files.index'); }

    private function page(array $data) {
        return view('ra.stock-files.new-products', $data + ['fields'=>[...self::REQUIRED,...self::OPTIONAL],'required'=>self::REQUIRED]);
    }

    public function index(Request $request) {
        return $this->page(['step'=>'start','branches'=>$this->branches($request,self::ROLES)]);
    }

    public function template(Request $request,string $format,RaStockSpreadsheet $sheet) {
        $this->member($request,self::ROLES);
        return $sheet->download($format,'new-supplier-products',[[...self::REQUIRED,...self::OPTIONAL]],'New products');
    }

    private function categories(int $shop) {
        return DB::table('ra_catalog_categories as c')->where('c.ra_shop_id',$shop)->where('c.active',true)
            ->whereNotIn('c.id',DB::table('ra_category_junk')->where('ra_shop_id',$shop)->select('category_id'));
    }

    private function models(int $shop) {
        return DB::table('ra_catalog_devices as m')->join('ra_device_types as t','m.device_type_id','=','t.id')
            ->join('ra_device_brands as b','m.device_brand_id','=','b.id')->whereColumn('b.device_type_id','t.id')
            ->where('m.ra_shop_id',$shop)->where('t.ra_shop_id',$shop)->where('b.ra_shop_id',$shop)->where('m.active',true);
    }

    public function references(Request $request,RaStockSpreadsheet $sheet) {
        $shop=$this->member($request,self::ROLES);
        return $sheet->streamCsv('shop-category-and-model-ids', function ($write) use ($shop) {
            $write(['reference_type','id','name','brand','device_type','parent_category_id']);
            foreach ($this->categories($shop)->orderBy('c.name')->orderBy('c.id')->cursor() as $row)
                $write(['category',$row->id,$row->name,'','',$row->parent_id]);
            foreach ($this->models($shop)->select('m.id','m.model','b.name as brand','t.name as type')->orderBy('t.name')->orderBy('b.name')->orderBy('m.model')->orderBy('m.id')->cursor() as $row)
                $write(['model',$row->id,$row->model,$row->brand,$row->type,'']);
        });
    }

    private function seal(Request $request,int $branch,string $stage,array $data): string {
        return Crypt::encryptString(json_encode(['purpose'=>'supplier-products-'.$stage,'actor'=>(int)$request->user()->id,
            'shop'=>(int)$request->user()->ra_shop_id,'branch'=>$branch,'expires'=>now()->addMinutes(30)->timestamp,'data'=>$data],JSON_THROW_ON_ERROR));
    }

    private function unseal(Request $request,string $stage): array {
        $shop=$this->member($request,self::ROLES);
        $request->validate(['token'=>'required|string|max:2000000']);
        try { $claim=json_decode(Crypt::decryptString($request->input('token')),true,512,JSON_THROW_ON_ERROR); }
        catch (DecryptException|\JsonException $error) { throw ValidationException::withMessages(['token'=>'Select your supplier file again.']); }
        abort_unless(($claim['purpose']??null)==='supplier-products-'.$stage && $claim['actor']===(int)$request->user()->id && $claim['shop']===$shop,403);
        if ($claim['expires']<now()->timestamp) throw ValidationException::withMessages(['token'=>'This preview expired. Select the file again.']);
        return [$this->branch($request,$claim['branch'],self::ROLES),$claim['data']];
    }

    public function columns(Request $request,RaStockSpreadsheet $sheet) {
        $request->validate(['branch_id'=>'required|integer','file'=>'required|file|max:2048']);
        $branch=$this->branch($request,(int)$request->branch_id,self::ROLES);
        $rows=$sheet->read($request->file('file'),12000);
        $headings=array_shift($rows);
        $suggestions=[];
        foreach ($headings as $column=>$title) {
            $field=strtolower(trim($title));
            if ($field==='serials') $field='imei';
            $suggestions[$field][]=$column;
        }
        $chosen=[];
        foreach ($suggestions as $field=>$matches) {
            if (count($matches)===1) $chosen[$field]=$matches[0];
        }
        return $this->page(['step'=>'columns','branch'=>$branch,'headings'=>$headings,'chosen'=>$chosen,
            'ambiguousImei'=>count($suggestions['imei']??[])>1,
            'token'=>$this->seal($request,$branch->id,'map',compact('rows','headings'))]);
    }

    private function invalid(string $text): never { throw ValidationException::withMessages(['file'=>$text]); }

    private function validateRow(array $r,int $shop,bool $lock): array {
        $rules=['sku'=>'required|string|max:100','name'=>'required|string|max:180','kind'=>'required|in:device,accessory',
            'category_id'=>'required|integer|min:1','quantity'=>'required|integer|min:0|max:10000',
            'price'=>['required','regex:/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/D','numeric','max:1000000'],
            'cost'=>['required','regex:/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/D','numeric','max:1000000'],
            'vat_percent'=>'nullable|in:0,5,20','source_date'=>'nullable|date_format:Y-m-d',
            'barcode'=>'nullable|string|max:120','brand'=>'nullable|string|max:100','grade'=>'nullable|string|max:40',
            'condition'=>'nullable|string|max:80','colour'=>'nullable|string|max:80','storage_gb'=>'nullable|integer|min:0|max:65535',
            'memory_gb'=>'nullable|integer|min:0|max:65535','accessory_type'=>'nullable|string|max:80'];
        Validator::make($r,$rules)->validate();
        foreach (['sku','name','barcode'] as $k) if (preg_match('/[\p{Cc}\p{Cf}]/u',$r[$k]??'')) $this->invalid("Remove control characters from {$k}.");
        $category=$this->categories($shop)->where('c.id',$r['category_id'])->when($lock,fn($q)=>$q->lockForUpdate())->first(['c.id','c.name']);
        if (!$category || mb_strlen($category->name)>100) $this->invalid('Choose an active shared category for this shop with a name up to 100 characters.');
        if (DB::table('ra_products')->where('ra_shop_id',$shop)->whereRaw('LOWER(sku) = ?',[mb_strtolower($r['sku'])])->exists())
            $this->invalid('SKU already exists. Use Stock spreadsheets to change its count.');
        $ids=($r['model_ids']??'')==='' ? [] : array_map('trim',explode('|',$r['model_ids']));
        foreach ($ids as $id) if (!preg_match('/^[1-9][0-9]{0,17}$/D',$id)) $this->invalid('Use numeric model IDs from your shop’s reference file, separated by |.');
        $ids=array_map('intval',$ids);
        if (count($ids)!==count(array_unique($ids)) || ($r['kind']==='device' && count($ids)!==1)) $this->invalid('A device needs exactly one model. Each accessory model may appear once.');
        if ($r['kind']==='accessory' && array_filter(['storage_gb','memory_gb','grade','colour','condition'],fn($k)=>isset($r[$k]) && $r[$k]!=='')) $this->invalid('Use device specifications only for device products.');
        if ($r['kind']==='device' && !empty($r['accessory_type'])) $this->invalid('Accessory type applies only to accessories.');
        $models=$ids ? $this->models($shop)->whereIn('m.id',$ids)->when($lock,fn($q)=>$q->lockForUpdate())
            ->get(['m.id','m.model','b.name as brand','t.name as device_type'])->keyBy('id') : collect();
        if ($models->count()!==count($ids)) $this->invalid('Select models enabled in this shop’s Device Library.');
        if ($r['kind']==='device' && ($r['brand']??'')!=='' && mb_strtolower($r['brand'])!==mb_strtolower($models[$ids[0]]->brand))
            $this->invalid('The device brand must match its selected Device Library model.');
        $serials=($r['serials']??'')==='' ? [] : array_map('trim',explode('|',$r['serials']));
        if (($r['kind']==='device' && count($serials)!==(int)$r['quantity']) || ($r['kind']==='accessory' && $serials))
            $this->invalid('Enter one IMEI per opening device, separated by |. Use its serial number if it has no IMEI. Leave this field blank for accessories.');
        $seen=[];
        foreach ($serials as $serial) {
            $key=mb_strtolower($serial);
            if ($serial==='' || $serial==='0' || mb_strlen($serial)>120 || preg_match('/[\p{Cc}\p{Cf}]/u',$serial) || isset($seen[$key])) $this->invalid('Each IMEI or serial number must be unique and contain 1–120 characters.');
            $seen[$key]=true;
        }
        if ($seen && DB::table('ra_serial_units')->where('ra_shop_id',$shop)->whereIn(DB::raw('LOWER(serial)'),array_keys($seen))->exists())
            $this->invalid('An IMEI or serial number is already recorded in this shop.');
        return ['ids'=>$ids,'serials'=>$serials,'category'=>$category->name,'brand'=>$r['kind']==='device' ? $models[$ids[0]]->brand : null,
            'models'=>array_map(fn($id)=>$models[$id]->brand.' '.$models[$id]->model,$ids)];
    }

    public function preview(Request $request) {
        [$branch,$upload]=$this->unseal($request,'map');
        $keys=[...self::REQUIRED,...self::OPTIONAL,'serials'];
        $rules=['map'=>['required','array:'.implode(',',$keys)],'duplicates'=>['required',Rule::in(['reject','skip-identical'])]];
        foreach ($keys as $field) $rules['map.'.$field]=[in_array($field,self::REQUIRED,true)?'required':'nullable','integer','min:0','max:'.(count($upload['headings'])-1)];
        $data=$request->validate($rules); $map=array_filter($data['map'],fn($v)=>$v!==null && $v!=='');
        // Keep already-open mapping forms working. The visible field is now IMEI.
        if (isset($map['serials'])) {
            if (isset($map['imei']) && (int)$map['imei']!==(int)$map['serials'])
                $this->invalid('Choose one source column for IMEI.');
            $map['imei']=$map['serials'];
            unset($map['serials']);
        }
        if (count($map)!==count(array_unique($map))) $this->invalid('Choose a different source column for each field.');
        $rows=[]; $issues=[]; $bySku=[]; $bySerial=[]; $skipped=0;
        foreach ($upload['rows'] as $i=>$line) {
            if (!array_filter($line,fn($v)=>trim($v)!=='')) continue;
            $r=[];
            foreach ($map as $field=>$column) {
                // Retain the sealed confirmation payload used by earlier releases.
                $r[$field==='imei' ? 'serials' : $field]=trim((string)($line[$column]??''));
            }
            try {
                $key=mb_strtolower($r['sku']);
                if (isset($bySku[$key])) {
                    if ($data['duplicates']==='skip-identical' && $bySku[$key]===$r) { $skipped++; continue; }
                    $this->invalid('Repeated SKU. Use one row per new product; list the device identifiers together in the IMEI column.');
                }
                $valid=$this->validateRow($r,(int)$branch->ra_shop_id,false);
                $seen=array_map('mb_strtolower',$valid['serials']);
                if (array_intersect($seen,array_keys($bySerial))) $this->invalid('Another item in this file uses the same IMEI or serial number.');
                foreach ($seen as $serial) $bySerial[$serial]=true;
                $bySku[$key]=$r;
                $rows[]=['line'=>$i+2,'fields'=>$r,'category'=>$valid['category'],'models'=>$valid['models']];
            } catch (ValidationException $error) { $issues[]=['line'=>$i+2,'sku'=>$r['sku'],'reason'=>implode(' ',array_merge(...array_values($error->errors())))]; }
        }
        if (!$rows && !$issues) $issues[]=['line'=>2,'sku'=>'','reason'=>'The file has no product rows.'];
        $token=$rows && !$issues ? $this->seal($request,$branch->id,'confirm',['id'=>(string)Str::uuid(),'rows'=>$rows]) : null;
        return $this->page(['step'=>'preview','branch'=>$branch,'rows'=>$rows,'issues'=>$issues,'skipped'=>$skipped,'confirmToken'=>$token,
            'headings'=>$upload['headings'],'token'=>$request->input('token'),'chosen'=>$map,'policy'=>$data['duplicates']]);
    }

    public function confirm(Request $request) {
        [$branch,$batch]=$this->unseal($request,'confirm');
        $request->validate(['confirmed'=>'accepted']);
        $shop=(int)$branch->ra_shop_id;
        try {
            $posted=DB::transaction(function () use ($request,$branch,$batch,$shop) {
                DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
                $saved=DB::table('ra_stock_file_batches')->where('id',$batch['id'])->lockForUpdate()->first();
                if ($saved) {
                    abort_unless((int)$saved->ra_shop_id===$shop && (int)$saved->ra_branch_id===$branch->id && (int)$saved->actor_id===(int)$request->user()->id,409);
                    return false;
                }
                $receipt=[];
                foreach ($batch['rows'] as $item) {
                    $r=$item['fields']; $line=$item['line'];
                    try {
                        $valid=$this->validateRow($r,$shop,true);
                        $isDevice=$r['kind']==='device';
                        $payload=array_filter($r,fn($v)=>$v!=='');
                        $payload+=['vat_bps'=>(int)($r['vat_percent']??0)*100,'is_active'=>1];
                        $payload['channel']=$isDevice?'buy':'accessories';
                        if ($isDevice) { $payload['device_id']=$valid['ids'][0]; $payload['brand']=$valid['brand']; } else $payload['device_ids']=$valid['ids'];
                        $inner=$request->duplicate([],$payload,[],[],[]);
                        if ($request->isJson()) $inner->setJson(new InputBag($payload));
                        if ($isDevice) app(RaCatalogueController::class)->product($inner);
                        else app(RaAccessoryManageController::class)->store($inner);
                        $product=DB::table('ra_products')->where('ra_shop_id',$shop)->where('sku',$r['sku'])->sole(['id']);
                        foreach ($valid['serials'] ?: [''] as $serial) {
                            $qty=$serial!=='' ? 1 : (int)$r['quantity'];
                            if ($qty) $this->recordStockAdjustment($request,$shop,$branch,['product_id'=>$product->id,'change'=>$qty,'serial'=>$serial,'reason'=>'opening_stock']);
                            $receipt[]=['sku'=>$r['sku'],'quantity'=>$qty,'serial'=>$serial,'source_date'=>$r['source_date']??'','current'=>0,'line'=>$line,'product_id'=>$product->id];
                        }
                    } catch (ValidationException $error) { $this->invalid('Row '.$line.' ('.$r['sku'].'): '.implode(' ',array_merge(...array_values($error->errors())))); }
                }
                DB::table('ra_stock_file_batches')->insert(['id'=>$batch['id'],'ra_shop_id'=>$shop,'ra_branch_id'=>$branch->id,'actor_id'=>$request->user()->id,'rows'=>json_encode($receipt,JSON_THROW_ON_ERROR),'created_at'=>now()]);
                return true;
            },3);
        } catch (UniqueConstraintViolationException $error) { $this->invalid('A SKU, IMEI or serial number was added after preview. Review a fresh file.'); }
        return redirect()->route('ra.stock-files.index')->with('message',$posted ? 'New products and opening stock saved. Receipt '.$batch['id'] : 'This supplier import was already saved.');
    }
}
