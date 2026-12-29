<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\StripeClient;

/**
 * Super Admin billing of shops through the platform's own Stripe account.
 *
 * Keys: stored encrypted in ra_platform_stripe_settings, falling back to the
 * RA_PLATFORM_STRIPE_* environment values. Rules: one rate per fee type, global
 * with optional per-shop override, effective-dated, never backdated. Charges are
 * worked out per month from records that already exist (one charge per source,
 * so re-running never double-charges), grouped into a monthly statement per shop,
 * and paid by the shop owner through Stripe Checkout. Nothing is charged while
 * "charging" is switched off.
 */
final class RaPlatformBilling
{
    /** fee type => [label, what it applies to, unit] ; unit: percent | fixed | both */
    public const TYPES = [
        'monthly_subscription' => ['POS monthly subscription', 'A fixed fee per shop for each month.', 'fixed'],
        'online_payment' => ['Online card payment commission', 'Per card payment a shop takes through its own Stripe (website and POS payment links).', 'both'],
        'online_booking' => ['Website order and booking fee', 'Per order, trade-in or repair booking received from the shop\'s website or connected apps.', 'fixed'],
        'wholesale_order' => ['Wholesale marketplace commission', 'Default rate for wholesale fee estimates; the reviewed estimate is charged to the supplier shop.', 'percent'],
        'trade_payment' => ['Trade payment commission', 'Per trade order an invited shop pays through Repair Access; Stripe takes it before paying the trader (wallet switch). With no rule, 1%.', 'percent'],
    ];

    // ---- Stripe keys ----------------------------------------------------------

    public function settings(): object
    {
        $row = \Illuminate\Support\Facades\Schema::hasTable('ra_platform_stripe_settings') ? DB::table('ra_platform_stripe_settings')->orderBy('id')->first() : null;
        return $row ?: (object) ['id' => null, 'mode' => 'test', 'publishable_key' => null, 'secret_key_encrypted' => null,
            'webhook_secret_encrypted' => null, 'charging_enabled' => false, 'last_check' => null, 'last_checked_at' => null];
    }

    public function secret(): ?string
    {
        $s = $this->settings();
        return $s->secret_key_encrypted ? Crypt::decryptString($s->secret_key_encrypted) : (config('services.platform_stripe.secret') ?: null);
    }

    public function webhookSecret(): ?string
    {
        $s = $this->settings();
        return $s->webhook_secret_encrypted ? Crypt::decryptString($s->webhook_secret_encrypted) : (config('services.platform_stripe.webhook_secret') ?: null);
    }

    public function chargingEnabled(): bool
    {
        return !RaKeepFree::on() && (bool) $this->settings()->charging_enabled && $this->secret() !== null;
    }

    /** Safe summary for screens: never the secret values. */
    public function summary(): array
    {
        $s = $this->settings();
        $mask = fn (?string $v) => $v ? substr($v, 0, 8).'…'.substr($v, -4) : null;
        return ['mode' => $s->mode, 'publishable_key' => $s->publishable_key,
            'secret_key' => $mask($s->secret_key_encrypted ? Crypt::decryptString($s->secret_key_encrypted) : null),
            'webhook_secret_set' => (bool) $s->webhook_secret_encrypted, 'env_fallback' => !$s->secret_key_encrypted && (bool) config('services.platform_stripe.secret'),
            'charging_enabled' => (bool) $s->charging_enabled, 'last_check' => $s->last_check, 'last_checked_at' => $s->last_checked_at];
    }

    /** @param array{mode:string,publishable_key?:?string,secret_key?:?string,webhook_secret?:?string,charging_enabled?:bool} $d */
    public function saveStripe(int $actor, array $d): void
    {
        $mode = $d['mode'];
        if (!in_array($mode, ['test', 'live'], true)) throw ValidationException::withMessages(['mode' => 'Choose test or live.']);
        $pk = trim((string) ($d['publishable_key'] ?? ''));
        $sk = trim((string) ($d['secret_key'] ?? ''));
        $wh = trim((string) ($d['webhook_secret'] ?? ''));
        if ($pk !== '' && !str_starts_with($pk, "pk_{$mode}_")) throw ValidationException::withMessages(['publishable_key' => "Use a pk_{$mode}_ key for {$mode} mode."]);
        if ($sk !== '' && !preg_match("/^(sk|rk)_{$mode}_[A-Za-z0-9]{10,}$/", $sk)) throw ValidationException::withMessages(['secret_key' => "Use an sk_{$mode}_ or rk_{$mode}_ key for {$mode} mode."]);
        if ($wh !== '' && !preg_match('/^whsec_[A-Za-z0-9]{10,}$/', $wh)) throw ValidationException::withMessages(['webhook_secret' => 'The webhook signing secret starts with whsec_.']);
        DB::transaction(function () use ($actor, $mode, $pk, $sk, $wh, $d) {
            $row = DB::table('ra_platform_stripe_settings')->orderBy('id')->lockForUpdate()->first();
            $current = $row && $row->secret_key_encrypted ? Crypt::decryptString($row->secret_key_encrypted) : null;
            if ($current && $sk === '' && !str_contains($current, "_{$mode}_")) {
                throw ValidationException::withMessages(['secret_key' => "Enter the {$mode} secret key when switching mode."]);
            }
            $charging = (bool) ($d['charging_enabled'] ?? false);
            if ($charging && !$current && $sk === '' && !config('services.platform_stripe.secret')) {
                throw ValidationException::withMessages(['charging_enabled' => 'Add the secret key before switching charging on.']);
            }
            $values = ['mode' => $mode, 'charging_enabled' => $charging, 'updated_by' => $actor, 'updated_at' => now()];
            if ($pk !== '') $values['publishable_key'] = $pk;
            if ($sk !== '') { $values['secret_key_encrypted'] = Crypt::encryptString($sk); $values['last_check'] = null; $values['last_checked_at'] = null; }
            if ($wh !== '') $values['webhook_secret_encrypted'] = Crypt::encryptString($wh);
            if ($row) DB::table('ra_platform_stripe_settings')->where('id', $row->id)->update($values);
            else DB::table('ra_platform_stripe_settings')->insert($values + ['created_at' => now()]);
            $this->audit($actor, 'stripe.settings_saved', 'stripe_settings', null, ['mode' => $mode, 'charging_enabled' => $charging,
                'publishable_key_changed' => $pk !== '', 'secret_key_changed' => $sk !== '', 'webhook_secret_changed' => $wh !== '']);
        });
    }

    /** Super Admin presses "Check connection": one read-only call to Stripe with the saved key. */
    public function checkConnection(int $actor): string
    {
        $client = $this->client();
        try {
            $account = $client->accounts->retrieve();
            $name = $account->settings->dashboard->display_name ?? $account->business_profile->name ?? $account->id ?? 'account';
            $result = 'Connected to '.$name.' ('.$this->settings()->mode.' mode)';
        } catch (\Throwable $e) {
            $result = 'Connection failed: '.mb_substr(class_basename($e).' '.$e->getMessage(), 0, 200);
        }
        DB::table('ra_platform_stripe_settings')->update(['last_check' => $result, 'last_checked_at' => now()]);
        $this->audit($actor, 'stripe.connection_checked', 'stripe_settings', null, ['ok' => str_starts_with($result, 'Connected')]);
        return $result;
    }

    public function client(): object
    {
        if (\App\Support\TestCopy::here()) \App\Support\TestCopy::stop(auth()->user()->ra_shop_id, 'stripe');
        if (RaPlatformStore::$stripeFactory) return (RaPlatformStore::$stripeFactory)();
        $secret = $this->secret();
        if (!$secret) throw ValidationException::withMessages(['stripe' => 'Add the platform Stripe secret key first.']);
        return new StripeClient($secret);
    }

    // ---- rules ----------------------------------------------------------------

    /** Percent as text ("2.5") and pounds as text ("0.20") so no floating point touches money. */
    public function saveRule(int $actor, string $type, ?int $shop, string $percent, string $pounds, string $effectiveFrom, string $reason): int
    {
        if (!isset(self::TYPES[$type])) throw ValidationException::withMessages(['fee_type' => 'Unknown fee type.']);
        $unit = self::TYPES[$type][2];
        $bps = $this->toHundredths($percent, 'percentage', 10000);
        $fixed = $this->toHundredths($pounds, 'fixed', 100000000);
        if ($unit === 'fixed' && $bps > 0) throw ValidationException::withMessages(['percentage' => 'This fee is a fixed amount only.']);
        if ($unit === 'percent' && $fixed > 0) throw ValidationException::withMessages(['fixed' => 'This fee is a percentage only.']);
        if (trim($reason) === '') throw ValidationException::withMessages(['reason' => 'Give a reason for the change.']);
        if ($shop !== null && !DB::table('ra_shops')->where('id', $shop)->exists()) throw ValidationException::withMessages(['ra_shop_id' => 'Choose a shop.']);
        $start = Carbon::parse($effectiveFrom);
        if ($start->lt(now()->startOfMinute())) throw ValidationException::withMessages(['effective_from' => 'Use the current time or later. Rates cannot be backdated.']);
        $when = $start->format('Y-m-d H:i:00');

        return DB::transaction(function () use ($actor, $type, $shop, $bps, $fixed, $when, $reason) {
            $scope = fn ($q) => $q->where('fee_type', $type)->when($shop === null, fn ($w) => $w->whereNull('ra_shop_id'), fn ($w) => $w->where('ra_shop_id', $shop));
            $rules = $scope(DB::table('ra_platform_fee_rules'))->lockForUpdate()->get();
            if ($rules->contains(fn ($r) => $r->effective_from >= $when)) {
                throw ValidationException::withMessages(['effective_from' => 'A rate for this scope already starts at or after this time.']);
            }
            foreach ($rules->whereNull('effective_until') as $open) {
                DB::table('ra_platform_fee_rules')->where('id', $open->id)->update(['effective_until' => $when, 'updated_at' => now()]);
            }
            $id = DB::table('ra_platform_fee_rules')->insertGetId(['fee_type' => $type, 'ra_shop_id' => $shop, 'rate_bps' => $bps, 'fixed_pence' => $fixed,
                'effective_from' => $when, 'reason' => mb_substr(trim($reason), 0, 500), 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($actor, 'fee_rule.created', 'fee_rule', $id, ['fee_type' => $type, 'ra_shop_id' => $shop, 'rate_bps' => $bps, 'fixed_pence' => $fixed, 'effective_from' => $when]);
            return $id;
        });
    }

    /** The rule in force for a shop at a moment: the shop's own rule, else the global one. */
    public function ruleFor(string $type, int $shop, Carbon|string $at): ?object
    {
        $at = Carbon::parse($at)->format('Y-m-d H:i:s');
        $pick = fn ($q) => $q->where('fee_type', $type)->where('effective_from', '<=', $at)
            ->where(fn ($w) => $w->whereNull('effective_until')->orWhere('effective_until', '>', $at))->orderByDesc('effective_from')->first();
        return $pick(DB::table('ra_platform_fee_rules')->where('ra_shop_id', $shop)) ?? $pick(DB::table('ra_platform_fee_rules')->whereNull('ra_shop_id'));
    }

    public static function amount(int $base, object $rule): int
    {
        return intdiv($base * (int) $rule->rate_bps + 5000, 10000) + (int) $rule->fixed_pence;
    }

    // ---- charges ----------------------------------------------------------------

    /** Work out charges for a month (YYYY-MM). Safe to run again: each source is charged once. @return int charges added */
    public function accrue(string $period, ?int $actor = null): int
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) throw ValidationException::withMessages(['period' => 'Use YYYY-MM.']);
        $from = Carbon::createFromFormat('!Y-m', $period, 'Europe/London')->startOfMonth();
        $to = (clone $from)->addMonth();
        if ($from->gt(now())) throw ValidationException::withMessages(['period' => 'That month has not started yet.']);
        $added = 0;
        $add = function (int $shop, string $type, string $sourceType, int $sourceId, int $base, Carbon|string $at, string $text) use ($period, &$added) {
            $rule = $this->ruleFor($type, $shop, $at);
            if (!$rule) return;
            $amount = self::amount($base, $rule);
            if ($amount <= 0) return;
            $added += DB::table('ra_platform_charges')->insertOrIgnore(['ra_shop_id' => $shop, 'fee_type' => $type, 'source_type' => $sourceType, 'source_id' => $sourceId,
                'period' => $period, 'base_pence' => $base, 'rate_bps' => $rule->rate_bps, 'fixed_pence' => $rule->fixed_pence, 'amount_pence' => $amount,
                'ra_platform_fee_rule_id' => $rule->id, 'status' => 'open', 'description' => mb_substr($text, 0, 255), 'created_at' => now(), 'updated_at' => now()]);
        };
        $shops = DB::table('ra_shops')->where('status', 'approved')->pluck('id')->map(fn ($v) => (int) $v);
        $fromUtc = $from->copy()->utc(); $toUtc = $to->copy()->utc();

        // Monthly subscription: the rate in force at the end of the month (or now, for the current month).
        $at = $to->copy()->subSecond()->lt(now()) ? $to->copy()->subSecond() : now();
        foreach ($shops as $shop) $add($shop, 'monthly_subscription', 'month-'.$period, $shop, 0, $at, "POS subscription {$period}");

        foreach (DB::table('ra_stripe_payment_attempts')->where('status', 'verified_paid')->whereBetween('paid_at', [$fromUtc, $toUtc])
            ->whereIn('ra_shop_id', $shops)->where('mode', 'live')->get(['id', 'ra_shop_id', 'amount_pence', 'paid_at']) as $p) {
            $add((int) $p->ra_shop_id, 'online_payment', 'stripe_payment', (int) $p->id, (int) $p->amount_pence, $p->paid_at, 'Card payment #'.$p->id.' £'.number_format($p->amount_pence / 100, 2));
        }
        foreach (DB::table('ra_storefront_requests')->whereBetween('created_at', [$fromUtc, $toUtc])->whereIn('ra_shop_id', $shops)->get(['id', 'ra_shop_id', 'reference', 'created_at']) as $s) {
            $add((int) $s->ra_shop_id, 'online_booking', 'storefront_request', (int) $s->id, 0, $s->created_at, 'Website request '.$s->reference);
        }
        foreach (DB::table('ra_public_repair_requests')->whereBetween('created_at', [$fromUtc, $toUtc])->whereIn('ra_shop_id', $shops)->get(['id', 'ra_shop_id', 'reference', 'created_at']) as $b) {
            $add((int) $b->ra_shop_id, 'online_booking', 'api_booking', (int) $b->id, 0, $b->created_at, 'App/API booking '.$b->reference);
        }
        // Wholesale: the reviewed estimate already holds the agreed fee; charge it to the supplier once.
        foreach (DB::table('ra_wholesale_fee_estimates')->where('status', 'reviewed')->whereBetween('updated_at', [$fromUtc, $toUtc])->get() as $w) {
            $fee = (int) round(((float) $w->indicative_fee) * 100);
            if ($fee <= 0 || !$shops->contains((int) $w->supplier_shop_id)) continue;
            $added += DB::table('ra_platform_charges')->insertOrIgnore(['ra_shop_id' => $w->supplier_shop_id, 'fee_type' => 'wholesale_order', 'source_type' => 'wholesale_estimate',
                'source_id' => $w->id, 'period' => $period, 'base_pence' => (int) round(((float) $w->indicative_base) * 100), 'rate_bps' => $w->rate_basis_points, 'fixed_pence' => 0,
                'amount_pence' => $fee, 'status' => 'open', 'description' => 'Wholesale order #'.$w->order_request_id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->audit($actor, 'charges.accrued', null, null, ['period' => $period, 'added' => $added]);
        return $added;
    }

    /** Group a month's open charges into one statement per shop. @return int statements touched */
    public function buildStatements(string $period, ?int $actor = null): int
    {
        $touched = 0;
        foreach (DB::table('ra_platform_charges')->where('period', $period)->where('status', 'open')->whereNull('ra_platform_statement_id')->distinct()->pluck('ra_shop_id') as $shop) {
            $touched += DB::transaction(function () use ($shop, $period, $actor) {
                // A new statement takes Soft Access's VAT as it stands on its issue date; existing statements are never re-rated.
                $vat = RaCompanyVat::available() ? ['vat_rate_bps' => $bps = RaCompanyVat::rateOn(now('Europe/London')), 'vat_number' => $bps ? RaCompanyVat::settings()->vat_number : null] : [];
                DB::table('ra_platform_statements')->insertOrIgnore(['ra_shop_id' => $shop, 'period' => $period, 'status' => 'open', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()] + $vat);
                $st = DB::table('ra_platform_statements')->where('ra_shop_id', $shop)->where('period', $period)->lockForUpdate()->first();
                if ($st->status !== 'open') return 0; // paid statements are never reopened; new charges wait for review
                DB::table('ra_platform_charges')->where('ra_shop_id', $shop)->where('period', $period)->where('status', 'open')->whereNull('ra_platform_statement_id')
                    ->update(['ra_platform_statement_id' => $st->id, 'status' => 'billed', 'updated_at' => now()]);
                $this->retotal($st->id);
                return 1;
            });
        }
        $this->audit($actor, 'statements.built', null, null, ['period' => $period, 'statements' => $touched]);
        return $touched;
    }

    public function waive(int $actor, int $chargeId, string $reason): void
    {
        if (trim($reason) === '') throw ValidationException::withMessages(['reason' => 'Give a reason for waiving this charge.']);
        DB::transaction(function () use ($actor, $chargeId, $reason) {
            $c = DB::table('ra_platform_charges')->where('id', $chargeId)->lockForUpdate()->first();
            abort_unless($c, 404);
            if ($c->status === 'waived') return;
            if ($c->ra_platform_statement_id) {
                $st = DB::table('ra_platform_statements')->where('id', $c->ra_platform_statement_id)->lockForUpdate()->first();
                if ($st && $st->status !== 'open') throw ValidationException::withMessages(['charge' => 'This charge is on a paid statement. Refund it in Stripe instead.']);
            }
            DB::table('ra_platform_charges')->where('id', $chargeId)->update(['status' => 'waived', 'waive_reason' => mb_substr(trim($reason), 0, 500), 'updated_at' => now()]);
            if ($c->ra_platform_statement_id) $this->retotal((int) $c->ra_platform_statement_id);
            $this->audit($actor, 'charge.waived', 'charge', $chargeId, ['amount_pence' => (int) $c->amount_pence]);
        });
    }

    private function retotal(int $statementId): void
    {
        // Charges are net. VAT uses the statement's own issued rate (none for statements issued without VAT).
        $net = (int) DB::table('ra_platform_charges')->where('ra_platform_statement_id', $statementId)->where('status', 'billed')->sum('amount_pence');
        $row = ['total_pence' => $net, 'stripe_session_id' => null, 'updated_at' => now()];
        if (RaCompanyVat::available()) {
            $bps = DB::table('ra_platform_statements')->where('id', $statementId)->value('vat_rate_bps');
            $vat = RaCompanyVat::vatOn($net, $bps === null ? null : (int) $bps);
            $row = ['net_pence' => $net, 'vat_pence' => $vat, 'total_pence' => $net + $vat] + $row;
        }
        DB::table('ra_platform_statements')->where('id', $statementId)->update($row);
    }

    // ---- payment ----------------------------------------------------------------

    /** Shop owner pays a statement by card. Returns the Stripe Checkout URL. */
    public function checkout(int $shop, int $actor, int $statementId, string $successUrl, string $cancelUrl): string
    {
        if (!$this->chargingEnabled()) throw ValidationException::withMessages(['billing' => 'Card payment of statements is not switched on yet.']);
        $st = DB::table('ra_platform_statements')->where('id', $statementId)->where('ra_shop_id', $shop)->first();
        abort_unless($st, 404);
        if ($st->status !== 'open' || (int) $st->total_pence <= 0) throw ValidationException::withMessages(['billing' => 'This statement has nothing to pay.']);
        if (\Illuminate\Support\Facades\Schema::hasTable('ra_dd_collections') && DB::table('ra_dd_collections')->where('kind', 'statement')->where('ref', (string) $st->id)->whereIn('status', ['pending', 'processing'])->exists()) {
            throw ValidationException::withMessages(['billing' => 'This statement is already being collected by Direct Debit.']);
        }
        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment', 'client_reference_id' => 'stmt-'.$st->id, 'success_url' => $successUrl, 'cancel_url' => $cancelUrl,
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => (int) $st->total_pence,
                'product_data' => ['name' => 'Repair Access fees '.$st->period]]]],
            'metadata' => ['ra_platform_statement_id' => (string) $st->id, 'ra_shop_id' => (string) $shop, 'total_pence' => (string) $st->total_pence],
            'payment_intent_data' => ['metadata' => ['ra_platform_statement_id' => (string) $st->id]],
        ], ['idempotency_key' => 'ra-stmt-'.$st->id.'-'.$st->total_pence.'-'.$st->updated_at]);
        DB::table('ra_platform_statements')->where('id', $st->id)->where('status', 'open')->update(['stripe_session_id' => $session->id, 'updated_at' => DB::raw('updated_at')]);
        $this->audit($actor, 'statement.checkout_started', 'statement', $st->id, ['total_pence' => (int) $st->total_pence]);
        return $session->url;
    }

    /** Verified webhook event. Returns true when it was a statement payment. */
    public function handleWebhook(string $type, array $object): bool
    {
        $id = (int) ($object['metadata']['ra_platform_statement_id'] ?? 0);
        if ($type !== 'checkout.session.completed' || !$id) return false;
        DB::transaction(function () use ($id, $object) {
            $st = DB::table('ra_platform_statements')->where('id', $id)->lockForUpdate()->first();
            if (!$st || $st->status === 'paid' || ($object['payment_status'] ?? '') !== 'paid') return;
            if (($object['id'] ?? '') !== $st->stripe_session_id || (int) ($object['amount_total'] ?? -1) !== (int) $st->total_pence) {
                $this->audit(null, 'statement.payment_mismatch', 'statement', $id, ['session' => $object['id'] ?? null]);
                return;
            }
            DB::table('ra_platform_statements')->where('id', $id)->update(['status' => 'paid', 'paid_at' => now(), 'stripe_payment_intent_id' => $object['payment_intent'] ?? null, 'updated_at' => now()]);
            DB::table('ra_platform_charges')->where('ra_platform_statement_id', $id)->where('status', 'billed')->update(['status' => 'paid', 'updated_at' => now()]);
            $this->audit(null, 'statement.paid', 'statement', $id, ['total_pence' => (int) $st->total_pence]);
        });
        return true;
    }

    // ---- helpers ----------------------------------------------------------------

    private function toHundredths(string $value, string $field, int $max): int
    {
        $value = trim($value) === '' ? '0' : trim($value);
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $value)) throw ValidationException::withMessages([$field => 'Use a number with up to 2 decimal places.']);
        [$whole, $frac] = array_pad(explode('.', $value, 2), 2, '');
        $n = (int) $whole * 100 + (int) str_pad($frac, 2, '0');
        if ($n > $max) throw ValidationException::withMessages([$field => 'That amount is too large.']);
        return $n;
    }

    private function audit(?int $actor, string $action, ?string $type, ?int $id, array $details): void
    {
        DB::table('ra_platform_billing_audit')->insert(['actor_id' => $actor, 'action' => $action, 'entity_type' => $type, 'entity_id' => $id,
            'details' => json_encode($details), 'created_at' => now()]);
    }
}
