<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Receipt delivery is separate from payment settlement. Pending/failed work and stale
 * pre-transport claims can retry; a stale transport-in-progress is ambiguous, so stop
 * and expose "uncertain" rather than potentially mail a second receipt. Never reopen payment.
 */
final class RaPaidReceiptRecovery
{
    public const MAX_ATTEMPTS = 3;
    public const STALE_MINUTES = 20;
    public const BATCH_SIZE = 50;
    /** Shops that had recovery from its first release. The others only recover a payment made in the last day, never a backlog. */
    private const FIRST_SHOPS = [3,27];
    private const LATER_HOURS = 24;

    /** Every shop with a verified test website. */
    private static function shops(): array
    {
        return array_values(array_unique(array_column(RaQuickModels::VERIFIED,0)));
    }

    public static function eligible(object $row): bool
    {
        try {
            $p = RaCollectionOnlinePay::snapshot($row);
            $shop = (int)$row->ra_shop_id;
            $branch = (int)$row->ra_branch_id;
            if (!in_array($shop,self::shops(),true) || !$p || !RaTestwebPaymentReview::recorded($row,$p)
                || (RaQuickModels::VERIFIED[$p['host']??'']??null)!==[$shop,$branch]
                || !RaInlineRepairCheckout::pinned($p)
                || !in_array($row->kind,['repair','buy'],true)
                || in_array($row->status,['awaiting_payment','cancelled'],true)
                || ($p['mode']??null)!=='live' || ($p['status']??null)!=='paid'
                || !preg_match('/^acct_[A-Za-z0-9]+$/D',(string)($p['stripe_account']??''))
                || !preg_match('/^cs_live_[A-Za-z0-9]+$/D',(string)($p['session_id']??''))
                || !preg_match('/^pi_[A-Za-z0-9]+$/D',(string)($p['payment_intent']??''))
                || !preg_match($row->kind==='repair'?'/^REP-[A-F0-9]{12}$/D':'/^ORD-[A-F0-9]{12}$/D',(string)$row->reference)
                || !in_array($p['choice']??null,['deposit','full'],true)
                || !is_int($p['amount_pence']??null) || !is_int($p['paid_pence']??null)
                || $p['paid_pence']<30 || $p['amount_pence']!==$p['paid_pence']
                || $p['paid_pence']!==RaCollectionOnlinePay::amount((int)$row->total_pence,$p['choice'])
                || !is_string($p['paid_at']??null) || !preg_match('/^\d{4}-\d{2}-\d{2}T/',$p['paid_at'])
                || (!in_array($shop,self::FIRST_SHOPS,true)
                    && \Illuminate\Support\Carbon::parse($p['paid_at'])->lt(now()->subHours(self::LATER_HOURS)))
                || !DB::table('ra_branches')->where('id',$branch)->where('ra_shop_id',$shop)->exists()
                || \App\Support\TestCopy::is($shop)) return false;
            $key=RaCollectionOnlinePay::paymentKey($row);
            $auditAction=match($key) {
                'collection_payment'=>'collection.payment_verified',
                'repair_payment'=>'repair.payment_verified',
                'online_payment'=>'storefront.paid_online',
            };
            if (!DB::table('ra_audit_logs')->where('ra_shop_id',$shop)->where('action',$auditAction)
                ->where('details->reference',$row->reference)
                ->where('details->'.($key==='online_payment'?'amount_pence':'paid_pence'),$p['paid_pence'])->exists()) return false;
            if ($row->kind==='repair') {
                $balance=(int)$row->total_pence-$p['paid_pence'];
                return DB::table('ra_public_repair_requests')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)
                    ->where('reference',$row->reference)->where('payment_state',$balance===0?'paid':'part_paid')->exists();
            }
            return true;
        } catch (\Throwable) { return false; }
    }

    /** Each caller scopes the query to its exact immutable receipt or recipient. */
    public static function claim(Builder $query, string $stateColumn,bool $immediateRetry=false): ?int
    {
        return DB::transaction(function () use ($query,$stateColumn,$immediateRetry) {
            $row=(clone $query)->lockForUpdate()->first();
            if (!$row) return null;
            $state=$row->{$stateColumn};
            $at=$row->receipt_claimed_at ?? $row->updated_at;
            $stale=$at===null || \Illuminate\Support\Carbon::parse($at)->lte(now()->subMinutes(self::STALE_MINUTES));
            if ($state==='sending' && $stale) {
                (clone $query)->update([$stateColumn=>'uncertain']);
                return null;
            }
            if (!(in_array($state,['pending','failed'],true) || ($state==='claimed' && $stale))) return null;
            if ($state==='failed' && !$immediateRetry && $row->receipt_claimed_at!==null && !$stale) return null;
            $attempt=(int)$row->receipt_attempts+1;
            if ($attempt>self::MAX_ATTEMPTS) {
                (clone $query)->update([$stateColumn=>'exhausted']);
                return null;
            }
            (clone $query)->update([$stateColumn=>'claimed','receipt_attempts'=>$attempt,'receipt_claimed_at'=>now()]);
            return $attempt;
        },3);
    }

    public static function begin(Builder $query,string $stateColumn,int $attempt): bool
    {
        return (clone $query)->where('receipt_attempts',$attempt)->where($stateColumn,'claimed')
            ->update([$stateColumn=>'sending','receipt_claimed_at'=>now()])===1;
    }

    public static function finish(Builder $query,string $stateColumn,int $attempt,string $state,array $extra=[]): void
    {
        $prior=['claimed','sending'];
        if (in_array($state,['accepted','sent'],true)) $prior[]='uncertain';
        (clone $query)->where('receipt_attempts',$attempt)->whereIn($stateColumn,$prior)
            ->update([$stateColumn=>$state]+$extra);
    }

    public static function transportConfigured(): bool
    {
        return in_array(config('mail.mailers.'.config('mail.default').'.transport'),
            ['smtp','sendmail','ses','postmark','mailgun','resend'],true);
    }

    public static function failureState(\Throwable $error,bool $begun): string
    {
        if (!$begun) return 'failed';
        // Only demonstrable pre-transport failures can be retried. Transport errors and
        // callbacks after acceptance may conceal an already accepted message.
        if ($error instanceof \Symfony\Component\Mailer\Exception\TransportExceptionInterface) return 'uncertain';
        foreach ($error->getTrace() as $frame)
            if (($frame['class']??null)===\Illuminate\Mail\Mailer::class
                && in_array($frame['function']??null,['shouldSendMessage','addContent','parseView','createMessage'],true)) return 'failed';
        return 'uncertain';
    }

    public static function terminal(string $state): bool
    {
        return in_array($state,['accepted','sent','disabled','uncertain','exhausted'],true);
    }

    /**
     * Limit each scheduler tick; rotate by checked time to avoid starving other shops.
     * Terminal marker is set only after the customer and currently entitled copies finish.
     */
    public static function sweep(): array
    {
        $stats=['checked'=>0,'finished'=>0,'skipped'=>0,'errors'=>0];
        $rows=StorefrontRequests::table()->whereIn('ra_shop_id',self::shops())->whereIn('kind',['repair','buy'])
            ->whereNotIn('status',['awaiting_payment','cancelled'])->whereNull('receipt_recovery_done_at')
            ->where(function($q) {
                $q->whereNull('receipt_recovery_checked_at')->orWhere('receipt_recovery_checked_at','<=',now()->subMinutes(5));
            })->where(function($q) {
                foreach (['collection_payment','repair_payment','online_payment'] as $key)
                    $q->orWhere(function($p) use ($key) {
                        $p->where("details->{$key}->mode",'live')->where("details->{$key}->status",'paid')
                            ->whereNotNull("details->{$key}->stripe_account");
                    });
            })->orderBy('receipt_recovery_checked_at')->orderBy('id')->limit(self::BATCH_SIZE)->get();
        foreach ($rows as $row) {
            $scope=StorefrontRequests::table()->where('id',$row->id)->where('ra_shop_id',$row->ra_shop_id)->where('ra_branch_id',$row->ra_branch_id);
            // Scheduling metadata only; do not alter a receipt or payment on failing validation.
            $scope->update(['receipt_recovery_checked_at'=>now()]);
            if (!self::eligible($row)) { $stats['skipped']++; continue; }
            $stats['checked']++;
            try {
                StorefrontRequests::notifyAccepted($row);
                if (self::terminal((string)$scope->value('email_state')) && app(RaBookingCopies::class)->complete($row)) {
                    $scope->update(['receipt_recovery_done_at'=>now()]);
                    $stats['finished']++;
                }
            } catch (\Throwable $e) { $stats['errors']++; report($e); }
        }
        return $stats;
    }
}
