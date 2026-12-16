<?php

namespace App\Services\Accounting;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * One-way POS → accounting export. Each branch's day is posted once (unique per connection and day); a retry
 * reuses the same idempotency key, and a day whose figures change after sending is flagged for review rather
 * than re-posted or overwritten. Nothing before the connection's start date is ever sent (no backfill).
 */
class AccountingSync
{
    public function __construct(private DailySummary $summary) {}

    public function provider(object $conn): AccountingProvider
    {
        if ($conn->provider === 'simulated' && config('ra_accounting.simulated')) return app(SimulatedProvider::class);
        if ($conn->provider === 'sage' && SageProvider::available()) return new SageProvider(isset($conn->id) ? $conn : null);
        if ($conn->provider === 'xero' && XeroProvider::available()) return new XeroProvider(isset($conn->id) ? $conn : null);
        if ($conn->provider === 'quickbooks' && QuickBooksProvider::available()) return new QuickBooksProvider(isset($conn->id) ? $conn : null);
        throw ValidationException::withMessages(['provider' => 'This provider is not available yet.']);
    }

    public function mappings(object $conn): array
    {
        return DB::table('ra_accounting_mappings')->where('ra_accounting_connection_id', $conn->id)->pluck('remote_code', 'local_key')->all();
    }

    /** The mapping keys a summary needs. */
    public function requiredKeys(array $s): array
    {
        $keys = $s['sales'] ? ['sales'] : [];
        if ($s['credits']) $keys[] = 'refunds';
        foreach (array_keys($s['sales'] + $s['credits']) as $bps) $keys[] = 'vat:' . $bps;
        foreach (array_keys($s['payments'] + $s['refunds']) as $m) $keys[] = 'payment:' . $m;

        return array_values(array_unique($keys));
    }

    public function hash(array $s): string
    {
        return hash('sha256', json_encode([$s['sales'], $s['credits'], $s['payments'], $s['refunds'], $s['sale_ids'], $s['credit_note_ids'], $s['refund_ids']]));
    }

    /** Preview rows for each day and branch: figures, what blocks it, and whether it was already sent. */
    public function preview(object $conn, string $from, string $to): array
    {
        [$f, $t] = $this->range($from, $to);
        $map = $this->mappings($conn);
        $sent = DB::table('ra_accounting_sync_items')->where('ra_accounting_connection_id', $conn->id)->get()->keyBy('source_key');
        $today = CarbonImmutable::today(config('app.timezone'))->toDateString();
        $rows = [];
        for ($d = $f; $d->lte($t); $d = $d->addDay()) {
            foreach ($this->summary->forDay($conn->ra_shop_id, $d->toDateString()) as $s) {
                $s['hash'] = $this->hash($s);
                $s['missing'] = array_values(array_filter($this->requiredKeys($s), fn ($k) => empty($map[$k])));
                $s['item'] = $sent[$s['source_key']] ?? null;
                $s['state'] = match (true) {
                    $s['date'] < (string) $conn->sync_from => 'before_start',
                    $s['date'] >= $today => 'day_open',
                    $s['item'] && $s['item']->status === 'sent' && $s['item']->payload_hash === $s['hash'] => 'sent',
                    $s['item'] && $s['item']->status === 'sent' => 'changed',
                    in_array(-1, array_keys($s['credits']), true) => 'unknown_vat',
                    (bool) $s['missing'] => 'needs_mapping',
                    $s['totals']['unreconciled'] !== 0 => 'unreconciled',
                    default => $s['item'] && $s['item']->status === 'failed' ? 'retry' : 'ready',
                };
                $rows[] = $s;
            }
        }

        return $rows;
    }

    /** Sends the ready days in the range. Returns counts by outcome. */
    public function sync(object $conn, string $from, string $to, int $userId): array
    {
        if ($conn->status !== 'connected') throw ValidationException::withMessages(['sync' => 'Accounting export is ' . $conn->status . '. Nothing was sent.']);
        $provider = $this->provider($conn);
        $map = $this->mappings($conn);
        $counts = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        foreach ($this->preview($conn, $from, $to) as $s) {
            if ($s['state'] === 'changed') {
                DB::table('ra_accounting_sync_items')->where('id', $s['item']->id)->update(['last_error' => 'Figures changed after sending (' . substr($s['hash'], 0, 8) . '). Review in your accounting software; nothing was re-sent.', 'updated_at' => now()]);
            }
            if (! in_array($s['state'], ['ready', 'retry'], true)) { $counts['skipped']++; continue; }
            $key = "ra:{$conn->id}:{$s['source_key']}:" . substr($s['hash'], 0, 16);
            $payload = $this->payload($s, $map);
            DB::transaction(function () use ($conn, $s, $key, $payload, $provider, $userId, &$counts) {
                $item = DB::table('ra_accounting_sync_items')->where('ra_accounting_connection_id', $conn->id)->where('source_key', $s['source_key'])->lockForUpdate()->first();
                if ($item && $item->status === 'sent') { $counts['skipped']++; return; } // another request sent it meanwhile
                $base = ['ra_accounting_connection_id' => $conn->id, 'ra_shop_id' => $conn->ra_shop_id, 'ra_branch_id' => $s['branch_id'], 'business_date' => $s['date'],
                    'source_key' => $s['source_key'], 'payload_hash' => $s['hash'], 'totals' => json_encode($s['totals']), 'updated_at' => now()];
                try {
                    $ref = $provider->post($conn->organisation_id, $payload, $key);
                    $row = $base + ['status' => 'sent', 'provider_reference' => $ref, 'last_error' => null, 'sent_by' => $userId, 'sent_at' => now(), 'attempts' => ($item->attempts ?? 0) + 1];
                    $counts['sent']++;
                } catch (Throwable $e) {
                    $row = $base + ['status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 500), 'attempts' => ($item->attempts ?? 0) + 1];
                    $counts['failed']++;
                }
                $item ? DB::table('ra_accounting_sync_items')->where('id', $item->id)->update($row)
                      : DB::table('ra_accounting_sync_items')->insert($row + ['created_at' => now()]);
            });
        }
        self::audit($conn->ra_shop_id, $userId, 'accounting.sync', ['connection' => $conn->id, 'from' => $from, 'to' => $to] + $counts);

        return $counts;
    }

    /** Provider-neutral posting: one sales document and, if needed, one credit note, plus payments. */
    public function payload(array $s, array $map): array
    {
        $ref = 'RA-' . $s['branch_id'] . '-' . $s['date'];
        $lines = fn (array $rows, string $account) => array_values(array_map(fn ($bps, $r) => ['description' => 'POS sales ' . $s['date'] . ' at ' . ($bps / 100) . '% VAT',
            'account' => $map[$account], 'tax_code' => $map['vat:' . $bps], 'net_pence' => $r['net'], 'vat_pence' => $r['vat']], array_keys($rows), $rows));

        return ['reference' => $ref, 'date' => $s['date'], 'branch_id' => $s['branch_id'],
            'sales' => $s['sales'] ? ['reference' => $ref, 'lines' => $lines($s['sales'], 'sales')] : null,
            'credit_note' => $s['credits'] ? ['reference' => $ref . '-CN', 'lines' => $lines($s['credits'], 'refunds')] : null,
            'payments' => array_values(array_map(fn ($m, $p) => ['account' => $map['payment:' . $m], 'method' => $m, 'amount_pence' => $p], array_keys($s['payments']), $s['payments'])),
            'refunds' => array_values(array_map(fn ($m, $p) => ['account' => $map['payment:' . $m], 'method' => $m, 'amount_pence' => $p], array_keys($s['refunds']), $s['refunds'])),
            'source' => ['sales' => $s['sale_ids'], 'credit_notes' => $s['credit_note_ids'], 'refunds' => $s['refund_ids']]];
    }

    public static function audit(int $shop, int $userId, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $userId, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details),
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function range(string $from, string $to): array
    {
        $f = CarbonImmutable::parse($from, config('app.timezone'))->startOfDay();
        $t = CarbonImmutable::parse($to, config('app.timezone'))->startOfDay();
        if ($t->lt($f) || $f->diffInDays($t) >= config('ra_accounting.max_days_per_sync', 31)) {
            throw ValidationException::withMessages(['to' => 'Choose up to ' . config('ra_accounting.max_days_per_sync', 31) . ' days, ending on or after the start.']);
        }

        return [$f, $t];
    }
}
