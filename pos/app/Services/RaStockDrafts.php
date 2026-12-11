<?php

namespace App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * 0427 / 0438: Super Admin stock drafts.
 *
 * A file is first saved as a central draft: no shop, no branch, no stock change. Applying it needs a
 * shop and the branches; each row goes to the branch named in its branch column, or to the one branch
 * chosen when the file has none. A quantity is never copied into several branches. Counts are absolute;
 * SKUs not in the file stay as they are. The write happens only after the Super Admin confirms the exact
 * preview, which is checked again under lock (fingerprint), and each branch accepts the same rows once.
 */
class RaStockDrafts
{
    private const ALIASES = [
        'sku' => ['sku', 'product_sku', 'item_sku'],
        'quantity' => ['quantity', 'qty', 'count', 'on_hand', 'stock'],
        'imei' => ['imei', 'serial', 'imei_serial', 'serial_number', 'imei_or_serial'],
        'branch' => ['branch', 'branch_name', 'location'],
    ];

    public static function enabled(): bool
    {
        return (bool) config('ra_stock_drafts.enabled');
    }

    /** Text CSV → table of cells. */
    public static function csvTable(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $csv);
        rewind($fh);
        $table = [];
        while (($line = fgetcsv($fh, 0, ',', '"', '')) !== false) $table[] = array_map(fn ($v) => (string) $v, $line);
        fclose($fh);
        return $table;
    }

    /** @return array{0: list<array>, 1: list<array>, 2: bool} rows, issues, has branch column */
    public function parse(array $table): array
    {
        $head = array_map(fn ($h) => preg_replace('/[^a-z0-9]+/', '_', strtolower(trim((string) $h))), array_shift($table) ?? []);
        $col = [];
        foreach (self::ALIASES as $field => $names) {
            foreach ($names as $n) {
                $i = array_search($n, $head, true);
                if ($i !== false) { $col[$field] = $i; break; }
            }
        }
        if (!isset($col['sku'], $col['quantity'])) {
            return [[], [['line' => 1, 'sku' => '', 'branch' => '', 'reason' => 'The file needs a SKU column and a quantity column. Price lists and listings without stock counts cannot be imported as stock.']], false];
        }
        $rows = []; $issues = []; $seen = [];
        $max = (int) config('ra_stock_drafts.max_rows', 5000);
        foreach ($table as $i => $line) {
            if (!array_filter($line, fn ($v) => trim((string) $v) !== '')) continue;
            $get = fn ($f) => isset($col[$f]) ? trim((string) ($line[$col[$f]] ?? '')) : '';
            $r = ['line' => $i + 2, 'sku' => $get('sku'), 'quantity' => $get('quantity'), 'imei' => $get('imei'), 'branch' => $get('branch')];
            $reason = null;
            if ($r['sku'] === '') $reason = 'This row has no SKU.';
            elseif (mb_strlen($r['sku']) > 100) $reason = 'SKU is longer than 100 characters.';
            elseif (!preg_match('/^(?:0|[1-9][0-9]{0,8})$/D', $r['quantity'])) $reason = 'Quantity must be a whole number of 0 or more.';
            elseif (mb_strlen($r['imei']) > 120) $reason = 'IMEI or serial is longer than 120 characters.';
            elseif (mb_strlen($r['branch']) > 120) $reason = 'Branch is longer than 120 characters.';
            if (!$reason) {
                $key = mb_strtolower($r['branch']).'|'.($r['imei'] !== '' ? 'imei:'.mb_strtolower($r['imei']) : 'sku:'.mb_strtolower($r['sku']));
                if (isset($seen[$key])) $reason = 'Repeats row '.$seen[$key].' for the same '.($r['imei'] !== '' ? 'IMEI' : 'SKU').($r['branch'] !== '' ? ' and branch.' : '.');
                else $seen[$key] = $r['line'];
            }
            if ($reason) { $issues[] = ['line' => $r['line'], 'sku' => $r['sku'], 'branch' => $r['branch'], 'reason' => $reason]; continue; }
            $r['quantity'] = (int) $r['quantity'];
            $rows[] = $r;
            if (count($rows) > $max) return [[], [['line' => $r['line'], 'sku' => '', 'branch' => '', 'reason' => "A draft can hold up to $max rows. Split the file."]], false];
        }
        if (!$rows && !$issues) $issues[] = ['line' => 2, 'sku' => '', 'branch' => '', 'reason' => 'The file contains no stock rows.'];
        return [$rows, $issues, isset($col['branch'])];
    }

    /** Same rows in any order or file name give the same hash. */
    public static function hashRows(array $rows): string
    {
        $canon = array_map(fn ($r) => [mb_strtolower($r['branch'] ?? ''), $r['sku'], mb_strtolower($r['imei'] ?? ''), (int) $r['quantity']], $rows);
        sort($canon);
        return hash('sha256', json_encode($canon, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Saves a draft. Never changes stock.
     * @param array{name?:string, source:string, source_name?:?string, source_ref?:?string} $meta
     * @throws RaStockDraftRejected
     */
    public function create(array $table, array $meta, ?int $actor): int
    {
        [$rows, $issues, $branchCol] = $this->parse($table);
        if ($issues) throw new RaStockDraftRejected('The file was not saved. Fix the rows listed and try again.', $issues);
        $hash = self::hashRows($rows);
        $existing = DB::table('ra_stock_drafts')->where('content_hash', $hash)->value('id');
        if ($existing) throw new RaStockDraftRejected('This file has the same rows as draft '.$existing.', even if it was renamed. Open that draft instead.', [], (int) $existing);
        $name = trim((string) ($meta['name'] ?? '')) ?: (trim((string) ($meta['source_name'] ?? '')) ?: 'Stock draft '.now()->format('j M Y H:i'));
        try {
            $id = DB::table('ra_stock_drafts')->insertGetId(['name' => mb_substr($name, 0, 120), 'source' => $meta['source'],
                'source_name' => isset($meta['source_name']) ? mb_substr((string) $meta['source_name'], 0, 200) : null,
                'source_ref' => isset($meta['source_ref']) ? mb_substr((string) $meta['source_ref'], 0, 200) : null,
                'content_hash' => $hash, 'rows' => json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'row_count' => count($rows),
                'has_branch_column' => $branchCol, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            $existing = (int) DB::table('ra_stock_drafts')->where('content_hash', $hash)->value('id');
            throw new RaStockDraftRejected('This file has the same rows as draft '.$existing.'. Open that draft instead.', [], $existing);
        }
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'catalogue.stock_draft_saved',
            'details' => json_encode(['draft_id' => $id, 'rows' => count($rows), 'source' => $meta['source']]), 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    /**
     * current → proposed for each row and branch. Read-only unless $lock (inside apply's transaction).
     * @param list<int> $branchIds
     */
    public function preview(object $draft, int $shop, array $branchIds, bool $lock = false): array
    {
        $all = DB::table('ra_branches')->where('ra_shop_id', $shop)->orderBy('name')->get(['id', 'name']);
        $branchIds = array_values(array_unique(array_map('intval', $branchIds)));
        sort($branchIds);
        $selected = $all->whereIn('id', $branchIds)->values();
        if (!$branchIds || $selected->count() !== count($branchIds)) {
            throw ValidationException::withMessages(['branches' => 'Choose one or more branches of this shop.']);
        }
        $byName = $all->groupBy(fn ($b) => mb_strtolower(trim($b->name)));
        $rows = []; $issues = []; $seen = []; $available = []; $scopeRows = [];
        foreach (json_decode($draft->rows, true, 512, JSON_THROW_ON_ERROR) as $r) {
            $label = (string) ($r['branch'] ?? '');
            $issue = function ($reason) use (&$issues, $r, $label) { $issues[] = ['line' => $r['line'], 'sku' => $r['sku'], 'branch' => $label, 'reason' => $reason]; };
            if ($label !== '') {
                $m = $byName->get(mb_strtolower($label), collect());
                if ($m->count() === 0) { $issue('“'.$label.'” is not a branch of this shop.'); continue; }
                if ($m->count() > 1) { $issue('More than one branch is called “'.$label.'”. Rename one of them first.'); continue; }
                $b = $m->first();
                if (!in_array((int) $b->id, $branchIds, true)) {
                    $rows[] = ['line' => $r['line'], 'branch_id' => (int) $b->id, 'branch' => $b->name, 'sku' => $r['sku'], 'imei' => $r['imei'],
                        'product_id' => null, 'current' => null, 'proposed' => (int) $r['quantity'], 'reserved' => 0, 'status' => 'not_selected'];
                    continue;
                }
            } elseif ($selected->count() === 1) {
                $b = $selected->first();
            } else {
                $issue('This row has no branch. Choose one branch for this file, or add a branch column.');
                continue;
            }
            try {
                $c = RaStockCount::check($shop, (int) $b->id, ['sku' => $r['sku'], 'quantity' => (string) $r['quantity'], 'serial' => $r['imei'], 'source_date' => ''], $lock);
            } catch (ValidationException $e) {
                $issue(collect($e->errors())->flatten()->first());
                continue;
            }
            $key = $b->id.'|'.($c['serial'] !== '' ? 'serial:'.mb_strtolower($c['serial']) : 'product:'.$c['id']);
            if (isset($seen[$key])) { $issue('Repeats row '.$seen[$key].' for this branch.'); continue; }
            $seen[$key] = $r['line'];
            $held = RaStockCount::holds($shop, (int) $b->id, $c['id']);
            if ($c['serial'] !== '') {
                // Several IMEI removals together must not dig into reserved units.
                $ak = $b->id.'|'.$c['id'];
                if (!array_key_exists($ak, $available)) {
                    $available[$ak] = (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $b->id)->where('ra_product_id', $c['id'])->value('quantity') - $held;
                }
                $change = $c['quantity'] - $c['current'];
                if ($change < 0 && $available[$ak] + $change < 0) { $issue('These rows together would remove reserved or unavailable stock.'); continue; }
                $available[$ak] += $change;
            }
            $rows[] = ['line' => $r['line'], 'branch_id' => (int) $b->id, 'branch' => $b->name, 'sku' => $c['sku'], 'imei' => $c['serial'],
                'product_id' => $c['id'], 'current' => $c['current'], 'proposed' => $c['quantity'], 'reserved' => $held,
                'status' => $c['current'] === $c['quantity'] ? 'same' : 'change'];
            $scopeRows[$b->id][] = $r;
        }
        $scopes = [];
        foreach ($scopeRows as $bid => $list) {
            $scopes[$bid] = self::hashRows(array_map(fn ($r) => ['branch' => '', 'sku' => $r['sku'], 'imei' => $r['imei'], 'quantity' => $r['quantity']], $list));
            $done = DB::table('ra_stock_draft_scopes')->where('ra_shop_id', $shop)->where('ra_branch_id', $bid)->where('rows_hash', $scopes[$bid])->first();
            if ($done) {
                $issues[] = ['line' => 0, 'sku' => '', 'branch' => $all->firstWhere('id', $bid)->name,
                    'reason' => 'These exact rows were already applied to this branch (receipt '.$done->application_id.'). A renamed or re-uploaded copy is not applied twice.'];
            }
        }
        $applied = array_values(array_filter($rows, fn ($r) => $r['status'] !== 'not_selected'));
        $fingerprint = hash('sha256', json_encode([$draft->id, $draft->content_hash, $shop, $branchIds,
            array_map(fn ($r) => [$r['branch_id'], $r['product_id'], $r['imei'], $r['current'], $r['proposed'], $r['status']], $rows)]));
        return [
            'rows' => $rows, 'issues' => $issues, 'scopes' => $scopes, 'fingerprint' => $fingerprint,
            'branch_ids' => $branchIds, 'branches' => $selected, 'unchanged_branches' => $all->whereNotIn('id', $branchIds)->values(),
            'counts' => ['change' => count(array_filter($applied, fn ($r) => $r['status'] === 'change')), 'same' => count(array_filter($applied, fn ($r) => $r['status'] === 'same')),
                'not_selected' => count($rows) - count($applied), 'issues' => count($issues)],
            'can_apply' => !$issues && $applied !== [],
        ];
    }

    /**
     * Applies the confirmed preview. Returns [application id, already applied?].
     * @throws RaStockDraftRejected
     */
    public function apply(object $draft, int $shop, array $branchIds, string $fingerprint, int $actor): array
    {
        $done = fn () => DB::table('ra_stock_draft_applications')->where('draft_id', $draft->id)->where('ra_shop_id', $shop)->where('preview_fingerprint', $fingerprint)->value('id');
        if ($id = $done()) return [$id, true];
        $id = (string) Str::uuid();
        try {
            $inserted = DB::transaction(function () use ($draft, $shop, $branchIds, $fingerprint, $actor, $id) {
                // A repeated or concurrent confirm of the same preview waits here, then finds the first one.
                if (!DB::table('ra_stock_draft_applications')->insertOrIgnore(['id' => $id, 'draft_id' => $draft->id, 'ra_shop_id' => $shop,
                    'branch_ids' => json_encode(array_values($branchIds)), 'preview_fingerprint' => $fingerprint, 'applied_by' => $actor,
                    'created_at' => now(), 'updated_at' => now()])) return false;
                $ids = array_values(array_unique(array_filter(array_column($this->preview($draft, $shop, $branchIds)['rows'], 'product_id'))));
                sort($ids);
                if ($ids) DB::table('ra_products')->where('ra_shop_id', $shop)->whereIntegerInRaw('id', $ids)->orderBy('id')->lockForUpdate()->get();
                $p = $this->preview($draft, $shop, $branchIds, true);
                if ($p['issues']) throw new RaStockDraftRejected('Nothing was changed. The preview now has problems: review it again.', $p['issues']);
                if (!hash_equals($p['fingerprint'], $fingerprint)) throw new RaStockDraftRejected('Nothing was changed. Stock or the choice of branches changed after you reviewed this preview. Review the new preview and confirm again.');
                if (!$p['can_apply']) throw new RaStockDraftRejected('Nothing was changed. No rows apply to the chosen branches.');
                foreach ($p['scopes'] as $bid => $h) {
                    DB::table('ra_stock_draft_scopes')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $bid, 'rows_hash' => $h, 'application_id' => $id, 'created_at' => now()]);
                }
                $receipt = []; $changed = 0;
                foreach ($p['rows'] as $r) {
                    if ($r['status'] === 'not_selected') continue;
                    $change = $r['proposed'] - $r['current'];
                    if ($change !== 0) {
                        try {
                            RaStockCount::adjust($shop, $r['branch_id'], $actor, ['product_id' => $r['product_id'], 'change' => $change, 'serial' => $r['imei'],
                                'reason' => 'correction', 'expected_quantity' => $r['imei'] === '' ? $r['current'] : null]);
                        } catch (ValidationException $e) {
                            throw new RaStockDraftRejected('Nothing was changed. Row '.$r['line'].' ('.$r['sku'].'): '.collect($e->errors())->flatten()->first());
                        }
                        $changed++;
                    }
                    $receipt[] = ['line' => $r['line'], 'branch_id' => $r['branch_id'], 'branch' => $r['branch'], 'sku' => $r['sku'], 'imei' => $r['imei'], 'before' => $r['current'], 'after' => $r['proposed']];
                }
                DB::table('ra_stock_draft_applications')->where('id', $id)->update(['receipt' => json_encode($receipt, JSON_UNESCAPED_UNICODE), 'changed_count' => $changed, 'updated_at' => now()]);
                DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'stock.draft_applied',
                    'details' => json_encode(['draft_id' => $draft->id, 'receipt' => $id, 'branches' => array_keys($p['scopes']), 'changed' => $changed]), 'created_at' => now(), 'updated_at' => now()]);
                return true;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            if ($other = $done()) return [$other, true];
            throw new RaStockDraftRejected('Nothing was changed. These rows were applied to one of the branches at the same moment. Review the preview again.');
        }
        if (!$inserted) {
            $other = $done();
            if (!$other) throw new RaStockDraftRejected('Nothing was changed. Review the preview again.');
            return [$other, true];
        }
        return [$id, false];
    }

    /** Receipt table for download. */
    public static function receiptRows(object $app): array
    {
        $shop = DB::table('ra_shops')->where('id', $app->ra_shop_id)->value('name');
        $who = DB::table('users')->where('id', $app->applied_by)->first(['name', 'email']);
        $by = $who ? trim($who->name.' <'.$who->email.'>') : '';
        $out = [['reference', 'shop', 'branch', 'sku', 'imei', 'before', 'after', 'change', 'applied_at_utc', 'confirmed_by']];
        foreach (json_decode((string) $app->receipt, true) ?: [] as $r) {
            $out[] = [$app->id, $shop, $r['branch'], $r['sku'], $r['imei'], $r['before'], $r['after'], $r['after'] - $r['before'],
                \Carbon\Carbon::parse($app->created_at)->utc()->format('Y-m-d H:i:s'), $by];
        }
        return $out;
    }
}
