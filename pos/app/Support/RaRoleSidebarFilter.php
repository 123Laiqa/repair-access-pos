<?php
namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Support\RaW118ModuleAccess;

/** W64. Presentation-only server-side sidebar filter; controllers remain authoritative. */
final class RaRoleSidebarFilter
{
    /** All prefixes are path-based, never derived from untrusted role input. */
    private const CASHIER = [
        '/pos', '/pos/hours', '/pos/checkout', '/pos/repairs', '/pos/repairs/fast',
        '/pos/customers', '/pos/products', '/pos/repairs/notifications',
        '/pos/repair-notifications', '/pos/repair-quotes', '/pos/repair-board', '/pos/repair-calendar',
        '/pos/hardware', '/pos/customer-services', '/pos/stock-requests', '/pos/damaged-stock', '/pos/estimates', '/pos/leads',
        '/pos/manage-features', // the Plugins cards; the link is only made for shops that have them
    ];
    private const STAFF = [
        '/pos', '/pos/hours', '/pos/repairs', '/pos/repairs/fast', '/pos/repair-requests',
        '/pos/online-repair-requests', '/pos/repair-board', '/pos/repair-calendar',
        '/pos/repair-notifications', '/pos/customers', '/pos/customer-services',
        '/pos/stock-requests', '/pos/damaged-stock', '/pos/manage-features',
    ];
    private const MANAGER_DENY = [
        '/admin', '/pos/staff', '/pos/wholesale', '/pos/trade',
        '/pos/settings/counter', '/pos/branches/permanent',
        '/pos/finance/owner',
        // These pages open for owners only, so managers were shown links that gave an error.
        '/pos/tax-settings', '/pos/branch-tax-settings', '/pos/margin-evidence', '/pos/margin-preflight',
    ];
    private const OWNER_ONLY = [
        '/pos/staff', '/pos/wholesale', '/pos/trade', '/pos/settings/counter',
    ];

    private static function path(string $url): string
    {
        $path = parse_url(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_PATH);
        return is_string($path) ? (rtrim($path, '/') ?: '/') : '/';
    }
    private static function matches(string $path, string $prefix): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix.'/');
    }
    private static function hasPath(string $path, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) if (self::matches($path, $prefix)) return true;
        return false;
    }
    private static function isSupplier(int $shopId): bool
    {
        if ($shopId < 1) return false;
        try {
            return Schema::hasTable('ra_wholesale_supplier_applications')
                && DB::table('ra_wholesale_supplier_applications')
                    ->where('ra_shop_id', $shopId)->where('status', 'approved')->exists();
        } catch (\Throwable $e) {
            return false; // no permission granted by database errors
        }
    }
    private static function allowed(string $path, string $role, bool $supplier): bool
    {
        // Root links are never role controls; prevent unrecognized/administrative routes.
        if (self::matches($path, '/admin')) return $role === 'super_admin';
        if ($role === 'super_admin') return true;
        if ($role === 'owner') {
            // Supplier operations require approved supplier application; application remains visible.
            if (self::matches($path, '/pos/wholesale/supplier') && !$supplier) return false;
            return !self::matches($path, '/admin');
        }
        if ($role === 'manager') return !self::hasPath($path, self::MANAGER_DENY);
        if ($role === 'cashier') {
            if (self::hasPath($path, self::OWNER_ONLY)) return false;
            // /pos is root only, not blanket access to every /pos/* route.
            if ($path === '/pos') return true;
            if ($path === '/pos/hardware/setup') return false; // owners and managers only
            foreach (array_slice(self::CASHIER, 1) as $allow) if (self::matches($path, $allow)) return true;
            return false;
        }
        if (in_array($role, ['staff','technician'], true)) {
            if ($path === '/pos') return true;
            foreach (array_slice(self::STAFF, 1) as $allow) if (self::matches($path, $allow)) return true;
            return false;
        }
        return false;
    }

    /** Removes unauthorized links from already rendered nav HTML, preserving existing Blade/sidebar logic. */
    public static function render(string $html, $user): string
    {
        if (!$user) return '';
        $role=(string)($user->ra_role??'');
        $supplier=$role==='owner' && self::isSupplier((int)($user->ra_shop_id??0));
        $retailStates = [];
        if ($role !== 'super_admin' && !empty($user->ra_shop_id)) {
            try { $retailStates = \App\Support\RaShopFeatures::states((int)$user->ra_shop_id); }
            catch (\Throwable $e) { report($e); }
        }
        $filtered=preg_replace_callback('~<a\b(?=[^>]*class=["\'][^"\']*\bnav-link\b)[^>]*>.*?</a>~is',
            static function($m)use($role,$supplier,$user,$retailStates){
                if (!preg_match('~\bhref=["\']([^"\']*)["\']~i', $m[0],$href)) return '';
                $path=self::path($href[1]);
                if (\App\Services\Staff\RaStaffRoles::blocks($user, $path)) return '';
                $feature = \App\Support\RaRetailFeatureMap::key($path);
                if ($path === '/pos/catalog') {
                    $query = (string)(parse_url(html_entity_decode($href[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_QUERY) ?? '');
                    parse_str($query, $params);
                    $feature = ($params['tab'] ?? null) === 'intakes' ? 'retail-buyback' : 'retail-catalogue';
                }
                if ($path === '/pos/checkout') {
                    parse_str((string)(parse_url(html_entity_decode($href[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_QUERY) ?? ''), $params);
                    if ($role !== 'super_admin' && ($params['channel'] ?? null) === 'accessories' && !($retailStates['retail-accessories']['enabled'] ?? false)) return '';
                }
                // POS-02 wind-down: a switched-off Trade feature keeps its job history link.
                $windDownHistory = $feature === 'retail-trade' && $path === '/pos/trade/jobs' && ($retailStates[$feature]['entitled'] ?? false);
                if ($role !== 'super_admin' && $feature !== null && !($retailStates[$feature]['enabled'] ?? false) && !$windDownHistory) return '';
                $module = RaW118ModuleAccess::pathKey($path);
                if ($module !== null) return RaW118ModuleAccess::allows($user,$module)?$m[0]:'';
                return self::allowed($path,$role,$supplier)?$m[0]:'';
            },$html);
        if ($filtered === null) return ''; // fail closed on invalid regex
        // Hide decorative 'Upcoming/unavailable' entries for restricted roles.
        if ($role !== 'owner' && $role !== 'super_admin') {
            $filtered=preg_replace('~<span\b(?=[^>]*class=["\'][^"\']*\bnav-link\s+unavailable\b)[^>]*>.*?</span>~is','',$filtered)??$filtered;
        }
        // Empty section labels have no usable links; keep names only for sections with links.
        $filtered=preg_replace('~<div\s+class=["\']nav-label["\']>[^<]*</div>(?=(?:(?!<a\b|<div\s+class=["\']nav-label["\']).)*<div\s+class=["\']nav-label["\'])~is','',$filtered)??$filtered;
        return $filtered;
    }
}
