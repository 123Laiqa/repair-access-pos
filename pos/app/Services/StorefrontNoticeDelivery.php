<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\DB;

final class StorefrontNoticeDelivery
{
    public static function deliver(Builder $entry, callable $isEligible): string
    {
        $notice = DB::transaction(function () use ($entry, $isEligible) {
            $record = (clone $entry)->lockForUpdate()->first();
            if (!$record || $record->status !== 'pending') return null;
            $eligible = !\App\Support\TestCopy::is($record->ra_shop_id ?? null) && $isEligible($record);
            (clone $entry)->update(['status'=>$eligible ? 'sending' : 'suppressed', 'updated_at'=>now()]);
            return $eligible ? $record : null;
        }, 3);
        if ($notice) {
            try {
                $sent = \Illuminate\Support\Facades\Mail::raw($notice->body, function ($message) use ($notice) {
                    $message->to($notice->recipient)->subject($notice->subject);
                });
            } catch (\Throwable $error) {
                (clone $entry)->where('status', 'sending')->update(['status'=>'needs_review', 'updated_at'=>now()]);
                throw $error;
            }
            (clone $entry)->where('status', 'sending')->update(['status'=>$sent instanceof SentMessage ? 'accepted' : 'needs_review', 'updated_at'=>now()]);
        }
        return (string) ((clone $entry)->value('status') ?? 'missing');
    }

}
