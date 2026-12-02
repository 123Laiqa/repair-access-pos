<?php

namespace App\Http\Controllers;

use App\Models\RaShop;
use App\Support\RaW118ModuleAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RaSupportController extends Controller
{
    private function access(Request $request): ?int
    {
        $user=$request->user();
        abort_unless($user && !$user->trashed() && $user->ra_status==='active',403);
        if($user->ra_role==='super_admin')return null;
        abort_unless(RaW118ModuleAccess::allows($user,'support'),403);
        abort_unless(RaShop::whereKey($user->ra_shop_id)->where('status','approved')->exists(),403);
        return (int)$user->ra_shop_id;
    }

    public function index(Request $request)
    {
        $shopId=$this->access($request);
        $q=DB::table('ra_support_tickets as t')->join('ra_shops as s','s.id','=','t.ra_shop_id')
            ->select('t.*','s.name as shop_name');
        if($shopId!==null)$q->where('t.ra_shop_id',$shopId);
        if(in_array($request->query('status'),['open','in_progress','waiting','resolved','closed'],true)){
            $q->where('t.status',$request->query('status'));
        }
        return view('ra.operations.support',[
            'tickets'=>$q->latest('t.id')->paginate(20)->withQueryString(),
            'isAdmin'=>$shopId===null
        ]);
    }

    public function create(Request $request)
    {
        $shopId=$this->access($request);
        abort_if($shopId===null,403);
        $data=$request->validate([
            'subject'=>'required|string|max:200',
            'priority'=>['required',Rule::in(['low','normal','urgent'])],
            'message'=>'required|string|max:8000'
        ]);
        DB::transaction(function()use($request,$shopId,$data){
            $ticketId=DB::table('ra_support_tickets')->insertGetId([
                'ra_shop_id'=>$shopId,'created_by'=>$request->user()->id,
                'subject'=>$data['subject'],'priority'=>$data['priority'],
                'status'=>'open','created_at'=>now(),'updated_at'=>now()
            ]);
            DB::table('ra_support_messages')->insert(['ra_support_ticket_id'=>$ticketId,
                'user_id'=>$request->user()->id,'body'=>$data['message'],
                'internal'=>false,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('ra_audit_logs')->insert(['actor_id'=>$request->user()->id,
                'ra_shop_id'=>$shopId,'action'=>'support.created',
                'details'=>json_encode(['ticket_id'=>$ticketId]),'created_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('message','Support ticket opened.');
    }

    private function ticket(Request $request,int $id): array
    {
        $shopId=$this->access($request);
        $q=DB::table('ra_support_tickets as t')->join('ra_shops as s','s.id','=','t.ra_shop_id')
            ->where('t.id',$id)->select('t.*','s.name as shop_name');
        if($shopId!==null)$q->where('t.ra_shop_id',$shopId);
        $ticket=$q->first();abort_unless($ticket,404);
        return [$ticket,$shopId===null];
    }

    public function show(Request $request,int $id)
    {
        [$ticket,$isAdmin]=$this->ticket($request,$id);
        $q=DB::table('ra_support_messages as m')->leftJoin('users as u','u.id','=','m.user_id')
            ->where('m.ra_support_ticket_id',$ticket->id)->select('m.*','u.name as author');
        if(!$isAdmin)$q->where('m.internal',false);
        $messages=$q->orderBy('m.id')->get();
        return view('ra.operations.support_detail',compact('ticket','messages','isAdmin'));
    }

    public function reply(Request $request,int $id)
    {
        [$ticket,$isAdmin]=$this->ticket($request,$id);
        // Never silently accept platform-only controls from a shop user.
        // This must be checked on POST, not merely hidden in the Blade view.
        if (!$isAdmin) {
            abort_if($request->exists('internal') || $request->exists('status'), 403);
        }
        $data=$request->validate([
            'body'=>'required|string|max:8000','internal'=>'nullable|boolean',
            'status'=>['nullable',Rule::in(['open','in_progress','waiting','resolved','closed'])]
        ]);
        DB::transaction(function()use($request,$ticket,$data,$isAdmin){
            DB::table('ra_support_messages')->insert([
                'ra_support_ticket_id'=>$ticket->id,'user_id'=>$request->user()->id,
                'body'=>$data['body'],'internal'=>$isAdmin && $request->boolean('internal'),
                'created_at'=>now(),'updated_at'=>now()
            ]);
            if($isAdmin && isset($data['status'])) DB::table('ra_support_tickets')->where('id',$ticket->id)
                ->update(['status'=>$data['status'],'updated_at'=>now()]);
        });
        return back()->with('message','Reply saved.');
    }
}
