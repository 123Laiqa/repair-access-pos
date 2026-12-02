<?php
namespace App\Http\Controllers;
use App\Models\RaShop;
use App\Services\RaMarginResaleEvidence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class RaMarginEvidenceController extends Controller {
 private function shop(Request $r): int {
  $u=$r->user(); abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && $u->ra_role==='owner',403);
  abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403); return (int)$u->ra_shop_id;
 }
 public function index(Request $r) {
  $shop=$this->shop($r);
  $validator=validator($r->query(),[
   'evidence_page'=>'nullable|integer|min:1|max:1000000',
   'resales_page'=>'nullable|integer|min:1|max:1000000',
   'evidence_id'=>'nullable|integer|min:1',
  ]);
  if($validator->fails()){
   if($r->expectsJson())throw new ValidationException($validator);
   return redirect()->route('ra.tax.margin.index')->withErrors($validator);
  }
  $input=$validator->validated();$pages=[];
  foreach(['evidence_page','resales_page'] as $key){
   if((int)($input[$key]??1)>1)$pages[$key]=(int)$input[$key];
  }
  $branches=DB::table('ra_branches')->where('ra_shop_id',$shop)->orderBy('name')->get();
  $products=DB::table('ra_products')->where('ra_shop_id',$shop)->orderBy('name')->get(['id','name','sku']);
  $recordsQuery=DB::table('ra_margin_evidence as e')
   ->join('ra_products as p',fn($join)=>$join->on('p.id','=','e.ra_product_id')->on('p.ra_shop_id','=','e.ra_shop_id'))
   ->where('e.ra_shop_id',$shop);
  if(!empty($input['evidence_id'])){
   $id=(int)$input['evidence_id'];
   abort_unless((clone $recordsQuery)->where('e.id',$id)->exists(),404);
   // Resolve the target inside the same scope, without fetching every record.
   $page=intdiv((clone $recordsQuery)->where('e.id','>',$id)->count(),100)+1;
   if($page>1)$pages['evidence_page']=$page;else unset($pages['evidence_page']);
  }
  $records=(clone $recordsQuery)->select('e.*','p.name as product_name')->orderByDesc('e.id')
   ->paginate(100,['*'],'evidence_page',$pages['evidence_page']??1)->appends($pages);
  $resaleCandidates=DB::table('ra_sale_return_lines as l')
   ->join('ra_sale_returns as r','r.id','=','l.ra_sale_return_id')
   ->join('ra_sale_lines as s','s.id','=','l.ra_sale_line_id')
   ->join('ra_sales as sale','sale.id','=','s.ra_sale_id')
   ->join('ra_margin_sale_postings as m','m.ra_sale_line_id','=','s.id')
   ->join('ra_products as p','p.id','=','s.ra_product_id')
   ->where('r.ra_shop_id',$shop)->where('sale.ra_shop_id',$shop)->where('m.ra_shop_id',$shop)
   ->where('p.ra_shop_id',$shop)->whereIn('r.status',['approved','completed'])
   ->whereColumn('s.ra_sale_id','r.ra_sale_id')
   ->select('l.id','r.id as return_id','r.ra_sale_id','p.name as product_name',
    'p.price_pence','m.serial','m.purchase_pence','m.ra_margin_evidence_id as source_id')
   ->orderByDesc('l.id')->paginate(25,['*'],'resales_page',$pages['resales_page']??1)->appends($pages);
  $resaleService=app(RaMarginResaleEvidence::class);
  foreach($resaleCandidates as $candidate){
   $candidate->existing=DB::table('ra_margin_evidence')->where('ra_shop_id',$shop)
    ->where('resale_return_line_id',$candidate->id)->first();
   $candidate->blocked_reason=null;
   if(!$candidate->existing){
    try{$resaleService->context($shop,(int)$candidate->id);}
    catch(ValidationException $error){$candidate->blocked_reason=collect($error->errors())->flatten()->first();}
    catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error){
     if($error->getStatusCode()!==409)throw $error;
     $candidate->blocked_reason='The original payment account needs an integrity review before resale evidence can be prepared.';
    }
   }
  }
  $linkedIds=$records->getCollection()->pluck('resale_source_evidence_id')
   ->merge($resaleCandidates->getCollection()->pluck('source_id'))
   ->merge($resaleCandidates->getCollection()->map(fn($candidate)=>$candidate->existing->id??null))
   ->filter()->unique()->values();
  $jumpFilters=isset($pages['resales_page'])?['resales_page'=>$pages['resales_page']]:[];
  $evidenceLinks=(clone $recordsQuery)->whereIn('e.id',$linkedIds)->pluck('e.id')->mapWithKeys(
   fn($id)=>[(int)$id=>route('ra.tax.margin.index',array_merge($jumpFilters,['evidence_id'=>(int)$id])).'#evidence-'.$id]
  )->all();
  return response()->view('ra.operations.margin_evidence',compact('branches','products','records','resaleCandidates','evidenceLinks'))
   ->header('Cache-Control','private, no-store');
 }

 private function resalePrice(Request $r): ?int {
  $r->validate(['proposed_sale_price'=>'nullable|regex:/^\d{1,7}(?:\.\d{1,2})?$/D']);
  $value=trim((string)$r->input('proposed_sale_price',''));
  if($value==='')return null;
  [$pounds,$pennies]=array_pad(explode('.',$value,2),2,'');
  $pence=(int)$pounds*100+(int)str_pad($pennies,2,'0');
  if($pence<1 || $pence>999999999)throw ValidationException::withMessages(['proposed_sale_price'=>'Enter a positive resale price in pounds.']);
  return $pence;
 }

 public function prepareResale(Request $r,int $id) {
  $shop=$this->shop($r);
  $data=$r->validate(['review_note'=>'required|string|min:20|max:1000','confirmed_original_cost'=>'required|accepted',
   'purchase_pence'=>'prohibited','purchase_reference'=>'prohibited','purchase_date'=>'prohibited','supplier_type'=>'prohibited',
   'ra_shop_id'=>'prohibited','ra_branch_id'=>'prohibited','ra_product_id'=>'prohibited','serial'=>'prohibited',
   'resale_source_evidence_id'=>'prohibited','resale_return_line_id'=>'prohibited']);
  $price=$this->resalePrice($r);
  $result=DB::transaction(function()use($r,$id,$shop,$data,$price){
   $service=app(RaMarginResaleEvidence::class);
   $context=$service->context($shop,$id,true);
   $source=$context['source'];
   $existing=DB::table('ra_margin_evidence')->where('ra_shop_id',$shop)
    ->where('resale_return_line_id',$id)->lockForUpdate()->first();
   if($existing){
    $service->assertVersion($existing,$context);
    if(($existing->proposed_sale_pence===null?null:(int)$existing->proposed_sale_pence)!==$price)
     throw ValidationException::withMessages(['proposed_sale_price'=>'This return already has resale evidence. Use Revise resale price and review again on that record.']);
    return ['evidence_id'=>(int)$existing->id,'status'=>$existing->eligibility_status,'replayed'=>true];
   }
   if(DB::table('ra_margin_evidence')->where('resale_source_evidence_id',$source->id)->lockForUpdate()->first(['id']))
    throw ValidationException::withMessages(['resale'=>'This original evidence already has a resale version. Review that existing record.']);
   $evidence=DB::table('ra_margin_evidence')->insertGetId([
    'ra_shop_id'=>$shop,'ra_branch_id'=>$source->ra_branch_id,'ra_product_id'=>$source->ra_product_id,
    'ra_catalog_buy_intake_id'=>null,'ra_sale_line_id'=>null,'serial'=>$source->serial,
    'supplier_type'=>$source->supplier_type,'purchase_reference'=>$source->purchase_reference,
    'purchase_date'=>$source->purchase_date,'purchase_pence'=>$context['posting']->purchase_pence,
    'proposed_sale_pence'=>$price,'eligibility_status'=>'pending_review','notes'=>$data['review_note'],
    'created_by'=>$r->user()->id,'resale_source_evidence_id'=>$source->id,'resale_return_line_id'=>$id,
    'created_at'=>now(),'updated_at'=>now(),
   ]);
   DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$r->user()->id,
    'action'=>'tax.margin_resale.prepared','details'=>json_encode([
     'evidence_id'=>$evidence,'source_evidence_id'=>$source->id,'return_line_id'=>$id,
     'original_sale_line_id'=>$context['line']->id,'purchase_pence'=>$context['posting']->purchase_pence,
     'proposed_sale_pence'=>$price,'review_note'=>$data['review_note'],'tax_authorized'=>false,
    ]),'created_at'=>now(),'updated_at'=>now()]);
   return ['evidence_id'=>$evidence,'status'=>'pending_review','replayed'=>false];
  },3);
  if($r->expectsJson())return response()->json($result,$result['replayed']?200:201);
  return redirect()->route('ra.tax.margin.index')->with('message',
   'Resale evidence #'.$result['evidence_id'].' is ready for review. Future margin sales still require explicit owner tax authorization.');
 }
 public function store(Request $r) {
  $shop=$this->shop($r);
  $d=$r->validate(['ra_branch_id'=>'required|integer','ra_product_id'=>'required|integer','ra_catalog_buy_intake_id'=>'nullable|integer','ra_sale_line_id'=>'nullable|integer','serial'=>'nullable|string|max:120','supplier_type'=>'required|in:private_individual,non_vat_registered_business,eligible_margin_dealer,other_review','purchase_reference'=>'required|string|max:120','purchase_date'=>'required|date|before_or_equal:today','purchase_pence'=>'required|integer|min:0|max:999999999','proposed_sale_pence'=>'nullable|integer|min:0|max:999999999','notes'=>'nullable|string|max:1000']);
  $branch=DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$d['ra_branch_id'])->exists();
  $product=DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$d['ra_product_id'])->exists();
  if(!$branch || !$product)throw ValidationException::withMessages(['ra_product_id'=>'Invalid shop product or branch.']);
  if(!empty($d['ra_catalog_buy_intake_id'])){
   $intake=DB::table('ra_catalog_buy_intakes')->where('id',$d['ra_catalog_buy_intake_id'])->where('ra_shop_id',$shop)->where('ra_branch_id',$d['ra_branch_id'])->where('product_id',$d['ra_product_id'])->first();
   if(!$intake || (int)$intake->acquisition_pence!==(int)$d['purchase_pence'])throw ValidationException::withMessages(['ra_catalog_buy_intake_id'=>'Intake not found in this branch/product, or purchase cost differs from recorded intake.']);
  }
  if(!empty($d['ra_sale_line_id'])){
   $line=DB::table('ra_sale_lines as l')->join('ra_sales as s','s.id','=','l.ra_sale_id')->where('l.id',$d['ra_sale_line_id'])->where('s.ra_shop_id',$shop)->where('s.ra_branch_id',$d['ra_branch_id'])->where('l.ra_product_id',$d['ra_product_id'])->where('l.quantity',1)->first(['l.line_pence']);
   if(!$line || (int)$line->line_pence!==(int)($d['proposed_sale_pence']??-1))throw ValidationException::withMessages(['ra_sale_line_id'=>'Sale line not found, not a single item, or sale amount differs.']);
  }
  DB::transaction(function()use($r,$shop,$d){
   DB::table('ra_margin_evidence')->insert(array_merge($d,['ra_shop_id'=>$shop,'eligibility_status'=>'pending_review','created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]));
   DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$r->user()->id,'action'=>'tax.margin_evidence.created','details'=>json_encode(['purchase_reference'=>$d['purchase_reference']]),'created_at'=>now(),'updated_at'=>now()]);
  });
  return back()->with('message','Evidence saved for accountant review. Checkout and VAT records unchanged.');
 }
 public function review(Request $r, int $id) {
  $shop=$this->shop($r);
  $data=$r->validate([
   'decision'=>'required|in:approve,reject,reset,tax_approve',
   'review_note'=>'required|string|min:6|max:1000'
  ]);
  DB::transaction(function() use($r,$id,$shop,$data) {
   $reference=DB::table('ra_margin_evidence')->where('id',$id)->where('ra_shop_id',$shop)->first();
   abort_unless($reference,404);
   DB::table('ra_products')->where('id',$reference->ra_product_id)->where('ra_shop_id',$shop)->lockForUpdate()->first();
   $e=DB::table('ra_margin_evidence')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();
   abort_unless($e,404);
   if($e->ra_sale_line_id!==null || DB::table('ra_margin_sale_postings')->where('ra_margin_evidence_id',$e->id)->exists())
    throw ValidationException::withMessages(['decision'=>'Evidence used by a recorded sale is preserved. Use the returned-device resale review to create a new version.']);
   $service=app(RaMarginResaleEvidence::class);
   $isResale=!empty($e->resale_source_evidence_id) || !empty($e->resale_return_line_id);
   if($isResale && $data['decision']!=='reject'){
    $context=$service->context($shop,(int)$e->resale_return_line_id,true);
    $service->assertVersion($e,$context);
   } elseif(!$isResale && in_array($data['decision'],['approve','tax_approve'],true)
       && $e->serial && $service->hasConsumedHistory($shop,$e->serial,true)){
    throw ValidationException::withMessages(['decision'=>'This serial has previous margin history. Prepare resale evidence from its fully refunded and restocked return.']);
   }
   $next=['approve'=>'approved_for_review','reject'=>'rejected','reset'=>'pending_review','tax_approve'=>'tax_approved'][$data['decision']];
   $revisePrice=$isResale && $data['decision']==='reset' && $r->exists('proposed_sale_price');
   if($e->eligibility_status===$next && !$revisePrice) throw ValidationException::withMessages(['decision'=>'Already in this review state.']);
   if($data['decision']==='approve') {
    if($e->supplier_type==='other_review') throw ValidationException::withMessages(['decision'=>'Supplier type Other cannot be approved without correcting evidence.']);
    if($e->purchase_pence<1) throw ValidationException::withMessages(['decision'=>'Missing valid acquisition cost.']);
    $branch=DB::table('ra_branch_tax_settings')->where('ra_shop_id',$shop)->where('ra_branch_id',$e->ra_branch_id)->lockForUpdate()->first();
    if(!$branch || $branch->vat_registration_status!=='registered' || $branch->tax_treatment!=='margin_preparation')
      throw ValidationException::withMessages(['decision'=>'This branch is not configured as VAT registered with margin preparation.']);
    if(empty($e->serial) && empty($e->ra_catalog_buy_intake_id)) throw ValidationException::withMessages(['decision'=>'Supply serial/IMEI or linked verified Buy From Us intake before approval.']);
    if(!empty($e->ra_sale_line_id)) throw ValidationException::withMessages(['decision'=>'Evidence linked to a historical sale cannot be approved for automatic VAT changes.']);
   }
   if($data['decision']==='tax_approve') {
      if($e->eligibility_status!=='approved_for_review') throw ValidationException::withMessages(['decision'=>'Review approval required first.']);
      if(!empty($e->ra_sale_line_id)) throw ValidationException::withMessages(['decision'=>'Historical sale evidence cannot be posted.']);
      if($e->supplier_type==='other_review' || $e->purchase_pence<1 || !$e->serial)
          throw ValidationException::withMessages(['decision'=>'Valid supplier, acquisition cost and verified IMEI/serial required.']);
      $branch=DB::table('ra_branch_tax_settings')->where('ra_shop_id',$shop)->where('ra_branch_id',$e->ra_branch_id)->lockForUpdate()->first();
      $shopTax=DB::table('ra_tax_settings')->where('ra_shop_id',$shop)->lockForUpdate()->first();
      if(!$branch || !$shopTax || $branch->vat_registration_status!=='registered' ||
          $branch->tax_treatment!=='margin_preparation' ||
          $shopTax->vat_registration_status!=='registered' || !$shopTax->margin_scheme_enabled)
          throw ValidationException::withMessages(['decision'=>'Shop and branch must be VAT registered with margin scheme enabled.']);
      $serial=DB::table('ra_serial_units')->where('ra_shop_id',$shop)->where('ra_branch_id',$e->ra_branch_id)
          ->where('ra_product_id',$e->ra_product_id)->where('serial',$e->serial)->where('status','in_stock')->lockForUpdate()->first();
      if(!$serial)throw ValidationException::withMessages(['decision'=>'Verified in-stock IMEI/serial required.']);
      $other=DB::table('ra_margin_evidence')->where('ra_shop_id',$shop)->where('ra_branch_id',$e->ra_branch_id)
          ->where('ra_product_id',$e->ra_product_id)->where('serial',$e->serial)
          ->where('eligibility_status','tax_approved')->where('id','<>',$e->id)
          ->when($isResale,fn($query)=>$query->whereNull('ra_sale_line_id'))->lockForUpdate()->first(['id']);
      if($other)throw ValidationException::withMessages(['decision'=>'Another tax-authorized record already exists for this serial.']);
      if($e->ra_catalog_buy_intake_id) {
         $intake=DB::table('ra_catalog_buy_intakes')->where('ra_shop_id',$shop)->where('ra_branch_id',$e->ra_branch_id)
             ->where('id',$e->ra_catalog_buy_intake_id)->where('product_id',$e->ra_product_id)->lockForUpdate()->first();
         if(!$intake || (int)$intake->acquisition_pence!==(int)$e->purchase_pence)
           throw ValidationException::withMessages(['decision'=>'Acquisition intake amount does not match.']);
      }
      if(mb_strlen(trim($data['review_note']))<20)
         throw ValidationException::withMessages(['review_note'=>'Record at least 20 characters confirming verified supplier evidence and eligible tax treatment.']);
   }
   $changes=['eligibility_status'=>$next,'updated_at'=>now()];
   if($revisePrice)$changes['proposed_sale_pence']=$this->resalePrice($r);
   DB::table('ra_margin_evidence')->where('id',$e->id)->where('ra_shop_id',$shop)->update($changes);
   DB::table('ra_margin_evidence_reviews')->insert([
     'ra_margin_evidence_id'=>$e->id,'ra_shop_id'=>$shop,'ra_branch_id'=>$e->ra_branch_id,
     'previous_status'=>$e->eligibility_status,'new_status'=>$next,'review_note'=>$data['review_note'],
     'reviewed_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$r->user()->id,
     'action'=>'tax.margin_evidence.review','details'=>json_encode(['id'=>$e->id,'from'=>$e->eligibility_status,'to'=>$next,
      'resale_source_evidence_id'=>$e->resale_source_evidence_id??null,'resale_return_line_id'=>$e->resale_return_line_id??null,
      'proposed_sale_pence'=>array_key_exists('proposed_sale_pence',$changes)?$changes['proposed_sale_pence']:$e->proposed_sale_pence]),
     'created_at'=>now(),'updated_at'=>now()]);
  },3);
  return back()->with('message','Evidence review saved. Owner tax authorization applies only to a future eligible sale; existing sales, invoices and VAT records are preserved.');
 }

}
