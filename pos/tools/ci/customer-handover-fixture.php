<?php
// Disposable CI fixture, never an operator or production migration.
use App\Models\User;
use App\Services\RaCustomerHandover as H;
use App\Services\RaDesktopDevices;
use App\Services\RaTotp;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (getenv('RA_HANDOVER_QA_ONLY')!=='1' || !app()->environment('testing') ||
    (config('database.default')!=='sqlite' && (config('database.connections.'.config('database.default').'.host')!=='127.0.0.1' ||
        DB::connection()->getDatabaseName()!=='ra_handover_ci')) ||
    (config('database.default')==='sqlite' && !str_ends_with(DB::connection()->getDatabaseName(),'/handover-ci.sqlite'))) {
    fwrite(STDERR,"Refusing anything except the named disposable test database.\n");exit(2);
}
$original='Synthetic-Original-9021';$mode=$argv[1]??'';
$find=fn($alias)=>User::where('email',$alias.'@example.test')->firstOrFail();
if ($mode==='seed') {
    if (User::exists()) throw new RuntimeException('Fixture database is not empty.');
    $operator=User::forceCreate(['name'=>'Synthetic operator','email'=>'operator@example.test','password'=>bcrypt($original),'ra_role'=>'super_admin','ra_status'=>'active']);
    $operator->forceFill(['mfa_secret'=>RaTotp::newSecret(),'mfa_enabled_at'=>now()])->save();
    $owners=[];
    foreach (['prepared','unrelated','reset-race','pin-race'] as $alias) {
        $s=DB::table('ra_shops')->insertGetId(['name'=>'Synthetic '.$alias,'slug'=>'handover-'.$alias,'contact_email'=>$alias.'@example.test','status'=>'approved','created_at'=>now(),'updated_at'=>now()]);
        DB::table('ra_branches')->insert(['ra_shop_id'=>$s,'name'=>'Main','is_active'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $owners[$alias]=User::forceCreate(['name'=>'Synthetic '.$alias,'email'=>$alias.'@example.test','password'=>bcrypt($original),
            'ra_role'=>'owner','ra_status'=>'active','ra_shop_id'=>$s]);
    }
    $allowlist=collect($owners)->except('unrelated')->map(fn($u)=>$u->ra_shop_id.':'.$u->id)->values()->all();
    config(['ra_customer_handover.enabled'=>true,'ra_customer_handover.owners'=>$allowlist]);
    $o=$owners['prepared'];
    $temp=app(H::class)->arm($operator,$o->id,$o->ra_shop_id,$o->email);
    echo json_encode(['temporary'=>$temp,'allowlist'=>implode(',',$allowlist),'original'=>$original]);exit;
}
if ($mode==='credential-check') {
    $u=$find('prepared');$row=H::row($u);$password=trim(stream_get_contents(STDIN));
    echo json_encode(['user_found'=>(bool)$u,'password_valid'=>\Illuminate\Support\Facades\Hash::check($password,$u->password),
        'eligible_identity'=>H::validOwner($u,$row),'expired'=>now()->gte(\Illuminate\Support\Carbon::parse($row->expires_at)),
        'provider_valid'=>\Illuminate\Support\Facades\Auth::validate(['email'=>$u->email,'password'=>$password]),
        'input_valid'=>\Illuminate\Support\Facades\Validator::make(['email'=>$u->email,'password'=>$password],['email'=>'required|email','password'=>'required|string'])->passes(),
        'database'=>DB::connection()->getDatabaseName(),'driver'=>config('database.default')]);exit;
}
if ($mode==='state') {
    $alias=$argv[2]??'prepared';$u=$find($alias);$h=H::row($u);
    echo json_encode(['state'=>$h->state??null,'skips'=>(int)($h->skips_used??0),'tokens'=>DB::table('ra_password_resets')->where('user_id',$u->id)->count(),
        'pins'=>DB::table('ra_till_pins')->where('user_id',$u->id)->count(),'records'=>DB::table(H::TABLE)->count(),'id'=>$u->id,'has_mfa'=>$u->hasMfa(),'deadline'=>$h->expires_at??null]);
    exit;
}
if ($mode==='arm' || $mode==='pin') {
    $u=$find($argv[2]??'');
    try {
        if ($mode==='arm') app(H::class)->arm($find('operator'),$u->id,$u->ra_shop_id,$u->email);
        else {
            config(['ra_desktop_devices.pin_iterations'=>1000]);
            app(RaDesktopDevices::class)->setPin($u,'426193',$original);
        }
        echo json_encode(['status'=>200]);
    } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
        echo json_encode(['status'=>$e->getStatusCode()]);
    }
    exit;
}
throw new RuntimeException('Invalid synthetic fixture action.');
