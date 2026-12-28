<?php

namespace App\Http\Controllers;

use App\Services\Printing\RaPrintAgent as Agent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Batch 9: print agent screens, "send to shop printer" buttons and the agent's own two API calls. */
class RaPrintAgentController extends Controller
{
    private function shopUser(Request $r, array $roles): object
    {
        abort_unless(Agent::available(), 403);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, $roles, true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    private function mayUseBranch(object $u, int $branchId): bool
    {
        if (!DB::table('ra_branches')->where('id', $branchId)->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->exists()) return false;
        return $u->ra_role === 'owner' || DB::table('ra_branch_user')->where('user_id', $u->id)->where('ra_branch_id', $branchId)->exists();
    }

    public function index(Request $r)
    {
        $u = $this->shopUser($r, ['owner', 'manager']);
        $branchIds = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->pluck('id')
            ->filter(fn ($id) => $this->mayUseBranch($u, (int) $id))->values()->all();
        return view('ra.print_agent.index', [
            'branches' => DB::table('ra_branches')->whereIn('id', $branchIds)->orderBy('name')->get(['id', 'name']),
            'agents' => DB::table('ra_print_agents as a')->join('ra_branches as b', 'b.id', '=', 'a.ra_branch_id')->where('a.ra_shop_id', $u->ra_shop_id)
                ->whereIn('a.ra_branch_id', $branchIds)->whereNull('a.revoked_at')->orderBy('b.name')->get(['a.*', 'b.name as branch_name']),
            'jobs' => DB::table('ra_print_jobs')->where('ra_shop_id', $u->ra_shop_id)->whereIn('ra_branch_id', $branchIds)->orderByDesc('id')->limit(30)->get(),
            'isOwner' => $u->ra_role === 'owner',
        ]);
    }

    public function issue(Request $r)
    {
        $u = $this->shopUser($r, ['owner']);
        $d = $r->validate(['branch_id' => 'required|integer', 'name' => 'nullable|string|max:80']);
        [, $token] = Agent::issue((int) $u->ra_shop_id, (int) $d['branch_id'], (string) ($d['name'] ?? ''), (int) $u->id);
        return response()->view('ra.print_agent.token', ['token' => $token, 'server' => rtrim(url('/'), '/')], 201)
            ->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache')->header('Referrer-Policy', 'no-referrer');
    }

    public function revoke(Request $r, int $agent)
    {
        $u = $this->shopUser($r, ['owner']);
        abort_unless(Agent::revoke((int) $u->ra_shop_id, $agent, (int) $u->id), 404);
        return redirect()->route('ra.print-agent')->with('status', 'Print agent removed. That computer can no longer collect print jobs.');
    }

    public function script(Request $r)
    {
        $this->shopUser($r, ['owner']);
        return response()->download(resource_path('print-agent/ra_print_agent.py'), 'ra_print_agent.py', ['Content-Type' => 'text/x-python']);
    }

    public function testPage(Request $r)
    {
        $u = $this->shopUser($r, ['owner', 'manager']);
        $d = $r->validate(['branch_id' => 'required|integer', 'printer' => 'nullable|integer']);
        $branch = (int) $d['branch_id'];
        abort_unless($this->mayUseBranch($u, $branch), 403);
        Agent::queue((int) $u->ra_shop_id, $branch, 'test', Agent::testText((int) $u->ra_shop_id, $branch), (int) $u->id, 'test', (int) ($d['printer'] ?? 0) ?: null);
        return redirect()->route('ra.print-agent')->with('status', 'Test page sent to the printer queue.');
    }

    public function printSale(Request $r, int $sale)
    {
        $u = $this->shopUser($r, ['owner', 'manager', 'cashier']);
        [$branch, $text] = Agent::receiptText((int) $u->ra_shop_id, $sale);
        abort_unless($this->mayUseBranch($u, $branch), 403);
        Agent::queue((int) $u->ra_shop_id, $branch, 'receipt', $text, (int) $u->id, 'sale:'.$sale, (int) $r->input('printer') ?: null);
        return back()->with('status', 'Receipt sent to the shop printer.');
    }

    public function printRepair(Request $r, int $repair)
    {
        $u = $this->shopUser($r, ['owner', 'manager', 'staff', 'cashier', 'technician']);
        [$branch, $text] = Agent::repairTicketText((int) $u->ra_shop_id, $repair);
        abort_unless($this->mayUseBranch($u, $branch), 403);
        Agent::queue((int) $u->ra_shop_id, $branch, 'repair_ticket', $text, (int) $u->id, 'repair:'.$repair);
        return back()->with('status', 'Repair ticket sent to the shop printer.');
    }

    // ---- Called by the agent program, with its own token instead of a login --------------------------------

    private function agent(Request $r): object
    {
        abort_unless(Agent::available(), 404);
        $a = Agent::agentFromToken($r->bearerToken());
        abort_unless($a, 401);
        return $a;
    }

    public function apiClaim(Request $r)
    {
        $a = $this->agent($r);
        return response()->json(['jobs' => Agent::claim($a, $r->header('X-Agent-Version')), 'poll_seconds' => 3])->header('Cache-Control', 'no-store');
    }

    public function apiFinish(Request $r, int $job)
    {
        $a = $this->agent($r);
        $d = $r->validate(['status' => 'required|in:printed,failed', 'error' => 'nullable|string|max:500']);
        abort_unless(Agent::finish($a, $job, $d['status'] === 'printed', $d['error'] ?? null), 404);
        return response()->json(['ok' => true]);
    }
}
