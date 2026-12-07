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

function callback(string $userId, string $data): void
{
    post(['update_id' => random_int(1, 1 << 30), 'callback_query' => [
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

scenario('6. Panel failure during reserved purchase refunds the money', function () {
    global $PANEL_STATE;
    seedUser('1004', 0);
    startPurchase('1004');
    callback('1004', 'confirmandgetservice');
    touch($PANEL_STATE . '.fail');
    mark();
    adminApproves('1004', 200000);
    $c = calls('1004');
    check(anyText($c, 'خطایی در ساخت اشتراک رخ داده است'), 'user gets the usual build-error message', texts($c));
    check((int)user('1004')['Balance'] === 200000, 'money stays in the wallet', user('1004')['Balance']);
    check(invoices('1004') === [], 'no leftover invoice');
    check(reservations('1004')[0]['status'] === 'failed', 'reservation marked failed');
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
        curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_POSTFIELDS => json_encode(['update_id' => 1, 'callback_query' => [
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

// ---------------------------------------------------------------------------
$failed = array_filter($results, fn($r) => !$r[1]);
echo "\n" . (count($results) - count($failed)) . " passed, " . count($failed) . " failed\n";
exit($failed ? 1 : 0);
