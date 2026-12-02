<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
class RaLoanerAssetController extends Controller {
 private function scope(Request $r):array {
  $u=$r->user();abort_unless($u&&$u->ra_shop_id&&$u->ra_status==='active'&&!$u->trashed()&&in_array($u->ra_role,['owner','manager'],true),403);
  $shop=(int)$u->ra_shop_id;abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $branchIds=DB::table('ra_branches')->where('ra_shop_id',$shop)->where('is_active',1);
  if($u->ra_role==='manager')$branchIds->whereIn('id',DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('user_id',$u->id)->select('ra_branch_id'));
  return [$u,$shop,$branchIds->pluck('id')->map(fn($x)=>(int)$x)->all()];
 }
 private function audit(int $assetId,int $shop,int $branch,int $user,string $action,array $snapshot,string $reason):void{
  DB::table('ra_loaner_asset_events')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$branch,'ra_loaner_asset_id'=>$assetId,'performed_by'=>$user,'action'=>$action,'snapshot_json'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'reason'=>$reason,'created_at'=>now()]);
 }
 public function index(Request $r){[$u,$shop,$branches]=$this->scope($r);
  $ready=Schema::hasTable('ra_loaner_assets')&&Schema::hasTable('ra_loaner_asset_events');
  $assets=collect();$audit=collect();$branchList=DB::table('ra_branches')->where('ra_shop_id',$shop)->whereIn('id',$branches)->get(['id','name']);
  if($ready){$q=DB::table('ra_loaner_assets as a')->where('a.ra_shop_id',$shop)->whereIn('a.ra_branch_id',$branches);
   if($r->filled('q')){$s=trim((string)$r->query('q'));$q->where(function($x)use($s){$x->where('a.asset_tag','like','%'.$s.'%')->orWhere('a.device_description','like','%'.$s.'%');});}
   $assets=$q->orderBy('a.asset_tag')->limit(150)->get();
   foreach($assets as $a){$a->in_use=DB::table('ra_repair_loaner_checkouts')->where('ra_shop_id',$shop)->where('asset_tag',$a->asset_tag)->where('active_slot',1)->exists();}
  }
  if($ready && $assets->isNotEmpty())$audit=DB::table('ra_loaner_asset_events')->where('ra_shop_id',$shop)->whereIn('ra_loaner_asset_id',$assets->pluck('id')->all())->orderByDesc('id')->limit(100)->get();
  return view('ra.operations.w105_loaner_assets',compact('u','ready','assets','branchList','audit'));
 }
 public function store(Request $r){[$u,$shop,$branches]=$this->scope($r);abort_unless(Schema::hasTable('ra_loaner_assets')&&Schema::hasTable('ra_loaner_asset_events'),409);
  $d=$r->validate(['ra_branch_id'=>'required|integer','asset_tag'=>'required|string|min:2|max:100','device_description'=>'required|string|min:5|max:240','starting_condition'=>'required|string|min:12|max:1500','attested'=>'accepted']);
  $branch=(int)$d['ra_branch_id'];abort_unless(in_array($branch,$branches,true),403);
  $tag=strtoupper(trim($d['asset_tag']));$desc=trim($d['device_description']);$condition=trim($d['starting_condition']);
  DB::transaction(function()use($u,$shop,$branch,$tag,$desc,$condition){
   DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
   if(DB::table('ra_loaner_assets')->where('ra_shop_id',$shop)->where('asset_tag',$tag)->exists())throw ValidationException::withMessages(['asset_tag'=>'This asset tag is already registered in your shop.']);
   $id=DB::table('ra_loaner_assets')->insertGetId(['ra_shop_id'=>$shop,'ra_branch_id'=>$branch,'created_by'=>$u->id,'asset_tag'=>$tag,'device_description'=>$desc,'starting_condition'=>$condition,'status'=>'available','created_at'=>now(),'updated_at'=>now()]);
   $this->audit($id,$shop,$branch,$u->id,'registered',['asset_tag'=>$tag,'description'=>$desc,'starting_condition'=>$condition,'status'=>'available'],'Genuine new shop loaner asset registered');
  });return redirect()->route('ra.w105.assets.index')->with('message','Loaner asset registered. It can now be selected by its tag in W104.');
 }
 public function update(Request $r,int $asset){[$u,$shop,$branches]=$this->scope($r);abort_unless(Schema::hasTable('ra_loaner_assets')&&Schema::hasTable('ra_loaner_asset_events'),409);
  $d=$r->validate(['device_description'=>'required|string|min:5|max:240','status'=>'required|in:available,maintenance,retired','reason'=>'required|string|min:10|max:500']);
  DB::transaction(function()use($u,$shop,$branches,$asset,$d){
   DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
   $a=DB::table('ra_loaner_assets')->where('id',$asset)->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$branches)->lockForUpdate()->first();abort_unless($a,404);
   // Never reclassify/edit a physical asset while it is checked out to a customer.
   if(DB::table('ra_repair_loaner_checkouts')->where('ra_shop_id',$shop)->where('asset_tag',$a->asset_tag)->where('active_slot',1)->exists())throw ValidationException::withMessages(['status'=>'This asset is checked out. Return it in W104 before editing or changing availability.']);
   $newStatus=$d['status'];$newDesc=trim($d['device_description']);
   if($a->status===$newStatus&&$a->device_description===$newDesc)throw ValidationException::withMessages(['reason'=>'No change to save.']);
   DB::table('ra_loaner_assets')->where('id',$asset)->update(['device_description'=>$newDesc,'status'=>$newStatus,'updated_at'=>now()]);
   $this->audit($asset,$shop,(int)$a->ra_branch_id,$u->id,'updated',['before'=>['description'=>$a->device_description,'status'=>$a->status],'after'=>['description'=>$newDesc,'status'=>$newStatus]],trim($d['reason']));
  });return redirect()->route('ra.w105.assets.index')->with('message','Loaner asset updated; audit event recorded.');
 }
}
