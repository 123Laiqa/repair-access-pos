# QA: print agent (batch 9, 15 Dec 2026)

Staging only. Off by default.

## Switch
- `RA_PRINT_AGENT=true` in staging .env, then `php artisan migrate` (migration 2026_12_15_900000, additive) and clear config/view caches.

## Owner setup
1. POS menu > Print agent (owners and managers see it; only owners add or remove computers).
2. Download the print agent (`ra_print_agent.py`, Python 3 standard library only).
3. Add a computer for a branch. The key (`rapa_…`) is shown once and stored only as a hash.
4. On a test computer: `python3 ra_print_agent.py --server https://STAGING --key-file key.txt --printer folder:./printed` saves jobs as text files. For a real network receipt printer use `--printer tcp://IP:9100`; for a printer installed on Mac/Linux use `--printer lp:NAME`.
5. Print a test page. It appears in the folder or on the printer, and the job shows Printed.

## Printing
- Receipt page: "Send to shop printer" (shows only when the sale's branch has an agent). Owner, manager, cashier; non-owners only for their own branches.
- Repair detail: "Print ticket" (customer first name only, no phone, no surname).
- 80mm layout, 48 characters a line, £ printed with the printer's own character set, paper cut at the end.

## Behaviour to check
- An agent only receives jobs for its own branch. Two agents can't take the same job.
- A job the agent never confirms goes back in the queue after 5 minutes; after 3 tries it shows Failed with the printer's message.
- Removing an agent stops it at once (the program exits with a clear message).
- Jobs older than 7 days are deleted.

## Known limits
- Not tested on a physical printer yet. Labels (batch 7) still print from the browser.
- No cash drawer kick, logo or barcode on receipts yet.
- Windows needs a network printer (tcp) or folder mode; there's no Windows spooler mode yet.

## Tests
`php artisan test tests/Feature/RaPrintAgentTest.php`: 6 pass. Agent script checked against a stub server (folder mode) and a local socket (tcp mode). Full suite: 2106 pass, 13 failures that also fail on main.
