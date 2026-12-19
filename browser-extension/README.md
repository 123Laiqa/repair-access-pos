# Repair Access Browser Assist (Chrome extension)

Lets a helper (Soft Access support, a shop's owner or manager, or the Repair Agent AI) see and, separately, control
the customer's current Chrome tab, only with the customer's permission.

- The helper starts a session in the POS (Customer Services → Browser assist, or Super Admin → Browser assist) and
  reads the one-time code to the customer.
- The customer types the code in this extension. Connecting shares nothing.
- The customer ticks **see** and, separately, **control**. Control needs see. Unticking, the red banner's
  "Stop sharing" button or **End session** takes it back at once, and queued actions are refused.
- Pages with password, card or one-time-code fields are never sent as pictures; those fields are never read or typed into.
- The server checks every permission when an action is queued and again when it is delivered; the extension checks again.

Server side: `pos/app/Services/RaBrowserAssist.php`, routes in `pos/routes/ra_browser_assist.php`, switch `RA_BROWSER_ASSIST`
(off by default). The Repair Agent worker uses `api/v1/browser-assist/ai/*` with `RA_BROWSER_ASSIST_AI_TOKEN`, and only for
sessions started as "Repair Agent (AI)" while Super Admin allows it.

## Try it locally
Chrome → `chrome://extensions` → Developer mode → **Load unpacked** → this folder.

## Publishing
Publishing to the Chrome Web Store needs the owner's developer account and Google's review; it is not done from here.
