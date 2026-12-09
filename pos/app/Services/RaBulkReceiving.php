<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * 0104 bulk stock: receive many tracked devices against one purchase order line.
 *
 * Each pasted row is "IMEI, unit cost, box, row" (only the IMEI is required).
 * check() reports every row's problem without writing anything. post() checks
 * again inside the transaction and records nothing unless every row is valid,
 * then writes one goods receipt, serial unit and stock movement per device,
 * exactly as a single receipt does. Each row's receipt key is derived from the
 * batch key, so a retried batch is recognised and never adds stock twice.
 */
class RaBulkReceiving
{
    public const MAX_ROWS = 200;

    /** @return array{rows: array<int, array>, ready: int, problems: int} */
    public function parse(string $text): array
    {
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $raw) {
            if (trim($raw) === '') continue;
            $cells = array_map('trim', str_getcsv(str_replace("\t", ',', $raw)));
            $rows[] = ['serial' => mb_substr($cells[0] ?? '', 0, 121), 'cost' => $cells[1] ?? '', 'box' => $cells[2] ?? '', 'row' => $cells[3] ?? ''];
        }
        return $rows;
    }

    public function check(int $shopId, object $line, object $product, array $rows, int $remaining): array
    {
        $out = [];
        $seen = [];
        $existing = DB::table('ra_serial_units')->where('ra_shop_id', $shopId)
            ->whereIn('serial', array_values(array_filter(array_column($rows, 'serial'), fn ($s) => $s !== '')))
            ->pluck('status', 'serial');
        foreach ($rows as $i => $row) {
            $errors = [];
            $serial = $row['serial'];
            if (!$product->serialized) $errors[] = 'This product is not tracked by IMEI. Receive it by quantity.';
            if ($serial === '') $errors[] = 'Enter the IMEI or serial.';
            elseif (mb_strlen($serial) > 120) $errors[] = 'IMEI or serial is longer than 120 characters.';
            elseif (isset($seen[mb_strtoupper($serial)])) $errors[] = 'Listed more than once.';
            elseif (isset($existing[$serial])) $errors[] = 'Already recorded in this shop ('.str_replace('_', ' ', (string) $existing[$serial]).').';
            $costOk = $row['cost'] === '' || preg_match('/^\d{1,8}(\.\d{1,2})?$/', ltrim($row['cost'], '£'));
            if (!$costOk) $errors[] = 'Unit cost must be an amount like 120.00.';
            foreach (['box' => 'Box', 'row' => 'Row'] as $k => $label) {
                if (mb_strlen($row[$k]) > 40) $errors[] = $label.' must be 40 characters or fewer.';
            }
            if ($serial !== '') $seen[mb_strtoupper($serial)] = true;
            if (!$errors && $i >= $remaining) $errors[] = 'More devices than the '.$remaining.' still due on this order line.';
            // Exact pence from the typed amount, without floating point.
            $cost = null;
            if ($row['cost'] === '') $cost = (int) $line->unit_cost_pence;
            elseif ($costOk) { [$pounds, $pence] = array_pad(explode('.', ltrim($row['cost'], '£')), 2, ''); $cost = (int) $pounds * 100 + (int) str_pad($pence, 2, '0'); }
            $out[] = ['line' => $i + 1, 'serial' => $serial, 'unit_cost_pence' => $cost, 'box_number' => $row['box'] ?: null,
                'row_number' => $row['row'] ?: null, 'ok' => !$errors, 'errors' => $errors];
        }
        $ok = count(array_filter($out, fn ($r) => $r['ok']));
        return ['rows' => $out, 'ready' => $ok, 'problems' => count($out) - $ok];
    }

    public static function rowKey(string $batchKey, int $index): string
    {
        return 'bulk:'.strtolower($batchKey).':'.$index;
    }
}
