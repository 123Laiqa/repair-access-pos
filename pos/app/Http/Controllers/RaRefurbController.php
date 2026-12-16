<?php

namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Services\RaRefurb as R;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Refurbishment and grading of bought-in devices. Owners, managers and technicians work on them; owners and managers scrap. */
class RaRefurbController extends Controller
{
    private function staff(Request $r): object
    {
        abort_unless(R::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, ['owner', 'manager', 'technician'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    private function branches(object $u): array
    {
        return RaBranch::availableTo($u)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function job(Request $r, int $id): object
    {
        $u = $this->staff($r);
        $j = DB::table('ra_refurb_jobs')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($j, 404);
        abort_unless(in_array((int) $j->ra_branch_id, $this->branches($u), true), 403);
        return $j;
    }

    public function index(Request $r)
    {
        $u = $this->staff($r);
        $jobs = DB::table('ra_refurb_jobs as j')->join('ra_products as p', 'p.id', '=', 'j.source_product_id')->where('j.ra_shop_id', $u->ra_shop_id)
            ->whereIn('j.ra_branch_id', $this->branches($u))->orderByRaw("CASE WHEN j.status IN ('done','scrapped') THEN 1 ELSE 0 END")->orderByDesc('j.id')
            ->limit(100)->get(['j.*', 'p.name as product_name']);
        return view('ra.refurb.index', ['jobs' => $jobs]);
    }

    public function store(Request $r)
    {
        $u = $this->staff($r);
        $data = $r->validate(['serial' => 'required|string|max:120']);
        $id = R::start((int) $u->ra_shop_id, $data['serial'], (int) $u->id, $this->branches($u));
        return redirect()->route('ra.refurb.show', $id)->with('message', 'Device taken out of sellable stock for refurbishment.');
    }

    public function show(Request $r, int $id)
    {
        $u = $this->staff($r);
        $j = $this->job($r, $id);
        $parts = DB::table('ra_refurb_parts as rp')->join('ra_products as p', 'p.id', '=', 'rp.ra_product_id')->where('rp.ra_refurb_job_id', $j->id)
            ->orderBy('rp.id')->get(['rp.*', 'p.name', 'p.sku']);
        $products = DB::table('ra_products')->where('ra_shop_id', $u->ra_shop_id)->where('serialized', 1)->where('is_active', 1)->orderBy('name')->limit(500)->get(['id', 'name', 'sku']);
        return view('ra.refurb.show', ['job' => $j, 'parts' => $parts, 'products' => $products, 'checks' => json_decode((string) $j->checks, true) ?: [],
            'source' => DB::table('ra_products')->where('id', $j->source_product_id)->first(), 'canScrap' => in_array($u->ra_role, ['owner', 'manager'], true),
            'open' => !in_array($j->status, ['done', 'scrapped'], true)]);
    }

    public function checks(Request $r, int $id)
    {
        $j = $this->job($r, $id);
        $data = $r->validate(['checks' => 'required|array', 'checks.*' => 'nullable|in:pass,fail,n/a']);
        R::saveChecks($j, $data['checks'], (int) $r->user()->id);
        return back()->with('message', 'Test results saved.');
    }

    public function wipe(Request $r, int $id)
    {
        $j = $this->job($r, $id);
        $data = $r->validate(['method' => 'required|string|max:60', 'reference' => 'required|string|max:120', 'confirm' => 'accepted']);
        R::wipe($j, $data['method'], $data['reference'], (int) $r->user()->id);
        return back()->with('message', 'Data wipe recorded.');
    }

    public function part(Request $r, int $id)
    {
        $j = $this->job($r, $id);
        $data = $r->validate(['sku' => 'required|string|max:120', 'quantity' => 'required|integer|min:1|max:50']);
        R::addPart($j, $data['sku'], (int) $data['quantity'], (int) $r->user()->id);
        return back()->with('message', 'Part used and taken from stock.');
    }

    public function grade(Request $r, int $id)
    {
        $j = $this->job($r, $id);
        $data = $r->validate(['grade' => 'required|in:'.implode(',', array_keys(config('ra_refurb.grades'))), 'notes' => 'nullable|string|max:2000',
            'labour' => 'nullable|numeric|min:0|max:10000']);
        R::grade($j, $data['grade'], $data['notes'] ?? null, (int) round(((float) ($data['labour'] ?? 0)) * 100), (int) $r->user()->id);
        return back()->with('message', 'Grade saved. Another member of staff now does the quality check.');
    }

    public function release(Request $r, int $id)
    {
        $j = $this->job($r, $id);
        $data = $r->validate(['product_id' => 'required|integer', 'confirm' => 'accepted']);
        R::release($j, (int) $data['product_id'], (int) $r->user()->id);
        return redirect()->route('ra.refurb.show', $j->id)->with('message', 'Quality check passed. The device is back in stock and can be sold.');
    }

    public function scrap(Request $r, int $id)
    {
        $u = $this->staff($r);
        abort_unless(in_array($u->ra_role, ['owner', 'manager'], true), 403);
        $j = $this->job($r, $id);
        $data = $r->validate(['reason' => 'required|string|min:3|max:200']);
        R::scrap($j, $data['reason'], (int) $u->id);
        return redirect()->route('ra.refurb.show', $j->id)->with('message', 'Device written off.');
    }
}
