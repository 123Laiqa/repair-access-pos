<?php

namespace App\Services\Staff;

use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Named roles a shop makes for itself. Each starts from manager, cashier or technician and only ever closes areas:
 * it can never open a page the starting role could not. Limits stay in force until the person is taken off the role,
 * even when the staff-roles switch is turned off.
 */
final class RaStaffRoles
{
    public const BASES = ['manager' => 'Manager', 'cashier' => 'Cashier', 'technician' => 'Technician'];
    /** key => [name, what it covers, starting roles that have it, first part of the address after /pos/ (a trailing - matches any ending)] */
    public const AREAS = [
        'till' => ['Checkout, receipts and invoices', 'Selling at the till, past sales, gift cards and points', ['manager', 'cashier'], ['checkout', 'till', 'terminal-payments', 'gift-cards', 'loyalty', 'store-credit', 'repeat-bills', 'sales', 'invoices', 'invoices-export', 'online-payments', 'payment-events']],
        'refunds' => ['Returns and refunds', 'Returns, refunds, exchanges and credit notes', ['manager', 'cashier'], ['returns', 'exchanges', 'credit-notes', 'account-credits']],
        'discounts' => ['Discounts and price lists', 'Promo codes, price lists and customer groups', ['manager'], ['discounts', 'price-lists', 'customer-groups']],
        'money' => ['Till money and expenses', 'Opening and closing the till, cash in and out, expenses and customer credit', ['manager', 'cashier'], ['financial', 'till-setup', 'expenses', 'accounts', 'credit-accounts', 'payment-methods', 'payment-accounts']],
        'reports' => ['Reports', 'Sales, profit, staff and stock reports', ['manager'], ['reports', 'commissions', 'email-reports', 'dashboard', 'growth']],
        'repairs' => ['Repairs', 'Repair tickets, estimates and the repair calendar', ['manager', 'cashier', 'technician'], ['repairs', 'repair-', 'online-repair-requests', 'estimates', 'diagnostics', 'loaner-assets', 'appointments', 'google-calendar', 'ticket-sections']],
        'customers' => ['Customers', 'Customer records, devices, leads and complaints', ['manager', 'cashier', 'technician'], ['customers', 'customer-records', 'customer-devices', 'customer-services', 'customer-support', 'customer-complaints', 'customer-complaint-notifications', 'leads']],
        'stock' => ['Products and stock', 'Products, prices, stock levels, stocktake and refurbishment', ['manager', 'cashier', 'technician'], ['products', 'product-photos', 'phones', 'inventory', 'stock', 'stock-', 'stocktake', 'damaged-stock', 'refurb', 'labels', 'catalog', 'catalogue', 'catalog-manager', 'master-catalogue', 'published-catalogue', 'price-grid', 'grids', 'pricing', 'device-pricing', 'record-spreadsheets']],
        'buying' => ['Buying and suppliers', 'Purchase orders, suppliers and trade buying', ['manager'], ['purchase-orders', 'procurement-operations', 'supplier-', 'trade-buying', 'marketplace', 'buying', 'invited-shops']],
        'messages' => ['Mailbox, chat and WhatsApp', 'Shop email, website chat and WhatsApp', ['manager', 'cashier'], ['email', 'live-chat', 'whatsapp', 'sms']],
        'marketing' => ['Marketing', 'Offers, reviews, newsletters and search listings', ['manager'], ['marketing', 'whatsapp-offers', 'seo', 'daily-tips', 'academy', 'trade-signups', 'reviews', 'ai-feature-chat', 'mailchimp', 'klaviyo', 'google']],
        'website' => ['Website', 'Website pages, orders and requests', ['manager'], ['website', 'website-', 'storefront']],
    ];
    /** Staff phone app addresses (api/v1/staff/...) and home tiles. */
    private const APP = ['sales' => 'till', 'card' => 'till', 'repairs' => 'repairs', 'stock' => 'stock', 'damaged-stock' => 'stock', 'credit-accounts' => 'money'];
    private const TILES = ['new_sale' => 'till', 'sales_today' => 'reports', 'book_repair' => 'repairs', 'repairs_due' => 'repairs', 'my_jobs' => 'repairs', 'update_status' => 'repairs', 'add_photos' => 'repairs', 'find_customer' => 'customers',
        'stock_alerts' => 'stock', 'scan_stock' => 'stock', 'receive_goods' => 'stock', 'transfers' => 'stock', 'stock_requests' => 'stock'];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_staff_roles') && RaShopFeatures::allows($shop, 'staff-roles');
    }

    /** @return list<string> areas closed to this person */
    public static function closed(?User $u): array
    {
        if (!$u || !$u->ra_shop_id || !isset(self::BASES[$u->ra_role])) return [];
        $seen = request()->attributes->get('ra_closed_areas', []);
        if (isset($seen[$u->id])) return $seen[$u->id];
        $raw = Schema::hasTable('ra_staff_role_users') ? DB::table('ra_staff_role_users as m')->join('ra_staff_roles as r', 'r.id', '=', 'm.ra_staff_role_id')->where('m.user_id', $u->id)->where('r.ra_shop_id', $u->ra_shop_id)->value('r.closed') : null;
        $seen[$u->id] = array_values(array_intersect(array_keys(self::AREAS), (array) json_decode((string) $raw, true)));
        request()->attributes->set('ra_closed_areas', $seen);
        return $seen[$u->id];
    }

    public static function area(string $path): ?string
    {
        if (!preg_match('#^/?pos/([a-z0-9-]+)#', $path, $m)) return null;
        foreach (self::AREAS as $key => $a) if (in_array($m[1], $a[3], true)) return $key;
        foreach (self::AREAS as $key => $a) foreach ($a[3] as $p) if (str_ends_with($p, '-') && str_starts_with($m[1], $p)) return $key;
        return null;
    }

    public static function blocks(?User $u, string $path): bool
    {
        $closed = self::closed($u);
        return $closed && in_array(self::area($path), $closed, true);
    }

    /** The staff app, and Repair Agent Pro which can work anywhere in the shop. */
    public static function blocksApp(User $u, string $path): bool
    {
        $closed = self::closed($u);
        if (!$closed) return false;
        if (!preg_match('#^/?api/v1/staff/([a-z-]+)#', $path, $m)) return true;
        return in_array(self::APP[$m[1]] ?? '', $closed, true);
    }

    public static function tile(User $u, string $tile): bool
    {
        return !in_array(self::TILES[$tile] ?? '', self::closed($u), true);
    }

    // ---- Setting up ------------------------------------------------------------------------------

    public static function find(int $shop, int $id): object
    {
        return DB::table('ra_staff_roles')->where('ra_shop_id', $shop)->where('id', $id)->first() ?? abort(404);
    }

    public static function save(User $owner, ?int $id, string $name, string $base, array $open): int
    {
        $shop = (int) $owner->ra_shop_id; $name = trim(preg_replace('/\s+/', ' ', $name));
        $mine = array_keys(array_filter(self::AREAS, fn ($a) => in_array($base, $a[2], true)));
        $closed = array_values(array_diff($mine, $open));
        if (!$closed) throw ValidationException::withMessages(['open' => 'Leave out at least one area. With everything open this is the same as '.self::BASES[$base].'.']);
        if (count($closed) === count($mine)) throw ValidationException::withMessages(['open' => 'Choose at least one area this role can use.']);
        if (in_array(mb_strtolower($name), ['owner', 'super admin', ...array_map('mb_strtolower', self::BASES)], true)) throw ValidationException::withMessages(['name' => 'That name is already used by a standard role.']);
        return DB::transaction(function () use ($owner, $shop, $id, $name, $base, $closed) {
            $old = $id ? DB::table('ra_staff_roles')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first() : null;
            abort_if($id && !$old, 404);
            if (DB::table('ra_staff_roles')->where('ra_shop_id', $shop)->where('name', $name)->when($id, fn ($q) => $q->where('id', '<>', $id))->exists()) throw ValidationException::withMessages(['name' => 'You already have a role with that name.']);
            if ($old && $old->base_role !== $base && DB::table('ra_staff_role_users')->where('ra_staff_role_id', $id)->exists()) throw ValidationException::withMessages(['base_role' => 'People have this role. Take them off it before changing what it starts from.']);
            $row = ['name' => $name, 'base_role' => $base, 'closed' => json_encode($closed), 'updated_at' => now()];
            $id ? DB::table('ra_staff_roles')->where('id', $id)->update($row) : $id = DB::table('ra_staff_roles')->insertGetId($row + ['ra_shop_id' => $shop, 'created_at' => now()]);
            self::log($owner, $old ? 'staff_role.changed' : 'staff_role.created', ['role_id' => $id, 'name' => $name, 'base_role' => $base, 'closed' => $closed, 'closed_before' => $old ? json_decode($old->closed, true) : null]);
            return (int) $id;
        }, 3);
    }

    public static function delete(User $owner, int $id): void
    {
        DB::transaction(function () use ($owner, $id) {
            $role = DB::table('ra_staff_roles')->where('ra_shop_id', $owner->ra_shop_id)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            // Deleting a role in use would quietly give people more access.
            if (DB::table('ra_staff_role_users')->where('ra_staff_role_id', $id)->exists()) throw ValidationException::withMessages(['role' => 'Move the people on this role to another one first.']);
            DB::table('ra_staff_roles')->where('id', $id)->delete();
            self::log($owner, 'staff_role.deleted', ['role_id' => $id, 'name' => $role->name]);
        }, 3);
    }

    /** Null puts the person back on their standard role. A named role also sets the standard role it starts from. */
    public static function assign(User $owner, int $user, ?int $role): void
    {
        DB::transaction(function () use ($owner, $user, $role) {
            $u = User::where('ra_shop_id', $owner->ra_shop_id)->where('id', $user)->whereIn('ra_role', array_keys(self::BASES))->whereNull('ra_support_grant_id')->lockForUpdate()->first() ?? abort(404);
            $r = $role ? self::find((int) $owner->ra_shop_id, $role) : null;
            $before = DB::table('ra_staff_role_users as m')->join('ra_staff_roles as r', 'r.id', '=', 'm.ra_staff_role_id')->where('m.user_id', $user)->value('r.name');
            $was = $u->ra_role;
            if ($r) {
                DB::table('ra_staff_role_users')->updateOrInsert(['user_id' => $user], ['ra_staff_role_id' => $r->id]);
                if ($was !== $r->base_role) $u->update(['ra_role' => $r->base_role]);
            } else DB::table('ra_staff_role_users')->where('user_id', $user)->delete();
            self::log($owner, 'staff_role.assigned', ['staff_id' => $user, 'from' => $before ?? $was, 'to' => $r->name ?? $was, 'role_from' => $was, 'role_to' => $u->ra_role]);
        }, 3);
    }

    private static function log(User $u, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
