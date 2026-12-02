<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Local workflow navigation only; never accepts a caller-supplied redirect URL. */
final class RaReturnsNavigation
{
    public const PAGES = ['returns_page', 'refunds_page', 'credits_page', 'account_credits_page', 'dispositions_page', 'reviews_page'];

    public static function pageRules(): array
    {
        return array_fill_keys(self::PAGES, 'sometimes|integer|min:1|max:2147483647');
    }

    public static function receipt(int $saleId): string
    {
        return 'RA-'.str_pad((string) $saleId, 6, '0', STR_PAD_LEFT);
    }

    public static function continuation(Request $request, int $saleId, bool $preservePages = true): array
    {
        if (!$request->boolean('return_to_receipt')) {
            return [];
        }

        $query = ['receipt' => self::receipt($saleId)];
        // A page from the unfiltered shop history is not a page of this receipt.
        $receiptId = filter_var($request->input('return_receipt_id'), FILTER_VALIDATE_INT);
        if (!$preservePages || $receiptId !== $saleId) {
            return $query;
        }

        foreach (self::PAGES as $name) {
            $page = filter_var($request->input($name), FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
            if ($page !== false) {
                $query[$name] = $page;
            }
        }

        return $query;
    }
}
