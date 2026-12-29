<?php

namespace App\Services\Platform;

use Illuminate\Support\Facades\{DB, Schema};

/**
 * Merge two customer records in one shop. Everything linked to the second record (repairs, sales, devices,
 * invoices, loyalty, gift cards, messages and so on) moves to the record you keep. The second record stays
 * as an empty placeholder marked "merged into", because issued invoices and audit history point at its id.
 */
final class RaCustomerMerge
{
    /** Every table with a ra_customer_id column. A test checks this list against the migrated database. */
    public const TABLES = [
        'ra_checkout_drafts', 'ra_customer_devices', 'ra_customer_record_events', 'ra_estimates', 'ra_leads', 'ra_gift_cards', 'ra_loyalty_entries',
        'ra_repair_email_preferences', 'ra_repair_intake_conditions', 'ra_repair_invoice_drafts', 'ra_repair_issued_invoices',
        'ra_repair_loaner_checkouts', 'ra_repair_pay_links', 'ra_repair_quote_decision_evidence', 'ra_repair_quote_issue_requests',
        'ra_repair_waivers', 'ra_repairs', 'ra_retail_payment_accounts', 'ra_review_requests', 'ra_sales', 'ra_sms_outbox', 'ra_sms_preferences',
        'ra_switch_invoices', 'ra_credit_invoices', 'ra_credit_receipts', 'ra_whatsapp_messages', 'ra_repeat_bills', 'ra_shop_job_runs',
        'ra_trade_accounts', // two lines for one customer are joined the next time the account list opens
        'ra_phone_returns', 'ra_phone_drafts', 'ra_phone_orders', 'ra_phone_repair_bookings', 'ra_phone_handovers', 'ra_trade_site_buyers',
    ];
    /** Tables handled separately (one row per customer) or never touched by a merge. */
    public const SPECIAL = ['ra_loyalty_balances', 'ra_customer_contact_prefs', 'ra_customer_erasures', 'ra_counter_walk_in_customers', 'ra_customer_notify_prefs', 'ra_credit_accounts',
        'ra_whatsapp_promo_recipients']; // a send log: who an approved promotion went to stays as it was
    /** Other columns that point at ra_customers.id. */
    public const OTHER_COLUMNS = [['ra_catalog_buy_intakes', 'customer_id'], ['ra_customer_groups', 'bill_to_customer_id']];

    private const LABELS = [
        'ra_repairs' => 'Repairs', 'ra_estimates' => 'Estimates', 'ra_leads' => 'Leads', 'ra_sales' => 'Sales', 'ra_customer_devices' => 'Saved devices', 'ra_repair_issued_invoices' => 'Issued invoices',
        'ra_gift_cards' => 'Gift cards', 'ra_loyalty_entries' => 'Loyalty history', 'ra_sms_outbox' => 'Text messages',
        'ra_customer_record_events' => 'Contact and consent history', 'ra_catalog_buy_intakes' => 'Devices bought from them',
        'ra_switch_invoices' => 'Past invoices brought over', 'ra_credit_invoices' => 'Sales on account', 'ra_whatsapp_messages' => 'WhatsApp messages', 'ra_repeat_bills' => 'Repeat bills', 'ra_trade_accounts' => 'Account balance', 'ra_phone_returns' => 'Phone returns', 'ra_customer_groups' => 'Groups they pay for',
    ];

    public static function available(): bool
    {
        return (bool) config('ra_platform_tools.merge_enabled') && Schema::hasTable('ra_customer_merges');
    }

    private static function norm(string $field, ?string $v): ?string
    {
        return app(\App\Services\RaCustomerRecords::class)->normalizeContact($field, $v);
    }

    private static function walkIn(int $shop): ?int
    {
        return Schema::hasTable('ra_counter_walk_in_customers')
            ? (DB::table('ra_counter_walk_in_customers')->where('ra_shop_id', $shop)->value('ra_customer_id') ?: null) : null;
    }

    /** Groups of live customers in a shop that share a phone number or an email address. */
    public static function duplicates(int $shop, int $limit = 50): array
    {
        $walkIn = self::walkIn($shop);
        $rows = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')
            ->when(Schema::hasColumn('ra_customers', 'erased_at'), fn ($q) => $q->whereNull('erased_at'))
            ->when($walkIn, fn ($q) => $q->where('id', '!=', $walkIn))
            ->orderBy('id')->get(['id', 'name', 'phone', 'email', 'created_at']);
        // Union-find over shared phone or email.
        $parent = [];
        $find = function ($x) use (&$parent, &$find) { return $parent[$x] === $x ? $x : ($parent[$x] = $find($parent[$x])); };
        $seen = [];
        foreach ($rows as $r) {
            $parent[$r->id] = $r->id;
            foreach (['phone', 'email'] as $f) {
                $k = self::norm($f, $r->{$f});
                if ($k === null) continue;
                if (isset($seen[$f.':'.$k])) $parent[$find($r->id)] = $find($seen[$f.':'.$k]);
                else $seen[$f.':'.$k] = $r->id;
            }
        }
        $groups = [];
        foreach ($rows as $r) $groups[$find($r->id)][] = $r;
        $groups = array_values(array_filter($groups, fn ($g) => count($g) > 1));
        usort($groups, fn ($a, $b) => $b[count($b) - 1]->id <=> $a[count($a) - 1]->id);
        return array_slice($groups, 0, $limit);
    }

    private static function count(string $table, string $column, int $id): int
    {
        return Schema::hasTable($table) && Schema::hasColumn($table, $column) ? DB::table($table)->where($column, $id)->count() : 0;
    }

    /** What would move, and anything that stops the merge. */
    public static function preview(int $shop, int $keepId, int $mergeId): array
    {
        $keep = DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $keepId)->first();
        $merge = DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $mergeId)->first();
        abort_unless($keep && $merge, 404);
        $blockers = [];
        if ($keepId === $mergeId) $blockers[] = 'Pick two different customers.';
        $walkIn = self::walkIn($shop);
        foreach ([$keep, $merge] as $c) {
            if ($c->merged_into_id) $blockers[] = "Customer #{$c->id} was already merged into #{$c->merged_into_id}.";
            if (!empty($c->erased_at)) $blockers[] = "Customer #{$c->id} was erased under UK GDPR, so it can't be merged.";
            if ($walkIn && (int) $c->id === $walkIn) $blockers[] = "Customer #{$c->id} is the walk-in placeholder for counter sales.";
        }
        $moves = [];
        foreach (self::TABLES as $t) if ($n = self::count($t, 'ra_customer_id', $mergeId)) $moves[self::LABELS[$t] ?? 'Other records'] = ($moves[self::LABELS[$t] ?? 'Other records'] ?? 0) + $n;
        foreach (self::OTHER_COLUMNS as [$t, $c]) if ($n = self::count($t, $c, $mergeId)) $moves[self::LABELS[$t] ?? 'Other records'] = ($moves[self::LABELS[$t] ?? 'Other records'] ?? 0) + $n;
        $points = Schema::hasTable('ra_loyalty_balances') ? (int) DB::table('ra_loyalty_balances')->where('ra_shop_id', $shop)->where('ra_customer_id', $mergeId)->value('points') : 0;
        $notes = [];
        if ($points) $notes[] = "{$points} loyalty points will be added to #{$keepId}.";
        $fill = [];
        foreach (['phone', 'email', 'address', 'mobile', 'whatsapp'] as $f) {
            if (Schema::hasColumn('ra_customers', $f) && trim((string) ($keep->{$f} ?? '')) === '' && trim((string) ($merge->{$f} ?? '')) !== '') $fill[] = $f;
        }
        if ($fill) $notes[] = 'The kept record gets the '.implode(' and ', $fill).' from the other record, because it has none.';
        foreach (['phone', 'email'] as $f) {
            $a = self::norm($f, $keep->{$f}); $b = self::norm($f, $merge->{$f});
            if ($a && $b && $a !== $b) $notes[] = "The {$f} on #{$mergeId} is different and will be dropped. Its notes keep a copy.";
        }
        if (self::count('ra_customer_record_events', 'ra_customer_id', $keepId) && self::count('ra_customer_record_events', 'ra_customer_id', $mergeId)) {
            $notes[] = 'Both records have contact choices on file. After the merge, the most recent choice for each channel applies.';
        }
        return ['keep' => $keep, 'merge' => $merge, 'blockers' => $blockers, 'moves' => $moves, 'notes' => $notes];
    }

    public static function merge(int $shop, int $keepId, int $mergeId, int $actorId): array
    {
        return DB::transaction(function () use ($shop, $keepId, $mergeId, $actorId) {
            if (Schema::hasTable('ra_customer_record_locks')) {
                DB::table('ra_customer_record_locks')->upsert([['ra_shop_id' => $shop]], ['ra_shop_id'], ['ra_shop_id']);
            }
            DB::table('ra_customers')->where('ra_shop_id', $shop)->whereIn('id', [$keepId, $mergeId])->lockForUpdate()->get();
            $p = self::preview($shop, $keepId, $mergeId);
            abort_if($p['blockers'], 409, $p['blockers'][0] ?? 'This merge is not possible.');
            $keep = $p['keep']; $merge = $p['merge'];
            $moved = [];
            foreach (self::TABLES as $t) {
                if (!Schema::hasTable($t) || !Schema::hasColumn($t, 'ra_customer_id')) continue;
                $n = DB::table($t)->where('ra_customer_id', $mergeId)->update(['ra_customer_id' => $keepId]);
                if ($n) $moved[$t] = $n;
            }
            foreach (self::OTHER_COLUMNS as [$t, $c]) {
                if (!Schema::hasTable($t) || !Schema::hasColumn($t, $c)) continue;
                $n = DB::table($t)->where($c, $mergeId)->update([$c => $keepId]);
                if ($n) $moved[$t] = $n;
            }
            if (Schema::hasTable('ra_loyalty_balances')) {
                $other = DB::table('ra_loyalty_balances')->where('ra_shop_id', $shop)->where('ra_customer_id', $mergeId)->first();
                if ($other) {
                    $mine = DB::table('ra_loyalty_balances')->where('ra_shop_id', $shop)->where('ra_customer_id', $keepId)->lockForUpdate()->first();
                    if ($mine) {
                        DB::table('ra_loyalty_balances')->where('id', $mine->id)->update(['points' => (int) $mine->points + (int) $other->points, 'updated_at' => now()]);
                        DB::table('ra_loyalty_balances')->where('id', $other->id)->delete();
                    } else {
                        DB::table('ra_loyalty_balances')->where('id', $other->id)->update(['ra_customer_id' => $keepId, 'updated_at' => now()]);
                    }
                    $moved['ra_loyalty_balances'] = (int) $other->points;
                }
            }
            // Trade credit: one account per customer. The kept customer's account (terms and limit) wins.
            if (Schema::hasTable('ra_credit_accounts')) {
                $other = DB::table('ra_credit_accounts')->where('ra_shop_id', $shop)->where('ra_customer_id', $mergeId)->first();
                if ($other) {
                    $mine = DB::table('ra_credit_accounts')->where('ra_shop_id', $shop)->where('ra_customer_id', $keepId)->lockForUpdate()->first();
                    if ($mine) DB::table('ra_credit_accounts')->where('id', $other->id)->delete();
                    else DB::table('ra_credit_accounts')->where('id', $other->id)->update(['ra_customer_id' => $keepId, 'updated_at' => now()]);
                    $moved['ra_credit_accounts'] = 1;
                }
            }
            if (Schema::hasTable('ra_customer_contact_prefs')) {
                $other = DB::table('ra_customer_contact_prefs')->where('ra_customer_id', $mergeId)->first();
                if ($other) {
                    $mine = DB::table('ra_customer_contact_prefs')->where('ra_customer_id', $keepId)->first();
                    if ($mine) {
                        // A stop from either record wins.
                        if (!$other->review_requests && $mine->review_requests) {
                            DB::table('ra_customer_contact_prefs')->where('id', $mine->id)->update(['review_requests' => false, 'updated_at' => now()]);
                        }
                        DB::table('ra_customer_contact_prefs')->where('id', $other->id)->delete();
                    } else {
                        DB::table('ra_customer_contact_prefs')->where('id', $other->id)->update(['ra_customer_id' => $keepId, 'updated_at' => now()]);
                    }
                }
            }
            if (Schema::hasTable('ra_customer_notify_prefs')) {
                $other = DB::table('ra_customer_notify_prefs')->where('ra_shop_id', $shop)->where('ra_customer_id', $mergeId)->first();
                if ($other) {
                    $mine = DB::table('ra_customer_notify_prefs')->where('ra_shop_id', $shop)->where('ra_customer_id', $keepId)->first();
                    if ($mine) {
                        // A channel turned off on either record stays off.
                        DB::table('ra_customer_notify_prefs')->where('id', $mine->id)->update(['repair_email' => $mine->repair_email && $other->repair_email,
                            'repair_sms' => $mine->repair_sms && $other->repair_sms, 'repair_whatsapp' => $mine->repair_whatsapp && $other->repair_whatsapp, 'updated_at' => now()]);
                        DB::table('ra_customer_notify_prefs')->where('id', $other->id)->delete();
                    } else {
                        DB::table('ra_customer_notify_prefs')->where('id', $other->id)->update(['ra_customer_id' => $keepId, 'updated_at' => now()]);
                    }
                }
            }
            $update = [];
            foreach (['phone', 'email', 'address', 'mobile', 'whatsapp'] as $f) {
                if (Schema::hasColumn('ra_customers', $f) && trim((string) ($keep->{$f} ?? '')) === '' && trim((string) ($merge->{$f} ?? '')) !== '') $update[$f] = $merge->{$f};
            }
            if (Schema::hasColumn('ra_customers', 'ra_customer_group_id') && !$keep->ra_customer_group_id && $merge->ra_customer_group_id) $update['ra_customer_group_id'] = $merge->ra_customer_group_id;
            $extra = [];
            foreach (['name', 'phone', 'email'] as $f) {
                $v = trim((string) ($merge->{$f} ?? ''));
                if ($v !== '' && !array_key_exists($f, $update) && $v !== trim((string) ($keep->{$f} ?? ''))) $extra[] = ucfirst($f).': '.$v;
            }
            if (trim((string) $merge->notes) !== '') $extra[] = trim((string) $merge->notes);
            if ($extra) {
                $note = 'From merged record #'.$mergeId.' on '.now('Europe/London')->format('j M Y').': '.implode('; ', $extra);
                $update['notes'] = mb_substr(trim(trim((string) $keep->notes)."\n".$note), 0, 2000);
            }
            if ($update) DB::table('ra_customers')->where('id', $keepId)->update($update + ['updated_at' => now()]);
            $blank = ['name' => 'Merged into customer #'.$keepId, 'phone' => null, 'email' => null, 'notes' => null,
                'merged_into_id' => $keepId, 'merged_at' => now(), 'updated_at' => now()];
            if (Schema::hasColumn('ra_customers', 'address')) $blank['address'] = null;
            DB::table('ra_customers')->where('id', $mergeId)->update($blank);
            DB::table('ra_customer_merges')->insert(['ra_shop_id' => $shop, 'keeper_id' => $keepId, 'merged_id' => $mergeId, 'actor_id' => $actorId,
                'moved' => json_encode($moved), 'created_at' => now()]);
            if (Schema::hasTable('ra_audit_logs')) {
                DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actorId, 'action' => 'customer.merged',
                    'details' => json_encode(['kept' => $keepId, 'merged' => $mergeId, 'moved' => $moved]), 'created_at' => now(), 'updated_at' => now()]);
            }
            return $moved;
        });
    }
}
