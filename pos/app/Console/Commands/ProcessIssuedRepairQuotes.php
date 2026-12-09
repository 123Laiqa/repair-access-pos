<?php

namespace App\Console\Commands;

use App\Services\RaRepairQuoteIssuance as Issuance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Schema};

final class ProcessIssuedRepairQuotes extends Command
{
    protected $signature = 'ra:process-issued-repair-quotes {--limit=25} {--dry-run}';
    protected $description = 'Process newly issued customer quotations requested by the shop owner';

    public function handle(): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>100]]);
        if ($limit === false) return self::INVALID;
        if (!Schema::hasTable(Issuance::REQUESTS)) return self::SUCCESS;
        $ids = DB::table(Issuance::REQUESTS.' as i')->join(Issuance::DISPATCHES.' as d', 'd.id', '=', 'i.dispatch_id')
            ->whereColumn('d.ra_shop_id', 'i.ra_shop_id')->where('d.status', 'queued')->orderBy('i.id')->limit($limit)->pluck('i.id');
        $this->line('Selected '.$ids->count());
        if ($this->option('dry-run')) return self::SUCCESS;
        $failed = false;
        foreach ($ids as $id) {
            try {
                $status = Issuance::deliver((int) $id);
                if ($status === 'delivery_unknown') $failed = true;
            } catch (\Throwable $error) {
                report($error);
                $failed = true;
            }
        }
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
