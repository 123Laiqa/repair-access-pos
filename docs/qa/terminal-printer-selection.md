# Terminal document printers

Review only. Based on main bd0739a3b17bf83be9dbf97fd4ea316bb89c0742.
Leave RA_DESKTOP_DOCUMENT_ROUTING off until central release review. No migration, installer or release step.

## Scope

- POS config and RaDesktopDevices gate routing on the new flag and desktop device support. RaOperationsController and RaRetailCashController reuse their normal document access checks for signed-in X-Till-Printer requests. The numeric device ID is a lookup key. The main process compares the result with the current pairing and checks the local printing switch.
- The receipt and cash-report views include operations/partials/document_printer. The existing retail_document_print layout still supports the system print dialog. Without the desktop bridge the extra controls stay hidden. No changes to automatic after-sale actions, cash drawers, label printers, Python print agents or mobile BLE.
- desktop/main.js and preload.js register src/document-printer.js. The page requests 80 or a4 only. Native dialogs show the OS queue name and document number. Owner selections in local config.json under documentPrinters are scoped by origin, shop, branch and terminal. A4 invoices on sale pages and till reports share one queue. The 80 mm queue is separate. Paper width comes from the roll driver.
- On the displayed document use the original print controls for system preview where supported. Cancel to return. The additional till buttons require confirmation. Owners can choose a queue, cycle with Next, send a synthetic test page, save without printing, or clear before swapping. Managers and cashiers with document access can confirm printing. Missing queues never silently fall back to OS defaults. Check the spooler before manually retrying a failed job.

## Synthetic verification

Run from the checkout with Node and POS testing dependencies installed.

```sh
(cd desktop && node --check main.js && node --check preload.js && npm test)
(cd pos && APP_KEY="base64:$(openssl rand -base64 32)" php vendor/bin/phpunit tests/Feature/RaDesktopDevicesTest.php tests/Feature/RaTillCareTest.php)
```

desktop/test/document-printer.test.js exercises the preload and registered IPC handler with simulated Electron APIs and executes the view scripts in a VM. The Laravel tests use SQLite in memory. Physical queues, driver behaviour, Electron session cookies, native dialogs and mobile devices still require controlled review. No device permissions are added.

## Rollback

Leave the switch false. If previously enabled after review, disable it and refresh cached configuration through the central publisher. Reload open pages. Existing assignments become inert. To remove this implementation, revert the staging commit on a review branch. No database rollback is required.
