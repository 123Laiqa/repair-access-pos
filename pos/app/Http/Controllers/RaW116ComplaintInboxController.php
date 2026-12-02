<?php

namespace App\Http\Controllers;

use App\Models\RaShop;
use App\Support\RaW118ModuleAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RaW116ComplaintInboxController extends Controller
{
    private const TYPES = ['created','assigned','respond','resolve','reopen','escalate','close','follow_up','sla_ack'];

    private function scopedQuery(Request $request)
    {
        $u = $request->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active', 403);
        $admin = $u->ra_role === 'super_admin';
        abort_unless($admin || RaW118ModuleAccess::allows($u, 'notifications'), 403);
        if (!$admin) {
            abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
        }
        $q = DB::table('ra_customer_complaint_events as e')
            ->join('ra_customer_complaints as c', 'c.id', '=', 'e.ra_customer_complaint_id')
            ->select('e.id','e.ra_customer_complaint_id','e.event_type','e.created_at',
                'c.reference','c.subject','c.status','c.ra_shop_id','c.ra_branch_id');
        $q->whereIn('e.event_type',self::TYPES);
        if ($admin) {
            // Platform staff see only complaints actually escalated to the platform.
            $q->whereNotNull('c.escalated_at');
        } else {
            $q->where('c.ra_shop_id', $u->ra_shop_id)->where('e.platform_private', 0);
            if (in_array($u->ra_role, ['manager','cashier'], true)) {
                $q->whereExists(function ($sub) use ($u) {
                    $sub->selectRaw('1')->from('ra_branch_user as bu')
                        ->whereColumn('bu.ra_branch_id','c.ra_branch_id')
                        ->whereColumn('bu.ra_shop_id','c.ra_shop_id')
                        ->where('bu.user_id',$u->id);
                });
            }
        }
        return [$q, $u];
    }

    public function index(Request $request)
    {
        [$q,$user] = $this->scopedQuery($request);
        $ready = Schema::hasTable('ra_complaint_notification_reads');
        $items = collect();
        if ($ready) {
            $q->leftJoin('ra_complaint_notification_reads as rd',function ($join) use ($user) {
                $join->on('rd.ra_customer_complaint_event_id','=','e.id')->where('rd.user_id','=',$user->id);
            })->addSelect('rd.read_at');
            if ($request->query('view') === 'unread') $q->whereNull('rd.id');
            $items = $q->orderByDesc('e.id')->limit(100)->get();
        }
        return view('ra.complaints.notifications',compact('items','ready'));
    }

    public function markRead(Request $request)
    {
        abort_unless(Schema::hasTable('ra_complaint_notification_reads'),503);
        $d=$request->validate(['event_id'=>'required|integer|min:1']);
        [$q,$u]=$this->scopedQuery($request);
        $event=$q->where('e.id',(int)$d['event_id'])->first();
        abort_unless($event,404);
        DB::table('ra_complaint_notification_reads')->insertOrIgnore([
            'ra_customer_complaint_event_id'=>$event->id,
            'user_id'=>$u->id,
            'read_at'=>now(),
        ]);
        return redirect()->route('ra.w116.notifications.index')->with('message','Notification marked as read.');
    }
}
