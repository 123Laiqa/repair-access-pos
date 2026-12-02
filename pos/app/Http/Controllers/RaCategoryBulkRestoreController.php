<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** K03/K04 bulk restore: never calls permanent deletion or changes records outside the current approved shop. */
class RaCategoryBulkRestoreController extends Controller
{
    public function restore(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed()
            && $user->ra_shop_id && in_array($user->ra_role, ['owner','manager'], true), 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);

        $data = $request->validate([
            'category_ids' => 'required|array|min:1|max:25',
            'category_ids.*' => 'required|integer|min:1|distinct',
            'return_to' => 'nullable|in:all,categories',
        ]);
        $ids = array_map('intval', $data['category_ids']);
        sort($ids, SORT_NUMERIC);

        DB::transaction(function () use ($shop, $ids) {
            $rows = DB::table('ra_category_junk as j')
                ->join('ra_catalog_categories as c', function ($join) {
                    $join->on('c.id','=','j.category_id')->on('c.ra_shop_id','=','j.ra_shop_id');
                })
                ->where('j.ra_shop_id',$shop)
                ->whereIn('j.category_id',$ids)
                ->select('j.id as junk_id','j.category_id','j.was_active','c.parent_id')
                ->orderBy('j.category_id')
                ->lockForUpdate()->get();
            if ($rows->count() !== count($ids)) {
                throw ValidationException::withMessages(['category_ids' => 'One or more selected categories are not in this shop’s Junk. No changes made.']);
            }
            // Validate ALL selected parents before making any changes.
            foreach ($rows as $row) {
                if (!$row->parent_id) continue;
                $parent = DB::table('ra_catalog_categories')
                    ->where('ra_shop_id',$shop)->where('id',$row->parent_id)
                    ->lockForUpdate()->first();
                $parentIsJunk = DB::table('ra_category_junk')->where('ra_shop_id',$shop)
                    ->where('category_id',$row->parent_id)->exists();
                if (!$parent || !$parent->active || $parentIsJunk) {
                    throw ValidationException::withMessages(['category_ids' => 'Restore the active parent category first. No changes made.']);
                }
            }
            foreach ($rows as $row) {
                DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)
                    ->where('id',$row->category_id)
                    ->update(['active'=>(bool)$row->was_active,'updated_at'=>now()]);
                DB::table('ra_category_junk')->where('ra_shop_id',$shop)
                    ->where('id',$row->junk_id)->delete();
            }
        }, 3);

        return redirect()->route('ra.junk.index', ['module' => ($data['return_to'] ?? 'all')])
            ->with('message', count($ids).' selected categories restored safely.');
    }
}
