# Deploy guide: signup for shops whose domain is already in WHM (PR 103)

For a person to run on the live server (the phonelabs cPanel account, app folder `~/repair-access`).
Everything new stays **off** until step 7, and then it only acts for the pilot domain.
eNom and "Go live to main domain" stay off throughout. Never put the WHM token in Git, Drive or chat.

## 0. Before you start

- **Order:** deploy trial billing (PR 102) first if it is going live too. Both change four of the same
  files (`RaTrialSignupController.php`, `RaTrialSignup.php`, `welcome.blade.php`, `.env.example`).
  - If PR 102 is already live: merge PR 102 into `main`, then merge PR 103 into `main` (it merges
    cleanly; tested together, 2,337 tests pass) and copy the files below **from `main`**.
  - If PR 102 is not live: copy the files below from the PR 103 branch
    `claude/existing-domain-signup-20261217`.
- You need a terminal on the server (cPanel > Terminal, or SSH). File Manager works for copying files;
  the `php artisan` steps need a terminal.

## 1. Back up

```bash
cd ~
B=~/backups/whm-signup-$(date +%Y%m%d-%H%M%S); mkdir -p "$B"
cd ~/repair-access
tar czf "$B/files.tgz" .env routes/web.php routes/console.php app config resources/views database/migrations
php artisan db:show >/dev/null 2>&1   # optional: confirms the app can reach the database
mysqldump --single-transaction "$(grep ^DB_DATABASE= .env | cut -d= -f2)" -u "$(grep ^DB_USERNAME= .env | cut -d= -f2)" -p | gzip > "$B/db.sql.gz"
ls -la "$B"   # db.sql.gz must be more than a few KB
```

## 2. Copy the files (26 files, all under `~/repair-access/`)

New files (did not exist before):

```
app/Http/Controllers/RaEnomController.php
app/Http/Controllers/RaHostingPublishController.php
app/Services/Domains/RaEnom.php                  (new folder Domains)
app/Services/Hosting/PublicNetProbe.php
app/Services/Hosting/RaCpanelProvisioner.php
app/Services/Hosting/RaNetProbe.php
app/Services/Hosting/WhmHostingDriver.php
app/Services/RaExistingDomainSetup.php
app/Services/RaHostingPublish.php
config/ra_enom.php
database/migrations/2026_12_17_100000_hosting_existing_domains.php
resources/views/ra/admin_enom.blade.php
resources/views/ra/website/main_domain.blade.php  (new folder website if missing)
routes/ra_enom.php
routes/ra_hosting_publish.php
```

Changed files (replace the live copy):

```
app/Console/Commands/RaHostingSetupRun.php
app/Http/Controllers/RaHostingSetupController.php
app/Http/Controllers/RaTrialSignupController.php
app/Services/RaHostingAutoSetup.php
app/Services/RaThemeShop.php
app/Services/RaTrialSignup.php
app/Support/RaFrontendSites.php
config/ra_hosting_setup.php
resources/views/ra/admin_hosting_setup.blade.php
resources/views/ra/site/signup.blade.php
resources/views/ra/site/welcome.blade.php
```

## 3. Two small edits (do not replace these files: live has lines the repo lacks)

`routes/web.php`: find the line `require __DIR__.'/ra_hosting_setup.php';` and add right under it:

```php
require __DIR__.'/ra_hosting_publish.php';
require __DIR__.'/ra_enom.php';
```

`routes/console.php`: add at the very end:

```php
// Signup for existing domains: re-checks ownership proof, DNS and certificates. Does nothing while auto-setup is off.
\Illuminate\Support\Facades\Schedule::command('ra:hosting-setup')->everyFifteenMinutes()->withoutOverlapping(30);
```

## 4. Database update and caches

```bash
cd ~/repair-access
php artisan migrate:status --pending     # expect only 2026_12_17_100000_hosting_existing_domains
                                         # (plus 2026_12_17_090000_add_ra_accepted_trial_terms if billing goes in now)
php artisan migrate --force
php artisan optimize:clear
```

The migration only adds columns to `ra_hosting_setups` and `ra_trial_signups` and new tables
`ra_hosting_publishes`, `ra_enom_settings`, `ra_domain_orders`. Nothing is dropped or renamed.

## 5. Check nothing broke (everything new is still off)

- `https://phonelabsburnley.co.uk`, `https://pos.phonelabsburnley.co.uk/login`,
  `https://pos.phonelabsburnley.co.uk/start-trial`, `https://superadmin.phonelabsburnley.co.uk/login` load.
- Signed in as Super Admin: Hosting setup page loads; `/admin/enom` loads and says eNom is off.
- `tail -50 storage/logs/laravel.log` shows no new errors.

## 6. WHM API token (only the owner does this)

1. WHM (reseller `utility2`) > Development > Manage API Tokens > Generate Token.
   Name it `repair-access-signup`. Untick "All features" and tick at least: List Accounts,
   View Account Summary, and the cPanel/"Login to cPanel as account owner" feature (WHM's `cpanel`
   API calls into the shop's account). Set an expiry if you like.
2. Copy the token once and put it straight into `~/repair-access/.env` with the File Manager editor:

```
RA_WHM_HOST=mi3-sr1.supercp.com
RA_WHM_USER=utility2
RA_WHM_TOKEN=<paste here>
RA_HOSTING_DRIVER=whm
RA_HOSTING_OWN_CPANEL_USERS=utility2,phonelabs
RA_HOSTING_PILOT_DOMAINS=sptmanchester.co.uk
RA_HOSTING_AUTOSETUP_ENABLED=false
RA_HOSTING_PUBLISH_ENABLED=false
RA_ENOM_ENABLED=false
RA_ENOM_REAL_REGISTRATIONS=false
```

3. `php artisan config:clear`, then test the connection (read-only):

```bash
php artisan tinker --execute="dump(app(App\Services\Hosting\WhmHostingDriver::class)->findDomain('sptmanchester.co.uk'));"
```

Expected: user `kwikfixphones`, type `addon`, docroot `/home/kwikfixphones/sptmanchester.co.uk`.
An HTTP 403 means a token permission is missing. AutoSSL for one account may need a permission a
reseller token does not have; if so the setup waits at the HTTPS step and Super Admin shows it.

## 7. Pilot on sptmanchester.co.uk

1. Set `RA_HOSTING_AUTOSETUP_ENABLED=true`, then `php artisan config:clear`.
   With `RA_HOSTING_PILOT_DOMAINS` set, every other signup keeps the central POS exactly as today.
2. Note the main site and mail before: `https://sptmanchester.co.uk` loads; `dig MX sptmanchester.co.uk`.
3. Do a trial signup at `https://pos.phonelabsburnley.co.uk/start-trial` with domain `sptmanchester.co.uk`.
   The kwikfixphones account's contact email is not the owner's, so either sign up with that email,
   or approve ownership in Super Admin > Hosting setup ("Approve ownership").
4. Super Admin > Hosting setup shows each step. Expected: `pos.sptmanchester.co.uk` (existing empty
   folder reused) and `testweb.sptmanchester.co.uk` created in the kwikfixphones account, DNS and HTTPS
   checked, "main site unchanged" OK.
5. Pilot checks to report: signup succeeds; running `php artisan ra:hosting-setup` again repeats
   nothing; a second shop signing up with the same domain is refused; both subdomains open over HTTPS;
   `https://sptmanchester.co.uk` and its MX record are the same as in step 2.

## Undo

- Turn it off: `RA_HOSTING_AUTOSETUP_ENABLED=false`, `php artisan config:clear`. Nothing else runs.
- Full rollback: `php artisan migrate:rollback --path=database/migrations/2026_12_17_100000_hosting_existing_domains.php --force`,
  restore files with `tar xzf "$B/files.tgz" -C ~/repair-access`, delete the 15 new files listed in step 2,
  `php artisan optimize:clear`. Database restore if ever needed: `gunzip -c "$B/db.sql.gz" | mysql ...`.
- Subdomains created in a shop's cPanel are not removed automatically; remove them in that cPanel if wanted.

## Next: Paid offline

After this guide, deploy the Paid offline change (`paid-offline-20261217.md`), which lists `sptmanchester.co.uk` as Paid offline so the pilot shop signs up without a card.
