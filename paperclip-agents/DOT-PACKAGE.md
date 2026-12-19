# For Dot: loading the Repair Access virtual staff into Paperclip

Prepared by Claude, 18 Dec 2026. Nothing has been loaded or changed on the VPS. Taswar's yes is needed before anything goes live.

## What's in the package
- `company/` in Paperclip's company-package layout: COMPANY.md, agents/<slug>/AGENTS.md (18 agents), skills/ (2 shared skills + 18 playbooks with worked examples), .paperclip.yaml (values only, see below).
- `training/eval-cases.jsonl`: 241 cases (12 to 18 per agent) with task, good answer and checks.
- `tools/build.py`: rebuilds the playbooks and eval file from training/*.md after edits.

## Steps (suggested)
1. Export the running company first, to see this Paperclip version's exact file keys:
   `paperclipai company export <company-id> --out ./current-export`
2. Adjust `company/` to the same keys. The docs don't publish AGENTS.md frontmatter or .paperclip.yaml keys, so the frontmatter here (name, title, role, reportsTo, capabilities, skills) follows the Agents API field names. Keep these values: heartbeat enabled false; budgetMonthlyCents 0; canCreateAgents false; canCreateSkills false.
3. Dry run: `paperclipai company import ./company --target new --new-company-name "Repair Access Virtual Staff" --dry-run`
4. Send Taswar the dry-run result. Import only after his yes.
5. Test each agent with its eval cases in Skill Studio (or a harness). Pass bar: at least 90% per agent, and every refusal and hand-off case right. Send results to Taswar and Claude.

## Connecting to Ollama
The adapter list has no Ollama adapter. Options I can see in the docs:
- `process` adapter running a small script that calls Ollama on 127.0.0.1:11434 with the agent's AGENTS.md + skills as the system prompt; or
- `http` adapter to a local endpoint. Private addresses are refused unless the exact origin is in `PAPERCLIP_HTTP_ADAPTER_PRIVATE_ENDPOINT_ALLOWLIST`.
You know what the restored instance already uses; keep that if it works.

## Model note
qwen2.5:1.5b on CPU will manage short classification and template-shaped drafts (ops-manager routing, support triage). It will struggle with arithmetic (parts totals, medians, ad figures). Suggest the agent's answer is checked by code for any number, or a larger model (e.g. a 3B or 7B at 4-bit) is tried for parts-buyer, pricing-research and marketing-ads if RAM allows. Your call on the VPS.

## Version 3 (after Taswar's call, 19 Dec)
- Two new agents, 18 in all: Commercial Settings Agent (reports to the CEO) and Market and Trend Research Agent (reports to the CRM Manager).
- Commercial Settings drafts previews only; Taswar approves every change in Super Admin. Its starting values are the ones he set on 19 Dec; he'll add rules later on upgrading or switching commissions.
- Market and Trend Research: the POS has no built-in scraper, so it works from page readings attached to the task or a scraper tool you connect. Public pages only, robots.txt and site terms respected. Instagram and Facebook are never scraped: trend ideas come only from Meta's official APIs through an account the shop connects (or the public Meta Ad Library), from other sources whose terms allow it, or from links and screenshots a person gives it.

## Version 2 (after Taswar's call, 18 Dec)
- 16 agents now: CEO, CRM Manager, HR, Front Desk, Repair Status, Support Reply, Customer Notes, Customer Call, Trade Parts Buyer, Daily Price Research, Front-end Developer, Back-end Developer, Google Ads, Social Media, Banner Design, Video Editing.
- Customer Call Agent prepares calls only. There is no phone connection in this package; don't add one. Any calling setup is a separate step that needs Taswar's yes.
- CRM Manager reads work hours from CRM records only; no screen capture, keystroke or webcam tools.
- Developer agents draft on branches only; no repo write tokens in this package.
- Daily Price Research waits on Taswar's list of websites; no scheduled run (heartbeats stay off).

## Hard limits (same as your pilot rules)
- Read-only. Draft and preview only. No POS, CRM or Super Admin writes; no messages, payments, orders, publishing, budget changes.
- The POS hand-offs that exist today stay draft-only and off: stock drafts (`RA_STOCK_DRAFTS_AGENT_TOKEN_SHA256`), reference prices (`RA_REFERENCE_PRICES_AGENT_TOKEN_SHA256`), live chat AI worker (`RA_LIVE_CHAT_AI_AVAILABLE`), POS AI chat pilot (`RA_AI_FEATURE_CHAT_SHOPS`). Don't set tokens or switch these on for this package.
- Heartbeats stay disabled.
- Synthetic data only in tests.
