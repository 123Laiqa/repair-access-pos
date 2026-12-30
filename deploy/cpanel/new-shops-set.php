<?php
// Owner asked 30 Dec 2026: adds shops and branches from a private list, and moves an unused shop's web addresses to a branch of another shop. Deletes nothing. Emails nobody.
// The owner login it makes has a random password that is not kept or shown: the owner sets one when it is handed over.
// Usage: php new-shops-set.php /path/to/app /path/to/file.json /path/to/backup.json plan|apply
// {"branches":[{"shop":1,"name","address","city","postcode"}],"moves":[{"domain","from":2,"to":1,"postcode"}],"shops":[{"name","owner","email","domain","branch":{...}}]}
[, $dir, $file, $keep, $mode] = $argv + [4 => 'plan'];
require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{RaShop, User}; use App\Services\{RaExistingDomainSetup, RaHostingAutoSetup, RaPostcode, RaWebsiteSettings}; use App\Support\RaFrontendSites as F;
use Illuminate\Support\Facades\{DB, Hash, Schema}; use Illuminate\Support\Str;
$j = json_decode((string) @file_get_contents($file), true) ?: exit("FAIL: no list\n"); $go = $mode === 'apply'; $web = app(RaWebsiteSettings::class);
$log = fn (int $shop, string $a, array $d) => DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => $a, 'details' => json_encode($d + ['why' => 'owner asked']), 'created_at' => now(), 'updated_at' => now()]);
$branch = function (int $shop, string $pc) { $w = preg_replace('/\s/', '', strtoupper($pc)); return DB::table('ra_branches')->where('ra_shop_id', $shop)->whereNull('deleted_at')->get()->first(fn ($b) => preg_replace('/\s/', '', strtoupper((string) $b->postcode)) === $w); };
$WORK = ['ra_products', 'ra_sales', 'ra_repairs', 'ra_customers', 'ra_public_repair_requests', 'ra_storefront_requests', 'ra_devices', 'ra_stripe_settings'];
try {
    foreach ($j['branches'] ?? [] as $b) {
        $s = DB::table('ra_shops')->where('id', $b['shop'])->where('status', 'approved')->first() ?: throw new RuntimeException("shop {$b['shop']} not found");
        if ($x = $branch($s->id, $b['postcode'])) { echo "branch {$b['name']}: already there as $x->id in \"$s->name\"\n"; continue; }
        if (!$go) { $web->validateBranchProfile($b); echo "branch {$b['name']}: would be added to shop $s->id \"$s->name\"\n"; continue; }
        $id = $web->createBranch((int) $s->id, array_intersect_key($b, array_flip(['name', 'address', 'city', 'postcode'])));
        echo "branch {$b['name']}: added as $id to shop $s->id \"$s->name\"\n";
    }
    foreach ($j['moves'] ?? [] as $m) {
        $hosts = ["pos.{$m['domain']}", "testweb.{$m['domain']}"]; $rows = DB::table(F::TABLE)->whereIn('host', $hosts)->get();
        if ($rows->count() === 2 && $rows->every(fn ($r) => (int) $r->ra_shop_id === $m['to'])) { echo "{$m['domain']}: already with shop {$m['to']}\n"; continue; }
        if ($rows->count() !== 2 || !$rows->every(fn ($r) => (int) $r->ra_shop_id === $m['from'] && $r->status === 'disabled' && !$r->last_seen_at)) throw new RuntimeException("{$m['domain']}: addresses are in use or not with shop {$m['from']}");
        foreach ($WORK as $t) if (Schema::hasTable($t) && Schema::hasColumn($t, 'ra_shop_id') && DB::table($t)->where('ra_shop_id', $m['from'])->exists()) throw new RuntimeException("shop {$m['from']} already has records in $t");
        $to = $branch($m['to'], $m['postcode']); if (!$to) { if ($go) throw new RuntimeException('its branch is missing'); echo "{$m['domain']}: would move from shop {$m['from']} to the new branch of shop {$m['to']}\n"; continue; }
        if (!$go) { echo "{$m['domain']}: would move to branch $to->id\n"; continue; }
        $setups = DB::table('ra_hosting_setups')->where('domain', $m['domain'])->where('ra_shop_id', $m['from'])->get();
        umask(0077); file_put_contents($keep, json_encode(['sites' => $rows->map(fn ($r) => ['id' => $r->id, 'ra_shop_id' => $r->ra_shop_id, 'default_branch_id' => $r->default_branch_id]), 'setups' => $setups->map(fn ($r) => ['id' => $r->id, 'ra_shop_id' => $r->ra_shop_id])])) ?: throw new RuntimeException('no copy kept');
        DB::transaction(function () use ($m, $rows, $setups, $to, $log) {
            DB::table(F::TABLE)->whereIn('id', $rows->pluck('id'))->where('ra_shop_id', $m['from'])->update(['ra_shop_id' => $m['to'], 'default_branch_id' => $to->id, 'updated_at' => now()]);
            DB::table('ra_hosting_setups')->whereIn('id', $setups->pluck('id'))->update(['ra_shop_id' => $m['to'], 'updated_at' => now()]);
            foreach ([$m['from'], $m['to']] as $x) $log($x, 'frontend_site.moved_shop', ['domain' => $m['domain'], 'from' => $m['from'], 'to' => $m['to'], 'branch_id' => $to->id]);
        });
        F::forgetInstalled(); echo "{$m['domain']}: pos. and testweb. now belong to branch $to->id of shop {$m['to']}\n";
    }
    foreach ($j['shops'] ?? [] as $n) {
        $old = DB::table('ra_shops')->where('name', $n['name'])->first(); $email = strtolower($n['email']);
        if (!$old && (DB::table('users')->where('email', $email)->exists() || DB::table(F::TABLE)->where('host', 'pos.'.$n['domain'])->exists())) throw new RuntimeException("{$n['name']}: its login or address is already used");
        if (!$go) { $web->validateBranchProfile($n['branch']); echo "shop {$n['name']}: ".($old ? "already there as $old->id" : 'would be made')."\n"; continue; }
        $id = $old->id ?? DB::transaction(function () use ($n, $email, $web, $log) {
            $s = RaShop::create(['name' => $n['name'], 'slug' => Str::slug($n['name']).'-'.Str::lower(Str::random(6)), 'contact_email' => $email, 'status' => 'approved']);
            User::create(['name' => $n['owner'], 'email' => $email, 'password' => Hash::make(Str::random(48)), 'ra_role' => 'owner', 'ra_shop_id' => $s->id, 'ra_status' => 'active']);
            $log($s->id, 'shop.created_by_admin', []); $web->createBranch($s->id, $n['branch']); return $s->id;
        });
        $h = DB::table('ra_hosting_setups')->where('domain', $n['domain'])->where('ra_shop_id', $id)->first() ?? app(RaExistingDomainSetup::class)->start((int) $id, $n['domain']);
        echo "shop {$n['name']}: ".($old ? 'already there as' : 'made as')." $id; addresses: ".($h ? "$h->status, $h->last_message" : 'not recorded')."\n";
    }
    echo $go ? "NEWSHOPS=ok\n" : "PLAN=ok, nothing changed\n";
} catch (Throwable $e) { echo 'STOPPED: '.($e instanceof Illuminate\Validation\ValidationException ? implode(' ', array_merge(...array_values($e->errors()))) : $e->getMessage())."\n"; }
foreach ([49, 50, 51] as $x) if ($u = DB::table('users')->where('ra_shop_id', $x)->where('ra_role', 'owner')->value('email')) { $l = strstr($u, '@', true); echo "shop $x login box: ".(in_array($l, ['pos', 'info', 'owner', 'admin', 'sales'], true) ? $l : 'personal').'; '; } echo "\n";
