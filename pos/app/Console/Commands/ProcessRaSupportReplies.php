<?php

namespace App\Console\Commands;

use App\Services\SupportReplyNotice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ProcessRaSupportReplies extends Command
{
    protected $signature = 'ra:process-support-replies {shop? : Limit to one shop} {--limit=25} {--dry-run}';
    protected $description = 'Deliver opted-in support reply notices to verified customer accounts';

    public function handle(): int
    {
        $shop = $this->argument('shop');
        $positiveId = ['options' => ['min_range' => 1]];
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false || ($shop !== null && filter_var($shop, FILTER_VALIDATE_INT, $positiveId) === false)) {
            $this->error('Use a positive shop ID and a batch size from 1 to 100.');
            return self::INVALID;
        }
        if (!Schema::hasTable(SupportReplyNotice::TABLE)) {
            $this->line('Selected 0');
            return self::SUCCESS;
        }
        $pending = DB::table(SupportReplyNotice::TABLE)->where('status', 'pending');
        if ($shop !== null) {
            $pending->where('ra_shop_id', (int) $shop);
        }
        $rows = $pending->orderBy('id')->limit($limit)->get(['ra_shop_id', 'message_id']);
        $this->line('Selected '.$rows->count());
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }
        $failed = false;
        foreach ($rows as $row) {
            try {
                $status = SupportReplyNotice::deliver((int) $row->ra_shop_id, (int) $row->message_id);
                $failed = $failed || $status === 'needs_review';
            } catch (\Throwable $error) {
                report($error);
                $failed = true;
            }
        }
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
