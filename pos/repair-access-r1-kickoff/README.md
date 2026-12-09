# Repair Access — Retail R1 Kickoff (W136-A)

## Purpose
Read-only audit of the actual live server before applying Step 32 or repair lifecycle changes. The ZIP is an older snapshot and must not overwrite live files.

## Installation
Upload only `r1_readonly_audit.sh` to the project root, or copy its text into a local file. Run:

```bash
cd /home/phonelabs/repair-access
bash r1_readonly_audit.sh . > storage/app/r1_audit_output.txt 2>&1
```

The output redirection writes a **log file only**; the script does not intentionally write database records, execute migrations, or change source files. Inspect the log for unexpected sensitive content before sharing; avoid publishing any secrets. To display only relevant lines:

```bash
grep -E 'R1_READ_ONLY_AUDIT|Project:|Laravel|PASS|FAIL|MISSING|phpunit|APP_ENV|DB_CONNECTION|DB_DATABASE|DB_URL|Audit complete' storage/app/r1_audit_output.txt
```

## Release gate
1. Confirm Step 32 was applied and source checksums match the live code.
2. Verify testing uses in-memory SQLite without overriding environment or DB URL.
3. Add W136 isolated regression tests for repair payment and collection.
4. No production sales/refunds/stock writes for QA.
5. Complete website API-to-POS contract after retail repair workflow passes.

## Rollback
No application changes. Remove this script and its log if desired.
