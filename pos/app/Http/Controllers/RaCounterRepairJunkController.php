<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RaCounterRepairJunkController extends Controller {
 private function shop(Request $r,bool $owner=false):int {
  $u=$r->user();abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id,403);
  abort_unless(in_array($u->ra_role,$owner?['owner']:['owner','manager'],true),403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function service(int $shop,int $id):object { $row=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$id)->first();abort_unless($row,404);return $row; }
 public function junk(Request $r,int $id) {
  $shop=$this->shop($r);DB::transaction(function()use($shop,$id,$r){
   $s=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$id)->lockForUpdate()->first();abort_unless($s,404);
   $existing=DB::table('ra_counter_repair_junk')->where('ra_shop_id',$shop)->where('repair_service_id',$id)->first();
   if(!$existing){DB::table('ra_counter_repair_junk')->insert(['ra_shop_id'=>$shop,'repair_service_id'=>$id,'was_active'=>(bool)$s->is_active,'junked_by'=>$r->user()->id,'junked_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);}
   DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$id)->update(['is_active'=>0,'updated_at'=>now()]);
  },3);return redirect()->route('ra.catalog2.repairs')->with('message','Counter repair service moved to Junk.');
 }
 public function restore(Request $r,int $id) {
  $shop=$this->shop($r);DB::transaction(function()use($shop,$id){
   $s=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$id)->lockForUpdate()->first();abort_unless($s,404);
   $junk=DB::table('ra_counter_repair_junk')->where('ra_shop_id',$shop)->where('repair_service_id',$id)->lockForUpdate()->first();abort_unless($junk,404);
   DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$id)->update(['is_active'=>(int)$junk->was_active,'updated_at'=>now()]);
   DB::table('ra_counter_repair_junk')->where('id',$junk->id)->delete();
  },3);return redirect()->route('ra.catalog2.repairs')->with('message','Counter repair service restored to its previous status.');
 }
 public function permanent(Request $r,int $id) {
  $shop=$this->shop($r,true);DB::transaction(function()use($shop,$id){
   $service=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$id)->lockForUpdate()->first();abort_unless($service,404);
   $junk=DB::table('ra_counter_repair_junk')->where('ra_shop_id',$shop)->where('repair_service_id',$id)->lockForUpdate()->first();abort_unless($junk,404,'Move service to Junk first.');
   if(DB::table('ra_repairs')->where('ra_repair_service_id',$id)->exists()) throw ValidationException::withMessages(['delete'=>'This service has linked repair tickets. Keep it in Junk to preserve history.']);
   // Fail closed on any additional database FK referencing the service.
   $refs=DB::select('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?',['ra_repair_services']);
   foreach($refs as $ref){if(!preg_match('/^[A-Za-z0-9_]+$/D',$ref->TABLE_NAME)||!preg_match('/^[A-Za-z0-9_]+$/D',$ref->COLUMN_NAME))abort(409);if(DB::table($ref->TABLE_NAME)->where($ref->COLUMN_NAME,$id)->exists())throw ValidationException::withMessages(['delete'=>'Linked records in '.$ref->TABLE_NAME.' prevent permanent deletion.']);}
   DB::table('ra_counter_repair_junk')->where('id',$junk->id)->delete();
   DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$id)->delete();
  },3);return redirect()->route('ra.catalog2.repairs')->with('message','Unused counter repair service permanently deleted.');
 }
}
