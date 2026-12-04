# Observability (F12.13, E12.24)

How to see what the app is doing, find an error, and measure
performance. No third-party error-reporting service is wired in
(no Sentry/Flare account or DSN) — the structured log is the
reporting channel.

## Request IDs

Every web response carries an `X-Request-Id` header
(`RequestId` middleware, first in the web group). An incoming
id is honoured when it is a short printable string; otherwise a
fresh UUID is minted. The same id is attached to every log
record (see below), so support finds the exact log lines from
the id a user quotes — including on error pages.

## Structured logs

The `json` channel (`config/logging.php`) writes one JSON object
per line to `storage/logs/laravel.log`, with `request_id` +
`business_id` + `user_id` attached by the
`LogContextProcessor`. Enable it in production with:

```env
LOG_CHANNEL=json
```

The default stack stays `single` (plain text), so the live log
format never changes silently. To find one request's lines:

```bash
grep '"request_id":"<id>"' storage/logs/laravel.log
```

## Slow queries

Every query at or over `PERF_SLOW_QUERY_MS` (default 500 ms) is
logged as a structured warning (`slow_query`) with the SQL (with
placeholders), the duration and the binding COUNT — the binding
values are never logged. The `SlowQueryRecorder` counts them for
the benchmark commands. To see them:

```bash
grep '"slow_query"' storage/logs/laravel.log
```

There is no alert rule on slow queries yet — the log is the
signal.

## Health checks

`GET /health` (unauthenticated) reports the database (real PDO
ping), the cache (write + read a probe key), the queue (the
`jobs` table is reachable), the disk (free space on the storage
path against `PERF_HEALTH_DISK_MIN_FREE`, default 1 GiB) and the
backups (the age of the `health:last_backup_run` key, touched by
`backups:run` after every run; `ok` when fresh, `stale` when
older than `PERF_HEALTH_BACKUP_MAX_AGE` minutes, default 120,
`never` when absent). A down database/cache/queue/disk returns
503 with `status: degraded`. A stale backup is REPORTED but
never flips the serving status — a stale backup must not take
the app out of rotation.

## Benchmarks (roadmap volumes)

Two commands, both refusing production, both reporting
p50/p95/max per query class and asserting NO latency target
(the roadmap specifies none):

```bash
php artisan catalog:benchmark-search --products=50000   # F3.4
php artisan inventory:benchmark-movements --movements=1000000   # F12.13
```

Both seed a dedicated benchmark business (`Search benchmark` /
`Movements benchmark`) in batches of 1000 and measure 20 runs
per query class. The movements benchmark measures the ledger
balance (`StockMovement::ledgerBalance`), the paginated
movements list (latest 50) and the source lookup, and reports
how many slow queries the run observed.

Numbers on sqlite are indicative only — the MySQL 8.4
measurement at the roadmap volumes must be re-run on the live
VPS before the Alpha gate.
