<?php
namespace App\Support;

use App\Models\RaShop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Module permission gate. Always combine with the existing tenant and branch guards. */
final class RaW118ModuleAccess
{
    public const MODULES = ['complaints', 'notifications', 'support'];

    public static function allows($user, string $module): bool
    {
        if (!in_array($module, self::MODULES, true) || !$user || $user->trashed() || $user->ra_status !== 'active') return false;
        if ($user->ra_role === 'super_admin') return true;
        if (!in_array($user->ra_role, ['owner','manager','cashier'], true) || !$user->ra_shop_id) return false;
        try {
            if (!RaShop::whereKey($user->ra_shop_id)->where('status', 'approved')->exists()) return false;
            if ($user->ra_role === 'owner') return true;
            // Until the targeted migration is deployed, manager permissions retain
            // prior access, while cashier permissions remain denied (fail closed).
            if (!Schema::hasTable('ra_staff_module_access')) return $user->ra_role === 'manager';
            $row = DB::table('ra_staff_module_access')->where('ra_shop_id', $user->ra_shop_id)
                ->where('user_id', $user->id)->where('module_key', $module)->first(['enabled']);
            return $row ? (bool)$row->enabled : $user->ra_role === 'manager';
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function pathKey(string $path): ?string
    {
        if ($path === '/pos/customer-complaints' || str_starts_with($path, '/pos/customer-complaints/')) return 'complaints';
        if ($path === '/pos/customer-complaint-notifications' || str_starts_with($path, '/pos/customer-complaint-notifications/')) return 'notifications';
        if ($path === '/support' || str_starts_with($path, '/support/')) return 'support';
        return null;
    }
}
