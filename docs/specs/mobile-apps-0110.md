# Staff mobile apps (brief 0110): assessment and API foundation

Status: **foundation built on staging only, behind a feature flag (off by default).**
There has been no store submission, no publication, no signing, no push credentials and no production change.

## 1. What already existed

| Asset | Exists? | Notes |
|---|---|---|
| React Native / native staff app | **No** | No mobile source in this repository or the CRM branches. |
| Staff API | **No** | The only `api/v1` surface is the customer retail API (`api/v1/retail`), plus the device APIs for the customer display and desktop tills. |
| Staff sign-in with two-step (TOTP + recovery codes) | Yes (web) | Reused as-is. On the web, two-step is required only for owners and managers. |
| Roles | Yes | owner, manager, cashier, technician. **There is no warehouse role**: a warehouse is a branch flag (`is_warehouse`). |
| Branch assignment | Yes | The owner sees every branch; other staff see the branches assigned to them. |
| Multi-shop accounts | **No** | Each user belongs to one shop (`users.ra_shop_id`). A switcher across shops has no data model behind it. |
| Privacy Lock | Yes | Reused: a locked account gets 423 on every mobile call. |
| Feature switches per shop | Yes | Reused to filter the home tiles. |

## 2. What this PR adds (staff API foundation)

- `POST /api/v1/staff/auth/login`: checks the password and returns a short-lived challenge (5 minutes, 5 attempts).
  It returns no token yet. Staff without two-step get `403 mfa_setup_required` and must set it up on the web first.
- `POST /api/v1/staff/auth/mfa`: takes a TOTP code (replay-protected) or a recovery code and issues the phone token (`ramob_…`, stored hashed).
- `GET /api/v1/staff/context`: returns the user, shop, allowed branches (with the warehouse flag), the active branch, a role-based home screen (warehouse, overview, counter or jobs) and home tiles filtered by shop features.
  No tiles are returned until a branch is chosen.
- `POST /api/v1/staff/context/branch`: switches branch, only between allowed branches.
- `GET /api/v1/staff/sessions` and `POST …/sessions/{id}/revoke`: a person can sign out their own phones; the owner can sign out anyone's in the shop.
- `POST /api/v1/staff/auth/logout`.
- Web screen **Account → Signed-in phones** (`/account/phones`, screenshot 84).
- A phone signs out automatically when any of these change: password, two-step setup, role, account status.
  It also signs out after 14 days idle and 60 days at most.
- Two-step is required for **all** roles on mobile. This is stricter than the web, and it is a conservative default that Dot can relax.
- The API is read-only apart from signing in, choosing a branch and signing out. **There are no offline writes**, as the brief requires.

Tests: `tests/Feature/RaMobileStaffApiTest.php`, 9 tests.
They cover the flag being off, the mfa-required gate, the challenge flow, TOTP replay, the recovery code, the branch switcher, cross-shop and branch isolation, revocation and the automatic sign-out on a credential change.
Staging e2e: `stage/e2e-mobile.js`, which signs in, checks the context, switches branch, has the owner sign the phone out, and confirms the phone gets 401.

Rollback: set `RA_MOBILE_STAFF_API_ENABLED=false` (the default) and every route returns 404.
The migration only adds two tables (`ra_mobile_challenges`, `ra_mobile_sessions`), and its `down()` drops them.

## 3. Proposed first pilot order

1. **Sign-in, branch switcher, signed-in phones** (this PR).
2. **Read-only home** per role: sales today and repairs due, with amounts hidden by default; stock alerts for warehouse branches.
3. **Repair job lookup and status update for technicians.** This is the first write. It goes online-only through the existing repair status service, with the same audit.
4. **Stock lookup and IMEI scan with the camera.** Read-only; it reuses the IMEI search.
5. **Stock-request approve/receive for warehouse branches.** It reuses the stock-requests workflow.
6. **Push notifications** (job ready, stock request waiting), once push credentials exist.
7. Later, and only after separate approval: **taking payments on the phone, printing and offline writes.**

## 4. Workflows that need device or backend work

| Workflow | Backend | Device |
|---|---|---|
| Home tiles with real figures | New read endpoints (aggregates only, no customer identifiers) | — |
| Repair status update | Thin API over the existing service | — |
| IMEI/barcode scan | Reuse the IMEI search | Camera permission; testing on real phones |
| Push notifications | Device-token table, send queue | APNs key and FCM project (**blocked**: credentials) |
| Card payments on the phone | Payment-terminal integration | Real reader hardware (**blocked**) |
| Receipt/label printing | Print job format | Bluetooth printers (**blocked**: hardware) |
| Home-screen widgets | Widget feed (no identifiers, IMEIs, contacts, notes or payroll; amounts hidden by default) | Native widget code per platform |
| Offline writes | Out of scope until separately approved | — |

## 5. What can be shared across platforms without sharing tenants

- One codebase (React Native or similar) for iOS and Android, and one binary per store.
  There are **no separate retail or trade binaries**: the shop's mode comes from `context`.
- One staff API, with tenancy enforced on the server from the token (shop, then allowed branches).
  The app never sends a shop id, and every query is scoped by the token's user.
- Shared UI components and design tokens matching the POS style.
- Per-shop settings (features, branding) are read at runtime, not compiled in.
  No shop data is bundled in the app.

## 6. Remaining true blockers

| Blocker | Owner |
|---|---|
| Apple and Google developer accounts, app signing, store listing and release approval | Abbas |
| APNs key / FCM project for push | Abbas (credentials never go in chat or Drive) |
| Whether staff work across more than one shop: needs a membership model before any shop switcher | Dot (product decision) |
| Whether two-step stays mandatory for cashiers and technicians on mobile | Dot |
| Real devices for payment readers, scanners and printers | Hardware purchase (not authorised) |
| Choice of app framework and repository for the mobile client | Dot / Abbas |

Not affected: the CRM app (no access widened), the HR pilot, customer messaging, and the AI Chat Builder.
