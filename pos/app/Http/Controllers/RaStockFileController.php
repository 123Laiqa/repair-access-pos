<?php

namespace App\Http\Controllers;

use App\Support\RaStockSpreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RaStockFileController extends RaOperationsController
{
    use \App\Support\RaSpreadsheetFormActions;

    private const ROLES = ['owner', 'manager'];
    private const VIEW = 'ra.stock-files.index';

    protected function fileIndexUrl(Request $request): string
    {
        return route('ra.stock-files.index');
    }

    public function index(Request $request)
    {
        $branches = $this->branches($request, self::ROLES);
        $recent = DB::table('ra_stock_file_batches')->where('ra_shop_id', $request->user()->ra_shop_id)
            ->whereIn('ra_branch_id',$branches->pluck('id'))->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(10, ['id','ra_branch_id','created_at'], 'receipts_page');
        $shop = (int)$request->user()->ra_shop_id;
        $bulkCount = DB::table('ra_products')->where('ra_shop_id',$shop)->where('serialized',false)->count();
        $serialCounts = DB::table('ra_serial_units as u')->join('ra_products as p', function ($join) {
            $join->on('p.id','=','u.ra_product_id')->on('p.ra_shop_id','=','u.ra_shop_id');
        })->where('u.ra_shop_id',$shop)->where('u.status','in_stock')->where('p.serialized',true)->whereIn('u.ra_branch_id',$branches->pluck('id'))
            ->groupBy('u.ra_branch_id')->selectRaw('u.ra_branch_id, count(*) as total')->pluck('total','ra_branch_id');
        return view(self::VIEW, ['branches'=>$branches,'recent'=>$recent,'bulkCount'=>$bulkCount,'serialCounts'=>$serialCounts]);
    }

    public function template(Request $request, string $format, RaStockSpreadsheet $sheets)
    {
        $this->member($request, self::ROLES);
        return $sheets->download($format, 'stock-count-template', [RaStockSpreadsheet::HEADERS]);
    }

    public function export(Request $request, RaStockSpreadsheet $sheets)
    {
        $input = $request->validate(['branch_id'=>'required|integer', 'format'=>['required',Rule::in(['csv','xls','xlsx'])], 'page'=>'nullable|integer|min:1|max:100000']);
        $branch = $this->branch($request, (int)$input['branch_id'], self::ROLES);
        $shop = (int)$branch->ra_shop_id;
        $page = (int)($input['page'] ?? 1);
        $bulk = DB::table('ra_products as p')->where('p.ra_shop_id',$shop)->where('p.serialized',false)
            ->leftJoin('ra_stocks as s', function ($join) use ($branch, $shop) {
                $join->on('p.id','=','s.ra_product_id')->where('s.ra_shop_id',$shop)->where('s.ra_branch_id',$branch->id);
            })->selectRaw("p.sku as sku, COALESCE(s.quantity, 0) as quantity, '' as serial, s.updated_at as counted_at, p.name as product_name");
        $units = DB::table('ra_serial_units as u')->join('ra_products as p', function ($join) {
            $join->on('p.id','=','u.ra_product_id')->on('p.ra_shop_id','=','u.ra_shop_id');
        })->where('u.ra_shop_id',$shop)->where('u.ra_branch_id',$branch->id)->where('p.serialized',true)->where('u.status','in_stock')
            ->selectRaw('p.sku, 1 as quantity, u.serial, u.updated_at as counted_at, p.name as product_name');
        $query = DB::query()->fromSub($bulk->unionAll($units),'inventory')->orderBy('sku')->orderBy('serial');
        $headers = [...RaStockSpreadsheet::HEADERS,'stock_updated_date'];
        $asRow = fn ($r) => [$r->sku,$r->quantity,$r->serial,'',$r->product_name,substr((string)$r->counted_at,0,10)];
        $baseName = 'branch-'.$branch->id.'-stock';
        if (empty($input['page']) && $input['format'] === 'csv') {
            return $sheets->streamCsv($baseName,function ($write) use ($query,$headers,$asRow) {
                $write($headers);
                foreach ($query->cursor() as $r) $write($asRow($r));
            });
        }
        if (empty($input['page'])) {
            $records = $query->limit(5001)->get();
            if ($records->count() > 5000) throw ValidationException::withMessages(['format'=>'Over 5,000 rows. Download the complete CSV or choose an Excel file part.']);
        } else {
            $records = $query->forPage($page,RaStockSpreadsheet::LIMIT)->get();
            if ($records->isEmpty() && $page > 1) throw ValidationException::withMessages(['page'=>'There are no more rows on that part. Choose an earlier part.']);
            $baseName .= '-part-'.$page;
        }
        $rows = [$headers];
        foreach ($records as $r) $rows[] = $asRow($r);
        return $sheets->download($input['format'],$baseName,$rows);
    }

    public function downloadReceipt(Request $request, string $batch, string $format, RaStockSpreadsheet $sheets)
    {
        $shop = $this->member($request,self::ROLES);
        $receipt = DB::table('ra_stock_file_batches')->where('ra_shop_id',$shop)->where('id',$batch)->first();
        abort_unless($receipt,404);
        $this->branch($request,$receipt->ra_branch_id,self::ROLES);
        $rows = [['sku','quantity','imei','source_date','previous_quantity','file_row','posted_at']];
        foreach (json_decode($receipt->rows,true,512,JSON_THROW_ON_ERROR) as $r) {
            $rows[] = [$r['sku'],$r['quantity'],$r['serial'],$r['source_date'],$r['current'],$r['line'],$receipt->created_at];
        }
        return $sheets->download($format,'stock-count-'.$batch,$rows,'Stock count receipt');
    }

    private function seal(Request $r, int $branch, string $stage, array $contents): string
    {
        return Crypt::encryptString(json_encode(['stage'=>$stage, 'shop'=>(int)$r->user()->ra_shop_id, 'actor'=>(int)$r->user()->id,
            'branch'=>$branch, 'expires'=>now()->addMinutes(30)->timestamp, 'data'=>$contents], JSON_THROW_ON_ERROR));
    }

    private function unseal(Request $r, string $stage): array
    {
        $shop = $this->member($r, self::ROLES);
        $r->validate(['token'=>'required|string|max:1600000']);
        try {
            $payload = json_decode(Crypt::decryptString($r->input('token')), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Illuminate\Contracts\Encryption\DecryptException|\JsonException $error) {
            throw ValidationException::withMessages(['token'=>'This preview cannot be read. Upload the stock file again.']);
        }
        abort_unless($payload['stage'] === $stage && $payload['shop'] === $shop && $payload['actor'] === (int)$r->user()->id,403);
        if ($payload['expires'] < now()->timestamp) throw ValidationException::withMessages(['token'=>'The preview expired. Upload the stock file again.']);
        $branch = $this->branch($r, $payload['branch'], self::ROLES);
        return [$branch,$payload['data']];
    }

    private function suggestedColumns(array $headings): array
    {
        $normalised = array_map(fn($heading) => mb_strtolower(trim($heading)), $headings);
        $result = [];
        foreach (['sku','quantity','imei','source_date'] as $field) {
            $aliases = $field === 'imei'
                ? ['imei','serial','serials','imei or serial','serial or imei','imei / serial','imei/serial','serial_number']
                : [$field];
            $matches = array_keys(array_filter($normalised, fn($text) => in_array($text, $aliases, true)));
            if (count($matches) === 1) $result[$field] = $matches[0];
        }
        return $result;
    }

    /**
     * Stock CSV assistant: a helper (for example the shop's local AI tool) may suggest which header holds each field.
     * The suggestion is only a pre-selection: each named header must match exactly one column, fields must be known
     * and distinct, and nothing is guessed. The person still reviews the mapping, previews and confirms.
     *
     * @return array{0:array<string,int>,1:list<string>}
     */
    private function proposedColumns(string $json, array $headings): array
    {
        $proposal = json_decode($json, true);
        if (!is_array($proposal) || array_is_list($proposal) && $proposal !== []) return [[], ['The suggested mapping could not be read. Choose the columns yourself.']];
        $normalised = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $headings);
        $chosen = []; $problems = [];
        foreach ($proposal as $field => $header) {
            $field = (string) $field;
            if (!in_array($field, ['sku', 'quantity', 'imei', 'source_date'], true)) { $problems[] = "The suggestion names an unknown field \"$field\"."; continue; }
            if (!is_string($header) || trim($header) === '' || mb_strlen($header) > 120) { $problems[] = "The suggested column for $field is not a column name."; continue; }
            $matches = array_keys($normalised, mb_strtolower(trim($header)), true);
            if (count($matches) !== 1) { $problems[] = 'The suggested column "'.trim($header).'" for '.$field.(count($matches) ? ' appears more than once.' : ' is not in this file.'); continue; }
            $chosen[$field] = $matches[0];
        }
        if (count(array_unique($chosen)) !== count($chosen)) return [[], ['The suggestion uses one column for two fields. Choose the columns yourself.']];
        foreach (['sku', 'quantity'] as $required) if (!isset($chosen[$required])) $problems[] = "No usable column was suggested for $required.";
        return [$chosen, $problems];
    }

    public function columns(Request $request, RaStockSpreadsheet $sheets)
    {
        $this->member($request,self::ROLES);
        $data = $request->validate(['branch_id'=>'required|integer','file'=>'required|file|max:2048','proposed_map'=>'nullable|string|max:2000']);
        $branch = $this->branch($request,(int)$data['branch_id'],self::ROLES);
        $rows = $sheets->read($request->file('file'));
        $headings = array_shift($rows);
        $token = $this->seal($request,$branch->id,'columns',['rows'=>$rows,'headers'=>$headings]);
        $chosen = $this->suggestedColumns($headings); $proposal = null;
        if (trim((string) ($data['proposed_map'] ?? '')) !== '') {
            [$proposed, $problems] = $this->proposedColumns((string) $data['proposed_map'], $headings);
            $chosen = $proposed + $chosen;
            $proposal = ['used' => array_keys($proposed), 'problems' => $problems];
        }
        return view(self::VIEW, ['step'=>'columns','branch'=>$branch,'headings'=>$headings,'chosen'=>$chosen,'token'=>$token,'proposal'=>$proposal]);
    }

    public function preview(Request $request)
    {
        [$branch,$upload] = $this->unseal($request,'columns');
        $last = count($upload['headers']) - 1;
        $bounds = "integer|min:0|max:$last";
        $data = $request->validate(['map'=>'required|array:sku,quantity,imei,serial,source_date', 'map.sku'=>"required|$bounds",
            'map.quantity'=>"required|$bounds", 'map.imei'=>"nullable|$bounds", 'map.serial'=>"nullable|$bounds", 'map.source_date'=>"nullable|$bounds",
            'duplicates'=>['required',Rule::in(['reject','skip-identical'])]]);
        $map = array_filter($data['map'], fn ($v) => $v !== null && $v !== '');
        // Accept previews opened before the public column was renamed to IMEI.
        if (isset($map['serial'])) {
            if (isset($map['imei']) && (int)$map['imei'] !== (int)$map['serial']) {
                throw ValidationException::withMessages(['map'=>'Choose one identifier column for IMEI.']);
            }
            $map['imei'] = $map['serial'];
            unset($map['serial']);
        }
        if (count(array_unique($map)) !== count($map)) throw ValidationException::withMessages(['map'=>'Choose a different column for each field.']);
        $shop = (int)$branch->ra_shop_id;
        $rows = []; $seen = []; $issues = []; $duplicates = 0; $available = [];
        foreach ($upload['rows'] as $i=>$line) {
            if (!array_filter($line, fn ($v) => trim($v) !== '')) continue;
            $record = ['line'=>$i+2];
            foreach (['sku','quantity','source_date'] as $key) {
                $record[$key] = isset($map[$key]) ? trim($line[$map[$key]] ?? '') : '';
            }
            $record['serial'] = isset($map['imei']) ? trim($line[$map['imei']] ?? '') : '';
            try {
                $row = $this->checkRow($shop,$branch->id,$record);
                $key = $row['serial'] === '' ? 'product:'.$row['id'] : 'serial:'.mb_strtolower($row['serial']);
                if (isset($seen[$key])) {
                    $first = $seen[$key];
                    if ($data['duplicates'] === 'skip-identical' && $first['id'] === $row['id'] && $first['quantity'] === $row['quantity'] && $first['source_date'] === $row['source_date']) {
                        $duplicates++;
                        continue;
                    }
                    $this->invalid('Repeats row '.$first['line'].'. Remove it or use the identical-row option.');
                }
                if ($row['serial'] !== '') {
                    if (!array_key_exists($row['id'],$available)) {
                        $stock = (int) DB::table('ra_stocks')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch->id)
                            ->where('ra_product_id',$row['id'])->value('quantity');
                        $available[$row['id']] = $stock - $this->holds($shop,$branch->id,$row['id']);
                    }
                    $change = $row['quantity'] - $row['current'];
                    if ($change < 0 && $available[$row['id']] + $change < 0) {
                        $this->invalid('These rows together would remove reserved or unavailable stock.');
                    }
                    $available[$row['id']] += $change;
                }
                $seen[$key] = $row;
                $rows[] = $row;
            } catch (ValidationException $error) {
                $issues[] = ['line'=>$record['line'], 'sku'=>$record['sku'], 'reason'=>collect($error->errors())->flatten()->first()];
            }
        }
        if (!$rows && !$issues) $issues[] = ['line'=>2,'sku'=>'','reason'=>'The file contains no stock rows.'];
        $token = !$issues ? $this->seal($request,$branch->id,'confirm',['id'=>(string)Str::uuid(),'rows'=>$rows]) : null;
        return view(self::VIEW,['step'=>'preview','branch'=>$branch,'rows'=>$rows,'issues'=>$issues,'duplicates'=>$duplicates,
            'token'=>$token, 'mappingToken'=>$request->input('token'),'headings'=>$upload['headers'],'chosen'=>$map,'policy'=>$data['duplicates']]);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['stock'=>$message]);
    }

    private function holds(int $shop,int $branch,int $product): int
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('ra_stripe_stock_reservations')) return 0;
        return (int) DB::table('ra_stripe_stock_reservations')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)
            ->where('ra_product_id',$product)->where('status','reserved')->sum('quantity')
            + \App\Support\RaStockRequestHolds::held($shop,$branch,$product);
    }

    private function checkRow(int $shop, int $branch, array $row, bool $lock = false): array
    {
        if ($row['sku'] === '' || mb_strlen($row['sku']) > 100) $this->invalid('Enter a SKU of up to 100 characters.');
        if (!preg_match('/^(?:0|[1-9][0-9]{0,8})$/D', (string)$row['quantity'])) $this->invalid('Quantity must be a non-negative whole number.');
        if (mb_strlen($row['serial']) > 120) $this->invalid('Enter an IMEI or device serial of up to 120 characters.');
        if ($row['source_date'] !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d',$row['source_date']);
            if (!$date || $date->format('Y-m-d') !== $row['source_date']) $this->invalid('Use YYYY-MM-DD or an Excel date.');
        }
        $p = DB::table('ra_products')->where('ra_shop_id',$shop)->where('sku',$row['sku'])->when($lock, fn ($q) => $q->lockForUpdate())->first(['id','sku','serialized']);
        if (!$p) $this->invalid('SKU is absent from this shop. Add or correct the product first.');
        $qty = (int)$row['quantity'];
        if ($p->serialized) {
            if ($row['serial'] === '' || $qty > 1) $this->invalid('Enter one IMEI per tracked unit with quantity 1 (present) or 0 (remove). For a device without an IMEI, enter its serial number.');
            $unit = DB::table('ra_serial_units')->where('ra_shop_id',$shop)->where('serial',$row['serial'])->when($lock, fn ($q) => $q->lockForUpdate())->first();
            if ($unit && ((int)$unit->ra_product_id !== (int)$p->id || (int)$unit->ra_branch_id !== $branch || $unit->status !== 'in_stock')) {
                $this->invalid('This IMEI or device serial is unavailable at the selected branch.');
            }
            $current = $unit ? 1 : 0;
        } else {
            if ($row['serial'] !== '') $this->invalid('Leave IMEI blank for quantity-tracked products.');
            $current = (int)DB::table('ra_stocks')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('ra_product_id',$p->id)->when($lock, fn ($q) => $q->lockForUpdate())->value('quantity');
        }
        if ($qty < $current && \Illuminate\Support\Facades\Schema::hasTable('ra_stripe_stock_reservations')) {
            $holds = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)
                ->where('ra_product_id',$p->id)->where('status','reserved');
            $held = (int)(clone $holds)->sum('quantity');
            $branchCount = $p->serialized ? (int)DB::table('ra_stocks')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)
                ->where('ra_product_id',$p->id)->value('quantity') : $current;
            if ($branchCount + $qty - $current < $held || ($p->serialized && $holds->where('serial',$row['serial'])->exists())) {
                $this->invalid('This count would remove stock reserved for an order.');
            }
        }
        if (abs($qty-$current) > 10000) $this->invalid('One adjustment is limited to a change of 10,000 units.');
        $row['quantity'] = $qty; $row['id'] = (int)$p->id; $row['current'] = $current; $row['sku'] = $p->sku;
        return $row;
    }

    public function confirm(Request $request)
    {
        [$branch,$batch] = $this->unseal($request,'confirm');
        $shop = (int)$branch->ra_shop_id;
        $posted = DB::transaction(function () use ($request,$batch,$branch,$shop) {
            $inserted = DB::table('ra_stock_file_batches')->insertOrIgnore(['id'=>$batch['id'],'ra_shop_id'=>$shop,
                'ra_branch_id'=>$branch->id,'actor_id'=>$request->user()->id,'rows'=>json_encode($batch['rows'], JSON_THROW_ON_ERROR),'created_at'=>now()]);
            if (!$inserted) {
                abort_unless(DB::table('ra_stock_file_batches')->where('id',$batch['id'])->where('ra_shop_id',$shop)
                    ->where('ra_branch_id',$branch->id)->where('actor_id',$request->user()->id)->exists(),409);
                return false;
            }
            $ids = array_unique(array_column($batch['rows'],'id')); sort($ids);
            DB::table('ra_products')->where('ra_shop_id',$shop)->whereIntegerInRaw('id',$ids)->orderBy('id')->lockForUpdate()->get();
            foreach ($batch['rows'] as $row) {
                try {
                    $fresh = $this->checkRow($shop,$branch->id,$row,true);
                    if ($fresh['current'] !== $row['current'] || $fresh['id'] !== $row['id']) $this->invalid('Stock changed after preview. Upload a fresh file.');
                    $change = $row['quantity']-$row['current'];
                    if ($change !== 0) $this->recordStockAdjustment($request,$shop,$branch,['product_id'=>$row['id'],'change'=>$change,
                        'serial'=>$row['serial'],'reason'=>'correction','expected_quantity'=>$row['serial'] === '' ? $row['current'] : null]);
                } catch (ValidationException $error) {
                    $this->invalid('Row '.$row['line'].' ('.$row['sku'].'): '.collect($error->errors())->flatten()->first());
                }
            }
            return true;
        },3);
        return redirect()->route('ra.stock-files.index')->with('message', $posted ? 'Stock counts recorded. Reference '.$batch['id'] : 'This stock count was already recorded.');
    }
}
