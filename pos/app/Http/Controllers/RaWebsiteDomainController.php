<?php

namespace App\Http\Controllers;

use App\Support\StorefrontTenant;
use App\Support\RaPortalHosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Shop owners register the domains their customer website runs on and choose its main branch. */
final class RaWebsiteDomainController extends Controller
{
    private function owner(Request $request): object
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed() && $user->ra_role === 'owner', 403);
        abort_unless(DB::table('ra_shops')->where('id', $user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        abort_unless(Schema::hasTable('ra_storefront_domains'), 503, 'Website domains are not installed yet.');
        return $user;
    }

    private function branches(int $shop)
    {
        return DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at')->orderBy('id')->get(['id', 'name']);
    }

    public function index(Request $request)
    {
        $user = $this->owner($request);
        $domains = DB::table('ra_storefront_domains as d')->leftJoin('ra_branches as b', 'b.id', '=', 'd.default_branch_id')
            ->where('d.ra_shop_id', $user->ra_shop_id)->orderBy('d.domain')->get(['d.id', 'd.domain', 'd.display_name', 'd.default_branch_id', 'b.name as branch_name']);
        return view('ra.website_domains', ['domains' => $domains, 'branches' => $this->branches((int) $user->ra_shop_id)]);
    }

    public function store(Request $request)
    {
        $user = $this->owner($request);
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'display_name' => ['nullable', 'string', 'max:120'],
            'default_branch_id' => ['nullable', 'integer', Rule::in($this->branches((int) $user->ra_shop_id)->pluck('id')->all())],
        ]);
        $domain = StorefrontTenant::normalise(preg_replace('#^https?://#i', '', rtrim(trim($data['domain']), '/')) ?? '');
        if (!preg_match('/^(?=.{4,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
            throw ValidationException::withMessages(['domain' => 'Enter a domain like myshop.co.uk or shop.myshop.co.uk.']);
        }
        if (DB::table('ra_storefront_domains')->where('domain', $domain)->exists()) {
            throw ValidationException::withMessages(['domain' => 'This domain is already registered.']);
        }
        if (RaPortalHosts::reservedForPortal($domain) || in_array($domain, array_map([StorefrontTenant::class, 'normalise'], [parse_url((string) config('app.url'), PHP_URL_HOST) ?? '']), true)) {
            // Say which address it clashes with, so a website address registered by mistake as a POS address can be found.
            $site = \App\Support\RaFrontendSites::installed() ? DB::table(\App\Support\RaFrontendSites::TABLE)->where('host', $domain)->first(['status', 'ra_shop_id']) : null;
            throw ValidationException::withMessages(['domain' => $site
                ? 'This address is registered as a shop POS address'.($site->status === 'active' ? '' : ' (switched off)').'. Ask Repair Access to remove it from POS addresses before using it for your website.'
                : 'This is the POS address and cannot be used for a shop website.']);
        }
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $user->ra_shop_id, 'domain' => $domain,
            'display_name' => isset($data['display_name']) && trim($data['display_name']) !== '' ? trim($data['display_name']) : null,
            'default_branch_id' => $data['default_branch_id'] ?? null, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $user->id, 'ra_shop_id' => $user->ra_shop_id, 'action' => 'website.domain_added',
            'details' => json_encode(['domain' => $domain]), 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Domain saved. Point its DNS to this server and ask your administrator to add it in hosting.');
    }

    public function update(Request $request, int $id)
    {
        $user = $this->owner($request);
        $data = $request->validate(['default_branch_id' => ['nullable', 'integer', Rule::in($this->branches((int) $user->ra_shop_id)->pluck('id')->all())],
            'display_name' => ['nullable', 'string', 'max:120']]);
        $changed = DB::table('ra_storefront_domains')->where('id', $id)->where('ra_shop_id', $user->ra_shop_id)
            ->update(['default_branch_id' => $data['default_branch_id'] ?? null,
                'display_name' => isset($data['display_name']) && trim($data['display_name']) !== '' ? trim($data['display_name']) : null, 'updated_at' => now()]);
        abort_unless($changed === 1, 404);
        return back()->with('message', 'Website settings updated.');
    }

    public function destroy(Request $request, int $id)
    {
        $user = $this->owner($request);
        $row = DB::table('ra_storefront_domains')->where('id', $id)->where('ra_shop_id', $user->ra_shop_id)->first();
        abort_unless($row, 404);
        abort_if(\App\Support\RaFrontendSites::reserved(strtolower($row->domain)), 409, 'This is the registered address for your customer website and POS.');
        DB::table('ra_storefront_domains')->where('id', $id)->delete();
        DB::table('ra_audit_logs')->insert(['actor_id' => $user->id, 'ra_shop_id' => $user->ra_shop_id, 'action' => 'website.domain_removed',
            'details' => json_encode(['domain' => $row->domain]), 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Domain removed.');
    }
}
