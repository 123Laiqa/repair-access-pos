<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer;
use ZipArchive;

class RaStockSpreadsheet
{
    public const HEADERS = ['sku', 'quantity', 'imei', 'source_date', 'product_name'];
    public const LIMIT = 500;
    private const WIDTH = 24;

    public static function reject(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }

    public function read(UploadedFile $file, int $maxCellBytes = 512): array
    {
        $format = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();
        if (!in_array($format, ['csv', 'xls', 'xlsx'], true) || !$path) {
            self::reject('Choose a CSV, XLS or XLSX file.');
        }
        if ($format === 'csv') {
            $stream = fopen($path, 'rb');
            $rows = [];
            try {
                // A UTF-8 BOM before the opening quote stops fgetcsv recognising the quoted field.
                if (fread($stream, 3) !== "\xEF\xBB\xBF") {
                    rewind($stream);
                }
                while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                    if (count($rows) > self::LIMIT || count($row) > self::WIDTH) {
                        self::reject('Upload up to 500 rows and 24 columns per file.');
                    }
                    $rows[] = array_map(function ($v) {
                        $v = (string) $v;
                        if (!mb_check_encoding($v, 'UTF-8') || str_contains($v, "\0")) {
                            self::reject('Save CSV files as UTF-8 text, with commas between columns.');
                        }
                        // Undo the literal-text prefix used in our own spreadsheet-safe CSV exports.
                        if (preg_match("/^'(?:'|[[:space:]]*[=+@\\-]|[\t\r])/u", $v)) $v = substr($v, 1);
                        return $v;
                    }, $row);
                }
            } finally {
                fclose($stream);
            }
        } else {
            if ($format === 'xlsx') $this->checkArchive($path);
            $reader = $format === 'xls' ? new Xls() : new Xlsx();
            if (!$reader->canRead($path)) self::reject('The content does not match the file extension.');
            $reader->setAllowExternalImages(false)->setReadEmptyCells(false);
            try {
                $info = $reader->listWorksheetInfo($path);
                if (count($info) !== 1) self::reject('Upload a workbook with one worksheet.');
                if ($info[0]['totalRows'] > self::LIMIT + 1 || $info[0]['totalColumns'] > self::WIDTH) {
                    self::reject('Upload up to 500 rows and 24 columns. Remove unused formatted cells if necessary.');
                }
                $book = $reader->load($path);
                try {
                    $sheet = $book->getSheet(0);
                    $rows = [];
                    for ($y = 1; $y <= $info[0]['totalRows']; $y++) {
                        $line = [];
                        for ($x = 1; $x <= $info[0]['totalColumns']; $x++) {
                            $cell = $sheet->getCell([$x,$y]);
                            if ($cell->getDataType() === DataType::TYPE_FORMULA || $cell->getDataType() === DataType::TYPE_ERROR) {
                                self::reject('Replace the formula or error in cell '.$cell->getCoordinate().' with its value.');
                            }
                            $value = $cell->getValue();
                            if (is_numeric($value) && Date::isDateTime($cell)) {
                                $value = Date::excelToDateTimeObject((float) $value)->format((float)$value == floor((float)$value) ? 'Y-m-d' : 'Y-m-d H:i:s');
                            } elseif ($cell->getDataType() === DataType::TYPE_NUMERIC && is_numeric($value)) {
                                if (abs((float)$value) >= 1e15) self::reject('Format long identifiers as text in cell '.$cell->getCoordinate().' and re-enter the original digits.');
                                $mask = $cell->getStyle()->getNumberFormat()->getFormatCode();
                                if (is_numeric($value) && preg_match('/^0{2,32}$/D', $mask)) $value = str_pad((string)$value, strlen($mask), '0', STR_PAD_LEFT);
                                elseif ((float)$value === floor((float)$value)) $value = sprintf('%.0f', $value);
                            }
                            $line[] = (string) $value;
                        }
                        $rows[] = $line;
                    }
                } finally {
                    $book->disconnectWorksheets();
                }
            } catch (ValidationException $error) {
                throw $error;
            } catch (\Throwable $error) {
                self::reject('The workbook could not be read. Save an unencrypted copy and try again.');
            }
        }
        if (count($rows) < 2) self::reject('Add at least one data row below the heading row.');
        $rows[0][0] = preg_replace('/^\x{FEFF}/u', '', $rows[0][0] ?? '');
        if (count($rows[0]) < 2 || !array_filter($rows[0], 'strlen')) self::reject('The first row must contain column headings.');
        $cells = 0;
        foreach ($rows as $i => $line) {
            if (count($line) > count($rows[0])) self::reject('Row '.($i + 1).' contains more cells than the heading row.');
            foreach ($line as $value) {
                if (strlen($value) > $maxCellBytes) self::reject('A cell in row '.($i + 1).' exceeds '.$maxCellBytes.' bytes.');
                $cells += strlen($value) + 4;
            }
        }
        if ($cells > 300000) self::reject('The file contains too much text. Split it into smaller files.');
        return $rows;
    }

    private function checkArchive(string $path): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) self::reject('This is not a readable XLSX workbook.');
        try {
            if ($zip->numFiles > 250) self::reject('Export a simple workbook without embedded media.');
            $size = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $size += $entry['size'];
                if ($size > 12 * 1024 * 1024) self::reject('The expanded workbook is too large. Split the worksheet.');
            }
        } finally {
            $zip->close();
        }
    }

    public function streamCsv(string $name, callable $produceRows)
    {
        return response()->streamDownload(function () use ($produceRows) {
            $out = fopen('php://output','wb');
            try {
                fwrite($out, "\xEF\xBB\xBF");
                $produceRows(function ($row) use ($out) {
                    $line = array_map(function ($v) {
                        $v = (string)$v;
                        return preg_match("/^(?:'|[[:space:]]*[=+@\\-]|[\t\r])/u", $v) ? "'".$v : $v;
                    }, $row);
                    fputcsv($out,$line,',','"','');
                });
            } finally {
                fclose($out);
            }
        },$name.'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }

    public function download(string $format, string $name, array $rows, string $sheetTitle = 'Branch stock')
    {
        $types = ['csv' => 'text/csv; charset=UTF-8', 'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        abort_unless(isset($types[$format]), 404);
        if ($format === 'csv') {
            return $this->streamCsv($name,function ($write) use ($rows) { foreach ($rows as $row) $write($row); });
        }
        return response()->streamDownload(function () use ($format, $rows, $sheetTitle) {
            $book = new Spreadsheet();
            try {
                $sheet = $book->getActiveSheet()->setTitle($sheetTitle);
                foreach ($rows as $y => $line) {
                    foreach ($line as $x => $v) {
                        $sheet->setCellValueExplicit([$x + 1,$y + 1], (string)$v, DataType::TYPE_STRING);
                    }
                }
                if (count($rows) === 1) {
                    foreach ($rows[0] as $offset => $header) {
                        if (in_array($header, ['sku','imei','serial','serials'], true)) {
                            $col = Coordinate::stringFromColumnIndex($offset + 1);
                            $sheet->getStyle($col.'2:'.$col.(self::LIMIT + 1))->getNumberFormat()->setFormatCode('@');
                        }
                    }
                }
                if (count($rows) === 1 && ($rows[0][0] ?? null) === 'reference') {
                    $sheet->getStyle('A2:A'.(self::LIMIT + 1))->getNumberFormat()->setFormatCode('@');
                }
                $sheet->freezePane('A2');
                foreach (['A'=>25,'B'=>16,'C'=>26,'D'=>18,'E'=>42] as $col=>$width) $sheet->getColumnDimension($col)->setWidth($width);
                $writer = $format === 'xls' ? new Writer\Xls($book) : new Writer\Xlsx($book);
                $writer->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, $name.'.'.$format, ['Content-Type'=>$types[$format], 'Cache-Control'=>'private, no-store']);
    }
}
