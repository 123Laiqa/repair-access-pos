<?php

namespace App\Http\Controllers;

use App\Support\RaStockSpreadsheet;
use App\Services\RaHistoricalRecordImport;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RaRecordFilesController extends RaOperationsController
{
    use \App\Support\RaSpreadsheetFormActions;

    protected function fileIndexUrl(Request $request): string
    {
        return route('ra.record-files.index',$request->route('domain'));
    }

    private const ROLES = ['owner', 'manager'];
    private const FIELDS = ['reference', 'status', 'source_date', 'model', 'amount_pence'];
    private const DEFINITIONS = [
        'repairs' => ['title'=>'Repair jobs','table'=>'ra_repairs','states'=>['pending','diagnosing','waiting_approval','waiting_parts','in_progress','ready','completed','collected','cancelled']],
        'trade-ins' => ['title'=>'Trade-in requests','table'=>'ra_storefront_requests','states'=>['pending','at_counter','cancelled']],
    ];

    private function columnsFor(string $domain): array
    {
        return $domain === 'repairs'
            ? [...self::FIELDS, 'customer_id', 'device_brand', 'fault', 'status_date', 'warranty_days']
            : [...self::FIELDS, 'device_brand', 'model_id', 'storage', 'condition', 'colour', 'payout', 'visit',
                'customer_name', 'customer_email', 'customer_phone', 'updated_date', 'method', 'notes', 'terms_accepted', 'ownership_declared'];
    }

    private function page(string $domain, array $data)
    {
        return view('ra.record-files.index', ['domain'=>$domain,'title'=>self::DEFINITIONS[$domain]['title'],
            'keys'=>$this->columnsFor($domain),'amountLabel'=>$domain === 'repairs' ? 'Quote (pence)' : 'Estimated offer (pence)'] + $data);
    }

    private function records(int $shop, int $branch, string $domain): Builder
    {
        $table = self::DEFINITIONS[$domain]['table'];
        abort_unless(Schema::hasTable($table), 503, 'The record source is unavailable for this installation.');
        $q = DB::table($table)->where('ra_shop_id',$shop)->where('ra_branch_id',$branch);
        return $domain === 'repairs' ? $q->select('id','slug','status','created_at','device_model','quote_pence','device_brand','fault','warranty_days')
            ->selectSub(DB::table('ra_repair_events')->select('created_at')
                ->whereColumn('ra_repair_id', 'ra_repairs.id')->whereColumn('new_status', 'ra_repairs.status')
                ->where(fn($q) => $q->whereNull('old_status')->orWhereColumn('old_status','<>','new_status'))
                ->orderByDesc('created_at')->orderByDesc('id')->limit(1), 'status_date')
            ->selectSub(DB::table('ra_customers')->select('id')->whereColumn('ra_customers.id', 'ra_repairs.ra_customer_id')
                ->whereColumn('ra_customers.ra_shop_id', 'ra_repairs.ra_shop_id'), 'customer_id')
            : $q->where('kind','sell')->select('id','reference','status','created_at','details','total_pence','customer_name','customer_email','customer_phone','updated_at');
    }

    private function fields(object $r, string $domain): array
    {
        $repair = $domain === 'repairs';
        $details = $repair ? [] : (json_decode($r->details ?? '', true) ?? []);
        return [
            'reference' => $repair ? ($r->slug ?: 'job:'.$r->id) : $r->reference,
            'status' => $r->status,
            'source_date' => (string)$r->created_at,
            'model' => $repair ? $r->device_model : ($details['model'] ?? ''),
            'amount_pence' => (string)($repair ? $r->quote_pence : $r->total_pence),
        ] + ($repair ? ['customer_id' => (string)$r->customer_id, 'device_brand' => (string)$r->device_brand,
            'fault'=>(string)$r->fault, 'status_date'=>(string)$r->status_date, 'warranty_days'=>(string)$r->warranty_days] : [
                'device_brand'=>$details['brand'] ?? '', 'model_id'=>$details['model_id'] ?? '',
                'storage'=>$details['storage'] ?? '', 'condition'=>$details['condition'] ?? '',
                'colour'=>$details['colour'] ?? '', 'payout'=>$details['payout'] ?? '', 'visit'=>$details['visit'] ?? '',
                'customer_name'=>$r->customer_name, 'customer_email'=>$r->customer_email, 'customer_phone'=>$r->customer_phone,
                'updated_date'=>(string)$r->updated_at, 'method'=>$details['method'] ?? '', 'notes'=>$details['notes'] ?? '',
                'terms_accepted'=>isset($details['terms_accepted']) ? (string)(int)$details['terms_accepted'] : '',
                'ownership_declared'=>isset($details['ownership_declared']) ? (string)(int)$details['ownership_declared'] : '',
            ]);
    }

    public function index(Request $request, string $domain)
    {
        return $this->page($domain, ['branches'=>$this->branches($request,self::ROLES)]);
    }

    public function template(Request $request, string $domain, string $format, RaStockSpreadsheet $sheets)
    {
        $this->member($request,self::ROLES);
        return $sheets->download($format,$domain.'-template',[$this->columnsFor($domain)],self::DEFINITIONS[$domain]['title']);
    }

    public function export(Request $request, string $domain, RaStockSpreadsheet $sheets)
    {
        $request->validate(['branch_id'=>'required|integer','format'=>['required',Rule::in(['csv','xls','xlsx'])],'page'=>'nullable|integer|min:1|max:100000']);
        $branch = $this->branch($request,(int)$request->branch_id,self::ROLES);
        $page = (int)($request->input('page') ?? 1);
        $records = $this->records((int)$branch->ra_shop_id,(int)$branch->id,$domain)->orderBy('id')->forPage($page,RaStockSpreadsheet::LIMIT)->get();
        if ($records->isEmpty() && $page > 1) throw ValidationException::withMessages(['page'=>'This page is empty. Choose an earlier page.']);
        $keys = $request->boolean($domain === 'repairs' ? 'include_repair_details' : 'include_trade_details') ? $this->columnsFor($domain) : self::FIELDS;
        $rows = [$keys];
        foreach ($records as $r) $rows[] = array_values(array_intersect_key($this->fields($r,$domain),array_flip($keys)));
        return $sheets->download($request->input('format'),$domain.'-branch-'.$branch->id.'-page-'.$page,$rows,self::DEFINITIONS[$domain]['title']);
    }

    public function columns(Request $request,string $domain,RaStockSpreadsheet $sheets)
    {
        $request->validate(['branch_id'=>'required|integer','file'=>'required|file|max:2048']);
        $branch = $this->branch($request,(int)$request->branch_id,self::ROLES);
        $rows = $sheets->read($request->file('file'), $domain === 'repairs' ? 12000 : 4000);
        $token = Crypt::encryptString(json_encode([
            'purpose'=>'record-file-preview','user'=>(int)$request->user()->id,'shop'=>(int)$branch->ra_shop_id,
            'branch'=>(int)$branch->id,'domain'=>$domain,'expires'=>now()->addMinutes(30)->timestamp,'rows'=>$rows,
        ], JSON_THROW_ON_ERROR));
        return $this->page($domain,['branch'=>$branch,'step'=>'columns','headings'=>$rows[0],'token'=>$token]);
    }

    private function matches(int $shop,int $branch,string $domain,array $refs): array
    {
        $query = $this->records($shop,$branch,$domain);
        if ($domain === 'repairs') {
            $ids = [];
            foreach ($refs as $ref) if (preg_match('/^job:([1-9][0-9]{0,17})$/D',$ref,$m)) $ids[] = (int)$m[1];
            $query->where(function ($q) use ($refs,$ids) {
                $q->whereIn('slug',$refs)->orWhere(function ($legacy) use ($ids) {
                    $legacy->whereIn('id',$ids)->where(function ($s) { $s->whereNull('slug')->orWhere('slug',''); });
                });
            });
        } else $query->whereIn('reference',$refs);
        $found = [];
        foreach ($query->get() as $r) {
            $fields = $this->fields($r,$domain);
            $found[$fields['reference']] = $fields;
        }
        return $found;
    }

    private function issue(array $row,string $domain): ?string
    {
        if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N}:_.-]{0,129}$/uD',$row['reference'])) return 'Enter a valid record reference.';
        if (isset($row['status']) && !in_array($row['status'],self::DEFINITIONS[$domain]['states'],true)) return 'Status must be one of '.implode(', ',self::DEFINITIONS[$domain]['states']).'.';
        if (isset($row['amount_pence']) && !preg_match('/^(0|[1-9][0-9]{0,11})$/D',$row['amount_pence'])) return 'Enter a non-negative whole number of pence.';
        if (isset($row['customer_id']) && !preg_match('/^[1-9][0-9]{0,18}$/D', $row['customer_id'])) return 'Choose a valid POS customer ID.';
        if (isset($row['device_brand']) && mb_strlen($row['device_brand']) > 100) return 'The brand exceeds 100 characters.';
        if (isset($row['model']) && mb_strlen($row['model']) > 160) return 'The model exceeds 160 characters.';
        if (isset($row['source_date'])) {
            $format = strlen($row['source_date']) === 10 ? 'Y-m-d' : 'Y-m-d H:i:s';
            $date = \DateTimeImmutable::createFromFormat('!'.$format,$row['source_date']);
            if (!$date || $date->format($format) !== $row['source_date']) return 'Use YYYY-MM-DD or YYYY-MM-DD HH:MM:SS for the original date.';
        }
        return null;
    }

    private function token(Request $request, string $domain, string $purpose): array
    {
        $shop = $this->member($request,self::ROLES);
        $request->validate(['token'=>'required|string|max:1600000']);
        try {
            $p = json_decode(Crypt::decryptString($request->input('token')),true,512,JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $e) {
            throw ValidationException::withMessages(['token'=>'The upload could not be verified. Choose the file again.']);
        }
        abort_unless(($p['purpose'] ?? null) === $purpose && $p['shop'] === $shop &&
            $p['user'] === (int)$request->user()->id && $p['domain'] === $domain,403);
        if ($p['expires'] < now()->timestamp) throw ValidationException::withMessages(['token'=>'The upload expired. Choose the file again.']);
        return $p;
    }

    public function preview(Request $request,string $domain)
    {
        $p = $this->token($request, $domain, 'record-file-preview');
        $shop = $p['shop'];
        $branch = $this->branch($request,$p['branch'],self::ROLES);
        $headings = array_shift($p['rows']);
        $select = 'integer|min:0|max:'.(count($headings)-1);
        $rules = ['map'=>'required|array:'.implode(',',$this->columnsFor($domain)),'duplicates'=>['required',Rule::in(['reject','skip-identical'])]];
        foreach ($this->columnsFor($domain) as $key) $rules['map.'.$key] = ($key === 'reference' ? 'required|' : 'nullable|').$select;
        $data = $request->validate($rules);
        $map = array_filter($data['map'],fn($v) => $v !== null && $v !== '');
        if (count($map) < 2 || count($map) !== count(array_unique($map))) {
            throw ValidationException::withMessages(['map'=>'Map the reference and at least one other field. Each field needs a different column.']);
        }
        $seen = []; $accepted = []; $issues = []; $duplicates = 0;
        foreach ($p['rows'] as $i=>$line) {
            if (!array_filter($line,fn($v) => trim($v) !== '')) continue;
            $row = [];
            foreach ($map as $key => $column) {
                $value = $line[$column] ?? '';
                $row[$key] = in_array($key, ['fault','notes'], true) ? $value : trim($value);
            }
            $problem = $this->issue($row,$domain);
            $ref = $row['reference'];
            if (!$problem && isset($seen[$ref])) {
                $first = $seen[$ref];
                if ($data['duplicates'] === 'skip-identical' && $first['row'] === $row) { $duplicates++; continue; }
                $problem = 'Repeated reference, first seen on row '.$first['line'].'.';
            }
            if ($problem) $issues[] = ['line'=>$i+2,'reference'=>$ref,'reason'=>$problem];
            else {
                $seen[$ref] = ['line'=>$i+2,'row'=>$row];
                $accepted[] = ['line'=>$i+2,'row'=>$row];
            }
        }
        $existing = $this->matches($shop,(int)$branch->id,$domain,array_keys($seen));
        $results = [];
        foreach ($accepted as $item) {
            $row = $item['row']; $r = $existing[$row['reference']] ?? null; $changes = [];
            if ($r) foreach ($row as $key=>$value) {
                $actual = (string)$r[$key];
                if ($key === 'source_date' && strlen($value) === 10) $actual = substr($actual,0,10);
                if ($value !== $actual) $changes[$key] = ['file'=>$value,'record'=>$actual];
            }
            $results[] = ['line'=>$item['line'],'reference'=>$row['reference'],'fields'=>$changes,'state'=>$r ? ($changes ? 'Changed' : 'Matched') : 'Unmatched'];
        }
        if (!$accepted && !$issues) $issues[] = ['line'=>2,'reference'=>'','reason'=>'Add at least one row of record data.'];
        $importRows = [];
        $confirmToken = null;
        if ($request->boolean('prepare_import')) {
            if (count($map) !== count($this->columnsFor($domain))) {
                $issues[] = ['line'=>1,'reference'=>'','reason'=>'Map every template field for a historical import.'];
            } elseif (count($map) !== count($headings)) {
                $issues[] = ['line'=>1,'reference'=>'','reason'=>'This file has unmapped columns. Review them before using the historical import template.'];
            } else {
                $customers = $domain === 'repairs' ? DB::table('ra_customers')->where('ra_shop_id',$shop)
                    ->whereIn('id',array_column(array_column($accepted,'row'),'customer_id'))->pluck('id')->flip() : collect();
                foreach ($accepted as $i => $item) {
                    $row = $item['row'];
                    $reason = RaHistoricalRecordImport::issue($domain, $row, $customers->has($row['customer_id'] ?? ''));
                    if ($results[$i]['state'] === 'Changed') $reason = 'An existing record differs. Its history must be preserved.';
                    if ($reason) $issues[] = ['line'=>$item['line'],'reference'=>$row['reference'],'reason'=>$reason];
                    elseif ($results[$i]['state'] === 'Unmatched') $importRows[] = $row;
                }
            }
            if (!$issues && $importRows) {
                $p['rows'] = $importRows;
                $p['purpose'] = 'record-history-confirm';
                $confirmToken = Crypt::encryptString(json_encode($p,JSON_THROW_ON_ERROR));
            }
        }
        return $this->page($domain,['branch'=>$branch,'step'=>'preview','confirmToken'=>$confirmToken,'importRows'=>$importRows,'results'=>$results,'issues'=>$issues,'duplicates'=>$duplicates,
            'token'=>$request->input('token'),'headings'=>$headings,'chosen'=>$map,'policy'=>$data['duplicates']]);
    }

    public function confirm(Request $request, string $domain, RaHistoricalRecordImport $import)
    {
        $p = $this->token($request, $domain, 'record-history-confirm');
        $request->validate(['confirmed'=>'required|accepted']);
        $branch = $this->branch($request, $p['branch'], self::ROLES);
        $count = $import->apply($domain, $p['shop'], (int)$branch->id, $p['user'], $p['rows'], hash('sha256',$request->input('token')));
        $label = self::DEFINITIONS[$domain]['title'];
        return redirect()->route('ra.record-files.index',$domain)->with('message',
            $count ? "Imported {$count} records into {$label}." : 'This import was already completed.');
    }
}
