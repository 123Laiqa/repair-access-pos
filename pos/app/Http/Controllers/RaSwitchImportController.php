<?php

namespace App\Http\Controllers;

use App\Services\Switching\RaSwitchImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Owner-only: bring customers, repair tickets, products and stock, and past invoices over from another POS. */
class RaSwitchImportController extends RaOperationsController
{
    private const ROLES = ['owner'];

    private function shopId(Request $request): int
    {
        abort_unless(config('ra_switch_import.enabled'), 404);
        return $this->member($request, self::ROLES);
    }

    private function import(int $shop, int $id): object
    {
        $import = DB::table('ra_switch_imports')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($import, 404);
        return $import;
    }

    public function index(Request $request)
    {
        $shop = $this->shopId($request);
        $imports = DB::table('ra_switch_imports')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(20)
            ->get(['id', 'kind', 'source_system', 'file_name', 'status', 'result', 'created_at', 'imported_at']);
        return view('ra.switch-import.index', [
            'imports' => $imports, 'branches' => $this->branches($request, self::ROLES),
            'systems' => RaSwitchImport::SYSTEMS, 'kinds' => RaSwitchImport::KINDS, 'fields' => RaSwitchImport::FIELDS,
        ]);
    }

    public function template(Request $request, string $kind)
    {
        $this->shopId($request);
        $headings = array_map(fn ($f) => $f[0], RaSwitchImport::FIELDS[$kind]);
        return response()->streamDownload(function () use ($headings) {
            $out = fopen('php://output', 'wb');
            fputcsv($out, array_values($headings), ',', '"', '');
            fclose($out);
        }, 'switch-'.$kind.'-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function upload(Request $request, RaSwitchImport $service)
    {
        $shop = $this->shopId($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(RaSwitchImport::KINDS))],
            'source_system' => ['required', Rule::in(array_keys(RaSwitchImport::SYSTEMS))],
            'branch_id' => 'nullable|integer|required_if:kind,tickets,products',
            'file' => 'required|file|max:'.config('ra_switch_import.max_file_kb'),
        ]);
        $branch = in_array($data['kind'], RaSwitchImport::BRANCH_KINDS, true) ? $this->branch($request, (int) $data['branch_id'], self::ROLES) : null;
        $read = $service->read($request->file('file'));
        $mapping = $service->suggestMapping($data['kind'], $read['headings']);
        $id = DB::table('ra_switch_imports')->insertGetId([
            'ra_shop_id' => $shop, 'user_id' => $request->user()->id, 'ra_branch_id' => $branch?->id,
            'kind' => $data['kind'], 'source_system' => $data['source_system'],
            'file_name' => mb_substr(basename((string) $request->file('file')->getClientOriginalName()), 0, 190),
            'headings' => json_encode($read['headings']), 'rows' => json_encode($read['rows']),
            'dropped_columns' => json_encode($read['dropped']), 'mapping' => json_encode($mapping),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return redirect()->route('ra.switch.show', $id)->with('message',
            'File uploaded. Check the columns and the preview below. Nothing has been imported yet.');
    }

    public function show(Request $request, int $id, RaSwitchImport $service)
    {
        $import = $this->import($this->shopId($request), $id);
        $view = ['import' => $import, 'systems' => RaSwitchImport::SYSTEMS, 'kinds' => RaSwitchImport::KINDS,
            'fields' => RaSwitchImport::FIELDS[$import->kind], 'states' => RaSwitchImport::STATES,
            'headings' => json_decode($import->headings, true), 'dropped' => json_decode((string) $import->dropped_columns, true) ?: [],
            'branch' => $import->ra_branch_id ? DB::table('ra_branches')->where('id', $import->ra_branch_id)->value('name') : null];
        if ($import->status === 'uploaded') {
            $view += ['mapping' => $service->mapping($import), 'statuses' => $service->statuses($import),
                'statusMap' => $service->statusMap($import), 'plan' => $service->plan($import), 'version' => $service->version($import)];
        } else {
            $view['result'] = json_decode((string) $import->result, true) ?: [];
        }
        return view('ra.switch-import.show', $view);
    }

    public function mapping(Request $request, int $id)
    {
        $shop = $this->shopId($request);
        $import = $this->import($shop, $id);
        if ($import->status !== 'uploaded') throw ValidationException::withMessages(['map' => 'This file has already been imported.']);
        $fields = array_keys(RaSwitchImport::FIELDS[$import->kind]);
        $max = count(json_decode($import->headings, true)) - 1;
        $rules = ['map' => 'array', 'status_map' => 'nullable|array|max:100', 'status_map.*.source' => 'nullable|string|max:4000',
            'status_map.*.state' => ['required', Rule::in(array_keys(RaSwitchImport::STATES))]];
        foreach ($fields as $f) $rules['map.'.$f] = 'nullable|integer|min:0|max:'.$max;
        $data = $request->validate($rules);
        $map = array_map('intval', array_filter($data['map'] ?? [], fn ($v) => $v !== null && $v !== ''));
        if (count($map) !== count(array_unique($map))) throw ValidationException::withMessages(['map' => 'Each column can only fill one field.']);
        if (!isset($map['source_id'])) throw ValidationException::withMessages(['map' => 'Choose the column with the '.RaSwitchImport::idLabel($import->kind).'.']);
        $statusMap = [];
        foreach ($data['status_map'] ?? [] as $pair) $statusMap[(string) ($pair['source'] ?? '')] = $pair['state'];
        DB::table('ra_switch_imports')->where('id', $id)->update([
            'mapping' => json_encode($map), 'status_map' => json_encode($statusMap), 'updated_at' => now()->addSecond(),
        ]);
        return redirect()->route('ra.switch.show', $id)->with('message', 'Column choices saved. Check the updated preview.');
    }

    public function confirm(Request $request, int $id, RaSwitchImport $service)
    {
        $shop = $this->shopId($request);
        $import = $this->import($shop, $id);
        $data = $request->validate(['confirmed' => 'accepted', 'version' => 'required|string|size:64']);
        $result = $service->apply($id, $shop, (int) $request->user()->id, $data['version']);
        $parts = array_filter([
            $result['customers'] ? $result['customers'].' new customers' : null,
            $result['tickets'] ? $result['tickets'].' repair tickets' : null,
            ($result['products'] ?? 0) ? $result['products'].' products ('.($result['stock_units'] ?? 0).' items in stock)' : null,
            ($result['invoices'] ?? 0) ? $result['invoices'].' past invoices' : null,
            $result['matched'] ? $result['matched'].' '.($import->kind === 'products' ? 'products' : 'customers').' matched to ones you already had' : null,
        ]);
        return redirect()->route('ra.switch.show', $id)->with('message',
            $parts ? 'Imported '.implode(', ', $parts).'.' : 'Nothing new to import. Every row was already brought over or needs fixing.');
    }

    public function invoices(Request $request)
    {
        $shop = $this->shopId($request);
        $search = trim((string) $request->query('q', ''));
        $query = DB::table('ra_switch_invoices as i')->leftJoin('ra_customers as c', function ($j) {
            $j->on('c.id', '=', 'i.ra_customer_id')->on('c.ra_shop_id', '=', 'i.ra_shop_id');
        })->where('i.ra_shop_id', $shop);
        if ($search !== '') {
            $like = '%'.addcslashes(mb_substr($search, 0, 80), '%_\\').'%';
            $query->where(fn ($q) => $q->where('i.source_id', 'like', $like)->orWhere('c.name', 'like', $like));
        }
        $invoices = $query->orderByDesc('i.issued_at')->orderByDesc('i.id')
            ->select(['i.id', 'i.source_system', 'i.source_id', 'i.issued_at', 'i.total_pence', 'i.paid_pence', 'i.status', 'i.items', 'c.name as customer_name'])
            ->paginate(50)->withQueryString();
        return view('ra.switch-import.invoices', ['invoices' => $invoices, 'systems' => RaSwitchImport::SYSTEMS, 'search' => $search]);
    }

    public function discard(Request $request, int $id)
    {
        $shop = $this->shopId($request);
        $import = $this->import($shop, $id);
        if ($import->status === 'uploaded') DB::table('ra_switch_imports')->where('id', $id)->delete();
        return redirect()->route('ra.switch.index')->with('message', 'The uploaded file was removed. Nothing was imported from it.');
    }
}
