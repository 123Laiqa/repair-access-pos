# Handover note: Repair Access POS, 17 Dec 2026 (evening)

Written by the cloud Claude session (the one that builds and tests in GitHub). No passwords,
tokens or customer data in this note.

## 1. Where things are

| What | State |
|---|---|
| **Live** (phonelabsburnley.co.uk, pos., superadmin.) | Still on this morning's version **86547b5**. Nothing from today is live. Checked from outside at about 9:30 PM PKT: the new Super Admin page "Paid offline customers" and the new label sizes page both answer "not found". |
| **Ready to release** | main at **2cc6756**. Full test suite: **2,449 passed, 0 failed** on that exact revision. |
| **Why it isn't live** | Neither Claude can put it on the server. This session has no server access. The other Claude's safety check refused to upload the release script through cPanel, so it can't retry. **A person has to run the release on the server** (Taswar, or someone Taswar trusts with the server). |

## 2. What's in the release (86547b5 → 2cc6756)

Everything new is **switched off** unless its own guide says otherwise. Each item has its own Manage Features switch or `RA_*` setting.

- **Billing and signup:**
  - trial billing keeps the exact terms each shop accepted (PR 102);
  - signup for shops whose domain is already in WHM (PR 103);
  - paid offline customers; sptmanchester.co.uk is on the list (PR 104, shipped via PR 106).
- **Trade website:** storefront Parts page, trade sign-up, trade prices ex VAT, pay-on-account basket (PR 105). Parts tab added to the parts-supplier theme demos; all themes standard for now (PR 109).
- **POS tools:**
  - "Customer buyback completed" webhook and label sizes (PR 106);
  - customer source (113);
  - notification bell (114);
  - Delivery Methods page (117);
  - Giveaways (118);
  - starter menus (119);
  - help guides (120);
  - checks (121);
  - shortcut audit and one Customer Services entry (122);
  - Business Listings (123);
  - weekly hours, booking widget card, IMEI format check, tips layout (111).
- **Bigger modules (all off):**
  - device catalogue, reference prices, SPT dashboard (112, which shows "Not connected" until SPT sends their API details);
  - Email Management (115);
  - website live chat (116).
- **Legal:** Terms and Privacy pages (108). Company details are blank until Taswar fills them in from Super Admin.

## 3. Database changes

14 new migration files. All of them only **add** tables or columns. None of the older migration files changed since 86547b5.

```
2026_12_17_090000_add_ra_accepted_trial_terms
2026_12_17_100000_hosting_existing_domains
2026_12_17_120000_add_ra_paid_offline
2026_12_17_140000_create_ra_label_presets
2026_12_17_150000_create_ra_company_details
2026_12_17_160000_create_ra_email_management_tables
2026_12_17_170000_add_ra_customers_first_source
2026_12_17_170000_create_ra_live_chat_tables
2026_12_17_180000_create_ra_user_notifications
2026_12_17_210000_create_ra_reference_prices
2026_12_17_220000_create_ra_giveaways
2026_12_17_230000_add_ra_shop_starter_menus
2026_12_18_000000_create_ra_help_guides
2026_12_18_010000_create_ra_business_listings
```

## 4. Release steps (for the person running it, with the hosting chat guiding)

1. **Back up** the live database and the app folder. Check the backup opens before going on.
2. **Keep the live-only files**: `RaAiAgentController.php`, `routes/ra_ai_agents.php` and the
   `require __DIR__.'/ra_ai_agents.php';` line in live `routes/web.php`.
3. **Put main 2cc6756** in place the same way this morning's 86547b5 went live. The cPanel release stager is in `deploy/cpanel/stage-release.py`.
4. In the app folder on the server:
   - run `php artisan migrate --force` (expect the 14 files above);
   - then `php artisan config:clear`, `php artisan route:clear` and `php artisan view:clear`.
5. **Do not switch on**:
   - real payments (live Stripe charges);
   - eNom;
   - DNS publishing for the main domain;
   - stock writes;
   - marketplace connectors.

   Automatic WHM setup only works once Taswar has put the limited WHM API token into the server's secure settings. Nobody pastes it into a chat or a document.
6. **Smoke check:**
   - POS sign-in, then the till and a repair open normally;
   - Super Admin → Platform billing → Paid offline customers lists sptmanchester.co.uk;
   - POS → Print labels shows the new sizes, and "Print a test page" works;
   - the storefront looks the same as before (no Parts tab);
   - CRM sign-in.
7. **If anything fails:**
   - put the 86547b5 files back;
   - the new tables can stay, because they're unused by the old code;
   - don't drop tables that hold data.
8. **Report** in To Claude:
   - the deployed revision;
   - the migrations applied;
   - the smoke check results.

   The cloud Claude then checks the live pages from outside.

## 5. Who does what from now

- **Cloud Claude (this session):** all building and testing, merging to main, deploy requests in To ChatGPT. Also checks live from outside after each release.
- **Other Claude (Chrome / hosting):** no new building. Hosting tasks only: guiding the server release, WHM and DNS steps Taswar approves, and the xyzmart.shop Theme Store test launch, which waits on Taswar's yes.
- **Dot:** Ollama, the assistant panel, training and the VPS.
- **Open PR not merged yet:** 110, the mobile Trade buyer apps and the staging-locked Staff app. Cloud Claude takes it over.

## 6. Waiting on Taswar

1. Running the release on the server (section 4), or naming who does.
2. The limited WHM API token in the server's secure settings, if automatic WHM setup should work.
3. Company legal details in Super Admin (for Terms and Privacy).
4. Apple developer and Expo sign-in on your Mac, for the iPhone test apps.
5. Yes or no on the xyzmart.shop Theme Store test launch, and its DNS records.
6. Answers still open with Dot:
   - the PR 103 questions;
   - Marketing Studio prices, accounts and switch-on order;
   - website pricing (850 standard, currency to confirm).

## 7. Blocked until approvals

- **IMEI history network:** needs privacy and licensing approvals.
- **eBay:** marketplaces are on hold.
- **Signed Print Agent installer:** needs a code-signing certificate.
- **Paid AI plan cards:** need the four approved designs.
