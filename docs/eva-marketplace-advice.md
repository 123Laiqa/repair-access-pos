# Eva marketplace reminder · UK review draft

This is one owner-only card on Reminders and alerts. No account, publication,
advertising, customer request, phone, email, push or supplier integration is involved.
A missing preference means off. The first review is due 30 days after consent.
One card stays due until dismissed, then the next review is 30 days later.
Show alerts pauses display. Turning tips off removes that shop and owner's row.

## UK checks for the reviewer

Recheck rates and the exact category before relying on a margin estimate.

* [eBay business fees](https://www.ebay.co.uk/help/selling/selling-fees/store-fees?id=4809)
  vary by category and Shop plan. Check listing allowance, final value and
  per-order charges, plus the regulatory operating fee (0.35% at review).
  [Wholesale fulfilment](https://www.ebay.co.uk/help/selling/shipping-items/setting-shipping-options/dropshipping?id=4176)
  leaves delivery and buyer satisfaction with the seller.
* [Amazon UK pricing](https://sell.amazon.co.uk/pricing) gives £0.75 per unit
  for Individual or £25 monthly for Professional before VAT, plus applicable
  referral and fulfilment costs. Check the category and brand first.
  [Seller of record rules](https://sellercentral.amazon.co.uk/help/hub/reference/external/201808410?locale=en-GB)
  cover packaging, paperwork and returns.
* [Back Market UK](https://www.backmarket.co.uk/en-gb/c/news/who-sells-on-back-market)
  vets professional refurbishers and verified businesses. [Pro terms](https://pro.backmarket.co.uk/pages/terms-of-use)
  describe agreed commissions. Obtain the applicable seller terms before estimating costs.
* [Etsy creativity standards](https://www.etsy.com/legal/creativity/) exclude
  ordinary retail resale. [UK selling fees](https://www.etsy.com/uk/sell) include
  listing, 6.5% transaction and UK payment processing (4% plus £0.20),
  with other charges possible. [Commercial API access](https://developers.etsy.com/documentation/)
  requires an existing approved personal app and separate qualification.

Use only approved wholesale suppliers agreed in advance where permitted.
Never use post-sale retail sourcing. No profit is guaranteed.

## Publisher handoff

Keep RA_EVA_MARKETPLACE_ADVICE_SHOPS at 0 pending review of the lesson wording,
migration and release. The gate accepts explicit shop IDs only, within the existing
Eva reminder rollout. Only an active owner in an approved, unlocked shop can opt in.
No change to scheduled tasks is required.

From pos with testing dependencies installed, run
`APP_KEY=$(openssl rand -hex 16) php vendor/bin/phpunit tests/Feature/RaEvaRemindersTest.php`
with the repository's in-memory SQLite test configuration.

To back out, leave the branch unmerged or disable the gate and revert the feature
commit through the central publisher. Leave the additive table in place to retain
preferences. The isolated migration down method drops only that table and loses
consent history.
