<?php
// Read-only: bank transfer on live. Pages as the people who use them, one practice payment at shop 24, all taken back. Never prints the bank details.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'array', 'session.driver' => 'array', 'queue.default' => 'null', 'mail.default' => 'array']);
use App\Models\User; use App\Services\{RaBankTransfer as B, RaKeepFree, RaMarketingPlans}; use App\Services\AgentPro\{AgentProSettings, EvaTopups, EvaVoice}; use Illuminate\Http\Request; use Illuminate\Support\Facades\{Auth, DB};
$yes = fn ($b) => $b ? 'yes' : 'no';
$adminHost = (string) (config('ra_portals.admin_host') ?: config('ra_portals.super_admin_host') ?: 'superadmin.phonelabsburnley.co.uk');
$get = function (string $host, string $path, User $u) use ($kernel) { Auth::guard('web')->setUser($u); $r = Request::create("https://$host$path"); $s = app('session')->driver('array'); $s->start(); $s->put('ra_mfa_passed', $u->id); $r->setLaravelSession($s); return $kernel->handle($r); };
echo 'bank details saved: '.$yes(B::details()).' | top-ups on sale: '.B::packs()->count().' | Keep it free: '.(RaKeepFree::on() ? 'ON' : 'off').' | Plans page: '.$yes(RaMarketingPlans::plansOn()).' | test limits on Eva: '.$yes(config('ra_agent_pro.voice_testing')).' | payments so far: '.DB::table('ra_bank_transfer_payments')->count()."\n";
$plans = []; foreach (DB::table('ra_shops')->orderBy('id')->pluck('id') as $id) { if ($t = AgentProSettings::tier((int) $id)) $plans[] = $id.':'.(DB::table('ra_agent_pro_shops')->where('ra_shop_id', $id)->value('tier') ?? '?'); $open[$id] = B::open((int) $id); }
echo 'shops on a Repair Agent plan: '.(implode(', ', $plans) ?: 'none').' | shops offered bank transfer now: '.(implode(', ', array_keys(array_filter($open))) ?: 'none')."\n";
$sa = User::where('ra_role', 'super_admin')->where('ra_status', 'active')->orderBy('id')->first(); $o = User::where('ra_shop_id', 24)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first();
DB::beginTransaction();
try {
    foreach (['/admin/billing/bank', '/admin/billing/bank/setup'] as $p) { $x = $get($adminHost, $p, $sa); $h = (string) $x->getContent(); echo "Super Admin $p ".$x->getStatusCode().' '.($x->headers->get('Location') ? 'to '.parse_url($x->headers->get('Location'), PHP_URL_PATH) : '').' | menu line: '.$yes(str_contains($h, 'Bank payments')).' | details form: '.$yes(str_contains($h, 'name="account"'))."\n"; }
    $real = B::details() !== null;
    if (!$real) B::saveDetails((int) $sa->id, 'Practice', '000000', '00000000', 'Practice');
    if (RaKeepFree::on()) DB::table('ra_platform_flags')->updateOrInsert(['key' => RaKeepFree::KEY], ['value' => '0']);
    B::savePack((int) $sa->id, null, 1000, 25, true); $pack = DB::table('ra_eva_topup_packs')->orderByDesc('id')->first();
    echo 'practice: shop 24 offered: '.$yes(B::open(24)).' top-ups '.$yes(B::topupsOpen(24)).' plans '.$yes(B::plansOpen(24)).' | shop 3 offered: '.$yes(B::open(3))."\n";
    $x = $get((string) config('ra_portals.staff_host'), '/pos/billing/bank', $o); echo 'shop page '.$x->getStatusCode()."\n";
    if (B::topupsOpen(24)) {
        $was = EvaTopups::left(24); $p = B::topup(24, (int) $pack->id, (int) $o->id);
        $x = $get((string) config('ra_portals.staff_host'), '/pos/billing/bank/'.$p->id, $o); echo 'pay page '.$x->getStatusCode().' | reference made: '.$yes(preg_match('/^EVA0024\d{4}$/', $p->reference)).' | amount '.B::money((int) $p->amount_pence).' incl. VAT '.B::money((int) $p->vat_pence)."\n";
        echo 'minutes before Received: +'.((EvaTopups::left(24) - $was) / 60); B::decide((int) $p->id, (int) $sa->id, true); echo ' | after: +'.((EvaTopups::left(24) - $was) / 60); B::decide((int) $p->id, (int) $sa->id, true); echo ' | pressed twice: +'.((EvaTopups::left(24) - $was) / 60)."\n";
    }
    if (B::plansOpen(24)) foreach (RaMarketingPlans::plans()->filter(fn ($p) => in_array($p->key, ['agent-lite', 'agent-pro'], true) && $p->price_pence) as $pl) {
        $p = B::plan(24, (int) $pl->id, (int) $o->id); B::decide((int) $p->id, (int) $sa->id, true);
        foreach ([true, false] as $t) { config(['ra_agent_pro.voice_testing' => $t]); echo $pl->name.' paid, test limits '.($t ? 'on' : 'off').': '.floor(EvaVoice::secondsLeft(24) / 60)." min of calls now\n"; } config(['ra_agent_pro.voice_testing' => true]);
    }
} catch (Throwable $e) { echo 'FAILED '.get_class($e).' '.mb_substr($e->getMessage(), 0, 200)."\n"; } finally { while (DB::transactionLevel()) DB::rollBack(); }
echo 'taken back: payments '.DB::table('ra_bank_transfer_payments')->count().', top-ups '.B::packs(true)->count().', details saved '.$yes(B::details())."\n";
