<?php
namespace App\Services;

use RuntimeException;

/** W143-F16: sealed array-only evidence validation. No injected clients or callbacks. */
final class RaW143StripeSealedOfflineEvidenceBoundary
{
    public function inspect(array $attempt, array $pages, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            if ($pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100
                || ($attempt['mode'] ?? null) !== 'test'
                || !is_string($attempt['stripe_payment_intent_id'] ?? null)
                || !preg_match('/^pi_[A-Za-z0-9]+$/D', $attempt['stripe_payment_intent_id'])
                || array_keys($pages) !== ['charges', 'refunds', 'disputes']) {
                throw new RuntimeException('Invalid sealed evidence request.');
            }
            foreach ($pages as $kind => $kindPages) {
                if (!is_array($kindPages) || !array_is_list($kindPages) || count($kindPages) < 1 || count($kindPages) > $pageLimit) {
                    throw new RuntimeException('Invalid sealed page count.');
                }
                foreach ($kindPages as $page) {
                    if (!is_array($page) || array_keys($page) !== ['data', 'has_more']
                        || !is_array($page['data']) || !array_is_list($page['data'])
                        || count($page['data']) > $pageSize || !is_bool($page['has_more'])) {
                        throw new RuntimeException('Invalid sealed page.');
                    }
                    foreach ($page['data'] as $item) {
                        if (!is_array($item)) {
                            throw new RuntimeException('Invalid sealed evidence item.');
                        }
                        foreach ($item as $value) {
                            if (!is_null($value) && !is_bool($value) && !is_int($value) && !is_string($value)) {
                                throw new RuntimeException('Non-scalar evidence field rejected.');
                            }
                        }
                    }
                }
            }
            $audit = (new RaW143StripeEvidenceIntegrityGate())->inspect(
                $attempt, $pages['charges'], $pages['refunds'], $pages['disputes']
            );
            $audit['snapshot_consistent'] = ($audit['snapshot_consistent'] ?? false) === true;
            $audit['sealed_array_only'] = true;
            $audit['no_client_or_callback_accepted'] = true;
            $audit['offline_validation_only'] = true;
            $audit['network_requests_performed'] = false;
            foreach (['database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized',
                'handover_authorized', 'live_payments_enabled'] as $flag) {
                $audit[$flag] = false;
            }
            return $audit;
        } catch (\Throwable $e) {
            throw new RuntimeException('Sealed offline evidence boundary failed closed.');
        }
    }
}
