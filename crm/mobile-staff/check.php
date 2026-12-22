<?php
// Read-only: is the staff phone app's server part working on this CRM? Prints counts only, never names or emails.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$ask = function (string $m, string $p, array $d = []) use ($kernel) {
    $r = Illuminate\Http\Request::create('https://crm.phonelabsburnley.co.uk/api/v1/staff'.$p, $m, [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], json_encode($d));
    return $kernel->handle($r)->getStatusCode();
};
$home = $ask('GET', '/home'); $bad = $ask('POST', '/auth/login', ['email' => 'nobody@example.test', 'password' => 'not-a-password', 'platform' => 'android']);
$active = App\Models\User::where('status', 'active')->get();
echo "signed-out request: $home (401 expected); wrong sign-in: $bad (422 expected)\n";
echo 'active staff: '.$active->count().'; with two-step sign-in set up, so able to use the app: '.$active->filter->hasMfa()->count()."\n";
echo 'phones signed in: '.Illuminate\Support\Facades\DB::table('crm_mobile_tokens')->where('kind', 'session')->whereNull('revoked_at')->where('expires_at', '>', now())->count()."\n";
echo $home === 401 && $bad === 422 ? "CRMMOBILE=works\n" : "CRMMOBILE=FAIL\n";
