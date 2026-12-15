# Support runbook (F12.14)

How to respond when something goes wrong, and how the pilot is
run. The same procedures are presented in-app on the support
center (`/businesses/{business}/support`, lang `support.php`).

## 1. When the system is down

1. Open `GET /health` from outside the system. It reports the
   database (real PDO ping), the cache, the queue table, the
   disk and the backup freshness. A down serving check returns
   HTTP 503 with `status: degraded`.
2. If the database is down: check that the database service is
   running, then restart the app.
3. If the page itself does not load: restart the web server.
4. Note the request ID from any error message (every response
   carries `X-Request-Id`) before contacting support — the
   structured log lines for that request are found by that id
   (`grep '"request_id":"<id>"' storage/logs/laravel.log` when
   `LOG_CHANNEL=json`).

## 2. Backup and restore

- Backups run hourly automatically (`backups:run`). A missed
  hour is recorded as a `missed` point, never a fabricated file.
- From the backup center any point can be downloaded manually.
- A restore is previewed first (affected records, RPO gap),
  then confirmed: it creates a fresh pre-restore backup, puts
  the business in maintenance mode (writes return 423), applies
  the snapshot, reconciles, and rolls back automatically on
  any failure. The restore never reads from Google Drive — Drive
  is an offsite copy only, and only while its legal gate is open.
- Retention: 24 hourly / 30 daily / 12 monthly points. The
  newest known-good point is never deleted.

## 3. Rolling back a release

1. Stop the deployment; restore the previous code version.
2. Run the health check (`GET /health`) and confirm the last
   successful backup.
3. Do not delete data and do not edit the database by hand
   during a rollback. If data was corrupted, restore from a
   backup point instead (see §2).

## 4. Daily discrepancy log

At the end of each day, before closing:

1. Compare the cashbox with the ledger balance.
2. Review the day's stock movements against the day's invoices.
3. Record any difference in the discrepancy log with its cause
   before the day is closed. An unexplained difference is not
   closed over — it is escalated (see §5).

## 5. Escalation

1. File a report from the support center with the request ID
   and a screenshot. Severity `critical` is for sales stopped
   or data loss.
2. Call the support contact recorded on the support center
   (the pilot checklist tracks whether one is set).
3. The accountant reviewer (named on the support center) is
   the escalation path for posting-rule questions; the legal
   reviewer is the path for PDPL and Drive-consent questions.

## 6. Pilot checklist

The support center shows the pilot checklist: seven live items
computed from real state (opening balances posted, a staff
member enrolled, the support contact, the accountant reviewer,
a recent successful backup, printing configured, the owner's
2FA) and three owner attestations (the guide was read, the
rollback was rehearsed, the discrepancy log is rehearsed).
"Signed" means every item is done. The checklist reports; it
does not sign the Phase 12 gate — the gate review (accountant
sign-off, legal review) is separate.
