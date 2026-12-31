<?php
// Read-only: each shop's web addresses and which kinds of social link are already saved. The links are public pages; they go to the private server log only.
[$_, $dir] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};
echo 'address columns: '.implode(',', Schema::getColumnListing('ra_frontend_sites'))."\n";
foreach (array_slice($argv, 2) as $s) {
    $sites = DB::table('ra_frontend_sites')->where('ra_shop_id', (int) $s)->get()->map(fn ($x) => $x->host.'('.($x->status ?? '?').(($x->preview_only ?? 0) ? ',preview' : '').')')->implode(' ');
    $l = DB::table('ra_shop_social_links')->where('ra_shop_id', (int) $s)->get()->map(fn ($x) => $x->channel.':'.($x->url ?: 'empty').($x->visible ? '' : ',hidden'))->implode(' ');
    $api = DB::table('ra_api_clients')->where('ra_shop_id', (int) $s)->whereNull('revoked_at')->where('scope', 'branches:read')->count().' | main branch '.(DB::table('ra_shops')->where('id', (int) $s)->value('main_branch_id') ?? 'none').' | site branches '.DB::table('ra_frontend_sites')->where('ra_shop_id', (int) $s)->pluck('default_branch_id')->unique()->implode(',');
    echo "$s ".DB::table('ra_shops')->where('id', (int) $s)->value('name')." | $sites | $l | site keys $api\n";
}
