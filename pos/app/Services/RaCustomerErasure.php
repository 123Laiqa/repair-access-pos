<?php

namespace App\Services;

use Illuminate\Support\Facades\{DB, Schema};

/**
 * UK GDPR right to erasure. Personal details are removed or replaced. Sales, invoices and payments stay,
 * because UK tax law requires them to be kept for six years; they are no longer linked to a named person
 * except where an issued invoice already carries the name (kept as the legal record).
 */
final class RaCustomerErasure
{
    private const OPEN_REPAIR = ['pending', 'diagnosing', 'waiting_approval', 'waiting_parts', 'in_progress', 'ready', 'completed'];

    public static function available(): bool
    {
        return (bool) config('ra_customer_comms.erasure_enabled') && Schema::hasTable('ra_customer_erasures');
    }

    public static function preview(int $shop, int $customerId): array
    {
        $c = DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customerId)->first();
        abort_unless($c, 404);
        $count = fn (string $table, array $where = []) => Schema::hasTable($table)
            ? DB::table($table)->where('ra_customer_id', $customerId)->where($where)->count() : 0;
        $blockers = [];
        $openRepairs = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->whereIn('status', self::OPEN_REPAIR)->count();
        if ($openRepairs) $blockers[] = $openRepairs.' repair(s) are still open. Finish, hand over or cancel them first.';
        if (Schema::hasTable('ra_repair_pay_links')) {
            $paying = DB::table('ra_repair_pay_links')->where('ra_customer_id', $customerId)->whereIn('status', ['open', 'paying'])->count();
            if ($paying) $blockers[] = $paying.' payment link(s) are open. Cancel or settle them first.';
        }
        if (Schema::hasTable('ra_gift_cards') && Schema::hasColumn('ra_gift_cards', 'balance_pence')) {
            $cards = DB::table('ra_gift_cards')->where('ra_customer_id', $customerId)->where('balance_pence', '>', 0)->count();
            if ($cards) $blockers[] = $cards.' gift card(s) still hold money. Refund or note the balance first.';
        }
        if (Schema::hasTable('ra_credit_invoices') && DB::table('ra_credit_invoices')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->exists()) {
            $owed = app(\App\Services\RaTradeCredit::class)->position($shop, $customerId)['owed_pence'];
            if ($owed > 0) $blockers[] = 'They still owe £'.number_format($owed / 100, 2).' on their credit account. Record the payment first.';
        }
        if ($c->erased_at) $blockers = ['This customer was already erased on '.substr((string) $c->erased_at, 0, 10).'.'];
        return [
            'customer' => $c, 'blockers' => $blockers,
            'erase' => array_filter([
                'Name, phone, email, address and notes on the customer record' => 1,
                'Device IMEI/serial numbers and notes on repairs' => DB::table('ra_repairs')->where('ra_customer_id', $customerId)->count(),
                'Estimates and leads' => $count('ra_estimates') + $count('ra_leads'),
                'Saved customer devices' => $count('ra_customer_devices'),
                'Repair email and SMS preferences' => $count('ra_repair_email_preferences') + $count('ra_sms_preferences'),
                'Repair emails and text messages' => self::emailOutbox($customerId)->count() + $count('ra_sms_outbox'),
                'Repair tracking and quote links' => Schema::hasTable('ra_repair_customer_links') ? DB::table('ra_repair_customer_links')
                    ->whereIn('ra_repair_id', DB::table('ra_repairs')->where('ra_customer_id', $customerId)->select('id'))->count() : 0,
                'Website repair requests with the same email or phone' => self::publicRequests($shop, $c)->count(),
            ]),
            'keep' => array_filter([
                'Sales and payments (tax records, kept 6 years, no longer named)' => $count('ra_sales'),
                'Issued repair invoices (legal record, name kept on the invoice)' => $count('ra_repair_issued_invoices'),
                'Loyalty and gift card history (no personal details)' => $count('ra_loyalty_entries') + $count('ra_gift_cards'),
            ]),
        ];
    }

    private static function emailOutbox(int $customerId)
    {
        return DB::table('ra_repair_email_outbox')->where(fn ($q) => $q->where('booking_customer_id', $customerId)
            ->orWhereIn('ra_repair_id', DB::table('ra_repairs')->where('ra_customer_id', $customerId)->select('id')));
    }

    private static function publicRequests(int $shop, object $c)
    {
        $email = trim((string) $c->email); $phone = trim((string) $c->phone);
        return DB::table('ra_public_repair_requests')->where('ra_shop_id', $shop)
            ->where(function ($q) use ($email, $phone) {
                $q->whereRaw('1 = 0');
                if ($email !== '') $q->orWhereRaw('LOWER(customer_email) = ?', [strtolower($email)]);
                if ($phone !== '') $q->orWhere('customer_phone', $phone);
            });
    }

    public static function erase(int $shop, int $customerId, int $userId, string $reference, string $receivedOn): array
    {
        return DB::transaction(function () use ($shop, $customerId, $userId, $reference, $receivedOn) {
            $c = DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customerId)->lockForUpdate()->first();
            abort_unless($c, 404);
            $preview = self::preview($shop, $customerId);
            if ($preview['blockers']) abort(409, $preview['blockers'][0]);
            $now = now();
            $publicIds = self::publicRequests($shop, $c)->pluck('id');
            DB::table('ra_customers')->where('id', $customerId)->update(['name' => 'Erased customer '.$customerId, 'phone' => null, 'email' => null,
                'notes' => null, 'address' => null, 'erased_at' => $now, 'updated_at' => $now]);
            DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->update(['imei_serial' => null, 'notes' => null, 'updated_at' => $now]);
            $null = function (string $table, array $values) use ($customerId) {
                $cols = array_filter($values, fn ($k) => Schema::hasColumn($table, $k), ARRAY_FILTER_USE_KEY);
                if (Schema::hasTable($table) && $cols) DB::table($table)->where('ra_customer_id', $customerId)->update($cols);
            };
            $null('ra_customer_devices', ['imei_serial' => null, 'notes' => null]);
            $gone = ['name' => 'Erased customer', 'phone' => null, 'email' => null];
            $null('ra_trade_accounts', $gone + ['contact' => null, 'address' => null, 'company_number' => null, 'vat_number' => null, 'note' => null, 'active' => false] + (Schema::hasColumn('ra_trade_accounts', 'whatsapp_group') ? ['whatsapp_group' => null] : [])
                + (Schema::hasColumn('ra_trade_accounts', 'mobile') ? array_fill_keys(['mobile', 'address_1', 'address_2', 'city', 'postcode', 'country'], null) : []));
            if (Schema::hasTable('ra_phone_drafts')) DB::table('ra_phone_drafts')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->delete();
            if (Schema::hasTable('ra_phone_handovers')) { DB::table('ra_phone_handovers')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->update(['receiver' => 'Erased customer', 'note' => null, 'updated_at' => now()]); DB::table('ra_phone_repair_bookings')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->update(['note' => null, 'updated_at' => now()]); }
            if (Schema::hasTable('ra_phone_orders')) DB::table('ra_phone_orders')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->update(['note' => null, 'updated_at' => now()]);
            if (Schema::hasTable('ra_trade_site_buyers')) DB::table('ra_trade_site_buyers')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->get(['id'])->each(fn ($b) => DB::table('ra_trade_site_buyers')->where('id', $b->id)
                ->update(['business' => 'Erased customer', 'contact' => 'Erased', 'phone' => '', 'address' => '', 'email' => 'erased-'.$b->id.'@erased.invalid', 'password' => '!', 'company_number' => null, 'vat_number' => null, 'note' => null, 'status' => 'declined', 'reset_hash' => null, 'updated_at' => $now]));
            $null('ra_phone_returns', ['reason' => null, 'reference' => null]);
            if (Schema::hasTable('ra_sale_sends')) DB::table('ra_sale_sends')->whereIn('ra_sale_id', DB::table('ra_sales')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->select('id'))->update(['sent_to' => null]);
            $null('ra_estimates', $gone + ['imei' => null, 'notes' => null]);
            if (Schema::hasTable('ra_lead_notes')) DB::table('ra_lead_notes')->whereIn('ra_lead_id', DB::table('ra_leads')->where('ra_customer_id', $customerId)->select('id'))->delete();
            $null('ra_leads', $gone + ['problem' => null, 'lost_reason' => null]);
            // Bill account numbers and IMEIs typed at the till.
            if (Schema::hasTable('ra_till_extras')) DB::table('ra_till_extras')->whereIn('ra_sale_id', DB::table('ra_sales')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->select('id'))->update(['details' => null, 'note' => null]);
            // Staff notes about the person's repairs. The list of checks and things left stays without its notes.
            $repairs = fn () => DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->select('id');
            if (Schema::hasTable('ra_repair_comments')) DB::table('ra_repair_comments')->whereIn('ra_repair_id', $repairs())->delete();
            foreach (['ra_repair_supplied', 'ra_repair_checks'] as $t) if (Schema::hasTable($t)) DB::table($t)->whereIn('ra_repair_id', $repairs())->update(['note' => null]);
            // Caller numbers and names on calls and messages matched to this person's repairs.
            if (Schema::hasTable('ra_marketing_contacts')) DB::table('ra_marketing_contacts')->whereIn('ra_repair_id', $repairs())->update(['who' => null, 'about' => null]);
            // Their conversations in Buyer messages: the ones booked in, and the ones from a number we know is theirs.
            if (Schema::hasTable('ra_buyer_threads')) DB::table('ra_buyer_threads')->where('ra_shop_id', $shop)->where(fn ($q) => $q->whereIn('ra_repair_id', $repairs())
                ->orWhere(fn ($q) => $q->where('channel', 'whatsapp')->whereIn('person_key', DB::table('ra_whatsapp_messages')->where('ra_shop_id', $shop)->where('ra_customer_id', $customerId)->select('phone_e164'))))->delete();
            $null('ra_repeat_bills', ['active' => false]);
            if (Schema::hasTable('ra_customer_groups')) DB::table('ra_customer_groups')->where('ra_shop_id', $shop)->where('bill_to_customer_id', $customerId)->update(['bill_to_customer_id' => null, 'updated_at' => $now]);
            $null('ra_repair_intake_conditions', ['condition_notes' => null]);
            $null('ra_repair_email_preferences', ['recipient_email' => 'erased@invalid', 'enabled' => false]);
            self::emailOutbox($customerId)->where('status', 'pending')->update(['status' => 'cancelled']);
            self::emailOutbox($customerId)->update(['recipient_email' => 'erased@invalid', 'body' => '', 'shop_message' => null]);
            $null('ra_sms_preferences', ['phone_e164' => null, 'enabled' => false]);
            if (Schema::hasTable('ra_sms_outbox')) DB::table('ra_sms_outbox')->where('ra_customer_id', $customerId)
                ->update(['to_e164' => null, 'body' => null, 'status' => DB::raw("CASE WHEN status = 'pending' THEN 'cancelled' ELSE status END")]);
            $null('ra_customer_record_events', ['contact_value' => null]);
            ShopJobs\ShopJobs::erase($customerId);
            RaRepairAftercare::wipeForCustomer($customerId, 'customer_erased');
            RaRepairPhotos::wipeForCustomer($shop, $customerId, $userId);
            RaSellerIds::wipeForCustomer($shop, $customerId, $userId);
            if (Schema::hasTable('ra_repair_customer_links')) DB::table('ra_repair_customer_links')
                ->whereIn('ra_repair_id', DB::table('ra_repairs')->where('ra_customer_id', $customerId)->select('id'))
                ->whereNull('revoked_at')->update(['revoked_at' => $now]);
            DB::table('ra_public_repair_requests')->whereIn('id', $publicIds)->update(['customer_name' => 'Erased customer', 'customer_phone' => null,
                'customer_email' => null, 'staff_notes' => null, 'updated_at' => $now]);
            $summary = ['erased' => $preview['erase'], 'kept' => $preview['keep']];
            DB::table('ra_customer_erasures')->insert(['ra_shop_id' => $shop, 'ra_customer_id' => $customerId, 'requested_by' => $userId,
                'request_reference' => mb_substr($reference, 0, 120), 'request_received_on' => $receivedOn,
                'summary' => json_encode($summary), 'completed_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $userId, 'action' => 'customer.erased',
                'details' => json_encode(['customer_id' => $customerId, 'reference' => $reference]), 'created_at' => $now, 'updated_at' => $now]);
            return $summary;
        }, 3);
    }
}
