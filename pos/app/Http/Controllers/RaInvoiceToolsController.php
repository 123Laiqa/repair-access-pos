<?php

namespace App\Http\Controllers;

use App\Services\Customers\RaCustomerGroups;
use App\Services\Customers\RaPayMethods as M;
use App\Services\RaGiftCards;
use App\Services\RaRetailInvoiceLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The shop's own payment methods, and the sales list as a spreadsheet. */
class RaInvoiceToolsController extends Controller
{
    public function __construct(private RaGiftCards $access) {}

    private function shop(Request $r): int
    {
        [$shop] = $this->access->actor($r->user(), ['owner', 'manager']);
        abort_unless(M::enabled($shop), 403, 'Invoice tools are switched off for this shop.');
        return $shop;
    }

    public function methods(Request $r)
    {
        $shop = $this->shop($r);
        $used = DB::table('ra_payment_labels')->where('ra_shop_id', $shop)->whereNotNull('ra_payment_method_id')->groupBy('ra_payment_method_id')->selectRaw('ra_payment_method_id m, COUNT(*) n')->pluck('n', 'm');
        return view('ra.customer-tools.methods', ['methods' => M::all($shop, false), 'used' => $used]);
    }

    public function saveMethod(Request $r, ?int $id = null)
    {
        $shop = $this->shop($r);
        abort_if($id && !DB::table('ra_payment_methods')->where('ra_shop_id', $shop)->where('id', $id)->exists(), 404);
        $d = $r->validate(['name' => ['required', 'string', 'max:40', Rule::notIn(['Cash', 'Card', 'Bank transfer', 'Store credit', 'Gift card']), Rule::unique('ra_payment_methods')->where('ra_shop_id', $shop)->ignore($id)],
            'counts_as' => ['required', Rule::in(array_keys(M::COUNTS_AS))], 'active' => 'nullable|boolean'], ['name.unique' => 'You already have this payment method.', 'name.not_in' => 'The till already has this one.']);
        $row = ['name' => trim($d['name']), 'counts_as' => $d['counts_as'], 'active' => $id ? $r->boolean('active') : true, 'updated_at' => now()];
        if (!$id && M::all($shop)->count() >= 12) return back()->withErrors(['name' => 'You can have up to 12 of your own payment methods. Switch one off first.'])->withInput();
        if ($id) DB::table('ra_payment_methods')->where('id', $id)->update($row);
        else $id = DB::table('ra_payment_methods')->insertGetId($row + ['ra_shop_id' => $shop, 'created_at' => now()]);
        RaCustomerGroups::audit($shop, (int) $r->user()->id, 'payment_method.saved', ['method_id' => $id] + array_diff_key($row, ['updated_at' => 1]));
        return redirect()->route('ra.payment-methods')->with('message', 'Saved.');
    }

    public function export(Request $r)
    {
        $shop = $this->shop($r);
        $rows = app(RaRetailInvoiceLedger::class)->rows($r, 5000);
        RaCustomerGroups::audit($shop, (int) $r->user()->id, 'invoices.exported', ['sales' => $rows['rows']->count()]);
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $p = fn ($v) => $v === null ? 'Not checked' : number_format($v / 100, 2, '.', '');
            fputcsv($out, ['Sale', 'Date', 'Customer', 'Branch', 'Total GBP', 'Paid GBP', 'Refunded GBP', 'Balance due GBP', 'Status'], ',', '"', '');
            foreach ($rows['rows'] as $i) fputcsv($out, array_map([RaCustomerGroupsController::class, 'cell'], [$i['reference'], $i['issued_at'], $i['customer'], $i['branch'], $p($i['gross_pence']), $p($i['payments_pence']), $p($i['refunded_pence']), $p($i['is_account'] ? $i['balance_due_pence'] : 0), $i['state_label']]), ',', '"', '');
            if ($rows['more']) fputcsv($out, ['Only the newest 5,000 sales are in this file. Choose a shorter time for the rest.'], ',', '"', '');
            fclose($out);
        }, 'sales-'.now('Europe/London')->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
