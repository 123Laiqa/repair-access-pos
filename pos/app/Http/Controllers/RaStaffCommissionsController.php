<?php

namespace App\Http\Controllers;

use App\Services\RaGiftCards;
use App\Services\RaStaffCommissions;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** Staff commissions: report screen (with owner rate rules) and JSON endpoints. */
class RaStaffCommissionsController extends Controller
{
    public function __construct(private RaStaffCommissions $commissions, private RaGiftCards $access) {}

    public function rules(Request $r)
    {
        [$shop] = $this->access->actor($r->user(), ['owner']);
        return response()->json(['enabled' => $this->commissions->enabled($shop), 'rules' => $this->commissions->rules($shop)]);
    }

    public function saveRule(Request $r)
    {
        [$shop] = $this->access->actor($r->user(), ['owner']);
        $this->commissions->requireOn($shop);
        $data = $r->validate(['user_id' => 'nullable|integer', 'rate_percent' => ['required', 'regex:/^\d{1,2}(\.\d{1,2})?$/'],
            'sale_type' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(RaStaffCommissions::TYPES))]]);
        abort_if(!empty($data['sale_type']) && !\App\Services\Staff\RaAccountTools::enabled($shop), 422, 'Rates by type of sale are switched off for this shop.');
        [$whole, $frac] = array_pad(explode('.', $data['rate_percent']), 2, '0');
        $bps = (int) $whole * 100 + (int) str_pad(substr($frac, 0, 2), 2, '0');
        abort_unless($bps <= 5000, 422, 'A commission rate can be at most 50%.');
        return response()->json($this->commissions->saveRule($shop, (int) $r->user()->id, isset($data['user_id']) ? (int) $data['user_id'] : null, $bps, $data['sale_type'] ?? null), 201);
    }

    public function endRule(Request $r, int $rule)
    {
        [$shop] = $this->access->actor($r->user(), ['owner']);
        $this->commissions->requireOn($shop);
        $this->commissions->endRule($shop, (int) $r->user()->id, $rule);
        return back()->with('message', 'Rate removed. It no longer applies to new sales.');
    }

    /** Pay period: ?period=YYYY-MM, or ?from=YYYY-MM-DD&to=YYYY-MM-DD (inclusive). Managers see their branches only. */
    public function report(Request $r)
    {
        [$shop, $branches] = $this->access->actor($r->user(), ['owner', 'manager']);
        $this->commissions->requireOn($shop);
        $data = $r->validate(['period' => 'nullable|date_format:Y-m', 'from' => 'nullable|date_format:Y-m-d|required_with:to',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from|required_with:from']);
        $tz = config('app.timezone');
        if (!empty($data['from'])) {
            $from = CarbonImmutable::parse($data['from'], $tz)->startOfDay();
            $to = CarbonImmutable::parse($data['to'], $tz)->startOfDay()->addDay();
        } else {
            $from = CarbonImmutable::parse(($data['period'] ?? now()->format('Y-m')).'-01', $tz)->startOfDay();
            $to = $from->addMonth();
        }
        abort_if($from->diffInDays($to) > 370, 422, 'Choose a period of up to a year.');
        $report = $this->commissions->report($shop, $from, $to, $r->user()->ra_role === 'owner' ? null : $branches->all());
        if ($r->expectsJson()) return response()->json($report);
        $owner = $r->user()->ra_role === 'owner';
        return view('ra.extras.commissions', ['report' => $report, 'owner' => $owner, 'period' => $data['period'] ?? null, 'byType' => \App\Services\Staff\RaAccountTools::enabled($shop),
            'rules' => $owner ? $this->commissions->rules($shop) : [],
            'staff' => $owner ? \Illuminate\Support\Facades\DB::table('users')->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']) : collect()]);
    }
}
