<?php
// Read-only: the opening hours each branch has saved, and whether website booking times can be worked out from them.
// Shop and branch names, hours and web addresses only. Usage: booking-hours.php <app>
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit("usage\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$svc = app(App\Services\RaWebsiteSettings::class);
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->get() as $s) {
    foreach (App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id', $s->id)->where('is_active', 1)->whereNull('deleted_at'))->orderBy('id')->get() as $b) {
        $days = $b->hours_structured ? implode(' ', array_map(fn ($h) => mb_substr($h['day'], 0, 3).' '.($h['closed'] ? 'closed' : substr((string) $h['opens'], 0, 5).'-'.substr((string) $h['closes'], 0, 5)), $svc->hours((int) $b->id))) : 'none';
        echo "{$s->id} {$s->name} | #{$b->id} {$b->name} | slot {$b->slot_minutes} min x {$b->slot_capacity} | days: $days | text: ".mb_substr(str_replace(["\r", "\n"], ' / ', (string) $b->opening_hours), 0, 260)."\n";
    }
    echo "   site=".($s->website_url ?? '-').(property_exists($s, 'terms_url') ? ' terms='.($s->terms_url ?: '-').' privacy='.($s->privacy_url ?: '-') : '')."\n";
}
