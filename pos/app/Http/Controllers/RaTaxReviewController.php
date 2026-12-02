<?php
namespace App\Http\Controllers;
use App\Models\{RaShop,RaBranch};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class RaTaxReviewController extends Controller {
 public function index(Request $r) {
  $u=$r->user(); abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true),403);
  $shop=(int)$u->ra_shop_id; abort_unless(RaShop::whereKey($shop)->where('status','approved')->exists(),403);
  $b=RaBranch::where('ra_shop_id',$shop)->where('is_active',true);
  if($u->ra_role!=='owner') $b->whereHas('employees',fn($q)=>$q->where('users.id',$u->id)->where('ra_branch_user.ra_shop_id',$shop));
  $branches=$b->get(); $ids=$branches->pluck('id')->all();
  $start=$r->query('from',now()->startOfMonth()->toDateString()); $end=$r->query('to',now()->toDateString());
  validator(['from'=>$start,'to'=>$end],['from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from'])->validate();
  $sales=DB::table('ra_sales')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)->whereBetween('created_at',[$start.' 00:00:00',$end.' 23:59:59'])->where('status','completed')->selectRaw('COUNT(*) as sale_count,COALESCE(SUM(total_pence),0) as gross,COALESCE(SUM(vat_pence),0) as vat,COALESCE(SUM(subtotal_pence),0) as net')->first();
  $lines=DB::table('ra_sale_lines as l')->join('ra_sales as s','s.id','=','l.ra_sale_id')->where('s.ra_shop_id',$shop)->whereIn('s.ra_branch_id',$ids)->whereBetween('s.created_at',[$start.' 00:00:00',$end.' 23:59:59'])->where('s.status','completed')->leftJoin('ra_margin_sale_postings as mp','mp.ra_sale_line_id','=','l.id')->whereNull('mp.id')->groupBy('l.vat_bps')->orderBy('l.vat_bps')->selectRaw('l.vat_bps,COUNT(*) as line_count,COALESCE(SUM(l.line_pence),0) as gross,COALESCE(SUM(l.vat_pence),0) as vat')->get();
  $marginSales=DB::table('ra_margin_sale_postings as mp')->join('ra_sales as s','s.id','=','mp.ra_sale_id')
      ->where('mp.ra_shop_id',$shop)->whereIn('mp.ra_branch_id',$ids)
      ->where('s.ra_shop_id',$shop)->whereColumn('s.ra_branch_id','mp.ra_branch_id')
      ->whereBetween('s.created_at',[$start.' 00:00:00',$end.' 23:59:59'])
      ->where('s.status','completed')->selectRaw('COUNT(*) AS items, COALESCE(SUM(mp.sale_pence),0) AS gross, COALESCE(SUM(mp.margin_pence),0) AS margin, COALESCE(SUM(mp.vat_pence),0) AS vat')->first();
  $credits=DB::table('ra_credit_notes as cn')->join('ra_sales as s','s.id','=','cn.ra_sale_id')
      ->where('cn.ra_shop_id',$shop)->whereIn('cn.ra_branch_id',$ids)
      ->where('s.ra_shop_id',$shop)->whereColumn('s.ra_branch_id','cn.ra_branch_id')
      ->whereBetween('cn.issued_at',[$start.' 00:00:00',$end.' 23:59:59'])
      ->selectRaw('COUNT(*) as note_count,COALESCE(SUM(cn.total_pence),0) as gross,COALESCE(SUM(cn.vat_pence),0) as vat')->first();
  $accountCredits=DB::table('ra_retail_account_credits as ac')
      ->join('ra_retail_payment_accounts as pa',function($j) use($shop){
          $j->on('pa.id','=','ac.ra_retail_payment_account_id')->where('pa.ra_shop_id','=',$shop)
              ->on('pa.ra_sale_id','=','ac.ra_sale_id')->on('pa.ra_branch_id','=','ac.ra_branch_id');
      })->join('ra_sales as s','s.id','=','ac.ra_sale_id')
      ->where('ac.ra_shop_id',$shop)->whereIn('ac.ra_branch_id',$ids)->where('ac.status','issued')
      ->where('s.ra_shop_id',$shop)->whereColumn('s.ra_branch_id','ac.ra_branch_id')
      ->whereBetween('ac.issued_at',[$start.' 00:00:00',$end.' 23:59:59'])
      ->selectRaw('COUNT(*) as note_count,COALESCE(SUM(ac.total_pence),0) as gross,COALESCE(SUM(ac.vat_pence),0) as vat')->first();
  foreach(['note_count','gross','vat'] as $key) $credits->$key=(int)$credits->$key+(int)$accountCredits->$key;
  $anomalies=DB::table('ra_sales')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)->whereBetween('created_at',[$start.' 00:00:00',$end.' 23:59:59'])->whereRaw('total_pence <> subtotal_pence + vat_pence')->count();
  return view('ra.operations.tax_review',compact('sales','lines','credits','anomalies','start','end','branches','marginSales'));
 }
}
