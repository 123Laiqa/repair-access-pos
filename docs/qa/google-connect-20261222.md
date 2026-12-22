# Connect with Google (22 Dec 2026)

Built, switched off (`RA_GOOGLE_CONNECT`, default false). Not live. No real Google sign-in has been made with it.

- One page, `/pos/google`: Drive and Sheets; Analytics and Search Console (one sign-in); Business Profile; Ads. Owner connects, manager views.
- One return address for every POS address: `https://{staff host}/pos/google/callback`. It has no session and saves nothing. It passes
  Google's one-time code only to the staff address or an active registered shop address named in an encrypted 15-minute state.
  The same owner, shop and browser session must finish the exchange.
- The older Connect buttons use the same address while the switch is on, and keep their own addresses while it is off.
- Services with no keys of their own use the Google sign-in app saved in Super Admin > Accounts.
- Each service still needs its own switch: `RA_GOOGLE_INSIGHTS` + `RA_GOOGLE_INSIGHTS_PROVIDER=google`, `RA_GBP_API_ENABLED`,
  `RA_MARKETING_ENABLED` + `RA_GOOGLE_ADS_ENABLED` + `RA_GOOGLE_ADS_PROVIDER=google`. A service that is not ready shows "Coming soon".
- Google Ads: API version v21 has been retired by Google, default is now v25. Developer tokens were retired on 9 Sep 2026; one is sent only if still set.
- Disconnecting one service does not revoke at Google while another service of that shop is connected, because Google revokes all of them together.

Tests: `RaGoogleConnectTest` (14). No migration. Rollback: set `RA_GOOGLE_CONNECT=false`; saved connections stay.
