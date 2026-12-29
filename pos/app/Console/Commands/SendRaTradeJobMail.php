<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Trade email sender. Manual approval required for all real sending. */
class SendRaTradeJobMail extends Command
{
    protected $signature = 'ra:trade-send-mail
        {--limit=20 : Maximum number of emails in a reviewed bulk batch}
        {--id= : Send only this pending outbox ID}
        {--retry-id= : Manually retry one failed outbox ID}
        {--approve-bulk : Explicitly authorise sending a reviewed pending batch}
        {--dry-run : Show status counts without sending}
        {--orders : Work on the trade order outbox instead of the trade job outbox}
        {--auto : Scheduler mode: send pending trade job and order emails, only while RA_TRADE_MAIL_AUTO_SEND is on}';

    protected $description = 'Safely send reviewed trade email outbox entries';

    public function handle(): int
    {
        if ($this->option('auto')) {
            return $this->auto();
        }
        $table = $this->option('orders') ? 'ra_trade_order_mail_outbox' : 'ra_trade_mail_outbox';
        $limit = max(1, min(100, (int) $this->option('limit')));
        $singleId = $this->option('id');
        $retryId = $this->option('retry-id');
        $bulk = (bool) $this->option('approve-bulk');
        $dryRun = (bool) $this->option('dry-run');

        if ($singleId !== null && $retryId !== null) {
            $this->error('Choose either --id or --retry-id, not both.');
            return self::FAILURE;
        }
        if ($dryRun) {
            $counts = DB::table($table)
                ->select('status', DB::raw('COUNT(*) AS total'))
                ->groupBy('status')->pluck('total', 'status');
            foreach ($counts as $status => $total) {
                $this->line($status.': '.$total);
            }
            $this->info('DRY RUN: No records changed and no emails sent.');
            return self::SUCCESS;
        }

        if ($singleId !== null || $retryId !== null) {
            $raw = $singleId !== null ? $singleId : $retryId;
            if (!ctype_digit((string) $raw) || (int) $raw < 1) {
                $this->error('A positive numeric outbox ID is required.');
                return self::FAILURE;
            }
            $ids = [(int) $raw];
            $expected = $retryId !== null ? 'failed' : 'pending';
        } elseif ($bulk) {
            $ids = DB::table($table)
                ->where('status', 'pending')->orderBy('id')->limit($limit)->pluck('id')->all();
            $expected = 'pending';
        } else {
            $this->warn('SAFE MODE: Sending blocked. Review recipient and subject; use --id=N for one pending email, --retry-id=N for one failed email, or --approve-bulk for a reviewed batch.');
            $this->info('Run --dry-run to inspect status counts.');
            return self::SUCCESS;
        }

        [$sent, $failed] = $this->sendRows($table, $ids, $expected);
        $this->info('Sent='.$sent.' Failed='.$failed.'. No automatic retry of failed/sending rows.');
        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** Scheduler mode (every five minutes). Does nothing unless RA_TRADE_MAIL_AUTO_SEND is on. Failed rows are never retried here. */
    private function auto(): int
    {
        if (!config('ra_trade_tracking.mail_auto_send')) {
            $this->line('Trade email auto-send is off.');
            return self::SUCCESS;
        }
        $batch = max(1, min(100, (int) config('ra_trade_tracking.mail_batch', 20)));
        $total = [0, 0];
        foreach (['ra_trade_mail_outbox', 'ra_trade_order_mail_outbox'] as $table) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($table)) continue;
            $ids = DB::table($table)->where('status', 'pending')->orderBy('id')->limit($batch)->pluck('id')->all();
            [$s, $f] = $this->sendRows($table, $ids, 'pending');
            $total[0] += $s;
            $total[1] += $f;
        }
        $this->info('Sent='.$total[0].' Failed='.$total[1].'.');
        return self::SUCCESS;
    }

    private function sendRows(string $table, array $ids, string $expected): array
    {
        $sent = 0;
        $failed = 0;
        foreach ($ids as $id) {
            // Single atomic conditional claim prevents two workers claiming the same row.
            $claimed = DB::table($table)->where('id', $id)
                ->where('status', $expected)
                ->update([
                    'status' => 'sending',
                    'attempts' => DB::raw('attempts + 1'),
                    'updated_at' => now(),
                ]);
            if (!$claimed) {
                $this->warn('Skipped outbox #'.$id.' (not '.$expected.' or already claimed).');
                continue;
            }

            $row = DB::table($table)->where('id', $id)->first();
            try {
                $from = isset($row->job_id) ? DB::table('ra_trade_jobs')->where('id', $row->job_id)->first() : DB::table('ra_trade_orders')->where('id', $row->trade_order_id ?? 0)->first();
                if (\App\Support\TestCopy::is($from->sender_shop_id ?? $from->trader_shop_id ?? null)) throw new \RuntimeException(\App\Support\TestCopy::NO);
                if (!$row || !filter_var($row->recipient_email, FILTER_VALIDATE_EMAIL)) {
                    throw new \RuntimeException('Missing or invalid recipient email.');
                }
                Mail::raw($row->body, function ($message) use ($row) {
                    $message->to($row->recipient_email)->subject($row->subject);
                });
                DB::table($table)->where('id', $id)->where('status', 'sending')
                    ->update(['status' => 'sent', 'sent_at' => now(), 'last_error' => null, 'updated_at' => now()]);
                $sent++;
            } catch (\Throwable $e) {
                DB::table($table)->where('id', $id)->where('status', 'sending')
                    ->update(['status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 1000), 'updated_at' => now()]);
                $this->warn('Outbox #'.$id.' failed; manual review required.');
                $failed++;
            }
        }
        return [$sent, $failed];
    }
}
