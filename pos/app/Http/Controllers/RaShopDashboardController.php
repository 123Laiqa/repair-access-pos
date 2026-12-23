<?php

namespace App\Http\Controllers;

use App\Services\RaGiftCards;
use App\Services\RaStaffHours as H;
use App\Services\Reports\RaShopDashboard as D;
use App\Services\Reports\RaShopReports;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The shop's dashboard, monthly targets and business figures. */
class RaShopDashboardController extends Controller
{
    public function __construct(private D $board, private RaGiftCards $access) {}

    /** @return array{int, array<int, string>, bool} shop, the branches this person may see, whether they are the owner */
    private function actor(Request $r): array
    {
        [$shop, $ids] = $this->access->actor($r->user(), ['owner', 'manager']);
        abort_unless(D::enabled($shop), 403, 'The dashboard is switched off for this shop.');
        return [$shop, DB::table('ra_branches')->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all(), $r->user()->ra_role === 'owner'];
    }

    private function period(Request $r, array $branches, bool $owner, string $first): array
    {
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'branch' => 'nullable|integer', 'staff' => 'nullable|integer']);
        $chips = D::chips();
        [$from, $to] = [$d['from'] ?? $chips[$first][0], $d['to'] ?? $chips[$first][1]];
        if ($from > $to) $to = $from;
        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > 370) throw ValidationException::withMessages(['from' => 'Choose a period of up to a year.']);
        $branch = (int) ($d['branch'] ?? 0) ?: null;
        abort_if($branch && !isset($branches[$branch]), 403);
        return [$from, $to, $branch, $branch ? [$branch] : ($owner ? null : array_keys($branches)), $chips, (int) ($d['staff'] ?? 0) ?: null];
    }

    public function show(Request $r)
    {
        [$shop, $branches, $owner] = $this->actor($r);
        [$from, $to, $branch, $scope, $chips, $staff] = $this->period($r, $branches, $owner, 'Today');
        $people = DB::table('users')->where('ra_shop_id', $shop)->whereNull('deleted_at')->whereIn('ra_role', ['owner', 'manager', 'cashier'])
            ->when(!$owner, fn ($q) => $q->where(fn ($w) => $w->where('id', $r->user()->id)->orWhereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->select('user_id'))))->orderBy('name')->pluck('name', 'id')->all();
        abort_if($staff && !isset($people[$staff]), 404);
        $layout = D::layout((int) $r->user()->id);
        $before = $this->board->tiles($shop, ...[...D::before($from, $to), $scope, $staff, $owner]);
        $tiles = $this->board->tiles($shop, $from, $to, $scope, $staff, $owner);
        $widgets = [];
        foreach ($layout['order'] as $k) if (!in_array($k, $layout['hidden'], true)) $widgets[$k] = $this->board->widget($k, $shop, $from, $to, $scope, $staff);
        $month = CarbonImmutable::now(H::TZ)->startOfMonth()->toDateString();
        $goals = $staff ? [] : D::targets($shop, (int) $branch, $month);
        return response()->view('ra.dashboard.show', compact('from', 'to', 'branch', 'branches', 'chips', 'staff', 'people', 'tiles', 'before', 'layout', 'widgets', 'goals') + ['reports' => RaShopReports::enabled($shop),
            'progress' => $goals && ($owner || $branch) ? $this->board->actuals($shop, $month, CarbonImmutable::now(H::TZ)->toDateString(), $scope) : [], 'pace' => D::pace($month)])->header('Cache-Control', 'private, no-store');
    }

    /** Each person keeps their own arrangement. */
    public function layout(Request $r)
    {
        $this->actor($r);
        $in = ['array', 'max:20'];
        $keys = [Rule::in(array_keys(D::WIDGETS)), 'distinct'];
        $d = $r->validate(['reset' => 'nullable|boolean', 'order' => $in, 'order.*' => $keys, 'closed' => $in, 'closed.*' => $keys, 'hidden' => $in, 'hidden.*' => $keys]);
        if ($r->boolean('reset')) DB::table('ra_dashboard_views')->where('user_id', $r->user()->id)->delete();
        else DB::table('ra_dashboard_views')->upsert([['user_id' => $r->user()->id, 'layout' => json_encode(['order' => $d['order'] ?? [], 'closed' => $d['closed'] ?? [], 'hidden' => $d['hidden'] ?? []]), 'created_at' => now(), 'updated_at' => now()]], ['user_id'], ['layout', 'updated_at']);
        return $r->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    private function month(?string $m): CarbonImmutable
    {
        $n = CarbonImmutable::now(H::TZ)->startOfMonth();
        return $m && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $m) ? CarbonImmutable::parse($m.'-01', H::TZ) : $n;
    }

    public function targets(Request $r)
    {
        [$shop, $branches, $owner] = $this->actor($r);
        $m = $this->month($r->query('month'));
        // Whole shop first, then each branch. A shop with one branch only needs the whole shop.
        $rows = $owner ? [0 => count($branches) > 1 ? 'Whole shop' : 'Your shop'] : [];
        if (count($branches) > 1 || !$owner) $rows += $branches;
        $now = CarbonImmutable::now(H::TZ);
        $end = $m->endOfMonth()->min($now)->toDateString();
        $out = [];
        foreach ($rows as $id => $name) $out[$id] = ['name' => $name, 'targets' => $t = D::targets($shop, $id, $m->toDateString()), 'done' => $t && $m <= $now ? $this->board->actuals($shop, $m->toDateString(), $end, $id ? [$id] : null) : []];
        return response()->view('ra.dashboard.targets', ['rows' => $out, 'month' => $m, 'pace' => D::pace($m->toDateString()), 'editing' => $r->has('edit') && isset($out[(int) $r->query('edit')]) ? (int) $r->query('edit') : null])->header('Cache-Control', 'private, no-store');
    }

    public function saveTargets(Request $r)
    {
        [$shop, $branches, $owner] = $this->actor($r);
        $d = $r->validate(['branch' => 'required|integer|min:0', 'month' => ['required', 'regex:/^20\d\d-(0[1-9]|1[0-2])$/D'], 'targets' => 'required|array', 'targets.*' => ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/']], ['targets.*.regex' => 'Use numbers only, such as 5000.']);
        $branch = (int) $d['branch'];
        abort_unless($branch ? isset($branches[$branch]) : $owner, 403);
        $m = $this->month($d['month'])->toDateString();
        $now = D::targets($shop, $branch, $m);
        DB::transaction(function () use ($d, $r, $shop, $branch, $m, $now) {
            $changed = [];
            foreach (D::METRICS as $k => [, $money]) {
                if (!array_key_exists($k, $d['targets']) || ($k === 'customers' && $branch)) continue;
                $v = (int) round((float) ($d['targets'][$k] ?? 0) * ($money ? 100 : 1));
                if ($v === ($now[$k] ?? 0)) continue;
                DB::table('ra_shop_targets')->upsert([['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'metric' => $k, 'month' => $m, 'amount' => $v, 'set_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]], ['ra_shop_id', 'ra_branch_id', 'metric', 'month'], ['amount', 'set_by', 'updated_at']);
                $changed[$k] = $v;
            }
            if ($changed) DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $r->user()->id, 'action' => 'targets.saved', 'details' => json_encode(['branch_id' => $branch ?: null, 'month' => $m, 'targets' => $changed]), 'created_at' => now(), 'updated_at' => now()]);
        });
        return redirect()->route('ra.dashboard.targets', ['month' => $d['month']])->with('message', 'Targets saved.');
    }

    public function business(Request $r)
    {
        [$shop, $branches, $owner] = $this->actor($r);
        [$from, $to, $branch, $scope, $chips] = $this->period($r, $branches, $owner, 'This month');
        [$a, $b] = D::before($from, $to);
        return response()->view('ra.dashboard.business', compact('from', 'to', 'branch', 'branches', 'chips', 'a', 'b') + ['now' => $this->board->business($shop, $from, $to, $scope), 'was' => $this->board->business($shop, $a, $b, $scope)])->header('Cache-Control', 'private, no-store');
    }
}
