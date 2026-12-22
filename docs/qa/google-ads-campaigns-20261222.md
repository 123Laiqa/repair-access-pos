# Google Ads campaign maker (22 Dec 2026)

Switch: `RA_GOOGLE_ADS_CAMPAIGNS`, off by default. Also needs Google Ads on. Owner only.

- Three campaigns: local phone shop (3 to 7 miles, 5 suggested), gaming PCs/consoles (10 suggested), pick-up/drop-off (shop chooses).
- The owner edits a draft, sees every word, the area and budget, and approves that exact version. Google first checks it, then it is created paused.
- The first campaign is wide: shop, buying, selling, accessories and repairs, using only what the owner ticks. It says openly that the shop repairs.
  Later steps suggest more repair searches with models, then cutting buying, selling and accessory searches. The plan is shown before the first campaign.
- The ad opens the shop's contact page when its website has one, otherwise the home page.
- Google's refusals and limits show with a reason. "Fix these" only takes the refused items out; it does not reword them to get past Google.
- Keyword Planner ideas can be added by the owner. Reads only.
- Changes to live wording wait as `next_spec` and go to Google only after a separate approval.
- Start, pause and each budget change are separate owner presses. Top limit £100 a day. Nothing runs on a schedule.
- If Google's answer is unclear, the next try looks for the campaign by its reference before making one.
- Refused: manager accounts, accounts not in pounds, and changes after another Ads account is chosen.

Checked: `RaAdsCampaignsTest` (12); full suite 2,784 tests, all passing after one test's set-up record was corrected; every request parsed against Google's own v25 library definitions.
Not checked: a real Google Ads account, or whether Google approves these ads. Its technical support policy names hardware repair.

Rollback: switch off. This hides the pages but does not pause campaigns already running at Google; pause those first, here or in Google Ads.
The table and its `next_spec` column can stay.
