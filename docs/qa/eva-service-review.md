# Eva service request trial

**Hold release.** This trial requires the testing environment, blocked stray HTTP, a bound synthetic ReservedMessages provider, https://crm.example.test and explicit switches. It adds no CRM schema, credential input, browser permission, scheduler, real assignment or release command. Leave service_trial false, review_teams and review_evidence empty, and all browser switches off. No customer data is required.

## Branch dependencies

This branch combines the owner trial c618f46710a52fe013feeb1533a4a3e13485bc39 and the exact browser pilot 7889827ac7c158ac1c8612f0e7e22d86ea3d39e2. Review the delta from merge parent 4d41aab9 if both are already present. It reuses the browser migration and extends EvaLedger::reserve. Do not separately import the earlier browser trial. Preserve the usage and gate tables during rollback.

For integration with #534 UUID stage 80ecff81360e85a5aa39675c99f9367ab2373106, retain both appended lines in deploy/cpanel/expected-pending-migrations.txt in this order

    2027_01_01_090000_create_ra_sales_intake_outbox
    2027_01_01_130000_create_eva_browser_ledger

Mobile App Builder 3a224a2e2ba8b229d1f23c50d0ae18d351cca308 merged after this resolution in a detached checkout. Its own migration is 2027_01_01_151000_mobile_builder. The publisher must reconcile the final migration manifest against the complete deployment set. Neither external lane was merged into this published branch. Keep sales leads, training and five scheduled ShopJobs separate. A general app enquiry has no approved mobile revision. Match an existing ticket to the manager-only RaAppReviewQueue::ticket mobile-review.v1 key only after verifying the same installation, shop, branch and revision.

## Shared usage

ServiceDraft calls EvaLedger::locked, reserve and settle. Each server UUID uses a unique approval and a random positive 64-bit session identifier in the upper signed range. No browser session or pairing code is created. The same global and per-shop lifetime micro-USD caps apply to every mode. CRM usage may consume at most eva_browser.crm. Browser usage may consume at most global minus crm. CRM never charges tab or cloud milliseconds. A CRM summary requires enabled, credit_confirmed, explicit shop budget, working ledger, open gate and a complete review roster. A stopped gate prevents dispatch, ticket submission and review. Reads of already authorized receipts remain available.

The only CRM provider is a test binding. A full 2,098,432 micro-USD hold precedes any fixture call. Usage is settled once even for unusable content. Missing usage retains the hold. Overrun records the breach and stops the shared gate. There is no paid fallback. A future authorized provider must use the Super Admin platform account and the reviewed model and cost limits. Never put a provider key or a budget in a client request. The illustrative text filter cannot guarantee redaction. Establish approved data handling and retention before considering real inputs.

## Native POS workflow

All relative routes below use /pos/ai-feature-chat/service. The owner types or uses keyboard dictation. Optional layout proposals come from RaShopLayouts::offered. Layout changes remain separate owner controls.

1. POST preview validates category, message and optional layout. It displays the untrusted summary, verification warning, exact ticket text and branch. The encrypted draft expires after ten minutes. No ticket exists yet.
2. POST {uuid}/confirm accepts only confirmation=yes. The server rechecks the shop roster, ledger and unchanged draft, locks submissions and reuses the same Idempotency-Key for retries. A verified ticket reference produces eva.service_received in ra_audit_logs. GET {uuid} returns only a fresh matching reference and allowlisted CRM status. Connector Runner can read status only.
3. GET queue lists the most recent 20 scoped receipts and local review state with no request text. POST {uuid}/review requires confirmation=yes and the expected action. The preview and review endpoints are person-only. Set review_teams[shop] to integer branch, manager, developer and reviewer IDs in tests. Both staff roles must be distinct and explicitly assigned. Every transition checks active accounts, approved shop, branch access, support exclusion and unchanged roster including the original owner.
4. Manager assign identifies only the preapproved developer. That developer submits submit_tests with a 40-character lowercase commit SHA. The independent reviewer uses approve_staff and the owner uses approve_owner for the same SHA. The server verifies review_evidence[shop][uuid] fields branch=review/eva-{uuid}, developer, commit and passed=true at every step after assignment. Fixture evidence is server controlled. Each transition appends eva.service_review under the shared serialization lock. Reviewed is a local review result only. There is no branch execution, merge, deployment or claim of remote CRM completion.

## Missing production adapter

The CRM portal ticket implementation and repository CI signer are absent here. The CRM mobile overlay checks visibleTo, tickets.assign and active assignees. Those checks alone cannot enforce an approved developer roster. The POS test roster does not confer office permissions. Keep dispatch disabled until the CRM owner can verify the following end to end.

- Use RaCrmPortal with the existing installation signature, owner and branch mapping. POST /api/v1/portal/tickets carries category, subject, description and branch_id with the UUID Idempotency-Key. Require a unique immutable installation/shop/branch/UUID mapping to data.id matching T- plus 1–10 digits. Reject altered retries. Reconcile unknown responses by key before allowing a new ticket after preview expiry. Disable automatic notifications for the pilot.
- Resolve office identities independently. Inside the native ticket transaction require the scoped visible ticket, expected previous state, active approved manager with tickets.assign and approved developer with tickets.work. Atomically append actor, role, UUID, expected state and next state to CRM history. Reject stale, changed, duplicate, out-of-team and cross-tenant transitions. Apply the same gate to every assignment path including mobile.
- Replace fixture evidence with authenticated CI evidence binding repository, ticket UUID, developer identity, exact isolated branch, current commit and passing required checks. Invalidate approvals on changes. Require separate staff and owner decisions. Keep release under the central release owner. GET /api/v1/portal/tickets/{ref} must enforce the same tenant binding. Only fresh allowed status and matching reference reach Eva.

## Reproduce

Use a disposable testing configuration, synthetic application key and SQLite in memory. From pos run

    php vendor/bin/phpunit tests/Feature/{EvaServiceRequestTest,EvaBrowserTest,EvaLedgerRaceTest,RaBrowserAssistTest,RaAiFeatureChatAnswerTest,Connector/ConnectorRulesTest,RaAgentProTest,RaPortalRouteCoverageTest}.php

In the combined checkout add RaSalesIntakeTest, RaAppBuilderTest and RaPortalViewLinkCoverageTest. For a separate disposable MariaDB schema run EvaServiceRequestTest and EvaBrowserTest only. RefreshDatabase rebuilds the selected schema. Never point it at a shared database.

## Publisher evidence

- PHP 8.4.29 and PHPUnit 11.5.57. Branch SQLite run passed 65 tests and 2,762 assertions. The combined UUID and Mobile App Builder checkout passed 82 tests and 2,994 assertions. These runs overlap.
- Socket-only MariaDB 11.8.9 with networking disabled passed 24 native route tests and 266 assertions. Three test-only SUM comparisons were normalized to integers for the MariaDB driver before the final reruns.
- The committed SQLite race worker covers browser versus browser, CRM versus CRM across shops, and browser versus CRM in one shop. A temporary copy of the same worker used a local MariaDB socket and separate table prefixes per case. Each two-process run returned one reserved and one 429. A fresh worker and then a full database restart each retained one 2,098,432 hold per case and refused another reservation with 429. The disposable server was shut down.
- No remote CRM server, actual CI evidence, paid provider, live customer, production configuration or deployment was exercised.
