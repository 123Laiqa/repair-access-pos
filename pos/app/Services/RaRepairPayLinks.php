<?php

namespace App\Services;

use App\Services\RepairPay\{ClearpayRepairPayGateway, FakeRepairPayGateway, KlarnaRepairPayGateway, PayLaterSettings, PayPalRepairPayGateway, RepairPayGateway, StripeRepairPayGateway};
use Illuminate\Support\Facades\{Crypt, DB, Schema};
use Illuminate\Support\Str;

/** Pay-by-link for repair deposits and balances. The shop's own payment account takes the money. */
final class RaRepairPayLinks
{
    public const TABLE = 'ra_repair_pay_links';

    public static function available(): bool
    {
        return (bool) config('ra_customer_comms.pay_links_enabled') && Schema::hasTable(self::TABLE);
    }

    /** PayPal is offered next to card only when RA_PAYPAL is on and the shop has switched its own PayPal account on. */
    public static function paypalFor(int $shop): bool
    {
        return Schema::hasTable('ra_paypal_settings') && PayPalRepairPayGateway::settings($shop) !== null;
    }

    /** Ways to pay offered next to card for this shop: method => button text. Each needs its switch and the shop's own account. */
    public static function extraMethods(int $shop): array
    {
        $m = [];
        if (self::paypalFor($shop)) $m['paypal'] = 'Pay with PayPal';
        if (PayLaterSettings::offered($shop, 'klarna')) $m['klarna'] = 'Pay later with Klarna';
        if (PayLaterSettings::offered($shop, 'clearpay')) $m['clearpay'] = 'Pay in 4 with Clearpay';
        return $m;
    }

    public static function gateway(?string $name = null): RepairPayGateway
    {
        if ($name === 'paypal') return new PayPalRepairPayGateway();
        if ($name === 'klarna') return new KlarnaRepairPayGateway();
        if ($name === 'clearpay') return new ClearpayRepairPayGateway();
        return config('ra_customer_comms.pay_gateway') === 'stripe'
            ? app(StripeRepairPayGateway::class) : new FakeRepairPayGateway();
    }

    public static function create(object $repair, string $purpose, int $pence, string $description, int $userId): string
    {
        abort_unless(self::available(), 403, 'Pay-by-link is switched off.');
        abort_unless(in_array($purpose, ['deposit', 'balance'], true) && $pence >= 100 && $pence <= 1000000, 422, 'Enter an amount between £1 and £10,000.');
        abort_if(in_array($repair->status, ['collected', 'cancelled'], true), 409, 'This repair is closed.');
        $token = Str::random(43);
        DB::transaction(function () use ($repair, $purpose, $pence, $description, $userId, $token) {
            DB::table('ra_repairs')->where('id', $repair->id)->where('ra_shop_id', $repair->ra_shop_id)->lockForUpdate()->first();
            abort_if(DB::table(self::TABLE)->where('ra_repair_id', $repair->id)->where('purpose', $purpose)
                ->whereIn('status', ['open', 'paying'])->where('expires_at', '>', now())->exists(), 409,
                'This repair already has an open '.$purpose.' link. Cancel it first.');
            $id = DB::table(self::TABLE)->insertGetId([
                'ra_shop_id' => $repair->ra_shop_id, 'ra_branch_id' => $repair->ra_branch_id, 'ra_repair_id' => $repair->id,
                'ra_customer_id' => $repair->ra_customer_id, 'purpose' => $purpose, 'amount_pence' => $pence,
                'description' => mb_substr(trim($description) ?: (ucfirst($purpose).' for repair RA-R'.$repair->id), 0, 200),
                'token_hash' => hash('sha256', $token), 'token_encrypted' => Crypt::encryptString($token), 'status' => 'open',
                'expires_at' => now()->addDays(max(1, (int) config('ra_customer_comms.pay_link_days', 7))), 'created_by' => $userId,
                'created_at' => now(), 'updated_at' => now()]);
            self::audit($repair->ra_shop_id, $userId, 'repair.pay_link_created', ['link_id' => $id, 'repair_id' => $repair->id, 'purpose' => $purpose, 'amount_pence' => $pence]);
        }, 3);
        return route('ra.public.pay', $token);
    }

    public static function cancel(object $repair, int $linkId, int $userId): void
    {
        DB::transaction(function () use ($repair, $linkId, $userId) {
            $link = DB::table(self::TABLE)->where('id', $linkId)->where('ra_repair_id', $repair->id)->where('ra_shop_id', $repair->ra_shop_id)->lockForUpdate()->first();
            abort_unless($link, 404);
            abort_unless($link->status === 'open', 409, 'Only an unpaid link that the customer hasn’t started paying can be cancelled. Check the payment first.');
            DB::table(self::TABLE)->where('id', $linkId)->update(['status' => 'cancelled', 'cancelled_by' => $userId, 'updated_at' => now()]);
            self::audit($repair->ra_shop_id, $userId, 'repair.pay_link_cancelled', ['link_id' => $linkId]);
        }, 3);
    }

    public static function resolve(string $token): ?object
    {
        if (!self::available() || strlen($token) !== 43 || !ctype_alnum($token)) return null;
        $link = DB::table(self::TABLE)->where('token_hash', hash('sha256', $token))->first();
        return $link && DB::table('ra_shops')->where('id', $link->ra_shop_id)->where('status', 'approved')->exists() ? $link : null;
    }

    /** Customer pressed Pay. Returns the gateway's checkout address. */
    public static function start(object $link, string $token, string $method = 'card'): string
    {
        if ($method !== 'card') abort_unless(isset(self::extraMethods((int) $link->ra_shop_id)[$method]), 404);
        $claimed = DB::transaction(function () use ($link) {
            $row = DB::table(self::TABLE)->where('id', $link->id)->lockForUpdate()->first();
            abort_unless($row && in_array($row->status, ['open', 'paying'], true) && $row->expires_at > now(), 410, 'This payment link is no longer open.');
            DB::table(self::TABLE)->where('id', $row->id)->update(['status' => 'paying', 'updated_at' => now()]);
            return DB::table(self::TABLE)->where('id', $row->id)->first();
        }, 3);
        $gateway = self::gateway($method === 'card' ? null : $method);
        $session = $gateway->start($claimed, route('ra.public.pay.done', $token), route('ra.public.pay', $token));
        DB::table(self::TABLE)->where('id', $link->id)->update(['gateway' => $gateway->name(), 'gateway_session_id' => $session['session_id'], 'updated_at' => now()]);
        return $session['redirect_url'];
    }

    /** Ask the gateway whether the session was paid, and record it once. */
    public static function confirm(object $link): string
    {
        $link = DB::table(self::TABLE)->where('id', $link->id)->first();
        if ($link->status === 'paid') return 'paid';
        if ($link->status !== 'paying' || !$link->gateway_session_id) return $link->status;
        $result = self::gateway(in_array($link->gateway, ['paypal', 'klarna', 'clearpay'], true) ? $link->gateway : null)->verify($link);
        if (!$result['paid']) return 'paying';
        return DB::transaction(function () use ($link, $result) {
            $row = DB::table(self::TABLE)->where('id', $link->id)->lockForUpdate()->first();
            if ($row->status === 'paid') return 'paid';
            if ($result['currency'] !== $row->currency || $result['amount_pence'] !== (int) $row->amount_pence) {
                self::audit($row->ra_shop_id, null, 'repair.pay_link_amount_mismatch', ['link_id' => $row->id, 'gateway_amount_pence' => $result['amount_pence']]);
                return 'review';
            }
            DB::table(self::TABLE)->where('id', $row->id)->update(['status' => 'paid', 'paid_amount_pence' => $result['amount_pence'], 'paid_at' => now(), 'updated_at' => now()]);
            $repair = DB::table('ra_repairs')->where('id', $row->ra_repair_id)->first();
            DB::table('ra_repair_events')->insert(['ra_repair_id' => $row->ra_repair_id, 'user_id' => null, 'old_status' => $repair->status,
                'new_status' => $repair->status, 'note' => 'Customer paid £'.number_format($row->amount_pence / 100, 2).' by link ('.$row->purpose.').',
                'created_at' => now(), 'updated_at' => now()]);
            self::audit($row->ra_shop_id, null, 'repair.pay_link_paid', ['link_id' => $row->id, 'repair_id' => $row->ra_repair_id, 'amount_pence' => (int) $row->amount_pence]);
            return 'paid';
        }, 3);
    }

    private static function audit(int $shop, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
