# Additional testweb merchants — review only

No additional merchant is enrolled. Checkout now consumes the per-shop policy. No provider settings, keys, modes or release switches are written by this change. The names RA_TESTWEB_ELEMENTS_20, RA_TESTWEB_ELEMENTS_26 and RA_TESTWEB_ELEMENTS_39 are separate server settings. Each defaults to empty. An approved value would contain three colon-separated fields in order, the exact Stripe account ID, lowercase SHA-256 of the public key and lowercase SHA-256 of the trimmed case-sensitive Stripe business profile name. Never generate approvals from account discovery. A missing business name or mismatch blocks new sessions. The existing PhoneLabs pin is reserved to prevent reuse. If unavailable, verification fails closed.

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

## Release constraints

Keep all three settings empty. No new release-runner options are included. Require independent owner approval of the entity and key pair, signed testweb registration, #457 postcode scope and the separate exact collection rollout pair. Shop 20 lacks online workflow approval. Shop 26 has an unresolved identity discrepancy. Shop 39 has no enabled methods. No additional shop has a verified wallet domain.

New sessions use the existing Checkout Sessions Elements SDK with only the card rail allowed. Apple Pay and Google Pay also require owner settings, verified live domain and Stripe eligibility. The hosted fallback is blocked for new merchants, even on parameter rejection. The signed quick-model footer suppresses unverified online badges independently of other counter messaging. An approved badge requires matching published catalogue inventory or repair services. PhoneLabs retains its own policy.

For rollback remove the corresponding profile and collection pair together and refresh configuration through the approved release process. Pending Elements sessions still require the recorded tenant, branch, host, account, reference, exact GBP amount, card-only method list, session and provider success. Signed returns and scheduled reconciliation continue across profile removal. Preserve credentials for existing holds. No webhook change.

## Offline validation

Run the signed request, catalogue, postcode cohort, rollout, window, payment and quick-model PHPUnit suites against isolated SQLite. Run node qa/collection-v2/inline-elements-contract.cjs and node qa/collection-v2/testweb-payment-marks.cjs. These tests use synthetic fixtures. Before release separately verify real account permissions, Stripe's returned card-only method list, eligible devices and domain status.
