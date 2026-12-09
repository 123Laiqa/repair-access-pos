<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

final class RaMigrationPreflight
{
    public const RECORDS = [
        'customers' => ['title' => 'Customers', 'required' => ['source_id', 'name'], 'optional' => ['email', 'phone']],
        'catalogue' => ['title' => 'Catalogue', 'required' => ['source_id', 'sku', 'name'], 'optional' => ['brand', 'model']],
        'stock' => ['title' => 'Branch stock', 'required' => ['source_id', 'product_source_id', 'source_branch', 'quantity'], 'optional' => ['imei', 'serial_number']],
        'repairs' => ['title' => 'Open repair jobs', 'required' => ['source_id', 'customer_source_id', 'source_branch', 'device_model', 'status', 'deposit_pence'], 'optional' => ['imei', 'serial_number']],
        'transactions' => ['title' => 'Sales and refunds history', 'required' => ['source_id', 'source_branch', 'type', 'total_pence'], 'optional' => ['vat_pence', 'vat_scheme']],
    ];

    public function review(array $files, array $branchMap): array
    {
        $indexed = [];
        $errors = [];
        foreach ($files as $kind => $sheet) {
            $indexed[$kind] = $this->readRows($kind, $sheet);
        }

        $report = ['files' => [], 'totals' => ['stock_quantity' => 0, 'deposits_pence' => 0, 'sales_pence' => 0, 'refunds_pence' => 0, 'vat_unavailable' => 0]];
        $stockImei = $this->nonBlankCounts($indexed['stock']['rows'] ?? [], 'imei');
        $stockSerial = $this->nonBlankCounts($indexed['stock']['rows'] ?? [], 'serial_number');
        foreach ($indexed as $kind => $dataset) {
            $ready = 0;
            foreach ($dataset['rows'] as $line => $row) {
                $id = trim($row['source_id']);
                $reason = match (true) {
                    $id === '' || strlen($id) > 120 => 'Enter an original source ID up to 120 characters.',
                    $dataset['counts'][$id] !== 1 => 'The source ID appears more than once in this file.',
                    default => $this->validateRow($kind, $row, $indexed, $branchMap),
                };
                if ($kind === 'stock' && $reason === null) {
                    $imei = trim($row['imei'] ?? '');
                    $serial = trim($row['serial_number'] ?? '');
                    if ($imei !== '' && $stockImei[$imei] > 1) {
                        $reason = 'The same IMEI appears on another stock row.';
                    } elseif ($serial !== '' && $stockSerial[$serial] > 1) {
                        $reason = 'The same serial number appears on another stock row.';
                    }
                }
                if ($reason !== null) {
                    $errors[] = ['kind' => $kind, 'line' => $line, 'reason' => $reason];
                    continue;
                }
                $ready++;
                $this->total($report['totals'], $kind, $row);
            }
            $report['files'][$kind] = ['rows' => count($dataset['rows']), 'ready' => $ready];
        }
        $report['error_count'] = count($errors);
        $report['errors'] = array_slice($errors, 0, 100);

        return $report;
    }

    private function nonBlankCounts(array $rows, string $field): array
    {
        return array_count_values(array_values(array_filter(array_column($rows, $field), fn (string $value) => $value !== '')));
    }

    private function readRows(string $kind, array $sheet): array
    {
        $definition = self::RECORDS[$kind];
        $columns = array_map(fn (string $heading) => str_replace(['-', ' '], '_', strtolower(trim($heading))), array_shift($sheet));
        $fields = [...$definition['required'], ...$definition['optional']];
        if (count($columns) !== count(array_unique($columns)) || array_diff($columns, $fields) || array_diff($definition['required'], $columns)) {
            throw ValidationException::withMessages([$kind => $definition['title'].' must use the migration template headings. Remove all other columns, including card details and payment credentials.']);
        }

        $result = ['rows' => [], 'counts' => []];
        foreach ($sheet as $i => $cells) {
            $cells = array_map('trim', $cells);
            if (!array_filter($cells, fn (string $cell) => $cell !== '')) {
                continue;
            }
            $row = array_combine($columns, array_pad($cells, count($columns), ''));
            $result['rows'][$i + 2] = $row;
            $id = $row['source_id'];
            $result['counts'][$id] = ($result['counts'][$id] ?? 0) + 1;
        }
        if (!$result['rows']) {
            throw ValidationException::withMessages([$kind => $definition['title'].' has no data rows.']);
        }

        return $result;
    }

    private function validateRow(string $kind, array $row, array $indexed, array $branchMap): ?string
    {
        foreach (self::RECORDS[$kind]['required'] as $field) {
            if ($row[$field] === '') {
                return 'Enter a value for '.str_replace('_', ' ', $field).'.';
            }
        }
        if (isset($row['source_branch']) && !isset($branchMap[$row['source_branch']])) {
            return 'Map this source branch to an active branch in this shop.';
        }
        if (!empty($row['email']) && !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            return 'Enter a valid email address or leave it blank.';
        }
        if (isset($row['imei']) && $row['imei'] !== '' && preg_match('/^[0-9]{14,17}$/D', $row['imei']) !== 1) {
            return 'Enter the original IMEI as 14 to 17 digits in a text cell.';
        }
        if ($kind === 'stock') {
            if (($indexed['catalogue']['counts'][$row['product_source_id']] ?? 0) !== 1) {
                return 'The catalogue file must contain one matching product source ID.';
            }
            if (!self::whole($row['quantity'], 6) || (int) $row['quantity'] < 1) {
                return 'Enter a positive stock quantity in whole units.';
            }
            if ((($row['imei'] ?? '') !== '' || ($row['serial_number'] ?? '') !== '') && (int) $row['quantity'] !== 1) {
                return 'Use one row per serialised device, with quantity 1.';
            }
        }
        if ($kind === 'repairs') {
            if (($indexed['customers']['counts'][$row['customer_source_id']] ?? 0) !== 1) {
                return 'The customer file must contain one matching customer source ID.';
            }
            if (!in_array($row['status'], ['pending', 'diagnosing', 'waiting_approval', 'waiting_parts', 'in_progress', 'ready', 'completed'], true)) {
                return 'Choose an open or awaiting-collection repair status.';
            }
            if (!self::whole($row['deposit_pence'], 9)) {
                return 'Enter the recorded deposit in whole pence, including 0 for no deposit.';
            }
        }
        if ($kind === 'transactions') {
            if (!in_array($row['type'], ['sale', 'refund'], true) || !self::whole($row['total_pence'], 9)) {
                return 'Choose sale or refund and enter a positive or zero total in whole pence.';
            }
            if (($row['vat_pence'] ?? '') !== '' && (!self::whole($row['vat_pence'], 9) || (int) $row['vat_pence'] > (int) $row['total_pence'])) {
                return 'Enter a VAT amount in whole pence at or below the transaction total.';
            }
            if (($row['vat_scheme'] ?? '') !== '' && !in_array($row['vat_scheme'], ['standard', 'margin', 'zero', 'exempt', 'out_of_scope'], true)) {
                return 'Use standard, margin, zero, exempt or out_of_scope for the VAT scheme.';
            }
        }

        return null;
    }

    private function total(array &$totals, string $kind, array $row): void
    {
        if ($kind === 'stock') {
            $totals['stock_quantity'] += (int) $row['quantity'];
        }
        if ($kind === 'repairs') {
            $totals['deposits_pence'] += (int) $row['deposit_pence'];
        }
        if ($kind === 'transactions') {
            $totals[$row['type'] === 'refund' ? 'refunds_pence' : 'sales_pence'] += (int) $row['total_pence'];
            if (($row['vat_pence'] ?? '') === '' || ($row['vat_scheme'] ?? '') === '') {
                $totals['vat_unavailable']++;
            }
        }
    }

    private static function whole(string $value, int $digits): bool
    {
        return strlen($value) <= $digits && ctype_digit($value);
    }
}
