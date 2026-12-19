<?php

namespace App\Services;

use App\Services\Terminals\DojoClient;
use App\Services\Terminals\HttpDojoClient;
use App\Services\Terminals\SimulatedDojoClient;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Card terminals connected to the POS.
 *
 * SumUp (Solo readers, Cloud API): the server sends the amount to the reader and SumUp reports the result to a
 * webhook; the result is always re-checked against SumUp's transactions API before it is trusted.
 *
 * Worldpay (IPS Cloud): Worldpay's protocol is a STOMP WebSocket opened by the till itself, so the browser talks to
 * the terminal and reports the outcome here. Those results are recorded as reported by the till.
 *
 * Dojo, formerly Paymentsense (Pay at Counter cloud API, behind RA_DOJO): the server creates a payment intent and a
 * terminal session, then polls the session. A payment counts only once Dojo's payment intent itself shows it captured
 * for the right amount in GBP.
 */
final class RaCardTerminals
{
    public const PROVIDERS = ['sumup' => 'SumUp (Solo reader)', 'worldpay' => 'Worldpay (IPS Cloud)'];
    public const DOJO = ['dojo' => 'Dojo, formerly Paymentsense (Pay at Counter)'];
    public const STRIPE = ['stripe' => 'Stripe Terminal (smart reader)'];
    public const SQUARE = ['square' => 'Square Terminal'];
    private const SUMUP_API = 'https://api.sumup.com';
    private const DOJO_FINAL_FAIL = ['Declined' => 'Card declined.', 'Expired' => 'The terminal timed out.',
        'SignatureVerificationRejected' => 'Signature rejected.', 'Authorized' => 'Authorised but not taken. Check the Dojo portal before trying again.'];

    /** Providers a shop can add now. Dojo appears only when RA_DOJO is on. */
    public static function providers(): array
    {
        return self::PROVIDERS + (config('ra_dojo.enabled') ? self::DOJO : []) + (config('ra_stripe_terminal.enabled') ? self::STRIPE : [])
            + (config('ra_square.terminal_enabled') ? self::SQUARE : []);
    }

    /** Labels for every provider, including ones switched off, so existing terminals still show their name. */
    public static function labels(): array
    {
        return self::PROVIDERS + self::DOJO + self::STRIPE + self::SQUARE;
    }

    private function square(array $s)
    {
        return Http::withToken((string) $s['api_key'])->acceptJson()->asJson()->timeout(20)->withHeaders(['Square-Version' => config('ra_square.version')])
            ->baseUrl(!empty($s['sandbox']) ? config('ra_square.sandbox_api') : config('ra_square.api'));
    }

    private function squareOn(): void
    {
        if (!config('ra_square.terminal_enabled')) throw ValidationException::withMessages(['terminal' => 'Square Terminal is switched off.']);
    }

    /** Square Terminals paired to the shop's account (also proves the token works). */
    public function squareDevices(object $terminal): array
    {
        $this->squareOn();
        $response = $this->square($this->settings($terminal))->get('/v2/devices/codes', ['product_type' => 'TERMINAL_API', 'status' => 'PAIRED']);
        if (!$response->successful()) throw ValidationException::withMessages(['terminal' => 'Square did not accept this access token (HTTP '.$response->status().').']);
        DB::table('ra_card_terminals')->where('id', $terminal->id)->update(['last_checked_at' => now()]);
        return array_map(fn ($d) => ['id' => $d['device_id'] ?? '', 'name' => $d['name'] ?? '', 'status' => $d['status'] ?? '', 'model' => 'Square Terminal'],
            $response->json('device_codes') ?? []);
    }

    /** Settle a Square checkout from Square's own payment record. */
    public function refreshSquare(object $terminal, object $payment): string
    {
        if (!$payment->provider_reference || !config('ra_square.terminal_enabled')) return $payment->status;
        $s = $this->settings($terminal);
        $response = $this->square($s)->get('/v2/terminals/checkouts/'.rawurlencode($payment->provider_reference));
        if (!$response->successful()) return $payment->status;
        $status = (string) $response->json('checkout.status');
        $new = 'pending';
        $reason = null;
        $paymentId = $response->json('checkout.payment_ids.0');
        if ($status === 'COMPLETED' && $paymentId) {
            $pay = $this->square($s)->get('/v2/payments/'.rawurlencode($paymentId));
            if (!$pay->successful()) return $payment->status;
            $ok = $pay->json('payment.status') === 'COMPLETED' && (int) $pay->json('payment.total_money.amount') === (int) $payment->amount_pence
                && $pay->json('payment.total_money.currency') === 'GBP';
            $new = $ok ? 'successful' : 'failed';
            if (!$ok) $reason = 'Amount, currency or payment status did not match. Check the Square dashboard.';
        } elseif ($status === 'CANCELED') {
            $new = 'failed';
            $reason = 'Card payment cancelled'.($response->json('checkout.cancel_reason') ? ' ('.strtolower((string) $response->json('checkout.cancel_reason')).')' : '').'.';
        }
        if ($new !== 'pending') {
            DB::table('ra_terminal_payments')->where('id', $payment->id)->where('status', 'pending')->update(['status' => $new, 'failure_reason' => $reason,
                'provider_payload' => json_encode(['status' => $status, 'payment_id' => $paymentId]), 'updated_at' => now()]);
        }
        return $new;
    }

    private function stripe(array $s)
    {
        return Http::withToken((string) $s['api_key'])->acceptJson()->asForm()->timeout(20)->baseUrl(config('ra_stripe_terminal.api', 'https://api.stripe.com'));
    }

    private function stripeOn(): void
    {
        if (!config('ra_stripe_terminal.enabled')) throw ValidationException::withMessages(['terminal' => 'Stripe Terminal is switched off.']);
    }

    /** Stripe readers on the shop's account (also proves the key works). */
    public function stripeReaders(object $terminal): array
    {
        $this->stripeOn();
        $response = $this->stripe($this->settings($terminal))->get('/v1/terminal/readers', ['limit' => 100]);
        if (!$response->successful()) throw ValidationException::withMessages(['terminal' => 'Stripe did not accept this key (HTTP '.$response->status().').']);
        DB::table('ra_card_terminals')->where('id', $terminal->id)->update(['last_checked_at' => now()]);
        return array_map(fn ($r) => ['id' => $r['id'] ?? '', 'name' => $r['label'] ?? '', 'status' => $r['status'] ?? '', 'model' => $r['device_type'] ?? ''],
            $response->json('data') ?? []);
    }

    /** Ask Stripe for the payment intent (and the reader's action) and settle the payment from what Stripe says. */
    public function refreshStripe(object $terminal, object $payment): string
    {
        if (!$payment->provider_reference || !config('ra_stripe_terminal.enabled')) return $payment->status;
        $s = $this->settings($terminal);
        $response = $this->stripe($s)->get('/v1/payment_intents/'.rawurlencode($payment->provider_reference));
        if (!$response->successful()) return $payment->status;
        $status = (string) $response->json('status');
        $reason = null;
        $new = 'pending';
        if ($status === 'succeeded') {
            $ok = (int) $response->json('amount_received') === (int) $payment->amount_pence && strtolower((string) $response->json('currency')) === 'gbp';
            $new = $ok ? 'successful' : 'failed';
            if (!$ok) $reason = 'Amount or currency did not match.';
        } elseif ($status === 'canceled') {
            $new = 'failed'; $reason = 'Card payment cancelled.';
        } elseif ($status === 'requires_capture') {
            $new = 'failed'; $reason = 'Authorised but not taken. Check the Stripe dashboard before trying again.';
        } elseif ($response->json('last_payment_error')) {
            $new = 'failed'; $reason = 'Card declined: '.mb_substr((string) $response->json('last_payment_error.message'), 0, 150);
        } elseif (!empty($s['terminal_id']) && !$this->onPhone($payment)) {
            $reader = $this->stripe($s)->get('/v1/terminal/readers/'.rawurlencode($s['terminal_id']));
            if ($reader->successful() && $reader->json('action.status') === 'failed'
                && $reader->json('action.process_payment_intent.payment_intent') === $payment->provider_reference) {
                $new = 'failed'; $reason = 'The reader reported: '.mb_substr((string) $reader->json('action.failure_message'), 0, 150);
            }
        }
        if ($new !== 'pending') {
            DB::table('ra_terminal_payments')->where('id', $payment->id)->where('status', 'pending')->update(['status' => $new, 'failure_reason' => $reason,
                'provider_payload' => json_encode(['status' => $status, 'amount_received' => $response->json('amount_received'), 'charge' => $response->json('latest_charge')]
                    + ($this->onPhone($payment) ? ['via' => 'phone'] : [])),
                'updated_at' => now()]);
        }
        return $new;
    }

    private function dojo(): DojoClient
    {
        if (app()->bound(DojoClient::class)) return app(DojoClient::class);
        return config('ra_dojo.simulate') ? app(SimulatedDojoClient::class) : app(HttpDojoClient::class);
    }

    private function dojoOn(): void
    {
        if (!config('ra_dojo.enabled')) throw ValidationException::withMessages(['terminal' => 'Dojo terminals are switched off.']);
    }

    public function terminals(int $shop, bool $activeOnly = false)
    {
        return DB::table('ra_card_terminals')->where('ra_shop_id', $shop)->when($activeOnly, fn ($q) => $q->where('active', 1))
            ->orderBy('name')->get();
    }

    public function terminal(int $shop, int $id): object
    {
        $t = DB::table('ra_card_terminals')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($t, 404);
        return $t;
    }

    public function settings(object $terminal): array
    {
        return json_decode(Crypt::decryptString($terminal->encrypted_settings), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Public view of settings with secrets masked. */
    public function maskedSettings(object $terminal): array
    {
        $s = $this->settings($terminal);
        foreach (['api_key', 'affiliate_key', 'license_key'] as $secret) {
            if (!empty($s[$secret])) $s[$secret] = '••••'.substr($s[$secret], -4);
        }
        return $s;
    }

    public function save(int $shop, int $actor, array $input, ?int $id = null): int
    {
        $provider = $input['provider'] ?? '';
        if (!isset(self::providers()[$provider])) throw ValidationException::withMessages(['provider' => 'Choose a card terminal provider.']);
        $existingRow = $id ? $this->terminal($shop, $id) : null;
        if ($existingRow && $existingRow->provider !== $provider) throw ValidationException::withMessages(['provider' => 'A terminal cannot change provider. Add a new one instead.']);
        $existing = $existingRow ? $this->settings($existingRow) : [];
        $fields = match ($provider) {
            'sumup' => ['api_key', 'merchant_code', 'affiliate_key', 'app_id', 'reader_id', 'sandbox'],
            'dojo', 'square' => ['api_key', 'terminal_id', 'sandbox'],
            'stripe' => ['api_key', 'terminal_id', 'location_id', 'sandbox'],
            default => ['paypoint_ref', 'pos_id', 'pos_reference', 'license_key', 'publisher_id', 'sandbox'],
        };
        $settings = [];
        foreach ($fields as $f) {
            $value = $input[$f] ?? null;
            $settings[$f] = is_string($value) && trim($value) !== '' ? trim($value) : ($existing[$f] ?? null);
        }
        $settings['sandbox'] = !empty($input['sandbox']);
        if ($provider === 'sumup' && (!$settings['api_key'] || !$settings['merchant_code'])) {
            throw ValidationException::withMessages(['api_key' => 'Enter the SumUp API key and merchant code.']);
        }
        if ($provider === 'dojo' && (!$settings['api_key'] || !$settings['terminal_id'] || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $settings['terminal_id']))) {
            throw ValidationException::withMessages(['api_key' => 'Enter the Dojo API key and the terminal ID (use Test connection to list your terminals).']);
        }
        if ($provider === 'stripe') {
            if (!$settings['api_key'] || !preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,}$/', $settings['api_key'])) {
                throw ValidationException::withMessages(['api_key' => 'Enter a Stripe secret key or restricted key (starts sk_ or rk_).']);
            }
            if ($settings['terminal_id'] && !preg_match('/^tmr_[A-Za-z0-9]{6,60}$/', $settings['terminal_id'])) {
                throw ValidationException::withMessages(['terminal_id' => 'The Stripe reader ID starts with tmr_ (use Test connection to list your readers).']);
            }
            if ($settings['location_id'] && !preg_match('/^tml_[A-Za-z0-9]{6,60}$/', $settings['location_id'])) {
                throw ValidationException::withMessages(['location_id' => 'The Stripe location ID starts with tml_ (Stripe dashboard, Terminal, Locations).']);
            }
            $settings['sandbox'] = str_contains($settings['api_key'], '_test_');
        }
        if ($provider === 'square') {
            if (!$settings['api_key'] || !preg_match('/^[A-Za-z0-9_-]{20,200}$/', $settings['api_key'])) {
                throw ValidationException::withMessages(['api_key' => 'Enter the Square access token from your Square developer dashboard.']);
            }
            if ($settings['terminal_id'] && !preg_match('/^[A-Za-z0-9:_-]{4,64}$/', $settings['terminal_id'])) {
                throw ValidationException::withMessages(['terminal_id' => 'Use Test connection to pick the Square Terminal device ID.']);
            }
        }
        if ($provider === 'worldpay' && (!$settings['paypoint_ref'] || !preg_match('/^[A-Za-z0-9_-]{1,20}$/', $settings['paypoint_ref']))) {
            throw ValidationException::withMessages(['paypoint_ref' => 'Enter the Worldpay paypoint reference (up to 20 letters, numbers, - or _).']);
        }
        if ($provider === 'worldpay') $settings['publisher_id'] ??= 'repair-access-'.$shop;
        $row = ['ra_shop_id' => $shop, 'ra_branch_id' => $input['ra_branch_id'] ?? null, 'provider' => $provider,
            'name' => mb_substr(trim((string) ($input['name'] ?? '')) ?: self::providers()[$provider], 0, 80),
            'encrypted_settings' => Crypt::encryptString(json_encode($settings, JSON_THROW_ON_ERROR)),
            'active' => !array_key_exists('active', $input) || !empty($input['active']), 'updated_at' => now()];
        if ($id) {
            DB::table('ra_card_terminals')->where('ra_shop_id', $shop)->where('id', $id)->update($row);
        } else {
            $id = DB::table('ra_card_terminals')->insertGetId($row + ['webhook_token' => Str::random(48), 'created_at' => now()]);
        }
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'terminal.saved',
            'details' => json_encode(['terminal_id' => $id, 'provider' => $provider]), 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    private function sumup(array $s)
    {
        return Http::withToken($s['api_key'])->acceptJson()->timeout(20)->baseUrl(self::SUMUP_API);
    }

    /** SumUp readers paired to the merchant account (also proves the key works). */
    public function sumupReaders(object $terminal): array
    {
        $s = $this->settings($terminal);
        $response = $this->sumup($s)->get('/v0.1/merchants/'.rawurlencode($s['merchant_code']).'/readers');
        if (!$response->successful()) throw ValidationException::withMessages(['terminal' => 'SumUp did not accept these details (HTTP '.$response->status().').']);
        DB::table('ra_card_terminals')->where('id', $terminal->id)->update(['last_checked_at' => now()]);
        return array_map(fn ($r) => ['id' => $r['id'] ?? '', 'name' => $r['name'] ?? '', 'status' => $r['status'] ?? '',
            'model' => $r['device']['model'] ?? ''], $response->json('items') ?? []);
    }

    /** Pair a Solo reader using the code it displays. */
    public function sumupPair(int $shop, object $terminal, string $code, string $name): string
    {
        $s = $this->settings($terminal);
        if (!preg_match('/^[A-Za-z0-9]{6,12}$/', $code)) throw ValidationException::withMessages(['pairing_code' => 'Enter the pairing code shown on the reader.']);
        $response = $this->sumup($s)->post('/v0.1/merchants/'.rawurlencode($s['merchant_code']).'/readers', ['pairing_code' => strtoupper($code), 'name' => mb_substr($name ?: 'Till', 0, 64)]);
        if (!$response->successful() || !$response->json('id')) throw ValidationException::withMessages(['pairing_code' => 'SumUp could not pair the reader (HTTP '.$response->status().').']);
        $s['reader_id'] = $response->json('id');
        DB::table('ra_card_terminals')->where('id', $terminal->id)->where('ra_shop_id', $shop)
            ->update(['encrypted_settings' => Crypt::encryptString(json_encode($s, JSON_THROW_ON_ERROR)), 'updated_at' => now()]);
        return $s['reader_id'];
    }

    /** Dojo terminals on the account (also proves the key works). */
    public function dojoTerminals(object $terminal): array
    {
        $this->dojoOn();
        $list = $this->dojo()->terminals($this->settings($terminal));
        DB::table('ra_card_terminals')->where('id', $terminal->id)->update(['last_checked_at' => now()]);
        return array_map(fn ($t) => ['id' => $t['id'], 'name' => $t['name'], 'status' => $t['status'], 'model' => 'Dojo'], $list);
    }

    /** Start a card payment on a terminal. SumUp: sends the amount to the reader. Worldpay: returns what the till needs. */
    public function start(int $shop, int $branch, int $actor, int $terminalId, int $amount): array
    {
        if ($amount < 1 || $amount > 99999999) throw ValidationException::withMessages(['amount' => 'Enter an amount to charge.']);
        $terminal = $this->terminal($shop, $terminalId);
        abort_unless($terminal->active, 422, 'This terminal is switched off.');
        abort_unless($terminal->ra_branch_id === null || (int) $terminal->ra_branch_id === $branch, 422, 'This terminal belongs to another branch.');
        $reference = 'RA'.$shop.'T'.strtoupper(Str::random(16));
        $id = DB::table('ra_terminal_payments')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_card_terminal_id' => $terminal->id,
            'amount_pence' => $amount, 'reference' => $reference, 'status' => 'pending', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        $s = $this->settings($terminal);
        if ($terminal->provider === 'dojo') {
            if (!config('ra_dojo.enabled')) $this->fail($id, 'Dojo terminals are switched off.');
            try {
                $intent = $this->dojo()->createIntent($s, $amount, $reference);
                DB::table('ra_terminal_payments')->where('id', $id)->update(['provider_payload' => json_encode(['payment_intent_id' => $intent]), 'updated_at' => now()]);
                $session = $this->dojo()->createSession($s, $intent);
            } catch (ValidationException $e) {
                $this->fail($id, $e->validator->errors()->first() ?: 'Dojo did not accept the payment.');
            } catch (\Illuminate\Http\Client\ConnectionException) {
                $this->fail($id, 'Could not reach Dojo. Check the internet connection and try again.');
            }
            DB::table('ra_terminal_payments')->where('id', $id)->update(['provider_reference' => $session, 'updated_at' => now()]);
            return ['id' => $id, 'provider' => 'dojo', 'status' => 'pending'];
        }
        if ($terminal->provider === 'stripe') {
            if (!config('ra_stripe_terminal.enabled')) $this->fail($id, 'Stripe Terminal is switched off.');
            if (empty($s['terminal_id'])) $this->fail($id, 'No Stripe reader is chosen for this terminal.');
            try {
                $intent = $this->stripe($s)->withHeaders(['Idempotency-Key' => $reference])->post('/v1/payment_intents', ['amount' => $amount, 'currency' => 'gbp',
                    'payment_method_types' => ['card_present'], 'capture_method' => 'automatic', 'description' => 'Repair Access sale '.$reference,
                    'metadata' => ['ra_reference' => $reference]]);
                if (!$intent->successful() || !$intent->json('id')) $this->fail($id, 'Stripe did not accept the payment (HTTP '.$intent->status().').');
                DB::table('ra_terminal_payments')->where('id', $id)->update(['provider_reference' => $intent->json('id'), 'updated_at' => now()]);
                $process = $this->stripe($s)->post('/v1/terminal/readers/'.rawurlencode($s['terminal_id']).'/process_payment_intent', ['payment_intent' => $intent->json('id')]);
                if (!$process->successful()) {
                    $this->stripe($s)->post('/v1/payment_intents/'.rawurlencode($intent->json('id')).'/cancel');
                    $this->fail($id, 'The reader did not accept the payment (HTTP '.$process->status().'). Check it is switched on and online.');
                }
            } catch (\Illuminate\Http\Client\ConnectionException) {
                $this->fail($id, 'Could not reach Stripe. Check the internet connection and try again.');
            }
            return ['id' => $id, 'provider' => 'stripe', 'status' => 'pending'];
        }
        if ($terminal->provider === 'square') {
            if (!config('ra_square.terminal_enabled')) $this->fail($id, 'Square Terminal is switched off.');
            if (empty($s['terminal_id'])) $this->fail($id, 'No Square Terminal is chosen for this terminal.');
            try {
                $res = $this->square($s)->post('/v2/terminals/checkouts', ['idempotency_key' => $reference, 'checkout' => [
                    'amount_money' => ['amount' => $amount, 'currency' => 'GBP'], 'reference_id' => $reference, 'note' => 'Repair Access sale',
                    'device_options' => ['device_id' => $s['terminal_id']]]]);
                if (!$res->successful() || !$res->json('checkout.id')) $this->fail($id, 'Square did not accept the payment (HTTP '.$res->status().'). Check the Terminal is on and paired.');
                DB::table('ra_terminal_payments')->where('id', $id)->update(['provider_reference' => $res->json('checkout.id'), 'updated_at' => now()]);
            } catch (\Illuminate\Http\Client\ConnectionException) {
                $this->fail($id, 'Could not reach Square. Check the internet connection and try again.');
            }
            return ['id' => $id, 'provider' => 'square', 'status' => 'pending'];
        }
        if ($terminal->provider === 'sumup') {
            if (empty($s['reader_id'])) $this->fail($id, 'No Solo reader is paired to this terminal.');
            $body = ['total_amount' => ['currency' => 'GBP', 'minor_unit' => 2, 'value' => $amount], 'description' => 'Repair Access sale '.$reference,
                'return_url' => route('ra.terminals.sumup.webhook', $terminal->webhook_token)];
            if (!empty($s['affiliate_key'])) $body['affiliate'] = array_filter(['app_id' => $s['app_id'] ?? null, 'key' => $s['affiliate_key'], 'foreign_transaction_id' => $reference]);
            $response = $this->sumup($s)->post('/v0.1/merchants/'.rawurlencode($s['merchant_code']).'/readers/'.rawurlencode($s['reader_id']).'/checkout', $body);
            if (!$response->successful()) $this->fail($id, 'The reader did not accept the payment (HTTP '.$response->status().'). Check it is switched on and online.');
            $clientId = $response->json('data.client_transaction_id') ?? $response->json('client_transaction_id');
            DB::table('ra_terminal_payments')->where('id', $id)->update(['provider_reference' => $clientId, 'updated_at' => now()]);
            return ['id' => $id, 'provider' => 'sumup', 'status' => 'pending'];
        }
        return ['id' => $id, 'provider' => 'worldpay', 'status' => 'pending', 'reference' => $reference, 'worldpay' => [
            'url' => ($s['sandbox'] ? 'wss://ws.muat.worldpaypp.com:443' : 'wss://ipscloud.worldpay.com:443').'/ipc-app/payment/'.rawurlencode($s['paypoint_ref']),
            'licenseKey' => $s['license_key'] ?? null, 'publisherId' => $s['publisher_id'], 'amount' => $amount]];
    }

    private function fail(int $paymentId, string $reason): never
    {
        DB::table('ra_terminal_payments')->where('id', $paymentId)->update(['status' => 'failed', 'failure_reason' => $reason, 'updated_at' => now()]);
        throw ValidationException::withMessages(['terminal' => $reason]);
    }

    public function payment(int $shop, int $id): object
    {
        $p = DB::table('ra_terminal_payments')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($p, 404);
        return $p;
    }

    /** SumUp webhook: never trust the body alone; re-check the transaction with SumUp. */
    public function sumupWebhook(string $token, array $body): void
    {
        $terminal = DB::table('ra_card_terminals')->where('webhook_token', $token)->where('provider', 'sumup')->first();
        if (!$terminal) return;
        $clientId = $body['payload']['client_transaction_id'] ?? null;
        if (!is_string($clientId) || $clientId === '') return;
        $payment = DB::table('ra_terminal_payments')->where('ra_card_terminal_id', $terminal->id)->where('provider_reference', $clientId)->first();
        if (!$payment || $payment->status !== 'pending') return;
        $this->refreshSumup($terminal, $payment);
    }

    /** Ask SumUp for the transaction's real status. */
    public function refreshSumup(object $terminal, object $payment): string
    {
        if (!$payment->provider_reference) return $payment->status;
        $s = $this->settings($terminal);
        $response = $this->sumup($s)->get('/v2.1/merchants/'.rawurlencode($s['merchant_code']).'/transactions', ['client_transaction_id' => $payment->provider_reference]);
        if (!$response->successful()) return $payment->status;
        $status = strtoupper((string) $response->json('status'));
        $amount = (int) round(((float) $response->json('amount')) * 100);
        $currency = strtoupper((string) $response->json('currency'));
        $new = match ($status) {
            'SUCCESSFUL' => ($amount === (int) $payment->amount_pence && $currency === 'GBP') ? 'successful' : 'failed',
            'FAILED', 'CANCELLED' => 'failed',
            default => 'pending',
        };
        if ($new !== 'pending') {
            DB::table('ra_terminal_payments')->where('id', $payment->id)->where('status', 'pending')->update(['status' => $new,
                'failure_reason' => $new === 'failed' ? ($status === 'SUCCESSFUL' ? 'Amount or currency did not match.' : 'Card payment '.strtolower($status).'.') : null,
                'provider_payload' => json_encode(['status' => $status, 'transaction_code' => $response->json('transaction_code'), 'amount' => $response->json('amount')]),
                'updated_at' => now()]);
        }
        return $new;
    }

    /** Current status, re-checking SumUp while it is still pending. */
    public function status(int $shop, int $id): array
    {
        $p = $this->payment($shop, $id);
        $action = null;
        if ($p->status === 'pending') {
            $terminal = $this->terminal($shop, (int) $p->ra_card_terminal_id);
            if ($terminal->provider === 'sumup' && $p->created_at < now()->subSeconds(5)->toDateTimeString()) {
                $this->refreshSumup($terminal, $p);
                $p = $this->payment($shop, $id);
            } elseif ($terminal->provider === 'stripe') {
                $this->refreshStripe($terminal, $p);
                $p = $this->payment($shop, $id);
            } elseif ($terminal->provider === 'square') {
                $this->refreshSquare($terminal, $p);
                $p = $this->payment($shop, $id);
            } elseif ($terminal->provider === 'dojo') {
                $action = $this->refreshDojo($terminal, $p) === 'SignatureVerificationRequired' ? 'signature' : null;
                $p = $this->payment($shop, $id);
            }
        }
        return ['id' => (int) $p->id, 'status' => $p->status, 'amount' => (int) $p->amount_pence, 'reason' => $p->failure_reason] + ($action ? ['action' => $action] : []);
    }

    private function dojoIntentId(object $payment): ?string
    {
        $id = json_decode((string) $payment->provider_payload, true)['payment_intent_id'] ?? null;
        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * Ask Dojo where the payment stands and record a final result. Returns Dojo's session status (null if unreachable).
     * A payment counts as approved only when Dojo's payment intent shows it captured for the same amount in GBP.
     */
    public function refreshDojo(object $terminal, object $payment): ?string
    {
        if (!config('ra_dojo.enabled') || $payment->status !== 'pending' || !$payment->provider_reference) return null;
        $s = $this->settings($terminal);
        try {
            $session = $this->dojo()->sessionStatus($s, $payment->provider_reference);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return null;
        }
        $intentId = $this->dojoIntentId($payment);
        $record = function (string $status, ?string $reason, array $extra = []) use ($payment, $session, $intentId) {
            DB::table('ra_terminal_payments')->where('id', $payment->id)->where('status', 'pending')->update(['status' => $status,
                'failure_reason' => $reason, 'provider_payload' => json_encode(['payment_intent_id' => $intentId, 'session_status' => $session] + $extra),
                'updated_at' => now()]);
        };
        if (in_array($session, ['Captured', 'SignatureVerificationAccepted'], true) && $intentId) {
            try {
                $intent = $this->dojo()->intent($s, $intentId);
            } catch (\Illuminate\Http\Client\ConnectionException) {
                return $session;
            }
            if (!$intent || $intent['status'] !== 'Captured') return $session;
            $ok = (int) $intent['amount'] === (int) $payment->amount_pence && $intent['currency'] === 'GBP';
            $record($ok ? 'successful' : 'failed', $ok ? null : 'Amount or currency did not match.', ['intent_status' => $intent['status']]);
        } elseif ($session === 'Canceled') {
            $record('cancelled', 'Cancelled.');
        } elseif ($session !== null && isset(self::DOJO_FINAL_FAIL[$session])) {
            $record('failed', self::DOJO_FINAL_FAIL[$session]);
        }
        return $session;
    }

    /** Dojo: the till has checked the customer's signature against the card. */
    public function dojoSignature(int $shop, int $actor, int $id, bool $accepted): array
    {
        $this->dojoOn();
        $p = $this->payment($shop, $id);
        $terminal = $this->terminal($shop, (int) $p->ra_card_terminal_id);
        abort_unless($terminal->provider === 'dojo', 422);
        if ($p->status === 'pending') {
            if (!$this->dojo()->signature($this->settings($terminal), (string) $p->provider_reference, $accepted)) {
                throw ValidationException::withMessages(['terminal' => 'Dojo is not waiting for a signature check on this payment.']);
            }
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'terminal.signature_checked',
                'details' => json_encode(['terminal_payment_id' => $id, 'accepted' => $accepted]), 'created_at' => now(), 'updated_at' => now()]);
        }
        return $this->status($shop, $id);
    }

    /** Dojo webhook (payment_intent.status_updated): never trust the body; re-check with Dojo. */
    public function dojoWebhook(string $token, array $body): void
    {
        if (!config('ra_dojo.enabled')) return;
        $terminal = DB::table('ra_card_terminals')->where('webhook_token', $token)->where('provider', 'dojo')->first();
        if (!$terminal) return;
        $intent = $body['data']['paymentIntentId'] ?? null;
        if (!is_string($intent) || !preg_match('/^[A-Za-z0-9_-]{1,100}$/', $intent)) return;
        $payment = DB::table('ra_terminal_payments')->where('ra_card_terminal_id', $terminal->id)->where('status', 'pending')
            ->where('provider_payload', 'like', '%"payment_intent_id":"'.$intent.'"%')->first();
        if ($payment) $this->refreshDojo($terminal, $payment);
    }

    /** Worldpay: the till reports the result it received from Worldpay. */
    public function worldpayResult(int $shop, int $id, array $result): array
    {
        return DB::transaction(function () use ($shop, $id, $result) {
            $p = DB::table('ra_terminal_payments')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first();
            abort_unless($p, 404);
            $terminal = $this->terminal($shop, (int) $p->ra_card_terminal_id);
            abort_unless($terminal->provider === 'worldpay', 422);
            if ($p->status !== 'pending') return ['id' => $id, 'status' => $p->status];
            $payment = collect($result['payments'] ?? [])->firstWhere('merchantTransactionReference', $p->reference);
            $ok = $payment && ($payment['outcome'] ?? '') === 'succeeded' && (int) ($payment['value']['amount'] ?? -1) === (int) $p->amount_pence
                && strtoupper((string) ($payment['value']['currencyCode'] ?? 'GBP')) === 'GBP';
            DB::table('ra_terminal_payments')->where('id', $id)->update(['status' => $ok ? 'successful' : 'failed',
                'failure_reason' => $ok ? null : mb_substr((string) ($payment['result'] ?? 'Card payment not approved.'), 0, 255),
                'provider_reference' => $payment['gatewayTransactionReference'] ?? null,
                'provider_payload' => json_encode(['reported_by_till' => true, 'payment' => $payment]), 'updated_at' => now()]);
            return ['id' => $id, 'status' => $ok ? 'successful' : 'failed'];
        });
    }

    public function cancel(int $shop, int $id): void
    {
        $p = $this->payment($shop, $id);
        if ($p->status !== 'pending') return;
        $terminal = $this->terminal($shop, (int) $p->ra_card_terminal_id);
        if ($terminal->provider === 'dojo' && $p->provider_reference && config('ra_dojo.enabled')
            && !$this->dojo()->cancel($this->settings($terminal), $p->provider_reference)) {
            // Dojo refuses once the card is presented; the result is still coming, so keep waiting for it.
            $this->refreshDojo($terminal, $p);
            if ($this->payment($shop, $id)->status !== 'pending') return;
            throw ValidationException::withMessages(['terminal' => 'The card is already being read, so the payment cannot be cancelled now. Wait for the result.']);
        }
        if ($terminal->provider === 'stripe' && $p->provider_reference && config('ra_stripe_terminal.enabled')) {
            $s = $this->settings($terminal);
            if (!empty($s['terminal_id']) && !$this->onPhone($p)) $this->stripe($s)->post('/v1/terminal/readers/'.rawurlencode($s['terminal_id']).'/cancel_action');
            $c = $this->stripe($s)->post('/v1/payment_intents/'.rawurlencode($p->provider_reference).'/cancel');
            if (!$c->successful()) {
                // Already paid or being paid: settle it from Stripe instead of marking it cancelled.
                if ($this->refreshStripe($terminal, $p) !== 'pending') return;
                throw ValidationException::withMessages(['terminal' => 'The card is already being read, so the payment cannot be cancelled now. Wait for the result.']);
            }
        }
        if ($terminal->provider === 'square' && $p->provider_reference && config('ra_square.terminal_enabled')) {
            $c = $this->square($this->settings($terminal))->post('/v2/terminals/checkouts/'.rawurlencode($p->provider_reference).'/cancel');
            if (!$c->successful()) {
                if ($this->refreshSquare($terminal, $p) !== 'pending') return;
                throw ValidationException::withMessages(['terminal' => 'The card is already being read, so the payment cannot be cancelled now. Wait for the result.']);
            }
        }
        if ($terminal->provider === 'sumup') {
            $s = $this->settings($terminal);
            if (!empty($s['reader_id'])) {
                $this->sumup($s)->post('/v0.1/merchants/'.rawurlencode($s['merchant_code']).'/readers/'.rawurlencode($s['reader_id']).'/terminate');
            }
        }
        DB::table('ra_terminal_payments')->where('id', $id)->where('status', 'pending')->update(['status' => 'cancelled', 'failure_reason' => 'Cancelled at the till.', 'updated_at' => now()]);
    }

    /**
     * 19 Dec call: card readers and Tap to Pay in the phone app (Stripe Terminal SDK on the phone).
     * The phone connects to its own Bluetooth reader or uses Tap to Pay; the server only hands out a
     * short-lived connection token and creates the card-present payment on the shop's own Stripe account.
     * Whether the payment went through is always read back from Stripe here, never taken from the phone.
     */
    public static function phoneEnabled(): bool
    {
        return (bool) config('ra_mobile_staff.card_payments') && (bool) config('ra_stripe_terminal.enabled');
    }

    private function onPhone(object $payment): bool
    {
        return (json_decode((string) $payment->provider_payload, true)['via'] ?? null) === 'phone';
    }

    /** Stripe terminals this branch's phones may use. */
    public function phoneTerminals(int $shop, int $branch): array
    {
        if (!self::phoneEnabled()) return [];
        return $this->terminals($shop, true)->filter(fn ($t) => $t->provider === 'stripe' && ($t->ra_branch_id === null || (int) $t->ra_branch_id === $branch))
            ->map(function ($t) {
                $s = $this->settings($t);
                return ['id' => (int) $t->id, 'name' => $t->name, 'location_id' => $s['location_id'] ?? null, 'test_mode' => (bool) ($s['sandbox'] ?? false)];
            })->values()->all();
    }

    private function phoneTerminal(int $shop, int $branch, int $terminalId): object
    {
        abort_unless(self::phoneEnabled(), 404);
        $terminal = $this->terminal($shop, $terminalId);
        abort_unless($terminal->provider === 'stripe' && $terminal->active, 422, 'This terminal cannot be used from the phone.');
        abort_unless($terminal->ra_branch_id === null || (int) $terminal->ra_branch_id === $branch, 422, 'This terminal belongs to another branch.');
        return $terminal;
    }

    public function phoneConnectionToken(int $shop, int $branch, int $terminalId): array
    {
        $terminal = $this->phoneTerminal($shop, $branch, $terminalId);
        $s = $this->settings($terminal);
        if (empty($s['location_id'])) throw ValidationException::withMessages(['terminal' => 'Add the Stripe location ID (tml_…) to this terminal in Card terminals first.']);
        try {
            $r = $this->stripe($s)->post('/v1/terminal/connection_tokens', ['location' => $s['location_id']]);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw ValidationException::withMessages(['terminal' => 'Could not reach Stripe. Check the internet connection and try again.']);
        }
        if (!$r->successful() || !is_string($r->json('secret'))) throw ValidationException::withMessages(['terminal' => 'Stripe did not accept this key (HTTP '.$r->status().').']);
        return ['secret' => $r->json('secret'), 'location_id' => $s['location_id']];
    }

    public function phoneStart(int $shop, int $branch, int $actor, int $terminalId, int $amount): array
    {
        if ($amount < 1 || $amount > 99999999) throw ValidationException::withMessages(['amount' => 'Enter an amount to charge.']);
        $terminal = $this->phoneTerminal($shop, $branch, $terminalId);
        $s = $this->settings($terminal);
        $reference = 'RA'.$shop.'P'.strtoupper(Str::random(16));
        $id = DB::table('ra_terminal_payments')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_card_terminal_id' => $terminal->id,
            'amount_pence' => $amount, 'reference' => $reference, 'status' => 'pending', 'created_by' => $actor,
            'provider_payload' => json_encode(['via' => 'phone']), 'created_at' => now(), 'updated_at' => now()]);
        try {
            $intent = $this->stripe($s)->withHeaders(['Idempotency-Key' => $reference])->post('/v1/payment_intents', ['amount' => $amount, 'currency' => 'gbp',
                'payment_method_types' => ['card_present'], 'capture_method' => 'automatic', 'description' => 'Repair Access phone sale '.$reference,
                'metadata' => ['ra_reference' => $reference, 'ra_via' => 'phone']]);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            $this->fail($id, 'Could not reach Stripe. Check the internet connection and try again.');
        }
        if (!$intent->successful() || !$intent->json('id') || !is_string($intent->json('client_secret'))) $this->fail($id, 'Stripe did not accept the payment (HTTP '.$intent->status().').');
        DB::table('ra_terminal_payments')->where('id', $id)->update(['provider_reference' => $intent->json('id'), 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'terminal.phone_payment_started',
            'details' => json_encode(['payment_id' => $id, 'terminal_id' => (int) $terminal->id, 'amount' => $amount]), 'created_at' => now(), 'updated_at' => now()]);
        return ['id' => $id, 'client_secret' => $intent->json('client_secret'), 'amount' => $amount];
    }

    /** A phone payment belonging to this branch (404 otherwise, so other branches' payments are not revealed). */
    public function phonePayment(int $shop, int $branch, int $id): object
    {
        abort_unless(self::phoneEnabled(), 404);
        $p = $this->payment($shop, $id);
        abort_unless((int) $p->ra_branch_id === $branch && $this->onPhone($p), 404);
        return $p;
    }

    /** Called inside the sale transaction: the approved terminal payment must exactly match the sale. */
    public function attachToSale(int $shop, int $branch, int $paymentId, int $saleId, int $total, string $method, bool $split): void
    {
        $p = DB::table('ra_terminal_payments')->where('ra_shop_id', $shop)->where('id', $paymentId)->lockForUpdate()->first();
        if (!$p || $p->status !== 'successful' || $p->ra_sale_id !== null || (int) $p->ra_branch_id !== $branch) {
            throw ValidationException::withMessages(['terminal_payment_id' => 'The card terminal payment is not approved or was already used.']);
        }
        if ($split || $method !== 'card_recorded' || (int) $p->amount_pence !== $total) {
            throw ValidationException::withMessages(['terminal_payment_id' => 'The card terminal payment must be the full card payment for this sale.']);
        }
        DB::table('ra_terminal_payments')->where('id', $p->id)->update(['ra_sale_id' => $saleId, 'updated_at' => now()]);
    }
}
