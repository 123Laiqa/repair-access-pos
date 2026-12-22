<?php

namespace App\Services\Switching;

use App\Services\RaCustomerRecords;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use ZipArchive;

/**
 * Moves customers and repair tickets over from another repair POS.
 *
 * The owner uploads the other system's export, checks how its columns line up with ours,
 * reviews a preview, and confirms. Rows already brought over are remembered in
 * ra_switch_links, so running the same file again adds nothing twice.
 */
final class RaSwitchImport
{
    /** The 20 systems in the 15 Dec competitor comparison, plus a plain spreadsheet. */
    public const SYSTEMS = [
        'repairdesk' => 'RepairDesk',
        'repairshopr' => 'RepairShopr',
        'orderry' => 'Orderry',
        'repairq' => 'RepairQ',
        'managerepairs' => 'Manage Repairs',
        'repairflow' => 'RepairFlow',
        'nox' => 'Nox',
        'fixory' => 'Fixory',
        'mobilepos' => 'Mobile POS',
        'slickcell' => 'SlickCell',
        'cellsmart' => 'CellSmart POS',
        'cellstore' => 'CellStore',
        'repairsbook' => 'RepairsBook',
        'repairkeeper' => 'RepairKeeper',
        'eposnow' => 'Epos Now',
        'square' => 'Square for Retail',
        'shopify' => 'Shopify POS',
        'lightspeed' => 'Lightspeed',
        'sumup' => 'SumUp',
        'zettle' => 'PayPal POS (Zettle)',
        'other' => 'Another system or spreadsheet',
    ];

    public const KINDS = [
        'customers' => 'Customers', 'tickets' => 'Repair tickets',
        'products' => 'Products and stock', 'invoices' => 'Past invoices and sales',
    ];

    /** Kinds whose rows land in one branch. */
    public const BRANCH_KINDS = ['tickets', 'products'];

    /** Link kind stored in ra_switch_links for each file kind. */
    private const LINK = ['customers' => 'customer', 'tickets' => 'ticket', 'products' => 'product', 'invoices' => 'invoice'];

    public const STATES = [
        'pending' => 'Booked in', 'diagnosing' => 'Diagnosing', 'waiting_approval' => 'Waiting for approval',
        'waiting_parts' => 'Waiting for parts', 'in_progress' => 'In progress', 'ready' => 'Ready to collect',
        'completed' => 'Completed', 'collected' => 'Collected', 'cancelled' => 'Cancelled',
    ];

    /** Our fields for each kind, with the column headings other systems commonly use for them. */
    public const FIELDS = [
        'customers' => [
            'source_id' => ['Customer ID or code', ['customer id', 'customer_id', 'id', 'code', 'customer code', 'client id', 'customer number', 'customer no', 'reference id', 'square customer id', 'customer reference', 'account number', 'customer ref']],
            'name' => ['Full name', ['name', 'full name', 'fullname', 'customer name', 'customer', 'client name', 'client']],
            'first_name' => ['First name', ['first name', 'firstname', 'first_name', 'forename', 'given name']],
            'last_name' => ['Last name', ['last name', 'lastname', 'last_name', 'surname', 'family name']],
            'company' => ['Company', ['business name', 'company', 'company name', 'organization', 'organisation', 'business']],
            'email' => ['Email', ['email', 'email address', 'e-mail', 'customer email']],
            'mobile' => ['Mobile', ['mobile', 'mobile phone', 'mobile number', 'cell', 'cell phone']],
            'phone' => ['Phone', ['phone', 'telephone', 'phone number', 'tel', 'landline', 'contact number', 'default address phone']],
            'address' => ['Address', ['address', 'address 1', 'address1', 'address line 1', 'street', 'street address', 'default address address1']],
            'city' => ['Town or city', ['city', 'town', 'locality', 'default address city']],
            'postcode' => ['Postcode', ['post code', 'postcode', 'zip', 'zip code', 'postal code', 'default address zip']],
            'notes' => ['Notes', ['notes', 'note', 'comments']],
        ],
        'tickets' => [
            'source_id' => ['Ticket number', ['ticket id', 'ticket number', 'ticket no', 'ticket #', 'ticket', 'order id', 'order number', 'order no', 'job id', 'job number', 'job no', 'repair id', 'repair number', 'work order', 'work order number', 'number', 'id']],
            'customer_source_id' => ['Customer ID or code', ['customer id', 'customer_id', 'customer code', 'client id', 'customer number']],
            'customer_name' => ['Customer name', ['customer', 'customer name', 'client', 'client name', 'name']],
            'customer_email' => ['Customer email', ['email', 'customer email', 'client email']],
            'customer_phone' => ['Customer phone', ['mobile', 'phone', 'customer phone', 'customer mobile', 'client phone', 'telephone']],
            'device' => ['Device', ['devices', 'device', 'device name', 'item', 'asset']],
            'brand' => ['Brand', ['brand', 'manufacturer', 'make', 'device brand']],
            'model' => ['Model', ['model', 'device model']],
            'imei' => ['IMEI or serial', ['imei/ serial', 'imei/serial', 'imei / serial', 'imei', 'serial', 'serial number', 'imei or serial']],
            'fault' => ['Fault or work', ['tasks', 'fault', 'problem', 'issue', 'problem type', 'subject', 'description', 'malfunction', 'reported fault']],
            'status' => ['Status', ['status', 'ticket status', 'order status', 'state']],
            'created' => ['Date booked in', ['created time', 'created', 'created at', 'created on', 'date created', 'creation date', 'date', 'opened']],
            'due' => ['Due date', ['due on', 'due date', 'due', 'deadline']],
            'total' => ['Total price', ['total', 'grand total', 'order total', 'total price', 'price', 'amount']],
            'notes' => ['Notes', ['notes', 'internal notes', 'comments', 'note']],
        ],
        'products' => [
            'source_id' => ['Item ID or SKU', ['product id', 'item id', 'system id', 'variant id', 'token', 'sku', 'variant sku', 'custom sku', 'product code', 'item code', 'code', 'id']],
            'sku' => ['SKU', ['sku', 'variant sku', 'custom sku', 'product code', 'item code', 'manufact. sku', 'manufacturer sku', 'code']],
            'name' => ['Product name', ['name', 'item name', 'product name', 'title', 'description', 'product', 'item']],
            'variant' => ['Variant', ['variant', 'variation name', 'variant name', 'option1 value', 'option value']],
            'category' => ['Category', ['category', 'categories', 'product category', 'product type', 'type', 'department', 'group']],
            'barcode' => ['Barcode', ['barcode', 'gtin', 'upc', 'ean', 'variant barcode', 'barcode number']],
            'price' => ['Selling price (including VAT)', ['price', 'sale price', 'selling price', 'retail price', 'variant price', 'sale price inc tax', 'price inc vat', 'price (inc vat)', 'unit price', 'rrp', 'default price']],
            'price_ex_vat' => ['Selling price (before VAT)', ['price ex vat', 'price excl vat', 'price (ex vat)', 'net price', 'sale price ex tax', 'price excluding vat', 'price ex tax']],
            'cost' => ['Cost price', ['cost', 'cost price', 'default cost', 'unit cost', 'default unit cost', 'cost per item', 'supplier price', 'buy price', 'purchase price', 'average cost']],
            'vat' => ['VAT rate', ['vat', 'vat rate', 'tax', 'tax rate', 'tax rate (%)', 'sales tax', 'tax class']],
            'quantity' => ['Quantity in stock', ['quantity', 'qty', 'stock', 'in stock', 'current stock', 'stock level', 'on hand', 'quantity on hand', 'current quantity', 'variant inventory qty', 'inventory', 'available', 'stock qty', 'qoh']],
        ],
        'invoices' => [
            'source_id' => ['Invoice or receipt number', ['invoice number', 'invoice no', 'invoice #', 'invoice id', 'invoice', 'receipt number', 'receipt no', 'receipt id', 'sale id', 'sale number', 'transaction id', 'order number', 'order no', 'order id', 'order', 'number', 'id']],
            'customer_source_id' => ['Customer ID or code', ['customer id', 'customer_id', 'customer code', 'client id', 'customer number']],
            'customer_name' => ['Customer name', ['customer', 'customer name', 'client', 'client name', 'billing name', 'bill to']],
            'customer_email' => ['Customer email', ['email', 'customer email', 'client email']],
            'customer_phone' => ['Customer phone', ['phone', 'mobile', 'customer phone', 'billing phone', 'telephone']],
            'date' => ['Date', ['date', 'invoice date', 'created', 'created at', 'date created', 'sale date', 'transaction date', 'order date', 'paid at', 'time']],
            'total' => ['Total (including VAT)', ['total', 'grand total', 'invoice total', 'total amount', 'amount', 'total inc vat', 'gross sales']],
            'paid' => ['Amount paid', ['paid', 'amount paid', 'paid amount', 'total paid']],
            'payment_status' => ['Payment status', ['status', 'payment status', 'financial status', 'invoice status']],
            'item' => ['Item', ['item', 'items', 'lineitem name', 'line item', 'product', 'product name', 'description', 'item name']],
            'item_qty' => ['Item quantity', ['quantity', 'qty', 'lineitem quantity', 'item quantity']],
            'item_price' => ['Item price', ['line total', 'lineitem price', 'item price', 'unit price', 'line amount', 'price']],
            'notes' => ['Notes', ['notes', 'note', 'comments']],
        ],
    ];

    /** Headings that begin with these words also count, for exports that add a location name (Square's "Current Quantity High Street"). */
    private const PREFIXES = ['products' => ['quantity' => ['current quantity ', 'new quantity ', 'quantity ', 'stock ', 'in stock ']]];

    /** Columns never copied in, even into the holding area: ID documents, payment details and device unlock codes. */
    private const SENSITIVE = '/licen[cs]e|passport|national insurance|\bni number|social security|\bssn\b|card number|card no|\bcvv|\bcvc|security code|expiry|\biban\b|sort code|account number|bank account|password|passcode|pass code|\bpin\b|unlock|pattern lock|lock pattern/i';

    private const APPLE = ['iphone', 'ipad', 'ipod', 'macbook', 'imac', 'apple watch', 'airpods', 'mac mini', 'mac pro'];
    private const BRANDS = [
        'apple' => 'Apple', 'samsung' => 'Samsung', 'google' => 'Google', 'huawei' => 'Huawei', 'oneplus' => 'OnePlus', 'xiaomi' => 'Xiaomi',
        'motorola' => 'Motorola', 'sony' => 'Sony', 'nokia' => 'Nokia', 'oppo' => 'Oppo', 'lg' => 'LG', 'honor' => 'Honor', 'vivo' => 'Vivo',
        'realme' => 'Realme', 'nothing' => 'Nothing', 'microsoft' => 'Microsoft', 'lenovo' => 'Lenovo', 'asus' => 'Asus', 'hp' => 'HP',
        'dell' => 'Dell', 'acer' => 'Acer', 'nintendo' => 'Nintendo', 'playstation' => 'Sony', 'xbox' => 'Microsoft', 'galaxy' => 'Samsung',
        'pixel' => 'Google', 'redmi' => 'Xiaomi', 'surface' => 'Microsoft', 'tcl' => 'TCL', 'alcatel' => 'Alcatel', 'zte' => 'ZTE',
    ];

    private const DATE_FORMATS = [
        'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i:sP', 'Y-m-d',
        'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y g:i A', 'd/m/Y g:i a', 'd/m/Y', 'd/m/y H:i', 'd/m/y',
        'd-m-Y H:i:s', 'd-m-Y H:i', 'd-m-Y', 'd.m.Y H:i:s', 'd.m.Y H:i', 'd.m.Y',
        'j M Y H:i', 'j M Y g:i A', 'j M Y, g:i A', 'j M Y', 'd M Y H:i', 'd M Y',
        'M j, Y g:i A', 'M j, Y H:i', 'M j, Y', 'j F Y', 'F j, Y',
    ];

    public function __construct(private RaCustomerRecords $records) {}

    // ---------------------------------------------------------------- reading the upload

    /** @return array{headings: array<int,string>, rows: array<int,array<int,string>>, dropped: array<int,string>} */
    public function read(UploadedFile $file): array
    {
        $format = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();
        if (!in_array($format, ['csv', 'xls', 'xlsx'], true) || !$path) $this->reject('Choose a CSV, XLS or XLSX file exported from your old system.');
        return $this->shape($format === 'csv' ? $this->readCsv($path) : $this->readWorkbook($path, $format));
    }

    /** Heading row first. Columns that may hold passwords, card or bank details are left out. */
    public function shape(array $rows): array
    {
        $rows = array_values(array_filter($rows, fn ($line) => array_filter($line, fn ($v) => trim($v) !== '') !== []));
        if (count($rows) < 2) $this->reject('The file needs a heading row and at least one row of data.');
        $headings = array_map(fn ($h) => trim(preg_replace('/^\x{FEFF}/u', '', (string) $h)), $rows[0]);
        if (count(array_filter($headings, 'strlen')) < 2) $this->reject('The first row must hold the column headings.');
        if (count($rows) - 1 > config('ra_switch_import.max_rows')) $this->reject('Upload up to '.number_format(config('ra_switch_import.max_rows')).' rows per file. Split larger exports into several files.');

        $keep = []; $dropped = [];
        foreach ($headings as $i => $heading) {
            if ($heading !== '' && preg_match(self::SENSITIVE, $heading)) $dropped[] = $heading;
            else $keep[] = $i;
        }
        $data = [];
        foreach (array_slice($rows, 1) as $line) {
            $data[] = array_map(fn ($i) => (string) ($line[$i] ?? ''), $keep);
        }
        return ['headings' => array_map(fn ($i) => $headings[$i], $keep), 'rows' => $data, 'dropped' => $dropped];
    }

    private function readCsv(string $path): array
    {
        $stream = fopen($path, 'rb');
        $rows = [];
        try {
            if (fread($stream, 3) !== "\xEF\xBB\xBF") rewind($stream);
            $first = fgets($stream);
            if ($first === false) $this->reject('The file is empty.');
            $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            rewind($stream);
            if (fread($stream, 3) !== "\xEF\xBB\xBF") rewind($stream);
            while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
                $this->guardShape(count($rows), count($row));
                $rows[] = array_map(function ($v) {
                    $v = (string) $v;
                    if (!mb_check_encoding($v, 'UTF-8')) $v = mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
                    if (str_contains($v, "\0")) $this->reject('The file has unreadable characters. Export it again as a CSV file.');
                    return $this->cell($v);
                }, $row);
            }
        } finally {
            fclose($stream);
        }
        return $rows;
    }

    private function readWorkbook(string $path, string $format): array
    {
        if ($format === 'xlsx') {
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) $this->reject('This is not a readable XLSX workbook.');
            try {
                if ($zip->numFiles > 250) $this->reject('Export a simple workbook without pictures.');
                $size = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $size += $zip->statIndex($i)['size'];
                    if ($size > 40 * 1024 * 1024) $this->reject('The workbook is too large once opened. Split it into smaller files.');
                }
            } finally {
                $zip->close();
            }
        }
        $reader = $format === 'xls' ? new Xls() : new Xlsx();
        if (!$reader->canRead($path)) $this->reject('The content does not match the file extension.');
        $reader->setReadEmptyCells(false);
        try {
            $info = $reader->listWorksheetInfo($path);
            $sheet = $info[0] ?? null;
            if (!$sheet) $this->reject('The workbook has no worksheet.');
            $this->guardShape($sheet['totalRows'] - 1, $sheet['totalColumns']);
            $reader->setLoadSheetsOnly([$sheet['worksheetName']]);
            $book = $reader->load($path);
            try {
                $ws = $book->getSheet(0);
                $rows = [];
                for ($y = 1; $y <= $sheet['totalRows']; $y++) {
                    $line = [];
                    for ($x = 1; $x <= $sheet['totalColumns']; $x++) {
                        $cell = $ws->getCell([$x, $y]);
                        $value = $cell->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell->getValue();
                        if (is_numeric($value) && Date::isDateTime($cell)) {
                            $value = Date::excelToDateTimeObject((float) $value)->format((float) $value == floor((float) $value) ? 'Y-m-d' : 'Y-m-d H:i:s');
                        } elseif (is_float($value) && $value === floor($value) && abs($value) < 1e15) {
                            $value = sprintf('%.0f', $value);
                        }
                        $line[] = $this->cell((string) $value);
                    }
                    $rows[] = $line;
                }
            } finally {
                $book->disconnectWorksheets();
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            $this->reject('The workbook could not be read. Save an unprotected copy, or export as CSV, and try again.');
        }
        return $rows;
    }

    private function guardShape(int $rowCount, int $width): void
    {
        if ($rowCount > config('ra_switch_import.max_rows')) $this->reject('Upload up to '.number_format(config('ra_switch_import.max_rows')).' rows per file. Split larger exports into several files.');
        if ($width > config('ra_switch_import.max_columns')) $this->reject('The file has more than '.config('ra_switch_import.max_columns').' columns. Remove columns you don\'t need and try again.');
    }

    private function cell(string $v): string
    {
        if (strlen($v) > 4000) $this->reject('A cell holds more than 4,000 characters. Shorten long notes and try again.');
        return $v;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }

    // ---------------------------------------------------------------- column and status matching

    public static function normaliseHeading(string $h): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower(rtrim(trim($h), ':'), 'UTF-8')));
    }

    /** Suggests which column holds each of our fields, from the headings alone. */
    public function suggestMapping(string $kind, array $headings): array
    {
        $normal = array_map([self::class, 'normaliseHeading'], $headings);
        $used = []; $map = [];
        foreach (self::FIELDS[$kind] as $field => [, $aliases]) {
            foreach ($aliases as $alias) {
                foreach ($normal as $i => $heading) {
                    if ($heading === $alias && !isset($used[$i])) { $map[$field] = $i; $used[$i] = true; continue 3; }
                }
            }
        }
        foreach (self::PREFIXES[$kind] ?? [] as $field => $prefixes) {
            if (isset($map[$field])) continue;
            foreach ($normal as $i => $heading) {
                if (isset($used[$i])) continue;
                foreach ($prefixes as $prefix) if (str_starts_with($heading, $prefix)) { $map[$field] = $i; $used[$i] = true; continue 3; }
            }
        }
        // A full name column stands in for first and last name, not alongside them.
        if ($kind === 'customers' && isset($map['first_name']) && isset($map['name']) && $normal[$map['name']] === 'customer') unset($map['name']);
        return $map;
    }

    public function suggestState(string $status): string
    {
        $s = mb_strtolower(trim($status), 'UTF-8');
        return match (true) {
            $s === '' => 'pending',
            (bool) preg_match('/cancel|void|reject|declin|refus|not repair|unrepairable|beyond repair|no fix|abandon/', $s) => 'cancelled',
            (bool) preg_match('/collected|picked|pick up|delivered|handed|closed|resolved|paid|invoiced|returned|dispatched|shipped/', $s) => 'collected',
            (bool) preg_match('/ready|awaiting collection|awaiting pickup|waiting for pickup|repaired|fixed/', $s) => 'ready',
            (bool) preg_match('/complete|finished|done/', $s) => 'completed',
            (bool) preg_match('/part|order/', $s) => 'waiting_parts',
            (bool) preg_match('/approv|quote|estimat|awaiting customer|waiting for customer|customer reply|on hold/', $s) => 'waiting_approval',
            (bool) preg_match('/diagnos|check|assess|inspect|testing/', $s) => 'diagnosing',
            (bool) preg_match('/progress|repairing|working|bench|assigned|started/', $s) => 'in_progress',
            default => 'pending',
        };
    }

    /** Distinct statuses in a tickets file, with how many rows use each. */
    public function statuses(object $import): array
    {
        $map = $this->mapping($import);
        if ($import->kind !== 'tickets' || !isset($map['status'])) return [];
        $counts = [];
        foreach ($this->rows($import) as $line) {
            $status = trim($line[$map['status']] ?? '');
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }
        ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);
        return array_slice($counts, 0, 100, true);
    }

    public function mapping(object $import): array
    {
        $saved = $import->mapping ? json_decode($import->mapping, true) : null;
        return $saved ?? $this->suggestMapping($import->kind, json_decode($import->headings, true));
    }

    public function statusMap(object $import): array
    {
        $saved = $import->status_map ? json_decode($import->status_map, true) : [];
        $out = [];
        foreach (array_keys($this->statuses($import)) as $status) {
            $out[$status] = isset($saved[$status]) && isset(self::STATES[$saved[$status]]) ? $saved[$status] : $this->suggestState((string) $status);
        }
        return $out;
    }

    /** Fingerprint of what the preview was built from, so a confirm can't import something different. */
    public function version(object $import): string
    {
        return hash('sha256', json_encode([$import->id, $this->mapping($import), $this->statusMap($import), $import->ra_branch_id, $import->updated_at]));
    }

    private function rows(object $import): array
    {
        return json_decode($import->rows, true) ?: [];
    }

    // ---------------------------------------------------------------- planning (read-only)

    /**
     * Works out what each row would do, without writing anything.
     * @return array{rows: array, counts: array, issues: array, warnings: array}
     */
    public function plan(object $import): array
    {
        $map = $this->mapping($import);
        $statusMap = $this->statusMap($import);
        $system = $import->source_system;
        $shop = (int) $import->ra_shop_id;
        $kind = $import->kind;
        if (!isset($map['source_id'])) {
            return ['rows' => [], 'counts' => ['new' => 0, 'matched' => 0, 'already' => 0, 'problems' => count($this->rows($import))],
                'issues' => [['line' => 1, 'reason' => 'Choose the column that holds the '.self::idLabel($kind).'.']], 'warnings' => []];
        }
        if ($kind === 'products') return $this->planProducts($import, $map, $system, $shop);
        if ($kind === 'invoices') return $this->planInvoices($import, $map, $system, $shop);

        $links = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', $system)
            ->get(['kind', 'source_id', 'local_id'])->groupBy('kind')->map(fn ($g) => $g->pluck('local_id', 'source_id')->all());
        $customerLinks = $links['customer'] ?? [];
        $ticketLinks = $links['ticket'] ?? [];
        [$byEmail, $byPhone, $byName] = $this->contactIndex($shop);

        $plan = []; $issues = []; $warnings = []; $seen = []; $newCustomers = [];
        $counts = ['new' => 0, 'matched' => 0, 'already' => 0, 'problems' => 0];
        foreach ($this->rows($import) as $i => $line) {
            $lineNo = $i + 2;
            $get = fn (string $f) => isset($map[$f]) ? trim((string) ($line[$map[$f]] ?? '')) : '';
            $id = $get('source_id');
            $problem = null; $warn = [];
            if ($id === '' || mb_strlen($id) > 120) $problem = 'The '.self::idLabel($kind).' is missing or longer than 120 characters.';
            elseif (isset($seen[$id])) $problem = 'The same ID is also on row '.$seen[$id].'.';
            if ($problem) { $issues[] = ['line' => $lineNo, 'reason' => $problem]; $counts['problems']++; continue; }
            $seen[$id] = $lineNo;

            if ($kind === 'customers') {
                if (isset($customerLinks[$id])) { $plan[] = ['line' => $lineNo, 'action' => 'already', 'source_id' => $id]; $counts['already']++; continue; }
                $c = $this->customerFrom($get('name'), $get('first_name'), $get('last_name'), $get('company'), $get('email'), $get('mobile'), $get('phone'), $warn);
                if (!$c) { $issues[] = ['line' => $lineNo, 'reason' => 'This customer has no name.']; $counts['problems']++; continue; }
                $c['address'] = implode(', ', array_filter([$get('address'), $get('city'), $get('postcode')], 'strlen')) ?: null;
                $c['notes'] = $get('notes');
                $existing = $this->match($c, $byEmail, $byPhone);
                $key = $this->contactKey($c);
                if (!$existing && $key && isset($newCustomers[$key])) $existing = ['new' => $newCustomers[$key]];
                if ($existing) {
                    $plan[] = ['line' => $lineNo, 'action' => 'match', 'source_id' => $id, 'customer' => $existing, 'name' => $c['name']];
                    $counts['matched']++;
                } else {
                    if ($key) $newCustomers[$key] = $id;
                    $plan[] = ['line' => $lineNo, 'action' => 'create', 'source_id' => $id, 'customer_row' => $c];
                    $counts['new']++;
                }
            } else {
                if (isset($ticketLinks[$id])) { $plan[] = ['line' => $lineNo, 'action' => 'already', 'source_id' => $id]; $counts['already']++; continue; }
                $ticket = $this->ticketFrom($get, $statusMap, $warn, $problem);
                if ($problem) { $issues[] = ['line' => $lineNo, 'reason' => $problem]; $counts['problems']++; continue; }

                $customerId = $get('customer_source_id');
                $contact = $this->customerFrom($get('customer_name'), '', '', '', $get('customer_email'), $get('customer_phone'), '', $warn);
                $customer = null;
                if ($customerId !== '' && isset($customerLinks[$customerId])) $customer = ['existing' => (int) $customerLinks[$customerId]];
                if (!$customer && $contact) $customer = $this->match($contact, $byEmail, $byPhone);
                // Many exports give only the customer's name on a ticket: use it when exactly one customer has it and nothing contradicts.
                if (!$customer && $contact && !$contact['email'] && !$contact['phone']) {
                    $ids = array_unique($byName[$this->nameKey($contact['name'])] ?? []);
                    if (count($ids) === 1) $customer = ['existing' => $ids[0]];
                }
                if (!$customer && $contact) {
                    $key = $customerId !== '' ? 'id:'.$customerId : ($this->contactKey($contact) ?? 'name:'.mb_strtolower($contact['name']));
                    $customer = ['new_from_ticket' => $key, 'row' => $contact, 'source_customer_id' => $customerId];
                }
                if (!$customer) {
                    $issues[] = ['line' => $lineNo, 'reason' => $customerId !== ''
                        ? 'Customer '.$customerId.' hasn\'t been brought over yet. Import the customers file first, or add the customer\'s name.'
                        : 'This ticket has no customer name, email or phone.'];
                    $counts['problems']++;
                    continue;
                }
                $plan[] = ['line' => $lineNo, 'action' => 'create', 'source_id' => $id, 'ticket' => $ticket, 'customer' => $customer];
                $counts['new']++;
            }
            foreach ($warn as $w) $warnings[] = ['line' => $lineNo, 'reason' => $w];
        }
        return ['rows' => $plan, 'counts' => $counts, 'issues' => $issues, 'warnings' => $warnings];
    }

    public static function idLabel(string $kind): string
    {
        return match ($kind) {
            'tickets' => 'ticket number', 'products' => 'item ID or SKU', 'invoices' => 'invoice or receipt number', default => 'customer ID or code',
        };
    }

    // ---------------------------------------------------------------- products and stock

    private function planProducts(object $import, array $map, string $system, int $shop): array
    {
        $linked = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', $system)->where('kind', 'product')->pluck('local_id', 'source_id')->all();
        $bySku = []; $byBarcode = [];
        foreach (DB::table('ra_products')->where('ra_shop_id', $shop)->get(['id', 'sku', 'barcode']) as $p) {
            $bySku[mb_strtolower(trim((string) $p->sku))] = (int) $p->id;
            if (trim((string) $p->barcode) !== '') $byBarcode[trim((string) $p->barcode)][] = (int) $p->id;
        }
        $plan = []; $issues = []; $warnings = []; $seen = []; $skus = [];
        $counts = ['new' => 0, 'matched' => 0, 'already' => 0, 'problems' => 0];
        foreach ($this->rows($import) as $i => $line) {
            $lineNo = $i + 2;
            $get = fn (string $f) => isset($map[$f]) ? trim((string) ($line[$map[$f]] ?? '')) : '';
            $id = $get('source_id');
            $problem = null; $warn = [];
            if ($id === '' || mb_strlen($id) > 120) $problem = 'The item ID or SKU is missing or longer than 120 characters.';
            elseif (isset($seen[$id])) $problem = 'The same item ID is also on row '.$seen[$id].'.';
            if ($problem) { $issues[] = ['line' => $lineNo, 'reason' => $problem]; $counts['problems']++; continue; }
            $seen[$id] = $lineNo;
            if (isset($linked[$id])) { $plan[] = ['line' => $lineNo, 'action' => 'already', 'source_id' => $id]; $counts['already']++; continue; }

            $product = $this->productFrom($get, $warn, $problem);
            if ($problem) { $issues[] = ['line' => $lineNo, 'reason' => $problem]; $counts['problems']++; continue; }
            $skuKey = mb_strtolower($product['sku']);
            if (isset($skus[$skuKey])) { $issues[] = ['line' => $lineNo, 'reason' => 'The SKU '.$product['sku'].' is also on row '.$skus[$skuKey].'.']; $counts['problems']++; continue; }
            $skus[$skuKey] = $lineNo;

            $existing = $bySku[$skuKey] ?? null;
            if (!$existing && $product['barcode'] && count(array_unique($byBarcode[$product['barcode']] ?? [])) === 1) $existing = $byBarcode[$product['barcode']][0];
            if ($existing) {
                $plan[] = ['line' => $lineNo, 'action' => 'match', 'source_id' => $id, 'product_id' => $existing, 'name' => $product['name']];
                $counts['matched']++;
            } else {
                $plan[] = ['line' => $lineNo, 'action' => 'create', 'source_id' => $id, 'product' => $product];
                $counts['new']++;
            }
            foreach ($warn as $w) $warnings[] = ['line' => $lineNo, 'reason' => $w];
        }
        return ['rows' => $plan, 'counts' => $counts, 'issues' => $issues, 'warnings' => $warnings];
    }

    private function productFrom(callable $get, array &$warn, ?string &$problem): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', $get('name')));
        $variant = $get('variant');
        if ($variant !== '' && !in_array(mb_strtolower($variant), ['default title', 'default', 'regular'], true) && !str_contains(mb_strtolower($name), mb_strtolower($variant))) $name = trim($name.' - '.$variant);
        if ($name === '') { $problem = 'This product has no name.'; return []; }
        if (mb_strlen($name) > 180) { $name = mb_substr($name, 0, 180); $warn[] = 'The product name was shortened to 180 characters.'; }
        $sku = $get('sku') !== '' ? $get('sku') : $get('source_id');
        if (mb_strlen($sku) > 100) { $problem = 'The SKU is longer than 100 characters.'; return []; }

        $vatText = $get('vat');
        $vat = $vatText === '' ? 2000 : $this->vatBps($vatText);
        if ($vat === null) { $problem = 'The VAT rate "'.mb_substr($vatText, 0, 30).'" isn\'t one we can read. Use 20%, 5% or 0%.'; return []; }

        $gross = $get('price'); $net = $get('price_ex_vat');
        if ($gross !== '') {
            $price = $this->pence($gross);
            if ($price === null) { $problem = 'The selling price "'.mb_substr($gross, 0, 30).'" isn\'t an amount we can read.'; return []; }
        } elseif ($net !== '') {
            $netPence = $this->pence($net);
            if ($netPence === null) { $problem = 'The selling price "'.mb_substr($net, 0, 30).'" isn\'t an amount we can read.'; return []; }
            $price = intdiv($netPence * (10000 + $vat) + 5000, 10000);
            $warn[] = 'The price before VAT was turned into a till price of £'.number_format($price / 100, 2).' including VAT.';
        } else {
            $problem = 'This product has no selling price.'; return [];
        }
        $costText = $get('cost');
        $cost = $costText === '' ? 0 : $this->pence($costText);
        if ($cost === null) { $warn[] = 'The cost price "'.mb_substr($costText, 0, 30).'" couldn\'t be read, so it was left at £0.00.'; $cost = 0; }

        $qtyText = str_replace(',', '', $get('quantity'));
        $qty = 0;
        if ($qtyText !== '') {
            if (!preg_match('/^-?\d{1,7}(\.0+)?$/D', $qtyText)) { $problem = 'The quantity "'.mb_substr($qtyText, 0, 20).'" isn\'t a whole number.'; return []; }
            $qty = (int) $qtyText;
            if ($qty < 0) { $warn[] = 'The stock was below zero in the old system, so it starts at 0 here.'; $qty = 0; }
        }
        $barcode = $get('barcode');
        if (mb_strlen($barcode) > 120) { $warn[] = 'The barcode was longer than 120 characters, so it was left out.'; $barcode = ''; }
        $category = $get('category');
        if (str_contains($category, '>')) $category = trim((string) last(explode('>', $category)));
        return ['sku' => $sku, 'name' => $name, 'category' => $category !== '' ? mb_substr($category, 0, 100) : null,
            'barcode' => $barcode !== '' ? $barcode : null, 'price_pence' => $price, 'cost_pence' => $cost, 'vat_bps' => $vat, 'quantity' => $qty];
    }

    public function vatBps(string $value): ?int
    {
        $v = mb_strtolower(trim($value));
        if (in_array($v, ['standard', 'standard rate', 'vat', 'vat 20%', 's', 'yes', 'taxable', 'true'], true)) return 2000;
        if (in_array($v, ['reduced', 'reduced rate', 'r'], true)) return 500;
        if (in_array($v, ['zero', 'zero rate', 'zero rated', 'exempt', 'no vat', 'none', 'no', 'z', 'e', 'false', 'non-taxable', 'not taxable'], true)) return 0;
        $v = str_replace(['%', 'vat', ' '], '', $v);
        if (!is_numeric($v)) return null;
        $n = (float) $v;
        if ($n > 0 && $n < 1) $n *= 100;
        $bps = (int) round($n * 100);
        return in_array($bps, [0, 500, 2000], true) ? $bps : null;
    }

    // ---------------------------------------------------------------- past invoices

    private function planInvoices(object $import, array $map, string $system, int $shop): array
    {
        $links = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', $system)->whereIn('kind', ['customer', 'invoice'])
            ->get(['kind', 'source_id', 'local_id'])->groupBy('kind')->map(fn ($g) => $g->pluck('local_id', 'source_id')->all());
        $customerLinks = $links['customer'] ?? [];
        $invoiceLinks = $links['invoice'] ?? [];
        [$byEmail, $byPhone, $byName] = $this->contactIndex($shop);

        // Exports such as Shopify's give one row per item, repeating the order number: join those rows into one invoice.
        $groups = []; $issues = []; $counts = ['new' => 0, 'matched' => 0, 'already' => 0, 'problems' => 0];
        foreach ($this->rows($import) as $i => $line) {
            $get = fn (string $f) => isset($map[$f]) ? trim((string) ($line[$map[$f]] ?? '')) : '';
            $id = $get('source_id');
            if ($id === '' || mb_strlen($id) > 120) { $issues[] = ['line' => $i + 2, 'reason' => 'The invoice or receipt number is missing or longer than 120 characters.']; $counts['problems']++; continue; }
            $row = [];
            foreach (array_keys(self::FIELDS['invoices']) as $f) $row[$f] = $get($f);
            $groups[$id][] = ['line' => $i + 2] + $row;
        }

        $plan = []; $warnings = []; $newCustomers = [];
        foreach ($groups as $id => $rows) {
            $lineNo = $rows[0]['line'];
            $id = (string) $id;
            if (isset($invoiceLinks[$id])) { $plan[] = ['line' => $lineNo, 'action' => 'already', 'source_id' => $id]; $counts['already']++; continue; }
            $first = fn (string $f) => collect($rows)->pluck($f)->first(fn ($v) => $v !== '') ?? '';
            $warn = []; $problem = null;

            $dateText = $first('date');
            $issuedAt = $dateText === '' ? null : $this->date($dateText);
            if ($dateText !== '' && !$issuedAt) $problem = 'The date "'.mb_substr($dateText, 0, 40).'" isn\'t a date we can read. Use day/month/year.';
            elseif ($issuedAt && $issuedAt->greaterThan(now()->addDay())) $problem = 'The invoice date is in the future.';

            $items = []; $itemsTotal = 0; $itemsReadable = true;
            foreach ($rows as $r) {
                if ($r['item'] === '') continue;
                $qty = $r['item_qty'] !== '' && preg_match('/^\d{1,6}$/D', $r['item_qty']) ? (int) $r['item_qty'] : 1;
                $amount = $r['item_price'] === '' ? null : $this->pence($r['item_price'], true);
                if ($r['item_price'] !== '' && $amount === null) $itemsReadable = false;
                $items[] = ['name' => mb_substr($r['item'], 0, 180), 'quantity' => $qty, 'pence' => $amount];
                if ($amount !== null) $itemsTotal += $amount;
            }
            $totalText = $first('total');
            if ($totalText !== '') {
                $total = $this->pence($totalText, true);
                if ($total === null && !$problem) $problem = 'The total "'.mb_substr($totalText, 0, 30).'" isn\'t an amount we can read.';
            } elseif ($items && $itemsReadable) {
                $total = $itemsTotal;
                $warn[] = 'There was no total, so the item prices were added up.';
            } else {
                $total = null;
                if (!$problem) $problem = 'This invoice has no total.';
            }
            $paidText = $first('paid');
            $paid = $paidText === '' ? null : $this->pence($paidText, true);
            if ($paidText !== '' && $paid === null) $warn[] = 'The amount paid couldn\'t be read, so it was left out.';
            if ($problem) { $issues[] = ['line' => $lineNo, 'reason' => $problem]; $counts['problems']++; continue; }

            $customerId = $first('customer_source_id');
            $contact = $this->customerFrom($first('customer_name'), '', '', '', $first('customer_email'), $first('customer_phone'), '', $warn);
            $customer = null;
            if ($customerId !== '' && isset($customerLinks[$customerId])) $customer = ['existing' => (int) $customerLinks[$customerId]];
            if (!$customer && $contact) $customer = $this->match($contact, $byEmail, $byPhone);
            if (!$customer && $contact && !$contact['email'] && !$contact['phone']) {
                $ids = array_unique($byName[$this->nameKey($contact['name'])] ?? []);
                if (count($ids) === 1) $customer = ['existing' => $ids[0]];
            }
            if (!$customer && $contact) {
                $key = $customerId !== '' ? 'id:'.$customerId : ($this->contactKey($contact) ?? 'name:'.mb_strtolower($contact['name']));
                $customer = ['new_from_invoice' => $key, 'row' => $contact, 'source_customer_id' => $customerId];
                $newCustomers[$key] = true;
            }
            if (!$customer && $customerId !== '') {
                $issues[] = ['line' => $lineNo, 'reason' => 'Customer '.$customerId.' hasn\'t been brought over yet. Import the customers file first, or add the customer\'s name.'];
                $counts['problems']++;
                continue;
            }
            $plan[] = ['line' => $lineNo, 'action' => 'create', 'source_id' => $id, 'customer' => $customer, 'invoice' => [
                'issued_at' => $issuedAt?->utc()->format('Y-m-d H:i:s'), 'total_pence' => $total, 'paid_pence' => $paid,
                'status' => mb_substr($first('payment_status'), 0, 60) ?: null, 'items' => $items,
                'notes' => mb_substr(implode("\n", array_unique(array_filter(array_column($rows, 'notes'), 'strlen'))), 0, 3000) ?: null,
                'rows' => count($rows),
            ]];
            $counts['new']++;
            foreach ($warn as $w) $warnings[] = ['line' => $lineNo, 'reason' => $w];
        }
        return ['rows' => $plan, 'counts' => $counts, 'issues' => $issues, 'warnings' => $warnings];
    }

    private function customerFrom(string $name, string $first, string $last, string $company, string $email, string $mobile, string $phone, array &$warn): ?array
    {
        $name = $name !== '' ? $name : trim($first.' '.$last);
        if ($name === '') $name = $company;
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if ($name === '' && $email === '' && $mobile === '' && $phone === '') return null;
        if ($name === '') $name = $email !== '' ? $email : ($mobile !== '' ? $mobile : $phone);
        if (mb_strlen($name) > 160) { $name = mb_substr($name, 0, 160); $warn[] = 'The name was longer than 160 characters and was shortened.'; }
        $extra = [];
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190)) {
            $warn[] = 'The email address "'.mb_substr($email, 0, 60).'" isn\'t valid, so it goes in the notes instead.';
            $extra[] = 'Email in old system: '.$email;
            $email = '';
        }
        $main = $mobile !== '' ? $mobile : $phone;
        if ($mobile !== '' && $phone !== '' && $this->records->normalizeContact('phone', $mobile) !== $this->records->normalizeContact('phone', $phone)) $extra[] = 'Other phone: '.$phone;
        if (mb_strlen($main) > 40) { $extra[] = 'Phone in old system: '.$main; $main = ''; $warn[] = 'The phone number was too long, so it goes in the notes instead.'; }
        if ($company !== '' && $company !== $name) $extra[] = 'Company: '.$company;
        return ['name' => $name, 'email' => $email !== '' ? mb_strtolower($email) : null, 'phone' => $main !== '' ? $main : null, 'extra' => $extra];
    }

    private function contactIndex(int $shop): array
    {
        $email = []; $phone = []; $name = [];
        $q = DB::table('ra_customers')->where('ra_shop_id', $shop);
        if (\Illuminate\Support\Facades\Schema::hasColumn('ra_customers', 'merged_into_id')) $q->whereNull('merged_into_id');
        foreach ($q->get(['id', 'name', 'email', 'phone']) as $c) {
            if ($e = $this->records->normalizeContact('email', $c->email)) $email[$e][] = (int) $c->id;
            if ($p = $this->records->normalizeContact('phone', $c->phone)) $phone[$p][] = (int) $c->id;
            $name[$this->nameKey((string) $c->name)][] = (int) $c->id;
        }
        return [$email, $phone, $name];
    }

    /** An existing customer with the same email, or failing that the same phone, when exactly one has it. */
    private function match(array $c, array $byEmail, array $byPhone): ?array
    {
        foreach ([[$byEmail, 'email'], [$byPhone, 'phone']] as [$index, $field]) {
            $key = $this->records->normalizeContact($field, $c[$field]);
            if ($key && isset($index[$key]) && count(array_unique($index[$key])) === 1) return ['existing' => $index[$key][0]];
        }
        return null;
    }

    private function nameKey(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)), 'UTF-8');
    }

    private function contactKey(array $c): ?string
    {
        if ($e = $this->records->normalizeContact('email', $c['email'])) return 'email:'.$e;
        if ($p = $this->records->normalizeContact('phone', $c['phone'])) return 'phone:'.$p;
        return null;
    }

    private function ticketFrom(callable $get, array $statusMap, array &$warn, ?string &$problem): array
    {
        [$brand, $model] = $this->device($get('brand'), $get('model'), $get('device'));
        if ($model === '') { $problem = 'The ticket has no device.'; return []; }
        if (mb_strlen($model) > 130) { $model = mb_substr($model, 0, 130); $warn[] = 'The device name was shortened to 130 characters.'; }
        $created = $get('created');
        $createdAt = $created === '' ? null : $this->date($created);
        if ($created !== '' && !$createdAt) { $problem = 'The booking date "'.mb_substr($created, 0, 40).'" isn\'t a date we can read. Use day/month/year.'; return []; }
        if ($createdAt && $createdAt->greaterThan(now()->addDay())) { $problem = 'The booking date is in the future.'; return []; }
        $due = $get('due');
        $dueAt = $due === '' ? null : $this->date($due);
        if ($due !== '' && !$dueAt) $warn[] = 'The due date "'.mb_substr($due, 0, 40).'" couldn\'t be read, so it was left out.';
        $total = $get('total');
        $pence = $total === '' ? 0 : $this->pence($total);
        if ($pence === null) { $problem = 'The price "'.mb_substr($total, 0, 30).'" isn\'t an amount we can read.'; return []; }
        $imei = $get('imei');
        $notes = $get('notes');
        if (mb_strlen($imei) > 120) { $notes = trim('IMEI or serial: '.$imei."\n".$notes); $imei = ''; }
        $fault = $get('fault');
        if ($fault === '') $fault = 'Not recorded in the old system.';
        if (mb_strlen($fault) > 3000) { $fault = mb_substr($fault, 0, 3000); $warn[] = 'The fault text was shortened to 3,000 characters.'; }
        $status = $get('status');
        return [
            'brand' => mb_substr($brand, 0, 100), 'model' => $model, 'imei' => $imei !== '' ? $imei : null, 'fault' => $fault,
            'notes' => $notes !== '' ? mb_substr($notes, 0, 3000) : null, 'quote_pence' => $pence,
            'state' => $statusMap[$status] ?? $this->suggestState($status), 'source_status' => $status,
            'created_at' => $createdAt?->utc()->format('Y-m-d H:i:s'), 'due_date' => $dueAt?->format('Y-m-d'),
        ];
    }

    /** @return array{0:string,1:string} brand and model */
    public function device(string $brand, string $model, string $device): array
    {
        $model = $model !== '' ? $model : $device;
        $model = trim(preg_replace('/\s+/u', ' ', $model));
        if ($brand !== '') return [$brand, $model];
        $lower = mb_strtolower($model);
        foreach (self::APPLE as $word) if (str_starts_with($lower, $word)) return ['Apple', $model];
        $first = strtok($lower, ' ');
        if ($first !== false && isset(self::BRANDS[$first])) {
            $rest = trim(mb_substr($model, mb_strlen($first)));
            // "Galaxy S21" keeps its range name; "Samsung Galaxy S21" drops the repeated brand.
            return in_array($first, ['galaxy', 'pixel', 'redmi', 'surface', 'playstation', 'xbox'], true) || $rest === ''
                ? [self::BRANDS[$first], $model] : [self::BRANDS[$first], $rest];
        }
        return ['Other', $model];
    }

    public function date(string $value): ?CarbonImmutable
    {
        $value = trim($value);
        foreach (self::DATE_FORMATS as $format) {
            try {
                $d = CarbonImmutable::createFromFormat('!'.$format, $value, 'Europe/London');
            } catch (\Throwable) {
                continue;
            }
            $errors = CarbonImmutable::getLastErrors();
            if ($d && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) && $d->year >= 1990) return $d;
        }
        return null;
    }

    public function pence(string $value, bool $signed = false): ?int
    {
        $v = str_replace(['£', '$', '€', 'GBP', ',', ' '], '', trim($value));
        $negative = false;
        if ($signed && preg_match('/^\((.*)\)$/D', $v, $m)) { $v = $m[1]; $negative = true; }
        if ($signed && str_starts_with($v, '-')) { $v = substr($v, 1); $negative = true; }
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/D', $v)) return null;
        [$pounds, $fraction] = array_pad(explode('.', $v), 2, '');
        $p = (int) $pounds * 100 + (int) str_pad($fraction, 2, '0');
        return $negative ? -$p : $p;
    }

    // ---------------------------------------------------------------- applying

    /** Brings the rows over in one go. Returns the counts to show the owner. */
    public function apply(int $importId, int $shop, int $actor, string $version): array
    {
        return DB::transaction(function () use ($importId, $shop, $actor, $version) {
            $import = DB::table('ra_switch_imports')->where('ra_shop_id', $shop)->where('id', $importId)->lockForUpdate()->first();
            abort_unless($import, 404);
            if ($import->status !== 'uploaded') throw ValidationException::withMessages(['confirmed' => 'This file has already been imported.']);
            if (!hash_equals($this->version($import), $version)) throw ValidationException::withMessages(['confirmed' => 'The column choices changed since you checked the preview. Check it again.']);
            if (in_array($import->kind, self::BRANCH_KINDS, true)) {
                abort_unless($import->ra_branch_id && DB::table('ra_branches')->where('ra_shop_id', $shop)->where('id', $import->ra_branch_id)->where('is_active', true)->exists(), 403);
            }
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $plan = $this->plan($import);
            $system = $import->source_system;
            $label = self::SYSTEMS[$system];
            $now = now();
            $created = ['customers' => 0, 'tickets' => 0, 'products' => 0, 'invoices' => 0, 'matched' => 0, 'stock_units' => 0];
            $newIds = [];

            $link = function (string $kind, string $sourceId, int $localId) use ($shop, $system, $importId, $now) {
                DB::table('ra_switch_links')->insert(['ra_shop_id' => $shop, 'source_system' => $system, 'kind' => $kind, 'source_id' => $sourceId,
                    'local_id' => $localId, 'ra_switch_import_id' => $importId, 'created_at' => $now, 'updated_at' => $now]);
            };
            $newCustomer = function (array $c, string $note) use ($shop, $now, &$created) {
                $notes = trim(implode("\n", array_merge([$note], $c['extra'], [$c['notes'] ?? ''])));
                $row = ['ra_shop_id' => $shop, 'name' => $c['name'], 'phone' => $c['phone'], 'email' => $c['email'],
                    'notes' => mb_substr($notes, 0, 5000), 'created_at' => $now, 'updated_at' => $now];
                if (!empty($c['address'])) $row['address'] = mb_substr($c['address'], 0, 1000);
                $created['customers']++;
                return (int) DB::table('ra_customers')->insertGetId($row);
            };

            foreach ($plan['rows'] as $row) {
                if ($row['action'] === 'already') continue;
                if ($import->kind === 'products') {
                    if ($row['action'] === 'match') {
                        $link('product', $row['source_id'], $row['product_id']);
                        $created['matched']++;
                        continue;
                    }
                    $p = $row['product'];
                    $productId = (int) DB::table('ra_products')->insertGetId([
                        'ra_shop_id' => $shop, 'sku' => $p['sku'], 'name' => $p['name'], 'category' => $p['category'], 'barcode' => $p['barcode'],
                        'price_pence' => $p['price_pence'], 'cost_pence' => $p['cost_pence'], 'vat_bps' => $p['vat_bps'],
                        'serialized' => false, 'is_active' => true, 'publish_website' => false, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $import->ra_branch_id, 'ra_product_id' => $productId,
                        'quantity' => $p['quantity'], 'created_at' => $now, 'updated_at' => $now]);
                    if ($p['quantity'] > 0) {
                        DB::table('ra_stock_movements')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $import->ra_branch_id, 'ra_product_id' => $productId,
                            'user_id' => $actor, 'quantity_change' => $p['quantity'], 'reason' => 'switch_import', 'created_at' => $now, 'updated_at' => $now]);
                        $created['stock_units'] += $p['quantity'];
                    }
                    $link('product', $row['source_id'], $productId);
                    $created['products']++;
                    continue;
                }
                if ($import->kind === 'invoices') {
                    $customer = $row['customer'];
                    $customerId = null;
                    if (isset($customer['existing'])) {
                        $customerId = $customer['existing'];
                    } elseif (isset($customer['new_from_invoice'])) {
                        $customerId = $newIds[$customer['new_from_invoice']] ?? null;
                        if (!$customerId) {
                            $source = $customer['source_customer_id'];
                            $customerId = $newCustomer($customer['row'] + ['notes' => null],
                                "Brought over from {$label} with invoice {$row['source_id']}".($source !== '' ? " (customer {$source})" : '').'.');
                            $newIds[$customer['new_from_invoice']] = $customerId;
                            if ($source !== '') $link('customer', $source, $customerId);
                        }
                    }
                    $inv = $row['invoice'];
                    $items = implode("\n", array_map(fn ($it) => $it['quantity'].' x '.$it['name'].($it['pence'] !== null ? ' - £'.number_format($it['pence'] / 100, 2) : ''), $inv['items']));
                    $invoiceId = (int) DB::table('ra_switch_invoices')->insertGetId([
                        'ra_shop_id' => $shop, 'ra_customer_id' => $customerId, 'source_system' => $system, 'source_id' => $row['source_id'],
                        'issued_at' => $inv['issued_at'], 'total_pence' => $inv['total_pence'], 'paid_pence' => $inv['paid_pence'],
                        'status' => $inv['status'], 'items' => $items !== '' ? mb_substr($items, 0, 20000) : null, 'notes' => $inv['notes'],
                        'ra_switch_import_id' => $importId, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $link('invoice', $row['source_id'], $invoiceId);
                    $created['invoices']++;
                    continue;
                }
                if ($import->kind === 'customers') {
                    if ($row['action'] === 'match') {
                        $local = $row['customer']['existing'] ?? $newIds[$row['customer']['new']] ?? null;
                        if (!$local) continue;
                        $link('customer', $row['source_id'], $local);
                        $created['matched']++;
                        continue;
                    }
                    $id = $newCustomer($row['customer_row'], "Brought over from {$label} (customer {$row['source_id']}).");
                    $newIds[$row['source_id']] = $id;
                    $link('customer', $row['source_id'], $id);
                    continue;
                }

                $customer = $row['customer'];
                if (isset($customer['existing'])) {
                    $customerId = $customer['existing'];
                } elseif (isset($newIds[$customer['new_from_ticket']])) {
                    $customerId = $newIds[$customer['new_from_ticket']];
                } else {
                    $source = $customer['source_customer_id'];
                    $customerId = $newCustomer($customer['row'] + ['notes' => null],
                        "Brought over from {$label} with ticket {$row['source_id']}".($source !== '' ? " (customer {$source})" : '').'.');
                    $newIds[$customer['new_from_ticket']] = $customerId;
                    if ($source !== '') $link('customer', $source, $customerId);
                }
                $t = $row['ticket'];
                $at = $t['created_at'] ?? $now->format('Y-m-d H:i:s');
                $origin = "Brought over from {$label} ticket {$row['source_id']}".($t['source_status'] !== '' ? " (status there: {$t['source_status']})" : '').'.';
                $repair = (int) DB::table('ra_repairs')->insertGetId([
                    'ra_shop_id' => $shop, 'ra_branch_id' => $import->ra_branch_id, 'ra_customer_id' => $customerId, 'created_by' => $actor,
                    'device_brand' => $t['brand'], 'device_model' => $t['model'], 'imei_serial' => $t['imei'], 'fault' => $t['fault'],
                    'notes' => trim($origin."\n".($t['notes'] ?? '')), 'quote_pence' => $t['quote_pence'], 'status' => $t['state'],
                    'due_date' => $t['due_date'], 'created_at' => $at, 'updated_at' => $at,
                ]);
                DB::table('ra_repair_events')->insert(['ra_repair_id' => $repair, 'user_id' => $actor, 'old_status' => null,
                    'new_status' => $t['state'], 'note' => $origin, 'created_at' => $at, 'updated_at' => $at]);
                $link('ticket', $row['source_id'], $repair);
                $created['tickets']++;
            }

            $result = $created + ['already' => $plan['counts']['already'], 'problems' => $plan['counts']['problems']];
            DB::table('ra_switch_imports')->where('id', $importId)->update([
                'status' => 'imported', 'rows' => '[]', 'result' => json_encode($result), 'imported_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => 'switch_import.'.$import->kind,
                'details' => json_encode(['import_id' => $importId, 'system' => $system] + $result), 'created_at' => $now, 'updated_at' => $now]);
            return $result;
        }, 3);
    }
}
