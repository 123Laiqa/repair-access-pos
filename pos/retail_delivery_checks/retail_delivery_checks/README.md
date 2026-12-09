# Retail POS — guarded preflight and production acceptance

Run on the Laravel deployment using a shell; this script only reads code, runs route discovery and PHP lint. It does NOT connect to the production DB, migrate, send mail, modify stock or process money.

```bash
cd /home/phonelabs/repair-access
python3 /path/to/check.py /home/phonelabs/repair-access > /tmp/retail_pos_preflight.json
```

The script exits with code 2 when any preflight requirement is unmet. Missing PHPUnit extensions on the uploaded ZIP inspection environment are an environmental failure, not a claim that production has this problem.

## Mandatory before customer handover (separate, authorized staging/live exercises)

1. Verify code/DB backup and restore candidate against exact deployed SHA-256. Never clear live historical data to make a test pass.
2. Owner and cashier login, cross-branch denial, Super Admin/shop boundaries.
3. Controlled sale with a dedicated test SKU and serialized unit; receipt, paid/unpaid status, stock ledger.
4. Refund/return and invoice history; reject duplicate replay, no invented external money movement.
5. Till opening, cash movements and close; reconcile to sale and refund.
6. Stock transfer/receive, GRN and supplier record, branch isolation.
7. Repair intake, quote approval, parts deduction, status, handover/warranty.
8. Super Admin model enable twice, disable/re-enable, shop override preserves local identifiers and media.
9. Buy, Sell, Repair and Accessories website requests; cross-shop isolation, secure customer account history.
10. Known website host works; unknown host 404; support account ticket/reply scoped to exact shop/customer.
11. Verify mail to an approved test inbox, retries and opt-in. Confirm no queued live messages during testing.
12. Record an authorized shop-owner sign-off and code hashes. No release without production rollback.

Do not reapply the older customer-support middleware patch: the uploaded source already has it.

This preflight is NOT an end-to-end test, feature completion, or certification of production readiness.
