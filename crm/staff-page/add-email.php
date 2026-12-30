<?php
// Gives one person a second sign-in address. Usage: add-email.php <crm folder> <user id> <email>. Safe to run again.
[$_, $crm, $id, $email] = $argv; require $crm.'/vendor/autoload.php';
$app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$u = App\Models\User::findOrFail((int) $id);
if (in_array($email, App\Services\SignInEmail::others($u), true)) exit("SECONDEMAIL=ok (already there)\n");
if (App\Services\SignInEmail::taken($email)) exit("SECONDEMAIL=no: in use\n");
Illuminate\Support\Facades\DB::table('user_sign_in_emails')->insert(['user_id' => $u->id, 'email' => strtolower($email), 'created_at' => now(), 'updated_at' => now()]);
App\Models\AuditLog::record('user.sign_in_email_added', $u, ['email' => $email], null, 'System');
echo App\Services\SignInEmail::main($email) === $u->email ? "SECONDEMAIL=ok\n" : "SECONDEMAIL=no\n";
