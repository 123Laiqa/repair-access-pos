<?php
namespace App\Services;

use RuntimeException;

/** W143-F14: offline, untrusted-snapshot integrity checks. Never authorizes payment or handover. */
final class RaW143StripeEvidenceIntegrityGate
{
    public function inspect(array $attempt, array $chargePages, array $refundPages, array $disputePages): array
    {
        try {
            $base = (new RaW143StripePageAudit())->evaluate($attempt, $chargePages, $refundPages, $disputePages);
            $blockers = $base['blockers'];
            $pid = $attempt['stripe_payment_intent_id'] ?? null;
            foreach (['charges' => [$chargePages, 'ch_'], 'refunds' => [$refundPages, 're_'], 'disputes' => [$disputePages, 'dp_']] as $kind => [$pages, $prefix]) {
                foreach ($pages as $page) {
                    if (!is_array($page) || !isset($page['data']) || !is_array($page['data']) || !array_is_list($page['data'])) {
                        continue; // The F1 audit already blocks malformed pages.
                    }
                    foreach ($page['data'] as $item) {
                        if (!is_array($item)) continue;
                        $id = $item['id'] ?? null;
                        if (!is_string($id) || !preg_match('/^'.preg_quote($prefix, '/').'[A-Za-z0-9]+$/D', $id)) {
                            $blockers[] = $kind.'_invalid_id_prefix';
                        }
                        if (($item['livemode'] ?? null) !== false || ($item['payment_intent'] ?? null) !== $pid) {
                            $blockers[] = $kind.'_scope_conflict';
                        }
                        if ($kind === 'charges') {
                            foreach (['amount', 'amount_captured', 'amount_refunded'] as $field) {
                                if (array_key_exists($field, $item) && (!is_int($item[$field]) || $item[$field] < 0)) {
                                    $blockers[] = 'charge_invalid_'.$field;
                                }
                            }
                            if (isset($item['amount'], $item['amount_captured']) && is_int($item['amount']) && is_int($item['amount_captured']) && $item['amount_captured'] > $item['amount']) {
                                $blockers[] = 'charge_capture_exceeds_amount';
                            }
                            if (array_key_exists('paid', $item) && $item['paid'] !== true) $blockers[] = 'charge_not_paid';
                            if (array_key_exists('status', $item) && $item['status'] !== 'succeeded') $blockers[] = 'charge_status_not_succeeded';
                        } else {
                            if (!is_string($item['charge'] ?? null) || !preg_match('/^ch_[A-Za-z0-9]+$/D', $item['charge'])) {
                                $blockers[] = $kind.'_invalid_charge_reference';
                            }
                        }
                    }
                }
            }
            $base['blockers'] = array_values(array_unique($blockers));
            $base['snapshot_consistent'] = $base['blockers'] === [];
            $base['integrity_gate_offline_only'] = true;
            $base['authenticated_retrieval_proven'] = false;
            $base['pagination_scope_proven'] = false;
            $base['financial_settlement_verified'] = false;
            $base['stock_release_authorized'] = false;
            $base['stock_consumption_authorized'] = false;
            $base['handover_authorized'] = false;
            $base['live_payments_enabled'] = false;
            return $base;
        } catch (\Throwable $e) {
            throw new RuntimeException('Offline evidence integrity gate failed closed.');
        }
    }
}
