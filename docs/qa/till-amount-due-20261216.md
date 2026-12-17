# Till amount due includes multibuy offers and discounts (16 Dec 2026)

Branch `claude/multibuy-amount-due-20261216`, based on `main` (3654422).

## What was wrong

The checkout screen worked its "Estimated total" in the browser from unit prices and the
price list only. Multibuy offers (`RA_MULTIBUY`) and promo / manual discounts
(`RA_TILL_DISCOUNTS`) were only applied by the server when the sale was recorded.

- The card terminal button sends the on-screen total, so with an offer running the customer
  was charged the full price, and `RaCardTerminals::attachToSale` then refused the terminal
  payment because it did not match the sale total.
- Split-tender checks ("Balance due", "Card and bank payments exceed the sale total") used the
  same wrong total.

## Fix

- `POST /pos/checkout/amount-due` (`RaTillDiscountsController::quote`, owner / manager / cashier of an
  approved shop): prices the cart exactly as `completeSale` does (price list, then multibuy,
  then promo or manual discount) inside a transaction that is always rolled back. Nothing is
  recorded and promo uses are not counted.
- The checkout page calls it whenever the cart, customer, price list or discount changes, shows
  "Amount due includes: …" under the total, and uses the server's amount for the total, the
  tender checks and the card terminal. The terminal button waits while the check is running.
- Only runs when multibuy or till discounts are switched on and the sale is not a linked
  replacement; otherwise the page is unchanged.

## Tests

`tests/Feature/RaTillAmountDueTest.php` (3 tests): amount due equals the recorded sale total with
a 3-for-2 offer; promo code included, blocked-by-offer and invalid codes reported, no promo use
counted; other shop's products refused, signed-out 401, technician 403. Existing
`RaMultibuyTest` and `RaTillDiscountsTest` still pass. Inline scripts of the rendered checkout
page pass `node --check`.

## Rollback

Revert the commit. No migration, no flag.
