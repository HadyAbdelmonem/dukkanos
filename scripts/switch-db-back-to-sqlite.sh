#!/usr/bin/env bash
# Puts the app back on SQLite in under a minute: restores the .env this
# machine had before the MySQL switch and rebuilds the caches. The
# SQLite file itself was never modified by the switch.
set -euo pipefail

APP_DIR="${APP_DIR:-$HOME/www/dukkanos}"
ENV_BACKUP="${1:-}"
PHP="php -d memory_limit=512M"

[ -n "$ENV_BACKUP" ] || { echo "usage: $0 /path/to/env-before-mysql-YYYYmmdd-HHMMSS"; exit 1; }
[ -f "$ENV_BACKUP" ] || { echo "no such backup: $ENV_BACKUP"; exit 1; }

cd "$APP_DIR"
cp "$ENV_BACKUP" .env
$PHP artisan optimize:clear >/dev/null
$PHP artisan config:cache >/dev/null && $PHP artisan route:cache >/dev/null && $PHP artisan view:cache >/dev/null
echo "back on: $(grep '^DB_CONNECTION=' .env)"
for path in / /login; do
    code=$(curl -s -o /dev/null -w '%{http_code}' "https://dukkan.dpdns.org$path" || echo 000)
    echo "  $path -> $code"
done
