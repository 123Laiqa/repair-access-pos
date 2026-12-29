# PhoneLabs payment review

This draft targets the signed native storefront on testweb.phonelabs.co.uk. It does not deploy a page, enable a merchant, modify a domain or update Stripe settings. It does not include the standalone theme or the Buy and Sell exchange in #452. The exchange has its own request type and inspection workflow. Keep that handler separate from ordinary retail orders. PR #451 remains independent.

## PhoneLabs live release candidate

The release coordinator owns deployment. The only additional live opt-in is RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT. Its value is the independently verified Stripe account ID for PhoneLabs (acct_ prefix), never an API key. Empty is off. Keep it empty until preflight passes. Sandbox flags cannot activate the live path.

1. Verify the signed HTTPS forwarder and active, published, non-preview testweb.phonelabs.co.uk site are bound to shop 3, with the expected active branch 4. Check RA_COLLECTION_PAYMENT_HOST, RA_COLLECTION_PAYMENT_SHOP, the local postcode list, collection windows and enabled repair workflow rows. The signed catalogue must expose websiteFulfilment.repair. Unconfigured repair methods suppress this field and will block pilot retail checkout.
2. Verify the existing live mode, checkout, website checkout, financial actions and collection payment gates and shop 3 merchant readiness. Keep the existing keys and global settings unchanged. Confirm the account independently against the merchant's Stripe Dashboard. Saving a different mode in POS disables the other mode. Never paste secrets into shell history, chat, test output or screenshots.
3. Confirm real payment method availability for Buy and Repair, and verify the precise testweb subdomain is active in the merchant's payment method domains for wallets. Check the authorised internal recipient, customer receipt entitlement and copy switch. No configured recipient means no admin copy. The release does not add a recipient.
4. Deploy the reviewed application revision with the opt-in empty and refresh caches through the existing release process. Confirm the five-minute ra:collection-payment-reconcile task is running. Set the account ID in the scoped environment configuration and refresh configuration and workers. No migration, new route, webhook or price change is required.
5. Open the regular native storefront. Verify the two collection amounts, one full name, inline Stripe payment frame and exact GBP amounts. Stop before entering any payment details or confirming. Unpaid holds are real and can reserve capacity or stock. Allow verified expiry and check release. Keep the ordinary PhoneLabs site and other shops unchanged. Do not perform real-card test charges. See [Stripe testing guidance](https://docs.stripe.com/testing).
6. Roll back new Elements checkout by clearing the account opt-in and refreshing configuration. Keep this revision, the original account credentials, signed return and reconciler available until all existing holds reach verified terminal states. Do not replace the code with an older revision while these sessions are outstanding.

The live path verifies the account using GET /v1/account and pins its ID on each new hold. A failed account check, mismatched total, credential mismatch, SDK failure, timeout or unknown provider outcome cannot issue an alternate URL. A Stripe 400 with a request ID and a recognised unsupported parameter error on the first creation attempt can switch that hold once to hosted checkout. Check the hosted fallback separately. An iframe failure after creation always retries the original session. A failed wallet-domain lookup hides wallets. Method ordering is requested from Stripe and final availability depends on the merchant, device and amount.

## Isolated automated checks

Use a local, testing or staging environment with Stripe test mode and synthetic customer data. Keep outgoing mail captured for both customer and staff. The existing signed site must resolve to the configured collection shop, with local postcode lookup, repair modes, collection payments and website checkout available. The additional opt-ins are RA_REPAIR_WEBSITE_PAYMENT_ENABLED, RA_COLLECTION_ELEMENTS_ENABLED and RA_COLLECTION_ELEMENTS_PAIRS. The last must include the exact testweb host paired with its confirmed shop ID. The existing merchant test keys must belong to that shop. The automated suite uses fixtures and intercepts provider calls.

A website order maps both Buy and accessories to the Buy workflow. Payment settings gate each workflow. Pay at Store requires a pickup order or in-store repair and an enabled method. The first active booking-copy recipient, with branch precedence and the customer excluded, receives the internal copy. Existing receipt entitlement and booking-copy settings must be enabled.

## Isolated regression scenarios

1. Start at the repair catalogue. Select a service, postcode, listed address, window and full name. Check the 10% and full tabs against the quoted total. Repeat with a manual address and all other available repair methods.
2. Try a Buy product and an accessory through the regular basket. Check store pickup with Pay at Store both enabled and disabled. Delivery must have no store tender. Review stock on an expired payment.
3. After accepting terms, open secure payment. Verify the Stripe-hosted iframe, amount, currency, card challenge and decline. Test wallet visibility on registered domains with eligible devices and check Klarna on eligible and ineligible amounts. No local imitation of a payment method is acceptable.
4. Check the signed return, refresh and interrupted return. The existing five-minute ra:collection-payment-reconcile task must recover a completed session exactly once without a webhook. Check one captured receipt and one captured internal copy. Verify that unpaid sessions remain pending and previously issued hosted links retain their original identifiers.
5. Check that other shops and the ordinary PhoneLabs host retain their original form. Keep the same test merchant credentials available for reconciliation after disabling new sessions.

## Local regression checks

Run the PHP injection check before the JavaScript tests. The browser fixture intercepts every request. The SDK contract test uses a test double. Neither demonstrates real provider acceptance.

    php qa/collection-v2/check-ui-injection.php
    node qa/collection-v2/collection-node-test.js
    node qa/collection-v2/inline-elements-contract.cjs
    node qa/collection-v2/collection-browser-test.js

Set CHROMIUM_PATH if Chromium is installed elsewhere. Run the Laravel feature tests with an ephemeral app key and SQLite in memory.

Stripe references include [Checkout Session creation](https://docs.stripe.com/api/checkout/sessions/create), [Payment Element](https://docs.stripe.com/payments/payment-element) and [payment method domains](https://docs.stripe.com/payments/payment-methods/pmd-registration).
