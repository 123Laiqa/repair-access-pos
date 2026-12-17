<?php

namespace App\Http\Controllers;

use App\Services\RaPaidOffline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Super Admin → Paid offline customers: who can sign up without the online card step, and which shops are never charged automatically. */
class RaPaidOfflineController extends Controller
{
    public function __construct(private RaPaidOffline $offline) {}

    private function admin(Request $r): int
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
        abort_unless(RaPaidOffline::available(), 404);
        return (int) $u->id;
    }

    public function index(Request $r)
    {
        $this->admin($r);
        $listed = DB::table(RaPaidOffline::TABLE)->whereNotNull('ra_shop_id')->pluck('ra_shop_id')->all();
        $shops = DB::table('ra_shops')->whereNotIn('id', $listed)->orderBy('name')->get(['id', 'name']);
        return view('ra.admin_paid_offline', ['rows' => $this->offline->rows(), 'shops' => $shops]);
    }

    public function add(Request $r)
    {
        $actor = $this->admin($r);
        $d = $r->validate(['domain' => 'required|string|max:190', 'email' => 'nullable|email|max:255', 'note' => 'nullable|string|max:255']);
        $row = $this->offline->add($d['domain'], $d['email'] ?? null, $d['note'] ?? null, $actor);
        return redirect()->route('ra.admin.billing.offline')->with('message', "{$row->domain} can now sign up without the online card step.");
    }

    public function entry(Request $r, int $id)
    {
        $actor = $this->admin($r);
        $on = $r->validate(['enabled' => 'required|in:0,1'])['enabled'] === '1';
        $this->offline->setEntry($id, $on, $actor);
        return redirect()->route('ra.admin.billing.offline')->with('message', $on ? 'Paid offline is on.' : 'Paid offline is off.');
    }

    public function shop(Request $r)
    {
        $actor = $this->admin($r);
        $d = $r->validate(['enabled' => 'required|in:0,1', 'shop' => 'required|integer|min:1']);
        $on = $d['enabled'] === '1';
        $shop = (int) $d['shop'];
        $this->offline->setShop($shop, $on, $actor);
        return redirect()->route('ra.admin.billing.offline')->with('message', $on ? 'Paid offline is on for that shop.' : 'Paid offline is off for that shop.');
    }
}
