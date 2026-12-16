<?php

namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Services\RaStocktake as S;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Stocktake while the till stays open: staff count, owners and managers start, post or cancel. */
class RaStocktakeController extends Controller
{
    private function staff(Request $r): object
    {
        abort_unless(S::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, ['owner', 'manager', 'cashier'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    private function lead(Request $r): object
    {
        $u = $this->staff($r);
        abort_unless(in_array($u->ra_role, ['owner', 'manager'], true), 403, 'Only owners and managers can start, post or cancel a stocktake.');
        return $u;
    }

    private function take(Request $r, int $id): object
    {
        $u = $r->user();
        $t = DB::table('ra_stocktakes')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($t, 404);
        abort_unless(RaBranch::availableTo($u)->whereKey($t->ra_branch_id)->exists(), 403);
        return $t;
    }

    public function index(Request $r)
    {
        $u = $this->staff($r);
        $branches = RaBranch::availableTo($u)->orderBy('name')->get(['id', 'name']);
        $takes = DB::table('ra_stocktakes as t')->join('ra_branches as b', 'b.id', '=', 't.ra_branch_id')->where('t.ra_shop_id', $u->ra_shop_id)
            ->whereIn('t.ra_branch_id', $branches->pluck('id'))->orderByDesc('t.id')->limit(50)->get(['t.*', 'b.name as branch_name']);
        return view('ra.stocktake.index', ['branches' => $branches, 'takes' => $takes, 'canLead' => in_array($u->ra_role, ['owner', 'manager'], true)]);
    }

    public function store(Request $r)
    {
        $u = $this->lead($r);
        $data = $r->validate(['branch_id' => 'required|integer', 'name' => 'required|string|max:120']);
        abort_unless(RaBranch::availableTo($u)->whereKey($data['branch_id'])->exists(), 403);
        $id = S::open((int) $u->ra_shop_id, (int) $data['branch_id'], $data['name'], (int) $u->id);
        return redirect()->route('ra.stocktake.show', $id)->with('message', 'Stocktake started. The till stays open while you count.');
    }

    public function show(Request $r, int $id)
    {
        $u = $this->staff($r);
        $t = $this->take($r, $id);
        return view('ra.stocktake.show', ['take' => $t, 'preview' => S::preview($t), 'canLead' => in_array($u->ra_role, ['owner', 'manager'], true),
            'branch' => DB::table('ra_branches')->where('id', $t->ra_branch_id)->value('name'), 'summary' => $t->summary ? json_decode($t->summary, true) : null]);
    }

    public function count(Request $r, int $id)
    {
        $u = $this->staff($r);
        $t = $this->take($r, $id);
        $data = $r->validate(['code' => 'required|string|max:120', 'quantity' => 'nullable|integer|min:0|max:100000', 'mode' => 'nullable|in:add,set']);
        $mode = $data['mode'] ?? 'add';
        $message = S::count($t, $data['code'], (int) ($data['quantity'] ?? ($mode === 'add' ? 1 : 0)), $mode, (int) $u->id);
        return redirect()->route('ra.stocktake.show', $t->id)->with('message', $message)->with('lastMode', $mode);
    }

    public function post(Request $r, int $id)
    {
        $u = $this->lead($r);
        $t = $this->take($r, $id);
        $r->validate(['confirm' => 'accepted']);
        $summary = S::post($t, (int) $u->id);
        return redirect()->route('ra.stocktake.show', $t->id)->with('message', 'Stocktake posted: '.count($summary['changed']).' product(s) adjusted.');
    }

    public function cancel(Request $r, int $id)
    {
        $u = $this->lead($r);
        S::cancel($this->take($r, $id), (int) $u->id);
        return redirect()->route('ra.stocktake.index')->with('message', 'Stocktake cancelled. Stock was not changed.');
    }
}
