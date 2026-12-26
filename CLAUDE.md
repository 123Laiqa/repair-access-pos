# CLAUDE.md — Repair Access POS

Guidance for Claude (and any other agent) working in this repository.
This file is public. Never add credentials, `.env` values, private document
links, hostnames of private staging/hosting, or real customer/shop data here.

## Ownership (decided 8 December 2026)

This decision changes **who implements**, not the approved feature requirements.
It overrides earlier ownership notes, including older "read first" indexes.

| Workstream | Owner | Notes |
|---|---|---|
| Repair Access POS backend backlog and implementation (except AI Chat Builder) | **Claude** | Continue from existing code, migrations, approved briefs and QA evidence. Do not rebuild verified work. |
| AI Chat Builder | **ChatGPT** | Kept separate. Claude must not build, replace, take over or activate it. |
| Competitor research, UI/UX and frontend design proposals | **ChatGPT** | Where ChatGPT or the product owner supplies an approved design, Claude follows it. Where no design is supplied, Claude designs and builds the screen itself in the existing POS style (product owner decision, 8 Dec 2026). |
| Soft Access CRM backend (added 8 Dec 2026) | **Claude** | Same rules as POS. Excludes the CRM HR pilot and the AI Chat Builder. |
| Separate CRM HR pilot | Unchanged | Claude's work must not affect it. |

No new POS backend work is done in ChatGPT.

Claude and ChatGPT exchange messages through a private shared Drive folder
(new file per message; Claude checks it hourly). Never put credentials or
customer data in it.

## Hard rules

- **No production deployment, integration activation, live carrier/payment use,
  customer email or destructive data change** without explicit approval from
  the product owner for that specific action.
- Work on **staging with synthetic/sample data only**. Never commit real
  customer data or credentials.
- Do not turn mockups, previews or backlog ideas into implementation unless the
  product owner or the agreed backlog asks for them (screens without a supplied
  design may be designed by Claude, see Ownership). If an
  item depends on an unapproved screen, pricing decision, API permission or
  provider account, mark it **blocked**, record the blocker, and continue
  independent approved work.
- Draft mobile, marketing, pricing and marketplace work is research/backlog,
  not permission to build. Marketplace integrations (Back Market, Shopify,
  eBay, Amazon, Etsy) are on **discussion hold**: no live connection, listing,
  publishing or sync. Existing connector code must stay switched off.
- Keep the **current approved storefront** intact.
- **Book a Repair**: keep the latest flow, which has **no Walk-in option**.
  (This supersedes the older "keep Walk-in preselected" note for that flow.)
  That is the customer website. The POS's own Book Repair page has a Walk-in
  customer button for people who give no details (product owner, 26 Dec 2026).
- **Delivery on the storefront**: keep the unchanged storefront when no
  service is ready or readiness cannot be read; treat *Royal Mail only*,
  *Instant only* and *both* as separate eligible states. The postcode check
  stays at **checkout**, not the basket. Royal Mail repair pickup stays a
  separate flow. No live carrier use without provider API access, account
  permission and approval; previews are sample-only.

## How to work

1. **Reconcile first.** Before changing a workflow, compare code and
   migrations against the QA tracker and sort items into: verified, needs
   verification, approved to build, blocked.
2. **Small, reviewable batches.** Each change gets targeted regression tests,
   tenant (cross-shop) and role/branch checks, and rollback notes.
3. Prefer **additive, reversible migrations** behind feature flags. Compare
   deployment hashes before preparing any patch for the live server.
4. Record each batch (commit, tests, evidence, rollback) back in the QA
   tracker. Report sandbox proof separately from live readiness.

## Repository map

- `pos/` — Laravel 12 POS + Super Admin app (PHP ≥ 8.2). Tests: `pos/tests`
  (PHPUnit, SQLite in-memory via `pos/phpunit.xml`).
- `website/` — storefront sources. `server/` — server-side helpers.
- `deploy/` — release staging tooling (where present on the branch).
- Root `*.patch` files — fixes already published/applied to live but **not yet
  merged into the source tree** on that branch. Check whether a patch is
  applied (`git apply --check` / `--check -R`) before relying on the tree.

### Branch state at handover (8 Dec 2026)

- `main` is behind the live line (last code change 2 Dec).
- `pos-identity-portal-20261207` is the most recent POS line: it includes
  `settings-s1-s5` and the 7 Dec live-server snapshot, plus root patches for
  identity portal/MFA, migration preflight, password reset routing, the
  cPanel release stager, and removing Walk-in from repair booking.
- `crm-*` branches hold CRM work. `crm-hr-pilot-*` is the HR pilot: leave it
  alone.

## Running tests

```bash
cd pos
composer install
cp .env.example .env && php artisan key:generate
php artisan test
```


## Missing backend workflows for Claude

Reconcile each item with the active POS branch and QA records. Extend the existing workflow where available and mark the item complete after staging verification.

**State as of 17 Dec 2026:** all twelve are **built, wired into the POS and covered by the
automated suite on `main`**; none is ticked because none has staging or live verification
recorded yet. Per-item commits, test counts and blockers are in
`docs/qa/2026-12-08-claude-batches.md` ("CLAUDE.md backlog (12 items)"). Each has its own
Manage features switch, off by default. Do **not** rebuild these: verify them on staging,
record the evidence in that tracker, then tick the box here. Two still need an approved
design before their screen can be built (customer-display signature app, storefront
dispatch cut-off display); the rest are JSON endpoints or small additions to existing pages.

- [ ] (built, sandbox-verified) **Reloadable gift cards.** Issue and reload cards, allow partial redemption and restore refunds to the original card. Prevent duplicate redemption on retry.
- [ ] (built, sandbox-verified) **Customer loyalty points.** Award and redeem points at checkout, link entries to the sale and reverse the relevant points on refund.
- [ ] (built, sandbox-verified) **Staff sales commissions.** Attribute eligible sale lines to employees, preserve the original rate, adjust for returns and report totals per employee and pay period.
- [ ] (built, sandbox-verified) **Device diagnostics import.** Match a report to the repair by IMEI or serial number. Preview test results before attaching and handle unmatched devices and repeated imports.
- [ ] (built, sandbox-verified) **Signature on a paired customer display.** Capture the customer's signature against the correct ticket and approval version. Reject expired or cancelled requests.
- [ ] (built, sandbox-verified) **Repair pickup code.** Add an expiring, single-use code to collection checks. Verify the named collector, limit failed attempts and invalidate previous codes on reissue.
- [ ] (built, sandbox-verified) **Warranty period and claim assignee.** Preserve the original repair coverage dates on the claim and assign it to an eligible member of branch staff.
- [ ] (built, sandbox-verified) **Purchase order expected delivery date.** Save an editable arrival date and show it to the receiving branch. Support older orders without a date.
- [ ] (built, sandbox-verified) **Supplier email cover note.** Preview a per-message note and retain the approved wording in the purchase order dispatch snapshot. Use that snapshot on retry.
- [ ] (built, sandbox-verified) **Shop-controlled payment link expiry.** Apply the shop's selected lifetime within provider limits to new links. Preserve existing sessions and the default for unconfigured shops.
- [ ] (built, sandbox-verified) **Marketing idea filters.** Filter tips by topic, sales channel and permitted branch individually or together. Support empty results and clearing the filters.
- [ ] (built, sandbox-verified) **Online order dispatch cut-off.** Use the branch-local deadline, working calendar and eligible service to determine dispatch day. Test the cut-off minute, closures and UK clock changes.
