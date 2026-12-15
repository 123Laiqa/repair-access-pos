# Move from another system: products, stock and past invoices (batch 17, 15 Dec 2026)

What changed
- The switch import now offers 20 competitor systems plus "Other or a spreadsheet": RepairDesk, RepairShopr, Orderry, RepairQ, ManageRepairs, RepairFlow, NOX, Fixory, MobilePOS, SlickCell, CellSmart, CellStore, RepairsBook, RepairKeeper, Epos Now, Square, Shopify, Lightspeed, SumUp and PayPal POS (Zettle).
- Two new file kinds: "Products and stock" and "Past invoices and sales", each with a template CSV.
- Products: name (+ variant), SKU, category (last part of a "A > B" path), barcode, price with or without VAT, cost, VAT rate (20/5/0 or words), quantity. Stock goes to the chosen branch with a stock movement marked switch_import. A SKU or unique barcode the shop already has is matched and only linked: its price and stock are left alone. Duplicate SKUs in the file, unreadable prices or VAT and fractional quantities are left out with a reason. Negative stock starts at 0 with a warning.
- Invoices: rows are grouped by invoice number (one row per line item works). Customer is found by an earlier imported customer ID, email or phone, or a unique exact name; otherwise created with a note. Rows with no customer details are kept as walk-in. Unreadable or future dates are left out.
- Past invoices are stored in ra_switch_invoices only, as history. They never touch ra_sales, the till, takings or VAT reports. Owners can search them at /pos/switch-import/invoices.
- Customer merge moves past invoices to the kept customer.
- Everything stays behind RA_SWITCH_IMPORT_ENABLED (owner only). Nothing contacts an outside service.

Tests
- tests/Feature/RaSwitchImportStockInvoicesTest.php (5 tests): Square export with location stock column, branch checks, invoice grouping and walk-ins, shop isolation of the invoice list, the 20 systems offered.
- Existing RaSwitchImportTest and the customer merge coverage test pass.
- Full suite: 2147+ passed; the 13 failures are the same ones already failing on main (refunds, cash sessions, reconciliation).
