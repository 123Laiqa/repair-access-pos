<?php
declare(strict_types=1);
use App\Services\StorefrontRequests as Store;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function respond(int $code,array $data): never { http_response_code($code);echo json_encode($data,JSON_INVALID_UTF8_SUBSTITUTE);exit; }
if ($_SERVER['REQUEST_METHOD']!=='POST') {header('Allow: POST');respond(405,['error'=>'Use the shop form.']);}
$host=strtolower((string)($_SERVER['HTTP_HOST']??''));
if ($host==='' || ($_SERVER['HTTP_ORIGIN']??'')!=='https://'.$host || !str_starts_with($_SERVER['CONTENT_TYPE']??'','application/json')) respond(403,['error'=>'Use the shop form.']);
try {
    require '/home/phonelabs/repair-access/vendor/autoload.php';
    $app=require '/home/phonelabs/repair-access/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if(!\App\Support\StorefrontTenant::resolveHost($host)) respond(404,['error'=>'This website is not set up yet.']);
    $limit='storefront-ip:'.hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');
    if(RateLimiter::tooManyAttempts($limit,45)) respond(429,['error'=>'Too many requests. Please try again in a minute.']);
    RateLimiter::hit($limit,60);
    $raw=file_get_contents('php://input',false,null,0,16385);
    if(strlen($raw)>16384) respond(413,['error'=>'Request too large.']);
    $data=json_decode($raw,true);
    if(!is_array($data)) respond(422,['error'=>'Please check the form.']);
    if(($data['action']??null)==='newsletter_subscribe') respond(200,['message'=>\App\Services\RaNewsletter::subscribe(Store::shop(),$data['email']??null,$data['consent']??null,(string)($data['source']??'website_footer'),$_SERVER['REMOTE_ADDR']??null)]);
    if(($data['action']??null)==='status') {
        $ref=$data['ref']??'';$email=$data['email']??'';
        if(!is_string($ref)||!is_string($email)||strlen($email)>200||strlen($ref)>32) respond(422,['error'=>'Check the reference and email.']);
        $r=Store::table()->where('ra_shop_id',Store::shop())->where('reference',strtoupper(trim($ref)))->where('customer_email',strtolower(trim($email)))->first();
        if(!$r) respond(404,['error'=>'No matching reference and email.']);
        $state=$r->kind==='repair'?DB::table('ra_public_repair_requests')->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('reference',$r->reference)->value('status'):$r->status;
        respond(200,['status'=>$state,'ref'=>$r->reference]);
    }
    respond(200,Store::submit($data));
} catch(ValidationException $e){respond(422,['error'=>collect($e->errors())->flatten()->first()]);}
catch(Throwable $e){error_log('Storefront request failed: '.get_class($e).' at '.$e->getLine());respond(503,['error'=>'Temporarily unavailable. Retry with the same details.']);}
