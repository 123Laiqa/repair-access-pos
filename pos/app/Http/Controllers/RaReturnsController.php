<?php

namespace App\Http\Controllers;

use App\Support\RaReturnsNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RaReturnsController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        abort_unless(
            $user &&
            $user->ra_shop_id &&
            $user->ra_status === 'active' &&
            !$user->trashed() &&
            in_array($user->ra_role, ['owner', 'manager', 'cashier'], true),
            403
        );

        $shopId = (int) $user->ra_shop_id;

        abort_unless(
            \App\Models\RaShop::whereKey($shopId)
                ->where('status', 'approved')
                ->exists(),
            403
        );

        $branches = \App\Models\RaBranch::query()
            ->where('ra_shop_id', $shopId)
            ->where('is_active', true);

        if ($user->ra_role !== 'owner') {
            $branches->whereHas('employees', function ($query) use ($user) {
                $query->where('users.id', $user->id)->where('ra_branch_user.ra_shop_id', $user->ra_shop_id);
            });
        }

        $branchIds = $branches->pluck('id')->all();

        $returns = DB::table('ra_sale_returns')
            ->where('ra_shop_id', $shopId)
            ->whereIn('ra_branch_id', $branchIds)
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        if (!$request->expectsJson()) {
            $response = app(\App\Http\Controllers\RaFinancialController::class)
                ->returnsDashboard($request);

            if ($response instanceof \Illuminate\View\View) {
                return view(
                    'ra.operations.returns',
                    $response->getData()
                );
            }

            return $response;
        }

        return response()->json([
            'returns' => $returns,
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        abort_unless(
            $user && $user->ra_shop_id &&
            $user->ra_status === 'active' &&
            !$user->trashed() &&
            in_array($user->ra_role, ['owner', 'manager', 'cashier'], true),
            403
        );

        $shopId = (int) $user->ra_shop_id;

        abort_unless(
            \App\Models\RaShop::whereKey($shopId)
                ->where('status', 'approved')->exists(),
            403
        );

        $data = $request->validate([
            'sale_id' => 'required|integer|min:1',
            'reason' => 'required|string|min:5|max:500',
            'reason_category' => 'required|string|in:faulty,damaged,unwanted,wrong_item,other',
            'receipt_verified' => 'sometimes|boolean',
            'items' => 'required|array|min:1|max:50',
            'items.*.sale_line_id' => 'required|integer|min:1|distinct',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        $sale = DB::table('ra_sales')
            ->where('id', $data['sale_id'])
            ->where('ra_shop_id', $shopId)
            ->where('status', 'completed')
            ->first();

        abort_unless($sale, 404, 'Completed sale not found.');

        $branch = \App\Models\RaBranch::query()
            ->whereKey($sale->ra_branch_id)
            ->where('ra_shop_id', $shopId)
            ->where('is_active', true);

        if ($user->ra_role !== 'owner') {
            $branch->whereHas('employees', function ($query) use ($user) {
                $query->where('users.id', $user->id)->where('ra_branch_user.ra_shop_id', $user->ra_shop_id);
            });
        }

        abort_unless($branch->exists(), 403, 'Branch access denied.');


        // RETURN POLICY ELIGIBILITY R1
        $policy = DB::table('ra_return_policies')
            ->where('ra_shop_id', $shopId)
            ->first();

        $returnDays = (int) ($policy->return_days ?? 14);
        $purchaseDate = \Illuminate\Support\Carbon::parse($sale->created_at);
        $daysSincePurchase = $purchaseDate->startOfDay()
            ->diffInDays(now()->startOfDay());

        $outsidePolicy = $daysSincePurchase > $returnDays;

        // Do not automatically deny potentially faulty-item claims.
        // Every request remains subject to manager approval.
        if ($outsidePolicy) {
            $request->merge([
                'return_policy_review_required' => true
            ]);
        }


        // RETURN REASON VALIDATION R4
        $reasonCategories = [
            'faulty' => 'Faulty Product',
            'damaged' => 'Damaged Item',
            'unwanted' => 'Unwanted Item',
            'wrong_item' => 'Wrong Item',
            'other' => 'Other',
        ];

        $reasonCategory = $data['reason_category'];

        if (!array_key_exists($reasonCategory, $reasonCategories)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'reason_category' => 'Please select a valid return reason category.',
            ]);
        }

        if (($policy->receipt_required ?? true)
            && !$request->boolean('receipt_verified')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'receipt_verified' => 'Please verify the customer receipt.',
            ]);
        }

        $reasonDetails = trim((string) ($data['reason'] ?? ''));

        $data['reason'] = '['.$reasonCategories[$reasonCategory].'] '.$reasonDetails;

        if (mb_strlen($data['reason']) > 500) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'reason' => 'Return reason exceeds 500 characters.',
            ]);
        }

        $requestedItems = collect($data['items'])->keyBy('sale_line_id');
        $saleLines = DB::table('ra_sale_lines')
            ->where('ra_sale_id', $sale->id)
            ->whereIn('id', $requestedItems->keys()->all())
            ->get()
            ->keyBy('id');

        abort_unless(
            $saleLines->count() === $requestedItems->count(),
            422,
            'One or more items do not belong to this sale.'
        );

        foreach ($requestedItems as $lineId => $item) {
            $line = $saleLines->get($lineId);

            abort_unless(
                (int) $item['quantity'] <= (int) $line->quantity,
                422,
                'Return quantity exceeds sold quantity.'
            );
        }

        $returnId = DB::transaction(function () use ($request, $data, $sale, $shopId, $user) {
            // Serialize return requests for the same original sale.
            $lockedSale = DB::table('ra_sales')
                ->where('id', $sale->id)
                ->where('ra_shop_id', $shopId)
                ->where('status', 'completed')
                ->lockForUpdate()
                ->first();

            abort_unless($lockedSale, 409, 'Sale is no longer eligible.');

            $authorizedBranch = \App\Models\RaBranch::query()
                ->whereKey($lockedSale->ra_branch_id)
                ->where('ra_shop_id', $shopId)
                ->where('is_active', true);
            if ($user->ra_role !== 'owner') {
                $authorizedBranch->whereHas('employees', function ($query) use ($user) {
                    $query->where('users.id', $user->id)->where('ra_branch_user.ra_shop_id', $user->ra_shop_id);
                });
            }
            abort_unless($authorizedBranch->exists(), 403, 'Branch access denied.');

            $requestedItems = collect($data['items'])->keyBy('sale_line_id');

            $lines = DB::table('ra_sale_lines')
                ->where('ra_sale_id', $lockedSale->id)
                ->whereIn('id', $requestedItems->keys()->all())
                ->get()
                ->keyBy('id');

            abort_unless(
                $lines->count() === $requestedItems->count(),
                422,
                'Invalid sale items.'
            );

            $previous = DB::table('ra_sale_return_lines as rl')
                ->join('ra_sale_returns as r', 'r.id', '=', 'rl.ra_sale_return_id')
                ->where('r.ra_shop_id', $shopId)
                ->where('r.ra_sale_id', $lockedSale->id)
                ->whereIn('r.status', ['pending', 'approved', 'completed'])
                ->whereIn('rl.ra_sale_line_id', $requestedItems->keys()->all())
                ->select('rl.ra_sale_line_id')
                ->selectRaw('SUM(rl.quantity) as returned_quantity')
                ->selectRaw('SUM(rl.amount_pence) as returned_amount_pence')
                ->selectRaw('SUM(rl.vat_pence) as returned_vat_pence')
                ->groupBy('rl.ra_sale_line_id')
                ->get()
                ->keyBy('ra_sale_line_id');

            $returnLines = [];

            foreach ($requestedItems as $lineId => $item) {
                $line = $lines->get($lineId);
                $quantity = (int) $item['quantity'];
                $soldQuantity = (int) $line->quantity;
                $previousLine = $previous->get($lineId);
                $alreadyReturned = (int) ($previousLine->returned_quantity ?? 0);

                abort_unless(
                    $quantity + $alreadyReturned <= $soldQuantity,
                    422,
                    'Return quantity exceeds remaining sold quantity.'
                );

                // A prior partial request can be rejected after later requests
                // received a rounding penny. Use the amounts actually reserved,
                // not reconstructed amounts based only on active quantities.
                // Allocate the remaining original snapshot proportionally; the
                // final quantity receives exactly the remaining gross and VAT.
                $remainingQuantity = $soldQuantity - $alreadyReturned;
                $remainingAmount = (int) $line->line_pence
                    - (int) ($previousLine->returned_amount_pence ?? 0);
                $remainingVat = (int) $line->vat_pence
                    - (int) ($previousLine->returned_vat_pence ?? 0);

                abort_unless(
                    $remainingAmount >= 0 && $remainingVat >= 0
                    && $remainingVat <= $remainingAmount,
                    409,
                    'Existing return amounts require review before another return.'
                );

                $amount = intdiv($remainingAmount * $quantity, $remainingQuantity);
                $vat = intdiv($remainingVat * $quantity, $remainingQuantity);

                $returnLines[] = [
                    'ra_sale_line_id' => $lineId,
                    'quantity' => $quantity,
                    'amount_pence' => $amount,
                    'vat_pence' => $vat,
                    'restock' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $id = DB::table('ra_sale_returns')->insertGetId([
                'ra_shop_id' => $shopId,
                'ra_branch_id' => $lockedSale->ra_branch_id,
                'ra_sale_id' => $lockedSale->id,
                'created_by' => $user->id,
                'status' => 'pending',
                'reason' => trim($data['reason']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($returnLines as $line) {
                $line['ra_sale_return_id'] = $id;
                DB::table('ra_sale_return_lines')->insert($line);
            }

            DB::table('ra_audit_logs')->insert([
                'actor_id' => $user->id,
                'ra_shop_id' => $shopId,
                'action' => 'sale_return.requested',
                'details' => json_encode([
                    'return_id' => $id,
                    'sale_id' => $lockedSale->id,
                    'branch_id' => $lockedSale->ra_branch_id,
                    'items' => count($returnLines),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        }, 3);

        // FINANCIAL RETURN FORM R2
        if (!$request->expectsJson()) {
            return redirect()->route('ra.returns.index', RaReturnsNavigation::continuation($request, (int)$sale->id, false))
                ->with('financial_success',
                    'Return request #'.$returnId.' created. Awaiting approval.');
        }

        return response()->json([
            'message' => 'Return request created. Awaiting approval.',
            'return_id' => $returnId,
            'status' => 'pending',
        ], 201);
    }


    // RETURN CONDITION INSPECTION R9
    public function inspectCondition(Request $request, int $id)
    {
        $user = $request->user();

        abort_unless(
            $user && $user->ra_shop_id &&
            $user->ra_status === 'active' &&
            !$user->trashed() &&
            in_array($user->ra_role, ['owner', 'manager'], true),
            403
        );

        $shopId = (int) $user->ra_shop_id;

        abort_unless(
            \App\Models\RaShop::whereKey($shopId)
                ->where('status', 'approved')->exists(),
            403
        );

        $data = $request->validate([
            'condition' => 'required|in:sealed,good,damaged,faulty',
            'notes' => 'nullable|string|max:1000',
        ]);

        $reference = DB::table('ra_sale_return_lines as l')
                ->join('ra_sale_returns as t', 't.id', '=', 'l.ra_sale_return_id')
                ->where('l.id', $id)
                ->where('t.ra_shop_id', $shopId)
                ->select(
                    't.id as return_id',
                    't.ra_sale_id',
                    't.ra_branch_id'
                )->first();

        abort_unless($reference, 404);

        $result = DB::transaction(function () use ($id, $shopId, $user, $data, $reference) {
            $sale = DB::table('ra_sales')
                ->where('id', $reference->ra_sale_id)
                ->where('ra_shop_id', $shopId)
                ->lockForUpdate()
                ->first();

            abort_unless($sale && $sale->status === 'completed', 409);

            $return = DB::table('ra_sale_returns')
                ->where('id', $reference->return_id)
                ->where('ra_shop_id', $shopId)
                ->lockForUpdate()
                ->first();

            abort_unless($return && $return->status === 'pending', 409);
            abort_unless(
                (int) $return->ra_branch_id === (int) $sale->ra_branch_id,
                409
            );

            $branch = \App\Models\RaBranch::query()
                ->whereKey($return->ra_branch_id)
                ->where('ra_shop_id', $shopId)
                ->where('is_active', true);

            if ($user->ra_role !== 'owner') {
                $branch->whereHas('employees', function ($query) use ($user) {
                    $query->where('users.id', $user->id)->where('ra_branch_user.ra_shop_id', $user->ra_shop_id);
                });
            }

            abort_unless($branch->exists(), 403);

            $line = DB::table('ra_sale_return_lines')
                ->where('id', $id)
                ->where('ra_sale_return_id', $return->id)
                ->first();

            abort_unless($line, 404);

            // RETURN CONDITION TIMESTAMP FIX R9.1
            $existingCheck = DB::table('ra_return_condition_checks')
                ->where('ra_sale_return_line_id', $id)
                ->first();

            DB::table('ra_return_condition_checks')->updateOrInsert(
                ['ra_sale_return_line_id' => $id],
                [
                    'ra_shop_id' => $shopId,
                    'inspected_by' => $user->id,
                    'condition' => $data['condition'],
                    'notes' => $data['notes'] ?? null,
                    'created_at' => $existingCheck
                        ? $existingCheck->created_at
                        : now(),
                    'updated_at' => now(),
                ]
            );

            DB::table('ra_audit_logs')->insert([
                'actor_id' => $user->id,
                'ra_shop_id' => $shopId,
                'action' => 'sale_return.condition_checked',
                'details' => json_encode([
                    'return_id' => $return->id,
                    'return_line_id' => $id,
                    'condition' => $data['condition'],
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['return_id' => $return->id, 'condition' => $data['condition']];
        }, 3);

        if (!$request->expectsJson()) {
            return redirect()->route('ra.returns.index', RaReturnsNavigation::continuation($request, (int)$reference->ra_sale_id))
                ->with('financial_success', 'Product condition inspection saved.');
        }

        return response()->json($result);
    }

    public function approve(Request $request, int $id)
    {
        $user = $request->user();

        abort_unless(
            $user && $user->ra_shop_id &&
            $user->ra_status === 'active' &&
            !$user->trashed() &&
            in_array($user->ra_role, ['owner', 'manager'], true),
            403
        );

        $shopId = (int) $user->ra_shop_id;

        abort_unless(
            \App\Models\RaShop::whereKey($shopId)
                ->where('status', 'approved')->exists(),
            403
        );

        $saleId = DB::table('ra_sale_returns')
                ->where('id', $id)
                ->where('ra_shop_id', $shopId)
                ->value('ra_sale_id');
        abort_unless($saleId, 404, 'Return not found.');

        $result = DB::transaction(function () use ($request, $id, $shopId, $user, $saleId) {
            $sale = DB::table('ra_sales')
                ->where('id', $saleId)
                ->where('ra_shop_id', $shopId)
                ->lockForUpdate()
                ->first();
            abort_unless($sale && $sale->status === 'completed', 409, 'Original sale is not completed.');

            $return = DB::table('ra_sale_returns')
                ->where('id', $id)
                ->where('ra_shop_id', $shopId)
                ->lockForUpdate()
                ->first();

            abort_unless($return, 404, 'Return not found.');

            abort_unless((int) $return->ra_sale_id === (int) $sale->id &&
                (int) $return->ra_branch_id === (int) $sale->ra_branch_id,
                409, 'Return and sale mismatch.');

            $branch = \App\Models\RaBranch::query()
                ->whereKey($return->ra_branch_id)
                ->where('ra_shop_id', $shopId)
                ->where('is_active', true);

            if ($user->ra_role !== 'owner') {
                $branch->whereHas('employees', function ($query) use ($user) {
                    $query->where('users.id', $user->id)->where('ra_branch_user.ra_shop_id', $user->ra_shop_id);
                });
            }

            abort_unless($branch->exists(), 403, 'Branch access denied.');
            if ($sale->payment_method === 'split_recorded' && in_array($return->status, ['approved','completed'], true)) {
                $summary = app(\App\Services\RaRetailTenderService::class)->current($shopId, (int)$sale->id, true);
                $credit = $summary['credits']->firstWhere('ra_sale_return_id', $return->id);
                abort_unless($credit, 409, 'The approved account return is missing its goods credit.');
                return ['return_id'=>$return->id,'status'=>$return->status,'account_credit_id'=>(int)$credit->id,'replayed'=>true];
            }
            abort_unless($return->status === 'pending', 409, 'Return is not pending.');


            $lines = DB::table('ra_sale_return_lines')
                ->where('ra_sale_return_id', $return->id)
                ->get();

            abort_unless($lines->isNotEmpty(), 409, 'Return has no items.');



            // RETURN CONDITION INSPECTION R9
            $lineIds = $lines->pluck('id')->all();

            $inspectedCount = DB::table('ra_return_condition_checks')
                ->where('ra_shop_id', $shopId)
                ->whereIn('ra_sale_return_line_id', $lineIds)
                ->count();

            abort_unless(
                $inspectedCount === count($lineIds),
                409,
                'All returned products must be inspected before approval.'
            );

            // RETURN APPROVAL POLICY CHECK R2
            $policy = DB::table('ra_return_policies')
                ->where('ra_shop_id', $shopId)
                ->first();

            $returnDays = (int) ($policy->return_days ?? 14);

            $saleDate = \Illuminate\Support\Carbon::parse($sale->created_at)
                ->startOfDay();

            $daysSincePurchase = (int) $saleDate->diffInDays(
                now()->startOfDay()
            );

            $outsidePolicy = $daysSincePurchase > $returnDays;

            $request->validate([
                'condition_verified' => 'nullable|accepted',
                'exception_reason' => 'nullable|string|max:1000',
            ]);

            if (($policy->condition_check_required ?? true)
                && !$request->boolean('condition_verified')) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'condition_verified' => 'Product condition verification is required before approval.',
                ]);
            }

            if ($outsidePolicy
                && strlen(trim((string) $request->input('exception_reason'))) < 10) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'exception_reason' => 'This return is outside the '.$returnDays.'-day policy. Enter an exception reason (minimum 10 characters).',
                ]);
            }

            DB::table('ra_sale_returns')
                ->where('id', $return->id)
                ->where('ra_shop_id', $shopId)
                ->where('status', 'pending')
                ->update([
                    'status' => 'approved',
                    'approved_by' => $user->id,
                    'approved_at' => now(),
                    'updated_at' => now(),
                ]);

            $accountCreditId = $sale->payment_method === 'split_recorded'
                ? app(\App\Services\RaRetailTenderService::class)->issueReturnCredit($shopId, (int)$return->id, (int)$user->id)
                : null;

            DB::table('ra_audit_logs')->insert([
                'actor_id' => $user->id,
                'ra_shop_id' => $shopId,
                'action' => 'sale_return.approved',
                'details' => json_encode([
                    'return_id' => $return->id,
                    'sale_id' => $return->ra_sale_id,
                    'branch_id' => $return->ra_branch_id,
                    'items' => $lines->count(),
                    'policy_days' => $returnDays,
                    'days_since_purchase' => $daysSincePurchase,
                    'outside_policy' => $outsidePolicy,
                    'condition_verified' => $request->boolean('condition_verified'),
                    'exception_reason' => $outsidePolicy
                        ? trim((string) $request->input('exception_reason'))
                        : null,

                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['return_id' => $return->id, 'status' => 'approved', 'account_credit_id'=>$accountCreditId];
        }, 3);

        if (!$request->expectsJson()) {
            return redirect()->route('ra.returns.index', RaReturnsNavigation::continuation($request, (int)$saleId))
                ->with('financial_success',
                    'Return #'.$result['return_id'].' approved.');
        }

        return response()->json($result);
    }

    public function refund(Request $request, int $id)
    {
        $user = $request->user();

        abort_unless(
            $user &&
            $user->ra_shop_id &&
            $user->ra_status === 'active' &&
            !$user->trashed() &&
            in_array($user->ra_role, ['owner', 'manager'], true),
            403
        );

        $shopId = (int) $user->ra_shop_id;

        abort_unless(
            \App\Models\RaShop::whereKey($shopId)
                ->where('status', 'approved')
                ->exists(),
            403
        );

        \App\Support\RaRetailMoney::penceInput($request, 'amount_pence', 'amount');
        $data = $request->validate([
            'method' => 'required|in:cash,card_recorded,bank_transfer_recorded,gift_card,loyalty_points,store_credit',
            'amount_pence' => 'required|integer|min:1',
            'reference' => 'nullable|string|max:120',
            'idempotency_key' => 'required|uuid',
        ]);
        $allocator = app(\App\Services\RaRefundItemAllocations::class);
        $requestedItems = $allocator->input($request);

        $return = DB::table('ra_sale_returns')
            ->where('id', $id)
            ->where('ra_shop_id', $shopId)
            ->where('status', 'approved')
            ->first();

        abort_unless($return, 404, 'Approved return not found.');

        $branch = \App\Models\RaBranch::query()
            ->whereKey($return->ra_branch_id)
            ->where('ra_shop_id', $shopId)
            ->where('is_active', true);

        if ($user->ra_role !== 'owner') {
            $branch->whereHas('employees', function ($query) use ($user) {
                $query->where('users.id', $user->id)->where('ra_branch_user.ra_shop_id', $user->ra_shop_id);
            });
        }

        abort_unless($branch->exists(), 403, 'Branch access denied.');

        $saleId = (int) $return->ra_sale_id;
        $result = DB::transaction(function () use ($id, $shopId, $user, $data, $saleId, $allocator, $requestedItems) {
            // Begin with a locking read. A snapshot taken before waiting for
            // this sale lock could miss another request's reserved balance.
            $sale = DB::table('ra_sales')
                ->where('id', $saleId)
                ->where('ra_shop_id', $shopId)
                ->lockForUpdate()
                ->first();

            abort_unless($sale, 409, 'Original sale not found.');
            abort_unless($sale->status === 'completed', 409, 'Sale is not completed.');

            $lockedReturn = DB::table('ra_sale_returns')
                ->where('id', $id)
                ->where('ra_shop_id', $shopId)
                ->lockForUpdate()
                ->first();

            abort_unless($lockedReturn, 404, 'Return not found.');
            abort_unless($lockedReturn->status === 'approved', 409, 'Return is not approved.');

            $authorizedBranch = \App\Models\RaBranch::query()
                ->whereKey($lockedReturn->ra_branch_id)
                ->where('ra_shop_id', $shopId)
                ->where('is_active', true);

            if ($user->ra_role !== 'owner') {
                $authorizedBranch->whereHas('employees', function ($query) use ($user) {
                    $query->where('users.id', $user->id)->where('ra_branch_user.ra_shop_id', $user->ra_shop_id);
                });
            }

            abort_unless($authorizedBranch->exists(), 403, 'Branch access denied.');

            $tenderService = app(\App\Services\RaRetailTenderService::class);
            $accountSummary = $tenderService->current($shopId, (int)$sale->id, true);
            if ($accountSummary !== null) {
                abort_unless($requestedItems === null, 422,
                    'The full goods credit is already itemized. Request only the money due back; do not allocate that refund as a second goods credit.');
            }

            $existing = DB::table('ra_sale_refunds')
                ->where('ra_shop_id', $shopId)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing) {
                abort_unless(
                    (int) $existing->ra_sale_return_id === (int) $lockedReturn->id &&
                    (int) $existing->ra_sale_id === (int) $lockedReturn->ra_sale_id &&
                    (int) $existing->ra_branch_id === (int) $lockedReturn->ra_branch_id &&
                    (int) $existing->amount_pence === (int) $data['amount_pence'] &&
                    $existing->method === $data['method'] &&
                    (string) ($existing->reference ?? '') === (string) ($data['reference'] ?? ''),
                    409,
                    'Idempotency key was used for another refund request.'
                );
                if ($accountSummary === null) $allocator->assertReplay($lockedReturn, $existing, $requestedItems);
                else abort_unless((int)$existing->created_by === (int)$user->id
                    && $accountSummary['refunds']->contains('id',$existing->id),409,'Refund replay does not match the recorded account request.');

                return [
                    'refund_id' => $existing->id,
                    'status' => $existing->status,
                    'amount_pence' => (int) $existing->amount_pence,
                    'replayed' => true,
                ];
            }

            if ($data['method'] === 'gift_card') {
                abort_unless($accountSummary === null, 409, 'Refund a split payment by cash, card or bank transfer.');
                $cardPosition = app(\App\Services\RaGiftCards::class)->saleCardPosition($shopId, (int) $sale->id);
                abort_unless($cardPosition['redeemed_pence'] > 0, 409, 'This sale was not paid by gift card.');
                abort_unless((int) $data['amount_pence'] <= $cardPosition['available_pence'], 409,
                    'Refund to gift card exceeds the amount paid by that card.');
            }

            if ($data['method'] === 'store_credit') {
                abort_unless(\App\Services\Customers\RaStoreCredit::enabled($shopId), 403, 'Store credit is switched off for this shop.');
                abort_unless($accountSummary === null, 409, 'Refund a split payment by cash, card or bank transfer.');
                abort_unless($sale->ra_customer_id, 409, 'Store credit needs a customer on the original sale.');
            }

            if ($data['method'] === 'loyalty_points') {
                abort_unless($accountSummary === null, 409, 'Refund a split payment by cash, card or bank transfer.');
                abort_unless((int) $data['amount_pence'] <= app(\App\Services\RaLoyalty::class)->refundablePointsValue($shopId, (int) $sale->id), 409,
                    'Refund in points exceeds what points paid on this sale.');
            }

            $accountCredit = null;
            if ($accountSummary !== null) {
                $accountCredit = $tenderService->reserveRefund($shopId, $lockedReturn, (int)$data['amount_pence']);
                $itemAmounts = [];
            } else {
            $refundable = (int) DB::table('ra_sale_return_lines')
                ->where('ra_sale_return_id', $lockedReturn->id)
                ->sum('amount_pence');

            $reserved = (int) DB::table('ra_sale_refunds')
                ->where('ra_shop_id', $shopId)
                ->where('ra_sale_return_id', $lockedReturn->id)
                ->whereIn('status', ['pending', 'completed'])
                ->sum('amount_pence');

            // An agreed restocking fee stays with the shop.
            $remaining = $refundable - $reserved - (\App\Services\Till\RaTillCare::fees($shopId, [$lockedReturn->id])[$lockedReturn->id] ?? 0);

            abort_unless($remaining > 0, 409, 'No remaining refundable balance.');
            abort_unless(
                (int) $data['amount_pence'] <= $remaining,
                409,
                'Requested refund exceeds remaining return balance.'
            );

            abort_unless(
                (int) $lockedReturn->ra_sale_id === (int) $sale->id &&
                (int) $lockedReturn->ra_branch_id === (int) $sale->ra_branch_id,
                409,
                'Return and original sale do not match.'
            );

            $saleRefunds = (int) DB::table('ra_sale_refunds')
                ->where('ra_shop_id', $shopId)
                ->where('ra_sale_id', $sale->id)
                ->whereIn('status', ['pending', 'completed'])
                ->sum('amount_pence');

            abort_unless(
                $saleRefunds + (int) $data['amount_pence'] <= (int) $sale->paid_pence,
                409,
                'Refund would exceed the recorded paid amount.'
            );

            $itemAmounts = $allocator->reserve($lockedReturn, (int) $data['amount_pence'], $requestedItems);
            }
            $refundId = DB::table('ra_sale_refunds')->insertGetId([
                'ra_shop_id' => $shopId,
                'ra_branch_id' => $lockedReturn->ra_branch_id,
                'ra_sale_id' => $lockedReturn->ra_sale_id,
                'ra_sale_return_id' => $lockedReturn->id,
                'created_by' => $user->id,
                'amount_pence' => (int) $data['amount_pence'],
                'method' => $data['method'],
                'status' => 'pending',
                'reference' => $data['reference'] ?? null,
                'reason' => 'Pending refund for approved return #' . $lockedReturn->id,
                'idempotency_key' => $data['idempotency_key'],
                'allocation_request_sha256' => $accountCredit ? null : $allocator->requestHash($requestedItems),
                'allocation_items_sha256' => $accountCredit ? null : $allocator->itemsHash($lockedReturn, $itemAmounts),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($accountCredit) $tenderService->linkRefund($shopId, (int)$refundId, $accountCredit);
            else $allocator->save($lockedReturn, $refundId, $itemAmounts, $requestedItems !== null);

            DB::table('ra_audit_logs')->insert([
                'actor_id' => $user->id,
                'ra_shop_id' => $shopId,
                'action' => 'sale_refund.pending_created',
                'details' => json_encode([
                    'refund_id' => $refundId,
                    'return_id' => $lockedReturn->id,
                    'sale_id' => $lockedReturn->ra_sale_id,
                    'amount_pence' => (int) $data['amount_pence'],
                    'method' => $data['method'],
                    'item_amounts_pence' => $itemAmounts,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'refund_id' => $refundId,
                'status' => 'pending',
                'amount_pence' => (int) $data['amount_pence'],
                'replayed' => false,
            ];
        }, 3);

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }

    public function cancelRefund(Request $request, int $id)
    {
        $user = $request->user();

        abort_unless(
            $user &&
            $user->ra_shop_id &&
            $user->ra_status === 'active' &&
            !$user->trashed() &&
            in_array($user->ra_role, ['owner', 'manager'], true),
            403
        );

        $shopId = (int) $user->ra_shop_id;

        abort_unless(
            \App\Models\RaShop::whereKey($shopId)
                ->where('status', 'approved')
                ->exists(),
            403
        );

        $data = $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ]);

        $result = DB::transaction(function () use ($id, $shopId, $user, $data) {
            $refundInfo = DB::table('ra_sale_refunds')
                ->where('id', $id)
                ->where('ra_shop_id', $shopId)
                ->first();

            abort_unless($refundInfo, 404, 'Refund not found.');

            $sale = DB::table('ra_sales')
                ->where('id', $refundInfo->ra_sale_id)
                ->where('ra_shop_id', $shopId)
                ->lockForUpdate()
                ->first();

            abort_unless($sale, 409, 'Original sale not found.');

            $refund = DB::table('ra_sale_refunds')
                ->where('id', $id)
                ->where('ra_shop_id', $shopId)
                ->lockForUpdate()
                ->first();

            abort_unless($refund, 404, 'Refund not found.');
            abort_unless($refund->status === 'pending', 409, 'Only pending refunds can be cancelled.');

            abort_unless(
                (int) $refund->ra_sale_id === (int) $sale->id &&
                (int) $refund->ra_branch_id === (int) $sale->ra_branch_id,
                409,
                'Refund and sale do not match.'
            );

            $branch = \App\Models\RaBranch::query()
                ->whereKey($refund->ra_branch_id)
                ->where('ra_shop_id', $shopId)
                ->where('is_active', true);

            if ($user->ra_role !== 'owner') {
                $branch->whereHas('employees', function ($query) use ($user) {
                    $query->where('users.id', $user->id)->where('ra_branch_user.ra_shop_id', $user->ra_shop_id);
                });
            }

            abort_unless($branch->exists(), 403, 'Branch access denied.');

            app(\App\Services\RaRetailTenderService::class)->current($shopId, (int)$sale->id, true);

            $updated = DB::table('ra_sale_refunds')
                ->where('id', $refund->id)
                ->where('ra_shop_id', $shopId)
                ->where('status', 'pending')
                ->update([
                    'status' => 'cancelled',
                    'reason' => trim($data['reason']),
                    'updated_at' => now(),
                ]);

            abort_unless($updated === 1, 409, 'Refund status changed.');

            DB::table('ra_audit_logs')->insert([
                'actor_id' => $user->id,
                'ra_shop_id' => $shopId,
                'action' => 'sale_refund.cancelled',
                'details' => json_encode([
                    'refund_id' => $refund->id,
                    'return_id' => $refund->ra_sale_return_id,
                    'sale_id' => $refund->ra_sale_id,
                    'branch_id' => $refund->ra_branch_id,
                    'amount_pence' => $refund->amount_pence,
                    'reason' => trim($data['reason']),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'refund_id' => $refund->id,
                'status' => 'cancelled',
            ];
        }, 3);

        return response()->json($result);
    }
}
