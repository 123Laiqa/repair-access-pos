<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Sends one internal copy of a new booking to each of the shop's booking-copy
 * recipients (branch override, else shop list; the customer's own address is
 * never included). Each recipient gets at most one copy per booking, so
 * retries and replays never duplicate. Failures never block the booking.
 */
final class RaBookingCopies
{
    public function __construct(private RaWebsiteSettings $settings) {}

    /** @param array<string,string> $lines label => value shown in the copy */
    public function send(int $shopId, ?int $branchId, string $source, int $sourceId, string $reference, string $kind, ?string $customerEmail, array $lines, bool $singleRecipient=false,bool $recover=false): int
    {
        if (!config('ra_website.booking_copies_enabled') || !Schema::hasTable('ra_booking_copy_deliveries')) return 0;
        $recipients = $this->settings->recipientsFor($shopId, $branchId, $customerEmail);
        if (!$recipients) return 0;
        if ($singleRecipient) $recipients=array_slice($recipients,0,1);
        $shopName = (string) DB::table('ra_shops')->where('id', $shopId)->value('name');
        $branchName = $branchId ? (string) DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('id', $branchId)->value('name') : '';
        $subject = trim("New {$kind} booking {$reference}".($branchName !== '' ? " · {$branchName}" : ''));
        $text = ["{$shopName} — new {$kind} booking", "Reference: {$reference}"];
        if ($branchName !== '') $text[] = "Branch: {$branchName}";
        foreach ($lines as $label => $value) {
            if (trim((string) $value) !== '') $text[] = "{$label}: {$value}";
        }
        $text[] = '';
        $text[] = 'Internal copy for shop staff. Open the POS to review this booking.';
        $body = implode("\n", $text);

        if (\App\Support\TestCopy::is($shopId)) return 0;
        if ($recover) {
            $record=StorefrontRequests::table()->where('id',$sourceId)->where('ra_shop_id',$shopId)->where('ra_branch_id',$branchId)->first();
            if ($source!=='storefront' || !$record || $record->reference!==$reference || !RaPaidReceiptRecovery::eligible($record)) return 0;
        }
        $sent = 0;
        foreach ($recipients as $to) {
            $claimed = DB::table('ra_booking_copy_deliveries')->insertOrIgnore([
                'ra_shop_id' => $shopId, 'ra_branch_id' => $branchId, 'source' => $source, 'source_id' => $sourceId,
                'recipient' => $to, 'state' => $recover?'pending':'sending', 'created_at' => now(), 'updated_at' => now(),
            ]);
            if (!$recover && !$claimed) continue;
            $row = fn () => DB::table('ra_booking_copy_deliveries')->where('source', $source)->where('source_id', $sourceId)
                ->where('ra_shop_id',$shopId)->where('ra_branch_id',$branchId)->where('recipient', $to);
            $attempt=$recover?RaPaidReceiptRecovery::claim($row(),'state'):null;
            if ($recover && $attempt===null) continue;
            if ($recover && !RaPaidReceiptRecovery::transportConfigured()) {
                RaPaidReceiptRecovery::finish($row(),'state',$attempt,'failed');
                continue;
            }
            if ($recover && !RaPaidReceiptRecovery::begin($row(),'state',$attempt)) continue;
            try {
                $receipt=Mail::raw($body, fn ($m) => $m->to($to)->subject($subject));
                if ($recover && $receipt===null) {
                    RaPaidReceiptRecovery::finish($row(),'state',$attempt,'failed');
                    continue;
                }
                if ($recover) RaPaidReceiptRecovery::finish($row(),'state',$attempt,'sent',['sent_at'=>now(),'updated_at'=>now()]);
                else $row()->update(['state' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
                $sent++;
            } catch (\Throwable $e) {
                if ($recover) RaPaidReceiptRecovery::finish($row(),'state',$attempt,
                    RaPaidReceiptRecovery::failureState($e,true),['updated_at'=>now()]);
                else $row()->update(['state' => 'failed', 'updated_at' => now()]);
                report(new \RuntimeException("Booking copy failed for {$reference} (".get_class($e).')'));
            }
        }
        return $sent;
    }

    /** Only called on an eligible paid storefront record. Disabled preferences remain authoritative. */
    public function complete(object $record): bool
    {
        if (!config('ra_website.booking_copies_enabled') || !Schema::hasTable('ra_booking_copy_deliveries')) return true;
        $recipients=$this->settings->recipientsFor((int)$record->ra_shop_id,(int)$record->ra_branch_id,$record->customer_email);
        if (!empty(json_decode($record->details,true)['single_booking_copy'])) $recipients=array_slice($recipients,0,1);
        foreach ($recipients as $to) {
            $state=DB::table('ra_booking_copy_deliveries')->where('source','storefront')->where('source_id',$record->id)
                ->where('ra_shop_id',$record->ra_shop_id)->where('ra_branch_id',$record->ra_branch_id)->where('recipient',$to)->value('state');
            if (!RaPaidReceiptRecovery::terminal((string)$state)) return false;
        }
        return true;
    }
}
