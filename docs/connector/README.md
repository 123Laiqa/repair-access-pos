# Claude connector for Repair Access POS

Built 31 Dec 2026. **Off for every shop** until `RA_CLAUDE_CONNECTOR_SHOPS` names one. Nothing here is live.

A shop adds one connector to its own Claude account, signs in with its own POS login (password and two-step code) and runs the POS by typing or talking.

## The four rules

They live only in `pos/config/ra_eva_hands.php`. Eva reads them in the browser, the connector through `App\Services\AgentPro\HandsRules`. A test puts every save in the POS to both and fails if they differ.

| Group | What happens |
|---|---|
| 1. Looking, previews, drafts | Runs at once |
| 2. Prices, products, everyday records | Claude says what will be saved, the person says yes in the chat, Claude confirms with the reference it was given |
| 3. Payments, refunds, deletes, messages to customers, and anything not listed | Waits as a Yes/No card in the POS and the staff app. Only the same person's tap runs it, once, with exactly those details |
| 4. `person_only` | Never, even with a yes |

The connector is stricter in two places, never looser:
- One price in a price sheet runs at once for Eva, who hears it. Claude asks first.
- `person_only` in `pos/config/ra_connector.php` adds a customer's device passcode, saved website logins, service keys shown on screen, live help, printer and customer-link addresses.

Every page and save, its group and whether Claude can do it: [pos-pages.md](pos-pages.md). Make it again with `php artisan ra:connector-pages`.

## How it is made

- **Tools:** 19. Ten only look, nine prepare or save. `find_pos_pages`, `open_pos_page`, `prepare_pos_form` and `prepare_pos_job` reach the rest of the POS.
- **Saving goes through the POS's own route as that person** (`Connector\Runner`), so role, named role, branch, plugin, Privacy Lock and validation apply by themselves.
- **One shared address** for all shops, on the staff POS address. The login says which shop it is. An address per shop would need its own sign-in set-up, and shop-branded addresses go through a forwarder that can drop the sign-in header. One address also suits a later public listing.
- **Sign-in:** OAuth with PKCE S256, dynamic client registration, protected resource metadata, 60-minute keys, renewal keys that change each time. Only hashes are stored. A client ID metadata document is not offered; Claude accepts either.
- **Ends at once** on Disconnect, a changed password or role, a login switched off, a suspended shop, or the owner's switch.
- **What Claude is told:** "Let Claude see customer details and sales" starts on when an owner first turns Claude on (owner's answer, 31 Dec 2026: "Yes, let Claude see them"). The page says so beside Turn on, before the owner presses it. The owner can turn it off, before or after, and that choice stays when the connector goes off and on. For ChatGPT it starts off. Off: selling prices and the POS's own wording only. On: what that person can see. Keys and private links are removed either way.
- **Log:** person, tool, page and outcome. No customer details, prices or words typed.
- **ChatGPT:** its own off-by-default adapter uses the shared authentication, roles, approvals and log. The initial tool allowlist and exact callback configuration, local package draft and separate release gates are in [the ChatGPT pilot guide](chatgpt/README.md). Neither public publication nor a real ChatGPT account has been verified.

## What Claude can't do yet

- **Files and photos** (imports, repair photos, media): it gives the link to the page. Custom connectors can't carry files.
- **Files to download** (PDF, CSV, labels): it gives the link.
- **Anything with a password, PIN or code to type**, such as adding a staff login: the person does it on the page.
- **Connecting Google, accounting, marketplaces and similar:** it gives the link.
- **Buttons that work only by script in the browser:** Claude uses the save behind them (`get_pos_job`). It reads the needed boxes from the POS code. A few complex screens may take more than one try, and the POS refuses anything wrong.
- **The two-step code on the most protected jobs** (staff, privacy lock): the card asks for a new code. In the staff app these say to use the website.

## Tested

Made-up shops only.
- 35 tests in `pos/tests/Feature/Connector`: the four rules, roles, branches, another shop, expired and reused approvals, repeats, disconnecting, a login switched off, sign-in, both sides of the see switch, the staff app.
- The first 34 of them also on MariaDB 10.11.
- An end-to-end run with the official MCP client and a real browser: connect, ask a price, change it, book a repair, find a customer, make a sale after a tap, a return that waited and was declined, disconnect.
- Full suite result: see the QA tracker.

**Not tried:** a real Claude account, Claude's own servers calling the live address, the staff app on a real phone (only that it compiles, and its server part).

## Before it can work live: the hosting's visitor check

On 31 Dec 2026 an automated POST to `/mcp` on the live POS address was refused with 403: "Access denied by Imunify360 bot-protection. IPs used for automation should be whitelisted". Reading addresses with GET was fine. That call came from a cloud session, not from Claude's connector servers, so it shows the check is active, not how it treats Claude.

Allow **160.79.104.0/21** (Anthropic's published range) in Imunify360 for the POS address. Allow only that range; do not switch the protection off. Changing the hosting needs the owner's yes.

## Release

1. Merge the branch and release as usual. One migration, `2026_12_31_220000_create_ra_connector`: six new tables, nothing changed.
2. Set `RA_CONNECTOR_URL` to the staff POS address, with https and no slash at the end. Leave `RA_CONNECTOR_LOOPBACK` unset.
3. Allow the range above on the hosting.
4. With the owner's yes, set `RA_CLAUDE_CONNECTOR_SHOPS` to the ZZ Test Shop Claude id only, and clear the config cache.
5. Check without a login: `/.well-known/oauth-protected-resource/mcp` answers 200 and its `resource` is exactly the address plus `/mcp`. A POST to `/mcp` answers 401, not 403.
6. In the test shop: Plugins, Connect Claude, Turn on. Add the connector in a real Claude account and repeat the end-to-end run.
7. The staff app's new screen comes with the next app build. Until then the card is in the POS.

## Undo

- **At once:** `RA_CLAUDE_CONNECTOR_SHOPS=0` and clear the config cache. Every connector address answers 404.
- **Code:** revert the merge.
- **Tables:** `php artisan migrate:rollback --path=database/migrations/2026_12_31_220000_create_ra_connector.php`. Use the `--path`: without it, everything from the same release is rolled back. It ends all connections and removes the log. What shops saved stays in their own records.
- **Hosting:** take the range off the allow list.
