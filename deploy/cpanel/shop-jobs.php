<?php
// The five set jobs for the one shop that tries them (owner, 27 Dec 2026). Prints counts only, never an address or a customer.
// Usage: shop-jobs.php <app folder> [apply|undo]. Without a word nothing is saved.
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit("usage: shop-jobs.php <app folder> [apply|undo]\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaRepairAftercare as R;
use App\Services\ShopJobs\ShopJobs as J;
use Illuminate\Support\Facades\DB;

const SHOP = [24, 'ZZ Test Shop Claude'];
$do = $argv[2] ?? ''; $id = SHOP[0];
$s = DB::table('ra_shops')->where('id', $id)->first();
if (!$s || $s->name !== SHOP[1] || $s->status !== 'approved') exit("FAIL: the test shop was not found by both number and name; nothing changed\n");
$u = App\Models\User::where('ra_shop_id', $id)->where('ra_role', 'owner')->where('ra_status', 'active')->first();
$branch = (int) app(App\Services\RaWebsiteSettings::class)->mainBranchId($id);
$own = method_exists(J::class, 'ownAddress') ? J::ownAddress($id) : null;
$real = fn ($q) => $q->whereNotNull('email')->where('email', '!=', '')->where('email', 'not like', '%example.%')->where('email', 'not like', '%.test');
echo 'open to shops: '.config('ra_shop_jobs.shops').' | jobs it may use: '.implode(', ', J::allowed($id))."\n";
echo 'own address only: '.($own === null ? 'NO' : ($own === '' ? 'yes, but the shop has no valid address' : 'yes, ending .'.substr(strrchr($own, '.'), 1).(str_contains($own, 'example') || str_ends_with($own, '.test') ? ' (made up: no email will arrive)' : '')))."\n";
echo 'same address as the owner login: '.($own && $u && strcasecmp($own, $u->email) === 0 ? 'yes' : 'no')."\n";
echo 'customers '.DB::table('ra_customers')->where('ra_shop_id', $id)->count().', with an email that could be real '.$real(DB::table('ra_customers')->where('ra_shop_id', $id))->count()."\n";
foreach (DB::table('ra_repairs')->where('ra_shop_id', $id)->groupBy('status')->selectRaw('status, count(*) n')->pluck('n', 'status') as $k => $n) echo "repairs $k: $n\n";
echo 'repairs past their date: '.J::figures($id, now('Europe/London')->toDateString())['late']."\n";
foreach ([1, 2, 3, 5] as $l) echo "items at $l or less: ".DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->where('p.ra_shop_id', $id)->where('p.is_active', 1)->where('s.quantity', '<=', $l)->count()."\n";
echo 'review link: '.(R::reviewUrl($id, $branch) ? 'yes' : 'none')."\n";
echo 'review requests switched on for all shops: '.(config('ra_aftercare.reviews_enabled') ? 'YES' : 'no').' | other shops with them on: '.DB::table('ra_review_settings')->where('enabled', true)->where('ra_shop_id', '!=', $id)->count()."\n";
echo 'waiting review requests, other shops: '.DB::table('ra_review_requests')->where('status', 'queued')->where('ra_shop_id', '!=', $id)->count()."\n";
if (in_array($do, ['apply', 'undo'], true)) {
    if (!$u) exit("FAIL: no owner; nothing changed\n");
    $on = $do === 'apply';
    if ($on && ($own === null || $own === '')) exit("FAIL: messages are not held to the shop's own address; nothing changed\n");
    if ($on && array_diff(array_keys(J::JOBS), J::allowed($id))) exit("FAIL: a job is not open to this shop; nothing changed\n");
    DB::transaction(function () use ($u, $on, $id, $branch) {
        foreach (['collect' => ['days' => J::DAYS], 'stock' => ['level' => J::job($id, 'stock')->settings['level'] ?: 2], 'summary' => ['time' => J::job($id, 'summary')->settings['time']], 'late' => [],
            // Without a link of its own the test shop uses Google Maps' front page, so nobody's real review page is used.
            'reviews' => ['hours' => 0, 'link' => R::reviewSettings($id)->review_url ?: (R::reviewUrl($id, $branch) ? null : 'https://www.google.com/maps')]] as $job => $d) J::save($u, $job, $d + ['enabled' => $on]);
    });
}
echo 'other shops with a job already saved as on: '.(DB::table('ra_shop_jobs')->where('enabled', true)->where('ra_shop_id', '!=', $id)->selectRaw("ra_shop_id as s, job as j")->get()->map(fn ($r) => "$r->s $r->j")->implode(', ') ?: 'none')."\n";
echo 'approved shops that can see the jobs page: '.DB::table('ra_shops')->where('status', 'approved')->pluck('id')->filter(fn ($i) => count(J::allowed((int) $i)) === count(J::JOBS))->count().' of '.DB::table('ra_shops')->where('status', 'approved')->count()."\n";
foreach (J::JOBS as $k => $x) echo "$k: ".(J::on($id, $k) ? 'on' : 'off')."\n";
echo 'done so far: '.json_encode(DB::table('ra_shop_job_runs')->where('ra_shop_id', $id)->selectRaw('job as j, status, count(*) as n')->groupBy('job', 'status')->get()->map(fn ($r) => "$r->j $r->status $r->n"))."\n";
echo 'runs for other shops: '.DB::table('ra_shop_job_runs')->where('ra_shop_id', '!=', $id)->count()."\n";
echo $do === 'apply' ? "SAVED\n" : ($do === 'undo' ? "TURNED OFF\n" : "PREVIEW ONLY\n");
