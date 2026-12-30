<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Stripe\StripeClient;
use Stripe\Webhook;

/** Stripe transport and provider identity checks; never posts a local sale. */
class RaStripePaymentService
{
    private function ensure(bool $condition, string $message): void
    {
        if (!$condition) throw ValidationException::withMessages(['payment' => $message]);
    }

    public function assertMode(string $mode): void
    {
        $this->ensure(in_array($mode, ['test', 'live'], true), 'Unsupported payment mode.');
        $this->ensure($mode !== 'live' || (bool) config('ra_stripe.live_enabled'), 'Live Stripe payments are not enabled.');
        $this->ensure($mode !== 'test' || app()->environment(['testing', 'local', 'staging']),
            'Test payments can only post to an isolated testing, local or staging installation.');
        if ($mode === 'test') {
            $connection = DB::connection();
            $database = (string) $connection->getDatabaseName();
            $memory = app()->environment('testing') && $connection->getDriverName() === 'sqlite' && $database === ':memory:';
            $approved = (string) config('ra_stripe.sandbox_database', '');
            $this->ensure($memory || ($approved !== '' && hash_equals($approved, $database)),
                'Test payment posting requires the exact approved isolated sandbox database; this connection is not approved.');
        }
    }

    public function creationAvailable(int $shopId): bool
    {
        // Unrelated counter/collection pages must not depend on payment settings
        // while the installation's creation gates are off.
        if (!(bool) config('ra_stripe.checkout_enabled') || !(bool) config('ra_financial.actions_enabled')) return false;
        $mode = (string) config('ra_stripe.mode', 'test');
        try { $this->assertMode($mode); }
        catch (ValidationException $e) { return false; }
        if (RaPaymentAccountHold::held($shopId, $mode)) return false;
        return $this->localReadiness($shopId, $mode)['available'];
    }

    /** Supported existing key types only. This checks formatting, never provider validity. */
    public function apiKeyMode(string $key, string $type): ?string
    {
        if (!in_array($type, ['pk', 'sk'], true) || strlen($key) > ($type === 'pk' ? 255 : 500)) return null;
        return preg_match('/^'.preg_quote($type, '/').'_(test|live)_[A-Za-z0-9_]+$/D', $key, $match) === 1
            ? $match[1] : null;
    }

    public function signingSecretFormat(string $secret): bool
    {
        return strlen($secret) <= 500 && preg_match('/^whsec_[A-Za-z0-9_]+$/D', $secret) === 1;
    }

    /** Owner-safe status only: no keys, ciphertext, database names or provider requests. */
    public function localReadiness(int $shopId, string $mode, ?object $settings = null): array
    {
        $settings ??= DB::table('ra_stripe_settings')->where('ra_shop_id', $shopId)->where('mode', $mode)->first();
        $this->ensure(!$settings || ((int) $settings->ra_shop_id === $shopId && $settings->mode === $mode),
            'Payment configuration does not match this shop and mode.');
        $states = ['publishable_key' => 'missing', 'secret_key' => 'missing', 'webhook_secret' => 'missing'];
        $blockers = [];
        if (!empty($settings->publishable_key)) {
            $states['publishable_key'] = $this->apiKeyMode((string) $settings->publishable_key, 'pk') === $mode ? 'saved' : 'invalid';
        }
        foreach (['secret_key' => 'secret_key_encrypted', 'webhook_secret' => 'webhook_secret_encrypted'] as $name => $column) {
            if (empty($settings->$column)) continue;
            try {
                $secret = Crypt::decryptString($settings->$column);
                $valid = $name === 'secret_key' ? $this->apiKeyMode($secret, 'sk') === $mode : $this->signingSecretFormat($secret);
                $states[$name] = $valid ? 'saved' : 'invalid';
                unset($secret);
            } catch (\Throwable $e) {
                $states[$name] = 'unreadable';
            }
        }
        foreach (['publishable_key' => 'Publishable key', 'secret_key' => 'Secret key', 'webhook_secret' => 'Webhook signing secret'] as $name => $label) {
            // The webhook is an optional, recommended extra: the two API keys are enough to take
            // payments, which are confirmed when the customer returns or a manager presses Reconcile with Stripe.
            // A saved webhook secret that is broken still blocks, so a bad value is never silently ignored.
            if ($name === 'webhook_secret' && $states[$name] === 'missing') continue;
            if ($states[$name] !== 'saved') $blockers[] = match ($states[$name]) {
                'missing' => $label.' has not been saved for this mode.',
                'unreadable' => $label.' cannot be read. The owner must save it again securely.',
                default => $label.' has an unsupported format or does not match this mode.',
            };
        }
        try { $this->assertMode($mode); }
        catch (ValidationException $e) {
            foreach ($e->errors() as $messages) foreach ($messages as $message) $blockers[] = $message;
        }
        if (!(bool) config('ra_stripe.checkout_enabled')) $blockers[] = 'Online checkout is disabled for this installation.';
        if (!(bool) config('ra_financial.actions_enabled')) $blockers[] = 'Financial actions are disabled for this installation.';
        if ($mode !== (string) config('ra_stripe.mode', 'test')) $blockers[] = 'This installation is configured for a different payment mode.';
        $origin = rtrim((string) config('app.url'), '/');
        $url = parse_url($origin);
        $validOrigin = $url && ($url['scheme'] ?? '') === 'https' && !empty($url['host'])
            && !isset($url['user']) && !isset($url['pass']) && !isset($url['query']) && !isset($url['fragment']);
        if (!$validOrigin) $blockers[] = 'A trusted HTTPS application URL is required before online checkout can be enabled.';
        $enabled = (bool) ($settings->enabled ?? false);
        $blockers = array_values(array_unique($blockers));
        return ['mode' => $mode, 'has_settings' => $settings !== null, 'shop_enabled' => $enabled,
            'credentials' => $states, 'can_enable' => $blockers === [], 'available' => $enabled && $blockers === [],
            'activation_blockers' => $blockers, 'webhook_configured' => $states['webhook_secret'] === 'saved',
            'webhook_endpoint' => $validOrigin && in_array($mode, ['test', 'live'], true)
                ? $origin.'/payments/stripe/'.$shopId.'/'.$mode.'/webhook' : null,
            'provider_verified' => false];
    }

    public function assertCreation(int $shopId, string $mode): void
    {
        $this->assertMode($mode);
        $this->ensure($mode === config('ra_stripe.mode') && $this->creationAvailable($shopId),
            'Online card checkout is disabled. Continue using the agreed Pay at Store workflow.');
        // Validate locally before taking stock. This constructs a client but
        // performs no network request and does not certify provider acceptance.
        $this->clientForShop($shopId, $mode);
        // Optional webhook: only a saved secret is checked, and it must still be valid.
        if (DB::table('ra_stripe_settings')->where('ra_shop_id', $shopId)->where('mode', $mode)->whereNotNull('webhook_secret_encrypted')->where('webhook_secret_encrypted', '!=', '')->exists()) {
            $this->signingSecret($shopId, $mode);
        }
    }

    public function clientForShop(int $shopId, string $mode = 'test'): StripeClient
    {
        $this->assertMode($mode);
        \App\Support\TestCopy::stop($shopId, 'payment');
        $settings = DB::table('ra_stripe_settings')->where('ra_shop_id', $shopId)->where('mode', $mode)->first();
        $this->ensure($settings && !empty($settings->secret_key_encrypted), 'Stripe credentials are not configured for this shop and mode.');
        try { $secret = Crypt::decryptString($settings->secret_key_encrypted); }
        catch (\Throwable $e) { throw ValidationException::withMessages(['payment' => 'Stripe credentials cannot be opened. Ask the owner to review the configuration.']); }
        $this->ensure($this->apiKeyMode($secret, 'sk') === $mode, 'The saved Stripe credential has the wrong mode or format.');
        return new StripeClient(['api_key' => $secret, 'max_network_retries' => 0]);
    }

    public const LINK_DEFAULT_MINUTES = 45;
    // Stripe accepts 30 minutes to 24 hours. Keep a margin at both ends, and stay
    // inside the 23-hour window in which a retry may still create the session.
    public const LINK_MIN_MINUTES = 35;
    public const LINK_MAX_MINUTES = 1380;

    /** Lifetime for NEW payment links. Saved attempts keep the expiry in their stored request. */
    public function linkMinutes(int $shopId): int
    {
        $minutes = \Illuminate\Support\Facades\Schema::hasColumn('ra_shops', 'payment_link_minutes')
            ? DB::table('ra_shops')->where('id', $shopId)->value('payment_link_minutes') : null;
        if ($minutes === null) return self::LINK_DEFAULT_MINUTES;
        return max(self::LINK_MIN_MINUTES, min(self::LINK_MAX_MINUTES, (int) $minutes));
    }

    public function metadata(object $attempt): array
    {
        return ['ra_shop_id' => (string) $attempt->ra_shop_id, 'ra_branch_id' => (string) $attempt->ra_branch_id,
            'ra_attempt_id' => (string) $attempt->id, 'ra_checkout_token' => $attempt->checkout_token,
            'ra_snapshot_sha256' => $attempt->snapshot_sha256];
    }

    public function payload(object $attempt, array $snapshot, string $successUrl, string $cancelUrl, int $expiresAt): array
    {
        return ['mode' => 'payment', 'payment_method_types' => ['card'],
            'expand' => ['payment_intent.latest_charge'],
            'client_reference_id' => (string) $attempt->id,
            'line_items' => array_map(fn ($item) => ['price_data' => ['currency' => 'gbp',
                'unit_amount' => $item['unit_pence'], 'product_data' => ['name' => $item['name']]],
                'quantity' => $item['quantity']], $snapshot['lines']),
            'automatic_tax' => ['enabled' => false], 'allow_promotion_codes' => false,
            'metadata' => $this->metadata($attempt), 'payment_intent_data' => ['metadata' => $this->metadata($attempt)],
            'success_url' => $successUrl, 'cancel_url' => $cancelUrl, 'expires_at' => $expiresAt];
    }

    public function createCheckout(int $shopId, int $attemptId, int $amountPence, string $checkoutToken, string $successUrl = '', string $cancelUrl = ''): Session
    {
        $this->ensure(DB::transactionLevel() === 0, 'Provider calls must run outside database transactions.');
        $attempt = DB::table('ra_stripe_payment_attempts')->where('id', $attemptId)->where('ra_shop_id', $shopId)
            ->where('checkout_token', $checkoutToken)->first();
        $this->ensure($attempt && (int) $attempt->amount_pence === $amountPence && !$attempt->stripe_checkout_session_id
            && in_array($attempt->status, ['initiating', 'reconciliation_required'], true), 'This payment attempt cannot create a new Checkout Session.');
        $this->assertCreation($shopId, $attempt->mode);
        $snapshot = app(RaStripeCartSnapshot::class)->read($attempt);
        try { $payload = json_decode($attempt->provider_create_payload, true, 512, JSON_THROW_ON_ERROR); }
        catch (\Throwable $e) { $payload = null; }
        $this->ensure(is_array($payload) && is_string($attempt->provider_payload_sha256)
            && hash_equals($attempt->provider_payload_sha256, hash('sha256', RaStripeCartSnapshot::json($payload))),
            'The original provider request cannot be verified; do not start a different payment.');
        $this->ensure(isset($payload['success_url'], $payload['cancel_url'], $payload['expires_at'])
            && is_string($payload['success_url']) && is_string($payload['cancel_url']) && is_int($payload['expires_at'])
            && RaStripeCartSnapshot::json($payload) === RaStripeCartSnapshot::json($this->payload($attempt, $snapshot, $payload['success_url'], $payload['cancel_url'], $payload['expires_at'])),
            'The original provider request no longer matches the accepted quote.');
        // A pruned idempotency key could create a second chargeable session.
        $this->ensure(now()->lt(\Carbon\Carbon::parse($attempt->created_at)->addHours(23)),
            'This old payment attempt needs owner reconciliation using its existing Stripe Session ID.');
        return $this->clientForShop($shopId, $attempt->mode)->checkout->sessions->create($payload, [
            'idempotency_key' => 'ra-pos-'.$attempt->mode.'-'.$shopId.'-'.$attemptId,
        ]);
    }

    public function retrieve(object $attempt, string $sessionId): Session
    {
        $this->ensure(DB::transactionLevel() === 0, 'Provider calls must run outside database transactions.');
        $this->ensure((bool) preg_match('/^cs_'.preg_quote($attempt->mode, '/').'_[A-Za-z0-9]+$/D', $sessionId), 'Invalid Stripe Session ID for this payment mode.');
        $session = $this->clientForShop((int) $attempt->ra_shop_id, $attempt->mode)->checkout->sessions
            ->retrieve($sessionId, ['expand' => ['payment_intent.latest_charge']]);
        $this->assertIdentity($attempt, $session);
        return $session;
    }

    public function assertIdentity(object $attempt, Session $session): void
    {
        $this->assertMode($attempt->mode);
        $this->ensure($session->object === 'checkout.session' && is_string($session->id)
            && (bool) preg_match('/^cs_'.preg_quote($attempt->mode, '/').'_[A-Za-z0-9]+$/D', $session->id)
            && (!$attempt->stripe_checkout_session_id || $attempt->stripe_checkout_session_id === $session->id)
            && $session->livemode === ($attempt->mode === 'live') && $session->mode === 'payment'
            && is_int($session->amount_total) && $session->amount_total === (int) $attempt->amount_pence
            && $session->currency === 'gbp' && $session->client_reference_id === (string) $attempt->id
            && in_array($session->status, ['open', 'complete', 'expired'], true)
            && in_array($session->payment_status, ['paid', 'unpaid'], true), 'Stripe Session identity or money does not match the accepted payment.');
        foreach ($this->metadata($attempt) as $key => $expected) {
            $this->ensure(($session->metadata->$key ?? null) === $expected, 'Stripe Session metadata does not match this shop and accepted quote.');
        }
        $intent = $session->payment_intent;
        if ($intent !== null) {
            $this->ensure(is_object($intent) && $intent->object === 'payment_intent' && is_string($intent->id)
                && (bool) preg_match('/^pi_[A-Za-z0-9]+$/D', $intent->id)
                && (!$attempt->stripe_payment_intent_id || $attempt->stripe_payment_intent_id === $intent->id)
                && $intent->livemode === ($attempt->mode === 'live') && $intent->currency === 'gbp'
                && is_int($intent->amount) && $intent->amount === (int) $attempt->amount_pence,
                'Stripe PaymentIntent identity or money does not match this payment.');
            foreach ($this->metadata($attempt) as $key => $expected) {
                $this->ensure(($intent->metadata->$key ?? null) === $expected, 'Stripe PaymentIntent metadata does not match the accepted quote.');
            }
        }
    }

    public function outcome(object $attempt, Session $session): string
    {
        $this->assertIdentity($attempt, $session);
        $intent = $session->payment_intent;
        if ($session->status === 'complete' && $session->payment_status === 'paid') {
            $charge = is_object($intent) ? $intent->latest_charge : null;
            if (!$intent || $intent->status !== 'succeeded' || !is_int($intent->amount_received)
                || $intent->amount_received !== (int) $attempt->amount_pence || !is_object($charge)
                || $charge->object !== 'charge' || $charge->payment_intent !== $intent->id
                || $charge->livemode !== ($attempt->mode === 'live') || $charge->currency !== 'gbp'
                || $charge->amount !== (int) $attempt->amount_pence || $charge->amount_captured !== (int) $attempt->amount_pence
                || $charge->paid !== true || $charge->captured !== true || $charge->status !== 'succeeded'
                || $charge->refunded !== false || $charge->amount_refunded !== 0 || $charge->disputed !== false) return 'review_required';
            return 'paid';
        }
        if ($session->status === 'expired' && $session->payment_status === 'unpaid'
            && ($intent === null || ($intent->status === 'canceled' && $intent->amount_received === 0))) return 'expired_unpaid';
        if ($session->status === 'expired' || $session->payment_status === 'paid') return 'review_required';
        return 'pending';
    }

    public function expire(object $attempt): void
    {
        $this->ensure(DB::transactionLevel() === 0, 'Provider calls must run outside database transactions.');
        app(RaStripeCartSnapshot::class)->read($attempt);
        $session = $this->retrieve($attempt, $attempt->stripe_checkout_session_id);
        // Binding must be established before any provider mutation. A paid or
        // processing payment is reconciled, never implicitly refunded here.
        $intent = $session->payment_intent;
        if ($session->status !== 'open' || $session->payment_status !== 'unpaid'
            || ($intent && (!in_array($intent->status, ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)
                || $intent->amount_received !== 0))) return;
        $this->clientForShop((int) $attempt->ra_shop_id, $attempt->mode)->checkout->sessions->expire(
            $attempt->stripe_checkout_session_id, [], ['idempotency_key' => 'ra-pos-expire-'.$attempt->ra_shop_id.'-'.$attempt->id]);
    }

    public function verifyCheckout(int $shopId, int $attemptId, string $sessionId): Session
    {
        $attempt = DB::table('ra_stripe_payment_attempts')->where('id', $attemptId)->where('ra_shop_id', $shopId)
            ->where('stripe_checkout_session_id', $sessionId)->first();
        $this->ensure((bool) $attempt, 'Payment session does not belong to this shop.');
        $session = $this->retrieve($attempt, $sessionId);
        $this->ensure($this->outcome($attempt, $session) === 'paid', 'Stripe payment has not passed verification.');
        return $session;
    }

    public function webhook(int $shopId, string $mode, string $body, string $signature): \Stripe\Event
    {
        $this->assertMode($mode);
        $this->ensure(strlen($body) <= 262144 && strlen($signature) <= 2048, 'Invalid webhook request size.');
        try {
            $secret = $this->signingSecret($shopId, $mode);
            $event = Webhook::constructEvent($body, $signature, $secret, 300);
        } catch (\Throwable $e) {
            // SDK exceptions can contain payload or secret fragments; suppress them.
            throw ValidationException::withMessages(['signature' => 'Webhook signature verification failed.']);
        }
        $this->ensure($event->livemode === ($mode === 'live') && empty($event->account)
            && is_string($event->id) && (bool) preg_match('/^evt_[A-Za-z0-9]+$/D', $event->id),
            'Webhook mode or account scope is invalid.');
        return $event;
    }

    private function signingSecret(int $shopId, string $mode): string
    {
        $settings = DB::table('ra_stripe_settings')->where('ra_shop_id', $shopId)->where('mode', $mode)->first();
        $this->ensure($settings && !empty($settings->webhook_secret_encrypted), 'Webhook signing is not configured.');
        try { $secret = Crypt::decryptString($settings->webhook_secret_encrypted); }
        catch (\Throwable $e) { throw ValidationException::withMessages(['payment' => 'The saved webhook configuration cannot be opened.']); }
        $this->ensure($this->signingSecretFormat($secret), 'The saved webhook signing secret has an invalid format.');
        return $secret;
    }
}
