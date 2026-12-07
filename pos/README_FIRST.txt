W128 — Super Admin Website API Management (Repair Access POS)
STATUS: SOURCE PATCH ONLY — NOT INSTALLED OR TESTED ON LIVE SERVER.

REQUIREMENTS: Laravel 12 POS; W122 ra_api_clients migration and W123/W124/W126 API routes installed.
NO NEW DATABASE TABLES. No real API secrets included. Existing API authentication is unchanged.

IMPORTANT SCOPE COMPATIBILITY: W122-W126 currently compare ra_api_clients.scope to ONE EXACT scope.
Therefore choosing catalogue:read, bookings:write and bookings:read creates THREE separate API clients/tokens.
Do not combine scopes into one comma-separated scope without upgrading every API endpoint.

INSTALL (cPanel File Manager, no terminal):
1. Backup site files and database.
2. Extract ZIP locally. Copy app/Http/Controllers/RaW128WebsiteApiAdminController.php to matching POS path.
3. Copy resources/views/ra/w128-website-apis.blade.php and w128-issued-keys.blade.php to matching POS path.
4. Copy routes/ra_w128_website_apis.php to matching POS path.
5. Edit POS routes/repair_access.php. Add this ONE LINE at the END of the file (outside any group):
   require __DIR__.'/ra_w128_website_apis.php';
6. Do not remove any existing routes. If routes are cached, the hosting must clear route cache via its supported deployment controls; file edits alone may not refresh cached routes.
7. Log in as active Super Admin and visit /admin/website-apis (if repair_access.php is loaded without a prefix; see below).
   IMPORTANT: The current routes/repair_access.php is loaded with its own prefix in routes/web.php on some installs. Match the actual admin URL prefix. If existing platform overview is /admin, new URL is /admin/website-apis.
8. Generate test keys for a NON-PRODUCTION test shop where possible; verify each key against its endpoint; verify other scopes fail; verify revoked token fails.
9. After confirmation, update the disabled sidebar Website APIs link to the named route: route('ra.w128.apis.index'). The sidebar file was not included in the provided source snapshot; do not guess or overwrite it.
10. No website integration is needed now; keys can be created and revoked for later use.

SECURITY:
- Only active, non-deleted super_admin is authorized for GET/POST; normal auth and CSRF apply.
- Tokens are cryptographically random, hashed in DB, shown once in POST response, not written to audit logs or session.
- Audit events record client IDs/scopes only when ra_audit_logs exists.
- Existing keys are not modified except an explicit revoke.
- If token display is interrupted, revoke that client and create a new key.
- Do not paste raw keys in ChatGPT, tickets, Google Sheets or screenshots.
- Confirm production route prefix, ra_audit_logs column compatibility and server cache handling before enabling.
