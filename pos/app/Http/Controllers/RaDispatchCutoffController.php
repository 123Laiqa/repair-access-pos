<?php

namespace App\Http\Controllers;

use App\Services\RaDispatchCutoff;
use App\Services\RaGiftCards;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Owner settings for dispatch cut-offs and closures, plus a dispatch-day preview. JSON; screen design pending approval. */
class RaDispatchCutoffController extends Controller
{
    public function __construct(private RaDispatchCutoff $cutoffs, private RaGiftCards $access) {}

    private function branch(Request $r, array $roles): array
    {
        [$shop, $branches] = $this->access->actor($r->user(), $roles);
        $b = (int) $r->input('branch_id', $r->route('branch'));
        abort_unless($branches->contains($b), 403, 'Branch access denied.');
        return [$shop, $b];
    }

    public function index(Request $r)
    {
        [$shop, $branches] = $this->access->actor($r->user(), ['owner', 'manager']);
        if (!$r->expectsJson()) {
            return view('ra.extras.dispatch_cutoffs', [
                'services' => RaDispatchCutoff::SERVICES, 'owner' => $r->user()->ra_role === 'owner',
                'branches' => DB::table('ra_branches')->whereIn('id', $branches->all())->orderBy('name')->get(['id', 'name']),
                'cutoffs' => DB::table('ra_dispatch_cutoffs')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->get()->keyBy(fn ($c) => $c->ra_branch_id.':'.$c->service),
                'closures' => DB::table('ra_branch_closures')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)
                    ->where('closed_on', '>=', now()->toDateString())->orderBy('closed_on')->get()->groupBy('ra_branch_id'),
            ]);
        }
        return response()->json([
            'services' => RaDispatchCutoff::SERVICES,
            'cutoffs' => DB::table('ra_dispatch_cutoffs')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->orderBy('ra_branch_id')->get(),
            'closures' => DB::table('ra_branch_closures')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)
                ->where('closed_on', '>=', now()->subDay()->toDateString())->orderBy('closed_on')->get(),
        ]);
    }

    public function save(Request $r)
    {
        [$shop, $branch] = $this->branch($r, ['owner']);
        $d = $r->validate(['service' => ['required', Rule::in(array_keys(RaDispatchCutoff::SERVICES))],
            'cutoff_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'], 'dispatch_weekdays' => 'required|array|min:1|max:7',
            'dispatch_weekdays.*' => 'integer|between:1,7', 'timezone' => 'nullable|timezone:all', 'enabled' => 'sometimes|boolean']);
        return response()->json($this->cutoffs->save($shop, $branch, (int) $r->user()->id, $d['service'], $d));
    }

    public function addClosure(Request $r)
    {
        [$shop, $branch] = $this->branch($r, ['owner', 'manager']);
        $d = $r->validate(['closed_on' => 'required|date_format:Y-m-d|after_or_equal:today', 'reason' => 'nullable|string|max:120']);
        DB::table('ra_branch_closures')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'closed_on' => $d['closed_on'],
            'reason' => $d['reason'] ?? null, 'created_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['branch_id' => $branch, 'closed_on' => $d['closed_on']], 201);
    }

    public function removeClosure(Request $r)
    {
        [$shop, $branch] = $this->branch($r, ['owner', 'manager']);
        $d = $r->validate(['closed_on' => 'required|date_format:Y-m-d']);
        DB::table('ra_branch_closures')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('closed_on', $d['closed_on'])->delete();
        return response()->json(['branch_id' => $branch, 'closed_on' => $d['closed_on'], 'removed' => true]);
    }

    public function preview(Request $r)
    {
        [, $branch] = $this->branch($r, ['owner', 'manager', 'cashier']);
        $d = $r->validate(['service' => 'required|string|max:30', 'at' => 'nullable|date']);
        return response()->json($this->cutoffs->dispatchDay($branch, $d['service'], isset($d['at']) ? CarbonImmutable::parse($d['at']) : null));
    }
}
