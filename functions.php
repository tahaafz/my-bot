<?php
const RENEWAL_REPORT_ADMIN_ID = '1201211766';

function ActiveVoucher($ev_number, $ev_code){
    global $connect;
    $Payer_Account = select("PaySetting", "ValuePay", "NamePay", 'perfectmoney_Payer_Account',"select")['ValuePay'];
    $AccountID = select("PaySetting", "ValuePay", "NamePay", 'perfectmoney_AccountID',"select")['ValuePay'];
    $PassPhrase = select("PaySetting", "ValuePay", "NamePay", 'perfectmoney_PassPhrase',"select")['ValuePay'];
    $opts = array(
        'socket' => array(
            'bindto' => 'ip',
        )
    );

    $context = stream_context_create($opts);

    $voucher = file_get_contents("https://perfectmoney.com/acct/ev_activate.asp?AccountID=" . $AccountID . "&PassPhrase=" . $PassPhrase . "&Payee_Account=" . $Payer_Account . "&ev_number=" . $ev_number . "&ev_code=" . $ev_code);
    return $voucher;
}
function update($table, $field, $newValue, $whereField = null, $whereValue = null) {
    global $pdo,$user;

    if ($whereField !== null) {
        $stmt = $pdo->prepare("SELECT $field FROM $table WHERE $whereField = ? FOR UPDATE");
        $stmt->execute([$whereValue]);
        $currentValue = $stmt->fetchColumn();
        $stmt = $pdo->prepare("UPDATE $table SET $field = ? WHERE $whereField = ?");
        $stmt->execute([$newValue, $whereValue]);
    } else {
        $stmt = $pdo->prepare("UPDATE $table SET $field = ?");
        $stmt->execute([$newValue]);
    }
}
function deleteRow($table, $whereField = null, $whereValue = null) {
    global $pdo;
    if ($whereField !== null) {
        $stmt = $pdo->prepare("DELETE FROM $table WHERE $whereField = ?");
        $stmt->execute([$whereValue]);
    }
}

function step($step, $from_id){
    global $pdo;
    $stmt = $pdo->prepare('UPDATE user SET step = ? WHERE id = ?');
    $stmt->execute([$step, $from_id]);


}
function select($table, $field, $whereField = null, $whereValue = null, $type = "select") {
    global $pdo;

    $query = "SELECT $field FROM $table";

    if ($whereField !== null) {
        $query .= " WHERE $whereField = :whereValue";
    }

    try {
        $stmt = $pdo->prepare($query);

        if ($whereField !== null) {
            $stmt->bindParam(':whereValue', $whereValue , PDO::PARAM_STR);
        }

        $stmt->execute();

        if ($type == "count") {
            return $stmt->rowCount();
        } elseif ($type == "FETCH_COLUMN") {
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        }elseif ($type == "fetchAll") {
            return $stmt->fetchAll();
        } else {
            return $stmt->fetch(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        die("Query failed: " . $e->getMessage());
    }
}

function generateUUID() {
    $data = openssl_random_pseudo_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80); 

    $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));

    return $uuid;
}
function tronratee(){
    $tronrate = [];
    $tronrate['results'] = [];
    $requests = json_decode(file_get_contents('https://eswap.ir/fa/rates'), true);
    $tronrate['result']['USD'] = $requests['fiats'][0]['price'];
    $tronrate['result']['TRX'] = $requests['coins'][0]['price']*$requests['fiats'][0]['price'];
    return $tronrate;
}
function nowPayments($payment, $price_amount, $order_id, $order_description){
    $apinowpayments = select("PaySetting", "ValuePay", "NamePay", 'apinowpayment',"select")['ValuePay'];
    $curl = curl_init();
    curl_setopt_array($curl, array(
        CURLOPT_URL => 'https://api.nowpayments.io/v1/' . $payment,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT_MS => 4500,
        CURLOPT_ENCODING => '',
        CURLOPT_SSL_VERIFYPEER => 1,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => array(
            'x-api-key:' . $apinowpayments,
            'Content-Type: application/json'
        ),
    ));
    curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode([
        'price_amount' => $price_amount,
        'price_currency' => 'usd',
        'pay_currency' => 'trx',
        'order_id' => $order_id,
        'order_description' => $order_description,
    ]));

    $response = curl_exec($curl);
    curl_close($curl);
    return json_decode($response);
}
function StatusPayment($paymentid){
    $apinowpayments = select("PaySetting", "ValuePay", "NamePay", 'apinowpayment',"select")['ValuePay'];
    $curl = curl_init();
    curl_setopt_array($curl, array(
        CURLOPT_URL => 'https://api.nowpayments.io/v1/payment/' . $paymentid,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'GET',
        CURLOPT_HTTPHEADER => array(
            'x-api-key:' . $apinowpayments
        ),
    ));
    $response = curl_exec($curl);
    $response = json_decode($response, true);
    curl_close($curl);
    return $response;
}

// ===== Tronado (TRON) gateway helpers =====
const TRONADO_BASE = 'https://bot.tronado.cloud';

// Low-level POST to a Tronado endpoint. Returns decoded array or null on failure.
// API key comes from config.php ($tronado_api_key).
function tronadoPost($path, array $body = []) {
    global $tronado_api_key;
    $ch = curl_init(TRONADO_BASE . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'x-api-key: ' . $tronado_api_key,
        'Content-Type: application/json',
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        error_log('Tronado curl error (' . $path . '): ' . curl_error($ch));
        curl_close($ch);
        return null;
    }
    curl_close($ch);
    $decoded = json_decode($response, true);
    return is_array($decoded) ? $decoded : null;
}

// Current TRON->Toman price. Returns float rate or null on failure.
function tronadoPriceToman() {
    $res = tronadoPost('/Tron/GetPriceToToman');
    if (isset($res['TronPriceToman']) && $res['TronPriceToman'] > 0) {
        return (float) $res['TronPriceToman'];
    }
    return null;
}

// Authoritative order status looked up by OUR PaymentID.
// Returns decoded array (IsPaid, OrderStatusID, ActualTronAmount, TronAmount, Hash, Wallet, PaymentDate) or null.
function tronadoStatusByPaymentID($paymentId) {
    return tronadoPost('/Order/GetStatusByPaymentID', ['Id' => $paymentId]);
}

// کارمزد درگاه ترونادو (درصد). با احتساب اینکه کسب‌وکار کارمزد را می‌پردازد.
const TRONADO_WAGE_PERCENT = 20;

// مبلغ تومانی که باید به کیف پول کاربر اضافه شود را با احتساب مالیات/کارمزد درگاه حساب می‌کند.
// چون کارمزد توسط کسب‌وکار پرداخت می‌شود (نه کاربر)، ترون خالصِ رسیده را به مقدار ناخالص
// (معادل چیزی که کاربر واقعاً پرداخت کرده) برمی‌گردانیم و سقف آن را مبلغ درخواستی می‌گذاریم.
//   پرداخت کامل → دقیقاً مبلغ درخواستی؛ پرداخت ناقص → به همان نسبت؛ هیچ‌وقت بیشتر از درخواستی.
function tronadoCreditToman($actualTron, $rate, $requestedPrice)
{
    $actualTron = (float) $actualTron;
    $rate       = (float) $rate;
    if ($actualTron <= 0 || $rate <= 0) {
        return 0;
    }
    $net   = $actualTron * $rate;
    $wage  = TRONADO_WAGE_PERCENT / 100;
    $gross = $wage < 1 ? $net / (1 - $wage) : $net;
    return (int) min(floor($gross), (int) $requestedPrice);
}

// Build the main-menu reply keyboard for a SPECIFIC recipient.
// Self-contained (queries textbot labels once, cached) so it works in both
// index.php and the cron jobs. The "ادمین" button is added only when the
// RECIPIENT is an admin — so an admin sending to a normal user never leaks it.
// Returns a JSON reply keyboard, or null if labels are missing (so the message
// still sends and the user's existing persistent keyboard is kept).
function mainMenuKeyboard($targetId)
{
    global $pdo, $admin_ids;
    static $labels = null;

    if ($labels === null) {
        $labels = [
            'text_sell'               => '',
            'text_usertest'           => '',
            'text_Purchased_services' => '',
            'text_Add_Balance'        => '',
            'text_support'            => '',
            'text_help'               => '',
        ];
        try {
            $stmt = $pdo->query("SELECT id_text, text FROM textbot");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (array_key_exists($r['id_text'], $labels)) {
                    $labels[$r['id_text']] = $r['text'];
                }
            }
        } catch (\Throwable $e) {
            // اگر جدول/ستون نبود، با لیبل خالی ادامه می‌دهیم
        }
    }

    // اگر هر کدام از لیبل‌ها خالی باشد، کیبورد نامعتبر می‌شود و کل پیام رد می‌شود؛
    // در این حالت null برمی‌گردانیم تا پیام بدون دکمه ولی سالم ارسال شود.
    foreach ($labels as $v) {
        if ($v === '' || $v === null) {
            return null;
        }
    }

    $kb = [
        'keyboard' => [
            [['text' => $labels['text_sell']],               ['text' => $labels['text_usertest']]],
            [['text' => $labels['text_Purchased_services']], ['text' => $labels['text_Add_Balance']]],
            [['text' => $labels['text_support']],            ['text' => $labels['text_help']]],
        ],
        'resize_keyboard' => true,
    ];

    if (diagAllowed($targetId)) {
        $kb['keyboard'][] = [['text' => DIAG_BUTTON_TEXT]];
    }
    if (is_array($admin_ids) && in_array($targetId, $admin_ids)) {
        $kb['keyboard'][] = [['text' => 'ادمین']];
    }

    return json_encode($kb);
}

function formatBytes($bytes, $precision = 2): string
{
    $base = log($bytes, 1024);
    $power = $bytes > 0 ? floor($base) : 0;
    $suffixes = ['بایت', 'کیلوبایت', 'مگابایت', 'گیگابایت', 'ترابایت'];
    return round(pow(1024, $base - $power), $precision) . ' ' . $suffixes[$power];
}
// نوار پیشرفت متنی، مثل ▰▰▰▱▱▱▱▱▱▱ ۳۰٪
function usageBar(float $used, float $total, int $cells = 10): string
{
    if ($total <= 0) {
        return '';
    }
    $ratio = max(0.0, min(1.0, $used / $total));
    $filled = (int)round($ratio * $cells);
    $percent = (int)round($ratio * 100);
    return str_repeat('▰', $filled) . str_repeat('▱', $cells - $filled) . ' ' . toPersianDigits((string)$percent) . '٪';
}

function toPersianDigits(string $value): string
{
    return strtr($value, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

// زمان باقی‌مانده به شکل «۱۲ روز» یا «۵ ساعت»
function remainingTimeText(int $expire): string
{
    $left = $expire - time();
    if ($left <= 0) {
        return 'تمام شده';
    }
    if ($left >= 86400) {
        return toPersianDigits((string)(int)floor($left / 86400)) . ' روز';
    }
    if ($left >= 3600) {
        return toPersianDigits((string)(int)floor($left / 3600)) . ' ساعت';
    }
    return toPersianDigits((string)max(1, (int)floor($left / 60))) . ' دقیقه';
}

#---------------------[ ]--------------------------#
function generateUsername($from_id,$Metode,$username,$randomString,$text)
{
    global $connect;
    $setting = select("setting", "*");
    global $connect;
    if($Metode == "آیدی عددی + حروف و عدد رندوم"){
        return $from_id."_".$randomString;
    }
    elseif($Metode == "نام کاربری + حروف و عدد رندوم"){
        return $username."_".$randomString;
    }
    elseif($Metode == "نام کاربری + عدد به ترتیب"){
        global $pdo;
        $stmtCount = $pdo->prepare("SELECT COUNT(id_user) FROM invoice WHERE id_user = ?");
        $stmtCount->execute([$from_id]);
        $countInvoice = intval($stmtCount->fetchColumn()) + 1;
        return $username."_".$countInvoice;
    }
    elseif($Metode == "نام کاربری دلخواه")return $text;
    elseif($Metode == "متن دلخواه + عدد رندوم")return $setting['namecustome']."_".$randomString;
}

function outputlunk($text){
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $text);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);             
$userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36';
curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
$response = curl_exec($ch);
if($response === false) {
    $error = curl_error($ch);
    return "";
} else {
    return $response;
}

curl_close($ch);
}

function sendReceiptApprovalSms(): array
{
    $apiKey = getenv('SMSIR_API_KEY');
    if ($apiKey === false || $apiKey === '') {
        $apiKey = (string)($GLOBALS['smsir_api_key'] ?? '');
    }
    $lineNumber = getenv('SMSIR_LINE_NUMBER');
    if ($lineNumber === false || $lineNumber === '') {
        $lineNumber = (string)($GLOBALS['smsir_line_number'] ?? '300089930191');
    }
    $mobile = getenv('SMS_ADMIN_MOBILE');
    if ($mobile === false || $mobile === '') {
        $mobile = (string)($GLOBALS['sms_admin_mobile'] ?? '');
    }
    $mobile = preg_replace('/\D+/', '', (string)$mobile);
    if ($mobile === '' || $apiKey === '' || $lineNumber === '') {
        error_log('receipt sms skipped: missing admin mobile, api key, or line number');
        return ['ok' => false, 'http' => 0, 'body' => 'missing admin mobile, api key, or line number'];
    }

    $payload = json_encode([
        'lineNumber' => (int)$lineNumber,
        'messageText' => "به آریو مارت خوش آمدید 🌿\nariommart.ir",
        'mobiles' => [$mobile],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init('https://api.sms.ir/v1/send/bulk');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'X-API-KEY: ' . $apiKey,
            'Accept: application/json',
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => $payload,
    ]);
    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $httpCode !== 200) {
        error_log('receipt sms failed: http ' . $httpCode . ' curl ' . $curlError . ' body ' . (string)$response);
        return ['ok' => false, 'http' => $httpCode, 'body' => (string)$response, 'error' => $curlError];
    }
    return ['ok' => true, 'http' => $httpCode, 'body' => (string)$response];
}

function savedata($type,$namefiled,$valuefiled){
    global $from_id;
    if($type == "clear"){
        $datauser = [];
        $datauser[$namefiled] = $valuefiled;
        $data = json_encode($datauser);
        update("user","Processing_value",$data,"id",$from_id);
    }elseif($type == "save"){
        $userdata = select("user","*","id",$from_id,"select");
        $dataperevieos = json_decode($userdata['Processing_value'],true);
        $dataperevieos[$namefiled] = $valuefiled;
        update("user","Processing_value",json_encode($dataperevieos),"id",$from_id);
    }
}
function sanitizeUserName($userName) {
    $forbiddenCharacters = [
        "'", "\"", "<", ">", "--", "#", ";", "\\", "%", "(", ")"
    ];

    foreach ($forbiddenCharacters as $char) {
        $userName = str_replace($char, "", $userName);
    }

    return $userName;
}

function ensureTrustedReceiptReviewTable(): void
{
    global $pdo;
    static $ready = false;
    if ($ready) {
        return;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS trusted_receipt_review (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_order VARCHAR(64) NOT NULL,
        reviewer_chat_id VARCHAR(64) NOT NULL,
        telegram_message_id VARCHAR(64) NULL,
        depositor_id VARCHAR(64) NULL,
        price VARCHAR(64) NULL,
        card_level INT NULL,
        status VARCHAR(32) NOT NULL DEFAULT 'pending',
        problem_note TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
        reviewed_by VARCHAR(64) NULL,
        sent_at DATETIME NOT NULL,
        reviewed_at DATETIME NULL,
        reminded_at DATETIME NULL,
        UNIQUE KEY uniq_id_order (id_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_bin");
    $ready = true;
}

function trustedReceiptMainAdminRecipients(): array
{
    global $admin_ids, $receipt_admin_id;
    return array_values(array_unique(array_filter(array_map('strval', array_merge(
        is_array($admin_ids) ? $admin_ids : [],
        !empty($receipt_admin_id) ? [(string)$receipt_admin_id] : []
    )))));
}

function insertTrustedReceiptReview(array $row): void
{
    global $pdo;
    ensureTrustedReceiptReviewTable();
    $stmt = $pdo->prepare("INSERT INTO trusted_receipt_review
        (id_order, reviewer_chat_id, telegram_message_id, depositor_id, price, card_level, status, sent_at)
        VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)
        ON DUPLICATE KEY UPDATE
            reviewer_chat_id = VALUES(reviewer_chat_id),
            telegram_message_id = VALUES(telegram_message_id),
            depositor_id = VALUES(depositor_id),
            price = VALUES(price),
            card_level = VALUES(card_level),
            status = 'pending',
            problem_note = NULL,
            reviewed_by = NULL,
            reviewed_at = NULL,
            reminded_at = NULL,
            sent_at = VALUES(sent_at)");
    $stmt->execute([
        $row['id_order'],
        $row['reviewer_chat_id'],
        $row['telegram_message_id'] ?? null,
        $row['depositor_id'] ?? null,
        $row['price'] ?? null,
        $row['card_level'] ?? null,
        $row['sent_at'] ?? date('Y-m-d H:i:s'),
    ]);
}

function getTrustedReceiptReview(string $orderId)
{
    global $pdo;
    ensureTrustedReceiptReviewTable();
    $stmt = $pdo->prepare("SELECT * FROM trusted_receipt_review WHERE id_order = ? LIMIT 1");
    $stmt->execute([$orderId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function markTrustedReceiptReview(string $orderId, string $status, string $reviewedBy, ?string $problemNote = null): void
{
    global $pdo;
    ensureTrustedReceiptReviewTable();
    $stmt = $pdo->prepare("UPDATE trusted_receipt_review
        SET status = ?, reviewed_by = ?, problem_note = ?, reviewed_at = ?
        WHERE id_order = ?");
    $stmt->execute([$status, $reviewedBy, $problemNote, date('Y-m-d H:i:s'), $orderId]);
}


// در مرحله‌ی «ارسال پیام به پشتیبانی»: آیا این آپدیت زدن یک دکمه است و نه پیام کاربر؟
// (دکمه‌های شیشه‌ای، دکمه‌های منوی اصلی و دستورهایی مثل /start)
function supportMessageIsNavigation($update, string $text, array $menuTexts): bool
{
    if (is_array($update) && isset($update['callback_query'])) {
        return true;
    }
    $text = trim($text);
    if ($text === '') {
        return false;
    }
    if ($text[0] === '/') {
        return true;
    }
    foreach ($menuTexts as $label) {
        if (is_string($label) && $label !== '' && trim($label) === $text) {
            return true;
        }
    }
    return false;
}

// رسید کارت‌به‌کارتی که هنوز منتظر بررسی ادمین است (رسیدهای خیلی قدیمی‌تر از PENDING_CART_RECEIPT_MAX_AGE نادیده گرفته می‌شوند)
const PENDING_CART_RECEIPT_MAX_AGE = 7 * 86400;

function pendingCartReceipts(?string $userId = null): array
{
    global $pdo;
    $sql = "SELECT id_user, id_order, time, price FROM Payment_report WHERE Payment_Method = 'cart to cart' AND payment_Status = 'Unpaid'";
    $params = [];
    if ($userId !== null) {
        $sql .= " AND id_user = ?";
        $params[] = $userId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $threshold = time() - PENDING_CART_RECEIPT_MAX_AGE;
    $pending = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $ts = pendingCartReceiptTimestamp((string)($row['time'] ?? ''));
        if ($ts >= $threshold) {
            $row['ts'] = $ts;
            $pending[] = $row;
        }
    }
    return $pending;
}

function pendingCartReceiptTimestamp(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }
    if (ctype_digit($value)) {
        return (int)$value;
    }
    // زمان رسید در index.php به وقت تهران ذخیره می‌شود؛ کرون ممکن است با منطقه‌ی زمانی دیگری (UTC) اجرا شود
    $tehran = new DateTimeZone('Asia/Tehran');
    foreach (['Y/m/d H:i:s', 'Y/m/d h:i:s', 'Y-m-d H:i:s'] as $format) {
        $dt = DateTime::createFromFormat($format, $value, $tehran);
        if ($dt instanceof DateTime) {
            return $dt->getTimestamp();
        }
    }
    try {
        return (new DateTime($value, $tehran))->getTimestamp();
    } catch (Throwable $e) {
        return 0;
    }
}

function pendingCartReceiptMessage(array $receipt): string
{
    return "⏳ رسید قبلی شما هنوز در انتظار بررسی ادمین است.\n\n🛒 کد پیگیری: <code>{$receipt['id_order']}</code>\n💸 مبلغ: " . number_format((int)$receipt['price']) . " تومان\n\nتا زمانی که این رسید بررسی نشده، امکان ارسال واریزی جدید وجود ندارد.";
}

// عیب‌یابی اتصال (diag.php)
require_once __DIR__ . '/diag_lib.php';
