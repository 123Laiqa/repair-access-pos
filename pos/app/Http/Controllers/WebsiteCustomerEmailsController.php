<?php

namespace App\Http\Controllers;

use App\Services\WebsiteReceiptPreferences as Receipts;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class WebsiteCustomerEmailsController extends Controller
{
    private function shop(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && !$user->trashed() && $user->ra_role === 'owner' && $user->ra_status === 'active', 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        abort_unless(Schema::hasTable(Receipts::TABLE), 503, 'Website email settings are being installed.');
        abort_unless(RaShopFeatures::allows($shop, Receipts::FEATURE), 403);
        return $shop;
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        $rows = [];
        foreach (Receipts::KINDS as $kind => $name) {
            $rows[$kind] = Receipts::row($shop, $kind);
        }
        return view('ra.website.customer-emails', ['rows' => $rows, 'labels' => Receipts::KINDS]);
    }

    public function update(Request $request, string $kind)
    {
        $shop = $this->shop($request);
        abort_unless(isset(Receipts::KINDS[$kind]), 404);
        $input = $request->validate([
            'enabled' => ['required','boolean'], 'revision' => ['required','integer','min:0','max:2147483646'],
            'issue_on_save' => ['sometimes','boolean'],
            'subject_prefix' => ['nullable','string','max:70','not_regex:/[[:cntrl:]<>]/u'],
            'message' => ['nullable','string','max:700','not_regex:/[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u'],
        ]);
        Receipts::save($shop, $kind, $input);
        return redirect()->route('ra.website.customer-emails')->with('status', Receipts::KINDS[$kind].' email saved.');
    }
}
