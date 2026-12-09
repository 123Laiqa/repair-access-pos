# Stock requests — specification (draft for approval)

Status: **backend batch 1 built (switched off, not live)**. Product owner answered the main questions on 8 Dec 2026: branches request from the main branch and warehouses, optionally from other branches; the holding branch approves; stock stays in transit until the receiver confirms; every part is a switch in Manage features.
Owner: Claude (POS backend). Date: 8 December 2026.

## 1. Goal

Let a branch ask for stock from the shop's **main branch**, a **warehouse**, or
(optionally) **another branch**. The branch that holds the stock approves and
sends it. Sent stock shows as **in transit** until the receiving branch confirms
it arrived. Every part of this can be switched on or off per shop, because most
single-branch shops will never use it.

## 2. Switches (Manage features → Sales & Stock)

| Feature key | Name shown to the shop | Depends on | What it does |
|---|---|---|---|
| `stock-requests` | Stock requests | `retail-stock` | Branches can request stock from the main branch. Master switch. |
| `stock-warehouses` | Warehouse branches | `stock-requests` | Owner can mark a branch as a warehouse. Branches can request from warehouses. |
| `stock-requests-peer` | Requests between branches | `stock-requests` | Branches can request from any other branch of the same shop, not only main/warehouse. |

- All three default **off** for existing shops. Super Admin plans decide whether a
  shop is *entitled*; the shop owner decides whether it is *on* (existing
  entitlement + preference model in `RaShopFeatures`).
- **Switching off** hides the screens and blocks *new* requests, approvals and
  dispatches. Stock already **in transit can still be received** (wind-down), so
  nothing is ever stranded. History stays.
- Switching `stock-warehouses` off keeps the warehouse flag on the branch but the
  branch is treated as an ordinary branch for new requests.

## 3. Warehouse branches

- A warehouse is an existing branch with a new `is_warehouse` flag (additive
  column on `ra_branches`, default false). Owner sets it in branch settings.
- A warehouse **cannot be the main branch** and is **never shown on the public
  website**, booking forms or storefront branch pickers.
- A warehouse keeps normal stock, counts, purchase orders and goods receiving.

## 4. Who can do what

| Action | Owner | Manager | Staff / technician |
|---|---|---|---|
| Create a request for a branch | any branch | branches assigned to them | *open question Q1* |
| Cancel own request (before approval) | yes | yes, own branch | — |
| Approve / part-approve / reject | yes | only if assigned to the **source** branch | no |
| Dispatch (send) | yes | source branch only | no |
| Confirm receipt | yes | destination branch only | *open question Q1* |
| Resolve a delivery problem | yes | no | no |

Requests never cross shops. Every action is checked against shop and branch
assignment on the server.

Allowed source by switch:
- `stock-requests` on → source may be the **main branch**.
- `stock-warehouses` on → source may also be **any warehouse**.
- `stock-requests-peer` on → source may be **any other active branch**.

## 5. Flow and states

```
requested ──approve (full/part)──▶ approved ──dispatch──▶ in_transit ──receive──▶ received
    │                    │                                      │
    ├─reject──▶ rejected │                                      └─report problem──▶ disputed ──owner resolves──▶ received / closed
    └─cancel──▶ cancelled└─cancel (before dispatch)──▶ cancelled
```

1. **Request.** Requesting branch picks a source and adds lines (product, quantity,
   optional note). One request can hold up to 50 lines. A per-form token stops
   double submission.
2. **Approve.** Source branch approves each line: full, **partial** (fewer units,
   reason required) or zero. Rejecting the whole request needs a reason.
   Approval does **not** move stock, but it **holds** the approved quantity at the
   source (Q-STK-3, decided 2026-12-09 0051): approval is refused if that much is
   not free, and held units can't be sold in store or online, removed, counted
   below, or approved for another request. The hold is used up at dispatch,
   released on reject or cancel, and stops counting after `hold_days` (default 7);
   the hourly `ra:stock-holds:expire` job records the release. An approved
   request whose hold expired can still be dispatched if the stock is free.
3. **Dispatch.** Source branch sends the approved quantities. Stock is checked and
   **deducted from the source** at this moment; serial-tracked items need the
   exact serials. Each line becomes a record in the existing `ra_stock_transfers`
   table (status `in_transit`), so current transfer screens, handover print and
   serial handling are reused.
4. **In transit.** The units belong to neither branch's sellable stock. Both
   branches see them under "In transit", and the destination's stock page shows
   "N on the way".
5. **Receive.** Destination confirms receipt. Units are **added to destination
   stock** and serials move branch. If the count is wrong or items are damaged,
   staff choose "Report a problem" instead: the request becomes `disputed` and
   the owner decides (receive what arrived, return the rest to source, or write
   off with a reason). Write-offs are recorded as stock movements.

Each state change is one database transaction with row locks, is safe to retry
(replay returns the same result), and writes an audit log entry with actor,
branch and quantities.

## 6. Data (additive, reversible migrations)

- `ra_branches.is_warehouse` (boolean, default false).
- `ra_stock_requests`: id, ra_shop_id, request_token (unique per shop),
  reference (e.g. `SR-000123`), requesting_branch_id, source_branch_id, state,
  note, created_by, approved_by/at, dispatched_by/at, received_by/at,
  cancelled/rejected by/at + reason, timestamps.
- `ra_stock_request_lines`: id, ra_stock_request_id, ra_product_id,
  requested_qty, approved_qty, received_qty, ra_stock_transfer_id (nullable),
  note.
- `ra_stock_transfers.ra_stock_request_id` (nullable) to link the existing
  transfer row.
- Feature definitions and plan entitlement rows for the three switches.
- `ra_stock_request_holds` (Q-STK-3): request, sending branch, product, quantity,
  status held/consumed/released, released_reason, expires_at.

Rollback: drop the two new tables and two new columns; feature rows removed.
Existing transfers keep working throughout.

## 7. Screens (backend-driven, existing POS styling only)

- **Stock → Requests**: tabs *Needs my approval*, *To send*, *On the way to us*,
  *My requests*, *History*. Badge count on the sidebar item for items waiting on
  the user's branches.
- **New request** form: source picker (only allowed sources), product search,
  quantities, note.
- Request detail page with timeline and printable handover (reuse W79 print).
- Branch settings: "This branch is a warehouse" tick box (only when
  `stock-warehouses` is on).

No new visual design: these use the existing POS layout and components. Any new
visual design goes through the normal design-approval route first.

## 8. Notifications

In-POS only (sidebar badge and list). **No emails** in the first version.

## 9. Tests (required before staging)

- Each switch off: screens 403/hidden, new actions refused, in-transit receive
  still allowed.
- Source rules per switch combination; warehouse never on the public website and
  never main.
- Role/branch matrix from section 4, including a manager not assigned to the
  source trying to approve.
- Cross-shop isolation for every action.
- Partial approval, zero lines, reject, cancel before/after approval.
- Dispatch with insufficient stock; serial items (missing/duplicate/wrong-branch
  serials).
- Stock totals: source down at dispatch, destination up at receipt, nothing
  double-counted, never negative.
- Duplicate and concurrent submit of each step (one effect only).
- Dispute resolution paths and their stock movements.
- Migration rollback.

## 10. Open questions (defaults used unless you say otherwise)

- **Q1. Staff role.** Default: staff and technicians can *create* requests and
  *confirm receipt* for their own branch, but cannot approve or dispatch.
- **Q2. Partial fills.** Default: yes, the source can send fewer than asked,
  with a reason. The rest is closed, not left open as a back-order.
- **Q3. Reserve on approval.** ~~Default: no.~~ **Decided (Q-STK-3): yes**, hold at
  approval, release on cancellation or expiry. Built, see section 5 step 2.
- **Q4. Auto-request at low stock.** Not in the first version (existing
  low-stock thresholds could suggest a request later).

## 11. Build status

| Part | State |
|---|---|
| Switches, warehouse flag, tables, request → approve → dispatch → receive, dispute settlement, in-transit totals, audit | **Built** — `RaStockRequests`, `/pos/stock-requests/*` (JSON), 13 tests |
| A warehouse can never be the main branch | **Built** |
| Q-STK-3 hold at approval: refused when not free, counted in checkout, online orders, adjustments, counts, transfers, supplier returns, stock files and the inventory screen; release on reject/cancel/expiry | **Built** — `RaStockRequestHolds`, 4 more tests (17 total) |
| Screens (section 7) | **Next (Claude designs in the existing POS style, per the 8 Dec ownership decision).** The JSON endpoints are ready. |
| Hide warehouses from the public website, booking forms, storefront branch pickers and shop APIs | **Built** — `RaPublicBranches`; a warehouse may still dispatch UK delivery orders and cannot be a website's default branch. |
| Sidebar badge | With the screens. |
