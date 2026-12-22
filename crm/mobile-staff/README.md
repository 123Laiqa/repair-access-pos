# CRM staff phone app: server part

Sign-in (password and two-step code), own tasks, follow-ups and tickets for `mobile/crm-staff`. No finance, payroll, HR or admin.
`install.php` adds its own files and one line to `routes/api.php`; the web CRM and the HR pilot are untouched. Replaces
`CRM-Mobile-Staff-API-2026-12-10.patch`, which no longer fits the live CRM.

- Release: `ra-release.sh` action `crmmobile` (code and database backup, undoes itself on failure). `crmmobilecheck` is read-only.
- Off: `CRM_MOBILE_API_ENABLED=false`.
