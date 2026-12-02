<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RaRepairNotificationsController extends Controller
{
    private function scopeFor(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner','manager','cashier','technician'], true), 403);
        $shopId = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shopId)->where('status','approved')->exists(),403);
        $branches=DB::table('ra_branches')->where('ra_shop_id',$shopId)->where('is_active',1);
        if ($user->ra_role !== 'owner') {
            $branches->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id',$shopId)
                ->where('user_id',$user->id)->select('ra_branch_id'));
        }
        $permitted=$branches->orderBy('name')->get(['id','name']);
        return [$user,$shopId,$permitted,$permitted->pluck('id')->map(function ($v) {return (int)$v;})->all()];
    }

    public function index(Request $request)
    {
        list($user,$shopId,$permitted,$ids)=$this->scopeFor($request);
        $branchId=$request->query('branch');
        if ($branchId!==null && $branchId!=='') {
            abort_unless(ctype_digit((string)$branchId) && in_array((int)$branchId,$ids,true),403);
            $ids=[(int)$branchId];
        }
        $onlyChanges=$request->query('changes')==='1';
        $unreadOnly=$request->query('unread')==='1';
        $query=DB::table('ra_repair_events as e')
            ->join('ra_repairs as r','r.id','=','e.ra_repair_id')
            ->join('ra_branches as b',function($join) use($shopId){
                $join->on('b.id','=','r.ra_branch_id')->where('b.ra_shop_id','=',$shopId);
            })
            ->leftJoin('ra_repair_notification_reads as n',function($join) use ($user,$shopId){
                $join->on('n.ra_repair_event_id','=','e.id')
                     ->where('n.user_id','=',$user->id)->where('n.ra_shop_id','=',$shopId);
            })
            ->where('r.ra_shop_id',$shopId)->whereIn('r.ra_branch_id',$ids)
            ->select('e.id','e.created_at','e.old_status','e.new_status','e.note',
                'r.id as repair_id','r.slug as repair_slug','r.device_brand','r.device_model',
                'b.name as branch_name','n.read_at');
        if($onlyChanges) $query->whereColumn('e.old_status','!=','e.new_status');
        $unreadCount = (clone $query)->whereNull('n.id')->count();
        if($unreadOnly) $query->whereNull('n.id');
        $events = $query->orderByDesc('e.created_at')->orderByDesc('e.id')
            ->simplePaginate(100)->appends($request->only(['branch', 'changes', 'unread']));
        return view('ra.repair-notifications',compact('events','permitted','branchId','onlyChanges','unreadOnly','unreadCount'));
    }

    public function markRead(Request $request,$eventId)
    {
        list($user,$shopId,$permitted,$ids)=$this->scopeFor($request);
        abort_unless(ctype_digit((string)$eventId),404);
        $found=DB::table('ra_repair_events as e')
            ->join('ra_repairs as r','r.id','=','e.ra_repair_id')
            ->join('ra_branches as b','b.id','=','r.ra_branch_id')
            ->where('e.id',(int)$eventId)->where('r.ra_shop_id',$shopId)
            ->where('b.ra_shop_id',$shopId)->where('b.is_active',1)
            ->whereIn('r.ra_branch_id',$ids)->exists();
        abort_unless($found,404);
        DB::table('ra_repair_notification_reads')->insertOrIgnore([
            'ra_shop_id'=>$shopId,'user_id'=>$user->id,
            'ra_repair_event_id'=>(int)$eventId,'read_at'=>now(),
            'created_at'=>now(),'updated_at'=>now()
        ]);
        return redirect()->route('ra.repair_notifications.index')->with('success','Notification marked as read.');
    }
}
