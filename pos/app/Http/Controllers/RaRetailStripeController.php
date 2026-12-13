<?php

namespace App\Http\Controllers;

use App\Services\{RaRetailStripeCheckout, RaStripePaymentService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RaRetailStripeController extends RaOperationsController
{
    private function attempt(Request $request, int $id, array $roles): object
    {
        $shop = $this->member($request, $roles);
        $attempt = DB::table('ra_stripe_payment_attempts')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($attempt, 404);
        $this->branch($request, (int) $attempt->ra_branch_id, $roles);
        return $attempt;
    }

    public function index(Request $request)
    {
        $shop = $this->member($request, ['owner', 'manager', 'cashier']);
        $branches = $this->branches($request, ['owner', 'manager', 'cashier']);
        $query = DB::table('ra_stripe_payment_attempts as a')->join('ra_branches as b', function ($join) {
            $join->on('b.id', '=', 'a.ra_branch_id')->on('b.ra_shop_id', '=', 'a.ra_shop_id');
        })->where('a.ra_shop_id', $shop);
        if ($request->user()->ra_role !== 'owner') $query->whereIn('a.ra_branch_id', $branches->pluck('id'));
        $attempts = $query->select('a.*', 'b.name as branch_name')->orderByDesc('a.id')->paginate(20);
        $available = app(RaStripePaymentService::class)->creationAvailable($shop);
        $mode = config('ra_stripe.mode', 'test');
        $canReconcile = in_array($request->user()->ra_role, ['owner', 'manager'], true);
        return response()->view('ra.operations.online_payments', compact('attempts', 'available', 'mode', 'canReconcile'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function start(Request $request, RaRetailStripeCheckout $checkout)
    {
        $shop = $this->member($request, ['owner', 'manager', 'cashier']);
        $data = $request->validate([
            'branch_id' => 'required|integer|min:1', 'customer_id' => 'nullable|integer|min:1',
            'checkout_token' => 'required|uuid', 'items' => 'required|array|min:1|max:20',
            'items.*.product_id' => 'required|integer|min:1', 'items.*.quantity' => 'required|integer|min:1|max:100',
            'items.*.serial' => 'nullable|string|max:120', 'original_return_id' => 'prohibited',
            'amount' => 'prohibited', 'amount_pence' => 'prohibited', 'currency' => 'prohibited',
            'mode' => 'prohibited', 'success_url' => 'prohibited', 'cancel_url' => 'prohibited',
            'ra_sale_id' => 'prohibited', 'payment_status' => 'prohibited',
            'payment_method' => ['nullable', Rule::notIn(['split_recorded'])],
            'tenders' => 'prohibited', 'allow_balance_due' => 'prohibited',
            // Trade POS: a one-sale price list choice is recorded at the counter, not through a card link.
            'price_list_id' => 'prohibited', 'save_price_list' => 'prohibited',
        ], ['price_list_id.prohibited' => 'Secure card checkout uses the customer’s own price list. Clear “Price list for this sale” or record the card payment at the counter.',
            'save_price_list.prohibited' => 'Save the price list to the customer from a counter sale.']);
        $branch = $this->branch($request, (int) $data['branch_id'], ['owner', 'manager', 'cashier']);
        $customer = !empty($data['customer_id']) ? (int) $data['customer_id'] : null;
        if ($customer && !DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->exists()) {
            throw ValidationException::withMessages(['customer_id' => 'Customer not found in your shop.']);
        }
        $items = array_map(fn ($item) => ['product_id' => (int) $item['product_id'], 'quantity' => (int) $item['quantity'],
            'serial' => trim((string) ($item['serial'] ?? ''))], $data['items']);
        $attempt = $checkout->start($shop, (int) $branch->id, (int) $request->user()->id, $customer, $items, $data['checkout_token']);
        if ($request->expectsJson()) return response()->json($this->result($attempt), $attempt->ra_sale_id ? 200 : 202);
        if ($attempt->status === 'checkout_pending' && $attempt->checkout_url) return redirect()->away($attempt->checkout_url, 303);
        if ($attempt->ra_sale_id) return redirect()->route('ra.sales.show', $attempt->ra_sale_id);
        return redirect()->route('ra.stripe.payments.index')->with('message', 'This payment is awaiting provider confirmation. Review the existing attempt before taking another payment.');
    }

    public function retry(Request $request, int $id, RaRetailStripeCheckout $checkout)
    {
        $this->attempt($request, $id, ['owner', 'manager']);
        return $this->respond($request, $checkout->retryCreation($id));
    }

    public function reconcile(Request $request, int $id, RaRetailStripeCheckout $checkout)
    {
        $this->attempt($request, $id, ['owner', 'manager']);
        $data = $request->validate(['session_id' => 'nullable|string|max:255|regex:/^cs_(test|live)_[A-Za-z0-9]+$/D']);
        return $this->respond($request, $checkout->reconcile($id, $data['session_id'] ?? null));
    }

    public function cancel(Request $request, int $id, RaRetailStripeCheckout $checkout)
    {
        $this->attempt($request, $id, ['owner', 'manager']);
        $request->validate(['confirm_cancel' => 'required|accepted']);
        return $this->respond($request, $checkout->cancel($id));
    }

    private function result(object $attempt): array
    {
        return ['attempt_id' => (int) $attempt->id, 'status' => $attempt->status,
            'checkout_url' => $attempt->status === 'checkout_pending' ? $attempt->checkout_url : null,
            'sale_id' => $attempt->ra_sale_id ? (int) $attempt->ra_sale_id : null,
            'message' => $attempt->last_error];
    }

    private function respond(Request $request, object $attempt)
    {
        if ($request->expectsJson()) return response()->json($this->result($attempt));
        return redirect()->route('ra.stripe.payments.index')->with('message', match ($attempt->status) {
            'completed' => 'The verified payment and receipt are recorded.',
            'expired_verified' => 'Stripe confirms the checkout expired without payment. The stock hold is released.',
            'checkout_pending' => 'Payment is still pending. The stock remains held.',
            default => 'This payment needs review. Follow the message on its existing attempt.',
        });
    }
}
