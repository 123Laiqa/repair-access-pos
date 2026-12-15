# Promo codes, discount limits and discount reasons (staging QA, 15 Dec 2026)

Branch `claude/competitor-gaps-batch4`, built on top of `claude/competitor-gaps-batch3`. Staging only; switch `RA_TILL_DISCOUNTS` is off by default.
Covers the P1 items "Promo codes, coupons" and "Discount limits per role and discount reasons" from the competitor gaps note.
Multibuy and buy-one-get-one are not in this batch (they need a free line on the receipt; next till batch).

## What it adds
- Checkout: a "Discount or promo code" section on new counter sales only (not website collections, card checkout or linked replacements). Either a promo code or a manual percent off the whole sale, not both.
- Manual discounts need a reason and stay within the role's limit (owner any, manager 15%, cashier 5% until the owner changes them).
- Promo codes: percent off or £ off each item; optional product category, minimum spend, start and end dates and use limit; pause and resume.
- How it is applied: the discount lowers each line's unit price before VAT is worked out, the same way price lists do. VAT, receipts, refunds, loyalty points and commission therefore all follow the price paid. The receipt shows "Includes ... £x off". Each discounted sale is saved in `ra_sale_discounts` with who gave it, their role, the reason or code, and the total before and after; the owner sees the log at Discounts and promo codes.
- The discount is part of the checkout's duplicate-submission check, so a resubmitted form with a different discount is refused.

## Changed core file
`app/Http/Controllers/RaOperationsController.php` (recordSale): three validation rules, the discount added to the checkout payload only when used (ordinary checkout hashes are unchanged), one call after price lists and one after the sale row is written.

## Tests
`php artisan test --filter=RaTillDiscountsTest`: 5 pass. Full suite: 2073 pass, 13 fail, the same 13 that fail on unchanged main in this environment. `RaCheckoutDuplicateSubmissionTest` still passes.

## Rollback
`php artisan migrate:rollback --path=database/migrations/2026_12_15_400000_create_ra_till_discounts.php` and restore the changed files from the BEFORE hashes.
