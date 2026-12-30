<?php
// Read-only: one client with its contacts, picked by website domain. Usage: one-email-look.php <crm folder> <domain>
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Client, Contact, PosMapping}; use Illuminate\Support\Facades\Schema;
foreach (Client::withoutGlobalScopes()->where('website', 'like', '%'.$argv[2].'%')->orWhere('email', 'like', '%'.$argv[2])->get() as $c) { echo json_encode($c->only(['id', 'legal_name', 'trading_name', 'email', 'website', 'status'])).' pos '.json_encode(PosMapping::where('client_id', $c->id)->get()->toArray())."\n"; foreach (Contact::where('client_id', $c->id)->get() as $p) echo '  '.json_encode($p->getAttributes())."\n"; }
echo implode(' ', Schema::getColumnListing('contacts'))."\n";
foreach (Client::withoutGlobalScopes()->get(['id', 'legal_name', 'trading_name', 'website']) as $c) if (preg_match('/ifix|repair any|irepair|mobile whiz|i can fix/i', "$c->legal_name $c->trading_name $c->website")) echo "#$c->id $c->legal_name | $c->trading_name | $c->website\n";
echo "LOOK=ok\n";
