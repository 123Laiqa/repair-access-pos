<?php

namespace App\Services;

use App\Support\RaQuoteValidity;
use Illuminate\Support\Facades\{Crypt, DB, Schema};
use Illuminate\Support\Str;

/** Repair tracking pages and quote approval links that open without a customer sign-in. */
final class RaCustomerLinks
{
    public const TABLE = 'ra_repair_customer_links';

    public static function available(): bool
    {
        return (bool) config('ra_customer_comms.links_enabled') && Schema::hasTable(self::TABLE);
    }

    private static function make(object $repair, string $purpose, ?int $quoteId, ?int $userId, int $days): string
    {
        $token = Str::random(43);
        DB::table(self::TABLE)->insert([
            'ra_shop_id' => $repair->ra_shop_id, 'ra_branch_id' => $repair->ra_branch_id, 'ra_repair_id' => $repair->id,
            'purpose' => $purpose, 'ra_repair_quote_version_id' => $quoteId,
            'token_hash' => hash('sha256', $token), 'token_encrypted' => Crypt::encryptString($token),
            'expires_at' => now()->addDays(max(1, $days)), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $token;
    }

    private static function active(object $repair, string $purpose, ?int $quoteId = null): ?object
    {
        return DB::table(self::TABLE)->where('ra_shop_id', $repair->ra_shop_id)->where('ra_repair_id', $repair->id)
            ->where('purpose', $purpose)->when($quoteId, fn ($q) => $q->where('ra_repair_quote_version_id', $quoteId))
            ->whereNull('revoked_at')->where('expires_at', '>', now())->orderByDesc('id')->first();
    }

    /** Tracking URL for this repair, made on first use. Null when links are switched off. */
    public static function trackingUrl(object $repair, ?int $userId): ?string
    {
        if (!self::available()) return null;
        $row = self::active($repair, 'track');
        $token = $row ? Crypt::decryptString($row->token_encrypted)
            : self::make($repair, 'track', null, $userId, (int) config('ra_customer_comms.link_days', 90));
        return route('ra.public.track', $token);
    }

    /** Link for the latest quote that waits for the customer's decision. */
    public static function quoteUrl(object $repair, int $userId): string
    {
        abort_unless(self::available(), 403, 'Customer links are switched off.');
        $quote = RaQuoteValidity::versions()->where('quote.ra_shop_id', $repair->ra_shop_id)->where('quote.ra_repair_id', $repair->id)
            ->orderByDesc('quote.version')->first();
        abort_unless($quote && $quote->decision_status === 'awaiting_decision', 409, 'There is no quote waiting for the customer’s decision.');
        $row = self::active($repair, 'quote', (int) $quote->id);
        if ($row) return route('ra.public.quote', Crypt::decryptString($row->token_encrypted));
        $days = (int) config('ra_customer_comms.quote_link_days', 14);
        if ($quote->valid_until) $days = max(1, min($days, (int) now('Europe/London')->startOfDay()->diffInDays($quote->valid_until) + 1));
        return route('ra.public.quote', self::make($repair, 'quote', (int) $quote->id, $userId, $days));
    }

    public static function revoke(object $repair, string $purpose): int
    {
        return DB::table(self::TABLE)->where('ra_shop_id', $repair->ra_shop_id)->where('ra_repair_id', $repair->id)
            ->where('purpose', $purpose)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    public static function resolve(string $token, string $purpose): ?object
    {
        if (!self::available() || strlen($token) !== 43 || !ctype_alnum($token)) return null;
        $link = DB::table(self::TABLE)->where('token_hash', hash('sha256', $token))->where('purpose', $purpose)
            ->whereNull('revoked_at')->where('expires_at', '>', now())->first();
        if (!$link) return null;
        $ok = DB::table('ra_shops')->where('id', $link->ra_shop_id)->where('status', 'approved')->exists()
            && DB::table('ra_repairs')->where('id', $link->ra_repair_id)->where('ra_shop_id', $link->ra_shop_id)
                ->where('ra_branch_id', $link->ra_branch_id)->exists();
        if (!$ok) return null;
        DB::table(self::TABLE)->where('id', $link->id)->update(['last_viewed_at' => now()]);
        return $link;
    }

    /** What the customer sees: no customer name, phone, email, IMEI or staff notes. */
    public static function page(object $link): array
    {
        $repair = DB::table('ra_repairs')->where('id', $link->ra_repair_id)->first();
        $shop = DB::table('ra_shops')->where('id', $link->ra_shop_id)->first(['name', 'logo_path', 'phone']);
        $branch = DB::table('ra_branches')->where('id', $link->ra_branch_id)->first(['name', 'address', 'city', 'postcode', 'phone', 'opening_hours']);
        $timeline = DB::table('ra_repair_events')->where('ra_repair_id', $repair->id)
            ->where(fn ($q) => $q->whereNull('old_status')->orWhereColumn('old_status', '!=', 'new_status'))
            ->orderBy('id')->get(['new_status', 'created_at'])
            ->map(fn ($e) => ['label' => ucfirst(RaSms::STATUS_LABELS[$e->new_status] ?? str_replace('_', ' ', $e->new_status)), 'at' => $e->created_at]);
        $quote = RaQuoteValidity::versions()->where('quote.ra_repair_id', $repair->id)->where('quote.ra_shop_id', $link->ra_shop_id)
            ->orderByDesc('quote.version')->first();
        $pay = RaRepairPayLinks::available()
            ? DB::table('ra_repair_pay_links')->where('ra_repair_id', $repair->id)->where('ra_shop_id', $link->ra_shop_id)
                ->where('status', 'open')->where('expires_at', '>', now())->orderBy('id')->get()
                ->map(fn ($p) => ['description' => $p->description, 'amount_pence' => (int) $p->amount_pence,
                    'url' => route('ra.public.pay', Crypt::decryptString($p->token_encrypted))])
            : collect();
        return [
            'reference' => 'RA-R'.$repair->id,
            'device' => trim($repair->device_brand.' '.$repair->device_model),
            'status' => ucfirst(RaSms::STATUS_LABELS[$repair->status] ?? str_replace('_', ' ', $repair->status)),
            'status_key' => $repair->status,
            'due_date' => $repair->due_date,
            'shop' => $shop, 'branch' => $branch, 'timeline' => $timeline,
            'quote' => $quote ? ['version' => (int) $quote->version, 'amount_pence' => (int) $quote->amount_pence,
                'description' => $quote->description, 'status' => $quote->decision_status, 'valid_until' => $quote->valid_until] : null,
            'pay' => $pay,
        ];
    }

    /** Customer approves or declines the quote the link was made for. */
    public static function decide(object $link, string $decision, ?string $note): string
    {
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 422);
        return DB::transaction(function () use ($link, $decision, $note) {
            $repair = DB::table('ra_repairs')->where('id', $link->ra_repair_id)->where('ra_shop_id', $link->ra_shop_id)->lockForUpdate()->first();
            $quote = RaQuoteValidity::versions()->where('quote.id', $link->ra_repair_quote_version_id)
                ->where('quote.ra_repair_id', $link->ra_repair_id)->where('quote.ra_shop_id', $link->ra_shop_id)->lockForUpdate()->first();
            if (!$repair || !$quote) return 'missing';
            if ($quote->decision_status === 'expired') return 'expired';
            if ($quote->status !== 'awaiting_decision') return 'already';
            $latest = (int) DB::table('ra_repair_quote_versions')->where('ra_repair_id', $repair->id)->max('version');
            if ($latest !== (int) $quote->version) return 'superseded';
            if (in_array($repair->status, ['completed', 'collected', 'cancelled'], true)) return 'closed';
            $note = trim((string) $note) === '' ? null : mb_substr(trim($note), 0, 500);
            DB::table('ra_repair_quote_versions')->where('id', $quote->id)->where('status', 'awaiting_decision')->update([
                'status' => $decision, 'decision_source' => 'customer_link', 'decision_note' => $note,
                'decided_at' => now(), 'updated_at' => now()]);
            if ($decision === 'approved') DB::table('ra_repairs')->where('id', $repair->id)->update(['quote_pence' => $quote->amount_pence, 'updated_at' => now()]);
            DB::table('ra_repair_events')->insert(['ra_repair_id' => $repair->id, 'user_id' => null, 'old_status' => $repair->status,
                'new_status' => $repair->status, 'note' => 'Quote v'.$quote->version.' '.$decision.' by the customer through the quote link'.($note ? ': '.$note : '.'),
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $repair->ra_shop_id, 'actor_id' => null, 'action' => 'repair.quote_link_decision',
                'details' => json_encode(['repair_id' => $repair->id, 'quote_version' => (int) $quote->version, 'decision' => $decision,
                    'amount_pence' => (int) $quote->amount_pence, 'link_id' => $link->id]), 'created_at' => now(), 'updated_at' => now()]);
            DB::table(self::TABLE)->where('id', $link->id)->update(['revoked_at' => now(), 'updated_at' => now()]);
            return $decision;
        }, 3);
    }
}
