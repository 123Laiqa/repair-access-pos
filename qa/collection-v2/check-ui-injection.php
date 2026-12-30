<?php
namespace App\Services { final class RaQuickModels {public static function eligible(int $shop):bool{return false;}} final class RaCollectionOnlinePay {public static function normalEnabled(int $shop):bool{return true;}} final class RaLocalPostcodeLookup {public static bool $enabled=true;public static function enabledFor(int $shop):bool{return self::$enabled;}} final class RaCollectionRollout{public static function eligible(int $shop):bool{return $shop===3 && \App\Support\StorefrontTenant::$host==='testweb.phonelabs.co.uk';}} }
namespace App\Support { final class StorefrontTenant {public static ?string $host='testweb.phonelabs.co.uk';public static function domain():?string{return self::$host;}} }
namespace {
function config($k){return 3;}
function resource_path(string $p): string {
 return __DIR__.'/../../pos/resources/'.$p;
}
function report(\Throwable $e): void {fwrite(STDERR,$e->getMessage().PHP_EOL);}
require __DIR__.'/../../pos/app/Services/RaLocalBookingPage.php';
$base=file_get_contents(__DIR__.'/../../pos/resources/views/ra/website/dedicated-shop.html');
function ensure($b,$s){if(!$b)throw new \RuntimeException($s);}
$p=\App\Services\RaLocalBookingPage::apply($base,3);
ensure(str_contains($p,'function raCollectionPopup()'),'overlay missing');
ensure(str_contains($p,'d.collection_payment=S.collectionPaymentChoice'),'payment missing');
ensure(str_contains($p,'location.assign(pay.href);return;'),'redirect missing');
ensure(!str_contains($p,'__RA_LOCAL_BOOKING__'),'marker unfilled');
\App\Support\StorefrontTenant::$host='phonelabs.co.uk';$main=\App\Services\RaLocalBookingPage::apply($base,3);
ensure(!str_contains($main,'function raCollectionPopup()')&&str_contains($main,'data-address-pick'),'main baseline changed');
\App\Support\StorefrontTenant::$host='testweb.phonelabs.co.uk';$other=\App\Services\RaLocalBookingPage::apply($base,27);
ensure($other===$main,'other shop baseline changed');
\App\Services\RaLocalPostcodeLookup::$enabled=false;
ensure(\App\Services\RaLocalBookingPage::apply($base,3)===$base,'disabled flag baseline changed');
file_put_contents(__DIR__.'/pilot-injected.html',$p);
echo "PASS exact #445 source injection: pilot-only, other/local/main baseline, off flag.\n";
}
