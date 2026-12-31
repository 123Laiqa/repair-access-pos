<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\{IReadFilter, Xls, Xlsx};
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use ZipArchive;

/**
 * Reads any price list, stock list or supplier's file: every visible sheet, title rows and all. RaStockSpreadsheet stays strict, for our own templates.
 * Nothing in a file is run: a formula gives the value it showed when the file was saved.
 */
final class RaAnySheet
{
    /** @return list<array{name: string, lines: list<array{0: int, 1: list<string>}>}> the rows with something in them, by their number in the file */
    public static function read(UploadedFile $file): array
    {
        $format = strtolower($file->getClientOriginalExtension()); $path = (string) $file->getRealPath();
        if (!in_array($format, ['csv', 'xls', 'xlsx'], true) || $path === '') self::no('Choose an Excel or CSV file.');
        $sheets = $format === 'csv' ? [['name' => 'Sheet 1', 'lines' => self::csv($path)]] : self::book($path, $format);
        $sheets = array_values(array_filter($sheets, fn ($s) => $s['lines']));
        if (!$sheets) self::no('There is nothing in this file.');
        if (array_sum(array_map(fn ($s) => count($s['lines']), $sheets)) > self::most() + 20 * count($sheets)) self::tooLong();
        return $sheets;
    }

    private static function no(string $why): never
    {
        throw ValidationException::withMessages(['file' => $why]);
    }

    private static function most(): int
    {
        return (int) config('ra_agent_files.rows');
    }

    private static function tooLong(): never
    {
        self::no('It has more than '.number_format(self::most()).' rows. Split it into smaller files and add them one at a time.');
    }

    /** One row, or null when it is blank. */
    private static function line(int $n, array $cells): ?array
    {
        $cells = array_map(fn ($v) => trim(preg_replace('/[^\S\n]+/u', ' ', preg_replace('/[^\P{C}\n\t]/u', '', (string) $v) ?? '') ?? ''), $cells);
        while ($cells && end($cells) === '') array_pop($cells);
        if (!$cells) return null;
        if (count($cells) > (int) config('ra_agent_files.columns')) self::no('It has more than '.config('ra_agent_files.columns').' columns. Remove the ones you don\'t need and add it again.');
        foreach ($cells as $v) if (mb_strlen($v) > 2000) self::no("Row $n has a very long cell. Shorten it and add the file again.");
        return [$n, $cells];
    }

    private static function csv(string $path): array
    {
        $text = (string) file_get_contents($path);
        // Excel's own "Unicode text" and older Windows files.
        if (str_starts_with($text, "\xFF\xFE")) $text = mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE');
        elseif (str_starts_with($text, "\xFE\xFF")) $text = mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16BE');
        elseif (str_starts_with($text, "\xEF\xBB\xBF")) $text = substr($text, 3);
        if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        if (str_contains($text, "\0")) self::no('It has characters I can\'t read. Save it again as an Excel file.');
        $top = implode("\n", array_slice(explode("\n", $text, 12), 0, 11)); $by = ',';
        foreach ([';', "\t", '|'] as $d) if (substr_count($top, $d) > substr_count($top, $by)) $by = $d;
        $in = fopen('php://temp', 'w+b'); fwrite($in, $text); rewind($in);
        $out = [];
        try {
            for ($n = 1; ($row = fgetcsv($in, 0, $by, '"', '')) !== false; $n++) {
                // Our own CSV files put ' in front of words a spreadsheet could take for a formula.
                if ($l = self::line($n, array_map(fn ($v) => preg_match("/^'[\\s]*[=+@\\-']/", (string) $v) ? substr((string) $v, 1) : $v, $row))) $out[] = $l;
                if (count($out) > self::most() + 20) self::tooLong();
            }
        } finally {
            fclose($in);
        }
        return $out;
    }

    private static function book(string $path, string $format): array
    {
        if ($format === 'xlsx') self::archive($path);
        $reader = $format === 'xls' ? new Xls() : new Xlsx();
        if (!$reader->canRead($path)) self::no('What is inside does not match its name. Save it again as an Excel file.');
        $reader->setAllowExternalImages(false)->setReadEmptyCells(false);
        try {
            $names = [];
            foreach ($reader->listWorksheetInfo($path) as $i) if (($i['sheetState'] ?? 'visible') === Worksheet::SHEETSTATE_VISIBLE) $names[] = $i['worksheetName'];
            if (count($names) > (int) config('ra_agent_files.sheets')) self::no('It has more than '.config('ra_agent_files.sheets').' sheets. Add the ones you need in smaller files.');
            $most = self::most() * 2;
            // A sheet can say it has a million rows when only its colours go that far.
            $reader->setLoadSheetsOnly($names)->setReadFilter(new class($most, (int) config('ra_agent_files.columns') + 1) implements IReadFilter {
                public function __construct(private int $rows, private int $cols) {}
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool { return $row <= $this->rows && \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($columnAddress) <= $this->cols; }
            });
            $book = $reader->load($path);
            try {
                $out = [];
                foreach ($book->getAllSheets() as $ws) {
                    $lines = []; $wide = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($ws->getHighestDataColumn());
                    for ($y = 1, $end = $ws->getHighestDataRow(); $y <= $end; $y++) {
                        $row = [];
                        for ($x = 1; $x <= $wide; $x++) $row[] = $ws->cellExists([$x, $y]) ? self::value($ws->getCell([$x, $y])) : '';
                        if ($l = self::line($y, $row)) $lines[] = $l;
                    }
                    if ($end >= $most) self::tooLong();
                    $out[] = ['name' => mb_substr($ws->getTitle(), 0, 60), 'lines' => $lines];
                }
                return $out;
            } finally {
                $book->disconnectWorksheets();
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            self::no('It could not be opened. Save a copy without a password and add that.');
        }
    }

    private static function value(\PhpOffice\PhpSpreadsheet\Cell\Cell $c): string
    {
        $v = $c->getDataType() === DataType::TYPE_FORMULA ? $c->getOldCalculatedValue() : $c->getValue();
        if (is_bool($v)) return $v ? 'Yes' : 'No';
        if (!is_numeric($v) || $c->getDataType() === DataType::TYPE_STRING) return (string) $v;
        if (Date::isDateTime($c)) return Date::excelToDateTimeObject((float) $v)->format((float) $v == floor((float) $v) ? 'Y-m-d' : 'Y-m-d H:i');
        $mask = $c->getStyle()->getNumberFormat()->getFormatCode();
        $n = is_float($v) && $v === floor($v) && abs($v) < 1e15 ? sprintf('%.0f', $v) : (is_float($v) ? rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.') : (string) $v);
        if (preg_match('/^0{2,32}$/D', $mask)) return str_pad($n, strlen($mask), '0', STR_PAD_LEFT);
        // The money sign is often only in the cell's format. Pounds need no sign; any other money must not pass for pounds.
        $sign = preg_match('/\[\$([^\-\]]+)/u', $mask, $m) ? trim($m[1]) : (preg_match('/[€$¥]|USD|EUR/u', preg_replace('/\[[^\]]*\]/', '', $mask) ?? '', $m) ? $m[0] : '');
        return $sign !== '' && !in_array($sign, ['£', 'GBP'], true) ? $sign.$n : $n;
    }

    private static function archive(string $path): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) self::no('It could not be opened as an Excel file. Save it again and add it once more.');
        try {
            if ($zip->numFiles > 400) self::no('It has too many pictures in it. Save a copy with only the list.');
            for ($size = $i = 0; $i < $zip->numFiles; $i++) if (($size += $zip->statIndex($i)['size']) > 40 * 1024 * 1024) self::no('It is too large once opened. Split it into smaller files.');
        } finally {
            $zip->close();
        }
    }
}
