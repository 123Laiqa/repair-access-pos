<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * 0104 bulk sales: saved counter carts.
 *
 * A draft belongs to one member of staff and one branch. It holds no stock and
 * is never a sale: it is only the list of rows to put back into the checkout.
 * The owner sees every open draft in the shop; anyone else sees only their own.
 */
class RaCheckoutDrafts
{
    public const MAX_LINES = 50;

    public function available(): bool
    {
        return Schema::hasTable('ra_checkout_drafts');
    }

    public function open(User $user, int $shopId)
    {
        if (!$this->available()) return collect();
        $q = DB::table('ra_checkout_drafts as d')
            ->join('ra_branches as b', 'b.id', '=', 'd.ra_branch_id')
            ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->where('d.ra_shop_id', $shopId)->where('d.status', 'open')
            ->select('d.id', 'd.label', 'd.line_count', 'd.ra_branch_id', 'd.user_id', 'd.updated_at', 'b.name as branch_name', 'u.name as staff_name');
        if ($user->ra_role !== 'owner') $q->where('d.user_id', $user->id);
        return $q->orderByDesc('d.updated_at')->orderByDesc('d.id')->limit(50)->get();
    }

    /** An open draft this user may reopen, update, discard or post. */
    public function find(User $user, int $shopId, int $id, bool $lock = false): ?object
    {
        if (!$this->available()) return null;
        $q = DB::table('ra_checkout_drafts')->where('ra_shop_id', $shopId)->where('id', $id)->where('status', 'open');
        if ($user->ra_role !== 'owner') $q->where('user_id', $user->id);
        if ($lock) $q->lockForUpdate();
        $draft = $q->first();
        if ($draft) $draft->rows = json_decode((string) $draft->items, true) ?: [];
        return $draft;
    }

    public function save(User $user, int $shopId, int $branchId, array $rows, ?int $customerId, ?string $label, ?int $draftId): int
    {
        $clean = $this->clean($shopId, $rows);
        if ($customerId !== null && !DB::table('ra_customers')->where('ra_shop_id', $shopId)->where('id', $customerId)->exists()) {
            throw ValidationException::withMessages(['customer_id' => 'Customer not found in your shop.']);
        }
        $values = ['ra_branch_id' => $branchId, 'ra_customer_id' => $customerId,
            'label' => $label !== null && trim($label) !== '' ? mb_substr(trim($label), 0, 80) : null,
            'items' => json_encode($clean, JSON_UNESCAPED_SLASHES), 'line_count' => count($clean), 'updated_at' => now()];
        return DB::transaction(function () use ($user, $shopId, $draftId, $values) {
            if ($draftId !== null) {
                $draft = $this->find($user, $shopId, $draftId, true);
                if (!$draft) throw ValidationException::withMessages(['draft_id' => 'This saved cart is no longer open.']);
                DB::table('ra_checkout_drafts')->where('id', $draft->id)->update($values);
                $this->audit($user, $shopId, 'checkout_draft.updated', $draft->id, $values['line_count']);
                return (int) $draft->id;
            }
            $id = DB::table('ra_checkout_drafts')->insertGetId($values + ['ra_shop_id' => $shopId,
                'user_id' => $user->id, 'status' => 'open', 'created_at' => now()]);
            $this->audit($user, $shopId, 'checkout_draft.saved', $id, $values['line_count']);
            return $id;
        });
    }

    public function discard(User $user, int $shopId, int $id): void
    {
        DB::transaction(function () use ($user, $shopId, $id) {
            $draft = $this->find($user, $shopId, $id, true);
            abort_unless($draft, 404);
            DB::table('ra_checkout_drafts')->where('id', $draft->id)->update(['status' => 'discarded', 'updated_at' => now()]);
            $this->audit($user, $shopId, 'checkout_draft.discarded', $draft->id, (int) $draft->line_count);
        });
    }

    /** Called inside the sale transaction: a rollback leaves the draft open. */
    public function markPosted(User $user, int $shopId, int $branchId, int $id, int $saleId): void
    {
        $draft = $this->find($user, $shopId, $id, true);
        if (!$draft || (int) $draft->ra_branch_id !== $branchId) {
            throw ValidationException::withMessages(['draft_id' => 'This saved cart is no longer open at this branch. Refresh the Checkout page.']);
        }
        DB::table('ra_checkout_drafts')->where('id', $draft->id)->where('status', 'open')
            ->update(['status' => 'posted', 'ra_sale_id' => $saleId, 'updated_at' => now()]);
        $this->audit($user, $shopId, 'checkout_draft.posted', $draft->id, (int) $draft->line_count, $saleId);
    }

    private function clean(int $shopId, array $rows): array
    {
        $clean = [];
        foreach (array_values($rows) as $row) {
            if (!is_array($row) || empty($row['product_id'])) continue;
            $clean[] = ['product_id' => (int) $row['product_id'],
                'quantity' => max(1, min(100, (int) ($row['quantity'] ?? 1))),
                'serial' => mb_substr(trim((string) ($row['serial'] ?? '')), 0, 120)];
        }
        if (!$clean) throw ValidationException::withMessages(['items' => 'Add at least one item before saving the cart.']);
        if (count($clean) > self::MAX_LINES) throw ValidationException::withMessages(['items' => 'A saved cart can hold up to '.self::MAX_LINES.' rows.']);
        $ids = array_values(array_unique(array_column($clean, 'product_id')));
        $extras = array_values(array_filter($ids, fn ($i) => $i < 0)); // till extras, kept while unsold
        $ids = array_values(array_filter($ids, fn ($i) => $i > 0));
        if (($extras && DB::table('ra_till_extras')->where('ra_shop_id', $shopId)->where('status', 'open')->whereIn('id', array_map('abs', $extras))->count() !== count($extras))
            || DB::table('ra_products')->where('ra_shop_id', $shopId)->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['items' => 'One or more products are not available.']);
        }
        return $clean;
    }

    private function audit(User $user, int $shopId, string $action, int $draftId, int $lines, ?int $saleId = null): void
    {
        if (!Schema::hasTable('ra_audit_logs')) return;
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $user->id, 'action' => $action,
            'details' => json_encode(array_filter(['draft_id' => $draftId, 'lines' => $lines, 'sale_id' => $saleId], fn ($v) => $v !== null)),
            'created_at' => now(), 'updated_at' => now()]);
    }
}
