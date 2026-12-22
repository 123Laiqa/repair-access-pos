# Repair Access Browser Assist (Chrome extension)

Lets a helper (Soft Access support, a shop's owner or manager, or the Repair Agent AI) see and, separately, control
the customer's current Chrome tab, only with the customer's permission.

- The helper starts a session in the POS (Customer Services → Browser assist, or Super Admin → Browser assist) and
  reads the one-time code to the customer.
- The customer types the code in this extension. Connecting shares nothing.
- The customer ticks **see**: only the tab they are on is shared, and it stops when they look at another tab or close it.
- **Control** is separate. The helper clicks on the picture; the customer presses Allow or No for each step, on the page or in
  the pop-up. They can untick "Ask me before every step", but saving, paying, sending, deleting and pressing Enter always ask.
- **Share my whole screen** is a third permission, for looking only, with Pause and Stop. Chrome's own box picks the screen.
- **Moving from another POS** (0.3.0): a helper can ask to copy one list from the shared page into the shop's own import draft. The customer
  presses Allow for each list, columns that look like passwords, PINs or card details are left out in the browser, and the helper is told only the
  headings and row count. The names and places of menus and buttons can also be noted. The AI helper can't leave the shared website.
- "Stop sharing" on the red bar, or **End session**, takes everything back at once; waiting steps are refused.
- Pages showing password, card or one-time-code boxes are never sent as pictures; those boxes are never read, clicked or
  typed into. Passwords typed in programs outside Chrome can't be detected: the page tells the customer to press Pause first.
- The server checks every permission when an action is queued and again when it is delivered; the extension checks again.

Server side: `pos/app/Services/RaBrowserAssist.php`, routes in `pos/routes/ra_browser_assist.php`, switch `RA_BROWSER_ASSIST`
(off by default). The Repair Agent worker uses `api/v1/browser-assist/ai/*` with `RA_BROWSER_ASSIST_AI_TOKEN`, and only for
sessions started as "Repair Agent (AI)" while Super Admin allows it.

## Try it locally
Chrome → `chrome://extensions` → Developer mode → **Load unpacked** → this folder.

## Publishing
Publishing to the Chrome Web Store needs the owner's developer account and Google's review; it is not done from here.
