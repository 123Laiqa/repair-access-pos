<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W119: Owner-scoped financial VOID readiness, entirely read-only. No approval, no settlement, no mutation. */
final class RaW119VoidPreflightController extends Controller
{
    private function money($pence): string { return '£' . number_format(((int)$pence) / 100, 2); }

    public function show(Request $r, int $id)
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active'
            && !$u->trashed() && $u->ra_shop_id, 403);
        $shop = (int)$u->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status','approved')->exists(), 403);
        $required = ['ra_sales','ra_branches','ra_sale_lines','ra_sale_voids','ra_sale_returns',
            'ra_sale_refunds','ra_stocks','ra_serial_units','ra_stock_movements','ra_payments'];
        foreach ($required as $table) abort_unless(Schema::hasTable($table),503,'Financial preflight schema missing.');
        $sale = DB::table('ra_sales')->where('id',$id)->where('ra_shop_id',$shop)->first();
        abort_unless($sale,404);
        abort_unless(DB::table('ra_branches')->where('id',$sale->ra_branch_id)->where('ra_shop_id',$shop)->exists(),403);
        $blocks=[];$warnings=[];$checks=[];
        $check=function(string $label,bool $ok,string $detail,bool $critical=true) use (&$checks,&$blocks,&$warnings) {
            $checks[]=compact('label','ok','detail','critical');
            if (!$ok) { if($critical) $blocks[]=$label.': '.$detail; else $warnings[]=$label.': '.$detail; }
        };
        $check('Sale status', $sale->status === 'completed','Must be completed (currently '. $sale->status .')');
        $lines=DB::table('ra_sale_lines')->where('ra_sale_id',$id)->orderBy('id')->get();
        $check('Sale lines',$lines->isNotEmpty(),'Must have at least one sale line.');
        $returnCount=(int)DB::table('ra_sale_returns')->where('ra_shop_id',$shop)->where('ra_sale_id',$id)->count();
        $refundCount=(int)DB::table('ra_sale_refunds')->where('ra_shop_id',$shop)->where('ra_sale_id',$id)->count();
        $check('Return history',$returnCount===0,$returnCount.' linked returns (any status blocks automatic reversal)');
        $check('Refund history',$refundCount===0,$refundCount.' linked refunds (any status blocks automatic reversal)');
        $void=DB::table('ra_sale_voids')->where('ra_shop_id',$shop)->where('ra_sale_id',$id)->first();
        $check('VOID request', $void && $void->status === 'pending', $void?'Current request status: '.$void->status:'Owner must create a separate pending VOID request first.');
        $gross=(int)$lines->sum('line_pence');$vat=(int)$lines->sum('vat_pence');
        $check('Sale arithmetic',$gross === (int)$sale->subtotal_pence+(int)$sale->vat_pence,
            'Line gross '.$this->money($gross).' vs subtotal + VAT '.$this->money((int)$sale->subtotal_pence+(int)$sale->vat_pence));
        $check('VAT consistency',$vat === (int)$sale->vat_pence,
            'Line VAT '.$this->money($vat).' vs sale VAT '.$this->money($sale->vat_pence));
        $check('Sale amount consistency',(int)$sale->total_pence === (int)$sale->subtotal_pence+(int)$sale->vat_pence,
            'Sale total '.$this->money($sale->total_pence).' vs subtotal + VAT '.$this->money((int)$sale->subtotal_pence+(int)$sale->vat_pence));
        $payments=DB::table('ra_payments')->where('ra_sale_id',$id)->get();
        $paymentSum=(int)$payments->sum('amount_pence');
        $check('Recorded payments',$payments->isNotEmpty() && $paymentSum === (int)$sale->paid_pence,
            'Recorded '.$this->money($paymentSum).' vs paid '.$this->money($sale->paid_pence));
        $methods=$payments->pluck('method')->unique()->values()->implode(', ');
        $check('Tender settlement review',false,'Recorded methods: '.($methods?:'none').'. Cash/card/bank repayment or settlement has NOT been verified; automatic reversal forbidden.');
        $expected=[];$serials=[];
        foreach($lines as $line) {
            $pid=(int)$line->ra_product_id;$qty=(int)$line->quantity;
            $check('Line #'.$line->id.' quantity',$pid>0 && $qty>0,'Positive product and quantity required.');
            $expected[$pid]=($expected[$pid]??0)+$qty;
            if($line->ra_serial_unit_id) {
                $serial=DB::table('ra_serial_units')->where('id',$line->ra_serial_unit_id)
                    ->where('ra_shop_id',$shop)->where('ra_branch_id',$sale->ra_branch_id)->where('ra_product_id',$pid)->first();
                $ok=$serial && $serial->status==='sold' && (int)$serial->ra_sale_id===$id && $qty===1;
                $check('Serialized line #'.$line->id,(bool)$ok,$ok?'Sold state and sale link match':'Serial missing, sold status/sale link wrong, or quantity not 1.');
                $serials[]=['line_id'=>$line->id,'serial_id'=>$line->ra_serial_unit_id,'match'=>(bool)$ok];
            }
        }
        foreach ($expected as $pid=>$qty) {
            $stock=DB::table('ra_stocks')->where('ra_shop_id',$shop)->where('ra_branch_id',$sale->ra_branch_id)->where('ra_product_id',$pid)->first();
            $check('Stock row product #'.$pid,(bool)$stock,'Existing branch stock record required.');
            $saleQty=(int)DB::table('ra_stock_movements')->where('ra_shop_id',$shop)->where('ra_branch_id',$sale->ra_branch_id)->where('ra_product_id',$pid)->where('ra_sale_id',$id)->where('reason','sale')->sum('quantity_change');
            $check('Sale stock ledger #'.$pid,$saleQty===-$qty,'Expected -'.$qty.', observed '.$saleQty);
            $reversed=DB::table('ra_stock_movements')->where('ra_shop_id',$shop)->where('ra_branch_id',$sale->ra_branch_id)->where('ra_product_id',$pid)->where('ra_sale_id',$id)->whereIn('reason',['sale_void','void','sale_reversal'])->exists();
            $check('No stock reversal #'.$pid,!$reversed,$reversed?'Prior reversal movement detected':'No prior reversal detected');
        }
        $optional=[
            ['ra_credit_notes','ra_sale_id','Credit notes'],
            ['ra_margin_sale_postings','ra_sale_id','Margin scheme postings'],
            ['ra_repair_sale_links','ra_sale_id','Linked repair receipts'],
        ];
        foreach($optional as [$table,$column,$label]) {
            if(!Schema::hasTable($table)) { $check($label,false,'Optional evidence table absent: manual review needed.');continue; }
            if(!Schema::hasColumn($table,$column)) { $check($label,false,'Linked column not available: manual review needed.');continue; }
            $n=(int)DB::table($table)->where($column,$id)->count();
            $check($label,$n===0,$n.' linked records; do not auto-reverse linked documents.');
        }
        if(Schema::hasTable('ra_cash_sessions')) {
            $closed=DB::table('ra_cash_sessions')->where('ra_shop_id',$shop)->where('ra_branch_id',$sale->ra_branch_id)
                ->where('opened_at','<=',$sale->created_at)
                ->where(function($q)use($sale){$q->whereNull('closed_at')->orWhere('closed_at','>=',$sale->created_at);})
                ->where('status','closed')->exists();
            $check('Historical cash close',!$closed,$closed?'Closed till includes sale time; accounting adjustment required.':'No matching closed till detected.');
        }else $check('Historical cash close',false,'Cash session table missing.');
        return response()->view('ra.financial.w119-void-preflight',[
            'sale'=>$sale,'checks'=>$checks,'blocks'=>$blocks,'warnings'=>$warnings,'void'=>$void,
            'paymentMethods'=>$methods,'recordedPaid'=>$paymentSum,'lineCount'=>$lines->count(),
            'readOnly'=>true,
        ])->header('Cache-Control','no-store, private');
    }
}
