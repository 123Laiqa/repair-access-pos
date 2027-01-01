<?php

namespace App\Services\BrowserAssist;

use Illuminate\Support\Facades\DB;

final class EvaLedger
{
    // Reserve the full model context even though the request is a fixed short string.
    public const MAX_INPUT = 1048576;

    public const MAX_OUTPUT = 128;

    public const HOLD = self::MAX_INPUT * 2 + self::MAX_OUTPUT * 10;

    public const LEASE = 30000;

    public static function nowMs(): int
    {
        return now()->getTimestampMs();
    }

    public static function rows()
    {
        return DB::table('ra_eva_browser_usage');
    }

    // First statement takes a write lock even on SQLite. No network or browser work under lock.
    public static function locked(callable $fn, bool $cleanup = false)
    {
        return DB::transaction(function () use ($fn, $cleanup) {
            $gate = DB::table('ra_eva_browser_gate')->where('id', 1);
            abort_unless($gate->increment('revision') === 1, 503);
            abort_if(! $cleanup && $gate->value('stopped'), 503);

            return $fn();
        }, 3);
    }

    public static function reserve(object $row, array $shop): void
    {
        $global = config('eva_browser.global');
        $crm = config('eva_browser.crm');
        abort_unless(is_int($crm) && $crm > 0 && is_int($global) && $global > $crm, 503);
        $service = $row->mode === 'crm';
        abort_unless($service || in_array($row->mode, ['tab', 'cloud'], true), 503);
        $bucket = self::rows()->where('mode', $service ? '=' : '!=', 'crm');
        $local = self::rows()->where('ra_shop_id', $row->ra_shop_id);
        // Browser time stays separate. Both consumers debit the same shop and lifetime total.
        foreach ([[self::rows(), $global], [$bucket, $service ? $crm : $global - $crm],
            [$local, $shop['budget'] ?? null]] as [$query, $money]) {
            abort_unless(is_int($money) && $money > 0, 503);
            abort_if($query->sum('micro_usd') > $money - self::HOLD, 429);
        }
        $lease = [];
        if (!$service) {
            foreach ([[self::rows(), config('eva_browser.ms')], [$local, $shop['ms'] ?? null]] as [$query, $ms]) {
                abort_unless(is_int($ms) && $ms > 0, 503);
                abort_if($query->sum('tab_ms') + $query->sum('cloud_ms') > $ms - self::LEASE, 429);
            }
            $lease[$row->mode.'_ms'] = self::LEASE;
        }
        $start = self::nowMs();
        abort_unless(self::rows()->where('session_id', $row->session_id)->where('phase', 'approved')
            ->where('ra_shop_id', $row->ra_shop_id)->where('mode', $row->mode)->update($lease + [
                'phase' => 'reserved', 'micro_usd' => self::HOLD,
                'started_ms' => $start, 'deadline_ms' => $start + self::LEASE, 'updated_at' => now(),
            ]) === 1, 409);
    }

    // Settle once even if the customer stopped during inference. Missing usage retains full hold.
    public static function settle(int $id, array $usage): void
    {
        $counts = [];
        foreach (['input_tokens', 'output_tokens', 'cache_creation_input_tokens', 'cache_read_input_tokens'] as $field) {
            $v = array_key_exists($field, $usage) ? $usage[$field] : (str_starts_with($field, 'cache_') ? 0 : null);
            abort_unless(is_int($v) && $v >= 0 && $v <= 100000000, 502);
            $counts[$field] = $v;
        }
        abort_unless($counts['input_tokens'] > 0 && $counts['output_tokens'] > 0, 502);
        // No caching requested. If returned, conservatively value writes at the one-hour rate and halt.
        $cost = 2 * $counts['input_tokens'] + 10 * $counts['output_tokens'] + 4 * $counts['cache_creation_input_tokens'] + intdiv($counts['cache_read_input_tokens'] + 9, 10);
        $breach = $counts['input_tokens'] > self::MAX_INPUT || $counts['output_tokens'] > self::MAX_OUTPUT
            || $counts['cache_creation_input_tokens'] || $counts['cache_read_input_tokens'];
        self::locked(function () use ($id, $cost, $counts, $breach) {
            abort_unless(self::rows()->where('session_id', $id)->where('phase', 'reserved')->update($counts + [
                'micro_usd' => $cost, 'phase' => $breach ? 'blocked' : 'metered', 'updated_at' => now(),
            ]) === 1, 409);
            if ($breach) {
                DB::table('ra_eva_browser_gate')->where('id', 1)->update(['stopped' => true]);
            }
        }, true);
        abort_if($breach, 429);
    }
}
