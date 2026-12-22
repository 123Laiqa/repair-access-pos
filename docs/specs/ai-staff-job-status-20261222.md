# Staff helper job status (22 Dec 2026)

`GET /api/v1/ai-staff/job-status?ref=RA-R123` with `Authorization: Bearer <token>`. Read only, one job, one shop (`config/ra_ai_staff.php`), 30 calls a minute.
Off until a Super Admin saves the token's sha256 and switches it on at `/admin/ai-staff`.

| Answer | Meaning |
|---|---|
| 200 | `job_ref, shop_id, status, status_label, status_updated_at, estimated_ready_at, device_label, repair_summary` |
| 401 `unauthorized` | Missing or wrong token |
| 404 `job_not_found` | No such job in this shop, or a badly written reference |
| 409 `status_not_supported` | The job has a status outside this contract. Ask a person |
| 429 | Too many calls. Wait a minute |
| 503 `switched_off` | Off. It says nothing about the job |

- `ref` may be `RA-R123`, `#123` or `123`.
- `status_updated_at` (UTC) can be null when the POS has no record of the change.
- `estimated_ready_at` is a date without a time, or null. It is the due date staff entered, so it can be in the past.
- POS "completed" is returned as `ready_for_collection` with the label "Repair finished, collection not recorded": read out the label, not just the status.
- `device_label` and `repair_summary` can be null. The summary is the booked repair name, never the fault text or notes, which can hold passcodes and phone numbers.
- On anything but 200, the helper must say it could not check, and must not guess.

Rollback: switch off in Super Admin. The settings table can stay.
