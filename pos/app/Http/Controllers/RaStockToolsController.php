<?php

namespace App\Http\Controllers;

use App\Services\RaGiftCards;
use App\Services\RaRefurb;
use App\Services\Stock\RaStockTools as S;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Stock adjustments with a review, product changes, places and refurbishment batches. */
class RaStockToolsController extends Controller
{
    private const MONEY = 'regex:/^£?\d{1,7}(\.\d{1,2})?$/u';

    public function __construct(private RaGiftCards $access) {}

    /** @return array{0: int, 1: array<int, string>} shop and the branches this person works at */
    private function actor(Request $r, array $roles = ['owner', 'manager']): array
    {
        [$shop, $ids] = $this->access->actor($r->user(), $roles);
        abort_unless(S::enabled($shop), 403, 'Stock tools are switched off for this shop.');
        return [$shop, DB::table('ra_branches')->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all()];
    }

    private function branch(Request $r, array $branches): int
    {
        abort_unless($branches, 403, 'You are not assigned to a branch yet.');
        $b = (int) $r->query('branch') ?: (int) array_key_first($branches);
        abort_unless(isset($branches[$b]), 403);
        return $b;
    }

    // ---- Adjustments --------------------------------------------------------------------------------

    public function adjust(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $recent = DB::table('ra_stock_adjustments as a')->join('ra_branches as b', 'b.id', '=', 'a.ra_branch_id')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->where('a.ra_shop_id', $shop)->whereIn('a.ra_branch_id', array_keys($branches))
            ->orderByDesc('a.id')->select('a.*', 'b.name as branch', 'u.name as by_name')->paginate(15);
        return view('ra.stock-tools.adjust', ['branches' => $branches, 'branch' => $this->branch($r, $branches), 'recent' => $recent, 'old' => $this->oldLines($shop)]);
    }

    /** The list as it was, after a problem or "Change the list". */
    private function oldLines(int $shop): array
    {
        $old = array_values(array_filter((array) old('lines', []), 'is_array'));
        $p = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', array_column($old, 'product'))->get(['id', 'name', 'sku', 'serialized'])->keyBy('id');
        return array_values(array_filter(array_map(fn ($l) => isset($p[$l['product'] ?? 0]) ? ['id' => (int) $l['product'], 'name' => $p[$l['product']]->name, 'sku' => $p[$l['product']]->sku, 'imei' => (bool) $p[$l['product']]->serialized, 'change' => $l['change'] ?? '', 'serial' => $l['serial'] ?? ''] : null, $old)));
    }

    public function find(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $branch = $this->branch($r, $branches);
        $q = trim((string) $r->query('q'));
        if (mb_strlen($q) < 2) return response()->json([]);
        return response()->json(DB::table('ra_products as p')->leftJoin('ra_stocks as s', fn ($j) => $j->on('s.ra_product_id', '=', 'p.id')->where('s.ra_branch_id', $branch))->where('p.ra_shop_id', $shop)->where('p.sku', 'not like', 'RA-TILL-%')
            ->where(fn ($w) => $w->where('p.name', 'like', '%'.$q.'%')->orWhere('p.sku', 'like', $q.'%')->orWhere('p.barcode', $q))
            ->orderByRaw('CASE WHEN p.barcode = ? OR p.sku = ? THEN 0 ELSE 1 END', [$q, $q])->orderBy('p.name')->limit(12)->get(['p.id', 'p.name', 'p.sku', 'p.barcode', 'p.serialized', 's.quantity'])
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'imei' => (bool) $p->serialized, 'n' => (int) $p->quantity, 'exact' => in_array(mb_strtolower($q), [mb_strtolower((string) $p->barcode), mb_strtolower($p->sku)], true)]));
    }

    private function input(Request $r, array $branches): array
    {
        // The single-product forms send plain fields: treat them as a list of one.
        if (!$r->has('lines')) $r->merge(['lines' => [['product' => $r->input('product_id'), 'change' => $r->input('change'), 'serial' => $r->input('serial'), 'price' => $r->input('price'), 'box' => $r->input('box_number'), 'row' => $r->input('row_number')]], 'branch' => $r->input('branch_id')]);
        $d = $r->validate(['branch' => ['required', Rule::in(array_keys($branches))], 'reason' => ['required', Rule::in(array_keys(S::REASONS))], 'note' => 'nullable|string|max:300', 'lines' => 'required|array|max:'.S::MAX_LINES,
            'lines.*.product' => 'required|integer', 'lines.*.change' => 'required|integer|between:-10000,10000|not_in:0', 'lines.*.serial' => 'nullable|string|max:120', 'lines.*.price' => ['nullable', self::MONEY], 'lines.*.box' => 'nullable|string|max:40', 'lines.*.row' => 'nullable|string|max:40', 'lines.*.now' => 'nullable|integer'],
            ['lines.required' => 'Add at least one product.', 'lines.max' => 'Adjust up to '.S::MAX_LINES.' products at a time.', 'lines.*.change.*' => 'Enter how many to add or take away, such as 5 or -2.', 'lines.*.product.*' => 'Choose a product.', 'branch.*' => 'Choose a branch.', 'reason.*' => 'Choose a reason.', 'lines.*.price.*' => 'Enter the price as an amount, such as 24.99.']);
        $blank = fn ($v) => ($v = trim((string) $v)) === '' ? null : $v;
        $d['now'] = array_column($d['lines'], 'now');
        $d['lines'] = array_values(array_map(fn ($l) => ['product' => (int) $l['product'], 'change' => (int) $l['change'], 'serial' => $blank($l['serial'] ?? ''), 'price' => $blank($l['price'] ?? '') === null ? null : (int) round((float) ltrim(trim($l['price']), '£') * 100), 'box' => $blank($l['box'] ?? ''), 'row' => $blank($l['row'] ?? '')], $d['lines']));
        return $d;
    }

    public function review(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $d = $this->input($r, $branches);
        return view('ra.stock-tools.review', ['rows' => S::review($shop, (int) $d['branch'], $d['lines']), 'branch' => (int) $d['branch'], 'branchName' => $branches[$d['branch']], 'reason' => $d['reason'], 'note' => $d['note'] ?? null]);
    }

    public function save(Request $r)
    {
        [, $branches] = $this->actor($r);
        // "Change the list" and any problem go back to the list with everything still on it.
        $back = route('ra.stock-tools.adjust', ['branch' => (int) $r->input('branch') ?: null]);
        if ($r->input('do') === 'back') return redirect()->to($back)->withInput();
        try {
            $d = $this->input($r, $branches);
            S::adjust($r->user(), (int) $d['branch'], $d['reason'], trim((string) ($d['note'] ?? '')) ?: null, $d['lines'], $d['now']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e->redirectTo($back);
        }
        return redirect()->to($back)->with('message', 'Stock updated: '.count($d['lines']).(count($d['lines']) === 1 ? ' product.' : ' products.'));
    }

    // ---- Product changes ----------------------------------------------------------------------------

    public function changes(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $id = (int) $r->query('product');
        $product = $id ? (DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->first() ?? abort(404)) : null;
        $rows = DB::table('ra_product_changes as c')->join('ra_products as p', 'p.id', '=', 'c.ra_product_id')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->where('c.ra_shop_id', $shop)->when($id, fn ($q) => $q->where('c.ra_product_id', $id))
            ->when(trim((string) $r->query('q')) !== '', fn ($q) => $q->where(fn ($w) => $w->where('p.name', 'like', '%'.trim($r->query('q')).'%')->orWhere('p.sku', trim($r->query('q')))))
            ->orderByDesc('c.id')->select('c.*', 'p.name', 'p.sku', 'u.name as by_name', 'u.ra_shop_id as by_shop')->paginate(30)->withQueryString();
        $moves = $product ? DB::table('ra_stock_movements as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->where('m.ra_shop_id', $shop)->whereIn('m.ra_branch_id', array_keys($branches))->where('m.ra_product_id', $id)->orderByDesc('m.id')->limit(50)->get(['m.*', 'u.name as by_name']) : collect();
        return view('ra.stock-tools.changes', compact('rows', 'product', 'moves', 'branches', 'shop'));
    }

    // ---- Places -------------------------------------------------------------------------------------

    public function places(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $branch = $this->branch($r, $branches);
        return view('ra.stock-tools.places', ['branches' => $branches, 'branch' => $branch, 'places' => S::places($shop, $branch)]);
    }

    private function place(Request $r, string $b = 'box', string $w = 'row'): array
    {
        $d = $r->validate([$b => 'nullable|string|max:40', $w => 'nullable|string|max:40']);
        return [trim((string) ($d[$b] ?? '')), trim((string) ($d[$w] ?? ''))];
    }

    public function addPlace(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $d = $r->validate(['branch' => ['required', Rule::in(array_keys($branches))], 'note' => 'nullable|string|max:120']);
        [$box, $row] = $this->place($r);
        if ($box === '' && $row === '') return back()->withInput()->withErrors(['box' => 'Enter a box, a row or both.']);
        DB::table('ra_stock_places')->updateOrInsert(['ra_shop_id' => $shop, 'ra_branch_id' => $d['branch'], 'box_number' => $box, 'row_number' => $row], ['note' => trim((string) ($d['note'] ?? '')) ?: null, 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Place saved.');
    }

    public function movePlace(Request $r)
    {
        [, $branches] = $this->actor($r);
        $d = $r->validate(['branch' => ['required', Rule::in(array_keys($branches))]]);
        [$from, $to] = [$this->place($r, 'from_box', 'from_row'), $this->place($r)];
        if ($from === ['', '']) abort(422);
        if ($to === ['', '']) return back()->withErrors(['box' => 'Enter a box, a row or both.']);
        if ($from === $to) return back();
        $n = S::movePlace($r->user(), (int) $d['branch'], $from, $to);
        return back()->with('message', $n ? 'Place changed. '.$n.($n === 1 ? ' item' : ' items').' moved with it.' : 'Place changed.');
    }

    public function deletePlace(Request $r, int $id)
    {
        [$shop, $branches] = $this->actor($r);
        $p = DB::table('ra_stock_places')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->where('id', $id)->first() ?? abort(404);
        $here = S::places($shop, (int) $p->ra_branch_id)->firstWhere('id', $id);
        if ($here && $here->products) return back()->withErrors(['box' => 'Something is still kept there. Move it first.']);
        DB::table('ra_stock_places')->where('id', $id)->delete();
        return back()->with('message', 'Place removed.');
    }

    public function columns(Request $r)
    {
        $this->actor($r, ['owner', 'manager', 'cashier', 'technician']);
        S::saveColumns($r->user(), $r->validate(['columns' => 'nullable|array', 'columns.*' => 'string|max:20'])['columns'] ?? []);
        return back()->with('message', 'Columns saved.');
    }

    // ---- Refurbishment batches ----------------------------------------------------------------------

    private function refurb(Request $r): array
    {
        abort_unless(RaRefurb::available(), 404);
        return $this->actor($r, ['owner', 'manager', 'technician']);
    }

    private function oneBatch(Request $r, int $id): object
    {
        [$shop, $branches] = $this->refurb($r);
        return DB::table('ra_refurb_batches')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->where('id', $id)->first() ?? abort(404);
    }

    public function batches(Request $r)
    {
        [$shop, $branches] = $this->refurb($r);
        $rows = DB::table('ra_refurb_batches')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->orderByDesc('id')->paginate(25);
        $counts = DB::table('ra_refurb_batch_jobs as b')->join('ra_refurb_jobs as j', 'j.id', '=', 'b.ra_refurb_job_id')->whereIn('b.ra_refurb_batch_id', $rows->pluck('id'))->groupBy('b.ra_refurb_batch_id')
            ->selectRaw("b.ra_refurb_batch_id as id, COUNT(*) as total, SUM(CASE WHEN j.status IN ('done','scrapped') THEN 1 ELSE 0 END) as finished")->get()->keyBy('id');
        return view('ra.stock-tools.batches', compact('rows', 'counts', 'branches'));
    }

    public function createBatch(Request $r)
    {
        [$shop, $branches] = $this->refurb($r);
        $d = $r->validate(['name' => 'required|string|max:80', 'branch' => ['required', Rule::in(array_keys($branches))], 'note' => 'nullable|string|max:300', 'serials' => 'required|string|max:20000'], ['name.required' => 'Give the batch a name.', 'serials.required' => 'Scan or type at least one IMEI or serial.']);
        $failed = DB::transaction(function () use ($r, $shop, $d, &$id) {
            $id = DB::table('ra_refurb_batches')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $d['branch'], 'name' => trim($d['name']), 'note' => trim((string) ($d['note'] ?? '')) ?: null, 'user_id' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            $failed = S::addToBatch($r->user(), DB::table('ra_refurb_batches')->find($id), $d['serials']);
            // Nothing could be started: no empty batch is left behind.
            if (!DB::table('ra_refurb_batch_jobs')->where('ra_refurb_batch_id', $id)->exists()) throw \Illuminate\Validation\ValidationException::withMessages(['serials' => array_map(fn ($s, $why) => $s.': '.$why, array_keys($failed), $failed)]);
            return $failed;
        });
        return redirect()->route('ra.stock-tools.batch', $id)->with('message', 'Batch started.')->with('failed', $failed);
    }

    public function batch(Request $r, int $id)
    {
        $batch = $this->oneBatch($r, $id);
        $jobs = DB::table('ra_refurb_batch_jobs as b')->join('ra_refurb_jobs as j', 'j.id', '=', 'b.ra_refurb_job_id')->join('ra_products as p', 'p.id', '=', 'j.source_product_id')->where('b.ra_refurb_batch_id', $id)->orderBy('j.id')->get(['j.*', 'p.name']);
        return view('ra.stock-tools.batch', ['batch' => $batch, 'jobs' => $jobs, 'branchName' => DB::table('ra_branches')->where('id', $batch->ra_branch_id)->value('name')]);
    }

    public function addDevices(Request $r, int $id)
    {
        $batch = $this->oneBatch($r, $id);
        $failed = S::addToBatch($r->user(), $batch, $r->validate(['serials' => 'required|string|max:20000'], ['serials.required' => 'Scan or type at least one IMEI or serial.'])['serials']);
        return redirect()->route('ra.stock-tools.batch', $id)->with('failed', $failed);
    }
}
