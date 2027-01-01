<?php

namespace App\Http\Controllers;

use App\Services\Tickets\RaTicketTools;
use App\Models\{RaBranch, RaShop, User};
use App\Support\RaStockLocationHistory;
use Illuminate\Http\Request;
use App\Services\StorefrontRequests;
use App\Services\RaCustomerRecords;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Repair Access store operations. All shop-owned reads and writes are tenant scoped. */
class RaOperationsController extends Controller
{
    private const BOARD_LIMIT = 200;
    private const REPAIR_STATUSES = [
        'pending','diagnosing','waiting_approval','waiting_parts','in_progress','ready','completed','collected','cancelled'
    ];

    protected function member(Request $request, array $roles): int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' &&
            !$user->trashed() && in_array($user->ra_role, $roles, true), 403);
        abort_unless(RaShop::whereKey($user->ra_shop_id)->where('status','approved')->exists(), 403);
        return (int) $user->ra_shop_id;
    }

    protected function branches(Request $request, array $roles): \Illuminate\Support\Collection
    {
        $this->member($request, $roles);
        return RaBranch::availableTo($request->user())->orderBy('name')->get();
    }

    protected function branch(Request $request, int $id, array $roles): RaBranch
    {
        $branches = $this->branches($request, $roles);
        $branch = $branches->firstWhere('id',$id);
        abort_unless($branch, 403, 'Branch is unavailable or not assigned to you.');
        return $branch;
    }

    private function audit(Request $request, int $shopId, string $event, array $details = []): void
    {
        DB::table('ra_audit_logs')->insert([
            'actor_id' => $request->user()->id, 'ra_shop_id' => $shopId,
            'action' => $event, 'details' => json_encode($details),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pence(string $value): int
    {
        $value = trim($value);
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $value)) {
            throw ValidationException::withMessages(['amount' => 'Enter a valid GBP amount with up to 2 decimal places.']);
        }
        [$pounds,$pennies] = array_pad(explode('.', $value), 2, '');
        return ((int)$pounds * 100) + (int)str_pad($pennies,2,'0');
    }

    public function customers(Request $request)
    {
        $shopId = $this->member($request, ['owner','manager','cashier','technician']);
        $q = DB::table('ra_customers')->where('ra_shop_id',$shopId);
        if (Schema::hasColumn('ra_customers','merged_into_id')) $q->whereNull('ra_customers.merged_into_id');
        $q->select('ra_customers.*');
        $accountsReady = Schema::hasTable('ra_storefront_accounts');
        if ($accountsReady) {
            $q->selectSub(RaCustomerRecords::verifiedAccountForContact(), 'has_retail_account');
        }
        $canReadStorefront = $accountsReady && $request->user()->ra_role !== 'technician'
            && Schema::hasTable('ra_storefront_account_claims') && Schema::hasTable('ra_storefront_requests');
        $timeline = null;
        $timelineCustomer = null;
        if ($request->has('storefront_customer')) {
            abort_unless($canReadStorefront, 403);
            $customerId = $request->validate(['storefront_customer' => 'required|integer|min:1'])['storefront_customer'];
            $match = DB::query()->fromSub($q->clone()->where('id', $customerId), 'contact')
                ->whereNotNull('contact.has_retail_account');
            $timelineCustomer = $match->clone()->first(['contact.name']);
            abort_unless($timelineCustomer, 404);
            $rows = StorefrontRequests::visibleTo($request->user())
                ->whereExists(function ($claims) use ($match) {
                    $claims->selectRaw('1')->from('ra_storefront_account_claims as claim')
                        ->joinSub($match, 'matched', function ($join) {
                            $join->on('matched.has_retail_account', '=', 'claim.storefront_account_id')
                                ->on('matched.ra_shop_id', '=', 'claim.ra_shop_id');
                        })->whereColumn('claim.ra_shop_id', 'ra_storefront_requests.ra_shop_id')
                        ->whereColumn('claim.reference', 'ra_storefront_requests.reference')
                        ->whereRaw('HEX(ra_storefront_requests.customer_email) = HEX(LOWER(TRIM(matched.email)))');
                })->select(['reference','kind','status','total_pence','created_at']);
            if (Schema::hasTable('ra_public_repair_requests')) {
                $rows->selectSub(DB::table('ra_public_repair_requests as repair')->select('repair.status')
                    ->where('ra_storefront_requests.kind', 'repair')
                    ->whereColumn('repair.ra_shop_id', 'ra_storefront_requests.ra_shop_id')
                    ->whereColumn('repair.ra_branch_id', 'ra_storefront_requests.ra_branch_id')
                    ->whereColumn('repair.reference', 'ra_storefront_requests.reference')->limit(1), 'repair_status');
            }
            $timeline = $rows->orderByDesc('created_at')->orderByDesc('id')
                ->simplePaginate(15, ['*'], 'history_page')->withQueryString();
        }
        $groupsOn = \App\Services\Customers\RaCustomerGroups::enabled($shopId);
        $filters = $groupsOn ? array_filter($request->validate(\App\Services\Customers\RaCustomerGroups::rules()), fn ($v) => $v !== null && $v !== '') : [];
        if ($filters) \App\Services\Customers\RaCustomerGroups::filter($q, $shopId, $filters);
        $search = trim((string)$request->query('q',''));
        if ($search !== '') $q->where(fn($sub) => $sub->where('name','like','%'.$search.'%')
            ->orWhere('phone','like','%'.$search.'%')->orWhere('email','like','%'.$search.'%'));
        return view('ra.operations.customers', [
            'customers'=>$q->orderByDesc('id')->paginate(20)->withQueryString(), 'q'=>$search,
            'filters'=>$filters, 'groups'=>$groupsOn ? \App\Services\Customers\RaCustomerGroups::all($shopId) : null,
            'timeline'=>$timeline, 'timelineCustomer'=>$timelineCustomer, 'canReadStorefront'=>$canReadStorefront,
            'canEdit'=>app(\App\Services\RaCustomerRecords::class)->canManage($request)
        ]);
    }

    public function createCustomer(Request $request)
    {
        $shopId = $this->member($request, ['owner','manager','cashier']);
        $data = $request->validate([
            'name'=>'required|string|max:160', 'phone'=>'nullable|string|max:40',
            'email'=>'nullable|email|max:255', 'notes'=>'nullable|string|max:2000',
            'address'=>'nullable|string|max:2000',
        ]);
        $result=app(\App\Services\RaCustomerRecords::class)->save($request,null,$data);
        return redirect()->route('ra.customer-records.show',$result['customer_id'])
            ->with('message',$result['replayed']?'This customer was already saved.':'Customer saved.');
    }

    public function updateCustomer(Request $request, int $id)
    {
        $shopId=$this->member($request,['owner','manager','cashier']);
        $data=$request->validate([
            'name'=>'required|string|max:160','phone'=>'nullable|string|max:40',
            'email'=>'nullable|email|max:255','notes'=>'nullable|string|max:2000',
            'address'=>'nullable|string|max:2000',
        ]);
        abort_unless(DB::table('ra_customers')->where('id',$id)->where('ra_shop_id',$shopId)->exists(),404);
        $result=app(\App\Services\RaCustomerRecords::class)->save($request,$id,$data);
        return redirect()->route('ra.customer-records.show',$result['customer_id'])
            ->with('message',$result['replayed']?'This customer update was already saved.':'Customer updated.');
    }

    public function products(Request $request)
    {
        $shopId=$this->member($request,['owner','manager','cashier','technician']);
        $canEdit=in_array($request->user()->ra_role,['owner','manager'],true);
        // Same membership source used by Inventory: staff only sees assigned branches.
        $branches=$this->branches($request,['owner','manager','cashier','technician']);
        $visibleBranchIds=$branches->pluck('id')->all();
        $q=DB::table('ra_products')->where('ra_shop_id',$shopId)->where('sku','not like','RA-TILL-%');
        $search=trim((string)$request->query('q',''));
        if($search!=='') $q->where(fn($sub)=>$sub->where('name','like','%'.$search.'%')
            ->orWhere('sku','like','%'.$search.'%')->orWhere('barcode','like','%'.$search.'%'));
        \App\Support\RaProductDeviceFilter::apply($q,$shopId,$request);
        $deviceFilter=\App\Support\RaProductDeviceFilter::options($shopId);
        $products=$q->orderByDesc('id')->paginate(20)->withQueryString();
        $stockQuery=DB::table('ra_stocks')->where('ra_shop_id',$shopId)
            ->whereIn('ra_product_id',$products->pluck('id'));
        if($request->user()->ra_role!=='owner') {
            $stockQuery->whereIn('ra_branch_id',$visibleBranchIds);
        }
        $stockRows=$stockQuery->select('ra_product_id','ra_branch_id','quantity')->get();
        $stocks=[];
        $stockByBranch=[];
        foreach($stockRows as $stockRow){
            $productId=(int)$stockRow->ra_product_id;
            $branchId=(int)$stockRow->ra_branch_id;
            $quantity=(int)$stockRow->quantity;
            $stocks[$productId]=($stocks[$productId]??0)+$quantity;
            $stockByBranch[$productId][$branchId]=$quantity;
        }
        return view('ra.operations.products',compact('products','stocks','stockByBranch','search','canEdit','branches','deviceFilter'));
    }

    private function productData(Request $request, int $shopId, ?int $id = null): array
    {
        $data=$request->validate([
            'name'=>'required|string|max:180',
            'sku'=>['required','string','max:100',Rule::unique('ra_products','sku')->where('ra_shop_id',$shopId)->ignore($id)],
            'category'=>'nullable|string|max:100', 'barcode'=>'nullable|string|max:120',
            'price'=>'required|regex:/^\d{1,8}(\.\d{1,2})?$/',
            'website_price'=>['sometimes','nullable','numeric','gt:0','max:1000000','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],
            'previous_website_price_pence'=>['sometimes','nullable','integer','min:1','max:100000000'],
            'trade_price'=>['sometimes','nullable','numeric','gt:0','max:1000000','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],
            'app_price'=>['sometimes','nullable','numeric','gt:0','max:1000000','regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],
            'cost'=>'required|regex:/^\d{1,8}(\.\d{1,2})?$/',
            'vat_bps'=>['required',Rule::in(['0','500','2000',0,500,2000])],
            'serialized'=>'nullable|boolean','is_active'=>'nullable|boolean','publish_website'=>'nullable|boolean',
            'product_line'=>['sometimes','nullable',Rule::in(array_keys(\App\Services\RaTradeLines::LINES))],
        ]);
        $product = [
            'name'=>$data['name'], 'sku'=>trim($data['sku']), 'category'=>$data['category']??null,
            'barcode'=>$data['barcode']??null, 'price_pence'=>$this->pence((string)$data['price']),
            'cost_pence'=>$this->pence((string)$data['cost']), 'vat_bps'=>(int)$data['vat_bps'],
            'serialized'=>$request->boolean('serialized'), 'is_active'=>$request->boolean('is_active'),
            'publish_website'=>$request->boolean('publish_website'),
        ];
        if (array_key_exists('website_price', $data)) {
            $product['website_price_pence'] = $data['website_price'] === null
                ? null : $this->pence((string) $data['website_price']);
        }
        foreach (['trade_price' => 'trade_price_pence', 'app_price' => 'app_price_pence'] as $field => $column) {
            if (array_key_exists($field, $data) && \Illuminate\Support\Facades\Schema::hasColumn('ra_products', $column)) {
                $product[$column] = $data[$field] === null ? null : $this->pence((string) $data[$field]);
            }
        }
        // Trade POS: sold as a part, accessory or device. Empty = worked out from the product (see RaTradeLines).
        if (array_key_exists('product_line', $data) && \Illuminate\Support\Facades\Schema::hasColumn('ra_products', 'product_line')) {
            $product['product_line'] = $data['product_line'] ?: null;
        }
        return $product;
    }

    public function createProduct(Request $request)
    {
        $shopId=$this->member($request,['owner','manager']);
        $data=$this->productData($request,$shopId);
        DB::transaction(function()use($request,$shopId,$data){
            $id=DB::table('ra_products')->insertGetId($data+['ra_shop_id'=>$shopId,'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($request,$shopId,'product.created',['product_id'=>$id]);
        });
        return back()->with('message','Product created. Add stock under Inventory.');
    }

    public function updateProduct(Request $request,int $id)
    {
        $shopId=$this->member($request,['owner','manager']);
        $data=$this->productData($request,$shopId,$id);
        DB::transaction(function ()use($request,$shopId,$data,$id){
            $p=DB::table('ra_products')->where('ra_shop_id',$shopId)->where('id',$id)->lockForUpdate()->first();
            abort_unless($p,404);
            if (array_key_exists('website_price_pence', $data)) {
                $previous = $request->input('previous_website_price_pence');
                $previous = $previous === null ? null : (int) $previous;
                $current = $p->website_price_pence === null ? null : (int) $p->website_price_pence;
                if ($previous !== $current && $data['website_price_pence'] !== $current) {
                    throw ValidationException::withMessages(['website_price' => 'Another user changed the website price. Reload the product before saving.']);
                }
            }
            if(\Illuminate\Support\Facades\Schema::hasTable('ra_accessory_junk') && DB::table('ra_accessory_junk')->where('ra_shop_id',$shopId)->where('product_id',$id)->exists()) throw ValidationException::withMessages(['product'=>'Restore this accessory from Junk before editing.']);
            if((bool)$p->serialized !== (bool)$data['serialized']){
                $everStock=DB::table('ra_stock_movements')->where('ra_shop_id',$shopId)->where('ra_product_id',$id)->exists();
                $units=DB::table('ra_serial_units')->where('ra_shop_id',$shopId)->where('ra_product_id',$id)->exists();
                $stock=DB::table('ra_stocks')->where('ra_shop_id',$shopId)->where('ra_product_id',$id)->where('quantity','>',0)->exists();
                if($everStock||$units||$stock) throw ValidationException::withMessages(['serialized'=>'Cannot change serialized tracking once stock has been handled.']);
            }
            DB::table('ra_products')->where('id',$id)->where('ra_shop_id',$shopId)->update($data+['updated_at'=>now()]);
            $this->audit($request,$shopId,'product.updated',['product_id'=>$id]);
        });
        return back()->with('message','Product updated.');
    }

    public function inventory(Request $request)
    {
        $shopId=$this->member($request,['owner','manager']);
        $branches=$this->branches($request,['owner','manager']);
        // Preserve shop-wide product master, but show staff only their authorised branch stock.
        $visibleBranchIds=$branches->pluck('id')->all();
        $rows=DB::table('ra_products as p')->where('p.ra_shop_id',$shopId)
            ->leftJoin('ra_stocks as s', function($join)use($request,$shopId,$visibleBranchIds){
                $join->on('s.ra_product_id','=','p.id')->where('s.ra_shop_id','=',$shopId);
                if($request->user()->ra_role!=='owner')$join->whereIn('s.ra_branch_id',$visibleBranchIds);
                // One of this person's branches: narrows the stock shown, never the product list.
                if(\App\Support\RaSimpler::on()&&in_array((int)$request->query('branch'),array_map('intval',$visibleBranchIds),true))$join->where('s.ra_branch_id',(int)$request->query('branch'));
            })
            ->leftJoin('ra_branches as b','b.id','=','s.ra_branch_id')
            ->when(trim((string) $request->query('q')) !== '', fn ($q) => $q->where(fn ($w) => $w->where('p.sku', trim((string) $request->query('q')))
                ->orWhere('p.barcode', trim((string) $request->query('q')))->orWhere('p.name', 'like', '%'.trim((string) $request->query('q')).'%')))
            ->tap(fn ($q) => \App\Support\RaProductDeviceFilter::apply($q, $shopId, $request, 'p.id'))
            ->select('p.id','p.name','p.sku','p.serialized','b.name as branch','b.id as branch_id','s.quantity','s.id as stock_id','s.box_number','s.row_number')
            ->selectSub(function ($held) {
                $held->from('ra_stripe_stock_reservations as r')
                    ->whereColumn('r.ra_shop_id', 's.ra_shop_id')
                    ->whereColumn('r.ra_branch_id', 's.ra_branch_id')
                    ->whereColumn('r.ra_product_id', 's.ra_product_id')
                    ->where('r.status', 'reserved')->selectRaw('COALESCE(SUM(r.quantity), 0)');
            }, 'held_quantity')
            ->when(\Illuminate\Support\Facades\Schema::hasTable('ra_stock_request_holds'), fn ($q) => $q->selectSub(\App\Support\RaStockRequestHolds::subquery('s'), 'request_held_quantity'))
            ->orderBy('p.name')->orderBy('p.id')->orderBy('s.ra_branch_id')->paginate(50)->withQueryString()
            ->through(function ($row) { $row->held_quantity = (int) $row->held_quantity + (int) ($row->request_held_quantity ?? 0); return $row; });
        $products=DB::table('ra_products')->where('ra_shop_id',$shopId)->where('sku','not like','RA-TILL-%')->orderBy('name')->get();
        $movementQuery=DB::table('ra_stock_movements as m')->join('ra_products as p','p.id','=','m.ra_product_id')
            ->joinSub(RaStockLocationHistory::forShop($shopId), 'b', fn($join) => $join
                ->on('b.id', '=', 'm.ra_branch_id')->on('b.ra_shop_id', '=', 'm.ra_shop_id'))
            ->where('m.ra_shop_id',$shopId)->select('m.*','p.name as product','b.name as branch');
        if($request->user()->ra_role!=='owner')$movementQuery->whereIn('m.ra_branch_id',$visibleBranchIds);
        $movements=$movementQuery->latest('m.id')->limit(30)->get();
        $deviceFilter=\App\Support\RaProductDeviceFilter::options($shopId);
        return view('ra.operations.inventory',compact('branches','rows','products','movements','deviceFilter'));
    }

    public function adjustStock(Request $request)
    {
        $shopId=$this->member($request,['owner','manager']);
        $data=$request->validate([
            'branch_id'=>'required|integer','product_id'=>'required|integer',
            'change'=>'required|integer|between:-10000,10000|not_in:0',
            'serial'=>'nullable|string|max:120','reason'=>['required',Rule::in(['opening_stock','purchase','correction','damage','return'])],
            'box_number'=>'nullable|string|max:40','row_number'=>'nullable|string|max:40',
            'price'=>['nullable','regex:/^(£)?\d{1,7}(\.\d{1,2})?$/u'],
        ]);
        $branch=$this->branch($request,(int)$data['branch_id'],['owner','manager']);
        $price=isset($data['price']) ? (int)round((float)ltrim((string)$data['price'],'£')*100) : null;
        unset($data['price']);
        $this->recordStockAdjustment($request, $shopId, $branch, $data);
        // Owner, 18 Dec 2026: the sale price is shown when adding stock; a changed price is saved on the product.
        $priced=false;
        if ($price!==null && (int)$data['change']>0) {
            $priced=(bool)DB::table('ra_products')->where('ra_shop_id',$shopId)->where('id',(int)$data['product_id'])->where('price_pence','<>',$price)
                ->update(['price_pence'=>$price,'updated_at'=>now()]);
        }
        return back()->with('message','Stock movement recorded.'.($priced?' Sale price updated.':''));
    }

    /** POS-05: optional Box / Row text, set only when entered (blank keeps the current value). */
    protected function recordStockAdjustment(Request $request, int $shopId, RaBranch $branch, array $data): void
    {
        \App\Services\RaStockCount::adjust($shopId, (int) $branch->id, (int) $request->user()->id, $data);
    }

    public function checkout(Request $request)
    {
        $shopId=$this->member($request,['owner','manager','cashier']);
        $branches=$this->branches($request,['owner','manager','cashier']);
        $exchangeInput=$request->validate(['original_return_id'=>'nullable|integer|min:1','customer_id'=>'nullable|integer|min:1','draft'=>'nullable|integer|min:1']);
        $exchangeContext=null;
        if (!empty($exchangeInput['original_return_id'])) {
            $exchangeContext=app(\App\Services\RaRetailExchangeService::class)
                ->preview($request,(int)$exchangeInput['original_return_id']);
            if ($exchangeContext['existing_exchange_id']) {
                return redirect()->route('ra.exchanges.show',$exchangeContext['existing_exchange_id']);
            }
            abort_unless($exchangeContext['eligible'],409,implode(' ', $exchangeContext['blockers']));
            $branches=$branches->where('id',$exchangeContext['branch_id'])->values();
        }
        $channel = $request->query('channel');
        $productQuery = DB::table('ra_products')->where('ra_shop_id',$shopId)->where('is_active',true);
        if (in_array($channel, ['buy', 'accessories'], true)) {
            $productQuery->whereIn('id', DB::table('ra_catalog_product_details')
                ->where('ra_shop_id', $shopId)->where('channel', $channel)->select('product_id'));
        }
        $products = $productQuery->orderBy('name')->get();
        // Checkout availability is limited to branches assigned to this user.
        $checkoutStock=DB::table('ra_stocks')
            ->where('ra_shop_id',$shopId)
            ->whereIn('ra_branch_id',$branches->pluck('id')->all())
            ->whereIn('ra_product_id',$products->pluck('id')->all())
            ->where('quantity','>',0)
            ->get(['ra_branch_id','ra_product_id','quantity'])
            ->groupBy('ra_branch_id')
            ->map(fn($rows)=>$rows->pluck('quantity','ra_product_id'))
            ->toArray();

        // Show sellable stock after active online reservations.
        $reserved=DB::table('ra_stripe_stock_reservations')
            ->where('ra_shop_id',$shopId)
            ->whereIn('ra_branch_id',$branches->pluck('id')->all())
            ->whereIn('ra_product_id',$products->pluck('id')->all())
            ->where('status','reserved')
            ->select('ra_branch_id','ra_product_id')
            ->selectRaw('SUM(quantity) as held')
            ->groupBy('ra_branch_id','ra_product_id')
            ->get();

        foreach($reserved as $row){
            $branchId=$row->ra_branch_id;
            $productId=$row->ra_product_id;
            $physical=(int)($checkoutStock[$branchId][$productId]??0);
            $checkoutStock[$branchId][$productId]=max(0,$physical-(int)$row->held);
        }
        // Q-STK-3: units held for approved stock requests are not sellable either.
        foreach(\App\Support\RaStockRequestHolds::byProductBranch($shopId,$branches->pluck('id')->all(),$products->pluck('id')->all()) as $key=>$held){
            [$productId,$branchId]=array_map('intval',explode(':',$key));
            $checkoutStock[$branchId][$productId]=max(0,(int)($checkoutStock[$branchId][$productId]??0)-$held);
        }

        $tillCustomers=\App\Services\RaCustomerRecords::tillOn($shopId);
        $customers=($tillCustomers ? \App\Services\RaCustomerRecords::forTill($shopId) : DB::table('ra_customers')->where('ra_shop_id',$shopId))->orderBy('name')->limit(400)->get();
        // After an error the chosen customer must still be in the list, however many customers the shop has.
        if ($tillCustomers && is_scalar(old('customer_id')) && (int)old('customer_id')>0 && !$customers->contains('id',(int)old('customer_id'))) {
            $keptCustomer=DB::table('ra_customers')->where('ra_shop_id',$shopId)->where('id',(int)old('customer_id'))->first();
            if ($keptCustomer) $customers->push($keptCustomer);
        }
        $selectedCustomerId=null;
        if (!empty($exchangeInput['customer_id'])) {
            $selectedCustomer=DB::table('ra_customers')->where('ra_shop_id',$shopId)->where('id',$exchangeInput['customer_id'])->first();
            abort_unless($selectedCustomer,404,'Customer not found in your shop.');
            abort_if($exchangeContext && (int)$exchangeContext['customer_id']!==(int)$selectedCustomer->id,
                409,'A replacement sale keeps the original customer.');
            $selectedCustomerId=(int)$selectedCustomer->id;
            if (!$customers->contains('id',$selectedCustomerId)) $customers->push($selectedCustomer);
        }
        if ($exchangeContext && $exchangeContext['customer_id']) {
            $customers=DB::table('ra_customers')->where('ra_shop_id',$shopId)
                ->where('id',$exchangeContext['customer_id'])->get();
            $selectedCustomerId=(int)$exchangeContext['customer_id'];
        }
        $salesQuery=DB::table('ra_sales as s')->join('ra_branches as b','b.id','=','s.ra_branch_id')
            ->where('s.ra_shop_id',$shopId)->select('s.*','b.name as branch_name');
        if($request->user()->ra_role!=='owner')$salesQuery->whereIn('s.ra_branch_id',$branches->pluck('id')->all());
        $lastSales=$salesQuery->latest('s.id')->limit(10)->get();
        // Each loaded checkout form owns a fresh opaque token. The database persists
        // its completion atomically with the sale, not in the browser session.
        $checkoutToken=(string)\Illuminate\Support\Str::uuid();
        $stripeCheckoutAvailable = app(\App\Services\RaStripePaymentService::class)->creationAvailable($shopId);
        $tenderOptions = [
            'gift_card' => \App\Support\RaShopFeatures::allows($shopId, 'gift-cards'),
            'loyalty_points' => \App\Support\RaShopFeatures::allows($shopId, 'loyalty-points'),
            'seller' => \App\Support\RaShopFeatures::allows($shopId, 'staff-commissions'),
            'on_account' => app(\App\Services\RaTradeCredit::class)->enabled($shopId),
            'own' => $exchangeContext ? [] : \App\Services\Customers\RaPayMethods::options($shopId),
            'store_credit' => !$exchangeContext && \App\Services\Customers\RaStoreCredit::enabled($shopId),
        ];
        $sellers = collect();
        if ($tenderOptions['seller']) {
            $assigned = DB::table('ra_branch_user')->where('ra_shop_id', $shopId)->get(['user_id', 'ra_branch_id'])->groupBy('user_id');
            $sellers = DB::table('users')->where('ra_shop_id', $shopId)->where('ra_status', 'active')->whereNull('deleted_at')
                ->orderBy('name')->get(['id', 'name', 'ra_role'])
                ->map(fn ($u) => (object) ['id' => (int) $u->id, 'name' => $u->name,
                    'branches' => $u->ra_role === 'owner' ? 'all' : ($assigned->get($u->id)?->pluck('ra_branch_id')->map(fn ($b) => (int) $b)->implode(',') ?? '')]);
        }
        // 0104 bulk sales: saved counter carts (never for a linked replacement).
        $draftService=app(\App\Services\RaCheckoutDrafts::class);
        $draft=null;
        if (!$exchangeContext && !empty($exchangeInput['draft'])) {
            $draft=$draftService->find($request->user(),$shopId,(int)$exchangeInput['draft']);
            abort_unless($draft && $branches->contains('id',(int)$draft->ra_branch_id),404,'This saved cart is no longer open.');
            if ($draft->ra_customer_id && $selectedCustomerId===null) {
                $draftCustomer=DB::table('ra_customers')->where('ra_shop_id',$shopId)->where('id',$draft->ra_customer_id)->first();
                if ($draftCustomer) {
                    $selectedCustomerId=(int)$draftCustomer->id;
                    if (!$customers->contains('id',$selectedCustomerId)) $customers->push($draftCustomer);
                }
            }
        }
        // Till extras already in this basket (after an error, or a saved cart) are shown again.
        $tillExtras=!$exchangeContext && \App\Services\Till\RaTillExtras::enabled($shopId);
        if ($tillExtras) {
            $rows=is_array(old('items')) ? old('items') : ($draft->rows ?? []);
            $extraIds=array_values(array_filter(array_map(fn($i)=>(int)(is_array($i) ? ($i['product_id'] ?? 0) : 0),$rows),fn($i)=>$i<0));
            foreach (\App\Services\Till\RaTillExtras::products($shopId,$branches->pluck('id')->all(),$extraIds) as $p) {
                $products->push($p);
                $checkoutStock[$p->extra->ra_branch_id][$p->id]=$p->max_qty;
            }
        }
        $openDrafts=$exchangeContext ? collect() : $draftService->open($request->user(),$shopId);
        // Trade POS price lists: shown for new counter sales only (a linked replacement keeps its own pricing).
        $priceLists=(!$exchangeContext && \App\Services\RaPriceLists::available()) ? \App\Services\RaPriceLists::lists($shopId) : collect();
        $canChooseList=in_array($request->user()->ra_role,\App\Services\RaPriceLists::MANAGERS,true);
        return view(config('ra_layouts.simple_checkout') && !$exchangeContext ? 'ra.operations.checkout_simple' : 'ra.operations.checkout',compact('branches','products','customers','lastSales','checkoutToken','checkoutStock','exchangeContext','stripeCheckoutAvailable','selectedCustomerId','tillExtras','tenderOptions','sellers','draft','openDrafts','priceLists','canChooseList'));
    }

    public function completeSale(Request $request)
    {
        return $this->recordSale($request);
    }

    // Called only after a scoped web collection has locked its immutable order snapshot.
    public function completeReservedSale(Request $request, array $quotedPrices, ?int $postageId = null)
    {
        return $this->recordSale($request, $quotedPrices, null, $postageId);
    }

    /** Called only by the inspected exchange posting transaction with a server-derived tender. */
    public function completeExchangeSale(Request $request, array $prices, array $exchange): int
    {
        abort_unless(DB::transactionLevel() > 0 && $exchange['applied'] > 0 && $exchange['net'] >= 0,409);
        return $this->recordSale($request, $prices, null, null, null, $exchange);
    }

    /** A bulk phone sale. The prices, VAT choice and extra charge in $own come from PhoneSale, never straight from the browser. */
    public function completePhoneSale(Request $request, array $own)
    {
        return $this->recordSale($request, null, null, null, $own);
    }

    /** Shared saved-price/tax calculation; callers must hold the product locks. */
    public function priceStripeCart(int $shopId, int $branchId, array $items, \Illuminate\Support\Collection $products, array $own = [], array $units = []): array
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Sale pricing requires a transaction.');
        // P16: branch + legal entity eligibility is evaluated inside the sale transaction.
        $branchTax=DB::table('ra_branch_tax_settings')->where('ra_shop_id',$shopId)
            ->where('ra_branch_id',$branchId)->first();
        $shopTax=DB::table('ra_tax_settings')->where('ra_shop_id',$shopId)->first();
        $taxMode='legacy';
        if($branchTax && $shopTax) {
            if($branchTax->tax_treatment==='not_registered' &&
                $branchTax->vat_registration_status==='unregistered' &&
                $shopTax->vat_registration_status==='unregistered') $taxMode='unregistered';
            elseif($branchTax->tax_treatment==='standard' &&
                $branchTax->vat_registration_status==='registered' &&
                $shopTax->vat_registration_status==='registered') $taxMode='standard';
            elseif($branchTax->tax_treatment==='margin_preparation' &&
                $branchTax->vat_registration_status==='registered' &&
                $shopTax->vat_registration_status==='registered' &&
                (bool)$shopTax->margin_scheme_enabled) $taxMode='margin_enabled';
            elseif($branchTax->tax_treatment!=='pending_review' &&
                $branchTax->vat_registration_status!=='pending_review')
                throw ValidationException::withMessages(['items'=>'Branch VAT configuration conflicts with the registered legal entity. Sale blocked until reviewed.']);
        }
        $lines=[];$total=0;$vat=0;
        foreach($items as $n=>$item){
            $p=$products->get((int)$item['product_id']);
            $ownTax=null;
            if(isset($own[$n])) { $p=clone $p; $p->price_pence=(int)$own[$n]['p']; $ownTax=$own[$n]['tax']; }
            elseif(isset($units[$n])) { $p=clone $p; $p->price_pence=(int)$units[$n]; } // the price beside this phone's IMEI
            $qty=(int)$item['quantity'];
            if($p->serialized && $qty!==1) throw ValidationException::withMessages(['items'=>'Serialized devices must be sold one unit per product row.']);
            $line=$qty*(int)$p->price_pence;
            if($line>999999999999) throw ValidationException::withMessages(['items'=>'Cart amount is too large.']);
            // UK VAT-inclusive line price, integer arithmetic, rounded to nearest penny.
            $rate=$taxMode==='unregistered'?0:(int)$p->vat_bps;
            if($ownTax==='standard') $rate=2000;
            if($ownTax==='reverse') $rate=0; // the price is before VAT and the customer accounts for it
            $lineVat=intdiv($line*$rate + intdiv(10000+$rate,2), 10000+$rate);
            $serialValue=trim((string)($item['serial']??''));
            $marginEvidence=null;$marginPence=0;
            if($taxMode==='margin_enabled' && $p->serialized && $qty===1 && $serialValue!=='') {
                $candidate=DB::table('ra_margin_evidence')->where('ra_shop_id',$shopId)
                    ->where('ra_branch_id',$branchId)->where('ra_product_id',$p->id)
                    ->where('serial',$serialValue)->where('eligibility_status','tax_approved')
                    ->whereNull('ra_sale_line_id')->lockForUpdate()->first();
                if($candidate) {
                    app(\App\Services\RaMarginResaleEvidence::class)->assertSaleCandidate(
                        $candidate,$shopId,(int)$branchId,(int)$p->id,$serialValue);
                    if($candidate->supplier_type==='other_review' || $candidate->purchase_pence<1 ||
                       ($candidate->proposed_sale_pence!==null && (int)$candidate->proposed_sale_pence!==$line))
                        throw ValidationException::withMessages(['items'=>'Approved margin evidence conflicts with purchase/sale price.']);
                    $marginPence=max(0,$line-(int)$candidate->purchase_pence);
                    $lineVat=intdiv($marginPence+3,6); // positive VAT-inclusive 20% margin, penny rounding
                    $rate=0; $marginEvidence=$candidate;
                } elseif (DB::table('ra_margin_evidence')->where('ra_shop_id',$shopId)
                    ->where('serial',$serialValue)
                    ->where(function($query) {
                        $query->whereNotNull('ra_sale_line_id')
                            ->orWhere('eligibility_status','tax_approved');
                    })->exists() || DB::table('ra_margin_sale_postings')
                    ->where('ra_shop_id',$shopId)->where('serial',$serialValue)->exists()) {
                    // A returned or transferred margin unit must not silently
                    // become a standard-VAT sale because its original evidence
                    // is already consumed or belongs to another branch.
                    throw ValidationException::withMessages([
                        'items'=>'This IMEI/serial has previous margin evidence that is not available for this sale. Ask the owner to review its tax evidence before resale.',
                    ]);
                }
            }
            if($ownTax==='margin' && !$marginEvidence) throw ValidationException::withMessages(['items'=>$serialValue.' has no confirmed margin VAT record. Confirm it on its delivery first, or choose Standard.']);
            if($marginEvidence && in_array($ownTax,['standard','reverse'],true)) throw ValidationException::withMessages(['items'=>$serialValue.' is recorded for margin VAT. Choose Margin for it.']);
            $total+=$line; $vat+=$lineVat;
            $lines[]=['product'=>$p,'qty'=>$qty,'line'=>$line,'vat'=>$lineVat,
                'rate'=>$rate,'margin_evidence'=>$marginEvidence,'margin_pence'=>$marginPence,
                'serial'=>$serialValue];
        }
        return compact('lines', 'total', 'vat', 'taxMode');
    }

    /** Internal verified-payment entry; deliberately has no HTTP route. */
    public function completeStripeSale(int $attemptId): int
    {
        abort_unless(DB::transactionLevel() > 0, 409, 'Verified payment posting requires a transaction.');
        $attempt = DB::table('ra_stripe_payment_attempts')->where('id', $attemptId)->lockForUpdate()->first();
        abort_unless($attempt && $attempt->status === 'verified_paid' && $attempt->verified_at
            && $attempt->stripe_checkout_session_id && $attempt->stripe_payment_intent_id
            && $attempt->ra_sale_id === null, 409, 'The payment is not ready for posting.');
        app(\App\Services\RaStripePaymentService::class)->assertMode($attempt->mode);
        $snapshot = app(\App\Services\RaStripeCartSnapshot::class)->read($attempt);
        $user = User::where('id', $snapshot['user_id'])->where('ra_shop_id', $snapshot['shop_id'])->first();
        abort_unless($user, 409, 'The payment operator must be reviewed before posting.');
        $internal = Request::create('/internal/verified-stripe-sale', 'POST', [
            'branch_id' => $snapshot['branch_id'], 'customer_id' => $snapshot['customer_id'],
            'checkout_token' => $snapshot['posting_token'], 'payment_method' => 'stripe',
            'items' => array_map(fn ($item) => ['product_id' => $item['product_id'],
                'quantity' => $item['quantity'], 'serial' => $item['serial']], $snapshot['lines']),
        ]);
        $internal->setUserResolver(fn () => $user);
        return $this->recordSale($internal, null, $attempt);
    }

    private function recordSale(Request $request, ?array $quotedPrices = null, ?object $stripeAttempt = null, ?int $postageId = null, ?array $own = null, ?array $exchange = null)
    {
        $shopId=$this->member($request,['owner','manager','cashier']);
        $data=$request->validate([
            'branch_id'=>'required|integer','customer_id'=>'nullable|integer',
            'original_return_id'=>'nullable|integer|min:1',
            'checkout_token'=>'required|uuid',
            'payment_method'=>['required',Rule::in($exchange !== null ? ['trade_in'] : ($stripeAttempt === null
                ? ($quotedPrices === null ? ['cash','card_recorded','bank_transfer_recorded','split_recorded','gift_card','loyalty_points','on_account',...array_keys(\App\Services\Customers\RaPayMethods::options($shopId)),...(\App\Services\Customers\RaStoreCredit::enabled($shopId) ? ['store_credit'] : [])] : ['cash','card_recorded','bank_transfer_recorded'])
                : ['stripe']))],
            'gift_card_code'=>'nullable|required_if:payment_method,gift_card|string|max:40',
            'gift_card_rest_method'=>'nullable|in:cash,card_recorded,bank_transfer_recorded',
            'redeem_points'=>'nullable|required_if:payment_method,loyalty_points|integer|min:1|max:100000000',
            'rest_method'=>'nullable|in:cash,card_recorded,bank_transfer_recorded',
            'sold_by_user_id'=>'nullable|integer|min:1',
            'tenders'=>'sometimes|array|max:10','allow_balance_due'=>'sometimes|boolean',
            'tendered'=>'nullable|regex:/^\d{1,8}(\.\d{1,2})?$/',
            // 0104 bulk sales: a counter cart can hold up to 50 rows (one per tracked device).
            'items'=>'required|array|min:1|max:'.($own!==null ? 2*(int)config('ra_phone_trade.max_sell') : ($quotedPrices===null ? ($stripeAttempt===null ? 50 : 20) : 30)),
            'draft_id'=>'nullable|integer|min:1',
            'items.*.product_id'=>'required|integer',
            'items.*.quantity'=>'required|integer|min:1|max:'.($own!==null ? 10000 : 100),
            'items.*.serial'=>'nullable|string|max:120',
            'price_list_id'=>'nullable|integer|min:1','save_price_list'=>'sometimes|boolean',
            // Competitor gaps batch 4: promo code or manual discount on a new counter sale (RA_TILL_DISCOUNTS).
            'promo_code'=>'nullable|string|max:30','discount_percent'=>'nullable|integer|min:1|max:100','discount_reason'=>'nullable|string|max:200',
        ]);
        // The shop's own payment methods are recorded as card or bank with their name kept beside the payment. Store credit is spent as the customer's own gift card.
        $ownMethod = \App\Services\Customers\RaPayMethods::find($shopId, (string) $data['payment_method']);
        if ($ownMethod) $data['payment_method'] = $ownMethod->counts_as;
        $storeCredit = $data['payment_method'] === 'store_credit';
        if ($storeCredit) {
            if (empty($data['customer_id'])) throw ValidationException::withMessages(['customer_id'=>'Choose the customer whose store credit this uses.']);
            $data['payment_method'] = 'gift_card';
            $data['gift_card_rest_method'] = $data['rest_method'] ?? null;
        }
        // Trade credit: a sale on account is a split-payment sale with the whole total left as the
        // customer's balance due, so the payment account stays the record of what is owed.
        $onAccount = $data['payment_method'] === 'on_account';
        $tradeCredit = app(\App\Services\RaTradeCredit::class);
        if ($onAccount) {
            $tradeCredit->requireOn($shopId);
            if ($request->filled('original_return_id') || !empty($data['tenders'])) {
                throw ValidationException::withMessages(['payment_method'=>'Sell on account on its own, without part payments or a linked replacement.']);
            }
            $data['payment_method'] = 'split_recorded';
        }
        $split = $data['payment_method'] === 'split_recorded';
        $giftCard = $data['payment_method'] === 'gift_card';
        $giftCards = app(\App\Services\RaGiftCards::class);
        if ($giftCard) {
            $giftCards->requireOn($shopId);
            if ($request->filled('original_return_id')) {
                throw ValidationException::withMessages(['payment_method'=>'Take a linked replacement by cash, card or bank transfer.']);
            }
        }
        $loyaltyPay = $data['payment_method'] === 'loyalty_points';
        $loyalty = app(\App\Services\RaLoyalty::class);
        if ($loyaltyPay) {
            $loyalty->requireOn($shopId);
            if ($request->filled('original_return_id')) {
                throw ValidationException::withMessages(['payment_method'=>'Take a linked replacement by cash, card or bank transfer.']);
            }
        }
        $restMethod = $giftCard ? ($data['gift_card_rest_method'] ?? null) : ($loyaltyPay ? ($data['rest_method'] ?? null) : null);
        $allowBalanceDue = $onAccount || $request->boolean('allow_balance_due');
        $tenderService = app(\App\Services\RaRetailTenderService::class);
        $normalizedTenders = $split ? $tenderService->normalize($data['tenders'] ?? []) : [];
        if (!$split && (!empty($data['tenders']) || $allowBalanceDue)) {
            throw ValidationException::withMessages(['tenders'=>'Choose split payments to record multiple payments or an outstanding balance.']);
        }
        if (($quotedPrices !== null || $stripeAttempt !== null) && ($request->exists('tenders') || $request->exists('allow_balance_due'))) {
            throw ValidationException::withMessages(['tenders'=>'Website collection and verified card checkout require their original full-payment flow.']);
        }
        $originalReturnId=isset($data['original_return_id']) ? (int)$data['original_return_id'] : null;
        if ($originalReturnId !== null && $quotedPrices !== null) {
            throw ValidationException::withMessages(['original_return_id'=>'Record a replacement at the counter, separately from a website collection.']);
        }
        $branch=$this->branch($request,(int)$data['branch_id'],['owner','manager','cashier']);
        $customerId=$data['customer_id']??null;
        if($customerId && !DB::table('ra_customers')->where('ra_shop_id',$shopId)->where('id',$customerId)->exists()){
            throw ValidationException::withMessages(['customer_id'=>'Customer not found in your shop.']);
        }
        $items=array_values($data['items']);
        $ids=array_map(fn($i)=>(int)$i['product_id'],$items);
        // 0104 bulk sales: at the counter a tracked device product may repeat, one row
        // per distinct IMEI/serial. Website collection and card checkout keep one row
        // per product. Whether a repeated product is tracked is checked once loaded.
        $repeatedIds=array_keys(array_filter(array_count_values($ids),fn($n)=>$n>1));
        $counterOnly=$quotedPrices===null && $stripeAttempt===null;
        if($repeatedIds && !$counterOnly){
            throw ValidationException::withMessages(['items'=>'Each product must appear once in the cart.']);
        }
        $serialSeen=[];
        foreach($items as $item){
            $serial=trim((string)($item['serial']??''));
            if($own===null && in_array((int)$item['product_id'],$repeatedIds,true) && ($serial==='' || (int)$item['quantity']!==1)){
                throw ValidationException::withMessages(['items'=>'Each product must appear once in the cart, unless each row is a tracked device with its own IMEI/serial.']);
            }
            if($serial==='') continue;
            $serialKey=mb_strtoupper($serial);
            if(isset($serialSeen[$serialKey])) throw ValidationException::withMessages(['items'=>'IMEI/serial '.$serial.' is in the cart more than once.']);
            $serialSeen[$serialKey]=true;
        }
        $draftId=($counterOnly && isset($data['draft_id'])) ? (int)$data['draft_id'] : null;
        // Trade POS price lists: only a new counter sale is priced from a list. Choosing a list for this sale
        // (or saving it to the customer) is for an owner or manager.
        $priceListOverride=isset($data['price_list_id']) ? (int)$data['price_list_id'] : null;
        $savePriceList=$request->boolean('save_price_list');
        $usePriceLists=$counterOnly && $own===null && $originalReturnId===null && \App\Services\RaPriceLists::available();
        if(($priceListOverride!==null || $savePriceList) && (!$usePriceLists || !in_array($request->user()->ra_role,\App\Services\RaPriceLists::MANAGERS,true))){
            throw ValidationException::withMessages(['price_list_id'=>'Only an owner or manager can choose a price list for a new counter sale.']);
        }
        if($savePriceList && ($priceListOverride===null || !$customerId)){
            throw ValidationException::withMessages(['price_list_id'=>'Choose a customer and a price list to save it to the customer.']);
        }
        // Till extras (quick items, bills, unlocks, orders, repair payments) are sent as negative ids and hold no stock.
        $extraIds=array_values(array_filter($ids,fn($i)=>$i<0));
        if($extraIds){
            if(!$counterOnly || $originalReturnId!==null) throw ValidationException::withMessages(['items'=>'Quick items, bills, unlocks and repairs are only for a new counter sale.']);
            if(count($extraIds)!==count(array_unique($extraIds))) throw ValidationException::withMessages(['items'=>'The same quick item, bill, unlock or repair is in the basket twice. Take one out.']);
            $ids=array_values(array_filter($ids,fn($i)=>$i>0));
        }
        $stockItems=$extraIds ? array_values(array_filter($items,fn($i)=>(int)$i['product_id']>0)) : $items;
        // A repeated POST with the same token and same payload returns the *original*
        // receipt, even if its stock is now sold. Reusing a token for different input
        // is rejected rather than silently accepting a changed sale.
        $checkoutPayload=[
            'branch_id'=>(int)$branch->id,
            'customer_id'=>$customerId ? (int)$customerId : null,
            'payment_method'=>$data['payment_method'],
            'tendered'=>($data['payment_method']==='cash' || $restMethod==='cash') ? trim((string)($data['tendered']??'')) : null,
            'items'=>array_map(function($item){
                return ['product_id'=>(int)$item['product_id'],
                    'quantity'=>(int)$item['quantity'],
                    'serial'=>trim((string)($item['serial']??''))];
            },$items),
        ];
        // Keep the exact historical hash for ordinary checkout replays.
        if ($originalReturnId !== null) $checkoutPayload['original_return_id']=$originalReturnId;
        if ($split) { $checkoutPayload['tenders']=$normalizedTenders; $checkoutPayload['allow_balance_due']=$allowBalanceDue; }
        if ($onAccount) $checkoutPayload['on_account']=true;
        if ($storeCredit) $data['gift_card_code']=\App\Services\Customers\RaStoreCredit::codeFor($shopId,(int)$customerId,(int)$branch->id,(int)$request->user()->id);
        if ($giftCard) {
            $checkoutPayload['gift_card']=\App\Services\RaGiftCards::hashCode($shopId,(string)$data['gift_card_code']);
            $checkoutPayload['gift_card_rest_method']=$restMethod;
        }
        $soldBy = isset($data['sold_by_user_id']) ? (int)$data['sold_by_user_id'] : null;
        if ($ownMethod) $checkoutPayload['own_method']=(int)$ownMethod->id;
        if ($soldBy !== null) {
            app(\App\Services\RaStaffCommissions::class)->assertSeller($shopId, (int)$branch->id, $soldBy);
            $checkoutPayload['sold_by_user_id']=$soldBy;
        }
        if ($loyaltyPay) { $checkoutPayload['redeem_points']=(int)$data['redeem_points']; $checkoutPayload['rest_method']=$restMethod; }
        if ($priceListOverride!==null) { $checkoutPayload['price_list_id']=$priceListOverride; $checkoutPayload['save_price_list']=$savePriceList; }
        $discountInput=null;
        if (trim((string)($data['promo_code']??''))!=='' || !empty($data['discount_percent'])) {
            if (!$counterOnly || $originalReturnId!==null) throw ValidationException::withMessages(['promo_code'=>'Discounts are only for new counter sales.']);
            $discountInput=['promo_code'=>\App\Services\RaTillDiscounts::normaliseCode($data['promo_code']??''),
                'discount_percent'=>isset($data['discount_percent']) ? (int)$data['discount_percent'] : null,
                'discount_reason'=>trim((string)($data['discount_reason']??''))];
            $checkoutPayload['discount']=$discountInput;
        }
        if ($own!==null) $checkoutPayload['own']=$own;
        if ($exchange !== null) $checkoutPayload['exchange']=$exchange;
        $checkoutHash=hash('sha256',json_encode($checkoutPayload,JSON_UNESCAPED_SLASHES));
        $saleResult=DB::transaction(function()use($request,$ownMethod,$storeCredit,$shopId,$branch,$data,$items,$ids,$customerId,$checkoutHash,$quotedPrices,$postageId,$originalReturnId,$stripeAttempt,$split,$allowBalanceDue,$normalizedTenders,$tenderService,$giftCard,$giftCards,$restMethod,$loyaltyPay,$loyalty,$soldBy,$repeatedIds,$draftId,$usePriceLists,$priceListOverride,$savePriceList,$discountInput,$onAccount,$tradeCredit,$extraIds,$stockItems,$own,$exchange){
            // The unique shop/token key serializes concurrent duplicate requests.
            // Both idempotency reservation and sale commit occur in this transaction.
            $token=$data['checkout_token'];
            $created=DB::table('ra_checkout_requests')->insertOrIgnore([
                'ra_shop_id'=>$shopId,'ra_branch_id'=>$branch->id,
                'user_id'=>$request->user()->id,
                'token'=>$token,'request_hash'=>$checkoutHash,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            $attempt=DB::table('ra_checkout_requests')->where('ra_shop_id',$shopId)
                ->where('token',$token)->lockForUpdate()->first();
            if(!$attempt) throw ValidationException::withMessages([
                'checkout_token'=>'Could not reserve this checkout. Refresh and try again.'
            ]);
            if(!hash_equals($attempt->request_hash,$checkoutHash) ||
                (int)$attempt->user_id!==(int)$request->user()->id ||
                (int)$attempt->ra_branch_id!==(int)$branch->id){
                throw ValidationException::withMessages([
                    'checkout_token'=>'This checkout form was already used for different details. Refresh the Checkout page.'
                ]);
            }
            if($attempt->ra_sale_id){
                $prior=DB::table('ra_sales')->where('id',$attempt->ra_sale_id)
                    ->where('ra_shop_id',$shopId)->where('ra_branch_id',$branch->id)->first();
                if(!$prior) throw ValidationException::withMessages([
                    'checkout_token'=>'Original checkout cannot be verified. Contact the shop owner.'
                ]);
                return ['id'=>(int)$prior->id,'replayed'=>true];
            }
            if(!$created) throw ValidationException::withMessages([
                'checkout_token'=>'Checkout is already being processed. Wait before retrying.'
            ]);
            $products=DB::table('ra_products')->where('ra_shop_id',$shopId)->whereIn('id',$ids)
                ->where('is_active',true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if($products->count()!==count(array_unique($ids))) throw ValidationException::withMessages(['items'=>'One or more products are not available.']);
            foreach($repeatedIds as $repeatedId){
                if($own===null && !$products[$repeatedId]->serialized) throw ValidationException::withMessages(['items'=>'Each product must appear once in the cart. Set the quantity on one row for '.$products[$repeatedId]->name.'.']);
            }
            // Trade POS: a new counter sale respects the owner's Parts / Accessories / Device sales switches.
            // Website collections, verified card payments and linked replacements finish as they started.
            if($quotedPrices===null && $stripeAttempt===null && $originalReturnId===null){
                // Trade POS invited shops: the inviting trader can pause this shop's free till for new counter sales.
                if(\App\Services\RaTradeInvites::posPaused($shopId)){
                    throw ValidationException::withMessages(['items'=>'New counter sales are paused for this shop by the trader who invited it. Your records and other services are not affected.']);
                }
                \App\Services\RaTradeLines::assertAllowed($shopId,$products->values());
            }
            $exchangeContext=$originalReturnId !== null
                ? app(\App\Services\RaRetailExchangeService::class)->lockForCheckout(
                    $request,$shopId,(int)$branch->id,$customerId ? (int)$customerId : null,$originalReturnId)
                : null;
            $priceList=['list'=>null,'source'=>null];
            if ($usePriceLists) {
                $priceList=\App\Services\RaPriceLists::resolve($shopId,$customerId ? (int)$customerId : null,$priceListOverride);
                if ($priceList['list']) {
                    // Change only the in-memory products used for this receipt; the saved unit price is what is charged.
                    foreach (\App\Services\RaPriceLists::prices($shopId,$priceList['list'],$products) as $id=>$unit) $products[$id]->price_pence=$unit;
                }
            }
            // A phone with its own price beside the IMEI is sold at that price, as in a bulk sale. Online orders and payments keep the price they were agreed at.
            $units=($own===null && $quotedPrices===null && $stripeAttempt===null && !$request->attributes->get('ra_price_agreed')) ? \App\Services\Phones\PhoneTill::own($shopId,$items) : [];
            $offerProducts=$products;
            if($units) { [$offerItems,$offerProducts]=\App\Services\Phones\PhoneTill::split($items,$products,$units); $stockItems=array_values(array_filter($offerItems,fn($i)=>(int)$i['product_id']>0)); }
            // Batch 6: live multibuy offers apply by themselves to new counter sales, after any price list.
            $multibuy=($own===null && $quotedPrices===null && $stripeAttempt===null && $originalReturnId===null) ? \App\Services\RaMultibuy::apply($shopId,$offerProducts,$stockItems) : [];
            if ($multibuy && $discountInput && $discountInput['promo_code']!=='' && ($blockedOffer=\App\Services\RaMultibuy::blocksCodes($multibuy))!==null) {
                throw ValidationException::withMessages(['promo_code'=>'Promo codes can\'t be used with the '.$blockedOffer.' offer.']);
            }
            // Batch 4: a discount lowers the in-memory unit prices after any price list, before VAT is worked out.
            $discount=$discountInput ? \App\Services\RaTillDiscounts::apply($shopId,$request->user(),$offerProducts,$stockItems,$discountInput) : null;
            if($units) $units=\App\Services\Phones\PhoneTill::after($units,$offerProducts);
            // Added after offers and discounts, so a customer's bill or repair is never discounted with the products.
            $extras=\App\Services\Till\RaTillExtras::forSale($shopId,(int)$branch->id,$extraIds,$items,!empty($own['repairs']));
            $extrasPence=0;
            foreach($items as $i) if($extras->has((int)$i['product_id'])) $extrasPence+=$extras[(int)$i['product_id']]->price_pence*(int)$i['quantity'];
            if($own!==null && $own['charge']>0) {
                $row=\App\Services\Till\RaTillExtras::add($shopId,(int)$branch->id,(int)$request->user()->id,'quick',$own['charge_name'],(int)$own['charge'],0,\App\Services\Phones\PhoneTrade::vat($shopId) ? 2000 : 0);
                $extras=$extras->put(-(int)$row->id,\App\Services\Till\RaTillExtras::asProduct($row));
                $items[]=['product_id'=>-(int)$row->id,'quantity'=>1,'serial'=>''];
                $extrasPence=(int)$own['charge'];
            }
            if($extras->isNotEmpty()) $products=$products->union($extras);
            if ($quotedPrices !== null) {
                foreach ($products as $id => $product) {
                    if (!isset($quotedPrices[$id]) || !is_int($quotedPrices[$id]) || $quotedPrices[$id] < 0) {
                        throw ValidationException::withMessages(['items'=>'The collection price could not be verified.']);
                    }
                    // Change only the in-memory product used to build this receipt and VAT lines.
                    $product->price_pence = $quotedPrices[$id];
                }
            }
            $priced = $stripeAttempt === null
                ? $this->priceStripeCart($shopId, (int) $branch->id, $items, $products, $own['lines'] ?? [], $units)
                : app(\App\Services\RaStripeCartSnapshot::class)->postingLines($stripeAttempt, $products);
            $lines = $priced['lines']; $total = $priced['total']; $vat = $priced['vat'];
            if($total<=0) throw ValidationException::withMessages(['items'=>'A sale must have a positive total.']);
            if($total>999999999999) throw ValidationException::withMessages(['items'=>'Cart total is too large.']);
            $tenderPlan = null;
            $paid = $total;
            $creditAccount = $onAccount ? $tradeCredit->assertCanSell($shopId, $customerId ? \App\Services\Customers\RaCustomerGroups::payer($shopId,(int)$customerId) : null, $total) : null;
            if ($split) {
                $tenderPlan = $tenderService->plan($normalizedTenders, $total, $allowBalanceDue);
                if ($tenderPlan['balance_due_pence'] > 0) {
                    // A customer with an approved credit account may be sold to on account by any till user.
                    abort_unless($onAccount || in_array($request->user()->ra_role, ['owner','manager'], true), 403,
                        'Only an owner or manager can authorize a customer balance due.');
                    $accountCustomer = $customerId ? DB::table('ra_customers')->where('ra_shop_id',$shopId)
                        ->where('id',$customerId)->sharedLock()->first(['name']) : null;
                    if (!$accountCustomer || trim((string)$accountCustomer->name) === '') {
                        throw ValidationException::withMessages(['customer_id'=>'Select a customer with a recorded name before completing a sale with a balance due.']);
                    }
                    if ($exchangeContext !== null) {
                        throw ValidationException::withMessages(['tenders'=>'Collect the full replacement price separately; a linked replacement cannot leave a balance due.']);
                    }
                }
                $paid = $tenderPlan['applied_pence'];
                $tendered = $tenderPlan['received_pence'];
                $change = $tenderPlan['change_pence'];
            } elseif ($giftCard || $loyaltyPay) {
                if ($giftCard) {
                    // Lock the card now so the amount it covers cannot change before it is redeemed below.
                    $card = $giftCards->find($shopId, (string)$data['gift_card_code'], true);
                    if ($storeCredit && (!$card || (int)$card->balance_pence < 1)) throw ValidationException::withMessages(['payment_method'=>'This customer has no store credit.']);
                    if (!$card) throw ValidationException::withMessages(['gift_card_code'=>'Gift card not found.']);
                    $cardTake = min($total, (int)$card->balance_pence);
                    if ($cardTake <= 0) throw ValidationException::withMessages(['gift_card_code'=>'This gift card has no balance left.']);
                } else {
                    $cardTake = $loyalty->quoteRedemption($shopId, $customerId ? (int)$customerId : null, (int)$data['redeem_points'], $total);
                }
                $rest = $total - $cardTake;
                if ($rest > 0 && $restMethod === null) {
                    throw ValidationException::withMessages([($giftCard && !$storeCredit ? 'gift_card_rest_method' : 'rest_method')=>($storeCredit ? 'The store credit' : ($giftCard ? 'The card' : 'The points')).' cover'.($giftCard ? 's' : '').' £'.number_format($cardTake/100,2)
                        .'. Choose how the remaining £'.number_format($rest/100,2).' is paid.']);
                }
                if ($rest === 0) $restMethod = null;
                $restTendered = $restMethod==='cash' && trim((string)($data['tendered']??''))!=='' ? $this->pence((string)$data['tendered']) : $rest;
                if ($restTendered < $rest) throw ValidationException::withMessages(['tendered'=>'Cash tendered must cover the remaining £'.number_format($rest/100,2).'.']);
                $tendered = $cardTake + $restTendered;
                $change = $restTendered - $rest;
            } else {
                $tendered=$data['payment_method']==='cash' ? $this->pence((string)($data['tendered']??'')) : $total;
                if($tendered<$total) throw ValidationException::withMessages(['tendered'=>'Amount tendered must cover the sale total.']);
                $change = $tendered-$total;
            }
            $stocks=[];
            foreach($products->keys()->sort()->values() as $id){
                if ($postageId===(int)$id || $id<0) continue;
                DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id'=>$shopId,'ra_branch_id'=>$branch->id,
                    'ra_product_id'=>$id,'quantity'=>0,'created_at'=>now(),'updated_at'=>now()]);
                $stocks[$id]=DB::table('ra_stocks')->where('ra_shop_id',$shopId)
                    ->where('ra_branch_id',$branch->id)->where('ra_product_id',$id)->lockForUpdate()->first();
            }
            $cartQty=[];
            foreach($lines as $line){
                $p=$line['product'];
                if ($p->id<0) continue; // till extra: no stock
                if ($postageId===(int)$p->id) {
                    if (!$quotedPrices || $p->serialized || $p->publish_website || $line['qty']!==1) throw ValidationException::withMessages(['items'=>'Check the saved delivery charge.']);
                    continue;
                }
                // W141_SHARED_RESERVATION_GUARD: POS may sell only unreserved branch stock.
                $held = (int) DB::table('ra_stripe_stock_reservations')
                    ->where('ra_shop_id', $shopId)->where('ra_branch_id', $branch->id)
                    ->where('ra_product_id', $p->id)->where('status', 'reserved')
                    ->sum('quantity') + \App\Support\RaStockRequestHolds::held($shopId, (int) $branch->id, (int) $p->id);
                // Stock is checked against the whole cart for the product, not row by row.
                $cartQty[$p->id]=($cartQty[$p->id]??0)+$line['qty'];
                if ((int) $stocks[$p->id]->quantity - $held < $cartQty[$p->id]) {
                    throw ValidationException::withMessages(['items' => 'Insufficient unreserved stock for '.$p->name.' at this branch.']);
                }
                if ($p->serialized && $line['serial'] !== '' && DB::table('ra_stripe_stock_reservations')
                    ->where('ra_shop_id', $shopId)->where('ra_branch_id', $branch->id)
                    ->where('ra_product_id', $p->id)->where('serial', $line['serial'])
                    ->where('status', 'reserved')->exists()) {
                    throw ValidationException::withMessages(['items' => 'IMEI/serial is reserved for an online order.']);
                }
                if($stocks[$p->id]->quantity<$cartQty[$p->id]) throw ValidationException::withMessages(['items'=>'Insufficient stock for '.$p->name.' at this branch.']);
                if($p->serialized){
                    if($line['serial']==='') throw ValidationException::withMessages(['items'=>'Enter the IMEI/serial for '.$p->name.'.']);
                    $unit=DB::table('ra_serial_units')->where('ra_shop_id',$shopId)
                        ->where('ra_branch_id',$branch->id)->where('ra_product_id',$p->id)
                        ->where('serial',$line['serial'])->where('status','in_stock')->lockForUpdate()->first();
                    if(!$unit) throw ValidationException::withMessages(['items'=>'IMEI/serial not available for '.$p->name.'.']);
                }
            }
            $soldAt=isset($own['sold_at']) ? \Carbon\Carbon::parse($own['sold_at'],'UTC') : now();
            $saleId=DB::table('ra_sales')->insertGetId([
                'ra_shop_id'=>$shopId,'ra_branch_id'=>$branch->id,'ra_customer_id'=>$customerId,
                'user_id'=>$request->user()->id,'subtotal_pence'=>$total-$vat,
                'vat_pence'=>$vat,'total_pence'=>$total,'paid_pence'=>$paid,
                'tendered_pence'=>$tendered,'change_pence'=>$change,
                'payment_method'=>$data['payment_method'],'status'=>'completed',
                'created_at'=>$soldAt,'updated_at'=>now()
            ]+($priceList['list'] ? ['price_list_id'=>(int)$priceList['list']->id,'price_list_name'=>(string)$priceList['list']->name,'price_list_source'=>$priceList['source']] : []));
            if ($own!==null) DB::table('ra_sale_extras')->insert(['ra_sale_id'=>$saleId,'ra_shop_id'=>$shopId,'created_at'=>now(),'updated_at'=>now()]+$own['extras']);
            if ($discount) \App\Services\RaTillDiscounts::record($shopId,(int)$branch->id,$saleId,$discount,$total-$extrasPence);
            if ($multibuy) \App\Services\RaMultibuy::record($shopId,$saleId,$multibuy,(int)$request->user()->id);
            if ($savePriceList && $priceList['list']) {
                DB::table('ra_customers')->where('ra_shop_id',$shopId)->where('id',$customerId)->update(['price_list_id'=>(int)$priceList['list']->id,'updated_at'=>now()]);
                $this->audit($request,$shopId,'customer.price_list_assigned',['customer_id'=>(int)$customerId,'price_list_id'=>(int)$priceList['list']->id,'sale_id'=>$saleId]);
            }
            if ($giftCard) {
                $redeemed = $giftCards->redeemForSale($shopId, (int)$branch->id, (int)$request->user()->id,
                    (string)$data['gift_card_code'], $saleId, $cardTake);
                abort_unless($redeemed['redeemed_pence'] === $cardTake, 409, 'The gift card balance changed. Try again.');
                $paymentId=DB::table('ra_payments')->insertGetId(['ra_sale_id'=>$saleId,'method'=>'gift_card',
                    'amount_pence'=>$cardTake,'created_at'=>now(),'updated_at'=>now()]);
                if ($storeCredit) \App\Services\Customers\RaPayMethods::label($shopId,$paymentId,'Store credit');
                if ($rest > 0) DB::table('ra_payments')->insert(['ra_sale_id'=>$saleId,'method'=>$restMethod,
                    'amount_pence'=>$rest,'created_at'=>now(),'updated_at'=>now()]);
            } elseif ($loyaltyPay) {
                $loyalty->redeemForSale($shopId, (int)$customerId, $saleId, (int)$data['redeem_points'], (int)$request->user()->id);
                DB::table('ra_payments')->insert(['ra_sale_id'=>$saleId,'method'=>'loyalty_points',
                    'amount_pence'=>$cardTake,'created_at'=>now(),'updated_at'=>now()]);
                if ($rest > 0) DB::table('ra_payments')->insert(['ra_sale_id'=>$saleId,'method'=>$restMethod,
                    'amount_pence'=>$rest,'created_at'=>now(),'updated_at'=>now()]);
            } elseif ($exchange !== null) {
                abort_unless($total === $exchange['applied'] + $exchange['net'],409,'Exchange sale price changed.');
                DB::table('ra_payments')->insert(['ra_sale_id'=>$saleId,'method'=>'trade_in',
                    'amount_pence'=>$exchange['applied'],'created_at'=>$soldAt,'updated_at'=>now()]);
                if ($exchange['net'] > 0) DB::table('ra_payments')->insert(['ra_sale_id'=>$saleId,
                    'method'=>$exchange['method'],'amount_pence'=>$exchange['net'],'created_at'=>$soldAt,'updated_at'=>now()]);
            } elseif (!$split) {
                $paymentId=DB::table('ra_payments')->insertGetId(['ra_sale_id'=>$saleId,'method'=>$data['payment_method'],
                    'amount_pence'=>$total,'created_at'=>$soldAt,'updated_at'=>now()]);
                if ($ownMethod) \App\Services\Customers\RaPayMethods::label($shopId,$paymentId,$ownMethod->name,(int)$ownMethod->id);
            }
            // Card taken on a connected terminal (SumUp / Worldpay): the approved terminal payment must match this sale.
            if ($request->filled('terminal_payment_id') && $stripeAttempt === null) {
                app(\App\Services\RaCardTerminals::class)->attachToSale($shopId, (int) $branch->id,
                    (int) $request->input('terminal_payment_id'), $saleId, $total, $data['payment_method'], $split);
            }
            foreach($lines as $line){
                $p=$line['product'];$unitId=null;
                if($p->serialized){
                    $unit=DB::table('ra_serial_units')->where('ra_shop_id',$shopId)
                        ->where('ra_branch_id',$branch->id)->where('ra_product_id',$p->id)
                        ->where('serial',$line['serial'])->where('status','in_stock')->lockForUpdate()->first();
                    $unitId=$unit->id;
                    DB::table('ra_serial_units')->where('id',$unitId)->update(['status'=>'sold','ra_sale_id'=>$saleId,'updated_at'=>now()]);
                }
                $saleLineId=DB::table('ra_sale_lines')->insertGetId(['ra_sale_id'=>$saleId,'ra_product_id'=>$p->id<0 ? \App\Services\Till\RaTillExtras::shell($shopId,$p->extra->kind) : $p->id,
                    'ra_serial_unit_id'=>$unitId,'product_name'=>$p->name,'sku'=>$p->sku,
                    'quantity'=>$line['qty'],'unit_pence'=>$p->price_pence,'line_pence'=>$line['line'],
                    'vat_bps'=>$line['rate'],'vat_pence'=>$line['vat'],'created_at'=>now(),'updated_at'=>now()]);
                if($line['margin_evidence']) {
                    $ev=$line['margin_evidence'];
                    $changed=DB::table('ra_margin_evidence')->where('id',$ev->id)
                        ->where('ra_shop_id',$shopId)->where('eligibility_status','tax_approved')
                        ->whereNull('ra_sale_line_id')->update(['ra_sale_line_id'=>$saleLineId,'updated_at'=>now()]);
                    if($changed!==1) throw ValidationException::withMessages(['items'=>'Margin evidence was used in another sale.']);
                    DB::table('ra_margin_sale_postings')->insert(['ra_shop_id'=>$shopId,
                        'ra_branch_id'=>$branch->id,'ra_sale_id'=>$saleId,'ra_sale_line_id'=>$saleLineId,
                        'ra_margin_evidence_id'=>$ev->id,'serial'=>$line['serial'],
                        'purchase_pence'=>$ev->purchase_pence,'sale_pence'=>$line['line'],
                        'margin_pence'=>$line['margin_pence'],'vat_pence'=>$line['vat'],
                        'created_at'=>now(),'updated_at'=>now()]);
                }
                if ($p->id<0) { \App\Services\Till\RaTillExtras::sold($shopId,$p->extra,$saleId,$saleLineId); continue; }
                if ($postageId===(int)$p->id) continue;
                DB::table('ra_stocks')->where('id',$stocks[$p->id]->id)->decrement('quantity',$line['qty'],['updated_at'=>now()]);
                DB::table('ra_stock_movements')->insert(['ra_shop_id'=>$shopId,
                    'ra_branch_id'=>$branch->id,'ra_product_id'=>$p->id,'ra_sale_id'=>$saleId,
                    'user_id'=>$request->user()->id,'quantity_change'=>-$line['qty'],'reason'=>'sale',
                    'serial'=>$p->serialized?$line['serial']:null,'created_at'=>now(),'updated_at'=>now()]);
            }
            DB::table('ra_checkout_requests')->where('id',$attempt->id)
                ->whereNull('ra_sale_id')->update(['ra_sale_id'=>$saleId,'updated_at'=>now()]);
            if ($draftId !== null) app(\App\Services\RaCheckoutDrafts::class)->markPosted($request->user(),$shopId,(int)$branch->id,$draftId,$saleId);
            if ($stripeAttempt !== null) {
                $consumed = DB::table('ra_stripe_stock_reservations')
                    ->where('ra_stripe_payment_attempt_id', $stripeAttempt->id)
                    ->where('ra_shop_id', $shopId)->where('ra_branch_id', $branch->id)
                    ->where('status', 'consuming')->update(['status' => 'consumed', 'updated_at' => now()]);
                abort_unless($consumed === count($lines), 409, 'The paid stock hold could not be consumed exactly once.');
            }
            if ($split) $tenderService->recordInitial($shopId, $saleId, (int)$request->user()->id, $token, $tenderPlan);
            if ($onAccount) $tradeCredit->recordInvoice($shopId, (int)$creditAccount->ra_customer_id, $saleId, $total, (int)$request->user()->id, $creditAccount);
            \App\Support\RaRetailCashLedger::recordSale($shopId, $saleId, $request->user()->id);
            if (($giftCard || $loyaltyPay) && $restMethod === 'cash') \App\Support\RaRetailCashLedger::recordSaleRemainderCash($shopId, $saleId, $rest, $request->user()->id);
            if (($exchange['method'] ?? null) === 'cash') {
                \App\Support\RaRetailCashLedger::accountCash($shopId,(int)$branch->id,$exchange['net'],
                    (int)$request->user()->id,'Exchange balance on sale #'.$saleId,$exchange['reference']);
            }
            $loyalty->earnForSale($shopId, $saleId, (int)$request->user()->id);
            app(\App\Services\RaStaffCommissions::class)->recordSale($shopId, $saleId, $soldBy);
            app(\App\Services\RaRetailDocuments::class)->recordSale($shopId, $saleId, $exchange);
            if ($exchangeContext !== null) {
                app(\App\Services\RaRetailExchangeService::class)->recordReplacement($request,$exchangeContext,$saleId);
            }
            $this->audit($request,$shopId,'sale.completed',['sale_id'=>$saleId,'total_pence'=>$total]);
            return ['id'=>$saleId,'replayed'=>false];
        },3);
        if (!$saleResult['replayed'] && $request->boolean('marketing_opt_in')) {
            $this->marketingOptIn($request, $shopId, DB::table('ra_sales')->where('id', $saleResult['id'])->value('ra_customer_id'), 'till', 'sale #'.$saleResult['id']);
        }
        if ($exchange !== null || $stripeAttempt !== null) return (int) $saleResult['id'];
        return redirect()->route('ra.sales.show',$saleResult['id'])->with('message',
            $saleResult['replayed'] ? 'This sale was already recorded; showing the original receipt.'
                : 'Sale completed and inventory updated.');
    }

    public function receipt(Request $request, int $id)
    {
        $shopId=$this->member($request,['owner','manager','cashier']);
        $sale=DB::table('ra_sales as s')->join('ra_branches as b','b.id','=','s.ra_branch_id')
            ->where('s.ra_shop_id',$shopId)->where('s.id',$id)
            ->select('s.*','b.name as branch_name','b.address as branch_address','b.phone as branch_phone')->first();
        abort_unless($sale,404);
        // Non-owners may read historical receipts only for branches they belong to.
        // Do not rely on UI links: protect direct receipt URLs as well.
        if($request->user()->ra_role!=='owner'){
            $assigned=DB::table('ra_branch_user')->where('ra_shop_id',$shopId)
                ->where('ra_branch_id',$sale->ra_branch_id)
                ->where('user_id',$request->user()->id)->exists();
            abort_unless($assigned,403);
        }
        if ($request->hasHeader('X-Till-Printer')) {
            return app(\App\Services\RaDesktopDevices::class)->printerScope($request, $shopId, (int) $sale->ra_branch_id);
        }
        $lines=DB::table('ra_sale_lines as l')->leftJoin('ra_serial_units as u','u.id','=','l.ra_serial_unit_id')
            ->where('l.ra_sale_id',$sale->id)->select('l.*','u.serial as imei_serial')->orderBy('l.id')->get();
        $marginPostings=DB::table('ra_margin_sale_postings')->where('ra_shop_id',$shopId)
            ->where('ra_sale_id',$sale->id)->pluck('vat_pence','ra_sale_line_id');
        $customerVat=$lines->sum(function($l)use($marginPostings){
            return $marginPostings->has($l->id)?0:(int)$l->vat_pence;
        });
        $shop=DB::table('ra_shops')->where('id',$shopId)->first();
        $customer=$sale->ra_customer_id ? DB::table('ra_customers')->where('ra_shop_id',$shopId)->where('id',$sale->ra_customer_id)->first():null;
        $document=app(\App\Services\RaRetailDocuments::class)->saleForDisplay($shopId,$id);
        $retailExchanges=DB::table('ra_retail_exchanges')->where('ra_shop_id',$shopId)
            ->where('ra_branch_id',$sale->ra_branch_id)
            ->where(fn($query)=>$query->where('original_sale_id',$id)->orWhere('replacement_sale_id',$id))
            ->orderBy('id')->get(['id','original_sale_id','replacement_sale_id','ra_sale_return_id']);
        return view('ra.operations.receipt',compact('sale','lines','shop','customer','marginPostings','customerVat','document','retailExchanges'));
    }

    public function repairs(Request $request)
    {
        $shopId=$this->member($request,['owner','manager','cashier','technician']);
        $branches=$this->branches($request,['owner','manager','cashier','technician']);
        $branchIds=$branches->pluck('id');
        $q=DB::table('ra_repairs as r')->join('ra_branches as b','b.id','=','r.ra_branch_id')
            ->join('ra_customers as c','c.id','=','r.ra_customer_id')
            ->where('r.ra_shop_id',$shopId)->whereIn('r.ra_branch_id',$branchIds)
            ->select('r.*','b.name as branch_name','c.name as customer_name');
        if($request->user()->ra_role==='technician')$q->where('r.assigned_to',$request->user()->id);
        $tools=RaTicketTools::enabled($shopId);
        $places=\App\Services\RaShopLayouts::for($request->user());
        if($places['two']&&!$request->boolean('advanced')&&$request->query('view')!=='bulk')return $this->repairsByLayout($request,$places,$tools,$shopId);
        $view=in_array($request->query('view'),['table','cards','board'],true)?$request->query('view'):$places['repairs'];
        $filters=$places['repair_filters'];
        // How many repairs sit at each stage, for layouts that list the stages.
        $stageCounts=$filters==='bar'?null:(clone $q)->select('r.status',DB::raw('count(*) as n'))->groupBy('r.status')->pluck('n','status');
        if(in_array($request->query('status'),self::REPAIR_STATUSES,true))$q->where('r.status',$request->query('status'));
        if($tools)RaTicketTools::list($q,$request,$shopId);
        if(\App\Support\RaSimpler::on())\App\Services\RaSimplerOverview::filter($q,(string)$request->query('need'));
        // Release 1.5: search within the caller's permitted shop/branch records only.
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $search = mb_substr($search, 0, 100);
            $term = '%'.addcslashes($search, '%_\\').'%';
            $q->where(function ($sub) use ($term, $search) {
                $sub->where('r.device_brand', 'like', $term)
                    ->orWhere('r.device_model', 'like', $term)
                    ->orWhere('r.fault', 'like', $term)
                    ->orWhere('c.name', 'like', $term);
                if (preg_match('/^(?:#?RA-R)?(\d+)$/i', $search, $match)) {
                    $sub->orWhere('r.id', (int) $match[1]);
                }
            });
        }
        // The board shows open jobs side by side by stage, newest first, up to a sensible number.
        $board=$view==='board'?(clone $q)->whereNotIn('r.status',['completed','collected','cancelled'])->orderByDesc('r.id')->limit(self::BOARD_LIMIT+1)->get():null;
        $repairs=$q->orderByDesc('r.id')->paginate(20)->withQueryString();
        $customers=DB::table('ra_customers')->where('ra_shop_id',$shopId)->orderBy('name')->get();
        $technicians=DB::table('users')->where('ra_shop_id',$shopId)->where('ra_role','technician')
            ->where('ra_status','active')->whereNull('deleted_at')->orderBy('name')->get();
        return view('ra.operations.repairs',compact('repairs','branches','customers','technicians','view','filters','stageCounts','board')+[
            'boardLimit'=>self::BOARD_LIMIT,'tools'=>$tools,'ticketStatuses'=>$tools?RaTicketTools::statuses($shopId):collect(),
            'statuses'=>self::REPAIR_STATUSES,
            'canCreate'=>in_array($request->user()->ra_role,['owner','manager','cashier'],true)
        ]);
    }

    /** The repairs list in the shape the shop's layout asks for (second edition). */
    private function repairsByLayout(Request $request,array $places,bool $tools,int $shopId)
    {
        $u=$request->user(); $P=\App\Services\RaLayoutPages::class;
        $views=array_merge(['table','dense','rows','cards','board','split','grouped'],$places['jobs']==='track'?['track']:[]);
        $view=in_array($request->query('view'),$views,true)?$request->query('view'):$places['jobs'];
        $q=$P::jobs($u); $counts=$P::counts($q,$u);
        $search=mb_substr(trim((string)$request->query('q','')),0,100);
        $stages=['open','late','today','mine','booked','waiting','repair','ready','done','all'];
        $stage=in_array($request->query('stage'),$stages,true)?$request->query('stage'):($search!==''?'all':'open');
        if($search!==''){
            $term='%'.addcslashes($search,'%_\\').'%';
            $q->where(function($s)use($term,$search){
                foreach(['r.device_brand','r.device_model','r.fault','r.imei_serial','c.name','c.phone'] as $c)$s->orWhere($c,'like',$term);
                if(preg_match('/^(?:#?RA-R|#)?(\d+)$/i',$search,$m))$s->orWhere('r.id',(int)$m[1]);
            });
        }
        // Links from other pages (one status, rush, overdue, a technician, a period) keep working.
        if($tools)RaTicketTools::list($q,$request,$shopId);
        $linked=array_filter($request->only($tools?['status','show','tech','period']:['status']),fn($v)=>$v!==null&&$v!=='');
        if(in_array($request->query('status'),self::REPAIR_STATUSES,true))$q->where('r.status',$request->query('status'));
        if($linked&&!$request->query('stage'))$stage='all';else $P::stage($q,$stage,$u);
        // The work list goes by what is due first; the others by what came in last.
        if($view==='track')$q->orderByRaw('case when r.due_date is null then 1 else 0 end')->orderBy('r.due_date')->orderByRaw('case when r.due_time is null then 1 else 0 end')->orderBy('r.due_time');
        $q->orderByDesc('r.id');
        $board=in_array($view,['board','grouped'],true)?(clone $q)->whereNotIn('r.status',$P::DONE)->limit(self::BOARD_LIMIT)->get():collect();
        $repairs=$q->paginate(20)->withQueryString();
        $P::names($board,$shopId,$tools);$P::names($repairs->getCollection(),$shopId,$tools);
        $panel=$places['panel']!=='none'||$view==='split';
        if($places['panel']==='none')$places['panel']='job';
        $first=$board->first()??$repairs->first();
        $job=$panel&&($id=(int)$request->query('job')?:($first->id??0))?$P::job($u,(int)$id):null;
        $boss=in_array($u->ra_role,['owner','manager'],true); $can=$P::counter($u);
        $more=array_values(array_filter([
            $tools&&$can?['Change several at once',route('ra.repairs',['view'=>'bulk'])]:null,
            $tools?['Calendar',route('ra.tickets.calendar')]:null,
            $can?['Advanced ticket',route('ra.repairs',['advanced'=>1])]:null,
            $tools&&$boss?['Ticket statuses',route('ra.tickets.statuses')]:null,
            $boss&&Schema::hasTable('ra_repair_packaging')&&\App\Support\RaShopFeatures::allows($shopId,'repair-packaging')?['Postal packaging',route('ra.packaging.index')]:null,
            $boss&&\Illuminate\Support\Facades\Route::has('ra.record-files.index')?['Repair spreadsheets',route('ra.record-files.index',['domain'=>'repairs'])]:null]));
        if($view==='track'){
            $P::acts($repairs->getCollection(),$u);
            $booked=($id=(int)$request->query('booked'))?$P::jobs($u)->where('r.id',$id)->first():null;
            // A refresh of the list alone leaves the open booking beside it as it is.
            $book=$request->headers->get('X-Work-List')?[]:app(RaFastRepairController::class)->bookingData($request);
            return view('ra.layouts2.work_list',$book+compact('repairs','counts','stage','more','booked')+['raL'=>$places,'book'=>$book&&$book['branches']->isNotEmpty()]);
        }
        return view('ra.layouts2.repairs',compact('repairs','board','counts','stage','view','panel','job','more')+['raL'=>$places,'canCreate'=>$can,'boardLimit'=>self::BOARD_LIMIT]);
    }

    private function validateAssignee(int $shopId,int $branchId,?int $userId): void
    {
        if(!$userId)return;
        $match=DB::table('users as u')->join('ra_branch_user as x','x.user_id','=','u.id')
            ->where('u.ra_shop_id',$shopId)->where('u.id',$userId)->where('u.ra_role','technician')
            ->where('u.ra_status','active')->whereNull('u.deleted_at')->where('x.ra_shop_id',$shopId)
            ->where('x.ra_branch_id',$branchId)->exists();
        if(!$match) throw ValidationException::withMessages(['assigned_to'=>'Assign an active technician who belongs to this branch.']);
    }

    public function createRepair(Request $request)
    {
        $shopId=$this->member($request,['owner','manager','cashier']);
        $data=$request->validate([
            'branch_id'=>'required|integer','customer_id'=>'required|integer',
            'device_brand'=>'required|string|max:100','device_model'=>'required|string|max:130',
            'imei_serial'=>'nullable|string|max:120','fault'=>'required|string|max:3000',
            'notes'=>'nullable|string|max:3000','quote'=>'required|regex:/^\d{1,8}(\.\d{1,2})?$/',
            'assigned_to'=>'nullable|integer','due_date'=>'nullable|date|after_or_equal:today',
        ]);
        $branch=$this->branch($request,(int)$data['branch_id'],['owner','manager','cashier']);
        abort_unless(DB::table('ra_customers')->where('id',$data['customer_id'])->where('ra_shop_id',$shopId)->exists(),422,'Customer does not belong to your shop.');
        $this->validateAssignee($shopId,$branch->id,$data['assigned_to']??null);
        DB::transaction(function()use($request,$shopId,$branch,$data){
            $id=DB::table('ra_repairs')->insertGetId([
                'ra_shop_id'=>$shopId,'ra_branch_id'=>$branch->id,'ra_customer_id'=>$data['customer_id'],
                'created_by'=>$request->user()->id,'assigned_to'=>$data['assigned_to']??null,
                'device_brand'=>$data['device_brand'],'device_model'=>$data['device_model'],
                'imei_serial'=>$data['imei_serial']??null,'fault'=>$data['fault'],
                'notes'=>$data['notes']??null,'quote_pence'=>$this->pence((string)$data['quote']),
                'status'=>'pending','due_date'=>$data['due_date']??null,'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('ra_repair_events')->insert(['ra_repair_id'=>$id,'user_id'=>$request->user()->id,
                'old_status'=>null,'new_status'=>'pending','note'=>'Ticket created',
                'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($request,$shopId,'repair.created',['repair_id'=>$id]);
        });
        if ($request->boolean('marketing_opt_in')) $this->marketingOptIn($request, $shopId, (int) $data['customer_id'], 'repair booking');
        return redirect()->route('ra.repairs')->with('message','Repair ticket created.');
    }

    /** The customer ticked the unticked marketing box (RA_MARKETING_OPTIN). Never blocks the sale or booking. */
    public function marketingOptIn(Request $request, int $shopId, mixed $customerId, string $where, ?string $reference = null): void
    {
        if (!$customerId || !\App\Services\RaCustomerRecords::counterOptInEnabled()) return;
        try {
            app(\App\Services\RaCustomerRecords::class)->counterOptIn($request, $shopId, (int) $customerId, $where, $reference);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function updateRepairStatus(Request $request, int $id)
    {
        $shopId=$this->member($request,['owner','manager','cashier','technician']);
        // A shop's own status (ticket extras) carries its stage; everything below works on the stage as before.
        $tools=RaTicketTools::enabled($shopId);
        $custom=$tools?RaTicketTools::pick($shopId,$request->input('status')):null;
        if($custom)$request->merge(['status'=>$custom->stage]);
        $data=$request->validate(['status'=>['required',Rule::in(self::REPAIR_STATUSES)],'note'=>'nullable|string|max:2000']);

        // W84: Collection requires the dedicated verified handover workflow.
        abort_if(
            $data['status'] === 'collected',
            423,
            'Use Quality check & handover on this repair to record collection.'
        );

        DB::transaction(function()use($request,$shopId,$id,$data,$tools,$custom){
            $ticket=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shopId)->lockForUpdate()->first();
            abort_unless($ticket,404);
            $this->branch($request,(int)$ticket->ra_branch_id,['owner','manager','cashier','technician']);
            if($request->user()->ra_role==='technician')abort_unless((int)$ticket->assigned_to===(int)$request->user()->id,403);
            if($tools){
                if(!RaTicketTools::move($request->user(),$ticket,$data['status'],$custom,$data['note']??null))throw ValidationException::withMessages(['status'=>'Choose a different status to record a change.']);
                $this->audit($request,$shopId,'repair.status_changed',['repair_id'=>$id,'from'=>$ticket->status,'to'=>$data['status'],'status'=>$custom->name??null]);
                return;
            }
            if($ticket->status===$data['status'])throw ValidationException::withMessages(['status'=>'Choose a different status to record a change.']);
            DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shopId)->update([
                'status'=>$data['status'],'updated_at'=>now()
            ]);
            DB::table('ra_repair_events')->insert(['ra_repair_id'=>$id,'user_id'=>$request->user()->id,
                'old_status'=>$ticket->status,'new_status'=>$data['status'],
                'note'=>$data['note']??null,'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($request,$shopId,'repair.status_changed',['repair_id'=>$id,'from'=>$ticket->status,'to'=>$data['status']]);
        });
        return back()->with('message','Repair status updated.');
    }

    public function updateRepairTechnician(Request $request, int $id)
    {
        $shopId = $this->member($request, ['owner','manager','cashier']);
        $data = $request->validate([
            'assigned_to' => 'nullable|integer|min:1',
            'note' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($request, $shopId, $id, $data) {
            $ticket = DB::table('ra_repairs')->where('ra_shop_id', $shopId)
                ->where('id', $id)->lockForUpdate()->first();
            abort_unless($ticket, 404);
            $this->branch($request, (int)$ticket->ra_branch_id, ['owner','manager','cashier']);

            $newId = isset($data['assigned_to']) ? (int)$data['assigned_to'] : null;
            $oldId = $ticket->assigned_to ? (int)$ticket->assigned_to : null;
            $this->validateAssignee($shopId, (int)$ticket->ra_branch_id, $newId);
            if ($oldId === $newId) {
                throw ValidationException::withMessages([
                    'assigned_to' => 'Choose a different technician or Unassigned queue.',
                ]);
            }

            $names = DB::table('users')->where('ra_shop_id', $shopId)
                ->whereIn('id', array_values(array_filter([$oldId, $newId])))
                ->pluck('name', 'id');
            $oldName = $oldId ? ($names[$oldId] ?? ('Staff ID #'.$oldId)) : 'Unassigned queue';
            $newName = $newId ? ($names[$newId] ?? ('Staff ID #'.$newId)) : 'Unassigned queue';
            $eventNote = 'Technician assignment: '.$oldName.' → '.$newName;
            $extra = trim((string)($data['note'] ?? ''));
            if ($extra !== '') $eventNote .= ' | Note: '.$extra;

            DB::table('ra_repairs')->where('ra_shop_id', $shopId)->where('id', $id)
                ->update(['assigned_to' => $newId, 'updated_at' => now()]);
            DB::table('ra_repair_events')->insert([
                'ra_repair_id' => $id,
                'user_id' => $request->user()->id,
                'old_status' => $ticket->status,
                'new_status' => $ticket->status,
                'note' => $eventNote,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->audit($request, $shopId, 'repair.technician_changed', [
                'repair_id' => $id, 'from' => $oldId, 'to' => $newId,
            ]);
        });
        return back()->with('message', 'Technician assignment updated.');
    }

    public function repairDetail(Request $request,int $id)
    {
        $shopId=$this->member($request,['owner','manager','cashier','technician']);
        $ticket=DB::table('ra_repairs as r')->join('ra_customers as c','c.id','=','r.ra_customer_id')
            ->join('ra_branches as b','b.id','=','r.ra_branch_id')->where('r.ra_shop_id',$shopId)
            ->where('r.id',$id)->select('r.*','c.name as customer_name','c.phone as customer_phone','b.name as branch_name')->first();
        abort_unless($ticket,404);
        $this->branch($request,(int)$ticket->ra_branch_id,['owner','manager','cashier','technician']);
        if($request->user()->ra_role==='technician')abort_unless((int)$ticket->assigned_to===(int)$request->user()->id,403);
        $events=DB::table('ra_repair_events as e')->leftJoin('users as u','u.id','=','e.user_id')
            ->where('e.ra_repair_id',$id)->orderBy('e.id')->select('e.*','u.name as user_name')->get();
        $assignedTechnician = $ticket->assigned_to
            ? DB::table('users')->where('ra_shop_id', $shopId)
                ->where('id', $ticket->assigned_to)->value('name')
            : null;
        $canAssignTechnician = in_array($request->user()->ra_role, ['owner','manager','cashier'], true);
        $technicians = collect();
        if ($canAssignTechnician) {
            $technicians = DB::table('users as u')
                ->join('ra_branch_user as x', 'x.user_id', '=', 'u.id')
                ->where('u.ra_shop_id', $shopId)
                ->where('u.ra_role', 'technician')
                ->where('u.ra_status', 'active')
                ->whereNull('u.deleted_at')
                ->where('x.ra_shop_id', $shopId)
                ->where('x.ra_branch_id', (int)$ticket->ra_branch_id)
                ->select('u.id', 'u.name')->distinct()->orderBy('u.name')->get();
        }
        $bookingLines = Schema::hasTable('ra_repair_booking_lines')
            ? DB::table('ra_repair_booking_lines')->where('ra_shop_id', $shopId)
                ->where('ra_branch_id', (int)$ticket->ra_branch_id)->where('ra_repair_id', $id)
                ->orderBy('line_position')->get(['repair_name', 'price_pence'])
            : collect();
        return view('ra.operations.repair_detail', compact('ticket','events','technicians','assignedTechnician','canAssignTechnician','bookingLines')
            + ['sections' => \App\Services\Tickets\RaTicketSections::enabled($shopId), 'statuses' => self::REPAIR_STATUSES, 'tools' => $tools = RaTicketTools::enabled($shopId), 'ticketStatuses' => $tools ? RaTicketTools::statuses($shopId) : collect(),
                'extra' => $tools ? RaTicketTools::extra($id) : null, 'comments' => $tools ? DB::table('ra_repair_comments as m')->leftJoin('users as u','u.id','=','m.user_id')->where('m.ra_repair_id',$id)->orderBy('m.id')->limit(300)->get(['m.*','u.name as person']) : collect()]);
    }
}
