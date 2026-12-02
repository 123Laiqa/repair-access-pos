<?php

namespace App\Services;

use App\Support\RaRetailMoney;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Item reservations and cumulative tax allocation, under the original sale's row lock. */
final class RaRefundItemAllocations
{
    public function input(Request $request): ?array
    {
        if (!$request->exists('allocations')) return null;
        $data = $request->validate([
            'allocations' => 'required|array|min:1|max:200',
            'allocations.*' => 'required|array:return_line_id,amount,amount_pence',
            'allocations.*.return_line_id' => 'required|integer|min:1|distinct',
        ])['allocations'];
        $amounts = [];
        foreach ($data as $index => $entry) {
            $money = new Request($entry);
            try {
                RaRetailMoney::penceInput($money, 'amount_pence', 'amount');
                $values = Validator::make($money->all(), ['amount_pence' => 'required|integer|min:0|max:999999999999'])->validate();
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages(['allocations.'.$index.'.amount' => 'Enter a valid item refund in pounds, with at most two decimal places.']);
            }
            // Keep zero rows until scope validation; even a zero-valued foreign ID is rejected.
            $amounts[(int) $entry['return_line_id']] = (int) $values['amount_pence'];
        }
        ksort($amounts, SORT_NUMERIC);
        return $amounts;
    }

    public function requestHash(?array $amounts): string
    {
        if ($amounts !== null) {
            $amounts = array_filter($amounts, fn ($amount) => $amount > 0);
            ksort($amounts, SORT_NUMERIC);
        }
        return hash('sha256', json_encode(['mode' => $amounts === null ? 'automatic' : 'explicit', 'items' => $amounts], JSON_THROW_ON_ERROR));
    }

    public function itemsHash(object $return, array $amounts): string
    {
        ksort($amounts, SORT_NUMERIC);
        return hash('sha256', json_encode([(int) $return->ra_shop_id, (int) $return->ra_branch_id,
            (int) $return->ra_sale_id, (int) $return->id, $amounts], JSON_THROW_ON_ERROR));
    }

    public static function proportionalVat(int $vat, int $part, int $whole): int
    {
        abort_unless($whole > 0 && $whole <= intdiv(PHP_INT_MAX, 3)
            && $vat >= 0 && $vat <= $whole && $part >= 0 && $part <= $whole, 409);
        // Integer long division also handles large imported monetary amounts
        // whose direct multiplication would overflow a signed PHP integer.
        $quotient = $remainder = 0;
        foreach (str_split(decbin($part)) as $bit) {
            $remainder = $remainder * 2 + ($bit === '1' ? $vat : 0);
            $quotient = $quotient * 2 + intdiv($remainder, $whole);
            $remainder %= $whole;
        }
        return $quotient;
    }

    private function lines(object $return): array
    {
        abort_unless(DB::table('ra_sales')->where('id', $return->ra_sale_id)
            ->where('ra_shop_id', $return->ra_shop_id)->where('ra_branch_id', $return->ra_branch_id)->exists(), 409,
            'The return has an inconsistent original receipt link and needs review.');
        $rows = DB::table('ra_sale_return_lines as r')->leftJoin('ra_sale_lines as s', 's.id', '=', 'r.ra_sale_line_id')
            ->where('r.ra_sale_return_id', $return->id)->orderBy('r.id')
            ->get(['r.*', 's.ra_sale_id as source_sale_id', 's.quantity as source_quantity',
                's.line_pence as source_gross', 's.vat_pence as source_vat', 's.product_name', 's.sku']);
        abort_unless($rows->isNotEmpty(), 409, 'The approved return has no items.');
        $lines = [];
        foreach ($rows as $row) {
            abort_unless((int) $row->source_sale_id === (int) $return->ra_sale_id
                && (int) $row->quantity > 0 && (int) $row->quantity <= (int) $row->source_quantity
                && (int) $row->amount_pence >= 0 && (int) $row->amount_pence <= (int) $row->source_gross
                && (int) $row->vat_pence >= 0 && (int) $row->vat_pence <= (int) $row->source_vat
                && (int) $row->vat_pence <= (int) $row->amount_pence, 409,
                'The returned item amounts need an original receipt review.');
            $lines[(int) $row->id] = $row;
        }
        return $lines;
    }

    private function sameScope(object $record, object $return): bool
    {
        return (int) $record->ra_shop_id === (int) $return->ra_shop_id
            && (int) $record->ra_branch_id === (int) $return->ra_branch_id
            && (int) $record->ra_sale_id === (int) $return->ra_sale_id
            && (int) $record->ra_sale_return_id === (int) $return->id;
    }

    /** Returns recorded rows only. Legacy one-item interpretation is handled separately. */
    private function rows(object $refund, object $return, array $lines): array
    {
        abort_unless($this->sameScope($refund, $return), 409, 'Refund allocation scope needs review.');
        $rows = DB::table('ra_refund_line_allocations')->where('ra_sale_refund_id', $refund->id)->orderBy('id')->get();
        if ($rows->isEmpty()) {
            abort_if($refund->allocation_request_sha256 !== null || $refund->allocation_items_sha256 !== null, 409, 'The saved refund item breakdown is missing.');
            return [];
        }
        abort_unless(is_string($refund->allocation_request_sha256) && strlen($refund->allocation_request_sha256) === 64,
            409, 'The saved refund item request needs review.');
        $result = [];
        foreach ($rows as $row) {
            $lineId = (int) $row->ra_sale_return_line_id;
            $line = $lines[$lineId] ?? null;
            abort_unless($line && !isset($result[$lineId]) && $this->sameScope($row, $return)
                && (int) $row->ra_sale_line_id === (int) $line->ra_sale_line_id
                && (int) $row->amount_pence > 0 && (int) $row->amount_pence <= (int) $line->amount_pence
                && in_array($row->source, ['automatic', 'explicit'], true), 409,
                'The saved refund item breakdown does not match the original return.');
            if ($refund->status === 'completed') {
                abort_unless($row->finalized_at && $row->vat_pence !== null && (int) $row->vat_pence >= 0
                    && (int) $row->vat_pence <= min((int) $row->amount_pence, (int) $line->vat_pence), 409,
                    'Completed refund item VAT needs review.');
            } else {
                abort_unless($row->vat_pence === null && $row->finalized_at === null, 409,
                    'An unsettled refund already contains finalized item VAT.');
            }
            $result[$lineId] = $row;
        }
        abort_unless(array_sum(array_map(fn ($row) => (int) $row->amount_pence, $result)) === (int) $refund->amount_pence,
            409, 'The refund amount differs from its saved item breakdown.');
        $amounts = array_map(fn ($row) => (int) $row->amount_pence, $result);
        $sources = array_unique(array_map(fn ($row) => $row->source, $result));
        abort_unless(count($sources) === 1 && is_string($refund->allocation_items_sha256)
            && hash_equals($refund->allocation_items_sha256, $this->itemsHash($return, $amounts))
            && hash_equals($refund->allocation_request_sha256, $this->requestHash(reset($sources) === 'explicit' ? $amounts : null)),
            409, 'The saved refund item amounts changed after the request was recorded.');
        if ($refund->status === 'completed') {
            $notes = DB::table('ra_credit_notes')->where('ra_sale_refund_id', $refund->id)->get();
            $note = $notes->first();
            abort_unless($notes->count() === 1 && $this->sameScope($note, $return)
                && (int) $note->total_pence === (int) $refund->amount_pence
                && (int) $note->vat_pence === array_sum(array_map(fn ($row) => (int) $row->vat_pence, $result))
                && (int) $note->net_pence + (int) $note->vat_pence === (int) $note->total_pence, 409,
                'Completed refund items do not reconcile to their credit note.');
        }
        return $result;
    }

    private function context(object $return): array
    {
        $lines = $this->lines($return);
        $reserved = $completed = $creditedVat = array_fill_keys(array_keys($lines), 0);
        $allocations = [];
        $refunds = DB::table('ra_sale_refunds')->where('ra_sale_return_id', $return->id)
            ->whereIn('status', ['pending', 'completed'])->orderBy('id')->get();
        foreach ($refunds as $refund) {
            abort_unless((int) $refund->amount_pence > 0, 409, 'An existing refund amount needs review.');
            $rows = $this->rows($refund, $return, $lines);
            if (!$rows) {
                // One returned line is the only safe interpretation of an older partial refund.
                // Multi-item history stays unchanged and must be reviewed before another request.
                abort_unless(count($lines) === 1, 409,
                    'An older refund has no item breakdown. Cancel an unsettled older request or review the existing credit documents before making another refund.');
                $lineId = array_key_first($lines);
                $legacyVat = 0;
                if ($refund->status === 'completed') {
                    $notes = DB::table('ra_credit_notes')->where('ra_sale_refund_id', $refund->id)->get();
                    $note = $notes->first();
                    abort_unless($notes->count() === 1 && $this->sameScope($note, $return)
                        && (int) $note->total_pence === (int) $refund->amount_pence
                        && (int) $note->vat_pence >= 0 && (int) $note->vat_pence <= (int) $note->total_pence
                        && (int) $note->net_pence + (int) $note->vat_pence === (int) $note->total_pence, 409,
                        'An older refund credit note needs review.');
                    $legacyVat = (int) $note->vat_pence;
                }
                $rows[$lineId] = (object) ['amount_pence' => (int) $refund->amount_pence, 'vat_pence' => $legacyVat];
            }
            $allocations[(int) $refund->id] = $rows;
            foreach ($rows as $lineId => $row) {
                $reserved[$lineId] += (int) $row->amount_pence;
                if ($refund->status === 'completed') {
                    $completed[$lineId] += (int) $row->amount_pence;
                    $creditedVat[$lineId] += (int) $row->vat_pence;
                }
            }
        }
        foreach ($lines as $lineId => $line) {
            abort_unless($reserved[$lineId] <= (int) $line->amount_pence
                && $creditedVat[$lineId] <= (int) $line->vat_pence, 409,
                'Existing refunds exceed an individual returned item.');
            if ((int) $line->amount_pence > 0) {
                abort_unless($creditedVat[$lineId] === self::proportionalVat((int) $line->vat_pence, $completed[$lineId], (int) $line->amount_pence), 409,
                    'Previously credited item VAT needs review before another refund.');
            }
        }
        return compact('lines', 'reserved', 'completed', 'creditedVat', 'allocations');
    }

    public function reserve(object $return, int $amount, ?array $requested): array
    {
        abort_unless(DB::transactionLevel() > 0, 500);
        $context = $this->context($return);
        $available = [];
        foreach ($context['lines'] as $lineId => $line) {
            $available[$lineId] = (int) $line->amount_pence - $context['reserved'][$lineId];
        }
        if ($requested === null) {
            $nonzero = array_filter($available, fn ($value) => $value > 0);
            if (count($nonzero) === 1) {
                $requested = [array_key_first($nonzero) => $amount];
            } elseif (array_sum($available) === $amount) {
                $requested = $nonzero;
            } else {
                throw ValidationException::withMessages(['allocations' => 'Enter the refund amount for each returned item. Their total must match this refund.']);
            }
        }
        foreach ($requested as $lineId => $value) {
            abort_unless(array_key_exists($lineId, $available), 422, 'A refund item is not part of this return.');
            abort_unless($value <= $available[$lineId], 409, 'This refund exceeds the available balance of a returned item.');
        }
        $requested = array_filter($requested, fn ($value) => $value > 0);
        if (array_sum($requested) !== $amount || !$requested) {
            throw ValidationException::withMessages(['allocations' => 'The item refund amounts must add up exactly to the refund total.']);
        }
        ksort($requested, SORT_NUMERIC);
        return $requested;
    }

    public function save(object $return, int $refundId, array $amounts, bool $explicit): void
    {
        abort_unless(DB::transactionLevel() > 0, 500);
        $lines = $this->lines($return);
        foreach ($amounts as $lineId => $amount) {
            DB::table('ra_refund_line_allocations')->insert([
                'ra_shop_id' => $return->ra_shop_id, 'ra_branch_id' => $return->ra_branch_id,
                'ra_sale_id' => $return->ra_sale_id, 'ra_sale_return_id' => $return->id,
                'ra_sale_refund_id' => $refundId, 'ra_sale_return_line_id' => $lineId,
                'ra_sale_line_id' => $lines[$lineId]->ra_sale_line_id,
                'amount_pence' => $amount, 'source' => $explicit ? 'explicit' : 'automatic',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function assertReplay(object $return, object $refund, ?array $requested): void
    {
        abort_unless($refund->allocation_request_sha256 === null ? $requested === null
            : hash_equals($refund->allocation_request_sha256, $this->requestHash($requested)), 409,
            'This refund reference was already used with different item amounts.');
        $lines = $this->lines($return);
        foreach ($requested ?? [] as $lineId => $value) {
            abort_unless(isset($lines[$lineId]), 422, 'A refund item is not part of this return.');
        }
        $this->rows($refund, $return, $lines);
    }

    public function finalize(object $return, object $refund): int
    {
        abort_unless(DB::transactionLevel() > 0 && $refund->status === 'pending'
            && $refund->allocation_request_sha256 !== null, 409);
        $context = $this->context($return);
        $rows = $context['allocations'][(int) $refund->id] ?? [];
        abort_unless($rows, 409, 'The refund item breakdown is missing.');
        $vat = 0;
        foreach ($rows as $lineId => $row) {
            $line = $context['lines'][$lineId];
            $gross = $context['completed'][$lineId] + (int) $row->amount_pence;
            $itemVat = self::proportionalVat((int) $line->vat_pence, $gross, (int) $line->amount_pence) - $context['creditedVat'][$lineId];
            abort_unless($itemVat >= 0 && $itemVat <= (int) $row->amount_pence, 409, 'The item VAT allocation needs review.');
            $changed = DB::table('ra_refund_line_allocations')->where('id', $row->id)->whereNull('finalized_at')
                ->whereNull('vat_pence')->update(['vat_pence' => $itemVat, 'finalized_at' => now(), 'updated_at' => now()]);
            abort_unless($changed === 1, 409, 'The refund item allocation changed during completion.');
            $vat += $itemVat;
        }
        return $vat;
    }

    public function completed(object $return, object $refund): array
    {
        abort_unless($refund->status === 'completed', 409);
        return $this->rows($refund, $return, $this->lines($return));
    }

    /** A read-only view; uncertain historical balances never become inferred allocations. */
    public function describe(object $return): array
    {
        try {
            $context = $this->context($return);
            $items = [];
            foreach ($context['lines'] as $id => $line) {
                $items[] = ['id' => $id, 'name' => $line->product_name, 'sku' => $line->sku,
                    'quantity' => (int) $line->quantity, 'remaining_pence' => (int) $line->amount_pence - $context['reserved'][$id]];
            }
            return ['items' => $items, 'review' => null];
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) throw $exception;
            return ['items' => [], 'review' => $exception->getMessage()];
        }
    }
}
