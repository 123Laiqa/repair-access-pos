# Theme Store test launch on xyzmart.shop: DNS and setup plan (17 Dec 2026)

Status: prepared, nothing changed on the server or in DNS yet.

## What hosting.com says about xyzmart.shop (Orbi, ticket VNM-307-38985, 17 Dec 05:08 UTC)
- It is an active child cPanel account (user `xyzmart`) under the Reseller 100 login, on the same server as the Burnley POS.
- It holds over 20 GB of files, databases and mail, 53 subdomains and 16 mailboxes.
- So the test must only ADD new names and a new folder and database. Nothing existing is touched.

## DNS records to add (3, all new)
| Name | Type | Points to | Why |
|---|---|---|---|
| themestore.xyzmart.shop | A | 68.66.200.207 | The test Theme Store app (POS admin + Super Admin catalogue) |
| *.demo.xyzmart.shop | A | 68.66.200.207 | One public demo per design: <design>.demo.xyzmart.shop |
| *.sites.xyzmart.shop | A | 68.66.200.207 | Each sample shop's test site: <shop>.sites.xyzmart.shop |

68.66.200.207 is the address xyzmart.shop already points to (public lookup 16 Dec). Re-check it on the cPanel home page before adding.
In cPanel these are made by adding three subdomains (themestore, *.demo, *.sites), all with the same document root; cPanel adds the A records itself. TTL 3600.

## Left unchanged
xyzmart.shop and www, all MX / mail / SPF / DKIM records, the 53 existing subdomains, the 16 mailboxes, the existing site files and databases.
Check first that none of the 53 existing subdomains is already called themestore, demo or sites.

## HTTPS
- themestore.xyzmart.shop: AutoSSL, normal.
- Wildcards: AutoSSL can only cover *.demo / *.sites if the server answers DNS for xyzmart.shop (DNS check). Confirm in cPanel Zone Editor / nameservers. If not, fall back to one certificate per demo host (25 names) or test demos on paths (themestore.xyzmart.shop/theme-demo/...), which the app already supports.

## App install (isolated from the Burnley POS)
- Folder: /home/xyzmart/themestore-test (outside public_html). Document root for all three subdomains: themestore-test/pos/public
- New MySQL database and user in the xyzmart cPanel (own data, empty).
- Package: theme-store-test-build.zip in this folder (branch claude/xyzmart-theme-store-test-20261217, with vendor, no dev packages).
- .env (secrets typed on the server only, never here):
  APP_ENV=staging, APP_DEBUG=false, APP_URL=https://themestore.xyzmart.shop, APP_KEY=(php artisan key:generate)
  DB_CONNECTION=mysql, DB_DATABASE / DB_USERNAME / DB_PASSWORD = the new test database
  MAIL_MAILER=log (no email leaves the server)
  RA_THEMES_ENABLED=true, RA_THEME_SHOP_ENABLED=true, RA_THEME_STORE_ENABLED=true
  RA_THEME_GATEWAY=simulated, RA_THEME_LIVE_PAYMENTS=false, RA_THEME_GOLIVE_ENABLED=false
  RA_THEME_DEMO_DOMAIN=demo.xyzmart.shop, RA_THEME_SITES_DOMAIN=sites.xyzmart.shop
  No Stripe keys, no eNom, no hosting auto-setup, no stock writes.
- Commands: php artisan migrate --force; php artisan ra:theme-store-demo-seed (3 sample shops, refuses any database with real shops); php artisan repair-access:create-admin <test admin email>

## Checks to run (from Dot's note)
Gallery and demo on desktop and phone with a sample shop's logo, branch, address and contact; standard design included with the licence; exclusive design marked Sold after the rival sample shop buys it; second claim blocked; simulated checkout only; preview install only on <shop>.sites.xyzmart.shop.

## Roll back
Remove the three subdomains (removes their A records), delete themestore-test folder and the test database. Nothing else was changed.

## Where it stands (17 Dec 2026)
- DNS: the 3 A records (themestore, *.demo, *.sites -> 68.66.200.207) are added on the xyzmart.shop zone and checked.
- Account clean-up (owner's yes, 17 Dec): the old site folders, subdomains, parked domain, databases and mailboxes on the xyzmart cPanel were removed, with no backup, at the owner's request. The account now uses about 0.3 GB of its 20 GB quota.
- Install: not done yet. It needs this branch uploaded to /home/xyzmart/themestore-test (with `composer install --no-dev`), a new MySQL database, the .env above typed on the server, then the commands in this plan. A person (the owner or Dot) runs it; Claude can't upload to or run commands on that server.
- The build zip (about 485 MB, vendor included) is too big for git; build it from this branch with `composer install --no-dev --optimize-autoloader` in pos/.

## Install route (18 Dec 2026)
- The owner saved a cPanel API token for the xyzmart account as a network secret; a read-only check on 18 Dec worked (account xyzmart, main domain xyzmart.shop, no subdomains yet).
- `.cpanel.yml` now picks the script by account: phonelabs runs `ra-release.sh` exactly as before; xyzmart runs `deploy/cpanel/xyzmart-install.sh`.
- On xyzmart: a cPanel Git repo at ~/themestore-repo tracks the public branch; the action (probe | install | status) is written to ~/themestore-control/action, then a deployment runs it. Logs: ~/themestore-logs.
- The script creates the test database/user itself and writes the generated password only into the server `.env`. Sample-shop logins go to ~/themestore-test-logins.txt (mode 600), never into a log.
- Subdomains themestore, *.demo, *.sites are added with the document root themestore-test/pos/public after the first install.
