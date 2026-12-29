<?php

namespace App\Services;

use App\Http\Controllers\RaOperationsController;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Durable Checkout orchestration. External calls never run under a DB lock. */
class RaRetailStripeCheckout
{
    public function __construct(private RaStripePaymentService $provider, private RaStripeCartSnapshot $quotes) {}

    private function ensure(bool $condition, string $message): void
    {
        if (!$condition) throw ValidationException::withMessages(['payment' => $message]);
    }

    private function row(int $id, bool $lock = false): object
    {
        $row = DB::table('ra_stripe_payment_attempts')->where('id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_unless($row, 404);
        return $row;
    }

    private function audit(object $attempt, string $action, array $extra = []): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $attempt->ra_shop_id, 'actor_id' => $attempt->user_id,
            'action' => $action, 'details' => RaStripeCartSnapshot::json(['payment_attempt_id' => (int) $attempt->id] + $extra),
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function start(int $shopId, int $branchId, int $userId, ?int $customerId, array $items, string $token): object
    {
        $mode = (string) config('ra_stripe.mode', 'test');
        $this->provider->assertCreation($shopId, $mode);
        usort($items, fn ($a, $b) => $a['product_id'] <=> $b['product_id']);
        $this->ensure(count(array_unique(array_column($items, 'product_id'))) === count($items), 'Each product must appear once in the cart.');
        $origin = rtrim((string) config('app.url'), '/');
        $url = parse_url($origin);
        $this->ensure($url && ($url['scheme'] ?? '') === 'https' && !empty($url['host'])
            && !isset($url['user']) && !isset($url['pass']) && !isset($url['query']) && !isset($url['fragment']),
            'Set the trusted HTTPS application URL before configuring online checkout.');
        $token = strtolower($token);
        $hash = hash('sha256', RaStripeCartSnapshot::json(['branch_id' => $branchId, 'user_id' => $userId,
            'customer_id' => $customerId, 'items' => $items]));
        $result = DB::transaction(function () use ($shopId, $branchId, $userId, $customerId, $items, $token, $hash, $mode, $origin) {
            // The same form token cannot both record an external tender and
            // create a provider payment. Share the counter's unique claim first.
            $claimHash = hash('sha256', 'stripe:'.$hash);
            DB::table('ra_checkout_requests')->upsert([[
                'ra_shop_id' => $shopId, 'ra_branch_id' => $branchId, 'user_id' => $userId,
                'token' => $token, 'request_hash' => $claimHash, 'created_at' => now(), 'updated_at' => now(),
            ]], ['ra_shop_id', 'token'], ['token']);
            $claim = DB::table('ra_checkout_requests')->where('ra_shop_id', $shopId)->where('token', $token)->lockForUpdate()->first();
            $this->ensure($claim && hash_equals($claim->request_hash, $claimHash) && (int) $claim->ra_branch_id === $branchId
                && (int) $claim->user_id === $userId, 'This checkout form already records a different payment. Open its original receipt or refresh the form.');
            // Atomic X-lock upsert, not an INSERT IGNORE shared-to-exclusive upgrade.
            $nonce = (string) Str::uuid();
            DB::table('ra_stripe_payment_attempts')->upsert([[
                'ra_shop_id' => $shopId, 'ra_branch_id' => $branchId, 'user_id' => $userId,
                'checkout_token' => $token, 'request_hash' => $hash, 'mode' => $mode,
                'amount_pence' => 0, 'currency' => 'gbp', 'cart_snapshot' => RaStripeCartSnapshot::json(['initializing' => $nonce]),
                'status' => 'initiating', 'created_at' => now(), 'updated_at' => now(),
            ]], ['ra_shop_id', 'checkout_token'], ['checkout_token']);
            $attempt = DB::table('ra_stripe_payment_attempts')->where('ra_shop_id', $shopId)->where('checkout_token', $token)->lockForUpdate()->first();
            $this->ensure($attempt && hash_equals($attempt->request_hash, $hash) && (int) $attempt->ra_branch_id === $branchId
                && (int) $attempt->user_id === $userId, 'This checkout token was already used for different details. Refresh the checkout form.');
            $initial = json_decode($attempt->cart_snapshot, true);
            if (($initial['initializing'] ?? null) !== $nonce) {
                $this->quotes->read($attempt);
                return ['id' => (int) $attempt->id, 'create' => false];
            }
            $snapshot = $this->quotes->capture($shopId, $branchId, $userId, $customerId, $items);
            $snapshotJson = RaStripeCartSnapshot::json($snapshot);
            DB::table('ra_stripe_payment_attempts')->where('id', $attempt->id)->update([
                'amount_pence' => $snapshot['gross_pence'], 'cart_snapshot' => $snapshotJson,
                'snapshot_sha256' => hash('sha256', $snapshotJson), 'creation_started_at' => now(), 'updated_at' => now(),
            ]);
            // The stock hold lasts as long as the link, so a paid link always has its stock.
            $linkMinutes = $this->provider->linkMinutes($shopId);
            app(RaStripeStockReservationService::class)->reserve($shopId, $branchId, (int) $attempt->id, $items, $linkMinutes);
            $attempt = $this->row((int) $attempt->id);
            $return = $origin.'/payments/stripe/'.$shopId.'/'.$mode.'/return/'.$token;
            $payload = $this->provider->payload($attempt, $snapshot, $return, $return.'?cancelled=1', now()->addMinutes($linkMinutes)->timestamp);
            $payloadJson = RaStripeCartSnapshot::json($payload);
            DB::table('ra_stripe_payment_attempts')->where('id', $attempt->id)->update([
                'provider_create_payload' => $payloadJson, 'provider_payload_sha256' => hash('sha256', $payloadJson),
            ]);
            $this->audit($attempt, 'stripe.attempt_created', ['amount_pence' => $snapshot['gross_pence'], 'mode' => $mode]);
            return ['id' => (int) $attempt->id, 'create' => true];
        }, 3);
        if ($result['create']) $this->createSession($result['id']);
        return $this->row($result['id']);
    }

    public function retryCreation(int $id): object
    {
        $claimed = DB::transaction(function () use ($id) {
            $attempt = $this->row($id, true);
            $this->provider->assertCreation((int) $attempt->ra_shop_id, $attempt->mode);
            $this->quotes->read($attempt);
            if ($attempt->stripe_checkout_session_id || $attempt->ra_sale_id) return false;
            $this->ensure(in_array($attempt->status, ['initiating', 'reconciliation_required'], true), 'This attempt requires owner review; do not start another payment.');
            $this->ensure(!$attempt->creation_started_at || \Carbon\Carbon::parse($attempt->creation_started_at)->lte(now()->subMinutes(2)),
                'The existing provider request may still be running. Wait two minutes before retrying this same attempt.');
            $this->ensure(\Carbon\Carbon::parse($attempt->created_at)->gt(now()->subHours(23)),
                'Recover this older attempt with its existing Stripe Session ID; a new session will not be created.');
            DB::table('ra_stripe_payment_attempts')->where('id', $id)->update(['creation_started_at' => now(), 'updated_at' => now()]);
            return true;
        }, 3);
        if ($claimed) $this->createSession($id);
        return $this->row($id);
    }

    private function createSession(int $id): void
    {
        $attempt = $this->row($id);
        try {
            $session = $this->provider->createCheckout((int) $attempt->ra_shop_id, $id, (int) $attempt->amount_pence, $attempt->checkout_token);
            $this->provider->assertIdentity($attempt, $session);
            $url = is_string($session->url) ? parse_url($session->url) : false;
            $this->ensure($url && ($url['scheme'] ?? '') === 'https' && ($url['host'] ?? '') === 'checkout.stripe.com'
                && !isset($url['user']) && !isset($url['pass']) && !isset($url['port']), 'The provider did not return a trusted hosted-checkout URL.');
            $payload = json_decode($attempt->provider_create_payload, true, 512, JSON_THROW_ON_ERROR);
            $this->ensure(is_int($session->expires_at) && $session->expires_at === $payload['expires_at'], 'The provider session expiry does not match the original request.');
            DB::transaction(function () use ($id, $session) {
                $locked = $this->row($id, true);
                $this->provider->assertIdentity($locked, $session);
                // A fast signed webhook may already have attached/posted it.
                if ($locked->ra_sale_id || !in_array($locked->status, ['initiating', 'reconciliation_required', 'checkout_pending'], true)) return;
                DB::table('ra_stripe_payment_attempts')->where('id', $id)->update([
                    'stripe_checkout_session_id' => $session->id, 'checkout_url' => $session->url,
                    'provider_expires_at' => date('Y-m-d H:i:s', $session->expires_at),
                    'status' => 'checkout_pending', 'last_error' => null, 'updated_at' => now(),
                ]);
            }, 3);
        } catch (ApiErrorException | ValidationException | QueryException $e) {
            $this->markUncertain($id, 'The provider response could not be confirmed. Keep this stock hold and retry or reconcile this same attempt; do not create another payment.');
        }
    }

    private function markUncertain(int $id, string $message, string $status = 'reconciliation_required'): void
    {
        DB::transaction(function () use ($id, $message, $status) {
            $attempt = $this->row($id, true);
            if (in_array($attempt->status, ['completed', 'expired_verified'], true) && $status !== 'review_required') return;
            DB::table('ra_stripe_payment_attempts')->where('id', $id)->update([
                'status' => $status, 'last_error' => $message, 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function reconcile(int $id, ?string $recoveredSessionId = null): object
    {
        $attempt = $this->row($id);
        $sessionId = $attempt->stripe_checkout_session_id ?: $recoveredSessionId;
        $this->ensure(is_string($sessionId) && $sessionId !== '', 'Enter the existing Stripe Session ID from the provider dashboard to recover this uncertain payment.');
        try {
            $this->quotes->read($attempt);
            $session = $this->provider->retrieve($attempt, $sessionId);
            $outcome = $this->provider->outcome($attempt, $session);
        } catch (ApiErrorException $e) {
            $this->markUncertain($id, 'Stripe could not be reached. No sale or stock release has been inferred; reconcile again later.');
            abort(503, 'Payment reconciliation is temporarily unavailable. The existing stock hold remains protected.');
        } catch (ValidationException $e) {
            $this->markUncertain($id, 'The provider identity or saved quote failed verification. Owner review is required; stock has not been released.', 'review_required');
            return $this->row($id);
        }
        try {
            DB::transaction(function () use ($id, $session, $outcome, $attempt) {
                // Creation/manual checkout take this shared form claim before
                // the provider attempt. Keep that order on final posting too.
                $claim = DB::table('ra_checkout_requests')->where('ra_shop_id', $attempt->ra_shop_id)
                    ->where('token', $attempt->checkout_token)->lockForUpdate()->first();
                $locked = $this->row($id, true);
                $this->ensure($claim && hash_equals($claim->request_hash, hash('sha256', 'stripe:'.$locked->request_hash))
                    && (int) $claim->ra_branch_id === (int) $locked->ra_branch_id && (int) $claim->user_id === (int) $locked->user_id
                    && (!$claim->ra_sale_id || (int) $claim->ra_sale_id === (int) $locked->ra_sale_id),
                    'The original checkout form claim does not match this payment.');
                $snapshot = $this->quotes->read($locked);
                $this->provider->assertIdentity($locked, $session);
                $updates = ['stripe_checkout_session_id' => $session->id,
                    'reconciled_at' => now(), 'updated_at' => now()];
                if (is_object($session->payment_intent)) $updates['stripe_payment_intent_id'] = $session->payment_intent->id;
                if (is_int($session->expires_at)) $updates['provider_expires_at'] = date('Y-m-d H:i:s', $session->expires_at);
                if ($locked->ra_sale_id) {
                    $sale = DB::table('ra_sales')->where('id', $locked->ra_sale_id)->where('ra_shop_id', $locked->ra_shop_id)
                        ->where('ra_branch_id', $locked->ra_branch_id)->first();
                    $good = $outcome === 'paid' && $sale && $sale->status === 'completed' && $sale->payment_method === 'stripe'
                        && (int) $sale->total_pence === (int) $locked->amount_pence;
                    $updates += ['status' => $good ? 'completed' : 'review_required',
                        'last_error' => $good ? null : 'The recorded sale needs payment review. No automatic refund, reversal or stock change was made.'];
                } elseif ($locked->status === 'expired_verified') {
                    $updates += ['status' => $outcome === 'expired_unpaid' ? 'expired_verified' : 'review_required',
                        'last_error' => $outcome === 'expired_unpaid' ? null : 'A provider outcome conflicts with the verified stock release. Owner review is required.'];
                } elseif ($outcome === 'paid') {
                    DB::table('ra_stripe_payment_attempts')->where('id', $id)->update($updates + [
                        'status' => 'verified_paid', 'verified_at' => now(), 'paid_at' => $locked->paid_at ?: now(),
                    ]);
                    try {
                        // recordSale opens a savepoint. A posting failure rolls back
                        // stock/documents/payment together, preserving the held cart.
                        $saleId = app(RaOperationsController::class)->completeStripeSale($id);
                        $updates += ['status' => 'completed', 'ra_sale_id' => $saleId, 'last_error' => null,
                            'verified_at' => now(), 'paid_at' => $locked->paid_at ?: now(), 'checkout_url' => null];
                    } catch (ValidationException | HttpException | QueryException $e) {
                        $updates += ['status' => 'review_required', 'last_error' => 'Stripe reports payment received, but the saved sale could not be posted. Keep the stock hold; the owner must resolve the quote, operator, item or document details and reconcile again.'];
                    }
                } elseif ($outcome === 'expired_unpaid') {
                    // Product locks match all other stock writers; no stock count is
                    // incremented because Stripe reservations never deducted it.
                    DB::table('ra_products')->where('ra_shop_id', $locked->ra_shop_id)
                        ->whereIn('id', array_column($snapshot['lines'], 'product_id'))->orderBy('id')->lockForUpdate()->get();
                    $holds = DB::table('ra_stripe_stock_reservations')->where('ra_stripe_payment_attempt_id', $id)
                        ->orderBy('ra_product_id')->lockForUpdate()->get();
                    $this->quotes->assertReservations($locked, $snapshot, $holds);
                    DB::table('ra_stripe_stock_reservations')->whereIn('id', $holds->pluck('id'))
                        ->update(['status' => 'released', 'updated_at' => now()]);
                    $updates += ['status' => 'expired_verified', 'last_error' => null, 'checkout_url' => null];
                } else {
                    $updates += ['status' => $outcome === 'pending' ? 'checkout_pending' : 'review_required',
                        'last_error' => $outcome === 'pending' ? null : 'The provider outcome is not safe to fulfil or release. Owner review is required; the stock hold remains.'];
                }
                DB::table('ra_stripe_payment_attempts')->where('id', $id)->update($updates);
                if (isset($updates['ra_sale_id'])) {
                    DB::table('ra_checkout_requests')->where('id', $claim->id)->whereNull('ra_sale_id')
                        ->update(['ra_sale_id' => $updates['ra_sale_id'], 'updated_at' => now()]);
                }
                if ($locked->status !== $updates['status']) $this->audit($locked, 'stripe.reconciled', ['status' => $updates['status']]);
            }, 3);
        } catch (ValidationException | QueryException $e) {
            $this->markUncertain($id, 'Payment binding or stock reconciliation needs owner review. No duplicate sale or automatic stock release was made.', 'review_required');
        }
        return $this->row($id);
    }

    public function cancel(int $id): object
    {
        $attempt = $this->row($id);
        $this->ensure($attempt->stripe_checkout_session_id && !$attempt->ra_sale_id
            && $attempt->status !== 'expired_verified', 'Only an existing unpaid Checkout Session can be cancelled.');
        try { $this->provider->expire($attempt); }
        catch (ApiErrorException $e) { /* A concurrent payment may have completed; retrieve the actual outcome. */ }
        catch (ValidationException $e) {
            $this->markUncertain($id, 'The saved provider session or quote could not be verified. Nothing was cancelled; owner review is required.', 'review_required');
            return $this->row($id);
        }
        return $this->reconcile($id);
    }

    public function webhook(int $shopId, string $mode, string $body, string $signature): array
    {
        $event = $this->provider->webhook($shopId, $mode, $body, $signature);
        $object = $event->data->object ?? null;
        $sessionId = null;
        if (in_array($event->type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded',
            'checkout.session.async_payment_failed', 'checkout.session.expired'], true)) {
            if (!is_object($object) || $object->object !== 'checkout.session'
                || ($object->metadata->ra_shop_id ?? null) !== (string) $shopId) return ['received' => true, 'ignored' => true];
            // Retail website order: the session is re-read from Stripe, never taken from the event body.
            if (isset($object->metadata->ra_storefront_request_id) && is_string($object->id)) {
                if (($object->metadata->ra_collection_payment ?? null)==='1' || ($object->metadata->ra_repair_payment ?? null)==='1') {
                    return ['received'=>true,'status'=>app(RaCollectionOnlinePay::class)->confirm($shopId,$object->id,(string)($object->metadata->ra_reference??''),$mode)];
                }
                return ['received' => true, 'status' => app(RaStorefrontOnlinePay::class)->confirm($shopId, $object->id)];
            }
            $attemptId = $object->metadata->ra_attempt_id ?? null;
            if (!is_string($attemptId) || !ctype_digit($attemptId)) return ['received' => true, 'ignored' => true];
            $attempt = DB::table('ra_stripe_payment_attempts')->where('id', (int) $attemptId)->where('ra_shop_id', $shopId)->where('mode', $mode)->first();
            $sessionId = $object->id;
        } elseif (in_array($event->type, ['charge.refunded', 'charge.dispute.created', 'charge.dispute.closed'], true)) {
            $intentId = $object->payment_intent ?? null;
            $attempt = is_string($intentId) ? DB::table('ra_stripe_payment_attempts')->where('ra_shop_id', $shopId)
                ->where('mode', $mode)->where('stripe_payment_intent_id', $intentId)->first() : null;
            $sessionId = $attempt->stripe_checkout_session_id ?? null;
        } else return ['received' => true, 'ignored' => true];
        if (!$attempt || !is_string($sessionId)) return ['received' => true, 'ignored' => true];
        $fingerprint = hash('sha256', RaStripeCartSnapshot::json($event->toArray()));
        $eventRow = DB::transaction(function () use ($attempt, $event, $object, $fingerprint, $shopId, $mode) {
            // Never hold the event row while acquiring the attempt/product locks.
            DB::table('ra_stripe_webhook_events')->upsert([[
                'ra_shop_id' => $shopId, 'ra_stripe_payment_attempt_id' => $attempt->id, 'mode' => $mode,
                'provider_event_id' => $event->id, 'event_type' => $event->type,
                'provider_object_id' => $object->id, 'payload_sha256' => $fingerprint,
                'status' => 'received', 'created_at' => now(), 'updated_at' => now(),
            ]], ['ra_shop_id', 'mode', 'provider_event_id'], ['provider_event_id']);
            $row = DB::table('ra_stripe_webhook_events')->where('ra_shop_id', $shopId)->where('mode', $mode)
                ->where('provider_event_id', $event->id)->lockForUpdate()->first();
            $this->ensure((int) $row->ra_stripe_payment_attempt_id === (int) $attempt->id && hash_equals($row->payload_sha256, $fingerprint),
                'The repeated webhook event does not match its original recorded identity.');
            return $row;
        }, 3);
        if ($eventRow->status === 'processed') return ['received' => true, 'replayed' => true];
        $result = $this->reconcile((int) $attempt->id, $sessionId);
        DB::table('ra_stripe_webhook_events')->where('id', $eventRow->id)->update(['status' => 'processed', 'processed_at' => now(), 'updated_at' => now()]);
        return ['received' => true, 'status' => $result->status];
    }
}
