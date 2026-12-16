<?php

namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Services\RaSupplierCatalogue as C;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Supplier price lists and ordering parts from them. Owners and managers, like purchase orders. */
class RaSupplierCatalogueController extends Controller
{
    private function shop(Request $r): int
    {
        abort_unless(C::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $u->ra_shop_id;
    }

    private function supplier(int $shop, int $id): object
    {
        $s = DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($s, 404);
        return $s;
    }

    private function previewPath(int $shop, string $token): string
    {
        abort_unless((bool) preg_match('/^[a-f0-9]{32}$/D', $token), 404);
        return storage_path('app/private/ra_supplier_imports/'.$shop.'-'.$token.'.json');
    }

    public function index(Request $r)
    {
        $shop = $this->shop($r);
        $q = (string) $r->query('q', '');
        $suppliers = DB::table('ra_po_suppliers as s')->where('s.ra_shop_id', $shop)->orderBy('s.name')->get(['s.id', 's.name'])
            ->map(function ($s) use ($shop) {
                $s->items = DB::table('ra_supplier_catalogue_items')->where('ra_shop_id', $shop)->where('ra_po_supplier_id', $s->id)->where('active', 1)->count();
                $s->updated = DB::table('ra_supplier_catalogue_imports')->where('ra_shop_id', $shop)->where('ra_po_supplier_id', $s->id)->max('created_at');
                return $s;
            });
        return view('ra.supplier-catalogue.index', ['q' => $q, 'results' => mb_strlen(trim($q)) >= 2 ? C::search($shop, $q) : collect(), 'suppliers' => $suppliers,
            'branches' => RaBranch::availableTo($r->user())->orderBy('name')->get(['id', 'name']), 'feedOn' => C::feed() !== null]);
    }

    public function upload(Request $r)
    {
        $shop = $this->shop($r);
        $data = $r->validate(['supplier_id' => 'required|integer', 'file' => 'required|file|max:10240|mimes:csv,txt']);
        $supplier = $this->supplier($shop, (int) $data['supplier_id']);
        $parsed = C::parseCsv($r->file('file')->getRealPath());
        if (!$parsed['rows']) return back()->withErrors(['file' => $parsed['errors'][0] ?? 'No usable rows in the file.']);
        $token = bin2hex(random_bytes(16));
        $path = $this->previewPath($shop, $token);
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
        file_put_contents($path, json_encode(['supplier' => $supplier->id, 'rows' => $parsed['rows'], 'errors' => $parsed['errors'], 'by' => $r->user()->id]));
        @chmod($path, 0600);
        return redirect()->route('ra.supplier-catalogue.preview', $token);
    }

    public function preview(Request $r, string $token)
    {
        $shop = $this->shop($r);
        $path = $this->previewPath($shop, $token);
        abort_unless(is_file($path), 404);
        $data = json_decode((string) file_get_contents($path), true);
        $supplier = $this->supplier($shop, (int) $data['supplier']);
        return view('ra.supplier-catalogue.preview', ['token' => $token, 'supplier' => $supplier, 'diff' => C::diff($shop, (int) $supplier->id, $data['rows']),
            'count' => count($data['rows']), 'skipped' => $data['errors'], 'sample' => array_slice($data['rows'], 0, 10)]);
    }

    public function apply(Request $r, string $token)
    {
        $shop = $this->shop($r);
        $path = $this->previewPath($shop, $token);
        abort_unless(is_file($path), 404);
        $in = $r->validate(['sha256' => 'required|string|size:64', 'confirm' => 'accepted']);
        $data = json_decode((string) file_get_contents($path), true);
        $supplier = $this->supplier($shop, (int) $data['supplier']);
        $now = C::diff($shop, (int) $supplier->id, $data['rows']);
        if (!hash_equals($now['sha256'], $in['sha256'])) return back()->withErrors(['file' => 'The price list changed since the preview. Upload it again.']);
        $d = C::apply($shop, (int) $supplier->id, $data['rows'], 'csv', (int) $r->user()->id);
        @unlink($path);
        return redirect()->route('ra.supplier-catalogue.index')->with('message', "{$supplier->name} price list updated: {$d['added']} new, {$d['updated']} changed, {$d['removed']} no longer listed.");
    }

    public function feed(Request $r, int $supplier)
    {
        $shop = $this->shop($r);
        $feed = C::feed();
        abort_unless($feed !== null, 404);
        $s = $this->supplier($shop, $supplier);
        $d = C::apply($shop, (int) $s->id, $feed->rows($shop, (int) $s->id), 'feed', (int) $r->user()->id);
        return back()->with('message', "{$s->name} updated from the test feed: {$d['added']} new, {$d['updated']} changed.");
    }

    public function order(Request $r)
    {
        $shop = $this->shop($r);
        $data = $r->validate(['branch_id' => 'required|integer', 'qty' => 'required|array|max:100', 'qty.*' => 'nullable|integer|min:0|max:100000']);
        abort_unless(RaBranch::availableTo($r->user())->whereKey($data['branch_id'])->exists(), 403);
        $res = C::draftOrders($shop, (int) $data['branch_id'], array_map('intval', array_filter($data['qty'], fn ($v) => $v !== null)), (int) $r->user()->id);
        $n = count($res['orders']);
        $msg = $n === 1 ? 'Draft purchase order created.' : "{$n} draft purchase orders created, one per supplier.";
        if ($res['new_products']) $msg .= " {$res['new_products']} new product(s) were added to your catalogue for these parts.";
        return $n === 1 ? redirect()->route('ra.po.show', $res['orders'][0])->with('message', $msg.' Nothing has been sent.')
            : redirect()->route('ra.po.index')->with('message', $msg.' Nothing has been sent.');
    }
}
