<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Device diagnostics import. A report (JSON or CSV) is parsed into a preview
 * and matched by IMEI/serial to this shop's repairs at branches the user may
 * use. Nothing is attached until staff confirm. The same report bytes map to
 * one import row, so a repeated upload is recognised, never duplicated.
 */
final class RaDiagnosticImports
{
    public const RESULTS = ['pass', 'fail', 'skipped', 'not_supported'];
    private const MAX_TESTS = 300;

    public function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_diagnostic_imports')
            && RaShopFeatures::allows($shop, 'retail-repairs') && RaShopFeatures::allows($shop, 'repair-diagnostics');
    }

    public function requireOn(int $shop): void
    {
        if (!$this->enabled($shop)) throw new HttpException(403, 'Diagnostics import is switched off for this shop.');
    }

    public static function identifier(?string $value): ?string
    {
        $v = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $value) ?? '');
        return $v === '' ? null : substr($v, 0, 120);
    }

    /** @return array{device_identifier:?string, device_model:?string, tested_at:?string, source_name:?string, results:list<array>} */
    public function parse(string $raw, string $format): array
    {
        if (strlen($raw) > 512000) throw ValidationException::withMessages(['report' => 'The report is too large (500 KB maximum).']);
        $out = $format === 'csv' ? $this->parseCsv($raw) : $this->parseJson($raw);
        if (!$out['results']) throw ValidationException::withMessages(['report' => 'The report has no test results.']);
        if (count($out['results']) > self::MAX_TESTS) throw ValidationException::withMessages(['report' => 'The report has too many test rows.']);
        return $out;
    }

    private function parseJson(string $raw): array
    {
        $j = json_decode($raw, true);
        if (!is_array($j)) throw ValidationException::withMessages(['report' => 'The report is not valid JSON.']);
        $device = is_array($j['device'] ?? null) ? $j['device'] : $j;
        $results = [];
        foreach ((array) ($j['results'] ?? $j['tests'] ?? []) as $k => $row) {
            if (!is_array($row)) $row = ['test' => is_string($k) ? $k : null, 'result' => $row];
            $results[] = $this->row($row['test'] ?? $row['name'] ?? null, $row['result'] ?? $row['status'] ?? null, $row['detail'] ?? $row['notes'] ?? null);
        }
        return ['device_identifier' => self::identifier($device['imei'] ?? $device['serial'] ?? $device['serial_number'] ?? null),
            'device_model' => isset($device['model']) ? mb_substr((string) $device['model'], 0, 130) : null,
            'tested_at' => $this->time($j['tested_at'] ?? $j['date'] ?? null),
            'source_name' => isset($j['source']) ? mb_substr((string) $j['source'], 0, 80) : null, 'results' => $results];
    }

    private function parseCsv(string $raw): array
    {
        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', trim($raw)), fn ($l) => trim($l) !== ''));
        if (count($lines) < 2) throw ValidationException::withMessages(['report' => 'The CSV needs a header row and at least one test row.']);
        $head = array_map(fn ($h) => strtolower(trim($h)), str_getcsv(array_shift($lines)));
        if (!in_array('test', $head, true) || !in_array('result', $head, true)) return $this->parseWideCsv($head, $lines);
        $ids = []; $models = []; $times = []; $results = [];
        foreach ($lines as $line) {
            $r = array_combine($head, array_pad(array_slice(str_getcsv($line), 0, count($head)), count($head), null));
            $ids[] = self::identifier($r['imei'] ?? $r['serial'] ?? null);
            $models[] = $r['model'] ?? null; $times[] = $r['tested_at'] ?? null;
            $results[] = $this->row($r['test'], $r['result'], $r['detail'] ?? null);
        }
        $ids = array_values(array_unique(array_filter($ids)));
        if (count($ids) > 1) throw ValidationException::withMessages(['report' => 'The CSV mixes more than one device. Import one device per file.']);
        return ['device_identifier' => $ids[0] ?? null, 'device_model' => ($m = array_filter($models)) ? mb_substr((string) reset($m), 0, 130) : null,
            'tested_at' => $this->time(($t = array_filter($times)) ? reset($t) : null), 'source_name' => 'CSV', 'results' => $results];
    }

    /**
     * One row per device, one column per test (the layout of PhoneCheck and similar exports): an IMEI or serial column,
     * optional model and date columns, test columns holding Pass/Fail, and optional "Failed"/"Passed" columns that list
     * test names. Columns that hold anything else are ignored.
     */
    private function parseWideCsv(array $head, array $lines): array
    {
        $pick = fn (array $names) => ($k = array_values(array_intersect($head, $names))) ? $k[0] : null;
        $idCol = $pick(['imei', 'imei1', 'imei 1', 'imei number', 'serial', 'serial number', 'serial no', 'serialnumber']);
        if ($idCol === null) throw ValidationException::withMessages(['report' => 'The CSV needs "test" and "result" columns, or one row per device with an IMEI or serial column.']);
        if (count($lines) > 1) throw ValidationException::withMessages(['report' => 'This file has '.count($lines).' devices. Export or import one device per file.']);
        $row = array_combine($head, array_pad(array_slice(str_getcsv($lines[0]), 0, count($head)), count($head), null));
        $modelCol = $pick(['model', 'model name', 'device model', 'device']);
        $dateCol = $pick(['tested_at', 'tested at', 'test date', 'date', 'date tested', 'created', 'timestamp']);
        $skip = array_filter([$idCol, $modelCol, $dateCol, 'imei2', 'imei 2', 'make', 'brand', 'manufacturer', 'colour', 'color', 'memory', 'storage', 'carrier', 'grade', 'notes']);
        $results = [];
        foreach (['failed' => 'fail', 'failed tests' => 'fail', 'defects' => 'fail', 'passed' => 'pass', 'passed tests' => 'pass', 'working' => 'pass'] as $col => $result) {
            if (!isset($row[$col])) continue;
            $skip[] = $col;
            foreach (preg_split('/[,;|]/', (string) $row[$col]) as $name) if (trim($name) !== '') $results[] = $this->row($name, $result, null);
        }
        foreach ($row as $col => $value) {
            if (in_array($col, $skip, true) || $col === '') continue;
            $v = strtolower(trim((string) $value));
            if (in_array($v, ['pass', 'passed', 'fail', 'failed', 'skip', 'skipped', 'n/a', 'not supported'], true)) $results[] = $this->row($col, $v, null);
        }
        return ['device_identifier' => self::identifier($row[$idCol] ?? null), 'device_model' => $modelCol && $row[$modelCol] ? mb_substr((string) $row[$modelCol], 0, 130) : null,
            'tested_at' => $this->time($dateCol ? $row[$dateCol] : null), 'source_name' => 'CSV (one row per device)', 'results' => $results];
    }

    private function row($test, $result, $detail): array
    {
        $test = trim((string) $test);
        if ($test === '') throw ValidationException::withMessages(['report' => 'Every test row needs a test name.']);
        $r = strtolower(trim((string) $result));
        $r = match (true) { in_array($r, ['pass', 'passed', 'ok', 'true', '1'], true) => 'pass', in_array($r, ['fail', 'failed', 'false', '0'], true) => 'fail',
            in_array($r, ['skip', 'skipped'], true) => 'skipped', default => 'not_supported' };
        return ['test' => mb_substr($test, 0, 100), 'result' => $r, 'detail' => $detail === null ? null : mb_substr(trim((string) $detail), 0, 255)];
    }

    private function time($v): ?string
    {
        if (!$v) return null;
        try { return CarbonImmutable::parse((string) $v)->utc()->toDateTimeString(); } catch (\Throwable) { return null; }
    }

    /** Repairs in this shop, at the given branches, whose IMEI/serial matches. Open repairs first. */
    public function candidates(int $shop, array $branches, ?string $identifier): array
    {
        if ($identifier === null) return [];
        return DB::table('ra_repairs')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereNotNull('imei_serial')->get()
            ->filter(fn ($r) => self::identifier($r->imei_serial) === $identifier)
            ->sortBy(fn ($r) => [in_array($r->status, ['collected', 'cancelled'], true) ? 1 : 0, -$r->id])->values()
            ->map(fn ($r) => ['id' => (int) $r->id, 'branch_id' => (int) $r->ra_branch_id, 'device' => trim($r->device_brand.' '.$r->device_model),
                'status' => $r->status, 'created_at' => (string) $r->created_at])->all();
    }

    public function preview(int $shop, int $branch, array $branches, int $actor, string $raw, string $format): array
    {
        $this->requireOn($shop);
        $parsed = $this->parse($raw, $format);
        $sha = hash('sha256', $raw);
        $existing = DB::table('ra_diagnostic_imports')->where('ra_shop_id', $shop)->where('report_sha256', $sha)->first();
        $candidates = $this->candidates($shop, $branches, $parsed['device_identifier']);
        if ($existing) return $this->view($existing, $candidates) + ['repeated' => true];
        $counts = array_count_values(array_column($parsed['results'], 'result'));
        DB::table('ra_diagnostic_imports')->insertOrIgnore([
            'ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'uploaded_by' => $actor, 'report_sha256' => $sha,
            'source_name' => $parsed['source_name'], 'device_identifier' => $parsed['device_identifier'], 'device_model' => $parsed['device_model'],
            'tested_at' => $parsed['tested_at'], 'results' => json_encode($parsed['results']),
            'passed' => $counts['pass'] ?? 0, 'failed' => $counts['fail'] ?? 0, 'other' => count($parsed['results']) - ($counts['pass'] ?? 0) - ($counts['fail'] ?? 0),
            'status' => 'previewed', 'matched_repair_id' => count($candidates) === 1 ? $candidates[0]['id'] : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $row = DB::table('ra_diagnostic_imports')->where('ra_shop_id', $shop)->where('report_sha256', $sha)->first();
        return $this->view($row, $candidates) + ['repeated' => false];
    }

    public function attach(int $shop, array $branches, int $actor, int $importId, int $repairId, bool $mismatchConfirmed): array
    {
        $this->requireOn($shop);
        return DB::transaction(function () use ($shop, $branches, $actor, $importId, $repairId, $mismatchConfirmed) {
            $imp = DB::table('ra_diagnostic_imports')->where('ra_shop_id', $shop)->where('id', $importId)->lockForUpdate()->first();
            if (!$imp) throw new HttpException(404, 'Import not found.');
            if (!in_array((int) $imp->ra_branch_id, $branches, true)) throw new HttpException(403, 'Branch access denied.');
            if ($imp->status === 'attached') {
                if ((int) $imp->attached_repair_id === $repairId) return $this->view($imp, []) + ['replayed' => true];
                throw new HttpException(409, 'This report is already attached to repair #'.$imp->attached_repair_id.'.');
            }
            if ($imp->status === 'discarded') throw new HttpException(409, 'This import was discarded. Upload the report again to start over.');
            $repair = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $repairId)->whereIn('ra_branch_id', $branches)->first();
            if (!$repair) throw new HttpException(404, 'Repair not found at your branches.');
            $matches = $imp->device_identifier !== null && self::identifier($repair->imei_serial) === $imp->device_identifier;
            if (!$matches && !$mismatchConfirmed) {
                throw ValidationException::withMessages(['repair_id' => $imp->device_identifier === null
                    ? 'The report has no IMEI or serial number. Confirm you checked it is this device.'
                    : 'The report\'s IMEI/serial does not match this repair. Confirm you checked it is this device.']);
            }
            DB::table('ra_diagnostic_imports')->where('id', $importId)->update(['status' => 'attached', 'attached_repair_id' => $repairId,
                'identifier_mismatch_confirmed' => !$matches, 'attached_by' => $actor, 'attached_at' => now(), 'updated_at' => now()]);
            DB::table('ra_repair_events')->insert(['ra_repair_id' => $repairId, 'user_id' => $actor, 'old_status' => $repair->status, 'new_status' => $repair->status,
                'note' => 'Diagnostics report attached: '.$imp->passed.' passed, '.$imp->failed.' failed, '.$imp->other.' other'.($matches ? '' : ' (device identity confirmed by staff)'),
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'repair.diagnostics_attached',
                'details' => json_encode(['import_id' => $importId, 'repair_id' => $repairId, 'identifier_matched' => $matches]), 'created_at' => now(), 'updated_at' => now()]);
            return $this->view(DB::table('ra_diagnostic_imports')->find($importId), []) + ['replayed' => false];
        }, 3);
    }

    public function discard(int $shop, array $branches, int $importId): void
    {
        $n = DB::table('ra_diagnostic_imports')->where('ra_shop_id', $shop)->where('id', $importId)->whereIn('ra_branch_id', $branches)
            ->where('status', 'previewed')->update(['status' => 'discarded', 'updated_at' => now()]);
        if ($n !== 1) throw new HttpException(409, 'Only a previewed import can be discarded.');
    }

    public function forRepair(int $shop, int $repairId): array
    {
        return DB::table('ra_diagnostic_imports')->where('ra_shop_id', $shop)->where('attached_repair_id', $repairId)->orderByDesc('id')->get()
            ->map(fn ($r) => $this->view($r, []))->all();
    }

    private function view(object $r, array $candidates): array
    {
        return ['import_id' => (int) $r->id, 'status' => $r->status, 'device_identifier' => $r->device_identifier, 'device_model' => $r->device_model,
            'tested_at' => $r->tested_at, 'source_name' => $r->source_name, 'summary' => ['passed' => (int) $r->passed, 'failed' => (int) $r->failed, 'other' => (int) $r->other],
            'results' => json_decode($r->results, true), 'matched_repair_id' => $r->matched_repair_id ? (int) $r->matched_repair_id : null,
            'attached_repair_id' => $r->attached_repair_id ? (int) $r->attached_repair_id : null, 'candidates' => $candidates,
            'unmatched' => $r->status === 'previewed' && !$candidates];
    }
}
