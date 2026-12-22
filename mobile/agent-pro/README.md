# Repair Agent Pro

The shop owner's assistant app for Android and iPhone: text chat and hands-free voice. Server: `pos/app/Services/AgentPro`, switch `RA_AGENT_PRO` (off).

- Owners only, with the POS password and authenticator code. Super Admin gives each shop a tier at `/admin/agent-pro`.
- The POS answers figures, pages and switches itself. Paid AI companies stay locked off by `RA_AGENT_PRO_PAID_AI`.
- Speech is turned into words, and answers read out, by the phone. No sound reaches Repair Access.
- Every change is a card with Yes and No. Saying "yes" never changes anything. A changed switch can be undone for 24 hours.
