<?php
// Read-only: each shop's web addresses and which kinds of social link are already saved. Prints no link.
[$_, $dir] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};
echo 'address columns: '.implode(',', Schema::getColumnListing('ra_frontend_sites'))."\n";
foreach (array_slice($argv, 2) as $s) {
    $sites = DB::table('ra_frontend_sites')->where('ra_shop_id', (int) $s)->get()->map(fn ($x) => $x->host.'('.($x->status ?? '?').(($x->preview_only ?? 0) ? ',preview' : '').')')->implode(' ');
    $l = DB::table('ra_shop_social_links')->where('ra_shop_id', (int) $s)->get()->map(fn ($x) => $x->channel.':'.($x->url ? 'link' : 'empty').($x->visible ? '' : ',hidden'))->implode(' ');
    $api = Schema::hasTable('ra_website_api_clients') ? DB::table('ra_website_api_clients')->where('ra_shop_id', (int) $s)->count() : '-';
    echo "$s ".DB::table('ra_shops')->where('id', (int) $s)->value('name')." | $sites | $l | site keys $api\n";
}
