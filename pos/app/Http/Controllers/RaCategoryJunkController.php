<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class RaCategoryJunkController extends Controller {
 private function shop(Request $r,bool $owner=false): int {
  $u=$r->user();
  abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id && in_array($u->ra_role,$owner?['owner']:['owner','manager'],true),403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function category(int $shop,int $id): object {
  $row=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('id',$id)->lockForUpdate()->first();
  abort_unless($row,404);
  return $row;
 }
 public function move(Request $r,int $id) {
  $shop=$this->shop($r);
  DB::transaction(function()use($r,$shop,$id){
   $c=$this->category($shop,$id);
   $exists=DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$id)->exists();
   if($exists) return;
   // A category with dependent child categories cannot safely be hidden while children remain selectable.
   if(DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('parent_id',$id)->where('active',1)->exists())
     throw ValidationException::withMessages(['category'=>'Move or retire active subcategories before moving this parent to Junk.']);
   DB::table('ra_category_junk')->insert(['ra_shop_id'=>$shop,'category_id'=>$id,'was_active'=>(bool)$c->active,'junked_by'=>$r->user()->id,'junked_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
   DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('id',$id)->update(['active'=>0,'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.category.manager')->with('message','Category moved to Junk.');
 }
 public function restore(Request $r,int $id) {
  $shop=$this->shop($r);
  DB::transaction(function()use($shop,$id){
   $c=$this->category($shop,$id);
   $j=DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$id)->lockForUpdate()->first(); abort_unless($j,404);
   if($c->parent_id) {
    $parent=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('id',$c->parent_id)->first();
    if(!$parent || !$parent->active || DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$c->parent_id)->exists())
      throw ValidationException::withMessages(['category'=>'Restore the active parent category first.']);
   }
   DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('id',$id)->update(['active'=>(bool)$j->was_active,'updated_at'=>now()]);
   DB::table('ra_category_junk')->where('id',$j->id)->delete();
  },3);
  return redirect()->route($r->input('return_to')==='universal' ? 'ra.junk.index' : 'ra.category.manager', $r->input('return_to')==='universal' ? ['module'=>'categories'] : [])->with('message','Category restored.');
 }
 public function permanent(Request $r,int $id) {
  $shop=$this->shop($r,true);
  DB::transaction(function()use($shop,$id){
   $this->category($shop,$id);
   $junk=DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$id)->lockForUpdate()->first(); abort_unless($junk,404);
   $dependencies=[
    'subcategories'=>DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('parent_id',$id)->exists(),
    'products'=>DB::table('ra_catalog_product_details')->where('ra_shop_id',$shop)->where('category_id',$id)->exists(),
    'device models'=>DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('category_id',$id)->exists(),
    'sell valuations'=>DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('category_id',$id)->exists(),
    'repair catalogue services'=>DB::table('ra_catalog_repair_types')->where('ra_shop_id',$shop)->where('category_id',$id)->exists(),
    'counter repair services'=>DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('category_id',$id)->exists(),
   ];
   foreach($dependencies as $label=>$present)if($present)throw ValidationException::withMessages(['category'=>'Permanent deletion blocked: category is referenced by '.$label.'.']);
   // Fail closed if any other table with FK to categories references this row (including future schema additions).
   $refs=DB::select('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?',['ra_catalog_categories']);
   foreach($refs as $ref){
    if($ref->TABLE_NAME==='ra_category_junk')continue;
    $count=DB::table($ref->TABLE_NAME)->where($ref->COLUMN_NAME,$id)->exists();
    if($count)throw ValidationException::withMessages(['category'=>'Permanent deletion blocked: related '.$ref->TABLE_NAME.' records exist.']);
   }
   // Avoid deleting the image file itself: media cleanup can be handled separately after verification.
   DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type','category')->where('entity_id',$id)->delete();
   DB::table('ra_category_junk')->where('id',$junk->id)->delete();
   DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('id',$id)->delete();
  },3);
  return redirect()->route($r->input('return_to')==='universal' ? 'ra.junk.index' : 'ra.category.manager', $r->input('return_to')==='universal' ? ['module'=>'categories'] : [])->with('message','Unused category permanently deleted.');
 }
}
