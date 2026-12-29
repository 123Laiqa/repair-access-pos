# Additional testweb merchants — review only

No merchant is enrolled here. RaTestwebPaymentReview::methods is an isolated read-only policy with no route, checkout caller, environment switch or shipped pins. It returns method names only. Synthetic tests supply the proposed server-side ra_postcode.reviewed_merchants map keyed by integer shop ID. Never fill this from request data or discover an account and approve it automatically.

| Shop | Exact host | Branch | Status |
|---|---|---|---|
| 3 | testweb.phonelabs.co.uk | 4 | Existing separate pilot unchanged |
| 20 | testweb.hexhalifax.co.uk | 24 | Pending independent verification |
| 26 | testweb.topmobilerepair.co.uk | 30 | Pending independent verification |
| 39 | testweb.icanfix.co.uk | 44 | Pending independent verification |

Seven other #457 shops have no verified key pair and are excluded. Postcode approval alone grants no payment access.

## Evidence before enrollment

1. Independently match the shop owner's live Stripe account, legal/trading identity, GB, active card capability and charges. Verify that the saved publishable key belongs to that same account. Record only the independently approved account ID and publishable-key SHA-256 in protected per-shop configuration. Reject duplicates or a PhoneLabs account match. Never copy keys between shops.
2. Validate #457's exact signed HTTPS site, current active registry, branch, postcode profile and separate collection pair. Check live gates, owner-enabled settings and workflow matrix separately for repair and buy (including accessories). Review existing scheduled reconciliation and signed shop-paid.php forwarding before release.
3. A wallet additionally needs the website switch and matching merchant configuration, workflow and method switches, live enabled exact domain and active provider status. Stripe still decides device eligibility. Confirm each wallet with an eligible device. No automatic domain registration. Klarna stays out of this proposal.
4. Verify an unpaid session for each approved workflow, matching merchant, host, amount and currency. Never submit payment during review. Confirm no customer or admin message on an unpaid return.

## Integration boundary for a later approved change

Reuse RaInlineRepairCheckout and the existing Checkout Sessions SDK. Do not add a second intent or webhook. The current generic hosted fallback relies on dynamic methods and may offer additional rails. Do not invoke it for these merchants unless an independently verified restricted configuration enforces exactly their allowed methods. Never retry an ambiguous provider response as a new payment.

Bind the reviewed methods at catalog generation and recheck with the same shop client immediately before creating a session. Use only card in allowed_payment_method_types and pass wallet permissions to Elements. Match the rendered origin with the exact reviewed host. Filter footer and catalog methods consistently with #456. Keep Pay at Store subject to existing workflow rules and exclude collection. Keep the PhoneLabs profile and pending hosted sessions unchanged.

Persist the verified host, branch, shop, account, mode, reference, amount, currency and session ID with each hold. Extend the existing PhoneLabs-only verification checks in RaInlineRepairCheckout and RaCollectionOnlinePay for those recorded tuples before enabling any creation. On rollback stop new creation while retaining signed returns and scheduled reconciliation against recorded merchant identity. Require verified provider success and existing idempotent notification handling. Test rollback, retries, cross-tenant replay and wrong amount through real signed endpoints before activation.
