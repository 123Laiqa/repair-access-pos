<?php
namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Permanently remove a TEST/UNUSED archived branch, never its commercial history.
 * Refuses if ANY table other than ra_branch_user references the branch id.
 */
class RaBranchPermanentDeleteController extends Controller
{
    public function destroy(Request $request, int $branchId)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_role === 'owner' && $user->ra_status === 'active' && !$user->trashed() && $user->ra_shop_id, 403);
        abort_unless(RaShop::whereKey($user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        $request->validate(['confirmation' => ['required', 'string', 'max:200']]);
        DB::transaction(function () use ($request, $user, $branchId) {
            $branch = RaBranch::withTrashed()->where('ra_shop_id', $user->ra_shop_id)->whereKey($branchId)->lockForUpdate()->firstOrFail();
            abort_unless($branch->trashed(), 409, 'Archive the branch before permanent deletion.');
            if (!hash_equals('DELETE BRANCH '.$branch->id, $request->input('confirmation'))) {
                throw ValidationException::withMessages(['confirmation' => 'Enter DELETE BRANCH '.$branch->id.' exactly to confirm.']);
            }
            $dbName = DB::getDatabaseName();
            // Any database business data linked to the branch blocks deletion.
            $columns = DB::select('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND COLUMN_NAME IN (?, ?)', [$dbName,'ra_branch_id','branch_id']);
            $blocked = [];
            foreach ($columns as $column) {
                $table = (string) $column->TABLE_NAME;
                $field = (string) $column->COLUMN_NAME;
                if (in_array($table, ['ra_branches', 'ra_branch_user'], true)) continue;
                // Schema-derived identifiers only, no user-controlled table/field names.
                if (DB::table($table)->where($field, $branch->id)->exists()) {
                    $blocked[] = $table;
                }
            }
            if ($blocked) {
                throw ValidationException::withMessages(['confirmation' => 'Cannot permanently delete: linked records exist ('.implode(', ', array_slice(array_unique($blocked), 0, 8)).'). Preserve history and keep the branch archived.']);
            }
            // Physical FK relationships can also exist under differently named columns.
            $foreignKeys = DB::select("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME = 'ra_branches' AND REFERENCED_COLUMN_NAME = 'id'", [$dbName]);
            foreach ($foreignKeys as $fk) {
                $table = (string) $fk->TABLE_NAME;
                $field = (string) $fk->COLUMN_NAME;
                if (in_array($table, ['ra_branches', 'ra_branch_user'], true)) continue;
                if (DB::table($table)->where($field, $branch->id)->exists()) {
                    throw ValidationException::withMessages(['confirmation' => 'Cannot delete branch: linked records in '.$table.'. Keep it archived.']);
                }
            }
            if (Schema::hasTable('ra_branch_user')) {
                DB::table('ra_branch_user')->where('ra_branch_id', $branch->id)->delete();
            }
            // Erases branch profile; intentionally keeps shop audit history.
            $branch->forceDelete();
            if (Schema::hasTable('ra_audit_logs')) {
                DB::table('ra_audit_logs')->insert([
                    'actor_id' => $user->id,
                    'ra_shop_id' => $user->ra_shop_id,
                    'action' => 'branch.permanently_deleted',
                    'details' => json_encode(['deleted_branch_id' => $branchId, 'mode' => 'unused_only']),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }, 3);
        return redirect()->route('ra.branches')->with('message', 'Unused branch permanently deleted. Historical shop records were not erased.');
    }
}
