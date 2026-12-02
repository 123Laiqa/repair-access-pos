<?php
namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/** W143-F2: bounded, read-only, injected page collection; no settlement authority. */
final class RaW143StripePageCollector
{
    /**
     * $fetch($kind, $paymentIntentId, $startingAfter, $limit): array
     * Must return ['data'=>list<array>, 'has_more'=>bool].
     * Fetcher authentication and Stripe API filter coverage are NOT attested here.
     */
    public function collect(array $attempt, callable $fetch, int $pageLimit = 20, int $pageSize = 100): array
    {
        $pid = $attempt['stripe_payment_intent_id'] ?? null;
        if (($attempt['mode'] ?? null) !== 'test' || !is_string($pid) || !preg_match('/^pi_[A-Za-z0-9]+$/D', $pid)) {
            throw new InvalidArgumentException('Test-mode payment attempt required.');
        }
        if ($pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100) {
            throw new InvalidArgumentException('Invalid page bounds.');
        }
        $pages = [];
        foreach (['charges', 'refunds', 'disputes'] as $kind) {
            $cursor = null;
            $visited = [];
            $pages[$kind] = [];
            for ($i = 0; $i < $pageLimit; $i++) {
                try {
                    $page = $fetch($kind, $pid, $cursor, $pageSize);
                } catch (\Throwable $e) {
                    throw new RuntimeException('Evidence retrieval failed closed for '.$kind.'.', 0, $e);
                }
                if (!is_array($page) || !isset($page['data']) || !is_array($page['data']) || !array_is_list($page['data']) || !isset($page['has_more']) || !is_bool($page['has_more'])) {
                    throw new RuntimeException('Malformed evidence page for '.$kind.'.');
                }
                if (count($page['data']) > $pageSize) {
                    throw new RuntimeException('Oversized evidence page for '.$kind.'.');
                }
                $pages[$kind][] = $page;
                if (!$page['has_more']) {
                    continue 2;
                }
                if (!$page['data']) {
                    throw new RuntimeException('Empty nonterminal page for '.$kind.'.');
                }
                $last = $page['data'][count($page['data']) - 1];
                $next = is_array($last) ? ($last['id'] ?? null) : null;
                if (!is_string($next) || $next === '' || isset($visited[$next]) || $next === $cursor) {
                    throw new RuntimeException('Invalid or repeated pagination cursor for '.$kind.'.');
                }
                $visited[$next] = true;
                $cursor = $next;
            }
            throw new RuntimeException('Pagination page limit reached for '.$kind.'.');
        }
        $audit = (new RaW143StripePageAudit())->evaluate($attempt, $pages['charges'], $pages['refunds'], $pages['disputes']);
        return [
            'pages' => $pages,
            'audit' => $audit,
            'fetcher_authenticated_proven' => false,
            'stripe_filter_scope_proven' => false,
            'financial_settlement_verified' => false,
            'stock_release_authorized' => false,
            'stock_consumption_authorized' => false,
            'handover_authorized' => false,
            'live_payments_enabled' => false,
        ];
    }
}
