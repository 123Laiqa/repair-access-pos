<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/** W68: private, supplier-submitted, admin-moderated product image; never stock/payment changes. */
class RaWholesaleProductImagesController extends Controller
{
    private function actor(Request $r, string $role): int {
        $u=$r->user();abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_role===$role,403);
        if($role==='super_admin')return 0;
        abort_unless($u->ra_shop_id && RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
        return (int)$u->ra_shop_id;
    }
    private function ready(): void {
        foreach(['ra_wholesale_product_images','ra_wholesale_products','ra_wholesale_supplier_applications','ra_shops'] as $tbl)
            abort_unless(Schema::hasTable($tbl),503,'W68 requires marketplace tables and migration.');
    }
    private function supplier(Request $r): int {
        $shop=$this->actor($r,'owner');$this->ready();
        abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->where('status','approved')->exists(),403);
        return $shop;
    }
    private function product(int $id,int $shop) {
        $p=DB::table('ra_wholesale_products')->where('id',$id)->where('ra_shop_id',$shop)->whereIn('status',['approved','paused'])->first();
        abort_unless($p,404);return $p;
    }
    public function index(Request $r) {
        $shop=$this->supplier($r);
        $items=DB::table('ra_wholesale_products')->where('ra_shop_id',$shop)->whereIn('status',['approved','paused'])->orderByDesc('id')->paginate(30);
        $history=DB::table('ra_wholesale_product_images as i')->join('ra_wholesale_products as p','p.id','=','i.product_id')->where('i.supplier_shop_id',$shop)->where('p.ra_shop_id',$shop)->select('i.*','p.sku','p.name')->orderByDesc('i.id')->limit(30)->get();
        return view('ra.wholesale.w68-supplier-images',compact('items','history'));
    }
    public function submit(Request $r,int $id) {
        $shop=$this->supplier($r);$this->product($id,$shop);
        $data=$r->validate(['image'=>['required','file','mimes:jpeg,jpg,png,webp','max:2048']]);
        $file=$data['image'];$input=$file->getRealPath();
        $info=@getimagesize($input);
        if(!$info || !in_array($info['mime'],['image/jpeg','image/png','image/webp'],true) || $info[0]<100 || $info[1]<100 || $info[0]>5000 || $info[1]>5000 || $info[0]*$info[1]>12000000)
            return back()->with('error','Invalid image. Use JPG, PNG or WebP, 100–5000px and max 12MP.');
        // Decode and re-encode to strip embedded metadata and prevent arbitrary content hosting.
        if(!function_exists('imagecreatefromstring') || !function_exists('imagejpeg'))
            return back()->with('error','GD image processing is required; no upload saved.');
        $source=@imagecreatefromstring(file_get_contents($input));
        if(!$source)return back()->with('error','Image could not be safely decoded.');
        $name=bin2hex(random_bytes(20)).'.jpg';
        $dir=storage_path('app/private/ra_wholesale_images');
        if(!is_dir($dir)&&!@mkdir($dir,0750,true)){imagedestroy($source);return back()->with('error','Private image directory unavailable.');}
        $path=$dir.'/'.$name;
        $ok=@imagejpeg($source,$path,86);imagedestroy($source);
        if(!$ok){@unlink($path);return back()->with('error','Failed to encode uploaded image.');}
        @chmod($path,0640);
        try {
            DB::transaction(function()use($id,$shop,$name,$r,$info){
                $p=DB::table('ra_wholesale_products')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();
                if(!$p||!in_array($p->status,['approved','paused'],true))throw new \RuntimeException('Product status changed');
                if(DB::table('ra_wholesale_product_images')->where('product_id',$id)->where('status','pending')->exists())throw new \RuntimeException('Image already awaiting review');
                DB::table('ra_wholesale_product_images')->insert(['product_id'=>$id,'supplier_shop_id'=>$shop,'storage_name'=>$name,'mime'=>'image/jpeg','width'=>$info[0],'height'=>$info[1],'status'=>'pending','submitted_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            });
        } catch(\Throwable $e) {@unlink($path);return back()->with('error','Image not submitted. An image may already be pending review, or listing status changed.');}
        return back()->with('success','Product image submitted for Superadmin review. Not visible to buyers yet.');
    }
    public function review(Request $r) {
        $this->actor($r,'super_admin');$this->ready();
        $images=DB::table('ra_wholesale_product_images as i')->join('ra_wholesale_products as p',function($j){$j->on('p.id','=','i.product_id')->on('p.ra_shop_id','=','i.supplier_shop_id');})
            ->join('ra_shops as s','s.id','=','i.supplier_shop_id')->select('i.*','p.name as product_name','p.sku','p.status as product_status','s.name as supplier_name')
            ->orderByRaw("CASE WHEN i.status='pending' THEN 0 ELSE 1 END")->orderByDesc('i.id')->paginate(30);
        return view('ra.wholesale.w68-admin-images',compact('images'));
    }
    public function decide(Request $r,int $id) {
        $this->actor($r,'super_admin');$this->ready();
        $data=$r->validate(['decision'=>['required',Rule::in(['approved','rejected'])],'note'=>['required','string','min:5','max:800']]);
        $ok=DB::transaction(function()use($id,$r,$data){
            $image=DB::table('ra_wholesale_product_images')->where('id',$id)->lockForUpdate()->first();
            if(!$image||$image->status!=='pending')return false;
            $p=DB::table('ra_wholesale_products')->where('id',$image->product_id)->where('ra_shop_id',$image->supplier_shop_id)->whereIn('status',['approved','paused'])->exists();
            $s=DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$image->supplier_shop_id)->where('status','approved')->exists();
            if(!$p||!$s)return false;
            if($data['decision']==='approved')DB::table('ra_wholesale_product_images')->where('product_id',$image->product_id)->where('supplier_shop_id',$image->supplier_shop_id)->where('status','approved')->update(['status'=>'superseded','updated_at'=>now()]);
            return DB::table('ra_wholesale_product_images')->where('id',$id)->where('status','pending')->update(['status'=>$data['decision'],'review_note'=>$data['note'],'reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()])===1;
        });
        return back()->with($ok?'success':'error',$ok?'Image review recorded. Buyer visibility still requires an approved active listing and supplier.':'Image is no longer pending or supplier/listing is not approved.');
    }
    public function image(Request $r,int $id) {
        $this->ready();$u=$r->user();abort_unless($u&&$u->ra_status==='active'&&!$u->trashed(),403);
        $i=DB::table('ra_wholesale_product_images')->where('id',$id)->first();abort_unless($i,404);
        $isAdmin=$u->ra_role==='super_admin';$isSupplier=$u->ra_role==='owner'&&(int)$u->ra_shop_id===(int)$i->supplier_shop_id;
        if($isSupplier){$this->supplier($r);}
        if(!$isAdmin&&!$isSupplier){
            $buyer=$this->actor($r,'owner');
            abort_unless($buyer!==(int)$i->supplier_shop_id&&$i->status==='approved',404);
            $active=DB::table('ra_wholesale_products as p')->join('ra_wholesale_supplier_applications as a','a.ra_shop_id','=','p.ra_shop_id')->join('ra_shops as s','s.id','=','p.ra_shop_id')
                ->where('p.id',$i->product_id)->where('p.ra_shop_id',$i->supplier_shop_id)->where('p.status','approved')->where('a.status','approved')->where('s.status','approved')->exists();
            abort_unless($active,404);
        }
        $name=$i->storage_name;
        abort_unless(is_string($name)&&preg_match('/^[0-9a-f]{40}\.jpg$/D',$name),404);
        $path=storage_path('app/private/ra_wholesale_images/'.$name);
        abort_unless(is_file($path),404);
        // W72.1: BinaryFileResponse may otherwise normalize Cache-Control as public.
        // Explicitly mark this sensitive, authenticated image response private.
        $response = response()->file($path,[
            'Content-Type'=>'image/jpeg',
            'X-Content-Type-Options'=>'nosniff',
            'Content-Disposition'=>'inline; filename="product-image.jpg"',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        return $response;
    }
}
