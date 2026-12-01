#!/usr/bin/env bash
# DukkanOS restore (F1.7) — reverse of scripts/backup.sh.
#
# Usage (on the VPS, from the repo directory):
#   ./scripts/restore.sh <archive>     # archive = local path, or s3://bucket/name
#
#   ./scripts/restore.sh ./backups/dukkanos-backup-20261201T020000Z.tar.gz.enc
#   ./scripts/restore.sh s3://dukkanos-backups/dukkanos-backup-20261201T020000Z.tar.gz.enc
#
# What it does:
#   1. Downloads the archive (if s3://) and decrypts it with
#      BACKUP_ENCRYPTION_KEY.
#   2. STOPS the app/worker/scheduler containers (so nothing writes while
#      the database is replaced), keeps MySQL running.
#   3. Drops and recreates the database, imports the dump, restores
#      storage/app from the tarball.
#   4. Runs migrations (in case the backup predates a code change),
#      restarts the stack, health-checks.
#
# DANGER: this DESTROYS the current database and storage/app. It asks for
# confirmation (type RESTORE) unless RESTORE_CONFIRM=1 is set. Never run
# it against a live shop without a fresh backup first (run
# ./scripts/backup.sh immediately before) and without the owner in the
# loop. For a disaster-recovery rehearsal, restore onto a staging VPS,
# not onto production.
#
# Exit codes: 0 = restored and healthy; 1 = failed (the error is printed;
# the stack is left stopped — restart it manually after investigating).

set -euo pipefail

COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
ARCHIVE="${1:-}"

log() { printf '[restore] %s\n' "$*"; }
die() { printf '[restore] ERROR: %s\n' "$*" >&2; exit 1; }

[ -n "$ARCHIVE" ] || die "usage: $0 <archive>  (local path or s3://bucket/name)"
[ -n "${BACKUP_ENCRYPTION_KEY:-}" ] || die "BACKUP_ENCRYPTION_KEY is not set"
command -v docker >/dev/null 2>&1 || die "docker is not installed"
command -v openssl >/dev/null 2>&1 || die "openssl is not installed"

# Confirmation ----------------------------------------------------------------
if [ "${RESTORE_CONFIRM:-0}" != "1" ]; then
    printf '[restore] WARNING: this DESTROYS the current database and storage/app.\n'
    printf '[restore] Take a fresh backup first: ./scripts/backup.sh\n'
    printf '[restore] Type RESTORE to continue: '
    read -r answer
    [ "$answer" = "RESTORE" ] || die "aborted by user"
fi

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# 1. Fetch + decrypt ------------------------------------------------------------
if [[ "$ARCHIVE" == s3://* ]]; then
    [ -n "${BACKUP_S3_ENDPOINT:-}" ] || die "BACKUP_S3_ENDPOINT is not set"
    command -v aws >/dev/null 2>&1 || die "aws CLI is not installed"
    log "Downloading $ARCHIVE"
    aws s3 cp "$ARCHIVE" "$WORK/archive.tar.gz.enc" --endpoint-url "$BACKUP_S3_ENDPOINT"
    LOCAL_ARCHIVE="$WORK/archive.tar.gz.enc"
else
    [ -f "$ARCHIVE" ] || die "archive not found: $ARCHIVE"
    LOCAL_ARCHIVE="$ARCHIVE"
fi

log "Decrypting"
openssl enc -d -aes-256-cbc -pbkdf2 \
    -in "$LOCAL_ARCHIVE" -out "$WORK/bundle.tar" \
    -pass "pass:${BACKUP_ENCRYPTION_KEY}"
tar -xf "$WORK/bundle.tar" -C "$WORK"
[ -f "$WORK/database.sql.gz" ] && [ -f "$WORK/storage-app.tar.gz" ] \
    || die "decrypted bundle is missing database.sql.gz or storage-app.tar.gz"

# 2. Stop writers ----------------------------------------------------------------
log "Stopping app, worker and scheduler (MySQL stays up)"
docker compose -f "$COMPOSE_FILE" stop app worker scheduler

# 3. Restore -----------------------------------------------------------------------
# shellcheck disable=SC1091
set -a; [ -f .env ] && . ./.env; set +a
DB="${DB_DATABASE:?DB_DATABASE must be set in .env}"
ROOT_PW="${MYSQL_ROOT_PASSWORD:?MYSQL_ROOT_PASSWORD must be set in .env}"

log "Recreating database ${DB}"
docker compose -f "$COMPOSE_FILE" exec -T mysql mysql -u root -p"$ROOT_PW" \
    -e "DROP DATABASE IF EXISTS \`${DB}\`; CREATE DATABASE \`${DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

log "Importing the dump"
gunzip -c "$WORK/database.sql.gz" \
    | docker compose -f "$COMPOSE_FILE" exec -T mysql mysql -u root -p"$ROOT_PW" "$DB"

log "Restoring storage/app"
tar -xzf "$WORK/storage-app.tar.gz" -C storage
docker compose -f "$COMPOSE_FILE" exec -T app chown -R www-data:www-data storage 2>/dev/null || true

# 4. Restart + verify ---------------------------------------------------------------
log "Restarting the stack and running migrations"
docker compose -f "$COMPOSE_FILE" up -d
docker compose -f "$COMPOSE_FILE" exec -T app php artisan migrate --force

APP_URL="${APP_URL:-http://localhost}"
HEALTH="$(curl -sk --max-time 15 "${APP_URL}/health" || true)"
case "$HEALTH" in
    *'"status":"ok"'*) log "Restore complete and healthy: $HEALTH" ;;
    *) die "Restore finished but the health check failed: $HEALTH — investigate before opening the shop" ;;
esac
