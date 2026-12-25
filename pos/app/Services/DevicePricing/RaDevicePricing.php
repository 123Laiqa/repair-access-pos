<?php

namespace App\Services\DevicePricing;

use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The shop's Device Buying & Selling workspace (Dot's 17 Dec brief).
 *
 * Buy side: the shop's buyback offers (ra_sell_valuations). These have no colour, so buyback is colour-independent.
 * Sell side: selling prices saved as drafts (ra_device_sell_prices) before there is stock. Saving a price never lists
 * anything: stock and publishing stay separate, and Add Stock only reads a suggestion.
 *
 * Every change is previewed (old → new, scope, skipped lines) and applied only with the preview's fingerprint.
 * Each application is a logged run that can be undone while the price has not been changed again since.
 * Recurring application is opt-in per rule, limited per price, and pauses when references go stale.
 * The same preview and apply calls serve the POS assistant (Ollama), with the same role and shop checks.
 */
final class RaDevicePricing
{
    public const FEATURE = 'device-pricing';
    public const SIDES = ['buy' => 'Buying (buyback offers)', 'sell' => 'Selling prices'];

    public function __construct(private RaReferencePrices $refs) {}

    public static function enabled(): bool
    {
        return RaReferencePrices::enabled();
    }

    /** Owners and managers of an approved shop with the feature on. Returns the shop id. */
    public function actor($user, bool $write = true): int
    {
        abort_unless(self::enabled(), 404);
        $roles = $write ? ['owner', 'manager'] : ['owner', 'manager', 'cashier', 'technician'];
        abort_unless($user && !$user->trashed() && $user->ra_status === 'active' && in_array($user->ra_role, $roles, true), 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless($shop && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        abort_unless(RaShopFeatures::allows($shop, self::FEATURE), 403, 'Device buying & selling prices are switched off in Plugins.');
        return $shop;
    }

    /** Shop devices linked to a catalogue model: [device id => ['model_id', 'brand', 'model']]. */
    public function devices(int $shop, array $brands = [], array $modelIds = []): array
    {
        $models = $this->refs->models();
        $byName = [];
        foreach ($models as $id => $m) $byName[RaReferencePrices::normalise($m['brand'].' '.$m['name'])][] = $id;
        $out = [];
        foreach (DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', 1)->orderByRaw(\App\Support\RaBrandOrder::sql('brand'))->orderBy('brand')->orderBy('model')->get(['id', 'brand', 'model', 'master_id']) as $d) {
            $modelId = $d->master_id && isset($models[$d->master_id]) ? (int) $d->master_id : null;
            if (!$modelId) {
                $hits = $byName[RaReferencePrices::normalise($d->brand.' '.$d->model)] ?? [];
                $modelId = count($hits) === 1 ? $hits[0] : null;
            }
            if (!$modelId) continue;
            if ($brands && !in_array(mb_strtolower($d->brand), array_map('mb_strtolower', $brands), true)) continue;
            if ($modelIds && !in_array($modelId, $modelIds, true)) continue;
            $out[$d->id] = ['model_id' => $modelId, 'brand' => $d->brand, 'model' => $d->model];
        }
        return $out;
    }

    /** Validates a preview request. */
    public function params(array $in): array
    {
        $side = $in['side'] ?? null;
        if (!isset(self::SIDES[$side])) throw ValidationException::withMessages(['side' => 'Choose buying or selling.']);
        $source = $this->refs->source((int) ($in['source_id'] ?? 0));
        if (!$source) throw ValidationException::withMessages(['source_id' => 'Choose a price source.']);
        if (!in_array($source->price_type, config('ra_reference_prices.sides.'.$side, []), true)) {
            throw ValidationException::withMessages(['source_id' => $side === 'buy'
                ? 'Buying prices use cash buyback sources only. Voucher and retail prices are kept separate.'
                : 'Selling prices use retail sale sources only. Buyback prices are kept separate.']);
        }
        if (!RaReferencePrices::canUse($source, 'apply')) throw ValidationException::withMessages(['source_id' => 'This source is not approved for applying prices.']);
        $type = $in['adjust_type'] ?? 'percent';
        if (!in_array($type, ['percent', 'fixed'], true)) throw ValidationException::withMessages(['adjust_type' => 'Adjust by a percentage or a fixed amount.']);
        $value = (int) ($in['adjust_value'] ?? 0);
        if ($type === 'percent' && ($value < -9000 || $value > 50000)) throw ValidationException::withMessages(['adjust_value' => 'Percentage must be between -90% and +500%.']);
        if ($type === 'fixed' && abs($value) > 10_000_000) throw ValidationException::withMessages(['adjust_value' => 'That amount is too large.']);
        $round = in_array($in['round'] ?? 'none', ['none', 'pound', 'ninety_nine'], true) ? ($in['round'] ?? 'none') : 'none';
        $brands = array_values(array_filter(array_map(fn ($b) => mb_substr(trim((string) $b), 0, 100), (array) ($in['brands'] ?? []))));
        $models = array_values(array_unique(array_filter(array_map('intval', (array) ($in['model_ids'] ?? [])))));
        $limit = isset($in['max_change_bps']) && $in['max_change_bps'] !== null ? max(0, (int) $in['max_change_bps']) : null;
        return ['side' => $side, 'source_id' => (int) $source->id, 'adjust_type' => $type, 'adjust_value' => $value, 'round' => $round,
            'brands' => $brands, 'model_ids' => $models, 'max_change_bps' => $limit];
    }

    /** Percent values are basis points (500 = +5%); fixed values are pence. */
    public static function adjust(int $ref, array $p): int
    {
        $v = $p['adjust_type'] === 'percent' ? intdiv($ref * (10000 + $p['adjust_value']) + 5000, 10000) : $ref + $p['adjust_value'];
        $v = match ($p['round']) {
            'pound' => (int) (round($v / 100) * 100),
            'ninety_nine' => max(99, (int) (round($v / 100) * 100) - 1),
            default => $v,
        };
        return max(1, $v);
    }

    /** Old → new for one shop. Nothing changes here. */
    public function preview(int $shop, array $p, bool $lock = false): array
    {
        $lines = []; $skipped = [];
        $devices = $this->devices($shop, $p['brands'], $p['model_ids']);
        $refInfo = fn ($ref) => ['ref_id' => (int) $ref->id, 'ref_pence' => (int) $ref->price_pence, 'observed_at' => (string) $ref->observed_at, 'link' => $ref->link];
        $skip = function (string $label, string $why) use (&$skipped) { $skipped[] = ['label' => $label, 'reason' => $why]; };
        $limited = function (int $old, int $new) use ($p) {
            return $p['max_change_bps'] !== null && $old > 0 && intdiv(abs($new - $old) * 10000, $old) > $p['max_change_bps'];
        };

        if ($p['side'] === 'buy') {
            $q = DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->where('active', 1)->whereNull('junked_at')
                ->whereIn('device_id', array_keys($devices) ?: [0])->orderBy('device_id')->orderBy('storage_gb')->orderBy('id');
            if ($lock) $q->lockForUpdate();
            foreach ($q->get() as $v) {
                $d = $devices[$v->device_id];
                $label = trim($d['brand'].' '.$d['model'].' '.($v->storage_gb ? $v->storage_gb.'GB ' : '').$v->grade);
                $ref = $this->refs->current($p['source_id'], $d['model_id'], $v->storage_gb ? (int) $v->storage_gb : null, $v->grade);
                if (!$ref) { $skip($label, 'No reference price for this storage and grade.'); continue; }
                if (RaReferencePrices::stale($ref)) { $skip($label, 'The reference price is stale.'); continue; }
                $new = self::adjust((int) $ref->price_pence, $p);
                if ($new === (int) $v->offer_pence) continue;
                if ($limited((int) $v->offer_pence, $new)) { $skip($label, 'Change is over the rule\'s limit: review by hand.'); continue; }
                $lines[] = ['target' => 'valuation', 'id' => (int) $v->id, 'label' => $label, 'old' => (int) $v->offer_pence, 'new' => $new] + $refInfo($ref);
            }
        } else {
            foreach ($devices as $deviceId => $d) {
                foreach ($this->refs->keysFor($p['source_id'], $d['model_id']) as $ref) {
                    $storage = (int) $ref->storage_gb;
                    $label = trim($d['brand'].' '.$d['model'].' '.($storage ? $storage.'GB ' : '').$ref->grade);
                    if (RaReferencePrices::stale($ref)) { $skip($label, 'The reference price is stale.'); continue; }
                    $new = self::adjust((int) $ref->price_pence, $p);
                    $q = DB::table('ra_device_sell_prices')->where('ra_shop_id', $shop)->where('device_id', $deviceId)->where('storage_gb', $storage)
                        ->whereRaw('LOWER(grade) = ?', [mb_strtolower($ref->grade)])->orderBy('colour');
                    if ($lock) $q->lockForUpdate();
                    $existing = $q->get();
                    if ($existing->isEmpty()) {
                        $lines[] = ['target' => 'sell_new', 'id' => null, 'device_id' => $deviceId, 'storage_gb' => $storage, 'colour' => '', 'grade' => $ref->grade,
                            'label' => $label.' (any colour)', 'old' => null, 'new' => $new] + $refInfo($ref);
                        continue;
                    }
                    foreach ($existing as $e) {
                        $l = $label.($e->colour !== '' ? ' '.$e->colour : ' (any colour)');
                        if ($new === (int) $e->price_pence) continue;
                        if ($limited((int) $e->price_pence, $new)) { $skip($l, 'Change is over the rule\'s limit: review by hand.'); continue; }
                        $lines[] = ['target' => 'sell', 'id' => (int) $e->id, 'label' => $l, 'old' => (int) $e->price_pence, 'new' => $new] + $refInfo($ref);
                    }
                }
            }
        }
        $fp = hash('sha256', json_encode([$shop, $p, array_map(fn ($l) => [$l['target'], $l['id'], $l['device_id'] ?? null, $l['storage_gb'] ?? null,
            $l['grade'] ?? null, $l['old'], $l['new'], $l['ref_id']], $lines)]));
        return ['lines' => $lines, 'skipped' => $skipped, 'fingerprint' => $fp, 'devices' => count($devices)];
    }

    /**
     * Applies a preview. Manual and assistant runs must pass the preview's fingerprint; if anything changed since,
     * nothing is applied. Returns the run id.
     */
    public function apply(int $shop, array $p, ?string $fingerprint, ?int $actor, string $mode = 'manual', ?int $ruleId = null): int
    {
        return DB::transaction(function () use ($shop, $p, $fingerprint, $actor, $mode, $ruleId) {
            $pv = $this->preview($shop, $p, true);
            if ($fingerprint !== null && !hash_equals($pv['fingerprint'], $fingerprint)) {
                throw ValidationException::withMessages(['fingerprint' => 'Prices or references changed since the preview. Preview again before applying.']);
            }
            $changes = []; $failed = 0;
            foreach ($pv['lines'] as $l) {
                if ($l['target'] === 'valuation') {
                    $n = DB::table('ra_sell_valuations')->where('id', $l['id'])->where('ra_shop_id', $shop)->where('offer_pence', $l['old'])
                        ->update(['offer_pence' => $l['new'], 'updated_at' => now()]);
                } elseif ($l['target'] === 'sell') {
                    $n = DB::table('ra_device_sell_prices')->where('id', $l['id'])->where('ra_shop_id', $shop)->where('price_pence', $l['old'])
                        ->update(['price_pence' => $l['new'], 'updated_by' => $actor, 'updated_at' => now()]);
                } else {
                    $l['id'] = DB::table('ra_device_sell_prices')->insertGetId(['ra_shop_id' => $shop, 'device_id' => $l['device_id'], 'storage_gb' => $l['storage_gb'],
                        'colour' => '', 'grade' => $l['grade'], 'price_pence' => $l['new'], 'updated_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
                    $n = 1;
                }
                if ($n) $changes[] = ['target' => $l['target'], 'id' => $l['id'], 'label' => $l['label'], 'old' => $l['old'], 'new' => $l['new'], 'ref_id' => $l['ref_id']];
                else $failed++;
            }
            $run = DB::table('ra_device_price_runs')->insertGetId(['ra_shop_id' => $shop, 'rule_id' => $ruleId, 'side' => $p['side'], 'mode' => $mode, 'actor_id' => $actor,
                'fingerprint' => $pv['fingerprint'], 'applied_count' => count($changes), 'skipped_count' => count($pv['skipped']), 'failed_count' => $failed,
                'changes' => json_encode($changes), 'skipped' => json_encode($pv['skipped']), 'created_at' => now(), 'updated_at' => now()]);
            return $run;
        });
    }

    /** Restores each price the run changed, unless someone changed it again since. Returns [restored, kept]. */
    public function undo(int $shop, int $runId, int $actor): array
    {
        return DB::transaction(function () use ($shop, $runId, $actor) {
            $run = DB::table('ra_device_price_runs')->where('id', $runId)->where('ra_shop_id', $shop)->lockForUpdate()->first();
            abort_unless($run, 404);
            if ($run->undone_at) throw ValidationException::withMessages(['run' => 'This change was already undone.']);
            $restored = 0; $kept = 0;
            foreach (json_decode($run->changes, true) as $c) {
                if ($c['target'] === 'valuation') {
                    $n = DB::table('ra_sell_valuations')->where('id', $c['id'])->where('ra_shop_id', $shop)->where('offer_pence', $c['new'])->update(['offer_pence' => $c['old'], 'updated_at' => now()]);
                } elseif ($c['target'] === 'sell_new') {
                    $n = DB::table('ra_device_sell_prices')->where('id', $c['id'])->where('ra_shop_id', $shop)->where('price_pence', $c['new'])->delete();
                } else {
                    $n = DB::table('ra_device_sell_prices')->where('id', $c['id'])->where('ra_shop_id', $shop)->where('price_pence', $c['new'])->update(['price_pence' => $c['old'], 'updated_by' => $actor, 'updated_at' => now()]);
                }
                $n ? $restored++ : $kept++;
            }
            DB::table('ra_device_price_runs')->where('id', $runId)->update(['undone_at' => now(), 'undone_by' => $actor, 'updated_at' => now()]);
            return [$restored, $kept];
        });
    }

    /** One price set by hand. Logged as its own run so it can be undone too. */
    public function manual(int $shop, array $in, int $actor): int
    {
        $price = (int) ($in['price_pence'] ?? 0);
        if ($price < 1 || $price > 100_000_000) throw ValidationException::withMessages(['price_pence' => 'Enter a price above £0.']);
        $side = $in['side'] ?? null;
        return DB::transaction(function () use ($shop, $in, $actor, $price, $side) {
            if ($side === 'buy') {
                $v = DB::table('ra_sell_valuations')->where('id', (int) ($in['valuation_id'] ?? 0))->where('ra_shop_id', $shop)->lockForUpdate()->first();
                if (!$v) throw ValidationException::withMessages(['valuation_id' => 'That buyback price is not in this shop.']);
                DB::table('ra_sell_valuations')->where('id', $v->id)->update(['offer_pence' => $price, 'updated_at' => now()]);
                $change = ['target' => 'valuation', 'id' => (int) $v->id, 'label' => 'Buyback price #'.$v->id, 'old' => (int) $v->offer_pence, 'new' => $price, 'ref_id' => null];
            } elseif ($side === 'sell') {
                $device = DB::table('ra_catalog_devices')->where('id', (int) ($in['device_id'] ?? 0))->where('ra_shop_id', $shop)->first();
                if (!$device) throw ValidationException::withMessages(['device_id' => 'That device is not in this shop.']);
                $grade = RaReferencePrices::grade($in['grade'] ?? null);
                if (!$grade) throw ValidationException::withMessages(['grade' => 'Choose a grade.']);
                $storage = RaReferencePrices::storage($in['storage_gb'] ?? null) ?? 0;
                if ($storage < 0) throw ValidationException::withMessages(['storage_gb' => 'Storage must be like 128 or 1TB.']);
                $colour = mb_substr(trim((string) ($in['colour'] ?? '')), 0, 80);
                $key = ['ra_shop_id' => $shop, 'device_id' => $device->id, 'storage_gb' => $storage, 'colour' => $colour, 'grade' => $grade];
                $e = DB::table('ra_device_sell_prices')->where($key)->lockForUpdate()->first();
                $label = trim($device->brand.' '.$device->model.' '.($storage ? $storage.'GB ' : '').$grade.' '.($colour ?: '(any colour)'));
                if ($e) {
                    DB::table('ra_device_sell_prices')->where('id', $e->id)->update(['price_pence' => $price, 'updated_by' => $actor, 'updated_at' => now()]);
                    $change = ['target' => 'sell', 'id' => (int) $e->id, 'label' => $label, 'old' => (int) $e->price_pence, 'new' => $price, 'ref_id' => null];
                } else {
                    $id = DB::table('ra_device_sell_prices')->insertGetId($key + ['price_pence' => $price, 'updated_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
                    $change = ['target' => 'sell_new', 'id' => $id, 'label' => $label, 'old' => null, 'new' => $price, 'ref_id' => null];
                }
            } else {
                throw ValidationException::withMessages(['side' => 'Choose buying or selling.']);
            }
            return DB::table('ra_device_price_runs')->insertGetId(['ra_shop_id' => $shop, 'side' => $side, 'mode' => 'manual', 'actor_id' => $actor,
                'applied_count' => 1, 'changes' => json_encode([$change]), 'skipped' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /**
     * What Add Stock may prefill for a device: the saved selling draft (exact colour first, then any colour, then any
     * storage) and, where a source allows suggestions, the latest retail reference. The user can always override it.
     */
    public function suggest(int $shop, int $deviceId, ?int $storage, ?string $colour, string $grade): array
    {
        $devices = $this->devices($shop);
        $grade = RaReferencePrices::grade($grade) ?? $grade;
        $base = DB::table('ra_device_sell_prices')->where('ra_shop_id', $shop)->where('device_id', $deviceId)->whereRaw('LOWER(grade) = ?', [mb_strtolower($grade)]);
        $draft = null;
        foreach ([[$storage ?? 0, (string) $colour], [$storage ?? 0, ''], [0, (string) $colour], [0, '']] as [$s, $c]) {
            $draft = (clone $base)->where('storage_gb', $s)->where('colour', $c)->first();
            if ($draft) break;
        }
        $refs = [];
        if (isset($devices[$deviceId])) {
            foreach (DB::table('ra_reference_sources')->where('status', 'approved')->whereIn('price_type', config('ra_reference_prices.sides.sell'))->get() as $src) {
                if (!RaReferencePrices::canUse($src, 'suggest')) continue;
                $ref = $this->refs->current((int) $src->id, $devices[$deviceId]['model_id'], $storage, $grade);
                if ($ref) $refs[] = ['source' => $src->name, 'price_pence' => (int) $ref->price_pence, 'observed_at' => (string) $ref->observed_at, 'stale' => RaReferencePrices::stale($ref)];
            }
        }
        return ['suggested_price_pence' => $draft ? (int) $draft->price_pence : null,
            'from' => $draft ? 'Your saved selling price' : null, 'references' => $refs,
            'note' => 'A suggestion only. You can change it, and saving a price never lists the device.'];
    }

    // ---------------------------------------------------------------- rules

    public function saveRule(int $shop, array $in, int $actor): int
    {
        $p = $this->params($in);
        $max = isset($in['max_change_bps']) ? (int) $in['max_change_bps'] : (int) config('ra_reference_prices.default_max_change_bps');
        if ($max < 1 || $max > 5000) throw ValidationException::withMessages(['max_change_bps' => 'The change limit must be between 0.01% and 50%.']);
        return DB::table('ra_device_price_rules')->insertGetId(['ra_shop_id' => $shop, 'side' => $p['side'], 'source_id' => $p['source_id'],
            'brands' => json_encode($p['brands']), 'model_ids' => json_encode($p['model_ids']), 'adjust_type' => $p['adjust_type'], 'adjust_value' => $p['adjust_value'],
            'recurring' => !empty($in['recurring']), 'max_change_bps' => $max, 'active' => true, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function ruleParams(object $rule): array
    {
        return ['side' => $rule->side, 'source_id' => (int) $rule->source_id, 'adjust_type' => $rule->adjust_type, 'adjust_value' => (int) $rule->adjust_value,
            'round' => 'none', 'brands' => json_decode($rule->brands ?? '[]', true) ?: [], 'model_ids' => json_decode($rule->model_ids ?? '[]', true) ?: [],
            'max_change_bps' => (int) $rule->max_change_bps];
    }

    /**
     * Daily: runs each active, opt-in recurring rule. A rule whose source is no longer approved for applying, or
     * whose references have gone stale, is paused instead of guessing. Returns a line per rule.
     */
    public function runRecurring(): array
    {
        $out = [];
        if (!self::enabled()) return $out;
        foreach (DB::table('ra_device_price_rules')->where('active', 1)->where('recurring', 1)->orderBy('id')->get() as $rule) {
            $shop = (int) $rule->ra_shop_id;
            if (!DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists() || !RaShopFeatures::allows($shop, self::FEATURE)) {
                $out[] = "rule {$rule->id}: shop off, skipped"; continue;
            }
            $pause = function (string $why) use ($rule, &$out) {
                DB::table('ra_device_price_rules')->where('id', $rule->id)->update(['active' => false, 'paused_reason' => $why, 'updated_at' => now()]);
                $out[] = "rule {$rule->id}: paused ($why)";
            };
            try { $p = $this->params(self::ruleParams($rule)); }
            catch (ValidationException $e) { $pause('The source is no longer approved for applying prices.'); continue; }
            $pv = $this->preview($shop, $p);
            if (collect($pv['skipped'])->contains(fn ($s) => str_contains($s['reason'], 'stale'))) { $pause('Some reference prices are stale.'); continue; }
            $run = $this->apply($shop, $p, null, null, 'recurring', (int) $rule->id);
            DB::table('ra_device_price_rules')->where('id', $rule->id)->update(['last_run_at' => now(), 'updated_at' => now()]);
            $n = (int) DB::table('ra_device_price_runs')->where('id', $run)->value('applied_count');
            $out[] = "rule {$rule->id}: run {$run}, {$n} changed";
        }
        return $out;
    }
}
