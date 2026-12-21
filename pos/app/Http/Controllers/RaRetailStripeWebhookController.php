<?php

namespace App\Http\Controllers;

use App\Services\RaRetailStripeCheckout;
use App\Services\RaStripePaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class RaRetailStripeWebhookController extends Controller
{
    public function receive(Request $request, int $shop, string $mode, RaRetailStripeCheckout $checkout)
    {
        try {
            return response()->json($checkout->webhook($shop, $mode, $request->getContent(), (string) $request->header('Stripe-Signature')));
        } catch (ValidationException $e) {
            return response()->json(['received' => false, 'message' => 'The webhook could not be verified.'], 400);
        }
    }

    /**
     * Public return page. It discloses no customer/cart/provider details. When the payment is still
     * pending it asks Stripe directly (the same check as "Reconcile with Stripe" and the webhook), so a
     * shop that saved only its two API keys still records the sale once the customer is back. The
     * request itself never decides the outcome: only Stripe's own answer can post a sale, and the
     * existing locks keep it to exactly one sale if the webhook arrives at the same time.
     */
    public function returned(Request $request, int $shop, string $mode, string $token, RaRetailStripeCheckout $checkout)
    {
        $token = strtolower($token);
        $attempt = DB::table('ra_stripe_payment_attempts')->where('ra_shop_id', $shop)->where('mode', $mode)
            ->where('checkout_token', $token)->first(['id', 'status', 'ra_sale_id', 'stripe_checkout_session_id']);
        abort_unless($attempt, 404);
        if (!$attempt->ra_sale_id && $attempt->status === 'checkout_pending' && $attempt->stripe_checkout_session_id
            && $this->canAskStripe($shop, $mode)) {
            try { $checkout->reconcile((int) $attempt->id); }
            catch (ValidationException | HttpException $e) { /* Left pending; staff or the webhook can check again. */ }
            $attempt = DB::table('ra_stripe_payment_attempts')->where('id', $attempt->id)->first(['status', 'ra_sale_id']);
        }
        $completed = $attempt->status === 'completed' && $attempt->ra_sale_id;
        $expired = $attempt->status === 'expired_verified';
        return response()->view('ra.operations.online_payment_return', compact('completed', 'expired', 'mode'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /** Local checks only, so a mode or key problem never changes the attempt's state from a public page. */
    private function canAskStripe(int $shop, string $mode): bool
    {
        try {
            app(RaStripePaymentService::class)->clientForShop($shop, $mode);
            return true;
        } catch (ValidationException $e) {
            return false;
        }
    }
}
