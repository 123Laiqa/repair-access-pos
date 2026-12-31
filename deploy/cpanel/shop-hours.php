<?php
// Owner asked 31 Dec 2026: weekly hours and closed days for one branch that has none yet. Never replaces hours already saved.
// Usage: shop-hours.php <app> <file> look|set|undo <backup folder>   file: {"shop","name","branch","days":{"1":["09:00","17:00"],...},"closed":["2027-01-01"]}; a day left out is closed.
[, $dir, $file, $mode, $keep] = $argv; require $dir.'/vendor/autoload.php'; (require $dir.'/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaWebsiteSettings as W; use App\Services\Website\RaAppointments as A; use Illuminate\Support\Facades\DB;
$j = json_decode((string) @file_get_contents($file), true) ?: exit("FAIL: no list\n"); [$s, $b] = [(int) $j['shop'], (int) $j['branch']]; $w = app(W::class);
$shop = DB::table('ra_shops')->where('id', $s)->first(); $br = DB::table('ra_branches')->where('ra_shop_id', $s)->where('id', $b)->where('is_active', 1)->whereNull('deleted_at')->first();
if (!$shop || $shop->name !== $j['name'] || !$br || (int) $shop->main_branch_id !== $b) exit("STOPPED: shop, name and main branch do not agree\n");
$others = fn () => hash('sha256', DB::table('ra_branch_hours')->where('ra_branch_id', '!=', $b)->orderBy('id')->get()->toJson().DB::table('ra_branches')->where('id', '!=', $b)->orderBy('id')->get()->toJson().DB::table('ra_branch_blocked_dates')->where('ra_branch_id', '!=', $b)->orderBy('id')->get()->toJson());
$show = function () use ($w, $s, $b) { $now = now('Europe/London'); foreach (range(0, 9) as $i) { $d = $now->copy()->addDays($i); $t = array_column(array_filter($w->slots($s, $b, $d->format('Y-m-d')), fn ($x) => $x['available']), 'time'); echo '  '.$d->format('D j M').': '.($t ? count($t).' times, '.$t[0].' to '.end($t) : 'no times')."\n"; } };
echo "shop $s, branch $b: hours ".($br->hours_structured ? 'saved' : 'none').', slot '.$br->slot_minutes.' min x '.$br->slot_capacity.', phone "'.$br->phone.'", closed days tool '.(A::available() ? 'on' : 'OFF').', closed days saved '.DB::table('ra_branch_blocked_dates')->where('ra_branch_id', $b)->count()."\n";
if ($mode === 'undo') { $k = json_decode((string) @file_get_contents("$keep/$b.json"), true) ?: exit("STOPPED: nothing to undo\n");
    DB::transaction(function () use ($k, $b) { DB::table('ra_branch_hours')->where('ra_branch_id', $b)->delete(); DB::table('ra_branch_blocked_dates')->where('ra_branch_id', $b)->whereIn('blocked_on', $k['closed'])->delete(); DB::table('ra_branches')->where('id', $b)->update(['hours_structured' => false, 'updated_at' => now()]); }); $show(); exit("HOURS=undone\n"); }
$week = []; foreach (W::DAYS as $d => $n) $week[$d] = isset($j['days'][(string) $d]) ? ['opens' => $j['days'][(string) $d][0], 'closes' => $j['days'][(string) $d][1]] : ['closed' => true]; $week = $w->validateHours($week);
if ($br->hours_structured || DB::table('ra_branch_hours')->where('ra_branch_id', $b)->exists()) { $show(); exit("STOPPED: this branch has hours already\n"); }
if ($j['closed'] && !A::available()) exit("STOPPED: the closed days cannot be kept while that tool is off; nothing changed\n");
$was = $others(); $actor = (int) DB::table('users')->where('ra_shop_id', $s)->where('ra_role', 'owner')->where('ra_status', 'active')->value('id');
if ($mode === 'set') { umask(0077); @mkdir($keep, 0700, true); file_put_contents("$keep/$b.json", json_encode(['closed' => $j['closed'], 'branch' => $br])) || exit("FAIL: no copy\n"); }
DB::beginTransaction();
foreach ($j['closed'] as $d) if (!A::closedOn($s, $b, $d)) A::block($s, $b, $d, 'Closed', $actor);
foreach ($week as $d => $h) DB::table('ra_branch_hours')->insert(['ra_branch_id' => $b, 'weekday' => $d, 'closed' => $h['closed'], 'opens' => $h['opens'], 'closes' => $h['closes'], 'created_at' => now(), 'updated_at' => now()]);
DB::table('ra_branches')->where('id', $b)->update(['hours_structured' => true, 'updated_at' => now()]);
DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $s, 'action' => 'branch.hours_loaded', 'details' => json_encode(['branch_id' => $b, 'why' => 'owner asked']), 'created_at' => now(), 'updated_at' => now()]);
$show(); echo 'other branches '.($others() === $was ? 'unchanged' : 'CHANGED')."\n";
if ($mode === 'set' && $others() === $was) { DB::commit(); echo "HOURS=set\n"; } else { DB::rollBack(); echo "HOURS=tried, nothing changed\n"; }
