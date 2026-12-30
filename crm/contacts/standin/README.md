# Stand-in CRM for tests

The CRM's own source is not in this repository. `build.sh <new folder>` makes a small Laravel app with the parts `crm/contacts` touches: the layout and
client controller are the CRM's own (from its published patches), the models, tables and the client and ticket pages are hand-written copies of what the
installers rely on. A pass here shows our code works; `crmaccesscheck` (install.php `--check`) and check.php on the real CRM show it fits.

Tests: `php artisan test tests/Feature/CrmPeopleTest.php` in that folder, then `php crm/contacts/check.php <folder>`.
