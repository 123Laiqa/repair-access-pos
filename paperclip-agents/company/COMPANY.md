---
name: Repair Access Virtual Staff
slug: repair-access-virtual-staff
goal: Help Repair Access repair and trade shops answer faster and miss less, with every action approved by a person.
---

# Repair Access Virtual Staff

A Paperclip company of virtual employees for Repair Access (POS for UK phone repair and trade shops).

- **Pilot shop:** Phone Labs, Burnley (test shop, not delivered to a customer).
- **Runtime:** Paperclip 2026.1202.0 and Ollama on vps.repairagent.uk, loopback only, CPU only. Dot (ChatGPT) runs the VPS.
- **Mode:** read-only pilot. Every employee drafts and previews; a person approves. No sending, paying, publishing or saving.
- **Heartbeats:** off for every agent. Agents wake only when a person assigns a task.
- **Budgets:** £0 for every agent. No paid APIs.

## Org chart

```
CEO Agent (ceo): stands in when Taswar is away; decisions queue for him
├── HR Agent (hr)
├── Commercial Settings Agent (commercial-settings): commissions, vouchers, fees and plan perks; Taswar approves in Super Admin
└── CRM Manager Agent (ops-manager): divides tasks, agrees times, tracks the 8-hour shift
    ├── Front Desk Booking Agent (front-desk)
    ├── Repair Status Agent (repair-status)
    ├── Support Reply Agent (support)
    ├── Customer Notes Agent (customer-notes)
    ├── Customer Call Agent (customer-caller): prepares AI-disclosed calls; a person says yes to each call
    ├── Trade Parts Buyer (parts-buyer)
    ├── Daily Price Research Agent (pricing-research)
    ├── Market and Trend Research Agent (research-scraper): price readings and banner/video trend ideas; no Instagram or Facebook scraping
    ├── Front-end Developer Agent (frontend-dev)
    ├── Back-end Developer Agent (backend-dev)
    └── Google Ads Agent (marketing-ads)
        ├── Social Media Posting Agent (social-media)
        ├── Banner Design Agent (banner-design)
        └── Video Editing Agent (video-editor)
```

Every agent loads two shared skills: `repair-access-guardrails` and `repair-access-pos-terms`, plus its own playbook.
