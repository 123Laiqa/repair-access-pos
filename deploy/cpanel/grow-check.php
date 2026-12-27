<?php
// Opens the pages of the six call ideas as each shop's owner, tries the things that save, then undoes everything: nothing is kept, nothing goes
// out (outside requests are answered by a stand-in, mail stays in memory). Counts and yes/no only; no names, prices or customers.
// Usage: php grow-check.php /path/to/app 24      (or: all, which tries every open shop as if it were switched on)
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
use App\Models\User;
use App\Services\Grow\{SeoWork, TradeJoin};
use Illuminate\Support\Facades\{Auth, DB, Http};
config(['cache.default' => 'array', 'session.driver' => 'array', 'mail.default' => 'array', 'queue.default' => 'null']);
$all = ($argv[2] ?? '') === 'all'; $was = config('ra_grow');
echo 'switched on now for: '.json_encode($was)."\n";
echo 'launch date for the gifts: '.(App\Services\RaCommercialSettings::get('gifts_launch_on') ?: 'not set, so no gifts')."\n";
if ($all) config(['ra_grow' => array_map(fn () => 'all', $was)]);
Http::fake(['*' => Http::response('', 200)]);
$app->instance('middleware.disable', true); Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
$ask = function (User $u, string $m, string $p, array $d = []) use ($kernel, $app) {
    Auth::setUser($u); $r = Illuminate\Http\Request::create(rtrim((string) config('app.url'), '/').$p, $m, $d); $s = $app['session']->driver(); $s->start(); $r->setLaravelSession($s);
    $res = $kernel->handle($r); if ($res->getStatusCode() >= 500 && ($res->exception ?? null)) echo "    $p: ".mb_substr(get_class($res->exception).' '.basename($res->exception->getFile()).':'.$res->exception->getLine(), 0, 200)."\n";
    return $res;
};
$bad = 0; $n = 0;
foreach (DB::table('ra_shops')->where('status', 'approved')->when(!$all, fn ($q) => $q->where('id', (int) ($argv[2] ?? 0)))->orderBy('id')->pluck('id') as $shop) {
    $u = User::where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first();
    if (!$u) { echo "shop $shop: no owner yet\n"; continue; }
    DB::beginTransaction(); $out = []; $t = microtime(true);
    try {
        $want = function (string $n, $r, int $code = 200) use (&$out, &$bad) { $ok = $r->getStatusCode() === $code; $bad += !$ok; $out[] = $n.' '.($ok ? 'ok' : 'FAIL '.$r->getStatusCode()); return (string) $r->getContent(); };
        $first = $want('academy', $ask($u, 'GET', '/pos/academy')); $out[] = 'domain reminder '.(str_contains($first, 'Choose your own website address') ? 'shows' : 'not needed');
        $want('lesson', $ask($u, 'GET', '/pos/academy/'.DB::table('ra_academy_lessons')->whereNull('ra_shop_id')->min('id')));
        $want('own lesson', $ask($u, 'POST', '/pos/academy', ['topic' => 'shop', 'title' => 'Server check', 'body' => 'Server check lesson words.']), 302);
        $want('domain', $ask($u, 'GET', '/pos/website-address')); $want('domain saved', $ask($u, 'POST', '/pos/website-address', ['domain' => 'server-check.co.uk']), 302);
        $want('tips', $ask($u, 'GET', '/pos/daily-tips')); $want('trade page', $ask($u, 'GET', '/pos/trade-signups')); $want('trade on', $ask($u, 'POST', '/pos/trade-signups', ['on' => 1]), 302);
        $link = TradeJoin::link((int) $shop) === TradeJoin::PATH; $bad += !$link; $out[] = 'trade link '.($link ? 'ok' : 'FAIL');
        TradeJoin::join((int) $shop, ['company' => 'Server check', 'contact' => 'Check', 'email' => 'check@example.test', 'phone' => '01000 000000']);
        $got = DB::table('ra_trade_signups')->where('ra_shop_id', $shop)->where('email', 'check@example.test')->exists(); $bad += !$got; $out[] = 'sign-up '.($got ? 'ok' : 'FAIL');
        $want('videos', $ask($u, 'GET', '/pos/videos'));
        SeoWork::set((int) $shop, 'plus', (int) $u->id); SeoWork::shop((int) $shop);
        $log = DB::table('ra_seo_work_log')->where('ra_shop_id', $shop)->get(); $out[] = 'seo work: '.$log->where('kind', 'page')->count().' pages shortened, '.$log->where('kind', 'post')->count().' post drafted, '.count((array) json_decode((string) DB::table('ra_seo_work')->where('ra_shop_id', $shop)->value('needs'), true)).' things for the shop';
        $want('seo page', $ask($u, 'GET', '/pos/seo/work'));
    } catch (Throwable $e) { $bad++; $out[] = 'FAIL '.get_class($e).' '.basename($e->getFile()).':'.$e->getLine(); } finally { while (DB::transactionLevel() > 0) DB::rollBack(); }
    $n++; echo "shop $shop: ".implode(', ', $out).' | '.round(microtime(true) - $t, 1)."s\n";
}
$left = DB::table('ra_trade_signups')->where('email', 'check@example.test')->count() + DB::table('ra_domain_choices')->where('domain', 'server-check.co.uk')->count() + DB::table('ra_academy_lessons')->where('title', 'Server check')->count();
echo "left behind: $left\n".($bad || $left || !$n ? "NOT ALL OK ($bad)" : "ALL OK, $n shop(s)")."\n";
