<?php
// Owner asked 31 Dec 2026: a shop's own logo into its empty Website settings, as the Upload button there does.
// Usage: shop-logo.php <app> <file> look|set|undo <backup folder>   file: {"shop","name","png":"base64"}. A logo already there is never replaced.
[, $dir, $file, $mode, $keep] = $argv; require $dir.'/vendor/autoload.php'; (require $dir.'/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Storage}; use Illuminate\Support\Str;
$j = json_decode((string) @file_get_contents($file), true) ?: exit("FAIL: no list\n"); $id = (int) $j['shop']; $s = DB::table('ra_shops')->where('id', $id)->first();
if (!$s || $s->name !== $j['name']) exit("STOPPED: the shop was not found by both number and name\n");
$theme = DB::table('ra_theme_claims')->where('ra_shop_id', $id)->value('theme_slug'); echo "shop $id \"$s->name\": logo ".($s->logo_path ?: 'none').', small icon '.($s->favicon_path ?? 'none' ?: 'none').', theme '.($theme ?: 'none')."\n";
if ($mode === 'undo') { $p = trim((string) @file_get_contents("$keep/$id.txt")); if ($p === '' || $s->logo_path !== $p) exit("STOPPED: the logo now is not the one put in\n"); DB::table('ra_shops')->where('id', $id)->update(['logo_path' => null, 'updated_at' => now()]); exit("LOGO=taken off (picture kept)\n"); }
$png = base64_decode((string) $j['png'], true); $i = $png ? @getimagesizefromstring($png) : false;
if (!$i || $i[2] !== IMAGETYPE_PNG || strlen($png) > 1048576) exit("STOPPED: not a PNG under 1 MB\n"); echo "  picture {$i[0]} x {$i[1]}, ".strlen($png)." bytes\n";
if ($s->logo_path) exit("STOPPED: the shop has a logo already\n"); if ($mode !== 'set') exit("LOGO=looked, nothing changed\n");
$p = $id.'/logo-'.Str::lower(Str::random(16)).'.png'; if (!Storage::disk('local')->put('website-media/'.$p, $png)) exit("FAIL: could not save the picture\n");
umask(0077); @mkdir($keep, 0700, true); file_put_contents("$keep/$id.txt", $p) || exit("FAIL: no undo note\n");
DB::transaction(function () use ($id, $p) { if (DB::table('ra_shops')->where('id', $id)->whereNull('logo_path')->update(['logo_path' => $p, 'updated_at' => now()]) !== 1) throw new RuntimeException('not changed');
    DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $id, 'action' => 'website.logo_loaded', 'details' => json_encode(['file' => $p, 'why' => 'owner asked']), 'created_at' => now(), 'updated_at' => now()]); });
echo "LOGO=set $p\n";
