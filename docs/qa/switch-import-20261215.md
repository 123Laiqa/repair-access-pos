# Move from another system (batch 16), 15 Dec 2026

Owner-only page at /pos/switch-import. Brings customers and repair tickets over from RepairDesk, RepairShopr, Orderry or a spreadsheet.

- Upload CSV, XLS or XLSX (up to 5,000 rows, 60 columns, 5 MB). Columns that look like ID documents, card or bank details, passwords or device unlock codes are dropped before anything is stored.
- Columns are matched to our fields from their headings; the owner can change any match. Ticket statuses are matched to ours and can be changed one by one.
- Preview shows what will be added, matched, skipped (already brought over) and left out (with the reason per row). Nothing is written until the owner ticks the box and confirms; the confirm is tied to the preview it was shown.
- Customers are matched to existing ones by email, then phone, then (tickets with a name only) an exact unique name. Each imported row is remembered, so the same file imported twice adds nothing.
- Dates are read as UK day/month/year (US month/day dates are refused). Prices like "£1,089.50" are read. Device brand is worked out from the device name.
- Uploaded rows are cleared once imported; "Remove this file" deletes an upload.
- Switch: RA_SWITCH_IMPORT (on by default; needs no outside account). Migration adds ra_switch_imports and ra_switch_links.

Column names for RepairDesk came from its help pages (customer fields; ticket export columns). RepairShopr and Orderry exports rely on the heading matcher plus the owner's own choices; not yet tried with a real export from either.

Tests: tests/Feature/RaSwitchImportTest.php (5).
