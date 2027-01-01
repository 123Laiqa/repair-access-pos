# Read-only testweb configuration preflight

Local candidate based on exact deployed marker `bd0739a3b17bf83be9dbf97fd4ea316bb89c0742`.
It does not deploy code, modify flags/caches, create bookings, send mail, call a provider,
or perform database queries. No credentials or unrelated configuration are printed.
It is separate from the release-hardening patch and has no activation/rollback operation.

For a **separately authorized** invocation via the existing private cPanel Git dispatcher,
the operator must verify the intended checkout commit and place its full lowercase
40-character revision alone in the trusted control file
`testwebpreflight-expected-head`. Request exact action `testwebpreflight` using the
existing action file mechanism. Use the private release log. The action is read-only
apart from existing dispatcher housekeeping (consuming the action file, opening its
private log). Expected-head is not an authorization token or a deployment grant.
Do not expose this dispatcher through HTTP or broad credentials. Its existing action
normalization and other potentially mutating action modes are unchanged. Do not run
against a dirty checkout or an unverified deployed marker.

The shell validates exact checkout HEAD, clean worktree, expected recorded deployed base
and timestamp format, and the six live source blobs actually used by the reader against
that base. It checks the marker and HEAD again when done. The PHP process only uses
Laravel Foundation Application construction and Laravel's dotenv repository/environment
file selection; it never boots framework service providers, routes, console kernel, or DB.
It requires the normal configuration-cache path and refuses overrides. If a cache exists,
the targeted resolved values must strictly match fresh config-only evaluation of the
three exact config sources. It also verifies stable .env/cache contents across the
observation without emitting their hashes. Other cache values are neither validated
nor printed. Uncached output reflects the local CLI environment, which may differ from
web PHP-FPM; independent operator read-only parity check is required if web workers
have environment overrides. This is not a full running-web request or DB binding proof.
A trusted existing vendor/autoloader and PHP/Laravel runtime are prerequisites; this
does not establish whole deployed-tree integrity, vendor/package integrity, runtime
SAPI environment parity or resistance to a privileged concurrent host operator.

Output: one redacted JSON object followed by the shell's terminal
`TESTWEB_PREFLIGHT=ok repo=<sha> deployed=<sha>` line on success. JSON contains
`cache` (absent or targeted-values-match), `status`, postcode enable and exact
approved ordered postcode list, extra-site count, stable SHA-256 of sorted valid
tuples, approved Phone Fix Ripon tuple presence, unlisted count and disabled literal,
booking retry exact safe list/sentinel or redacted count/hash for unlisted shop IDs,
and the existing exact approved target/checkout tuples and three UX switches.
`signed_request_verified:false` is intentional: service settings and actual signed
request host/tenant/branch/active-site DB eligibility have not been tested by this preflight.
Unknown valid extra tuples are never emitted; their count/digest are preserved and
status is blocked. A malformed list, unverifiable cache, source/marker mismatch,
uncertain command result, or blocked profile exits nonzero and never produces terminal
OK. Do not treat JSON alone as approval or success. Do not remove or rewrite unknown
tuples; owner should independently verify the signed site registration first.

Only the new read-only action is added to the legacy runner. No existing action or
switch semantics, live path, approval policy or deployment command is changed. Use
separate authorized release work after the preflight, not this checker, to alter flags.
The source's special legacy single-shop postcode profile `3` remains unchanged;
expanded profiles are configuration candidates only and retain signed-request checks.

Synthetic test commands (supply a local PHP 8.2+ with Laravel's dependencies available,
no production environment or provider credentials):
```sh
php deploy/cpanel/test_testweb_preflight.php
bash deploy/cpanel/test_testweb_preflight.sh /path/to/php /path/to/fixture/vendor/autoload.php
bash -n deploy/cpanel/testweb-preflight.sh deploy/cpanel/ra-release.sh
php -l deploy/cpanel/testweb-preflight.php
```
