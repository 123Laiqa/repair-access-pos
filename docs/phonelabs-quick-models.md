# Signed testweb navigation and Full name

[Desktop](quick-models/quick-model-1440.png) · [Mobile](quick-models/quick-model-390.png) · [Small phone](quick-models/quick-model-320.png) · [All-on footer fixture](quick-models/quick-footer-390.png)

These are offline Chromium replays of the captured PhoneLabs theme and public catalogue. The footer picture exercises synthetic flags. It does not show this shop's live payment settings.

## Release procedure

The coordinator verifies PhoneLabs first. Broader testweb enrollment can proceed after that verification under the owner's updated direction. Leave main sites, provider settings, shop options, prices, themes and collection enrollment untouched. No migration or individual merchant writes.

1. Use the shared application release on the current payment base. Include the controller hook, RaQuickModels service, config/ra_quick_models.php and all three files in resources/views/ra/website/quick-models. Preserve the existing nonce and merchant-specific cache isolation. Default switches are off. No change to the separate payment or basket code.
2. Initially leave RA_QUICK_MODELS_TARGETS empty. Set RA_PHONELABS_QUICK_MODELS=true for the exact PhoneLabs signed pilot only. After the pilot is in place set RA_QUICK_MODELS_FULL_NAME=true for the enrolled native pages. Refresh the runtime configuration cache after each stage. Confirm the actual runtime reads each value. #453 already gives the pilot a single name when its original collection path applies. The optional shared transformation covers remaining enrolled forms while retaining the existing name payload. Standalone templates already show Full name and remain byte-identical.
3. Verify https://testweb.phonelabs.co.uk/ with ordinary customer entry on desktop and mobile. Check the header, Apple/Samsung model links, quote route, merchant-specific Terms and Privacy, payment indicators, an existing product route, an empty service and Full name. Check disabled methods and existing fees. Use test fixtures for submits, mail and payments. Confirm no changes on main domains or a non-enrolled testweb. Do not treat logo visibility or key presence as payment proof.
4. After the coordinator's successful pilot check, add one audited target at a time, retaining previous successful targets. Use comma-separated lower-case host=shop:branch entries without spaces. Never copy this list to any collection, payment or Stripe setting. Invalid, duplicate, unknown or mismatched triples reject the entire list. The independent PhoneLabs-only switch remains scoped to the pilot. Remove a failing target and refresh configuration to reverse that enrollment. For complete rollback clear all targets and both switches.
5. Recheck active signed origin, customer binding, non-preview row, storefront enablement, approved shop and active branch. Public branch numbers alone cannot establish ownership. The two sites with a null configured default require both that null state and the expected resolved branch. Changed assignments require new verification. Burnley, DNS failures, aliases, main domains and arbitrary future merchants cannot enroll.

## cPanel switches

Use the release script from this revision after shipping the application files. Its switches action accepts only these three names together, each at most once. Preserve literal ASCII bytes, one assignment per line, no spaces, no CR, and zero or one final LF. Keep payment, basket and other switches in separate requests. The CLI loads the deployed RaQuickModels::targets validator directly. No credentials are needed in these requests.

Pilot only, following verification of the payment release:

```dotenv
RA_PHONELABS_QUICK_MODELS=true
RA_QUICK_MODELS_FULL_NAME=true
RA_QUICK_MODELS_TARGETS=
```

After checking the pilot, send RA_QUICK_MODELS_TARGETS alone with the complete desired list from the table. To roll back all three:

```dotenv
RA_PHONELABS_QUICK_MODELS=false
RA_QUICK_MODELS_FULL_NAME=false
RA_QUICK_MODELS_TARGETS=
```

Literal off is also accepted for rollback. Check effective runtime settings and the signed storefront after each change. Run `bash qa/quick-model-switches.sh` with POS vendor dependencies and PHP 8.2+ available to rehearse the release guard offline.

## Audited stages

These values are reference data only. No host is activated by this table.

| Stage | Exact target | Checks |
|---|---|---|
| Pilot | `testweb.phonelabs.co.uk=3:4` | Existing collection, postal and in-store support. Check independently of payment release. |
| 1 | `testweb.5gconnect.co.uk=19:23` | Null default resolves to 23. Check all four catalogues. |
| 1 | `testweb.hexhalifax.co.uk=20:24` | Check all four catalogues. |
| 1 | `testweb.ifixrepairs.co.uk=21:25` | Null default resolves to 25. iFix Phones branding. In-store only. |
| 2 | `testweb.mobilewhiz.co.uk=22:26` | Repair and accessories. |
| 2 | `testweb.icanfix.co.uk=39:44` | Repair catalogue. |
| 2 | `testweb.ifixscreens.uk=42:47` | Repair catalogue. |
| 2 | `testweb.werepairanyphone.co.uk=43:48` | Repair catalogue. |
| Review | `testweb.topmobilerepair.co.uk=26:30` | Explicit repair methods off. Preserve them. Check policy copy for a demo domain. |
| Review | `testweb.mobileboothsheffield.co.uk=27:31` | Previous Pay at Store server failure remains unresolved. Check stale policy domain. |
| Review | `testweb.fonehutoldham.com=31:35` | Configured Terms and Privacy returned 404. Hold pending verified merchant destinations. |

Only the supplied website sections and published service or in-stock catalogue rows feed product navigation. Empty sections have no product categories. Absent repair-mode records retain the legacy baseline. Explicit off stays off. Quotes use the existing same-origin route only when canQuote is true. Footer placeholder actions use the merchant's configured HTTPS policy URLs on their own domain or www equivalent. No cookie policy URL is invented. A rendered link does not establish that the destination works.

Card marks require eligible card payments on a website workflow. Wallet marks additionally require explicit, synchronized website wallet options in the account's current mode. The Klarna mark requires online repair availability, merchant and repair workflow permission, and Stripe readiness. Instalment copy keeps its separate publication gates. Device and order eligibility is decided at checkout. Customer and admin receipt settings remain unchanged.

## Integration and reproduction

The deployed surface should stay testweb-only. Do not ship the raw #451 shared template change to main domains. This branch adapts the single-name behavior inside the signed enrollment gate. The #451 source patch was also tested separately on the isolated #453 + #452 + #454 combination. Keep #452's separate default-off switch and test independently of this change.

Run from pos using test dependencies, an isolated testing key, SQLite in memory and a private fixture output directory outside the repository. No live POSTs are needed.

```sh
RA_QUICK_MODELS_FIXTURES=/private/matrix php -d memory_limit=1G vendor/bin/phpunit tests/Feature/RaQuickModelsTest.php
CHROME=/path/to/chromium node tests/browser/testweb-navigation.cjs /private/captures
CHROME=/path/to/chromium node tests/browser/testweb-navigation.cjs /private/matrix rendered
CHROME=/path/to/chromium node tests/browser/quick-models.cjs /private/captures/testweb.phonelabs.co.uk.html /private/captures/testweb.phonelabs.co.uk.json
```

Captures use matching testweb.*.html and testweb.*.json files from the public landing page and catalogue. For matrix mode supply testweb.fixture.invalid.json in the output directory with published phone repairs, shop branches and fixture.invalid HTTPS policy URLs. Run the visual script from a private working directory when saving screenshots. Both browser scripts intercept requests. Synthetic checkout test doubles can emit notices about unset Stripe payment_intent. Never commit private HTML, session tokens or catalogue dumps.

## Artwork

Visa, Mastercard, Apple Pay and Google Pay paths from [Font Awesome Free 6.7.2](https://fontawesome.com/) by Fonticons, Inc., CC BY 4.0. Klarna path from [Simple Icons 13.21.0](https://simpleicons.org/), CC0. Paths extracted into marks.json and rendered in the local theme with badge colors. Brand marks belong to their respective owners.
