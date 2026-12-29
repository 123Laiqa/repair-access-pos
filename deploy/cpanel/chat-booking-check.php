<?php
// Read-only: what the typed chat would answer in each shop when its owner asks to book a repair. Nothing is sent, opened or saved.
// Usage: php chat-booking-check.php /path/to/app
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (App\Models\User::where('ra_role', 'owner')->where('ra_status', 'active')->whereNotNull('ra_shop_id')->orderBy('ra_shop_id')->orderBy('id')->get()->unique('ra_shop_id') as $u) {
    foreach (['can you book iPhone 17 screen repair for n walk in customer', 'bok iphnoe 13 batery for walkin custmer'] as $say) {
        $t = microtime(true); $r = App\Services\AgentChat\RaAgentBooking::ask($u, $say);
        echo "shop $u->ra_shop_id | ".round((microtime(true) - $t) * 1000).' ms | '.($r ? str_replace(' Check it and save it yourself. Nothing is booked yet.', '', $r[0]).' | '.parse_url((string) $r[2], PHP_URL_QUERY) : 'NOT UNDERSTOOD')."\n";
    }
}
