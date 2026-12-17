# Signup auto-setup: POS on pos.<domain> for domains in the reseller account (16 Dec 2026)

Owner's plan (15 Dec): a customer signs up, brings or buys a domain, gets hosting under the reseller account,
and the POS is set up automatically at `pos.<domain>`. This batch covers domains that are **already** in the
reseller account. Buying domains (eNom) is not included.

## Flags
| Env | Default | Meaning |
|---|---|---|
| `RA_HOSTING_AUTOSETUP_ENABLED` | false | Shows the optional domain field at `/start-trial` and queues setups |
| `RA_HOSTING_DRIVER` | manual | `manual` only records the setup and its steps for an operator |
| `RA_HOSTING_OWN_DOMAINS` | the platform domain | Our own domains; never accepted as a shop's domain |

## Journey
1. `/start-trial` asks for "Your domain, if you have one with us" (optional). Signup works the same without it.
2. When the shop is created, and the domain is in **Super Admin > Signup auto-setup > Domains in the reseller
   account** (added by hand, or read from the reseller account by a driver that can list them), the app:
   - adds the Shop POS address `pos.<domain>` for the shop and its main branch, **switched off**;
   - records a setup (`ra_hosting_setups`) and hands it to the driver once.
3. Manual driver: the setup waits in Super Admin with five steps (hosting for the domain, subdomain and folder,
   install package, DNS and SSL, check the sign-in page). "Mark done" switches the address on.
   An automatic driver returns done and the address switches on by itself.
4. The welcome page says the POS is being set up at `pos.<domain>`, or that it is ready.

Refused (no setup, signup still completes): unknown domains, our own domains, a `pos.` address another shop
holds, or a domain another shop uses for its website. A driver error marks the setup failed; the signup is
never affected. One setup per signup and per address, however many times provisioning is retried.

## Adding an automatic driver later
Implement `App\Services\Hosting\RaHostingDriver` (`domains()`, `setUpPos()`), register it in
`config/ra_hosting_setup.php` under `drivers`, and keep its credentials in the server `.env` only.
It must be safe to call again for the same setup. Switching one on needs the owner's approval.

## Not included (needs the owner's approval)
- Buying or transferring domains, and any call to WHM, cPanel, DNS or eNom.
- Moving the customer's email, the "coming soon" page and the testweb./main-domain website steps.

## Data and rollback
Migration `2026_12_16_170000_create_ra_hosting_setups`: adds `ra_trial_signups.domain` (nullable),
`ra_reseller_domains`, `ra_hosting_setups`. Checked up, down and up again on MySQL 8 and MariaDB 10.6.
Rollback: set the flag off; `migrate:rollback --step=1` drops only these. Shop POS address rows it created stay
(switched off unless marked done) and can be switched off in Super Admin > Shop POS addresses.

## Tests
`tests/Feature/RaHostingAutoSetupTest.php`: recognised domain with a fake driver, manual driver and operator
"Mark done" (super admin only), unknown/own/taken domains, off by default, driver failure, domain list.
