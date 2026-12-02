<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class RaRepairTypeNameController extends Controller {
 public function store(Request $r) {
  $u=$r->user();abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id && in_array($u->ra_role,['owner','manager'],true),403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  $d=$r->validate(['name'=>'required|string|max:160']);$name=trim($d['name']);
  if($name==='' || DB::table('ra_repair_type_names')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists())throw ValidationException::withMessages(['name'=>'This repair type name already exists.']);
  DB::table('ra_repair_type_names')->insert(['name'=>$name,'created_by'=>$u->id,'created_at'=>now(),'updated_at'=>now()]);
  return redirect()->route('ra.catalog2.repairs')->with('message','Repair type name created. Choose a model and enter its price separately.');
 }
}
