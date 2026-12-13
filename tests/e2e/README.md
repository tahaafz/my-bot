# End-to-end tests (local)

Runs the real `index.php` against a fake Telegram Bot API, a fake Marzban panel and a throwaway MySQL database, then checks balances, invoices, reservations and the messages the bot sent.

```bash
tests/e2e/run.sh            # all scenarios
tests/e2e/run.sh renewal    # only scenarios whose name contains "renewal"
```

Needs PHP 8 with pdo_mysql/mysqli/curl, `rsync`, and a local MySQL reachable as `root` without a password (override with `E2E_DB_USER`, `E2E_DB_PASS`, `E2E_DB_HOST`; database name `E2E_DB`, default `bot_e2e`, which is dropped and recreated each run).

How it works:
- `setup.sh` copies the bot into a temp dir laid out like the server (`<tmp>/x/bot` + `<tmp>/env/config.php`), creates the schema with `install/table.php`, then adds the production-only columns from `schema_extra.sql`.
- `TELEGRAM_API_BASE` points the bot at `fake_telegram.php`, which logs every call.
- `prepend.php` makes local requests look like they come from Telegram's IP range (test copy only).
- Panel rows point at `fake_panel.php`; touching `panel_state.json.fail` makes the panel reject writes.
- Connection troubleshooting (`diag.php`): `fake_panel.php` also answers `/ipapi/{ip}` in place of ip-api.com (5.x = MCI, 2.x = Irancell, 185.x = Germany/VPN), and the `X-E2E-IP` header sets the visitor's IP (test copy only).

Nothing here touches the production bot, database or Telegram.
