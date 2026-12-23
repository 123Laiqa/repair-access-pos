<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaShopFeatures;
use App\Support\RaSimpler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's short "Set up your shop" list. Whether a step is complete is read from the shop itself, so opening the list
 * changes nothing, and Skip only hides it for that owner in that shop.
 */
final class RaFirstSetup
{
    public static function for(User $u): bool
    {
        return $u->ra_role === 'owner' && !$u->ra_support_grant_id && RaSimpler::on($u) && Schema::hasTable('ra_setup_skips');
    }

    /** @return list<array{name: string, state: string, note: string, url: string}> state: Complete, Next, To do or Needs attention */
    public static function steps(int $shop): array
    {
        $on = fn (string $f) => RaShopFeatures::allows($shop, $f);
        $branches = DB::table('ra_branches')->where('ra_shop_id', $shop)->whereNull('deleted_at')->pluck('is_active');
        $staff = DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', '<>', 'owner')->where('ra_status', 'active')->whereNull('deleted_at')->pluck('id');
        $placed = DB::table('ra_branch_user')->where('ra_shop_id', $shop)->whereIn('user_id', $staff)->distinct()->pluck('user_id');
        $steps = [['Branches', $branches->contains(true), $branches->isNotEmpty() && !$branches->contains(true) ? 'No branch is open for work' : null, 'Where you work', 'ra.branches'],
            ['Staff access', $staff->isNotEmpty(), $staff->diff($placed)->isNotEmpty() ? $staff->diff($placed)->count().' without a branch' : null, 'Who can sign in, and where', 'ra.staff']];
        if ($on('retail-checkout')) $steps[] = ['Till', DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', true)->where('price_pence', '>', 0)->exists(), null, 'A product with a price to sell', 'ra.products'];
        if ($on('retail-repairs') && Schema::hasTable('ra_repair_services')) $steps[] = ['Repair prices', DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', true)->exists(), null, 'What you charge for each repair', 'ra.catalog2.repairs'];
        $out = []; $next = false;
        foreach ($steps as [$name, $done, $wrong, $note, $route]) {
            if (!Route::has($route)) continue;
            $state = $wrong ? 'Needs attention' : ($done ? 'Complete' : ($next ? 'To do' : 'Next'));
            $next = $next || $state === 'Next';
            $out[] = ['name' => $name, 'state' => $state, 'note' => $wrong ?? $note, 'url' => route($route)];
        }
        return $out;
    }

    public static function skipped(User $u): bool
    {
        return DB::table('ra_setup_skips')->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->exists();
    }

    public static function skip(User $u, bool $skip): void
    {
        $mine = ['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id];
        $skip ? DB::table('ra_setup_skips')->updateOrInsert($mine, ['created_at' => now(), 'updated_at' => now()]) : DB::table('ra_setup_skips')->where($mine)->delete();
    }
}
