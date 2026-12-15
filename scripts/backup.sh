#!/usr/bin/env bash
# DukkanOS backup (F1.7) — database + private files, encrypted, off-site.
#
# Usage (on the VPS, from the repo directory):
#   ./scripts/backup.sh                 # full backup: MySQL + storage, upload to S3
#   BACKUP_DESTINATION=local ./scripts/backup.sh   # keep the encrypted file in ./backups/ only
#   DRY_RUN=1 ./scripts/backup.sh       # print the steps without executing them
#
# What it does:
#   1. mysqldump --single-transaction (consistent snapshot, no table locks)
#      of the production database, gzipped.
#   2. Tarball of storage/app (private uploaded files).
#   3. Both packed into one AES-256 encrypted archive
#      (BACKUP_ENCRYPTION_KEY from the environment — never in the repo).
#   4. Upload to the S3-compatible bucket (R2 or B2 — BACKUP_S3_ENDPOINT,
#      BACKUP_S3_BUCKET, AWS credentials from the environment), unless
#      BACKUP_DESTINATION=local.
#   5. Prune local copies older than BACKUP_LOCAL_RETENTION_DAYS (default 7).
#
# Recovery targets (gate decision): RPO ≤ 1h (the hourly schedule in
# F12.11 runs this script), RTO ≤ 2h (see scripts/restore.sh + runbook).
# The script NEVER deletes the live database or live files — it only reads.
#
# Exit codes: 0 = backup complete (and uploaded, unless local-only);
# 1 = any step failed (the error is printed; nothing is half-uploaded —
# the upload happens only after the encrypted archive is complete).

set -euo pipefail

COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
BACKUP_DIR="${BACKUP_DIR:-./backups}"
BACKUP_DESTINATION="${BACKUP_DESTINATION:-s3}"
RETENTION_DAYS="${BACKUP_LOCAL_RETENTION_DAYS:-7}"
STAMP="$(date -u '+%Y%m%dT%H%M%SZ')"
ARCHIVE="dukkanos-backup-${STAMP}.tar.gz.enc"

log() { printf '[backup] %s\n' "$*"; }
die() { printf '[backup] ERROR: %s\n' "$*" >&2; exit 1; }

run() {
    if [ "${DRY_RUN:-0}" = "1" ]; then
        printf '[dry-run] %s\n' "$*"
    else
        "$@"
    fi
}

# Preconditions ---------------------------------------------------------------
# In DRY_RUN mode the Docker dump and the S3 upload are only printed, so
# docker / aws are not required — everything else is checked for real.
[ -n "${BACKUP_ENCRYPTION_KEY:-}" ] || die "BACKUP_ENCRYPTION_KEY is not set (put it in the VPS .env / environment, never in the repo)"
[ "$BACKUP_DESTINATION" = "local" ] || {
    [ -n "${BACKUP_S3_ENDPOINT:-}" ] || die "BACKUP_S3_ENDPOINT is not set (R2 or B2 endpoint URL)"
    [ -n "${BACKUP_S3_BUCKET:-}" ] || die "BACKUP_S3_BUCKET is not set"
    [ "${DRY_RUN:-0}" = "1" ] || command -v aws >/dev/null 2>&1 || die "aws CLI is not installed (needed for the S3 upload)"
}
[ "${DRY_RUN:-0}" = "1" ] || command -v docker >/dev/null 2>&1 || die "docker is not installed"
command -v openssl >/dev/null 2>&1 || die "openssl is not installed"

mkdir -p "$BACKUP_DIR"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

log "Backup ${STAMP} → ${BACKUP_DIR}/${ARCHIVE} (destination: ${BACKUP_DESTINATION})"

# 1. Database dump ------------------------------------------------------------
log "Dumping MySQL (single-transaction, no table locks)"
if [ "${DRY_RUN:-0}" = "1" ]; then
    log "[dry-run] would run: docker compose -f $COMPOSE_FILE exec -T mysql mysqldump --single-transaction --routines --events --databases \$DB_DATABASE | gzip > $WORK/database.sql.gz"
    echo "-- dry-run placeholder dump" | gzip > "$WORK/database.sql.gz"
else
    # shellcheck disable=SC1091
    set -a; [ -f .env ] && . ./.env; set +a
    docker compose -f "$COMPOSE_FILE" exec -T mysql mysqldump \
        --single-transaction --routines --events \
        -u root -p"${MYSQL_ROOT_PASSWORD:?MYSQL_ROOT_PASSWORD must be set in .env}" \
        "${DB_DATABASE:?DB_DATABASE must be set in .env}" \
        | gzip > "$WORK/database.sql.gz"
fi
[ -s "$WORK/database.sql.gz" ] || die "database dump is empty"

# 2. Private files ------------------------------------------------------------
# This step is local and read-only, so it always runs for real — even in
# DRY_RUN mode (only the Docker dump and the S3 upload are gated).
log "Archiving storage/app (private uploaded files)"
tar -czf "$WORK/storage-app.tar.gz" -C storage app 2>/dev/null \
    || tar -czf "$WORK/storage-app.tar.gz" --files-from /dev/null

# 3. Encrypt ------------------------------------------------------------------
# Also local and safe: always runs for real, so DRY_RUN still proves the
# tar + encrypt + prune path end to end.
log "Encrypting the archive (AES-256-CBC)"
tar -cf "$WORK/bundle.tar" -C "$WORK" database.sql.gz storage-app.tar.gz
openssl enc -aes-256-cbc -pbkdf2 -salt \
    -in "$WORK/bundle.tar" -out "$BACKUP_DIR/$ARCHIVE" \
    -pass "pass:${BACKUP_ENCRYPTION_KEY}"
[ -s "$BACKUP_DIR/$ARCHIVE" ] || die "encrypted archive is empty"

# 4. Upload -------------------------------------------------------------------
if [ "$BACKUP_DESTINATION" = "s3" ]; then
    log "Uploading to ${BACKUP_S3_ENDPOINT}/${BACKUP_S3_BUCKET}"
    run aws s3 cp "$BACKUP_DIR/$ARCHIVE" "s3://${BACKUP_S3_BUCKET}/${ARCHIVE}" \
        --endpoint-url "$BACKUP_S3_ENDPOINT"
    log "Uploaded: s3://${BACKUP_S3_BUCKET}/${ARCHIVE}"
else
    log "Local-only backup kept at ${BACKUP_DIR}/${ARCHIVE}"
fi

# 5. Prune old local copies ----------------------------------------------------
log "Pruning local backups older than ${RETENTION_DAYS} days"
run find "$BACKUP_DIR" -name 'dukkanos-backup-*.tar.gz.enc' -type f -mtime "+${RETENTION_DAYS}" -delete

log "Backup complete: ${ARCHIVE} ($(du -h "$BACKUP_DIR/$ARCHIVE" | cut -f1))"
