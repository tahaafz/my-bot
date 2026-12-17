<?php
// Safety: only from the CLI through run.sh, never over the web (it wipes tables).
if (PHP_SAPI !== 'cli' || !getenv('E2E_WORK')) { http_response_code(404); exit; }
// End-to-end scenarios for the purchase/renewal reservation flow.
// Drives the real index.php over HTTP with fake Telegram + fake Marzban, then checks DB state and sent messages.
// Run through tests/e2e/run.sh.

$W = getenv('E2E_WORK');
$BOT_URL = getenv('E2E_BOT_URL');
$TG_LOG = getenv('E2E_TELEGRAM_LOG');
$PANEL_STATE = getenv('E2E_PANEL_STATE');
$PANEL_URL = getenv('E2E_PANEL_URL');
$only = $argv[1] ?? null;

$pdo = new PDO("mysql:host=127.0.0.1;dbname=" . (getenv('E2E_DB') ?: 'bot_e2e') . ";charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

const ADMIN = '900';
const PRICE = 200000;
const LOW_BALANCE_TEXT = 'موجودی حساب کاربری شما کافی نمی‌باشد';

$results = [];
$current = '';

function check(bool $ok, string $label, $detail = null): void
{
    global $results, $current;
    $results[] = [$current, $ok, $label, $detail];
    echo ($ok ? "  ✅ " : "  ❌ ") . $label . ($ok || $detail === null ? '' : "  →  " . (is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE))) . "\n";
}

function q(string $sql, array $p = []): array
{
    global $pdo;
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function one(string $sql, array $p = [])
{
    $r = q($sql, $p);
    return $r[0] ?? null;
}

function resetWorld(): void
{
    global $pdo, $TG_LOG, $PANEL_STATE, $PANEL_URL;
    foreach (['user', 'invoice', 'reservation', 'Payment_report', 'product', 'marzban_panel', 'DiscountSell'] as $t) {
        $pdo->exec("DELETE FROM `$t`");
    }
    file_put_contents($TG_LOG, '');
    file_put_contents($PANEL_STATE, '{}');
    @unlink($PANEL_STATE . '.fail');
    @unlink($PANEL_STATE . '.down');
    clearRenewalsHeartbeat();
    try { $pdo->exec("DELETE FROM processed_updates"); } catch (Throwable $e) {}
    foreach (['diag_access', 'diag_report', 'diag_ipinfo'] as $t) { try { $pdo->exec("DELETE FROM $t"); } catch (Throwable $e) {} }
    @unlink($PANEL_STATE . '.lose_create');
    $pdo->exec("UPDATE setting SET Bot_Status = 'on', roll_Status = 'off', get_number = 'off', NotUser = 'onnotuser', Channel_Report = NULL");
    q("INSERT INTO marzban_panel (name_panel, url_panel, username_panel, password_panel, type, MethodUsername, status, sell_enabled, renew_mode, proxies, inbounds)
       VALUES ('TestPanel', ?, 'admin', 'admin', 'marzban', 'آیدی عددی + حروف و عدد رندوم', 1, '1', 'addvolume', '{}', '{}')", [$PANEL_URL]);
    q("INSERT INTO product (code_product, name_product, price_product, Volume_constraint, Location, Service_time) VALUES ('p1', 'Plan30', ?, 30, '/all', 30)", [PRICE]);
}

function seedUser(string $id, int $balance, array $extra = []): void
{
    $row = array_merge([
        'id' => $id, 'limit_usertest' => 0, 'roll_Status' => 1, 'Processing_value' => 'none', 'Processing_value_one' => 'none',
        'Processing_value_tow' => 'none', 'Processing_value_four' => 'none', 'step' => 'home', 'number' => 'none', 'Balance' => $balance,
        'User_Status' => 'Active', 'pagenumber' => 1, 'message_count' => 0, 'last_message_time' => 0, 'affiliatescount' => 0,
        'affiliates' => 0, 'username' => 'u' . $id, 'trusteduser' => 0,
    ], $extra);
    $cols = implode(',', array_map(fn($c) => "`$c`", array_keys($row)));
    $ph = implode(',', array_fill(0, count($row), '?'));
    q("INSERT INTO user ($cols) VALUES ($ph)", array_values($row));
}

function seedService(string $userId, string $username, int $dataLimitGb = 10): void
{
    global $PANEL_STATE;
    q("INSERT INTO invoice (id_user, id_invoice, username, time_sell, Service_location, name_product, price_product, Volume, Service_time, Status)
       VALUES (?, ?, ?, ?, 'TestPanel', 'Plan30', ?, 30, 30, 'active')", [$userId, substr(md5($username), 0, 6), $username, time(), PRICE]);
    $state = json_decode(file_get_contents($PANEL_STATE), true) ?: [];
    $state[$username] = ['username' => $username, 'expire' => time() + 3 * 86400, 'data_limit' => $dataLimitGb * 1024 ** 3, 'used_traffic' => 1024 ** 3];
    file_put_contents($PANEL_STATE, json_encode($state));
}

function setPanelUser(string $username, array $fields): void
{
    global $PANEL_STATE;
    $state = json_decode(file_get_contents($PANEL_STATE), true) ?: [];
    $state[$username] = array_merge($state[$username], $fields);
    file_put_contents($PANEL_STATE, json_encode($state));
}

function runCron(): string
{
    global $W;
    return (string)shell_exec('cd ' . escapeshellarg("$W/x/bot") . ' && php Cron_main.php 2>&1');
}

function runRenewalsCron(): string
{
    global $W;
    return (string)shell_exec('cd ' . escapeshellarg("$W/x/bot") . ' && CRON_RENEWALS_SECOND_PASS_AT=1 php cron_renewals.php 2>&1');
}

function clearRenewalsHeartbeat(): void
{
    foreach (glob(sys_get_temp_dir() . '/bot_cron_renewals_*.beat') ?: [] as $f) {
        @unlink($f);
    }
}

function deferredRow(string $userId): ?array
{
    return one("SELECT * FROM reservation WHERE id_user = ? AND type = 'renew_deferred' ORDER BY id DESC LIMIT 1", [$userId]);
}

// replaceVolume panel, service with 10 GB (1 GB used) and ~3 days left, user opens the renewal invoice
function openReplaceInvoice(string $userId, string $svc, int $balance): array
{
    q("UPDATE marzban_panel SET renew_mode = 'replaceVolume'");
    seedUser($userId, $balance);
    seedService($userId, $svc, 10);
    callback($userId, 'product_' . $svc);
    callback($userId, 'extend_' . $svc);
    mark();
    callback($userId, 'serviceextendselect_p1');
    return calls($userId);
}

function buttons(array $calls): array
{
    $out = [];
    foreach ($calls as $c) {
        $kb = json_decode((string)($c['params']['reply_markup'] ?? ''), true);
        foreach ($kb['inline_keyboard'] ?? [] as $row) foreach ($row as $b) $out[] = $b['callback_data'] ?? '';
    }
    return $out;
}

function panelState(): array
{
    global $PANEL_STATE;
    return json_decode(file_get_contents($PANEL_STATE), true) ?: [];
}

function post(array $update): void
{
    global $BOT_URL;
    $ch = curl_init($BOT_URL);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($update), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
    curl_exec($ch);
    curl_close($ch);
}

function callback(string $userId, string $data, ?int $updateId = null): void
{
    post(['update_id' => $updateId ?? random_int(1, 1 << 30), 'callback_query' => [
        'id' => (string)random_int(1, 1 << 30), 'from' => ['id' => (int)$userId, 'username' => 'u' . $userId, 'first_name' => 'T'],
        'message' => ['message_id' => 55, 'chat' => ['id' => (int)$userId, 'type' => 'private'], 'text' => 'previous bot message'],
        'data' => $data,
    ]]);
}

function message(string $userId, string $text): void
{
    post(['update_id' => random_int(1, 1 << 30), 'message' => [
        'message_id' => random_int(100, 100000), 'from' => ['id' => (int)$userId, 'username' => 'u' . $userId, 'first_name' => 'T'],
        'chat' => ['id' => (int)$userId, 'type' => 'private'], 'date' => time(), 'text' => $text,
    ]]);
}

// Telegram calls since the last mark()
$mark = 0;
function mark(): void
{
    global $mark, $TG_LOG;
    clearstatcache();
    $mark = filesize($TG_LOG);
}
function calls(?string $chatId = null): array
{
    global $mark, $TG_LOG;
    clearstatcache();
    $fh = fopen($TG_LOG, 'r');
    fseek($fh, $mark);
    $out = [];
    while (($line = fgets($fh)) !== false) {
        $c = json_decode($line, true);
        if (!$c) continue;
        if ($chatId !== null && (string)($c['params']['chat_id'] ?? '') !== $chatId) continue;
        $c['text'] = (string)($c['params']['text'] ?? $c['params']['caption'] ?? '');
        $out[] = $c;
    }
    fclose($fh);
    return $out;
}
function anyText(array $calls, string $needle): bool
{
    foreach ($calls as $c) if (mb_strpos($c['text'], $needle) !== false) return true;
    return false;
}
function texts(array $calls): array
{
    return array_map(fn($c) => $c['method'] . ': ' . mb_substr(preg_replace('/\s+/u', ' ', $c['text']), 0, 70), $calls);
}

function user(string $id): array { return one("SELECT * FROM user WHERE id = ?", [$id]); }
function reservations(string $id): array { return q("SELECT * FROM reservation WHERE id_user = ? ORDER BY id", [$id]); }
function invoices(string $id): array { return q("SELECT * FROM invoice WHERE id_user = ?", [$id]); }

// Admin approves a card-to-card receipt of $amount for $userId (the real Confirm_pay_ path).
function adminApproves(string $userId, int $amount): string
{
    $order = 'o' . bin2hex(random_bytes(4));
    q("INSERT INTO Payment_report (id_user, id_order, time, price, payment_Status, Payment_Method) VALUES (?, ?, ?, ?, 'Unpaid', 'cart to cart')", [$userId, $order, date('Y/m/d H:i:s'), $amount]);
    callback(ADMIN, 'Confirm_pay_' . $order);
    return $order;
}

// Walk the real purchase menu up to the "pay" button.
function startPurchase(string $userId): void
{
    callback($userId, 'location_TestPanel');
    callback($userId, 'prodcutservice_p1');
}

function scenario(string $name, callable $fn): void
{
    global $current, $only;
    if ($only !== null && stripos($name, $only) === false) return;
    $current = $name;
    echo "\n▶ $name\n";
    resetWorld();
    try {
        $fn();
    } catch (Throwable $e) {
        check(false, 'scenario crashed', $e->getMessage());
    }
}

// ---------------------------------------------------------------------------

scenario('1. Purchase with low balance keeps the old message and silently reserves', function () {
    seedUser('1001', 50000);
    startPurchase('1001');
    mark();
    callback('1001', 'confirmandgetservice');
    $c = calls('1001');
    check(anyText($c, LOW_BALANCE_TEXT), 'user gets the usual low-balance message', texts($c));
    check(!anyText($c, 'رزرو'), 'no message mentions a reservation');
    check(!anyText($c, 'در حال ساخت'), '"being built" message is not shown before the balance check', texts($c));
    $r = reservations('1001');
    check(count($r) === 1 && $r[0]['status'] === 'pending' && $r[0]['type'] === 'buy' && (int)$r[0]['price'] === PRICE, 'one pending buy reservation at the product price', $r);
    $u = user('1001');
    check($u['step'] === 'payment', 'user stays on the payment step', $u['step']);
    check((int)$u['Balance'] === 50000 && invoices('1001') === [], 'nothing charged, no invoice');
});

scenario('2. Admin approves top-up → reserved purchase runs once', function () {
    seedUser('1001', 50000);
    startPurchase('1001');
    callback('1001', 'confirmandgetservice');
    mark();
    adminApproves('1001', 200000);
    $c = calls('1001');
    check(anyText($c, 'به کیف پول شما واریز گردید'), 'user gets the deposit message', texts($c));
    check(!anyText($c, 'اکنون لازم است'), 'deposit message no longer asks the user to buy again');
    check(anyText($c, 'سرویس با موفقیت ایجاد شد'), 'service is created and delivered automatically', texts($c));
    $inv = invoices('1001');
    check(count($inv) === 1 && $inv[0]['Status'] === 'active', 'exactly one active invoice', $inv);
    check(isset(panelState()[$inv[0]['username'] ?? '']), 'user exists on the panel');
    $u = user('1001');
    check((int)$u['Balance'] === 50000, 'balance = 50,000 + 200,000 − 200,000', $u['Balance']);
    check(reservations('1001')[0]['status'] === 'done', 'reservation marked done');
    check($u['step'] === 'home', 'user step back to home', $u['step']);

    mark();
    callback('1001', 'confirmandgetservice');
    check(count(invoices('1001')) === 1 && (int)user('1001')['Balance'] === 50000, 'pressing the old pay button afterwards does nothing');
});

scenario('3. Top-up that is still short keeps the reservation and stays silent', function () {
    seedUser('1002', 0);
    startPurchase('1002');
    callback('1002', 'confirmandgetservice');
    mark();
    adminApproves('1002', 150000);
    $c = calls('1002');
    check(count($c) === 1 && anyText($c, 'واریز گردید'), 'only the deposit message is sent', texts($c));
    check(reservations('1002')[0]['status'] === 'pending' && invoices('1002') === [], 'reservation still pending, nothing bought');
    mark();
    adminApproves('1002', 150000);
    check(count(invoices('1002')) === 1, 'second top-up completes the purchase', texts(calls('1002')));
    check((int)user('1002')['Balance'] === 100000, 'balance = 300,000 − 200,000', user('1002')['Balance']);
});

scenario('4. Renewal with low balance is reserved, then runs after top-up', function () {
    seedUser('1003', 0);
    seedService('1003', 'svc1003', 10);
    callback('1003', 'extend_svc1003');
    mark();
    callback('1003', 'serviceextendselect_p1');
    $c = calls('1003');
    check(anyText($c, 'برای تمدید باید کیف پول خود را شارژ کنید'), 'renewal invoice shows the "charge your wallet" line when balance is low', texts($c));
    mark();
    callback('1003', 'confirmserivce-p1');
    $c = calls('1003');
    check(anyText($c, LOW_BALANCE_TEXT), 'usual low-balance message', texts($c));
    check(!anyText($c, 'در حال انجام فرایند تمدید'), '"renewing" message is not shown before the balance check', texts($c));
    check((reservations('1003')[0]['type'] ?? '') === 'renew', 'pending renew reservation', reservations('1003'));

    mark();
    adminApproves('1003', 200000);
    $c = calls('1003');
    check(anyText($c, 'تمدید شما با موفقیت انجام شد'), 'renewal runs automatically and user is thanked', texts($c));
    $p = panelState()['svc1003'];
    check((int)$p['data_limit'] === 40 * 1024 ** 3, 'panel data limit 10 GB + 30 GB', $p['data_limit'] / 1024 ** 3);
    check($p['expire'] > time() + 29 * 86400, 'panel expiry moved ~30 days ahead');
    $u = user('1003');
    check((int)$u['Balance'] === 0 && $u['Processing_value_one'] === 'none', 'charged once and old confirm button disarmed', [$u['Balance'], $u['Processing_value_one']]);
    check(reservations('1003')[0]['status'] === 'done', 'reservation done');

    callback('1003', 'confirmserivce-p1');
    check((int)panelState()['svc1003']['data_limit'] === 40 * 1024 ** 3, 'old confirm button does not renew again');
});

scenario('5. Renewal invoice hides the "charge wallet" line when balance is enough', function () {
    seedUser('1003', 500000);
    seedService('1003', 'svc1003');
    callback('1003', 'extend_svc1003');
    mark();
    callback('1003', 'serviceextendselect_p1');
    $c = calls('1003');
    check(!anyText($c, 'برای تمدید باید کیف پول خود را شارژ کنید') && anyText($c, 'فاکتور تمدید'), 'invoice shown without the line', texts($c));
    mark();
    callback('1003', 'confirmserivce-p1');
    $c = calls('1003');
    check(anyText($c, 'در حال انجام فرایند تمدید') && anyText($c, 'تمدید شما با موفقیت انجام شد'), 'direct renewal still works', texts($c));
    check((int)user('1003')['Balance'] === 300000, 'charged once', user('1003')['Balance']);
});

scenario('6. Panel failure during a reserved purchase is never cancelled: built when the panel is back', function () {
    global $PANEL_STATE;
    seedUser('1004', 0);
    startPurchase('1004');
    callback('1004', 'confirmandgetservice');
    touch($PANEL_STATE . '.fail');
    mark();
    adminApproves('1004', 200000);
    $c = calls('1004');
    check(anyText($c, 'در حال ساخت است') && !anyText($c, 'خرید شما ثبت شده') && !anyText($c, 'خطایی در ساخت'), 'first only a "being built" message, no outage notice yet', texts($c));
    check(!anyText(calls(ADMIN), 'ساخت سرویس با خطای پنل'), 'admin not bothered in the first minutes', texts(calls(ADMIN)));
    check((int)user('1004')['Balance'] === 0, 'money stays charged', user('1004')['Balance']);
    $inv = invoices('1004');
    check(count($inv) === 1 && ($inv[0]['Status'] ?? $inv[0]['status'] ?? '') === 'creating', 'invoice kept as creating', $inv);
    $q = one("SELECT * FROM reservation WHERE id_user = '1004' AND type = 'buy_retry'");
    check($q && $q['status'] === 'queued', 'queued for retry', $q);
    mark();
    runCron();
    check(one("SELECT status FROM reservation WHERE id_user = '1004' AND type = 'buy_retry'")['status'] === 'queued' && !anyText(calls('1004'), 'خرید شما ثبت شده'), 'still waiting quietly before 3 minutes');
    $payload = json_decode($q['payload'], true);
    $payload['first_failed_at'] = time() - 200;
    q("UPDATE reservation SET payload = ? WHERE id = ?", [json_encode($payload, JSON_UNESCAPED_UNICODE), $q['id']]);
    mark();
    runCron();
    check(anyText(calls('1004'), 'خرید شما ثبت شده'), 'after 3 minutes the user is told the server is not responding', texts(calls('1004')));
    check(anyText(calls(ADMIN), 'ساخت سرویس با خطای پنل'), 'and the admin gets the error', texts(calls(ADMIN)));
    mark();
    runCron();
    check(!anyText(calls('1004'), 'خرید شما ثبت شده') && !anyText(calls(ADMIN), 'ساخت سرویس با خطای پنل'), 'notices sent only once');
    unlink($PANEL_STATE . '.fail');
    mark();
    runCron();
    $edits = array_filter(calls(), fn($x) => $x['method'] === 'editmessagetext');
    check(anyText($edits, 'سرویس شما ساخته شد') && anyText($edits, 'سرور در دسترس قرار گرفت'), 'user waiting and outage messages updated', texts(calls()));
    check(anyText($edits, 'برطرف شد'), 'admin error message marked resolved', texts(calls()));
    $inv = invoices('1004');
    check(one("SELECT status FROM reservation WHERE id_user = '1004' AND type = 'buy_retry'")['status'] === 'done' && ($inv[0]['Status'] ?? $inv[0]['status'] ?? '') === 'active', 'built and activated once the panel is back', $inv);
    check(anyText(calls('1004'), 'سرویس با موفقیت ایجاد شد'), 'user gets the config', texts(calls('1004')));
    $state = json_decode(file_get_contents($PANEL_STATE), true);
    check(isset($state[$inv[0]['username']]), 'user exists on the panel');
    mark();
    runCron();
    check(!anyText(calls('1004'), 'سرویس با موفقیت ایجاد شد'), 'not delivered twice');
});

scenario('7. Two top-ups approved at the same time buy only once', function () {
    seedUser('1005', 0);
    startPurchase('1005');
    callback('1005', 'confirmandgetservice');
    $orders = [];
    foreach ([1, 2] as $i) {
        $orders[] = $o = 'oc' . $i . bin2hex(random_bytes(3));
        q("INSERT INTO Payment_report (id_user, id_order, time, price, payment_Status, Payment_Method) VALUES ('1005', ?, ?, 200000, 'Unpaid', 'cart to cart')", [$o, date('Y/m/d H:i:s')]);
    }
    global $BOT_URL;
    $mh = curl_multi_init();
    $hs = [];
    foreach ($orders as $o) {
        $h = curl_init($BOT_URL);
        curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_POSTFIELDS => json_encode(['update_id' => random_int(1, 1 << 30), 'callback_query' => [
            'id' => '1', 'from' => ['id' => 900, 'username' => 'admin'], 'message' => ['message_id' => 1, 'chat' => ['id' => 900, 'type' => 'private'], 'text' => 'previous bot message'], 'data' => 'Confirm_pay_' . $o]])]);
        curl_multi_add_handle($mh, $h);
        $hs[] = $h;
    }
    do { curl_multi_exec($mh, $running); curl_multi_select($mh); } while ($running);
    check(count(invoices('1005')) === 1, 'exactly one invoice', count(invoices('1005')));
    check((int)user('1005')['Balance'] === 200000, 'balance = 400,000 − 200,000', user('1005')['Balance']);
});

scenario('8. Reserved purchase with a discount code keeps the discounted price', function () {
    q("INSERT INTO DiscountSell (codeDiscount, price, limitDiscount, usedDiscount, usefirst) VALUES ('OFF50', 50, 10, 0, '0')");
    seedUser('1006', 50000);
    startPurchase('1006');
    callback('1006', 'aptdc');
    message('1006', 'OFF50');
    mark();
    callback('1006', 'confirmandgetserviceDiscount');
    check(anyText(calls('1006'), LOW_BALANCE_TEXT), 'low-balance message', texts(calls('1006')));
    check((int)(reservations('1006')[0]['price'] ?? 0) === 100000, 'reserved at the discounted 100,000', reservations('1006'));
    adminApproves('1006', 150000);
    check(count(invoices('1006')) === 1 && (int)user('1006')['Balance'] === 100000, 'bought for 100,000', [count(invoices('1006')), user('1006')['Balance']]);
    check((int)one("SELECT usedDiscount FROM DiscountSell WHERE codeDiscount='OFF50'")['usedDiscount'] === 1, 'discount usage counted once');
});

scenario('9. Reservation older than 24h is not executed', function () {
    seedUser('1007', 0);
    startPurchase('1007');
    callback('1007', 'confirmandgetservice');
    q("UPDATE reservation SET created_at = created_at - 90000 WHERE id_user = '1007'");
    adminApproves('1007', 200000);
    check(invoices('1007') === [] && (int)user('1007')['Balance'] === 200000, 'nothing bought, money kept');
    check(reservations('1007')[0]['status'] === 'expired', 'reservation marked expired');
});

scenario('10. Paying directly after charging cancels the reservation', function () {
    seedUser('1008', 0);
    startPurchase('1008');
    callback('1008', 'confirmandgetservice');
    q("UPDATE user SET Balance = 300000 WHERE id = '1008'");
    callback('1008', 'confirmandgetservice');
    check(count(invoices('1008')) === 1, 'direct purchase works', count(invoices('1008')));
    check(reservations('1008')[0]['status'] === 'replaced', 'old reservation set aside', reservations('1008'));
    adminApproves('1008', 200000);
    check(count(invoices('1008')) === 1 && (int)user('1008')['Balance'] === 300000, 'later top-up does not buy again', [count(invoices('1008')), user('1008')['Balance']]);
});

scenario('11. Disabled server shows the server-unavailable message', function () {
    seedUser('1009', 0);
    seedService('1009', 'svc1009');
    q("UPDATE marzban_panel SET status = 0");
    mark();
    callback('1009', 'extend_svc1009');
    $c = calls('1009');
    check(anyText($c, 'سرور این سرویس در حال حاضر در دسترس نیست') && !anyText($c, 'هیچ سرویس فعالی ندارید'), 'new message instead of "no active service"', texts($c));
});

scenario('12. Old discount pay button outside the payment step does nothing', function () {
    seedUser('1010', 500000, ['step' => 'home', 'Processing_value' => 'TestPanel', 'Processing_value_one' => 'p1', 'Processing_value_tow' => 'old_name', 'Processing_value_four' => 'OFF50_1000']);
    callback('1010', 'confirmandgetserviceDiscount');
    callback('1010', 'confirmandgetservice3');
    check(invoices('1010') === [] && (int)user('1010')['Balance'] === 500000, 'no purchase, no charge');
});

scenario('13. Admin manual balance top-up also runs the reservation', function () {
    seedUser('1011', 0);
    startPurchase('1011');
    callback('1011', 'confirmandgetservice');
    seedUser(ADMIN, 0);
    message(ADMIN, '⬆️️️ افزایش موجودی کاربر');
    message(ADMIN, '1011');
    message(ADMIN, '200000');
    check(count(invoices('1011')) === 1 && (int)user('1011')['Balance'] === 0, 'purchase completed after admin top-up', [count(invoices('1011')), user('1011')['Balance']]);
});

scenario('14. Same receipt approved twice at once is credited once', function () {
    global $BOT_URL;
    seedUser('1012', 0);
    $o = 'od' . bin2hex(random_bytes(3));
    q("INSERT INTO Payment_report (id_user, id_order, time, price, payment_Status, Payment_Method) VALUES ('1012', ?, ?, 200000, 'Unpaid', 'cart to cart')", [$o, date('Y/m/d H:i:s')]);
    $mh = curl_multi_init();
    foreach ([1, 2] as $i) {
        $h = curl_init($BOT_URL);
        curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_POSTFIELDS => json_encode(['update_id' => $i, 'callback_query' => [
            'id' => (string)$i, 'from' => ['id' => 900, 'username' => 'admin'], 'message' => ['message_id' => 1, 'chat' => ['id' => 900, 'type' => 'private'], 'text' => 'receipt'], 'data' => 'Confirm_pay_' . $o]])]);
        curl_multi_add_handle($mh, $h);
    }
    do { curl_multi_exec($mh, $running); curl_multi_select($mh); } while ($running);
    check((int)user('1012')['Balance'] === 200000, 'balance credited exactly once', user('1012')['Balance']);
});

scenario('15. Replace-volume invoice offers deferred renewal; it waits until volume runs out', function () {
    $c = openReplaceInvoice('1013', 'svc1013', 500000);
    check(in_array('confirmdeferred-p1', buttons($c), true), 'invoice offers "renew at end of period"', texts($c));
    check(!in_array('confirmserivce-p1', buttons($c), true), 'no "renew now" button while volume/time remain', buttons($c));
    check(anyText($c, '9 گیگ') && anyText($c, 'روز') && anyText($c, 'حفظ می‌شود'), 'invoice says the remaining GB and days are kept', texts($c));
    mark();
    callback('1013', 'confirmdeferred-p1');
    $c = calls('1013');
    check(anyText($c, 'در صف قرار گرفت'), 'user told the renewal is queued', texts($c));
    $r = deferredRow('1013');
    check(($r['status'] ?? '') === 'queued' && (int)user('1013')['Balance'] === 300000, 'charged now and queued', [$r['status'] ?? null, user('1013')['Balance']]);
    check((int)panelState()['svc1013']['data_limit'] === 10 * 1024 ** 3, 'panel untouched while volume remains');
    runCron();
    check(deferredRow('1013')['status'] === 'queued', 'cron leaves it queued while service is active');
    setPanelUser('svc1013', ['used_traffic' => 10 * 1024 ** 3 - 300 * 1024 ** 2]);
    runCron();
    check(deferredRow('1013')['status'] === 'queued', 'still queued with 300 MB left');
    setPanelUser('svc1013', ['used_traffic' => 10 * 1024 ** 3 - 240 * 1024 ** 2]);
    mark();
    runCron();
    $p = panelState()['svc1013'];
    check(deferredRow('1013')['status'] === 'done', 'cron applies it with 150 MB left', deferredRow('1013'));
    check((int)$p['data_limit'] === 30 * 1024 ** 3 && (int)$p['used_traffic'] === 0 && $p['expire'] > time() + 29 * 86400, 'service now 30 GB fresh, 30 days', $p);
    check(anyText(calls('1013'), 'تمدید شما با موفقیت انجام شد'), 'user thanked', texts(calls('1013')));
    check((int)user('1013')['Balance'] === 300000, 'not charged twice', user('1013')['Balance']);
    runCron();
    check((int)panelState()['svc1013']['data_limit'] === 30 * 1024 ** 3, 'not applied twice');
});

scenario('16. Deferred renewal applies when the time runs out', function () {
    openReplaceInvoice('1014', 'svc1014', 500000);
    callback('1014', 'confirmdeferred-p1');
    setPanelUser('svc1014', ['expire' => time() + 75 * 60]);
    runCron();
    check(deferredRow('1014')['status'] === 'queued', 'not applied with 75 minutes left');
    setPanelUser('svc1014', ['expire' => time() + 50 * 60]);
    runCron();
    check(deferredRow('1014')['status'] === 'done' && panelState()['svc1014']['expire'] > time() + 29 * 86400, 'applied with 50 minutes left', deferredRow('1014'));
});

scenario('17. A queued renewal cannot be cancelled', function () {
    openReplaceInvoice('1015', 'svc1015', 500000);
    mark();
    callback('1015', 'confirmdeferred-p1');
    $c = calls('1015');
    $id = deferredRow('1015')['id'];
    $balance = (int)user('1015')['Balance'];
    check(!in_array('cancel_deferred_' . $id, buttons($c), true) && !anyText($c, 'انصراف'), 'no cancel option in the queued message', texts($c));
    mark();
    callback('1015', 'cancel_deferred_' . $id);
    check(deferredRow('1015')['status'] === 'queued' && (int)user('1015')['Balance'] === $balance && $balance < 500000, 'old cancel button does nothing', [deferredRow('1015'), user('1015')['Balance']]);
    setPanelUser('svc1015', ['used_traffic' => 10 * 1024 ** 3]);
    runCron();
    check(deferredRow('1015')['status'] === 'done' && (int)panelState()['svc1015']['data_limit'] === 30 * 1024 ** 3, 'still applied when due', deferredRow('1015'));
});

scenario('18. Deferred renewal with low balance runs after top-up', function () {
    $c = openReplaceInvoice('1016', 'svc1016', 0);
    mark();
    callback('1016', 'confirmdeferred-p1');
    check(anyText(calls('1016'), LOW_BALANCE_TEXT), 'usual low-balance message', texts(calls('1016')));
    check((deferredRow('1016')['status'] ?? '') === 'pending', 'waiting for top-up', deferredRow('1016'));
    mark();
    adminApproves('1016', 200000);
    check(deferredRow('1016')['status'] === 'queued' && (int)user('1016')['Balance'] === 0, 'queued and charged after top-up', [deferredRow('1016'), user('1016')['Balance']]);
    check(anyText(calls('1016'), 'در صف قرار گرفت'), 'user told it is queued', texts(calls('1016')));
});

scenario('19. Panel failure while applying a queued renewal never refunds; it keeps trying', function () {
    global $PANEL_STATE;
    openReplaceInvoice('1017', 'svc1017', 200000);
    callback('1017', 'confirmdeferred-p1');
    setPanelUser('svc1017', ['used_traffic' => 10 * 1024 ** 3]);
    touch($PANEL_STATE . '.fail');
    mark();
    runCron();
    check(deferredRow('1017')['status'] === 'queued' && (int)user('1017')['Balance'] === 0, 'kept in queue, no refund', deferredRow('1017'));
    check(!anyText(calls('1017'), 'برگشت'), 'user not told about a refund');
    unlink($PANEL_STATE . '.fail');
    runCron();
    check(deferredRow('1017')['status'] === 'done', 'applied once the panel recovers', deferredRow('1017'));

    openReplaceInvoice('1018', 'svc1018', 200000);
    callback('1018', 'confirmdeferred-p1');
    setPanelUser('svc1018', ['used_traffic' => 10 * 1024 ** 3]);
    $row = deferredRow('1018');
    $payload = json_decode($row['payload'], true);
    $payload['first_failed_at'] = time() - 7 * 3600;
    q("UPDATE reservation SET payload = ? WHERE id = ?", [json_encode($payload, JSON_UNESCAPED_UNICODE), $row['id']]);
    touch($PANEL_STATE . '.fail');
    mark();
    runCron();
    runCron();
    check(deferredRow('1018')['status'] === 'queued' && (int)user('1018')['Balance'] === 0, 'still queued after 7 hours of failures, no refund', [deferredRow('1018')['status'], user('1018')['Balance']]);
    check(!anyText(calls('1018'), 'برگشت'), 'user not told about a refund', texts(calls('1018')));
    check(count(array_filter(array_merge(calls('901'), calls('902'), calls('900')), fn($c) => str_contains((string)($c['params']['text'] ?? ''), 'همچنان در حال تلاش'))) === 1, 'admin alerted once, not every minute');
    unlink($PANEL_STATE . '.fail');
    runCron();
    check(deferredRow('1018')['status'] === 'done', 'applied once the panel recovers', deferredRow('1018'));
});

scenario('32. Instant renewal during a panel outage is never cancelled: money kept, applied when the panel is back', function () {
    global $PANEL_STATE;
    seedUser('1034', 200000);
    seedService('1034', 'svc1034', 10);
    callback('1034', 'extend_svc1034');
    callback('1034', 'serviceextendselect_p1');
    touch($PANEL_STATE . '.down');
    mark();
    callback('1034', 'confirmserivce-p1');
    $c = calls('1034');
    check((int)user('1034')['Balance'] === 0, 'money stays charged', user('1034')['Balance']);
    check(!anyText($c, 'برگشت') && !anyText($c, 'پاسخ نمی‌دهد'), 'no refund and no outage notice in the first 3 minutes', texts($c));
    $row = deferredRow('1034');
    check($row && $row['status'] === 'queued' && str_contains($row['payload'], '"immediate":true'), 'queued for retry', $row);
    check(!in_array('cancel_deferred_' . ($row['id'] ?? 0), buttons($c), true), 'no cancel button for it');
    runCron();
    check(deferredRow('1034')['status'] === 'queued', 'still waiting while the panel is down', deferredRow('1034'));
    unlink($PANEL_STATE . '.down');
    mark();
    runCron();
    $state = json_decode(file_get_contents($PANEL_STATE), true);
    check(deferredRow('1034')['status'] === 'done' && (int)$state['svc1034']['data_limit'] === 40 * 1024 ** 3, 'applied once, volume added once (10 + 30 GB)', [deferredRow('1034')['status'], $state['svc1034']['data_limit'] / 1024 ** 3]);
    check(anyText(calls('1034'), 'تمدید') , 'user gets the renewal-done message', texts(calls('1034')));
    runCron();
    $state = json_decode(file_get_contents($PANEL_STATE), true);
    check((int)$state['svc1034']['data_limit'] === 40 * 1024 ** 3, 'no second application on the next cron run', $state['svc1034']['data_limit'] / 1024 ** 3);
});

scenario('33. Purchase: panel creates the user but the reply is lost; the bot still delivers it', function () {
    global $PANEL_STATE;
    seedUser('1035', 500000);
    startPurchase('1035');
    touch($PANEL_STATE . '.lose_create');
    mark();
    callback('1035', 'confirmandgetservice');
    $c = calls('1035');
    check(!anyText($c, 'خطا') && (int)user('1035')['Balance'] === 300000, 'service delivered and charged once', [texts($c), user('1035')['Balance']]);
    check((int)one("SELECT COUNT(*) c FROM invoice WHERE id_user = '1035'")['c'] === 1, 'one invoice');
});

scenario('20. Service info shows the queued renewal and applies it on open when due', function () {
    openReplaceInvoice('1019', 'svc1019', 500000);
    callback('1019', 'confirmdeferred-p1');
    mark();
    callback('1019', 'product_svc1019');
    $c = calls('1019');
    check(anyText($c, 'تمدید در صف دارد') && !in_array('cancel_deferred_' . deferredRow('1019')['id'], buttons($c), true), 'queued note shown without cancel button', texts($c));
    setPanelUser('svc1019', ['used_traffic' => 10 * 1024 ** 3]);
    callback('1019', 'product_svc1019');
    check(deferredRow('1019')['status'] === 'done' && (int)panelState()['svc1019']['data_limit'] === 30 * 1024 ** 3, 'applied when the user opens the service', deferredRow('1019'));
});

scenario('21. Deleting the service refunds the queued renewal', function () {
    q("UPDATE marzban_panel SET allow_delete = 'ondelete'");
    openReplaceInvoice('1020', 'svc1020', 500000);
    setPanelUser('svc1020', ['expire' => time() + 10 * 86400]);
    callback('1020', 'confirmdeferred-p1');
    mark();
    callback('1020', 'confirmdeleteservice_svc1020');
    check(anyText(calls('1020'), 'تمدید در صف این سرویس') && deferredRow('1020')['status'] === 'cancelled', 'queued renewal cancelled with the service', texts(calls('1020')));
    check((int)user('1020')['Balance'] >= 500000, 'renewal price returned (plus volume refund)', user('1020')['Balance']);
});

scenario('22. Warning now shows with little volume but days left; not offered on add-volume panels', function () {
    q("UPDATE marzban_panel SET renew_mode = 'replaceVolume'");
    seedUser('1021', 500000);
    seedService('1021', 'svc1021', 10);
    setPanelUser('svc1021', ['used_traffic' => (int)(9.5 * 1024 ** 3)]);
    callback('1021', 'extend_svc1021');
    mark();
    callback('1021', 'serviceextendselect_p1');
    check(anyText(calls('1021'), '0.5 گیگ') && in_array('confirmdeferred-p1', buttons(calls('1021')), true), 'deferred offered for 0.5 GB + days', texts(calls('1021')));

    q("UPDATE marzban_panel SET renew_mode = 'addvolume'");
    mark();
    callback('1021', 'serviceextendselect_p1');
    $c = calls('1021');
    check(!anyText($c, 'حفظ می‌شود') && !in_array('confirmdeferred-p1', buttons($c), true) && in_array('confirmserivce-p1', buttons($c), true), 'add-volume panel keeps the normal renew button', texts($c));
});

scenario('23. Finished service on replace-volume panel renews normally; queued service offers no second renewal', function () {
    q("UPDATE marzban_panel SET renew_mode = 'replaceVolume'");
    seedUser('1022', 500000);
    seedService('1022', 'svc1022', 10);
    setPanelUser('svc1022', ['used_traffic' => 10 * 1024 ** 3]);
    callback('1022', 'extend_svc1022');
    mark();
    callback('1022', 'serviceextendselect_p1');
    $c = calls('1022');
    check(in_array('confirmserivce-p1', buttons($c), true) && !in_array('confirmdeferred-p1', buttons($c), true), 'used-up service gets the normal renew button', buttons($c));

    openReplaceInvoice('1023', 'svc1023', 500000);
    callback('1023', 'confirmdeferred-p1');
    mark();
    callback('1023', 'serviceextendselect_p1');
    $c = calls('1023');
    check(anyText($c, 'از قبل یک تمدید در صف دارد') && !in_array('confirmserivce-p1', buttons($c), true) && !in_array('confirmdeferred-p1', buttons($c), true), 'already queued: info only, no renew buttons', [texts($c), buttons($c)]);
});

scenario('24. Wallet top-up from the low-balance message uses the shortfall when it is at least 150,000', function () {
    seedUser('1024', 0);
    startPurchase('1024');
    mark();
    callback('1024', 'confirmandgetservice');
    check(in_array('confirm_wallet_charge_order', buttons(calls('1024')), true), 'low-balance message button leads to the order top-up');
    mark();
    callback('1024', 'confirm_wallet_charge_order');
    $c = calls('1024');
    $u = user('1024');
    check(anyText($c, 'روش پرداخت') && !anyText($c, 'چه مبلغی'), 'goes straight to payment methods, no amount question', texts($c));
    check((int)$u['Processing_value'] === 200000 && $u['step'] === 'get_step_payment', 'amount set to the 200,000 shortfall', [$u['Processing_value'], $u['step']]);

    seedUser('1025', 100000);
    startPurchase('1025');
    callback('1025', 'confirmandgetservice');
    mark();
    callback('1025', 'confirm_wallet_charge_order');
    $c = calls('1025');
    check(anyText($c, 'چه مبلغی می‌خواهید شارژ کنید') && anyText($c, '150,000'), 'shortfall of 100,000 still asks for an amount (minimum 150,000)', texts($c));
    check(user('1025')['step'] === 'getprice', 'waiting for the typed amount', user('1025')['step']);

    seedUser('1026', 0);
    seedService('1026', 'svc1026');
    callback('1026', 'extend_svc1026');
    callback('1026', 'serviceextendselect_p1');
    callback('1026', 'confirmserivce-p1');
    callback('1026', 'confirm_wallet_charge_order');
    check((int)user('1026')['Processing_value'] === 200000 && user('1026')['step'] === 'get_step_payment', 'renewal shortfall used the same way', [user('1026')['Processing_value'], user('1026')['step']]);
});

scenario('25. Multi-month plans: duration is asked first, then only that duration\'s plans are shown', function () {
    seedUser('1027', 0);
    mark();
    callback('1027', 'location_TestPanel');
    check(buttons(calls('1027')) === ['prodcutservice_p1', 'backuser'], 'only one duration: product list shown directly', buttons(calls('1027')));

    q("INSERT INTO product (code_product, name_product, price_product, Volume_constraint, Location, Service_time) VALUES ('p90', 'Plan90', 540000, 90, '/all', 90), ('p180', 'Plan180', 960000, 180, 'TestPanel', 180), ('px', 'OtherPanel', 1, 1, 'Other', 60)");
    mark();
    callback('1027', 'location_TestPanel');
    $c = calls('1027');
    check(buttons($c) === ['sellduration_30', 'sellduration_90', 'sellduration_180', 'backuser'] && anyText($c, 'مدت اشتراک'), 'asks for duration with the durations this server has', [texts($c), buttons($c)]);
    check(anyText($c, '') && in_array('سه ماهه (۱۰٪ تخفیف 🔥)', array_merge(...array_map(fn($x) => array_column(array_merge(...(json_decode((string)($x['params']['reply_markup'] ?? ''), true)['inline_keyboard'] ?? [[]])), 'text'), $c)), true), '3-month button shows the 10% discount label');
    mark();
    callback('1027', 'sellduration_90');
    check(buttons(calls('1027')) === ['prodcutservice_p90', 'location_TestPanel', 'backuser'], '3-month: only the 90-day plan, with a back-to-durations button', buttons(calls('1027')));
    mark();
    callback('1027', 'prodcutservice_p90');
    check(anyText(calls('1027'), 'Plan90') && user('1027')['step'] === 'payment', 'picking it opens the normal invoice', [texts(calls('1027')), user('1027')['step']]);
});

scenario('26. Renewal also asks for the duration first when the server has several', function () {
    seedUser('1028', 0);
    seedService('1028', 'svc1028');
    mark();
    callback('1028', 'extend_svc1028');
    check(buttons(calls('1028')) === ['serviceextendselect_p1', 'product_svc1028'], 'one duration: renewal list shown directly', buttons(calls('1028')));

    q("INSERT INTO product (code_product, name_product, price_product, Volume_constraint, Location, Service_time) VALUES ('p90', 'Plan90', 540000, 90, '/all', 90), ('p180', 'Plan180', 960000, 180, '/all', 180)");
    mark();
    callback('1028', 'extend_svc1028');
    $c = calls('1028');
    check(buttons($c) === ['renewdur_30_svc1028', 'renewdur_90_svc1028', 'renewdur_180_svc1028', 'product_svc1028'] && anyText($c, 'مدت تمدید'), 'asks for the renewal duration', [texts($c), buttons($c)]);
    mark();
    callback('1028', 'renewdur_180_svc1028');
    check(buttons(calls('1028')) === ['serviceextendselect_p180', 'extend_svc1028', 'product_svc1028'], '6-month: only the 180-day plan, with a back-to-durations button', buttons(calls('1028')));
    mark();
    callback('1028', 'serviceextendselect_p180');
    check(anyText(calls('1028'), 'Plan180') || anyText(calls('1028'), '180'), 'picking it opens the renewal invoice', texts(calls('1028')));
});

scenario('27. Payment step: another message leaves it instead of building a payment link', function () {
    seedUser('1029', 0);
    q("UPDATE user SET trusteduser = 99, Processing_value = '1500000', step = 'get_step_payment' WHERE id = '1029'");
    mark();
    message('1029', 'some other text');
    message('1029', 'more text');
    $c = calls('1029');
    check(!anyText($c, 'لینک پرداخت') && !anyText($c, 'فاکتور پرداخت'), 'no payment link built for unrelated messages', texts($c));
    check((int)q("SELECT COUNT(*) c FROM Payment_report WHERE id_user = '1029'")[0]['c'] === 0, 'no unpaid payment rows created');
    check(user('1029')['step'] === 'home', 'left the payment step', user('1029')['step']);

    seedUser('1030', 0);
    q("UPDATE user SET trusteduser = 1, Processing_value = '200000', step = 'get_step_payment' WHERE id = '1030'");
    mark();
    callback('1030', 'cart_to_offline');
    check(anyText(calls('1030'), '200,000') && user('1030')['step'] === 'cart_to_cart_user', 'tapping the payment button still works for trusted users', [texts(calls('1030')), user('1030')['step']]);
});

scenario('28. Service details show a usage bar in an HTML message', function () {
    seedUser('1031', 0);
    seedService('1031', 'svc1031');
    mark();
    callback('1031', 'product_svc1031');
    $c = calls('1031');
    $last = end($c);
    check(anyText($c, 'اطلاعات سرویس') && anyText($c, '▱') && anyText($c, 'مانده'), 'details message has the bar and remaining time', texts($c));
    check(($last['params']['parse_mode'] ?? '') === 'HTML', 'sent as HTML', $last['params'] ?? null);
});

scenario('29. Buttons get colors: green to confirm, red to delete, blue to pick', function () {
    $styles = function (array $calls): array {
        $out = [];
        foreach ($calls as $c) {
            $kb = json_decode((string)($c['params']['reply_markup'] ?? ''), true);
            foreach ($kb['inline_keyboard'] ?? [] as $row) foreach ($row as $b) $out[$b['callback_data'] ?? ''] = $b['style'] ?? null;
        }
        return $out;
    };
    seedUser('1032', 500000);
    mark();
    callback('1032', 'location_TestPanel');
    callback('1032', 'prodcutservice_p1');
    $st = $styles(calls('1032'));
    check(($st['prodcutservice_p1'] ?? null) === 'primary', 'product button is blue', $st);
    check(($st['confirmandgetservice'] ?? null) === 'success', 'pay button is green', $st);
    check(array_key_exists('backuser', $st) && $st['backuser'] === null, 'back button keeps the default look', $st);

    seedService('1032', 'svc1032');
    q("UPDATE marzban_panel SET allow_delete = 'ondelete'");
    mark();
    callback('1032', 'product_svc1032');
    $st = $styles(calls('1032'));
    check(($st['extend_svc1032'] ?? null) === 'success' && ($st['changelink_svc1032'] ?? null) === 'danger' && ($st['subscriptionurl_svc1032'] ?? null) === 'primary', 'service screen: renew green, revoke red, link blue', $st);
});

scenario('30. Cron warnings carry a "renew this service" button that opens its renewal', function () {
    seedUser('1033', 0);
    seedService('1033', 'svc1033', 10);
    setPanelUser('svc1033', ['used_traffic' => 10 * 1024 ** 3 - 300 * 1024 ** 2, 'expire' => time() + 20 * 86400]);
    mark();
    $out = runCron();
    $c = calls('1033');
    $b = buttons($c);
    check(anyText($c, 'هشدار حجم') && in_array('extend_svc1033', $b, true) && in_array('product_svc1033', $b, true), 'low-volume warning has renew and info buttons', [texts($c), $b, $out]);
    check(!anyText($c, 'از منوی تمدید'), 'text points at the button, not the menu', texts($c));
    mark();
    callback('1033', 'extend_svc1033');
    check(in_array('serviceextendselect_p1', buttons(calls('1033')), true), 'tapping it opens the renewal list for that service', buttons(calls('1033')));
});

scenario('31. Long broadcast text is queued in full; over 4096 characters is refused', function () {
    global $W;
    $info = "$W/x/bot/cron/info";
    @unlink($info);
    seedUser('900', 0);
    $long = str_repeat('سلام این یک پیام همگانی طولانی است. ', 60); // about 2,200 characters
    message('900', '✉️ ارسال همگانی');
    mark();
    message('900', $long);
    check(user('900')['step'] === 'gettextforsendall', 'long text accepted, waiting for confirm', [user('900')['step'], texts(calls('900'))]);
    message('900', 'تایید');
    $queued = is_file($info) ? json_decode(file_get_contents($info), true) : null;
    check(is_array($queued) && $queued['text'] === $long && (string)$queued['id_admin'] === '900', 'full text written to the send queue', is_array($queued) ? mb_strlen($queued['text']) : $queued);
    @unlink($info);
    @unlink("$W/x/bot/cron/users.json");

    message('900', '✉️ ارسال همگانی');
    mark();
    message('900', str_repeat('الف', 5000));
    check(anyText(calls('900'), '۴,۰۹۶') && user('900')['step'] === 'getconfirmsendall', 'over 4096 characters: told why, still waiting for a shorter text', [texts(calls('900')), user('900')['step']]);
});

scenario('34. Same queued-renewal tap delivered twice (Telegram retry or double tap) charges and queues once', function () {
    openReplaceInvoice('1036', 'svc1036', 600000);
    $updateId = random_int(1, 1 << 30);
    mark();
    callback('1036', 'confirmdeferred-p1', $updateId);
    callback('1036', 'confirmdeferred-p1', $updateId);
    check((int)user('1036')['Balance'] === 400000, 'same update processed once: charged once', user('1036')['Balance']);
    check(count(array_filter(calls('1201211766'), fn($c) => str_contains((string)($c['params']['text'] ?? ''), 'تمدید در پایان دوره ثبت شد'))) === 1, 'admin told once');

    openReplaceInvoice('1037', 'svc1037', 600000);
    mark();
    $mh = curl_multi_init();
    $handles = [];
    foreach ([1, 2] as $i) {
        global $BOT_URL;
        $ch = curl_init($BOT_URL);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['update_id' => random_int(1, 1 << 30), 'callback_query' => [
                'id' => (string)random_int(1, 1 << 30), 'from' => ['id' => 1037, 'username' => 'u1037', 'first_name' => 'T'],
                'message' => ['message_id' => 55, 'chat' => ['id' => 1037, 'type' => 'private'], 'text' => 'previous bot message'],
                'data' => 'confirmdeferred-p1',
            ]])]);
        curl_multi_add_handle($mh, $ch);
        $handles[] = $ch;
    }
    do { curl_multi_exec($mh, $running); curl_multi_select($mh); } while ($running > 0);
    foreach ($handles as $ch) { curl_multi_remove_handle($mh, $ch); curl_close($ch); }
    curl_multi_close($mh);
    $rows = q("SELECT * FROM reservation WHERE id_user = '1037' AND type = 'renew_deferred' AND status = 'queued'");
    check(count($rows) === 1 && (int)user('1037')['Balance'] === 400000, 'two taps at the same moment: one queued renewal, charged once', [count($rows), user('1037')['Balance']]);
});

scenario('35. A panel that does not answer is asked once per cron run, not once per queued renewal', function () {
    global $PANEL_STATE;
    foreach (['1040', '1041', '1042'] as $u) {
        openReplaceInvoice($u, 'svc' . $u, 500000);
        callback($u, 'confirmdeferred-p1');
    }
    touch($PANEL_STATE . '.down');
    file_put_contents($PANEL_STATE . '.log', '');
    runCron();
    $gets = substr_count((string)file_get_contents($PANEL_STATE . '.log'), 'GET /api/user/svc104');
    check($gets === 1, 'one status request for three queued renewals', $gets);
    check(deferredRow('1040')['status'] === 'queued' && deferredRow('1041')['status'] === 'queued' && deferredRow('1042')['status'] === 'queued', 'all still queued');
    unlink($PANEL_STATE . '.down');
    foreach (['1040', '1041', '1042'] as $u) {
        setPanelUser('svc' . $u, ['used_traffic' => 10 * 1024 ** 3]);
    }
    runCron();
    check(deferredRow('1040')['status'] === 'done' && deferredRow('1041')['status'] === 'done' && deferredRow('1042')['status'] === 'done', 'all applied once the panel is back');
});

scenario('36. Buy button asks a user who already has a service: renew it or buy new', function () {
    seedUser('1043', 0);
    mark();
    message('1043', '🔐 خرید اشتراک');
    $c = calls('1043');
    check(in_array('location_TestPanel', buttons($c), true) && !in_array('sellnew', buttons($c), true), 'no service yet: straight to the server list', [texts($c), buttons($c)]);
    seedService('1043', 'svc1043', 10);
    mark();
    message('1043', '🔐 خرید اشتراک');
    $c = calls('1043');
    $b = buttons($c);
    check(anyText($c, 'از قبل سرویس') && in_array('extend_svc1043', $b, true) && in_array('sellnew', $b, true) && !in_array('location_TestPanel', $b, true), 'asked: renew svc1043 or buy new', [texts($c), $b]);
    mark();
    callback('1043', 'sellnew');
    check(in_array('location_TestPanel', buttons(calls('1043')), true), 'buy new opens the server list', buttons(calls('1043')));
    mark();
    callback('1043', 'extend_svc1043');
    check(in_array('serviceextendselect_p1', buttons(calls('1043')), true) || anyText(calls('1043'), 'تمدید'), 'renew opens the renewal of that service', [texts(calls('1043')), buttons(calls('1043'))]);
});

scenario('37. Buy button: the "being built" message is updated when the service is ready', function () {
    global $PANEL_STATE;
    seedUser('1044', 500000);
    startPurchase('1044');
    mark();
    callback('1044', 'confirmandgetservice');
    $edits = array_values(array_filter(calls('1044'), fn($x) => $x['method'] === 'editmessagetext' && (string)($x['params']['message_id'] ?? '') === '55'));
    check(anyText($edits, 'سرویس شما ساخته شد'), 'built at once: waiting message turned into "ready"', texts(calls('1044')));
    seedUser('1045', 500000);
    startPurchase('1045');
    touch($PANEL_STATE . '.fail');
    mark();
    callback('1045', 'confirmandgetservice');
    check(!anyText(calls('1045'), 'خرید شما ثبت شده'), 'panel failing: no outage notice right away', texts(calls('1045')));
    unlink($PANEL_STATE . '.fail');
    mark();
    runCron();
    $edits = array_values(array_filter(calls('1045'), fn($x) => $x['method'] === 'editmessagetext' && (string)($x['params']['message_id'] ?? '') === '55'));
    check(anyText($edits, 'سرویس شما ساخته شد') && anyText(calls('1045'), 'سرویس با موفقیت ایجاد شد'), 'built by cron: same waiting message updated and config sent', texts(calls('1045')));
});

scenario('38. A queued renewal with plenty left is not asked about every minute, but still applied as soon as it is due', function () {
    openReplaceInvoice('1046', 'svc1046', 500000);
    callback('1046', 'confirmdeferred-p1');
    setPanelUser('svc1046', ['expire' => time() + 5 * 86400]);
    runCron();
    $p = json_decode(deferredRow('1046')['payload'], true);
    check(deferredRow('1046')['status'] === 'queued' && (int)($p['next_check_at'] ?? 0) > time() + 500, '9 GB and 5 days left: next check in 10 minutes', $p);
    setPanelUser('svc1046', ['used_traffic' => 10 * 1024 ** 3]);
    runCron();
    check(deferredRow('1046')['status'] === 'done' && (int)panelState()['svc1046']['data_limit'] === 30 * 1024 ** 3, 'volume ran out: the regular service check applies it right away', deferredRow('1046'));
});

scenario('39. A service missing on the panel does not pause the other renewals on that panel', function () {
    global $PANEL_STATE;
    openReplaceInvoice('1047', 'svc1047', 500000);
    callback('1047', 'confirmdeferred-p1');
    openReplaceInvoice('1048', 'svc1048', 500000);
    callback('1048', 'confirmdeferred-p1');
    $state = panelState();
    unset($state['svc1047']);
    file_put_contents($PANEL_STATE, json_encode($state));
    q("UPDATE reservation SET updated_at = 1 WHERE id = ?", [deferredRow('1047')['id']]);
    setPanelUser('svc1048', ['used_traffic' => 10 * 1024 ** 3]);
    runCron();
    check(deferredRow('1048')['status'] === 'done', '"user not found" is a real answer, not an outage: the next renewal still applied', deferredRow('1048'));
});

scenario('40. Renewals and purchase retries run in their own cron; Cron_main takes over only if that cron stops', function () {
    global $PANEL_STATE;
    seedUser('1049', 500000);
    startPurchase('1049');
    touch($PANEL_STATE . '.fail');
    callback('1049', 'confirmandgetservice');
    $retry = fn() => one("SELECT status FROM reservation WHERE id_user = '1049' AND type = 'buy_retry'")['status'] ?? null;
    check($retry() === 'queued', 'purchase queued while the panel fails');
    $out = runRenewalsCron();
    check($retry() === 'queued' && trim($out) === '', 'cron_renewals runs cleanly', $out);
    unlink($PANEL_STATE . '.fail');
    runCron();
    check($retry() === 'queued', 'Cron_main leaves it to cron_renewals while that cron is running');
    runRenewalsCron();
    check($retry() === 'done', 'cron_renewals builds it');
    seedUser('1050', 500000);
    startPurchase('1050');
    touch($PANEL_STATE . '.fail');
    callback('1050', 'confirmandgetservice');
    unlink($PANEL_STATE . '.fail');
    clearRenewalsHeartbeat();
    runCron();
    check((one("SELECT status FROM reservation WHERE id_user = '1050' AND type = 'buy_retry'")['status'] ?? null) === 'done', 'cron_renewals not running: Cron_main does it instead');
    clearRenewalsHeartbeat();
});

scenario('41. Expired service: if the panel cannot delete it, the deletion is retried until it goes through', function () {
    global $PANEL_STATE;
    seedUser('1051', 0);
    seedService('1051', 'svc1051', 10);
    setPanelUser('svc1051', ['expire' => time() - 4 * 86400]);
    touch($PANEL_STATE . '.fail');
    runCron();
    $inv = invoices('1051');
    $q = one("SELECT * FROM reservation WHERE type = 'panel_remove' AND payload LIKE '%svc1051%'");
    check(($inv[0]['Status'] ?? $inv[0]['status'] ?? '') === 'deleted' && isset(panelState()['svc1051']) && $q && $q['status'] === 'queued', 'panel refused: invoice closed, panel deletion queued', [$inv, $q]);
    runCron();
    check((int)one("SELECT COUNT(*) c FROM reservation WHERE type = 'panel_remove' AND payload LIKE '%svc1051%'")['c'] === 1 && isset(panelState()['svc1051']), 'still failing: kept in the queue once');
    unlink($PANEL_STATE . '.fail');
    runCron();
    check(!isset(panelState()['svc1051']) && one("SELECT status FROM reservation WHERE id = ?", [$q['id']])['status'] === 'done', 'panel back: user deleted from the panel', panelState()['svc1051'] ?? null);
    seedUser('1052', 0);
    seedService('1052', 'svc1052', 10);
    setPanelUser('svc1052', ['expire' => time() - 4 * 86400]);
    runCron();
    check(!isset(panelState()['svc1052']) && !one("SELECT id FROM reservation WHERE type = 'panel_remove' AND payload LIKE '%svc1052%'"), 'panel healthy: deleted at once, nothing queued');
});

scenario('42. Instant renewal hit by a short outage: no alarm if it goes through within 3 minutes; notice after 3 minutes, updated once done', function () {
    global $PANEL_STATE;
    $admin = fn() => array_merge(calls('901'), calls('902'), calls('900'));
    // قطعی کوتاه: در کمتر از ۳ دقیقه انجام می‌شود
    seedUser('1060', 200000);
    seedService('1060', 'svc1060', 10);
    callback('1060', 'extend_svc1060');
    callback('1060', 'serviceextendselect_p1');
    touch($PANEL_STATE . '.down');
    mark();
    callback('1060', 'confirmserivce-p1');
    check(!anyText(calls('1060'), 'پاسخ نمی‌دهد') && !anyText($admin(), 'تمدید با خطای پنل'), 'no notice to user or admin right away', [texts(calls('1060')), texts($admin())]);
    check(anyText(calls('1060'), 'در حال انجام فرایند تمدید'), 'user sees "renewing, please wait"', texts(calls('1060')));
    unlink($PANEL_STATE . '.down');
    mark();
    runRenewalsCron();
    check(deferredRow('1060')['status'] === 'done', 'renewed by the retry cron', deferredRow('1060'));
    check(anyText(calls('1060'), 'تمدید سرویس شما انجام شد') && !anyText($admin(), 'تمدید با خطای پنل'), 'waiting message turned into "done", admin never alerted', [texts(calls('1060')), texts($admin())]);

    // قطعی طولانی: بعد از ۳ دقیقه پیام می‌رود و بعد از انجام شدن به‌روز می‌شود
    seedUser('1061', 200000);
    seedService('1061', 'svc1061', 10);
    callback('1061', 'extend_svc1061');
    callback('1061', 'serviceextendselect_p1');
    touch($PANEL_STATE . '.down');
    callback('1061', 'confirmserivce-p1');
    $row = deferredRow('1061');
    $payload = json_decode($row['payload'], true);
    $payload['first_failed_at'] = time() - 200;
    q("UPDATE reservation SET payload = ? WHERE id = ?", [json_encode($payload, JSON_UNESCAPED_UNICODE), $row['id']]);
    mark();
    runRenewalsCron();
    check(anyText(calls('1061'), 'پاسخ نمی‌دهد') && anyText($admin(), 'تمدید با خطای پنل'), 'after 3 minutes: user and admin are told', [texts(calls('1061')), texts($admin())]);
    mark();
    runRenewalsCron();
    check(!anyText(calls('1061'), 'پاسخ نمی‌دهد') && !anyText($admin(), 'تمدید با خطای پنل مواجه'), 'told only once', [texts(calls('1061')), texts($admin())]);
    unlink($PANEL_STATE . '.down');
    mark();
    runRenewalsCron();
    $edits = array_filter(array_merge(calls('1061'), $admin()), fn($x) => $x['method'] === 'editmessagetext');
    check(deferredRow('1061')['status'] === 'done' && anyText($edits, 'سرور در دسترس قرار گرفت') && anyText($edits, 'برطرف شد'), 'done: notice and admin message updated', texts($edits));
});


scenario('43. Support: tapping another button instead of writing is not sent to the admins as a support message', function () {
    $admin = fn() => array_merge(calls('900'), calls('901'), calls('902'));
    seedUser('1070', 0);
    callback('1070', 'support');
    check(user('1070')['step'] === 'gettextpm', 'waiting for the support message');
    mark();
    callback('1070', 'backorder');
    check(!anyText($admin(), 'یک پیام از کاربر دریافت شد'), 'inline button: nothing sent to admins', texts($admin()));
    check(user('1070')['step'] === 'home', 'support step left');
    callback('1070', 'support');
    mark();
    message('1070', '/start');
    check(!anyText($admin(), 'یک پیام از کاربر دریافت شد'), '/start: nothing sent to admins', texts($admin()));
    callback('1070', 'support');
    mark();
    message('1070', 'سلام، سرویسم وصل نمی‌شه');
    check(anyText($admin(), 'سرویسم وصل نمی‌شه'), 'a real message still reaches the admins', texts($admin()));
});

scenario('44. Broadcast with a photo and caption: previewed, queued and sent to users as a photo', function () {
    global $W;
    $info = "$W/x/bot/cron/info";
    $users = "$W/x/bot/cron/users.json";
    @unlink($info);
    @unlink($users);
    seedUser('900', 0);
    seedUser('1080', 0);
    $photoMessage = function (string $caption) {
        post(['update_id' => random_int(1, 1 << 30), 'message' => [
            'message_id' => random_int(100, 100000), 'from' => ['id' => 900, 'username' => 'u900', 'first_name' => 'T'],
            'chat' => ['id' => 900, 'type' => 'private'], 'date' => time(),
            'photo' => [['file_id' => 'small_id', 'width' => 90], ['file_id' => 'big_photo_id', 'width' => 1280]],
            'caption' => $caption,
        ]]);
    };
    message('900', '✉️ ارسال همگانی');
    mark();
    $photoMessage('🔥 تخفیف ویژه');
    $preview = array_values(array_filter(calls('900'), fn($c) => $c['method'] === 'sendphoto'));
    check($preview && $preview[0]['params']['photo'] === 'big_photo_id' && user('900')['step'] === 'gettextforsendall', 'photo previewed to the admin, waiting for confirm', [texts(calls('900')), user('900')['step']]);
    message('900', 'تایید');
    $queued = is_file($info) ? json_decode(file_get_contents($info), true) : null;
    check(is_array($queued) && ($queued['photo'] ?? '') === 'big_photo_id' && $queued['text'] === '🔥 تخفیف ویژه', 'photo and caption queued', $queued);
    file_put_contents($users, json_encode([['id' => '1080']]));
    mark();
    shell_exec('cd ' . escapeshellarg("$W/x/bot/cron") . ' && php sendmessage.php 2>&1');
    $sent = array_values(array_filter(calls('1080'), fn($c) => $c['method'] === 'sendphoto'));
    check($sent && $sent[0]['params']['photo'] === 'big_photo_id' && $sent[0]['params']['caption'] === '🔥 تخفیف ویژه' && !empty($sent[0]['params']['reply_markup']), 'user gets the photo with caption and the main menu', calls('1080'));
    @unlink($info);
    @unlink($users);

    message('900', '📌 ارسال همگانی با پین');
    mark();
    $photoMessage(str_repeat('ب', 1100));
    check(anyText(calls('900'), '۱,۰۲۴') && user('900')['step'] === 'getconfirmsendallpin', 'caption over 1024 characters: told why, still waiting', [texts(calls('900')), user('900')['step']]);
    q("UPDATE user SET step = 'home' WHERE id = '900'");
});

scenario('45. Panel token is reused between cron runs and renewed when the panel refuses it', function () {
    global $W, $PANEL_STATE;
    resetWorld();
    foreach (glob("$W/env/.panel_token_*.json") ?: [] as $f) { @unlink($f); }
    seedUser('1090', 0);
    seedService('1090', '1090_tok1');
    seedService('1090', '1090_tok2');
    $tokenCalls = function () use ($PANEL_STATE): int {
        return substr_count((string)@file_get_contents($PANEL_STATE . '.log'), 'POST /api/admin/token');
    };
    file_put_contents($PANEL_STATE . '.log', '');
    runCron();
    q("UPDATE invoice SET live_check_last_at = NULL, live_check_locked_at = NULL WHERE id_user = '1090'");
    runCron();
    check($tokenCalls() === 1, 'two cron runs log in to the panel once', $tokenCalls());
    $cache = glob("$W/env/.panel_token_*.json") ?: [];
    check(count($cache) === 1 && (fileperms($cache[0]) & 0777) === 0600, 'token cached in a private file next to config.php', $cache);

    // the cached token stops working (panel secret changed / token expired): the cron gets a new one and carries on
    file_put_contents($cache[0], json_encode(['token' => 'old-token', 'at' => time()]));
    file_put_contents($PANEL_STATE . '.revoked', "old-token\n");
    file_put_contents($PANEL_STATE . '.log', '');
    q("UPDATE invoice SET live_check_last_at = NULL, live_check_locked_at = NULL, live_volume = NULL WHERE id_user = '1090'");
    runCron();
    $vols = array_column(invoices('1090'), 'live_volume');
    check($tokenCalls() === 1 && !in_array(null, $vols, true), 'refused token: one new login, services still checked', [$tokenCalls(), $vols]);
    check(json_decode(file_get_contents($cache[0]), true)['token'] === 'fake-token', 'new token saved');
    @unlink($PANEL_STATE . '.revoked');
});

scenario('46. Test accounts already gone from the panel are dropped instead of being checked every 5 minutes', function () {
    global $W, $PANEL_STATE;
    resetWorld();
    $pdo = $GLOBALS['pdo'];
    $pdo->exec("DELETE FROM TestAccount");
    q("INSERT INTO TestAccount (id_user, id_invoice, username, Service_location, time_sell) VALUES ('1091', 'ta1', '1091_gone', 'TestPanel', ?)", [time()]);
    q("INSERT INTO TestAccount (id_user, id_invoice, username, Service_location, time_sell) VALUES ('1092', 'ta2', '1092_live', 'TestPanel', ?)", [time()]);
    $state = panelState();
    $state['1092_live'] = ['username' => '1092_live', 'expire' => time() + 86400, 'data_limit' => 1024 ** 3, 'used_traffic' => 0];
    file_put_contents($PANEL_STATE, json_encode($state));
    mark();
    shell_exec('cd ' . escapeshellarg("$W/x/bot") . ' && php cron.php 2>&1');
    $left = array_column(q("SELECT username FROM TestAccount ORDER BY username"), 'username');
    check($left === ['1092_live'], 'missing test account removed, active one kept', $left);
    check(!calls('1091') && isset(panelState()['1092_live']), 'no message sent, nothing deleted from the panel', calls('1091'));
    $pdo->exec("DELETE FROM TestAccount");
});


// --------------------------------------------------------------------------- connection troubleshooting (diag.php)
require_once getenv('E2E_WORK') . '/x/bot/diag_lib.php';
$APIKEY = 'E2E_TEST_TOKEN';
const DIAG_LINKS = [
    'vless://11111111-aaaa-bbbb-cccc-000000000001@cdn.example.com:443?security=tls&sni=shared.example.com&type=tcp#CDN-1',
    'vless://11111111-aaaa-bbbb-cccc-000000000001@node2.example.com:8443?security=tls&sni=shared.example.com&type=tcp#CDN-2',
    'vless://11111111-aaaa-bbbb-cccc-000000000001@node3.example.com:8443?security=tls&sni=shared.example.com&type=tcp#CDN-3',
    'vless://11111111-aaaa-bbbb-cccc-000000000001@node4.example.com:8443?security=tls&sni=shared.example.com&type=tcp#CDN-4',
    'vless://11111111-aaaa-bbbb-cccc-000000000001@node5.example.com:8443?security=tls&sni=shared.example.com&type=tcp#CDN-5',
    'vless://11111111-aaaa-bbbb-cccc-000000000001@node6.example.com:8443?security=tls&sni=shared.example.com&type=tcp#CDN-6',
    'trojan://secretpass@other.example.com:443?security=tls&type=tcp',
    'vless://id@other.example.com:443?security=tls&type=ws',
    'vless://id@other.example.com:443?security=reality&type=tcp',
];
function diagBase(): string { return dirname(getenv('E2E_BOT_URL')); }
function http(string $method, string $url, $body = null, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => $headers]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($body) ? json_encode($body) : $body);
    $out = (string)curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $out];
}
function diagApi(string $token, string $action, $body = null, string $ip = '5.1.2.3'): array
{
    [$code, $out] = http($body === null && $action !== 'start' ? 'GET' : 'POST', diagBase() . '/diag.php?a=' . $action . '&t=' . urlencode($token), $body ?? '', ['X-E2E-IP: ' . $ip, 'Content-Type: application/json']);
    return [$code, json_decode($out, true), $out];
}
function urlButtons(array $calls): array
{
    $out = [];
    foreach ($calls as $c) {
        $kb = json_decode((string)($c['params']['reply_markup'] ?? ''), true);
        foreach ($kb['inline_keyboard'] ?? [] as $row) foreach ($row as $b) if (isset($b['url'])) $out[] = $b['url'];
    }
    return $out;
}
function replyKeyboardTexts(array $calls): array
{
    $out = [];
    foreach ($calls as $c) {
        $kb = json_decode((string)($c['params']['reply_markup'] ?? ''), true);
        foreach ($kb['keyboard'] ?? [] as $row) foreach ($row as $b) $out[] = $b['text'] ?? '';
    }
    return $out;
}
function tokenOf(string $url): string { parse_str((string)parse_url($url, PHP_URL_QUERY), $q); return $q['t'] ?? ''; }
function diagEnable(string $uid): void { diagEnsureTables(); q("INSERT IGNORE INTO diag_access (id_user, enabled_by, enabled_at) VALUES (?, '900', ?)", [$uid, time()]); }
// service with six supported test configs on the fake panel
function diagService(string $uid, string $svc, array $fields = []): void
{
    seedService($uid, $svc);
    setPanelUser($svc, $fields + ['links' => DIAG_LINKS, 'online_at' => '2026-12-12T10:00:00']);
}
function diagRun(string $uid, array $report, string $ip = '5.1.2.3', string $svc = ''): array
{
    // earlier tests of this scenario move out of the hourly limit window
    q("UPDATE diag_report SET created_at = created_at - 3700 WHERE id_user = ?", [$uid]);
    $tok = diagMakeToken($uid, $svc);
    [, $start] = diagApi($tok, 'start', null, $ip);
    [, $rep] = diagApi($tok, 'report', $report, $ip);
    return [$start, $rep, $tok];
}
function allTargets(string $outcome, int $ms = 120): array
{
    return array_map(fn($i) => ['id' => $i, 'outcome' => $outcome, 'ping_ms' => $ms, 'dl_kbps' => 20000, 'ul_kbps' => 8000], range(0, 5));
}
const DIAG_HEALTHY = ['clock_skew_ms' => 1200, 'inet_ir' => true, 'inet_foreign' => true];

scenario('47. Troubleshooting is closed by default; the admin opens and closes it from the user profile', function () {
    seedUser(ADMIN, 0);
    seedUser('1100', 0);
    seedService('1100', '1100_d1');
    mark();
    message(ADMIN, DIAG_BUTTON_TEXT);
    check(anyText(calls(ADMIN), 'برای شما فعال نیست') && !urlButtons(calls(ADMIN))
        && !in_array(DIAG_BUTTON_TEXT, replyKeyboardTexts(calls(ADMIN)), true), 'admin also starts without the test button or link', texts(calls(ADMIN)));
    check(diagApi(diagMakeToken(ADMIN), 'start')[0] === 403, 'admin token requires an explicit grant');
    callback('1100', 'toggle_diag_user_1100');
    check(diagApi(diagMakeToken('1100'), 'start')[0] === 403, 'user cannot enable their own access');
    mark();
    message('1100', DIAG_BUTTON_TEXT);
    check(!in_array(DIAG_BUTTON_TEXT, replyKeyboardTexts(calls('1100')), true), 'default main menu omits troubleshooting');
    check(anyText(calls('1100'), 'برای شما فعال نیست') && !urlButtons(calls('1100')), 'closed: the button text gives no link', texts(calls('1100')));
    mark();
    callback('1100', 'product_1100_d1');
    check(!in_array('diagsvc_1100_d1', buttons(calls('1100')), true), 'closed: no troubleshooting button on the service screen', buttons(calls('1100')));
    mark();
    callback('1100', 'diagsvc_1100_d1');
    check(!urlButtons(calls('1100')), 'closed: diagsvc_ callback gives no link', texts(calls('1100')));

    mark();
    message(ADMIN, '👁‍🗨 مشاهده اطلاعات کاربر');
    message(ADMIN, '1100');
    check(in_array('toggle_diag_user_1100', buttons(calls(ADMIN)), true), 'admin profile shows the troubleshooting toggle', buttons(calls(ADMIN)));
    mark();
    callback(ADMIN, 'toggle_diag_user_1100');
    check((bool)one("SELECT 1 AS x FROM diag_access WHERE id_user = '1100'"), 'toggle opens access');
    $edit = array_values(array_filter(calls(ADMIN), fn($c) => $c['method'] === 'editmessagetext'));
    $editTexts = [];
    foreach (json_decode((string)($edit[0]['params']['reply_markup'] ?? ''), true)['inline_keyboard'] ?? [] as $r) foreach ($r as $b) $editTexts[] = $b['text'];
    check(in_array('✅ باز', $editTexts, true), 'profile button now says open', $editTexts);
    check(in_array(DIAG_BUTTON_TEXT, replyKeyboardTexts(calls('1100')), true), 'user gets the new main menu with the button', texts(calls('1100')));

    mark();
    message('1100', DIAG_BUTTON_TEXT);
    $links = urlButtons(calls('1100'));
    check(count($links) === 1 && str_contains($links[0], '/diag.php?t='), 'open: the button sends a personal link', $links);
    [$code] = http('GET', $links[0]);
    check($code === 200, 'the link opens the page', $code);
    mark();
    callback('1100', 'product_1100_d1');
    check(in_array('diagsvc_1100_d1', buttons(calls('1100')), true), 'open: service screen has the troubleshooting button', buttons(calls('1100')));
    mark();
    callback('1100', 'diagsvc_1100_d1');
    $svcLinks = urlButtons(calls('1100'));
    check(count($svcLinks) === 1 && diagVerifyToken(tokenOf($svcLinks[0]))['service'] === '1100_d1', 'service button link is limited to that service', $svcLinks);

    callback(ADMIN, 'toggle_diag_user_1100');
    check(!one("SELECT 1 AS x FROM diag_access WHERE id_user = '1100'"), 'second toggle closes access');
    [$code] = http('GET', $links[0]);
    [$apiCode] = diagApi(tokenOf($links[0]), 'start');
    check($code === 403 && $apiCode === 403, 'closed again: the old link stops working', [$code, $apiCode]);
});

scenario('48. Signed link: forged, expired or someone else\'s service is refused', function () {
    seedUser('1101', 0);
    seedUser('1102', 0);
    seedService('1102', '1102_other');
    diagEnable('1101');
    mark();
    callback('1101', 'diagsvc_1102_other');
    check(!urlButtons(calls('1101')) && array_filter(calls(), fn($c) => $c['method'] === 'answercallbackquery' && !empty($c['params']['show_alert'])), 'another user\'s service: alert, no link', texts(calls('1101')));
    $good = diagMakeToken('1101');
    [$code, $html] = http('GET', diagBase() . '/diag.php?t=' . $good);
    check($code === 200 && str_contains($html, 'عیب‌یابی اتصال') && str_contains($html, $good), 'valid token opens the page', $code);
    $forged = $good;
    $forged[5] = $forged[5] === 'A' ? 'B' : 'A';
    [$c1] = http('GET', diagBase() . '/diag.php?t=' . $forged);
    $other = diagMakeToken('1102'); // valid signature, but 1102 is not enabled
    [$c2] = diagApi($other, 'start');
    $expired = diagMakeToken('1101', '', time() - DIAG_TOKEN_TTL - 10);
    [$c3] = diagApi($expired, 'start');
    // the user id inside a valid token cannot be swapped
    [$payload, $sig] = explode('.', $good);
    $swapped = diagB64(str_replace('1101|', '1102|', diagUnB64($payload))) . '.' . $sig;
    [$c4] = diagApi($swapped, 'ping');
    check([$c1, $c2, $c3, $c4] === [403, 403, 403, 403], 'forged / not enabled / expired / swapped user → 403', [$c1, $c2, $c3, $c4]);
});

scenario('49. Start: service status, operator and test targets without secrets', function () {
    seedUser('1103', 0);
    diagEnable('1103');
    diagService('1103', '1103_ok');
    diagService('1103', '1103_exp', ['expire' => time() - 3600]);
    diagService('1103', '1103_lim', ['used_traffic' => 20 * 1024 ** 3]);
    $tok = diagMakeToken('1103');
    [$code, $j, $raw] = diagApi($tok, 'start');
    $states = array_column($j['services'] ?? [], 'state', 'username');
    ksort($states);
    check($code === 200 && $states === ['1103_exp' => 'expired', '1103_lim' => 'limited', '1103_ok' => 'ok'], 'each service status read from the panel', $states);
    check(($j['operator'] ?? '') === 'همراه اول' && ($j['vpn'] ?? null) === false, 'operator from the IP, VPN off', [$j['operator'] ?? null, $j['vpn'] ?? null]);
    $targets = $j['targets'];
    check(count($targets) === 6 && count(array_unique(array_map(fn($x) => parse_url($x['urls']['ping'], PHP_URL_HOST), $targets))) === 6, 'six routes despite shared SNI and duplicate services', $targets);
    $exp = diagVerifyToken($tok)['exp'];
    foreach (['ping', 'dl', 'ul'] as $action) {
        $sig = rtrim(strtr(base64_encode(md5("$exp/$action test-secret", true)), '+/', '-_'), '=');
        check($targets[0]['urls'][$action] === "https://speed1.example.com:9443/$action?e=$exp&s=$sig", "signed $action URL");
    }
    check(count(diagTargetsFromLinks(DIAG_LINKS)) === 6 && !str_contains($raw, 'test-secret'), 'only TCP TLS VLESS and no signing secret');
    check(!preg_match('/11111111|22222222|secretpass/', $raw), 'no UUID or password reaches the browser');
    [, $again] = diagApi($tok, 'start');
    check(count(q("SELECT id FROM diag_report WHERE id_user = '1103'")) === 1 && count($again['targets']) === 6, 'reloading the page reuses the same test', $again);
    $retry = diagMakeToken('1103');
    $blockedIps = ['185.10.10.10' => 'foreign_ip', '37.10.10.10' => 'vpn_on', '8.8.8.8' => 'country_unknown'];
    foreach ($blockedIps as $ip => $error) {
        foreach ([null, 'retry', 'confirmed'] as $mode) {
            [, $blocked] = diagApi($retry, 'start', $mode, $ip);
            check($blocked === ['ok' => false, 'error' => $error], "blocked before targets for $ip ($mode)", $blocked);
        }
    }
    check(!one('SELECT id FROM diag_report WHERE nonce = ?', [diagVerifyToken($retry)['nonce']]), 'VPN warning consumes no test quota');
    [, $after] = diagApi($retry, 'start');
    check($after['ok'] && $after['vpn'] === false && count($after['targets']) === 6, 'same token works after VPN is turned off');
    [, $reload] = diagApi($retry, 'start', null, '185.10.10.10');
    check($reload['error'] === 'foreign_ip', 'reload checks current IP');
    foreach ($blockedIps as $ip => $error) {
        [, $ping] = diagApi($retry, 'ping', null, $ip);
        [, $report] = diagApi($retry, 'report', DIAG_HEALTHY, $ip);
        check($ping === ['ok'=>false, 'error'=>$error] && $report === $ping, "recheck network during test for $ip");
    }
    q("UPDATE diag_report SET vpn = 1 WHERE nonce = ?", [diagVerifyToken($retry)['nonce']]);
    [, $resumed] = diagApi($retry, 'start', 'retry', '2.1.2.3');
    check($resumed['vpn'] === false && $resumed['operator'] === 'ایرانسل', 'resuming replaces stale network details');
    q("UPDATE diag_ipinfo SET data = ? WHERE ip = '5.1.2.3'", [json_encode(['ok'=>true, 'country'=>'IR', 'proxy'=>true])]);
    $cached = diagMakeToken('1103');
    [, $warning] = diagApi($cached, 'start');
    [, $fresh] = diagApi($cached, 'start', 'retry');
    check($warning['error'] === 'vpn_on' && $fresh['vpn'] === false, 'explicit retry bypasses stale proxy cache');
    [, $result] = diagApi($cached, 'report', ['inet_ir'=>false, 'inet_foreign'=>true, 'targets'=>allTargets('resolved')]);
    check($result['verdict']['code'] !== 'vpn_on' && !empty($result['verdict']['notes']), 'failed domestic probes alone cannot declare VPN on');
});

scenario('50. Report: verdicts, stored row, admin report, one report per link', function () {
    seedUser('1104', 0);
    diagEnable('1104');
    diagService('1104', '1104_ok');

    mark();
    [$start, $r, $tok] = diagRun('1104', DIAG_HEALTHY + ['targets' => allTargets('resolved')]);
    check(($r['verdict']['code'] ?? '') === 'all_ok', 'everything reachable → all_ok', $r);
    $row = one("SELECT * FROM diag_report WHERE nonce = ?", [diagVerifyToken($tok)['nonce']]);
    check($row && $row['finished_at'] && $row['operator'] === 'همراه اول' && $row['ip_masked'] === '5.1.2.0/24' && json_decode($row['targets'], true)[0]['dl_kbps'] === 20000, 'report stored with masked IP', $row);
    $admin = calls('1201211766');
    check(!calls('901') && !calls(ADMIN), 'diagnostic report goes to the renewal recipient instead of the default admins');
    check(anyText($admin, 'گزارش عیب‌یابی اتصال') && anyText($admin, 'همراه اول') && anyText($admin, 'cdn.example.com:443') && anyText($admin, '120ms ⬇️ 20Mbps ⬆️ 8Mbps'), 'admin gets the full report', texts($admin));
    check(!calls('1104'), 'no Telegram result for the user', texts(calls('1104')));
    [, $again] = diagApi($tok, 'report', DIAG_HEALTHY + ['targets' => []]);
    [, $restart] = diagApi($tok, 'start');
    check(($again['error'] ?? '') === 'used' && ($restart['error'] ?? '') === 'used', 'a link gives only one report', [$again, $restart]);

    $cases = [
        'clock' => [array_merge(DIAG_HEALTHY, ['clock_skew_ms' => -300000, 'targets' => allTargets('resolved')]), '5.1.2.3'],
        'no_internet' => [['inet_ir' => false, 'inet_foreign' => false, 'clock_skew_ms' => 0, 'targets' => allTargets('timeout', 5000)], '5.1.2.3'],
        'intl_down' => [['inet_ir' => true, 'inet_foreign' => false, 'clock_skew_ms' => 0, 'targets' => allTargets('timeout', 5000)], '2.1.2.3'],
        'servers_blocked' => [DIAG_HEALTHY + ['targets' => allTargets('timeout', 5000)], '5.1.2.3'],
    ];
    foreach ($cases as $want => [$body, $ip]) {
        [, $r] = diagRun('1104', $body, $ip);
        check(($r['verdict']['code'] ?? '') === $want, "→ $want", $r['verdict'] ?? $r);
    }
    $targets = allTargets('timeout');
    $targets[0] = allTargets('resolved', 90)[0];
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $targets], '2.1.2.3');
    check(($r['verdict']['code'] ?? '') === 'use_config' && $r['verdict']['grades']['ping'] === 'داده کافی نیست' && str_contains($r['verdict']['title'], 'ایرانسل') && $r['verdict']['recommended'] === 'CDN-1', 'some blocked → use CDN-1 on Irancell', $r['verdict'] ?? $r);
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => allTargets('error', 50)]);
    check($r['verdict']['code'] === 'servers_blocked', 'fast errors are not successes');
    $partial = allTargets('resolved');
    unset($partial[1]['ul_kbps']);
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $partial]);
    check($r['verdict']['code'] === 'partial', 'missing upload does not pass');
    foreach ([
        'high_ping' => ['samples' => [360, 370, 350]],
        'unstable' => ['samples' => [100, 110, 340]],
        'slow_dl' => ['dl_kbps' => 1600],
        'slow_ul' => ['ul_kbps' => 410],
        'timeout' => ['dl_kbps' => null, 'dl_status' => 'timeout'],
    ] as $code => $changes) {
        $routes = array_map(fn($t) => $changes + $t, allTargets('resolved'));
        [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $routes]);
        check($r['verdict']['code'] === $code, "majority quality warning: $code", $r);
    }
    check(array_map('diagPingGrade', [49, 50, 99, 100, 149, 150, 249, 250]) ===
        ['عالی', 'خوب', 'خوب', 'متوسط', 'متوسط', 'ضعیف', 'ضعیف', 'بسیار ضعیف'], 'ping grade boundaries');
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => allTargets('resolved', 150)]);
    check($r['verdict']['code'] === 'high_ping' && $r['verdict']['grades']['ping'] === 'ضعیف', 'weak ping prevents all_ok with adequate speeds');
    $routes = allTargets('resolved', 250);
    foreach ($routes as $i => &$target) {
        $target['dl_kbps'] = 3000;
        $target['ul_kbps'] = null;
        $target['ul_status'] = 'timeout';
        $target['ping_ms'] = [40, 90, 240, 260, 310, 420][$i];
    }
    unset($target);
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $routes]);
    check($r['verdict']['code'] === 'slow_dl' && $r['verdict']['grades']['ping'] === 'بسیار ضعیف'
        && $r['targets'][0]['grades']['ping'] === 'عالی' && str_contains(implode(' ', $r['verdict']['advice']), 'پینگ بالا'),
        'ping median and warning survive slow downloads and missing uploads', $r['verdict']);
    // Support case: one fast download, five slow downloads and five slow completed uploads.
    $routes = allTargets('resolved');
    foreach ([21240, 15360, 4440, 12950, 11700, 9630] as $i => $dl) {
        $routes[$i]['ping_ms'] = [52, 55, 276, 71, 59, 70][$i];
        $routes[$i]['dl_kbps'] = $dl;
        $routes[$i]['ul_kbps'] = [1570, 1580, null, 1420, 790, 1800][$i];
        if ($i === 2) $routes[$i]['ul_status'] = 'timeout';
    }
    mark();
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $routes]);
    $summary = implode(' ', $r['verdict']['advice']);
    check($r['verdict']['code'] === 'slow_both' && str_contains($summary, '۵ تست از ۶ تست کامل پایین بود')
        && str_contains($summary, 'هر ۵ تست کامل پایین بود') && $r['verdict']['title'] === 'اینترنت شما در این تست ضعیف بود'
        && str_contains($summary, 'سرعت پایین دانلود و آپلود') && !preg_match('/سرور|مسیر/', $summary)
        && !str_contains($summary, 'کانفیگ'), 'widespread slowdown is diagnosed with actual counts', $r['verdict']);
    check($r['verdict']['grades'] === ['dl'=>'ضعیف', 'ul'=>'بسیار ضعیف', 'ping'=>'خوب'] && $r['verdict']['recommended'] === 'CDN-1', 'median grades and best stable route even with low speeds', $r['verdict']);
    check(!calls('1104'), 'slow connection verdict stays on the page');
    check(!str_contains($summary, 'زیر ') && str_contains($summary, '۱٫۸ مگابیت'), 'show measured speeds without reporting cutoffs');
    $border = array_map(fn($t) => ['dl_kbps'=>16000, 'ul_kbps'=>6000] + $t, allTargets('resolved'));
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $border]);
    check($r['targets'][0]['grades'] === ['dl'=>'متوسط', 'ul'=>'متوسط', 'ping'=>'متوسط'], 'support thresholds start the medium grade');
    check($r['verdict']['code'] === 'all_ok', '16 and 6 Mbps are not below the thresholds');
    $below = array_map(fn($t) => ['ul_kbps'=>5999] + $t, $border);
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $below]);
    check($r['verdict']['code'] === 'slow_ul' && $r['targets'][0]['issues'] === ['slow_ul'], 'upload below 6 Mbps is flagged for the page and verdict');
    for ($i = 0; $i < 3; $i++) $border[$i]['dl_kbps'] = 15999;
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $border]);
    check($r['verdict']['code'] === 'route_quality', 'half of routes cannot establish a connection-wide diagnosis');
    [$blocked, $report] = diagRun('1104', DIAG_HEALTHY + ['targets' => $routes], '8.8.8.8');
    check($blocked['error'] === 'country_unknown' && $report['error'] === 'not_started', 'unknown country cannot produce a verdict');
    // Five incomplete uploads, one at 0.48 Mbps, and one incomplete download.
    $routes = allTargets('resolved');
    foreach ([10870, 16680, null, 13440, 8080, 3670] as $i => $dl) {
        $routes[$i]['dl_kbps'] = $dl;
        $routes[$i]['dl_status'] = $dl ? 'ok' : 'error';
        $routes[$i]['ul_kbps'] = $i === 3 ? 480 : null;
        $routes[$i]['ul_status'] = $i === 3 ? 'ok' : 'timeout';
    }
    mark();
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $routes]);
    $summary = implode(' ', $r['verdict']['advice']);
    check($r['verdict']['code'] === 'slow_dl' && str_contains($summary, '۵ تست از ۶') && str_contains($summary, '۰٫۴۸')
        && str_contains($summary, 'دانلود در ۴ تست از ۵'), 'measured download weakness and upload timeouts are both shown', $r['verdict']);
    check(!calls('1104') && str_contains($summary, 'آپلود'), 'upload details stay on the page');
    foreach ($routes as &$route) $route['dl_kbps'] = 20000;
    unset($route);
    $routes[3]['ul_kbps'] = null;
    $routes[3]['ul_status'] = 'timeout';
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $routes]);
    check($r['verdict']['grades'] === ['dl'=>'متوسط', 'ul'=>'بسیار ضعیف', 'ping'=>'متوسط'] && $r['verdict']['recommended'] === null, 'upload timeouts affect only upload quality');
    check($r['verdict']['code'] === 'timeout' && str_contains($r['verdict']['title'], 'آپلود'), 'timeouts do not invent a measured speed');
    $routes = array_map(fn($t) => ['dl_kbps'=>null, 'dl_status'=>'timeout', 'ul_kbps'=>null, 'ul_status'=>'timeout'] + $t, allTargets('resolved', 400));
    $routes[0]['dl_kbps'] = 1731;
    $routes[0]['ul_kbps'] = 396;
    $routes[0]['dl_status'] = $routes[0]['ul_status'] = 'ok';
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $routes]);
    check($r['verdict']['grades'] === ['dl'=>'بسیار ضعیف', 'ul'=>'بسیار ضعیف', 'ping'=>'بسیار ضعیف']
        && str_contains($r['verdict']['title'], 'بسیار ضعیف') && $r['targets'][1]['dl_kbps'] === null
        && $r['verdict']['recommended'] === null, 'five timeouts in both directions grade very poor without invented speeds', $r['verdict']);
    $routes = array_map(fn($t) => ['ul_kbps'=>null, 'ul_status'=>'invalid'] + $t, allTargets('resolved'));
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $routes]);
    check($r['verdict']['grades']['ul'] === 'داده کافی نیست', 'invalid responses do not count as timeouts');
    check($r['verdict']['code'] === 'ul_invalid', 'invalid responses are distinct from low upload speed');
    $routes = array_map(fn($t) => ['dl_kbps'=>1600, 'ul_kbps'=>400] + $t, allTargets('resolved'));
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $routes]);
    check($r['verdict']['code'] === 'slow_both', 'both directions can be weak together');
    $routes = allTargets('resolved');
    $routes[0]['samples'] = [100, 110];
    $routes[0]['dl_kbps'] = 100000;
    $routes[0]['ul_kbps'] = 20000;
    $routes[1]['dl_kbps'] = 30000;
    $routes[1]['ul_kbps'] = 10000;
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $routes]);
    check($r['verdict']['code'] === 'route_quality' && $r['targets'][0]['ping_ms'] === 105
        && $r['verdict']['recommended'] === 'CDN-2' && $r['targets'][0]['grades']['ul'] === 'عالی' && $r['targets'][1]['grades']['dl'] === 'خوب', 'failed ping excludes route from suggestions', $r);
    [, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => $routes, 'offline' => true]);
    check($r['verdict']['code'] === 'interrupted' && !isset($r['verdict']['recommended']), 'browser went offline during the test', $r);
    diagService('1104', '1104_none', ['links' => ['vless://id@unknown.example.com:443?security=tls&type=tcp']]);
    [$start, $r] = diagRun('1104', DIAG_HEALTHY + ['targets' => allTargets('resolved')], '5.1.2.3', '1104_none');
    check($start['targets'][0]['urls'] === null && $r['verdict']['code'] === 'untested', 'unconfigured nodes cannot report a success', $r);
});

scenario('51. Renewal and setup advice stay on the page', function () {
    seedUser('1105', 0);
    diagEnable('1105');
    diagService('1105', '1105_exp', ['expire' => time() - 3600]);
    mark();
    [, $r] = diagRun('1105', DIAG_HEALTHY + ['targets' => allTargets('resolved')]);
    check(($r['verdict']['code'] ?? '') === 'renew', 'expired → renew', $r);
    check(!calls('1105'), 'no renewal message for the user', texts(calls('1105')));

    seedUser('1106', 0);
    diagEnable('1106');
    diagService('1106', '1106_new', ['online_at' => null]);
    mark();
    [, $r] = diagRun('1106', DIAG_HEALTHY + ['targets' => allTargets('resolved')], '5.1.2.3', '1106_new');
    check(($r['verdict']['code'] ?? '') === 'never_connected' && !calls('1106'), 'never connected → web advice only', [$r['verdict'] ?? $r, buttons(calls('1106'))]);
});

scenario('52. Limits: tests per hour, no bot-host transfer', function () {
    seedUser('1107', 0);
    diagEnable('1107');
    seedService('1107', '1107_s');
    $codes = [];
    for ($i = 0; $i < DIAG_MAX_PER_HOUR + 1; $i++) {
        [, $j] = diagApi(diagMakeToken('1107'), 'start');
        $codes[] = $j['ok'] ? 'ok' : $j['error'];
    }
    check(array_count_values($codes) === ['ok' => DIAG_MAX_PER_HOUR, 'rate' => 1], 'the 7th test in an hour is refused', $codes);
    $tok = diagMakeToken('1107');
    check(diagApi($tok, 'dl')[0] === 404 && diagApi($tok, 'ul', 'test')[0] === 404, 'no bot-host speed endpoints');
});

scenario('53. Admin stats show tests per operator and failing servers', function () {
    seedUser('1108', 0);
    diagEnable('1108');
    diagService('1108', '1108_s');
    diagRun('1108', DIAG_HEALTHY + ['targets' => allTargets('timeout', 5000)], '5.1.2.3');
    diagRun('1108', DIAG_HEALTHY + ['targets' => allTargets('resolved')], '2.1.2.3');
    mark();
    $unfinished = diagMakeToken('1108');
    diagApi($unfinished, 'start');
    q("UPDATE diag_report SET created_at = created_at - 200 WHERE nonce = ?", [diagVerifyToken($unfinished)['nonce']]);
    message(ADMIN, DIAG_STATS_BUTTON_TEXT);
    $t = implode("\n", array_column(calls(ADMIN), 'text'));
    check(str_contains($t, 'بدون گزارش بعد از ۳ دقیقه (قطع ارتباط یا خروج): 1'), 'unfinished tests shown separately', $t);
    check(str_contains($t, 'تعداد تست: 2') && str_contains($t, 'همراه اول: 1') && str_contains($t, 'ایرانسل: 1'), 'tests per operator', $t);
    check(str_contains($t, 'cdn.example.com:443 | همراه اول: 1/1') && str_contains($t, 'cdn.example.com:443 | ایرانسل: 0/1 120ms ⬇️ 20Mbps ⬆️ 8Mbps'), 'per server × operator failures', $t);
});

function runFiveMinuteCron(): string
{
    global $W;
    // مثل سرور: کرون بدون تنظیم منطقه‌ی زمانی، با UTC اجرا می‌شود
    return (string)shell_exec('cd ' . escapeshellarg("$W/x/bot") . ' && php -d date.timezone=UTC cron.php 2>&1');
}

function sendReceiptPhoto(string $userId): void
{
    post(['update_id' => random_int(1, 1 << 30), 'message' => [
        'message_id' => random_int(100, 100000), 'from' => ['id' => (int)$userId, 'username' => 'u' . $userId, 'first_name' => 'T'],
        'chat' => ['id' => (int)$userId, 'type' => 'private'], 'date' => time(),
        'photo' => [['file_id' => 'receipt_' . $userId, 'width' => 800]], 'caption' => 'رسید',
    ]]);
}

function startCardDeposit(string $userId, int $trusted, int $amount): void
{
    q("UPDATE user SET trusteduser = ?, disable_auto_receipt_approval = 1, Processing_value = ?, step = 'get_step_payment' WHERE id = ?", [$trusted, (string)$amount, $userId]);
    callback($userId, 'cart_to_offline');
}

scenario('54. Trusted card 1 (also used by trusted 98) gets no new-deposit message, card 2 still does', function () {
    seedUser('1120', 0);
    seedUser('1121', 0);
    seedUser('1122', 0);
    mark();
    startCardDeposit('1120', 1, 200000);
    sendReceiptPhoto('1120');
    startCardDeposit('1121', 98, 200000);
    sendReceiptPhoto('1121');
    check(!anyText(calls('951'), 'یک واریز جدید برای کارت تراستد شما'), 'card 1 owner gets nothing (trusted 1 and 98)', texts(calls('951')));
    startCardDeposit('1122', 2, 200000);
    sendReceiptPhoto('1122');
    check(anyText(calls('952'), 'یک واریز جدید برای کارت تراستد شما'), 'card 2 owner still gets the message', texts(calls('952')));
});

scenario('55. A second card deposit waits until the admin reviews the first; admin reminded every 30 minutes', function () {
    seedUser('1123', 0);
    startCardDeposit('1123', 2, 200000);
    sendReceiptPhoto('1123');
    check((int)one("SELECT COUNT(*) c FROM Payment_report WHERE id_user = '1123'")['c'] === 1, 'first receipt recorded');
    mark();
    startCardDeposit('1123', 2, 300000);
    check(anyText(calls('1123'), 'در انتظار بررسی ادمین') && user('1123')['step'] === 'home', 'second deposit refused while the first waits', [texts(calls('1123')), user('1123')['step']]);
    q("UPDATE user SET step = 'cart_to_cart_user', Processing_value = '300000' WHERE id = '1123'");
    sendReceiptPhoto('1123');
    check((int)one("SELECT COUNT(*) c FROM Payment_report WHERE id_user = '1123'")['c'] === 1, 'receipt photo refused too');

    $order = one("SELECT id_order FROM Payment_report WHERE id_user = '1123'")['id_order'];
    mark();
    // زمان رسید مثل index.php به وقت تهران ذخیره می‌شود
    $tehranTime = fn(int $ts) => (new DateTime('@' . $ts))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('Y/m/d H:i:s');
    $isReminder = fn($c) => str_contains((string)($c['params']['text'] ?? ''), 'این رسید را بررسی نکردی');
    q("UPDATE Payment_report SET time = ? WHERE id_order = ?", [$tehranTime(time() - 25 * 60), $order]);
    runFiveMinuteCron();
    check(!array_filter(calls('902'), $isReminder), 'no reminder before 30 minutes');
    q("UPDATE Payment_report SET time = ? WHERE id_order = ?", [$tehranTime(time() - 31 * 60), $order]);
    mark();
    runFiveMinuteCron();
    runFiveMinuteCron();
    $reminders = array_filter(calls('902'), $isReminder);
    $first = reset($reminders);
    check(count($reminders) === 1 && str_contains((string)$first['params']['reply_markup'], "Confirm_pay_{$order}"), 'reminded right after 30 minutes (cron in UTC), once, with the confirm button', texts(calls('902')));
    check(str_contains((string)$first['params']['text'], 'در انتظار بررسی: 31 دقیقه'), 'shows the real waiting time', $first['params']['text'] ?? null);
    q("UPDATE admin_receipt_reminder SET reminded_at = reminded_at - 1800 WHERE id_order = ?", [$order]);
    mark();
    runFiveMinuteCron();
    check(count(array_filter(calls('902'), $isReminder)) === 1, 'reminded again 30 minutes later');

    adminApproves('1123', 200000);
    q("UPDATE Payment_report SET payment_Status = 'paid' WHERE id_order = ?", [$order]);
    mark();
    startCardDeposit('1123', 2, 300000);
    check(user('1123')['step'] === 'cart_to_cart_user', 'after review a new deposit is allowed', [texts(calls('1123')), user('1123')['step']]);
});

scenario('56. Replace-volume renewal resets usage before raising the limit; a failed reset changes nothing and is retried', function () {
    global $PANEL_STATE;
    q("UPDATE marzban_panel SET renew_mode = 'replaceVolume'");
    seedUser('1130', 500000);
    seedService('1130', 'svc1130', 10);
    setPanelUser('svc1130', ['used_traffic' => 15 * 1024 ** 3, 'expire' => time() - 3600]);
    callback('1130', 'extend_svc1130');
    callback('1130', 'serviceextendselect_p1');
    file_put_contents($PANEL_STATE . '.log', '');
    callback('1130', 'confirmserivce-p1');
    $log = (string)file_get_contents($PANEL_STATE . '.log');
    $resetAt = strpos($log, 'POST /api/user/svc1130/reset');
    $putAt = strpos($log, 'PUT /api/user/svc1130');
    check($resetAt !== false && $putAt !== false && $resetAt < $putAt, 'usage reset is sent before the new limit', $log);
    $p = panelState()['svc1130'];
    check((int)$p['used_traffic'] === 0 && (int)$p['data_limit'] === 30 * 1024 ** 3 && $p['expire'] > time() + 29 * 86400, 'service renewed fresh', $p);

    seedUser('1131', 500000);
    seedService('1131', 'svc1131', 10);
    setPanelUser('svc1131', ['used_traffic' => 15 * 1024 ** 3, 'expire' => time() - 3600]);
    callback('1131', 'extend_svc1131');
    callback('1131', 'serviceextendselect_p1');
    touch($PANEL_STATE . '.fail_reset');
    file_put_contents($PANEL_STATE . '.log', '');
    callback('1131', 'confirmserivce-p1');
    $log = (string)file_get_contents($PANEL_STATE . '.log');
    $p = panelState()['svc1131'];
    check(!str_contains($log, 'PUT /api/user/svc1131') && (int)$p['data_limit'] === 10 * 1024 ** 3, 'reset failed: the limit is not raised over old usage', [$log, $p]);
    $retry = one("SELECT status FROM reservation WHERE id_user = '1131' AND type = 'renew_deferred' ORDER BY id DESC LIMIT 1");
    check(($retry['status'] ?? '') === 'queued', 'renewal kept in the retry queue', $retry);
    unlink($PANEL_STATE . '.fail_reset');
    runRenewalsCron();
    $p = panelState()['svc1131'];
    check((int)$p['used_traffic'] === 0 && (int)$p['data_limit'] === 30 * 1024 ** 3, 'retry resets and renews once the panel answers', $p);
    q("UPDATE marzban_panel SET renew_mode = 'addvolume'");
});

// ---------------------------------------------------------------------------
$failed = array_filter($results, fn($r) => !$r[1]);
echo "\n" . (count($results) - count($failed)) . " passed, " . count($failed) . " failed\n";
exit($failed ? 1 : 0);
