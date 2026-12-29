<?php

namespace App\Services;

use App\Models\{RaBranch, User};
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\{DB, Schema};

final class RaRepairQuoteIssuance
{
    public const REQUESTS = 'ra_repair_quote_issue_requests';
    public const DISPATCHES = 'ra_repair_quote_email_dispatches';

    public static function enabled(int $shop, bool $lock = false): bool
    {
        if (!Schema::hasTable(WebsiteReceiptPreferences::TABLE)) return false;
        $settings = WebsiteReceiptPreferences::row($shop, 'quote', $lock);
        return !empty($settings['issue_on_save']) && $settings['enabled']
            && RaShopFeatures::allows($shop, WebsiteReceiptPreferences::FEATURE);
    }

    /** Called inside the quote creation transaction after locking this repair. */
    public static function reserve(object $repair, User $owner, array $data, int $pence): ?int
    {
        abort_unless($owner->ra_role === 'owner', 403);
        $shop = (int) $repair->ra_shop_id;
        $recipient = trim($data['expected_recipient']);
        $fingerprint = RaRepairQuoteMail::fingerprint([
            'shop'=>$shop, 'branch'=>(int) $repair->ra_branch_id, 'repair'=>(int) $repair->id,
            'actor'=>(int) $owner->id, 'recipient'=>$recipient, 'amount'=>$pence,
            'description'=>$data['description'], 'valid_until'=>$data['valid_until'] ?? null,
        ]);
        abort_unless(Schema::hasTable(self::REQUESTS), 503);
        $key = strtolower($data['issue_request_key']);
        $identity = ['ra_shop_id'=>$shop, 'request_key'=>$key];
        $inserted = DB::table(self::REQUESTS)->insertOrIgnore($identity + [
            'request_sha256'=>$fingerprint, 'ra_repair_id'=>$repair->id, 'ra_customer_id'=>$repair->ra_customer_id,
            'created_at'=>now(), 'updated_at'=>now(),
        ]);
        $row = DB::table(self::REQUESTS)->where($identity)->lockForUpdate()->first();
        abort_unless($row && hash_equals($row->request_sha256, $fingerprint), 409, 'This form was already used for different quote terms.');
        if (!$inserted) {
            abort_unless($row->dispatch_id && $row->ra_repair_quote_version_id, 409, 'Quote submission is still processing.');
            return null;
        }
        abort_unless(self::enabled($shop, true), 403, 'Quote email on issue is disabled for this shop.');
        $customer = DB::table('ra_customers')->where('id', $repair->ra_customer_id)->where('ra_shop_id', $shop)->sharedLock()->first();
        abort_unless($customer && trim((string) $customer->email) === $recipient && filter_var($recipient, FILTER_VALIDATE_EMAIL),
            409, 'The quote recipient changed. Reload the repair before issuing the quotation.');
        return (int) $row->id;
    }

    public static function record(int $requestId, object $repair, int $quoteId, User $owner): void
    {
        $shop = (int) $repair->ra_shop_id;
        $customer = DB::table('ra_customers')->where('id', $repair->ra_customer_id)->where('ra_shop_id', $shop)->firstOrFail();
        $quote = DB::table('ra_repair_quote_versions')->where('id', $quoteId)->where('ra_repair_id', $repair->id)->firstOrFail();
        $snapshot = RaRepairQuoteMail::snapshot(compact('shop','repair','customer','quote'), true);
        $dispatch = DB::table(self::DISPATCHES)->insertGetId([
            'ra_shop_id'=>$shop, 'ra_branch_id'=>$repair->ra_branch_id, 'ra_repair_id'=>$repair->id,
            'ra_repair_quote_version_id'=>$quoteId, 'recipient_email'=>$snapshot['to'],
            'snapshot_json'=>json_encode($snapshot, JSON_THROW_ON_ERROR), 'snapshot_sha256'=>RaRepairQuoteMail::fingerprint($snapshot),
            'status'=>'queued', 'sent_by'=>$owner->id, 'created_at'=>now(), 'updated_at'=>now(),
        ]);
        DB::table(self::REQUESTS)->where('id', $requestId)->update([
            'ra_repair_quote_version_id'=>$quoteId, 'dispatch_id'=>$dispatch, 'updated_at'=>now(),
        ]);
    }

    public static function deliver(int $issueId): string
    {
        $claim = DB::transaction(function () use ($issueId) {
            $issue = DB::table(self::REQUESTS)->where('id', $issueId)->first();
            if (!$issue || !$issue->dispatch_id) return 'missing';
            $shop = (int) $issue->ra_shop_id;
            $repair = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $issue->ra_repair_id)->lockForUpdate()->first();
            $entry = DB::table(self::DISPATCHES)->where('id', $issue->dispatch_id)->where('ra_shop_id', $shop)
                ->where('ra_repair_id', $issue->ra_repair_id)->where('ra_repair_quote_version_id', $issue->ra_repair_quote_version_id)
                ->lockForUpdate()->first();
            if (!$entry || $entry->status !== 'queued') return $entry->status ?? 'missing';

            $quote = DB::table('ra_repair_quote_versions')->where('ra_shop_id', $shop)->where('ra_repair_id', $issue->ra_repair_id)
                ->where('ra_branch_id', $entry->ra_branch_id)->where('id', $issue->ra_repair_quote_version_id)->sharedLock()->first();
            $customer = DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $issue->ra_customer_id)->sharedLock()->first();
            $owner = User::query()->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->where('id', $entry->sent_by)->first();
            $latest = DB::table('ra_repair_quote_versions')->where('ra_shop_id', $shop)->where('ra_repair_id', $issue->ra_repair_id)->max('version');
            $current = $repair && $quote && $customer && $owner && $quote->status === 'awaiting_decision'
                && (int) $quote->version === (int) $latest && (int) $repair->ra_customer_id === (int) $customer->id
                && (int) $repair->ra_branch_id === (int) $entry->ra_branch_id
                && !in_array($repair->status, ['completed','collected','cancelled'], true)
                && (!$quote->valid_until || $quote->valid_until >= now('Europe/London')->toDateString())
                && DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists()
                && RaBranch::availableTo($owner)->whereKey($repair->ra_branch_id)->exists()
                && self::enabled($shop, true) && !\App\Support\TestCopy::is($shop);
            if ($current) {
                $fresh = RaRepairQuoteMail::snapshot(compact('shop','repair','customer','quote'), true);
                $current = $fresh['to'] === $entry->recipient_email
                    && hash_equals($entry->snapshot_sha256, RaRepairQuoteMail::fingerprint($fresh));
            }
            $dispatch = DB::table(self::DISPATCHES)->where('id', $entry->id);
            if (!$current) {
                $dispatch->update(['status'=>'suppressed', 'finished_at'=>now(), 'updated_at'=>now()]);
                return 'suppressed';
            }
            $dispatch->update(['status'=>'sending', 'sending_at'=>now(), 'updated_at'=>now()]);
            return ['id'=>(int) $entry->id, 'snapshot'=>$fresh];
        }, 3);
        return is_array($claim) ? RaRepairQuoteMail::sendClaimed($claim['id'], $claim['snapshot']) : $claim;
    }
}
