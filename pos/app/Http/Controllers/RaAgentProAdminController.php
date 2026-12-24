<?php

namespace App\Http\Controllers;

use App\Services\AgentPro\AgentProSettings as S;
use App\Services\RaPlatformAccounts;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Super Admin → Repair Agent Pro: who has it, allowances, AI companies, what it may change, cost and requests. Never the chats. */
final class RaAgentProAdminController extends Controller
{
    private function admin(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        abort_unless(S::ready(), 404);
        return $u;
    }

    public function index(Request $r)
    {
        $this->admin($r);
        $use = DB::table('ra_agent_pro_use')->where('day', '>=', now()->startOfMonth()->toDateString())->groupBy('ra_shop_id')
            ->selectRaw('ra_shop_id, sum(messages) as messages, sum(voice_seconds) as voice, sum(ptt_seconds) as ptt, sum(ai_calls) as calls, sum(cost_micropence) as cost')->get()->keyBy('ra_shop_id');
        return view('ra.admin.agent-pro', ['s' => S::all(), 'use' => $use, 'keys' => collect(S::PROVIDERS)->map(fn ($n, $p) => RaPlatformAccounts::available() && RaPlatformAccounts::get($p, 'api_key') !== null),
            'shops' => DB::table('ra_shops as s')->leftJoin('ra_agent_pro_shops as a', 'a.ra_shop_id', '=', 's.id')->where('s.status', 'approved')->orderBy('s.name')->get(['s.id', 's.name', 'a.tier']),
            'switches' => array_diff_key(RaShopFeatures::DEFINITIONS, array_flip(S::NEVER)), 'picked' => S::switches(),
            'leads' => DB::table('ra_agent_pro_leads as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')->orderByDesc('l.id')->limit(100)->get(['l.*', 's.name as shop'])]);
    }

    public function save(Request $r)
    {
        $u = $this->admin($r);
        $rules = ['voice_day_percent' => 'required|integer|between:1,100', 'month_cap_pounds' => 'required|numeric|between:0,1000', 'first' => ['required', Rule::in(array_keys(S::PROVIDERS))],
            'switches' => 'sometimes|array', 'switches.*' => Rule::in(array_diff(array_keys(RaShopFeatures::DEFINITIONS), S::NEVER))];
        foreach (S::TIERS as $t => $_) $rules += ["{$t}_messages" => 'required|integer|between:0,5000', "{$t}_voice" => 'required|integer|between:0,20000', "{$t}_ptt" => 'sometimes|required|integer|between:0,20000', "{$t}_strong" => 'sometimes|boolean'];
        foreach (S::PROVIDERS as $p => $_) foreach (["{$p}_", "{$p}_strong_"] as $x) $rules += ["{$p}_on" => 'sometimes|boolean', $x.'model' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'], $x.'in' => 'nullable|numeric|between:0,100000', $x.'out' => 'nullable|numeric|between:0,100000'];
        $d = $r->validate($rules);
        foreach (S::TIERS as $t => $_) $d["{$t}_strong"] = (int) $r->boolean("{$t}_strong");
        foreach (S::PROVIDERS as $p => $_) $d["{$p}_on"] = (int) $r->boolean("{$p}_on");
        $d['month_cap_pence'] = (int) round($d['month_cap_pounds'] * 100);
        $d['switches'] = implode(',', $d['switches'] ?? []);
        S::save($d, (int) $u->id);
        $this->log($u, 'agent_pro.settings', null, []);
        return back()->with('status', 'Saved.');
    }

    public function shop(Request $r)
    {
        $u = $this->admin($r);
        $d = $r->validate(['shop' => ['required', 'integer', Rule::exists('ra_shops', 'id')], 'tier' => ['nullable', Rule::in(array_keys(S::TIERS))]]);
        if ($d['tier'] ?? null) DB::table('ra_agent_pro_shops')->updateOrInsert(['ra_shop_id' => $d['shop']], ['tier' => $d['tier'], 'updated_at' => now(), 'created_at' => now()]);
        else DB::table('ra_agent_pro_shops')->where('ra_shop_id', $d['shop'])->delete();
        $this->log($u, 'agent_pro.tier', (int) $d['shop'], ['tier' => $d['tier'] ?? null]);
        return back()->with('status', 'Saved.');
    }

    public function lead(Request $r, int $id)
    {
        $this->admin($r);
        $d = $r->validate(['status' => 'required|in:new,contacted,closed']);
        abort_unless(DB::table('ra_agent_pro_leads')->where('id', $id)->update($d + ['updated_at' => now()]), 404);
        return back()->with('status', 'Saved.');
    }

    private function log(object $u, string $action, ?int $shop, array $d): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $u->id, 'action' => $action, 'details' => json_encode($d), 'created_at' => now(), 'updated_at' => now()]);
    }
}
