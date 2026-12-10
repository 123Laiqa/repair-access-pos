<?php

namespace App\Http\Controllers;

use App\Services\RaPriceDrafts;
use App\Support\RaStockSpreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 1249: Super Admin stock preview for one shop. Read-only: it never changes stock.
 * A mixed file is split by its branch column into one file per branch, which the shop confirms in
 * Inventory > Stock spreadsheets (the existing preview and confirm). A total is never spread across branches.
 */
class RaAdminStockPreviewController extends Controller
{
    private function admin(Request $r): void
    {
        abort_unless(RaPriceDrafts::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
    }

    private function shopOrNull(Request $r): ?object
    {
        return $r->filled('shop') ? DB::table('ra_shops')->where('status', 'approved')->where('id', (int) $r->input('shop'))->first() : null;
    }

    private function onHand(int $shop): array
    {
        $branches = DB::table('ra_branches')->where('ra_shop_id', $shop)->orderBy('name')->get(['id', 'name']);
        $rows = DB::table('ra_stocks as s')->join('ra_products as p', function ($j) { $j->on('p.id', '=', 's.ra_product_id')->on('p.ra_shop_id', '=', 's.ra_shop_id'); })
            ->where('s.ra_shop_id', $shop)->orderBy('p.sku')->limit(2000)->get(['p.sku', 'p.name', 's.ra_branch_id', 's.quantity']);
        $grid = [];
        foreach ($rows as $r) { $grid[$r->sku]['name'] = $r->name; $grid[$r->sku]['q'][$r->ra_branch_id] = (int) $r->quantity; }
        return [$branches, $grid];
    }

    public function index(Request $r)
    {
        $this->admin($r);
        $shop = $this->shopOrNull($r);
        [$branches, $grid] = $shop ? $this->onHand((int) $shop->id) : [collect(), []];
        $token = (string) $r->query('preview', '');
        $preview = $token !== '' ? $r->session()->get('ra_admin_stock_preview.'.$token) : null;
        if ($preview && (!$shop || $preview['shop'] !== (int) $shop->id)) $preview = null;
        return view('ra.admin.stock-preview', ['shops' => DB::table('ra_shops')->where('status', 'approved')->orderBy('name')->get(['id', 'name']),
            'shop' => $shop, 'branches' => $branches, 'grid' => $grid, 'preview' => $preview, 'token' => $token]);
    }

    public function preview(Request $r, RaStockSpreadsheet $sheets)
    {
        $this->admin($r);
        $d = $r->validate(['shop' => 'required|integer', 'file' => 'required|file|max:2048']);
        $shop = DB::table('ra_shops')->where('status', 'approved')->where('id', (int) $d['shop'])->first();
        abort_unless($shop, 404);
        $rows = $sheets->read($r->file('file'));
        $head = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);
        $col = fn ($name) => array_search($name, $head, true);
        [$cSku, $cQty, $cImei, $cBranch] = [$col('sku'), $col('quantity'), $col('imei'), $col('branch')];
        if ($cSku === false || $cQty === false) return back()->withErrors(['file' => 'The file needs sku and quantity columns.']);
        $branches = DB::table('ra_branches')->where('ra_shop_id', $shop->id)->orderBy('name')->get(['id', 'name']);
        $single = $branches->count() === 1 ? $branches->first() : null;
        if ($cBranch === false && !$single) return back()->withErrors(['file' => 'This shop has '.$branches->count().' branches. Add a branch column so each count goes to one branch.']);
        $byName = $branches->keyBy(fn ($b) => mb_strtolower(trim($b->name)));
        $groups = []; $rejected = []; $seen = [];
        foreach ($rows as $i => $row) {
            $n = $i + 2;
            $sku = trim((string) ($row[$cSku] ?? ''));
            $qty = trim((string) ($row[$cQty] ?? ''));
            if ($sku === '' && $qty === '') continue;
            $bName = $cBranch === false ? null : trim((string) ($row[$cBranch] ?? ''));
            $branch = $cBranch === false ? $single : ($byName[mb_strtolower((string) $bName)] ?? null);
            if (!$branch) { $rejected[] = "Row $n: ".($bName === '' || $bName === null ? 'no branch given.' : "branch \"$bName\" is not in this shop."); continue; }
            if ($sku === '' || !preg_match('/^\d{1,6}$/', $qty)) { $rejected[] = "Row $n: needs a SKU and a whole-number count."; continue; }
            $imei = $cImei === false ? '' : trim((string) ($row[$cImei] ?? ''));
            $key = $branch->id.'|'.mb_strtolower($sku).'|'.$imei;
            if (isset($seen[$key])) { $rejected[] = "Row $n: the same SKU".($imei !== '' ? ' and IMEI' : '')." appears twice for {$branch->name}."; continue; }
            $seen[$key] = true;
            $groups[$branch->id]['name'] = $branch->name;
            $groups[$branch->id]['rows'][] = ['sku' => $sku, 'quantity' => (int) $qty, 'imei' => $imei];
        }
        foreach ($groups as $bid => &$g) {
            $lines = [];
            foreach ($g['rows'] as $row) {
                $p = DB::table('ra_products')->where('ra_shop_id', $shop->id)->where('sku', $row['sku'])->first(['id', 'serialized', 'name']);
                $before = $p ? (int) DB::table('ra_stocks')->where('ra_shop_id', $shop->id)->where('ra_branch_id', $bid)->where('ra_product_id', $p->id)->value('quantity') : null;
                $held = $p ? (int) DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop->id)->where('ra_branch_id', $bid)->where('ra_product_id', $p->id)->where('status', 'reserved')->sum('quantity') : 0;
                $note = !$p ? 'Unknown SKU in this shop.' : ($p->serialized ? 'Counted by IMEI in the branch file.' : ($row['quantity'] < $held ? "Below $held reserved for orders: the branch confirm will refuse this." : null));
                $lines[] = $row + ['name' => $p->name ?? null, 'before' => $before, 'after' => $p && !$p->serialized ? $row['quantity'] : null, 'held' => $held, 'note' => $note];
            }
            $g['lines'] = $lines;
        }
        unset($g);
        $token = Str::random(24);
        $r->session()->put('ra_admin_stock_preview.'.$token, ['shop' => (int) $shop->id, 'groups' => $groups, 'rejected' => $rejected, 'file' => mb_substr($r->file('file')->getClientOriginalName(), 0, 120)]);
        return redirect()->route('ra.admin.stock-preview', ['shop' => $shop->id, 'preview' => $token]);
    }

    /** The rows for one branch as a stock-count file for Inventory > Stock spreadsheets. */
    public function branchFile(Request $r, RaStockSpreadsheet $sheets, string $token, int $branch)
    {
        $this->admin($r);
        $p = $r->session()->get('ra_admin_stock_preview.'.$token);
        abort_unless($p && isset($p['groups'][$branch]), 404);
        $rows = [['sku', 'quantity', 'imei']];
        foreach ($p['groups'][$branch]['rows'] as $row) $rows[] = [$row['sku'], (string) $row['quantity'], $row['imei']];
        return $sheets->download('csv', 'stock-count-'.Str::slug($p['groups'][$branch]['name']), $rows);
    }
}
