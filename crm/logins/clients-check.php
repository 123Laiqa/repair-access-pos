<?php
// Read-only: compares every row of the private customer file with what the CRM holds, and opens each client page as the employee. Prints names only when something differs.
[$_, $crm, $file, $person] = $argv;
require $crm.'/vendor/autoload.php';
$app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Client, User};
config(['session.driver' => 'array']); $k = $app->make(Illuminate\Contracts\Http\Kernel::class);
$bad = $ok = $wait = $pages = 0;
foreach (json_decode(file_get_contents($file), true) as $r) {
    $c = Client::with('branches', 'contacts', 'posMappings')->get()->first(fn ($c) => $c->displayName() === $r['shop'] && str_starts_with((string) $c->notes, 'Customer status:'));
    if (!$c) { $wait++; continue; }
    $same = $c->notes === $r['notes'] && $c->status === $r['status'] && $c->legal_name === ($r['company'] ?: $r['shop'])
        && $c->branches->map(fn ($b) => [$b->name, $b->address, $b->postcode])->all() === array_map('array_values', $r['branches'])
        && $c->contacts->map(fn ($p) => [$p->name, (string) $p->email, (string) $p->phone])->all() === array_map('array_values', $r['contacts'])
        && $c->contacts->every(fn ($p) => !$p->marketing_consent && !$p->job_title) && $c->posMappings->pluck('pos_shop_id')->all() === array_values(array_filter([$r['pos_shop_id']]));
    if ($same) $ok++; else { $bad++; echo "DIFFERENT: {$r['shop']}\n"; }
    auth()->login(User::find($person)); if ($k->handle(Illuminate\Http\Request::create("/clients/{$c->id}"))->getStatusCode() === 200) $pages++; else echo "PAGE FAILED: {$r['shop']}\n";
}
echo "same as the file $ok, different $bad, not added by this load $wait, pages opened by the employee $pages\nCLIENTSCHECK=".($bad || $pages !== $ok ? 'look' : 'ok')."\n";
