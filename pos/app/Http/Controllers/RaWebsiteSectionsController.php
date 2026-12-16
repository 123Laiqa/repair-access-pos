<?php

namespace App\Http\Controllers;

use App\Services\RaWebsiteSections as Sections;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * POS → Website → Sections. Owner-only, scoped to the signed-in owner's own approved shop,
 * so one shop can never change another shop's storefront.
 */
final class RaWebsiteSectionsController extends Controller
{
    private function shop(Request $request): int
    {
        abort_unless(Sections::enabled(), 404);
        $user = $request->user();
        abort_unless($user && !$user->trashed() && $user->ra_role === 'owner' && $user->ra_status === 'active', 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        return $shop;
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        return view('ra.website.sections', ['sections' => Sections::states($shop)]);
    }

    public function update(Request $request, string $section)
    {
        $shop = $this->shop($request);
        abort_unless(isset(Sections::SECTIONS[$section]), 404);
        $input = $request->validate(['enabled' => ['required', Rule::in(['0', '1'])]]);
        Sections::set($shop, $section, $input['enabled'] === '1', (int) $request->user()->id);
        return redirect()->route('ra.website.sections')
            ->with('message', Sections::SECTIONS[$section].($input['enabled'] === '1' ? ' is now shown on your website.' : ' is now hidden on your website.'));
    }
}
