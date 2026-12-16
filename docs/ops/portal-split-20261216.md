# Portal split: POS and Super Admin on separate addresses (16 Dec 2026)

Code: `config/ra_portals.php`, `App\Support\RaPortalHosts`, `App\Http\Middleware\RaPortalBoundary`.
Everything here is off until `RA_PORTAL_SEPARATION=true`. Nothing in this note has been done on any server.

## What the switch does
| Address | Opens | Sign-in cookie |
|---|---|---|
| Staff host (`RA_STAFF_HOST`) | `/`, sign-in, two-step, password reset, support, `/pos/*`, `/pending`, `/register`, trade workshop apply, verified wholesale images, support hand-off from the CRM. With `RA_TRIAL_ON_STAFF_HOST=true` also `/start-trial/*` and `/welcome`. | `__Host-repair_access_staff` |
| Operator host (`RA_OPERATOR_HOST`) | `/`, sign-in, two-step, password reset, support, `/admin/*` (Super Admin). Only `super_admin` accounts. | `__Host-repair_access_operator` |
| Service hosts (`RA_SERVICE_HOSTS`) | `/api/v1/*`, `/payments/*` (webhooks), `/storage/*`, `/up`, trade workshop apply | none |
| Any other address | 404, except a shop customer's `storefront/account/*` | default |

Shop-branded POS addresses served through the origin upstream keep their existing rules and never open the trial signup.

## Settings for the Phone Labs Burnley setup
```
RA_PORTAL_SEPARATION=true
RA_STAFF_HOST=pos.<main domain>
RA_OPERATOR_HOST=superadmin.<main domain>
RA_SERVICE_HOSTS=<origin upstream host>,pos.<main domain>
RA_TRIAL_ON_STAFF_HOST=true      # only once the owner has approved trial signups going live
```
- Both portal hosts must be valid, different domain names, or every request returns 503 (fails closed).
- Before switching on, list every address that Stripe, SumUp, Dojo, the CRM and shop websites call (webhook settings
  in each dashboard, `CRM_*` base URL, storefront API base URL). Each one must be in `RA_SERVICE_HOSTS`, or those
  calls start returning 404. If unsure, keep `pos.<main domain>` in the list, as above: it only opens signed
  webhook and API paths.
- The CRM's "open POS for support" link must use the staff host.
- Switching on signs everyone out once (new cookie names). Tell staff before.
- `__Host-` cookies need HTTPS on both hosts.
- The static sales site sends "Start free trial" to `https://pos.<main domain>/start-trial`, so that path needs
  `RA_TRIAL_ON_STAFF_HOST=true` (and `RA_TRIAL_SIGNUP_ENABLED=true`). The marketing pages (`/pricing`, `/features`,
  `/demo`) stay with the static site and are 404 on the staff host.

## Order on the server (gotcha 1 in the handover)
1. Back up the app, database and `.env`.
2. Point the `pos.` and `superadmin.` document roots at the app's `public/` folder (not `public_html`).
3. Set the env values above, `php artisan config:clear` then `config:cache`.
4. Check: `pos.` sign-in and `/pos`; `superadmin.` sign-in and `/admin`; a Super Admin account is refused on `pos.`
   and a shop account on `superadmin.`; a test webhook from each payment dashboard; CRM support hand-off.
5. Only then put the static sales site in `public_html` for the main domain.

## Rollback
Set `RA_PORTAL_SEPARATION=false` and clear the config cache. The single-address behaviour returns unchanged.
If the document roots were moved, point them back at the previous folder.

## Tests
`tests/Feature/RaPortalTrialSignupTest.php` (trial on the staff host, closed on every other host, off by default),
`tests/Feature/RaIdentityAccessTest.php` (portal paths and two-step).
