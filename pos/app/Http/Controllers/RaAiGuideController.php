<?php

namespace App\Http\Controllers;

use App\Services\AgentPro\AiGuide as G;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The shop's AI use and limits page, and its wording in Super Admin. Nothing here buys or charges. */
class RaAiGuideController extends Controller
{
    public function show(Request $r)
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists() && G::ready() && RaShopFeatures::allows((int) $u->ra_shop_id, 'ai-usage'), 403);
        return view('ra.ai-guide.show', G::use((int) $u->ra_shop_id));
    }

    private function admin(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        abort_unless(G::ready(), 404);
        return $u;
    }

    public function edit(Request $r)
    {
        $this->admin($r);
        return view('ra.ai-guide.edit', ['w' => G::words(), 'connected' => G::connected(), 'guide' => G::forShops()]);
    }

    public function save(Request $r)
    {
        $u = $this->admin($r);
        $rules = ['price_checked' => 'nullable|required_with:price|date_format:Y-m-d|before_or_equal:today'];
        foreach (G::TEXTS as $k => $t) $rules[$k] = "nullable|string|max:$t[2]";
        foreach (G::LINES as $k => $_) $rules[$k] = 'nullable|string|max:200';
        $d = $r->validate($rules, ['price_checked.required_with' => 'Add the date you checked the prices.']);
        G::save($d, (int) $u->id);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => null, 'actor_id' => $u->id, 'action' => 'ai_guide.saved', 'details' => json_encode(['fields' => count($d)]), 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Saved.');
    }
}
