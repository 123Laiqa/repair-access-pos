<?php
// Read-only: CRM people (names, roles, masked emails), which of the wanted sign-in addresses are in use, clients, POS links and mail setting.
// Usage: look.php <crm folder> <private file with {"addresses": [...]}>
[$_, $crm, $file] = array_pad($argv, 3, '');
require $crm.'/vendor/autoload.php';
$app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Client, User};
use Illuminate\Support\Facades\{DB, Schema};
$mask = fn ($e) => preg_replace('/^(.{3})[^@]*/', '$1***', (string) $e);
echo 'mail: '.config('mail.default').' from '.$mask(config('mail.from.address')).' | two-step paused: '.(config('crm.mfa.paused') ? 'yes' : 'no').' | reset link lasts '.config('auth.passwords.users.expire')." min\n";
foreach (User::with('roleRows')->orderBy('id')->get() as $u) echo "person {$u->id} | {$u->name} | ".$mask($u->email)." | ".implode(',', $u->roles())." | {$u->status} | last in ".($u->last_login_at ?? 'never').' | two-step '.($u->hasMfa() ? 'on' : 'off').' | added '.substr((string) $u->created_at, 0, 10)."\n";
foreach ((json_decode((string) @file_get_contents($file), true) ?: [])['addresses'] ?? [] as $a) echo 'wanted '.$mask($a).': '.(($u = User::whereRaw('lower(email) = ?', [strtolower($a)])->first()) ? "person {$u->id}" : 'not used')."\n";
foreach (DB::table('audit_logs')->where('action', 'like', 'auth.%')->orderByDesc('id')->limit(12)->get() as $l) echo "  $l->created_at $l->action person ".($l->actor_user_id ?? $l->user_id ?? '?')."\n";
echo 'clients '.Client::count().' '.json_encode(Client::groupBy('status')->selectRaw('status, count(*) c')->pluck('c', 'status')).' | contacts '.DB::table('contacts')->count()."\n";
foreach (Client::with('posMappings')->orderBy('id')->get() as $c) echo "client {$c->id} | ".$c->displayName().' | POS shops '.($c->posMappings->pluck('pos_shop_id')->implode(',') ?: 'none')."\n";
foreach (DB::table('pos_installations')->get(['id', 'key', 'name', 'active']) as $i) echo 'installation '.json_encode($i)."\n";
echo "CRMLOOK=ok\n";
