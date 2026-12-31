# Sample stock on the test websites (31 Dec 2026)

Owner: "just for the test websites … these test stocks are not going live. Only the livestock … which customer updates from his CRM will go live." Later that night: "add 10 products to buy, sell and accessories to all test websites … And show those products onto the landing page also."

## What it does
- On a shop's `testweb.` address, Buy, Sell and Accessories show made-up samples **while that section has nothing of the shop's own**: 10 devices to buy, 10 to sell (3 conditions each) and 10 accessories.
- All ten also show on the landing pages of Buy, Sell and Accessories, past the design's own limit of 5 or 8. The standard Buy page (West End) shows nine; the brand new phone is behind its "Brand new" button. The opening page is the Repair page and has no samples.
- Every sample is named "Sample …" and carries a yellow "Sample · for testing only" label. A line under the menu says: Items marked "Sample" are for testing only. They are not real stock and will not go live.
- One live item, one sell price or one "price on request" item of the shop's own ends the samples in that section. Sold-out items do not.
- A sample goes through the whole journey. It is Pay at Store and collection only, also where online payment is live. It can't share an order with real stock or be part of an exchange.
- The order gets a `TEST-` reference and shows under **Test orders** in POS > Website requests, for people who may see that branch. There is nothing to press.
- No email is sent for a sample order; the receipt says so. No visit time is reserved.
- Test orders hold the tester's name, email and phone number, so `ra:sample-orders-tidy` deletes them after 30 days (daily, 04:41).

## Why it can't reach the main website or the figures
- The samples exist only in `App\Services\RaTestSamples`. They are never written to a stock, price or order table.
- They are added only to the answer given to a signed `testweb.` address of a named shop. "Go live" gives the main domain its own address record, so nothing follows it there. The server also refuses a sample order sent to any other address.
- `StorefrontCatalogue::items()`, which the app, marketplaces and search pages read, is unchanged.
- Orders go to their own table, `ra_sample_orders`. The test compares every other table before and after a sample order: nothing changes. (The website's own "last seen" record is left out: every visit updates it.)

## Switch
`RA_TEST_SAMPLE_STOCK_SHOPS` (blank or `0`: nobody). The release script takes `0`, `43`, `26,27,31,39,42,43,44,45` or `all`.
- `43`: the shop the owner noticed.
- `26,27,31,39,42,43,44,45`: the shops with nothing of their own in Buy, Sell and Accessories on 30 Dec 2026.
- `all`: every test website, as the owner asked on 31 Dec. It also fills the empty sections at shops with some stock, for example Accessories and Sell at Phone Labs, or Buy and Sell at iFix Repairs and Mobile Whiz. Their own stock stays as it is.

## Release
1. Merge the branch. The migration is already in `expected-pending-migrations.txt` and the switch in `SWITCH_ALLOW`.
2. Release with the switch unset. The one new table is empty and nothing changes for anyone.
3. Set `RA_TEST_SAMPLE_STOCK_SHOPS=43` after the owner's yes to go live, and look at that shop first.
4. Look at the shop's test address: the line and labels in Buy, Sell and Accessories, one order of each kind, and Test orders in its POS. Then open its main domain: no samples.
5. Then `all`: the owner asked for all test websites.

## Undo
- `RA_TEST_SAMPLE_STOCK_SHOPS=0` hides everything at once. Test orders already made stay in the POS until 30 days are up.
- To remove it: roll back the migration (it only drops `ra_sample_orders`) and revert the merge.

## Tests
- `php artisan test --filter=RaTestSamplesTest`
- `node tests/browser/test-samples.cjs [shots-folder]`: buy, accessories and sell to the receipt, 1280 and 390 px, and no samples on the main domain. Uses its own local server and a throwaway database.
- `node tests/browser/test-samples.cjs [shots-folder] /private/captures`: the same on captured test pages, replayed offline.

## Limits
- The staff phone app does not list test orders.
- If a shop's only item in a section is held in someone's checkout, that section can show samples until the hold ends.
- A design without the standard shop page (for example `phonelabs-v3`) can't show the label, so it gets no samples.
