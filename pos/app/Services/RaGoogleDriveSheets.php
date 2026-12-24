<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaRepairServiceIdentity as Identity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writes POS data into the shop's Google Sheets and reads edits back (see RaGoogleDrive).
 * Repair prices and stock: edits and added rows are applied after checks; deleted rows are flagged for approval in the
 * POS. Prices and stock changed in the POS go to the sheet at the next sync. The POS remembers what each row said when
 * both sides last agreed, so an old value left in the sheet is never read back as an edit; if both sides changed, the
 * edit waits for approval. Report sheets are written by the POS only. Every change from a sheet is logged in ra_google_drive_changes.
 */
class RaGoogleDriveSheets
{
    public const HEADERS = [
        'prices' => ['POS ref (leave blank for a new row)', 'Brand', 'Model', 'Repair', 'Price (£)', 'Ask for quote (yes/no)', 'POS status'],
        'stock' => ['POS ref (leave blank for a new row)', 'Branch', 'SKU', 'Barcode', 'Name', 'Category', 'Price (£)', 'Quantity', 'Photos', 'POS status'],
        'sales' => ['Date', 'Sales', 'Sales total (£)'],
        'repairs' => ['Date', 'Repairs booked', 'Quoted total (£)'],
        'stock_report' => ['Branch', 'SKU', 'Name', 'Quantity', 'Price (£)', 'Value at price (£)'],
        'commissions' => ['Staff', 'Lines', 'Commission (£)'],
    ];

    /** Status column for each editable sheet. */
    private const STATUS_COL = ['prices' => 'G', 'stock' => 'J'];

    /** Price column, then the yes/no or quantity column, in each editable sheet. */
    private const VALUE_COLS = ['prices' => [4, 5], 'stock' => [6, 7]];

    public function __construct(private RaGoogleDrive $drive) {}

    public static function files(object $c): array
    {
        return (json_decode((string) $c->sheets, true) ?: [])['files'] ?? [];
    }

    public static function folders(object $c): array
    {
        return (json_decode((string) $c->sheets, true) ?: [])['folders'] ?? [];
    }

    private function max(): int
    {
        return (int) config('ra_google_drive.max_rows', 3000);
    }

    private function fresh(object $c): object
    {
        return DB::table('ra_google_drive_connections')->where('id', $c->id)->first();
    }

    // ---------- POS → sheets ----------

    public function exportAll(object $c): void
    {
        foreach (['prices', 'stock'] as $area) $this->export($c, $area);
        $this->exportReports($c, true);
        $this->remember($this->fresh($c), ['prices', 'stock']);
    }

    public function export(object $c, string $area): void
    {
        $id = self::files($c)[$area] ?? null;
        if (!$id) return;
        $rows = $this->rows((int) $c->ra_shop_id, $area);
        $this->drive->clear($c, $id, 'A1:Z' . ($this->max() + 1));
        $this->drive->write($c, $id, 'A1', array_merge([self::HEADERS[$area]], $rows));
        $c = $this->fresh($c);
        $exported = json_decode((string) $c->exported, true) ?: [];
        $exported[$area] = array_column($rows, 0);
        $exported['base'][$area] = array_combine($exported[$area], array_map(fn ($r) => $this->mark($area, $r), $rows));
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['exported' => json_encode($exported), 'exported_at' => now()]);
    }

    private function rows(int $shop, string $area): array
    {
        return $area === 'prices' ? $this->priceRows($shop) : $this->stockRows($shop);
    }

    /** What a row says: its two editable values, and a short mark for the rest (name, brand, photos). */
    private function mark(string $area, array $row): string
    {
        [$a, $b] = self::VALUE_COLS[$area];
        return implode('|', $this->values($area, $row)) . '|' . hash('crc32b', implode("\t", array_diff_key(array_slice($row, 1, $b), [$a - 1 => 1, $b - 1 => 1]) + ($area === 'stock' ? ['photos' => $row[8]] : [])));
    }

    /** @return array{0:string,1:string} the two editable values, written one way however the shop typed them */
    private function values(string $area, array $row): array
    {
        [$a, $b] = self::VALUE_COLS[$area];
        [$p, $q] = [trim((string) ($row[$a] ?? '')), trim((string) ($row[$b] ?? ''))];
        $yes = $area === 'prices' && $q !== '' ? self::yes(strtolower($q)) : null;
        return [$p === '' ? '' : (string) (self::pence($p) ?? '?'), $yes === null ? str_replace('|', '', $q) : ($yes ? 'yes' : 'no')];
    }

    /** Has anything changed in the POS since the sheet last agreed with it? Asks Google nothing. */
    private function moved(object $c, string $area): bool
    {
        $exported = json_decode((string) $c->exported, true) ?: [];
        if (!isset($exported['base'][$area])) return true; // connected before the POS kept this: read once and start
        $base = $exported['base'][$area];
        $listed = array_flip($exported[$area] ?? []);
        foreach ($this->rows((int) $c->ra_shop_id, $area) as $row)
            if (isset($base[$row[0]]) ? $base[$row[0]] !== $this->mark($area, $row) : !isset($listed[$row[0]])) return true;
        return false;
    }

    private function priceRows(int $shop): array
    {
        return DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNotNull('device_id')
            ->orderBy('device_brand')->orderBy('device_model')->orderBy('repair_name')->limit($this->max())
            ->get(['id', 'device_brand', 'device_model', 'repair_name', 'price_pence', 'ask_quote'])
            ->map(fn ($s) => ['r' . $s->id, $s->device_brand, $s->device_model, $s->repair_name, self::money($s->price_pence), !empty($s->ask_quote) ? 'yes' : 'no', ''])->all();
    }

    private function stockQuery(int $shop)
    {
        return DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')
            ->where('s.ra_shop_id', $shop)->where('p.ra_shop_id', $shop)->where('b.ra_shop_id', $shop)->where('p.serialized', 0);
    }

    private function stockRows(int $shop): array
    {
        $photos = \Illuminate\Support\Facades\Schema::hasTable('ra_product_images')
            ? DB::table('ra_product_images')->where('ra_shop_id', $shop)->groupBy('ra_product_id')->pluck(DB::raw('COUNT(*)'), 'ra_product_id') : collect();
        return $this->stockQuery($shop)->where('p.is_active', 1)->orderBy('b.name')->orderBy('p.name')->limit($this->max())
            ->get(['s.id', 'b.name as branch', 'p.id as pid', 'p.sku', 'p.barcode', 'p.name', 'p.category', 'p.price_pence', 's.quantity'])
            ->map(fn ($s) => ['s' . $s->id, $s->branch, $s->sku, (string) $s->barcode, $s->name, (string) $s->category, self::money($s->price_pence), (string) $s->quantity, (string) ($photos[$s->pid] ?? 0), ''])->all();
    }

    /** Rewrites the report sheets (this month so far) and, once a month has ended, keeps it in a "YYYY-MM" subfolder. */
    public function exportReports(object $c, bool $force = false): void
    {
        $seen = json_decode((string) $c->seen, true) ?: [];
        if (!$force && !empty($seen['reports_at']) && now()->diffInMinutes($seen['reports_at'], true) < 60) return;
        // Reports are owned by the Repair Access Google account and shared with the shop as view only.
        $owner = RaGoogleDrive::connection(RaGoogleDrive::PLATFORM);
        if (!$owner || (int) $c->ra_shop_id === RaGoogleDrive::PLATFORM) return;
        if (empty(self::files($c)['sales'])) {
            if (!$this->drive->setupReports($c)) return;
            $c = $this->fresh($c);
        }
        $files = self::files($c);
        $shop = (int) $c->ra_shop_id;
        $month = now()->startOfMonth();
        $last = isset($seen['report_month']) ? Carbon::parse($seen['report_month'] . '-01') : null;
        if ($last && $last->lessThan($month) && ($reports = self::folders($c)['reports'] ?? null)) {
            $folder = $this->drive->folder($owner, $last->format('Y-m'), $reports);
            foreach (RaGoogleDrive::REPORTS as $area) {
                $id = $this->drive->sheet($owner, RaGoogleDrive::FILES[$area][1] . ' ' . $last->format('M Y'), $folder);
                $this->drive->write($owner, $id, 'A1', array_merge([self::HEADERS[$area]], $this->reportRows($shop, $area, $last)));
            }
        }
        foreach (RaGoogleDrive::REPORTS as $area) {
            if (!($id = $files[$area] ?? null)) continue;
            $this->drive->clear($owner, $id, 'A1:Z' . ($this->max() + 1));
            $this->drive->write($owner, $id, 'A1', array_merge([self::HEADERS[$area]], $this->reportRows($shop, $area, $month)));
        }
        $seen = json_decode((string) $this->fresh($c)->seen, true) ?: [];
        $seen['reports_at'] = now()->toIso8601String();
        $seen['report_month'] = $month->format('Y-m');
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['seen' => json_encode($seen)]);
    }

    private function reportRows(int $shop, string $area, Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth()->min(now());
        if ($area === 'stock_report') {
            return $this->stockQuery($shop)->where('p.is_active', 1)->orderBy('b.name')->orderBy('p.name')->limit($this->max())
                ->get(['b.name as branch', 'p.sku', 'p.name', 's.quantity', 'p.price_pence'])
                ->map(fn ($s) => [$s->branch, $s->sku, $s->name, (string) $s->quantity, self::money($s->price_pence), self::money($s->price_pence * $s->quantity)])->all();
        }
        if ($area === 'commissions') {
            if (!\Illuminate\Support\Facades\Schema::hasTable('ra_staff_commission_lines')) return [];
            return DB::table('ra_staff_commission_lines as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')->where('l.ra_shop_id', $shop)
                ->whereBetween('l.earned_at', [$from, $to])->groupBy('l.user_id', 'u.name')->orderBy('u.name')
                ->get(['u.name', DB::raw('COUNT(*) as n'), DB::raw('SUM(l.commission_pence) as c')])
                ->map(fn ($r) => [(string) ($r->name ?? 'Former staff'), (string) $r->n, self::money((int) $r->c)])->all();
        }
        $out = [];
        for ($day = $from->copy(); $day->lessThanOrEqualTo($to); $day->addDay()) {
            $range = [$day->copy()->startOfDay(), $day->copy()->endOfDay()];
            if ($area === 'sales') {
                $q = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('status', 'completed')->whereBetween('created_at', $range);
                $out[] = [$day->format('Y-m-d'), (string) (clone $q)->count(), self::money((int) $q->sum('total_pence'))];
            } else {
                $q = DB::table('ra_repairs')->where('ra_shop_id', $shop)->whereBetween('created_at', $range);
                $out[] = [$day->format('Y-m-d'), (string) (clone $q)->count(), self::money((int) $q->sum('quote_pence'))];
            }
        }
        return $out;
    }

    // ---------- sheets → POS ----------

    /** Reads every editable sheet that changed since the last read (all of them when $force), then refreshes reports hourly. */
    public function sync(object $c, bool $force = false): array
    {
        $seen = json_decode((string) $c->seen, true) ?: [];
        $counts = ['applied' => 0, 'held' => 0, 'rejected' => 0];
        $read = [];
        foreach (array_keys(self::STATUS_COL) as $area) {
            $id = self::files($c)[$area] ?? null;
            if (!$id) continue;
            $mod = $this->drive->modifiedTime($c, $id);
            if (!$force && $mod && ($seen[$area] ?? null) === $mod && !$this->moved($this->fresh($c), $area)) continue;
            foreach ($this->import($this->fresh($c), $area, $id) as $k => $n) $counts[$k] += $n;
            $read[] = $area;
        }
        $this->exportReports($this->fresh($c), $force);
        $this->remember($this->fresh($c), $read);
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['last_sync_at' => now(), 'last_error' => null]);
        return $counts;
    }

    /** Stores each sheet's modified time after the POS's own writes, so the next run only reads sheets the shop changed. */
    private function remember(object $c, array $areas): void
    {
        $seen = json_decode((string) $c->seen, true) ?: [];
        foreach ($areas as $area) {
            if ($id = self::files($c)[$area] ?? null) $seen[$area] = $this->drive->modifiedTime($c, $id);
        }
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['seen' => json_encode($seen)]);
    }

    private function import(object $c, string $area, string $sheetId): array
    {
        $shop = (int) $c->ra_shop_id;
        $col = self::STATUS_COL[$area];
        $statusIdx = ord($col) - ord('A');
        $rows = $this->drive->read($c, $sheetId, 'A2:' . $col . ($this->max() + 1));
        $exported = json_decode((string) $c->exported, true) ?: [];
        $listed = $exported[$area] ?? [];
        $base = $exported['base'][$area] ?? [];
        $counts = ['applied' => 0, 'held' => 0, 'rejected' => 0];
        $statuses = [];
        $refs = [];
        $seenAt = [];
        $added = false;
        foreach ($rows as $i => $row) {
            $row = array_pad($row, $statusIdx + 1, '');
            $status = $row[$statusIdx];
            $ref = trim($row[0]);
            $data = array_slice($row, 1, $statusIdx - 1);
            if ($ref === '') {
                if (implode('', array_map('trim', $data)) !== '') {
                    [$result, $status, $newRef] = $this->add($c, $area, $row);
                    $counts[$result]++;
                    if ($newRef) { $ref = $newRef; $listed[] = $newRef; $added = true; }
                }
            } elseif (isset($seenAt[$ref])) {
                $status = 'Rejected: this row repeats row ' . $seenAt[$ref] . '. Remove one of them.';
            } else {
                $seenAt[$ref] = $i + 2;
                $changes = $this->rowChanges($shop, $area, $ref, $row, $base[$ref] ?? null, $c->exported_at);
                if (!$changes && str_starts_with($status, 'Waiting for approval')) {
                    $last = DB::table('ra_google_drive_changes')->where('ra_shop_id', $shop)->where('area', $area)->where('ref', $ref)->orderByDesc('id')->first();
                    if ($last && $last->status !== 'held') $status = $this->statusText($last->status, $last->reason, $last->decided_at ?? $last->created_at);
                }
                // Several edits in one row: anything rejected or waiting is shown ahead of what was updated.
                $texts = ['ok' => [], 'not' => []];
                foreach ($changes as $change) {
                    $result = $this->record($c, $area, $ref, $change);
                    if ($result !== null) {
                        $counts[$result[0]]++;
                        $texts[$result[0] === 'applied' ? 'ok' : 'not'][] = $result[1];
                    } elseif (($last = $this->last($shop, $area, $ref, $change['field'])) && $last->new_value === $change['new']) {
                        $texts[in_array($last->status, ['applied', 'approved'], true) ? 'ok' : 'not'][] = $this->statusText($last->status, $last->reason, $last->created_at);
                    }
                }
                if ($texts['not']) $status = implode(' · ', array_unique($texts['not']));
                elseif ($texts['ok']) $status = $texts['ok'][0];
            }
            $refs[] = [$ref];
            $statuses[] = [$status];
        }
        [$push, $more, $base] = $this->toSheet($shop, $area, $rows, array_column($refs, 0), $listed, $base, $statuses);
        $counts['held'] += $this->flagDeleted($c, $area, array_values(array_diff($listed, array_keys($seenAt), $added ? array_column($refs, 0) : [])), count($listed));
        if ($added) $this->drive->write($c, $sheetId, 'A2', $refs);
        if ($push) $this->drive->writeMany($c, $sheetId, $push);
        if ($statuses) $this->drive->write($c, $sheetId, $col . '2', $statuses);
        if ($more) $this->drive->append($c, $sheetId, $more);
        $exported[$area] = array_values(array_unique(array_merge($listed, array_column($more, 0))));
        $exported['base'][$area] = $base;
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['exported' => json_encode($exported)]);
        return $counts;
    }

    /**
     * What the sheet still needs from the POS, once its own edits are in: changed rows, and rows added in the POS.
     * A row with an edit that is waiting or was refused is left exactly as the shop typed it.
     * @return array{0: array<string, list<list<string>>>, 1: list<list<string>>, 2: array<string, string>}
     */
    private function toSheet(int $shop, string $area, array $rows, array $refs, array $listed, array $base, array &$statuses): array
    {
        $status = ord(self::STATUS_COL[$area]) - ord('A');
        $pos = array_column($this->rows($shop, $area), null, 0);
        $push = [];
        $done = [];
        foreach ($refs as $i => $ref) {
            if ($ref === '' || !isset($pos[$ref]) || isset($done[$ref])) continue;
            $done[$ref] = true;
            [$now, $typed, $was] = [$this->values($area, $pos[$ref]), $this->values($area, $rows[$i]), isset($base[$ref]) ? explode('|', $base[$ref]) : null];
            $edited = array_filter([0, 1], fn ($k) => $typed[$k] !== $now[$k] && $typed[$k] !== '' && $typed[$k] !== ($was[$k] ?? null));
            if ($edited) {
                // The other value in the row may still have been agreed just now.
                if ($was) $base[$ref] = implode('|', array_map(fn ($k) => $typed[$k] === $now[$k] ? $now[$k] : $was[$k], [0, 1])) . '|' . $was[2];
                continue;
            }
            $same = $typed === $now;
            $mark = $this->mark($area, $pos[$ref]);
            if (!$same || ($was && $base[$ref] !== $mark && $was[2] !== explode('|', $mark)[2])) {
                $push['B' . ($i + 2) . ':' . chr(ord('A') + $status - 1) . ($i + 2)] = [array_slice($pos[$ref], 1, $status - 1)];
                if (!$same) $statuses[$i] = ['Updated from the POS ' . now()->format('j M H:i')];
            }
            $base[$ref] = $mark;
        }
        $more = array_values(array_diff_key($pos, array_flip($refs), array_flip($listed)));
        foreach ($more as $row) $base[$row[0]] = $this->mark($area, $row);
        return [$push, $more, $base];
    }

    /** Rows the POS wrote that are gone from the sheet: nothing is removed; each is flagged for approval in the POS. */
    private function flagDeleted(object $c, string $area, array $missing, int $listed): int
    {
        $shop = (int) $c->ra_shop_id;
        $missing = array_values(array_filter($missing, fn ($ref) => $this->target($shop, $area, $ref) !== null));
        if (!$missing) return 0;
        $since = $c->exported_at ?? '1970-01-01';
        if (count($missing) > 20 && count($missing) * 2 > $listed) {
            if (!DB::table('ra_google_drive_changes')->where('ra_shop_id', $shop)->where('area', $area)->where('field', 'bulk')->where('created_at', '>=', $since)->exists()) {
                $this->log($c, $area, '*', count($missing) . ' rows', 'bulk', (string) $listed, (string) ($listed - count($missing)), 'rejected',
                    count($missing) . ' rows are missing from the sheet, so nothing was deleted. If this was a mistake, use "Rewrite sheets from the POS". Delete fewer rows at a time to remove them.');
            }
            return 0;
        }
        $n = 0;
        foreach ($missing as $ref) {
            if (DB::table('ra_google_drive_changes')->where('ra_shop_id', $shop)->where('area', $area)->where('ref', $ref)->where('field', 'delete')
                ->where('created_at', '>=', $since)->whereIn('status', ['held', 'dismissed', 'stale'])->exists()) continue;
            $this->log($c, $area, $ref, $this->label($area, $this->target($shop, $area, $ref)), 'delete', 'listed', 'deleted', 'held', 'Row deleted in the sheet. Approve to remove it from the POS.');
            $n++;
        }
        return $n;
    }

    /** The POS row a sheet ref points at, only if it is this shop's and still listed. */
    private function target(int $shop, string $area, string $ref): ?object
    {
        if ($area === 'prices') {
            return preg_match('/^r(\d+)$/D', $ref, $m) ? DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('id', (int) $m[1])->whereNotNull('device_id')->where('is_active', 1)->first() : null;
        }
        return preg_match('/^s(\d+)$/D', $ref, $m) ? $this->stockQuery($shop)->where('s.id', (int) $m[1])->where('p.is_active', 1)
            ->first(['s.id', 's.quantity', 's.updated_at', 's.ra_branch_id', 's.ra_product_id', 'p.sku', 'p.name', 'p.price_pence', 'b.name as branch']) : null;
    }

    private function label(string $area, ?object $t): string
    {
        if (!$t) return '';
        return $area === 'prices' ? $t->device_brand . ' ' . $t->device_model . ' · ' . $t->repair_name : $t->branch . ' · ' . $t->sku . ' · ' . $t->name;
    }

    /** @return list<array{field:string,label:string,old:?string,new:?string,error?:string,target:object}> */
    private function rowChanges(int $shop, string $area, string $ref, array $row, ?string $base = null, ?string $since = null): array
    {
        $t = $this->target($shop, $area, $ref);
        if (!$t) return [['field' => 'row', 'label' => $ref, 'old' => null, 'new' => $ref, 'error' => 'This POS ref is not one of your ' . ($area === 'prices' ? 'repairs' : 'stock rows') . '.', 'target' => (object) []]];
        $label = $this->label($area, $t);
        $out = [];
        $priceCol = $area === 'prices' ? 4 : 6;
        $price = trim($row[$priceCol]);
        if ($price !== '' && ($p = self::pence($price)) !== (int) $t->price_pence) {
            $out[] = ['field' => 'price', 'label' => $label, 'old' => (string) $t->price_pence, 'new' => $p === null ? Str::limit($price, 30, '') : (string) $p, 'target' => $t]
                + ($p === null ? ['error' => 'Not a price. Write it like 49.99.'] : []);
        }
        if ($area === 'prices') {
            $ask = strtolower(trim($row[5]));
            if ($ask !== '') {
                $yes = self::yes($ask);
                if ($yes === null) $out[] = ['field' => 'ask_quote', 'label' => $label, 'old' => null, 'new' => Str::limit($ask, 30, ''), 'error' => 'Write yes or no.', 'target' => $t];
                elseif ($yes !== !empty($t->ask_quote)) $out[] = ['field' => 'ask_quote', 'label' => $label, 'old' => empty($t->ask_quote) ? '0' : '1', 'new' => $yes ? '1' : '0', 'target' => $t];
            }
        } else {
            $q = trim($row[7]);
            if ($q !== '' && $q !== (string) $t->quantity) {
                $out[] = ['field' => 'quantity', 'label' => $label, 'old' => (string) $t->quantity, 'new' => Str::limit($q, 30, ''), 'target' => $t]
                    + (self::quantity($q) === null ? ['error' => 'Quantity must be a whole number from 0 to ' . number_format((int) config('ra_google_drive.max_quantity', 100000)) . '.'] : []);
            }
        }
        // Only what the shop typed counts as an edit. If the POS changed the same value meanwhile, a person decides.
        $typed = $this->values($area, $row);
        $was = $base === null ? null : explode('|', $base);
        $now = [(string) $t->price_pence, $area === 'prices' ? (empty($t->ask_quote) ? 'no' : 'yes') : (string) $t->quantity];
        foreach ($out as $i => $ch) {
            $k = $ch['field'] === 'price' ? 0 : 1;
            if ($was !== null && $typed[$k] === $was[$k]) unset($out[$i]);
            elseif ($was !== null ? $was[$k] !== $now[$k] : ($since && ($t->updated_at ?? null) > $since)) $out[$i]['hold'] = 'This also changed in the POS after the sheet was written. Approve it to use the sheet.';
        }
        return array_values($out);
    }

    /** Checks one change, applies it or holds it, and logs it. Null when the same value was already handled. */
    private function record(object $c, string $area, string $ref, array $ch): ?array
    {
        $shop = (int) $c->ra_shop_id;
        $last = $this->last($shop, $area, $ref, $ch['field']);
        if ($last && $last->new_value === $ch['new'] && in_array($last->status, ['held', 'rejected', 'dismissed', 'stale'], true)) return null;
        $status = 'applied';
        $reason = $ch['error'] ?? null;
        if ($reason) $status = 'rejected';
        elseif (isset($ch['hold'])) $reason = $ch['hold'];
        elseif ($ch['field'] === 'price') $reason = $this->oddPrice((int) $ch['old'], (int) $ch['new']);
        elseif ($ch['field'] === 'quantity') {
            [$old, $new] = [(int) $ch['old'], (int) $ch['new']];
            if ($new > max($old * 3, $old + 50)) $reason = 'Stock goes from ' . $old . ' to ' . $new . '. Approve it in the POS if it is right.';
        }
        if ($reason && $status === 'applied') $status = 'held';
        $id = $this->log($c, $area, $ref, $ch['label'], $ch['field'], $ch['old'], $ch['new'], $status, $reason);
        if ($status === 'applied') {
            try {
                $this->apply($shop, $area, $ch['field'], $ch['target'], $ch['new'], null);
            } catch (\Throwable $e) {
                $reason = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : 'The POS could not save it.';
                DB::table('ra_google_drive_changes')->where('id', $id)->update(['status' => 'rejected', 'reason' => Str::limit((string) $reason, 250, '')]);
                return ['rejected', $this->statusText('rejected', $reason, now())];
            }
        }
        return [$status, $this->statusText($status, $reason, now())];
    }

    private function oddPrice(int $old, int $new): ?string
    {
        $f = (int) config('ra_google_drive.jump_factor', 3);
        $max = (int) config('ra_google_drive.max_price_pence', 500000);
        if ($new > $max) return 'Above £' . number_format($max / 100) . '. Approve it in the POS if it is right.';
        if ($old > 0 && $new === 0) return 'Set to £0. Approve it in the POS if it is right.';
        if ($old > 0 && ($new > $old * $f || $new * $f < $old)) return 'Changed more than ' . $f . ' times from £' . self::money($old) . '. Approve it in the POS if it is right.';
        return null;
    }

    /** A new row typed into the sheet. @return array{0:string,1:string,2:?string} result, status text, new ref */
    private function add(object $c, string $area, array $row): array
    {
        $shop = (int) $c->ra_shop_id;
        $reject = function (string $why, string $label) use ($c, $area) {
            $this->log($c, $area, 'new', $label, 'add', null, null, 'rejected', $why);
            return ['rejected', 'Rejected: ' . $why, null];
        };
        try {
            return DB::transaction(function () use ($c, $area, $row, $shop, $reject) {
                if ($area === 'prices') {
                    [$brand, $model, $name] = array_map(fn ($v) => trim(preg_replace('/\s+/u', ' ', $v)), [$row[1], $row[2], $row[3]]);
                    $label = trim("$brand $model · $name");
                    if ($brand === '' || $model === '' || $name === '') return $reject('A new repair needs the brand, model and repair name.', $label);
                    if (mb_strlen($name) > 160) return $reject('The repair name is longer than 160 characters.', $label);
                    $ask = trim($row[5]) === '' ? false : self::yes(strtolower(trim($row[5])));
                    if ($ask === null) return $reject('Write yes or no for Ask for quote.', $label);
                    $price = trim($row[4]) === '' ? null : self::pence($row[4]);
                    if ($price === null && !$ask) return $reject('Enter a price like 49.99, or yes for Ask for quote.', $label);
                    if ($price !== null && $price > (int) config('ra_google_drive.max_price_pence', 500000)) return $reject('Above £' . number_format(config('ra_google_drive.max_price_pence', 500000) / 100) . '. Add it in the POS.', $label);
                    $deviceId = Identity::catalogueDeviceId($shop, $brand, $model);
                    $device = $deviceId ? DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $deviceId)->first() : null;
                    if (!$device) return $reject("Add the model $brand $model in the POS first.", $label);
                    $existing = Identity::query($shop, $device, $name)->where('is_active', 1)->value('id');
                    if ($existing) return $reject('Already listed as r' . $existing . '. Edit that row.', $label);
                    $id = Identity::save($shop, $device, $name, ['price_pence' => $price ?? 0, 'ask_quote' => (bool) $ask, 'is_active' => 1]);
                    $type = DB::table('ra_catalog_repair_types')->where('ra_shop_id', $shop)->where('device_id', $device->id)->where('name', $name);
                    if ((clone $type)->exists()) $type->update(['price_pence' => $price ?? 0, 'updated_at' => now()]);
                    else DB::table('ra_catalog_repair_types')->insert(['ra_shop_id' => $shop, 'device_id' => $device->id, 'name' => $name, 'price_pence' => $price ?? 0, 'created_at' => now(), 'updated_at' => now()]);
                    $ref = 'r' . $id;
                } else {
                    [$branchName, $sku, $barcode, $name, $category] = array_map(fn ($v) => trim(preg_replace('/\s+/u', ' ', $v)), [$row[1], $row[2], $row[3], $row[4], $row[5]]);
                    $label = trim("$branchName · $sku · $name", ' ·');
                    $branches = DB::table('ra_branches')->where('ra_shop_id', $shop)->get(['id', 'name']);
                    $branch = $branchName === '' ? ($branches->count() === 1 ? $branches->first() : null)
                        : $branches->first(fn ($b) => mb_strtolower(trim($b->name)) === mb_strtolower($branchName));
                    if (!$branch) return $reject($branchName === '' ? 'Enter the branch name.' : "There is no branch called $branchName.", $label);
                    if ($sku === '' || mb_strlen($sku) > 100) return $reject('Enter a SKU (up to 100 characters).', $label);
                    $qty = self::quantity(trim($row[7]));
                    if ($qty === null) return $reject('Enter the quantity as a whole number.', $label);
                    $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->first();
                    if ($p) {
                        if ($p->serialized) return $reject('This item is tracked by IMEI or serial. Add its stock in the POS.', $label);
                        $s = DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->where('ra_product_id', $p->id)->first();
                        if ($s && $p->is_active) return $reject('Already listed as s' . $s->id . '. Edit that row.', $label);
                        if (!$p->is_active) DB::table('ra_products')->where('id', $p->id)->update(['is_active' => 1, 'updated_at' => now()]);
                    } else {
                        $price = self::pence($row[6]);
                        if ($name === '' || mb_strlen($name) > 180) return $reject('A new item needs a name (up to 180 characters).', $label);
                        if ($price === null) return $reject('Enter the price like 9.99.', $label);
                        if ($price > (int) config('ra_google_drive.max_price_pence', 500000)) return $reject('Above £' . number_format(config('ra_google_drive.max_price_pence', 500000) / 100) . '. Add it in the POS.', $label);
                        if (mb_strlen($barcode) > 120 || mb_strlen($category) > 100) return $reject('Barcode or category is too long.', $label);
                        $pid = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $name, 'category' => $category ?: null, 'barcode' => $barcode ?: null,
                            'price_pence' => $price, 'cost_pence' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
                        $p = DB::table('ra_products')->find($pid);
                    }
                    DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_branch_id' => $branch->id, 'ra_product_id' => $p->id, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
                    $cur = (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->where('ra_product_id', $p->id)->value('quantity');
                    if ($qty !== $cur) RaStockCount::adjust($shop, (int) $branch->id, $this->actor($shop), ['product_id' => $p->id, 'change' => $qty - $cur, 'expected_quantity' => $cur, 'reason' => 'Google Sheet (new row)']);
                    $ref = 's' . DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->where('ra_product_id', $p->id)->value('id');
                    $price = $qty;
                }
                $this->log($c, $area, $ref, $label, 'add', null, (string) $price, 'applied', null);
                $this->drive->audit($shop, null, 'google_drive.' . $area . '_added', ['ref' => $ref]);
                return ['applied', $this->statusText('applied', null, now()), $ref];
            });
        } catch (ValidationException $e) {
            return $reject((string) collect($e->errors())->flatten()->first(), 'new row');
        }
    }

    private function apply(int $shop, string $area, string $field, object $t, string $new, ?int $actor): void
    {
        DB::transaction(function () use ($shop, $area, $field, $t, $new, $actor) {
            if ($area === 'prices') {
                if ($field === 'delete') {
                    DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('id', $t->id)->update(['is_active' => 0, 'updated_at' => now()]);
                    return;
                }
                $values = $field === 'price' ? ['price_pence' => (int) $new] : ['ask_quote' => $new === '1'];
                DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('id', $t->id)->update($values + ['updated_at' => now()]);
                if ($field === 'price') {
                    DB::table('ra_catalog_repair_types')->where('ra_shop_id', $shop)->where('device_id', $t->device_id)->where('name', $t->repair_name)
                        ->update(['price_pence' => (int) $new, 'updated_at' => now()]);
                }
            } elseif ($field === 'price') {
                DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $t->ra_product_id)->update(['price_pence' => (int) $new, 'updated_at' => now()]);
            } else {
                $to = $field === 'delete' ? 0 : (int) $new;
                if ($to !== (int) $t->quantity) {
                    RaStockCount::adjust($shop, (int) $t->ra_branch_id, $actor ?? $this->actor($shop),
                        ['product_id' => (int) $t->ra_product_id, 'change' => $to - (int) $t->quantity, 'expected_quantity' => (int) $t->quantity,
                            'reason' => $field === 'delete' ? 'Google Sheet row deleted (approved)' : 'Google Sheet']);
                }
                // A deleted row takes the item off the list once no branch has any of it left.
                if ($field === 'delete' && !DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_product_id', $t->ra_product_id)->where('quantity', '>', 0)->exists()) {
                    DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $t->ra_product_id)->update(['is_active' => 0, 'updated_at' => now()]);
                }
            }
        });
        $this->drive->audit($shop, $actor, 'google_drive.' . $area . '_' . ($field === 'delete' ? 'deleted' : 'changed'), ['ref' => $t->id ?? null, 'field' => $field, 'new' => $new]);
    }

    // ---------- Held changes ----------

    public function decide(User $u, int $changeId, bool $approve): string
    {
        $shop = (int) $u->ra_shop_id;
        $ch = DB::table('ra_google_drive_changes')->where('ra_shop_id', $shop)->where('id', $changeId)->where('status', 'held')->first();
        abort_unless($ch, 404);
        $done = fn (string $status, ?string $reason = null) => DB::table('ra_google_drive_changes')->where('id', $ch->id)
            ->update(['status' => $status, 'reason' => $reason ?? $ch->reason, 'decided_by' => $u->id, 'decided_at' => now(), 'updated_at' => now()]);
        if (!$approve) {
            $done('dismissed');
            return 'Change dismissed. The POS keeps its value' . ($ch->field === 'delete' ? '; the row comes back with "Rewrite sheets from the POS".' : '.');
        }
        $t = $this->target($shop, $ch->area, $ch->ref);
        $now = !$t ? null : match ($ch->field) {
            'delete' => 'listed',
            'price' => (string) $t->price_pence,
            'ask_quote' => empty($t->ask_quote) ? '0' : '1',
            'quantity' => (string) $t->quantity,
            default => null,
        };
        if ($now === null || $now !== $ch->old_value) {
            $done('stale', 'The POS value changed after this edit. Edit the sheet again if it is still needed.');
            return 'Not applied: the POS value changed since the sheet was edited.';
        }
        try {
            $this->apply($shop, $ch->area, $ch->field, $t, (string) $ch->new_value, $u->id);
        } catch (ValidationException $e) {
            return 'Not applied: ' . collect($e->errors())->flatten()->first();
        }
        $done('approved');
        if ($ch->field === 'delete' && ($c = RaGoogleDrive::connection($shop))) {
            $exported = json_decode((string) $c->exported, true) ?: [];
            $exported[$ch->area] = array_values(array_diff($exported[$ch->area] ?? [], [$ch->ref]));
            DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['exported' => json_encode($exported)]);
        }
        return $ch->field === 'delete' ? 'Removed from the POS.' : 'Change approved and saved.';
    }

    // ---------- Helpers ----------

    /** Stock movements from a sheet are recorded against the owner who connected Google Drive (or the shop's owner). */
    private function actor(int $shop): int
    {
        $by = DB::table('ra_google_drive_connections')->where('ra_shop_id', $shop)->value('connected_by');
        if ($by && DB::table('users')->where('id', $by)->where('ra_shop_id', $shop)->exists()) return (int) $by;
        return (int) DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->orderBy('id')->value('id');
    }

    private function log(object $c, string $area, string $ref, string $label, string $field, ?string $old, ?string $new, string $status, ?string $reason): int
    {
        return DB::table('ra_google_drive_changes')->insertGetId(['ra_shop_id' => $c->ra_shop_id, 'area' => $area, 'ref' => Str::limit($ref, 38, ''),
            'label' => Str::limit($label, 250, ''), 'field' => $field, 'old_value' => $old === null ? null : Str::limit($old, 38, ''), 'new_value' => $new === null ? null : Str::limit($new, 38, ''),
            'status' => $status, 'reason' => $reason === null ? null : Str::limit($reason, 250, ''), 'sheet_account' => $c->account_email, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function last(int $shop, string $area, string $ref, string $field): ?object
    {
        return DB::table('ra_google_drive_changes')->where('ra_shop_id', $shop)->where('area', $area)->where('ref', $ref)->where('field', $field)->orderByDesc('id')->first();
    }

    private function statusText(string $status, ?string $reason, $at): string
    {
        $when = Carbon::parse($at)->timezone('Europe/London')->format('j M H:i');
        return match ($status) {
            'applied', 'approved' => 'Updated in the POS ' . $when,
            'held' => 'Waiting for approval in the POS: ' . $reason,
            'dismissed' => 'Not used: dismissed in the POS ' . $when,
            'stale' => 'Not used: the POS value changed first',
            default => 'Rejected: ' . $reason,
        };
    }

    private static function yes(string $v): ?bool
    {
        return in_array($v, ['yes', 'y', 'true', '1'], true) ? true : (in_array($v, ['no', 'n', 'false', '0'], true) ? false : null);
    }

    private static function quantity(string $v): ?int
    {
        return preg_match('/^(?:0|[1-9][0-9]{0,8})$/D', $v) && (int) $v <= (int) config('ra_google_drive.max_quantity', 100000) ? (int) $v : null;
    }

    /** "£1,049.50", "49.9" → pence; null when it is not a price of 0 or more with up to 2 decimals. */
    public static function pence(string $v): ?int
    {
        $v = str_replace(['£', ',', ' '], '', trim($v));
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $v)) return null;
        return (int) round(((float) $v) * 100);
    }

    public static function money(?int $pence): string
    {
        return number_format(((int) $pence) / 100, 2, '.', '');
    }
}
