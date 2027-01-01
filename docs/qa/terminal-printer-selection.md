# Terminal document printers

Review only. Based on main bd0739a3b17bf83be9dbf97fd4ea316bb89c0742.
Leave RA_DESKTOP_DOCUMENT_ROUTING off until central release review. No migration, installer or release step.

## Scope

- POS config and RaDesktopDevices gate routing on the new flag and desktop device support. RaOperationsController and RaRetailCashController reuse their normal document access checks for signed-in X-Till-Printer requests. The numeric device ID is a lookup key. The main process compares the result with the current pairing and checks the local printing switch.
- The receipt and cash-report views include operations/partials/document_printer. The existing retail_document_print layout still supports the system print dialog. Without the desktop bridge the extra controls stay hidden. No changes to automatic after-sale actions, cash drawers, label printers, Python print agents or mobile BLE.
- desktop/main.js and preload.js register src/document-printer.js. The page requests 80 or a4 only. Native dialogs show the OS queue name and document number. Owner selections in local config.json under documentPrinters are scoped by origin, shop, branch and terminal. A4 invoices on sale pages and till reports share one queue. The 80 mm queue is separate. The routed receipt and test page require verified queue dimensions as described below.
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


## Thermal media correction after 5ffbf5a86b6c5ea21beaafbf512cfec30aa77558

[Electron 45.8.2 native printing](https://github.com/electron/electron/blob/v45.8.2/shell/browser/api/electron_api_web_contents.cc#L3790-L3810) falls back to A4 if a default size cannot be read. [Queue enumeration](https://github.com/electron/electron/blob/v45.8.2/shell/browser/api/electron_api_printing.cc#L26-L38) exposes platform-specific options and omits a top-level status.

On Linux and macOS, routed thermal jobs require a unique OS queue reporting idle state 3, accepting jobs, no state reasons, and matching selected and ready media. The strict parser accepts 80x200mm, roll_80x200mm or custom_roll_80x200mm style dimensions with integral lengths of 100–9999 mm. The length is read from the queue. The app requests an explicit width of 80000 microns and the reported height in microns. It checks again after confirmation or test-window load. A failed or ambiguous request never automatically retries, selects another printer or launches the dialog. Check pending jobs before a manual retry.

These options can be absent even on working printers. Windows thermal queues and any queue lacking sufficient evidence require manual preview, paper selection and printing. No real driver has been shown to provide the required fields. A4 still requests A4 explicitly and rejects reported queue faults. A driver with no status data may accept an A4 request while offline. Acceptance only means the print API returned success.

### Separate physical release gate

Keep routing disabled pending review. On supported internal hardware record the exact packaged build, OS version, queue, printer model, driver version and media. [Electron 45 requires macOS 13 or later](https://www.electronjs.org/blog/electron-44-0) on Mac. No particular owner's machine is required. Use only synthetic documents. Confirm both test pages, an 80 mm sale receipt and an A4 invoice and till report. Check actual paper width, long receipt pagination, totals, footer, clipping, cut and copy count. Disconnect or pause the queue and verify no unintended substitution or duplicate after recovery. Record actual paper results separately from queue acceptance. Missing evidence or output blocks release. This check excludes automatic checkout printing.
