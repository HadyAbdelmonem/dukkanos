#!/usr/bin/env bash
# DukkanOS production deploy (F1.7).
#
# Usage (on the VPS, from the repo directory):
#   ./scripts/deploy.sh            # deploy the current checkout (or APP_IMAGE_TAG)
#   DRY_RUN=1 ./scripts/deploy.sh  # print the steps without executing them
#   APP_IMAGE_TAG=abc123 ./scripts/deploy.sh   # deploy a pinned image tag
#
# What it does, in order:
#   1. Preconditions: docker + compose available, .env present, APP_KEY set.
#   2. Build (or pull) the app image, start the stack.
#   3. Wait for MySQL to report healthy.
#   4. Run migrations (never --fresh in production), warm the caches,
#      create the storage symlink, clear OPcache.
#   5. Health-check GET /health through nginx; fail loudly otherwise.
#
# Rollback: the script never destroys data. To roll back, re-run with the
# previous tag (APP_IMAGE_TAG=<previous>) — the image is still in the local
# registry — then `docker compose -f docker-compose.prod.yml exec app
# php artisan migrate:rollback --step=1` ONLY if the failed deploy's
# migration is the one to undo (see the runbook; never roll back a
# migration that later code already depends on).

set -euo pipefail

COMPOSE_FILE="docker-compose.prod.yml"
APP_URL="${APP_URL:-http://localhost}"

log() { printf '[deploy] %s\n' "$*"; }
die() { printf '[deploy] ERROR: %s\n' "$*" >&2; exit 1; }

# Dry-run: print each step instead of running it.
run() {
    if [ "${DRY_RUN:-0}" = "1" ]; then
        printf '[dry-run] %s\n' "$*"
    else
        "$@"
    fi
}

log "DukkanOS deploy — $(date -u '+%Y-%m-%dT%H:%M:%SZ')"

# 1. Preconditions -----------------------------------------------------------
# In DRY_RUN mode every docker command is only printed, so docker itself
# is not required — everything else is checked for real.
if [ "${DRY_RUN:-0}" != "1" ]; then
    command -v docker >/dev/null 2>&1 || die "docker is not installed (see the runbook)"
    docker compose version >/dev/null 2>&1 || die "docker compose is not available"
fi
[ -f .env ] || die ".env is missing on the VPS (create it from .env.example's production block)"
grep -q '^APP_KEY=.\+' .env || die "APP_KEY is empty in .env — run: php artisan key:generate --show"
grep -q '^APP_ENV=production' .env || die "APP_ENV is not production in .env — refusing to deploy a dev config"
[ -f certs/origin.pem ] && [ -f certs/origin.key ] || die "certs/origin.pem + certs/origin.key are missing (Cloudflare Origin Certificate — see the runbook)"

# 2. Build + start -----------------------------------------------------------
log "Building the app image (tag: ${APP_IMAGE_TAG:-latest})"
run docker compose -f "$COMPOSE_FILE" build app worker scheduler

log "Starting the stack"
run docker compose -f "$COMPOSE_FILE" up -d --remove-orphans

# 3. Wait for MySQL ----------------------------------------------------------
log "Waiting for MySQL to become healthy"
if [ "${DRY_RUN:-0}" = "1" ]; then
    log "[dry-run] would wait for: docker compose -f $COMPOSE_FILE exec mysql mysqladmin ping"
else
    for _ in $(seq 1 30); do
        if docker compose -f "$COMPOSE_FILE" exec -T mysql mysqladmin ping -h localhost -u root -p"${MYSQL_ROOT_PASSWORD:?MYSQL_ROOT_PASSWORD must be set in .env}" --silent >/dev/null 2>&1; then
            break
        fi
        sleep 2
    done
    docker compose -f "$COMPOSE_FILE" exec -T mysql mysqladmin ping -h localhost -u root -p"$MYSQL_ROOT_PASSWORD" --silent >/dev/null 2>&1 \
        || die "MySQL did not become healthy in 60s — check: docker compose -f $COMPOSE_FILE logs mysql"
fi

# 4. Migrate + warm caches ---------------------------------------------------
log "Running migrations (never --fresh in production)"
run docker compose -f "$COMPOSE_FILE" exec -T app php artisan migrate --force

log "Warming caches and storage link"
run docker compose -f "$COMPOSE_FILE" exec -T app php artisan config:cache
run docker compose -f "$COMPOSE_FILE" exec -T app php artisan route:cache
run docker compose -f "$COMPOSE_FILE" exec -T app php artisan view:cache
run docker compose -f "$COMPOSE_FILE" exec -T app php artisan storage:link

# 5. Health check ------------------------------------------------------------
log "Health-checking the app through nginx"
if [ "${DRY_RUN:-0}" = "1" ]; then
    log "[dry-run] would curl: ${APP_URL}/health (expect status ok)"
else
    HEALTH="$(curl -sk --max-time 15 "${APP_URL}/health" || true)"
    case "$HEALTH" in
        *'"status":"ok"'*) log "Health OK: $HEALTH" ;;
        *) die "Health check failed: $HEALTH — check: docker compose -f $COMPOSE_FILE logs app nginx" ;;
    esac
fi

log "Deploy finished."
