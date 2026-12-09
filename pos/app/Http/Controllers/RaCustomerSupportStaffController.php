<?php

namespace App\Http\Controllers;

use App\Services\SupportReplyNotice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Staff-facing customer tickets; no platform support message tables are touched. */
final class RaCustomerSupportStaffController extends Controller
{
    private function access(Request $request): array
    {
        $u = $request->user();
        abort_unless($u && $u->ra_status === 'active' && !$u->trashed()
            && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        $branches = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1);
        if ($u->ra_role !== 'owner') {
            $branches->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $shop)
                ->where('user_id', $u->id)->select('ra_branch_id'));
        }
        return [$shop, $branches->pluck('id')->map(fn ($n) => (int) $n)->all()];
    }

    private function ticket(Request $request, int $id, bool $lock = false): object
    {
        [$shop, $branches] = $this->access($request);
        $q = DB::table('ra_customer_support_tickets')->where('id', $id)
            ->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches);
        if ($lock) $q->lockForUpdate();
        $ticket = $q->first();
        abort_unless($ticket, 404);
        return $ticket;
    }

    public function index(Request $request)
    {
        [$shop, $branches] = $this->access($request);
        $q = DB::table('ra_customer_support_tickets as t')
            ->where('t.ra_shop_id', $shop)->whereIn('t.ra_branch_id', $branches);
        if (in_array($request->query('status'), ['open', 'in_progress', 'waiting', 'resolved', 'closed'], true)) {
            $q->where('t.status', $request->query('status'));
        }
        $tickets = $q->orderByDesc('t.id')->paginate(25)->withQueryString();
        return view('ra.operations.customer_support_staff', compact('tickets'));
    }

    public function show(Request $request, int $id)
    {
        $ticket = $this->ticket($request, $id);
        $messages = DB::table('ra_customer_support_messages')->where('ra_customer_support_ticket_id', $id)
            ->orderBy('id')->get();
        $account = DB::table('ra_storefront_accounts')->where('id', $ticket->storefront_account_id)
            ->where('ra_shop_id', $ticket->ra_shop_id)->first(['email', 'display_name']);
        return view('ra.operations.customer_support_staff_detail', compact('ticket', 'messages', 'account'));
    }

    public function reply(Request $request, int $id)
    {
        $data = $request->validate([
            'request_key' => ['required', 'uuid'], 'body' => ['required', 'string', 'min:1', 'max:8000'],
            'status' => ['required', Rule::in(['open', 'in_progress', 'waiting', 'resolved', 'closed'])],
        ]);
        $key = strtolower($data['request_key']);
        DB::transaction(function () use ($request, $id, $data, $key) {
            $ticket = $this->ticket($request, $id, true);
            $u = $request->user();
            $old = DB::table('ra_customer_support_messages')->where('ra_customer_support_ticket_id', $id)
                ->where('author_type', 'staff')->where('author_id', $u->id)
                ->where('request_key', $key)->first();
            if ($old) {
                abort_unless($old->body === trim($data['body']), 409, 'Request key reused for a different reply.');
                return;
            }
            abort_if($ticket->status === 'closed', 409, 'Closed tickets cannot receive more replies.');
            $message = DB::table('ra_customer_support_messages')->insertGetId([
                'ra_customer_support_ticket_id' => $id, 'author_type' => 'staff', 'author_id' => $u->id,
                'request_key' => $key, 'body' => trim($data['body']), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('ra_customer_support_tickets')->where('id', $id)
                ->update(['status' => $data['status'], 'updated_at' => now()]);
            SupportReplyNotice::queue((int) $ticket->ra_shop_id, $message);
        }, 3);
        return redirect()->route('ra.customer-support.staff.show', $id)->with('message', 'Reply recorded.');
    }
}
