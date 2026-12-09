<?php
namespace App\Http\Middleware;

use App\Support\RaRepairSlug;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Translate only designated /pos/repairs and /pos/repair-quotes route {id} parameters. */
class RaResolveRepairSlug
{
    public function handle(Request $request, Closure $next)
    {
        $route = $request->route();
        $value = $route ? $route->parameter('id') : null;
        abort_unless(is_string($value) || is_int($value), 404);
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed(), 403);
        $query = DB::table('ra_repairs')->where('ra_shop_id', (int)$user->ra_shop_id);
        if (ctype_digit((string)$value)) {
            $query->where('id', (int)$value);
        } else {
            abort_unless((bool) preg_match('/^[a-z0-9][a-z0-9-]{3,120}$/', (string)$value), 404);
            $query->where('slug', $value);
        }
        $repair = $query->first(['id','ra_branch_id','assigned_to']);
        abort_unless($repair, 404);
        $branch = \App\Models\RaBranch::query()->where('id', $repair->ra_branch_id)
            ->where('ra_shop_id', (int)$user->ra_shop_id)->where('is_active', 1)->exists();
        abort_unless($branch, 404);
        if ($user->ra_role !== 'owner') {
            $membership = DB::table('ra_branch_user')->where('ra_shop_id', (int)$user->ra_shop_id)
                ->where('ra_branch_id', $repair->ra_branch_id)->where('user_id', $user->id)->exists();
            abort_unless($membership, 404);
        }
        if ($user->ra_role === 'technician') {
            abort_unless((int)$repair->assigned_to === (int)$user->id, 404);
        }
        $key = RaRepairSlug::key($repair->id);
        if ($request->isMethod('GET') && (string)$value !== $key) {
            $path = $request->path();
            $updatedPath = preg_replace('~(?<=/)' . preg_quote((string)$value, '~') . '(?=/|$)~', $key, $path, 1);
            if ($updatedPath && $updatedPath !== $path) {
                $target = '/' . ltrim($updatedPath, '/');
                $qs = $request->getQueryString();
                return redirect($target . ($qs ? '?' . $qs : ''), 302);
            }
        }
        $route->setParameter('id', (int)$repair->id);
        return $next($request);
    }
}
