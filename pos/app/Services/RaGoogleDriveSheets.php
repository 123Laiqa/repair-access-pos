<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writes POS data into the shop's Google Sheets and reads edits back (see RaGoogleDrive).
 * Only existing POS rows are changed from a sheet; new rows, deletions and name edits are ignored and marked in the sheet.
 */
class RaGoogleDriveSheets
{
    /** Status column letter and last data column for each editable area. */
    private const STATUS_COL = ['prices' => 'G', 'products' => 'F', 'stock' => 'F'];

    public function __construct(private RaGoogleDrive $drive) {}

    public static function sheets(object $c): array
    {
        return json_decode((string) $c->sheets, true) ?: [];
    }

    private function max(): int
    {
        return (int) config('ra_google_drive.max_rows', 3000);
    }

    // ---------- POS → sheets ----------

    public function exportAll(object $c): void
    {
        foreach (array_keys(RaGoogleDrive::AREAS) as $area) $this->export($c, $area);
        $this->remember($c, array_keys(RaGoogleDrive::AREAS));
    }

    public function export(object $c, string $area): void
    {
        $id = self::sheets($c)[$area] ?? null;
        if (!$id) return;
        $rows = match ($area) {
            'prices' => $this->priceRows((int) $c->ra_shop_id),
            'products' => $this->productRows((int) $c->ra_shop_id),
            'stock' => $this->stockRows((int) $c->ra_shop_id),
            'reports' => $this->reportRows((int) $c->ra_shop_id),
        };
        $this->drive->clear($c, $id, 'A1:Z' . ($this->max() + 1));
        $this->drive->write($c, $id, 'A1', array_merge([RaGoogleDrive::HEADERS[$area]], $rows));
    }

    private function priceRows(int $shop): array
    {
        return DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNotNull('device_id')
            ->orderBy('device_brand')->orderBy('device_model')->orderBy('repair_name')->limit($this->max())
            ->get(['id', 'device_brand', 'device_model', 'repair_name', 'price_pence', 'ask_quote'])
            ->map(fn ($s) => ['r' . $s->id, $s->device_brand, $s->device_model, $s->repair_name, self::money($s->price_pence), !empty($s->ask_quote) ? 'yes' : 'no', ''])->all();
    }

    private function productRows(int $shop): array
    {
        return DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->orderBy('name')->limit($this->max())
            ->get(['id', 'sku', 'name', 'category', 'price_pence'])
            ->map(fn ($p) => ['p' . $p->id, $p->sku, $p->name, (string) $p->category, self::money($p->price_pence), ''])->all();
    }

    private function stockRows(int $shop): array
    {
        return DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')
            ->where('s.ra_shop_id', $shop)->where('p.ra_shop_id', $shop)->where('b.ra_shop_id', $shop)->where('p.is_active', 1)->where('p.serialized', 0)
            ->orderBy('b.name')->orderBy('p.name')->limit($this->max())
            ->get(['s.id', 'b.name as branch', 'p.sku', 'p.name', 's.quantity'])
            ->map(fn ($s) => ['s' . $s->id, $s->branch, $s->sku, $s->name, (string) $s->quantity, ''])->all();
    }

    private function reportRows(int $shop): array
    {
        $out = [];
        for ($i = 0; $i < 30; $i++) {
            $day = now()->subDays($i)->startOfDay();
            $sales = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('status', 'completed')->whereBetween('created_at', [$day, $day->copy()->endOfDay()]);
            $out[] = [$day->format('Y-m-d'), (string) (clone $sales)->count(), self::money((int) $sales->sum('total_pence')),
                (string) DB::table('ra_repairs')->where('ra_shop_id', $shop)->whereBetween('created_at', [$day, $day->copy()->endOfDay()])->count()];
        }
        return $out;
    }

    // ---------- sheets → POS ----------

    /** Reads every editable sheet that changed since the last read (all of them when $force), then refreshes Reports hourly. */
    public function sync(object $c, bool $force = false): array
    {
        $seen = json_decode((string) $c->seen, true) ?: [];
        $counts = ['applied' => 0, 'held' => 0, 'rejected' => 0];
        $read = [];
        foreach (array_keys(self::STATUS_COL) as $area) {
            $id = self::sheets($c)[$area] ?? null;
            if (!$id) continue;
            $mod = $this->drive->modifiedTime($c, $id);
            if (!$force && $mod && ($seen[$area] ?? null) === $mod) continue;
            foreach ($this->import($c, $area, $id) as $k => $n) $counts[$k] += $n;
            $read[] = $area;
        }
        if ($force || empty($seen['reports_at']) || now()->diffInMinutes($seen['reports_at'], true) >= 60) {
            $this->export($c, 'reports');
            $seen['reports_at'] = now()->toIso8601String();
            DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['seen' => json_encode($seen)]);
        }
        $this->remember(DB::table('ra_google_drive_connections')->where('id', $c->id)->first(), $read);
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['last_sync_at' => now(), 'last_error' => null]);
        return $counts;
    }

    /** Stores each sheet's modified time after the POS's own writes, so the next run only reads sheets the shop changed. */
    private function remember(object $c, array $areas): void
    {
        $seen = json_decode((string) $c->seen, true) ?: [];
        foreach ($areas as $area) {
            if (isset(self::STATUS_COL[$area]) && ($id = self::sheets($c)[$area] ?? null)) $seen[$area] = $this->drive->modifiedTime($c, $id);
        }
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['seen' => json_encode($seen)]);
    }

    private function import(object $c, string $area, string $sheetId): array
    {
        $shop = (int) $c->ra_shop_id;
        $col = self::STATUS_COL[$area];
        $rows = $this->drive->read($c, $sheetId, 'A2:' . $col . ($this->max() + 1));
        $statusIdx = ord($col) - ord('A');
        $statuses = [];
        $counts = ['applied' => 0, 'held' => 0, 'rejected' => 0];
        foreach ($rows as $i => $row) {
            $row = array_pad($row, $statusIdx + 1, '');
            $status = $row[$statusIdx];
            $ref = trim($row[0]);
            if ($ref === '') {
                if (implode('', array_slice($row, 1, $statusIdx - 1)) !== '') $status = 'Not added: add new items in the POS, then they appear here.';
                $statuses[] = [$status];
                continue;
            }
            $changes = $this->rowChanges($shop, $area, $ref, $row);
            if (!$changes && str_starts_with($status, 'Waiting for approval')) {
                $last = DB::table('ra_google_drive_changes')->where('ra_shop_id', $shop)->where('area', $area)->where('ref', $ref)->orderByDesc('id')->first();
                if ($last && $last->status !== 'held') $status = $this->statusText($last->status, $last->reason, $last->decided_at ?? $last->created_at);
            }
            foreach ($changes as $change) {
                $result = $this->record($c, $area, $ref, $change);
                if ($result !== null) {
                    $counts[$result[0]]++;
                    $status = $result[1];
                } elseif (($last = $this->last($shop, $area, $ref, $change['field'])) && $last->new_value === $change['new']) {
                    $status = $this->statusText($last->status, $last->reason, $last->created_at);
                }
            }
            $statuses[] = [$status];
        }
        if ($statuses) $this->drive->write($c, $sheetId, $col . '2', $statuses);
        return $counts;
    }

    /** @return list<array{field:string,label:string,old:?string,new:?string,error?:string,target:object}> */
    private function rowChanges(int $shop, string $area, string $ref, array $row): array
    {
        $out = [];
        if ($area === 'prices') {
            $s = preg_match('/^r(\d+)$/', $ref, $m) ? DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('id', (int) $m[1])->whereNotNull('device_id')->first() : null;
            if (!$s) return [['field' => 'row', 'label' => $ref, 'old' => null, 'new' => $ref, 'error' => 'This POS ref is not one of your repairs.', 'target' => (object) []]];
            $label = $s->device_brand . ' ' . $s->device_model . ' · ' . $s->repair_name;
            $price = trim($row[4]);
            if ($price !== '' && ($p = self::pence($price)) !== (int) $s->price_pence) {
                $out[] = ['field' => 'price', 'label' => $label, 'old' => (string) $s->price_pence, 'new' => $p === null ? Str::limit($price, 30, '') : (string) $p, 'target' => $s]
                    + ($p === null ? ['error' => 'Not a price. Write it like 49.99.'] : []);
            }
            $ask = strtolower(trim($row[5]));
            if ($ask !== '') {
                $yes = in_array($ask, ['yes', 'y', 'true', '1'], true);
                if (!$yes && !in_array($ask, ['no', 'n', 'false', '0'], true)) $out[] = ['field' => 'ask_quote', 'label' => $label, 'old' => null, 'new' => Str::limit($ask, 30, ''), 'error' => 'Write yes or no.', 'target' => $s];
                elseif ($yes !== !empty($s->ask_quote)) $out[] = ['field' => 'ask_quote', 'label' => $label, 'old' => empty($s->ask_quote) ? '0' : '1', 'new' => $yes ? '1' : '0', 'target' => $s];
            }
        } elseif ($area === 'products') {
            $p = preg_match('/^p(\d+)$/', $ref, $m) ? DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', (int) $m[1])->first() : null;
            if (!$p) return [['field' => 'row', 'label' => $ref, 'old' => null, 'new' => $ref, 'error' => 'This POS ref is not one of your products.', 'target' => (object) []]];
            $price = trim($row[4]);
            if ($price !== '' && ($v = self::pence($price)) !== (int) $p->price_pence) {
                $out[] = ['field' => 'price', 'label' => $p->sku . ' · ' . $p->name, 'old' => (string) $p->price_pence, 'new' => $v === null ? Str::limit($price, 30, '') : (string) $v, 'target' => $p]
                    + ($v === null ? ['error' => 'Not a price. Write it like 49.99.'] : []);
            }
        } else {
            $s = preg_match('/^s(\d+)$/', $ref, $m) ? DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')
                ->where('s.ra_shop_id', $shop)->where('p.ra_shop_id', $shop)->where('s.id', (int) $m[1])->where('p.serialized', 0)
                ->first(['s.id', 's.quantity', 's.ra_branch_id', 's.ra_product_id', 'p.sku', 'p.name', 'b.name as branch']) : null;
            if (!$s) return [['field' => 'row', 'label' => $ref, 'old' => null, 'new' => $ref, 'error' => 'This POS ref is not one of your stock rows.', 'target' => (object) []]];
            $q = trim($row[4]);
            if ($q !== '' && $q !== (string) $s->quantity) {
                $ok = preg_match('/^(?:0|[1-9][0-9]{0,8})$/D', $q) && (int) $q <= (int) config('ra_google_drive.max_quantity', 100000);
                $out[] = ['field' => 'quantity', 'label' => $s->branch . ' · ' . $s->sku . ' · ' . $s->name, 'old' => (string) $s->quantity, 'new' => Str::limit($q, 30, ''), 'target' => $s]
                    + ($ok ? [] : ['error' => 'Quantity must be a whole number from 0 to ' . number_format((int) config('ra_google_drive.max_quantity', 100000)) . '.']);
            }
        }
        return $out;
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
        elseif ($area === 'stock') [$status, $reason] = ['held', 'Stock changes from a sheet wait for approval in the POS.'];
        elseif ($ch['field'] === 'price') {
            $old = (int) $ch['old'];
            $new = (int) $ch['new'];
            $f = (int) config('ra_google_drive.jump_factor', 3);
            if ($new > (int) config('ra_google_drive.max_price_pence', 500000)) [$status, $reason] = ['held', 'Above £' . number_format(config('ra_google_drive.max_price_pence', 500000) / 100) . '. Approve it in the POS if it is right.'];
            elseif ($old > 0 && $new === 0) [$status, $reason] = ['held', 'Set to £0. Approve it in the POS if it is right.'];
            elseif ($old > 0 && ($new > $old * $f || $new * $f < $old)) [$status, $reason] = ['held', 'Changed more than ' . $f . ' times from £' . self::money($old) . '. Approve it in the POS if it is right.'];
        }
        $id = DB::table('ra_google_drive_changes')->insertGetId(['ra_shop_id' => $shop, 'area' => $area, 'ref' => $ref, 'label' => Str::limit($ch['label'], 250, ''),
            'field' => $ch['field'], 'old_value' => $ch['old'], 'new_value' => $ch['new'], 'status' => $status, 'reason' => $reason,
            'sheet_account' => $c->account_email, 'created_at' => now(), 'updated_at' => now()]);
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

    private function apply(int $shop, string $area, string $field, object $t, string $new, ?int $actor): void
    {
        DB::transaction(function () use ($shop, $area, $field, $t, $new, $actor) {
            if ($area === 'prices') {
                $values = $field === 'price' ? ['price_pence' => (int) $new] : ['ask_quote' => $new === '1'];
                DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('id', $t->id)->update($values + ['updated_at' => now()]);
                if ($field === 'price') {
                    DB::table('ra_catalog_repair_types')->where('ra_shop_id', $shop)->where('device_id', $t->device_id)->where('name', $t->repair_name)
                        ->update(['price_pence' => (int) $new, 'updated_at' => now()]);
                }
            } elseif ($area === 'products') {
                DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $t->id)->update(['price_pence' => (int) $new, 'updated_at' => now()]);
            } else {
                RaStockCount::adjust($shop, (int) $t->ra_branch_id, (int) $actor, ['product_id' => (int) $t->ra_product_id, 'change' => (int) $new - (int) $t->quantity,
                    'expected_quantity' => (int) $t->quantity, 'reason' => 'Google Sheet (approved)']);
            }
        });
        $this->drive->audit($shop, $actor, 'google_drive.' . $area . '_changed', ['ref' => $t->id ?? null, 'field' => $field, 'new' => $new]);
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
            return 'Change dismissed. The POS keeps its value; the sheet shows the POS value after the next refresh.';
        }
        $target = $this->rowChanges($shop, $ch->area, $ch->ref, $this->fakeRow($ch));
        $match = collect($target)->first(fn ($t) => $t['field'] === $ch->field && empty($t['error']));
        if (!$match || $match['old'] !== $ch->old_value) {
            $done('stale', 'The POS value changed after this edit. Edit the sheet again if it is still needed.');
            return 'Not applied: the POS value changed since the sheet was edited.';
        }
        $this->apply($shop, $ch->area, $ch->field, $match['target'], $ch->new_value, $u->id);
        $done('approved');
        return 'Change approved and saved.';
    }

    /** Builds a sheet row holding just this change, to re-check it against the POS as it is now. */
    private function fakeRow(object $ch): array
    {
        $row = array_fill(0, 7, '');
        $row[0] = $ch->ref;
        $row[$ch->field === 'ask_quote' ? 5 : 4] = $ch->field === 'price' ? self::money((int) $ch->new_value) : ($ch->field === 'ask_quote' ? ($ch->new_value === '1' ? 'yes' : 'no') : $ch->new_value);
        return $row;
    }

    // ---------- Helpers ----------

    private function last(int $shop, string $area, string $ref, string $field): ?object
    {
        return DB::table('ra_google_drive_changes')->where('ra_shop_id', $shop)->where('area', $area)->where('ref', $ref)->where('field', $field)->orderByDesc('id')->first();
    }

    private function statusText(string $status, ?string $reason, $at): string
    {
        $when = \Illuminate\Support\Carbon::parse($at)->timezone('Europe/London')->format('j M H:i');
        return match ($status) {
            'applied', 'approved' => 'Updated in the POS ' . $when,
            'held' => 'Waiting for approval in the POS: ' . $reason,
            'dismissed' => 'Not used: dismissed in the POS ' . $when,
            'stale' => 'Not used: the POS value changed first',
            default => 'Rejected: ' . $reason,
        };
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
