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
    public const SYSTEMS = [
        'repairdesk' => 'RepairDesk',
        'repairshopr' => 'RepairShopr',
        'orderry' => 'Orderry',
        'other' => 'Another system or spreadsheet',
    ];

    public const KINDS = ['customers' => 'Customers', 'tickets' => 'Repair tickets'];

    public const STATES = [
        'pending' => 'Booked in', 'diagnosing' => 'Diagnosing', 'waiting_approval' => 'Waiting for approval',
        'waiting_parts' => 'Waiting for parts', 'in_progress' => 'In progress', 'ready' => 'Ready to collect',
        'completed' => 'Completed', 'collected' => 'Collected', 'cancelled' => 'Cancelled',
    ];

    /** Our fields for each kind, with the column headings other systems commonly use for them. */
    public const FIELDS = [
        'customers' => [
            'source_id' => ['Customer ID or code', ['customer id', 'customer_id', 'id', 'code', 'customer code', 'client id', 'customer number', 'customer no']],
            'name' => ['Full name', ['name', 'full name', 'fullname', 'customer name', 'customer', 'client name', 'client']],
            'first_name' => ['First name', ['first name', 'firstname', 'first_name', 'forename']],
            'last_name' => ['Last name', ['last name', 'lastname', 'last_name', 'surname']],
            'company' => ['Company', ['business name', 'company', 'company name', 'organization', 'organisation', 'business']],
            'email' => ['Email', ['email', 'email address', 'e-mail', 'customer email']],
            'mobile' => ['Mobile', ['mobile', 'mobile phone', 'mobile number', 'cell', 'cell phone']],
            'phone' => ['Phone', ['phone', 'telephone', 'phone number', 'tel', 'landline']],
            'address' => ['Address', ['address', 'address 1', 'address1', 'address line 1', 'street']],
            'city' => ['Town or city', ['city', 'town']],
            'postcode' => ['Postcode', ['post code', 'postcode', 'zip', 'zip code', 'postal code']],
            'notes' => ['Notes', ['notes', 'note', 'comments']],
        ],
        'tickets' => [
            'source_id' => ['Ticket number', ['ticket id', 'ticket number', 'ticket no', 'ticket #', 'ticket', 'order id', 'order number', 'order no', 'job id', 'job number', 'number', 'id']],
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
    ];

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
        $rows = $format === 'csv' ? $this->readCsv($path) : $this->readWorkbook($path, $format);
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
        if (!isset($map['status'])) return [];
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
                'issues' => [['line' => 1, 'reason' => 'Choose the column that holds the '.($kind === 'tickets' ? 'ticket number' : 'customer ID or code').'.']], 'warnings' => []];
        }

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
            if ($id === '' || mb_strlen($id) > 120) $problem = 'The '.($kind === 'tickets' ? 'ticket number' : 'customer ID').' is missing or longer than 120 characters.';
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

    public function pence(string $value): ?int
    {
        $v = str_replace(['£', '$', '€', 'GBP', ',', ' '], '', trim($value));
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/D', $v)) return null;
        [$pounds, $fraction] = array_pad(explode('.', $v), 2, '');
        return (int) $pounds * 100 + (int) str_pad($fraction, 2, '0');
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
            if ($import->kind === 'tickets') {
                abort_unless($import->ra_branch_id && DB::table('ra_branches')->where('ra_shop_id', $shop)->where('id', $import->ra_branch_id)->where('is_active', true)->exists(), 403);
            }
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $plan = $this->plan($import);
            $system = $import->source_system;
            $label = self::SYSTEMS[$system];
            $now = now();
            $created = ['customers' => 0, 'tickets' => 0, 'matched' => 0];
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
