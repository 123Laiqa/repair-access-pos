# Claude shop 24 pilot handoff

Use the single Claude commit on top of the four cumulative UUID-corrected changes ending at `256bfd5e15dc7a092da63ccaec173389e938aad6`. Do not apply #533 or its migration again. This change adds no migrations, new provider, client secrets or deployment steps. The existing Claude custom connector, callbacks and sign-in stay in place.

## Controls

The existing Claude allowlist and owner switch still govern connection and visibility. Keep `RA_CLAUDE_TRADER_SHOPS` empty. This separate allowlist controls only the trader price, product and stock paths listed in ClaudePilot. It does not grant a staff role. Price changes need existing price permissions. Stock changes need stock permissions and native approval. Price fields within stock changes need both permissions. Other trader holds and the native person-only rules remain in force. Leave Eva's switches unchanged.

The referral question follows the shop's counter-booking setting. The connector gives the counter's choices without recent calls or contact details. Returns use the authenticated receipt page and offer up to 50 available lines. Open larger receipts in the POS. Payment methods on forms come from the actual submitted selection, including an unchanged default. Disabled native financial routes remain disabled.

## Release gate

Only after the central publisher authorizes an isolated pilot, constrain both Claude allowlists to 24 on that pilot and refresh its configuration. The owner must review visibility, enable Claude and connect their own account through POS sign-in and MFA. Verify actual account eligibility and callback, role and branch restrictions, a synthetic price change, the booking question and a synthetic receipt. Check payment, refund, delete and messaging cards without completing those actions. Decline in the native POS, check status, disconnect and verify the connection stops. A local MCP client does not prove a real Claude Free account can connect. Keep wider availability off pending the owner's pilot result.

## Undo

First turn Claude off in the pilot shop's connected apps so existing links end. Restore previous allowlist values, including blank for the new trader allowlist, and refresh the configuration using the publisher's normal process. Revert just the Claude commit in the integration branch and verify the resulting tree against the pre-patch base if no other work has landed. Do not roll back any migrations or change other assistants. An approved save is a separate business record and is never undone by reverting source.
