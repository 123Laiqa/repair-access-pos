<?php
// R23 READ-ONLY production financial preflight. No INSERT/UPDATE/DELETE or refunds.
error_reporting(E_ALL);
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$errors=[];$warnings=[];$checks=[];
$tables=[
 'ra_sales'=>['id','ra_shop_id','ra_branch_id','status','paid_pence','payment_method'],
 'ra_sale_returns'=>['id','ra_shop_id','ra_branch_id','ra_sale_id','status'],
 'ra_sale_return_lines'=>['id','ra_sale_return_id','ra_sale_line_id','quantity','amount_pence','vat_pence'],
 'ra_sale_refunds'=>['id','ra_shop_id','ra_branch_id','ra_sale_id','ra_sale_return_id','amount_pence','method','status','idempotency_key','completed_at','completed_by','settlement_reference','settlement_evidence'],
 'ra_credit_notes'=>['id','ra_sale_refund_id','ra_sale_return_id','total_pence','vat_pence'],
 'ra_return_inspections'=>['id','ra_sale_return_line_id','disposition'],
 'ra_return_condition_checks'=>['ra_sale_return_line_id','condition'],
 'ra_cash_sessions'=>['id','ra_shop_id','ra_branch_id','status','opening_pence','expected_pence','counted_pence','variance_pence','opened_at','closed_at'],
 'ra_stock_movements'=>['id','ra_shop_id','ra_branch_id','ra_product_id','quantity_change'],
 'ra_stocks'=>['id','ra_shop_id','ra_branch_id','ra_product_id','quantity'],
 'ra_serial_units'=>['id','ra_shop_id','ra_branch_id','ra_sale_id','status'],
 'ra_sale_voids'=>['id','ra_sale_id','status'],
 'ra_audit_logs'=>['actor_id','ra_shop_id','action','details']
];
try {
 foreach($tables as $table=>$columns){
  if(!Schema::hasTable($table)){$errors[]='Missing table: '.$table;continue;}
  foreach($columns as $column){if(!Schema::hasColumn($table,$column))$errors[]='Missing column: '.$table.'.'.$column;}
 }
 if(!$errors){
  $dup=DB::table('ra_sale_refunds')->select('ra_shop_id','idempotency_key')->selectRaw('COUNT(*) as c')->whereNotNull('idempotency_key')->groupBy('ra_shop_id','idempotency_key')->havingRaw('COUNT(*) > 1')->limit(1)->exists();
  if($dup)$errors[]='Duplicate refund idempotency keys exist';
  $dupCredits=DB::table('ra_credit_notes')->select('ra_sale_refund_id')->selectRaw('COUNT(*) as c')->whereNotNull('ra_sale_refund_id')->groupBy('ra_sale_refund_id')->havingRaw('COUNT(*) > 1')->limit(1)->exists();
  if($dupCredits)$errors[]='Duplicate credit notes for one refund exist';
  $dupInspection=DB::table('ra_return_inspections')->select('ra_sale_return_line_id')->selectRaw('COUNT(*) as c')->groupBy('ra_sale_return_line_id')->havingRaw('COUNT(*) > 1')->limit(1)->exists();
  if($dupInspection)$errors[]='Duplicate return inspections exist';
  $open=DB::table('ra_cash_sessions')->where('status','open')->count();
  $checks[]='Open cash sessions: '.$open;
  $checks[]='Pending refunds: '.DB::table('ra_sale_refunds')->where('status','pending')->count();
  $checks[]='Completed refunds: '.DB::table('ra_sale_refunds')->where('status','completed')->count();
  $checks[]='Approved returns: '.DB::table('ra_sale_returns')->where('status','approved')->count();
  $indexes=DB::select('SHOW INDEX FROM ra_sale_refunds');
  $unique=false;
  foreach($indexes as $i){if((int)$i->Non_unique===0 && $i->Column_name==='idempotency_key')$unique=true;}
  if(!$unique)$warnings[]='Refund idempotency key has no single-column UNIQUE index (composite index may exist).';
 }
} catch(Throwable $e){$errors[]='Database preflight failed: '.$e->getMessage();}
foreach($checks as $line)echo 'INFO: '.$line.PHP_EOL;
foreach($warnings as $line)echo 'WARN: '.$line.PHP_EOL;
foreach($errors as $line)echo 'FAIL: '.$line.PHP_EOL;
if($errors){echo 'RESULT: BLOCKED; financial actions stay locked'.PHP_EOL;exit(2);}
echo 'RESULT: READ-ONLY PREFLIGHT PASS; live transaction testing still required'.PHP_EOL;
