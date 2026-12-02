<?php
namespace App\Services;

use InvalidArgumentException;

/** W143-F1: offline page audit. Never certifies settlement. */
final class RaW143StripePageAudit
{
    /**
     * Pages must be independently captured from an authenticated test-mode client.
     * Each page: ['data'=>list<array>, 'has_more'=>bool].
     * This function does not perform API calls or attest that all pages were fetched.
     */
    public function evaluate(array $attempt, array $chargePages, array $refundPages, array $disputePages): array
    {
        $blockers = [];
        $pid = $attempt['stripe_payment_intent_id'] ?? null;
        $test = ($attempt['mode'] ?? null) === 'test' && is_string($pid) && str_starts_with($pid, 'pi_');
        if (!$test) $blockers[] = 'invalid_test_attempt';
        $collected = [];
        foreach (['charges'=>$chargePages, 'refunds'=>$refundPages, 'disputes'=>$disputePages] as $kind=>$pages) {
            $items = [];
            $seen = [];
            if (!$pages) $blockers[] = $kind.'_pages_missing';
            foreach ($pages as $i=>$page) {
                if (!is_array($page) || !isset($page['data']) || !is_array($page['data']) || !array_is_list($page['data']) || !array_key_exists('has_more', $page) || !is_bool($page['has_more'])) {
                    $blockers[] = $kind.'_invalid_page';
                    continue;
                }
                if ($i < count($pages)-1 && $page['has_more'] !== true) $blockers[] = $kind.'_unexpected_terminal_page';
                if ($i === count($pages)-1 && $page['has_more'] !== false) $blockers[] = $kind.'_pagination_incomplete';
                foreach ($page['data'] as $item) {
                    if (!is_array($item) || !is_string($item['id'] ?? null) || ($item['id'] ?? '') === '' || isset($seen[$item['id']])) {
                        $blockers[] = $kind.'_invalid_or_duplicate_item';
                        continue;
                    }
                    $seen[$item['id']] = true;
                    $items[] = $item;
                }
            }
            $collected[$kind] = $items;
        }
        $chargeIds = [];
        foreach ($collected['charges'] as $charge) {
            $chargeIds[$charge['id']] = true;
            if (($charge['payment_intent'] ?? null) !== $pid || ($charge['livemode'] ?? null) !== false) $blockers[] = 'charge_identity_or_mode_mismatch';
            if (($charge['refunded'] ?? null) !== false || ($charge['disputed'] ?? null) !== false || ($charge['amount_refunded'] ?? null) !== 0) $blockers[] = 'charge_reversal_or_unknown';
        }
        if (!$collected['charges']) $blockers[] = 'no_charge_evidence';
        foreach ($collected['refunds'] as $refund) {
            if (($refund['payment_intent'] ?? null) !== $pid || ($refund['livemode'] ?? null) !== false || !isset($chargeIds[$refund['charge'] ?? ''])) $blockers[] = 'refund_identity_or_mode_mismatch';
            $blockers[] = 'refund_present';
        }
        foreach ($collected['disputes'] as $dispute) {
            if (($dispute['payment_intent'] ?? null) !== $pid || ($dispute['livemode'] ?? null) !== false || !isset($chargeIds[$dispute['charge'] ?? ''])) $blockers[] = 'dispute_identity_or_mode_mismatch';
            $blockers[] = 'dispute_present';
        }
        return [
            'snapshot_consistent' => $blockers === [],
            'blockers' => array_values(array_unique($blockers)),
            'offline_only' => true,
            'authenticated_retrieval_proven' => false,
            'pagination_scope_proven' => false,
            'financial_settlement_verified' => false,
            'stock_release_authorized' => false,
            'stock_consumption_authorized' => false,
            'handover_authorized' => false,
            'live_payments_enabled' => false,
        ];
    }
}
