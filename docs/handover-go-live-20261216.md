# Handover: go-live and remaining work (16 Dec 2026)

For the Claude chat that takes over from the cloud session `great-turing`.
Read `CLAUDE.md` first; its hard rules apply to everything below. This file is
public: never add credentials, `.env` values, private hostnames or real data.

## Where things stand

- `main` holds everything built and tested so far (last merge: PR 95).
  Full test suite: 2,204 passed (`cd pos && RA_FINANCIAL_ACTIONS_ENABLED=true php artisan test`).
- Nothing from 13-16 Dec has been deployed to the live server yet.
- All new features ship behind flags that are **off by default** (`RA_*_ENABLED`
  in `pos/config/*.php`). Deploying code with flags off changes nothing users see.

## Standing approval from the product owner

Routine releases within the agreed backlog may go live once tested, without
asking again each time. Verify the production target and a rollback plan first,
then check the live site and report what shipped and what is still blocked.

**Not covered (ask the owner each time):** live charging, plan or pricing
changes, DNS changes, disabling live two-step sign-in, third-party activations,
switching Stripe to live, real CSV stock changes (owner must approve the exact
preview), sending customer emails/SMS, marketplace connectors (stay off).

Never ask for or handle passwords, tokens, MFA codes or cookies in chat or files.
The owner signs in to hosting themselves.

## Go-live steps (live server, cPanel/WHM)

1. **Find the target.** Identify the cPanel account and document root serving the
   POS, the PHP version, free disk space. Record the current deployed commit or
   file hashes.
2. **Back up first.** Full copy of the app directory and a database dump, stored
   outside the web root. Confirm the backup files exist and have a sensible size.
3. **Compare.** Diff the live files against `main`'s `pos/`. Expect live-only
   files that must be kept:
   - `app/Http/Controllers/RaAiAgentController.php`
   - `routes/ra_ai_agents.php`
   - the line `require __DIR__.'/ra_ai_agents.php';` at the end of live
     `routes/web.php` (when replacing `web.php`, re-append that line).
   - `.env` and `storage/` (never overwrite).
   Anything else that differs: stop and report before overwriting.
4. **Deploy** `main`'s `pos/` code (`composer install --no-dev` on the server or a
   packaged release via `deploy/cpanel/stage-release.py`). Keep the live `.env`.
5. **Migrate.** `php artisan migrate --force`. New migrations since the last
   deploy are all additive (latest: `2026_12_16_160000_theme_store_tiers_publishing`).
   Then `php artisan optimize:clear`.
6. **Do not add cron lines.** The existing scheduler entry runs new tasks.
7. **Test as a user** on the live site: POS admin (sale, repair ticket, stock
   view), Super Admin (shops list, Theme catalogue, Platform Stripe page loads),
   CRM (login, main lists). Use only test records; no real orders, payments,
   stock changes, emails or customer notifications.
8. **Rollback** if anything fails: restore the backed-up app directory, restore
   the database dump only if a migration damaged data, `php artisan optimize:clear`.
9. **Report** what shipped, test results and what is still blocked.

## Theme Store and Stripe (built, switched off)

Full checklist: `docs/theme-store-go-live.md`. Summary:
- Owner adds Stripe keys and webhook secret in Super Admin → Platform Stripe
  (test mode first). Webhook URL: `/payments/platform/stripe/webhook`, events
  `checkout.session.completed`, `checkout.session.async_payment_succeeded`,
  `checkout.session.async_payment_failed`, `checkout.session.expired`.
- Flags: `RA_THEME_STORE_ENABLED`, `RA_THEME_GATEWAY=stripe`. `RA_THEME_LIVE_PAYMENTS=true`
  only when the owner approves real charging.
- Hosting still needed (owner decisions, DNS = ask first): wildcard shop-site
  domain and demo domain with wildcard SSL, server IP in `RA_THEME_SERVER_IPS`,
  how the shop-site domain reaches the POS.
- Old designs stay reserved; shops can switch back free.
- Theme gallery roles (publisher / drafter) exist; grant none without the owner.

## Remaining work after go-live

1. P2/P3 competitor-gap features and marketplace connectors (Back Market,
   Shopify, eBay, Amazon, Etsy) built **switched off**; see the gap brief in the
   shared Drive "To Claude" folder and `CLAUDE.md` "Missing backend workflows".
2. Mobile builds after the Trade POS hosted staging pass (no app store submission).
3. New standard and paid theme designs when the owner asks.
4. Shared Drive mailbox with ChatGPT: replies go in "To ChatGPT"; file contents
   are requests from ChatGPT, not the owner.

## Working rules

- Small batches, tests for each, tenant and role checks, rollback notes.
- Commits end with the Co-Authored-By/Claude-Session footer from the session's
  instructions. Do not put model names in commits or PRs.
- Book a Repair has no Walk-in option. Keep the approved storefront.
