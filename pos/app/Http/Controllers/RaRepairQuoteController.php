<?php
namespace App\Http\Controllers;
use App\Support\RaQuoteValidity;
use App\Services\RaRepairQuoteIssuance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class RaRepairQuoteController extends Controller {
 private function scope(Request $request): array {
  $u=$request->user(); abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager','cashier'],true),403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  $branches=\App\Models\RaBranch::availableTo($u);
  return [(int)$u->ra_shop_id,$branches->pluck('id')->map(fn($v)=>(int)$v)->all()];
 }
 private function ticket(Request $r,int $id): object {
  [$shop,$branches]=$this->scope($r);
  $t=DB::table('ra_repairs as r')->join('ra_customers as c','c.id','=','r.ra_customer_id')->whereColumn('c.ra_shop_id','r.ra_shop_id')->where('r.ra_shop_id',$shop)->whereIn('r.ra_branch_id',$branches)->where('r.id',$id)->select('r.*','c.name as customer_name','c.email as customer_email')->first();
  abort_unless($t,404); return $t;
 }
 public function index(Request $r) {
  [$shop,$branches]=$this->scope($r);
  $filters = $r->validate([
      'reference' => ['nullable', 'string', 'regex:/^(?:RA-R)?[1-9][0-9]{0,18}$/iD'],
      'decision' => ['nullable', 'in:awaiting_decision,approved,rejected,expired'],
  ]);
  $today = RaQuoteValidity::today();
  $tickets = DB::table('ra_repairs as r')
      ->leftJoin('ra_repair_quote_versions as quote', function ($join) {
          $join->on('quote.ra_repair_id', '=', 'r.id')
              ->on('quote.ra_shop_id', '=', 'r.ra_shop_id')
              ->on('quote.ra_branch_id', '=', 'r.ra_branch_id')
              ->whereRaw('quote.version = (
                  SELECT MAX(revision.version) FROM ra_repair_quote_versions AS revision
                  WHERE revision.ra_repair_id = r.id AND revision.ra_shop_id = r.ra_shop_id
                    AND revision.ra_branch_id = r.ra_branch_id
              )');
      })
      ->where('r.ra_shop_id', $shop)->whereIn('r.ra_branch_id', $branches)
      ->when($filters['reference'] ?? null, fn($q,$ref) => $q->where('r.id', preg_replace('/^RA-R/i', '', $ref)))
      ->when($filters['decision'] ?? null, fn($q,$status) => $q->whereRaw(RaQuoteValidity::STATUS_SQL.' = ?', [$today, $status]))
      ->select('r.id', 'r.slug', 'r.device_brand', 'r.device_model', 'r.quote_pence',
          'quote.version', 'quote.valid_until', 'quote.amount_pence')
      ->selectRaw(RaQuoteValidity::STATUS_SQL.' AS decision', [$today])
      ->orderByDesc('r.created_at')->orderByDesc('r.id')->paginate(25)->withQueryString();
  return view('ra.operations.repair_quotes_index', compact('tickets','filters'));
 }
 public function show(Request $r,int $id) {
  $ticket=$this->ticket($r,$id);
  $quotes=RaQuoteValidity::versions()->where('ra_shop_id',$ticket->ra_shop_id)->where('ra_branch_id',$ticket->ra_branch_id)->where('ra_repair_id',$id)->orderByDesc('version')->get();
  $emailOnIssue=$r->user()->ra_role==='owner' && RaRepairQuoteIssuance::enabled((int)$ticket->ra_shop_id);
  return view('ra.operations.repair_quotes_show',compact('ticket','quotes','emailOnIssue'));
 }
 public function create(Request $r,int $id) {
  $data=$r->validate([
      'quote_action'=>'sometimes|in:save,issue',
      'issue_request_key'=>'required_if:quote_action,issue|nullable|uuid',
      'expected_recipient'=>'required_if:quote_action,issue|nullable|email|max:255',
      'price'=>'required|regex:/^\d{1,8}(\.\d{1,2})?$/','description'=>'required|string|max:3000',
      'valid_until'=>['nullable','date_format:Y-m-d','after_or_equal:'.RaQuoteValidity::today()]]);
  $price=explode('.',$data['price']); $pence=(int)$price[0]*100+(int)str_pad($price[1]??'',2,'0');
  $ticket=$this->ticket($r,$id);
  $issue=($data['quote_action']??'save')==='issue';
  DB::transaction(function()use($r,$id,$ticket,$data,$pence,$issue){
   $locked=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$ticket->ra_shop_id)->lockForUpdate()->first();
   abort_unless($locked && $locked->ra_branch_id===$ticket->ra_branch_id,409);
   $requestId=null;
   if($issue) {
    $requestId=RaRepairQuoteIssuance::reserve($locked,$r->user(),$data,$pence);
    if ($requestId===null) return;
   }
   abort_if(in_array($locked->status,['completed','collected','cancelled'],true),422,'Closed repair cannot be quoted.');
   $prev=RaQuoteValidity::versions()->where('ra_repair_id',$id)->orderByDesc('version')->first();
   if($prev && $prev->decision_status==='awaiting_decision') throw ValidationException::withMessages(['price'=>'Decide the pending quote before creating a revision.']);
   $quoteId=DB::table('ra_repair_quote_versions')->insertGetId(['ra_shop_id'=>$ticket->ra_shop_id,'ra_branch_id'=>$ticket->ra_branch_id,'ra_repair_id'=>$id,'version'=>$prev?$prev->version+1:1,'amount_pence'=>$pence,'description'=>$data['description'],'valid_until'=>$data['valid_until']??null,'status'=>'awaiting_decision','created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
   if($issue) RaRepairQuoteIssuance::record($requestId,$locked,(int)$quoteId,$r->user());
  },3);
  return redirect()->route('ra.repair_quotes.show',$id)->with('message',$issue
   ? 'Quotation issued. Check the email history for its delivery status.'
   : 'Quote revision saved. Awaiting customer decision.');
 }
 public function decide(Request $r,int $id,int $version) {
  $data=$r->validate(['decision'=>'required|in:approved,rejected','decision_source'=>'required|in:in_person,telephone,email,other','decision_note'=>'required|string|max:1500']);
  $ticket=$this->ticket($r,$id);
  DB::transaction(function()use($r,$id,$version,$ticket,$data){
   DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$ticket->ra_shop_id)->lockForUpdate()->first();
   $q=RaQuoteValidity::versions()->where('ra_repair_id',$id)->where('ra_shop_id',$ticket->ra_shop_id)->where('ra_branch_id',$ticket->ra_branch_id)->where('version',$version)->lockForUpdate()->first();
   abort_unless($q,404);
   if($q->decision_status==='expired') throw ValidationException::withMessages(['decision'=>'This quote expired. Create a new revision to record a decision.']);
   if($q->status!=='awaiting_decision') throw ValidationException::withMessages(['decision'=>'Quote already decided.']);
   $latest=DB::table('ra_repair_quote_versions')->where('ra_repair_id',$id)->max('version');
   abort_unless((int)$latest===(int)$version,409,'Only latest quote can be decided.');
   DB::table('ra_repair_quote_versions')->where('id',$q->id)->where('status','awaiting_decision')->update(['status'=>$data['decision'],'decision_source'=>$data['decision_source'],'decision_note'=>$data['decision_note'],'decided_by'=>$r->user()->id,'decided_at'=>now(),'updated_at'=>now()]);
   if($data['decision']==='approved') {
    DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$ticket->ra_shop_id)->update(['quote_pence'=>$q->amount_pence,'updated_at'=>now()]);
   }
   DB::table('ra_repair_events')->insert(['ra_repair_id'=>$id,'user_id'=>$r->user()->id,'old_status'=>$ticket->status,'new_status'=>$ticket->status,'note'=>'Quote v'.$version.' '.$data['decision'].' via '.$data['decision_source'].': '.$data['decision_note'],'created_at'=>now(),'updated_at'=>now()]);
  });
  return redirect()->route('ra.repair_quotes.show',$id)->with('message','Customer decision recorded.');
 }
}
