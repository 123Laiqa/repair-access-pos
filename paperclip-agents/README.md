# Repair Access virtual employees (Paperclip)

Ready to review, 18 Dec 2026 (version 2, after Taswar's call). Not loaded on the VPS. Nothing is live.

| Virtual employee | Does | Approved by |
|---|---|---|
| CEO Agent | Stands in when Taswar is away: day's priorities, routing, a "for Taswar" decision queue | Taswar |
| CRM Manager Agent | In CRM: divides tasks among logged-in staff, agrees times, checks when time is up, reports daily hours against the 8-hour shift | Taswar / HR (pay) |
| HR Agent | Job adverts, onboarding, rotas, leave summaries, monthly hours-to-pay summary | Taswar |
| Front Desk Booking Agent | Turns enquiries into a Book a repair preview and a reply draft | Counter staff |
| Repair Status Agent | Explains ticket status, drafts customer updates, flags stuck repairs | Counter staff |
| Support Reply Agent | Drafts replies to website chats and complaints, hands money and upset cases to a person | Shop staff / manager |
| Customer Notes Agent | Writes a note on the customer's account and drafts a forward to the right team | Staff |
| Customer Call Agent | Prepares expected calls (repair ready, booking, quote approval, callback); says it's an AI; no call without a person's yes | Staff, per call |
| Trade Parts Buyer | Spots stock shortages, drafts stock requests and purchase order lists | Owner / manager |
| Daily Price Research Agent | Checks Taswar's listed websites daily; drafts price and catalogue changes for Super Admin | Super Admin |
| Front-end Developer Agent | Drafts view, CSS and JS changes on a branch with a PR description; flags off | Developer review |
| Back-end Developer Agent | Drafts controller, model, migration and API changes with tests on a branch; flags off | Developer review |
| Google Ads Agent | Account setup help, search campaigns (calls, then directions, then website), £3 a day start, weekly top-up and budget suggestions the customer accepts in the POS | Customer / Google Ads team |
| Social Media Posting Agent | Post drafts, weekly content plan, hashtags | Shop owner / Taswar |
| Banner Design Agent | Banner design briefs: sizes, copy, colours, layout | Shop owner / Taswar |
| Video Editing Agent | Short-video scripts, shot lists, edit lists, captions | Shop owner / Taswar |

All 16: read-only, drafts only, heartbeats off, £0 budget, 12 to 18 worked examples each (211 in all). Waiting on Taswar: his 20-step Google Ads campaign checklist, and the list of websites for daily price checks.

## Files
- `HOW-TO-ADD-A-VIRTUAL-EMPLOYEE.md`: Taswar's steps to add or train an employee.
- `DOT-PACKAGE.md`: what Dot does to load and test it.
- `company/`: the Paperclip company package (agents, shared rules, POS words, playbooks).
- `training/`: worked examples per role and `eval-cases.jsonl` (211 cases).
- `tools/build.py`: rebuilds playbooks and eval cases after you edit training/*.md.

Sources: Dot's handoff (ollama-training/dot-handoff-2026-12-18.md), repair-access-pos main 2823f88, Paperclip docs (docs.paperclip.ing: Agents API, HTTP adapter, skills, export/import, approvals).
