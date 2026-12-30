<?php
// Read-only: the POS's own shop ids, names and website domains, to link CRM clients to the right shop. No people, no contact details.
require $argv[1].'/vendor/autoload.php'; (require $argv[1].'/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};
foreach (DB::table('ra_shops')->orderBy('id')->get() as $s) {
    $b = DB::table('ra_branches')->where('ra_shop_id', $s->id)->get();
    echo "shop {$s->id} | {$s->name} | ".($s->status ?? '')." | postcodes ".$b->pluck('postcode')->filter()->implode(',').' | '.implode(',', array_filter([$s->website ?? null, $s->domain ?? null]))."\n";
}
