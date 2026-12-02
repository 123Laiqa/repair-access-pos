<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class RaCategoryManagerController extends Controller {
 public function index(Request $r) {
  $u=$r->user();abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id && in_array($u->ra_role,['owner','manager','cashier','technician'],true),403);
  $shop=(int)$u->ra_shop_id;abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $cats=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->orderBy('parent_id')->orderBy('name')->get();
  $junkIds=DB::table('ra_category_junk')->where('ra_shop_id',$shop)->pluck('category_id')->map(fn($v)=>(int)$v)->all();
  return view('ra.catalog.category_manager',['categories'=>$cats,'canEdit'=>in_array($u->ra_role,['owner','manager'],true),'canPurge'=>$u->ra_role==='owner','junkIds'=>$junkIds]);
 }
}
