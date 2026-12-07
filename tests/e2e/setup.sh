#!/usr/bin/env bash
# Builds an isolated copy of the bot plus a fresh test database. Prints the work dir.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
W="${E2E_WORK:-$(mktemp -d)}"
DB="${E2E_DB:-bot_e2e}"
mkdir -p "$W/x/bot" "$W/env"
rsync -a --delete --exclude .git --exclude tests --exclude error_log "$ROOT/" "$W/x/bot/"
cp "$HERE/config.template.php" "$W/env/config.php"
printf '<?php require_once __DIR__ . "/../../env/config.php";\n' > "$W/x/bot/config.php"
mysql -h127.0.0.1 -uroot -e "DROP DATABASE IF EXISTS \`$DB\`; CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;"
(cd "$W/x/bot/install" && E2E_DB="$DB" php table.php >/dev/null)
mysql -h127.0.0.1 -uroot "$DB" < "$HERE/schema_extra.sql"
echo "$W"
