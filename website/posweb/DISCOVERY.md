# Repair Access sales site • draft release review

Baseline bd0739a3. No publication, submission, change to crawler training policy or domain selection. No promise of indexing, rich results or assistant recommendations.

## Which files matter

The 18 December release in `../home-design-20261218/README.md` identifies the split `live/index.html` as the public homepage. The design prototype and make_live.py predate the final split. Regenerating from either loses changes. The remaining sales pages come from build.py. Keep the guide and FAQ inside features.html so both fit the 22-file list in `../../deploy/cpanel/public-site-copy.php`. Never replace the running site with dist. Its old homepage, example contact state, legal pages and restrictive default asset policy differ from the released stack.

The 30 December public website entry in `../../docs/qa/2026-12-08-claude-batches.md` records a separate copy at repairagent.uk with rewritten canonicals, legal pages and contacts. Refreshing the copy can overwrite later work. Coordinate with #534 before any release. Keep the existing Contact link used by RaSalesSite::closeLink.

The public [original home](https://phonelabsburnley.co.uk/) showed Repair Access and the interactive preview. A small search sample for “Repair Access POS UK mobile phone repair shop software” and site:repairagent.uk did not establish a clear official result. Web access to the second home, pricing, robots and sitemaps was inconclusive. The cloud proxy blocked direct requests before origin response. No conclusion about indexing, actual headers, performance or origin blocking.

## Evidence and holds

- [Approved feature list](../../pos/resources/views/ra/site/features.blade.php) covers tickets, approval, collection, transfers, orders, roles and optional website. See build.py FEATURES, STORES and SWITCHING for IMEI, quantity and preview. Demo quantities are exercises. Validate with synthetic data before launch.
- [Billing configuration](../../pos/config/ra_trial.php) defaults to £20 and an overridable schedule. The advance schedule can collect on day eight for days 31–60. Existing marketing refers to a free month. Confirm effective plan, trial eligibility, collection/refund timing, renewals, cancellation, VAT and checkout with the owner before releasing any trial CTA. Existing header, footer and JS trial copy remain a release gate. No new Offer or trial promise.
- [Price sync](../../pos/app/Services/RaSalesSite.php) and [tests](../../pos/tests/Feature/RaSalesSiteTest.php) show why the £850 website template can be wrong. Check current website price, free mode, subsequent hosting cost and both hosts together. No direct edits to prices. The copy can lag. No AI price, connector availability, new brand, rating or customer endorsement inferred.
- Review legacy hash views, app and integration claims, demo captions, keyboard navigation and sample labels before approval. Keep simulations clearly labelled. Verify legal publisher identity before adding Organization data.

## Rehearsal and acceptance

1. Run `python3 -I website/posweb/test_discovery.py` at repo root. It builds in temporary folders, simulates hostname substitution and checks both home variants, FAQ parity, links, policy and sitemap. It does not run the networked copy tool. Default pricing.html, websites.html and sitemap.xml matched baseline SHA-256 prefixes 1d7252f99010789e, ca09e5b840a3809e and b2147e6d4ba21843.
2. Use a private authenticated preview. Apply noindex to **all** responses including the separately supplied home and override its index meta and live headers. Builder --noindex covers only its own output. Keep the preview sitemap empty. Robots rules are not access control. Do not expose preview, POS, staff, customer, API or admin surfaces.
3. Review just the split home, generated features.html and robots diff against fresh served files, retaining existing account links, legal content, contact flow, CSP and training rules. Check at 320, 390 and 1280 px, keyboard focus, FAQ expansion, links with JS off, no horizontal overflow and no CSP errors. Validate JSON-LD with Schema.org validator and compare answers to visible text. Check mobile LCP, INP and CLS before and after.
4. Get owner selection of one canonical host. Align HTTPS, www, index aliases, social URLs, JSON-LD, sitemap and cross-host redirects or canonicals on matching public paths only. The existing copy script rewrites to self on each host. Recheck after any refresh. Confirm each of the 12 sitemap targets returns 200, one canonical and no noindex. Check missing URLs return 404 and account routes stay excluded. Preserve stronger existing crawler restrictions.
5. Compare [OpenAI](https://developers.openai.com/api/docs/bots/) and [Anthropic](https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler) guidance. Verify OAI-SearchBot and Claude-SearchBot on public pages using approved logs. Handle GPTBot and ClaudeBot separately by owner decision. Do not relax WAF or authentication.
6. After separate approval only, capture rollback copies, deploy reviewed diffs, repeat checks and restore prior files if any fail. Submit the chosen sitemap to verified Google and Bing properties only when authorised. Weekly, compare indexed pages, impressions, clicks and cited URLs for UK repair ticket, IMEI stock and branch transfer queries against a dated baseline. Record absent citations too. Use aggregate counts only.

## Publisher evidence • 1 January 2027

Only the public software sales site is in scope. The canonical candidate is [repairagent.uk](https://repairagent.uk/). This is a proposal. Preserve all existing merchant, application and private domains and routes. No DNS, redirect or firewall change has been made. Review against the current served files before choosing a host.

| Existing URL | Evidence and reader intent |
| --- | --- |
| /repair-shops.html | Ticket workflow in the approved features view. Revised quote scenario is practical advice. |
| /phone-stores.html | STORES and FEATURES cover individual IMEIs, condition and sale. An identifier cannot prove ownership. |
| /switching.html | SWITCHING covers CSV preview. Reconciliation steps are recommendations. No historical repair import promise. |
| /features.html#compare | Publisher disclosure and source links in the HTML. [RepairDesk buyback fields](https://blog.repairdesk.co/2026/09/29/how-to-manage-trade-ins-and-buybacks-alongside-repairs-in-one-system/), [ticket identifiers](https://help.repairdesk.co/portal/en/kb/articles/how-to-make-it-mandatory-to-enter-imei-serial-number-on-pos-tickets-28-1-2025), [Square UK stock transfers](https://squareup.com/help/gb/en/article/8254-transfer-stock-between-locations-with-square-for-retail) and [Epos Now multi-site reporting](https://www.eposnow.com/uk/store/software/apps/multi-site-manager/). Recheck region, plan and date before publishing. Remove unsupported lines if pages change. |
| /features.html#costs | Quote checklist only. Keep existing legacy prices, checkout and trial messaging out of any release until the owner verifies them. No numerical competitor comparison. |

The four HTML documents already have sitemap entries. Fragments are navigation within those documents. Keep the twelve canonical paths, exclude fragments, redirects and preview URLs. Check WebPage, SoftwareApplication and FAQPage against rendered copy. These types describe the content without promising a search enhancement.

## Read-only crawler audit • 1 January 2027

The wildcard group covers all five search crawlers and excludes account paths. Offline tests cover both public host variants, twelve paths and a separate private build. An explicit agent group at the edge can override wildcard handling. Inspect the final served policy, including provider-added rules, before release. No consent change for training crawlers. Preserve existing restrictions rather than overwriting live robots blindly.

| Search agent | Official evidence and verification |
| --- | --- |
| OAI-SearchBot | [OpenAI crawler guide](https://developers.openai.com/api/docs/bots/) and [search feed](https://openai.com/searchbot.json). Check the source against current ranges. GPTBot and ChatGPT-User have different purposes. |
| Claude-SearchBot | [Anthropic bot controls](https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler). Check robots per hostname. Keep ClaudeBot and Claude-User separate. Treat identity as unverified without reliable provider evidence. |
| PerplexityBot | [Perplexity crawler guidance](https://docs.perplexity.ai/docs/resources/perplexity-crawlers) and [IP list](https://www.perplexity.ai/perplexitybot.json). Verify both agent and ranges. Distinguish Perplexity-User. |
| Googlebot | [Google crawler verification](https://developers.google.com/crawling/docs/crawlers-fetchers/verify-google-requests). Use common crawler ranges or verify reverse DNS and forward resolution to the same address. |
| bingbot | [Microsoft verification](https://www.bing.com/webmasters/help/verify-bingbot-2195837f). Confirm observed requests using Bing's verification guidance. |

**Live status unknown.** HEAD requests for the candidate homepage, robots.txt and sitemap.xml failed at proxy CONNECT with HTTP 403 on both attempts. The web reader could not open those paths either. No origin response, firewall events or verified crawler traffic were available. The sales htaccess in source contains no crawler-specific denial. These observations do not establish a host block.

From an approved network, read the three public paths and twelve sitemap targets. Compare status, redirect chain, content type, canonical, robots headers, raw HTML, assets and challenge pages. In authorised read-only edge and origin reports, compare verified crawler requests against aggregate 200, 3xx, 403, 429 and 5xx counts, challenge actions and timestamps. Separate cache hits and missing traffic from blocks. Never whitelist a user-agent string or disable authentication. Keep logs and addresses out of the repository. Escalate discrepancies for review only.

Use [the monthly protocol](MONITORING.md) and [empty baseline](baseline.csv) for discovery measurement. The previous weekly checks refer to aggregate webmaster diagnostics only.
