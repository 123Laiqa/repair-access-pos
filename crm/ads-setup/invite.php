<?php
// Invites one person to the CRM with the "Google Ads setup" role only: they can add the Google Ads keys and link ad accounts,
// nothing else. Usage: invite.php <crm folder> <file with name on line 1 and email on line 2> [--check]
// The person's details stay in a private file on the server, never in this repository. Safe to run twice.
[$_, $crm, $file] = array_pad($argv, 3, '');
$check = in_array('--check', $argv, true);
$stop = function (string $m) { echo "FAIL: $m\n"; exit(1); };
$cfg = $crm.'/config/crm.php';
$code = @file_get_contents($cfg) ?: $stop('CRM settings file not found');
$line = "        'google_ads_setup' => ['Google Ads setup', 'Growth', ['admin.google_ads']],\n";
$anchor = "        'seo_specialist' => [";
if (!str_contains($code, "'google_ads_setup'")) {
    if (substr_count($code, $anchor) !== 1 || !str_contains($code, "'admin.google_ads' =>")) $stop('the CRM roles list looks different; nothing changed');
    if (!$check) {
        $new = str_replace($anchor, $line.$anchor, $code);
        file_put_contents($cfg.'.new', $new);
        exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($cfg.'.new').' 2>&1', $o, $rc);
        if ($rc !== 0) { unlink($cfg.'.new'); $stop('the new settings file did not pass its check; nothing changed'); }
        rename($cfg.'.new', $cfg);
        clearstatcache();
        if (function_exists('opcache_invalidate')) @opcache_invalidate($cfg, true);
        echo "role: added\n";
    } else echo "role: will be added\n";
} else echo "role: already there\n";
[$name, $email] = array_pad(array_map('trim', file($file, FILE_IGNORE_NEW_LINES) ?: []), 2, '');
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $stop('no valid name and email in the private file');

require $crm.'/vendor/autoload.php';
$app = require $crm.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['crm' => require $cfg]); // the saved settings may still be cached
use App\Models\{AuditLog, User};
use Illuminate\Support\Facades\{DB, Password};
echo 'email sending: '.config('mail.default').(in_array(config('mail.default'), ['log', 'array', null], true) ? ' (does not send)' : '')."\n";
$user = User::where('email', $email)->first();
echo 'account: '.($user ? 'already there, roles '.(implode(',', $user->roles()) ?: 'none') : 'new')."\n";
if ($check) { echo "CHECK=ok\n"; exit; }
if (in_array(config('mail.default'), ['log', 'array', null], true)) $stop('the CRM cannot send email; no account made');
if ($user) $stop('this email already has an account; nothing changed');
$user = DB::transaction(function () use ($name, $email) {
    $u = User::create(['name' => $name, 'email' => $email, 'department' => 'Growth', 'password' => Illuminate\Support\Str::password(32), 'status' => 'active']);
    $u->roleRows()->create(['role' => 'google_ads_setup']);
    AuditLog::record('user.created', $u, ['roles' => ['google_ads_setup'], 'teams' => []], null, 'Release tool, asked for by the owner');
    return $u;
});
$caps = User::find($user->id)->capabilities();
if ($caps !== ['admin.google_ads']) { $user->update(['status' => 'suspended']); $stop('the access came out wrong, so the account was suspended: '.implode(',', $caps)); }
echo "access: only Google Ads setup; two-step sign-in needed\n";
try { $sent = Password::sendResetLink(['email' => $email]) === Password::RESET_LINK_SENT; } catch (Throwable $e) { $sent = false; echo 'email error: '.get_class($e)."\n"; }
echo 'CRMINVITE='.($sent ? 'sent' : 'account made, email not sent')."\n";
