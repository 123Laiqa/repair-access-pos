<?php

namespace App\Http\Controllers;

use App\Models\RaShop;
use App\Support\RaW118ModuleAccess;
use App\Support\RaComplaintSla;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class RaW111CustomerComplaintsController extends Controller
{
    private function identity(Request $r): array
    {
        $u = $r->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active', 403);
        if ($u->ra_role === 'super_admin') return [true, null, $u];
        abort_unless($u->ra_shop_id && RaW118ModuleAccess::allows($u, 'complaints'), 403);
        abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
        return [false, (int)$u->ra_shop_id, $u];
    }

    private function branchAllowed($u, int $branch): bool
    {
        $q = DB::table('ra_branches')->where('id',$branch)->where('ra_shop_id',$u->ra_shop_id)->where('is_active',1);
        if (!$q->exists()) return false;
        if ($u->ra_role === 'owner') return true;
        return DB::table('ra_branch_user')->where('ra_shop_id',$u->ra_shop_id)->where('user_id',$u->id)->where('ra_branch_id',$branch)->exists();
    }

    private function ready(): bool
    {
        return Schema::hasTable('ra_customer_complaints') && Schema::hasTable('ra_customer_complaint_events');
    }

    public function index(Request $r)
    {
        [$admin,$shop,$u] = $this->identity($r);
        $ready = $this->ready();
        $cases = collect(); $branches = collect();
        if ($ready) {
            $q = DB::table('ra_customer_complaints as c')->join('ra_shops as s','s.id','=','c.ra_shop_id')
                ->select('c.*','s.name as shop_name');
            if (!$admin) {
                $q->where('c.ra_shop_id',$shop);
                if (in_array($u->ra_role,['manager','cashier'],true)) $q->whereIn('c.ra_branch_id', DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('user_id',$u->id)->pluck('ra_branch_id')->all());
            }
            if (in_array($r->query('status'),['open','responded','escalated','resolved','closed'],true)) $q->where('c.status',$r->query('status'));
            $cases = $q->orderByDesc('c.id')->limit(100)->get();
            $cases = $cases->map(function ($case) { $case->sla = RaComplaintSla::status($case); return $case; });
            // Filter only the newest 100 fetched cases; do not misrepresent this as a full-database overdue queue.
            if ($r->query('sla') === 'overdue') {
                $cases = $cases->filter(fn ($case) => $case->sla['first_overdue'] || $case->sla['resolution_overdue'])->values();
            }
            // W115: one scoped event lookup for the newest 100 cases; never reveal private note bodies.
            $today = now('Europe/London')->toDateString();
            $ids = $cases->pluck('id')->all();
            $acks = count($ids) ? DB::table('ra_customer_complaint_events')
                ->whereIn('ra_customer_complaint_id',$ids)->where('event_type','sla_ack')
                ->where('message','like','SLA_ACK|%|'.$today.'|%')
                ->get(['ra_customer_complaint_id','message']) : collect();
            $cases = $cases->map(function ($case) use ($acks,$today) {
                $case->sla_ack_first_today = $acks->contains(fn($e) => (int)$e->ra_customer_complaint_id === (int)$case->id && str_starts_with($e->message,'SLA_ACK|first_response|'.$today.'|'));
                $case->sla_ack_resolution_today = $acks->contains(fn($e) => (int)$e->ra_customer_complaint_id === (int)$case->id && str_starts_with($e->message,'SLA_ACK|resolution|'.$today.'|'));
                return $case;
            });
            if ($r->query('sla') === 'action_needed') {
                $cases = $cases->filter(fn($c) => ($c->sla['first_overdue'] && !$c->sla_ack_first_today) || ($c->sla['resolution_overdue'] && !$c->sla_ack_resolution_today))->values();
            }
            if (!$admin) {
                $branches = DB::table('ra_branches')->where('ra_shop_id',$shop)->orderBy('id')->get(['id','name']);
                if (in_array($u->ra_role,['manager','cashier'],true)) $branches = $branches->filter(fn($b)=>$this->branchAllowed($u,(int)$b->id));
            }
        }
        return view('ra.complaints.index',compact('admin','ready','cases','branches'));
    }

    public function store(Request $r)
    {
        [$admin,$shop,$u]=$this->identity($r); abort_if($admin,403); abort_unless($this->ready(),503);
        $d=$r->validate([
            'ra_branch_id'=>'required|integer', 'reference'=>'required|string|max:64',
            'customer_name'=>'required|string|max:160','subject'=>'required|string|max:200',
            'category'=>['required',Rule::in(['repair','sale','warranty','service','other'])],
            'priority'=>['required',Rule::in(['normal','urgent'])],
            'description'=>'required|string|max:8000',
            'attestation'=>'accepted'
        ]);
        abort_unless($this->branchAllowed($u,(int)$d['ra_branch_id']),403);
        DB::transaction(function() use($shop,$u,$d){
            $id=DB::table('ra_customer_complaints')->insertGetId([
                'ra_shop_id'=>$shop,'ra_branch_id'=>$d['ra_branch_id'],'created_by'=>$u->id,
                'reference'=>trim($d['reference']),'customer_name'=>$d['customer_name'],
                'subject'=>$d['subject'],'category'=>$d['category'],'priority'=>$d['priority'],
                'description'=>$d['description'],'status'=>'open','created_at'=>now(),'updated_at'=>now()
            ]);
            DB::table('ra_customer_complaint_events')->insert([
                'ra_customer_complaint_id'=>$id,'ra_shop_id'=>$shop,'actor_id'=>$u->id,
                'event_type'=>'created','to_status'=>'open','message'=>$d['description'],'created_at'=>now()
            ]);
        },3);
        return redirect()->route('ra.w111.complaints.index')->with('message','Customer complaint registered.');
    }

    private function caseFor(Request $r,int $id): array
    {
        [$admin,$shop,$u]=$this->identity($r); abort_unless($this->ready(),503);
        $q=DB::table('ra_customer_complaints')->where('id',$id);
        if (!$admin) $q->where('ra_shop_id',$shop);
        $case=$q->first();abort_unless($case,404);
        if (!$admin) abort_unless($this->branchAllowed($u,(int)$case->ra_branch_id),403);
        return [$case,$admin,$shop,$u];
    }

    public function show(Request $r,int $id)
    {
        [$case,$admin]=$this->caseFor($r,$id);
        $q=DB::table('ra_customer_complaint_events')->where('ra_customer_complaint_id',$case->id);
        if (!$admin) $q->where('platform_private',false);
        $events=$q->orderBy('id')->get();
        $eligibleAssignees = collect();
        if (!$admin) {
            $eligibleAssignees = DB::table('users as u')
                ->where('u.ra_shop_id', $case->ra_shop_id)
                ->where('u.ra_status', 'active')
                ->whereNull('u.deleted_at')
                ->whereIn('u.ra_role', ['owner','manager'])
                ->where(function ($q) use ($case) {
                    $q->where('u.ra_role', 'owner')
                      ->orWhereExists(function ($branch) use ($case) {
                          $branch->selectRaw('1')->from('ra_branch_user as bu')
                              ->whereColumn('bu.user_id','u.id')
                              ->whereColumn('bu.ra_shop_id','u.ra_shop_id')
                              ->where('bu.ra_branch_id', $case->ra_branch_id);
                      });
                })
                ->orderBy('u.id')->get(['u.id','u.name','u.ra_role']);
        }
        $sla = RaComplaintSla::status($case);
        $today = now('Europe/London')->toDateString();
        $slaAckedToday = [
            'first_response' => $events->contains(fn($e) => $e->event_type === 'sla_ack' && str_starts_with($e->message,'SLA_ACK|first_response|'.$today.'|')),
            'resolution' => $events->contains(fn($e) => $e->event_type === 'sla_ack' && str_starts_with($e->message,'SLA_ACK|resolution|'.$today.'|')),
        ];
        return view('ra.complaints.show',compact('case','events','admin','eligibleAssignees','sla','slaAckedToday'));
    }

    public function act(Request $r,int $id)
    {
        [$old,$admin,$shop,$u]=$this->caseFor($r,$id);
        $d=$r->validate(['action'=>['required',Rule::in(['respond','resolve','reopen','escalate','close','platform_note','assign','follow_up','sla_ack'])],
            'message'=>'required|string|max:8000', 'assigned_to'=>'nullable|integer|min:1',
            'sla_kind'=>['required_if:action,sla_ack','nullable',Rule::in(['first_response','resolution'])]]);
        $action=$d['action'];
        if (!$admin && $u->ra_role === 'cashier') abort_unless(in_array($action,['respond','follow_up'],true),403);
        if ($admin) abort_unless(in_array($action,['respond','resolve','close','platform_note','follow_up','sla_ack'],true),403);
        else abort_unless(in_array($action,['respond','resolve','reopen','escalate','assign','follow_up','sla_ack'],true),403);
        $next=DB::transaction(function()use($id,$old,$admin,$u,$action,$d){
            $c=DB::table('ra_customer_complaints')->where('id',$id)->lockForUpdate()->first();
            abort_unless($c && $c->status===$old->status,409);
            if ($action === 'assign') {
                abort_if($admin, 403);
                abort_unless(in_array($c->status, ['open','responded'],true),409);
                $target = (int)($d['assigned_to'] ?? 0);
                abort_unless($target > 0,422);
                $staff = DB::table('users')->where('id',$target)->where('ra_shop_id',$c->ra_shop_id)
                    ->where('ra_status','active')->whereNull('deleted_at')
                    ->whereIn('ra_role',['owner','manager'])->first();
                abort_unless($staff,403);
                if ($staff->ra_role === 'manager') {
                    abort_unless(DB::table('ra_branch_user')->where('ra_shop_id',$c->ra_shop_id)
                        ->where('ra_branch_id',$c->ra_branch_id)->where('user_id',$target)->exists(),403);
                }
                abort_if((int)$c->assigned_to === $target,409);
                DB::table('ra_customer_complaints')->where('id',$id)->update([
                    'assigned_to'=>$target,'updated_at'=>now()
                ]);
                DB::table('ra_customer_complaint_events')->insert([
                    'ra_customer_complaint_id'=>$id,'ra_shop_id'=>$c->ra_shop_id,'actor_id'=>$u->id,
                    'event_type'=>'assigned','from_status'=>$c->status,'to_status'=>$c->status,
                    'message'=>'Assigned to authorized staff #'.$target.'. '.trim($d['message']),
                    'platform_private'=>false,'created_at'=>now()
                ]);
                return $c->status;
            }
            if ($action === 'sla_ack') {
                // W115 is a HUMAN reminder acknowledgement, not an SLA response or extension.
                $sla = RaComplaintSla::status($c);
                $kind = $d['sla_kind'];
                $isOverdue = $kind === 'first_response' ? $sla['first_overdue'] : $sla['resolution_overdue'];
                abort_unless($isOverdue,409);
                $today = now('Europe/London')->toDateString();
                $prefix = 'SLA_ACK|'.$kind.'|'.$today.'|';
                $exists = DB::table('ra_customer_complaint_events')
                    ->where('ra_customer_complaint_id',$id)->where('event_type','sla_ack')
                    ->where('message','like',$prefix.'%')->exists();
                abort_if($exists,409,'This SLA reminder has already been acknowledged today.');
                DB::table('ra_customer_complaint_events')->insert([
                    'ra_customer_complaint_id'=>$id,'ra_shop_id'=>$c->ra_shop_id,'actor_id'=>$u->id,
                    'event_type'=>'sla_ack','from_status'=>$c->status,'to_status'=>$c->status,
                    'message'=>$prefix.trim($d['message']), 'platform_private'=>$admin,'created_at'=>now()
                ]);
                return $c->status;
            }
            if ($action === 'follow_up') {
                abort_unless(in_array($c->status,['open','responded','escalated'],true),409);
                // Follow-up is an internal human action plan; it is not a customer reply or SLA reset.
                DB::table('ra_customer_complaint_events')->insert([
                    'ra_customer_complaint_id'=>$id,'ra_shop_id'=>$c->ra_shop_id,'actor_id'=>$u->id,
                    'event_type'=>'follow_up','from_status'=>$c->status,'to_status'=>$c->status,
                    'message'=>trim($d['message']),'platform_private'=>$admin,'created_at'=>now()
                ]);
                return $c->status;
            }
            $allowed=[
                'open'=>['respond','resolve','escalate','platform_note'],
                'responded'=>['respond','resolve','escalate','platform_note'],
                'escalated'=>['respond','resolve','close','platform_note'],
                'resolved'=>['reopen','close','platform_note'],
                'closed'=>['reopen','platform_note']
            ];
            abort_unless(in_array($action,$allowed[$c->status]??[],true),409);
            if ($c->status==='escalated' && !$admin && $action!=='respond') abort(403);
            if ($action==='close' && !$admin) abort(403);
            if ($action==='reopen' && $admin) abort(403);
            $new=match($action){'respond'=>'responded','resolve'=>'resolved','reopen'=>'open','escalate'=>'escalated','close'=>'closed',default=>$c->status};
            // Shop replies to escalated cases remain escalated for platform review.
            if ($c->status==='escalated' && $action==='respond') $new='escalated';
            $updates=['status'=>$new,'updated_at'=>now()];
            if ($action==='respond' && !$c->first_responded_at) $updates['first_responded_at']=now();
            if ($action==='resolve') $updates['resolved_at']=now();
            if ($action==='escalate') $updates['escalated_at']=now();
            if ($action==='reopen') $updates['resolved_at']=null;
            DB::table('ra_customer_complaints')->where('id',$id)->update($updates);
            DB::table('ra_customer_complaint_events')->insert([
                'ra_customer_complaint_id'=>$id,'ra_shop_id'=>$c->ra_shop_id,'actor_id'=>$u->id,
                'event_type'=>$action,'from_status'=>$c->status,'to_status'=>$new,
                'message'=>$d['message'],'platform_private'=>$action==='platform_note',
                'created_at'=>now()
            ]);
            return $new;
        },3);
        return redirect()->route('ra.w111.complaints.show',$id)->with('message','Action recorded: '.$next);
    }
}
