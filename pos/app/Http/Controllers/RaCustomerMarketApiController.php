<?php

namespace App\Http\Controllers;

use App\Services\RaCustomerMarket;
use App\Services\StorefrontCatalogue;
use App\Services\StorefrontRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** 0125 shared customer app API: discover sellers, browse one seller, search across sellers, order from one seller. */
final class RaCustomerMarketApiController
{
    public function __construct(private RaCustomerMarket $market) {}

    public function sellers(Request $r): JsonResponse
    {
        $q = $r->validate(['q' => 'nullable|string|max:80'])['q'] ?? null;
        return response()->json(['sellers' => $this->market->sellers($q)]);
    }

    public function seller(Request $r): JsonResponse
    {
        return response()->json(['seller' => $this->market->card($r->attributes->get('market_seller'))]);
    }

    public function catalogue(Request $r): JsonResponse
    {
        return response()->json($this->market->catalogue($r->attributes->get('market_seller')));
    }

    public function search(Request $r): JsonResponse
    {
        $q = $r->validate(['q' => 'required|string|min:2|max:80'])['q'];
        return response()->json(['results' => $this->market->search($q)]);
    }

    /** One seller per request: the order, repair booking or trade-in goes to this seller's POS only. */
    public function submit(Request $r, StorefrontAccountController $accounts): JsonResponse
    {
        $seller = $r->attributes->get('market_seller');
        $account = $accounts->verifiedAccount($r);
        abort_unless($r->isJson(), 415);
        $input = $r->json()->all();
        $link = $input['link'] ?? $r->header('X-RA-Link');
        unset($input['link']);
        if ($link !== null && (!is_string($link) || !preg_match('/^[a-z0-9-]{1,40}$/', $link))) {
            throw ValidationException::withMessages(['link' => 'Unknown link code.']);
        }
        if (array_key_exists('email', $input) && (!is_string($input['email']) || strtolower(trim($input['email'])) !== $account->email)) {
            throw ValidationException::withMessages(['email' => 'Use the email address verified for this account.']);
        }
        $input['email'] = $account->email;
        StorefrontCatalogue::$channel = 'app';
        $receipt = StorefrontRequests::submit($input);
        $accounts->linkReference($account, $receipt['ref']);
        $this->market->attribute($seller, $receipt['ref'], $link);
        return response()->json($receipt + ['seller' => ['slug' => $seller->slug, 'name' => $seller->display_name]]);
    }
}
