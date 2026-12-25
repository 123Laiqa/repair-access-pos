<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RaRetailCatalogueController extends Controller
{
    private function shop(Request $request, bool $write = false): int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed() && $user->ra_shop_id, 403);
        abort_unless(in_array($user->ra_role, $write ? ['owner','manager'] : ['owner','manager','cashier','technician'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $user->ra_shop_id)->where('status','approved')->exists(), 403);
        return (int) $user->ra_shop_id;
    }

    private function product(int $shop, int $id): object
    {
        $product = DB::table('ra_products as p')
            ->join('ra_catalog_product_details as d', function ($join) {
                $join->on('d.product_id','=','p.id')->on('d.ra_shop_id','=','p.ra_shop_id');
            })->where('p.ra_shop_id',$shop)->where('p.id',$id)->where('d.channel','buy')
            ->select('p.*','d.category_id','d.device_id','d.brand as detail_brand','d.grade','d.condition','d.colour','d.storage_gb','d.memory_gb')->first();
        abort_unless($product,404);
        return $product;
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        $types = DB::table('ra_device_types')->where('ra_shop_id',$shop)->orderBy('name')->get();
        $brands = DB::table('ra_device_brands')->where('ra_shop_id',$shop)->orderByRaw(\App\Support\RaBrandOrder::sql('name'))->orderBy('name')->get();
        $models = DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('active',1)->orderByRaw(\App\Support\RaBrandOrder::sql('brand'))->orderBy('brand')->orderBy('model')->get();
        $categories = DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('active',1)->whereNotIn('id',DB::table('ra_category_junk')->where('ra_shop_id',$shop)->select('category_id'))->orderBy('name')->get();
        $junkIds = DB::table('ra_retail_junk')->where('ra_shop_id',$shop)->pluck('product_id')->map(fn($v)=>(int)$v)->all();
        $products = DB::table('ra_products as p')
            ->join('ra_catalog_product_details as d', function ($join) {
                $join->on('d.product_id','=','p.id')->on('d.ra_shop_id','=','p.ra_shop_id');
            })->leftJoin('ra_catalog_devices as m','m.id','=','d.device_id')
            ->where('p.ra_shop_id',$shop)->where('d.channel','buy')
            ->select('p.*','d.category_id','d.device_id','d.brand as detail_brand','d.grade','d.condition','d.colour','d.storage_gb','d.memory_gb','m.model as model_name')
            ->orderByDesc('p.id')->limit(300)->get();
        $images = DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type','retail')->get()->keyBy('entity_id');
        return view('ra.catalog.retail',compact('types','brands','models','categories','products','images','junkIds'));
    }

    private function validated(Request $request, int $shop, ?int $id = null): array
    {
        $data = $request->validate([
            'device_id'=>'required|integer','category_id'=>'required|integer','name'=>'required|string|max:180',
            'sku'=>'required|string|max:100','barcode'=>'nullable|string|max:120',
            'grade'=>'nullable|string|max:40','condition'=>'nullable|string|max:80','colour'=>'nullable|string|max:80',
            'storage_gb'=>'nullable|integer|min:0|max:65535','memory_gb'=>'nullable|integer|min:0|max:65535',
            'price'=>'required|numeric|min:0|max:1000000','cost'=>'required|numeric|min:0|max:1000000',
            'vat_bps'=>'required|in:0,500,2000','is_active'=>'nullable|boolean',
            'image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:3072'
        ]);
        $model = DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('id',$data['device_id'])->first();
        $category = DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('id',$data['category_id'])->first();
        if ($category && (!$category->active || DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$category->id)->exists())) throw ValidationException::withMessages(['category_id'=>'Restore this category before selecting it.']);
        if (!$model || !$category) throw ValidationException::withMessages(['device_id'=>'Choose a model and active shared category belonging to this shop.']);
        $duplicate = DB::table('ra_products')->where('ra_shop_id',$shop)->where('sku',trim($data['sku']));
        if ($id) $duplicate->where('id','!=',$id);
        if ($duplicate->exists()) throw ValidationException::withMessages(['sku'=>'This SKU already exists.']);
        return [$data,$model,$category];
    }

    private function saveImage(Request $request,int $shop,int $id): void
    {
        if (!$request->hasFile('image')) return;
        $path = $request->file('image')->store("repair-access/catalogue/{$shop}/retail",'public');
        if (!$path) throw ValidationException::withMessages(['image'=>'Could not save the image.']);
        try {
            $old = DB::transaction(function () use ($shop,$id,$path) {
                $query = DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type','retail')->where('entity_id',$id);
                $existing = (clone $query)->lockForUpdate()->first();
                if ($existing) $query->update(['path'=>$path,'updated_at'=>now()]);
                else DB::table('ra_catalog_media')->insert(['ra_shop_id'=>$shop,'entity_type'=>'retail','entity_id'=>$id,'path'=>$path,'created_at'=>now(),'updated_at'=>now()]);
                return $existing?->path;
            });
        } catch (\Throwable $e) { Storage::disk('public')->delete($path); throw $e; }
        if ($old && str_starts_with($old,"repair-access/catalogue/{$shop}/retail/")) Storage::disk('public')->delete($old);
    }

    private function persist(Request $request,int $shop,array $data,object $model,object $category,?int $id): int
    {
        $product = [
            'name'=>trim($data['name']),'sku'=>trim($data['sku']),'category'=>$category->name,
            'barcode'=>$data['barcode']??null,'price_pence'=>(int)round($data['price']*100),
            'cost_pence'=>(int)round($data['cost']*100),'vat_bps'=>(int)$data['vat_bps'],
            'serialized'=>1,'is_active'=>$request->boolean('is_active'),'updated_at'=>now()
        ];
        $details = [
            'ra_shop_id'=>$shop,'channel'=>'buy','category_id'=>$category->id,'device_id'=>$model->id,
            'brand'=>$model->brand,'grade'=>$data['grade']??null,'condition'=>$data['condition']??null,
            'colour'=>$data['colour']??null,'storage_gb'=>$data['storage_gb']??null,'memory_gb'=>$data['memory_gb']??null,
            'updated_at'=>now()
        ];
        return DB::transaction(function()use($shop,$id,$product,$details) {
            if ($id) {
                DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->update($product);
                DB::table('ra_catalog_product_details')->where('ra_shop_id',$shop)->where('product_id',$id)->update($details);
                return $id;
            }
            $newId = DB::table('ra_products')->insertGetId($product+['ra_shop_id'=>$shop,'publish_website'=>0,'created_at'=>now()]);
            DB::table('ra_catalog_product_details')->insert($details+['product_id'=>$newId,'created_at'=>now()]);
            return $newId;
        });
    }

    public function store(Request $request)
    {
        $shop=$this->shop($request,true);
        [$data,$model,$category]=$this->validated($request,$shop);
        $id=$this->persist($request,$shop,$data,$model,$category,null);
        $this->saveImage($request,$shop,$id);
        return redirect()->route('ra.retail.index')->with('message','Retail device saved. Add stock via Inventory.');
    }

    public function update(Request $request,int $id)
    {
        $shop=$this->shop($request,true);
        $existing=$this->product($shop,$id);
        $this->notJunk($shop,$id);
        [$data,$model,$category]=$this->validated($request,$shop,$id);
        // Keep serial tracking fixed for historical inventory; all retail devices remain serialised.
        abort_unless((bool)$existing->serialized,422,'This existing SKU is not serial-tracked; edit it using the legacy catalogue.');
        $this->persist($request,$shop,$data,$model,$category,$id);
        $this->saveImage($request,$shop,$id);
        return redirect()->route('ra.retail.index')->with('message','Retail device updated.');
    }

    public function archive(Request $request,int $id)
    {
        $shop=$this->shop($request,true);
        $this->product($shop,$id);
        $this->notJunk($shop,$id);
        DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->update(['is_active'=>0,'publish_website'=>0,'updated_at'=>now()]);
        return redirect()->route('ra.retail.index')->with('message','Retail SKU archived; inventory and sales history retained.');
    }

    private function notJunk(int $shop,int $id): void
    {
        abort_if(DB::table('ra_retail_junk')->where('ra_shop_id',$shop)->where('product_id',$id)->exists(),409,'This product is in Junk. Restore it before editing.');
    }

    private function owner(Request $request): int
    {
        $shop=$this->shop($request,true);
        abort_unless($request->user()->ra_role==='owner',403,'Only the shop owner can permanently delete Junk items.');
        return $shop;
    }

    public function moveToJunk(Request $request,int $id)
    {
        $shop=$this->shop($request,true);
        $p=$this->product($shop,$id);
        DB::transaction(function()use($shop,$id,$p,$request){
            DB::table('ra_retail_junk')->updateOrInsert(
              ['ra_shop_id'=>$shop,'product_id'=>$id],
              ['was_active'=>(bool)$p->is_active,'junked_by'=>$request->user()->id,'junked_at'=>now(),'created_at'=>now(),'updated_at'=>now()]
            );
            DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->update(['is_active'=>0,'publish_website'=>0,'updated_at'=>now()]);
        });
        return redirect()->route('ra.retail.index')->with('message','Product moved to Junk. It can be restored.');
    }

    public function restoreJunk(Request $request,int $id)
    {
        $shop=$this->shop($request,true);
        $this->product($shop,$id);
        DB::transaction(function()use($shop,$id){
            $junk=DB::table('ra_retail_junk')->where('ra_shop_id',$shop)->where('product_id',$id)->lockForUpdate()->first();
            abort_unless($junk,404);
            DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->update(['is_active'=>(bool)$junk->was_active,'publish_website'=>0,'updated_at'=>now()]);
            DB::table('ra_retail_junk')->where('id',$junk->id)->delete();
        });
        return redirect()->route('ra.retail.index')->with('message','Product restored from Junk.');
    }

    /** Fail closed: block purge for any dependent row, including serial, stock and sale references. */
    private function canPurge(int $shop,int $id): ?string
    {
        // Query FK metadata as well as common non-FK product identifiers.
        // In this app some tables reference ra_products via ra_product_id, not product_id.
        $foreignKeys = DB::select('SELECT DISTINCT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ?', ['ra_products']);
        $otherColumns = DB::select('SELECT DISTINCT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME IN (?,?)', ['product_id','ra_product_id']);
        $references = [];
        foreach (array_merge($foreignKeys,$otherColumns) as $reference) {
            $table=(string)$reference->TABLE_NAME;
            $column=(string)$reference->COLUMN_NAME;
            if (in_array($table,['ra_catalog_product_details','ra_retail_junk'],true) && $column==='product_id') continue;
            if ($table==='ra_products') continue;
            if (!preg_match('/^[A-Za-z0-9_]+$/D',$table) || !preg_match('/^[A-Za-z0-9_]+$/D',$column)) {
                return 'Unsafe product reference found; deletion refused.';
            }
            $references[$table.':'.$column]=[$table,$column];
        }
        foreach ($references as [$table,$column]) {
            // Even a zero-quantity stock row means an inventory record exists. Refuse deletion.
            if (DB::table($table)->where($column,$id)->exists()) {
                return 'Product has linked records in '.$table.'. Archive or keep it in Junk instead.';
            }
        }
        $row=DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->first();
        if (!$row) return 'Product not found.';
        foreach (['stock','stock_qty','stock_quantity','quantity','qty','quantity_on_hand','on_hand','available_stock'] as $field) {
            if (property_exists($row,$field) && (float)$row->$field !== 0.0) {
                return 'Product has stock. Reconcile inventory first.';
            }
        }
        return null;
    }

    public function permanentDelete(Request $request,int $id)
    {
        $shop=$this->owner($request);
        $this->product($shop,$id);
        $photo=null;
        DB::transaction(function()use($shop,$id,&$photo){
            $junk=DB::table('ra_retail_junk')->where('ra_shop_id',$shop)->where('product_id',$id)->lockForUpdate()->first();
            abort_unless($junk,404,'Move the product to Junk first.');
            $reason=$this->canPurge($shop,$id);
            if($reason)throw ValidationException::withMessages(['delete'=>$reason]);
            $photo=DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type','retail')->where('entity_id',$id)->first();
            DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type','retail')->where('entity_id',$id)->delete();
            DB::table('ra_catalog_product_details')->where('ra_shop_id',$shop)->where('product_id',$id)->delete();
            DB::table('ra_retail_junk')->where('id',$junk->id)->delete();
            DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->delete();
        });
        if($photo && str_starts_with($photo->path,"repair-access/catalogue/{$shop}/retail/"))Storage::disk('public')->delete($photo->path);
        return redirect()->route('ra.retail.index')->with('message','Unused product permanently deleted from Junk.');
    }

    public function image(Request $request,int $id)
    {
        $shop=$this->shop($request);
        $this->product($shop,$id);
        $photo=DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type','retail')->where('entity_id',$id)->first();
        abort_unless($photo && str_starts_with($photo->path,"repair-access/catalogue/{$shop}/retail/"),404);
        $disk=Storage::disk('public');
        abort_unless($disk->exists($photo->path),404);
        return response()->file($disk->path($photo->path),['Cache-Control'=>'private, max-age=60','X-Content-Type-Options'=>'nosniff']);
    }
}
