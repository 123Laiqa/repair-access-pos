<?php

namespace App\Console\Commands;

use App\Services\StorefrontDispatchNotice;
use App\Services\StorefrontInvoiceNotice;
use App\Services\StorefrontRefundNotice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ProcessStorefrontFinancialNotices extends Command
{
    protected $signature = 'ra:process-storefront-financial-notices {shop? : Limit to one shop} {--limit=25} {--dry-run}';
    protected $description = 'Process pending website collection invoices, settled refunds and dispatch notices';

    public function handle(): int
    {
        $shop = $this->argument('shop');
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false || ($shop !== null && !filter_var($shop, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]))) {
            $this->error('Use a positive shop ID and a limit from 1 to 100.');
            return self::INVALID;
        }

        $sources = [
            'dispatch' => [StorefrontDispatchNotice::class, 'request_id'],
            'invoice' => [StorefrontInvoiceNotice::class, 'request_id'],
            'refund' => [StorefrontRefundNotice::class, 'credit_note_id'],
        ];
        $pending = null;
        foreach ($sources as $kind => [$service, $key]) {
            if (!Schema::hasTable($service::TABLE)) continue;
            $query = DB::table($service::TABLE)->where('status', 'pending')
                ->select('created_at', 'id', 'ra_shop_id', $key.' as source_id')
                ->selectRaw('? as kind', [$kind]);
            if ($shop !== null) $query->where('ra_shop_id', (int)$shop);
            $pending = $pending === null ? $query : $pending->unionAll($query);
        }
        if ($pending === null) {
            $this->line('Selected 0');
            return self::SUCCESS;
        }
        $rows = DB::query()->fromSub($pending, 'notices')
            ->orderBy('created_at')->orderBy('id')->orderBy('kind')->limit($limit)->get();
        $this->line('Selected '.$rows->count());
        if ($this->option('dry-run')) return self::SUCCESS;
        $failed = false;
        foreach ($rows as $row) {
            try {
                [$service] = $sources[$row->kind];
                $status = $service::deliver((int)$row->ra_shop_id, (int)$row->source_id);
                $failed = $failed || $status === 'needs_review';
            } catch (\Throwable $error) {
                report($error);
                $failed = true;
            }
        }
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
