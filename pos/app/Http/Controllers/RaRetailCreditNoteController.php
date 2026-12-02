<?php

namespace App\Http\Controllers;

use App\Models\RaShop;
use App\Services\RaRetailDocuments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RaRetailCreditNoteController extends Controller
{
    public function show(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager', 'cashier'], true), 403);
        $shopId = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shopId)->where('status', 'approved')->exists(), 403);
        $note = DB::table('ra_credit_notes')->where('ra_shop_id', $shopId)->where('id', $id)->first();
        abort_unless($note, 404);
        if ($user->ra_role !== 'owner') {
            abort_unless(DB::table('ra_branch_user')->where('ra_shop_id', $shopId)
                ->where('ra_branch_id', $note->ra_branch_id)->where('user_id', $user->id)->exists(), 403);
        }
        $document = app(RaRetailDocuments::class)->creditForDisplay($shopId, $id);
        return view('ra.operations.credit_note', compact('document'));
    }
}
