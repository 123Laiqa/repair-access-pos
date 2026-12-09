<?php

namespace App\Http\Controllers;

use App\Services\RaStorefrontPublicContact;
use App\Support\RaDedicatedStorefront;
use App\Support\RaStaffPortalOrigin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RaPublicContactSettingsController extends Controller
{
    private function owner(Request $request): object
    {
        $actor = $request->user();
        abort_unless($actor && !$actor->trashed() && $actor->ra_role === 'owner' && $actor->ra_status === 'active'
            && DB::table('ra_shops')->where('id', $actor->ra_shop_id)->where('status', 'approved')->exists(), 403);
        if ($request->attributes->get(RaDedicatedStorefront::ORIGIN) === true || RaStaffPortalOrigin::matches($request)
            || $request->getHost() === RaStaffPortalOrigin::PUBLIC_HOST) {
            abort_unless((int)$actor->ra_shop_id === RaDedicatedStorefront::shopId($request), 403);
        }
        return $actor;
    }

    public function index(Request $request)
    {
        $this->owner($request);
        return view('ra.website.public-contact-editor');
    }

    public function update(Request $request)
    {
        $actor = $this->owner($request);
        $intent = $request->validate(['public_contact_action'=>['required','in:contact,branch']])['public_contact_action'];
        if ($intent === 'branch') return $this->branch($request, $actor);

        $data = $request->validate([
            'address' => ['nullable', 'string', 'max:500'], 'phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9 ()\-.]+$/D', 'regex:/[0-9]/'],
            'email' => ['nullable', 'email:filter', 'max:254', 'regex:/^[^\s\x00-\x1F\x7F?&#%]+$/D'],
            'opening_hours' => ['nullable', 'string', 'max:1000'], 'website' => ['nullable', 'url:https', 'max:500'],
            'public_contact_revision' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
        ]);
        if (!empty($data['website'])) {
            $url = parse_url($data['website']);
            if (!is_array($url) || strtolower($url['scheme'] ?? '') !== 'https' || empty($url['host']) || isset($url['user']) || isset($url['pass'])) {
                throw ValidationException::withMessages(['website' => 'Enter a public HTTPS website address.']);
            }
        }
        RaStorefrontPublicContact::save((int) $actor->ra_shop_id, (int) $actor->id, $data, $data['public_contact_revision']);
        return redirect()->route($request->routeIs('ra.website.page-copy.update') ? 'ra.website.page-copy' : 'ra.website.public-contact')->with('message', 'Public contact details saved.');
    }

    private function branch(Request $request, object $actor)
    {
        $data = $request->validate(['fields'=>['sometimes','array','max:3'],'fields.*'=>['required','string','distinct','in:phone,email,opening_hours'],
            'branch_id'=>['required','integer','min:1'],'public_contact_revision'=>['required','regex:/^[a-f0-9]{64}$/D']]);
        RaStorefrontPublicContact::saveBranch((int)$actor->ra_shop_id, (int)$actor->id, (int)$data['branch_id'], $data['fields'] ?? [], $data['public_contact_revision']);
        return redirect()->route($request->routeIs('ra.website.page-copy.update') ? 'ra.website.page-copy' : 'ra.website.public-contact')->with('message', 'Branch publication saved.');
    }
}
