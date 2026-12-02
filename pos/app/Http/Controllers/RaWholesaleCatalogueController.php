<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use App\Models\RaShop;

/** W27 supplier catalogue pilot: submissions and manual approvals only. No inventory, purchase or payments. */
class RaWholesaleCatalogueController extends Controller
{
    private function ready(): void
    {
        abort_unless(Schema::hasTable('ra_wholesale_supplier_applications') && Schema::hasTable('ra_wholesale_products'), 503, 'W26/W27 migration required');
    }
    private function activeUser(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed(), 403);
        return $user;
    }
    private function ownerShop(Request $request): int
    {
        $u=$this->activeUser($request);
        abort_unless($u->ra_role === 'owner' && $u->ra_shop_id,403);
        abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
        return (int)$u->ra_shop_id;
    }
    private function supplierShop(Request $request): int
    {
        $shop=$this->ownerShop($request);$this->ready();
        abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->where('status','approved')->exists(),403,'Supplier application must be approved');
        return $shop;
    }
    private function administrator(Request $request): void
    {
        $u=$this->activeUser($request);abort_unless($u->ra_role === 'super_admin',403);
    }
    public function supplier(Request $request)
    {
        $shop=$this->supplierShop($request);
        $products=DB::table('ra_wholesale_products')->where('ra_shop_id',$shop)->latest('id')->paginate(30);
        return view('ra.wholesale.catalogue-supplier',compact('products'));
    }
    public function store(Request $request)
    {
        $shop=$this->supplierShop($request);
        $data=$request->validate([
            'sku'=>['required','string','max:70','regex:/^[A-Za-z0-9._-]+$/'],
            'name'=>['required','string','max:180'],
            'category'=>['required',Rule::in(['parts','accessories'])],
            'description'=>['nullable','string','max:2000'],
            'unit_price'=>['required','numeric','gt:0','max:999999.99','decimal:0,2'],
            'min_order_quantity'=>['required','integer','min:1','max:100000'],
            'available_quantity'=>['required','integer','min:0','max:1000000'],
            'lead_time_days'=>['required','integer','min:0','max:365'],
        ]);
        $exists=DB::table('ra_wholesale_products')->where('ra_shop_id',$shop)->where('sku',$data['sku'])->exists();
        if($exists)return back()->withInput()->with('error','This SKU already exists in your supplier catalogue.');
        try {
            DB::table('ra_wholesale_products')->insert(array_merge($data,[
                'ra_shop_id'=>$shop,'submitted_by'=>$request->user()->id,'status'=>'pending',
                'created_at'=>now(),'updated_at'=>now(),
            ]));
        } catch(\Illuminate\Database\UniqueConstraintViolationException $e) {
            return back()->withInput()->with('error','SKU already exists. No second listing created.');
        }
        return redirect()->route('ra.wholesale.catalogue.supplier')->with('success','Product submitted for Superadmin review. Not visible to buyers until approved.');
    }
    public function review(Request $request)
    {
        $this->administrator($request);$this->ready();
        $products=DB::table('ra_wholesale_products as p')
            ->join('ra_shops as s','s.id','=','p.ra_shop_id')
            ->select('p.*','s.name as supplier_shop')
            ->orderByRaw("CASE WHEN p.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('p.id')->paginate(40);
        return view('ra.wholesale.catalogue-review',compact('products'));
    }
    public function decide(Request $request,int $id)
    {
        $this->administrator($request);$this->ready();
        $data=$request->validate(['decision'=>['required',Rule::in(['approved','rejected'])], 'review_note'=>['required','string','max:1000']]);
        $result=DB::transaction(function()use($id,$data,$request){
            $p=DB::table('ra_wholesale_products')->where('id',$id)->lockForUpdate()->first();
            if(!$p || $p->status!=='pending')return 'already';
            if(!DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$p->ra_shop_id)->where('status','approved')->exists())return 'supplier';
            DB::table('ra_wholesale_products')->where('id',$id)->where('status','pending')->update([
                'status'=>$data['decision'],'review_note'=>$data['review_note'],
                'reviewed_by'=>$request->user()->id,'reviewed_at'=>now(),'updated_at'=>now(),
            ]);
            return 'ok';
        });
        if($result!=='ok')return back()->with('error',$result==='supplier'?'Supplier not approved: cannot approve listing.':'Product already reviewed or not found.');
        return redirect()->route('ra.wholesale.catalogue.review')->with('success','Listing review saved. No stock, order, payment or payout created.');
    }
    /** W29: read-only, whitelisted wholesale catalogue filters with scoped pagination. */
    public function browse(Request $request)
    {
        $shop = $this->ownerShop($request);
        $this->ready();
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(['parts', 'accessories'])],
            'sort' => ['nullable', Rule::in(['newest', 'price_low', 'price_high', 'name', 'lead_time', 'stock_high'])],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'available' => ['nullable', Rule::in(['1'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $category = $data['category'] ?? null;
        $sort = $data['sort'] ?? 'newest';
        $term = trim($data['q'] ?? '');
        $minimum = $data['min_price'] ?? null;
        $maximum = $data['max_price'] ?? null;
        if ($minimum !== null && $maximum !== null && (float) $minimum > (float) $maximum) {
            return back()->withInput()->withErrors(['max_price' => 'Maximum price must be greater than or equal to minimum price.']);
        }
        $query = DB::table('ra_wholesale_products as p')
            ->join('ra_wholesale_supplier_applications as a', 'a.ra_shop_id', '=', 'p.ra_shop_id')
            ->join('ra_shops as s', 's.id', '=', 'p.ra_shop_id')
            ->where('p.status', 'approved')
            ->where('a.status', 'approved')
            ->select('p.id', 'p.sku', 'p.name', 'p.category', 'p.description', 'p.unit_price', 'p.min_order_quantity', 'p.available_quantity', 'p.lead_time_days', 's.name as supplier_shop');
        if ($category !== null) $query->where('p.category', $category);
        if ($term !== '') {
            $like = '%'.$term.'%';
            $query->where(function ($q) use ($like) {
                $q->where('p.name', 'like', $like)->orWhere('p.sku', 'like', $like)->orWhere('s.name', 'like', $like);
            });
        }
        if ($minimum !== null) $query->where('p.unit_price', '>=', $minimum);
        if ($maximum !== null) $query->where('p.unit_price', '<=', $maximum);
        if (($data['available'] ?? null) === '1') $query->where('p.available_quantity', '>', 0);
        switch ($sort) {
            case 'price_low': $query->orderBy('p.unit_price')->orderBy('p.id'); break;
            case 'price_high': $query->orderByDesc('p.unit_price')->orderByDesc('p.id'); break;
            case 'name': $query->orderBy('p.name')->orderBy('p.id'); break;
            case 'lead_time': $query->orderBy('p.lead_time_days')->orderBy('p.id'); break;
            case 'stock_high': $query->orderByDesc('p.available_quantity')->orderByDesc('p.id'); break;
            default: $query->orderByDesc('p.id');
        }
        $products = $query->paginate(18)->withQueryString();
        $filters = ['q' => $term, 'category' => $category ?? '', 'sort' => $sort,
            'min_price' => $minimum ?? '', 'max_price' => $maximum ?? '',
            'available' => $data['available'] ?? ''];
        return view('ra.wholesale.catalogue-browse', compact('products', 'category', 'shop', 'filters'));
    }

}
