<?php

namespace App\Http\Controllers;

use App\Services\RaStorefrontPageCopy;
use App\Support\RaDedicatedStorefront;
use Illuminate\Http\Request;

final class RaStorefrontPageCopyController extends Controller
{
    private function shop(Request $request): int
    {
        $shopId = RaDedicatedStorefront::shopId($request);
        $actor = $request->user();
        abort_unless($actor && $actor->ra_role === 'owner' && $actor->ra_status === 'active'
            && !$actor->trashed() && (int) $actor->ra_shop_id === $shopId, 403);
        return $shopId;
    }

    public function edit(Request $request)
    {
        return view('ra.website.page-copy', ['copy' => RaStorefrontPageCopy::forShop($this->shop($request))]);
    }

    public function update(Request $request)
    {
        $shopId = $this->shop($request);
        if ($request->has('public_contact_action')) {
            return app(RaPublicContactSettingsController::class)->update($request);
        }
        $values = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'brand_name' => ['present', 'nullable', 'string', 'max:100'],
            'headline' => ['present', 'nullable', 'string', 'max:140'],
            'intro' => ['present', 'nullable', 'string', 'max:600'],
        ]);
        RaStorefrontPageCopy::publish($shopId, (int) $request->user()->id, $values);
        return redirect()->route('ra.website.page-copy')->with('message', 'Homepage text published.');
    }
}
