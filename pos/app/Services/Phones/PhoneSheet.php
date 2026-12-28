<?php

namespace App\Services\Phones;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Excel and CSV downloads for the phone lists. IMEIs stay as text, so Excel doesn't round them. */
final class PhoneSheet
{
    /** @param list<string> $heads @param iterable<list<mixed>> $rows ints are pence, everything else is text */
    public static function download(string $name, array $heads, iterable $rows, string $format = 'xlsx')
    {
        $file = $name.'-'.now('Europe/London')->format('Y-m-d').'.'.$format;
        $head = ['Cache-Control' => 'private, no-store'];
        if ($format === 'csv') return response()->streamDownload(function () use ($heads, $rows) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, $heads, ',', '"', '');
            foreach ($rows as $r) fputcsv($f, array_map(fn ($v) => is_int($v) ? number_format($v / 100, 2, '.', '') : (preg_match('/^\s*[=+@\-]/u', (string) $v) ? "'".$v : $v), $r), ',', '"', '');
            fclose($f);
        }, $file, $head + ['Content-Type' => 'text/csv; charset=UTF-8']);
        return response()->streamDownload(function () use ($heads, $rows) {
            $book = new Spreadsheet();
            $sheet = $book->getActiveSheet();
            foreach ($heads as $x => $h) { $sheet->setCellValueExplicit([$x + 1, 1], $h, DataType::TYPE_STRING); $sheet->getColumnDimensionByColumn($x + 1)->setWidth(18); }
            $sheet->getStyle('1:1')->getFont()->setBold(true);
            $y = 1;
            foreach ($rows as $r) {
                $y++;
                foreach (array_values($r) as $x => $v) {
                    if ($v === null || $v === '') continue;
                    $sheet->setCellValueExplicit([$x + 1, $y], is_int($v) ? $v / 100 : (string) $v, is_int($v) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                    if (is_int($v)) $sheet->getStyle([$x + 1, $y])->getNumberFormat()->setFormatCode('#,##0.00');
                }
            }
            $sheet->freezePane('A2');
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, $file, $head + ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
