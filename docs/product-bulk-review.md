# Product bulk edit review

Staged from main bd0739a3b17bf83be9dbf97fd4ea316bb89c0742. Leave RA_PRODUCT_REVIEW unset or false. No release or live data work is required. Only the central publisher should release after review. The switch covers the whole instance. Test only in an isolated synthetic database with the new migration present.

## Review with synthetic products

1. As an active owner or manager in an approved sample shop, open Stock → Products → Bulk edit. Filter by SKU, name, barcode, category or device. Select individual active products on one page (maximum 100). No selection is assumed.
2. Choose one field. Set a GBP sale price with up to two decimals, an existing shop category, or an absolute whole-unit count for one accessible branch. Stock requires an existing record and excludes serialised items. Prices and categories apply shop-wide.
3. Preview. Check every SKU, original and proposed value and the affected count. Matching values are excluded. A preview stores a private review record, changes no product or stock and expires after 15 minutes. Abandoned preview records remain in the table.
4. In a synthetic test only, tick the confirmation and apply. The receipt and recent changes list link to the original values. Only the original authorised actor can confirm or undo. Undo requires its own confirmation and restores the entire batch or nothing. A conflict needs fresh review. Stock corrections create compensating movements.
5. Check a second shop, revoked branch access, unchanged rows, stale records and retries. The legacy product grid is unchanged when off. Its save endpoint rejects direct writes while review mode is on. Inventory and independent editing flows are unchanged.

## Verification and rollback

From pos with installed dependencies, run against in-memory SQLite using the test configuration.

```bash
APP_KEY=base64:$(openssl rand -base64 32) php vendor/bin/phpunit tests/Feature/{RaStockGridTest,RaStockToolsTest,RaPriceStockTest,RaStockRequestsTest}.php
```

Repeat the concurrency checks with simultaneous sessions on the target database before release. SQLite tests simulate stale snapshots and duplicate requests. Full record fingerprints include timestamps and, for stock, the latest movement ID. An external product edit reverted to an identical row within the same timestamp tick is indistinguishable.

For rollback keep the switch off and refresh cached configuration through the publisher's normal process. Retain the review table for audit. Disabling does not reverse applied values. Use the authorised receipt workflow before switch-off if test changes need reversal. For code rollback revert the isolated feature commit on an integration branch. Do not drop audit history.
