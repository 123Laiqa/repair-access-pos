# Repair Access Till (desktop): internal test build

**Unsigned. An early version.** No code-signing certificate has been bought (Q-DSK-1).
Since 27 Dec 2026 shop owners and managers can download the Windows installer from **POS › Desktop tills**, where the Windows warning is explained. The Mac build is still for internal testing only.

## What it does
- **Online:** shows the POS web app. Staff sign in as usual.
- **Offline:** when the POS can't be reached, the app switches to its own till screen:
  1. Staff tap their name and enter their **own six-digit till PIN** (Q-DSK-4).
  2. They can then record:
     - **cash sales** of untracked items, with cash taken and change;
     - **basic repair bookings**.
- **Sync:** work is kept in an encrypted local queue (AES-256-GCM, with the key held by the OS keychain). It is sent when the connection returns. Each record has a client UUID, so a retry never posts twice.
- **Offline window:** offline work is accepted for **12 hours** after the till last connected. This is the shop default; the owner can choose 4 or 24 hours.

## Printers and cash drawer (19 Dec call)
- **Till › Printers and cash drawer…** chooses this computer's receipt and label printers. Any Windows or Mac printer works, including Brother and DYMO label printers with their own drivers. The same screen sets whether to print the receipt after every sale and open the cash drawer after cash sales, and has *Test receipt* and *Test drawer*.
- **Receipts:** after a sale, the POS receipt page tells the till (once, only for a freshly completed sale). The till then prints that receipt silently in the background.
- **Cash drawer:** the till sends the standard pulse to the receipt printer the drawer is plugged into. On Windows this goes through the print spooler (PowerShell and winspool, nothing to install); on a Mac through CUPS (`lp -o raw`).
- **Labels:** the label sheet opens in the till, and *Print on this till's label printer* prints it with no dialog.
- **Who can ask:** POS pages can make only these two calls (sale finished, print labels), and only from the till's own POS address. Server switch: `RA_DESKTOP_PRINTING` (off). Tests: `node test/devices.test.js`.

## Offline PIN rules
- Each owner, manager or cashier sets a PIN under **Account › Till PIN** while online, confirmed with their password.
- The server stores only a slow salted verifier (PBKDF2-SHA256, 210,000 iterations).
- The till gets the verifiers for its own branch's staff at each check-in and checks PINs locally.
- After five wrong tries, that person's PIN is locked for 15 minutes. After ten wrong tries in total on the till, PIN sign-in stops until the till reconnects.
- The person signed in is signed out after 10 minutes without activity.
- Owners, and managers of a shared branch, can clear a PIN under **POS › Desktop tills**. A cleared PIN, or an archived member of staff, drops off the till at its next check-in.

## Not offline
Card payments, refunds, IMEI/serial items, website orders, cross-branch stock. A sale that would take stock below zero is held for an owner or manager to review.

## Builds
```bash
npm install
npm test                # till client unit tests
npm run dist:win        # Windows x64 zip (portable). The NSIS installer needs Wine or a Windows build host.
npm run dist:mac        # macOS zips for Intel (x64) and Apple silicon (arm64), unsigned
```

### Opening the unsigned macOS test build
macOS blocks unsigned apps. On a test Mac, unzip the build, move **Repair Access Till.app** to Applications, then run these in Terminal.
They clear the download flag and add a local ad-hoc signature, which Apple silicon needs:

```bash
xattr -cr "/Applications/Repair Access Till.app"
```

```bash
codesign --force --deep -s - "/Applications/Repair Access Till.app"
```

### Opening the unsigned Windows test build
Unzip anywhere and run **Repair Access Till.exe**. SmartScreen warns about an unknown publisher: choose *More info › Run anyway*.

## Signing requirements (prepared, nothing bought)
| Platform | Needed for a trusted install | Notes |
|---|---|---|
| Windows | An OV or EV code-signing certificate (on a hardware token or cloud HSM). Or Azure Trusted Signing (a monthly subscription; the organisation must be verified). | Removes the SmartScreen "unknown publisher" warning. EV gains reputation fastest. |
| macOS | Apple Developer Program membership (organisation), a **Developer ID Application** certificate and notarisation with an app-specific password or API key. | Removes the Gatekeeper block. Notarisation needs a Mac or a macOS CI runner. |
| Both | A build machine or CI runner per OS. | The Windows NSIS installer and macOS signing cannot be produced in the Linux sandbox used for these test builds. |

## This computer: Eva and screen help
- `src/computer.js` decides whether either part may run. It asks the POS, and no answer means no: a running job ends 20 seconds after the POS goes quiet.
- **Stop** works on this computer without the internet (the red bar, Till menu, Ctrl+Shift+S, or the page). A Stop on the phone or in Super Admin arrives within a few seconds while a job runs.
- Eva's part is not built: `config/ra_computer.php` marks it as not ready.

## Screen help, see only (0.3.0, only for the shops in `RA_COMPUTER_SHOPS`)
- The shop asks on **This computer** or asks Eva. Staff can only answer a request, never start one.
- The Allow box and the red bar are windows of the app (`src/help-windows.js`, `ui/help-*.html`). A web page can't open, read or press them. Allow also needs the owner or a manager signed in to the POS in the app (`/who`, a proof that works once).
- `src/screen-help.js` runs a session: about one still picture a second, JPEG, encrypted here before it is sent. The POS keeps the newest one in memory only (`pos/app/Services/Computers/Pictures.php`).
- `src/private-pages.js` hides sign-in, password, card and one-time code pages, and any page it isn't sure of, before and after each picture. **Whole screen:** passwords in other programs can't be noticed, so the box says to press Pause first.
- Pages can't see the screen by themselves: the `display-capture` permission is refused for every page.
- Tests: `npm test`, and `tools/app-check/screen-help.js`, which App builds also runs in the installed app on Windows.

## Updating itself (Windows, 0.2.0 and later)
- `src/updater.js` asks its own POS on opening and every six hours, fetches a newer installer from that same POS, and runs it only when size and SHA-256 match, checked again just before it runs.
- It goes in when the app closes, or straight away on **Restart and update**. Never while Windows is shutting down, and never an older version.
- Without a certificate the app trusts the POS it belongs to and nothing else. Check the publisher too once there is one.
- App builds tests this on a real Windows computer: `tools/app-check/windows-update.ps1`.

## Server side
- `pos/app/Services/RaDesktopDevices.php` with the `api/v1/desktop/*` routes, and the till PIN screens.
- Everything answers 404 unless `RA_DESKTOP_DEVICES_ENABLED=true`.
- Owners and managers approve tills under **POS › Desktop tills**.
