# PhoneLabs testweb exchange review

This draft is for shop 3 on the signed native testweb.phonelabs.co.uk storefront only. Exchange posting, payment recovery and intake each require a separate switch. All default off. This branch contains no deployment or merchant settings changes.

## Release prerequisites

- Based on #452. The exchange overlay follows RaLocalBookingPage and exchange actions return before normal checkout.
- The signed forwarder, active non-preview frontend site, domain mapping, approved shop 3 and active public branch 4 must agree. RA_COLLECTION_PAYMENT_SHOP must be 3 and RA_COLLECTION_PAYMENT_HOST must be testweb.phonelabs.co.uk. RA_COLLECTION_PAYMENT_ENABLED and RA_POSTCODE_LOCAL_ENABLED must be enabled, with RA_POSTCODE_LOCAL_SHOPS set to 3 or an approved ordered prefix that includes 3. Leave RA_PHONE_TRADE_SHOPS untouched. Phone stock, QC and account tables must be installed.
- The target installation needs a trusted HTTPS application URL, RA_FINANCIAL_ACTIONS_ENABLED, RA_STRIPE_CHECKOUT_ENABLED, RA_STRIPE_LIVE_PAYMENTS_ENABLED and RA_STRIPE_WEBSITE_CHECKOUT enabled with RA_STRIPE_MODE=live. Verify these existing global prerequisites without changing any other shop's settings. The enabled PhoneLabs live merchant credentials must match RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT (the verified acct_ identifier). Buy card permissions must be enabled for online checkout. Pay at store and store credit follow their own switches. No Stripe sandbox setup is required for the owner review.
- The signed storefront currently gets Buy and accessory payment options from the repair configuration. Verify RA_WEBSITE_REPAIR_MODES_ENABLED and a configured repair service method for shop 3. Verify both Repair and Buy card permissions separately. This draft does not change those settings. Checkout preferences for exchanges are provisional. The server offers online payment only for a confirmed inspected positive balance and an eligible method.
- Confirm branch prices, published trade conditions, model links, stock, serials and enabled methods before the owner's personal payment. Ensure Laravel schedule:run operates every minute with persistent shared cache. After owner authorization, enable RA_PHONELABS_EXCHANGE_POSTING=true first. Enable RA_PHONELABS_EXCHANGE_RECONCILE=true and verify ra:exchange-payment-reconcile in schedule:list. Enable RA_PHONELABS_EXCHANGE_ENABLED=true for new intake only on the intended installation. Refresh cached configuration on the release target. Leave standalone themes, other shops and main domains unchanged.

## Release switches and rollback

Use the updated cPanel handler and matching POS code together. Submit each switch alone in its own request, with no whitespace or additional lines. The account pin uses the existing #455 guard. Enabling any exchange switch requires an exact unquoted pin in .env, matching effective settings, a read-only live Stripe account lookup, signed site prerequisites and local posting readiness. No credentials are printed. The posting grant applies only to this signed exchange workflow. It does not change the bulk trade allowlist or grant access to trade accounts or the bulk stock screens. Active owners and managers still need branch access for handover.

Run `php artisan ra:exchange-readiness` in the POS directory before activation. This local diagnostic reports booleans, missing table names and catalogue counts. It does not verify Stripe, activate flags or change orders. A false bulk_trade_access is expected for shops without bulk permissions. Missing schema, a wrong binding, an invalid postcode profile, a disabled trade branch, zero usable device listings or zero priced Sell offers block intake. Resolve these in the merchant's existing settings, stock and valuation tools. A Sell offer must have a published positive valuation, an active in-scope condition, a valid variant key and a visible active model. Buy devices need collection, branch stock after holds and an in-stock serial for serialized units. A zero linked_accessories count means no optional add-ons can be offered. Publish actual matching accessories with model links and branch stock before reviewing that journey.

Enable posting, then reconciliation, then intake. To pause, request RA_PHONELABS_EXCHANGE_ENABLED=false and keep reconciliation running for open sessions. After all pending sessions have been reviewed, RA_PHONELABS_EXCHANGE_RECONCILE=false can disable polling. Disable RA_PHONELABS_EXCHANGE_POSTING last after handovers and recovery have finished. Disable requests do not require Stripe connectivity. Existing switchesundo restores the last backup. Confirm effective settings and scheduler state after undo. Test the handler locally with `bash qa/phonelabs-exchange-switches.sh` from repository root. The shell fixture stubs Artisan, cache and smoke. The Laravel suite exercises the real release command with a fake Stripe client.

## Tracing missing Sell offers

The signed route `GET /shop-catalogue.php` calls `StorefrontCatalogue::items(true)`. Sell prices come from `RaTradeConditions::publishedOffers(3)`, independently of the exchange and bulk trade switches. The ordered price page can hide a type or brand. Ask-for-quote rows go to the separate quotes list without a price or offer version. Exchange reservation rechecks the current condition, offer version, branch catalogue and net amount.

The CLI readiness output includes `valuation_counts` for shop 3 only. Counts are mutually exclusive, recording the first reason per row. Missing categories have count zero. Check inactive, unpublished, junked, replaced and pending rows first. Review model type and brand ownership, condition scope, storage, RAM, colour and the variant key before repairing any mapping in the merchant's own tools. A pending conflicting variant can suppress a seemingly valid row. Never treat a quote request as a priced offer. If the priced count is positive but public Sell is empty, compare the signed host, deployed revision, tenant and the live public catalogue response before changing prices.

Review the POS Sell price warnings for the same model and storage. A public estimate from another site is insufficient to confirm a shop's valuation. No automatic import, repricing or publication occurs.

## Customer and staff journey

1. Start in Buy and choose Add a trade-in, or start in Sell, choose a condition and select Trade in and shop. In-store collection only. The basket suggests in-stock accessories explicitly linked to a purchased model.
2. Confirm branch 4 and reserve the exchange. The server rechecks the published quote, condition, prices, held stock and model links. The receipt has one EX reference. Retrying the same request key returns the same reservation.
3. In the website inbox an owner or manager checks the seller's ID, ownership and device, enters the incoming IMEI or serial, and confirms the match. Cancel and requote a mismatch.
4. For a positive balance, an eligible online choice opens hosted Stripe Checkout only upon customer action in Check status with the reference and email. The customer pays the net amount. A pay-at-store exchange requires staff to confirm the actual residual tender. For a negative balance, staff must record an already completed cash or bank payout or authorise enabled store credit. The application never sends a bank transfer. An even exchange needs no payment.
5. Check status, POS verification and the five-minute scheduler retrieve the existing Stripe session. They check the recorded origin, current site and branch, live account pin, mode, metadata, currency, signed amount, expanded PaymentIntent and captured charge. A successful charge must match the balance exactly and have no refund or dispute. Closing the browser does not prevent payment confirmation. Staff recheck the charge before physical handover.
6. Staff confirm handover with outgoing serials where required. One transaction receives the incoming device into quality control, uses the native till at frozen prices, offsets the customer's account, records the actual residual and issues the linked sale receipt. It creates a dedicated customer/supplier account for the exchange. The original reservation is consumed once. A failed posting rolls back, retaining verified payment for retry. A replay returns the original sale.

## Recovery

The scheduled command checks up to 20 open sessions per pass with a rotating cache cursor and a 15-minute overlap lock. It cannot initiate payments, record payouts or authorise handover. It reports aggregate counts and exits nonzero for verification failures, leaving uncertain rows held. Monitor failures and investigate provider or configuration errors before retrying. A verified expired unpaid session permits staff cancellation. An interrupted creation with no saved session ID is outside the sweep. Retry from Check status with the same key within 22 hours, then require provider review. Never release or recreate an ambiguous hold manually without checking Stripe.

To stop new intake, disable RA_PHONELABS_EXCHANGE_ENABLED and retain reconciliation, site bindings, merchant credentials, account pin and financial gates until all existing holds are resolved. Pre-pilot rows without a signed origin snapshot cannot be reconciled automatically.

## Local verification

Run from pos with the existing test key, SQLite in memory, Playwright and Chromium. Use only disposable data.

```sh
RA_EXCHANGE_BROWSER=1 CHROMIUM=/path/to/chromium php vendor/bin/phpunit tests/Feature/RaPilotExchangeTest.php tests/Feature/RaNormalRepairPaymentTest.php tests/Feature/RaQuickModelsTest.php tests/Feature/RaCollectionOnlinePayTest.php tests/Feature/RaCollectionRolloutTest.php tests/Feature/RaCollectionWindowsTest.php tests/Feature/RaLocalBookingPageTest.php tests/Feature/RaLocalBookingTariffsTest.php tests/Feature/RaLocalPostcodeBatchScopeTest.php tests/Feature/RaLocalPostcodeLookupTest.php tests/Feature/RaPhoneLabsCollectionUiTest.php tests/Unit/RaInlineRepairCheckoutContractTest.php
```

From repository root run `bash qa/phonelabs-exchange-switches.sh`, `bash qa/quick-model-switches.sh`, `python3 deploy/cpanel/test_postcode_switches.py` and `node deploy/cpanel/test_collection_quote_message.js`. Keep postcode enrollment, merchant pin and exchange changes in separate requests. The approved postcode cohort does not enable exchanges for other shops.

The signed-browser tests cover both starts and all three directions. The online case intercepts the hosted handoff and uses a fake Stripe client. Tests exercise altered metadata, mode, currency, session and amount, lost responses, unavailable stock, duplicate posting, rollback on missing outgoing serial, bank and cash records, and receipt rendering.

## Review limits

The scoped grant tests exercise all balance directions with bulk access off, the expanded postcode profile in CLI and signed requests, merchant mismatch, empty catalogues and replay. All provider responses were simulated, with no real charges, transfers or payouts. Genuine merchant credentials, wallet display, live inventory, deployed routing, cron and MySQL contention remain unverified. The owner makes the personal live payment.
