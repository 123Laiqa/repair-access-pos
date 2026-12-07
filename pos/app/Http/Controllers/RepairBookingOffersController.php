<?php
namespace App\Http\Controllers;

use App\Services\RepairBookingOffers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class RepairBookingOffersController extends Controller
{
    private function shop(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && !$user->trashed() && $user->ra_status === 'active' && $user->ra_role === 'owner',403);
        $shop = (int)$user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
        return $shop;
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        $search = trim($request->validate(['q'=>'nullable|string|max:120'])['q'] ?? '');
        $models = DB::table('ra_catalog_devices as m')
            ->leftJoin('ra_repair_booking_offers as o',function($join) {
                $join->on('o.ra_shop_id','=','m.ra_shop_id')->on('o.device_id','=','m.id');
            })->where('m.ra_shop_id',$shop)->where('m.active',1)
            ->when($search !== '',fn($q)=>$q->where(fn($q)=>$q->where('m.model','like','%'.$search.'%')->orWhere('m.brand','like','%'.$search.'%')))
            ->orderBy('m.brand')->orderBy('m.model')->orderBy('m.id')
            ->paginate(20,['m.id','m.brand','m.model','o.protector_pence','o.cover_pence','o.protector_enabled','o.cover_enabled'])->withQueryString();
        return view('ra.website.repair-offers',['models'=>$models,'search'=>$search,'names'=>RepairBookingOffers::NAMES]);
    }

    public function update(Request $request, int $model)
    {
        $shop = $this->shop($request);
        abort_unless(DB::table('ra_catalog_devices')->where(['ra_shop_id'=>$shop,'id'=>$model,'active'=>1])->exists(),404);
        $values = [];
        foreach (RepairBookingOffers::NAMES as $id => $name) {
            $data = $request->validate([$id.'_enabled'=>'sometimes|in:1',$id=>['required_if:'.$id.'_enabled,1','nullable','numeric','min:0.01','max:99999.99','regex:/^\d+(\.\d{1,2})?$/']]);
            $values[$id.'_enabled'] = isset($data[$id.'_enabled']);
            $values[$id.'_pence'] = isset($data[$id]) ? (int)round($data[$id]*100) : null;
        }
        DB::table('ra_repair_booking_offers')->upsert([['ra_shop_id'=>$shop,'device_id'=>$model]+$values],['ra_shop_id','device_id'],array_keys($values));
        return back()->with('message','Repair offers saved.');
    }
}
