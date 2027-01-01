# Customer MCP adapters · review only

All three are off. No deployment, release, publication or signup. Only the central publisher may release after a real ChatGPT shop 24 pilot, owner approval and verification of provider terms, pricing, usage limits, privacy and account eligibility. Require a separate supervised synthetic connection before any customer use. No promise of free access, listing, discoverability or compatibility with a particular account.

## Provider evidence and limits

1. [Grok customer connectors](https://docs.grok.com/grok/connectors) documents New Connector → Custom, a reachable MCP URL, authentication and tool discovery. Its exact customer OAuth callback and support for our complete OAuth profile remain unverified. The profile has no production callbacks. Do not substitute a Grok Build callback. The [xAI developer remote MCP API](https://docs.grok.com/developers/tools/remote-mcp) accepts a server URL, label, tool filter and optional authorization, over Streaming HTTP or SSE. It does not support require_approval or connector_id. This stage never sends it an endpoint, token or request.
2. [Mistral Vibe Work](https://docs.mistral.ai/vibe/work/web/connectors/mcp-connectors) supports admin-added Custom MCP Connectors over HTTPS and OAuth 2.1 dynamic registration. Keep manual approval for every function. Dynamic tool discovery, resources and automatic prompt templates are unsupported. Reconnect after role changes and always recheck role on calls. No verified customer custom callback, so production callbacks are empty. Studio debugger and other integrations are different surfaces.
3. [Perplexity custom remote connectors](https://www.perplexity.ai/help-center/en/articles/13915507-adding-custom-remote-connectors) supports personal and admin-added organizational connectors, Streamable HTTP or SSE, OAuth discovery and dynamic registration or supplied client credentials. Members need organizational permission. This stage accepts only per-person OAuth over the existing HTTP route. Reject shared administrator authorization operationally before pilot because the POS cannot inspect that setting. No API key, anonymous access, local bridge or assumption about API or search products. Pin exactly one published callback per deployment, https://www.perplexity.ai/rest/connections/oauth_callback or https://enterprise.perplexity.ai/rest/connections/oauth_callback.

## Controls

Each RA_GROK, RA_MISTRAL or RA_PERPLEXITY prefix has independent _CONNECTOR_SHOPS and _CONNECTOR_REDIRECT settings. Both default empty. Only explicit numeric shop lists and a reviewed literal callback qualify. Grok and Mistral require a reviewed code change. Never use a wildcard or accept a caller-provided server, secret or redirect override. The POS operator must verify the fixed public HTTPS origin before any future pilot. The mock harness uses localhost.

The owner must enable a shop, then each user signs in through the POS, including applicable MFA and consent. Shared #533 registration, S256, exact resource, pos scope, link checks, refresh, disconnect and audit apply. Verify provider state, PKCE, resource on both grants and refresh, scope, DCR and native approval behavior during a supervised pilot. Incompatible clients stay off. Native manual approval settings are controlled by the provider account.

Owners, managers, cashiers and technicians may read shop name, permitted branch name and role. Only owners and managers may preview an anonymous repair draft from fixed device and service choices. There is no persistence of the draft or approval route. Booking requires separate manual POS entry. No customer records, messages, arbitrary pages, financial actions, deletes, saves or confirmations. Tool use writes audit metadata.

## Reproducible review

Verified main bd0739a3b17bf83be9dbf97fd4ea316bb89c0742. Fast-forwarded the staging branch to existing PR #533 89e175411f9902cba14f4bdbe07fc32004425b8d. For cumulative dot/release-533-uuid-20270101 at 256bfd5e15dc7a092da63ccaec173389e938aad6, apply only the following adapter commits in order to a disposable checkout. No additional schema or release changes.

- Grok and shared restrictions 645890fe7ca81d58f70cda211a6c1a727cdfd189
- Mistral bad2b920d27e59b37cfecb2b8aa43a50bcd83270
- Perplexity 6fc353a26ce5f6024fc47c42f7ead25d7da62941

Changed paths under pos are app/Http/Controllers/{RaConnectedAppsController,RaConnectorController}.php, app/Services/Connector/{Connector,Links,PilotConnector,Tools}.php, config/ra_connector.php, resources/views/ra/connector/{ask,index}.blade.php and tests/Feature/Connector/PilotConnectorTest.php. This report is docs/connector/provider-pilots.md.

PHP 8.4.29, PHPUnit 11.5.57, SQLite in memory. Run from pos with isolated testing configuration and a temporary application key. No real records or provider traffic.

- php vendor/bin/phpunit tests/Feature/Connector/PilotConnectorTest.php passed 4 tests and 446 assertions. Two synthetic tenants, simulated Grok and Mistral callbacks and each published Perplexity callback. Native registration, consent, token, refresh, initialize, list, call, owner shutdown and isolation.
- php vendor/bin/phpunit tests/Feature/Connector --stop-on-error passed 48 tests and 3581 assertions. Baseline 44 and 3135.
- git diff --binary 89e17541 6fc353a2 piped to git apply --index in the detached cumulative UUID checkout applied cleanly. The same full connector command passed 49 tests and 3591 assertions there, including synthetic shop 24. No live pilot, paid API, real provider approval, production database or production action tested.

Rollback while staged simply leaves these commits out. On this branch revert code in reverse order with git revert 6fc353a2 bad2b920 645890fe. For cherry-picks use their local equivalents. If ever piloted, first switch each shop off to revoke existing links, remove provider connections and blank both settings per profile through the central publisher. Keep the shared #533 core and its schema intact.
