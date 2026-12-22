# CRM staff phone app: server part

Sign-in (password and two-step code), own tasks, follow-ups and tickets for `mobile/crm-staff`. No finance, payroll, HR or admin.

Batch 2 (22 Dec 2026, `MobileStaffMoreController`): clients (search, open tickets and work, internal notes, follow-ups), new ticket, ticket assignment (`tickets.assign`), My day (view the plan, check in on a block). Same services and access checks as the web pages (`ClientActivityService`, `TicketService::create/assign`, `EmployeeDayPlanner::answer`). Written from the CRM patches, not the live CRM code: run `files/tests/Feature/MobileStaffApiTest.php` inside a copy of the live CRM before release. Batch 3 (`MobileStaffExtraController`): leads and renewals (read only; call logging and service changes stay on the web), Ask AI chat (needs `crm/ask-ai` installed and switched on, otherwise answers `available: false`), and alerts from the web's sound alerts (same feed and same personal settings). Where the route line is already in, `install.php` copies the new controller and the updated routes file over.
`install.php` adds its own files and one line to `routes/api.php`; the web CRM and the HR pilot are untouched. Replaces
`CRM-Mobile-Staff-API-2026-12-10.patch`, which no longer fits the live CRM.

- Release: `ra-release.sh` action `crmmobile` (code and database backup, undoes itself on failure). `crmmobilecheck` is read-only.
- Off: `CRM_MOBILE_API_ENABLED=false`.
