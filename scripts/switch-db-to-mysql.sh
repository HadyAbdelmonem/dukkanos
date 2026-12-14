#!/usr/bin/env bash
# Switches the live app from SQLite to MySQL: backs up what it touches,
# writes the DB_* lines into .env from a credentials file, migrates the
# empty MySQL database, copies every row with
# scripts/migrate-sqlite-to-mysql.php, then rebuilds the caches and
# checks that the app still answers.
#
# Rollback: scripts/switch-db-back-to-sqlite.sh <the .env copy this
# script printed>.
set -euo pipefail

APP_DIR="${APP_DIR:-$HOME/www/dukkanos}"
CREDS="${1:-$HOME/mysql-migration/db.env}"
STAMP="$(date +%Y%m%d-%H%M%S)"
WORK="$HOME/mysql-migration"
PHP="php -d memory_limit=512M"

cd "$APP_DIR"

[ -f "$CREDS" ] || { echo "credentials file not found: $CREDS"; exit 1; }
# shellcheck disable=SC1090
set -a; . "$CREDS"; set +a
[ -n "${DB_PASSWORD:-}" ] || { echo "DB_PASSWORD is empty in $CREDS"; exit 1; }

mkdir -p "$WORK"
cp .env "$WORK/env-before-mysql-$STAMP"
# the SQLite file is copied, not moved: the rollback needs it untouched
$PHP -r '$s=new SQLite3($argv[1], SQLITE3_OPEN_READONLY); $s->busyTimeout(5000); $t=$argv[2]; $d=new SQLite3($t);
if(!$s->backup($d) || $d->querySingle("PRAGMA quick_check")!=="ok"){fwrite(STDERR,"sqlite backup failed\n"); exit(1);}' \
    database/database.sqlite "$WORK/sqlite-before-mysql-$STAMP.sqlite"
echo "sqlite backup: $WORK/sqlite-before-mysql-$STAMP.sqlite"
echo "env backup:    $WORK/env-before-mysql-$STAMP"

# Rewrite the DB_* lines in .env in place, leaving everything else alone.
python3 - "$APP_DIR/.env" <<'PY'
import os, re, sys
path = sys.argv[1]
values = {
    'DB_CONNECTION': os.environ['DB_CONNECTION'],
    'DB_HOST': os.environ['DB_HOST'],
    'DB_PORT': os.environ['DB_PORT'],
    'DB_DATABASE': os.environ['DB_DATABASE'],
    'DB_USERNAME': os.environ['DB_USERNAME'],
    'DB_PASSWORD': os.environ['DB_PASSWORD'],
}
def quote(value: str) -> str:
    # phpdotenv stops an unquoted value at whitespace and treats # as a
    # comment: a password with either has to be quoted (and escaped).
    if any(ch in value for ch in ' #"\\$'):
        return '"' + value.replace('\\', '\\\\').replace('"', '\\"') + '"'
    return value

text = open(path, encoding='utf-8').read()
for key, value in values.items():
    line = f'{key}={quote(value)}'
    if re.search(rf'^{key}=.*$', text, flags=re.M):
        text = re.sub(rf'^{key}=.*$', lambda m: line, text, count=1, flags=re.M)
    else:
        text = text.rstrip('\n') + '\n' + line + '\n'
open(path, 'w', encoding='utf-8').write(text)
print('env updated:', ', '.join(values))
PY

$PHP artisan config:clear >/dev/null
$PHP artisan migrate --force
SQLITE_PATH="$APP_DIR/database/database.sqlite" $PHP scripts/migrate-sqlite-to-mysql.php | tee "$WORK/transfer-$STAMP.json"
status=${PIPESTATUS[0]}

$PHP artisan optimize:clear >/dev/null
$PHP artisan config:cache >/dev/null && $PHP artisan route:cache >/dev/null && $PHP artisan view:cache >/dev/null

echo "health:"
for path in / /login /businesses/1/dashboard; do
    code=$(curl -s -o /dev/null -w '%{http_code}' "https://dukkan.dpdns.org$path" || echo 000)
    echo "  $path -> $code"
done

if [ "$status" -ne 0 ]; then
    echo "TRANSFER REPORTED PROBLEMS — roll back with:"
    echo "  scripts/switch-db-back-to-sqlite.sh $WORK/env-before-mysql-$STAMP"
    exit 2
fi
echo "done. rollback: scripts/switch-db-back-to-sqlite.sh $WORK/env-before-mysql-$STAMP"
