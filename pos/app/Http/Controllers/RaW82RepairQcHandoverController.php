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
        $outstanding=$ready?max(0,$due-$this->paidPence($ticket)):$due;
        $canRelease=$this->canApprove($r);
        return view('ra.operations.w82_repair_qc_handover',compact('ticket','ready','checks','approval','handover','due','payingSale','canRelease','outstanding'));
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

    /** Completed, non-voided POS sales linked to this repair. */
    private function linkedSales(object $ticket): \Illuminate\Support\Collection
    {
        if (!Schema::hasTable('ra_repair_sale_links')) {
            return collect();
        }
        return DB::table('ra_repair_sale_links as l')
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
            ->orderBy('s.id')->distinct()
            ->get(['s.id', 's.total_pence']);
    }

    /** Amount already paid through linked sales. */
    private function paidPence(object $ticket): int
    {
        return (int) $this->linkedSales($ticket)->sum('total_pence');
    }

    /** First linked sale when linked sales cover the amount due (kept for the page badge). */
    private function payingSale(object $ticket, int $due): ?object
    {
        $sales = $this->linkedSales($ticket);
        return ($sales->isNotEmpty() && (int) $sales->sum('total_pence') >= $due) ? $sales->first() : null;
    }

    /** Per-shop non-stock product used to record repair payments taken at collection. */
    private function repairServiceProduct(int $shopId): object
    {
        $sku = 'RA-REPAIR-SERVICE';
        $product = DB::table('ra_products')->where('ra_shop_id', $shopId)->where('sku', $sku)->lockForUpdate()->first();
        if (!$product) {
            DB::table('ra_products')->insert(['ra_shop_id' => $shopId, 'sku' => $sku, 'name' => 'Repair service', 'price_pence' => 0,
                'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 0, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $product = DB::table('ra_products')->where('ra_shop_id', $shopId)->where('sku', $sku)->lockForUpdate()->first();
        }
        return $product;
    }

    /** Record the outstanding repair balance as a completed POS sale linked to the repair. Caller holds the transaction. */
    private function takePayment(Request $r, object $t, int $amount, string $method): int
    {
        $product = clone $this->repairServiceProduct((int) $t->ra_shop_id);
        $product->price_pence = $amount;
        $product->serialized = 0;
        $product->name = 'Repair #RA-R'.$t->id.' — '.trim($t->device_brand.' '.$t->device_model);
        $priced = app(RaOperationsController::class)->priceStripeCart((int) $t->ra_shop_id, (int) $t->ra_branch_id,
            [['product_id' => $product->id, 'quantity' => 1]], collect([$product->id => $product]));
        $line = $priced['lines'][0];
        $saleId = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $t->ra_shop_id, 'ra_branch_id' => $t->ra_branch_id,
            'ra_customer_id' => $t->ra_customer_id, 'user_id' => $r->user()->id, 'subtotal_pence' => $priced['total'] - $priced['vat'],
            'vat_pence' => $priced['vat'], 'total_pence' => $priced['total'], 'paid_pence' => $priced['total'], 'tendered_pence' => $priced['total'],
            'change_pence' => 0, 'payment_method' => $method, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_payments')->insert(['ra_sale_id' => $saleId, 'method' => $method, 'amount_pence' => $priced['total'],
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_sale_lines')->insert(['ra_sale_id' => $saleId, 'ra_product_id' => $product->id, 'ra_serial_unit_id' => null,
            'product_name' => $product->name, 'sku' => $product->sku, 'quantity' => 1, 'unit_pence' => $amount, 'line_pence' => $line['line'],
            'vat_bps' => $line['rate'], 'vat_pence' => $line['vat'], 'created_at' => now(), 'updated_at' => now()]);
        // A repair has at most one linked sale (unique link). If a deposit sale is already linked, this balance
        // sale is referenced from the handover record instead.
        if (!DB::table('ra_repair_sale_links')->where('ra_repair_id', $t->id)->exists()) DB::table('ra_repair_sale_links')->insert(['ra_shop_id' => $t->ra_shop_id, 'ra_branch_id' => $t->ra_branch_id, 'ra_repair_id' => $t->id,
            'ra_sale_id' => $saleId, 'linked_by' => $r->user()->id, 'evidence_reference' => 'HANDOVER-'.$t->id,
            'reason' => 'Repair balance taken at collection', 'created_at' => now(), 'updated_at' => now()]);
        return $saleId;
    }

    public function handover(Request $r,int $id)
    {
        // Handover rules: ticket Completed; recipient named and identity checked; repair paid — by linked POS
        // sales, by taking the balance now at the counter, or released without charge by an owner/manager with
        // a reason. Quality check is optional, but a failed latest QC blocks handover. Marks the repair Collected.
        $ticket=$this->ticket($r,$id);abort_unless($this->canHandover($r),403);abort_unless($this->ready(),503);
        $d=$r->validate([
            'receiver_name'=>'required|string|min:2|max:160',
            'method'=>'required|in:customer_collection,authorized_representative,courier',
            'payment_basis'=>'required|in:paid_sale,pay_now,no_charge',
            'payment_method'=>'required_if:payment_basis,pay_now|nullable|in:cash,card_recorded,bank_transfer_recorded',
            'notes'=>'nullable|string|max:1000|required_if:payment_basis,no_charge',
            'identity_checked'=>'accepted',
            'confirmed'=>'accepted',
        ],[
            'notes.required_if'=>'Explain why no payment is due (for example warranty or goodwill).',
            'payment_method.required_if'=>'Choose how the customer is paying.',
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
            if (!$approval) {
                $latestQc=DB::table('ra_repair_qc_checks')->where('ra_shop_id',$t->ra_shop_id)->where('ra_repair_id',$id)->orderByDesc('id')->first();
                abort_if($latestQc && $latestQc->result==='fail',422,'The latest quality check failed. Record a passing check before handover.');
            }
            $due=$this->amountDue($t);
            $outstanding=max(0,$due-$this->paidPence($t));
            $sale=null;
            if ($d['payment_basis']==='paid_sale') {
                abort_unless($outstanding===0,422,'£'.number_format($outstanding/100,2).' is still unpaid. Take payment now, link the sale, or record a no-charge reason.');
                $sale=$this->linkedSales($t)->first();
            } elseif ($d['payment_basis']==='pay_now') {
                abort_unless($outstanding>0,422,'This repair is already paid. Choose "Already paid".');
                $sale=(object)['id'=>$this->takePayment($r,$t,$outstanding,$d['payment_method'])];
            }
            $row=['ra_shop_id'=>$t->ra_shop_id,'ra_branch_id'=>$t->ra_branch_id,'ra_repair_id'=>$id,'ra_repair_qc_approval_id'=>$approval->id??null,'handed_over_by'=>$r->user()->id,'receiver_name'=>$d['receiver_name'],'method'=>$d['method'],'notes'=>$d['notes']??null,'created_at'=>now(),'updated_at'=>now()];
            if (Schema::hasColumn('ra_repair_handovers','payment_basis')) {
                $row+=['payment_basis'=>$d['payment_basis'],'ra_sale_id'=>$sale->id??null,'amount_due_pence'=>$due,'identity_checked'=>true];
            }
            DB::table('ra_repair_handovers')->insert($row);
            DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$t->ra_shop_id)->update(['status'=>'collected','updated_at'=>now()]);
            $paymentNote=match($d['payment_basis']){'paid_sale'=>'already paid'.($sale?' (sale #'.$sale->id.')':''),'pay_now'=>'paid £'.number_format($outstanding/100,2).' at collection (sale #'.$sale->id.')',default=>'no charge: '.$d['notes']};
            DB::table('ra_repair_events')->insert(['ra_repair_id'=>$id,'user_id'=>$r->user()->id,'old_status'=>$t->status,'new_status'=>'collected',
                'note'=>'Handed over to '.$d['receiver_name'].' ('.str_replace('_',' ',$d['method']).'); '.$paymentNote,
                'created_at'=>now(),'updated_at'=>now()]);
            DB::table('ra_audit_logs')->insert(['actor_id'=>$r->user()->id,'ra_shop_id'=>$t->ra_shop_id,'action'=>'repair.handed_over',
                'details'=>json_encode(['repair_id'=>$id,'payment_basis'=>$d['payment_basis'],'sale_id'=>$sale->id??null,'amount_due_pence'=>$due,'qc_approved'=>(bool)$approval]),'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return redirect()->route('ra.w82.qc.show',$id)->with('message','Handover recorded and repair marked Collected.');
    }
}
