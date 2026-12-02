<?php

namespace App\Http\Controllers;

use App\Services\StorefrontHomeSections as Sections;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class RaWebsiteHomeSectionsController extends Controller
{
    private function shop(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && !$user->trashed() && $user->ra_role === 'owner' && $user->ra_status === 'active', 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists()
            && RaShopFeatures::allows($shop, Sections::FEATURE), 403);
        return $shop;
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        $search = trim($request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '');
        $sections = Sections::states($shop);
        $ids = array_merge(...array_column($sections, 'ids'));
        $names = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids)->pluck('name', 'id');
        $candidates = Sections::candidates($shop);
        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $candidates->whereRaw("(p.name LIKE ? ESCAPE '!' OR p.sku LIKE ? ESCAPE '!')", [$pattern, $pattern]);
        }
        $products = $candidates->orderBy('p.name')->orderBy('p.id')->paginate(15)->withQueryString();
        return view('ra.website.home-sections', compact('sections', 'products', 'names', 'search'));
    }

    public function update(Request $request, string $section)
    {
        $shop = $this->shop($request);
        abort_unless(isset(Sections::SECTIONS[$section]), 404);
        $input = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'action' => ['required', Rule::in(['mode', 'add', 'remove', 'move'])],
            'mode' => ['required_if:action,mode', Rule::in(['auto', 'manual'])],
            'product' => ['required_unless:action,mode', 'integer', 'min:1'],
            'position' => ['required_if:action,move', 'integer', 'min:1', 'max:'.Sections::SECTIONS[$section]['limit']],
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ]);
        Sections::change($shop, $section, $input);
        return redirect()->route('ra.website.home-sections', ['q' => $input['q'] ?? null, 'page' => $input['page'] ?? null])
            ->with('message', Sections::SECTIONS[$section]['name'].' updated.');
    }
}
