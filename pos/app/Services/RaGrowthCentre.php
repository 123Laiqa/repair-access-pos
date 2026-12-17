<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Business Growth Centre: catalogue, per-service delivery model, server-side quotes from versioned Super Admin offers,
 * accepted-agreement snapshots, optional Stripe monthly checkout (Soft Access account), and exactly one CRM record.
 */
class RaGrowthCentre
{
    /** Tabs on the Growth Centre page (item 6 of the 17 Dec brief). Services not listed go under Other services. */
    public const TABS = [
        'website' => ['label' => 'Website', 'services' => ['website', 'seo']],
        'marketing' => ['label' => 'Marketing', 'services' => ['google_ads', 'social', 'design', 'video', 'seo']],
        'other' => ['label' => 'Other services', 'services' => null],
    ];

    public static function tabOf(string $service): array
    {
        $in = [];
        foreach (self::TABS as $tab => $t) if ($t['services'] !== null && in_array($service, $t['services'], true)) $in[] = $tab;
        return $in ?: ['other'];
    }

    public const MODES = ['ai' => 'AI Plan', 'human' => 'Human Plan', 'hybrid' => 'AI + Human Plan'];
    public const MODE_TEXT = [
        'ai' => 'Approved work is handled by AI agents. Exceptions go to a person.',
        'human' => 'A Soft Access team member delivers your service.',
        'hybrid' => 'People and AI share the work. AI can take over eligible tasks if your specialist is away, within your agreed permissions.',
    ];

    public function services(bool $enabledOnly = true)
    {
        return DB::table('ra_growth_services')->when($enabledOnly, fn ($q) => $q->where('enabled', 1))->orderBy('sort')->get()
            ->map(function ($s) { $s->modes = json_decode($s->modes_enabled ?? '[]', true) ?: []; return $s; });
    }

    /** Current offer for a shop: its private offer if one is published, else the public one; latest version in effect today. */
    public function offer(string $service, string $mode, int $shop): ?object
    {
        $base = fn ($shopId) => DB::table('ra_growth_offers')->where('service_key', $service)->where('mode', $mode)->where('published', 1)
            ->whereDate('effective_from', '<=', now('Europe/London')->toDateString())
            ->when($shopId === null, fn ($q) => $q->whereNull('ra_shop_id'), fn ($q) => $q->where('ra_shop_id', $shopId))
            ->orderByDesc('effective_from')->orderByDesc('version')->first();
        return $base($shop) ?? $base(null);
    }

    public function saveOffer(array $in, int $actor): int
    {
        $svc = DB::table('ra_growth_services')->where('key', $in['service_key'])->first();
        if (!$svc || !isset(self::MODES[$in['mode']])) throw ValidationException::withMessages(['service_key' => 'Unknown service or plan.']);
        $shop = !empty($in['ra_shop_id']) ? (int) $in['ra_shop_id'] : null;
        if ($shop && !DB::table('ra_shops')->where('id', $shop)->exists()) throw ValidationException::withMessages(['ra_shop_id' => 'Unknown shop.']);
        $price = trim((string) ($in['price'] ?? ''));
        if ($price !== '' && !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $price)) throw ValidationException::withMessages(['price' => 'Enter a monthly price in pounds, or leave it blank for quote-only.']);
        $version = (int) DB::table('ra_growth_offers')->where('service_key', $svc->key)->where('mode', $in['mode'])
            ->when($shop === null, fn ($q) => $q->whereNull('ra_shop_id'), fn ($q) => $q->where('ra_shop_id', $shop))->max('version') + 1;
        $id = DB::table('ra_growth_offers')->insertGetId([
            'service_key' => $svc->key, 'mode' => $in['mode'], 'ra_shop_id' => $shop, 'version' => $version,
            'price_pence' => $price === '' ? null : (int) round(((float) $price) * 100), 'currency' => 'GBP', 'tax_treatment' => $in['tax_treatment'] ?? 'standard_rated',
            'frequency' => $in['frequency'] ?? null, 'inclusions' => $in['inclusions'] ?? null, 'limits' => $in['limits'] ?? null, 'turnaround' => $in['turnaround'] ?? null,
            'approvals' => $in['approvals'] ?? null, 'published' => !empty($in['published']), 'effective_from' => $in['effective_from'] ?? now('Europe/London')->toDateString(),
            'created_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'growth.offer_saved',
            'details' => json_encode(['offer' => $id, 'service' => $svc->key, 'mode' => $in['mode'], 'version' => $version, 'private' => (bool) $shop]), 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    /** Quote for a selection [service_key => mode]. Prices come only from offers; unpublished lines become quote requests. */
    public function quote(int $shop, array $selection): array
    {
        $services = $this->services()->keyBy('key');
        $lines = [];
        foreach ($selection as $key => $mode) {
            if ($mode === null || $mode === '' || $mode === 'none') continue;
            $s = $services[$key] ?? null;
            if (!$s) throw ValidationException::withMessages(["selection.$key" => 'That service is not available.']);
            if (!isset(self::MODES[$mode]) || !in_array($mode, $s->modes, true)) throw ValidationException::withMessages(["selection.$key" => 'That plan is not available for ' . $s->name . '.']);
            $o = $this->offer($key, $mode, $shop);
            $lines[] = ['service' => $key, 'service_name' => $s->name, 'mode' => $mode, 'mode_name' => self::MODES[$mode],
                'offer_id' => $o?->id, 'offer_version' => $o?->version, 'private' => (bool) ($o?->ra_shop_id),
                'price_pence' => $o?->price_pence, 'currency' => 'GBP', 'tax_treatment' => $o?->tax_treatment ?? 'standard_rated',
                'inclusions' => $o?->inclusions, 'limits' => $o?->limits, 'frequency' => $o?->frequency, 'turnaround' => $o?->turnaround, 'approvals' => $o?->approvals,
                'quote_only' => !$o || $o->price_pence === null];
        }
        if (!$lines) throw ValidationException::withMessages(['selection' => 'Choose a plan for at least one service.']);
        $priced = array_filter($lines, fn ($l) => !$l['quote_only']);
        return ['lines' => $lines, 'monthly_total_pence' => array_sum(array_column($priced, 'price_pence')), 'has_quote_lines' => count($priced) !== count($lines)];
    }

    /** Accepts exactly the reviewed quote; the same acceptance key returns the same agreement. */
    public function accept(int $shop, int $user, array $selection, string $key, string $expectedHash): object
    {
        $q = $this->quote($shop, $selection);
        if (!hash_equals(self::hash($q), $expectedHash)) throw ValidationException::withMessages(['selection' => 'Prices changed since you reviewed them. Please review again.']);
        return DB::transaction(function () use ($shop, $user, $q, $key) {
            $existing = DB::table('ra_growth_agreements')->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) { abort_unless((int) $existing->ra_shop_id === $shop, 409); return $existing; }
            $status = $q['has_quote_lines'] ? 'quote_requested' : (app(RaPlatformStore::class)->ready() ? 'pending_payment' : 'awaiting_billing');
            $id = DB::table('ra_growth_agreements')->insertGetId(['ra_shop_id' => $shop, 'status' => $status, 'lines' => json_encode($q['lines']),
                'monthly_total_pence' => $q['monthly_total_pence'], 'currency' => 'GBP', 'accepted_by' => $user, 'accepted_at' => now(),
                'idempotency_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $user, 'ra_shop_id' => $shop, 'action' => 'growth.agreement_accepted',
                'details' => json_encode(['agreement' => $id, 'status' => $status, 'monthly_total_pence' => $q['monthly_total_pence']]), 'created_at' => now(), 'updated_at' => now()]);
            return DB::table('ra_growth_agreements')->find($id);
        });
    }

    public static function hash(array $quote): string
    {
        return hash('sha256', json_encode(array_map(fn ($l) => [$l['service'], $l['mode'], $l['offer_id'], $l['price_pence']], $quote['lines'])));
    }

    /** One CRM record per agreement: the agreement key is the CRM idempotency key, so retries never duplicate. */
    public function syncToCrm(object $agreement, $user): void
    {
        $portal = app(RaCrmPortal::class);
        if (!$portal->configured()) return;
        $lines = json_decode($agreement->lines, true);
        $res = $portal->post($user, 'growth/agreements', ['agreement_key' => $agreement->idempotency_key, 'status' => $agreement->status,
            'monthly_total_minor' => (int) $agreement->monthly_total_pence, 'currency' => $agreement->currency,
            'lines' => array_map(fn ($l) => ['service' => $l['service'], 'service_name' => $l['service_name'], 'mode' => $l['mode'], 'price_minor' => $l['price_pence'],
                'offer_version' => $l['offer_version'], 'quote_only' => $l['quote_only']], $lines)], $agreement->idempotency_key);
        DB::table('ra_growth_agreements')->where('id', $agreement->id)->update(['crm_attempts' => DB::raw('crm_attempts + 1'),
            'crm_status' => $res['ok'] ? 'sent' : 'failed', 'crm_ref' => $res['ok'] ? ($res['data']['reference'] ?? null) : null,
            'crm_synced_at' => $res['ok'] ? now() : null, 'updated_at' => now()]);
    }

    public static function newKey(): string
    {
        return 'grow-' . Str::uuid();
    }
}
