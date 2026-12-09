# Repair Access desktop till: internal prototype

**Unsigned. Not for distribution.** Code signing (Q-DSK-1) is not approved and nothing has been bought.
No installer is built or published from this folder.

## What it is
- `src/till-client.js` is the till logic. It covers:
  - enrolment with a pairing code;
  - the device credential;
  - the check-in that renews the offline window (Q-DSK-2);
  - an encrypted local outbox (AES-256-GCM) for offline cash sales and repair bookings (Q-DSK-3);
  - sync with client UUIDs, so a retry never posts twice.
  
  It stops when the till is removed or the shop is Privacy-Locked, keeping queued work held, not replayed.
- `main.js`, `preload.js` and `offline.html` are a thin Electron shell around it:
  - online it shows the POS web app;
  - offline it shows a small local screen.
  
  The shell keeps its state key in the OS keychain (`safeStorage`). The shell has not been run or packaged yet.

## Server side
`pos/app/Services/RaDesktopDevices.php` and the `api/v1/desktop/*` routes. They are off unless `RA_DESKTOP_DEVICES_ENABLED=true`.
Owners and managers approve and remove tills under **POS > Desktop tills**.

## Offline scope
Cash sales of untracked items and basic repair bookings only. No card payments, refunds, IMEI devices,
website orders or cross-branch stock. A sale that would take stock below zero is held for review, never merged silently.

## Not done yet (prototype limits)
- Staff identify themselves offline by staff ID only. A PIN or offline sign-in is still to be designed.
- Receipt printer and barcode scanner support is not verified on any operating system.
- No auto-update, no packaging, no signing.

## Tests
```bash
node test/till-client.test.js
```
