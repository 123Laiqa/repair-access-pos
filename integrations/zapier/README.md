# Repair Access app for Zapier

Lets a shop connect its Repair Access POS to Zapier (built 15 Dec 2026, batch 13). Private until published.

## What it offers
- Triggers (instant, by REST hooks): New Customer, New Repair, Repair Status Changed, Sale Completed.
- Action: Create Customer (finds the existing customer with the same email or phone instead of making a duplicate).
- Search: Find Repair (by RA-R123 or the tracking reference).

## How a shop connects
1. In the POS, Integrations > New key, choose "Zapier (customer number only)" or "Zapier, including customer names, phones and emails".
2. In Zapier, pick Repair Access and enter the POS address (https://pos.their-domain) and the key.
3. Revoking the key in the POS removes every hook Zapier added with it.

## POS switches (staging first)
RA_WEBHOOKS=true, RA_SHOP_API_KEYS=true, RA_ZAPIER=true, then run migrations and `php artisan ra:platform-run` every minute or so (the same command that sends webhooks).
Hooks are only accepted for hooks.zapier.com addresses.

## Publishing (Repair Access owner's steps, not done by Claude)
1. A Zapier developer account (free) at developer.zapier.com.
2. `npm install -g zapier-platform-cli`, `zapier login`, then in this folder `npm install` and `zapier register "Repair Access"` (first time only).
3. `zapier push` uploads a private version; invite shops to test it with `zapier users:add`.
4. Public listing in Zapier's app directory needs Zapier's review and their terms accepted.

## Tests
`npm test` (or `node --test test/*.test.js`) runs the app against a fake Zapier `z` object with Node's own test runner; no packages are needed.
The POS side is tested in pos/tests/Feature/RaZapierApiTest.php.
