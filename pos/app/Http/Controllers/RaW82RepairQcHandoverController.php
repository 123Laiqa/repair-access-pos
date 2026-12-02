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
        $due=$this->amountDue($ticket);
        $payingSale=$ready?$this->payingSale($ticket,$due):null;
        $canRelease=$this->canApprove($r);
        return view('ra.operations.w82_repair_qc_handover',compact('ticket','ready','checks','approval','handover','due','payingSale','canRelease'));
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
            // Owners may approve their own QC so single-person shops can finish repairs; managers still need a second person.
            abort_unless((int)$qc->recorded_by !== (int)$r->user()->id || $r->user()->ra_role === 'owner',422,'QC approval requires a different staff member than the tester.');
            DB::table('ra_repair_qc_approvals')->insert(['ra_shop_id'=>$t->ra_shop_id,'ra_branch_id'=>$t->ra_branch_id,'ra_repair_id'=>$id,'ra_repair_qc_check_id'=>$qc->id,'approved_by'=>$r->user()->id,'notes'=>$d['notes']??null,'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return redirect()->route('ra.w82.qc.show',$id)->with('message','QC approval recorded. No repair status changed.');
    }
    /** Amount the customer owes for this repair: the agreed quote plus any delivery/fulfilment charge. */
    private function amountDue(object $ticket): int
    {
        return (int) $ticket->quote_pence + (int) ($ticket->fulfilment_charge_pence ?? 0);
    }

    /** Linked POS sales for this repair that are completed, not voided and together cover the amount due. */
    private function payingSale(object $ticket, int $due): ?object
    {
        if (!Schema::hasTable('ra_repair_sale_links')) {
            return null;
        }
        $sales = DB::table('ra_repair_sale_links as l')
            ->join('ra_sales as s', function ($join) {
                $join->on('s.id', '=', 'l.ra_sale_id')->on('s.ra_shop_id', '=', 'l.ra_shop_id');
            })
            ->where('l.ra_shop_id', $ticket->ra_shop_id)
            ->where('l.ra_repair_id', $ticket->id)
            ->where('s.status', 'completed')
            ->when(Schema::hasTable('ra_sale_voids'), fn ($q) => $q->whereNotExists(function ($v) {
                $v->from('ra_sale_voids as v')->whereColumn('v.ra_sale_id', 's.id')
                    ->whereColumn('v.ra_shop_id', 's.ra_shop_id')->where('v.status', '!=', 'rejected');
            }))
            ->orderBy('s.id')
            ->get(['s.id', 's.total_pence']);
        if ($sales->isEmpty() || (int) $sales->sum('total_pence') < $due) {
            return null;
        }
        return $sales->first();
    }

    public function handover(Request $r,int $id)
    {
        // W84 replacement: handover requires a completed ticket, an approved QC, a named recipient with
        // identity confirmed, and either a linked POS sale covering the amount due or an owner/manager
        // recorded no-charge reason (warranty/goodwill). Recording the handover marks the repair Collected.
        $ticket=$this->ticket($r,$id);abort_unless($this->canHandover($r),403);abort_unless($this->ready(),503);
        $d=$r->validate([
            'receiver_name'=>'required|string|min:2|max:160',
            'method'=>'required|in:customer_collection,authorized_representative,courier',
            'payment_basis'=>'required|in:paid_sale,no_charge',
            'notes'=>'nullable|string|max:1000|required_if:payment_basis,no_charge',
            'identity_checked'=>'accepted',
            'confirmed'=>'accepted',
        ],[
            'notes.required_if'=>'Explain why no payment is due (for example warranty or goodwill).',
            'identity_checked.accepted'=>'Confirm you checked the recipient is the customer or their authorised representative.',
        ]);
        if ($d['payment_basis']==='no_charge') {
            abort_unless($this->canApprove($r),403,'Only an owner or manager can release a repair without payment.');
        }
        DB::transaction(function()use($ticket,$r,$id,$d){
            $t=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$ticket->ra_shop_id)->lockForUpdate()->first();
            abort_unless($t && (int)$t->ra_branch_id===(int)$ticket->ra_branch_id,409);
            abort_unless($t->status==='completed',422,'Ticket must be completed before handover.');
            abort_unless(!DB::table('ra_repair_handovers')->where('ra_repair_id',$id)->exists(),409,'Handover already recorded.');
            $approval=DB::table('ra_repair_qc_approvals')->where('ra_shop_id',$t->ra_shop_id)->where('ra_branch_id',$t->ra_branch_id)->where('ra_repair_id',$id)->first();
            abort_unless($approval,422,'QC approval is required before handover.');
            $due=$this->amountDue($t);
            $sale=null;
            if ($d['payment_basis']==='paid_sale') {
                $sale=$this->payingSale($t,$due);
                abort_unless($sale,422,'Link a completed POS sale covering £'.number_format($due/100,2).' to this repair before handover, or record a no-charge reason.');
            }
            $row=['ra_shop_id'=>$t->ra_shop_id,'ra_branch_id'=>$t->ra_branch_id,'ra_repair_id'=>$id,'ra_repair_qc_approval_id'=>$approval->id,'handed_over_by'=>$r->user()->id,'receiver_name'=>$d['receiver_name'],'method'=>$d['method'],'notes'=>$d['notes']??null,'created_at'=>now(),'updated_at'=>now()];
            if (Schema::hasColumn('ra_repair_handovers','payment_basis')) {
                $row+=['payment_basis'=>$d['payment_basis'],'ra_sale_id'=>$sale->id??null,'amount_due_pence'=>$due,'identity_checked'=>true];
            }
            DB::table('ra_repair_handovers')->insert($row);
            DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$t->ra_shop_id)->update(['status'=>'collected','updated_at'=>now()]);
            DB::table('ra_repair_events')->insert(['ra_repair_id'=>$id,'user_id'=>$r->user()->id,'old_status'=>$t->status,'new_status'=>'collected',
                'note'=>'Handed over to '.$d['receiver_name'].' ('.str_replace('_',' ',$d['method']).'); '.($d['payment_basis']==='paid_sale'?'paid by sale #'.$sale->id:'no charge: '.$d['notes']),
                'created_at'=>now(),'updated_at'=>now()]);
            DB::table('ra_audit_logs')->insert(['actor_id'=>$r->user()->id,'ra_shop_id'=>$t->ra_shop_id,'action'=>'repair.handed_over',
                'details'=>json_encode(['repair_id'=>$id,'payment_basis'=>$d['payment_basis'],'sale_id'=>$sale->id??null,'amount_due_pence'=>$due]),'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return redirect()->route('ra.w82.qc.show',$id)->with('message','Handover recorded and repair marked Collected.');
    }
}
