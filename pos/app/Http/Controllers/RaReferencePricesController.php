<?php

namespace App\Http\Controllers;

use App\Services\DevicePricing\RaReferencePrices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Super Admin > Master catalogue > Device catalogue & reference prices (Dot's 17 Dec brief).
 * Super Admins approve sources and check device details. Super Admins and the listed platform staff (CRM staff)
 * enter and review reference rows. Paperclip or a CRM tool can hand rows over with a bearer token; they wait for review.
 */
class RaReferencePricesController extends Controller
{
    public function __construct(private RaReferencePrices $refs) {}

    private function editor(Request $r): bool
    {
        abort_unless(RaReferencePrices::enabled(), 404);
        $u = $r->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active', 403);
        if ($u->ra_role === 'super_admin') return true;
        abort_unless(in_array((int) $u->id, config('ra_reference_prices.editor_user_ids', []), true), 403);
        return false;
    }

    private function superAdmin(Request $r): void
    {
        abort_unless($this->editor($r), 403, 'Only a Super Admin can do this.');
    }

    public function index(Request $r)
    {
        $isSuper = $this->editor($r);
        $sources = DB::table('ra_reference_sources')->orderBy('price_type')->orderBy('name')->get();
        $pending = DB::table('ra_reference_prices as p')->join('ra_reference_sources as s', 's.id', '=', 'p.source_id')
            ->leftJoin('ra_master_catalogue as m', 'm.id', '=', 'p.master_model_id')->where('p.review_status', 'pending')
            ->orderBy('p.id')->limit(300)->get(['p.*', 's.name as source', 'm.name as model_name']);
        $recent = DB::table('ra_reference_prices as p')->join('ra_reference_sources as s', 's.id', '=', 'p.source_id')
            ->leftJoin('ra_master_catalogue as m', 'm.id', '=', 'p.master_model_id')->where('p.review_status', 'accepted')
            ->orderByDesc('p.observed_at')->orderByDesc('p.id')->limit(100)->get(['p.*', 's.name as source', 'm.name as model_name']);
        $models = $this->refs->models();
        $brand = trim((string) $r->input('brand', ''));
        $brands = \App\Support\RaBrandOrder::sort(collect($models)->pluck('brand')->filter()->unique());
        $details = DB::table('ra_master_catalogue')->where('kind', 'model')
            ->when($brand !== '', fn ($q) => $q->whereIn('id', collect($models)->filter(fn ($m) => $m['brand'] === $brand)->keys()->all() ?: [0]))
            ->orderBy('name')->limit(200)->get(['id', 'name', 'published', 'storage_options', 'colours', 'release_year', 'specs_checked_at']);
        return view('ra.admin.reference-prices', ['isSuper' => $isSuper, 'sources' => $sources, 'pending' => $pending, 'recent' => $recent,
            'models' => $models, 'details' => $details, 'brands' => $brands, 'brand' => $brand,
            'agentOn' => strlen((string) config('ra_reference_prices.agent_token_sha256')) === 64]);
    }

    public function seed(Request $r)
    {
        $this->superAdmin($r);
        $n = $this->refs->seedCatalogue();
        return back()->with('message', "Device list loaded: {$n['created']} new draft entries, {$n['filled']} filled with storage, colour or year. Nothing is published until you publish it in the master catalogue.");
    }

    public function specs(Request $r, int $id)
    {
        $this->superAdmin($r);
        $d = $r->validate(['storage' => 'nullable|string|max:200', 'colours' => 'nullable|string|max:1000', 'checked' => 'nullable|boolean']);
        $this->refs->saveSpecs($id, preg_split('/\s*,\s*/', (string) ($d['storage'] ?? ''), -1, PREG_SPLIT_NO_EMPTY),
            preg_split('/\s*,\s*/', (string) ($d['colours'] ?? ''), -1, PREG_SPLIT_NO_EMPTY), $r->user()->id, (bool) ($d['checked'] ?? false));
        return back()->with('message', 'Device details saved.');
    }

    public function source(Request $r, int $id)
    {
        $this->superAdmin($r);
        $d = $r->validate(['name' => 'nullable|string|max:120', 'url' => 'nullable|string|max:255', 'status' => 'required|in:proposed,approved,paused',
            'allowed_uses' => 'nullable|array', 'allowed_uses.*' => 'string', 'licence_note' => 'nullable|string|max:2000']);
        $this->refs->updateSource($id, $d + ['allowed_uses' => $d['allowed_uses'] ?? []], $r->user()->id);
        return back()->with('message', 'Source saved.');
    }

    /** Manual entry: pasted CSV (form) or JSON {"source_id":..,"rows":[..]}. Rows wait for review. */
    public function store(Request $r)
    {
        $this->editor($r);
        if ($r->isJson()) {
            $sourceId = (int) $r->json('source_id'); $rows = (array) $r->json('rows', []);
        } else {
            $d = $r->validate(['source_id' => 'required|integer', 'csv' => 'required|string|max:1000000']);
            $sourceId = (int) $d['source_id']; $rows = RaReferencePrices::csvRows($d['csv']);
        }
        $n = $this->refs->ingest($sourceId, $rows, $r->isJson() ? 'api' : 'manual', $r->user()->id);
        if ($r->expectsJson()) return response()->json($n + ['note' => 'Saved for review. Nothing is used until a reviewer accepts it.'], 201);
        return back()->with('message', "Saved {$n['saved']} rows for review: {$n['matched']} matched, {$n['unmatched']} unmatched, {$n['ambiguous']} matched more than one model. Unmatched rows are never used.");
    }

    public function review(Request $r)
    {
        $this->editor($r);
        $d = $r->validate(['ids' => 'required|array|max:500', 'ids.*' => 'integer', 'decision' => 'required|in:accepted,rejected']);
        $n = $this->refs->review($d['ids'], $d['decision'], $r->user()->id);
        return back()->with('message', $d['decision'] === 'accepted' ? "Accepted $n matched rows. Unmatched rows stay pending." : "Rejected $n rows.");
    }

    /** Paperclip / CRM hand-off without a browser session. Saves rows for review only. */
    public function agentStore(Request $r)
    {
        $hash = (string) config('ra_reference_prices.agent_token_sha256');
        abort_unless(RaReferencePrices::enabled() && strlen($hash) === 64, 404);
        $token = (string) $r->bearerToken();
        if ($token === '' || !hash_equals($hash, hash('sha256', $token))) return response()->json(['error' => 'Not authorised.'], 401);
        $d = $r->validate(['source_key' => 'required|string|max:60', 'rows' => 'required|array|max:'.RaReferencePrices::MAX_ROWS]);
        $src = DB::table('ra_reference_sources')->where('key', $d['source_key'])->first();
        if (!$src) return response()->json(['error' => 'Unknown source.'], 422);
        try { $n = $this->refs->ingest((int) $src->id, $d['rows'], 'agent', null); }
        catch (ValidationException $e) { return response()->json(['error' => 'Rows were not saved.', 'issues' => $e->errors()], 422); }
        return response()->json($n + ['note' => 'Saved for review. Nothing is used until a reviewer accepts it.'], 201);
    }

    public function agentSources(Request $r)
    {
        $hash = (string) config('ra_reference_prices.agent_token_sha256');
        abort_unless(RaReferencePrices::enabled() && strlen($hash) === 64, 404);
        $token = (string) $r->bearerToken();
        if ($token === '' || !hash_equals($hash, hash('sha256', $token))) return response()->json(['error' => 'Not authorised.'], 401);
        return response()->json(['sources' => DB::table('ra_reference_sources')->where('status', '!=', 'paused')->orderBy('key')->get(['key', 'name', 'price_type', 'status', 'region', 'currency', 'last_success_at']),
            'grades' => RaReferencePrices::grades()]);
    }
}
