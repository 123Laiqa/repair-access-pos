# Eva service request trial

This branch is for synthetic tests only. No migration, worker, scheduler, model transport, credential form, real CRM writes or notification code. The switch defaults off. All trial routes require testing, blocked stray HTTP, a configured fixture CRM at https://crm.example.test, a bound ReservedMessages fake, explicit service_trial enablement and an enrolled approved shop. Removing any prerequisite disables the flow. Keep the feature off outside tests.

## Owner workflow

At /pos/ai-feature-chat the owner enters sample text or uses device keyboard dictation. There is no microphone upload. The optional POS layout comes from RaShopLayouts::offered for this shop. Use the existing layout page for its separate owner preview controls. This trial stores no preference and applies no change.

POST service/preview calls the injected Claude Messages fake. Only a single plain text response is displayed, with a verification warning and the exact ticket body. The encrypted preview lives ten minutes in the owner and shop cache scope. Edit discards the screen preview. No CRM request occurs until the owner taps Yes. POST service/{uuid}/confirm accepts only confirmation=yes, uses a cache lock and the same UUID as Idempotency-Key on retries. The existing signed RaCrmPortal sends category, subject, description and null branch to POST tickets. A successful receipt records actor, shop, UUID, category, confirmation and reference in ra_audit_logs. The owner can recheck the latest 20 receipts. GET service/{uuid} reads the receipt first and returns only a matching fresh reference and allowed status. The native connector Runner can read that route under its caller's authority. The shared hands policy and controller refuse connector writes. No agent gets access to invoices, model tools or execution here.

## Release dependencies

- Native My Business Services owns the ticket. The CRM mobile overlay already has visibleTo, tickets.assign and tickets.work. Its assignTicket checks an active assignee, which alone cannot enforce an approved developer roster. Before live use the CRM owner must verify installation-to-shop mapping, idempotency retention across uncertain retries, portal response fields and status vocabulary, no automatic notifications, and enforce the approved review team. Link the ticket to the existing CRM work item. Require isolated branch, tests and owner/staff sign-off before release. The trial records this instruction, grants no release authority and runs no code. No CRM server implementation for portal tickets is included here.
- Reconcile uncertain receipts against the CRM key before allowing a new submission after expiry. Validate concurrent lock behavior and audit recovery on a shared cache and staging database. The sample text filter is illustrative and cannot guarantee redaction. Approve data minimization and retention before accepting real input.
- Mobile App Builder 3a224a2e retains mobile-review.v1 and the manager-only RaAppReviewQueue::ticket revision key. A general app enquiry has no approved revision. Do not manufacture one. Reconcile a submitted revision with an existing ticket through a verified scoped mapping before importing it. Sales intake #534 f7bef8c2 covers leads and onboarding. Never replay an existing owner's service request as a lead. EvaTraining edits lessons, ShopJobs runs five fixed shop tasks, and the Paperclip feature queue expires and can apply switches. None is the service ticket processor.
- Shared guard a4b97aa9 subtracts trial_limits.crm_tokens from the browser global cap. Its private ledger and session-only simulate method expose no CRM reservation. Proposed handoff is App\\Services\\Eva\\ReservedMessages::messages(int $shop, string $requestId, array $payload): array. The guard owner must authorize one CRM reservation per UUID against shop, total and CRM limits, reject stops or insufficient funds before dispatch, settle once including usage and keep uncertain holds. No second meter or numeric budget assumed. Only the guard may select an approved model and access the existing Super Admin RaPlatformAccounts anthropic/api_key slot. No key is read in this trial. No browser code changed.
- To roll back, leave the trial disabled and revert the branch. Keep audit receipts.

## Reproduce

From pos with a synthetic testing key and SQLite in memory, use Bash to run

    php vendor/bin/phpunit tests/Feature/{EvaServiceRequestTest,Connector/ConnectorRulesTest,RaAgentProTest}.php
    php vendor/bin/phpunit tests/Feature/{RaAiFeatureChatAnswerTest,RaPortalRouteCoverageTest,RaShopLayoutsTest,RaLayoutTwoTest,RaAppWebTest}.php
