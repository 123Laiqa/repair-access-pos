<?php

namespace App\Http\Controllers;

use App\Models\{RaBranch, RaShop};
use App\Support\RaRetailCashLedger;
use App\Support\RaRetailMoney;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RaRetailCashController extends Controller
{
    public function store(Request $request)
    {
        $shopId = $this->scope($request, ['owner', 'manager']);
        abort_unless(config('ra_financial.actions_enabled', false), 403, 'Financial actions are locked.');
        RaRetailMoney::penceInput($request, 'amount_pence', 'amount');
        $request->merge([
            'reason' => is_string($request->input('reason')) ? trim($request->input('reason')) : $request->input('reason'),
            'reference' => is_string($request->input('reference')) ? trim($request->input('reference')) : $request->input('reference'),
        ]);
        $data = $request->validate([
            'branch_id' => 'required|integer|min:1', 'cash_session_id' => 'required|integer|min:1',
            'direction' => 'required|in:in,out', 'amount_pence' => 'required|integer|min:1|max:999999999',
            'reason' => 'required|string|min:3|max:500', 'reference' => 'nullable|string|max:160',
            'idempotency_key' => 'required|uuid',
        ]);
        $branchId = (int) $data['branch_id'];
        $this->branchQuery($request, $shopId, $branchId)->firstOr(fn () => abort(403, 'Branch not assigned or inactive.'));
        $key = strtolower($data['idempotency_key']);
        $reference = ($data['reference'] ?? '') === '' ? null : $data['reference'];
        $hash = hash('sha256', json_encode([
            'shop_id' => $shopId, 'branch_id' => $branchId, 'cash_session_id' => (int) $data['cash_session_id'],
            'actor_id' => (int) $request->user()->id, 'direction' => $data['direction'],
            'amount_pence' => (int) $data['amount_pence'], 'reason' => $data['reason'], 'reference' => $reference,
        ], JSON_THROW_ON_ERROR));

        try {
            [$entry, $replay] = DB::transaction(function () use ($request, $shopId, $branchId, $data, $key, $hash, $reference) {
                RaRetailCashLedger::lockBranch($shopId, $branchId);
                $this->branchQuery($request, $shopId, $branchId)->sharedLock()
                    ->firstOr(fn () => abort(403, 'Branch not assigned or inactive.'));
                $session = DB::table('ra_cash_sessions')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
                    ->where('id', $data['cash_session_id'])->lockForUpdate()->first();
                abort_unless($session, 404);
                $existing = DB::table('ra_cash_entries')->where('ra_shop_id', $shopId)->where('idempotency_key', $key)
                    ->lockForUpdate()->first();
                if ($existing) {
                    $this->assertReplay($existing, $hash);
                    return [$existing, true];
                }
                abort_unless($session->status === 'open', 409, 'Cash session is closed.');
                $amount = (int) $data['amount_pence'];
                if ($data['direction'] === 'out') {
                    abort_unless(RaRetailCashLedger::summary($session)['expected_pence'] >= $amount,
                        409, 'Cash out exceeds the recorded cash available in this session.');
                    $amount = -$amount;
                }
                $id = DB::table('ra_cash_entries')->insertGetId([
                    'ra_shop_id' => $shopId, 'ra_branch_id' => $branchId, 'cash_session_id' => $session->id,
                    'type' => $data['direction'] === 'in' ? 'cash_in' : 'cash_out', 'amount_pence' => $amount,
                    'actor_id' => $request->user()->id, 'idempotency_key' => $key, 'request_hash' => $hash,
                    'reason' => $data['reason'], 'reference' => $reference,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('ra_audit_logs')->insert([
                    'actor_id' => $request->user()->id, 'ra_shop_id' => $shopId, 'action' => 'cash_session.movement_recorded',
                    'details' => json_encode(['cash_entry_id' => $id, 'cash_session_id' => $session->id,
                        'direction' => $data['direction'], 'amount_pence' => $amount, 'external_transfer_performed' => false]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                return [DB::table('ra_cash_entries')->where('id', $id)->first(), false];
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            // A same-key request for a different branch can race without sharing a branch lock.
            $entry = DB::table('ra_cash_entries')->where('ra_shop_id', $shopId)->where('idempotency_key', $key)->first();
            if (!$entry) {
                throw $exception;
            }
            $this->assertReplay($entry, $hash);
            $replay = true;
        }

        if (!$request->expectsJson()) {
            return redirect()->route('ra.financial')->with('financial_success', $replay
                ? 'This cash movement was already recorded.' : 'Cash movement recorded.');
        }
        return response()->json([
            'entry_id' => (int) $entry->id, 'cash_session_id' => (int) $entry->cash_session_id,
            'type' => $entry->type, 'amount_pence' => (int) $entry->amount_pence,
            'status' => 'recorded', 'idempotent_replay' => $replay, 'external_transfer_performed' => false,
        ], $replay ? 200 : 201);
    }

    public function show(Request $request, int $id)
    {
        $shopId = $this->scope($request, ['owner', 'manager', 'cashier']);
        return DB::transaction(function () use ($request, $shopId, $id) {
            $session = DB::table('ra_cash_sessions')->where('ra_shop_id', $shopId)->where('id', $id)->first();
            abort_unless($session, 404);
            $this->branchQuery($request, $shopId, (int) $session->ra_branch_id)
                ->firstOr(fn () => abort(403, 'Branch not assigned or inactive.'));
            if ($request->hasHeader('X-Till-Printer')) {
                return app(\App\Services\RaDesktopDevices::class)->printerScope($request, $shopId, (int) $session->ra_branch_id);
            }
            return response()->view('ra.operations.cash-report', ['summary' => RaRetailCashLedger::summary($session)])
                ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
        });
    }

    private function scope(Request $request, array $roles): int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, $roles, true), 403);
        abort_unless(RaShop::whereKey($user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $user->ra_shop_id;
    }

    private function branchQuery(Request $request, int $shopId, int $branchId)
    {
        $query = RaBranch::whereKey($branchId)->where('ra_shop_id', $shopId)->where('is_active', true);
        if ($request->user()->ra_role !== 'owner') {
            $query->whereHas('employees', fn ($employees) => $employees->where('users.id', $request->user()->id));
        }
        return $query;
    }

    private function assertReplay(object $entry, string $hash): void
    {
        abort_unless(is_string($entry->request_hash) && hash_equals($entry->request_hash, $hash),
            409, 'This idempotency key was already used for a different cash movement.');
    }
}
