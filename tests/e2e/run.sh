#!/usr/bin/env bash
# Local end-to-end test: real index.php + fake Telegram + fake Marzban + local MySQL (root, no password by default).
# Usage: tests/e2e/run.sh [scenario-filter]
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
export E2E_DB="${E2E_DB:-bot_e2e}"
W="$("$HERE/setup.sh" | tail -1)"
export E2E_WORK="$W"
export E2E_TELEGRAM_LOG="$W/telegram.log"
export E2E_PANEL_STATE="$W/panel_state.json"
BOT_PORT="${E2E_BOT_PORT:-18080}"; TG_PORT="${E2E_TG_PORT:-18081}"; PANEL_PORT="${E2E_PANEL_PORT:-18082}"
export E2E_BOT_URL="http://127.0.0.1:$BOT_PORT/index.php"
export E2E_PANEL_URL="http://127.0.0.1:$PANEL_PORT"
export TELEGRAM_API_BASE="http://127.0.0.1:$TG_PORT"
for port in "$BOT_PORT" "$TG_PORT" "$PANEL_PORT"; do
  if lsof -nP -iTCP:"$port" -sTCP:LISTEN >/dev/null 2>&1; then
    echo "Port $port is already in use (a stale test server?). Stop it or set E2E_*_PORT." >&2; exit 2
  fi
done
touch "$E2E_TELEGRAM_LOG"; echo '{}' > "$E2E_PANEL_STATE"

pids=()
cleanup() {
  kill "${pids[@]}" 2>/dev/null || true
  # PHP_CLI_SERVER_WORKERS forks workers that outlive the parent; stop them by address
  for port in "$BOT_PORT" "$TG_PORT" "$PANEL_PORT"; do pkill -f -- "-S 127.0.0.1:$port" 2>/dev/null || true; done
}
trap cleanup EXIT
php -S "127.0.0.1:$TG_PORT" "$HERE/fake_telegram.php" >"$W/tg_server.log" 2>&1 & pids+=($!)
php -S "127.0.0.1:$PANEL_PORT" "$HERE/fake_panel.php" >"$W/panel_server.log" 2>&1 & pids+=($!)
(cd "$W/x/bot" && PHP_CLI_SERVER_WORKERS=4 php -d auto_prepend_file="$HERE/prepend.php" -d display_errors=0 -S "127.0.0.1:$BOT_PORT" -t "$W/x/bot" >"$W/bot_server.log" 2>&1) & pids+=($!)
sleep 1

status=0
php "$HERE/scenarios.php" "${1:-}" || status=$?
echo
echo "Work dir: $W  (bot PHP errors: $W/x/bot/error_log)"
exit $status
