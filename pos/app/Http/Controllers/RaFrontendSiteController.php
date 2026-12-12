<?php

namespace App\Http\Controllers;

use App\Support\RaFrontendSites;
use App\Support\RaStaffPortalOrigin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Super admin: shop-branded POS addresses whose cPanel holds only the forwarder and the shop's look. */
final class RaFrontendSiteController extends Controller
{
    private function admin(Request $request): object
    {
        $u = $request->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
        abort_unless(RaFrontendSites::installed(), 503, 'Shop POS addresses are not installed yet.');
        return $u;
    }

    private function audit(object $u, ?int $shop, string $action, array $details): void
    {
        if (Schema::hasTable('ra_audit_logs')) {
            DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $shop, 'action' => $action,
                'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function index(Request $request)
    {
        $this->admin($request);
        $sites = DB::table(RaFrontendSites::TABLE.' as f')->join('ra_shops as s', 's.id', '=', 'f.ra_shop_id')
            ->leftJoin('ra_branches as b', 'b.id', '=', 'f.default_branch_id')
            ->orderBy('f.host')->get(['f.*', 's.name as shop_name', 's.status as shop_status', 'b.name as branch_name']);
        $shops = DB::table('ra_shops')->where('status', 'approved')->orderBy('name')->get(['id', 'name']);
        $branches = DB::table('ra_branches')->whereIn('ra_shop_id', $shops->pluck('id'))->where('is_active', 1)->whereNull('deleted_at')
            ->orderBy('name')->get(['id', 'ra_shop_id', 'name'])->groupBy('ra_shop_id');
        return view('ra.admin_frontend_sites', ['sites' => $sites, 'shops' => $shops, 'branches' => $branches,
            'origin' => RaFrontendSites::ORIGIN_URL, 'legacyHost' => RaStaffPortalOrigin::PUBLIC_HOST]);
    }

    public function store(Request $request)
    {
        $u = $this->admin($request);
        $data = $request->validate([
            'host' => 'required|string|max:190',
            'ra_shop_id' => ['required', 'integer', Rule::exists('ra_shops', 'id')->where('status', 'approved')],
            'default_branch_id' => 'nullable|integer',
            'storefront_enabled' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ]);
        $host = RaFrontendSites::normalise($data['host']);
        $host = preg_replace('~^https?://~', '', $host);
        $host = explode('/', $host)[0];
        if (!RaFrontendSites::validHost($host)) throw ValidationException::withMessages(['host' => 'Enter an address like pos.yourshop.co.uk (no https:// or slashes).']);
        $ours = array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), RaStaffPortalOrigin::UPSTREAM_HOST]);
        if (in_array($host, $ours, true) || str_ends_with($host, '.phonelabsburnley.co.uk') && !str_starts_with($host, 'posdemo')) {
            throw ValidationException::withMessages(['host' => 'That address belongs to our own hosting. Use the shop’s own domain.']);
        }
        if (DB::table(RaFrontendSites::TABLE)->where('host', $host)->exists()) throw ValidationException::withMessages(['host' => 'That address is already set up.']);
        if (Schema::hasTable('ra_storefront_domains') && DB::table('ra_storefront_domains')->where('domain', $host)->where('ra_shop_id', '!=', $data['ra_shop_id'])->exists()) {
            throw ValidationException::withMessages(['host' => 'Another shop already uses that address for its website.']);
        }
        $branch = $data['default_branch_id'] ?? null;
        if ($branch !== null && !DB::table('ra_branches')->where('id', $branch)->where('ra_shop_id', $data['ra_shop_id'])->exists()) {
            throw ValidationException::withMessages(['default_branch_id' => 'That branch belongs to a different shop.']);
        }
        $id = DB::table(RaFrontendSites::TABLE)->insertGetId([
            'host' => $host, 'slug' => RaFrontendSites::slug($host), 'ra_shop_id' => $data['ra_shop_id'], 'default_branch_id' => $branch,
            'secret' => Crypt::encryptString(RaFrontendSites::newSecret()), 'status' => 'active',
            'storefront_enabled' => (bool) ($data['storefront_enabled'] ?? false), 'notes' => $data['notes'] ?? null,
            'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        RaFrontendSites::forgetInstalled();
        $this->audit($u, (int) $data['ra_shop_id'], 'frontend_site.created', ['host' => $host, 'id' => $id]);
        return redirect()->route('ra.admin.frontend')->with('message', $host.' added. Download its install package and upload it to the shop’s cPanel.');
    }

    public function update(Request $request, int $id)
    {
        $u = $this->admin($request);
        $site = DB::table(RaFrontendSites::TABLE)->where('id', $id)->first();
        abort_unless($site, 404);
        $action = $request->validate(['action' => ['required', Rule::in(['enable', 'disable', 'storefront_on', 'storefront_off', 'preview_on', 'preview_off', 'rotate', 'assets', 'branch'])]])['action'];
        $change = match ($action) {
            'enable' => ['status' => 'active'],
            'disable' => ['status' => 'disabled'],
            'storefront_on' => ['storefront_enabled' => true],
            'storefront_off' => ['storefront_enabled' => false],
            'preview_on' => ['preview_only' => true],
            'preview_off' => ['preview_only' => false],
            'rotate' => ['secret' => Crypt::encryptString(RaFrontendSites::newSecret())],
            'assets' => ['assets_version' => (int) $site->assets_version + 1],
            'branch' => ['default_branch_id' => $this->branchFor($request, (int) $site->ra_shop_id)],
        };
        DB::table(RaFrontendSites::TABLE)->where('id', $id)->update($change + ['updated_at' => now()]);
        $this->audit($u, (int) $site->ra_shop_id, 'frontend_site.'.$action, ['host' => $site->host]);
        $msg = match ($action) {
            'rotate' => 'New key made. The old package on '.$site->host.' stops working now: download the new package and replace ra-config.php there.',
            'disable' => $site->host.' is switched off. Visitors see “not found”.',
            'preview_on' => $site->host.' is now preview only: customers can browse, but requests, sign-ins and sign-ups are refused.',
            'preview_off' => $site->host.' takes customer requests again.',
            'assets' => 'Look refreshed: browsers will load the latest site-assets files for '.$site->host.'.',
            default => 'Saved.',
        };
        return redirect()->route('ra.admin.frontend')->with('message', $msg);
    }

    private function branchFor(Request $request, int $shop): ?int
    {
        $b = $request->input('default_branch_id');
        if ($b === null || $b === '') return null;
        abort_unless(DB::table('ra_branches')->where('id', (int) $b)->where('ra_shop_id', $shop)->exists(), 422);
        return (int) $b;
    }

    public function package(Request $request, int $id)
    {
        $u = $this->admin($request);
        $site = DB::table(RaFrontendSites::TABLE)->where('id', $id)->first();
        abort_unless($site, 404);
        $path = RaFrontendSites::package($site);
        $this->audit($u, (int) $site->ra_shop_id, 'frontend_site.package_downloaded', ['host' => $site->host]);
        return response()->download($path, 'pos-frontend-'.$site->slug.'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store'])
            ->deleteFileAfterSend(true);
    }
}
