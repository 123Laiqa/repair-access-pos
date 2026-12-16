<?php

namespace App\Http\Controllers;

use App\Services\RaCustomerNotifyPrefs;
use App\Services\RaCustomerRecords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Staff record how a customer wants repair updates, from the customer record page. */
class RaCustomerNotifyPrefsController extends Controller
{
    public function update(Request $request, int $customer)
    {
        abort_unless(RaCustomerNotifyPrefs::available(), 404);
        abort_unless(app(RaCustomerRecords::class)->canManage($request), 403);
        $shop = (int) $request->user()->ra_shop_id;
        abort_unless(DB::table('ra_customers')->where('id', $customer)->where('ra_shop_id', $shop)->whereNull('erased_at')->exists(), 404);
        $data = $request->validate(['email' => 'nullable|boolean', 'sms' => 'nullable|boolean', 'whatsapp' => 'nullable|boolean']);
        RaCustomerNotifyPrefs::save($shop, $customer, $data, (int) $request->user()->id);
        return redirect()->route('ra.customer-records.show', $customer)->with('message', 'Repair update choices saved.');
    }
}
