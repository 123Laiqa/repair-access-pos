<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaRetailCashLedger;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Reloadable gift cards. The balance on ra_gift_cards always equals the sum of
 * its ra_gift_card_entries; every change locks the card row first and is keyed
 * by a per-shop idempotency key, so a retried request never moves money twice.
 */
final class RaGiftCards
{
    public const PAY_METHODS = ['cash', 'card_recorded', 'bank_transfer_recorded'];
    public const MAX_BALANCE_PENCE = 100000; // £1,000 per card

    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    public static function hashCode(int $shop, string $code): string
    {
        return hash_hmac('sha256', $shop.':'.self::normalizeCode($code), (string) config('app.key'));
    }

    public function enabled(int $shop): bool
    {
        return RaShopFeatures::allows($shop, 'retail-checkout') && RaShopFeatures::allows($shop, 'gift-cards');
    }

    public function requireOn(int $shop): void
    {
        if (!$this->enabled($shop)) throw new HttpException(403, 'Gift cards are switched off for this shop.');
    }

    /** @return array{0:int,1:\Illuminate\Support\Collection} shop id and the branch ids this user may act for */
    public function actor(?User $u, array $roles = ['owner', 'manager', 'cashier']): array
    {
        if (!$u || !$u->ra_shop_id || $u->ra_status !== 'active' || (method_exists($u, 'trashed') && $u->trashed())
            || !in_array($u->ra_role, $roles, true)) {
            throw new HttpException(403, 'Not allowed.');
        }
        $shop = (int) $u->ra_shop_id;
        if (!DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists()) throw new HttpException(403, 'Not allowed.');
        $q = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', true)->whereNull('deleted_at');
        if ($u->ra_role !== 'owner') {
            $q->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $shop)->where('user_id', $u->id)->select('ra_branch_id'));
        }
        return [$shop, $q->pluck('id')->map(fn ($id) => (int) $id)];
    }

    public function find(int $shop, string $code, bool $lock = false): ?object
    {
        $q = DB::table('ra_gift_cards')->where('ra_shop_id', $shop)->where('code_hash', self::hashCode($shop, $code));
        return $lock ? $q->lockForUpdate()->first() : $q->first();
    }

    public function view(object $card): array
    {
        return ['id' => (int) $card->id, 'code_last4' => $card->code_last4, 'balance_pence' => (int) $card->balance_pence,
            'status' => $card->status, 'expires_on' => $card->expires_on, 'customer_id' => $card->ra_customer_id ? (int) $card->ra_customer_id : null,
            'usable' => $this->usable($card)];
    }

    private function usable(object $card): bool
    {
        return $card->status === 'active' && ($card->expires_on === null || (string) $card->expires_on >= now()->toDateString());
    }

    /** Sell a new card. Returns the code once; only its hash is kept. */
    public function issue(int $shop, int $branch, int $actor, array $in): array
    {
        $this->requireOn($shop);
        $amount = (int) $in['amount_pence'];
        $this->checkAmount($amount);
        $custom = isset($in['code']) && trim((string) $in['code']) !== '';
        $code = $custom ? self::normalizeCode((string) $in['code']) : $this->newCode();
        if (strlen($code) < 8 || strlen($code) > 32) throw ValidationException::withMessages(['code' => 'A gift card code needs 8 to 32 letters or numbers.']);
        $key = 'issue:'.$in['idempotency_key'];

        return DB::transaction(function () use ($shop, $branch, $actor, $in, $amount, $code, $key, $custom) {
            $replay = $this->replay($shop, $key, 'issue', $amount);
            if ($replay) return $replay + ['code' => null, 'replayed' => true];
            if ($this->find($shop, $code)) {
                throw ValidationException::withMessages(['code' => $custom ? 'This code is already used by another card.' : 'Please try again.']);
            }
            if (!empty($in['customer_id']) && !DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $in['customer_id'])->exists()) {
                throw ValidationException::withMessages(['customer_id' => 'Customer not found in your shop.']);
            }
            $id = DB::table('ra_gift_cards')->insertGetId([
                'ra_shop_id' => $shop, 'issued_branch_id' => $branch, 'ra_customer_id' => $in['customer_id'] ?? null,
                'code_hash' => self::hashCode($shop, $code), 'code_last4' => substr($code, -4), 'balance_pence' => 0,
                'status' => 'active', 'expires_on' => $in['expires_on'] ?? null, 'created_by' => $actor,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $card = DB::table('ra_gift_cards')->where('id', $id)->lockForUpdate()->first();
            $this->post($shop, $card, $branch, 'issue', $amount, $key, $actor, ['payment_method' => $in['method']]);
            $this->audit($shop, $actor, 'gift_card.issued', ['gift_card_id' => $id, 'amount_pence' => $amount, 'method' => $in['method']]);
            return $this->view(DB::table('ra_gift_cards')->where('id', $id)->first()) + ['code' => $code, 'replayed' => false];
        }, 3);
    }

    public function reload(int $shop, int $branch, int $actor, int $cardId, array $in): array
    {
        $this->requireOn($shop);
        $amount = (int) $in['amount_pence'];
        $this->checkAmount($amount);
        $key = 'reload:'.$in['idempotency_key'];

        return DB::transaction(function () use ($shop, $branch, $actor, $cardId, $in, $amount, $key) {
            $card = DB::table('ra_gift_cards')->where('ra_shop_id', $shop)->where('id', $cardId)->lockForUpdate()->first();
            if (!$card) throw new HttpException(404, 'Gift card not found.');
            $replay = $this->replay($shop, $key, 'reload', $amount, $cardId);
            if ($replay) return $replay + ['replayed' => true];
            if (!$this->usable($card)) throw new HttpException(409, 'This gift card is void or expired.');
            if ((int) $card->balance_pence + $amount > self::MAX_BALANCE_PENCE) {
                throw ValidationException::withMessages(['amount' => 'A card can hold at most £'.number_format(self::MAX_BALANCE_PENCE / 100, 2).'.']);
            }
            $this->post($shop, $card, $branch, 'reload', $amount, $key, $actor, ['payment_method' => $in['method']]);
            $this->audit($shop, $actor, 'gift_card.reloaded', ['gift_card_id' => $cardId, 'amount_pence' => $amount, 'method' => $in['method']]);
            return $this->view(DB::table('ra_gift_cards')->where('id', $cardId)->first()) + ['replayed' => false];
        }, 3);
    }

    /** Owner only. Keeps the history; the balance is written off. */
    public function void(int $shop, int $actor, int $cardId, string $reason): array
    {
        return DB::transaction(function () use ($shop, $actor, $cardId, $reason) {
            $card = DB::table('ra_gift_cards')->where('ra_shop_id', $shop)->where('id', $cardId)->lockForUpdate()->first();
            if (!$card) throw new HttpException(404, 'Gift card not found.');
            if ($card->status === 'void') return $this->view($card);
            $balance = (int) $card->balance_pence;
            $this->post($shop, $card, (int) $card->issued_branch_id, 'void', -$balance, 'void:'.$cardId, $actor, ['note' => $reason]);
            DB::table('ra_gift_cards')->where('id', $cardId)->update(['status' => 'void', 'updated_at' => now()]);
            $this->audit($shop, $actor, 'gift_card.voided', ['gift_card_id' => $cardId, 'written_off_pence' => $balance, 'reason' => $reason]);
            return $this->view(DB::table('ra_gift_cards')->where('id', $cardId)->first());
        }, 3);
    }

    /**
     * Call inside the checkout transaction, after the sale row exists. Takes up
     * to $wantedPence from the card; whatever is left stays on the card.
     * One redemption per sale: a retried checkout cannot redeem twice.
     */
    public function redeemForSale(int $shop, int $branch, int $actor, string $code, int $saleId, int $wantedPence): array
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Gift card redemption requires a transaction.');
        $this->requireOn($shop);
        $card = $this->find($shop, $code, true);
        if (!$card) throw ValidationException::withMessages(['gift_card_code' => 'Gift card not found.']);
        if (!$this->usable($card)) throw ValidationException::withMessages(['gift_card_code' => 'This gift card is void or expired.']);
        $take = min($wantedPence, (int) $card->balance_pence);
        if ($take <= 0) throw ValidationException::withMessages(['gift_card_code' => 'This gift card has no balance left.']);
        $this->post($shop, $card, $branch, 'redeem', -$take, 'redeem:sale:'.$saleId, $actor, ['ra_sale_id' => $saleId]);
        return ['gift_card_id' => (int) $card->id, 'redeemed_pence' => $take, 'balance_pence' => (int) $card->balance_pence - $take];
    }

    /** How much of a sale was paid by gift card, and how much has gone back already (pending or completed refunds). */
    public function saleCardPosition(int $shop, int $saleId): array
    {
        $redeemed = -(int) DB::table('ra_gift_card_entries')->where('ra_shop_id', $shop)->where('ra_sale_id', $saleId)
            ->where('type', 'redeem')->sum('amount_pence');
        $refunding = (int) DB::table('ra_sale_refunds')->where('ra_shop_id', $shop)->where('ra_sale_id', $saleId)
            ->where('method', 'gift_card')->whereIn('status', ['pending', 'completed'])->sum('amount_pence');
        return ['redeemed_pence' => $redeemed, 'refunding_pence' => $refunding, 'available_pence' => max(0, $redeemed - $refunding)];
    }

    /** Call inside the refund-completion transaction: puts the money back on the card the sale used. */
    public function restoreForRefund(int $shop, int $refundId, int $actor): ?int
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Gift card refund requires a transaction.');
        $refund = DB::table('ra_sale_refunds')->where('ra_shop_id', $shop)->where('id', $refundId)->first();
        if (!$refund || $refund->method !== 'gift_card') return null;
        if ($refund->status !== 'completed') throw new HttpException(409, 'Gift card refund is not completed.');
        $redeem = DB::table('ra_gift_card_entries')->where('ra_shop_id', $shop)->where('ra_sale_id', $refund->ra_sale_id)
            ->where('type', 'redeem')->orderBy('id')->first();
        if (!$redeem) throw new HttpException(409, 'This sale was not paid by gift card.');
        $card = DB::table('ra_gift_cards')->where('ra_shop_id', $shop)->where('id', $redeem->ra_gift_card_id)->lockForUpdate()->first();
        $restored = (int) DB::table('ra_gift_card_entries')->where('ra_shop_id', $shop)->where('ra_sale_id', $refund->ra_sale_id)
            ->where('type', 'refund')->where('ra_sale_refund_id', '!=', $refundId)->sum('amount_pence');
        if ($restored + (int) $refund->amount_pence > -(int) $redeem->amount_pence) {
            throw new HttpException(409, 'Refund to gift card exceeds the amount paid by that card.');
        }
        // Store credit moved to one card when two customers were merged.
        if ($card->status !== 'active' && ($card->kind ?? 'gift') === 'credit') {
            \App\Services\Customers\RaStoreCredit::change($shop, (int) $card->ra_customer_id, (int) $refund->ra_branch_id, (int) $refund->amount_pence, 'Refund to store credit', 'refund:'.$refundId, $actor, $refundId, (int) $refund->ra_sale_id);
            return $refundId;
        }
        // A void card still gets its history; the refund then needs another method.
        if ($card->status !== 'active') throw new HttpException(409, 'The original gift card is void. Refund by another method.');

        return $this->post($shop, $card, (int) $refund->ra_branch_id, 'refund', (int) $refund->amount_pence, 'refund:'.$refundId, $actor,
            ['ra_sale_id' => (int) $refund->ra_sale_id, 'ra_sale_refund_id' => $refundId]);
    }

    public function history(int $shop, int $cardId): array
    {
        return DB::table('ra_gift_card_entries')->where('ra_shop_id', $shop)->where('ra_gift_card_id', $cardId)->orderBy('id')
            ->get(['id', 'type', 'amount_pence', 'balance_after_pence', 'payment_method', 'ra_sale_id', 'ra_sale_refund_id', 'created_at'])
            ->map(fn ($e) => (array) $e)->all();
    }

    /** Store credit only: add or take off without a sale. The caller holds the lock. */
    public function adjust(int $shop, object $card, int $branch, int $pence, string $key, int $actor, string $note, ?int $refund = null, ?int $sale = null): int
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('A store credit change requires a transaction.');
        return $this->post($shop, $card, $branch, $pence < 0 ? 'debit' : 'credit', $pence, $key, $actor, ['note' => mb_substr($note, 0, 255), 'ra_sale_refund_id' => $refund, 'ra_sale_id' => $sale]);
    }

    private function post(int $shop, object $card, int $branch, string $type, int $amount, string $key, int $actor, array $extra = []): int
    {
        $existing = DB::table('ra_gift_card_entries')->where('ra_shop_id', $shop)->where('idempotency_key', $key)->first();
        if ($existing) {
            if ((int) $existing->ra_gift_card_id !== (int) $card->id || (int) $existing->amount_pence !== $amount || $existing->type !== $type) {
                throw new HttpException(409, 'This request was already used for a different gift card change.');
            }
            return (int) $existing->id;
        }
        $after = (int) $card->balance_pence + $amount;
        if ($after < 0) throw new HttpException(409, 'Gift card balance cannot go below zero.');
        $id = (int) DB::table('ra_gift_card_entries')->insertGetId([
            'ra_shop_id' => $shop, 'ra_gift_card_id' => $card->id, 'ra_branch_id' => $branch, 'type' => $type,
            'amount_pence' => $amount, 'balance_after_pence' => $after, 'payment_method' => $extra['payment_method'] ?? null,
            'ra_sale_id' => $extra['ra_sale_id'] ?? null, 'ra_sale_refund_id' => $extra['ra_sale_refund_id'] ?? null,
            'idempotency_key' => $key, 'actor_id' => $actor, 'note' => $extra['note'] ?? null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ra_gift_cards')->where('id', $card->id)->update(['balance_pence' => $after, 'updated_at' => now()]);
        if (($extra['payment_method'] ?? null) === 'cash' && $amount > 0) {
            RaRetailCashLedger::recordGiftCardCash($shop, $branch, $id, $amount, $actor, 'GC-'.$card->code_last4);
        }
        return $id;
    }

    private function replay(int $shop, string $key, string $type, int $amount, ?int $cardId = null): ?array
    {
        $e = DB::table('ra_gift_card_entries')->where('ra_shop_id', $shop)->where('idempotency_key', $key)->first();
        if (!$e) return null;
        if ($e->type !== $type || (int) $e->amount_pence !== $amount || ($cardId !== null && (int) $e->ra_gift_card_id !== $cardId)) {
            throw new HttpException(409, 'This request was already used for a different gift card change.');
        }
        return $this->view(DB::table('ra_gift_cards')->where('id', $e->ra_gift_card_id)->first());
    }

    private function checkAmount(int $amount): void
    {
        if ($amount < 100 || $amount > self::MAX_BALANCE_PENCE) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount between £1.00 and £'.number_format(self::MAX_BALANCE_PENCE / 100, 2).'.']);
        }
    }

    private function newCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 16; $i++) $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        return $out;
    }

    private function audit(int $shop, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
