<?php

namespace App\Http\Controllers;

use App\Services\RaServiceQuote;
use App\Services\RaWebsiteHome;
use App\Support\RaStorefrontPreview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Owner screen: landing-page slides and sections, repair option wording, coverage labels, repair payment terms. */
final class RaWebsiteHomeController extends Controller
{
    public function __construct(private RaWebsiteHome $home) {}

    private function shop(Request $r): int
    {
        $u = $r->user();
        abort_unless($u && !$u->trashed() && $u->ra_role === 'owner' && $u->ra_status === 'active', 403);
        abort_unless(RaWebsiteHome::installed() && (RaWebsiteHome::homeEnabled() || RaWebsiteHome::repairModesEnabled()), 404);
        $shop = (int) $u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        return $shop;
    }

    public function index(Request $r)
    {
        $shop = $this->shop($r);
        $channel = array_key_exists((string) $r->query('page'), RaWebsiteHome::CHANNELS + ['repair_options' => 1]) ? (string) $r->query('page') : 'repair';
        $methods = app(RaServiceQuote::class)->methods($shop)['repair'];
        return view('ra.website.home-content', [
            'page' => $channel, 'state' => $this->home->state($shop), 'methodText' => $this->home->methodText($shop), 'methods' => $methods,
            'coverage' => ['collect_my_device' => $this->home->coverageRows($shop, 'collect_my_device'), 'fix_at_my_address' => $this->home->coverageRows($shop, 'fix_at_my_address')],
            'klarna' => $this->home->paymentTerms($shop), 'klarnaBlocker' => $this->home->klarnaBlocker($shop),
            'homeOn' => RaWebsiteHome::homeEnabled(), 'repairOn' => RaWebsiteHome::repairModesEnabled(),
            'previewUrl' => RaStorefrontPreview::enabled() ? RaStorefrontPreview::url($shop) : null,
        ]);
    }

    public function saveChannel(Request $r, string $channel)
    {
        $shop = $this->shop($r);
        abort_unless(isset(RaWebsiteHome::CHANNELS[$channel]), 404);
        $r->validate(['revision' => 'required|integer|min:0', 'slides' => 'sometimes|array|max:12', 'sections' => 'sometimes|array']);
        $this->home->save($shop, $channel, $r->only(['slides', 'sections', 'revision']), $r->user()->id);
        return redirect()->route('ra.website.home-content', ['page' => $channel])->with('message', RaWebsiteHome::CHANNELS[$channel].' page saved.');
    }

    public function saveRepair(Request $r)
    {
        $shop = $this->shop($r);
        $r->validate(['methods' => 'sometimes|array', 'coverage' => 'sometimes|array']);
        DB::transaction(function () use ($r, $shop) {
            $this->home->saveMethodText($shop, (array) $r->input('methods', []), $r->user()->id);
            $this->home->saveCoverageLabels($shop, (array) $r->input('coverage', []), $r->user()->id);
        });
        return redirect()->route('ra.website.home-content', ['page' => 'repair_options'])->with('message', 'Repair options saved.');
    }

    public function saveKlarna(Request $r)
    {
        $shop = $this->shop($r);
        $this->home->savePaymentTerms($shop, (array) $r->input('klarna', []), $r->user()->id);
        return redirect()->route('ra.website.home-content', ['page' => 'repair_options'])->with('message', 'Repair payment terms saved.');
    }
}
