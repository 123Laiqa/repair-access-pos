<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RaCustomerDeviceRegistryController extends Controller
{
    private function scope(Request $request): array
    {
        $u = $request->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed()
            && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
        $branches = DB::table('ra_branches')->where('ra_shop_id',$shop)->where('is_active',1);
        if ($u->ra_role !== 'owner') {
            $branches->whereIn('id',DB::table('ra_branch_user')
                ->where('ra_shop_id',$shop)->where('user_id',$u->id)->select('ra_branch_id'));
        }
        return [$shop,$branches->pluck('id')->map(fn($x)=>(int)$x)->all()];
    }

    private function tableReady(): bool { return Schema::hasTable('ra_customer_devices'); }

    public function index(Request $request)
    {
        [$shop,$branches] = $this->scope($request);
        $ready = $this->tableReady();
        $customers = DB::table('ra_customers')->where('ra_shop_id',$shop)->orderBy('name')->limit(500)->get(['id','name']);
        $branchRows = DB::table('ra_branches')->where('ra_shop_id',$shop)->whereIn('id',$branches)->get(['id','name']);
        $devices = collect();
        if ($ready && count($branches)) {
            $query = DB::table('ra_customer_devices as d')
                ->join('ra_customers as c',function($j){$j->on('c.id','=','d.ra_customer_id')->on('c.ra_shop_id','=','d.ra_shop_id');})
                ->where('d.ra_shop_id',$shop)->whereIn('d.ra_branch_id',$branches)
                ->select('d.*','c.name as customer_name');
            $search = trim((string)$request->query('q',''));
            if ($search !== '') {
                $search = mb_substr($search,0,80);
                $query->where(function($q) use ($search) {
                    $q->where('d.device_brand','like','%'.$search.'%')
                      ->orWhere('d.device_model','like','%'.$search.'%')
                      ->orWhere('d.imei_serial','like','%'.$search.'%')
                      ->orWhere('c.name','like','%'.$search.'%');
                });
            }
            $devices = $query->orderByDesc('d.id')->limit(100)->get();
        }
        return view('ra.operations.w101_customer_devices',compact('ready','customers','branchRows','devices'));
    }

    private function device(Request $request, int $id): array
    {
        [$shop,$branches] = $this->scope($request);
        abort_unless($this->tableReady(),404);
        $d = DB::table('ra_customer_devices')->where('id',$id)->where('ra_shop_id',$shop)
            ->whereIn('ra_branch_id',$branches)->first();
        abort_unless($d,404);
        return [$d,$shop,$branches];
    }

    public function show(Request $request,int $id)
    {
        [$device,$shop] = $this->device($request,$id);
        $customer = DB::table('ra_customers')->where('id',$device->ra_customer_id)->where('ra_shop_id',$shop)->first();
        abort_unless($customer,404);
        $history = collect();
        $saleHistory = collect();
        $warrantyClaims = collect();
        $warrantyHistoryAvailable = Schema::hasTable('ra_repair_warranty_claims');
        // Never equate two no-serial devices merely by their brand/model.
        if (trim((string)$device->imei_serial) !== '') {
            $history = DB::table('ra_repairs')->where('ra_shop_id',$shop)
                ->where('ra_branch_id',$device->ra_branch_id)
                ->where('ra_customer_id',$device->ra_customer_id)
                ->where('imei_serial',$device->imei_serial)
                ->orderByDesc('id')->paginate(20,['*'],'repairs_page')
                ->withQueryString()->fragment('device-repairs');

            // The sale line keeps its original description, price and serial-unit
            // identity. Do not use the unit's current branch/sale pointer: a later
            // transfer or resale must not erase an earlier customer's history.
            $saleHistory = DB::table('ra_sale_lines as l')
                ->join('ra_sales as s','s.id','=','l.ra_sale_id')
                ->join('ra_serial_units as u',function($join){
                    $join->on('u.id','=','l.ra_serial_unit_id')
                        ->on('u.ra_shop_id','=','s.ra_shop_id')
                        ->on('u.ra_product_id','=','l.ra_product_id');
                })
                ->join('ra_products as p',function($join){
                    $join->on('p.id','=','l.ra_product_id')->on('p.ra_shop_id','=','s.ra_shop_id');
                })
                ->where('s.ra_shop_id',$shop)->where('s.ra_branch_id',$device->ra_branch_id)
                ->where('s.ra_customer_id',$device->ra_customer_id)->where('u.serial',$device->imei_serial)
                ->select('l.id','l.product_name','l.sku','l.quantity','l.unit_pence','l.line_pence',
                    's.id as sale_id','s.status','s.created_at as sold_at')
                ->orderByDesc('s.created_at')->orderByDesc('s.id')->orderByDesc('l.id')
                ->paginate(20,['*'],'sales_page')->withQueryString()->fragment('device-sales');

            if ($warrantyHistoryAvailable) {
                $warrantyClaims = DB::table('ra_repair_warranty_claims as c')
                    ->join('ra_repairs as r',function($join){
                        $join->on('r.id','=','c.ra_repair_id')->on('r.ra_shop_id','=','c.ra_shop_id')
                            ->on('r.ra_branch_id','=','c.ra_branch_id');
                    })
                    ->where('c.ra_shop_id',$shop)->where('c.ra_branch_id',$device->ra_branch_id)
                    ->where('r.ra_customer_id',$device->ra_customer_id)->where('r.imei_serial',$device->imei_serial)
                    ->select('c.*')->orderByDesc('c.created_at')->orderByDesc('c.id')
                    ->paginate(20,['*'],'warranty_page')->withQueryString()->fragment('device-warranty');
            }
        }
        return view('ra.operations.w101_customer_device_detail',compact(
            'device','customer','history','saleHistory','warrantyClaims','warrantyHistoryAvailable'));
    }

    private function validated(Request $r, array $branches): array
    {
        $data=$r->validate([
            'ra_customer_id'=>'required|integer|min:1',
            'ra_branch_id'=>'required|integer|min:1',
            'device_brand'=>'required|string|max:100',
            'device_model'=>'required|string|max:130',
            'imei_serial'=>'nullable|string|max:120',
            'notes'=>'nullable|string|max:1500',
        ]);
        abort_unless(in_array((int)$data['ra_branch_id'],$branches,true),403);
        $data['device_brand']=trim($data['device_brand']);
        $data['device_model']=trim($data['device_model']);
        $data['imei_serial']=trim((string)($data['imei_serial']??'')) ?: null;
        $data['notes']=trim((string)($data['notes']??'')) ?: null;
        if (!$data['device_brand'] || !$data['device_model']) throw ValidationException::withMessages(['device_brand'=>'Brand and model are required.']);
        return $data;
    }

    public function store(Request $r)
    {
        [$shop,$branches]=$this->scope($r);
        abort_unless($this->tableReady(),409,'W101 migration pending.');
        $data=$this->validated($r,$branches);
        $id=DB::transaction(function() use($r,$shop,$data) {
            abort_unless(DB::table('ra_customers')->where('id',$data['ra_customer_id'])->where('ra_shop_id',$shop)->exists(),422);
            if ($data['imei_serial'] && DB::table('ra_customer_devices')->where('ra_shop_id',$shop)->where('imei_serial',$data['imei_serial'])->exists()) {
                throw ValidationException::withMessages(['imei_serial'=>'Serial already registered to this shop.']);
            }
            return DB::table('ra_customer_devices')->insertGetId([
                'ra_shop_id'=>$shop,'ra_branch_id'=>$data['ra_branch_id'],'ra_customer_id'=>$data['ra_customer_id'],
                'device_brand'=>$data['device_brand'],'device_model'=>$data['device_model'],
                'imei_serial'=>$data['imei_serial'],'notes'=>$data['notes'],'is_active'=>1,
                'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        return redirect()->route('ra.w101.devices.show',$id)->with('message','Customer device registered.');
    }

    public function update(Request $r,int $id)
    {
        [$device,$shop,$branches]=$this->device($r,$id);
        $data=$this->validated($r,$branches);
        DB::transaction(function() use($r,$id,$shop,$data) {
            $locked=DB::table('ra_customer_devices')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();
            abort_unless($locked,404);
            abort_unless(DB::table('ra_customers')->where('id',$data['ra_customer_id'])->where('ra_shop_id',$shop)->exists(),422);
            if ($data['imei_serial'] && DB::table('ra_customer_devices')->where('ra_shop_id',$shop)->where('imei_serial',$data['imei_serial'])->where('id','!=',$id)->exists()) {
                throw ValidationException::withMessages(['imei_serial'=>'Serial already registered to this shop.']);
            }
            // Prevent moving a registered device to a new customer/branch to misattribute repair history.
            abort_if((int)$locked->ra_customer_id !== (int)$data['ra_customer_id'] || (int)$locked->ra_branch_id !== (int)$data['ra_branch_id'],409,'Customer and branch cannot be moved after device registration.');
            DB::table('ra_customer_devices')->where('id',$id)->where('ra_shop_id',$shop)->update([
                'device_brand'=>$data['device_brand'],'device_model'=>$data['device_model'],
                'imei_serial'=>$data['imei_serial'],'notes'=>$data['notes'],'updated_at'=>now()
            ]);
        });
        return redirect()->route('ra.w101.devices.show',$id)->with('message','Device details updated.');
    }

    public function toggle(Request $r,int $id)
    {
        [$device,$shop]=$this->device($r,$id);
        DB::table('ra_customer_devices')->where('id',$id)->where('ra_shop_id',$shop)
            ->update(['is_active'=>!$device->is_active,'updated_at'=>now()]);
        return redirect()->route('ra.w101.devices.show',$id)->with('message','Device active state changed; repair history kept.');
    }
}
