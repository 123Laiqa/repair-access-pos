# MySQL migration check (16 Dec 2026)

Branch `claude/mysql-ci-check-20261216`, based on `main` (3654422). Handover gotcha 2.

## Added

- `.github/workflows/mysql-migrations.yml`: on any push or pull request that touches
  `pos/database/migrations`, runs every migration on **MySQL 8.0** (strict sql_mode,
  `explicit_defaults_for_timestamp=0`, which reproduces the "second TIMESTAMP NOT NULL" refusal)
  and **MariaDB 10.6** (strict sql_mode), plus Laravel's own strict mode
  (`ONLY_FULL_GROUP_BY` and friends).
- `pos/tools/ci/mysql-migrations.sh`: the same check, runnable by hand.
  1. Fresh install (`migrate:fresh`), must leave 0 pending.
  2. Upgrade: an empty database gets the migrations that already existed at `BASE_REF`
     (`origin/main`, or the pull request's base), then plain `migrate` applies the new ones,
     like a deploy onto an existing server.
- `pos/tests/Unit/RaMigrationMysqlSafetyTest.php`: database-free guard in the normal suite.
  Flags generated index / foreign key names over 64 characters and new tables with more than one
  `timestamp()` column that is NOT NULL without a default.

## Found and fixed (fresh installs only; already-migrated servers are not affected)

1. `2026_12_06_100000_website_settings_s1_s5`: unique index on `ra_postcode_tariffs` generated a
   66-character name. Now named `ra_postcode_tariffs_shop_type_prefix_unique`. The table is only
   created when missing, so the live database keeps whatever index it has. On the live server
   check `SHOW INDEX FROM ra_postcode_tariffs` once; nothing needs changing for it to work.
2. `2026_11_30_000009_add_retail_stripe_checkout_state`: the duplicate check used `select *`
   with `GROUP BY`, which MySQL 8 refuses under `ONLY_FULL_GROUP_BY`. It now selects only the
   grouped column. Same result; the live server already ran it.

## Evidence (this sandbox, Docker)

- MySQL 8.0 strict: fresh install 243/243 ran, 0 pending. Upgrade from `a4a358e`
  (217 migrations) to this branch: 0 pending.
- MariaDB 10.6 strict: fresh install and upgrade from `origin/main`: 0 pending.
- Before the fixes: MariaDB stopped at the 66-character index; MySQL 8 stopped at the GROUP BY.
- The unit test fails on unfixed `main` with the 66-character name, and passes here.

## Rollback

Revert the commit. The two migration edits only matter on a database that has not run them.
