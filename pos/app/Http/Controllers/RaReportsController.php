<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\RaShop;
use App\Models\RaBranch;

class RaReportsController extends Controller
{
    public function index(Request $request)
    {
        $user=$request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed() && in_array($user->ra_role,['owner','manager'],true),403);
        $shop=(int)$user->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status','approved')->exists(),403);
        $branches=RaBranch::where('ra_shop_id',$shop)->where('is_active',true);
        if($user->ra_role !== 'owner') $branches->whereHas('employees',function($q) use($user,$shop){$q->where('users.id',$user->id)->where('ra_branch_user.ra_shop_id',$shop);});
        $branches=$branches->orderBy('name')->get(['id','name']);
        $ids=$branches->pluck('id')->map(function($v){return (int)$v;})->all();
        if (!$ids) return view('ra.operations.reports', ['from'=>now()->startOfMonth()->toDateString(),'to'=>now()->toDateString(),'branches'=>$branches,'selected'=>0,'sales'=>collect(),'customers'=>collect(),'stocks'=>collect(),'credits'=>collect(),'net'=>['gross'=>0,'vat'=>0,'credit_gross'=>0,'credit_vat'=>0],'totals'=>['count'=>0,'gross'=>0,'vat'=>0,'customers'=>0],'empty'=>true]);
        $validated=$request->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d','branch'=>'nullable|integer|min:1','export'=>'nullable|in:sales,customers,inventory']);
        $from=$validated['from']??now()->startOfMonth()->toDateString();$to=$validated['to']??now()->toDateString();
        abort_if($from>$to || \Carbon\Carbon::parse($from)->diffInDays(\Carbon\Carbon::parse($to))>366,422,'Date range must be 366 days or less.');
        $chosen=(int)($validated['branch']??0);
        abort_if($chosen && !in_array($chosen,$ids,true),403,'Branch not assigned to this user.');
        $scope=$chosen?[$chosen]:$ids;
        $dateEnd=\Carbon\Carbon::parse($to)->addDay()->toDateString();
        $base=DB::table('ra_sales')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$scope)->where('status','completed')->where('created_at','>=',$from)->where('created_at','<',$dateEnd);
        $sales=(clone $base)->select('ra_branch_id')->selectRaw('COUNT(*) as sale_count, COALESCE(SUM(total_pence),0) as gross, COALESCE(SUM(vat_pence),0) as vat')->groupBy('ra_branch_id')->orderBy('ra_branch_id')->get();
        $totals=['count'=>(int)$sales->sum('sale_count'),'gross'=>(int)$sales->sum('gross'),'vat'=>(int)$sales->sum('vat'),'customers'=>0];
        $customers=DB::table('ra_sales as s')->join('ra_customers as c',function($join)use($shop){$join->on('c.id','=','s.ra_customer_id')->where('c.ra_shop_id','=',$shop);})->where('s.ra_shop_id',$shop)->whereIn('s.ra_branch_id',$scope)->where('s.status','completed')->where('s.created_at','>=',$from)->where('s.created_at','<',$dateEnd)->select('c.name')->selectRaw('COUNT(DISTINCT s.id) as orders, COALESCE(SUM(s.total_pence),0) as gross')->groupBy('c.id','c.name')->orderByDesc('gross')->limit(30)->get();
        $totals['customers']=$customers->count();
        // Credit notes are dated by issue time, not by the original sale date.
        // Keep the figures separate as well as providing a simple net figure.
        $credits=DB::table('ra_credit_notes as cn')
            ->join('ra_sales as original',function($j) use($shop){$j->on('original.id','=','cn.ra_sale_id')->where('original.ra_shop_id','=',$shop);})
            ->where('cn.ra_shop_id',$shop)->whereIn('cn.ra_branch_id',$scope)
            ->whereColumn('original.ra_branch_id','cn.ra_branch_id')
            ->where('cn.issued_at','>=',$from)->where('cn.issued_at','<',$dateEnd)
            ->select('cn.ra_branch_id')
            ->selectRaw('COUNT(*) as credit_count, COALESCE(SUM(cn.total_pence),0) as credit_gross, COALESCE(SUM(cn.vat_pence),0) as credit_vat')
            ->groupBy('cn.ra_branch_id')->get();
        // Account goods credits reduce invoice value when issued, even if the
        // original invoice was not fully paid. Actual refunds are not a second credit.
        $accountCredits=DB::table('ra_retail_account_credits as ac')
            ->join('ra_retail_payment_accounts as pa',function($j) use($shop){
                $j->on('pa.id','=','ac.ra_retail_payment_account_id')->where('pa.ra_shop_id','=',$shop)
                    ->on('pa.ra_sale_id','=','ac.ra_sale_id')->on('pa.ra_branch_id','=','ac.ra_branch_id');
            })
            ->join('ra_sales as original',function($j) use($shop){$j->on('original.id','=','ac.ra_sale_id')->where('original.ra_shop_id','=',$shop);})
            ->where('ac.ra_shop_id',$shop)->whereIn('ac.ra_branch_id',$scope)
            ->whereColumn('original.ra_branch_id','ac.ra_branch_id')->where('ac.status','issued')
            ->where('ac.issued_at','>=',$from)->where('ac.issued_at','<',$dateEnd)
            ->select('ac.ra_branch_id')
            ->selectRaw('COUNT(*) as credit_count, COALESCE(SUM(ac.total_pence),0) as credit_gross, COALESCE(SUM(ac.vat_pence),0) as credit_vat')
            ->groupBy('ac.ra_branch_id')->get();
        $credits=$credits->concat($accountCredits)->groupBy('ra_branch_id')->map(fn($rows,$branchId)=>(object)[
            'ra_branch_id'=>(int)$branchId,'credit_count'=>(int)$rows->sum('credit_count'),
            'credit_gross'=>(int)$rows->sum('credit_gross'),'credit_vat'=>(int)$rows->sum('credit_vat'),
        ])->values();
        $net=['gross'=>$totals['gross']-(int)$credits->sum('credit_gross'),
              'vat'=>$totals['vat']-(int)$credits->sum('credit_vat'),
              'credit_gross'=>(int)$credits->sum('credit_gross'),
              'credit_vat'=>(int)$credits->sum('credit_vat')];
        $inventory=DB::table('ra_stocks as s')
            ->join('ra_products as p',function($join) use($shop){$join->on('p.id','=','s.ra_product_id')->where('p.ra_shop_id','=',$shop);})
            ->where('s.ra_shop_id',$shop)->whereIn('s.ra_branch_id',$scope)
            ->select('s.ra_branch_id','p.name','p.sku','s.quantity','p.cost_pence')
            ->orderBy('s.ra_branch_id')->orderBy('p.name')->orderBy('p.id');
        if (!empty($validated['export'])) {
            $type=$validated['export'];
            $safe=function($v){
                $v=(string)$v;
                // Avoid spreadsheet formula injection in CSV viewers.
                if(preg_match('/^[\s]*[=+@\-]/u',$v)) $v="'".$v;
                return $v;
            };
            $branchMap=$branches->pluck('name','id')->all();
            $filename='repair-access-'.$type.'-'.$from.'-to-'.$to.'.csv';
            return response()->streamDownload(function() use($type,$sales,$customers,$inventory,$credits,$branchMap,$safe){
                $out=fopen('php://output','w');
                if($type==='sales') {
                    fputcsv($out,['Branch','Completed sales','Gross GBP','Recorded VAT GBP','Issued credits','Credit gross GBP','Credit VAT GBP','Net gross GBP','Net recorded VAT GBP']);
                    $creditByBranch=$credits->keyBy('ra_branch_id');
                    $saleByBranch=$sales->keyBy('ra_branch_id');
                    foreach(array_unique(array_merge($sales->pluck('ra_branch_id')->all(),$credits->pluck('ra_branch_id')->all())) as $branchId){
                        $a=$saleByBranch->get($branchId);$c=$creditByBranch->get($branchId);
                        $gross=(int)($a->gross??0);$vat=(int)($a->vat??0);
                        $cg=(int)($c->credit_gross??0);$cv=(int)($c->credit_vat??0);
                        fputcsv($out,[$safe($branchMap[$branchId]??('Branch '.$branchId)),(int)($a->sale_count??0),number_format($gross/100,2,'.',''),number_format($vat/100,2,'.',''),(int)($c->credit_count??0),number_format($cg/100,2,'.',''),number_format($cv/100,2,'.',''),number_format(($gross-$cg)/100,2,'.',''),number_format(($vat-$cv)/100,2,'.','')]);
                    }
                } elseif($type==='customers') {
                    fputcsv($out,['Customer','Completed sales','Gross GBP']);
                    foreach($customers as $c) fputcsv($out,[$safe($c->name),$c->orders,number_format($c->gross/100,2,'.','')]);
                } else {
                    fputcsv($out,['Branch','Product','SKU','Quantity','Stored unit cost GBP','Stock cost value GBP']);
                    foreach($inventory->cursor() as $st) fputcsv($out,[$safe($branchMap[$st->ra_branch_id]??('Branch '.$st->ra_branch_id)),$safe($st->name),$safe($st->sku),$st->quantity,number_format($st->cost_pence/100,2,'.',''),number_format(($st->quantity*$st->cost_pence)/100,2,'.','')]);
                }
                fclose($out);
            },$filename,['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
        }
        $stocks=$inventory->paginate(50)->withQueryString();
        return view('ra.operations.reports',compact('from','to','branches','chosen','sales','customers','stocks','totals','credits','net')+['selected'=>$chosen,'empty'=>false]);
    }
}
