<?php

namespace App\Http\Controllers;

use App\Models\RaShop;
use App\Services\RaOwnerMerchant;
use App\Services\RaStripePaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RaStripeSettingsController extends Controller
{
    private function owner(Request $request): int
    {
        $user = $request->user();

        abort_unless(
            $user &&
            $user->ra_role === 'owner' &&
            $user->ra_status === 'active' &&
            $user->ra_shop_id &&
            !$user->trashed(),
            403
        );

        abort_unless(
            RaShop::whereKey($user->ra_shop_id)
                ->where('status', 'approved')->exists(),
            403
        );

        return (int) $user->ra_shop_id;
    }

    public function edit(Request $request)
    {
        $shop = $this->owner($request);
        $service = app(RaStripePaymentService::class);
        $readiness = collect(['test', 'live'])->mapWithKeys(fn ($mode) => [$mode => $service->localReadiness($shop, $mode)]);

        $ownerReview = RaOwnerMerchant::available($shop);
        $confirmed = $ownerReview && RaOwnerMerchant::pin($shop) !== null;
        $merchant = $request->session()->get('stripe.review.'.$shop.'.'.$request->user()->id);
        return response()->view('ra.operations.stripe_settings', compact('readiness','ownerReview','confirmed','merchant'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function testweb(Request $request)
    {
        $shop = $this->owner($request);
        abort_unless(RaOwnerMerchant::available($shop),403);
        $actor = (int)$request->user()->id;
        $key = 'stripe.review.'.$shop.'.'.$actor;
        $prior = $request->session()->pull($key);
        $back = redirect()->route('ra.stripe.settings');
        try {
            [$display,$pin] = RaOwnerMerchant::inspect($shop,$request->input('step')==='review');
            $digest = hash_hmac('sha256',json_encode($pin,JSON_THROW_ON_ERROR),config('app.key'));
            if ($request->input('step') === 'review') {
                $request->session()->put($key,$display + ['digest'=>$digest,'nonce'=>bin2hex(random_bytes(24)),
                    'expires'=>now()->addMinutes(5)->timestamp]);
                return $back;
            }
            if ($request->input('step') !== 'confirm' || !$display['allowed'] || !$prior || !$prior['allowed']
                || $prior['expires'] <= now()->timestamp || !hash_equals($prior['digest'],$digest)
                || !hash_equals($prior['nonce'],(string)$request->input('nonce'))
                || !$request->boolean('ownership') || !hash_equals($pin['account'],trim((string)$request->input('account_id')))
                || !hash_equals($pin['pk_sha256'],hash('sha256',trim((string)$request->input('dashboard_pk'))))
                || !\Illuminate\Support\Facades\Hash::check((string)$request->input('current_password'),$request->user()->password)) {
                throw new \RuntimeException;
            }
            RaOwnerMerchant::confirm($shop,$actor,$pin);
            return $back->with('message','Testweb merchant confirmed. Payment switches are unchanged.');
        } catch (\Throwable) {
            return $back->withErrors(['merchant'=>'Merchant confirmation failed. Check your account and keys, then review again.']);
        }
    }

    public function save(Request $request)
    {
        $shop = $this->owner($request);

        $validator = Validator::make($request->all(), [
            'publishable_key' => 'required|string|max:255',
            'secret_key' => 'nullable|string|max:500', // blank keeps the saved secret for this mode
            'webhook_secret' => 'nullable|string|max:500',
        ]);
        // Never flash payment secrets back into a session after validation.
        if ($validator->fails()) return $this->inputError($request, $validator->errors()->toArray());
        $data = $validator->validated();

        $pk = trim($data['publishable_key']);
        $sk = trim((string) ($data['secret_key'] ?? ''));

        $service = app(RaStripePaymentService::class);
        $mode = $service->apiKeyMode($pk, 'pk');
        $keepSecret = $sk === '' && $mode !== null && DB::table('ra_stripe_settings')->where('ra_shop_id', $shop)->where('mode', $mode)->whereNotNull('secret_key_encrypted')->exists();
        $secretMode = $keepSecret ? $mode : $service->apiKeyMode($sk, 'sk');
        $errors = [];
        if ($mode === null) $errors['publishable_key'] = 'Enter a complete pk_test_ or pk_live_ publishable key without spaces or control characters.';
        if ($secretMode === null) $errors['secret_key'] = 'Enter a complete sk_test_ or sk_live_ secret key supported by this installation.';
        if ($mode !== null && $secretMode !== null && $mode !== $secretMode) {
            $errors['publishable_key'] = 'Both keys must belong to the same Stripe test or live mode.';
        }
        $webhook = trim((string) ($data['webhook_secret'] ?? ''));
        if ($webhook !== '' && !$service->signingSecretFormat($webhook)) {
            $errors['webhook_secret'] = 'Enter the complete webhook signing secret beginning whsec_, without spaces or control characters.';
        }
        if ($errors) return $this->inputError($request, $errors);
        $data['webhook_secret'] = $webhook;

        DB::transaction(function () use ($request, $shop, $mode, $pk, $sk, $data, $keepSecret) {
            $existing = DB::table('ra_stripe_settings')
                ->where('ra_shop_id', $shop)
                ->where('mode', $mode)
                ->lockForUpdate()->first();

            $values = [
                'publishable_key' => $pk,
                'enabled' => false,
                'updated_at' => now(),
            ];
            if (!$keepSecret) $values['secret_key_encrypted'] = Crypt::encryptString($sk);
            // Re-saving the same publishable key with a blank secret and no new webhook secret changes nothing,
            // so the current enabled state is kept.
            if ($keepSecret && $existing && $existing->publishable_key === $pk && empty($data['webhook_secret'])) $values['enabled'] = (bool) $existing->enabled;
            // Changing accounts/signing credentials underneath an unresolved
            // attempt would make its existing provider outcome unverifiable.
            $credentialsChange = !$keepSecret || !$existing || $existing->publishable_key !== $pk || !empty($data['webhook_secret']);
            abort_if($credentialsChange && DB::table('ra_stripe_payment_attempts')->where('ra_shop_id', $shop)->where('mode', $mode)
                ->whereNotNull('snapshot_sha256')->whereNotIn('status', ['completed', 'expired_verified'])->exists(),
                409, 'Reconcile the existing online payments before replacing payment credentials.');
            if ($credentialsChange && $mode === 'live' && $existing && (\App\Services\RaQuickModels::checkoutShop($shop)
                || (\App\Services\RaTestwebPaymentReview::candidate($shop)
                    && (isset(config('ra_postcode.reviewed_merchants',[])[$shop])
                        || (\Illuminate\Support\Facades\Schema::hasTable(RaOwnerMerchant::TABLE)
                            && DB::table(RaOwnerMerchant::TABLE)->where('ra_shop_id',$shop)->exists()))))) {
                abort_if(DB::table('ra_storefront_requests')->where('ra_shop_id',$shop)
                    ->where('status','awaiting_payment')->whereIn('kind',['buy','repair'])->exists(),
                    409,'Reconcile pending website payments before replacing live keys.');
                RaOwnerMerchant::invalidate($shop);
            }
            if (!empty($data['webhook_secret'])) {
                $values['webhook_secret_encrypted'] = Crypt::encryptString($data['webhook_secret']);
            }

            if (!$existing) {
                $values['created_at'] = now();
            }

            DB::table('ra_stripe_settings')->updateOrInsert(
                ['ra_shop_id' => $shop, 'mode' => $mode],
                $values
            );

            DB::table('ra_stripe_settings')
                ->where('ra_shop_id', $shop)
                ->where('mode', '!=', $mode)
                ->update(['enabled' => false, 'updated_at' => now()]);

            DB::table('ra_audit_logs')->insert([
                'actor_id' => $request->user()->id,
                'ra_shop_id' => $shop,
                'action' => 'stripe.settings_updated',
                'details' => json_encode([
                    'mode' => $mode,
                    'keys_updated' => true,
                    'payments_enabled' => false,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('ra.stripe.settings')
            ->with('message', 'Stripe '.$mode.' keys saved securely. Payments are not active yet.');
    }

    private function inputError(Request $request, array $errors)
    {
        return $request->expectsJson()
            ? response()->json(['message' => 'Review the payment configuration fields.', 'errors' => $errors], 422)
            : redirect()->back()->withErrors($errors);
    }

    public function enabled(Request $request)
    {
        $shop = $this->owner($request);
        $data = $request->validate(['mode' => 'required|in:test,live', 'enabled' => 'required|boolean']);
        $enabled = (bool) $data['enabled'];
        $review = $enabled && \App\Services\RaTestwebPaymentReview::ownerConfigScope($shop,$data['mode']);
        $pin = null; $before = null;
        if ($enabled) {
            $request->validate(['acceptance_confirmed' => 'required|accepted']);
            app(RaStripePaymentService::class)->assertMode($data['mode']);
            abort_unless(config('ra_stripe.checkout_enabled') && config('ra_financial.actions_enabled')
                && config('ra_stripe.mode') === $data['mode'], 409, 'The deployment payment gate is still off for this mode.');
            if ($review) {
                $pin = \App\Services\RaTestwebPaymentReview::savedPin($shop);
                $before = DB::table('ra_stripe_settings')->where('ra_shop_id',$shop)->where('mode',$data['mode'])->first();
                abort_unless($pin && $before,409,'Confirm the correct live merchant before enabling online checkout.');
                try { $account=app(RaStripePaymentService::class)->clientForShop($shop,$data['mode'])->accounts->retrieve(); }
                catch (\Throwable) { abort(409,'The confirmed live merchant could not be verified. Review the saved keys again.'); }
                abort_unless(\App\Services\RaTestwebPaymentReview::matchesReviewedAccount($pin,$account)
                    && (($account->capabilities->card_payments??null)==='active'||($account->capabilities->klarna_payments??null)==='active'),
                    409,'The live account does not match the confirmed merchant or active payment capability.');
            }
        }
        DB::transaction(function () use ($request, $shop, $data, $enabled, $review, $pin, $before) {
            $settings = DB::table('ra_stripe_settings')->where('ra_shop_id', $shop)->where('mode', $data['mode'])->lockForUpdate()->first();
            // The publishable and secret keys are required; the webhook signing secret is optional.
            abort_unless($settings && (!$enabled || ($settings->publishable_key && $settings->secret_key_encrypted)),
                409, 'Save the matching publishable key and secret key first.');
            if ($enabled) {
                if ($review) abort_unless($before->publishable_key===$settings->publishable_key
                    && $before->secret_key_encrypted===$settings->secret_key_encrypted
                    && $pin===\App\Services\RaTestwebPaymentReview::savedPin($shop),409,'The saved keys or merchant review changed. Review them again.');
                $readiness = app(RaStripePaymentService::class)->localReadiness($shop, $data['mode'], $settings);
                abort_unless($readiness['can_enable'], 409, implode(' ', $readiness['activation_blockers']));
            }
            DB::table('ra_stripe_settings')->where('id', $settings->id)->update(['enabled' => $enabled, 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $request->user()->id, 'ra_shop_id' => $shop,
                'action' => 'stripe.activation_changed', 'details' => json_encode(['mode' => $data['mode'], 'enabled' => $enabled]),
                'created_at' => now(), 'updated_at' => now()]);
        }, 3);
        return redirect()->route('ra.stripe.settings')->with('message', $enabled
            ? 'Online checkout is enabled for the approved mode. Provider acceptance remains your recorded operational responsibility.'
            : 'New online checkout is disabled. Existing payment attempts still need reconciliation.');
    }

    /** Owner sets how long new payment links stay open. Empty restores the default. Existing links are unchanged. */
    public function linkExpiry(Request $request)
    {
        $shop = $this->owner($request);
        $data = $request->validate(['payment_link_minutes' => 'nullable|integer|min:'.RaStripePaymentService::LINK_MIN_MINUTES
            .'|max:'.RaStripePaymentService::LINK_MAX_MINUTES]);
        $minutes = isset($data['payment_link_minutes']) ? (int) $data['payment_link_minutes'] : null;
        DB::transaction(function () use ($request, $shop, $minutes) {
            $old = DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->value('payment_link_minutes');
            DB::table('ra_shops')->where('id', $shop)->update(['payment_link_minutes' => $minutes, 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $request->user()->id, 'ra_shop_id' => $shop,
                'action' => 'stripe.link_expiry_changed', 'details' => json_encode(['from' => $old, 'to' => $minutes]),
                'created_at' => now(), 'updated_at' => now()]);
        }, 3);
        $effective = app(RaStripePaymentService::class)->linkMinutes($shop);
        return $request->expectsJson()
            ? response()->json(['payment_link_minutes' => $minutes, 'effective_minutes' => $effective])
            : redirect()->route('ra.stripe.settings')->with('message', 'New payment links will stay open for '.$effective.' minutes. Links already sent keep their time.');
    }
}
