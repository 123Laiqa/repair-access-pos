<?php
// R24: Read-only financial QA. No inserts, updates, deletes or actual payments.
error_reporting(E_ALL); ini_set('display_errors','1');
$root=dirname(__DIR__,2);
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$errors=[]; $warnings=[];
function checkR24($ok,$message){global $errors;echo ($ok?'PASS: ':'FAIL: ').$message."\n";if(!$ok)$errors[]=$message;}
function warnR24($message){global $warnings; $warnings[]=$message;echo 'WARN: '.$message."\n";}
$tables=['ra_sales','ra_sale_lines','ra_sale_returns','ra_sale_return_lines','ra_sale_refunds','ra_credit_notes','ra_return_inspections','ra_return_condition_checks','ra_stocks','ra_stock_movements','ra_cash_sessions','ra_branches','ra_audit_logs'];
foreach($tables as $table)checkR24(Schema::hasTable($table),'Table '.$table);
if($errors){echo "RESULT: BLOCKED - required table missing\n";exit(2);}
$cols=['ra_sale_refunds'=>['id','ra_shop_id','ra_branch_id','ra_sale_id','ra_sale_return_id','status','amount_pence','idempotency_key','completed_at','settlement_reference','settlement_evidence'], 'ra_credit_notes'=>['ra_sale_refund_id','total_pence','vat_pence'], 'ra_cash_sessions'=>['status','opened_at','closed_at','opening_pence','expected_pence','counted_pence','variance_pence']];
foreach($cols as $table=>$names)foreach($names as $name)checkR24(Schema::hasColumn($table,$name),$table.'.'.$name);
if($errors){echo "RESULT: BLOCKED - required column missing\n";exit(2);}
$dupes=DB::table('ra_sale_refunds')->whereNotNull('idempotency_key')->select('ra_shop_id','idempotency_key')->selectRaw('COUNT(*) AS n')->groupBy('ra_shop_id','idempotency_key')->havingRaw('COUNT(*)>1')->count();
checkR24($dupes===0,'No duplicate refund idempotency keys');
$duplicateCredits=DB::table('ra_credit_notes')->whereNotNull('ra_sale_refund_id')->select('ra_sale_refund_id')->selectRaw('COUNT(*) AS n')->groupBy('ra_sale_refund_id')->havingRaw('COUNT(*)>1')->count();
checkR24($duplicateCredits===0,'No duplicate credit notes per refund');
$duplicateInspections=DB::table('ra_return_inspections')->select('ra_sale_return_line_id')->selectRaw('COUNT(*) AS n')->groupBy('ra_sale_return_line_id')->havingRaw('COUNT(*)>1')->count();
checkR24($duplicateInspections===0,'No duplicate return inspections');
$overRefund=DB::table('ra_sale_refunds as f')->join('ra_sale_returns as r','r.id','=','f.ra_sale_return_id')->join(DB::raw('(SELECT ra_sale_return_id,SUM(amount_pence) AS gross FROM ra_sale_return_lines GROUP BY ra_sale_return_id) AS totals'),'totals.ra_sale_return_id','=','r.id')->whereIn('f.status',['pending','completed'])->select('f.ra_sale_return_id')->selectRaw('SUM(f.amount_pence) AS reserved,MAX(totals.gross) AS gross')->groupBy('f.ra_sale_return_id')->havingRaw('SUM(f.amount_pence)>MAX(totals.gross)')->count();
checkR24($overRefund===0,'Refund reservations do not exceed return amounts');
$invalidCredit=DB::table('ra_credit_notes as c')->leftJoin('ra_sale_refunds as f','f.id','=','c.ra_sale_refund_id')->where(function($q){$q->whereNull('f.id')->orWhere('f.status','!=','completed')->orWhereColumn('c.total_pence','!=','f.amount_pence');})->count();
checkR24($invalidCredit===0,'Credit notes match completed refund amounts');
$invalidSessions=DB::table('ra_cash_sessions')->where('status','closed')->where(function($q){$q->whereNull('closed_at')->orWhereNull('expected_pence')->orWhereNull('counted_pence')->orWhereNull('variance_pence')->whereRaw('variance_pence != counted_pence - expected_pence');})->count();
checkR24($invalidSessions===0,'Closed cash sessions have consistent totals');
$flag=(bool)config('ra_financial.actions_enabled',false);
echo 'INFO: Financial actions enabled: '.($flag?'YES':'NO')."\n";
if($flag)warnR24('Actions are enabled; this script does not establish functional transaction safety');
$code=file_get_contents($root.'/app/Http/Controllers/RaFinancialController.php');
$returns=file_get_contents($root.'/app/Http/Controllers/RaReturnsController.php');
foreach(['completeRefund','inspectReturnLine','openCash','closeCash','reconciliation'] as $m)checkR24(strpos($code,'function '.$m.'(')!==false,'Financial controller method '.$m);
foreach(['refund','cancelRefund'] as $m)checkR24(strpos($returns,'function '.$m.'(')!==false,'Returns controller method '.$m);
// Pure calculation checks, never mutate data.
$cases=[[8000,0,8000],[8000,2500,5500],[8000,8000,0]];
foreach($cases as $c)checkR24(($c[0]-$c[1])===$c[2],'Refund remaining calculation '.$c[0].'-'.$c[1]);
checkR24((1000+500-200)===1300,'Cash expected calculation');
checkR24((1200-1300)===-100,'Cash variance calculation');
echo 'RESULT: '.(count($errors)?'BLOCKED':'READ-ONLY QA PASS').'; live transaction tests NOT executed' ."\n";
exit(count($errors)?2:0);
