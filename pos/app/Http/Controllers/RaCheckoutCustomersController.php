<?php

namespace App\Http\Controllers;

use App\Services\RaCustomerRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Find or add a customer without leaving the sale. Roles, shop scope, duplicates and history all come from RaCustomerRecords. */
class RaCheckoutCustomersController extends Controller
{
    public function index(Request $request, RaCustomerRecords $records): JsonResponse
    {
        abort_unless(RaCustomerRecords::tillOn((int) $request->user()->ra_shop_id), 404);
        $data = $request->validate(['q' => 'nullable|string|max:100']);
        $found = $records->searchForTill($request, (string) ($data['q'] ?? ''));

        return $this->reply(['customers' => $found->take(RaCustomerRecords::TILL_RESULTS)->map(fn ($c) => $this->card($c))->values(),
            'more' => $found->count() > RaCustomerRecords::TILL_RESULTS]);
    }

    public function store(Request $request, RaCustomerRecords $records): JsonResponse
    {
        abort_unless(RaCustomerRecords::tillOn((int) $request->user()->ra_shop_id), 404);
        $data = $request->validate([
            'name' => 'required|string|max:160', 'phone' => 'nullable|string|max:40', 'email' => 'nullable|email|max:255',
            'notes' => 'nullable|string|max:2000', 'address' => 'nullable|string|max:2000',
            'customer_request_key' => 'required|uuid',
            // A second record for the same contact needs the full review on the Customers page.
            'duplicate_review' => 'prohibited', 'duplicate_confirmed' => 'prohibited',
        ], ['name.required' => 'Enter the customer’s name.', 'email.email' => 'Check the email address.']);
        // How they heard about the shop (customer_source) is read, checked and saved by RaCustomerRecords, as on the Customers page.
        $result = $records->createForTill($request, array_intersect_key($data, array_flip(['name', 'phone', 'email', 'notes', 'address'])));
        if ($result['matches'] !== null) {
            $message = $result['matches'] ? 'You already have a customer with these details.'
                : 'These details are already used by another record. Check them on the Customers page.';

            return $this->reply(['message' => $message, 'matches' => array_map(
                fn ($m) => $this->card($m['customer']) + ['matched' => $m['fields']], $result['matches'])], 409);
        }

        return $this->reply(['customer' => $this->card($result['customer'])], $result['replayed'] ? 200 : 201);
    }

    private function card(object $c): array
    {
        return ['id' => (int) $c->id, 'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email];
    }

    private function reply(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
