<?php

namespace App\Http\Controllers;

use App\Services\RaPriceDrafts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Super Admin > Master catalogue > Price drafts (1210 / 1249). */
class RaPriceDraftController extends Controller
{
    private function admin(Request $r): void
    {
        abort_unless(RaPriceDrafts::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
    }

    private function shops()
    {
        return DB::table('ra_shops')->where('status', 'approved')->orderBy('name')->get(['id', 'name']);
    }

    public function index(Request $r)
    {
        $this->admin($r);
        $drafts = DB::table('ra_price_drafts as d')->leftJoin('users as u', 'u.id', '=', 'd.created_by')->orderByDesc('d.id')->limit(50)
            ->get(['d.id', 'd.label', 'd.source', 'd.row_count', 'd.stock_rows_ignored', 'd.created_at', 'u.name as by']);
        return view('ra.admin.price-drafts', ['drafts' => $drafts]);
    }

    /** JSON or form: {"source":"agent|fixture|manual","label":"…","rows":[…]}. Saving a draft never changes prices. */
    public function store(Request $r, RaPriceDrafts $drafts)
    {
        $this->admin($r);
        $payload = $r->isJson() ? $r->json()->all() : json_decode((string) $r->validate(['draft_json' => 'required|string|max:1000000'])['draft_json'], true);
        if (!is_array($payload)) return back()->withErrors(['draft_json' => 'That is not valid JSON.'])->withInput();
        $id = $drafts->create($payload, $r->user()->id);
        if ($r->expectsJson()) return response()->json(['draft_id' => $id, 'review_url' => route('ra.price-drafts.show', $id)], 201);
        return redirect()->route('ra.price-drafts.show', $id)->with('message', 'Draft saved. No prices have changed.');
    }

    public function show(Request $r, RaPriceDrafts $drafts, int $id)
    {
        $this->admin($r);
        $draft = DB::table('ra_price_drafts')->where('id', $id)->first();
        abort_unless($draft, 404);
        $shop = $r->filled('shop') ? DB::table('ra_shops')->where('status', 'approved')->where('id', (int) $r->input('shop'))->first() : null;
        $applied = DB::table('ra_price_draft_applications as a')->join('ra_shops as s', 's.id', '=', 'a.ra_shop_id')->leftJoin('users as u', 'u.id', '=', 'a.applied_by')
            ->where('a.draft_id', $id)->orderBy('a.id')->get(['a.id', 'a.ra_shop_id', 's.name as shop', 'a.changed_count', 'a.created_at', 'u.name as by', 'a.changes']);
        return view('ra.admin.price-draft', ['draft' => $draft, 'shops' => $this->shops(), 'shop' => $shop,
            'preview' => $shop ? $drafts->preview($draft, (int) $shop->id) : null, 'applied' => $applied,
            'alreadyApplied' => $shop ? $applied->contains('ra_shop_id', $shop->id) : false]);
    }

    public function apply(Request $r, RaPriceDrafts $drafts, int $id)
    {
        $this->admin($r);
        $d = $r->validate(['shop' => 'required|integer', 'fingerprint' => 'required|string|size:64', 'confirm' => 'accepted']);
        $draft = DB::table('ra_price_drafts')->where('id', $id)->first();
        abort_unless($draft, 404);
        $shop = DB::table('ra_shops')->where('status', 'approved')->where('id', (int) $d['shop'])->first();
        abort_unless($shop, 404);
        $appId = $drafts->apply($draft, (int) $shop->id, $d['fingerprint'], $r->user()->id);
        $n = (int) DB::table('ra_price_draft_applications')->where('id', $appId)->value('changed_count');
        return redirect()->route('ra.price-drafts.show', ['id' => $id, 'shop' => $shop->id])->with('message', "Applied: $n prices changed in {$shop->name}. Other shops are unchanged.");
    }
}
