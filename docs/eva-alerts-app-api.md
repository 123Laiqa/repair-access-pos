# Reminders and alerts for the phone app

Bearer token as for every `/api/v1/staff` call. All answer 404 `alerts_off` where the shop doesn't have it (`RA_EVA_REMINDERS_SHOPS`).

| Call | What it does |
|---|---|
| `GET /api/v1/staff/alerts` | `alerts`, `sound` (on/off), `topics[] {key, name, on}`, `waiting[] {key, count, text, url}`, `reminders[] {id, what, due_at, when, due, every}`, `updated_at`. Numbers only, no customer names, so it can also feed a home-screen widget. |
| `POST /api/v1/staff/alerts` | Any of `alerts`, `sound`, `topics {key: bool}`. Answers like the GET. |
| `POST /api/v1/staff/reminders` | `do`: `add` (`what`, then `minutes`, or `time` HH:MM UK and optional `date`, `every` `day`/`week`), `done`, `later` (1 hour), `stop`, `list`; the last ones but `list` need `id`. |

Topics: `reminder`; for a shop with the old dashboard `approval`, `device`, `order`, `ticket`; with phone notifications on also `repair`, `low_stock`, `trade_order`.

Phone notifications need `RA_MOBILE_PUSH` and the Expo project (Super Admin, Accounts). Each one carries `data.kind` (`eva-approval` and so on), `data.path` (the POS page) and `data.notification_id`.
Android decides sound per channel, so the app must create two: `shop-alerts` (sound) and `shop-alerts-quiet` (no sound). The server picks one from the person's sound choice.
