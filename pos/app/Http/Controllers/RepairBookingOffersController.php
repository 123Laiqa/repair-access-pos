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
            })->leftJoin('ra_device_types as t',fn($j)=>$j->on('t.id','=','m.device_type_id')->on('t.ra_shop_id','=','m.ra_shop_id'))
            ->where('m.ra_shop_id',$shop)->where('m.active',1)
            ->when($search !== '',fn($q)=>$q->where(fn($q)=>$q->where('m.model','like','%'.$search.'%')->orWhere('m.brand','like','%'.$search.'%')))
            ->orderBy('m.brand')->orderBy('m.model')->orderBy('m.id')
            ->paginate(20,['m.id','m.brand','m.model','t.name as type','o.protector_pence','o.cover_pence','o.protector_enabled','o.cover_enabled'])->withQueryString();
        return view('ra.website.repair-offers',['models'=>$models,'search'=>$search,'names'=>RepairBookingOffers::NAMES,
            'prices'=>RepairBookingOffers::on($shop) ? RepairBookingOffers::prices($shop) : null]);
    }

    /** The shop-wide prices. A blank price means not offered; a blank "both" means no lower price for the two. */
    public function prices(Request $request)
    {
        $shop = $this->shop($request);
        abort_unless(RepairBookingOffers::on($shop),404);
        $money = ['present','nullable','numeric','min:0.01','max:99999.99','regex:/^\d+(\.\d{1,2})?$/'];
        $data = $request->validate(['protector'=>$money,'cover'=>$money,'both'=>$money]);
        $pence = array_map(fn($v)=>$v === null ? null : (int)round($v*100),$data);
        if ($pence['both'] !== null && ($pence['protector'] === null || $pence['cover'] === null || $pence['both'] > $pence['protector']+$pence['cover'])) {
            return back()->withInput()->withErrors(['both'=>'The price for both needs both items to have a price, and can’t be more than the two added together.']);
        }
        $row = ['ra_shop_id'=>$shop,'created_at'=>now(),'updated_at'=>now()];
        foreach ($pence as $id => $value) $row[$id.'_pence'] = $value;
        DB::table('ra_repair_booking_prices')->upsert([$row],['ra_shop_id'],['protector_pence','cover_pence','both_pence','updated_at']);
        return back()->with('message','Prices saved.');
    }

    public function update(Request $request, int $model)
    {
        $shop = $this->shop($request);
        abort_unless(DB::table('ra_catalog_devices')->where(['ra_shop_id'=>$shop,'id'=>$model,'active'=>1])->exists(),404);
        $values = [];
        $before = RepairBookingOffers::on($shop) ? DB::table('ra_repair_booking_offers')->where(['ra_shop_id'=>$shop,'device_id'=>$model])->first() : null;
        foreach (RepairBookingOffers::NAMES as $id => $name) {
            if (RepairBookingOffers::on($shop) && $request->has($id.'_mode')) {
                $data = $request->validate([$id.'_mode'=>'required|in:shop,own,off',$id=>['required_if:'.$id.'_mode,own','nullable','numeric','min:0.01','max:99999.99','regex:/^\d+(\.\d{1,2})?$/']]);
                $mode = $data[$id.'_mode'];
                $values[$id.'_enabled'] = $mode === 'own';
                // Switched off keeps its price, or 0 when it never had one: no price at all means "use the shop's price".
                $values[$id.'_pence'] = match ($mode) { 'own' => (int)round($data[$id]*100), 'off' => (int)($before->{$id.'_pence'} ?? 0), default => null };
                continue;
            }
            $data = $request->validate([$id.'_enabled'=>'sometimes|in:1',$id=>['required_if:'.$id.'_enabled,1','nullable','numeric','min:0.01','max:99999.99','regex:/^\d+(\.\d{1,2})?$/']]);
            $values[$id.'_enabled'] = isset($data[$id.'_enabled']);
            $values[$id.'_pence'] = isset($data[$id]) ? (int)round($data[$id]*100) : null;
        }
        DB::table('ra_repair_booking_offers')->upsert([['ra_shop_id'=>$shop,'device_id'=>$model]+$values],['ra_shop_id','device_id'],array_keys($values));
        return back()->with('message','Repair offers saved.');
    }
}
