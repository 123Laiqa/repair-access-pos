<?php
namespace App\Http\Controllers;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Release 1.6: verified physical repair-workshop application, approval, and read-only directory. */
class RaTradeProviderController extends Controller
{
 private function admin(Request $r): void { $u=$r->user();abort_unless($u && $u->ra_role==='super_admin' && $u->ra_status==='active' && !$u->trashed(),403); }
 private function shopOwner(Request $r): int {
  $u=$r->user();abort_unless($u && $u->ra_role==='owner' && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed(),403);
  abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);return (int)$u->ra_shop_id;
 }
 private function fields(Request $r): array {
  return $r->validate([
   'business_name'=>'required|string|max:160','contact_name'=>'required|string|max:120',
   'contact_email'=>'required|email|max:190','contact_phone'=>'required|string|max:40',
   'workshop_address'=>'required|string|max:255','city'=>'required|string|max:100',
   'postcode'=>['required','string','max:15','regex:/^[A-Za-z0-9 ]+$/'],
   'specialisms'=>'required|string|min:10|max:2000',
   'verification_details'=>'required|string|min:10|max:2000',
   'warranty_policy'=>'nullable|string|max:2000',
  ]);
 }
 private function audit(Request $r, ?int $shop, string $event, array $detail): void {
  DB::table('ra_audit_logs')->insert(['actor_id'=>$r->user()?->id,'ra_shop_id'=>$shop,'action'=>$event,'details'=>json_encode($detail),'created_at'=>now(),'updated_at'=>now()]);
 }
 public function applyPublic() { return view('ra.trade.public_apply'); }
 public function submitPublic(Request $r) {
  // This is a request for verification, not an approved shop account or a live directory listing.
  $data=$this->fields($r);
  $exists=DB::table('ra_trade_provider_applications')->where('contact_email',$data['contact_email'])->where('application_type','independent_workshop')->whereIn('status',['pending','approved'])->exists();
  if($exists)throw ValidationException::withMessages(['contact_email'=>'An application with this email is already under review or approved.']);
  DB::transaction(function()use($data,$r){$id=DB::table('ra_trade_provider_applications')->insertGetId($data+['application_type'=>'independent_workshop','status'=>'pending','created_at'=>now(),'updated_at'=>now()]);$this->audit($r,null,'trade.application_submitted',['application_id'=>$id,'type'=>'independent_workshop']);});
  return redirect()->route('ra.trade.apply')->with('message','Application received. We will review and verify your workshop. This is not an approval or a live listing.');
 }
 public function myProvider(Request $r) {
  $shop=$this->shopOwner($r);$application=DB::table('ra_trade_provider_applications')->where('ra_shop_id',$shop)->latest('id')->first();
  $store=RaShop::findOrFail($shop);return view('ra.trade.owner_apply',compact('application','store'));
 }
 public function submitOwner(Request $r) {
  $shop=$this->shopOwner($r);$data=$this->fields($r);
  $open=DB::table('ra_trade_provider_applications')->where('ra_shop_id',$shop)->whereIn('status',['pending','approved'])->exists();
  if($open)throw ValidationException::withMessages(['business_name'=>'A pending or approved provider application already exists for this shop.']);
  DB::transaction(function()use($data,$shop,$r){$id=DB::table('ra_trade_provider_applications')->insertGetId($data+['ra_shop_id'=>$shop,'application_type'=>'existing_shop','status'=>'pending','created_at'=>now(),'updated_at'=>now()]);$this->audit($r,$shop,'trade.application_submitted',['application_id'=>$id,'type'=>'existing_shop']);});
  return redirect()->route('ra.trade.mine')->with('message','Trade provider application submitted for Super Admin verification.');
 }
 public function adminIndex(Request $r) {
  $this->admin($r);$status=$r->query('status','pending');if(!in_array($status,['all','pending','approved','rejected','suspended'],true))$status='pending';
  $query=DB::table('ra_trade_provider_applications')->orderByDesc('id');if($status!=='all')$query->where('status',$status);
  $applications=$query->paginate(25)->withQueryString();return view('ra.trade.admin',compact('applications','status'));
 }
 public function review(Request $r,int $id) {
  $this->admin($r);$data=$r->validate(['status'=>'required|in:approved,rejected,suspended,pending','review_note'=>'required|string|min:5|max:2000']);
  DB::transaction(function()use($r,$data,$id){
   $app=DB::table('ra_trade_provider_applications')->where('id',$id)->lockForUpdate()->first();abort_unless($app,404);
   // Existing-shop provider approval is not a substitute for shop approval.
   if($data['status']==='approved' && $app->ra_shop_id) abort_unless(RaShop::whereKey($app->ra_shop_id)->where('status','approved')->exists(),422);
   DB::table('ra_trade_provider_applications')->where('id',$id)->update(['status'=>$data['status'],'review_note'=>$data['review_note'],'reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);
   if($data['status']==='approved'){
    DB::table('ra_trade_provider_profiles')->updateOrInsert(['application_id'=>$id],['ra_shop_id'=>$app->ra_shop_id,'is_listed'=>true,'updated_at'=>now(),'created_at'=>now()]);
   }else{
    DB::table('ra_trade_provider_profiles')->where('application_id',$id)->update(['is_listed'=>false,'updated_at'=>now()]);
   }
   $this->audit($r,$app->ra_shop_id,'trade.application_reviewed',['application_id'=>$id,'from'=>$app->status,'to'=>$data['status']]);
  });
  return redirect()->route('ra.trade.admin')->with('message','Trade provider review saved and directory visibility updated.');
 }
 public function directory(Request $r) {
  abort_unless($r->user() && $r->user()->ra_status==='active' && !$r->user()->trashed() && $r->user()->ra_shop_id && in_array($r->user()->ra_role,['owner','manager','cashier','technician'],true),403);
  abort_unless(RaShop::whereKey($r->user()->ra_shop_id)->where('status','approved')->exists(),403);
  // Trade POS batch 3: an invited shop sees only its inviting provider (listed or not); everyone else is unchanged.
  $only=\App\Services\RaTradeInvites::repairProviderFor((int)$r->user()->ra_shop_id);
  $q=DB::table('ra_trade_provider_profiles as p')->join('ra_trade_provider_applications as a','a.id','=','p.application_id')->where('a.status','approved');
  if($only===null)$q->where('p.is_listed',true);else $q->where('a.id',$only);
  // A shop's suspended POS account must never remain publicly discoverable as a trade provider.
  $q->leftJoin('ra_shops as s','s.id','=','a.ra_shop_id')->where(function($w){$w->whereNull('a.ra_shop_id')->orWhere('s.status','approved');});
  $term=trim((string)$r->query('q',''));if($term!==''){$term=mb_substr($term,0,80);$q->where(function($w)use($term){$w->where('a.business_name','like','%'.$term.'%')->orWhere('a.city','like','%'.$term.'%')->orWhere('a.postcode','like','%'.$term.'%')->orWhere('a.specialisms','like','%'.$term.'%');});}
  // T05: Exact outward-code filtering only, never a substring postcode match.
  $area = strtoupper(preg_replace('/\s+/', '', trim((string)$r->query('area', ''))));
  if ($area !== '' && !preg_match('/^[A-Z]{1,2}[0-9][0-9A-Z]?$/', $area)) {
   return redirect()->route('ra.trade.directory', array_filter(['q' => $term]))
    ->withErrors(['area' => 'Enter a UK outward postcode such as HX1, BD1 or TS10.']);
  }
  $q->leftJoin('ra_trade_provider_coverage as c', 'c.application_id', '=', 'a.id');
  if ($area !== '') {
   $q->whereRaw("FIND_IN_SET(?, REPLACE(UPPER(COALESCE(c.postcode_prefixes, '')), ' ', '')) > 0", [$area]);
  }
  $providers=$q->select('a.id','a.ra_shop_id','a.business_name','a.city','a.postcode','a.specialisms','a.warranty_policy','c.postcode_prefixes','c.coverage_notes')->orderBy('a.business_name')->paginate(20)->withQueryString();
  $inviter=$only===null?null:\App\Services\RaTradeInvites::link((int)$r->user()->ra_shop_id)->trader_name;
  return view('ra.trade.directory',compact('providers','term','area','inviter'));
 }
}
