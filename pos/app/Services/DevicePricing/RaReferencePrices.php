<?php

namespace App\Services\DevicePricing;

use App\Services\DevicePrices\RaModelSpelling as Spelling;
use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Dot's 17 Dec brief, Super Admin / CRM side: the shared device catalogue details, approved price sources and
 * reference price rows.
 *
 * - Sources start "proposed" with no allowed uses. A Super Admin approves one only after recording how its terms
 *   allow this use, and picks the uses (show, suggest, apply). Nothing fetches prices automatically: staff,
 *   CRM staff or Paperclip enter rows, and every row waits for review before it counts.
 * - Cash buyback, voucher and retail sale prices are separate price types and never stand in for each other.
 * - A row is matched to one released catalogue model, storage and grade. Unmatched or ambiguous rows are kept for
 *   review and never used. A row older than the stale limit is shown but never applied.
 */
final class RaReferencePrices
{
    public const PRICE_TYPES = ['buyback_cash' => 'Cash buyback', 'buyback_voucher' => 'Voucher buyback', 'retail_sale' => 'Retail sale'];
    public const USES = ['show' => 'Show to shops', 'suggest' => 'Suggest prices', 'apply' => 'Apply to shop prices'];
    public const MAX_ROWS = 2000;

    public static function enabled(): bool
    {
        return (bool) config('ra_reference_prices.enabled') && Schema::hasTable('ra_reference_sources');
    }

    public static function grades(): array
    {
        return config('ra_reference_prices.grades', []);
    }

    public static function grade(?string $raw): ?string
    {
        $raw = mb_strtolower(trim((string) $raw));
        $raw = mb_strtolower(config('ra_reference_prices.grade_aliases', [])[$raw] ?? $raw);
        foreach (self::grades() as $g) if (mb_strtolower($g) === $raw) return $g;
        return null;
    }

    public static function normalise(?string $text): string
    {
        $t = mb_strtolower((string) $text);
        $t = str_replace('+', ' plus', $t);
        $t = preg_replace('/[^a-z0-9]+/u', ' ', $t);
        return trim(preg_replace('/\s+/', ' ', $t));
    }

    /** "128GB", "1 TB", 256 → whole GB; null when absent; -1 when present but unreadable. */
    public static function storage(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') return null;
        if (is_int($raw)) return $raw > 0 && $raw <= 8192 ? $raw : -1;
        if (!is_string($raw) || !preg_match('/^\s*(\d+)\s*(gb|tb)?\s*$/i', $raw, $m)) return -1;
        $gb = (int) $m[1] * (strtolower($m[2] ?? 'gb') === 'tb' ? 1024 : 1);
        return $gb > 0 && $gb <= 8192 ? $gb : -1;
    }

    // ---------------------------------------------------------------- catalogue

    /** Model nodes with their brand name: [id => ['name', 'brand', 'published', 'storage' => [..]]]. */
    public function models(): array
    {
        $nodes = DB::table('ra_master_catalogue')->get(['id', 'parent_id', 'kind', 'name', 'published', 'storage_options'])->keyBy('id');
        $out = [];
        foreach ($nodes as $n) {
            if ($n->kind !== 'model') continue;
            $brand = null; $p = $nodes[$n->parent_id] ?? null; $guard = 0;
            while ($p && $guard++ < 6) { if ($p->kind === 'brand') { $brand = $p->name; break; } $p = $nodes[$p->parent_id] ?? null; }
            $out[$n->id] = ['name' => $n->name, 'brand' => $brand, 'published' => (bool) $n->published,
                'storage' => $n->storage_options ? json_decode($n->storage_options, true) : []];
        }
        return $out;
    }

    /** Returns [model id|null, 'matched'|'unmatched'|'ambiguous']. */
    public function matchModel(?string $brand, string $model, ?array $models = null): array
    {
        $models ??= $this->models();
        $want = self::normalise($model);
        $b = self::normalise($brand);
        $hits = [];
        foreach ($models as $id => $m) {
            $mb = self::normalise($m['brand']);
            if ($b !== '' && $mb !== '' && $b !== $mb) continue;
            $name = self::normalise($m['name']);
            $candidates = [$want];
            if ($mb !== '' && str_starts_with($want, $mb.' ')) $candidates[] = substr($want, strlen($mb) + 1);
            if (in_array($name, $candidates, true)) $hits[] = $id;
        }
        // No model by exactly this name: the same model written another way, such as "S24+" and "Galaxy S24 Plus".
        if (!$hits && $b !== '') {
            $key = fn (string $brand, string $name) => ($x = Sheet::brand($brand, $name))."\0".Spelling::key($x, $name);
            foreach ($models as $id => $m) if (self::normalise($m['brand']) === $b && $key((string) $m['brand'], $m['name']) === $key((string) $brand, $model)) $hits[] = $id;
        }
        if (count($hits) === 1) return [$hits[0], 'matched'];
        return [null, $hits ? 'ambiguous' : 'unmatched'];
    }

    /**
     * Loads the released-device list as draft master catalogue entries. Existing entries keep their name, picture
     * and published state; only empty storage, colour and year details are filled in. Returns counts.
     */
    public function seedCatalogue(): array
    {
        $created = 0; $filled = 0;
        DB::transaction(function () use (&$created, &$filled) {
            foreach (require database_path('data/ra_device_catalogue_2026.php') as [$type, $brand, $series, $model, $year, $storage, $colours]) {
                $typeId = $this->node(0, 'type', $type, $created);
                $brandId = $this->node($typeId, 'brand', $brand, $created);
                $parent = $series ? $this->node($brandId, 'series', $series, $created) : $brandId;
                $id = $this->node($parent, 'model', $model, $created);
                $row = DB::table('ra_master_catalogue')->where('id', $id)->first(['storage_options', 'colours', 'release_year']);
                $set = [];
                if (!$row->storage_options && $storage) $set['storage_options'] = json_encode(array_values($storage));
                if (!$row->colours && $colours) $set['colours'] = json_encode(array_values($colours));
                if (!$row->release_year) $set['release_year'] = $year;
                if ($set) { DB::table('ra_master_catalogue')->where('id', $id)->update($set); $filled++; }
            }
        });
        return ['created' => $created, 'filled' => $filled];
    }

    private function node(int $parent, string $kind, string $name, int &$created): int
    {
        $key = ['parent_id' => $parent, 'kind' => $kind, 'name' => $name];
        $id = DB::table('ra_master_catalogue')->where($key)->value('id');
        if ($id) return (int) $id;
        $created++;
        return (int) DB::table('ra_master_catalogue')->insertGetId($key + ['sort_order' => 100, 'published' => false]);
    }

    /** Super Admin confirms a model's storage and colours against the maker's page. Publishing stays a separate step. */
    public function saveSpecs(int $modelId, array $storage, array $colours, int $actor, bool $checked): void
    {
        $node = DB::table('ra_master_catalogue')->where('id', $modelId)->where('kind', 'model')->first();
        if (!$node) throw ValidationException::withMessages(['model' => 'That model is not in the catalogue.']);
        $gb = [];
        foreach ($storage as $s) {
            $v = self::storage(is_string($s) ? trim($s) : $s);
            if ($v === null) continue;
            if ($v < 0) throw ValidationException::withMessages(['storage' => 'Storage must be sizes like 128, 256GB or 1TB.']);
            $gb[$v] = $v;
        }
        ksort($gb);
        $col = array_values(array_unique(array_filter(array_map(fn ($c) => mb_substr(trim((string) $c), 0, 60), $colours))));
        DB::table('ra_master_catalogue')->where('id', $modelId)->update(['storage_options' => json_encode(array_values($gb)),
            'colours' => json_encode($col), 'specs_checked_at' => $checked ? now() : null, 'specs_checked_by' => $checked ? $actor : null]);
    }

    // ---------------------------------------------------------------- sources

    public function source(int $id): ?object
    {
        return DB::table('ra_reference_sources')->where('id', $id)->first();
    }

    public static function uses(object $source): array
    {
        return $source->allowed_uses ? (json_decode($source->allowed_uses, true) ?: []) : [];
    }

    public static function canUse(?object $source, string $use): bool
    {
        return $source && $source->status === 'approved' && $source->licence_checked_at && in_array($use, self::uses($source), true);
    }

    public function updateSource(int $id, array $d, int $actor): void
    {
        $src = $this->source($id);
        if (!$src) throw ValidationException::withMessages(['source' => 'Unknown source.']);
        $set = ['updated_at' => now()];
        if (array_key_exists('name', $d)) $set['name'] = mb_substr(trim((string) $d['name']), 0, 120) ?: $src->name;
        if (array_key_exists('url', $d)) {
            $url = trim((string) $d['url']);
            if ($url !== '' && !preg_match('#^https://[^\s/$.?\#].[^\s]*$#i', $url)) throw ValidationException::withMessages(['url' => 'The link must start with https://.']);
            $set['url'] = $url !== '' ? mb_substr($url, 0, 255) : null;
        }
        $status = $d['status'] ?? $src->status;
        if (!in_array($status, ['proposed', 'approved', 'paused'], true)) throw ValidationException::withMessages(['status' => 'Unknown status.']);
        $uses = array_values(array_intersect(array_keys(self::USES), (array) ($d['allowed_uses'] ?? self::uses($src))));
        if ($status === 'approved') {
            $note = trim((string) ($d['licence_note'] ?? $src->licence_note));
            if (mb_strlen($note) < 10) throw ValidationException::withMessages(['licence_note' => 'Before approving, record how this source\'s terms or licence allow this use.']);
            if (!$uses) throw ValidationException::withMessages(['allowed_uses' => 'Pick at least one allowed use.']);
            $set['licence_note'] = mb_substr($note, 0, 2000);
            if ($src->status !== 'approved' || $note !== (string) $src->licence_note) { $set['licence_checked_by'] = $actor; $set['licence_checked_at'] = now(); }
        }
        $set['status'] = $status;
        $set['allowed_uses'] = json_encode($uses);
        DB::table('ra_reference_sources')->where('id', $id)->update($set);
    }

    // ---------------------------------------------------------------- rows

    /**
     * Stores reference rows for one source. Every row waits for review. Rows that cannot be matched to exactly one
     * catalogue model, or whose grade is not a catalogue grade, are kept as unmatched and never used.
     * Returns ['saved' => n, 'matched' => n, 'unmatched' => n, 'ambiguous' => n].
     */
    public function ingest(int $sourceId, array $rows, string $via, ?int $actor): array
    {
        $src = $this->source($sourceId);
        if (!$src) throw ValidationException::withMessages(['source' => 'Unknown source.']);
        if ($src->status === 'paused') throw ValidationException::withMessages(['source' => 'This source is paused.']);
        if (!$rows || !array_is_list($rows)) throw ValidationException::withMessages(['rows' => 'Add at least one row.']);
        if (count($rows) > self::MAX_ROWS) throw ValidationException::withMessages(['rows' => 'At most '.self::MAX_ROWS.' rows at a time.']);
        $models = $this->models();
        $clean = []; $problems = [];
        $region = (string) config('ra_reference_prices.region'); $currency = (string) config('ra_reference_prices.currency');
        foreach ($rows as $i => $r) {
            $n = $i + 1;
            if (!is_array($r)) { $problems[] = "Row $n is not a row."; continue; }
            $model = is_string($r['model'] ?? null) ? mb_substr(trim($r['model']), 0, 150) : '';
            $price = $r['price_pence'] ?? null;
            if (is_string($price) && ctype_digit($price)) $price = (int) $price;
            $storage = self::storage($r['storage_gb'] ?? $r['storage'] ?? null);
            $gradeRaw = is_string($r['grade'] ?? null) ? mb_substr(trim($r['grade']), 0, 40) : '';
            if ($model === '') { $problems[] = "Row $n: model is missing."; continue; }
            if (!is_int($price) || $price < 1 || $price > 100_000_000) { $problems[] = "Row $n: price_pence must be a whole number of pence above 0."; continue; }
            $range = [];
            foreach (['low_pence', 'high_pence'] as $k) { $v = $r[$k] ?? null; $range[$k] = is_string($v) && ctype_digit($v) ? (int) $v : $v; }
            if (array_filter($range, fn ($v) => $v !== null && (!is_int($v) || $v < 1 || $v > 100_000_000)) || ($range['low_pence'] ?? $price) > $price || ($range['high_pence'] ?? $price) < $price) { $problems[] = "Row $n: low_pence and high_pence must be whole pence either side of price_pence."; continue; }
            if ($storage === -1) { $problems[] = "Row $n: storage must be like 128, 128GB or 1TB."; continue; }
            if ($gradeRaw === '') { $problems[] = "Row $n: grade is missing."; continue; }
            $rowCurrency = strtoupper((string) ($r['currency'] ?? $currency));
            $rowRegion = strtoupper((string) ($r['region'] ?? $region));
            if (!preg_match('/^[A-Z]{3}$/', $rowCurrency) || !preg_match('/^[A-Z]{2}$/', $rowRegion)) { $problems[] = "Row $n: currency or region is not valid."; continue; }
            $link = is_string($r['link'] ?? null) ? trim($r['link']) : '';
            if ($link !== '' && !str_starts_with(strtolower($link), 'https://')) { $problems[] = "Row $n: link must start with https://."; continue; }
            try { $observed = isset($r['observed_at']) ? CarbonImmutable::parse((string) $r['observed_at']) : CarbonImmutable::now(); }
            catch (\Throwable) { $problems[] = "Row $n: observed_at is not a date."; continue; }
            if ($observed->isAfter(now()->addMinutes(10))) { $problems[] = "Row $n: observed_at is in the future."; continue; }
            $brand = is_string($r['brand'] ?? null) ? mb_substr(trim($r['brand']), 0, 100) : null;
            [$modelId, $status] = $this->matchModel($brand, $model, $models);
            $grade = self::grade($gradeRaw);
            if ($modelId && $grade === null) { $modelId = null; $status = 'unmatched'; }
            if ($modelId && $storage && $models[$modelId]['storage'] && !in_array($storage, $models[$modelId]['storage'], true)) { $modelId = null; $status = 'unmatched'; }
            if ($rowCurrency !== $currency || $rowRegion !== $region) { $modelId = null; $status = 'unmatched'; }
            $clean[] = ['source_id' => $sourceId, 'master_model_id' => $modelId, 'raw_brand' => $brand, 'raw_model' => $model, 'storage_gb' => $storage,
                'grade' => $grade ?? $gradeRaw, 'region' => $rowRegion, 'currency' => $rowCurrency, 'price_type' => $src->price_type, 'price_pence' => $price, 'low_pence' => $range['low_pence'], 'high_pence' => $range['high_pence'],
                'link' => $link !== '' ? mb_substr($link, 0, 255) : null, 'observed_at' => $observed, 'entered_via' => $via, 'entered_by' => $actor,
                'match_status' => $status, 'review_status' => 'pending', 'created_at' => now(), 'updated_at' => now()];
        }
        if ($problems) throw ValidationException::withMessages(['rows' => array_slice($problems, 0, 20)]);
        foreach (array_chunk($clean, 200) as $chunk) DB::table('ra_reference_prices')->insert($chunk);
        $count = fn ($s) => count(array_filter($clean, fn ($c) => $c['match_status'] === $s));
        return ['saved' => count($clean), 'matched' => $count('matched'), 'unmatched' => $count('unmatched'), 'ambiguous' => $count('ambiguous')];
    }

    /** Reads pasted CSV: header row with model, price_pence and grade; optional brand, low_pence, high_pence, storage, currency, region, link, observed_at. */
    public static function csvRows(string $csv): array
    {
        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', trim($csv)), fn ($l) => trim($l) !== ''));
        if (count($lines) < 2) throw ValidationException::withMessages(['rows' => 'Paste a header row and at least one price row.']);
        $head = array_map(fn ($h) => Str::snake(trim(mb_strtolower($h))), str_getcsv(array_shift($lines)));
        foreach (['model', 'price_pence', 'grade'] as $need) {
            if (!in_array($need, $head, true)) throw ValidationException::withMessages(['rows' => "The header needs a $need column."]);
        }
        $rows = [];
        foreach ($lines as $l) {
            $cells = str_getcsv($l);
            $row = [];
            foreach ($head as $i => $h) if (($cells[$i] ?? '') !== '') $row[$h] = trim($cells[$i]);
            $rows[] = $row;
        }
        return $rows;
    }

    /** Accept or reject pending rows. Accepting an unmatched row is refused: it would never be used anyway. */
    public function review(array $ids, string $decision, int $actor): int
    {
        if (!in_array($decision, ['accepted', 'rejected'], true)) throw ValidationException::withMessages(['decision' => 'Choose accept or reject.']);
        $q = DB::table('ra_reference_prices')->whereIn('id', array_map('intval', $ids))->where('review_status', 'pending');
        if ($decision === 'accepted') $q->where('match_status', 'matched');
        $rows = $q->get(['id', 'source_id', 'observed_at']);
        if ($rows->isEmpty()) return 0;
        DB::table('ra_reference_prices')->whereIn('id', $rows->pluck('id'))->update(['review_status' => $decision, 'reviewed_by' => $actor, 'reviewed_at' => now(), 'updated_at' => now()]);
        if ($decision === 'accepted') {
            foreach ($rows->groupBy('source_id') as $src => $group) {
                $latest = $group->max('observed_at');
                DB::table('ra_reference_sources')->where('id', $src)->where(fn ($q) => $q->whereNull('last_success_at')->orWhere('last_success_at', '<', $latest))
                    ->update(['last_success_at' => $latest]);
            }
        }
        return $rows->count();
    }

    /** True when the reference is too old to apply. */
    public static function stale(object $row): bool
    {
        return CarbonImmutable::parse($row->observed_at)->isBefore(now()->subHours(max(1, (int) config('ra_reference_prices.stale_after_hours'))));
    }

    /** Latest accepted, matched reference for one model, storage and grade from one source (region and currency checked). */
    public function current(int $sourceId, int $modelId, ?int $storage, string $grade): ?object
    {
        $grade = self::grade($grade) ?? $grade;
        return DB::table('ra_reference_prices')->where('source_id', $sourceId)->where('master_model_id', $modelId)
            ->where('review_status', 'accepted')->where('match_status', 'matched')
            ->where('region', config('ra_reference_prices.region'))->where('currency', config('ra_reference_prices.currency'))
            ->where(fn ($q) => $storage ? $q->where('storage_gb', $storage) : $q->whereNull('storage_gb'))
            ->whereRaw('LOWER(grade) = ?', [mb_strtolower($grade)])
            ->orderByDesc('observed_at')->orderByDesc('id')->first();
    }

    /** Latest accepted reference per storage and grade for one model from one source. */
    public function keysFor(int $sourceId, int $modelId): array
    {
        $rows = DB::table('ra_reference_prices')->where('source_id', $sourceId)->where('master_model_id', $modelId)
            ->where('review_status', 'accepted')->where('match_status', 'matched')
            ->where('region', config('ra_reference_prices.region'))->where('currency', config('ra_reference_prices.currency'))
            ->orderByDesc('observed_at')->orderByDesc('id')->get();
        $out = [];
        foreach ($rows as $r) { $k = ((int) $r->storage_gb).'|'.mb_strtolower($r->grade); $out[$k] ??= $r; }
        return array_values($out);
    }
}
