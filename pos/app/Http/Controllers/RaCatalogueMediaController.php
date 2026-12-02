<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class RaCatalogueMediaController extends Controller {
 private const TABLES=['type'=>'ra_device_types','brand'=>'ra_device_brands','model'=>'ra_catalog_devices','category'=>'ra_catalog_categories'];
 private function shop(Request $r):int {
  $u=$r->user();abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id && in_array($u->ra_role,['owner','manager'],true),403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function record(string $kind,int $shop,int $id):void {
  abort_unless(isset(self::TABLES[$kind]),404);
  abort_unless(DB::table(self::TABLES[$kind])->where('ra_shop_id',$shop)->where('id',$id)->exists(),404);
 }
 public static function storeOptional(Request $r,int $shop,string $kind,int $id):void {
  if(!$r->hasFile('image'))return;
  $file=$r->file('image');
  $path=$file->store("repair-access/catalogue/{$shop}/{$kind}",'public');
  if(!$path)throw ValidationException::withMessages(['image'=>'Unable to save uploaded image.']);
  try {
   $old=DB::transaction(function()use($shop,$kind,$id,$path){
    $q=DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type',$kind)->where('entity_id',$id);
    $prev=(clone $q)->lockForUpdate()->first();
    if($prev)$q->update(['path'=>$path,'updated_at'=>now()]);
    else DB::table('ra_catalog_media')->insert(['ra_shop_id'=>$shop,'entity_type'=>$kind,'entity_id'=>$id,'path'=>$path,'created_at'=>now(),'updated_at'=>now()]);
    return $prev?->path;
   });
  } catch(\Throwable $e){Storage::disk('public')->delete($path);throw $e;}
  if($old && $old!==$path && str_starts_with($old,"repair-access/catalogue/{$shop}/"))Storage::disk('public')->delete($old);
 }
 public function show(Request $r,string $kind,int $id){
  $shop=$this->shop($r);$this->record($kind,$shop,$id);
  $row=DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type',$kind)->where('entity_id',$id)->first();
  abort_unless($row && str_starts_with($row->path,"repair-access/catalogue/{$shop}/{$kind}/"),404);
  $disk=Storage::disk('public');abort_unless($disk->exists($row->path),404);
  return response()->file($disk->path($row->path),['Cache-Control'=>'private, max-age=300','X-Content-Type-Options'=>'nosniff']);
 }
 public function categories(Request $r){
  $shop=$this->shop($r);
  $categories=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->orderBy('channel')->orderBy('name')->get();
  $media=DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type','category')->get()->keyBy('entity_id');
  return view('ra.catalog.category_images',compact('categories','media'));
 }
 public function save(Request $r,string $kind,int $id) {
  $shop=$this->shop($r);$this->record($kind,$shop,$id);
  $d=$r->validate(['image'=>'required|file|mimes:jpg,jpeg,png,webp|max:3072','alt_text'=>'nullable|string|max:180']);
  // One image per entity; keep previous image until the replacement is fully committed.
  $disk=Storage::disk('public');
  $path=$r->file('image')->store("repair-access/catalogue/{$shop}/{$kind}",'public');
  if(!$path)throw ValidationException::withMessages(['image'=>'Unable to store image.']);
  try {
   $old=DB::transaction(function()use($shop,$kind,$id,$path,$d){
    $query=DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type',$kind)->where('entity_id',$id);
    $existing=(clone $query)->lockForUpdate()->first();
    if($existing){$query->update(['path'=>$path,'alt_text'=>$d['alt_text']??null,'updated_at'=>now()]);}
    else DB::table('ra_catalog_media')->insert(['ra_shop_id'=>$shop,'entity_type'=>$kind,'entity_id'=>$id,'path'=>$path,'alt_text'=>$d['alt_text']??null,'created_at'=>now(),'updated_at'=>now()]);
    return $existing?->path;
   });
  } catch(\Throwable $e){$disk->delete($path);throw $e;}
  if($old && $old!==$path && str_starts_with($old,"repair-access/catalogue/{$shop}/"))$disk->delete($old);
  return back()->with('message','Image updated.');
 }
 public function remove(Request $r,string $kind,int $id){
  $shop=$this->shop($r);$this->record($kind,$shop,$id);
  $row=DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type',$kind)->where('entity_id',$id)->first();
  if($row){DB::table('ra_catalog_media')->where('id',$row->id)->where('ra_shop_id',$shop)->delete();
   if(str_starts_with($row->path,"repair-access/catalogue/{$shop}/"))Storage::disk('public')->delete($row->path);
  }
  return back()->with('message','Image removed.');
 }
}
