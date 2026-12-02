<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RaW82RepairQcHandoverController extends Controller
{
    private function ticket(Request $request, int $id): object
    {
        $u = $request->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, ['owner','manager','cashier','technician'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
        $ticket = DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$u->ra_shop_id)->first();
        abort_unless($ticket,404);
        abort_unless(DB::table('ra_branches')->where('id',$ticket->ra_branch_id)->where('ra_shop_id',$u->ra_shop_id)->where('is_active',1)->exists(),403);
        if ($u->ra_role !== 'owner') {
            abort_unless(DB::table('ra_branch_user')->where('ra_shop_id',$u->ra_shop_id)->where('ra_branch_id',$ticket->ra_branch_id)->where('user_id',$u->id)->exists(),403);
        }
        if ($u->ra_role === 'technician') abort_unless((int)$ticket->assigned_to === (int)$u->id,403);
        return $ticket;
    }
    private function ready(): bool
    {
        return Schema::hasTable('ra_repair_qc_checks') && Schema::hasTable('ra_repair_qc_approvals') && Schema::hasTable('ra_repair_handovers');
    }
    private function canApprove(Request $r): bool {return in_array($r->user()->ra_role,['owner','manager'],true);}
    private function canHandover(Request $r): bool {return in_array($r->user()->ra_role,['owner','manager','cashier'],true);}
    public function show(Request $r, int $id)
    {
        $ticket=$this->ticket($r,$id); $ready=$this->ready(); $checks=collect();$approval=null;$handover=null;
        if($ready){
            $checks=DB::table('ra_repair_qc_checks')->where('ra_shop_id',$ticket->ra_shop_id)->where('ra_repair_id',$id)->orderByDesc('id')->limit(15)->get();
            $approval=DB::table('ra_repair_qc_approvals')->where('ra_shop_id',$ticket->ra_shop_id)->where('ra_repair_id',$id)->first();
            $handover=DB::table('ra_repair_handovers')->where('ra_shop_id',$ticket->ra_shop_id)->where('ra_repair_id',$id)->first();
        }
        return view('ra.operations.w82_repair_qc_handover',compact('ticket','ready','checks','approval','handover'));
    }
    public function record(Request $r,int $id)
    {
        $ticket=$this->ticket($r,$id);abort_unless($this->ready(),503,'W82 database migration not applied');
        abort_unless(in_array($r->user()->ra_role,['owner','manager','technician'],true),403);
        $data=$r->validate(['result'=>'required|in:pass,fail','power'=>'required|in:pass,fail,na','display'=>'required|in:pass,fail,na','charging'=>'required|in:pass,fail,na','fault_retest'=>'required|in:pass,fail,na','notes'=>'required|string|min:5|max:2000']);
        if($data['result']==='pass') abort_unless(!in_array('fail',[$data['power'],$data['display'],$data['charging'],$data['fault_retest']],true),422,'A passed QC cannot include a failed test.');
        DB::transaction(function()use($ticket,$r,$id,$data){
            $t=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$ticket->ra_shop_id)->lockForUpdate()->first();
            abort_unless($t && (int)$t->ra_branch_id===(int)$ticket->ra_branch_id,409);
            abort_unless(!in_array($t->status,['cancelled','collected'],true),409,'Closed/cancelled ticket cannot record new QC.');
            abort_unless(!DB::table('ra_repair_qc_approvals')->where('ra_repair_id',$id)->exists(),409,'QC is already approved.');
            DB::table('ra_repair_qc_checks')->insert(['ra_shop_id'=>$t->ra_shop_id,'ra_branch_id'=>$t->ra_branch_id,'ra_repair_id'=>$id,'recorded_by'=>$r->user()->id,'result'=>$data['result'],'checks'=>json_encode(array_intersect_key($data,array_flip(['power','display','charging','fault_retest']))),'notes'=>$data['notes'],'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return redirect()->route('ra.w82.qc.show',$id)->with('message','QC test recorded. Approval remains separate.');
    }
    public function approve(Request $r,int $id)
    {
        $ticket=$this->ticket($r,$id);abort_unless($this->canApprove($r),403);abort_unless($this->ready(),503);
        $d=$r->validate(['notes'=>'nullable|string|max:1000']);
        DB::transaction(function()use($ticket,$r,$id,$d){
            $t=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$ticket->ra_shop_id)->lockForUpdate()->first();
            abort_unless($t && (int)$t->ra_branch_id===(int)$ticket->ra_branch_id,409);
            abort_unless(!in_array($t->status,['cancelled','collected'],true),409);
            abort_unless(!DB::table('ra_repair_qc_approvals')->where('ra_repair_id',$id)->exists(),409,'QC already approved.');
            $qc=DB::table('ra_repair_qc_checks')->where('ra_shop_id',$t->ra_shop_id)->where('ra_branch_id',$t->ra_branch_id)->where('ra_repair_id',$id)->orderByDesc('id')->first();
            abort_unless($qc && $qc->result==='pass',422,'Latest QC must be PASS before approval.');
            abort_unless((int)$qc->recorded_by !== (int)$r->user()->id,422,'QC approval requires a different staff member than the tester.');
            DB::table('ra_repair_qc_approvals')->insert(['ra_shop_id'=>$t->ra_shop_id,'ra_branch_id'=>$t->ra_branch_id,'ra_repair_id'=>$id,'ra_repair_qc_check_id'=>$qc->id,'approved_by'=>$r->user()->id,'notes'=>$d['notes']??null,'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return redirect()->route('ra.w82.qc.show',$id)->with('message','QC approval recorded. No repair status changed.');
    }
    public function handover(Request $r,int $id)
    {
        // W84 fail-closed rule: payment and recipient authorization are not verified by W82.
        // This action must remain disabled until a separately reviewed payment/identity policy is implemented.
        abort(423, 'Customer handover recording is temporarily locked until payment clearance and recipient verification safeguards are approved.');
        $ticket=$this->ticket($r,$id);abort_unless($this->canHandover($r),403);abort_unless($this->ready(),503);
        $d=$r->validate(['receiver_name'=>'required|string|min:2|max:160','method'=>'required|in:customer_collection,authorized_representative,courier','notes'=>'nullable|string|max:1000','confirmed'=>'accepted']);
        DB::transaction(function()use($ticket,$r,$id,$d){
            $t=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$ticket->ra_shop_id)->lockForUpdate()->first();
            abort_unless($t && (int)$t->ra_branch_id===(int)$ticket->ra_branch_id,409);
            abort_unless(in_array($t->status,['completed','collected'],true),422,'Ticket must be completed before handover.');
            abort_unless(!DB::table('ra_repair_handovers')->where('ra_repair_id',$id)->exists(),409,'Handover already recorded.');
            $approval=DB::table('ra_repair_qc_approvals')->where('ra_shop_id',$t->ra_shop_id)->where('ra_branch_id',$t->ra_branch_id)->where('ra_repair_id',$id)->first();
            abort_unless($approval,422,'QC approval is required before handover.');
            DB::table('ra_repair_handovers')->insert(['ra_shop_id'=>$t->ra_shop_id,'ra_branch_id'=>$t->ra_branch_id,'ra_repair_id'=>$id,'ra_repair_qc_approval_id'=>$approval->id,'handed_over_by'=>$r->user()->id,'receiver_name'=>$d['receiver_name'],'method'=>$d['method'],'notes'=>$d['notes']??null,'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return redirect()->route('ra.w82.qc.show',$id)->with('message','Handover recorded. Ticket status unchanged; verify separate collection status procedure.');
    }
}
