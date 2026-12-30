# Live chat on the shops' test websites (30 Dec 2026)

Built and tested on a branch. NOT released; no live setting changed.

## Finding

Live chat was not only switched off. On 8 reachable test websites it was not on (no chat script; the status address
answered 404). The message path to the shop's own POS already worked, but switching on alone would have shown:

- on phones, the chat button covering "Add to basket" on product pages;
- the chat button floating over the open menu;
- no chat on the confirmation pages, the search pages (/repairs, /branches, /shop) or the trade website;
- chat text in capitals on two designs (tech-superstore, urban-fix);
- chat on a shop's main website too, wherever the POS serves it.

## Changes

- `ra/live_chat/widget.js`: the button moves above any bar fixed to the bottom of the screen, hides while a menu,
  basket drawer or pop-up covers its place, and keeps its own letter case.
- `ra/live_chat/_tag.blade.php`, included by one line in the three payment confirmation pages, the SEO page and the
  trade website page.
- `RA_LIVE_CHAT_TEST_ADDRESSES_ONLY` (new, off by default): chat only on testweb and preview addresses.
- A preview-only address shows no chat button (it refuses every message).
- `deploy/cpanel/live-chat-shops.php` and `ra-release.sh` actions `livechatcheck` / `livechaton` / `livechatoff`.

No migration. Owner, 30 Dec: admins answer first and Eva starts off; a shop hands her work later in its own settings.
So `livechaton` sets Eva and AI replies to off for each shop it switches on (and says what they were).

## Tests

- `RaLiveChatTest`: 24 passed, 3 new (own shop only, reply reaches visitor, another shop and its website get 404;
  test addresses only; extra pages carry the chat only when on).
- Full suite after merging main (30 Dec test website release): 3644 passed, 1 skipped, none failed (needs
  `python3 website/posweb/build.py` first in a fresh checkout).
- Browser, made-up shops and catalogue, signed website route: all 42 designs and the standard page at 390, 320 and
  1366 wide, on home, repair, buy, sell and accessories: button shown, not hidden or displaced, no fixed bar covered.
  Phone product pages: "Add to basket" clear on 42 designs (phonelabs-v3 has no such bar). Open menu: button hidden
  on 42; on phonelabs-v3 the menu is a short drop-down that does not reach the button.
- Browser, two windows: visitor on a phone, owner replies in the POS inbox, reply arrives. The Repair Agent corner
  window and AI view list the chat for that shop; the other shop sees nothing.

Not tested: a real phone, the live server, a real shop's catalogue, later booking steps screen by screen.
The button can pass over ordinary page content (for example a heart icon) while scrolling; scrolling clears it.

## Not covered

- SPT Manchester `testweb` and `testweb1` to `testweb9` are hand-built pages that do not go through the POS, so no chat
  can appear or arrive there. That needs separate work.
- The older static copy in `website/testweb.phonelabsburnley.co.uk` does not serve the chat addresses either.

## Switch-on (for Main chat, after release)

Shops (the signed test websites in `RaLocalPostcodeLookup`; confirm against the list being delivered):

| id | Shop | Test website |
|---|---|---|
| 3 | Phone Labs | testweb.phonelabs.co.uk |
| 19 | 5G Connect | testweb.5gconnect.co.uk |
| 20 | HEX Halifax | testweb.hexhalifax.co.uk |
| 21 | iFix Repairs | testweb.ifixrepairs.co.uk |
| 22 | Mobile Whiz | testweb.mobilewhiz.co.uk |
| 26 | Top Mobile Repair | testweb.topmobilerepair.co.uk |
| 27 | Mobile Booth Sheffield | testweb.mobileboothsheffield.co.uk |
| 31 | Fone Hut | testweb.fonehutoldham.com |
| 39 | ICanFix | testweb.icanfix.co.uk |
| 42 | iFix Screens | testweb.ifixscreens.uk |
| 43 | We Repair Any Phone | testweb.werepairanyphone.co.uk |

1. Release the branch.
2. `switches` action with `RA_LIVE_CHAT_TEST_ADDRESSES_ONLY=true`. (`RA_LIVE_CHAT_ENABLED=true` was set on 18 Dec.)
   A shop that already shows chat on a main website would stop showing it there; step 3 shows who that is.
3. Put `3,19,20,21,22,26,27,31,39,42,43` in `~/ra-release-control/live-chat-shops`; run `livechatcheck`.
   It changes nothing. Note each shop's "Eva replies" value and check the names match the table. A shop whose chat
   button is already on is not changed by step 4: if its Eva value is not "no", tell the owner.
4. Run `livechaton` with the same file. Each switched shop starts with Eva off. It prints the ids it changed; keep that line.
5. Open each test website and check the button shows. Send no message to a real shop.

**Admins answering (check at delivery).** Staff read and answer in POS → Live Chat, or from "Website chats" beside the
Repair Agent. Owners see every branch; managers, cashiers and technicians see the branches they are assigned to. There is
no phone alert, so keep the POS open.

**Handing work to Eva later (shop owner only).** POS → Website management → Site settings → Website chat → "Can Eva
reply?" → "Ask me first", or "Yes, by herself" and tick prices, booking page or opening hours → Save website chat.
"No. My team answers every chat" takes it back. She uses only what is on the website; other questions stay with staff.

Owner's own way, one shop: POS → Website management → Site settings → Website chat → tick "Show the chat button on my
websites" → Save website chat. Leave "Can Eva reply?" on No.

Undo: put only the ids that step 4 changed in the control file and run `livechatoff`. Chats already received stay.
To undo the address limit, `switches` with `RA_LIVE_CHAT_TEST_ADDRESSES_ONLY=false` (or `switchesundo` straight after
step 2). Do not turn `RA_LIVE_CHAT_ENABLED` off to undo this: it affects every shop.

Code rollback: revert the commit. No data to restore.
