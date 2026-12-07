<?php

namespace App\Http\Controllers;

use App\Services\StorefrontRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Separate from platform-to-shop /support tickets. No customer-supplied tenant ID is trusted. */
final class RaCustomerSupportController
{
    private function account(Request $request): object
    {
        $account = app(StorefrontAccountController::class)->verifiedAccount($request);
        abort_unless((int) $account->ra_shop_id === StorefrontRequests::shop(), 403);
        abort_unless(DB::table('ra_shops')->where('id', $account->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $account;
    }

    private function ticket(object $account, int $id): object
    {
        $ticket = DB::table('ra_customer_support_tickets')
            ->where('id', $id)->where('ra_shop_id', $account->ra_shop_id)
            ->where('storefront_account_id', $account->id)->first();
        abort_unless($ticket, 404);
        return $ticket;
    }

    private function result(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $rows = DB::table('ra_customer_support_tickets')->where('ra_shop_id', $account->ra_shop_id)
            ->where('storefront_account_id', $account->id)->orderByDesc('id')->simplePaginate(20);
        return $this->result(['tickets' => $rows->items(), 'has_more' => $rows->hasMorePages()]);
    }

    public function create(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'body' => ['required', 'string', 'min:3', 'max:8000'],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'urgent'])],
            'related_reference' => ['nullable', 'string', 'regex:/^(ORD|TRD|REP)-[A-Fa-f0-9]{12}$/D'],
        ]);
        $shopId = (int) $account->ra_shop_id;
        $branchId = StorefrontRequests::branch();
        $reference = isset($data['related_reference']) ? strtoupper($data['related_reference']) : null;
        if ($reference !== null) {
            $receipt = DB::table('ra_storefront_requests')
                ->where('ra_shop_id', $shopId)->where('reference', $reference)
                ->where('customer_email', $account->email)
                ->whereIn('reference', DB::table('ra_storefront_account_claims')
                    ->where('ra_shop_id', $shopId)->where('storefront_account_id', $account->id)->select('reference'))
                ->first(['ra_branch_id']);
            abort_unless($receipt, 404);
            $branchId = (int) $receipt->ra_branch_id;
        }
        abort_unless(DB::table('ra_branches')->where('id', $branchId)->where('ra_shop_id', $shopId)
            ->where('is_active', 1)->exists(), 422);
        $key = strtolower($data['request_key']);
        $ticket = DB::transaction(function () use ($account, $data, $shopId, $branchId, $reference, $key) {
            $existing = DB::table('ra_customer_support_tickets')
                ->where('ra_shop_id', $shopId)->where('storefront_account_id', $account->id)
                ->where('request_key', $key)->lockForUpdate()->first();
            if ($existing) {
                $opening = DB::table('ra_customer_support_messages')->where('ra_customer_support_ticket_id', $existing->id)
                    ->orderBy('id')->first();
                abort_unless($existing->subject === trim($data['subject']) && $existing->related_reference === $reference
                    && $existing->priority === ($data['priority'] ?? 'normal') && $opening
                    && $opening->body === trim($data['body']), 409, 'Request key already used for different ticket content.');
                return $existing;
            }
            $id = DB::table('ra_customer_support_tickets')->insertGetId([
                'ra_shop_id' => $shopId, 'ra_branch_id' => $branchId,
                'storefront_account_id' => $account->id, 'request_key' => $key,
                'subject' => trim($data['subject']), 'priority' => $data['priority'] ?? 'normal',
                'related_reference' => $reference, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('ra_customer_support_messages')->insert([
                'ra_customer_support_ticket_id' => $id, 'author_type' => 'customer',
                'author_id' => $account->id, 'request_key' => $key, 'body' => trim($data['body']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return DB::table('ra_customer_support_tickets')->where('id', $id)->first();
        }, 3);
        return $this->result(['ticket_id' => $ticket->id, 'status' => $ticket->status], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $account = $this->account($request);
        $ticket = $this->ticket($account, $id);
        $messages = DB::table('ra_customer_support_messages')->where('ra_customer_support_ticket_id', $id)
            ->orderBy('id')->get(['id', 'author_type', 'body', 'created_at']);
        return $this->result(['ticket' => $ticket, 'messages' => $messages]);
    }

    public function reply(Request $request, int $id): JsonResponse
    {
        $account = $this->account($request);
        $data = $request->validate(['request_key' => ['required', 'uuid'], 'body' => ['required', 'string', 'min:1', 'max:8000']]);
        $key = strtolower($data['request_key']);
        DB::transaction(function () use ($account, $id, $data, $key) {
            $ticket = DB::table('ra_customer_support_tickets')->where('id', $id)
                ->where('ra_shop_id', $account->ra_shop_id)->where('storefront_account_id', $account->id)
                ->lockForUpdate()->first();
            abort_unless($ticket, 404);
            abort_if($ticket->status === 'closed', 409, 'This ticket is closed.');
            $existing = DB::table('ra_customer_support_messages')->where('ra_customer_support_ticket_id', $id)
                ->where('author_type', 'customer')->where('author_id', $account->id)
                ->where('request_key', $key)->first();
            if ($existing) {
                abort_unless($existing->body === trim($data['body']), 409, 'Request key reused with different content.');
                return;
            }
            DB::table('ra_customer_support_messages')->insert([
                'ra_customer_support_ticket_id' => $id, 'author_type' => 'customer', 'author_id' => $account->id,
                'request_key' => $key, 'body' => trim($data['body']), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('ra_customer_support_tickets')->where('id', $id)->update(['updated_at' => now()]);
        }, 3);
        return $this->result(['saved' => true]);
    }
}
