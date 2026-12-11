<?php

namespace App\Http\Controllers;

use App\Services\RaStockDraftRejected;
use App\Services\RaStockDrafts;
use App\Support\RaStockSpreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Super Admin > Master catalogue > Stock drafts (0427 / 0438). */
class RaStockDraftController extends Controller
{
    private function admin(Request $r): void
    {
        abort_unless(RaStockDrafts::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
    }

    public function index(Request $r)
    {
        $this->admin($r);
        $drafts = DB::table('ra_stock_drafts as d')->leftJoin('users as u', 'u.id', '=', 'd.created_by')->orderByDesc('d.id')->limit(50)
            ->get(['d.id', 'd.name', 'd.source', 'd.source_name', 'd.row_count', 'd.has_branch_column', 'd.created_at', 'u.name as by']);
        $intake = \Illuminate\Support\Facades\Schema::hasTable('ra_stock_draft_intake') ? DB::table('ra_stock_draft_intake')->orderByDesc('id')->limit(30)->get() : collect();
        return view('ra.admin.stock-drafts', ['drafts' => $drafts, 'folderSet' => config('ra_stock_drafts.drive_folder_id') !== '',
            'drive' => \Illuminate\Support\Facades\Schema::hasTable('ra_stock_draft_drive') ? \App\Services\RaDriveStockInbox::settings() : null, 'intake' => $intake]);
    }

    /**
     * Saves a draft. Never changes stock.
     * Form: file (CSV/XLS/XLSX) + name. JSON (agent hand-off, preview-only):
     * {"source":"drive","drive_folder_id":"…","drive_file_id":"…","file_name":"…","name":"…","csv":"sku,quantity,branch\n…"}
     */
    public function store(Request $r, RaStockDrafts $drafts, RaStockSpreadsheet $sheets)
    {
        $this->admin($r);
        try {
            if ($r->isJson()) {
                $d = $r->validate(['source' => 'required|in:drive,fixture', 'csv' => 'required|string|max:2000000', 'name' => 'nullable|string|max:120',
                    'drive_folder_id' => 'nullable|string|max:200', 'drive_file_id' => 'nullable|string|max:200', 'file_name' => 'nullable|string|max:200']);
                if ($d['source'] === 'drive') {
                    $folder = (string) config('ra_stock_drafts.drive_folder_id');
                    if ($folder === '' || !hash_equals($folder, (string) ($d['drive_folder_id'] ?? ''))) {
                        return response()->json(['error' => 'Files are accepted only from the approved Drive folder.'], 422);
                    }
                }
                $id = $drafts->create(RaStockDrafts::csvTable($d['csv']), ['name' => $d['name'] ?? null, 'source' => $d['source'],
                    'source_name' => $d['file_name'] ?? null, 'source_ref' => $d['drive_file_id'] ?? null], $r->user()->id);
                return response()->json(['draft_id' => $id, 'review_url' => route('ra.stock-drafts.show', $id),
                    'note' => 'Saved as a draft. No stock has changed. A Super Admin chooses the shop and branches and confirms the preview.'], 201);
            }
            $d = $r->validate(['file' => 'required|file|max:4096', 'name' => 'nullable|string|max:120']);
            $id = $drafts->create($sheets->read($d['file']), ['name' => $d['name'] ?? null, 'source' => 'upload',
                'source_name' => $d['file']->getClientOriginalName()], $r->user()->id);
        } catch (RaStockDraftRejected $e) {
            if ($r->expectsJson()) return response()->json(['error' => $e->getMessage(), 'issues' => $e->issues, 'draft_id' => $e->existingDraftId], $e->existingDraftId ? 409 : 422);
            return back()->with(['draft_error' => $e->getMessage(), 'draft_issues' => $e->issues, 'existing_draft' => $e->existingDraftId]);
        }
        return redirect()->route('ra.stock-drafts.show', $id)->with('message', 'Draft saved. No stock has changed.');
    }

    /**
     * Agent hand-off without a browser session: bearer token → one draft. It can only save drafts from the
     * configured Drive folder; it has no route to preview-apply, receipts or any other page.
     */
    public function agentStore(Request $r, RaStockDrafts $drafts)
    {
        $hash = (string) config('ra_stock_drafts.agent_token_sha256');
        $folder = (string) config('ra_stock_drafts.drive_folder_id');
        abort_unless(RaStockDrafts::enabled() && strlen($hash) === 64 && $folder !== '', 404);
        $token = (string) $r->bearerToken();
        if ($token === '' || !hash_equals($hash, hash('sha256', $token))) return response()->json(['error' => 'Not authorised.'], 401);
        $d = $r->validate(['csv' => 'required|string|max:2000000', 'name' => 'nullable|string|max:120', 'drive_folder_id' => 'required|string|max:200',
            'drive_file_id' => 'required|string|max:200', 'file_name' => 'nullable|string|max:200']);
        if (!hash_equals($folder, $d['drive_folder_id'])) return response()->json(['error' => 'Files are accepted only from the approved Drive folder.'], 422);
        try {
            $id = $drafts->create(RaStockDrafts::csvTable($d['csv']), ['name' => $d['name'] ?? null, 'source' => 'agent',
                'source_name' => $d['file_name'] ?? null, 'source_ref' => $d['drive_file_id']], null);
        } catch (RaStockDraftRejected $e) {
            return response()->json(['error' => $e->getMessage(), 'issues' => $e->issues, 'draft_id' => $e->existingDraftId], $e->existingDraftId ? 409 : 422);
        }
        return response()->json(['draft_id' => $id, 'review_path' => '/admin/master-catalogue/stock-drafts/'.$id,
            'note' => 'Saved as a draft. No stock has changed. A Super Admin chooses the shop and branches and confirms the preview.'], 201);
    }

    /** Saves the read-only Drive key (Google service account JSON), encrypted. It is never shown again. */
    public function driveKey(Request $r, \App\Services\RaDriveStockInbox $inbox)
    {
        $this->admin($r);
        abort_if($r->isJson() || $r->bearerToken(), 403);
        $d = $r->validate(['key_json' => 'required|string|max:20000']);
        try { $email = $inbox->saveKey($d['key_json'], $r->user()->id); }
        catch (\InvalidArgumentException $e) { return back()->with('draft_error', $e->getMessage()); }
        return redirect()->route('ra.stock-drafts')->with('message', "Drive key saved. Share only the stock folder with $email as Viewer.");
    }

    public function driveKeyRemove(Request $r, \App\Services\RaDriveStockInbox $inbox)
    {
        $this->admin($r);
        $inbox->removeKey($r->user()->id);
        return redirect()->route('ra.stock-drafts')->with('message', 'Drive key removed. Automatic pickup has stopped.');
    }

    public function driveCheck(Request $r, \App\Services\RaDriveStockInbox $inbox)
    {
        $this->admin($r);
        if (!\App\Services\RaDriveStockInbox::active()) return back()->with('draft_error', 'Automatic pickup is not switched on or not connected.');
        return redirect()->route('ra.stock-drafts')->with('message', $inbox->run()['result']);
    }

    public function show(Request $r, RaStockDrafts $drafts, int $id)
    {
        $this->admin($r);
        $draft = DB::table('ra_stock_drafts')->where('id', $id)->first();
        abort_unless($draft, 404);
        $shops = DB::table('ra_shops')->where('status', 'approved')->orderBy('name')->get(['id', 'name']);
        $shop = $r->filled('shop') ? $shops->firstWhere('id', (int) $r->input('shop')) : null;
        $branches = $shop ? DB::table('ra_branches')->where('ra_shop_id', $shop->id)->orderBy('name')->get(['id', 'name']) : collect();
        $chosen = array_map('intval', (array) $r->input('branches', []));
        $preview = null; $previewError = null;
        if ($shop && $chosen) {
            try { $preview = $drafts->preview($draft, (int) $shop->id, $chosen); }
            catch (\Illuminate\Validation\ValidationException $e) { $previewError = collect($e->errors())->flatten()->first(); }
        }
        $applied = DB::table('ra_stock_draft_applications as a')->join('ra_shops as s', 's.id', '=', 'a.ra_shop_id')->leftJoin('users as u', 'u.id', '=', 'a.applied_by')
            ->where('a.draft_id', $id)->orderBy('a.created_at')->get(['a.id', 's.name as shop', 'a.changed_count', 'a.created_at', 'u.name as by']);
        return view('ra.admin.stock-draft', ['draft' => $draft, 'rows' => json_decode($draft->rows, true), 'shops' => $shops, 'shop' => $shop,
            'branches' => $branches, 'chosen' => $chosen, 'preview' => $preview, 'previewError' => $previewError, 'applied' => $applied]);
    }

    public function apply(Request $r, RaStockDrafts $drafts, int $id)
    {
        $this->admin($r);
        // Only the confirmation form on this page applies. Agents and API calls can save drafts, never apply them.
        abort_if($r->isJson() || $r->expectsJson() || $r->bearerToken(), 403, 'A Super Admin confirms stock changes on the draft page.');
        $d = $r->validate(['shop' => 'required|integer', 'branches' => 'required|array|min:1', 'branches.*' => 'integer',
            'fingerprint' => 'required|string|size:64', 'confirm' => 'accepted']);
        $draft = DB::table('ra_stock_drafts')->where('id', $id)->first();
        abort_unless($draft, 404);
        $shop = DB::table('ra_shops')->where('status', 'approved')->where('id', (int) $d['shop'])->first();
        abort_unless($shop, 404);
        $back = ['id' => $id, 'shop' => $shop->id, 'branches' => array_map('intval', $d['branches'])];
        try {
            [$appId, $again] = $drafts->apply($draft, (int) $shop->id, $d['branches'], $d['fingerprint'], $r->user()->id);
        } catch (RaStockDraftRejected $e) {
            return redirect()->route('ra.stock-drafts.show', $back)->with(['draft_error' => $e->getMessage(), 'draft_issues' => $e->issues]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('ra.stock-drafts.show', $back)->with('draft_error', collect($e->errors())->flatten()->first());
        }
        $n = (int) DB::table('ra_stock_draft_applications')->where('id', $appId)->value('changed_count');
        return redirect()->route('ra.stock-drafts.show', $back)->with('message', $again
            ? "This preview was already applied. Receipt $appId. Nothing else changed."
            : "Applied in {$shop->name}: $n stock lines changed. Receipt $appId. Other branches and SKUs not in the file are unchanged.")->with('receipt', $appId);
    }

    public function receipt(Request $r, RaStockSpreadsheet $sheets, string $receipt)
    {
        $this->admin($r);
        $app = DB::table('ra_stock_draft_applications')->where('id', $receipt)->first();
        abort_unless($app, 404);
        return $sheets->download('csv', 'stock-draft-receipt-'.$app->id, RaStockDrafts::receiptRows($app), 'Stock receipt');
    }
}
