<?php
declare(strict_types=1);
$root=dirname(__DIR__,2).'/pos';
foreach (['RaQuickModels','RaLocalPostcodeLookup','RaCollectionRollout'] as $class) require "$root/app/Services/$class.php";
require __DIR__.'/testweb-preflight.php';
$count=0;
function check(bool $condition,string $label): void {global $count; if(!$condition) throw new RuntimeException($label); $count++;}
function rejects(array $s,string $code): void {try {twValidate($s);}catch(RuntimeException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException("accepted $code");}
$s=['postcode_enabled'=>true,'local_shops'=>\App\Services\RaLocalPostcodeLookup::TESTWEB_BATCH,'phonelabs'=>true,'full_name'=>true,'all_testwebs'=>true,'targets'=>'testweb.phonelabs.co.uk=3:4','checkout_sites'=>[],'extra_sites'=>'testweb.phonefixripon.co.uk=50:56','shops'=>'3,50'];
$r=twValidate($s); check($r['status']==='ok','valid');check($r['RA_POSTCODE_LOCAL_SHOPS']===$s['local_shops'],'preserved');check($r['RA_TESTWEB_EXTRA_SITES']['approved']===['testweb.phonefixripon.co.uk'=>[50,56]],'approved extra');check($r['RA_BOOKING_RETRY_SHOPS']['value']==='3,50','retry preserved');
foreach (['3','0',''] as $v) check(twValidate(array_replace($s,['local_shops'=>$v]))['RA_POSTCODE_LOCAL_SHOPS']===$v,'off/pilot');
foreach (['3,20','all','3,19,19','3,19,999','03'] as $v) rejects(array_replace($s,['local_shops'=>$v]),'postcode-profile');
foreach (['','off'] as $v) check(twValidate(array_replace($s,['extra_sites'=>$v]))['RA_TESTWEB_EXTRA_SITES']['disabled_literal']===$v,'extra disabled');
foreach (['example.org=50:56','testweb.phonefixripon.co.uk=3:4','testweb.phonefixripon.co.uk=50:56,testweb.phonefixripon.co.uk=50:56','bad','testweb.phonelabs.co.uk=50:56'] as $v) rejects(array_replace($s,['extra_sites'=>$v]),'extra-profile');
$u=twValidate(array_replace($s,['extra_sites'=>'testweb.example.org=51:61']));
check($u['status']==='blocked-unlisted-profile'&&$u['RA_TESTWEB_EXTRA_SITES']['unlisted_count']===1,'unknown blocked');check(!str_contains(json_encode($u),'example.org'),'unknown redacted');
$u=twValidate(array_replace($s,['extra_sites'=>'testweb.phonefixripon.co.uk=50:57']));check($u['status']==='blocked-unlisted-profile'&&$u['RA_TESTWEB_EXTRA_SITES']['approved']===[],'wrong branch blocked');
$r1=twValidate(array_replace($s,['extra_sites'=>'testweb.phonefixripon.co.uk=50:56,testweb.example.org=51:61']));
$r2=twValidate(array_replace($s,['extra_sites'=>'testweb.example.org=51:61,testweb.phonefixripon.co.uk=50:56']));check($r1['RA_TESTWEB_EXTRA_SITES']['sha256']===$r2['RA_TESTWEB_EXTRA_SITES']['sha256'],'stable digest');
foreach (['0','all'] as $v) check(twValidate(array_replace($s,['shops'=>$v]))['RA_BOOKING_RETRY_SHOPS']['value']===$v,'retry sentinel');
foreach (['3,3','3,0','03','3,foo',''] as $v) rejects(array_replace($s,['shops'=>$v]),'retry-profile');
$u=twValidate(array_replace($s,['shops'=>'3,999']));check($u['status']==='blocked-unlisted-profile'&&$u['RA_BOOKING_RETRY_SHOPS']['value']===null,'unknown retry');
rejects(array_replace($s,['targets'=>'testweb.phonelabs.co.uk=3:9']),'target-profile');
rejects(array_replace($s,['checkout_sites'=>['testweb.phonelabs.co.uk'=>[3,4]]]),'checkout-profile');
rejects(array_replace($s,['checkout_sites'=>['testweb.hexhalifax.co.uk'=>[20,24]]]),'checkout-profile');
$working=array_diff_key(\App\Services\RaQuickModels::VERIFIED,array_flip(['testweb.phonelabs.co.uk','testweb.houseofrepairs.co.uk','testweb.houseofrepairs.uk','testweb.mobileboothsheffield.co.uk']));
$mobile=['testweb.mobileboothsheffield.co.uk'=>[27,31]];
foreach ([$mobile,$working,$mobile+$working] as $v) check(twValidate(array_replace($s,['checkout_sites'=>$v]))['profile']['checkout']===$v,'native switch shape');
check(twValidate($s)['profile']['signed_request_verified']===false,'not actual request proof');
echo "$count synthetic assertions passed\n";
