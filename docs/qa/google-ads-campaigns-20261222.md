# Google Ads campaign maker (22 Dec 2026)

Switch: `RA_GOOGLE_ADS_CAMPAIGNS`, off by default. Also needs Google Ads on. Owner only.

- Three campaigns: phones/tablets/laptops (3 to 7 miles, 5 suggested), gaming PCs/consoles (10 suggested), pick-up/drop-off (shop chooses).
- The owner edits a draft, sees every word, the area and budget, and approves that exact version. Google first checks it, then it is created paused.
- Start, pause and each budget change are separate owner presses. Top limit £100 a day. Nothing runs on a schedule.
- If Google's answer is unclear, the next try looks for the campaign by its reference before making one.
- Refused: manager accounts, accounts not in pounds, and changes after another Ads account is chosen.

Checked: `RaAdsCampaignsTest` (8); full suite 2,780 passed; every request parsed against Google's own v25 library definitions.
Not checked: a real Google Ads account, or whether Google approves these ads. Its technical support policy names hardware repair.

Rollback: switch off. This hides the pages but does not pause campaigns already running at Google; pause those first, here or in Google Ads.
The table can stay.
