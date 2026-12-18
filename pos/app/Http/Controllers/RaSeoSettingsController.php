<?php

namespace App\Http\Controllers;

use App\Services\RaSeo;
use App\Services\RaWebsiteSettings;
use App\Services\StorefrontCatalogue;
use App\Support\RaDedicatedStorefront;
use App\Support\RaStaffPortalOrigin;
use App\Support\StorefrontTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** SEO A1: shop owners and managers switch website SEO on, set templates and review every generated page. */
final class RaSeoSettingsController extends Controller
{
    public static function admin(Request $request): object
    {
        $u = $request->user();
        abort_unless($u && !$u->trashed() && in_array($u->ra_role, ['owner', 'manager'], true) && $u->ra_status === 'active'
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        if ($request->attributes->get(RaDedicatedStorefront::ORIGIN) === true || RaStaffPortalOrigin::matches($request)) {
            abort_unless((int) $u->ra_shop_id === RaDedicatedStorefront::shopId($request), 403);
        }
        return $u;
    }

    /** The shop's public website addresses (frontend sites with the customer website switched on). */
    public static function hosts(int $shop): array
    {
        return DB::table('ra_frontend_sites')->where('ra_shop_id', $shop)->where('status', 'active')->where('storefront_enabled', true)
            ->orderBy('host')->pluck('host')->all();
    }

    /** The shop's public catalogue as the main branch's website sees it, or null when it cannot be built. */
    public static function catalogue(int $shop, array $site): ?array
    {
        $main = (int) ($site['main_branch']['id'] ?? DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->orderBy('id')->value('id'));
        try {
            StorefrontTenant::reset();
            StorefrontTenant::use($shop, $main);
            return StorefrontCatalogue::items(true);
        } catch (\RuntimeException) {
            return null;
        } finally {
            StorefrontTenant::reset();
        }
    }

    public function index(Request $request)
    {
        $u = self::admin($request);
        $shop = (int) $u->ra_shop_id;
        $settings = RaSeo::settings($shop);
        $site = app(RaWebsiteSettings::class)->publicSite($shop);
        $items = self::catalogue($shop, $site);
        $catalogueError = $items === null ? 'The website catalogue is not available for this shop yet.' : null;
        $pages = $items === null ? [] : RaSeo::pages($shop, $site, $items);
        $issues = RaSeo::issues($pages, $site);
        $counts = array_count_values(array_column($pages, 'type'));
        return view('ra.seo.settings', compact('settings', 'site', 'pages', 'issues', 'counts', 'catalogueError')
            + ['hosts' => self::hosts($shop), 'defaults' => RaSeo::DEFAULTS, 'area' => RaSeo::area($shop, $site)]);
    }

    public function update(Request $request)
    {
        $u = self::admin($request);
        $data = $request->validate([
            'enabled' => 'nullable|boolean', 'area' => 'nullable|string|max:120',
            'include_repairs' => 'nullable|boolean', 'include_products' => 'nullable|boolean', 'include_branches' => 'nullable|boolean',
            'booking_path' => ['nullable', 'string', 'max:190', 'regex:~^/[A-Za-z0-9/_\-#?=&.]*$~D'],
            'repair_title' => 'nullable|string|max:190', 'repair_description' => 'nullable|string|max:300',
            'product_title' => 'nullable|string|max:190', 'product_description' => 'nullable|string|max:300',
        ], ['booking_path.regex' => 'Use a path on your own website that starts with /, for example /#repair.']);
        $row = ['enabled' => (bool) ($data['enabled'] ?? false), 'area' => $data['area'] ?? null,
            'include_repairs' => (bool) ($data['include_repairs'] ?? false), 'include_products' => (bool) ($data['include_products'] ?? false),
            'include_branches' => (bool) ($data['include_branches'] ?? false), 'booking_path' => $data['booking_path'] ?? null, 'updated_by' => $u->id];
        foreach (array_keys(RaSeo::DEFAULTS) as $k) {
            $v = trim((string) ($data[$k] ?? ''));
            $row[$k] = $v === '' || $v === RaSeo::DEFAULTS[$k] ? null : $v;
        }
        DB::table('ra_seo_settings')->updateOrInsert(['ra_shop_id' => $u->ra_shop_id], $row + ['updated_at' => now(), 'created_at' => now()]);
        $this->audit($u, 'seo.settings_saved', ['enabled' => $row['enabled']]);
        return redirect()->route('ra.seo.index')->with('message', $row['enabled'] ? 'SEO settings saved. Your SEO pages and sitemap are on.' : 'SEO settings saved. SEO pages are off.');
    }

    public function override(Request $request)
    {
        $u = self::admin($request);
        $data = $request->validate(['page_key' => ['required', 'regex:/^((repair|product|branch)-[0-9]+|service-[0-9]+-[a-z0-9-]{1,90})$/D'],
            'title' => 'nullable|string|max:190', 'description' => 'nullable|string|max:300']);
        $key = ['ra_shop_id' => $u->ra_shop_id, 'page_key' => $data['page_key']];
        if (trim((string) ($data['title'] ?? '')) === '' && trim((string) ($data['description'] ?? '')) === '') {
            DB::table('ra_seo_overrides')->where($key)->delete();
            $msg = 'Page reset to the automatic title and description.';
        } else {
            DB::table('ra_seo_overrides')->updateOrInsert($key, ['title' => ($data['title'] ?? null) ?: null, 'description' => ($data['description'] ?? null) ?: null,
                'updated_by' => $u->id, 'updated_at' => now(), 'created_at' => now()]);
            $msg = 'Page title and description saved.';
        }
        $this->audit($u, 'seo.page_override', ['page' => $data['page_key']]);
        return redirect()->route('ra.seo.index')->with('message', $msg);
    }

    private function audit(object $u, string $action, array $details): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('ra_audit_logs')) return;
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
