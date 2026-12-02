<?php

namespace App\Http\Controllers;

use App\Services\RaRetailStripeCheckout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    /** Public redirects disclose no customer/cart/provider details and never post. */
    public function returned(Request $request, int $shop, string $mode, string $token)
    {
        $attempt = DB::table('ra_stripe_payment_attempts')->where('ra_shop_id', $shop)->where('mode', $mode)
            ->where('checkout_token', strtolower($token))->first(['status', 'ra_sale_id']);
        abort_unless($attempt, 404);
        $completed = $attempt->status === 'completed' && $attempt->ra_sale_id;
        $expired = $attempt->status === 'expired_verified';
        return response()->view('ra.operations.online_payment_return', compact('completed', 'expired', 'mode'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
