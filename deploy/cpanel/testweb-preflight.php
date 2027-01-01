<?php
declare(strict_types=1);

// Config-only observation. Never bootstrap the HTTP/console kernel or service providers.
function twFail(string $code): never { throw new RuntimeException($code); }

function twSnapshot(array $config): array
{
    $p=$config['ra_postcode']??null; $q=$config['ra_quick_models']??null; $b=$config['ra_booking_retry']??null;
    if (!is_array($p)||!is_array($q)||!is_array($b)) twFail('config-shape');
    $out=[];
    foreach (['local_enabled'] as $k) {
        if (!is_bool($p[$k]??null)) twFail('config-type');
        $out['postcode_enabled']=$p[$k];
    }
    foreach (['phonelabs','full_name','all_testwebs'] as $k) {
        if (!is_bool($q[$k]??null)) twFail('config-type');
        $out[$k]=$q[$k];
    }
    foreach ([['local_shops',$p],['extra_sites',$q],['targets',$q],['shops',$b]] as [$k,$row]) {
        if (!is_string($row[$k]??null)||strlen($row[$k])>16384) twFail('config-type');
        $out[$k]=$row[$k];
    }
    if (!is_array($q['checkout_sites']??null)) twFail('config-type');
    $out['checkout_sites']=$q['checkout_sites'];
    return $out;
}

function twValidate(array $s): array
{
    $known=\App\Services\RaQuickModels::VERIFIED;
    $approvedExtra=['testweb.phonefixripon.co.uk'=>[50,56]];
    $local=$s['local_shops'];
    if (!in_array($local,['','0','3'],true) && \App\Services\RaLocalPostcodeLookup::testwebProfile($local)===null) twFail('postcode-profile');
    $raw=$s['extra_sites']; $extra=\App\Services\RaQuickModels::extraSites($raw);
    if (!in_array($raw,['','off'],true) && !$extra) twFail('extra-profile');
    $targets=\App\Services\RaQuickModels::targets($s['targets']);
    if ($s['targets']!=='' && !$targets) twFail('target-profile');
    $checkout=$s['checkout_sites'];
    foreach ($checkout as $host=>$tuple) {
        if (!is_string($host)||($known[$host]??null)!==$tuple || in_array($tuple,[ [44,49], [3,4] ],true)) twFail('checkout-profile');
    }
    // This config is the precise released two-switch shape, not an arbitrary subset.
    $mobile=['testweb.mobileboothsheffield.co.uk'=>[27,31]];
    $working=array_diff_key($known,$mobile,array_flip(['testweb.phonelabs.co.uk','testweb.houseofrepairs.co.uk','testweb.houseofrepairs.uk']));
    if (!in_array($checkout,[[], $mobile, $working, $mobile+$working],true)) twFail('checkout-profile');
    $retry=$s['shops']; $unknownRetry=0;
    if (!in_array($retry,['0','all'],true)) {
        if (!preg_match('/^[1-9][0-9]{0,8}(,[1-9][0-9]{0,8})*$/D',$retry)) twFail('retry-profile');
        $ids=explode(',',$retry);
        if (count(array_unique($ids))!==count($ids)) twFail('retry-profile');
        $unknownRetry=count(array_diff(array_map('intval',$ids),array_merge(array_column($known,0),array_column($approvedExtra,0))));
    }
    $unlisted=array_diff_assoc(array_map(static fn($v)=>implode(':',$v),$extra),array_map(static fn($v)=>implode(':',$v),$approvedExtra));
    $extraApproved=array_intersect_key($extra,$approvedExtra);
    foreach ($extraApproved as $host=>$tuple) if ($tuple!==$approvedExtra[$host]) unset($extraApproved[$host]);
    $safe=$unknownRetry===0 && count($unlisted)===0;
    $sorted=$extra; ksort($sorted);
    return [
        'status'=>$safe?'ok':'blocked-unlisted-profile',
        'postcode_enabled'=>$s['postcode_enabled'],
        'RA_POSTCODE_LOCAL_SHOPS'=>$local,
        'RA_TESTWEB_EXTRA_SITES'=>['count'=>count($extra),'sha256'=>hash('sha256',json_encode($sorted,JSON_THROW_ON_ERROR)),'approved'=>$extraApproved,'unlisted_count'=>count($unlisted),'disabled_literal'=>in_array($raw,['','off'],true)?$raw:null],
        'RA_BOOKING_RETRY_SHOPS'=>['value'=>$unknownRetry===0?$retry:null,'sha256'=>hash('sha256',$retry),'unlisted_count'=>$unknownRetry],
        'profile'=>['phonelabs'=>$s['phonelabs'],'full_name'=>$s['full_name'],'all_testwebs'=>$s['all_testwebs'],'targets'=>$targets,'checkout'=>$checkout,'signed_request_verified'=>false],
    ];
}

function twResolve(string $root): array
{
    require $root.'/vendor/autoload.php';
    // Laravel's own dotenv repository and APP_ENV selection. Avoid bootstrap/app.php,
    // which registers routing callbacks, and avoid the generic LoadConfiguration
    // bootstrapper, which executes every unrelated config file.
    $app=new \Illuminate\Foundation\Application($root);
    $env=\Illuminate\Support\Env::get('APP_ENV');
    if ($env!==null && !is_string($env)) twFail('environment');
    if ($env && !preg_match('/^[a-zA-Z0-9_-]+$/D',$env)) twFail('environment');
    if ($env && is_file($root.'/.env.'.$env)) $app->loadEnvironmentFrom('.env.'.$env);
    $envPath=$app->environmentFilePath();
    if (!is_file($envPath)||!is_readable($envPath)||is_link($envPath)) twFail('environment');
    $cachePath=$app->getCachedConfigPath();
    if ($cachePath!==$root.'/bootstrap/cache/config.php') twFail('cache-location');
    $fingerprint=static function($path): ?string {
        if (!file_exists($path)) return null;
        if (!is_file($path)||!is_readable($path)||is_link($path)) twFail('file-state');
        $hash=hash_file('sha256',$path);
        if ($hash===false) twFail('file-state');
        return $hash;
    };
    // Read and compare fingerprints privately; no .env/cache bytes or digests are logged.
    $envBefore=$fingerprint($envPath);
    $cacheBefore=$fingerprint($cachePath);
    \Dotenv\Dotenv::create(\Illuminate\Support\Env::getRepository(),$app->environmentPath(),$app->environmentFile())->load();
    if ($app->getCachedConfigPath()!==$cachePath) twFail('cache-location');
    $fresh=[];
    foreach (['ra_postcode','ra_quick_models','ra_booking_retry'] as $name) {
        $fresh[$name]=require $root.'/config/'.$name.'.php';
    }
    $snapshot=twSnapshot($fresh);
    if ($cacheBefore!==null) {
        $cached=require $cachePath;
        if (!is_array($cached)||twSnapshot($cached)!==$snapshot) twFail('stale-cache');
        unset($cached);
    }
    if ($envBefore!==$fingerprint($envPath)||$cacheBefore!==$fingerprint($cachePath)) twFail('config-changed');
    return ['cache'=>$cacheBefore===null?'absent':'targeted-values-match'] + twValidate($snapshot);
}

if (realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__) {
    ini_set('display_errors','0'); ini_set('log_errors','0');
    ob_start();
    try {
        if ($argc!==2 || realpath($argv[1])!==$argv[1]) twFail('argument');
        set_error_handler(static function(){twFail('runtime-error');});
        $result=twResolve($argv[1]);
        if (ob_get_length()!==0) twFail('unexpected-output');
        ob_end_clean();
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
        exit($result['status']==='ok'?0:2);
    } catch (Throwable $e) {
        ob_end_clean();
        // Never print provider, parser, environment, or PHP exception context.
        $codes=['config-shape','config-type','postcode-profile','extra-profile','target-profile','checkout-profile','retry-profile','environment','cache-location','file-state','stale-cache','config-changed','argument','runtime-error','unexpected-output'];
        $code=in_array($e->getMessage(),$codes,true)?$e->getMessage():'resolution-failed';
        echo json_encode(['status'=>'failed','code'=>$code])."\n"; exit(1);
    }
}
