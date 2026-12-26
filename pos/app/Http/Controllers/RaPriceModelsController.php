<?php

namespace App\Http\Controllers;

use App\Services\Prices\RaPriceModels as M;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Manage device types, brands and models, opened from the price page (owner's design, 26 Dec 2026). */
class RaPriceModelsController extends Controller
{
    private function shop(Request $r): int
    {
        $u = $r->user();
        abort_unless(RaDevicePriceGridController::allowed($u) && M::on((int) $u->ra_shop_id) && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 404);
        return (int) $u->ra_shop_id;
    }

    public function page(Request $r, string $kind)
    {
        $shop = $this->shop($r);
        $types = M::types($shop);
        $own = collect($types)->where('id', '>', 0)->values();
        $type = (int) $r->query('type');
        if (!$own->contains('id', $type)) $type = (int) ($own->firstWhere('on', true)['id'] ?? $own[0]['id'] ?? 0);
        if ($kind !== 'types' && !$type) return redirect()->route('ra.prices.manage', 'types');
        $brands = $kind === 'types' ? [] : M::brands($shop, $type);
        $data = ['kind' => $kind, 'type' => $type, 'types' => $types, 'brands' => $brands, 'add' => $r->boolean('add')];
        if ($kind === 'models') {
            $mine = collect($brands)->where('id', '>', 0)->values();
            $brand = (int) $r->query('brand');
            if (!$mine->contains('id', $brand)) $brand = (int) ($mine->firstWhere('on', true)['id'] ?? $mine[0]['id'] ?? 0);
            if (!$brand) return redirect()->route('ra.prices.manage', ['kind' => 'brands', 'type' => $type]);
            $data = ['brands' => $mine->filter(fn ($b) => $b['on'] || $b['id'] === $brand)->values()->all(), 'brand' => $brand] + $data + M::models($shop, $brand);
        }
        $tab = in_array($r->query('tab'), ['repairs', 'buy', 'sell'], true) ? $r->query('tab') : 'repairs';
        return view('ra.prices.manage', ['kind' => $kind, 'data' => $data + ['tab' => $tab], 'back' => route('ra.prices', array_filter(['tab' => $tab, 'type' => $type, 'brand' => $data['brand'] ?? 0]))]);
    }

    public function save(Request $r, string $kind)
    {
        $shop = $this->shop($r); $u = (int) $r->user()->id;
        // Models come as one line of text each: a brand can have hundreds, more than PHP takes as separate fields.
        if ($kind === 'models') {
            $d = $r->validate(['brand' => 'required|integer|min:1', 'on' => 'nullable|string|max:20000', 'order' => 'nullable|string|max:20000', 'moved' => 'required|in:same,own,newest']);
            $ids = fn (?string $x) => array_values(array_unique(preg_grep('/^m?[1-9][0-9]{0,17}$/D', explode(',', (string) $x))));
            return response()->json(['ok' => true] + M::saveModels($shop, $u, (int) $d['brand'], $ids($d['on'] ?? ''), match ($d['moved']) { 'same' => null, 'newest' => [], 'own' => $ids($d['order'] ?? '') }));
        }
        $d = $r->validate(['type' => 'nullable|integer|min:0', 'on' => 'array|max:300', 'on.*' => 'integer|min:1|distinct', 'names' => 'array|max:60', 'names.*' => 'string|max:100']);
        M::show($shop, $u, $kind, array_map('intval', $d['on'] ?? []), $d['names'] ?? [], (int) ($d['type'] ?? 0));
        return response()->json(['ok' => true]);
    }

    public function add(Request $r, string $kind)
    {
        $shop = $this->shop($r); $u = (int) $r->user()->id;
        $d = $r->validate(['name' => 'required|string|max:150', 'type' => 'nullable|integer|min:1', 'brand' => 'nullable|integer|min:1', 'year' => 'nullable|integer|min:2000|max:'.(now()->year + 1)]);
        $id = $kind === 'models' ? M::addModel($shop, $u, (int) ($d['brand'] ?? 0), $d['name'], isset($d['year']) ? (int) $d['year'] : null) : M::add($shop, $u, $kind, $d['name'], (int) ($d['type'] ?? 0));
        return response()->json(['id' => $id]);
    }

    public function picture(Request $r, string $kind, int $id)
    {
        $shop = $this->shop($r);
        abort_if($kind === 'models', 404);
        $d = $r->validate(['use' => 'required|in:all,repairs,buy,sell', 'picture' => 'nullable|file|max:3072']);
        return response()->json(['pic' => (object) M::picture($shop, (int) $r->user()->id, $kind, $id, $d['use'], $r->file('picture'))]);
    }

    public function year(Request $r, int $id)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['year' => 'nullable|integer|min:2000|max:'.(now()->year + 1)]);
        M::year($shop, $id, isset($d['year']) ? (int) $d['year'] : null);
        return response()->json(['ok' => true]);
    }
}
