<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
class RaW122ShopApiController extends Controller {
 public function branches(Request $request) {
  $ipKey='ra_w122_ip:'.hash('sha256',(string)$request->ip());
  if (RateLimiter::tooManyAttempts($ipKey,120)) return $this->error('Rate limit exceeded',429);
  RateLimiter::hit($ipKey,60);
  if(!Schema::hasTable('ra_api_clients')) return $this->error('API unavailable',503);
  $bearer=$request->bearerToken();
  if(!is_string($bearer) || !preg_match('/^ra122_[A-Za-z0-9_-]{48}$/D',$bearer)) return $this->error('Unauthorized',401);
  $hash=hash('sha256',$bearer);
  $client=DB::table('ra_api_clients')->where('token_hash',$hash)->whereNull('revoked_at')->first();
  if(!$client || $client->scope!=='branches:read') return $this->error('Unauthorized',401);
  $clientKey='ra_w122_client:'.$client->id;
  if(RateLimiter::tooManyAttempts($clientKey,60))return $this->error('Rate limit exceeded',429);
  RateLimiter::hit($clientKey,60);
  $approved=DB::table('ra_shops')->where('id',$client->ra_shop_id)->where('status','approved')->exists();
  if(!$approved) return $this->error('Forbidden',403);
  $branches=\App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id',$client->ra_shop_id))
   ->where('is_active',1)->whereNull('deleted_at')
   ->when($client->ra_branch_id!==null,fn($q)=>$q->where('id',$client->ra_branch_id))
   ->orderBy('name')->get(['id','name','city','postcode'])->map(fn($r)=>[
    'id'=>(int)$r->id,'name'=>(string)$r->name,'city'=>$r->city,'postcode'=>$r->postcode
   ])->all();
  // Security: do not reveal customer/stock/staff fields, raw token, or private identifiers.
  // last_used_at is intentionally not written by this GET endpoint.
  return response()->json(['data'=>$branches,'meta'=>['count'=>count($branches),'scope'=>'branches:read']])
   ->header('Cache-Control','no-store, private')->header('X-Content-Type-Options','nosniff');
 }
 private function error(string $message,int $status) {
  return response()->json(['error'=>$message],$status)->header('Cache-Control','no-store, private');
 }
}
