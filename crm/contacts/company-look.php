<?php
// Read-only: what each client already holds for company, notes, people, website and POS link. Usage: company-look.php <crm folder>. Contact details are shown as yes/no only.
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Client, Contact, PosMapping};
foreach (Client::withoutGlobalScopes()->orderBy('id')->get() as $c) {
    $p = Contact::where('client_id', $c->id)->orderBy('id')->get()->map(fn ($p) => $p->name.'/'.($p->role ?: '-').($p->email ? '/e' : '').($p->phone ? '/p' : ''))->implode('; ');
    echo "#$c->id | $c->legal_name | ".($c->trading_name ?: '-')." | $c->status | site ".($c->website ?: '-').' | e'.(int) (bool) $c->email.' p'.(int) (bool) $c->phone.' | pos '.(PosMapping::where('client_id', $c->id)->pluck('pos_shop_id')->implode(',') ?: '-')
        ." | $p | ".str_replace("\n", ' / ', preg_replace('/[^\s@]+@[^\s@]+|\+?\d[\d ]{8,}\d/', '…', mb_substr((string) $c->notes, 0, 220)))."\n";
}
echo "LOOK=ok\n";
