<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RaCorporateFinanceHandoverController extends Controller
{
    private function shop(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager'], true) && $user->ra_shop_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        abort_unless(Schema::hasTable('ra_corporate_invoice_preparations') && Schema::hasTable('ra_corporate_finance_handovers'), 503);
        return (int) $user->ra_shop_id;
    }

    private function rows(int $shop, Request $request)
    {
        $q = DB::table('ra_corporate_invoice_preparations as p')
            ->join('ra_corporate_batches as b', function ($j) { $j->on('b.id', '=', 'p.batch_id')->on('b.shop_id', '=', 'p.shop_id'); })
            ->join('ra_corporate_accounts as a', function ($j) { $j->on('a.id', '=', 'b.account_id')->on('a.shop_id', '=', 'p.shop_id'); })
            ->leftJoin('ra_corporate_finance_handovers as h', function ($j) { $j->on('h.preparation_id', '=', 'p.id')->on('h.shop_id', '=', 'p.shop_id'); })
            ->where('p.shop_id', $shop)
            ->select('p.*', 'h.id as handover_id', 'h.handover_reference', 'h.handed_to', 'h.handed_at', 'h.note as handover_note');
        if ($request->filled('q')) {
            $needle = '%' . addcslashes(trim((string) $request->query('q')), '%_\\') . '%';
            $q->where(function ($sub) use ($needle) {
                $sub->where('p.internal_reference', 'like', $needle)
                    ->orWhere('p.billing_name', 'like', $needle)
                    ->orWhere('p.customer_reference', 'like', $needle);
            });
        }
        if ($request->query('state') === 'handed_over') $q->whereNotNull('h.id');
        elseif ($request->query('state') === 'pending') $q->whereNull('h.id');
        return $q->orderByDesc('p.id');
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        $data = $request->validate(['q' => 'nullable|string|max:120', 'state' => 'nullable|in:all,pending,handed_over']);
        $records = $this->rows($shop, $request)->paginate(30)->withQueryString();
        return view('ra.corporate.finance_register', compact('records'));
    }

    public function export(Request $request)
    {
        $shop = $this->shop($request);
        $request->validate(['q' => 'nullable|string|max:120', 'state' => 'nullable|in:all,pending,handed_over']);
        $query = $this->rows($shop, $request);
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Internal preparation reference','Batch ID','Billing name','Currency','Net minor','Indicative VAT minor','Gross minor','Prepared at','Handover reference','Handed to','Handed at','Notice']);
            foreach ($query->cursor() as $p) {
                $safe = static function ($s) { $s = (string) ($s ?? ''); return preg_match('/^[\x00-\x20]*[=+@\-]/', $s) ? "'" . $s : $s; };
                fputcsv($out, [$safe($p->internal_reference),$p->batch_id,$safe($p->billing_name),$p->currency,$p->net_minor,$p->vat_minor,$p->gross_minor,$p->prepared_at,$safe($p->handover_reference),$safe($p->handed_to),$p->handed_at,'Internal only; not an issued invoice']);
            }
            fclose($out);
        }, 'corporate-finance-register-' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function handover(Request $request, int $id)
    {
        $shop = $this->shop($request);
        $data = $request->validate([
            'handed_to' => 'required|string|min:2|max:180',
            'handover_reference' => 'required|string|min:3|max:120',
            'note' => 'required|string|min:8|max:2000',
        ]);
        DB::transaction(function () use ($request, $shop, $id, $data) {
            $record = DB::table('ra_corporate_invoice_preparations')->where('shop_id', $shop)->where('id', $id)->lockForUpdate()->first();
            abort_unless($record && $record->status === 'prepared_not_issued', 422, 'Only an internal, non-issued preparation may be handed over.');
            abort_if(DB::table('ra_corporate_finance_handovers')->where('preparation_id', $id)->exists(), 422, 'Already handed over.');
            DB::table('ra_corporate_finance_handovers')->insert([
                'shop_id' => $shop, 'preparation_id' => $id, 'batch_id' => $record->batch_id,
                'handover_reference' => $data['handover_reference'], 'handed_to' => $data['handed_to'],
                'note' => $data['note'], 'actor_id' => $request->user()->id,
                'handed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        return redirect()->route('ra.corporate.finance.register')->with('message', 'Internal handover logged. No invoice issued or ledger entry posted.');
    }
}
