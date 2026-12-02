<?php

namespace App\Http\Controllers;

use App\Services\StorefrontCatalogue;
use App\Services\StorefrontHomeSections;
use App\Services\StorefrontRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class RetailMobileController
{
    public function catalogue(): JsonResponse
    {
        StorefrontCatalogue::$channel = 'app';
        $items = StorefrontCatalogue::items();
        return response()->json([
            'items' => $items,
            'homeSections' => StorefrontHomeSections::publicSections(StorefrontRequests::shop(), $items),
        ]);
    }

    public function submit(Request $request, StorefrontAccountController $accounts): JsonResponse
    {
        $account = $accounts->verifiedAccount($request);
        abort_unless($request->isJson(), 415);
        $input = $request->json()->all();
        if (array_key_exists('email', $input) && (!is_string($input['email'])
            || strtolower(trim($input['email'])) !== $account->email)) {
            throw ValidationException::withMessages(['email' => 'Use the email address verified for this account.']);
        }
        $input['email'] = $account->email;
        StorefrontCatalogue::$channel = 'app';
        // A retry of the same request also repairs a link if the response was interrupted.
        $receipt = StorefrontRequests::submit($input);
        $accounts->linkReference($account, $receipt['ref']);
        return response()->json($receipt);
    }
}
