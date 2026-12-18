<?php
ini_set('error_log', 'error_log');

date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/../../env/config.php';
require_once 'botapi.php';
require_once 'apipanel.php';
require_once 'jdf.php';
require_once 'keyboard.php';
require_once 'text.php';
require_once 'functions.php';
require_once 'panels.php';
require_once 'vendor/autoload.php';
require_once __DIR__ . '/reservation.php';
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;

#-----------telegram_ip_ranges------------#
$first_name = sanitizeUserName($first_name);
// if(!in_array($Chat_type,["private"]))return;
$telegram_ip_ranges = [
    ['lower' => '149.154.160.0', 'upper' => '149.154.175.255'],
    ['lower' => '91.108.4.0', 'upper' => '91.108.7.255']
];
$ip_dec = (float) sprintf("%u", ip2long($_SERVER['REMOTE_ADDR']));
$ok = false;
foreach ($telegram_ip_ranges as $telegram_ip_range)
    if (!$ok) {
        $lower_dec = (float) sprintf("%u", ip2long($telegram_ip_range['lower']));
        $upper_dec = (float) sprintf("%u", ip2long($telegram_ip_range['upper']));
        if ($ip_dec >= $lower_dec and $ip_dec <= $upper_dec)
            $ok = true;
    }
if (!$ok)
    die ("دسترسی غیرمجاز");

// پاسخ فوری به تلگرام - جلوگیری از بلاک شدن سایر کاربران
http_response_code(200);
ignore_user_abort(true);
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} elseif (function_exists('litespeed_finish_request')) {
    // هاست LiteSpeed: بدون این، تلگرام تا پایان اجرا منتظر می‌ماند و اگر طول بکشد همان پیام را دوباره می‌فرستد
    litespeed_finish_request();
} else {
    ob_end_clean();
    flush();
}

// هر آپدیت تلگرام فقط یک بار پردازش می‌شود (تلگرام در صورت تأخیر همان آپدیت را دوباره می‌فرستد)
if (!markUpdateProcessed((int)($update['update_id'] ?? 0))) {
    exit;
}

#-------------Variable----------#
$x = 'price_product';
$randomStringasli = random_int(100000, 999999);;
$setting = select("setting", "*");
if ($from_id != "0") {
    $stmt = $pdo->prepare("INSERT IGNORE INTO user (id, step, limit_usertest, User_Status, number, Balance, pagenumber, username, message_count, last_message_time, affiliatescount, affiliates) VALUES (:from_id, 'none', :limit_usertest_all, 'Active', 'none', '0', '1', :username, '0', '0', '0', '0')");
    $stmt->bindParam(':from_id', $from_id);
    $stmt->bindParam(':limit_usertest_all', $setting['limit_usertest_all']);
    $stmt->bindParam(':username', $username, PDO::PARAM_STR);
    $stmt->execute();
}
$version = file_get_contents('install/version');
$user = select("user", "*", "id", $from_id, "select");
if ($user == false) {
    $user = array();
    $user = array(
        'step' => '',
        'Processing_value' => '',
        'User_Status' => '',
        'username' => '',
        'limit_usertest' => '',
        'last_message_time' => '',
        'affiliates' => '',
    );
}

$channels = array();
$helpdata = select("help", "*");
$datatextbotget = select("textbot", "*", null, null, "fetchAll");
$id_invoice = select("invoice", "id_invoice", null, null, "FETCH_COLUMN");
$channels = select("channels", "*");
// $admin_ids = select("admin", "id_admin", null, null, "FETCH_COLUMN");
$usernameinvoice = select("invoice", "username", null, null, "FETCH_COLUMN");
$code_Discount = select("Discount", "code", null, null, "FETCH_COLUMN");
$users_ids = select("user", "id", null, null, "FETCH_COLUMN");
$marzban_list = select("marzban_panel", "name_panel", null, null, "FETCH_COLUMN");
$name_product = select("product", "name_product", null, null, "FETCH_COLUMN");
$SellDiscount = select("DiscountSell", "codeDiscount", null, null, "FETCH_COLUMN");
$ManagePanel = new ManagePanel();
$datatxtbot = array();
foreach ($datatextbotget as $row) {
    $datatxtbot[] = array(
        'id_text' => $row['id_text'],
        'text' => $row['text']
    );
}

$datatextbot = array(
    'text_usertest' => '',
        'buy10accounts' => '',
    'text_Purchased_services' => '',
    'text_support' => '',
    'text_help' => '',
    'text_start' => '',
    'text_bot_off' => '',
    'text_roll' => '',
    'text_fq' => '',
    'text_dec_fq' => '',
    'text_account' => '',
    'text_sell' => '',
    'text_Add_Balance' => '',
    'text_channel' => '',
    'text_Discount' => '',
    'text_Tariff_list' => '',
    'text_dec_Tariff_list' => '',
);
foreach ($datatxtbot as $item) {
    if (isset ($datatextbot[$item['id_text']])) {
        $datatextbot[$item['id_text']] = $item['text'];
    }
}
function customErrorHandler($errno, $errstr, $errfile, $errline) {
    global $user;
        $userString = print_r($user, true);
    $errorMessage = "User details: $userString - Error: [$errno] $errstr in $errfile on line $errline";
    error_log($errorMessage);
}

function walletChargeMinimum($user): int
{
    return 150000;
}

function paymentTimeToTimestamp($value): int
{
    $value = trim((string) $value);
    if ($value === '') {
        return 0;
    }
    if (ctype_digit($value)) {
        return (int) $value;
    }
    $formats = ['Y/m/d H:i:s', 'Y/m/d h:i:s', 'Y-m-d H:i:s'];
    foreach ($formats as $format) {
        $dt = DateTime::createFromFormat($format, $value);
        if ($dt instanceof DateTime) {
            return $dt->getTimestamp();
        }
    }
    $ts = strtotime(str_replace('/', '-', $value));
    return $ts !== false ? $ts : 0;
}

function cartAutoApproveEnabled(): bool
{
    $setting = select("PaySetting", "ValuePay", "NamePay", "cart_auto_approve", "select");
    return ($setting['ValuePay'] ?? 'off') === 'on';
}

// حالت «تا ۲ رسید برای همه»: وقتی روشن باشد، رسید همه‌ی کاربران (حتی کسانی که تایید خودکارشان لغو شده)
// تا ۲ رسید در ۲۴ ساعت خودکار تایید می‌شود. به‌صورت پیش‌فرض خاموش است.
function cartAutoApproveAllTwoEnabled(): bool
{
    $setting = select("PaySetting", "ValuePay", "NamePay", "cart_auto_approve_all_two", "select");
    return ($setting['ValuePay'] ?? 'off') === 'on';
}

function setPaySettingValue(string $name, string $value): void
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT 1 FROM PaySetting WHERE NamePay = ? LIMIT 1");
    $stmt->execute([$name]);
    if ($stmt->fetchColumn()) {
        $pdo->prepare("UPDATE PaySetting SET ValuePay = ? WHERE NamePay = ?")->execute([$value, $name]);
    } else {
        $pdo->prepare("INSERT INTO PaySetting (NamePay, ValuePay) VALUES (?, ?)")->execute([$name, $value]);
    }
}

function resolveTrustedCardLevel(int $trustedLevel): int
{
    $trustedCardMap = [98 => 1];
    $trustedLevel = $trustedCardMap[$trustedLevel] ?? $trustedLevel;
    $trustedCardLevels = [1, 2, 3, 11, 12, 13, 14, 15, 16];

    return in_array($trustedLevel, $trustedCardLevels, true) ? $trustedLevel : 0;
}

function trustedCardSettings(int $trustedLevel): array
{
    global $CartDescription, $CartName;

    $cardLevel = resolveTrustedCardLevel($trustedLevel);
    $cardDescription = $CartDescription;
    $cardName = $CartName;
    $trustedUserId = '';

    if ($cardLevel > 0) {
        $cardDescription = $GLOBALS["CartDescription{$cardLevel}"] ?? $cardDescription;
        $cardName = $GLOBALS["CartName{$cardLevel}"] ?? $cardName;
        $trustedUserId = trim((string)($GLOBALS["CartTrustedUserId{$cardLevel}"] ?? ''));
    }

    return [
        'level' => $cardLevel,
        'description' => $cardDescription,
        'name' => $cardName,
        'trusted_user_id' => $trustedUserId,
    ];
}

function insertPaymentReport($idUser, $idOrder, $time, $price, $status, $method): void
{
    global $pdo, $user;
    static $hasTrusted = null;
    if ($hasTrusted === null) {
        try {
            $hasTrusted = $pdo->query("SHOW COLUMNS FROM Payment_report LIKE 'trusteduser'")->rowCount() > 0;
        } catch (Throwable $e) {
            $hasTrusted = false;
        }
    }
    $trustedUser = $user['trusteduser'] ?? null;
    $trustedValue = ($trustedUser === '' || $trustedUser === null) ? null : (int)$trustedUser;
    if ($hasTrusted) {
        $stmt = $pdo->prepare("INSERT INTO Payment_report (id_user, id_order, time, price, payment_Status, Payment_Method, trusteduser) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$idUser, $idOrder, $time, $price, $status, $method, $trustedValue]);
        return;
    }
    $stmt = $pdo->prepare("INSERT INTO Payment_report (id_user, id_order, time, price, payment_Status, Payment_Method) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$idUser, $idOrder, $time, $price, $status, $method]);
}

function trustedReceiptReportKeyboard(string $orderId): string
{
    return json_encode([
        'inline_keyboard' => [
            [
                ['text' => '✅ بررسی شد', 'callback_data' => "review_receipt_{$orderId}"],
                ['text' => '🚨 گزارش مشکل', 'callback_data' => "report_receipt_{$orderId}"],
            ],
        ],
    ]);
}

function sendReceiptToTrustedUser(
    string $trustedUserId,
    string $photoId,
    string $orderId,
    string $depositorId,
    string $depositorUsername,
    string $formattedPrice,
    int $cardLevel,
    string $receiptCaption
): void {
    if ($trustedUserId === '') {
        return;
    }

    $safeUsername = htmlspecialchars($depositorUsername, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeCaption = htmlspecialchars($receiptCaption, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $reportCaption = "💳 یک واریز جدید برای کارت تراستد شما ثبت شد.

👤 شناسه واریزکننده: <code>{$depositorId}</code>
⚜️ نام کاربری: @{$safeUsername}
🛒 کد پیگیری: <code>{$orderId}</code>
💸 مبلغ: {$formattedPrice} تومان
🔢 سطح تراستد: {$cardLevel}

توضیحات: {$safeCaption}

اگر رسید را بررسی کردید «بررسی شد» را بزنید. در صورت مشکل، «گزارش مشکل» را بزنید.";

    $sent = telegram('sendphoto', [
        'chat_id' => $trustedUserId,
        'photo' => $photoId,
        'reply_markup' => trustedReceiptReportKeyboard($orderId),
        'caption' => $reportCaption,
        'parse_mode' => 'HTML',
    ]);
    $messageId = is_object($sent) ? (string)($sent->result->message_id ?? '') : '';
    insertTrustedReceiptReview([
        'id_order' => $orderId,
        'reviewer_chat_id' => $trustedUserId,
        'telegram_message_id' => $messageId !== '' ? $messageId : null,
        'depositor_id' => $depositorId,
        'price' => $formattedPrice,
        'card_level' => $cardLevel,
        'sent_at' => date('Y-m-d H:i:s'),
    ]);
}

function cartAutoApproveKeyboard(): string
{
    $isOn = cartAutoApproveEnabled();
    $allTwoOn = cartAutoApproveAllTwoEnabled();
    return json_encode([
        'inline_keyboard' => [
            [
                [
                    'text' => $isOn ? '✅ روشن (کلیک برای خاموش)' : '❌ خاموش (کلیک برای روشن)',
                    'callback_data' => $isOn ? 'cart_auto_approve_off' : 'cart_auto_approve_on'
                ],
            ],
            [
                [
                    'text' => $allTwoOn ? '✅ تا ۲ رسید برای همه: روشن' : '❌ تا ۲ رسید برای همه: خاموش',
                    'callback_data' => $allTwoOn ? 'cart_auto_approve_all_two_off' : 'cart_auto_approve_all_two_on'
                ],
            ],
        ]
    ]);
}

function cartAutoApproveSettingsText(): string
{
    $mainStatus = cartAutoApproveEnabled() ? '✅ روشن' : '❌ خاموش';
    $allTwoStatus = cartAutoApproveAllTwoEnabled() ? '✅ روشن' : '❌ خاموش';
    return "🤖 تایید خودکار رسید کارت به کارت\n\n"
        . "اگر روشن باشد، رسیدهای واجد شرایط به‌صورت خودکار تایید می‌شوند اما همچنان برای ادمین ارسال خواهند شد.\n\n"
        . "وضعیت: {$mainStatus}\n\n"
        . "📌 حالت «تا ۲ رسید برای همه»: {$allTwoStatus}\n"
        . "وقتی روشن باشد، تا ۲ رسید در ۲۴ ساعت برای همه‌ی کاربران (حتی کاربرانی که تایید خودکارشان لغو شده) خودکار تایید می‌شود. رسیدهای بیشتر یا مبلغ ۲ میلیون تومان و بالاتر همچنان باید توسط ادمین بررسی شوند.";
}

function autoApprovedReceiptKeyboard(string $orderId): string
{
    return json_encode([
        'inline_keyboard' => [
            [
                ['text' => '✅ خودکار تایید شد', 'callback_data' => 'auto_approved_info'],
            ],
            [
                ['text' => '↩️ بازگشت', 'callback_data' => "revert_auto_pay_{$orderId}"],
            ],
        ]
    ]);
}

function userAutoApproveLabel(array $targetUser): string
{
    return ((int)($targetUser['disable_auto_receipt_approval'] ?? 0) === 1)
        ? '❌ لغو شده'
        : '✅ فعال';
}

function userRecentReceiptOverrideLabel(array $targetUser): string
{
    return ((int)($targetUser['allow_auto_receipt_with_recent'] ?? 0) === 1)
        ? '✅ نادیده بگیر'
        : '❌ بررسی شود';
}

function userInfoKeyboard(array $targetUser, array $textbotlang): string
{
    $roll_Status = [
        '1' => $textbotlang['Admin']['ManageUser']['Acceptedphone'],
        '0' => $textbotlang['Admin']['ManageUser']['Failedphone'],
    ][(string)($targetUser['roll_Status'] ?? '0')] ?? $textbotlang['Admin']['ManageUser']['Failedphone'];
    $toggleText = ((int)($targetUser['disable_auto_receipt_approval'] ?? 0) === 1)
        ? '✅ فعال‌سازی تایید خودکار'
        : '❌ لغو تایید خودکار';
    $recentToggleText = ((int)($targetUser['allow_auto_receipt_with_recent'] ?? 0) === 1)
        ? '❌ اعمال دوباره شرط ۲۴ ساعت'
        : '✅ قبول با وجود رسید امروز';

    return json_encode([
        'inline_keyboard' => [
            [
                ['text' => $targetUser['id'], 'callback_data' => "id_user"],
                ['text' => $textbotlang['Admin']['ManageUser']['Userid'], 'callback_data' => "id_user"],
            ],
            [
                ['text' => $targetUser['limit_usertest'], 'callback_data' => "limit_usertest"],
                ['text' => $textbotlang['Admin']['ManageUser']['LimitUsertest'], 'callback_data' => "limit_usertest"],
            ],
            [
                ['text' => $roll_Status, 'callback_data' => "roll_Status"],
                ['text' => $textbotlang['Admin']['ManageUser']['rollUser'], 'callback_data' => "roll_Status"],
            ],
            [
                ['text' => $targetUser['number'], 'callback_data' => "number"],
                ['text' => $textbotlang['Admin']['ManageUser']['PhoneUser'], 'callback_data' => "number"],
            ],
            [
                ['text' => $targetUser['Balance'], 'callback_data' => "Balance"],
                ['text' => $textbotlang['Admin']['ManageUser']['BalanceUser'], 'callback_data' => "Balance"],
            ],
            [
                ['text' => '➕ افزایش موجودی', 'callback_data' => "silent_bal_add_{$targetUser['id']}"],
                ['text' => '➖ کاهش موجودی', 'callback_data' => "silent_bal_low_{$targetUser['id']}"],
            ],
            [
                ['text' => userAutoApproveLabel($targetUser), 'callback_data' => "auto_receipt_status"],
                ['text' => 'تایید خودکار رسید', 'callback_data' => "auto_receipt_status"],
            ],
            [
                ['text' => $toggleText, 'callback_data' => "toggle_auto_receipt_user_{$targetUser['id']}"],
            ],
            [
                ['text' => userRecentReceiptOverrideLabel($targetUser), 'callback_data' => "auto_receipt_recent_status"],
                ['text' => 'شرط ۲۴ ساعت', 'callback_data' => "auto_receipt_recent_status"],
            ],
            [
                ['text' => $recentToggleText, 'callback_data' => "toggle_auto_receipt_recent_user_{$targetUser['id']}"],
            ],
            [
                ['text' => diagUserEnabled($targetUser['id']) ? '✅ باز' : '❌ بسته', 'callback_data' => "toggle_diag_user_{$targetUser['id']}"],
                ['text' => DIAG_BUTTON_TEXT, 'callback_data' => "toggle_diag_user_{$targetUser['id']}"],
            ],
        ]
    ]);
}

function userRecentCartReceiptCount(string $userId, string $excludeOrderId = ''): int
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT id_order, time FROM Payment_report WHERE id_user = ? AND Payment_Method = 'cart to cart'");
    $stmt->execute([$userId]);
    $threshold = time() - 86400;
    $count = 0;
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($excludeOrderId !== '' && (string)$row['id_order'] === $excludeOrderId) {
            continue;
        }
        if (paymentTimeToTimestamp($row['time'] ?? '') >= $threshold) {
            $count++;
        }
    }
    return $count;
}

function userHasRecentCartReceipt(string $userId, string $excludeOrderId = ''): bool
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT id_order, time FROM Payment_report WHERE id_user = ? AND Payment_Method = 'cart to cart'");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $threshold = time() - 86400;
    foreach ($rows as $row) {
        if ($excludeOrderId !== '' && (string)$row['id_order'] === $excludeOrderId) {
            continue;
        }
        $ts = paymentTimeToTimestamp($row['time'] ?? '');
        if ($ts >= $threshold) {
            return true;
        }
    }
    return false;
}

function invoiceTimeToTimestamp($value): int
{
    $value = tr_num(trim((string)$value), 'en');
    if ($value === '') {
        return 0;
    }
    if (ctype_digit($value)) {
        $n = (int)$value;
        return $n > 1000000000 ? $n : 0;
    }
    if (preg_match('#^(\d{4})[/-](\d{1,2})[/-](\d{1,2})(?:\s+(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?$#', $value, $m)) {
        $year = (int)$m[1];
        if ($year >= 1300 && $year <= 1600) {
            $hasTime = isset($m[4]);
            return (int)jmktime(
                $hasTime ? (int)$m[4] : 23,
                $hasTime ? (int)$m[5] : 59,
                $hasTime ? (int)($m[6] ?? 59) : 59,
                (int)$m[2],
                (int)$m[3],
                $year
            );
        }
    }
    return paymentTimeToTimestamp($value);
}

function invoiceRowStatus(array $row): string
{
    return strtolower((string)($row['Status'] ?? $row['status'] ?? ''));
}

function invoiceRowIsActive(array $row): bool
{
    $deletedAt = $row['deleted_at'] ?? null;
    if ($deletedAt !== null && $deletedAt !== '') {
        return false;
    }
    return !in_array(invoiceRowStatus($row), ['removedbyuser', 'removedbyadmin', 'delete', 'deleted'], true);
}

function invoicesForUser(string $userId): array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = ?");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return is_array($rows) ? $rows : [];
}

function activeInvoicesForUser(string $userId): array
{
    $matched = [];
    foreach (invoicesForUser($userId) as $row) {
        if (!invoiceRowIsActive($row)) {
            continue;
        }
        $row['_ts'] = invoiceTimeToTimestamp($row['time_sell'] ?? '');
        $matched[] = $row;
    }
    usort($matched, static function ($a, $b) {
        return ($b['_ts'] ?? 0) <=> ($a['_ts'] ?? 0);
    });
    return $matched;
}

function latestActiveInvoiceForUser(string $userId)
{
    $active = activeInvoicesForUser($userId);
    return $active[0] ?? null;
}

function markInvoiceRemovedByAdmin(array $invoice): void
{
    $invoiceId = $invoice['id_invoice'] ?? null;
    $username = $invoice['username'] ?? null;
    if ($invoiceId) {
        update("invoice", "Status", "removedbyadmin", "id_invoice", $invoiceId);
        try {
            update("invoice", "deleted_at", date('Y-m-d H:i:s'), "id_invoice", $invoiceId);
        } catch (Throwable $e) {
            error_log('markInvoiceRemovedByAdmin deleted_at: ' . $e->getMessage());
        }
        return;
    }
    if ($username) {
        update("invoice", "Status", "removedbyadmin", "username", $username);
    }
}

function getTrustedReceiptReviewOrFail(string $orderId, $callbackQueryId)
{
    global $from_id;
    $paymentReport = select("Payment_report", "*", "id_order", $orderId, "select");
    if (!$paymentReport || ($paymentReport['Payment_Method'] ?? '') !== 'cart to cart') {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text' => 'این رسید پیدا نشد.',
            'show_alert' => true,
        ]);
        return null;
    }

    $depositor = select("user", "*", "id", $paymentReport['id_user'], "select");
    $cardSettings = trustedCardSettings((int)($depositor['trusteduser'] ?? 0));
    $trustedCardOwnerId = (string)$cardSettings['trusted_user_id'];
    if ($trustedCardOwnerId === '' || (string)$from_id !== $trustedCardOwnerId) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text' => 'شما اجازه بررسی این رسید را ندارید.',
            'show_alert' => true,
        ]);
        return null;
    }

    $review = getTrustedReceiptReview($orderId);
    if (!$review) {
        insertTrustedReceiptReview([
            'id_order' => $orderId,
            'reviewer_chat_id' => $trustedCardOwnerId,
            'telegram_message_id' => null,
            'depositor_id' => (string)$paymentReport['id_user'],
            'price' => number_format((int)($paymentReport['price'] ?? 0)),
            'card_level' => (int)$cardSettings['level'],
            'sent_at' => date('Y-m-d H:i:s'),
        ]);
        $review = getTrustedReceiptReview($orderId);
    }

    return [
        'payment' => $paymentReport,
        'review' => $review,
        'card_settings' => $cardSettings,
    ];
}

function trustedReceiptStatusCaption(array $review, string $statusLine, ?string $note = null): string
{
    $orderId = htmlspecialchars((string)($review['id_order'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $depositorId = htmlspecialchars((string)($review['depositor_id'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $price = htmlspecialchars((string)($review['price'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $cardLevel = htmlspecialchars((string)($review['card_level'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $caption = "💳 رسید کارت تراستد

👤 شناسه واریزکننده: <code>{$depositorId}</code>
🛒 کد پیگیری: <code>{$orderId}</code>
💸 مبلغ: {$price} تومان
🔢 سطح تراستد: {$cardLevel}

{$statusLine}";
    if ($note !== null && $note !== '') {
        $safeNote = htmlspecialchars($note, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $caption .= "\n\nتوضیح: {$safeNote}";
    }
    if (mb_strlen($caption) > 1024) {
        $caption = mb_substr($caption, 0, 1020) . '...';
    }
    return $caption;
}

function editCallbackMessage(string $chatId, $messageId, string $text, $keyboard = null): void
{
    global $update;
    $isPhoto = !empty($update['callback_query']['message']['photo']);
    $payload = [
        'chat_id' => $chatId,
        'message_id' => $messageId,
        'parse_mode' => 'HTML',
        'reply_markup' => $keyboard ?? json_encode(['inline_keyboard' => []]),
    ];
    if ($isPhoto) {
        $payload['caption'] = $text;
        telegram('editMessageCaption', $payload);
        return;
    }
    $payload['text'] = $text;
    telegram('editMessageText', $payload);
}

function approveCartPaymentByOrder(string $orderId, bool $autoApproved = false): array
{
    $paymentReport = select("Payment_report", "*", "id_order", $orderId, "select");
    if (!$paymentReport) {
        return ['ok' => false, 'reason' => 'not_found'];
    }
    if (($paymentReport['payment_Status'] ?? '') === 'paid') {
        return ['ok' => false, 'reason' => 'already_paid', 'payment' => $paymentReport];
    }
    if (($paymentReport['payment_Status'] ?? '') === 'reject') {
        return ['ok' => false, 'reason' => 'already_rejected', 'payment' => $paymentReport];
    }

    global $pdo;
    $balanceRow = select("user", "*", "id", $paymentReport['id_user'], "select");
    if (!$balanceRow) {
        return ['ok' => false, 'reason' => 'user_not_found', 'payment' => $paymentReport];
    }

    // تغییر وضعیت و افزایش موجودی به‌صورت اتمیک، تا دو تایید هم‌زمان نه رسید را دو بار شارژ کنند
    // و نه شارژ دیگری را بازنویسی و گم کنند
    $claim = $pdo->prepare("UPDATE Payment_report SET payment_Status = ? WHERE id_order = ? AND payment_Status NOT IN ('paid', 'auto_paid', 'reject', 'auto_reverted')");
    $claim->execute([$autoApproved ? "auto_paid" : "paid", $orderId]);
    if ($claim->rowCount() === 0) {
        return ['ok' => false, 'reason' => 'already_paid', 'payment' => $paymentReport];
    }
    $pdo->prepare("UPDATE user SET Balance = Balance + ? WHERE id = ?")->execute([(int)$paymentReport['price'], $paymentReport['id_user']]);
    $newBalance = (int)(select("user", "Balance", "id", $paymentReport['id_user'], "select")['Balance'] ?? 0);

    $paymentReport = select("Payment_report", "*", "id_order", $orderId, "select");
    return ['ok' => true, 'payment' => $paymentReport, 'user' => $balanceRow, 'new_balance' => $newBalance];
}

function revertAutoApprovedCartPayment(string $orderId): array
{
    global $ManagePanel;

    $paymentReport = select("Payment_report", "*", "id_order", $orderId, "select");
    if (!$paymentReport) {
        return ['ok' => false, 'reason' => 'not_found'];
    }
    $status = (string)($paymentReport['payment_Status'] ?? '');
    $alreadyReverted = $status === 'auto_reverted';
    if (!$alreadyReverted && $status !== 'auto_paid') {
        return ['ok' => false, 'reason' => 'not_auto_approved', 'payment' => $paymentReport];
    }

    $targetUser = select("user", "*", "id", $paymentReport['id_user'], "select");
    if (!$targetUser) {
        return ['ok' => false, 'reason' => 'user_not_found', 'payment' => $paymentReport];
    }

    $price = (int)$paymentReport['price'];
    $currentBalance = (int)$targetUser['Balance'];
    $userId = (string)$paymentReport['id_user'];

    if ($currentBalance >= $price) {
        if ($alreadyReverted) {
            return ['ok' => false, 'reason' => 'already_reverted', 'payment' => $paymentReport];
        }
        update("user", "Balance", $currentBalance - $price, "id", $userId);
        update("user", "disable_auto_receipt_approval", 1, "id", $userId);
        update("Payment_report", "payment_Status", "auto_reverted", "id_order", $orderId);
        return [
            'ok' => true,
            'mode' => 'balance',
            'payment' => $paymentReport,
            'user' => $targetUser,
        ];
    }

    $invoice = latestActiveInvoiceForUser($userId);
    if (!$invoice) {
        return [
            'ok' => false,
            'reason' => $alreadyReverted ? 'already_reverted' : 'invoice_not_found',
            'payment' => $paymentReport,
            'user' => $targetUser,
        ];
    }

    $location = (string)($invoice['Service_location'] ?? '');
    $username = (string)($invoice['username'] ?? '');
    if ($location !== '' && $username !== '') {
        panelRemoveUserOrQueue($location, $username, (string)$userId);
    }
    markInvoiceRemovedByAdmin($invoice);
    update("user", "disable_auto_receipt_approval", 1, "id", $userId);
    update("Payment_report", "payment_Status", "auto_reverted", "id_order", $orderId);

    return [
        'ok' => true,
        'mode' => 'invoice_deleted',
        'payment' => $paymentReport,
        'user' => $targetUser,
        'invoice' => $invoice,
        'invoices' => [ $invoice ],
    ];
}

// مدت‌های اشتراک (بر حسب روز) که برای یک سرور محصول دارند، از کوتاه به بلند
function sellDurationsForLocation(string $location): array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT DISTINCT CAST(Service_time AS UNSIGNED) AS days FROM product WHERE Location = :location OR Location = '/all' ORDER BY days");
    $stmt->execute([':location' => $location]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function sellDurationLabel(int $days): string
{
    global $textbotlang;
    return $textbotlang['users']['sell']['duration-labels'][$days] ?? ($days . " روزه");
}

function sellDurationKeyboard(array $durations): string
{
    $keyboard = ['inline_keyboard' => []];
    foreach ($durations as $days) {
        $keyboard['inline_keyboard'][] = [['text' => sellDurationLabel((int)$days), 'callback_data' => "sellduration_" . (int)$days]];
    }
    $keyboard['inline_keyboard'][] = [['text' => "🏠 بازگشت به منوی اصلی", 'callback_data' => "backuser"]];
    return json_encode($keyboard);
}

// فهرست محصولات یک سرور؛ با $days فقط محصولات همان مدت
function sellProductKeyboard(string $location, array $panellist, ?int $days): string
{
    global $pdo;
    $sql = "SELECT * FROM product WHERE (Location = :location OR Location = '/all')";
    $params = [':location' => $location];
    if ($days !== null) {
        $sql .= " AND CAST(Service_time AS UNSIGNED) = :days";
        $params[':days'] = $days;
    }
    $sql .= " ORDER BY CAST(Service_time AS UNSIGNED), CAST(price_product AS UNSIGNED), id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $prefix = ($panellist['MethodUsername'] ?? '') == "نام کاربری دلخواه" ? "prodcutservices_" : "prodcutservice_";
    $keyboard = ['inline_keyboard' => []];
    while ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $keyboard['inline_keyboard'][] = [['text' => $result['name_product'], 'callback_data' => $prefix . $result['code_product']]];
    }
    if ($days !== null && count(sellDurationsForLocation($location)) > 1) {
        $keyboard['inline_keyboard'][] = [['text' => "🔙 انتخاب مدت دیگر", 'callback_data' => "location_" . $location]];
    }
    $keyboard['inline_keyboard'][] = [['text' => "🏠 بازگشت به منوی اصلی", 'callback_data' => "backuser"]];
    return json_encode($keyboard);
}

const CHANNEL_MEMBER_CACHE_SECONDS = 600;

function channelMemberStatus(string $userId, string $channel, bool $fresh = false): string
{
    global $pdo, $APIKEY;
    $memberStatuses = ['member', 'creator', 'administrator'];
    try {
        if (!$fresh) {
            $stmt = $pdo->prepare("SELECT status FROM channel_member_cache WHERE id_user = ? AND checked_at > ?");
            $stmt->execute([$userId, time() - CHANNEL_MEMBER_CACHE_SECONDS]);
            $cached = $stmt->fetchColumn();
            if ($cached !== false) {
                return (string)$cached;
            }
        }
    } catch (Throwable $e) {
        // جدول کش در دسترس نیست؛ مستقیم از تلگرام پرسیده می‌شود
    }
    // سقف زمانی کوتاه؛ اگر تلگرام جواب نداد کاربر معطل یا مسدود نمی‌شود
    $ch = curl_init(telegramApiBase() . '/bot' . $APIKEY . '/getChatMember?' . http_build_query([
        'chat_id' => '@' . $channel,
        'user_id' => $userId,
    ]));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
    ]);
    $response = json_decode((string)curl_exec($ch));
    curl_close($ch);
    if (is_object($response) && !empty($response->ok) && isset($response->result->status)) {
        $status = (string)$response->result->status;
    } elseif (is_object($response) && isset($response->ok) && $response->ok === false) {
        return 'left';
    } else {
        return 'member';
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS channel_member_cache (id_user VARCHAR(64) PRIMARY KEY, status VARCHAR(32) NOT NULL, checked_at INT UNSIGNED NOT NULL) ENGINE=InnoDB");
        if (in_array($status, $memberStatuses, true)) {
            $pdo->prepare("REPLACE INTO channel_member_cache (id_user, status, checked_at) VALUES (?, ?, ?)")->execute([$userId, $status, time()]);
        } else {
            $pdo->prepare("DELETE FROM channel_member_cache WHERE id_user = ?")->execute([$userId]);
        }
    } catch (Throwable $e) {
    }
    return $status;
}

const BROADCAST_PHOTO_HINT = "\n\n🖼 می‌توانید عکس همراه با کپشن هم بفرستید (کپشن حداکثر ۱,۰۲۴ کاراکتر).";

// متن پیام همگانی در فایل نگه داشته می‌شود؛ ستون Processing_value برای متن طولانی جا ندارد
function broadcastDraftPath(string $adminId): string
{
    return __DIR__ . '/cron/draft_' . preg_replace('/\D/', '', $adminId) . '.json';
}

// $photoId: اگر پیام همگانی عکس باشد، شناسه‌ی عکس؛ $text آن‌وقت کپشن عکس است (می‌تواند خالی باشد)
function broadcastSaveDraft(string $adminId, $text, bool $pin, string $photoId = ''): bool
{
    global $backadmin, $textbotlang;
    $text = (string)$text;
    if ($photoId === '' && trim($text) === '') {
        sendmessage($adminId, $textbotlang['Admin']['ManageUser']['ErrorText'], $backadmin, 'HTML');
        return false;
    }
    $length = mb_strlen($text);
    if ($photoId !== '' && $length > 1024) {
        sendmessage($adminId, "❌ کپشن عکس " . number_format($length) . " کاراکتر است؛ تلگرام حداکثر ۱,۰۲۴ کاراکتر را برای کپشن عکس قبول می‌کند. کپشن را کوتاه‌تر کنید و دوباره بفرستید.", $backadmin, 'HTML');
        return false;
    }
    if ($length > 4096) {
        sendmessage($adminId, "❌ متن پیام " . number_format($length) . " کاراکتر است؛ تلگرام حداکثر ۴,۰۹۶ کاراکتر را در یک پیام قبول می‌کند. متن را کوتاه‌تر کنید و دوباره بفرستید.", $backadmin, 'HTML');
        return false;
    }
    // پیش‌نمایش؛ اگر تلگرام متن را قبول نکند (مثلاً علامت < یا > در متن) همین‌جا معلوم می‌شود
    $preview = $photoId !== ''
        ? sendphoto($adminId, $photoId, $text, 'HTML')
        : sendmessage($adminId, $text, null, 'HTML');
    if (!is_object($preview) || empty($preview->ok)) {
        $reason = is_object($preview) ? (string)($preview->description ?? '') : '';
        sendmessage($adminId, "❌ تلگرام این متن را قبول نکرد و برای کاربران هم ارسال نمی‌شود." . ($reason !== '' ? "\n\nدلیل: " . htmlspecialchars($reason) : '') . "\n\nاگر در متن علامت &lt; یا &gt; یا &amp; هست، آن را حذف کنید.", $backadmin, 'HTML');
        return false;
    }
    $draft = ['text' => $text, 'id_admin' => $adminId];
    if ($photoId !== '') {
        $draft['photo'] = $photoId;
    }
    if ($pin) {
        $draft['pin'] = true;
    }
    if (file_put_contents(broadcastDraftPath($adminId), json_encode($draft, JSON_UNESCAPED_UNICODE)) === false) {
        sendmessage($adminId, "❌ ذخیره متن پیام ممکن نشد، دوباره تلاش کنید.", $backadmin, 'HTML');
        return false;
    }
    return true;
}

// پیش‌نویس تاییدشده را به صف ارسال (cron/info) منتقل می‌کند
function broadcastPublishDraft(string $adminId): bool
{
    global $backadmin;
    $path = broadcastDraftPath($adminId);
    $draft = is_file($path) ? file_get_contents($path) : false;
    if ($draft === false || !is_array(json_decode($draft, true))) {
        sendmessage($adminId, "❌ متن پیام پیدا نشد. دوباره از دکمه ارسال همگانی شروع کنید.", $backadmin, 'HTML');
        return false;
    }
    file_put_contents(__DIR__ . '/cron/info', $draft);
    @unlink($path);
    return true;
}

function markUpdateProcessed(int $updateId): bool
{
    global $pdo;
    if ($updateId <= 0) {
        return true;
    }
    $insert = function () use ($pdo, $updateId): bool {
        $stmt = $pdo->prepare("INSERT IGNORE INTO processed_updates (update_id, created_at) VALUES (?, ?)");
        $stmt->execute([$updateId, time()]);
        return $stmt->rowCount() > 0;
    };
    try {
        try {
            $fresh = $insert();
        } catch (PDOException $e) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS processed_updates (update_id BIGINT UNSIGNED PRIMARY KEY, created_at INT UNSIGNED NOT NULL, KEY created_at (created_at)) ENGINE=InnoDB");
            $fresh = $insert();
        }
        if (random_int(1, 200) === 1) {
            $pdo->prepare("DELETE FROM processed_updates WHERE created_at < ?")->execute([time() - 2 * 86400]);
        }
        return $fresh;
    } catch (Throwable $e) {
        // اگر جدول در دسترس نبود، پیام بی‌جواب نمی‌ماند
        return true;
    }
}

set_error_handler("customErrorHandler");
#---------channel--------------#
$tch = '';
// عضویت فقط وقتی قفل کانال روشن است بررسی می‌شود؛ عضو بودن ۱۰ دقیقه به خاطر سپرده می‌شود
if (isset ($channels['link']) && $from_id != 0 && (($channels['Channel_lock'] ?? '') == "on" || $datain === "confirmchannel")) {
    $tch = channelMemberStatus((string)$from_id, (string)$channels['link'], $datain === "confirmchannel");
}
if ($user['username'] == "none" || $user['username'] == null) {
    update("user", "username", $username, "id", $from_id);
}
#-----------User_Status------------#
if ($user['User_Status'] == "block") {
    $textblock = "
                   🚫 شما از طرف مدیریت بلاک شده اید.
                    
                ✍️ دلیل مسدودی: {$user['description_blocking']}
                    ";
    sendmessage($from_id, $textblock, null, 'html');
    return;
}
// if (strpos($text, "/start ") !== false) {
//     if ($user['affiliates'] != 0) {
//         sendmessage($from_id, "❌ شما زیرمجموعه کاربر {$user['affiliates']} هستید و نمی توانید زیر مجموعه کاربری دیگه ای باشید", null, 'html');
//         return;
//     }
//     $affiliatesvalue = select("affiliates", "*", null, null, "select")['affiliatesstatus'];
//     if ($affiliatesvalue == "offaffiliates") {
//         sendmessage($from_id, $textbotlang['users']['affiliates']['offaffiliates'], $keyboard, 'HTML');
//         return;
//     }
//     $affiliatesid = str_replace("/start ", "", $text);
//     if (!ctype_digit($affiliatesid))
//         return;
//     if (!in_array($affiliatesid, $users_ids)) {
//         sendmessage($from_id,$textbotlang['users']['affiliates']['affiliatesyou'], null, 'html');
//         return;
//     }
//     if ($affiliatesid == $from_id) {
//         sendmessage($from_id, $textbotlang['users']['affiliates']['invalidaffiliates'], null, 'html');
//         return;
//     }
//     $marzbanDiscountaffiliates = select("affiliates", "*", null, null, "select");
//     if ($marzbanDiscountaffiliates['Discount'] == "onDiscountaffiliates") {
//         $marzbanDiscountaffiliates = select("affiliates", "*", null, null, "select");
//         $Balance_user = select("user", "*", "id", $affiliatesid, "select");
//         $Balance_add_user = $Balance_user['Balance'] + $marzbanDiscountaffiliates['price_Discount'];
//         update("user", "Balance", $Balance_add_user, "id", $affiliatesid);
//         $addbalancediscount = number_format($marzbanDiscountaffiliates['price_Discount'], 0);
//         sendmessage($affiliatesid, "🎁 مبلغ $addbalancediscount به موجودی شما از طرف زیر مجموعه با شناسه کاربری $from_id اضافه گردید.", null, 'html');
//     }
//     sendmessage($from_id, $datatextbot['text_start'], $keyboard, 'html');
//     $useraffiliates = select("user", "*", "id", $affiliatesid, "select");
//     $addcountaffiliates = intval($useraffiliates['affiliatescount']) + 1;
//     update("user", "affiliates", $affiliatesid, "id", $from_id);
//     update("user", "affiliatescount", $addcountaffiliates, "id", $affiliatesid);
// }
$timebot = time();
$TimeLastMessage = $timebot - intval($user['last_message_time']);
if (floor($TimeLastMessage / 60) >= 1) {
    update("user", "last_message_time", $timebot, "id", $from_id);
    update("user", "message_count", "1", "id", $from_id);
} else {
    if (!in_array($from_id, $admin_ids)) {
        $addmessage = intval($user['message_count']) + 1;
        update("user", "message_count", $addmessage, "id", $from_id);
        if ($user['message_count'] >= "35") {
            $User_Status = "block";
            update("user", "User_Status", $User_Status, "id", $from_id);
            update("user", "description_blocking", 'اسپم در ربات', "id", $from_id);
            sendmessage($from_id, $textbotlang['users']['spam']['spamedmessage'], null, 'html');
            return;
        }

    }
}#-----------Channel------------#
if ($datain == "confirmchannel") {
    if (!in_array($tch, ['member', 'creator', 'administrator'])) {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['channel']['notconfirmed'],
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
    } else {
        deletemessage($from_id, $message_id);
        sendmessage($from_id, $textbotlang['users']['channel']['confirmed'], $keyboard, 'html');
    }
    return;
}
if (preg_match('/^review_receipt_([a-f0-9]{10})$/', $datain, $reviewReceiptMatch)) {
    $orderId = $reviewReceiptMatch[1];
    $loaded = getTrustedReceiptReviewOrFail($orderId, $callback_query_id);
    if ($loaded === null) {
        return;
    }
    $review = $loaded['review'];
    if (!$review) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => 'این رسید پیدا نشد.',
            'show_alert' => true,
        ]);
        return;
    }
    if (in_array((string)($review['status'] ?? ''), ['reviewed', 'problem'], true)) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => 'این رسید قبلاً بررسی شده است.',
            'show_alert' => true,
        ]);
        return;
    }
    markTrustedReceiptReview($orderId, 'reviewed', (string)$from_id);
    if (empty($review['telegram_message_id']) && $message_id) {
        global $pdo;
        $pdo->prepare("UPDATE trusted_receipt_review SET telegram_message_id = ? WHERE id_order = ?")->execute([(string)$message_id, $orderId]);
    }
    editCallbackMessage($from_id, $message_id, trustedReceiptStatusCaption($review, '✅ این رسید بررسی شد.'));
    telegram('answerCallbackQuery', [
        'callback_query_id' => $callback_query_id,
        'text' => 'رسید به‌عنوان بررسی‌شده ثبت شد.',
        'show_alert' => false,
    ]);
    return;
}
if (preg_match('/^report_receipt_([a-f0-9]{10})$/', $datain, $reportReceiptMatch)) {
    $orderId = $reportReceiptMatch[1];
    $loaded = getTrustedReceiptReviewOrFail($orderId, $callback_query_id);
    if ($loaded === null) {
        return;
    }
    $review = $loaded['review'];
    if (!$review) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => 'این رسید پیدا نشد.',
            'show_alert' => true,
        ]);
        return;
    }
    if (in_array((string)($review['status'] ?? ''), ['reviewed', 'problem'], true)) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => 'این رسید قبلاً بررسی شده است.',
            'show_alert' => true,
        ]);
        return;
    }
    if (empty($review['telegram_message_id']) && $message_id) {
        global $pdo;
        $pdo->prepare("UPDATE trusted_receipt_review SET telegram_message_id = ? WHERE id_order = ?")->execute([(string)$message_id, $orderId]);
    }
    update("user", "Processing_value", $orderId, "id", $from_id);
    update("user", "Processing_value_one", (string)$message_id, "id", $from_id);
    step('receipt_problem_note', $from_id);
    telegram('answerCallbackQuery', [
        'callback_query_id' => $callback_query_id,
        'text' => 'توضیح مشکل را ارسال کنید.',
        'show_alert' => false,
    ]);
    sendmessage($from_id, "✍️ توضیح مشکل این رسید را ارسال کنید.\n\n🛒 کد پیگیری: <code>{$orderId}</code>", $backuser, 'HTML');
    return;
}
if (preg_match('/^\/start trust(\d+)(.*)$/', $text, $trustMatch)) {
    $loginCode = null;
    $rawParts = !empty($trustMatch[2]) ? array_values(array_filter(explode('_', ltrim($trustMatch[2], '_')))) : [];
    foreach ($rawParts as $part) {
        if (preg_match('/^[a-z0-9]{5}$/', $part)) {
            $loginCode = $part;
            break;
        }
    }
    if ($loginCode === null) {
        if ((int)($user['trusteduser'] ?? 0) >= 10) {
            sendmessage($from_id, $datatextbot['text_start'], $keyboard, 'html');
            step('home', $from_id);
        } else {
            sendmessage($from_id, $datatextbot['text_bot_off'], null, 'html');
        }
        return;
    }
    $stmt = $pdo->prepare("SELECT * FROM login_links WHERE code = ?");
    $stmt->execute([$loginCode]);
    $loginLinkRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$loginLinkRow) {
        sendmessage($from_id, $datatextbot['text_bot_off'], null, 'html');
        return;
    }
    if ($loginLinkRow['user_id'] !== null && (int)$loginLinkRow['user_id'] !== (int)$from_id) {
        sendmessage($from_id, $datatextbot['text_bot_off'], null, 'html');
        return;
    }
    if ($loginLinkRow['user_id'] === null) {
        $pdo->prepare("UPDATE login_links SET user_id = ?, used_at = ? WHERE code = ?")
            ->execute([$from_id, time(), $loginCode]);
    }

    $trustLevel = (int)$trustMatch[1];
    $previousTrustLevel = (int)($user['trusteduser'] ?? 0);
    update("user", "trusteduser", $trustLevel, "id", $from_id);

    $panelOrdersAdded = [];
    $panelOrdersFailed = [];
    $balanceAdded = 0;
    if (!empty($trustMatch[2])) {
        $parts = array_values(array_filter(explode('_', ltrim($trustMatch[2], '_'))));
        $panParts = [];
        foreach ($parts as $part) {
            if (preg_match('/^[a-z0-9]{5}$/', $part)) {
                continue;
            } elseif (preg_match('/^bal(\d+)$/', $part, $balMatch)) {
                $balanceAdded = (int)$balMatch[1];
            } else {
                $panParts[] = $part;
            }
        }
        if ($balanceAdded > 0) {
            if ($previousTrustLevel > 10) {
                $balanceAdded = 0;
            } else {
                $pdo->prepare("UPDATE user SET Balance = Balance + :bal WHERE id = :id")
                    ->execute([':bal' => $balanceAdded, ':id' => $from_id]);
            }
        }
        $panelStmt = $pdo->query("SELECT name_panel FROM marzban_panel WHERE status = 1 ORDER BY id ASC");
        $panels = [];
        while ($p = $panelStmt->fetch(PDO::FETCH_ASSOC)) {
            $panels[] = $p['name_panel'];
        }
        for ($i = 0; $i + 1 < count($panParts); $i += 2) {
            if (!preg_match('/^pan(\d+)$/', $panParts[$i], $panMatch)) continue;
            $panIndex = (int)$panMatch[1] - 1;
            $orderUsername = $panParts[$i + 1];
            if (!isset($panels[$panIndex]) || empty($orderUsername)) continue;
            $panelName = $panels[$panIndex];
            $chk = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE username = :u");
            $chk->execute([':u' => $orderUsername]);
            if ((int)$chk->fetchColumn() > 0) {
                $panelOrdersFailed[] = "$orderUsername (تکراری)";
                continue;
            }
            $invoiceId = bin2hex(random_bytes(8));
            $ins = $pdo->prepare("INSERT INTO invoice (id_user, id_invoice, username, time_sell, Service_location, name_product, price_product, Volume, Service_time, status) VALUES (:id_user, :id_invoice, :username, :time_sell, :location, 'اضافه شده توسط ادمین', 0, 0, 0, 'active')");
            $ins->execute([':id_user' => $from_id, ':id_invoice' => $invoiceId, ':username' => $orderUsername, ':time_sell' => time(), ':location' => $panelName]);
            if ($ins->rowCount() > 0) $panelOrdersAdded[] = "$orderUsername → $panelName";
            else $panelOrdersFailed[] = "$orderUsername (خطا)";
        }
    }
    sendmessage($from_id, $datatextbot['text_start'], $keyboard, 'html');
    step('home', $from_id);
    $report = "🔑 کاربر جدید از طریق لینک تراستد وارد شد.\n\n"
        . "👤 یوزرنیم: @$username\n"
        . "🆔 آیدی: <code>$from_id</code>\n"
        . "⭐️ سطح تراستد: <code>$trustLevel</code>";
    if ($balanceAdded > 0) {
        $report .= "\n💰 موجودی اضافه شده: <code>" . number_format($balanceAdded) . "</code> تومان";
    }
    if (!empty($panelOrdersAdded)) {
        $report .= "\n\n📦 سفارش‌های اضافه شده:\n" . implode("\n", array_map(function($o) { return "• $o"; }, $panelOrdersAdded));
    }
    if (!empty($panelOrdersFailed)) {
        $report .= "\n\n⚠️ سفارش‌های ناموفق:\n" . implode("\n", array_map(function($o) { return "• $o"; }, $panelOrdersFailed));
    }
    foreach ($admin_ids as $admin) {
        sendmessage($admin, $report, null, 'HTML');
    }
    return;
}

if (preg_match('/^\/start ([a-z0-9]{5})$/', $text, $loginMatch)) {
    $loginCode = $loginMatch[1];
    $stmt = $pdo->prepare("SELECT * FROM login_links WHERE code = ? AND user_id IS NULL");
    $stmt->execute([$loginCode]);
    $loginLink = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($loginLink) {
        $pdo->prepare("UPDATE login_links SET user_id = ?, used_at = ? WHERE code = ?")
            ->execute([$from_id, time(), $loginCode]);
        sendmessage($from_id, $datatextbot['text_start'], $keyboard, 'html');
        step('home', $from_id);
        $report = "🔗 یک کاربر با لینک ورود وارد شد.\n\n👤 یوزرنیم: @$username\n🆔 آیدی: <code>$from_id</code>\n🔑 کد: <code>$loginCode</code>";
        foreach ($admin_ids as $admin) {
            sendmessage($admin, $report, null, 'HTML');
        }
        return;
    }
    sendmessage($from_id, $datatextbot['text_bot_off'], null, 'html');
    return;
}

if ($channels == false) {
    unset($channels);
    $channels['Channel_lock'] = "off";
    $channels['link'] = $textbotlang['users']['channel']['link'];
}
if (!in_array($tch, ['member', 'creator', 'administrator']) && $channels['Channel_lock'] == "on" && !in_array($from_id, $admin_ids) && (string)$from_id !== (string)$whitelist_user_id) {
    $link_channel = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['channel']['text_join'], 'url' => "https://t.me/" . $channels['link']],
            ],
            [
                ['text' => $textbotlang['users']['channel']['confirmjoin'], 'callback_data' => "confirmchannel"],
            ],
        ]
    ]);
    sendmessage($from_id, $datatextbot['text_channel'], $link_channel, 'html');
    return;
}
#-----------roll------------#
if ($setting['roll_Status'] == "✅ تایید قانون روشن است" && $user['roll_Status'] == 0 && $text != "✅ قوانین را می پذیرم" && !in_array($from_id, $admin_ids)) {
    sendmessage($from_id, $datatextbot['text_roll'], $confrimrolls, 'html');
    return;
}
if ($text == "✅ قوانین را می پذیرم") {
    sendmessage($from_id, $textbotlang['users']['Rules'], $keyboard, 'html');
    $confrim = true;
    update("user", "roll_Status", $confrim, "id", $from_id);
}


#-----------Bot_Status------------#
if ($setting['Bot_Status'] == "❌ ربات خاموش است" && !in_array($from_id, $admin_ids) && intval($user['trusteduser']) < 10) {
    sendmessage($from_id, $datatextbot['text_bot_off'], null, 'html');
    return;
}
#-----------/start------------#

if ($text == "/start") {
    $file_path = 'install/data.php';
    if (file_exists($file_path)) {
        unlink($file_path);
    }
    sendmessage($from_id, $datatextbot['text_start'], $keyboard, 'html');
    step('home', $from_id);
    return;
}
#-----------back------------#
if ($text == "🏠 بازگشت به منوی اصلی" || $datain == "backuser") {
    if ($datain == "backuser")
        deletemessage($from_id, $message_id);
    sendmessage($from_id, $textbotlang['users']['back'], $keyboard, 'html');
    step('home', $from_id);
    return;
}
if (($user['step'] ?? '') === 'receipt_problem_note') {
    if ($text === '' || $text === null) {
        sendmessage($from_id, '❌ لطفاً توضیح مشکل را به‌صورت متن ارسال کنید.', $backuser, 'HTML');
        return;
    }
    $orderId = (string)($user['Processing_value'] ?? '');
    $reviewMessageId = (string)($user['Processing_value_one'] ?? '');
    $review = $orderId !== '' ? getTrustedReceiptReview($orderId) : null;
    if (!$review || (string)($review['reviewer_chat_id'] ?? '') !== (string)$from_id) {
        sendmessage($from_id, 'این رسید پیدا نشد.', $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    if (in_array((string)($review['status'] ?? ''), ['reviewed', 'problem'], true)) {
        sendmessage($from_id, 'این رسید قبلاً بررسی شده است.', $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    markTrustedReceiptReview($orderId, 'problem', (string)$from_id, $text);
    $safeReporterUsername = htmlspecialchars((string)$username, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeNote = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $adminReport = "🚨 <b>گزارش مشکل رسید</b>

👤 گزارش‌دهنده (صاحب کارت): <code>{$from_id}</code>
⚜️ نام کاربری گزارش‌دهنده: @{$safeReporterUsername}
👤 شناسه واریزکننده: <code>{$review['depositor_id']}</code>
🛒 کد پیگیری: <code>{$orderId}</code>
💸 مبلغ: {$review['price']} تومان
🔢 سطح تراستد: {$review['card_level']}

✍️ توضیح:
{$safeNote}";
    foreach (trustedReceiptMainAdminRecipients() as $adminId) {
        sendmessage($adminId, $adminReport, null, 'HTML');
    }
    $editMessageId = $reviewMessageId !== '' ? $reviewMessageId : (string)($review['telegram_message_id'] ?? '');
    if ($editMessageId !== '') {
        telegram('editMessageCaption', [
            'chat_id' => $from_id,
            'message_id' => $editMessageId,
            'caption' => trustedReceiptStatusCaption($review, '🚨 گزارش مشکل ثبت شد.', $text),
            'parse_mode' => 'HTML',
            'reply_markup' => json_encode(['inline_keyboard' => []]),
        ]);
    }
    sendmessage($from_id, 'گزارش مشکل برای مدیریت ارسال شد.', $keyboard, 'HTML');
    step('home', $from_id);
    return;
}
#-----------get_number------------#
if ($user['step'] == 'get_number') {
    if (empty ($user_phone)) {
        sendmessage($from_id, $textbotlang['users']['number']['false'], $request_contact, 'html');
        return;
    }
    if ($contact_id != $from_id) {
        sendmessage($from_id, $textbotlang['users']['number']['Warning'], $request_contact, 'html');
        return;
    }
    if ($setting['iran_number'] == "✅ احرازشماره ایرانی روشن است" && !preg_match("/989[0-9]{9}$/", $user_phone)) {
        sendmessage($from_id, $textbotlang['users']['number']['erroriran'], $request_contact, 'html');
        return;
    }
    sendmessage($from_id, $textbotlang['users']['number']['active'], $keyboard, 'html');
    update("user", "number", $user_phone, "id", $from_id);
    step('home', $from_id);
}

#-----------Purchased services------------#
if ($text == $datatextbot['text_Purchased_services'] || $datain == "backorder") {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM invoice INNER JOIN marzban_panel ON marzban_panel.name_panel = invoice.Service_location WHERE invoice.id_user = :id_user AND invoice.status IN ('active', 'limited') AND marzban_panel.status = 1");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $invoices = (int)$stmt->fetchColumn();
    if ($invoices == 0 && $setting['NotUser'] == "offnotuser") {
        sendmessage($from_id, $textbotlang['users']['sell']['service_not_available'], null, 'html');
        return;
    }
    update("user", "pagenumber", "1", "id", $from_id);
    $page = 1;
    $items_per_page = 5;
    $start_index = ($page - 1) * $items_per_page;
    $stmt = $pdo->prepare("SELECT invoice.* FROM invoice INNER JOIN marzban_panel ON marzban_panel.name_panel = invoice.Service_location WHERE invoice.id_user = :id_user AND invoice.status IN ('active', 'limited') AND marzban_panel.status = 1 ORDER BY invoice.username ASC LIMIT $start_index, $items_per_page");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $keyboardlists = [
        'inline_keyboard' => [],
    ];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $keyboardlists['inline_keyboard'][] = [
            [
                'text' => "⭕️" . $row['username'] . "⭕️",
                'callback_data' => "product_" . $row['username']
            ],
        ];
    }
    $pagination_buttons = [
        [
            'text' => $textbotlang['users']['page']['next'],
            'callback_data' => 'next_page'
        ],
        [
            'text' => $textbotlang['users']['page']['previous'],
            'callback_data' => 'previous_page'
        ]
    ];
    $keyboardlists['inline_keyboard'][] = $pagination_buttons;
    $keyboard_json = json_encode($keyboardlists);
    if ($datain == "backorder") {
        Editmessagetext($from_id, $message_id, $textbotlang['users']['sell']['service_sell'], $keyboard_json);
    } else {
        sendmessage($from_id, $textbotlang['users']['sell']['service_sell'], $keyboard_json, 'html');
    }
    if ($setting['NotUser'] == "onnotuser") {
        sendmessage($from_id, $textbotlang['users']['stateus']['notUsername'], $NotProductUser, 'html');
    }
}
if ($text == "⭕️ نام کاربری من در لیست نیست ⭕️") {
    sendmessage($from_id, $textbotlang['users']['stateus']['SendUsername'], $backuser, 'html');
    step('getusernameinfo', $from_id);
}
if ($user['step'] == "getusernameinfo") {
    if (!preg_match('/^\w{3,32}$/', $text)) {
        sendmessage($from_id, $textbotlang['users']['stateus']['Invalidusername'], $backuser, 'html');
        return;
    }
    update("user", "Processing_value", $text, "id", $from_id);
    sendmessage($from_id, $textbotlang['users']['Service']['Location'], $list_marzban_panel_user, 'html');
    step('getdata', $from_id);
} elseif (preg_match('/locationnotuser_(.*)/', $datain, $dataget)) {
    $location = $dataget[1];
  $marzban_list_get = select("marzban_panel", "*", "name_panel", $location, "select");
    if (!$marzban_list_get || (int)($marzban_list_get['status'] ?? 1) !== 1) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['nullpanel'], null, 'HTML');
        return;
    }
    $DataUserOut = $ManagePanel->DataUser($marzban_list_get['name_panel'], $user['Processing_value']);
    if ($DataUserOut['status'] == "Unsuccessful") {
        if (($DataUserOut['msg'] ?? '') == "User not found") {
            sendmessage($from_id, $textbotlang['users']['stateus']['notUsernameget'], $keyboard, 'html');
            step('home', $from_id);
            return;
        }
    }
    #-------------[ status ]----------------#
    $status = $DataUserOut['status'];
    $status_var = [
        'active' => $textbotlang['users']['stateus']['active'],
        'limited' => $textbotlang['users']['stateus']['limited'],
        'disabled' => $textbotlang['users']['stateus']['disabled'],
        'expired' => $textbotlang['users']['stateus']['expired']
    ][$status] ?? (string)$status;
    #--------------[ expire ]---------------#
    $expirationDate = $DataUserOut['expire'] ? jdate('Y/m/d', $DataUserOut['expire']) : $textbotlang['users']['stateus']['Unlimited'];
    #-------------[ data_limit ]----------------#
    $LastTraffic = $DataUserOut['data_limit'] ? formatBytes($DataUserOut['data_limit']) : $textbotlang['users']['stateus']['Unlimited'];
    #---------------[ RemainingVolume ]--------------#
    $output = $DataUserOut['data_limit'] - $DataUserOut['used_traffic'];
    $RemainingVolume = $DataUserOut['data_limit'] ? formatBytes($output) : "نامحدود";
    #---------------[ used_traffic ]--------------#
    $usedTrafficGb = $DataUserOut['used_traffic'] ? formatBytes($DataUserOut['used_traffic']) : $textbotlang['users']['stateus']['Notconsumed'];
    #--------------[ day ]---------------#
    $timeDiff = $DataUserOut['expire'] - time();
    $day = $DataUserOut['expire'] ? floor($timeDiff / 86400) + 1 . $textbotlang['users']['stateus']['day'] : $textbotlang['users']['stateus']['Unlimited'];
    #-----------------------------#


    $limitBytes = (float)($DataUserOut['data_limit'] ?? 0);
    $infoUsage = $limitBytes > 0
        ? usageBar((float)($DataUserOut['used_traffic'] ?? 0), $limitBytes) . "\n📥 مصرف‌شده: $usedTrafficGb از $LastTraffic\n💾 باقی‌مانده: $RemainingVolume"
        : "📥 مصرف‌شده: $usedTrafficGb\n♾ حجم: نامحدود";
    $infoExpire = $DataUserOut['expire']
        ? "تا $expirationDate (" . remainingTimeText((int)$DataUserOut['expire']) . " مانده)"
        : "نامحدود";
    $hUsername = htmlspecialchars((string)$DataUserOut['username']);
    sendmessage($from_id, "📦 <b>اطلاعات سرویس</b>

👤 نام کاربری: <code>$hUsername</code>
🔘 وضعیت: $status_var

📊 <b>حجم</b>
$infoUsage

📅 <b>اعتبار</b>
$infoExpire", null, 'html');
    sendmessage($from_id, $textbotlang['users']['selectoption'], $keyboard, 'html');
    step('home', $from_id);
}
if ($datain == 'next_page') {
  $stmt = $pdo->prepare("SELECT COUNT(*) FROM invoice INNER JOIN marzban_panel ON marzban_panel.name_panel = invoice.Service_location WHERE invoice.id_user = :id_user AND invoice.status IN ('active', 'limited') AND marzban_panel.status = 1");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $numpage = (int)$stmt->fetchColumn();
    $page = $user['pagenumber'];
    $items_per_page = 5;
    $sum = $user['pagenumber'] * $items_per_page;
    if ($sum > $numpage) {
        $next_page = 1;
    } else {
        $next_page = $page + 1;
    }
    $start_index = ($next_page - 1) * $items_per_page;
    $stmt = $pdo->prepare("SELECT invoice.* FROM invoice INNER JOIN marzban_panel ON marzban_panel.name_panel = invoice.Service_location WHERE invoice.id_user = :id_user AND invoice.status IN ('active', 'limited') AND marzban_panel.status = 1 ORDER BY invoice.username ASC LIMIT $start_index, $items_per_page");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $keyboardlists = [
        'inline_keyboard' => [],
    ];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $keyboardlists['inline_keyboard'][] = [
            [
                'text' => "⭕️" . $row['username'] . "⭕️",
                'callback_data' => "product_" . $row['username']
            ],
        ];
    }
    $pagination_buttons = [
        [
            'text' => $textbotlang['users']['page']['next'],
            'callback_data' => 'next_page'
        ],
        [
            'text' => $textbotlang['users']['page']['previous'],
            'callback_data' => 'previous_page'
        ]
    ];
    $keyboardlists['inline_keyboard'][] = $pagination_buttons;
    $keyboard_json = json_encode($keyboardlists);
    update("user", "pagenumber", $next_page, "id", $from_id);
    Editmessagetext($from_id, $message_id, $text, $keyboard_json);
} elseif ($datain == 'previous_page') {
    $page = $user['pagenumber'];
    $items_per_page = 5;
    if ($user['pagenumber'] <= 1) {
        $next_page = 1;
    } else {
        $next_page = $page - 1;
    }
    $start_index = ($next_page - 1) * $items_per_page;
    $stmt = $pdo->prepare("SELECT invoice.* FROM invoice INNER JOIN marzban_panel ON marzban_panel.name_panel = invoice.Service_location WHERE invoice.id_user = :id_user AND invoice.status IN ('active', 'limited') AND marzban_panel.status = 1 ORDER BY invoice.username ASC LIMIT $start_index, $items_per_page");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $keyboardlists = [
        'inline_keyboard' => [],
    ];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $keyboardlists['inline_keyboard'][] = [
            [
                'text' => "⭕️" . $row['username'] . "⭕️",
                'callback_data' => "product_" . $row['username']
            ],
        ];
    }
    $pagination_buttons = [
        [
            'text' => $textbotlang['users']['page']['next'],
            'callback_data' => 'next_page'
        ],
        [
            'text' => $textbotlang['users']['page']['previous'],
            'callback_data' => 'previous_page'
        ]
    ];
    $keyboardlists['inline_keyboard'][] = $pagination_buttons;
    $keyboard_json = json_encode($keyboardlists);
    update("user", "pagenumber", $next_page, "id", $from_id);
    Editmessagetext($from_id, $message_id, $text, $keyboard_json);
}
if (preg_match('/product_(\w+)/', $datain, $dataget)) {
    $username = $dataget[1];
    Editmessagetext($from_id, $message_id, "⏳ اطلاعات شما در حال دریافت است، لطفاً چند لحظه صبر کنید...", null);
    $nameloc = select("invoice", "*", "username", $username, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
      if (!$marzban_list_get || (int)($marzban_list_get['status'] ?? 1) !== 1) {
        sendmessage($from_id, $textbotlang['users']['sell']['panel_unavailable'], $keyboard, 'html');
        return;
    }
      $DataUserOut = null;
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $DataUserOut = $ManagePanel->DataUser($nameloc['Service_location'], $username);
        if (!empty($DataUserOut['username'])) break;
        if (isset($DataUserOut['msg']) && $DataUserOut['msg'] == "User not found") break;
        if ($attempt < 3) sleep(2);
    }
    if (isset($DataUserOut['msg']) && $DataUserOut['msg'] == "User not found") {
        Editmessagetext($from_id, $message_id, $textbotlang['users']['stateus']['error'], null);
        return;
    }
    if (empty($DataUserOut['username'])) {
        Editmessagetext($from_id, $message_id, "❌ دریافت اطلاعات با خطا مواجه شد، لطفاً مجدداً امتحان کنید.", null);
        return;
    }
    // تمدید در صف: اگر حجم یا زمان تمام شده، همین حالا اعمال شود
    $deferredRow = deferredRenewalForService((string)$from_id, $username);
    if ($deferredRow && $deferredRow['status'] === 'queued' && (renewalIsImmediateRetry($deferredRow) || deferredRenewalIsDue($DataUserOut))) {
        if (deferredRenewalApply($deferredRow, $DataUserOut) === 'applied') {
            $freshData = $ManagePanel->DataUser($nameloc['Service_location'], $username);
            if (!empty($freshData['username'])) {
                $DataUserOut = $freshData;
            }
        }
        $deferredRow = deferredRenewalForService((string)$from_id, $username);
    }
    if (isset ($DataUserOut['online_at']) && $DataUserOut['online_at'] !== null) {
        $dateString = $DataUserOut['online_at'];
         $ts = strtotime($dateString);
        $lastonline = ($ts !== false) ? jdate('Y/m/d h:i:s', $ts) : $dateString;
       } else {
        $lastonline = $textbotlang['users']['stateus']['notconnected'];
    }
    #-------------status----------------#
    $status = $DataUserOut['status'];
    $status_var = [
        'active' => $textbotlang['users']['stateus']['active'],
        'limited' => $textbotlang['users']['stateus']['limited'],
        'disabled' => $textbotlang['users']['stateus']['disabled'],
        'expired' => $textbotlang['users']['stateus']['expired']
    ][$status] ?? (string)$status;
    #--------------[ expire ]---------------#
    $expirationDate = $DataUserOut['expire'] ? jdate('Y/m/d', $DataUserOut['expire']) : $textbotlang['users']['stateus']['Unlimited'];
    #-------------[ data_limit ]----------------#
    $LastTraffic = $DataUserOut['data_limit'] ? formatBytes($DataUserOut['data_limit']) : $textbotlang['users']['stateus']['Unlimited'];
    #---------------[ RemainingVolume ]--------------#
    $output = $DataUserOut['data_limit'] - $DataUserOut['used_traffic'];
    $RemainingVolume = $DataUserOut['data_limit'] ? formatBytes($output) : "نامحدود";
    #---------------[ used_traffic ]--------------#
    $usedTrafficGb = $DataUserOut['used_traffic'] ? formatBytes($DataUserOut['used_traffic']) : $textbotlang['users']['stateus']['Notconsumed'];
    #--------------[ day ]---------------#
    $timeDiff = $DataUserOut['expire'] - time();
    $day = $DataUserOut['expire'] ? floor($timeDiff / 86400) + 1 . $textbotlang['users']['stateus']['day'] : $textbotlang['users']['stateus']['Unlimited'];
    #-----------------------------#
    $keyboardsetting = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['stateus']['linksub'], 'callback_data' => 'subscriptionurl_' . $username],
                ['text' => $textbotlang['users']['stateus']['config'], 'callback_data' => 'config_' . $username],
            ],
            [
                ['text' => $textbotlang['users']['extend']['title'], 'callback_data' => 'extend_' . $username],
                ['text' => '⛔️ قطع دسترسی', 'callback_data' => 'changelink_' . $username],
            ],
            ...( diagAllowed($from_id) ? [[['text' => DIAG_BUTTON_TEXT, 'callback_data' => 'diagsvc_' . $username]]] : [] ),
            ...( ($marzban_list_get['allow_delete'] ?? 'offdelete') === 'ondelete' && $DataUserOut['expire'] && $timeDiff > 5 * 86400
                ? [[['text' => '🗑 حذف سرویس', 'callback_data' => 'deleteservice_' . $username]]]
                : [] ),
            [
                ['text' => $textbotlang['users']['stateus']['backlist'], 'callback_data' => 'backorder'],
            ]
        ]
    ]);
    $usedBytes = (float)($DataUserOut['used_traffic'] ?? 0);
    $limitBytes = (float)($DataUserOut['data_limit'] ?? 0);
    $infoUsage = $limitBytes > 0
        ? usageBar($usedBytes, $limitBytes) . "\n📥 مصرف‌شده: $usedTrafficGb از $LastTraffic\n💾 باقی‌مانده: $RemainingVolume"
        : "📥 مصرف‌شده: $usedTrafficGb\n♾ حجم: نامحدود";
    $infoExpire = $DataUserOut['expire']
        ? "تا $expirationDate (" . remainingTimeText((int)$DataUserOut['expire']) . " مانده)"
        : "نامحدود";
    $hUsername = htmlspecialchars((string)$DataUserOut['username']);
    $hLocation = htmlspecialchars((string)$nameloc['Service_location']);
    $hInvoice = htmlspecialchars((string)$nameloc['id_invoice']);
    $hOnline = htmlspecialchars((string)$lastonline);
    $textinfo = "📦 <b>اطلاعات سرویس</b>

👤 نام کاربری: <code>$hUsername</code>
📍 لوکیشن: $hLocation
🔖 کد سرویس: <code>$hInvoice</code>
🔘 وضعیت: $status_var
🟢 آخرین اتصال: $hOnline

📊 <b>حجم</b>
$infoUsage

📅 <b>اعتبار</b>
$infoExpire

🚫 برای قطع دسترسی دیگران و تغییر لینک اشتراک، دکمه «⛔️ قطع دسترسی» را بزنید.";
    if (!empty($deferredRow) && $deferredRow['status'] === 'queued' && renewalIsImmediateRetry($deferredRow)) {
        $textinfo .= "\n\n⏳ تمدید این سرویس ثبت شده و به محض پاسخ دادن سرور به‌صورت خودکار اعمال می‌شود.";
    } elseif (!empty($deferredRow) && $deferredRow['status'] === 'queued') {
        $textinfo .= "\n\n⏳ این سرویس یک تمدید در صف دارد که پس از اتمام حجم یا زمان فعلی به‌صورت خودکار اعمال می‌شود.";
    }
    update("user", "Processing_value", json_encode([
        'username'     => $username,
        'expire'       => $DataUserOut['expire']       ?? 0,
        'data_limit'   => $DataUserOut['data_limit']   ?? 0,
        'used_traffic' => $DataUserOut['used_traffic'] ?? 0,
    ]), "id", $from_id);
    Editmessagetext($from_id, $message_id, $textinfo, $keyboardsetting, 'HTML');
}
if (preg_match('/subscriptionurl_(\w+)/', $datain, $dataget)) {
    $username = $dataget[1];
     Editmessagetext($from_id, $message_id, "⏳ اطلاعات شما در حال دریافت است، لطفاً چند لحظه صبر کنید...", null); 
    $nameloc = select("invoice", "*", "username", $username, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $DataUserOut = $ManagePanel->DataUser($nameloc['Service_location'], $username);
    $subscriptionurl = $DataUserOut['subscription_url'];
    $textsub = "<code>$subscriptionurl</code>";
    $randomString = bin2hex(random_bytes(2));
    $urlimage = "$from_id$randomString.png";
    $writer = new PngWriter();
    $qrCode = QrCode::create($subscriptionurl)
        ->setEncoding(new Encoding('UTF-8'))
        ->setErrorCorrectionLevel(ErrorCorrectionLevel::Low)
        ->setSize(400)
        ->setMargin(0)
        ->setRoundBlockSizeMode(RoundBlockSizeMode::Margin);
    $result = $writer->write($qrCode, null, null);
    $result->saveToFile($urlimage);
    telegram('sendphoto', [
            'chat_id' => $from_id,
            'photo' => new CURLFile($urlimage),
            'caption' => $textsub,
            'parse_mode' => "HTML",
        ]);
    unlink($urlimage);
} elseif (preg_match('/config_(\w+)/', $datain, $dataget)) {
    $username = $dataget[1];
         Editmessagetext($from_id, $message_id, "⏳ اطلاعات شما در حال دریافت است، لطفاً چند لحظه صبر کنید...", null); 

    $nameloc = select("invoice", "*", "username", $username, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $DataUserOut = $ManagePanel->DataUser($nameloc['Service_location'], $username);
    // foreach ($DataUserOut['links'] as $configs) {
    //     $randomString = bin2hex(random_bytes(2));
    // $urlimage = "$from_id$randomString.png";
    // $writer = new PngWriter();
    // $qrCode = QrCode::create($configs)
    //     ->setEncoding(new Encoding('UTF-8'))
    //     ->setErrorCorrectionLevel(ErrorCorrectionLevel::Low)
    //     ->setSize(400)
    //     ->setMargin(0)
    //     ->setRoundBlockSizeMode(RoundBlockSizeMode::Margin);
    // $result = $writer->write($qrCode, null, null);
    // $result->saveToFile($urlimage);
    // telegram('sendphoto', [
    //         'chat_id' => $from_id,
    //         'photo' => new CURLFile($urlimage),
    //         'caption' => "<code>$configs</code>",
    //         'parse_mode' => "HTML",
    //     ]);
    // unlink($urlimage);
    // }
    $text = '';

    if (!empty($DataUserOut['links'])) {
        foreach ($DataUserOut['links'] as $configs) {
            if (str_starts_with(trim($configs), 'http')) {
                $fetched = outputlunk($configs);
                foreach (array_filter(explode("\n", $fetched)) as $line) {
                    $text .= "<code>" . htmlspecialchars(trim($line)) . "</code>\n";
                }
            } else {
               $text .= "<code>" . htmlspecialchars(trim($configs)) . "</code>\n";     
            }
        }
    }
    if (empty($text)) {
        sendmessage($from_id, "❌ دریافت کانفیگ با خطا مواجه شد، لطفاً مجدداً امتحان کنید.", null, 'HTML');
        return;
    }
telegram('sendMessage', [
    'chat_id' => $from_id,
    'text' => $text,
    'parse_mode' => 'HTML',
]);
} elseif (preg_match('/^changelink_(\w+)$/', $datain, $dataget)) {
    $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    if (!$nameloc || (string)($nameloc['id_user'] ?? '') !== (string)$from_id) {
        return;
    }
    $warnKeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => '✅ بله، قطع کن', 'callback_data' => 'confirmchangelink_' . $username],
                ['text' => '❌ انصراف', 'callback_data' => 'product_' . $username],
            ]
        ]
    ]);
    Editmessagetext($from_id, $message_id,
        "⚠️ <b>هشدار!</b>\n\n" .
        "با تأیید این عملیات، لینک اشتراک شما تغییر می‌کند و <b>تمام دستگاه‌هایی که در حال حاضر به این سرویس متصل هستند قطع می‌شوند.</b>\n\n" .
        "برای اتصال مجدد باید لینک اشتراک جدید را دریافت و در اپلیکیشن خود وارد کنید.\n\n" .
        "آیا مطمئن هستید؟",
        $warnKeyboard);
} elseif (preg_match('/^confirmchangelink_(\w+)$/', $datain, $dataget)) {
    $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    if (!$nameloc || (string)($nameloc['id_user'] ?? '') !== (string)$from_id) {
        return;
    }
    Editmessagetext($from_id, $message_id, "⏳ در حال قطع دسترسی و تغییر لینک، لطفاً چند لحظه صبر کنید...", null);
    $revokeResult = $ManagePanel->Revoke_sub($nameloc['Service_location'], $username);
    if (($revokeResult['status'] ?? '') !== 'successful') {
        Editmessagetext($from_id, $message_id, "❌ عملیات با خطا مواجه شد، لطفاً مجدداً امتحان کنید.", null);
        return;
    }
    $newSubUrl = $revokeResult['subscription_url'] ?? '';
    $successText = "✅ <b>دسترسی با موفقیت قطع شد!</b>\n\n" .
        "🔗 لینک اشتراک جدید شما:\n<code>$newSubUrl</code>\n\n" .
        "این لینک را در اپلیکیشن خود جایگزین لینک قبلی کنید.";
    sendmessage($from_id, $successText, null, 'HTML');
} elseif (preg_match('/^(?:extend|renewdur_(\d+))_(\w+)$/', $datain, $dataget)) {
    $username = $dataget[2];
    $renewDays = ($dataget[1] ?? '') !== '' ? (int)$dataget[1] : null;
//     $textmounth = "🕔 برای خرید اشتراک مدت زمان سرویس خود را انتخاب کنید
// اشتراک ها بصورت خودکار شامل تخفیف هستند✅";
//     $mounths = json_encode([
//         'inline_keyboard' => [
//             [['text' => "یک ماهه", 'callback_data' => "mounth2_1_$username"]],
//             [['text' => "سه ماهه (۱۵% تخفیف🔥)", 'callback_data' => "mounth2_3_$username"]],
//             [['text' => "شیش ماهه (۲۵% تخفیف🔥)", 'callback_data' => "mounth2_6_$username"]],
//             [['text' => "۱ ساله (۴۰% تخفیف🔥)", 'callback_data' => "mounth2_12_$username"]],
//             [['text' => "🏠 بازگشت به منوی اصلی" ,  'callback_data' => "backuser"]]
//         ]
//     ]);
//     sendmessage($from_id, $textmounth, $mounths, 'HTML');
   $nameloc = select("invoice", "*", "username", $username, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    if (!$marzban_list_get || (int)($marzban_list_get['status'] ?? 1) !== 1) {
        Editmessagetext($from_id, $message_id, $textbotlang['users']['sell']['panel_unavailable'], null);
        return;
    }
    $existingProc = json_decode($user['Processing_value'] ?? '', true);
    if (!is_array($existingProc) || ($existingProc['username'] ?? '') !== $username) {
        update("user", "Processing_value", $username, "id", $from_id);
    }
    $location = $nameloc['Service_location'];
    // مثل خرید: اگر محصول با مدت‌های مختلف هست، اول مدت تمدید پرسیده می‌شود
    $renewDurations = sellDurationsForLocation($location);
    if ($renewDays === null && count($renewDurations) > 1) {
        $durationKeyboard = ['inline_keyboard' => []];
        foreach ($renewDurations as $days) {
            $durationKeyboard['inline_keyboard'][] = [['text' => sellDurationLabel($days), 'callback_data' => "renewdur_{$days}_{$username}"]];
        }
        $durationKeyboard['inline_keyboard'][] = [['text' => "🏠 بازگشت به اطلاعات سرویس", 'callback_data' => "product_" . $username]];
        Editmessagetext($from_id, $message_id, $textbotlang['users']['extend']['duration-select'], json_encode($durationKeyboard));
        return;
    }
    $sqlExtend = "SELECT * FROM product WHERE (Location = :location OR Location = '/all')";
    $paramsExtend = [':location' => $location];
    if ($renewDays !== null) {
        $sqlExtend .= " AND CAST(Service_time AS UNSIGNED) = :days";
        $paramsExtend[':days'] = $renewDays;
    }
    $stmt = $pdo->prepare($sqlExtend . " ORDER BY CAST(Service_time AS UNSIGNED), CAST(price_product AS UNSIGNED), id");
    $stmt->execute($paramsExtend);
    $productextend = ['inline_keyboard' => []];
    while ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $productextend['inline_keyboard'][] = [
            ['text' => $result['name_product'], 'callback_data' => "serviceextendselect_" . $result['code_product']]
        ];
    }
    if ($renewDays !== null && count($renewDurations) > 1) {
        $productextend['inline_keyboard'][] = [['text' => "🔙 انتخاب مدت دیگر", 'callback_data' => "extend_" . $username]];
    }
    $productextend['inline_keyboard'][] = [
        ['text' => "🏠 بازگشت به اطلاعات سرویس", 'callback_data' => "product_" . $username]
    ];
    Editmessagetext($from_id, $message_id, $textbotlang['users']['extend']['selectservice'], json_encode($productextend));

} elseif (preg_match('/^deleteservice_(\w+)$/', $datain, $dataget)) {
    $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    if (!$nameloc || (string)($nameloc['id_user'] ?? '') !== (string)$from_id) {
        Editmessagetext($from_id, $message_id, "❌ سرویس یافت نشد.", null);
        return;
    }
    $delCheckData = $ManagePanel->DataUser($nameloc['Service_location'], $username);
    $delExpire = (int)($delCheckData['expire'] ?? 0);
    if ($delExpire > 0 && ($delExpire - time()) <= 5 * 86400) {
        Editmessagetext($from_id, $message_id, "❌ امکان حذف سرویس وجود ندارد.\n\nسرویس‌هایی که کمتر از ۵ روز تا انقضا دارند قابل حذف نیستند.", null);
        return;
    }
    $confirmKeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => '✅ بله، سرویس را حذف کن', 'callback_data' => 'confirmdeleteservice_' . $username],
                ['text' => '❌ انصراف', 'callback_data' => 'product_' . $username],
            ]
        ]
    ]);
    Editmessagetext($from_id, $message_id,
        "⚠️ آیا مطمئن هستید؟\n\nبا حذف سرویس <b>$username</b>، حجم باقی‌مانده محاسبه شده و به موجودی شما بازگردانده می‌شود.\n\n🚨 این عملیات غیرقابل بازگشت است.",
        $confirmKeyboard);

}elseif (preg_match('/^mounth2_(\d+)_(.+)/', $datain, $dataget)) {
//     $mounth = $dataget[1];
//     $username = $dataget[2];
//     $nameloc = select("invoice", "*", "username", $username, "select");
//     update("user", "Processing_value", $username, "id", $from_id);
//     $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
//     if (!$marzban_list_get || (int)($marzban_list_get['status'] ?? 1) !== 1) {
//         Editmessagetext($from_id, $message_id, $textbotlang['users']['sell']['service_not_available'], null);
//         return;
//     }
//     $location = $nameloc['Service_location'];
//     $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :location OR Location = '/all') and mounth = $mounth");
//     $stmt->bindParam(':location', $location, PDO::PARAM_STR);
//     $stmt->execute();
//     $productextend = ['inline_keyboard' => []];
//     while ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
//         $productextend['inline_keyboard'][] = [
//             ['text' => $result['name_product'], 'callback_data' => "serviceextendselect_" . $result['code_product']]
//         ];
//     }
//     $productextend['inline_keyboard'][] = [
//         ['text' => "🏠 بازگشت به اطلاعات سرویس", 'callback_data' => "product_" . $username]
//     ];
//
//     $json_list_product_lists = json_encode($productextend);
//     Editmessagetext($from_id, $message_id, $textbotlang['users']['extend']['selectservice'], $json_list_product_lists);
} elseif (preg_match('/serviceextendselect_(\w+)/', $datain, $dataget)) {
    $codeproduct = $dataget[1];
    $procVal     = json_decode($user['Processing_value'] ?? '', true);
    $svcUsername = is_array($procVal) ? ($procVal['username'] ?? $user['Processing_value']) : $user['Processing_value'];
    $nameloc = select("invoice", "*", "username", $svcUsername, "select");
    $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :Location OR location = '/all') AND code_product = :code_product LIMIT 1");
    $stmt->bindValue(':Location', $nameloc['Service_location']);
    $stmt->bindValue(':code_product', $codeproduct);
    $stmt->execute();
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    update("invoice", "name_product", $product['name_product'], "username", $svcUsername);
    update("user", "Processing_value_one", $codeproduct, "id", $from_id);

    // هشدار جایگزینی حجم: وضعیت تازه از پنل خوانده می‌شود (در صورت خطا از داده‌ی ذخیره‌شده‌ی product_)
    $replaceWarning = '';
    $offerDeferred = false;
    $deferredAlreadyQueued = false;
    $marzban_list_ext = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    if (($marzban_list_ext['renew_mode'] ?? '') === 'replaceVolume') {
        $liveExt = $ManagePanel->DataUser($nameloc['Service_location'], $svcUsername);
        $extSrc = !empty($liveExt['username']) ? $liveExt : (is_array($procVal) ? $procVal : []);
        $extRemainSec = max(0, (int)($extSrc['expire'] ?? 0) - time());
        $extLimit = (float)($extSrc['data_limit'] ?? 0);
        $extRemainGB = $extLimit > 0 ? max(0, ($extLimit - (float)($extSrc['used_traffic'] ?? 0)) / (1024 ** 3)) : 0;
        $lostParts = [];
        if ($extLimit > 0 && $extRemainGB >= 0.1) {
            $lostParts[] = round($extRemainGB, 1) . " گیگ";
        }
        if ($extRemainSec >= 86400) {
            $lostParts[] = (int)floor($extRemainSec / 86400) . " روز";
        } elseif ($extRemainSec >= 3600) {
            $lostParts[] = (int)floor($extRemainSec / 3600) . " ساعت";
        }
        // تا وقتی سرویس حجم یا زمان دارد، فقط «تمدید در پایان دوره» ارائه می‌شود تا چیزی از دست نرود
        if ($lostParts && !empty($extSrc['username']) && !deferredRenewalIsDue($extSrc)) {
            if (deferredRenewalForService((string)$from_id, $svcUsername)) {
                $deferredAlreadyQueued = true;
                $replaceWarning = "\n\nℹ️ این سرویس از قبل یک تمدید در صف دارد که پس از اتمام حجم یا زمان فعلی به‌صورت خودکار اعمال می‌شود.";
            } else {
                $replaceWarning = "\n\n⏳ باقی‌مانده‌ی سرویس شما (" . implode(' و ', $lostParts) . ") حفظ می‌شود؛ مبلغ الان پرداخت می‌شود و تمدید پس از اتمام حجم یا زمان فعلی به‌صورت خودکار انجام می‌شود.";
                $offerDeferred = true;
            }
        }
    }

    if ($deferredAlreadyQueued) {
        $extendRows = [];
    } elseif ($offerDeferred) {
        $extendRows = [[['text' => '⏳ تمدید در پایان دوره', 'callback_data' => "confirmdeferred-" . $codeproduct]]];
    } else {
        $extendRows = [[['text' => $textbotlang['users']['extend']['confirm'], 'callback_data' => "confirmserivce-" . $codeproduct]]];
    }
    $extendRows[] = [['text' => "🏠 بازگشت به منوی اصلی", 'callback_data' => "backuser"]];
    $keyboardextend = json_encode(['inline_keyboard' => $extendRows]);
    $textextend = "🧾 فاکتور تمدید شما برای نام کاربری {$nameloc['username']} ایجاد شد.

🛍 نام محصول :  {$product['name_product']}
مبلغ تمدید :  {$product['price_product']}
مدت زمان تمدید : {$product['Service_time']} روز
حجم تمدید : {$product['Volume_constraint']} گیگ{$replaceWarning}


✅ برای تایید و تمدید سرویس روی دکمه زیر کلیک کنید";
    if ($deferredAlreadyQueued) {
        $textextend = str_replace("\n\n\n✅ برای تایید و تمدید سرویس روی دکمه زیر کلیک کنید", "", $textextend);
    } elseif ((int)$user['Balance'] < (int)$product['price_product']) {
        $textextend .= "\n❌ برای تمدید باید کیف پول خود را شارژ کنید.";
    }
    Editmessagetext($from_id, $message_id, $textextend, $keyboardextend);
	} elseif (preg_match('/confirmserivce-(.*)/', $datain, $dataget)) {
	    $codeproduct = $dataget[1];
	    if (($user['Processing_value_one'] ?? '') !== $codeproduct || empty($user['Processing_value'])) {
	        return;
	    }
	    $procValConfirm  = json_decode($user['Processing_value'] ?? '', true);
	    $serviceUsername = is_array($procValConfirm) ? ($procValConfirm['username'] ?? $user['Processing_value']) : $user['Processing_value'];
	    $nameloc = select("invoice", "*", "username", $serviceUsername, "select");
	    if (!$nameloc || (string)($nameloc['id_user'] ?? '') !== (string)$from_id) {
	        update("user", "Processing_value_one", "none", "id", $from_id);
	        sendmessage($from_id, $textbotlang['users']['extend']['error'], null, 'HTML');
	        return;
	    }
	    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
	    if (!$marzban_list_get || (int)($marzban_list_get['status'] ?? 1) !== 1) {
	        update("user", "Processing_value_one", "none", "id", $from_id);
	        sendmessage($from_id, $textbotlang['users']['sell']['panel_unavailable'], null, 'HTML');
	        return;
	    }
	    $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :Location OR location = '/all') AND code_product = :code_product LIMIT 1");
	    $stmt->bindValue(':Location', $nameloc['Service_location']);
	    $stmt->bindValue(':code_product', $codeproduct);
	    $stmt->execute();
	    $product = $stmt->fetch(PDO::FETCH_ASSOC);
	    if (!$product) {
	        update("user", "Processing_value_one", "none", "id", $from_id);
	        sendmessage($from_id, $textbotlang['users']['extend']['error'], null, 'HTML');
	        return;
	    }
	    $priceProduct = (int)$product['price_product'];
	    $userBalance = (int)$user['Balance'];
	    if ($userBalance < $priceProduct) {
	        reservationCreateAndNotify($user, 'renew', $priceProduct, [
	            'username' => $serviceUsername,
	            'code_product' => $codeproduct,
	        ]);
	        return;
	    }
	    $stmt = $pdo->prepare("UPDATE user SET Balance = Balance - :price_subtract, Processing_value_one = 'none' WHERE id = :id AND Processing_value_one = :code_product AND Balance >= :price_minimum");
	    $stmt->execute([
	        ':price_subtract' => $priceProduct,
	        ':id' => $from_id,
	        ':code_product' => $codeproduct,
	        ':price_minimum' => $priceProduct,
	    ]);
	    if ($stmt->rowCount() === 0) {
	        return;
	    }
	    Editmessagetext($from_id, $message_id, "⏳ در حال انجام فرایند تمدید هستیم، لطفاً چند لحظه صبر کنید...", null);
	    reservationClearPending((string)$from_id, ['renew', 'renew_deferred'], $serviceUsername);
	    $renewTargetOut = null;
	    performServiceRenewal($user, $nameloc, $product, $marzban_list_get, $priceProduct, false, null, $renewTargetOut, (int)$message_id);
} elseif (preg_match('/^confirmdeferred-(.*)/', $datain, $dataget)) {
    $codeproduct = $dataget[1];
    if (($user['Processing_value_one'] ?? '') !== $codeproduct || empty($user['Processing_value'])) {
        return;
    }
    // دکمه فقط یک بار عمل می‌کند، حتی اگر دو بار پشت سر هم زده شود
    $claimDeferred = $pdo->prepare("UPDATE user SET Processing_value_one = 'none' WHERE id = ? AND Processing_value_one = ?");
    $claimDeferred->execute([$from_id, $codeproduct]);
    if ($claimDeferred->rowCount() === 0) {
        return;
    }
    $procValDeferred = json_decode($user['Processing_value'] ?? '', true);
    $serviceUsername = is_array($procValDeferred) ? ($procValDeferred['username'] ?? $user['Processing_value']) : $user['Processing_value'];
    $nameloc = select("invoice", "*", "username", $serviceUsername, "select");
    if (!$nameloc || (string)($nameloc['id_user'] ?? '') !== (string)$from_id) {
        update("user", "Processing_value_one", "none", "id", $from_id);
        sendmessage($from_id, $textbotlang['users']['extend']['error'], null, 'HTML');
        return;
    }
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    if (!$marzban_list_get || (int)($marzban_list_get['status'] ?? 1) !== 1) {
        update("user", "Processing_value_one", "none", "id", $from_id);
        sendmessage($from_id, $textbotlang['users']['sell']['panel_unavailable'], null, 'HTML');
        return;
    }
    $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :Location OR location = '/all') AND code_product = :code_product LIMIT 1");
    $stmt->execute([':Location' => $nameloc['Service_location'], ':code_product' => $codeproduct]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$product) {
        update("user", "Processing_value_one", "none", "id", $from_id);
        sendmessage($from_id, $textbotlang['users']['extend']['error'], null, 'HTML');
        return;
    }
    if (deferredRenewalForService((string)$from_id, $serviceUsername)) {
        update("user", "Processing_value_one", "none", "id", $from_id);
        sendmessage($from_id, "ℹ️ این سرویس از قبل یک تمدید در صف دارد.", null, 'HTML');
        return;
    }
    $priceProduct = (int)$product['price_product'];
    if ((int)$user['Balance'] < $priceProduct) {
        reservationCreateAndNotify($user, 'renew_deferred', $priceProduct, [
            'username' => $serviceUsername,
            'code_product' => $codeproduct,
        ]);
        return;
    }
    Editmessagetext($from_id, $message_id, "⏳ در حال ثبت تمدید در صف، لطفاً چند لحظه صبر کنید...", null);
    $deferredResult = deferredRenewalQueue($user, $nameloc, $product, $priceProduct);
    if (!$deferredResult['ok'] && !empty($deferredResult['retry'])) {
        reservationCreateAndNotify(select("user", "*", "id", $from_id, "select"), 'renew_deferred', $priceProduct, [
            'username' => $serviceUsername,
            'code_product' => $codeproduct,
        ]);
    }
} elseif (preg_match('/^confirmdeleteservice_(\w+)$/', $datain, $dataget)) {
    $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    if (!$nameloc || (string)($nameloc['id_user'] ?? '') !== (string)$from_id) {
        Editmessagetext($from_id, $message_id, "❌ سرویس یافت نشد یا دسترسی ندارید.", null);
        return;
    }
    Editmessagetext($from_id, $message_id, "⏳ در حال محاسبه و حذف سرویس...", null);
    $liveData = null;
    for ($i = 1; $i <= 3; $i++) {
        $liveData = $ManagePanel->DataUser($nameloc['Service_location'], $username);
        if (!empty($liveData['username'])) break;
        if ($i < 3) sleep(1);
    }
    $liveExpire = (int)($liveData['expire'] ?? 0);
    if ($liveExpire > 0 && ($liveExpire - time()) <= 5 * 86400) {
        Editmessagetext($from_id, $message_id, "❌ امکان حذف سرویس وجود ندارد.\n\nسرویس‌هایی که کمتر از ۵ روز تا انقضا دارند قابل حذف نیستند.", null);
        return;
    }
    $refund = 0;
    $remainingGB = 0;
    if (!empty($liveData['data_limit']) && (int)$liveData['data_limit'] > 0) {
        $remainingBytes = max(0, (int)$liveData['data_limit'] - (int)($liveData['used_traffic'] ?? 0));
        $remainingGB = $remainingBytes / (1024 ** 3);
        $priceProduct = (int)$nameloc['price_product'];
        $volumeGB = max(1, (int)$nameloc['Volume']);
        $pricePerGB = $priceProduct / $volumeGB;
        $refund = (int)(ceil($remainingGB * $pricePerGB / 1000) * 1000);
    }
    panelRemoveUserOrQueue((string)$nameloc['Service_location'], (string)$username, (string)$from_id);
    update("invoice", "Status", "removedbyuser", "username", $username);
    $deferredRefund = deferredRenewalCancelForService((string)$from_id, $username);
    if ($refund > 0) {
        $stmt = $pdo->prepare("UPDATE user SET Balance = Balance + :refund WHERE id = :id");
        $stmt->execute([':refund' => $refund, ':id' => $from_id]);
    }
    $refundFormatted = number_format($refund);
    $remainingFormatted = round($remainingGB, 2);
    $msg = "✅ سرویس <b>$username</b> با موفقیت حذف شد.\n\n";
    if ($refund > 0) {
        $msg .= "💰 حجم باقی‌مانده: <b>{$remainingFormatted} گیگ</b>\n";
        $msg .= "💵 مبلغ بازگشتی: <b>{$refundFormatted} تومان</b> به موجودی شما اضافه شد.";
    } else {
        $msg .= "ℹ️ حجم باقی‌مانده‌ای برای محاسبه وجود نداشت.";
    }
    if ($deferredRefund > 0) {
        $msg .= "\n💵 مبلغ تمدید در صف این سرویس (" . number_format($deferredRefund) . " تومان) نیز به کیف پول شما برگشت.";
    }
    $backKeyboard = json_encode([
        'inline_keyboard' => [[['text' => '🏠 بازگشت به لیست سرویس‌ها', 'callback_data' => 'backorder']]]
    ]);
    sendmessage($from_id, $msg, $backKeyboard, 'HTML');
    $adminDeleteMsg = "🗑 یک کاربر سرویس خود را حذف کرد.\n\n🪪 آیدی: <code>$from_id</code>\n👤 نام کاربری پنل: <code>$username</code>\n📍 لوکیشن: {$nameloc['Service_location']}\n\n📊 حجم باقی‌مانده: {$remainingFormatted} گیگ\n💰 مبلغ بازگشتی: {$refundFormatted} تومان";
    sendmessage($report_admin_id, $adminDeleteMsg, null, 'HTML');
    if (!empty($setting['Channel_Report'])) {
        sendmessage($setting['Channel_Report'], $adminDeleteMsg, null, 'HTML');
    }

} elseif (preg_match('/removeserviceuserco-(\w+)/', $datain, $dataget)) {
        $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $DataUserOut = $ManagePanel->DataUser($nameloc['Service_location'], $username);
    foreach ($DataUserOut['links'] as $configs) {
        $randomString = bin2hex(random_bytes(2));
    $urlimage = "$from_id$randomString.png";
    $writer = new PngWriter();
    $qrCode = QrCode::create($configs)
        ->setEncoding(new Encoding('UTF-8'))
        ->setErrorCorrectionLevel(ErrorCorrectionLevel::Low)
        ->setSize(400)
        ->setMargin(0)
        ->setRoundBlockSizeMode(RoundBlockSizeMode::Margin);
    $result = $writer->write($qrCode, null, null);
    $result->saveToFile($urlimage);
    telegram('sendphoto', [
            'chat_id' => $from_id,
            'photo' => new CURLFile($urlimage),
            'caption' => "<code>$configs</code>",
            'parse_mode' => "HTML",
        ]);
    unlink($urlimage);
    }
    // $username = $dataget[1];
    // $nameloc = mysqli_fetch_assoc(mysqli_query($connect, "SELECT * FROM invoice WHERE username = '$username'"));
    // $marzban_list_get = mysqli_fetch_assoc(mysqli_query($connect, "SELECT * FROM marzban_panel WHERE name_panel = '{$nameloc['Service_location']}'"));
    // $DataUserOut = $ManagePanel->DataUser($marzban_list_get['name_panel'], $username);
    // if (isset ($DataUserOut['status']) && in_array($DataUserOut['status'], ["expired", "limited", "disabled"])) {
    //     sendmessage($from_id, $textbotlang['users']['stateus']['notusername'], null, 'html');
    //     return;
    // }
    // $requestcheck = select("cancel_service", "*", "username", $username, "count");
    // if ($requestcheck != 0) {
    //     sendmessage($from_id, $textbotlang['users']['stateus']['errorexits'], null, 'html');
    //     return;
    // }
    // $confirmremove = json_encode([
    //     'inline_keyboard' => [
    //         [
    //             ['text' => "✅  درخواست حذف سرویس را دارم", 'callback_data' => "confirmremoveservices-$username"],
    //         ],
    //     ]
    // ]);
    // Editmessagetext($from_id, $message_id, $textbotlang['users']['stateus']['descriptions_removeservice'], $confirmremove);
} elseif (preg_match('/confirmremoveservices-(\w+)/', $datain, $dataget)) {
    $checkcancelservice = $pdo->prepare("SELECT 1 FROM cancel_service WHERE id_user = ? AND status = 'waiting' LIMIT 1");
    $checkcancelservice->execute([$from_id]);
    if ($checkcancelservice->fetchColumn() !== false) {
        sendmessage($from_id, $textbotlang['users']['stateus']['exitsrequsts'], null, 'HTML');
        return;
    }
    $usernamepanel = $dataget[1];
    $nameloc = select("invoice", "*", "username", $usernamepanel, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $stmt = $pdo->prepare("INSERT IGNORE INTO cancel_service (id_user, username,description,status) VALUES (?, ?, ?, ?)");
    $stmt->execute([(string)$from_id, $usernamepanel, "0", "waiting"]);
    $DataUserOut = $ManagePanel->DataUser($marzban_list_get['name_panel'], $usernamepanel);
    #-------------status----------------#
    $status = $DataUserOut['status'];
    $status_var = [
        'active' => $textbotlang['users']['stateus']['active'],
        'limited' => $textbotlang['users']['stateus']['limited'],
        'disabled' => $textbotlang['users']['stateus']['disabled'],
        'expired' => $textbotlang['users']['stateus']['expired'],
        'on_hold' => $textbotlang['users']['stateus']['on_hold']
    ][$status];
    #--------------[ expire ]---------------#
    $expirationDate = $DataUserOut['expire'] ? jdate('Y/m/d', $DataUserOut['expire']) : $textbotlang['users']['stateus']['Unlimited'];
    #-------------[ data_limit ]----------------#
    $LastTraffic = $DataUserOut['data_limit'] ? formatBytes($DataUserOut['data_limit']) : $textbotlang['users']['stateus']['Unlimited'];
    #---------------[ RemainingVolume ]--------------#
    $output = $DataUserOut['data_limit'] - $DataUserOut['used_traffic'];
    $RemainingVolume = $DataUserOut['data_limit'] ? formatBytes($output) : "نامحدود";
    #---------------[ used_traffic ]--------------#
    $usedTrafficGb = $DataUserOut['used_traffic'] ? formatBytes($DataUserOut['used_traffic']) : $textbotlang['users']['stateus']['Notconsumed'];
    #--------------[ day ]---------------#
    $timeDiff = $DataUserOut['expire'] - time();
    $day = $DataUserOut['expire'] ? floor($timeDiff / 86400) . $textbotlang['users']['stateus']['day'] : $textbotlang['users']['stateus']['Unlimited'];
    #-----------------------------#
    $textinfoadmin = "سلام ادمین 👋
            
📌 یک درخواست حذف سرویس  توسط کاربر برای شما ارسال شده است. لطفا بررسی کرده و در صورت درست بودن و موافقت تایید کنید. 
⚠️ نکات تایید :
1 -  مبلغ قابل بازگشت به کاربر توسط شما تعیین خواهد شد.
            
            
📊 اطلاعات سرویس کاربر :
آیدی عددی کاربر : $from_id
نام کاربری کاربر : @$username
نام کاربری کانفیگ : {$nameloc['username']}
وضعیت سرویس : $status_var
لوکیشن : {$nameloc['Service_location']}
کد سرویس:{$nameloc['id_invoice']}
    
📥 حجم مصرفی : $usedTrafficGb
♾ حجم سرویس : $LastTraffic
🪫 حجم باقی مانده : $RemainingVolume
📅 فعال تا تاریخ : $expirationDate ($day)";
    $confirmremoveadmin = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['removeconfig']['btnremoveuser'] , 'callback_data' => "remoceserviceadmin-$usernamepanel"],
                ['text' => $textbotlang['users']['removeconfig']['rejectremove'], 'callback_data' => "rejectremoceserviceadmin-$usernamepanel"],
            ],
        ]
    ]);
    foreach ($admin_ids as $admin) {
        sendmessage($admin, $textinfoadmin, $confirmremoveadmin, 'html');
        step('home', $admin);
    }
    deletemessage($from_id, $message_id);
    sendmessage($from_id, $textbotlang['users']['removeconfig']['accepetrequest'], $keyboard, 'html');

}
#-----------usertest------------#
if ($text == $datatextbot['text_usertest'] || strpos($text, "/start ") !== false) {
    $locationproduct = select("marzban_panel", "*", null, null, "count");
    if ($locationproduct == 0) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['nullpanel'], null, 'HTML');
        return;
    }
    if ($setting['get_number'] == "✅ تایید شماره موبایل روشن است" && $user['step'] != "get_number" && $user['number'] == "none") {
        sendmessage($from_id, $textbotlang['users']['number']['Confirming'], $request_contact, 'HTML');
        step('get_number', $from_id);
    }
    if ($user['number'] == "none" && $setting['get_number'] == "✅ تایید شماره موبایل روشن است")
        return;
    if ($user['limit_usertest'] <= 0) {
        sendmessage($from_id, $textbotlang['users']['usertest']['limitwarning'], $keyboard, 'html');
        return;
    }
    if (empty($testNamepanel)) {
        sendmessage($from_id, "❌ در حال حاضر پنلی برای دریافت اکانت تست فعال نیست.", $keyboard, 'html');
        return;
    }
    if (count($testNamepanel) === 1) {
        $datain = "locationtests_" . $testNamepanel[0][0];
    } else {
        sendmessage($from_id, "🔽 لطفاً پنل مورد نظر برای دریافت اکانت تست را انتخاب کنید:", $list_marzban_usertest, 'html');
        return;
    }
}
if ($user['step'] == "createusertest" || preg_match('/locationtests_(.*)/', $datain, $dataget)) {
    if ($user['limit_usertest'] <= 0) {
        sendmessage($from_id, $textbotlang['users']['usertest']['limitwarning'], $keyboard, 'html');
        return;
    }
    if ($user['step'] == "createusertest") {
        $name_panel = $user['Processing_value_one'];
        if (!preg_match('~(?!_)^[a-z][a-z\d_]{2,32}(?<!_)$~i', $text)) {
            sendmessage($from_id, $textbotlang['users']['invalidusername'], $backuser, 'HTML');
            return;
        }
    } else {
        deletemessage($from_id, $message_id);
        $name_panel = $dataget[1];
    }
    $randomString = bin2hex(random_bytes(2));
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $name_panel, "select");

    if ($marzban_list_get['MethodUsername'] == "نام کاربری دلخواه") {
        if ($user['step'] != "createusertest") {
            step('createusertest', $from_id);
            update("user", "Processing_value_one", $name_panel, "id", $from_id);
            sendmessage($from_id, $textbotlang['users']['selectusername'], $backuser, 'html');
            return;
        }
    }
    $username_ac = generateUsername($from_id, $marzban_list_get['MethodUsername'], $user['username'], $randomString, $text);
    $DataUserOut = $ManagePanel->DataUser($marzban_list_get['name_panel'], $username_ac);
    if (isset ($DataUserOut['username'])) {
        $random_number = random_int(1000000, 9999999);
        $username_ac = $username_ac . $random_number;
    }
    $test_vol_mb = (!empty($marzban_list_get['test_volume'])) ? (int)$marzban_list_get['test_volume'] : (int)$setting['val_usertest'];
    $datac = array(
        'expire' => strtotime(date("Y-m-d H:i:s", strtotime("+" . $setting['time_usertest'] . "hours"))),
        'data_limit' => $test_vol_mb * 1048576,
    );
    $dataoutput = $ManagePanel->createUser($name_panel, $username_ac, $datac);
if (($dataoutput['status'] ?? '') !== 'successful' || empty($dataoutput['username'])) {
    $dataoutput['msg'] = json_encode($dataoutput['msg'] ?? null, JSON_UNESCAPED_UNICODE);
        sendmessage($from_id, $textbotlang['users']['usertest']['errorcreat'], $keyboard, 'html');
        $texterros = "
⭕️ یک کاربر قصد دریافت اکانت تست داشت که ساخت کانفیگ با خطا مواجه شده و به کاربر کانفیگ داده نشد
✍️ دلیل خطا : 
{$dataoutput['msg']}
آیدی کاربر : $from_id
نام کاربری کاربر : @$username";
        foreach ($admin_ids as $admin) {
            sendmessage($admin, $texterros, null, 'html');
        }
        step('home', $from_id);
        return;
    }
    $date = jdate('Y/m/d');
    $randomString = bin2hex(random_bytes(2));
    $stmt = $pdo->prepare("INSERT IGNORE INTO TestAccount (id_user, id_invoice, username,Service_location,time_sell) VALUES (:id_user,:id_invoice,:username,:Service_location,:time_sell)");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->bindParam(':id_invoice', $randomString);
    $stmt->bindParam(':username', $username_ac, PDO::PARAM_STR);
    $stmt->bindParam(':Service_location', $name_panel, PDO::PARAM_STR);
    $stmt->bindParam(':time_sell', $date);
    $stmt->execute();
    $text_config = "";
    $output_config_link = "";
  /*  if ($marzban_list_get['sublink'] == "onsublink") {
        $output_config_link = $dataoutput['subscription_url'];

Tahaط, [8/12/24 4:36 PM]
$link_config = "            
        {$textbotlang['users']['stateus']['linksub']}
        $output_config_link";
    } */
  //  if ($marzban_list_get['configManual'] == "onconfig") {
    //    $first = true;
    if (!empty($dataoutput['configs'])) {
        foreach ($dataoutput['configs'] as $configs) {
            $configs = trim($configs);
            if (empty($configs)) continue;
            $text_config .= "\n<code>" . htmlspecialchars($configs) . "</code>";
        }
    }
    $usertestinfo = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $setting['time_usertest'] . " ساعت", 'callback_data' => "Service_time"],
                ['text' => $textbotlang['users']['time-Service'], 'callback_data' => "Service_time"],
            ],
            [
                ['text' => $setting['val_usertest'] . " مگابایت", 'callback_data' => "Volume_constraint"],
                ['text' => $textbotlang['users']['Volume-Service'], 'callback_data' => "Volume_constraint"],
            ],
            [
                ['text' => $textbotlang['users']['help']['btninlinebuy'], 'callback_data' => "helpbtn"],
            ]
        ]
    ]);
    $textcreatuser = "🔑 اشتراک تست شما با موفقیت ساخته شد.

👤 نام کاربری شما : <code>$username_ac</code>";
    sendmessage($from_id, $textcreatuser, $usertestinfo, 'HTML');
    if (!empty($text_config)) {
        sendmessage($from_id, "🔗 کانفیگ‌های دستی اتصال:\n" . $text_config, null, 'HTML');
    }
    sendmessage($from_id, $textbotlang['users']['selectoption'], $keyboard, 'HTML');
    step('home', $from_id);
    $limit_usertest = $user['limit_usertest'] - 1;
    update("user", "limit_usertest", $limit_usertest, "id", $from_id);
    step('home', $from_id);
    $usertestReport = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $user['number'], 'callback_data' => "iduser"],
                ['text' => $textbotlang['users']['usertest']['phonenumber'], 'callback_data' => "iduser"],
            ],
            [
                ['text' => $name_panel, 'callback_data' => "namepanel"],
                ['text' => $textbotlang['users']['usertest']['namepanel'], 'callback_data' => "namepanel"],
            ],
        ]
    ]);
    $text_report = " ⚜️ اکانت تست داده شد
            
⚙️ یک کاربر اکانت  با نام کانفیگ <code>$username_ac</code>  اکانت تست دریافت کرد
            
اطلاعات کاربر 👇👇
⚜️ نام کاربری کاربر: @{$user['username']}
آیدی عددی کاربر : <code>$from_id</code>";
if (!empty($setting['Channel_Report'])) {
        sendmessage($setting['Channel_Report'], $text_report, $usertestReport, 'HTML');
    }
}
#-----------diag (عیب‌یابی اتصال)------------#
if ($text === DIAG_BUTTON_TEXT || $datain === 'diag') {
    if (!diagAllowed($from_id)) {
        sendmessage($from_id, "این بخش برای شما فعال نیست.", $keyboard, 'HTML');
        return;
    }
    step('home', $from_id);
    diagSendLink($from_id);
    return;
}
if (preg_match('/^diagsvc_(\w+)$/', (string)$datain, $diagMatch)) {
    $stmt = $pdo->prepare("SELECT username FROM invoice WHERE username = ? AND id_user = ?");
    $stmt->execute([$diagMatch[1], (string)$from_id]);
    if (!diagAllowed($from_id) || !$stmt->fetchColumn()) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'این بخش در دسترس نیست.', 'show_alert' => true]);
        return;
    }
    telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id]);
    diagSendLink($from_id, $diagMatch[1]);
    return;
}
#-----------help------------#
if ($text == $datatextbot['text_help'] || $datain == "helpbtn") {
    if ($setting['help_Status'] == "❌ آموزش غیرفعال است") {
        sendmessage($from_id, $textbotlang['users']['help']['disablehelp'], null, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['users']['selectoption'], $json_list_help, 'HTML');
    step('sendhelp', $from_id);
} elseif ($user['step'] == "sendhelp") {
  $helpdata = select("help", "*", "name_os", $text, "select");

// If select() failed or found nothing
if (!is_array($helpdata)) {
    sendmessage($from_id, "موردی پیدا نشد ❌", $json_list_help, 'HTML');
    return;
}

// If we have media, send it
if (!empty($helpdata['Media_os'])) {
    if (($helpdata['type_Media_os'] ?? '') === "video") {
        sendvideo($from_id, $helpdata['Media_os'], $helpdata['Description_os'] ?? '');
    } elseif (($helpdata['type_Media_os'] ?? '') === "photo") {
        sendphoto($from_id, $helpdata['Media_os'], $helpdata['Description_os'] ?? '');
    } else {
        // Unknown media type
        sendmessage($from_id, $helpdata['Description_os'] ?? '', $json_list_help, 'HTML');
    }
} else {
    // No media, just text
    sendmessage($from_id, $helpdata['Description_os'] ?? '', $json_list_help, 'HTML');
}
}

#-----------support------------#
if ($text == $datatextbot['text_support']) {
    sendmessage($from_id, $textbotlang['users']['support']['btnsupport'], $supportoption, 'HTML');
} elseif ($datain == "support") {
    sendmessage($from_id, $textbotlang['users']['support']['sendmessageuser'], $backuser, 'HTML');
    step('gettextpm', $from_id);
} elseif ($user['step'] == 'gettextpm' && supportMessageIsNavigation($update, (string)$text, $datatextbot)) {
    // کاربر به جای نوشتن پیام، دکمه‌ی دیگری زد (پشیمان شد): این پیام پشتیبانی نیست و برای ادمین فرستاده نمی‌شود.
    // اگر همان دکمه مرحله‌ی دیگری را شروع کرده باشد، دست نمی‌خورد
    $pdo->prepare("UPDATE user SET step = 'home' WHERE id = ? AND step = 'gettextpm'")->execute([$from_id]);
} elseif ($user['step'] == 'gettextpm') {
    sendmessage($from_id, $textbotlang['users']['support']['sendmessageadmin'], $keyboard, 'HTML');
    $Response = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['support']['answermessage'], 'callback_data' => 'Response_' . $from_id],
            ],
        ]
    ]);
    foreach ($admin_ids as $id_admin) {
        if ($text) {
            $textsendadmin = "
📥 یک پیام از کاربر دریافت شد برای پاسخ روی دکمه زیر کلیک کنید  و پیام خود را ارسال کنید.
        
آیدی عددی : $from_id
نام کاربری کاربر : @$username
📝 متن پیام : $text
            ";
            sendmessage($id_admin, $textsendadmin, $Response, 'HTML');
        }
        if ($photo) {
            $textsendadmin = "
📥 یک پیام از کاربر دریافت شد برای پاسخ روی دکمه زیر کلیک کنید  و پیام خود را ارسال کنید.
        
آیدی عددی : $from_id
نام کاربری کاربر : @$username
📝 متن پیام : $caption";
            telegram('sendphoto', [
                'chat_id' => $id_admin,
                'photo' => $photoid,
                'reply_markup' => $Response,
                'caption' => $textsendadmin,
                'parse_mode' => "HTML",
            ]);
        }
    }
    step('home', $from_id);
}
#-----------fq------------#
if ($datain == "fqQuestions") {
    sendmessage($from_id, $datatextbot['text_dec_fq'], null, 'HTML');
}
if ($text == $datatextbot['text_account']) {
    $dateacc = jdate('Y/m/d');
    $timeacc = jdate('H:i:s', time());
    $first_name = htmlspecialchars($first_name);
    $Balanceuser = number_format($user['Balance'], 0);
    $countorder = select("invoice", "id_user", 'id_user', $from_id, "count");
    $text_account = "
👨🏻‍💻 وضعیت حساب کاربری شما:
            
👤 نام: $first_name
🕴🏻 شناسه کاربری: <code>$from_id</code>
💰 موجودی: $Balanceuser تومان
🛍 تعداد سرویس های خریداری شده : $countorder
🤝 تعداد زیر مجموعه های شما : {$user['affiliatescount']} نفر
    
📆 $dateacc → ⏰ $timeacc
                ";
    sendmessage($from_id, $text_account, $keyboardPanel, 'HTML');
}





if ($text !== '' && $text == $datatextbot['buy10accounts']) {
    if($user['trusteduser'] > 0) {
    $paymentkeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => "10 اکانت 30 گیگ 30 روز❇️", 'callback_data' => "omdeprice_600000"]
            ],
            [
                ['text' => "10 اکانت 50 گیگ 30 روز❇️", 'callback_data' => "omdeprice_1000000"]
            ],
            [
                ['text' => "5 اکانت 30 گیگ و 5 اکانت 50 گیگ⭕️", 'callback_data' => "omdeprice_600000"]
            ]
        ]
    ]);
    $textnowpayments = "🛒 در خرید عمده میتوانید تمامی اکانت ها را به صورت جدا جدا با قیمت همکاری دریافت کنید. 
                
💎به فرض مثال : اگر 10 اکانت 1 ماهه خریداری کنید 10 اکانت جدا و متفاوت که تاریخ هر اکانت نیز 1 ماه بصورت جدا میباشد برای شما ارسال خواهد شد.

⏰ضمن آنکه تاریخ انقضا هر اکانت از زمان فعال سازی روی گوشی شروع میشود و هر اکانت زمان جدایی دارد.

⏳پس از واریز اکانت های شما ظرف مدت یک ساعت ارسال میشود.";
    sendmessage($from_id, $textnowpayments, $paymentkeyboard, 'HTML');
    }else{
        sendmessage($from_id, "❌برای ورود به بخش خرید عمده با پشتیبانی در ارتباط باشید", null, 'html');
    }
        step('home', $from_id);

}
elseif (preg_match('/omdeprice_(.*)/', $datain, $dataget)) {
        update("user", "Processing_value", $dataget[1], "id", $from_id);
                sendmessage($from_id, $textbotlang['users']['sell']['None-credit'], $step_payment, 'HTML');
    step('get_step_payment', $from_id);      
    return;
}






// if ($text == $datatextbot['text_sell']) {
//     $locationproduct = select("marzban_panel", "*", null, null, "count");
//     if ($locationproduct == 0) {
//         sendmessage($from_id, $textbotlang['Admin']['managepanel']['nullpanel'], null, 'HTML');
//         return;
//     }
//     if ($setting['get_number'] == "✅ تایید شماره موبایل روشن است" && $user['step'] != "get_number" && $user['number'] == "none") {
//         sendmessage($from_id, $textbotlang['users']['number']['Confirming'], $request_contact, 'HTML');
//         step('get_number', $from_id);
//     }
//     if ($user['number'] == "none" && $setting['get_number'] == "✅ تایید شماره موبایل روشن است")
//         return;
//     #-----------------------#
//     if ($locationproduct == 1) {
//         $nullproduct = select("product", "*", null, null, "count");
//         if ($nullproduct == 0) {
//             sendmessage($from_id, $textbotlang['Admin']['Product']['nullpProduct'], null, 'HTML');
//             return;
//         }
//         $product = [];
//         $location = select("marzban_panel", "*", null, null, "select");
//         $stmt = $pdo->prepare("SELECT * FROM product WHERE Location = :location OR Location = '/all'");
//         $stmt->bindParam(':location', $location['name_panel'], PDO::PARAM_STR);
//         $stmt->execute();
//         $product = ['inline_keyboard' => []];
//         if($user['trusteduser']) {
//         while ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
//             if ($location['MethodUsername'] == "نام کاربری دلخواه") {
//                 $product['inline_keyboard'][] = [
//                     ['text' => $result['name_product2'], 'callback_data' => "prodcutservices_" . $result['code_product']]
//                 ];
//             } else {
//                 $product['inline_keyboard'][] = [
//                     ['text' => $result['name_product2'], 'callback_data' => "prodcutservice_{$result['code_product']}"]
//                 ];
//             }
//         }            
//         }
//         else{
//         while ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
//             if ($location['MethodUsername'] == "نام کاربری دلخواه") {
//                 $product['inline_keyboard'][] = [
//                     ['text' => $result['name_product'], 'callback_data' => "prodcutservices_" . $result['code_product']]
//                 ];
//             } else {
//                 $product['inline_keyboard'][] = [
//                     ['text' => $result['name_product'], 'callback_data' => "prodcutservice_{$result['code_product']}"]
//                 ];
//             }
//         }            
//         }

//         $product['inline_keyboard'][] = [
//             ['text' => "🏠 بازگشت به منوی اصلی", 'callback_data' => "backuser"]
//         ];

//         $json_list_product_list = json_encode($product);
//         $textproduct = "🛍 برای خرید اشتراک سرویس مدنظر خود را انتخاب کنید
// لوکیشن سرویس  :{$location['name_panel']} ";
//         sendmessage($from_id, $textproduct, $json_list_product_list, 'HTML');
//         update("user", "Processing_value", $location['name_panel'], "id", $from_id);
//     } else {
//         sendmessage($from_id, $textbotlang['users']['Service']['Location'], $list_marzban_panel_user, 'HTML');
//     }
if ($text == $datatextbot['text_sell']) {
//     $textmounth = "🕔 برای خرید اشتراک مدت زمان سرویس خود را انتخاب کنید
// اشتراک ها بصورت خودکار شامل تخفیف هستند✅";
//     $mounths = json_encode([
//     'inline_keyboard' => [
//         [['text' => "یک ماهه", 'callback_data' => "mounth_1"]],
// [['text' => "سه ماهه (۱۵% تخفیف🔥)", 'callback_data' => "mounth_3"]],
//                  [['text' => "شیش ماهه (۲۵% تخفیف🔥)", 'callback_data' => "mounth_6"]],
//                  [['text' => "۱ ساله (۴۰% تخفیف🔥)", 'callback_data' => "mounth_12"]],
//         [['text' => "🏠 بازگشت به منوی اصلی" ,  'callback_data' => "backuser"]]
//     ]
// ]);
//         sendmessage($from_id, $textmounth, $mounths, 'HTML');
    // sendmessage($from_id, $textbotlang['users']['Service']['Location'], $list_marzban_panel_user, 'HTML');

//     }elseif (preg_match('/^mounth_(.*)/', $datain, $dataget)) {
//         $mounth = $dataget[1];
//         $product = [];
//         $location = select("marzban_panel", "*", null, null, "select");
//         $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :location OR Location = '/all') and mounth = $mounth");
//         $stmt->bindParam(':location', $location['name_panel'], PDO::PARAM_STR);
//         $stmt->execute();
//         $product = ['inline_keyboard' => []];
//         while ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
//                 $product['inline_keyboard'][] = [
//                     ['text' => $result['name_product'], 'callback_data' => "prodcutservice_{$result['code_product']}"]
//                 ];
//         }
//         $product['inline_keyboard'][] = [
//             ['text' => "🏠 بازگشت به منوی اصلی", 'callback_data' => "backuser"]
//         ];

//         $json_list_product_list = json_encode($product);
//         $textproduct = "🛍 برای خرید اشتراک سرویس مدنظر خود را انتخاب کنید
// لوکیشن سرویس  :{$location['name_panel']} ";
//         sendmessage($from_id, $textproduct, $json_list_product_list, 'HTML');
//         update("user", "Processing_value", $location['name_panel'], "id", $from_id);
    
    $stmtPanelCount = $pdo->prepare("SELECT COUNT(*) FROM marzban_panel WHERE (status IS NULL OR status = 1) AND (sell_enabled IS NULL OR sell_enabled = '1')");
    $stmtPanelCount->execute();
    $panelCount = $stmtPanelCount->fetchColumn();
    if ($panelCount == 0) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['nullpanel'], null, 'HTML');
        return;
    }
    $nullproduct = select("product", "*", null, null, "count");
    if ($nullproduct == 0) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['nullpProduct'], null, 'HTML');
        return;
    }
    // کاربری که از قبل سرویس دارد: اول می‌پرسیم همان را تمدید کند یا سرویس جدید بخرد
    $stmtOwned = $pdo->prepare("SELECT invoice.username FROM invoice INNER JOIN marzban_panel ON marzban_panel.name_panel = invoice.Service_location WHERE invoice.id_user = ? AND invoice.status IN ('active', 'limited') AND marzban_panel.status = 1 ORDER BY invoice.username ASC LIMIT 6");
    $stmtOwned->execute([$from_id]);
    $ownedServices = $stmtOwned->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($ownedServices)) {
        $ownedKeyboard = ['inline_keyboard' => []];
        foreach (array_slice($ownedServices, 0, 5) as $ownedUsername) {
            $ownedKeyboard['inline_keyboard'][] = [['text' => "🔄 تمدید سرویس " . $ownedUsername, 'callback_data' => "extend_" . $ownedUsername]];
        }
        if (count($ownedServices) > 5) {
            $ownedKeyboard['inline_keyboard'][] = [['text' => "📋 همه‌ی سرویس‌های من", 'callback_data' => "backorder"]];
        }
        $ownedKeyboard['inline_keyboard'][] = [['text' => "🛒 خرید سرویس جدید", 'callback_data' => "sellnew"]];
        $ownedText = count($ownedServices) === 1
            ? "🔔 شما از قبل سرویس <code>" . htmlspecialchars($ownedServices[0], ENT_QUOTES, 'UTF-8') . "</code> را دارید.\n\nمی‌خواهید همین سرویس را تمدید کنید یا یک سرویس جدید بخرید؟"
            : "🔔 شما از قبل سرویس فعال دارید.\n\nمی‌خواهید یکی از سرویس‌هایتان را تمدید کنید یا یک سرویس جدید بخرید؟";
        sendmessage($from_id, $ownedText, json_encode($ownedKeyboard), 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['users']['Service']['Location'], $list_marzban_panel_user, 'HTML');
} elseif ($datain == "sellnew") {
    Editmessagetext($from_id, $message_id, $textbotlang['users']['Service']['Location'], $list_marzban_panel_user);
} elseif (preg_match('/^location_(.*)/', $datain, $dataget)) {
    $location = $dataget[1];
    $panellist = select("marzban_panel", "*", "name_panel", $location, "select");
      if (!$panellist || (int)($panellist['status'] ?? 1) !== 1) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['nullpanel'], null, 'HTML');
        return;
    }
    if (($panellist['sell_enabled'] ?? '1') !== '1') {
        sendmessage($from_id, "❌ این پنل فعلاً برای خرید اشتراک جدید در دسترس نیست.", $keyboard, 'HTML');
        return;
    }
    $nullproduct = select("product", "*", null, null, "count");
    if ($nullproduct == 0) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['nullpProduct'], null, 'HTML');
        return;
    }
    update("user", "Processing_value", $location, "id", $from_id);
    // اگر برای این سرور محصول با مدت‌های مختلف هست، اول مدت اشتراک پرسیده می‌شود
    $durations = sellDurationsForLocation($location);
    if (count($durations) > 1) {
        Editmessagetext($from_id, $message_id, $textbotlang['users']['sell']['duration-select'], sellDurationKeyboard($durations));
        return;
    }
    Editmessagetext($from_id, $message_id, $textbotlang['users']['sell']['Service-select'], sellProductKeyboard($location, $panellist, null));
} elseif (preg_match('/^sellduration_(\d+)$/', $datain, $dataget)) {
    $location = (string)$user['Processing_value'];
    $panellist = select("marzban_panel", "*", "name_panel", $location, "select");
    if (!$panellist || (int)($panellist['status'] ?? 1) !== 1 || ($panellist['sell_enabled'] ?? '1') !== '1') {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['nullpanel'], null, 'HTML');
        return;
    }
    Editmessagetext($from_id, $message_id, $textbotlang['users']['sell']['Service-select'], sellProductKeyboard($location, $panellist, (int)$dataget[1]));
} elseif (preg_match('/^prodcutservices_(.*)/', $datain, $dataget)) {
    $prodcut = $dataget[1];
    update("user", "Processing_value_one", $prodcut, "id", $from_id);
    sendmessage($from_id, $textbotlang['users']['selectusername'], $backuser, 'html');
    step('endstepuser', $from_id);
} elseif ($user['step'] == "endstepuser" || preg_match('/prodcutservice_(.*)/', $datain, $dataget)) {
    $prodcut = $dataget[1];
    $panellist = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($panellist['MethodUsername'] == "نام کاربری دلخواه") {
        if (!preg_match('~(?!_)^[a-z][a-z\d_]{2,32}(?<!_)$~i', $text)) {
            sendmessage($from_id, $textbotlang['users']['invalidusername'], $backuser, 'HTML');
            return;
        }
        $loc = $user['Processing_value_one'];
    } else {
        deletemessage($from_id, $message_id);
        $loc = $prodcut;
    }
    update("user", "Processing_value_one", $loc, "id", $from_id);
    $stmt = $pdo->prepare("SELECT * FROM product WHERE code_product = :code_product AND (location = :loc1 OR location = '/all') LIMIT 1");
    $stmt->bindValue(':code_product', $loc);
    $stmt->bindValue(':loc1', $user['Processing_value']);
    $stmt->execute();
    $info_product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$info_product) {
        // محصول حذف شده یا دکمه مربوط به پیام قدیمی است
        sendmessage($from_id, $textbotlang['users']['sell']['product_unavailable'], $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    $randomString = bin2hex(random_bytes(2));
    $panellist = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $username_ac = generateUsername($from_id, $panellist['MethodUsername'], $username, $randomString, $text);
    update("user", "Processing_value_tow", $username_ac, "id", $from_id);
    //////
    if($user['trusteduser'] > 0) {
    $info_product[$x] = number_format($info_product['price_product'], 0);
    }
    /////
    else{
    $info_product[$x] = number_format($info_product[$x], 0);
    }
    $user['Balance'] = number_format($user['Balance']);
        //////
    if($user['trusteduser'] > 0) {
    $textin = "
             📇 پیش فاکتور شما:
👤 نام کاربری: <code>$username_ac</code>
🔐 نام سرویس: {$info_product['name_product']}
📆 مدت اعتبار: {$info_product['Service_time']} روز
💶 قیمت: {$info_product['price_product']}  تومان
👥 حجم اکانت: {$info_product['Volume_constraint']} گیگ
💵 موجودی کیف پول شما : {$user['Balance']}
    
💰 سفارش شما آماده پرداخت است.  ";
    }
    /////
    else{
    $textin = "
             📇 پیش فاکتور شما:
👤 نام کاربری: <code>$username_ac</code>
🔐 نام سرویس: {$info_product['name_product']}
📆 مدت اعتبار: {$info_product['Service_time']} روز
💶 قیمت: {$info_product[$x]}  تومان
👥 حجم اکانت: {$info_product['Volume_constraint']} گیگ
💵 موجودی کیف پول شما : {$user['Balance']}
    
💰 سفارش شما آماده پرداخت است.  ";
}
if($user['trusteduser'] > 0) {
    sendmessage($from_id, $textin, $payment2, 'HTML'); }
    else {
        sendmessage($from_id, $textin, $payment, 'HTML'); 
    }
    step('payment', $from_id);
} elseif ($user['step'] == "payment" && in_array($datain, ["confirmandgetservice", "confirmandgetserviceDiscount", "confirmandgetservice3"], true)) {
    $partsdic = explode("_", $user['Processing_value_four']);
    $stmt = $pdo->prepare("SELECT * FROM product WHERE code_product = :code AND (location = :loc1 OR location = '/all') LIMIT 1");
    $stmt->bindValue(':code', $user['Processing_value_one']);
    $stmt->bindValue(':loc1', $user['Processing_value']);
    $stmt->execute();
    $info_product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (empty ($info_product[$x]) || empty ($info_product[$x]))
        return;
    if ($datain == "confirmandgetserviceDiscount") {
        $priceproduct = $partsdic[1];
    } else {
        if($user['trusteduser'] > 0) {        $priceproduct = $info_product['price_product'];}
        else {        $priceproduct = $info_product[$x];}
    }
    $priceproduct = (int)$priceproduct;
    $discountCodeUsed = ($datain == "confirmandgetserviceDiscount") ? (string)($partsdic[0] ?? '') : null;
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if (!$marzban_list_get) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['nullpanel'], null, 'HTML');
        return;
    }
    if ($priceproduct > (int)$user['Balance']) {
        reservationCreateAndNotify($user, 'buy', $priceproduct, [
            'location' => $user['Processing_value'],
            'code_product' => $user['Processing_value_one'],
            'username_ac' => $user['Processing_value_tow'],
            'discount_code' => $discountCodeUsed,
        ]);
        return;
    }
    step('home', $from_id);
    if (!reservationChargeBalance((string)$from_id, $priceproduct)) {
        return;
    }
    Editmessagetext($from_id, $message_id, "⏳ سرویس شما در حال ساخت است، لطفاً چند لحظه صبر کنید...", null);
    reservationClearPending((string)$from_id, 'buy');
    performServicePurchase($user, $marzban_list_get, $info_product, (string)$user['Processing_value_tow'], $priceproduct, $discountCodeUsed, (int)$message_id);
} elseif ($datain == "aptdc") {
    sendmessage($from_id, $textbotlang['users']['Discount']['getcodesell'], $backuser, 'HTML');
    step('getcodesellDiscount', $from_id);
    deletemessage($from_id, $message_id);
} elseif ($user['step'] == "getcodesellDiscount") {
    if (!in_array($text, $SellDiscount)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['notcode'], $backuser, 'HTML');
        return;
    }
    $SellDiscountlimit = select("DiscountSell", "*", "codeDiscount", $text, "select");
    if ($SellDiscountlimit == false) {
        sendmessage($from_id, $textbotlang['Admin']['Discount']['invalidcodedis'], null, 'HTML');
        return;
    }
    $SellDiscountlimit = select("DiscountSell", "*", "codeDiscount", $text, "select");
    if ($SellDiscountlimit['limitDiscount'] == $SellDiscountlimit['usedDiscount']) {
        sendmessage($from_id, $textbotlang['users']['Discount']['erorrlimit'], null, 'HTML');
        return;
    }
    if ($SellDiscountlimit['usefirst'] == "1") {
        $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :id_user");
        $stmt->bindParam(':id_user', $from_id);
        $stmt->execute();
        $countinvoice = $stmt->rowCount();
        if ($countinvoice != 0) {
            sendmessage($from_id, $textbotlang['users']['Discount']['firstdiscount'], null, 'HTML');
            return;
        }

    }
    if ($SellDiscountlimit['usefirst'] == "3") {
        $stmt = $pdo->prepare("SELECT 1 FROM invoice WHERE id_user = :id_user LIMIT 1");
        $stmt->bindParam(':id_user', $from_id);
        $stmt->execute();
        $hasPurchase = $stmt->fetchColumn();
        $stmt = $pdo->prepare("SELECT 1 FROM invoice WHERE id_user = :id_user AND status IN ('active', 'limited') LIMIT 1");
        $stmt->bindParam(':id_user', $from_id);
        $stmt->execute();
        $hasLiveSubscription = $stmt->fetchColumn();
        if (!$hasPurchase || $hasLiveSubscription) {
            sendmessage($from_id, $textbotlang['users']['Discount']['nopurchasediscount'], null, 'HTML');
            return;
        }
    }
    sendmessage($from_id, $textbotlang['users']['Discount']['correctcode'], $keyboard, 'HTML');
    step('payment', $from_id);
    $stmt = $pdo->prepare("SELECT * FROM product WHERE code_product = :code AND (location = :loc1 OR location = '/all') LIMIT 1");
    $stmt->bindValue(':code', $user['Processing_value_one']);
    $stmt->bindValue(':loc1', $user['Processing_value']);
    $stmt->execute();
    $info_product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$info_product) {
        sendmessage($from_id, $textbotlang['users']['sell']['product_unavailable'], $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    $result = ($SellDiscountlimit['price'] / 100) * (float)$info_product[$x];

    $info_product[$x] = $info_product[$x] - $result;
    $info_product[$x] = round($info_product[$x]);
    if ($info_product[$x] < 0)
        $info_product[$x] = 0;
    $textin = "
             📇 پیش فاکتور شما:
👤 نام کاربری: <code>{$user['Processing_value_tow']}</code>
🔐 نام سرویس: {$info_product['name_product']}
📆 مدت اعتبار: {$info_product['Service_time']} روز
💶 قیمت: {$info_product[$x]}  تومان
👥 حجم اکانت: {$info_product['Volume_constraint']} گیگ
💵 موجودی کیف پول شما : {$user['Balance']}
              
💰 سفارش شما آماده پرداخت است.  ";
    $paymentDiscount = json_encode([
        'inline_keyboard' => [
            [['text' => "💰 پرداخت و دریافت سرویس", 'callback_data' => "confirmandgetserviceDiscount"]],
            [['text' => "🏠 بازگشت به منوی اصلی", 'callback_data' => "backuser"]]
        ]
    ]);
    $parametrsendvalue = $text . "_" . $info_product[$x];
    update("user", "Processing_value_four", $parametrsendvalue, "id", $from_id);
    sendmessage($from_id, $textin, $paymentDiscount, 'HTML');
} 



// دکمه‌ی «لغو تمدید در صف» حذف شده؛ تمدید هیچ‌وقت لغو نمی‌شود. دکمه‌های قدیمی داخل چت فقط پیام می‌دهند.
if (preg_match('/^cancel_deferred_\d+$/', $datain)) {
    telegram('answerCallbackQuery', [
        'callback_query_id' => $callback_query_id,
        'text' => 'تمدید ثبت‌شده قابل لغو نیست و به‌صورت خودکار اعمال می‌شود.',
        'show_alert' => true,
    ]);
    return;
}
#-------------------[ text_Add_Balance ]---------------------#
// شارژ از پیام «موجودی کافی نیست»: اگر کسری موجودی از حداقل شارژ کمتر نیست، همان کسری بدون پرسیدن مبلغ شارژ می‌شود
if ($datain == "confirm_wallet_charge_order") {
    try {
        $pendingOrder = reservationPendingForUser((string)$from_id);
    } catch (Throwable $e) {
        $pendingOrder = null;
    }
    $shortfall = $pendingOrder ? (int)$pendingOrder['price'] - (int)$user['Balance'] : 0;
    if ($shortfall >= walletChargeMinimum($user) && $shortfall <= 3000000) {
        update("user", "Processing_value", $shortfall, "id", $from_id);
        sendmessage($from_id, $textbotlang['users']['Balance']['selectPatment'], $step_payment, 'HTML');
        step('get_step_payment', $from_id);
        return;
    }
    $datain = "confirm_wallet_charge";
}
if ($datain == "confirm_wallet_charge") {
    $mehrab = number_format($user['Balance']);
    $minimumChargeFormatted = number_format(walletChargeMinimum($user));
    $priceinput = "💵 موجودی کیف پول شما : {$mehrab} تومان

💸 چه مبلغی می‌خواهید شارژ کنید؟
✅ حداقل مبلغ {$minimumChargeFormatted} تومان می‌باشد";
    sendmessage($from_id, $priceinput, $backuser, 'HTML');
    step('getprice', $from_id);
}

if ($datain == "wallet_custom_amount") {
    $mehrab = number_format($user['Balance']);
    $confirmKeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => '✅ متوجه شدم، ادامه می‌دهم', 'callback_data' => 'confirm_wallet_charge'],
            ],
            [
                ['text' => '🏠 بازگشت به منوی اصلی', 'callback_data' => 'backuser'],
            ]
        ]
    ]);
    $minimumChargeFormatted = number_format(walletChargeMinimum($user));
    $priceinput = "💵 موجودی کیف پول شما : {$mehrab} تومان

⚠️ <b>توجه:</b>
به دلیل محدودیت بانکی، امکان شارژ کیف پول به مبلغ کمتر از <b>{$minimumChargeFormatted} تومان</b> وجود ندارد.

برای ادامه روی دکمه زیر کلیک کنید:";
    sendmessage($from_id, $priceinput, $confirmKeyboard, 'HTML');
    return;
}

if (preg_match('/^wallet_amount_(\d+)$/', $datain, $walletAmountMatch)) {
    $walletAmount = (int) $walletAmountMatch[1];
    $minimumCharge = walletChargeMinimum($user);
    if ($walletAmount > 3000000 || $walletAmount < $minimumCharge) {
        $minimumChargeFormatted = number_format($minimumCharge);
        sendmessage($from_id, "❌ مبلغ نامعتبر است.\n\nحداقل مبلغ شارژ {$minimumChargeFormatted} تومان و حداکثر 3,000,000 تومان می‌باشد.", null, 'HTML');
        return;
    }
    update("user", "Processing_value", $walletAmount, "id", $from_id);
    sendmessage($from_id, $textbotlang['users']['Balance']['selectPatment'], $step_payment, 'HTML');
    step('get_step_payment', $from_id);
    return;
}

if ($text == $datatextbot['text_Add_Balance']) {
    if ($setting['get_number'] == "✅ تایید شماره موبایل روشن است" && $user['step'] != "get_number" && $user['number'] == "none") {
        sendmessage($from_id, $textbotlang['users']['number']['Confirming'], $request_contact, 'HTML');
        step('get_number', $from_id);
    }
    if ($user['number'] == "none" && $setting['get_number'] == "✅ تایید شماره موبایل روشن است")
        return;
    $mehrab = number_format($user['Balance']);
    $walletAmountKeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => '150,000 تومان', 'callback_data' => 'wallet_amount_150000'],
                ['text' => '200,000 تومان', 'callback_data' => 'wallet_amount_200000'],
            ],
            [
                ['text' => '250,000 تومان', 'callback_data' => 'wallet_amount_250000'],
                ['text' => '300,000 تومان', 'callback_data' => 'wallet_amount_300000'],
            ],
            [
                ['text' => '400,000 تومان', 'callback_data' => 'wallet_amount_400000'],
                ['text' => '500,000 تومان', 'callback_data' => 'wallet_amount_500000'],
            ],
            [
                ['text' => '700,000 تومان', 'callback_data' => 'wallet_amount_700000'],
            ],
            [
                ['text' => '1,000,000 تومان', 'callback_data' => 'wallet_amount_1000000'],
            ],
            [
                ['text' => '✏️ مبلغ دلخواه', 'callback_data' => 'wallet_custom_amount'],
            ],
            [
                ['text' => '🏠 بازگشت به منوی اصلی', 'callback_data' => 'backuser'],
            ],
        ]
    ]);
    $priceinput = "💵 موجودی کیف پول شما : {$mehrab} تومان

💸 لطفاً مبلغ شارژ کیف پول خود را از گزینه‌های زیر انتخاب کنید یا مبلغ دلخواه خود را وارد نمایید:";
    sendmessage($from_id, $priceinput, $walletAmountKeyboard, 'HTML');
} elseif ($user['step'] == "getprice") {
   // $text = $datain;
    if (!is_numeric($text))
        return sendmessage($from_id, $textbotlang['users']['Balance']['errorprice'], null, 'HTML');
    $minimumCharge = walletChargeMinimum($user);
    if ($text > 3000000 or $text < $minimumCharge) {
        $minimumChargeFormatted = number_format($minimumCharge);
        return sendmessage($from_id, "❌ مبلغ نامعتبر است.\n\nحداقل مبلغ شارژ {$minimumChargeFormatted} تومان و حداکثر 3,000,000 تومان می‌باشد.", null, 'HTML');
    }
    update("user", "Processing_value", $text, "id", $from_id);
    sendmessage($from_id, $textbotlang['users']['Balance']['selectPatment'], $step_payment, 'HTML');
    step('get_step_payment', $from_id);
} elseif ($user['step'] == "get_step_payment") {
    // مبلغ شارژ از بین رفته (مثلاً کاربر در این فاصله سراغ تمدید یا خرید دیگری رفته)
    if (!ctype_digit((string)$user['Processing_value']) || (int)$user['Processing_value'] <= 0) {
        sendmessage($from_id, $textbotlang['users']['Balance']['amount_expired'], $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    // فقط زدن یکی از دکمه‌های روش پرداخت فاکتور می‌سازد؛ هر پیام یا دکمه دیگری از این مرحله خارج می‌شود
    $paymentMethodButtons = ["cart_to_offline", "zarinpal", "aqayepardakht", "nowpayments", "iranpay", "perfectmoney"];
    if (!in_array($datain, $paymentMethodButtons, true)) {
        step('home', $from_id);
        return;
    }
    if($user['trusteduser'] == 99) {
        $datain = "aqayepardakht";
    } elseif($user['trusteduser'] > 0) {
        $datain = "cart_to_offline";
    }
    // برای درگاه‌ها یک فاکتور کافی است؛ زدن دوباره دکمه قدیمی فاکتور جدید نمی‌سازد
    if (in_array($datain, ["zarinpal", "aqayepardakht", "nowpayments", "iranpay"], true)) {
        step('home', $from_id);
    }
    if ($datain == "cart_to_offline") {
        // تا رسید قبلی بررسی نشده، واریزی جدید ممکن نیست
        $pendingReceipts = pendingCartReceipts((string)$from_id);
        if ($pendingReceipts !== []) {
            sendmessage($from_id, pendingCartReceiptMessage($pendingReceipts[0]), $keyboard, 'HTML');
            step('home', $from_id);
            return;
        }
        $PaySetting = select("PaySetting", "ValuePay", "NamePay", "CartDescription", "select")['ValuePay'];
        $Processing_value = number_format($user['Processing_value']);
        $cardSettings = trustedCardSettings((int)$user['trusteduser']);
        $cardDescription = $cardSettings['description'];
        $cardName = $cardSettings['name'];
        $textcart = "برای افزایش موجودی به صورت دستی، مبلغ $Processing_value  تومان  را به شماره‌ی حساب زیر واریز کنید 👇🏻
    
    ==================== 
    🔰 `$cardDescription` - $cardName
    ====================
    
🌅 عکس رسید خود را در این مرحله ارسال نمایید. 
    
⚠️ حداقل واریز مبلغ 150 هزارتومان است.
⚠️ مسئولیت واریز اشتباهی با شماست.";
        $paymentMessage = sendmessage($from_id, $textcart, $backuser, 'Markdown');
        $paymentMessageId = $paymentMessage->result->message_id ?? null;
        if ($paymentMessageId !== null) {
            $dateacc = date('Y/m/d H:i:s');
            $paymentMessageStatus = "active";
            $stmt = $pdo->prepare("INSERT INTO Payment_message (id_user, message_id, time, status) VALUES (?, ?, ?, ?)");
            $stmt->bindParam(1, $from_id);
            $stmt->bindParam(2, $paymentMessageId);
            $stmt->bindParam(3, $dateacc);
            $stmt->bindParam(4, $paymentMessageStatus);
            $stmt->execute();
        }
        step('cart_to_cart_user', $from_id);
    }
    if ($datain == "zarinpal") {
        if ($user['Processing_value'] < 5000) {
            sendmessage($from_id, $textbotlang['users']['Balance']['zarinpal'], null, 'HTML');
            return;
        }
        sendmessage($from_id, $textbotlang['users']['Balance']['linkpayments'], $keyboard, 'HTML');
        $dateacc = date('Y/m/d h:i:s');
        $randomString = bin2hex(random_bytes(5));
        insertPaymentReport($from_id, $randomString, $dateacc, $user['Processing_value'], "Unpaid", "zarinpal");
        $paymentkeyboard = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => $textbotlang['users']['Balance']['payments'], 'url' => "https://t.me/TronadoRobot?start=tw_" . $tronado_wallet . "_" . $usdprice . "_niminet"],
                ] 
            ]
        ]);
        $user['Processing_value'] = number_format($user['Processing_value'], 0);
        $textnowpayments = "
✅ فاکتور پرداخت ایجاد شد.
        
🔢 شماره فاکتور : $randomString
💰 مبلغ فاکتور : {$user['Processing_value']} تومان
    
    جهت پرداخت از دکمه زیر استفاده کنید👇🏻";
        sendmessage($from_id, $textnowpayments, $paymentkeyboard, 'HTML');
    }
     if ($datain == "aqayepardakht") {
        if ($user['Processing_value'] < 5000) {
            sendmessage($from_id, $textbotlang['users']['Balance']['zarinpal'], null, 'HTML');
            return;
        } 
        sendmessage($from_id, $textbotlang['users']['Balance']['linkpayments'], $keyboard, 'HTML');
        $dateacc = date('Y/m/d h:i:s');
        $newprice = $user['Processing_value'];
        insertPaymentReport($from_id, $randomStringasli, $dateacc, $user['Processing_value'], "Unpaid", "aqayepardakht");
        $ch2 = curl_init('https://bot.tronado.cloud/Tron/GetPriceToToman');
        curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch2, CURLOPT_POST, true);
        $response2 = curl_exec($ch2);
        if (curl_errno($ch2)) {
            echo 'Error:' . curl_error($ch2);
        }
        curl_close($ch2);
        
        // Decode the JSON response
        $responseArray2 = json_decode($response2, true);
        
        // Check if the key 'TronPriceToman' exists
        if (isset($responseArray2['TronPriceToman'])) {
            $toman = $responseArray2['TronPriceToman'];
        } else {
            die("Error: 'TronPriceToman' key not found in response");
        }
        $tomanAmount = $newprice / $toman;
        $roundedValue = round((float)$tomanAmount, 6);
          $data = [
            "PaymentID" => $randomStringasli,
            "WalletAddress" => $tronado_wallet,
            "TronAmount" => $roundedValue,
            "CallbackUrl" => "https://iranify.xyz/bot/payment/tornado.php"
        ];

        $jsonData = json_encode($data);
        $ch = curl_init('https://bot.tronado.cloud/api/v3/GetOrderToken?wageFromBusinessPercentage=100');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'x-api-key: ' . $tronado_api_key,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
    
        $response = curl_exec($ch);
           if (curl_errno($ch)) {
        error_log('Curl error (GetOrderToken): ' . curl_error($ch));
        curl_close($ch);
        return;
    }
        curl_close($ch);
        
        $responseArray = json_decode($response, true);
        $paymentUrl = $responseArray['Data']['FullPaymentUrl'];
        // Gateway's own toman figure (v3). Display this so the bot's amount matches the Tronado page.
        $estimatedToman = $responseArray['Data']['EstimatedTomanAmount'] ?? null;
                $paymentUrl2 = 'https://t.me/oboradmin?text=%D8%B3%D9%84%D8%A7%D9%85%20%D8%B6%D9%85%D9%86%20%D8%A2%DA%AF%D8%A7%D9%87%DB%8C%20%D8%A7%D8%B2%20%D9%88%D8%AC%D9%88%D8%AF%20%D8%A7%D9%81%D8%B2%D8%A7%DB%8C%D8%B4%20%D8%A7%D8%B9%D8%AA%D8%A8%D8%A7%D8%B1%20%D8%AE%D9%88%D8%AF%DA%A9%D8%A7%D8%B1%D8%8C%20%D8%B1%D9%88%D8%B4%20%D8%A7%D9%81%D8%B2%D8%A7%DB%8C%D8%B4%20%D8%A7%D8%B9%D8%AA%D8%A8%D8%A7%D8%B1%20%D8%A8%D8%A7%20%D8%AA%D8%A7%D8%AE%DB%8C%D8%B1%20%D9%88%20%D8%A8%D8%A7%20%DA%A9%D9%85%DA%A9%20%D9%BE%D8%B4%D8%AA%DB%8C%D8%A8%D8%A7%D9%86%DB%8C%20%D8%B1%D9%88%20%D8%AF%D8%B1%20%D8%B1%D8%A8%D8%A7%D8%AA%20%D9%86%DB%8C%D9%85%20%D9%86%D8%AA%20%D8%A7%D9%86%D8%AA%D8%AE%D8%A7%D8%A8%20%DA%A9%D8%B1%D8%AF%D9%87%20%D8%A7%D9%85%20%D9%84%D8%B7%D9%81%D8%A7%20%D8%AF%D8%B1%20%D8%A7%D9%88%D9%84%DB%8C%D9%86%20%D9%81%D8%B1%D8%B5%D8%AA%20%D8%B1%D8%A7%D9%87%D9%86%D9%85%D8%A7%DB%8C%DB%8C%20%DA%A9%D9%86%DB%8C%D8%AF';
        if($newprice >= 75000){
            $paymentkeyboard = json_encode([
                'inline_keyboard' => [
                    [
                        ['text' => $textbotlang['users']['Balance']['payments2'], 'url' => $paymentUrl]
                    ],
                    // [
                    //     ['text' => $textbotlang['users']['Balance']['payments3'], 'url' => $paymentUrl2]
                    // ],
                    [
                        ['text' => $textbotlang['users']['Balance']['Confirmpaying'], 'callback_data' => "kossher"]
                    ]
                ]
            ]);
        }else {
        $paymentkeyboard = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => $textbotlang['users']['Balance']['payments'], 'url' => $paymentUrl]
                ],
                [
                    ['text' => $textbotlang['users']['Balance']['Confirmpaying'], 'callback_data' => "kossher"]
                ]
            ]
        ]); }
        // Prefer the gateway's EstimatedTomanAmount so the displayed figure equals what's charged.
        $displayToman = ($estimatedToman !== null && (float)$estimatedToman > 0)
            ? number_format((float)$estimatedToman, 0)
            : number_format($user['Processing_value'], 0);

        $textnowpayments = "
✅ فاکتور پرداخت ایجاد شد.

🔢 شماره فاکتور : $randomStringasli
💰 مبلغ فاکتور : {$displayToman} تومان
⚠️ حداقل واریز مبلغ 150 هزارتومان است.
⚜️ آموزش ویدیویی پرداخت: https://t.me/nimnet2/445
    
    جهت پرداخت از دکمه زیر استفاده کنید👇🏻";
        sendmessage($from_id, $textnowpayments, $paymentkeyboard, 'HTML');
    }

    if ($datain == "nowpayments") {
        $price_rate = tronratee();
        $USD = $price_rate['result']['USD'];
        $usdprice = round($user['Processing_value'] / $USD, 2);
        if ($usdprice < 1) {
            sendmessage($from_id, $textbotlang['users']['Balance']['nowpayments'], null, 'HTML');
            return;
        }
        sendmessage($from_id, $textbotlang['users']['Balance']['linkpayments'], $keyboard, 'HTML');
        $dateacc = date('Y/m/d h:i:s');
        $randomString = bin2hex(random_bytes(5));
        insertPaymentReport($from_id, $randomString, $dateacc, $user['Processing_value'], "Unpaid", "Nowpayments");
        $paymentkeyboard = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => $textbotlang['users']['Balance']['payments'], 'url' => "https://" . "t.me/Coin2CoinOfficialBot?start=trx-UQA82YPT9krNK9hpUtWjEVboV7GqpuriuM-avlflvUVJ823H-" . "{$user['Processing_value']}" . "-irt"],
                ]
            ]
        ]);
        $Processing_value = number_format($user['Processing_value'], 0);
        $USD = number_format($USD, 0);
        $textnowpayments = "
            ✅ فاکتور پرداخت ارزی NOWPayments ایجاد شد.
        
🔢 شماره فاکتور : $randomString
💰 مبلغ فاکتور : $Processing_value تومان
        
📊 قیمت دلار روز : $USD تومان
💵 نهایی:$usdprice دلار 
        
        
🌟 امکان پرداخت با ارز های مختلف وجود دارد
        
جهت پرداخت از دکمه زیر استفاده کنید👇🏻";
        sendmessage($from_id, $textnowpayments, $paymentkeyboard, 'HTML');
    }
    if ($datain == "iranpay") {
        $price_rate = tronratee();
        $trx = $price_rate['result']['TRX'];
        $usd = $price_rate['result']['USD'];
        $trxprice = round($user['Processing_value'] / $trx, 2);
        $usdprice = round($user['Processing_value'] / $usd, 2);
        if ($trxprice <= 1) {
            sendmessage($from_id, $textbotlang['users']['Balance']['changeto'], null, 'HTML');
            return;
        }
        sendmessage($from_id, $textbotlang['users']['Balance']['linkpayments'], $keyboard, 'HTML');
        $dateacc = date('Y/m/d h:i:s');
        $randomString = bin2hex(random_bytes(5));
        insertPaymentReport($from_id, $randomString, $dateacc, $user['Processing_value'], "Unpaid", "Currency Rial gateway");
        $order_description = "weswap_" . $randomString . "_" . $trxprice;
        $pay = nowPayments('payment', $usdprice, $randomString, $order_description);
        if (!isset ($pay->pay_address)) {
            $text_error = $pay->message;
            sendmessage($from_id, $textbotlang['users']['Balance']['errorLinkPayment'], $keyboard, 'HTML');
            step('home', $from_id);
            foreach ($admin_ids as $admin) {
                $ErrorsLinkPayment = "
⭕️ یک کاربر قصد پرداخت داشت که ساخت لینک پرداخت  با خطا مواجه شده و به کاربر لینک داده نشد
✍️ دلیل خطا : $text_error
        
آیدی کاربر : $from_id
نام کاربری کاربر : @$username";
                sendmessage($admin, $ErrorsLinkPayment, $keyboard, 'HTML');
            }
            return;
        }
        $pay_address = $pay->pay_address;
        $payment_id = $pay->payment_id;
        $paymentkeyboard = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => $textbotlang['users']['Balance']['payments'], 'url' => "https://changeto.technology/quick/?amount=$trxprice&currency=TRX&address=$pay_address"]
                ],
                [
                    ['text' => $textbotlang['users']['Balance']['Confirmpaying'], 'callback_data' => "Confirmpay_user_{$payment_id}_{$randomString}"]
                ]
            ]
        ]);
        $pricetoman = number_format($user['Processing_value'], 0);
        $textnowpayments = "✅ تراکنش شما ایجاد شد
    
🛒 کد پیگیری:  <code>$randomString</code> 
🌐 شبکه: TRX
💳 آدرس ولت: <code>$pay_address</code>
💲 مبلغ تراکنش به ترون : <code>$trxprice</code>
💲 مبلغ تراکنش به تومان  : <code>$pricetoman</code>
💲 نرخ ترون   : <code>$trx</code>
    
    
    
📌 مبلغ $pricetoman  تومان بعد از تایید پرداخت توسط شبکه بلاکچین به کیف پول شما اضافه میشود
    
💢 لطفا به این نکات قبل از پرداخت توجه کنید 👇
    
🔸 در صورت اشتباه وارد کردن آدرس کیف پول، تراکنش تایید نمیشود و بازگشت وجه امکان پذیر نیست
🔹 مبلغ ارسالی نباید کمتر و یا بیشتر از مبلغ اعلام شده باشد.
🔸 کارمزد تراکنش باید از سمت کاربر پرداخت شود و باید دقیقا مبلغی که اعلام شده ارسال شود.
🔹 در صورت واریز بیش از مقدار گفته شده، امکان اضافه کردن تفاوت وجه وجود ندارد.
🔸 هر کیف پول فقط برای یک تراکنش قابل استفاده است و درصورت ارسال مجدد ارز امکان برگشت وجه نیست.
🔹 هر تراکنش بین 10 دقیقه الی  15 دقیقه  معتبر است .
    
✅ در صورت مشکل میتوانید با پشتیبانی در ارتباط باشید";
        sendmessage($from_id, $textnowpayments, $paymentkeyboard, 'HTML');
    }
    if ($datain == "perfectmoney") {
        deletemessage($from_id, $message_id);
        sendmessage($from_id, $textbotlang['users']['perfectmoney']['getvcode'], $backuser, 'HTML');
        step('getvcodeuser', $from_id);
    }

}
if ($user['step'] == "getvcodeuser") {
    update("user", "Processing_value", $text, "id", $from_id);
    step('getvnumbervuser', $from_id);
    sendmessage($from_id, $textbotlang['users']['perfectmoney']['getvnumber'], $backuser, 'HTML');
} elseif ($user['step'] == "getvnumbervuser") {
    step('home', $from_id);
    $Voucher = ActiveVoucher($user['Processing_value'], $text);
    $lines = explode("\n", $Voucher);
    foreach ($lines as $line) {
        if (strpos($line, "Error:") !== false) {
            $errorMessage = trim(str_replace("Error:", "", $line));
            break;
        }
    }
    if ($errorMessage == "Invalid ev_number or ev_code") {
        sendmessage($from_id, $textbotlang['users']['perfectmoney']['invalidvcodeorev'], $keyboard, 'HTML');
        return;
    }
    if ($errorMessage == "Invalid ev_number") {
        sendmessage($from_id, $textbotlang['users']['perfectmoney']['invalid_ev_number'], $keyboard, 'HTML');
        return;
    }
    if ($errorMessage == "Invalid ev_code") {
        sendmessage($from_id, $textbotlang['users']['perfectmoney']['invalidvcode'], $keyboard, 'HTML');
        return;
    }
    if (isset ($errorMessage)) {
        sendmessage($from_id, $textbotlang['users']['perfectmoney']['errors'], null, 'HTML');
        foreach ($admin_ids as $id_admin) {
            $texterrors = "";
            sendmessage($id_admin, "❌ یک کاربر قصد افزایش موجودی با ووچر را داشته اما با خطا مواجه شده است 
    
دلیل خطا : $errorMessage", null, 'HTML');
        }
        return;
    }
    $Balance_id = select("user", "*", "id", $from_id, "select");
    $startTag = "<td>VOUCHER_AMOUNT</td><td>";
    $endTag = "</td>";
    $startPos = strpos($Voucher, $startTag) + strlen($startTag);
    $endPos = strpos($Voucher, $endTag, $startPos);
    $voucherAmount = substr($Voucher, $startPos, $endPos - $startPos);
    $USD = $voucherAmount * json_decode(file_get_contents('https://api.tetherland.com/currencies'), true)['data']['currencies']['USDT']['price'];
    $Balance_confrim = intval($user['Balance']) + intval($USD);
    update("user", "Balance", $Balance_confrim, "id", $from_id);
    $USD = number_format($USD, 0);
    sendmessage($from_id, "💎 با تشکر از پرداخت شما 
    
پرداخت شما با  موفقیت تایید گردید و مبلغ $USD به موجودی شما اضافه گردید.
⚙️ کد پیگیری پرداخت شما :$randomString  ", $keyboard, 'HTML');
    $dateacc = date('Y/m/d h:i:s');
    $randomString = bin2hex(random_bytes(5));
    insertPaymentReport($from_id, $randomString, $dateacc, $USD, "paid", "perfectmoney");
    processPendingReservation($from_id);
}
if (preg_match('/kossher/', $datain, $dataget)) {
    sendmessage($from_id, $textbotlang['users']['Balance']['Send-receipt2'], $keyboard, 'HTML');
}
if (preg_match('/Confirmpay_user_(\w+)_(\w+)/', $datain, $dataget)) {
    $id_payment = $dataget[1];
    $id_order = $dataget[2];
    $Payment_report = select("Payment_report", "*", "id_order", $id_order, "select");
    if ($Payment_report['payment_Status'] == "paid") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['Balance']['Confirmpayadmin'],
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
        return;
    }
    $StatusPayment = StatusPayment($id_payment);
    if ($StatusPayment['payment_status'] == "finished") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['Balance']['finished'],
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
        $Balance_id = select("user", "*", "id", $Payment_report['id_user'], "select");
        $Balance_confrim = intval($Balance_id['Balance']) + intval($Payment_report['price']);
        update("user", "Balance", $Balance_confrim, "id", $Payment_report['id_user']);
        update("Payment_report", "payment_Status", "paid", "id_order", $Payment_report['id_order']);
        sendmessage($from_id, $textbotlang['users']['Balance']['Confirmpay'], null, 'HTML');
        $Payment_report['price'] = number_format($Payment_report['price']);
        $text_report = "💵 پرداخت جدید
            
آیدی عددی کاربر : $from_id
مبلغ تراکنش : {$Payment_report['price']} 
روش پرداخت :  درگاه ارزی ریالی";
if (!empty($setting['Channel_Report'])) {
            sendmessage($setting['Channel_Report'], $text_report, null, 'HTML');
        }
        processPendingReservation($Payment_report['id_user']);
    } elseif ($StatusPayment['payment_status'] == "expired") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['Balance']['expired'],
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
    } elseif ($StatusPayment['payment_status'] == "refunded") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['Balance']['refunded'],
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
    } elseif ($StatusPayment['payment_status'] == "waiting") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['Balance']['waiting'],
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
    } elseif ($StatusPayment['payment_status'] == "sending") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['Balance']['sending'],
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
    } else {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['Balance']['Failed'],
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
    }
} elseif ($user['step'] == "cart_to_cart_user") {
    // مبلغ شارژ از بین رفته (مثلاً کاربر در این فاصله سراغ تمدید یا خرید دیگری رفته)
    if (!ctype_digit((string)$user['Processing_value']) || (int)$user['Processing_value'] <= 0) {
        sendmessage($from_id, $textbotlang['users']['Balance']['amount_expired'], $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    if (!$photo) {
        sendmessage($from_id, $textbotlang['users']['Balance']['Invalid-receipt'], null, 'HTML');
        return;
    }
    $pendingReceipts = pendingCartReceipts((string)$from_id);
    if ($pendingReceipts !== []) {
        sendmessage($from_id, pendingCartReceiptMessage($pendingReceipts[0]), $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    $dateacc = date('Y/m/d H:i:s');
    $randomString = bin2hex(random_bytes(5));
    $payment_Status = "Unpaid";
    $Payment_Method = "cart to cart";
    $cardSettings = trustedCardSettings((int)$user['trusteduser']);
    $trustedCardLevel = (int)$cardSettings['level'];
    $trustedCardOwnerId = (string)$cardSettings['trusted_user_id'];
    insertPaymentReport($from_id, $randomString, $dateacc, $user['Processing_value'], $payment_Status, $Payment_Method);
    sendmessage($from_id, $textbotlang['users']['Balance']['Send-receipt'], $keyboard, 'HTML');
    $Confirm_pay = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['Balance']['Confirmpaying'], 'callback_data' => "Confirm_pay_{$randomString}"],
                ['text' => $textbotlang['users']['Balance']['reject_pay'], 'callback_data' => "reject_pay_{$randomString}"],
            ]
        ]
    ]);
    $Processing_value = number_format($user['Processing_value']);
    $UserKie = $user['trusteduser'];
    $priceValue = (int)$user['Processing_value'];
    $ignoreRecentReceiptRule = (int)($user['allow_auto_receipt_with_recent'] ?? 0) === 1;
    $autoApproveEligible = cartAutoApproveEnabled()
        && $priceValue < 1000000
        && (int)($user['disable_auto_receipt_approval'] ?? 0) !== 1
        && ($ignoreRecentReceiptRule || !userHasRecentCartReceipt((string)$from_id, $randomString));
    // حالت «تا ۲ رسید برای همه»: این رسید و حداکثر یک رسید دیگر در ۲۴ ساعت گذشته، برای همه‌ی کاربران خودکار تایید شود
    if (!$autoApproveEligible && cartAutoApproveAllTwoEnabled()) {
        $autoApproveEligible = $priceValue < 2000000
            && userRecentCartReceiptCount((string)$from_id, $randomString) < 2;
    }
    $textsendrasid = "
                ⭕️ یک پرداخت جدید انجام شده است .
            
👤 شناسه کاربر: $from_id
🛒 کد پیگیری پرداخت: $randomString
⚜️ نام کاربری: @$username
💸 مبلغ پرداختی: $Processing_value تومان
🚨 شناسه مدیریتی: $UserKie    

توضیحات: $caption
✍️ در صورت درست بودن رسید پرداخت را تایید نمایید.";
    // کارت‌های تراستد ۱، ۱۱، ۱۲ و ۱۳: پیام «یک واریز جدید برای کارت تراستد شما» ارسال نشود
    // (بر اساس سطح کارت، تا کاربرانی مثل تراستد ۹۸ که از کارت ۱ استفاده می‌کنند هم شامل شوند)
    $skipTrustedReceiptLevels = [1, 11, 12, 13];
    sendReceiptToTrustedUser(
        in_array($trustedCardLevel, $skipTrustedReceiptLevels, true) ? '' : $trustedCardOwnerId,
        $photoid,
        $randomString,
        (string)$from_id,
        (string)$username,
        $Processing_value,
        $trustedCardLevel,
        (string)$caption
    );
    if ($autoApproveEligible) {
        $approvalResult = approveCartPaymentByOrder($randomString, true);
        if ($approvalResult['ok']) {
            $adminCaption = "
✅ این رسید به‌صورت خودکار تایید شد.

👤 شناسه کاربر: $from_id
🛒 کد پیگیری پرداخت: $randomString
⚜️ نام کاربری: @$username
💸 مبلغ پرداختی: $Processing_value تومان
🚨 شناسه مدیریتی: $UserKie

توضیحات: $caption";
            $adminMessage = telegram('sendphoto', [
                'chat_id' => $receipt_admin_id,
                'photo' => $photoid,
                'reply_markup' => autoApprovedReceiptKeyboard($randomString),
                'caption' => $adminCaption,
                'parse_mode' => "HTML",
            ]);
            sendmessage($from_id, "💎 کاربر گرامی مبلغ {$Processing_value} تومان به کیف پول شما واریز گردید و رسید شما به‌صورت خودکار تایید شد.\n\n🛒 کد پیگیری شما: {$randomString}", mainMenuKeyboard($from_id), 'HTML');
            if (!empty($setting['Channel_Report'])) {
                sendmessage($setting['Channel_Report'], "🤖 یک رسید کارت به کارت به‌صورت خودکار تایید شد.\n\n👤 کاربر: <code>$from_id</code>\n🛒 کد پیگیری: <code>$randomString</code>\n💰 مبلغ: {$Processing_value} تومان", null, 'HTML');
            }
            step('home', $from_id);
            processPendingReservation($from_id);
            return;
        }
    }
    telegram('sendphoto', [
        'chat_id' => $receipt_admin_id,
        'photo' => $photoid,
        'reply_markup' => $Confirm_pay,
        'caption' => $textsendrasid,
        'parse_mode' => "HTML",
    ]);
    sendReceiptApprovalSms();
    step('home', $from_id);
//     $order_id = $randomString;
//     $Payment_report = select("Payment_report", "*", "id_order", $order_id, "select");
//     $Balance_id = select("user", "*", "id", $Payment_report['id_user'], "select");
//     $Balance_confrim = intval($Balance_id['Balance']) + intval($Payment_report['price']);
//     update("user", "Balance", $Balance_confrim, "id", $Payment_report['id_user']);
//     update("Payment_report", "payment_Status", "paid", "id_order", $Payment_report['id_order']);
//     $Payment_report['price'] = number_format($Payment_report['price']);
//     sendmessage($Payment_report['id_user'], "💎 کاربر گرامی مبلغ {$Payment_report['price']} تومان به کیف پول شما واریز گردید با تشکر از پرداخت شما.
            
//             🛒 کد پیگیری شما: {$Payment_report['id_order']}

// 🚨 اکنون لازم است بار دیگر از طریق منوی خرید سرویس اشتراک خود را انتخاب کنید", null, 'HTML');
//     // Update limit_usertest in the database
}


#----------------Discount------------------#
if ($datain == "Discount") {
    sendmessage($from_id, $textbotlang['users']['Discount']['getcode'], $backuser, 'HTML');
    step('get_code_user', $from_id);
} elseif ($user['step'] == "get_code_user") {
    if (!in_array($text, $code_Discount)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['notcode'], null, 'HTML');
        return;
    }

    $stmt = $pdo->prepare("SELECT * FROM Giftcodeconsumed WHERE id_user = :id_user");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $Checkcode = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $Checkcode[] = $row['code'];
    }
    if (in_array($text, $Checkcode)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['onecode'], $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    $stmt = $pdo->prepare("SELECT * FROM Discount WHERE code = :code LIMIT 1");
    $stmt->bindParam(':code', $text, PDO::PARAM_STR);
    $stmt->execute();
    $get_codesql = $stmt->fetch(PDO::FETCH_ASSOC);
    $balance_user = $user['Balance'] + $get_codesql['price'];
    update("user", "Balance", $balance_user, "id", $from_id);
    $stmt = $pdo->prepare("SELECT * FROM Discount WHERE code = :code");
    $stmt->bindParam(':code', $text, PDO::PARAM_STR);
    $stmt->execute();
    $get_codesql = $stmt->fetch(PDO::FETCH_ASSOC);
    step('home', $from_id);
    number_format($get_codesql['price']);
    $text_balance_code = "کد هدیه با موفقیت ثبت شد و به موجودی شما مبلغ {$get_codesql['price']} تومان اضافه گردید. 🥳";
    sendmessage($from_id, $text_balance_code, $keyboard, 'HTML');
    processPendingReservation($from_id);
    $stmt = $pdo->prepare("INSERT INTO Giftcodeconsumed (id_user, code) VALUES (?, ?)");
    $stmt->bindParam(1, $from_id);
    $stmt->bindParam(2, $text, PDO::PARAM_STR);

    $stmt->execute();
}
#----------------[  text_Tariff_list  ]------------------#
if ($text == $datatextbot['text_Tariff_list']) {
    sendmessage($from_id, $datatextbot['text_dec_Tariff_list'], null, 'HTML');
}
if ($datain == "colselist") {
    deletemessage($from_id, $message_id);
    sendmessage($from_id, $textbotlang['users']['back'], $keyboard, 'HTML');
}
if ($text == "👥 زیر مجموعه گیری") {
    $affiliatesvalue = select("affiliates", "*", null, null, "select")['affiliatesstatus'];
    if ($affiliatesvalue == "offaffiliates") {
        sendmessage($from_id, $textbotlang['users']['affiliates']['offaffiliates'], $keyboard, 'HTML');
        return;
    }
    $affiliates = select("affiliates", "*", null, null, "select");
    $textaffiliates = "{$affiliates['description']}\n\n🔗 https://t.me/$usernamebot?start=$from_id";
    telegram('sendphoto', [
        'chat_id' => $from_id,
        'photo' => $affiliates['id_media'],
        'caption' => $textaffiliates,
        'parse_mode' => "HTML",
    ]);
    $affiliatescommission = select("affiliates", "*", null, null, "select");
    if ($affiliatescommission['status_commission'] == "oncommission") {
        $affiliatespercentage = $affiliatescommission['affiliatespercentage'] . " درصد";
    } else {
        $affiliatespercentage = "غیرفعال";
    }
    if ($affiliatescommission['Discount'] == "onDiscountaffiliates") {
        $price_Discount = $affiliatescommission['price_Discount'] . " تومان";
    } else {
        $price_Discount = "غیرفعال";
    }
    $textaffiliates = "🤔 زیرمجموعه گیری به چه صورت است ؟
    
👨🏻‍💻 ما برای شما محیطی فراهم کرده ایم  تا بتوانید بدون پرداخت حتی 1 ریال به ما، بتوانید موجودی کیف پول خودتان را در ربات افزایش دهید و از خدمات ربات استفاده نمایید.
    
👥 شما میتوانید با دعوت دوستان و آشنایان خود به ربات ما از طریق لینک اختصاصی شما! کسب درآمد کنید و حتی با هر خرید زیرمجموعه ها به شما پورسانت داده خواهد شد.

👤 شما می توانید با استفاده از بنر بالا برای خود زیرمجموعه جمع کنید
    
💵 مبلغ هدیه به ازای هر عضویت :  $price_Discount
💴 میزان پورسانت از خرید زیرمجموعه :  $affiliatespercentage";
    sendmessage($from_id, $textaffiliates, $keyboard, 'HTML');
}

#----------------[  admin section  ]------------------#
if (preg_match('/revert_auto_pay_(\w+)/', $datain, $dataget)) {
    $canRevert = (is_array($admin_ids) && in_array($from_id, $admin_ids))
        || (!empty($receipt_admin_id) && (string)$from_id === (string)$receipt_admin_id);
    if (!$canRevert) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => 'شما اجازه بازگشت این رسید را ندارید.',
            'show_alert' => true,
        ]);
        return;
    }

    $order_id = $dataget[1];
    editCallbackMessage($from_id, $message_id, "⏳ در حال بازگشت تایید خودکار رسید...");
    try {
        $revertResult = revertAutoApprovedCartPayment($order_id);
    } catch (Throwable $e) {
        error_log('revert_auto_pay failed: ' . $e->getMessage());
        editCallbackMessage($from_id, $message_id, "❌ خطا در بازگشت این رسید. لطفا دوباره تلاش کنید.");
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => 'خطا در بازگشت رسید',
            'show_alert' => true,
        ]);
        return;
    }

    if (!$revertResult['ok']) {
        $reasonText = 'امکان بازگشت این رسید وجود ندارد.';
        if (($revertResult['reason'] ?? '') === 'already_reverted') {
            $reasonText = 'این رسید قبلاً بازگشت داده شده است.';
        } elseif (($revertResult['reason'] ?? '') === 'invoice_not_found') {
            $reasonText = 'برای این کاربر سفارشی جهت حذف پیدا نشد.';
        }
        editCallbackMessage($from_id, $message_id, "⚠️ {$reasonText}");
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => $reasonText,
            'show_alert' => true,
            'cache_time' => 5,
        ]);
        return;
    }

    $payment = $revertResult['payment'];
    $priceFormatted = number_format((int)$payment['price']);
    if ($revertResult['mode'] === 'balance') {
        $textReverted = "↩️ تایید خودکار این رسید بازگردانده شد.\n\n💰 مبلغ {$priceFormatted} تومان از موجودی کاربر کسر شد.";
        $userNotice = "⚠️ تایید خودکار رسید شما توسط ادمین بازگردانی شد و مبلغ {$priceFormatted} تومان از موجودی کیف پول شما کسر شد.";
        $reportNotice = "↩️ یک تایید خودکار رسید بازگردانی شد.\n👤 ادمین: <code>$from_id</code>\n🛒 کد پیگیری: {$payment['id_order']}\n💰 مبلغ کسر شده: {$priceFormatted} تومان";
    } else {
        $deletedInvoices = $revertResult['invoices'] ?? [ $revertResult['invoice'] ];
        $usernames = [];
        foreach ($deletedInvoices as $deletedInvoice) {
            $name = trim((string)($deletedInvoice['username'] ?? ''));
            if ($name !== '') {
                $usernames[] = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
        }
        $usernames = array_values(array_unique($usernames));
        $usernameList = $usernames
            ? implode('، ', array_map(static function ($name) {
                return "<code>{$name}</code>";
            }, $usernames))
            : 'نامشخص';
        $textReverted = "↩️ تایید خودکار این رسید بازگردانده شد.\n\n🗑 خرید کاربر با نام کاربری {$usernameList} حذف شد.";
        $userNotice = "⚠️ تایید خودکار رسید شما توسط ادمین بازگردانی شد.\n\nبه دلیل خرید بعد از تایید خودکار، اشتراک شما با نام کاربری {$usernameList} حذف شد.";
        $reportNotice = "↩️ یک تایید خودکار رسید با حذف خرید بازگردانی شد.\n👤 ادمین: <code>$from_id</code>\n🛒 کد پیگیری: {$payment['id_order']}\n👤 نام کاربری حذف‌شده: {$usernameList}";
    }
    editCallbackMessage($from_id, $message_id, $textReverted);
    sendmessage($payment['id_user'], $userNotice, mainMenuKeyboard($payment['id_user']), 'HTML');
    if (!empty($setting['Channel_Report'])) {
        sendmessage($setting['Channel_Report'], $reportNotice, null, 'HTML');
    }
    telegram('answerCallbackQuery', [
        'callback_query_id' => $callback_query_id,
        'text' => 'بازگشت با موفقیت انجام شد.',
        'show_alert' => true,
        'cache_time' => 5,
    ]);
    return;
}

$textadmin = ["panel", "/panel", "پنل مدیریت", "ادمین"];
if (!in_array($from_id, $admin_ids)) {
    if (in_array($text, $textadmin)) {
        sendmessage($from_id, $textbotlang['users']['Invalid-comment'], null, 'HTML');
        foreach ($admin_ids as $admin) {
            $textadmin = "
                مدیر عزیز یک کاربر قصد ورود به پنل ادمین را داشت 
        نام کاربری : @$username
        آیدی عددی : $from_id
        نام کاربر  :$first_name
                ";
            sendmessage($admin, $textadmin, null, 'HTML');
        }
    }
    return;
}
if (in_array($text, $textadmin)) {
    $text_admin = "
        سلام مدیر عزیز به پنل ادمین خوش امدی گلم😍
    ⭕️ نسخه فعلی ربات شما : $version
    ❓راهنمایی : 
    1 - برای اضافه کردن پنل دکمه پنل   را زده و دکمه اضافه کردن پنل را بزنید.
    2- از دکمه مالی میتوانید وضعیت درگاه و مرچنت ها را تنظیم کنید
    3-  درگاه ارزی ریالی باید فقط api nowpayments را تنظیم کنید و تمام تنظیمات کیف پول و... داخل سایت nowpayments است";
    sendmessage($from_id, $text_admin, $keyboardadmin, 'HTML');
}
if ($text == "🏠 بازگشت به منوی مدیریت") {
    sendmessage($from_id, $textbotlang['Admin']['Back-Admin'], $keyboardadmin, 'HTML');
    step('home', $from_id);
    return;
}
if ($text == "🔑 روشن / خاموش کردن قفل کانال") {
    if ($channels['Channel_lock'] == "off") {
        sendmessage($from_id, $textbotlang['Admin']['channel']['join-channel-on'], $channelkeyboard, 'HTML');
        update("channels", "Channel_lock", "on");
    } else {
        sendmessage($from_id, $textbotlang['Admin']['channel']['join-channel-off'], $channelkeyboard, 'HTML');
        update("channels", "Channel_lock", "off");
    }
} elseif ($text == "📣 تنظیم کانال جوین اجباری") {
    sendmessage($from_id, $textbotlang['Admin']['channel']['changechannel'] . $channels['link'], $backadmin, 'HTML');
    step('addchannel', $from_id);
} elseif ($user['step'] == "addchannel") {
    sendmessage($from_id, $textbotlang['Admin']['channel']['setchannel'], $channelkeyboard, 'HTML');
    step('home', $from_id);
    $channels_ch = select("channels", "link", null, null, "count");
    if ($channels_ch == 0) {
        $Channel_lock = 'off';
        $stmt = $pdo->prepare("INSERT INTO channels (link, Channel_lock) VALUES (?, ?)");
        $stmt->bindParam(1, $text, PDO::PARAM_STR);
        $stmt->bindParam(2, $Channel_lock);

        $stmt->execute();
    } else {
        update("channels", "link", $text);
    }
}
if ($text == "🔗 ساخت لینک ورود") {
    $code = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz0123456789'), 0, 5);
    $stmt = $pdo->prepare("INSERT INTO login_links (code, created_at) VALUES (?, ?)");
    $stmt->execute([$code, time()]);
    sendmessage($from_id, "🔗 لینک ورود یک‌بارمصرف ساخته شد:\n\nhttps://t.me/$usernamebot?start=$code\n\n🔑 کد: <code>$code</code>\n\nاین لینک فقط برای یک نفر قابل استفاده است.", $backadmin, 'HTML');
}
if ($text == "👨‍💻 اضافه کردن ادمین") {
    sendmessage($from_id, $textbotlang['Admin']['manageadmin']['getid'], $backadmin, 'HTML');
    step('addadmin', $from_id);
}
if ($user['step'] == "addadmin") {
    sendmessage($from_id, $textbotlang['Admin']['manageadmin']['addadminset'], $keyboardadmin, 'HTML');
    step('home', $from_id);
    $stmt = $pdo->prepare("INSERT INTO admin (id_admin) VALUES (?)");
    $stmt->bindParam(1, $text);
    $stmt->execute();
}
if ($text == "❌ حذف ادمین") {
    sendmessage($from_id, $textbotlang['Admin']['manageadmin']['getid'], $backadmin, 'HTML');
    step('deleteadmin', $from_id);
} elseif ($user['step'] == "deleteadmin") {
    if (!is_numeric($text) || !in_array($text, $admin_ids))
        return;
    sendmessage($from_id, $textbotlang['Admin']['manageadmin']['removedadmin'], $keyboardadmin, 'HTML');
    $stmt = $pdo->prepare("DELETE FROM admin WHERE id_admin = ?");
    $stmt->bindParam(1, $text);
    $stmt->execute();
    step('home', $from_id);
}
if ($text == "➕ محدودیت ساخت اکانت تست برای کاربر") {
    sendmessage($from_id, $textbotlang['Admin']['manageusertest']['getidlimit'], $backadmin, 'HTML');
    step('add_limit_usertest_foruser', $from_id);
} elseif ($user['step'] == "add_limit_usertest_foruser") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['getlimitusertest']['getid'], $backadmin, 'HTML');
    update("user", "Processing_value", $text, "id", $from_id);
    step('get_number_limit', $from_id);
} elseif ($user['step'] == "get_number_limit") {
    sendmessage($from_id, $textbotlang['Admin']['getlimitusertest']['setlimit'], $keyboard_usertest, 'HTML');
    $id_user_set = $text;
    step('home', $from_id);
    update("user", "limit_usertest", $text, "id", $user['Processing_value']);
}
if ($text == "➕ محدودیت ساخت اکانت تست برای همه") {
    sendmessage($from_id, $textbotlang['Admin']['getlimitusertest']['limitall'], $backadmin, 'HTML');
    step('limit_usertest_allusers', $from_id);
} elseif ($user['step'] == "limit_usertest_allusers") {
    sendmessage($from_id, $textbotlang['Admin']['getlimitusertest']['setlimitall'], $keyboard_usertest, 'HTML');
    step('home', $from_id);
    update("setting", "limit_usertest_all", $text);
    update("user", "limit_usertest", $text);
}
if ($text == "📯 تنظیمات کانال") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $channelkeyboard, 'HTML');
}
#-------------------------#
#-------------------------#
function depositReportKeyboard(): string
{
    return json_encode([
        'inline_keyboard' => [
            [
                ['text' => 'امروز', 'callback_data' => 'payrep_today'],
                ['text' => 'دیروز', 'callback_data' => 'payrep_yesterday'],
            ],
            [
                ['text' => '۷ روز اخیر', 'callback_data' => 'payrep_7d'],
                ['text' => '۳۰ روز اخیر', 'callback_data' => 'payrep_30d'],
            ],
            [
                ['text' => 'این ماه (شمسی)', 'callback_data' => 'payrep_thismonth'],
                ['text' => 'ماه قبل (شمسی)', 'callback_data' => 'payrep_lastmonth'],
            ],
            [
                ['text' => 'کل زمان‌ها', 'callback_data' => 'payrep_all'],
                ['text' => '📅 بازه دلخواه', 'callback_data' => 'payrep_custom'],
            ],
        ]
    ]);
}

function depositReportJalaliToGregorian(int $jy, int $jm, int $jd): string
{
    [$gy, $gm, $gd] = jalali_to_gregorian($jy, $jm, $jd);
    return sprintf('%04d/%02d/%02d', $gy, $gm, $gd);
}

function depositReportRange(string $period): ?array
{
    $today = date('Y/m/d');
    $jy = (int)jdate('Y', time(), '', 'Asia/Tehran', 'en');
    $jm = (int)jdate('n', time(), '', 'Asia/Tehran', 'en');
    switch ($period) {
        case 'today':
            return [$today, $today, 'امروز'];
        case 'yesterday':
            $d = date('Y/m/d', strtotime('-1 day'));
            return [$d, $d, 'دیروز'];
        case '7d':
            return [date('Y/m/d', strtotime('-6 days')), $today, '۷ روز اخیر'];
        case '30d':
            return [date('Y/m/d', strtotime('-29 days')), $today, '۳۰ روز اخیر'];
        case 'thismonth':
            return [depositReportJalaliToGregorian($jy, $jm, 1), $today, 'این ماه (شمسی)'];
        case 'lastmonth':
            $ly = $jm == 1 ? $jy - 1 : $jy;
            $lm = $jm == 1 ? 12 : $jm - 1;
            $from = depositReportJalaliToGregorian($ly, $lm, 1);
            $to = date('Y/m/d', strtotime(str_replace('/', '-', depositReportJalaliToGregorian($jy, $jm, 1)) . ' -1 day'));
            return [$from, $to, 'ماه قبل (شمسی)'];
        case 'all':
            return ['0000/00/00', '9999/99/99', 'کل زمان‌ها'];
    }
    return null;
}

function depositReportRowDay($value): string
{
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }
    if (ctype_digit($value)) {
        return date('Y/m/d', (int)$value);
    }
    if (preg_match('#^(\d{4})[/-](\d{1,2})[/-](\d{1,2})#', $value, $m)) {
        return sprintf('%04d/%02d/%02d', $m[1], $m[2], $m[3]);
    }
    return '';
}

function depositReportText(string $from, string $to, string $title): string
{
    global $pdo;
    $hasCredited = $pdo->query("SHOW COLUMNS FROM Payment_report LIKE 'credited_toman'")->rowCount() > 0;
    $creditedSelect = $hasCredited ? 'p.credited_toman' : 'NULL AS credited_toman';
    $hasTrustedSnapshot = $pdo->query("SHOW COLUMNS FROM Payment_report LIKE 'trusteduser'")->rowCount() > 0;
    if ($hasTrustedSnapshot) {
        $trustedSelect = 'p.trusteduser';
        $trustedJoin = '';
    } else {
        $trustedSelect = 'u.trusteduser';
        $trustedJoin = 'LEFT JOIN user u ON u.id = p.id_user';
    }
    $stmt = $pdo->prepare("SELECT p.time, p.price, {$creditedSelect}, {$trustedSelect} AS trusteduser
        FROM Payment_report p {$trustedJoin}
        WHERE p.payment_Status IN ('paid', 'auto_paid')");
    $stmt->execute();
    $total = ['count' => 0, 'sum' => 0];
    $levels = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $day = depositReportRowDay($row['time']);
        if ($day === '' || $day < $from || $day > $to) {
            continue;
        }
        $amount = $row['credited_toman'] !== null && $row['credited_toman'] !== ''
            ? (int)$row['credited_toman']
            : (int)$row['price'];
        $level = $row['trusteduser'] === null ? 'نامشخص' : (string)(int)$row['trusteduser'];
        if (!isset($levels[$level])) {
            $levels[$level] = ['count' => 0, 'sum' => 0];
        }
        $levels[$level]['count']++;
        $levels[$level]['sum'] += $amount;
        $total['count']++;
        $total['sum'] += $amount;
    }
    uksort($levels, function ($a, $b) {
        if (!is_numeric($a)) return 1;
        if (!is_numeric($b)) return -1;
        return (int)$a <=> (int)$b;
    });

    if ($title === 'کل زمان‌ها') {
        $rangeText = 'کل زمان‌ها';
    } else {
        $fromJ = jdate('Y/m/d', strtotime(str_replace('/', '-', $from)), '', 'Asia/Tehran', 'en');
        $toJ = jdate('Y/m/d', strtotime(str_replace('/', '-', $to)), '', 'Asia/Tehran', 'en');
        $rangeText = $fromJ === $toJ ? "{$title} ({$fromJ})" : "{$title} ({$fromJ} تا {$toJ})";
    }

    $text = "📈 <b>گزارش واریزی‌ها</b>\n🗓 بازه: {$rangeText}\n\n";
    $text .= "✅ مجموع پرداخت‌های موفق: <b>" . number_format($total['count']) . "</b>\n";
    $text .= "💰 مجموع مبلغ واریزی: <b>" . number_format($total['sum']) . "</b> تومان\n";
    if ($total['count'] > 0) {
        $text .= "\n👥 <b>به تفکیک تراستد یوزر:</b>\n";
        foreach ($levels as $level => $data) {
            $text .= "\n🔑 تراستد {$level}\n";
            $text .= "   ✅ تعداد: " . number_format($data['count']) . "\n";
            $text .= "   💰 مبلغ: " . number_format($data['sum']) . " تومان\n";
        }
    }
    $text .= "\n⏱ زمان گزارش: " . jdate('Y/m/d H:i', time(), '', 'Asia/Tehran', 'en');
    return $text;
}

if ($text == "📈 گزارش واریزی‌ها") {
    sendmessage($from_id, "📈 بازه زمانی گزارش واریزی‌ها را انتخاب کنید:", depositReportKeyboard(), 'HTML');
    step('home', $from_id);
} elseif ($datain == 'payrep_custom') {
    step('payrep_custom', $from_id);
    sendmessage($from_id, "📅 بازه را به تاریخ شمسی به این شکل بفرستید:\n<code>1404/08/01 1404/08/30</code>\n\nبرای یک روز، فقط یک تاریخ بفرستید.", $backadmin, 'HTML');
    telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id]);
} elseif (preg_match('/^payrep_([a-z0-9]+)$/', $datain, $matches)) {
    $range = depositReportRange($matches[1]);
    if ($range !== null) {
        telegram('editMessageText', [
            'chat_id' => $from_id,
            'message_id' => $message_id,
            'text' => depositReportText($range[0], $range[1], $range[2]),
            'reply_markup' => depositReportKeyboard(),
            'parse_mode' => 'HTML',
        ]);
    }
    telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id]);
} elseif ($user['step'] == "payrep_custom") {
    $input = tr_num(trim((string)$text), 'en');
    preg_match_all('#(\d{4})[/-](\d{1,2})[/-](\d{1,2})#', $input, $dates, PREG_SET_ORDER);
    $valid = count($dates) >= 1 && count($dates) <= 2;
    foreach ($dates as $d) {
        if (!jcheckdate((int)$d[2], (int)$d[3], (int)$d[1])) {
            $valid = false;
        }
    }
    if (!$valid) {
        sendmessage($from_id, "❌ تاریخ نامعتبر است. مثال:\n<code>1404/08/01 1404/08/30</code>", $backadmin, 'HTML');
        return;
    }
    $endDate = $dates[1] ?? $dates[0];
    $from = depositReportJalaliToGregorian((int)$dates[0][1], (int)$dates[0][2], (int)$dates[0][3]);
    $to = depositReportJalaliToGregorian((int)$endDate[1], (int)$endDate[2], (int)$endDate[3]);
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    step('home', $from_id);
    sendmessage($from_id, depositReportText($from, $to, 'بازه دلخواه'), depositReportKeyboard(), 'HTML');
    sendmessage($from_id, $textbotlang['Admin']['Back-Admin'], $keyboardadmin, 'HTML');
}
#-------------------------#
if ($text == "📊 آمار ربات") {
    $date = jdate('Y/m/d');
    $timeacc = jdate('H:i:s', time());
    $dayListSell = select("invoice", "*", 'time_sell', $date, "count");
    $count_usertest = select("TestAccount", "*", null, null, "count");
    $stmt = $pdo->prepare("SELECT SUM(Balance) FROM user");
    $stmt->execute();
    $Balanceall = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt = $pdo->prepare("SELECT SUM($x) FROM invoice WHERE time_sell = '$date' AND status = 'active'");
    $stmt->execute();
    $suminvoiceday = number_format($stmt->fetchColumn());
    $statistics = select("user", "id", null, null, "count");
    $invoice = select("invoice", "*", null, null, "count");
    $ping = sys_getloadavg();
    $ping = floatval($ping[0]);
    $keyboardstatistics = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $statistics, 'callback_data' => 'countusers'],
                ['text' => $textbotlang['Admin']['sumuser'], 'callback_data' => 'countusers'],
            ],
            [
                ['text' => $count_usertest, 'callback_data' => 'count_usertest_var'],
                ['text' => $textbotlang['Admin']['sumusertest'], 'callback_data' => 'count_usertest_var'],
            ],
            [
                ['text' => phpversion(), 'callback_data' => 'phpversion'],
                ['text' => $textbotlang['Admin']['phpversion'], 'callback_data' => 'phpversion'],
            ],
            [
                ['text' => number_format($ping, 2), 'callback_data' => 'ping'],
                ['text' => $textbotlang['Admin']['pingbot'], 'callback_data' => 'ping'],
            ],
            [
                ['text' => $invoice, 'callback_data' => 'sellservices'],
                ['text' => $textbotlang['Admin']['sellservices'], 'callback_data' => 'sellservices'],
            ],
            [
                ['text' => $dayListSell, 'callback_data' => 'dayListSell'],
                ['text' => $textbotlang['Admin']['dayListSell'], 'callback_data' => 'dayListSell'],
            ],
            [
                ['text' => $Balanceall['SUM(Balance)'], 'callback_data' => 'Balanceall'],
                ['text' => $textbotlang['Admin']['Balanceall'], 'callback_data' => 'Balanceall'],
            ],
            [
                ['text' => $suminvoiceday." تومان", 'callback_data' => 'sumpro'],
                ['text' => $textbotlang['Admin']['sumporoduct'], 'callback_data' => 'sumpro'],
            ],
        ]
    ]);
    sendmessage($from_id, $textbotlang['Admin']['Status']['btn'] . "
    📆 $date → ⏰ $timeacc", $keyboardstatistics, 'HTML');
}
if ($text == "🔌 وضعیت اتصال پنل") {
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($marzban_list_get['type'] == "marzban") {
       $Check_token = token_panel($marzban_list_get['url_panel'], $marzban_list_get['username_panel'], $marzban_list_get['password_panel']);
        if (isset ($Check_token['access_token'])) {
            $System_Stats = Get_System_Stats($user['Processing_value']);
            $active_users = $System_Stats['users_active'];
            $total_user = $System_Stats['total_user'];
            $mem_total = formatBytes($System_Stats['mem_total']);
            $mem_used = formatBytes($System_Stats['mem_used']);
            $bandwidth = formatBytes($System_Stats['outgoing_bandwidth'] + $System_Stats['incoming_bandwidth']);
            $Condition_marzban = "";
            $text_marzban = "
    آمار پنل شما👇:
                                 
    🖥 وضعیت اتصال پنل مرزبان: ✅ پنل متصل است
    👥  تعداد کل کاربران: $total_user
    👤 تعداد کاربران فعال: $active_users
    📡 نسخه پنل مرزبان :  {$System_Stats['version']}
    💻 رم  کل سرور  : $mem_total
    💻 مصرف رم پنل مرزبان  : $mem_used
    🌐 ترافیک کل مصرف شده  ( آپلود / دانلود) : $bandwidth";
            sendmessage($from_id, $text_marzban, null, 'HTML');
        } elseif (isset ($Check_token['detail']) && $Check_token['detail'] == "Incorrect username or password") {
            $text_marzban = "❌ نام کاربری یا رمز عبور پنل اشتباه است";
            sendmessage($from_id, $text_marzban, null, 'HTML');
        } else {
            $text_marzban = $textbotlang['Admin']['managepanel']['errorstateuspanel'] . json_encode($Check_token);
            sendmessage($from_id, $text_marzban, null, 'HTML');
        }
    } elseif ($marzban_list_get['type'] == "x-ui_single") {
        $x_ui_check_connect = login($marzban_list_get['url_panel'], $marzban_list_get['username_panel'], $marzban_list_get['password_panel'], true);
        if ($x_ui_check_connect['success']) {
            sendmessage($from_id, $textbotlang['Admin']['managepanel']['connectx-ui'], null, 'HTML');
        } elseif ($x_ui_check_connect['msg'] == "Invalid username or password.") {
            $text_marzban = "❌ نام کاربری یا رمز عبور پنل اشتباه است";
            sendmessage($from_id, $text_marzban, null, 'HTML');
        } else {
            $text_marzban = $textbotlang['Admin']['managepanel']['errorstateuspanel'];
            sendmessage($from_id, $text_marzban, null, 'HTML');
        }
    }
    step('home', $from_id);
}
if ($text == "📜 مشاهده لیست ادمین ها") {
    $List_admin = null;
    $admin_ids = array_filter($admin_ids);
    foreach ($admin_ids as $admin) {
        $List_admin .= "$admin\n";
    }
    $list_admin_text = "👨‍🔧 آیدی عددی ادمین ها: 
                
            $List_admin";
    sendmessage($from_id, $list_admin_text, $admin_section_panel, 'HTML');
}
if ($text == "🖥  اضافه کردن پنل") {
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['addpanelname'], $backadmin, 'HTML');
    step('add_name_panel', $from_id);
} elseif ($user['step'] == "add_name_panel") {
    if (in_array($text, $marzban_list)) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['Repeatpanel'], $backadmin, 'HTML');
        return;
    }
    $vless = "onvless";
    $vmess = "offvmess";
    $trojan = "offtrojan";
    $shadowsocks = "offshadowsocks";
    $inboundid = "0";
    $sublink = "onsublink";
    $config = "offconfig";
    $valusername = "آیدی عددی + حروف و عدد رندوم";
    $stmt = $pdo->prepare("INSERT INTO marzban_panel (name_panel, vless, vmess, trojan, shadowsocks,inboundid,sublink,configManual,MethodUsername) VALUES (?, ?, ?, ?, ?,?,?,?,?)");
    $stmt->execute([$text, $vless, $vmess, $trojan, $shadowsocks, $inboundid, $sublink, $config,$valusername]);
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['addpanelurl'], $backadmin, 'HTML');
    step('add_link_panel', $from_id);
    update("user", "Processing_value", $text, "id", $from_id);
} elseif ($user['step'] == "add_link_panel") {
    if (!filter_var($text, FILTER_VALIDATE_URL)) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['Invalid-domain'], $backadmin, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['usernameset'], $backadmin, 'HTML');
    step('add_username_panel', $from_id);
    update("marzban_panel", "url_panel", $text, "name_panel", $user['Processing_value']);
    update("marzban_panel", "linksubx", $text, "name_panel", $user['Processing_value']);
} elseif ($user['step'] == "add_username_panel") {
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['getpassword'], $backadmin, 'HTML');
    step('add_password_panel', $from_id);
    update("marzban_panel", "username_panel", $text, "name_panel", $user['Processing_value']);
} elseif ($user['step'] == "add_password_panel") {
    update("marzban_panel", "password_panel", $text, "name_panel", $user['Processing_value']);
    $textx = "📌 نوع پنل را ارسال نمایید
    
⚠️ پنل x-ui فقط با پنل ثنایی نوع تک پورت سازگار است.
⚠️ در صورت انتخاب پنل ثنایی پس از اضافه کردن پنل به بخش ویرایش پنل > تنظیم شناسه اینباند رفته و شناسه اینباند را ثبت کنید";
    sendmessage($from_id, $textx, $typepanel, 'HTML');
    step('gettyppepanel', $from_id);
} elseif ($user['step'] == "gettyppepanel") {
    update("marzban_panel", "type", $text, "name_panel", $user['Processing_value']);
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['addedpanel'], $backadmin, 'HTML');
    sendmessage($from_id, "🥳", $keyboardadmin, 'HTML');
    step('home', $from_id);
}
function broadcastUsersFromQuery(string $sql): array
{
    global $pdo;
    $sql = trim($sql);
    $sql = rtrim($sql, " \t\n\r;");
    if ($sql === '' || strpos($sql, ';') !== false) {
        return ['ok' => false, 'error' => 'فقط یک دستور SELECT مجاز است.'];
    }
    if (!preg_match('/^\s*select\s+\*\s+from\s+`?user`?\b/i', $sql)) {
        return ['ok' => false, 'error' => 'کوئری باید با SELECT * FROM user شروع شود.'];
    }
    if (preg_match('/\b(insert|update|delete|drop|alter|truncate|create|replace|grant|revoke|into|outfile|dumpfile|load_file|sleep|benchmark|lock|unlock|call|handler|union)\b/i', $sql)) {
        return ['ok' => false, 'error' => 'فقط SELECT * از جدول user با شرط مجاز است.'];
    }
    try {
        $stmt = $pdo->query($sql);
        if ($stmt === false) {
            $error = $pdo->errorInfo();
            return ['ok' => false, 'error' => 'اجرای کوئری ناموفق بود: ' . ($error[2] ?? '')];
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return ['ok' => false, 'error' => 'اجرای کوئری ناموفق بود: ' . $e->getMessage()];
    }
    $users = [];
    $seen = [];
    foreach ($rows as $row) {
        $id = isset($row['id']) ? (string)$row['id'] : '';
        if ($id === '' || isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        $users[] = ['id' => $id];
    }
    return ['ok' => true, 'users' => $users, 'count' => count($users)];
}

if ($text == "📨 ارسال پیام") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $sendmessageuser, 'HTML');
} elseif ($text == "✉️ ارسال همگانی") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['GetText'] . BROADCAST_PHOTO_HINT, $backadmin, 'HTML');
    step('getconfirmsendall', $from_id);
}elseif($user['step'] == "getconfirmsendall"){
    if (!broadcastSaveDraft((string)$from_id, $photoid ? $caption : $text, false, (string)$photoid)) {
        return;
    }
    sendmessage($from_id,"در صورت تایید متن زیر را ارسال نمایید
    تایید", $backadmin, 'HTML');
    step("gettextforsendall",$from_id);
} elseif ($user['step'] == "gettextforsendall") {
    $userdata  = json_decode($user['Processing_value'],true);
    if($text == "تایید"){
        step('home', $from_id);
        $result = select("user","id","User_Status","Active","fetchAll");
        $Respuseronse = json_encode([
        'inline_keyboard' => [
            [
                ['text' => "لغو ارسال", 'callback_data' => 'cancel_sendmessage'],
            ],
        ]
    ]);
        if (!broadcastPublishDraft((string)$from_id)) {
            return;
        }
        file_put_contents('cron/users.json',json_encode($result));
            sendmessage($from_id, "📌 پیام شما  در صف ارسال قرار گرفت پس از ارسال پیام تایید برای شما ارسال می شود ( ارسال پیام ممکن است  حداکثر 8 ساعت زمان ببرد بدلیل محدودیت های تلگرام )", $Respuseronse, 'HTML');
        }
}elseif($datain == "cancel_sendmessage"){
    unlink('cron/users.json');
    unlink('cron/info');
    deletemessage($from_id, $message_id);
    sendmessage($from_id, "📌 ارسال پیام لغو گردید.", null, 'HTML');
} elseif ($text == "📌 ارسال همگانی با پین") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['GetText'] . BROADCAST_PHOTO_HINT, $backadmin, 'HTML');
    step('getconfirmsendallpin', $from_id);
} elseif ($user['step'] == "getconfirmsendallpin") {
    if (!broadcastSaveDraft((string)$from_id, $photoid ? $caption : $text, true, (string)$photoid)) {
        return;
    }
    sendmessage($from_id, "در صورت تایید متن زیر را ارسال نمایید
    تایید", $backadmin, 'HTML');
    step("gettextforsendallpin", $from_id);
} elseif ($user['step'] == "gettextforsendallpin") {
    $userdata = json_decode($user['Processing_value'], true);
    if ($text == "تایید") {
        step('home', $from_id);
        $result = select("user", "id", "User_Status", "Active", "fetchAll");
        $Respuseronse = json_encode([
            'inline_keyboard' => [
                [['text' => "لغو ارسال", 'callback_data' => 'cancel_sendmessage']],
            ]
        ]);
        if (!broadcastPublishDraft((string)$from_id)) {
            return;
        }
        file_put_contents('cron/users.json', json_encode($result));
        sendmessage($from_id, "📌 پیام شما در صف ارسال قرار گرفت و برای هر کاربر پین خواهد شد.", $Respuseronse, 'HTML');
    }
} elseif ($text == "🗂 ارسال همگانی با کوئری") {
    sendmessage($from_id, "کوئری را ارسال کنید.

فقط به این شکل مجاز است:
<code>SELECT * FROM user WHERE ...</code>

نتیجه باید ردیف‌های جدول user باشد.", $backadmin, 'HTML');
    step('broadcast_query_sql', $from_id);
} elseif ($user['step'] == "broadcast_query_sql") {
    $queryResult = broadcastUsersFromQuery((string)$text);
    if (!$queryResult['ok']) {
        sendmessage($from_id, "❌ " . $queryResult['error'], $backadmin, 'HTML');
        return;
    }
    if ($queryResult['count'] < 1) {
        sendmessage($from_id, "❌ هیچ کاربری با این کوئری پیدا نشد.", $backadmin, 'HTML');
        return;
    }
    if (!is_dir('cron')) {
        mkdir('cron', 0755, true);
    }
    file_put_contents('cron/broadcast_query_' . $from_id . '.json', json_encode($queryResult['users']));
    $countText = number_format($queryResult['count']);
    sendmessage($from_id, "در این کوئری <b>{$countText}</b> کاربر وجود دارد.

متن پیام همگانی را ارسال کنید." . BROADCAST_PHOTO_HINT, $backadmin, 'HTML');
    step('broadcast_query_text', $from_id);
} elseif ($user['step'] == "broadcast_query_text") {
    if (!broadcastSaveDraft((string)$from_id, $photoid ? $caption : $text, false, (string)$photoid)) {
        return;
    }
    $previewFile = 'cron/broadcast_query_' . $from_id . '.json';
    $previewUsers = is_file($previewFile) ? json_decode(file_get_contents($previewFile), true) : [];
    $countText = number_format(is_array($previewUsers) ? count($previewUsers) : 0);
    sendmessage($from_id, "برای ارسال این پیام به <b>{$countText}</b> کاربر، کلمه زیر را بفرستید:
تایید", $backadmin, 'HTML');
    step('broadcast_query_confirm', $from_id);
} elseif ($user['step'] == "broadcast_query_confirm") {
    if ($text !== "تایید") {
        sendmessage($from_id, "برای شروع ارسال، کلمه تایید را بفرستید.", $backadmin, 'HTML');
        return;
    }
    $previewFile = 'cron/broadcast_query_' . $from_id . '.json';
    $previewUsers = is_file($previewFile) ? json_decode(file_get_contents($previewFile), true) : [];
    if (!is_array($previewUsers) || count($previewUsers) < 1) {
        sendmessage($from_id, "❌ لیست کوئری پیدا نشد. دوباره از دکمه ارسال همگانی با کوئری شروع کنید.", $backadmin, 'HTML');
        step('home', $from_id);
        return;
    }
    if (!broadcastPublishDraft((string)$from_id)) {
        step('home', $from_id);
        return;
    }
    step('home', $from_id);
    $cancelKeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => "لغو ارسال", 'callback_data' => 'cancel_sendmessage'],
            ],
        ]
    ]);
    file_put_contents('cron/users.json', json_encode(array_values($previewUsers)));
    @unlink($previewFile);
    sendmessage($from_id, "📌 پیام شما در صف ارسال قرار گرفت و فقط برای کاربران همین کوئری فرستاده می‌شود. پس از ارسال، پیام تایید برای شما ارسال می‌شود.", $cancelKeyboard, 'HTML');
} elseif ($text == "📤 فوروارد همگانی") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ForwardGetext'], $backadmin, 'HTML');
    step('gettextforwardMessage', $from_id);
} elseif ($user['step'] == "gettextforwardMessage") {
    sendmessage($from_id, "درحال ارسال پیام", $keyboardadmin, 'HTML');
    step('home', $from_id);
    $filename = 'user.txt';
    $stmt = $pdo->prepare("SELECT id FROM user");
    $stmt->execute();
    if ($result) {
        $ids = array();
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ids[] = $row['id'];
        }
        $idsText = implode("\n", $ids);
        file_put_contents($filename, $idsText);
    }
    $file = fopen($filename, 'r');
    if ($file) {
        while (($line = fgets($file)) !== false) {
            $line = trim($line);
            forwardMessage($from_id, $message_id, $line);
            usleep(2000000);
        }
        sendmessage($from_id, "✅ پیام به تمامی کاربران ارسال شد", $keyboardadmin, 'HTML');
        fclose($file);
    }
    unlink($filename);
}
//_________________________________________________
if ($text == "📝 تنظیم متن ربات") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $textbot, 'HTML');
} elseif ($text == "تنظیم متن شروع") {
    $textstart = $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_start'];
    sendmessage($from_id, $textstart, $backadmin, 'HTML');
    step('changetextstart', $from_id);
} elseif ($user['step'] == "changetextstart") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_start");
    step('home', $from_id);
} elseif ($text == "دکمه سرویس خریداری شده") {
    $textstart = $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_Purchased_services'];
    sendmessage($from_id, $textstart, $backadmin, 'HTML');
    step('changetextinfo', $from_id);
} elseif ($user['step'] == "changetextinfo") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_Purchased_services");
    step('home', $from_id);
} elseif ($text == "دکمه اکانت تست") {
    $textstart = $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_usertest'];
    sendmessage($from_id, $textstart, $backadmin, 'HTML');
    step('changetextusertest', $from_id);
} elseif ($user['step'] == "changetextusertest") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_usertest");
    step('home', $from_id);
} elseif ($text == "متن دکمه 📚 آموزش") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_help'], $backadmin, 'HTML');
    step('text_help', $from_id);
} elseif ($user['step'] == "text_help") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_help");
    step('home', $from_id);
} elseif ($text == "متن دکمه ☎️ پشتیبانی") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_support'], $backadmin, 'HTML');
    step('text_support', $from_id);
} elseif ($user['step'] == "text_support") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_support");
    step('home', $from_id);
} elseif ($text == "دکمه سوالات متداول") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_fq'], $backadmin, 'HTML');
    step('text_fq', $from_id);
} elseif ($user['step'] == "text_fq") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_fq");
    step('home', $from_id);
} elseif ($text == "📝 تنظیم متن توضیحات سوالات متداول") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_dec_fq'], $backadmin, 'HTML');
    step('text_dec_fq', $from_id);
} elseif ($user['step'] == "text_dec_fq") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_dec_fq");
    step('home', $from_id);
} elseif ($text == "📝 تنظیم متن توضیحات عضویت اجباری") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_channel'], $backadmin, 'HTML');
    step('text_channel', $from_id);
} elseif ($user['step'] == "text_channel") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_channel");
    step('home', $from_id);
} elseif ($text == "متن دکمه حساب کاربری") {
    $textstart = $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_account'];
    sendmessage($from_id, $textstart, $backadmin, 'HTML');
    step('text_account', $from_id);
} elseif ($user['step'] == "text_account") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_account");
    step('home', $from_id);
} elseif ($text == "دکمه افزایش موجودی") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_Add_Balance'], $backadmin, 'HTML');
    step('text_Add_Balance', $from_id);
} elseif ($user['step'] == "text_Add_Balance") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_Add_Balance");
    step('home', $from_id);
} elseif ($text == "متن دکمه خرید اشتراک") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_sell'], $backadmin, 'HTML');
    step('text_sell', $from_id);
} elseif ($user['step'] == "text_sell") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_sell");
    step('home', $from_id);
} elseif ($text == "متن دکمه لیست تعرفه") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_Tariff_list'], $backadmin, 'HTML');
    step('text_Tariff_list', $from_id);
} elseif ($user['step'] == "text_Tariff_list") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_Tariff_list");
    step('home', $from_id);
} elseif ($text == "متن توضیحات لیست تعرفه") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_dec_Tariff_list'], $backadmin, 'HTML');
    step('text_dec_Tariff_list', $from_id);
} elseif ($user['step'] == "text_dec_Tariff_list") {
    if (!$text) {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ErrorText'], $textbot, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_dec_Tariff_list");
    step('home', $from_id);
}
//_________________________________________________
if ($text == "✍️ ارسال پیام برای یک کاربر") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['GetText'], $backadmin, 'HTML');
    step('sendmessagetext', $from_id);
} elseif ($user['step'] == "sendmessagetext") {
    update("user", "Processing_value", $text, "id", $from_id);
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['GetIDMessage'], $backadmin, 'HTML');
    step('sendmessagetid', $from_id);
} elseif ($user['step'] == "sendmessagetid") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    $textsendadmin = "
                    👤 یک پیام از طرف ادمین ارسال شده است  
    متن پیام:
                {$user['Processing_value']}";
    sendmessage($text, $textsendadmin, mainMenuKeyboard($text), 'HTML');
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['MessageSent'], $keyboardadmin, 'HTML');
    step('home', $from_id);
}
//_________________________________________________
if ($text == "📚 بخش آموزش") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $keyboardhelpadmin, 'HTML');
} elseif ($text == "📚 اضافه کردن آموزش") {
    sendmessage($from_id, $textbotlang['Admin']['Help']['GetAddNameHelp'], $backadmin, 'HTML');
    step('add_name_help', $from_id);
} elseif ($user['step'] == "add_name_help") {
    $stmt = $pdo->prepare("INSERT IGNORE INTO help (name_os) VALUES (?)");
    $stmt->bindParam(1, $text, PDO::PARAM_STR);
    $stmt->execute();
    sendmessage($from_id, $textbotlang['Admin']['Help']['GetAddDecHelp'], $backadmin, 'HTML');
    step('add_dec', $from_id);
    update("user", "Processing_value", $text, "id", $from_id);
} elseif ($user['step'] == "add_dec") {
    if ($photo) {
        update("help", "Media_os", $photoid, "name_os", $user['Processing_value']);
        update("help", "Description_os", $caption, "name_os", $user['Processing_value']);
        update("help", "type_Media_os", "photo", "name_os", $user['Processing_value']);
    } elseif ($text) {
        update("help", "Description_os", $text, "name_os", $user['Processing_value']);
    } elseif ($video) {
        update("help", "Media_os", $videoid, "name_os", $user['Processing_value']);
        update("help", "Description_os", $caption, "name_os", $user['Processing_value']);
        update("help", "type_Media_os", "video", "name_os", $user['Processing_value']);
    }
    sendmessage($from_id, $textbotlang['Admin']['Help']['SaveHelp'], $keyboardadmin, 'HTML');
    step('home', $from_id);
} elseif ($text == "❌ حذف آموزش") {
    sendmessage($from_id, $textbotlang['Admin']['Help']['SelectName'], $json_list_help, 'HTML');
    step('remove_help', $from_id);
} elseif ($user['step'] == "remove_help") {
    $stmt = $pdo->prepare("DELETE FROM help WHERE name_os = ?");
    $stmt->execute([$text]);
    sendmessage($from_id, $textbotlang['Admin']['Help']['RemoveHelp'], $keyboardhelpadmin, 'HTML');
    step('home', $from_id);
}
//_________________________________________________
if (preg_match('/Response_(\w+)/', $datain, $dataget)) {
    $iduser = $dataget[1];
    update("user", "Processing_value", $iduser, "id", $from_id);
    step('getmessageAsAdmin', $from_id);
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['GetTextResponse'], $backadmin, 'HTML');
} elseif ($user['step'] == "getmessageAsAdmin") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SendMessageuser'], null, 'HTML');
    if ($text) {
        $textSendAdminToUser = "
📩 یک پیام از سمت مدیریت برای شما ارسال گردید.
                
        متن پیام : 
        $text";
        sendmessage($user['Processing_value'], $textSendAdminToUser, null, 'HTML');
    }
    if ($photo) {
        $textSendAdminToUser = "
📩 یک پیام از سمت مدیریت برای شما ارسال گردید.
                
        متن پیام : 
        $caption";
        telegram('sendphoto', [
            'chat_id' => $user['Processing_value'],
            'photo' => $photoid,
            'reply_markup' => $Response,
            'caption' => $textSendAdminToUser,
            'parse_mode' => "HTML",
        ]);
    }
    step('home', $from_id);
}
//_________________________________________________
$Bot_Status = json_encode([
    'inline_keyboard' => [
        [
            ['text' => $setting['Bot_Status'], 'callback_data' => $setting['Bot_Status']],
        ],
    ]
]);
if ($text == "📡 وضعیت ربات") {
    sendmessage($from_id, $textbotlang['Admin']['Status']['BotTitle'], $Bot_Status, 'HTML');
} elseif ($datain == "✅  ربات روشن است") {
    update("setting", "Bot_Status", "❌ ربات خاموش است");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['BotStatusOff'], null);
} elseif ($datain == "❌ ربات خاموش است") {
    update("setting", "Bot_Status", "✅  ربات روشن است");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['BotStatuson'], null);
}

//_________________________________________________
if ($text == "🍀 قابلیت flow") {
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($panel['flow'] == null) {
        update("marzban_panel", "flow", "offflow", "name_panel", $user['Processing_value']);
    }
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $flow_Status = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $panel['flow'], 'callback_data' => $panel['flow']],
            ],
        ]
    ]);
    sendmessage($from_id, $textbotlang['Admin']['Status']['flow'], $flow_Status, 'HTML');
}
if ($datain == "flowon") {
    update("marzban_panel", "flow", "offflow", "name_panel", $user['Processing_value']);
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $flow_Status = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $panel['flow'], 'callback_data' => $panel['flow']],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['flowStatusOff'], $flow_Status);
} elseif ($datain == "offflow") {
    update("marzban_panel", "flow", "flowon", "name_panel", $user['Processing_value']);
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $flow_Status = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $panel['flow'], 'callback_data' => $panel['flow']],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['flowStatuson'], $flow_Status);
}
#-----------------[ not user change status ]-----------------#
$not_user = json_encode([
    'inline_keyboard' => [
        [
            ['text' => $setting['NotUser'], 'callback_data' => $setting['NotUser']],
        ],
    ]
]);
if ($text == "👤 دکمه نام کاربری") {
    sendmessage($from_id, $textbotlang['Admin']['Status']['UsernameTitle'], $not_user, 'HTML');
}
if ($datain == "onnotuser") {
    update("setting", "NotUser", "offnotuser");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['UsernameStatusOff'], null);
} elseif ($datain == "offnotuser") {
    update("setting", "NotUser", "onnotuser");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['UsernameStatuson'], null);
}
//_________________________________________________
if ($text == "🔒 مسدود کردن کاربر") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['BlockUserId'], $backadmin, 'HTML');
    step('getidblock', $from_id);
} elseif ($user['step'] == "getidblock") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    $userblock = select("user", "*", "id", $text, "select");
    if ($userblock['User_Status'] == "block") {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['BlockedUser'], $backadmin, 'HTML');
        return;
    }
    update("user", "Processing_value", $text, "id", $from_id);
    update("user", "User_Status", "block", "id", $text);
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['BlockUser'], $backadmin, 'HTML');
    step('adddecriptionblock', $from_id);
} elseif ($user['step'] == "adddecriptionblock") {
    update("user", "description_blocking", $text, "id", $user['Processing_value']);
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['DescriptionBlock'], $keyboardadmin, 'HTML');
    step('home', $from_id);
} elseif ($text == "🔓 رفع مسدودی کاربر") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['GetIdUserunblock'], $backadmin, 'HTML');
    step('getidunblock', $from_id);
} elseif ($user['step'] == "getidunblock") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    $userunblock = select("user", "*", "id", $text, "select");
    if ($userunblock['User_Status'] == "Active") {
        sendmessage($from_id, $textbotlang['Admin']['ManageUser']['UserNotBlock'], $backadmin, 'HTML');
        return;
    }
    update("user", "User_Status", "Active", "id", $text);
    update("user", "description_blocking", "", "id", $text);
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['UserUnblocked'], $keyboardadmin, 'HTML');
    step('home', $from_id);
}
//_________________________________________________
if ($text == "♨️ بخش قوانین") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $rollkey, 'HTML');
} elseif ($text == "⚖️ متن قانون") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ChangeTextGet'] . $datatextbot['text_roll'], $backadmin, 'HTML');
    step('text_roll', $from_id);
} elseif ($user['step'] == "text_roll") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SaveText'], $textbot, 'HTML');
    update("textbot", "text", $text, "id_text", "text_roll");
    step('home', $from_id);
}
$roll_Status = json_encode([
    'inline_keyboard' => [
        [
            ['text' => $setting['roll_Status'], 'callback_data' => $setting['roll_Status']],
        ],
    ]
]);
if ($text == "💡 روشن / خاموش کردن تایید قوانین") {
    sendmessage($from_id, $textbotlang['Admin']['Status']['rollTitle'], $roll_Status, 'HTML');
}
if ($datain == "✅ تایید قانون روشن است") {
    update("setting", "roll_Status", "❌ تایید قوانین خاموش است");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['rollStatusOff'], null);
} elseif ($datain == "❌ تایید قوانین خاموش است") {
    update("setting", "roll_Status", "✅ تایید قانون روشن است");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['rollStatuson'], null);
}
//_________________________________________________
if ($text == "👤 خدمات کاربر") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $User_Services, 'HTML');
}
#-------------------------#
elseif ($text == "📊 وضعیت تایید شماره کاربر") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['GetIdUserunblock'], $backadmin, 'HTML');
    step('get_status', $from_id);
} elseif ($user['step'] == "get_status") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    $user_phone_status = select("user", "*", "id", $text, "select");
    if ($user_phone_status['number'] == "none") {
        sendmessage($from_id, $textbotlang['Admin']['phone']['notactive'], $User_Services, 'HTML');
    } else {
        sendmessage($from_id, $textbotlang['Admin']['phone']['active'], $User_Services, 'HTML');
    }
    step('home', $from_id);
}
#-------------------------#

$get_number = json_encode([
    'inline_keyboard' => [
        [
            ['text' => $setting['get_number'], 'callback_data' => $setting['get_number']],
        ],
    ]
]);
if ($text == "☎️ وضعیت احراز هویت شماره تماس") {
    sendmessage($from_id, $textbotlang['Admin']['Status']['phoneTitle'], $get_number, 'HTML');
}
if ($datain == "✅ تایید شماره موبایل روشن است") {
    update("setting", "get_number", "❌ احرازهویت شماره تماس غیرفعال است");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['phoneStatusOff'], null);
} elseif ($datain == "❌ احرازهویت شماره تماس غیرفعال است") {
    update("setting", "get_number", "✅ تایید شماره موبایل روشن است");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['phoneStatuson'], null);
}
#-------------------------#
if ($text == "👀 مشاهده شماره تلفن کاربر") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['GetIdUserunblock'], $backadmin, 'HTML');
    step('get_number_admin', $from_id);
} elseif ($user['step'] == "get_number_admin") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    $user_phone_number = select("user", "*", "id", $text, "select");
    step('home', $from_id);
    if ($user_phone_number['number'] == "none") {
        sendmessage($from_id, $textbotlang['Admin']['phone']['NotSend'], $User_Services, 'HTML');
        return;
    }
    $text_number = "
                ☎️ شماره تلفن کاربر :{$user_phone_number['number']}
                 ";
    sendmessage($from_id, $text_number, $User_Services, 'HTML');
}
#-------------------------#
if ($text == "👈 تایید دستی شماره") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['GetIdUserunblock'], $backadmin, 'HTML');
    step('confrim_number', $from_id);
} elseif ($user['step'] == "confrim_number") {
    update("user", "number", "confrim number by admin", "id", $text);
    step('home', $text);
    sendmessage($from_id, $textbotlang['Admin']['phone']['active'], $User_Services, 'HTML');
}
#----------------[ Add Order by Admin ]------------------#
if ($text == "➕ اضافه کردن سفارش") {
    sendmessage($from_id, "یوزر ایدی کاربر هدف را وارد کنید:", $backadmin, 'HTML');
    step('admin_add_order_get_uid', $from_id);
} elseif ($user['step'] == "admin_add_order_get_uid") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    update("user", "Processing_value_one", $text, "id", $from_id);
    $panelRows = [];
    $panelStmt = $pdo->query("SELECT name_panel FROM marzban_panel WHERE status = 1 OR status IS NULL");
    while ($p = $panelStmt->fetch(PDO::FETCH_ASSOC)) {
        $panelRows[] = [['text' => $p['name_panel'], 'callback_data' => 'add_order_panel_' . $p['name_panel']]];
    }
    $panelKeyboard = json_encode(['inline_keyboard' => $panelRows]);
    sendmessage($from_id, "پنل مورد نظر را انتخاب کنید:", $panelKeyboard, 'HTML');
    step('admin_add_order_get_panel', $from_id);
}
if (preg_match('/^add_order_panel_(.+)$/', $datain, $dataget) && $user['step'] == 'admin_add_order_get_panel') {
    update("user", "Processing_value", $dataget[1], "id", $from_id);
    Editmessagetext($from_id, $message_id, "پنل انتخاب شد: <b>" . htmlspecialchars($dataget[1]) . "</b>\n\nلیست نام‌های سفارش را وارد کنید (هر نام در یک خط):", null);
    step('admin_add_order_get_list', $from_id);
}
if ($user['step'] == "admin_add_order_get_list") {
    $targetUserId = $user['Processing_value_one'];
    $panelName = $user['Processing_value'];
    $lines = array_filter(array_map('trim', explode("\n", $text)));
    $inserted = 0;
    $duplicate = 0;
    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE username = :username");
    $insertStmt = $pdo->prepare("INSERT INTO invoice (id_user, id_invoice, username, time_sell, Service_location, name_product, price_product, Volume, Service_time, status) VALUES (:id_user, :id_invoice, :username, :time_sell, :location, 'اضافه شده توسط ادمین', 0, 0, 0, 'active')");
    foreach ($lines as $line) {
        $checkStmt->execute([':username' => $line]);
        if ((int)$checkStmt->fetchColumn() > 0) {
            $duplicate++;
            continue;
        }
        $invoiceId = bin2hex(random_bytes(8));
        $insertStmt->execute([
            ':id_user'   => $targetUserId,
            ':id_invoice' => $invoiceId,
            ':username'  => $line,
            ':time_sell' => time(),
            ':location'  => $panelName,
        ]);
        if ($insertStmt->rowCount() > 0) $inserted++;
        else $duplicate++;
    }
    sendmessage($from_id, "✅ اضافه شده: $inserted\n⚠️ تکراری (نادیده گرفته شد): $duplicate", $User_Services, 'HTML');
    step('home', $from_id);
}
#----------------[ Set TrustedUser by Admin ]------------------#
if ($text == "🔑 تغییر تراستد یوزر") {
    sendmessage($from_id, "یوزر ایدی کاربر را وارد کنید:", $backadmin, 'HTML');
    step('admin_set_trusted_get_uid', $from_id);
} elseif ($user['step'] == "admin_set_trusted_get_uid") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    $targetUser = select("user", "*", "id", $text, "select");
    update("user", "Processing_value_one", $text, "id", $from_id);
    sendmessage($from_id, "تراستد یوزر فعلی: <code>{$targetUser['trusteduser']}</code>\n\nعدد جدید را وارد کنید:", $backadmin, 'HTML');
    step('admin_set_trusted_get_value', $from_id);
} elseif ($user['step'] == "admin_set_trusted_get_value") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, "❌ لطفاً یک عدد صحیح وارد کنید.", $backadmin, 'HTML');
        return;
    }
    $targetUserId = $user['Processing_value_one'];
    update("user", "trusteduser", $text, "id", $targetUserId);
    sendmessage($from_id, "✅ تراستد یوزر کاربر <code>$targetUserId</code> به <code>$text</code> تغییر یافت.", $User_Services, 'HTML');
    step('home', $from_id);
}
if ($text == "📣 تنظیم کانال گزارش") {
    sendmessage($from_id, $textbotlang['Admin']['Channel']['ReportChannel'] . $setting['Channel_Report'], $backadmin, 'HTML');
    step('addchannelid', $from_id);
} elseif ($user['step'] == "addchannelid") {
    sendmessage($from_id, $textbotlang['Admin']['Channel']['SetChannelReport'], $keyboardadmin, 'HTML');
    update("setting", "Channel_Report", $text);
    step('home', $from_id);
    sendmessage($setting['Channel_Report'], $textbotlang['Admin']['Channel']['TestChannel'], null, 'HTML');
}
#-------------------------#
if ($text == "🏬 بخش فروشگاه") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $shopkeyboard, 'HTML');
} elseif ($text == "🛍 اضافه کردن محصول") {
    $locationproduct = select("marzban_panel", "*", null, null, "count");
    if ($locationproduct == 0) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['nullpaneladmin'], null, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['Product']['AddProductStepOne'], $backadmin, 'HTML');
    step('get_limit', $from_id);
} elseif ($user['step'] == "get_limit") {
    $randomString = bin2hex(random_bytes(2));
    $stmt = $pdo->prepare("INSERT IGNORE INTO product (name_product, code_product) VALUES (?, ?)");
    $stmt->bindParam(1, $text);
    $stmt->bindParam(2, $randomString);

    $stmt->execute();
    update("user", "Processing_value", $randomString, "id", $from_id);
    sendmessage($from_id, $textbotlang['Admin']['Product']['Service_location'], $json_list_marzban_panel, 'HTML');
    step('get_location', $from_id);
} elseif ($user['step'] == "get_location") {
    update("product", "Location", $text, "code_product", $user['Processing_value']);
    sendmessage($from_id, $textbotlang['Admin']['Product']['GetLimit'], $backadmin, 'HTML');
    step('get_time', $from_id);
} elseif ($user['step'] == "get_time") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['Invalidvolume'], $backadmin, 'HTML');
        return;
    }
    update("product", "Volume_constraint", $text, "code_product", $user['Processing_value']);
    sendmessage($from_id, $textbotlang['Admin']['Product']['GettIime'], $backadmin, 'HTML');
    step('get_price', $from_id);
} elseif ($user['step'] == "get_price") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['InvalidTime'], $backadmin, 'HTML');
        return;
    }
    update("product", "Service_time", $text, "code_product", $user['Processing_value']);
    sendmessage($from_id, $textbotlang['Admin']['Product']['GetPrice'], $backadmin, 'HTML');
    step('endstep', $from_id);
} elseif ($user['step'] == "endstep") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['InvalidPrice'], $backadmin, 'HTML');
        return;
    }
    update("product", $x, $text, "code_product", $user['Processing_value']);
    sendmessage($from_id, $textbotlang['Admin']['Product']['SaveProduct'], $shopkeyboard, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "👨‍🔧 بخش ادمین") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $admin_section_panel, 'HTML');
}
#-------------------------#
if ($text == "⚙️ تنظیمات") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $setting_panel, 'HTML');
}
#-------------------------#
if ($text == "📱 احراز هویت شماره") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $valid_Number, 'HTML');
}
#-------------------------#
if ($text == "🔑 تنظیمات اکانت تست") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $keyboard_usertest, 'HTML');
}
#-------------------------#
if (preg_match('/Confirm_pay_(\w+)/', $datain, $dataget)) {
    $order_id = $dataget[1];
    $Payment_report = select("Payment_report", "*", "id_order", $order_id, "select");
    if (($Payment_report['payment_Status'] ?? '') == "paid" || ($Payment_report['payment_Status'] ?? '') == "reject") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['Admin']['Payment']['reviewedpayment'],
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
        return;
    }
    $approvalResult = approveCartPaymentByOrder($order_id, false);
    if (!$approvalResult['ok']) {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => 'خطا در تایید پرداخت',
            'show_alert' => true,
            'cache_time' => 5,
        ));
        return;
    }
    $Payment_report = $approvalResult['payment'];
    $Payment_report['price'] = number_format($Payment_report['price']);
    $textconfrom = "
                💵 پرداخت با موفقیت تایید گردید.
                  به موجودی کاربر مبلغ {$Payment_report['price']} اضافه گردید.
                ";
    sendmessage($from_id, $textconfrom, null, 'HTML');
    sendmessage($Payment_report['id_user'], "💎 کاربر گرامی مبلغ {$Payment_report['price']} تومان به کیف پول شما واریز گردید با تشکر از پرداخت شما.
            
            🛒 کد پیگیری شما: {$Payment_report['id_order']}", mainMenuKeyboard($Payment_report['id_user']), 'HTML');
    // Update limit_usertest in the database
    $text_report = "📣 یک ادمین رسید پرداخت کارت به کارت را تایید کرد.
    
    اطلاعات :
    👤آیدی عددی  ادمین تایید کننده : $from_id
    💰 مبلغ پرداخت : {$Payment_report['price']}
    ";
if (!empty($setting['Channel_Report'])) {
        sendmessage($setting['Channel_Report'], $text_report, null, 'HTML');
    }
    processPendingReservation($Payment_report['id_user']);
}
#-------------------------#
if (preg_match('/reject_pay_(\w+)/', $datain, $datagetr)) {
    $id_order = $datagetr[1];
    $Payment_report = select("Payment_report", "*", "id_order", $id_order, "select");
    update("user", "Processing_value", $Payment_report['id_user'], "id", $from_id);
    update("user", "Processing_value_one", $id_order, "id", $from_id);
    if ($Payment_report['payment_Status'] == "reject" || $Payment_report['payment_Status'] == "paid") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['Admin']['Payment']['reviewedpayment'],
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
        return;
    }
    update("Payment_report", "payment_Status", "reject", "id_order", $id_order);
    sendmessage($from_id, $textbotlang['Admin']['Payment']['Reasonrejecting'], $backadmin, 'HTML');
    step('reject-dec', $from_id);
    Editmessagetext($from_id, $message_id, $text, null);
} elseif ($user['step'] == "reject-dec") {
    update("Payment_report", "dec_not_confirmed", $text, "id_order", $user['Processing_value_one']);
    $text_reject = "❌ کاربر گرامی پرداخت شما به دلیل زیر رد گردید.
✍️ $text
🛒 کد پیگیری پرداخت: {$user['Processing_value_one']}
            ";
    sendmessage($from_id, $textbotlang['Admin']['Payment']['Rejected'], $keyboardadmin, 'HTML');
    sendmessage($user['Processing_value'], $text_reject, null, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "❌ حذف محصول") {
    sendmessage($from_id, $textbotlang['Admin']['Product']['Rmove_location'], $json_list_marzban_panel, 'HTML');
    step('selectloc', $from_id);
} elseif ($user['step'] == "selectloc") {
    update("user", "Processing_value", $text, "id", $from_id);
    step('remove-product', $from_id);
    sendmessage($from_id, $textbotlang['Admin']['Product']['selectRemoveProduct'], $json_list_product_list_admin, 'HTML');
} elseif ($user['step'] == "remove-product") {
    if (!in_array($text, $name_product)) {
        sendmessage($from_id, $textbotlang['users']['sell']['error-product'], null, 'HTML');
        return;
    }
    $ydf = '/all';
    $stmt = $pdo->prepare("DELETE FROM product WHERE name_product = ? AND (Location = ? OR Location = ?)");
    $stmt->execute([$text, $user['Processing_value'], $ydf]);
    sendmessage($from_id, $textbotlang['Admin']['Product']['RemoveedProduct'], $shopkeyboard, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "✏️ ویرایش محصول") {
    sendmessage($from_id, $textbotlang['Admin']['Product']['Rmove_location'], $json_list_marzban_panel, 'HTML');
    step('selectlocedite', $from_id);
} elseif ($user['step'] == "selectlocedite") {
    update("user", "Processing_value_one", $text, "id", $from_id);
    sendmessage($from_id, $textbotlang['Admin']['Product']['selectEditProduct'], $json_list_product_list_admin, 'HTML');
    step('change_filde', $from_id);
} elseif ($user['step'] == "change_filde") {
    if (!in_array($text, $name_product)) {
        sendmessage($from_id, $textbotlang['users']['sell']['error-product'], null, 'HTML');
        return;
    }
    update("user", "Processing_value", $text, "id", $from_id);
    sendmessage($from_id, $textbotlang['Admin']['Product']['selectfieldProduct'], $change_product, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "قیمت") {
    sendmessage($from_id, "قیمت جدید را ارسال کنید", $backadmin, 'HTML');
    step('change_price', $from_id);
} elseif ($user['step'] == "change_price") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['InvalidPrice'], $backadmin, 'HTML');
        return;
    }
    $location = '/all';
    $stmtFirst = $pdo->prepare("UPDATE product SET $x = ? WHERE name_product = ? AND (Location = ? OR Location = ?)");
    $stmtFirst->execute([$text, $user['Processing_value'], $user['Processing_value_one'], $location]);
    $stmtSecond = $pdo->prepare("UPDATE invoice SET $x = ? WHERE name_product = ? AND Service_location = ?");
    $stmtSecond->execute([$text, $user['Processing_value'], $user['Processing_value_one']]);
    sendmessage($from_id, "✅ قیمت محصول بروزرسانی شد", $shopkeyboard, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "نام محصول") {
    sendmessage($from_id, "نام جدید را ارسال کنید", $backadmin, 'HTML');
    step('change_name', $from_id);
} elseif ($user['step'] == "change_name") {
    $value = "/all";
    $stmtFirst = $pdo->prepare("UPDATE product SET name_product = ? WHERE name_product = ? AND (Location = ? OR Location = ?)");
    $stmtFirst->execute([$text, $user['Processing_value'], $user['Processing_value_one'], $value]);
    $sqlSecond = "UPDATE invoice SET name_product = ? WHERE name_product = ? AND Service_location = ?";
    $stmtSecond = $pdo->prepare($sqlSecond);
    $stmtSecond->execute([$text, $user['Processing_value'], $user['Processing_value_one']]);
    sendmessage($from_id, "✅نام محصول بروزرسانی شد", $shopkeyboard, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "حجم") {
    sendmessage($from_id, "حجم جدید را ارسال کنید", $backadmin, 'HTML');
    step('change_val', $from_id);
} elseif ($user['step'] == "change_val") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['Invalidvolume'], $backadmin, 'HTML');
        return;
    }
    $sqlInvoice = "UPDATE invoice SET Volume = ? WHERE name_product = ? AND Service_location = ?";
    $stmtInvoice = $pdo->prepare($sqlInvoice);
    $stmtInvoice->execute([$text, $user['Processing_value'], $user['Processing_value_one']]);
    $sqlProduct = "UPDATE product SET Volume_constraint = ? WHERE name_product = ? AND Location = ?";
    $stmtProduct = $pdo->prepare($sqlProduct);
    $stmtProduct->execute([$text, $user['Processing_value'], $user['Processing_value_one']]);
    sendmessage($from_id, $textbotlang['Admin']['Product']['volumeUpdated'], $shopkeyboard, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "زمان") {
    sendmessage($from_id, $textbotlang['Admin']['Product']['NewTime'], $backadmin, 'HTML');
    step('change_time', $from_id);
} elseif ($user['step'] == "change_time") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['InvalidTime'], $backadmin, 'HTML');
        return;
    }
    $stmtInvoice = $pdo->prepare("UPDATE invoice SET Service_time = ? WHERE name_product = ? AND Service_location = ?");
    $stmtInvoice->bindParam(1, $text);
    $stmtInvoice->bindParam(2, $user['Processing_value']);
    $stmtInvoice->bindParam(3, $user['Processing_value_one']);
    $stmtInvoice->execute();
    $stmtProduct = $pdo->prepare("UPDATE product SET Service_time = ? WHERE name_product = ? AND Location = ?");
    $stmtProduct->bindParam(1, $text);
    $stmtProduct->bindParam(2, $user['Processing_value']);
    $stmtProduct->bindParam(3, $user['Processing_value_one']);
    $stmtProduct->execute();
    sendmessage($from_id, $textbotlang['Admin']['Product']['TimeUpdated'], $shopkeyboard, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "⏳ زمان سرویس تست") {
    sendmessage($from_id, "🕰 مدت زمان سرویس تست را ارسال کنید.
زمان فعلی: {$setting['time_usertest']} ساعت
⚠️ زمان بر حسب ساعت است.", $backadmin, 'HTML');
    step('updatetime', $from_id);
} elseif ($user['step'] == "updatetime") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['InvalidTime'], $backadmin, 'HTML');
        return;
    }
    update("setting", "time_usertest", $text);
    sendmessage($from_id, $textbotlang['Admin']['Usertest']['TimeUpdated'], $keyboard_usertest, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "💾 حجم اکانت تست") {
    sendmessage($from_id, "حجم سرویس تست را ارسال کنید.
حجم فعلی: {$setting['val_usertest']} مگابایت
⚠️ حجم بر حسب مگابایت است.", $backadmin, 'HTML');
    step('val_usertest', $from_id);
} elseif ($user['step'] == "val_usertest") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['Invalidvolume'], $backadmin, 'HTML');
        return;
    }
    update("setting", "val_usertest", $text);
    sendmessage($from_id, $textbotlang['Admin']['Usertest']['VolumeUpdated'], $keyboard_usertest, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "⚙️ تنظیمات پنل‌های تست") {
    $stmt = $pdo->prepare("SELECT * FROM marzban_panel");
    $stmt->execute();
    $all_panels = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($all_panels)) {
        sendmessage($from_id, "❌ هیچ پنلی ثبت نشده است.", $keyboard_usertest, 'HTML');
        return;
    }
    $panelTestKeyboard = ['inline_keyboard' => []];
    foreach ($all_panels as $p) {
        $st = ($p['test_enabled'] ?? '0') === '1' ? '🟢' : '🔴';
        $vd = !empty($p['test_volume']) ? $p['test_volume'] . ' MB' : 'پیش‌فرض';
        $panelTestKeyboard['inline_keyboard'][] = [
            ['text' => "$st {$p['name_panel']} | $vd", 'callback_data' => 'testpanelconfig_' . $p['name_panel']]
        ];
    }
    sendmessage($from_id, "⚙️ تنظیمات تست پنل‌ها\n🟢 فعال | 🔴 غیرفعال\n\nبرای تنظیم هر پنل روی آن کلیک کنید:", json_encode($panelTestKeyboard), 'HTML');
}
#-------------------------#
if (preg_match('/^testpanelconfig_(.+)$/', $datain, $dataget) || $datain == 'backtotestpanels') {
    if ($datain == 'backtotestpanels') {
        $stmt = $pdo->prepare("SELECT * FROM marzban_panel");
        $stmt->execute();
        $all_panels = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $panelTestKeyboard = ['inline_keyboard' => []];
        foreach ($all_panels as $p) {
            $st = ($p['test_enabled'] ?? '0') === '1' ? '🟢' : '🔴';
            $vd = !empty($p['test_volume']) ? $p['test_volume'] . ' MB' : 'پیش‌فرض';
            $panelTestKeyboard['inline_keyboard'][] = [
                ['text' => "$st {$p['name_panel']} | $vd", 'callback_data' => 'testpanelconfig_' . $p['name_panel']]
            ];
        }
        Editmessagetext($from_id, $message_id, "⚙️ تنظیمات تست پنل‌ها\n🟢 فعال | 🔴 غیرفعال\n\nبرای تنظیم هر پنل روی آن کلیک کنید:", json_encode($panelTestKeyboard));
    } else {
        $panel_name = $dataget[1];
        $panel_info = select("marzban_panel", "*", "name_panel", $panel_name, "select");
        $is_en = ($panel_info['test_enabled'] ?? '0') === '1';
        $toggle_lbl = $is_en ? '🔴 غیرفعال کردن تست' : '🟢 فعال کردن تست';
        $vd = !empty($panel_info['test_volume']) ? $panel_info['test_volume'] . ' مگابایت' : 'پیش‌فرض (' . $setting['val_usertest'] . ' MB)';
        $cfgKb = json_encode([
            'inline_keyboard' => [
                [['text' => $toggle_lbl, 'callback_data' => 'toggletestpanel_' . $panel_name]],
                [['text' => '💾 تنظیم حجم تست', 'callback_data' => 'settestvolumepanel_' . $panel_name]],
                [['text' => '🔙 بازگشت', 'callback_data' => 'backtotestpanels']],
            ]
        ]);
        Editmessagetext($from_id, $message_id,
            "⚙️ پنل: <b>{$panel_name}</b>\nوضعیت: " . ($is_en ? '🟢 فعال' : '🔴 غیرفعال') . "\nحجم تست: {$vd}",
            $cfgKb);
    }
}
#-------------------------#
if (preg_match('/^toggletestpanel_(.+)$/', $datain, $dataget)) {
    $panel_name = $dataget[1];
    $panel_info = select("marzban_panel", "*", "name_panel", $panel_name, "select");
    $new_st = ($panel_info['test_enabled'] ?? '0') === '1' ? '0' : '1';
    $stmt = $pdo->prepare("UPDATE marzban_panel SET test_enabled = ? WHERE name_panel = ?");
    $stmt->execute([$new_st, $panel_name]);
    $is_en = $new_st === '1';
    $toggle_lbl = $is_en ? '🔴 غیرفعال کردن تست' : '🟢 فعال کردن تست';
    $vd = !empty($panel_info['test_volume']) ? $panel_info['test_volume'] . ' مگابایت' : 'پیش‌فرض (' . $setting['val_usertest'] . ' MB)';
    $cfgKb = json_encode([
        'inline_keyboard' => [
            [['text' => $toggle_lbl, 'callback_data' => 'toggletestpanel_' . $panel_name]],
            [['text' => '💾 تنظیم حجم تست', 'callback_data' => 'settestvolumepanel_' . $panel_name]],
            [['text' => '🔙 بازگشت', 'callback_data' => 'backtotestpanels']],
        ]
    ]);
    Editmessagetext($from_id, $message_id,
        "⚙️ پنل: <b>{$panel_name}</b>\nوضعیت: " . ($is_en ? '🟢 فعال' : '🔴 غیرفعال') . "\nحجم تست: {$vd}",
        $cfgKb);
}
#-------------------------#
if (preg_match('/^settestvolumepanel_(.+)$/', $datain, $dataget)) {
    $panel_name = $dataget[1];
    $panel_info = select("marzban_panel", "*", "name_panel", $panel_name, "select");
    $cur_vol = !empty($panel_info['test_volume']) ? $panel_info['test_volume'] : $setting['val_usertest'];
    step('settestvolume', $from_id);
    update("user", "Processing_value", $panel_name, "id", $from_id);
    sendmessage($from_id, "💾 حجم تست پنل <b>{$panel_name}</b> را ارسال کنید.\nحجم فعلی: <b>{$cur_vol} مگابایت</b>\n⚠️ بر حسب مگابایت — برای استفاده از مقدار پیش‌فرض عدد 0 بفرستید.", $backadmin, 'HTML');
} elseif ($user['step'] == "settestvolume") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, "❌ لطفاً یک عدد صحیح وارد کنید.", $backadmin, 'HTML');
        return;
    }
    $panel_name = $user['Processing_value'];
    $vol_val = (int)$text === 0 ? null : $text;
    $stmt = $pdo->prepare("UPDATE marzban_panel SET test_volume = ? WHERE name_panel = ?");
    $stmt->execute([$vol_val, $panel_name]);
    step('home', $from_id);
    $disp = $vol_val ? "$vol_val مگابایت" : "پیش‌فرض ({$setting['val_usertest']} MB)";
    sendmessage($from_id, "✅ حجم تست پنل <b>{$panel_name}</b> به <b>{$disp}</b> تنظیم شد.", $keyboard_usertest, 'HTML');
}
#-------------------------#
if ($text == "⬆️️️ افزایش موجودی کاربر") {
    sendmessage($from_id, $textbotlang['Admin']['Balance']['AddBalance'], $backadmin, 'HTML');
    step('add_Balance', $from_id);
} elseif ($user['step'] == "add_Balance") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['Balance']['PriceBalance'], $backadmin, 'HTML');
    update("user", "Processing_value", $text, "id", $from_id);
    step('get_price_add', $from_id);
} elseif ($user['step'] == "get_price_add") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Balance']['Invalidprice'], $backadmin, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['Balance']['AddBalanceUser'], $User_Services, 'HTML');
    $Balance_user = select("user", "*", "id", $user['Processing_value'], "select");
    $Balance_add_user = $Balance_user['Balance'] + $text;
    update("user", "Balance", $Balance_add_user, "id", $user['Processing_value']);
    $text = number_format($text);
    $textadd = "💎 کاربر عزیز مبلغ $text تومان به موجودی کیف پول تان اضافه گردید.";
    sendmessage($user['Processing_value'], $textadd, mainMenuKeyboard($user['Processing_value']), 'HTML');
    step('home', $from_id);
    processPendingReservation($user['Processing_value']);
}
#-------------------------#
if ($text == "⬇️ کم کردن موجودی") {
    sendmessage($from_id, $textbotlang['Admin']['Balance']['NegativeBalance'], $backadmin, 'HTML');
    step('Negative_Balance', $from_id);
} elseif ($user['step'] == "Negative_Balance") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['Balance']['PriceBalancek'], $backadmin, 'HTML');
    update("user", "Processing_value", $text, "id", $from_id);
    step('get_price_Negative', $from_id);
} elseif ($user['step'] == "get_price_Negative") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Balance']['Invalidprice'], $backadmin, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['Balance']['NegativeBalanceUser'], $User_Services, 'HTML');
    $Balance_user = select("user", "*", "id", $user['Processing_value'], "select");
    $Balance_Low_user = $Balance_user['Balance'] - $text;
    update("user", "Balance", $Balance_Low_user, "id", $user['Processing_value']);
    $text = number_format($text);
    $textkam = "❌ کاربر عزیز مبلغ $text تومان از  موجودی کیف پول تان کسر گردید.";
    sendmessage($user['Processing_value'], $textkam, null, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if (preg_match('/^silent_bal_(add|low)_(\d+)$/', $datain, $matches)) {
    $silentTarget = select("user", "*", "id", $matches[2], "select");
    if (!$silentTarget) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => 'کاربر یافت نشد.',
            'show_alert' => true,
            'cache_time' => 5,
        ]);
    } else {
        $silentMode = $matches[1];
        $silentCurrent = number_format((int)$silentTarget['Balance']);
        $silentTitle = $silentMode == 'add' ? 'اضافه' : 'کسر';
        update("user", "Processing_value", $matches[2], "id", $from_id);
        step("silent_balance_price_{$silentMode}", $from_id);
        sendmessage($from_id, "👤 کاربر: <code>{$matches[2]}</code>\n💰 موجودی فعلی: <b>{$silentCurrent}</b> تومان\n\nمبلغی که می‌خواهید {$silentTitle} شود را به تومان ارسال کنید.\n🔕 پیامی برای کاربر ارسال نمی‌شود.", $backadmin, 'HTML');
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id]);
    }
} elseif ($user['step'] == "silent_balance_price_add" || $user['step'] == "silent_balance_price_low") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Balance']['Invalidprice'], $backadmin, 'HTML');
        return;
    }
    $silentMode = substr($user['step'], -3);
    $silentTargetId = $user['Processing_value'];
    $silentAmount = (int)$text;
    $silentDelta = $silentMode == 'add' ? $silentAmount : -$silentAmount;
    $stmt = $pdo->prepare("UPDATE user SET Balance = Balance + ? WHERE id = ?");
    $stmt->execute([$silentDelta, $silentTargetId]);
    $silentTarget = select("user", "*", "id", $silentTargetId, "select");
    $silentNew = number_format((int)$silentTarget['Balance']);
    $silentAmountFmt = number_format($silentAmount);
    $silentDone = $silentMode == 'add' ? "به موجودی کاربر اضافه شد" : "از موجودی کاربر کسر شد";
    sendmessage($from_id, "✅ مبلغ <b>{$silentAmountFmt}</b> تومان {$silentDone}.\n👤 کاربر: <code>{$silentTargetId}</code>\n💰 موجودی جدید: <b>{$silentNew}</b> تومان\n\n🔕 پیامی برای کاربر ارسال نشد.", $User_Services, 'HTML');
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ViewInfo'], userInfoKeyboard($silentTarget, $textbotlang), 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "👁‍🗨 مشاهده اطلاعات کاربر") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['GetIdUserunblock'], $backadmin, 'HTML');
    step('show_info', $from_id);
} elseif ($user['step'] == "show_info") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    $user = select("user", "*", "id", $text, "select");
    $userinfo = userInfoKeyboard($user, $textbotlang);
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ViewInfo'], $userinfo, 'HTML');
    sendmessage($from_id, $textbotlang['users']['selectoption'], $User_Services, 'HTML');
    step('home', $from_id);
}
if (preg_match('/^toggle_diag_user_(\d+)$/', (string)$datain, $matches)) {
    $targetUser = select("user", "*", "id", $matches[1], "select");
    if (!$targetUser) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'کاربر یافت نشد.', 'show_alert' => true, 'cache_time' => 5]);
    } else {
        $diagOn = diagToggleAccess($matches[1], $from_id);
        Editmessagetext($from_id, $message_id, $textbotlang['Admin']['ManageUser']['ViewInfo'], userInfoKeyboard($targetUser, $textbotlang));
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => $diagOn ? 'عیب‌یابی اتصال برای این کاربر باز شد.' : 'عیب‌یابی اتصال برای این کاربر بسته شد.',
            'show_alert' => false,
            'cache_time' => 5,
        ]);
        if ($diagOn) {
            // منوی پایین تا پیام بعدی ربات عوض نمی‌شود؛ همین حالا منوی جدید فرستاده می‌شود
            sendmessage($matches[1], "🔍 بخش «عیب‌یابی اتصال» برای شما فعال شد. هر وقت وصل نشدید، از منوی پایین دکمهٔ «" . DIAG_BUTTON_TEXT . "» را بزنید.", mainMenuKeyboard($matches[1]), 'HTML');
        }
    }
}
if ($text === DIAG_STATS_BUTTON_TEXT) {
    sendmessage($from_id, diagStatsText(), $keyboardadmin, 'HTML');
}
if (preg_match('/^toggle_auto_receipt_user_(\d+)$/', $datain, $matches)) {
    $targetUser = select("user", "*", "id", $matches[1], "select");
    if (!$targetUser) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => 'کاربر یافت نشد.',
            'show_alert' => true,
            'cache_time' => 5,
        ]);
    } else {
        $newValue = ((int)($targetUser['disable_auto_receipt_approval'] ?? 0) === 1) ? 0 : 1;
        update("user", "disable_auto_receipt_approval", $newValue, "id", $matches[1]);
        $targetUser = select("user", "*", "id", $matches[1], "select");
        Editmessagetext($from_id, $message_id, $textbotlang['Admin']['ManageUser']['ViewInfo'], userInfoKeyboard($targetUser, $textbotlang));
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => $newValue === 1 ? 'تایید خودکار برای این کاربر لغو شد.' : 'تایید خودکار برای این کاربر دوباره فعال شد.',
            'show_alert' => false,
            'cache_time' => 5,
        ]);
    }
}
if (preg_match('/^toggle_auto_receipt_recent_user_(\d+)$/', $datain, $matches)) {
    $targetUser = select("user", "*", "id", $matches[1], "select");
    if (!$targetUser) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => 'کاربر یافت نشد.',
            'show_alert' => true,
            'cache_time' => 5,
        ]);
    } else {
        $newValue = ((int)($targetUser['allow_auto_receipt_with_recent'] ?? 0) === 1) ? 0 : 1;
        update("user", "allow_auto_receipt_with_recent", $newValue, "id", $matches[1]);
        $targetUser = select("user", "*", "id", $matches[1], "select");
        Editmessagetext($from_id, $message_id, $textbotlang['Admin']['ManageUser']['ViewInfo'], userInfoKeyboard($targetUser, $textbotlang));
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => $newValue === 1 ? 'شرط ۲۴ ساعت برای این کاربر نادیده گرفته می‌شود.' : 'شرط ۲۴ ساعت برای این کاربر دوباره اعمال می‌شود.',
            'show_alert' => false,
            'cache_time' => 5,
        ]);
    }
}
#-------------------------#
$help_Status = json_encode([
    'inline_keyboard' => [
        [
            ['text' => $setting['help_Status'], 'callback_data' => $setting['help_Status']],
        ],
    ]
]);
if ($text == "💡 وضعیت بخش آموزش") {
    sendmessage($from_id, $textbotlang['Admin']['Status']['HelpTitle'], $help_Status, 'HTML');
}
if ($datain == "✅ آموزش فعال است") {
    update("setting", "help_Status", "❌ آموزش غیرفعال است");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['HelpStatusOff'], null);
} elseif ($datain == "❌ آموزش غیرفعال است") {
    update("setting", "help_Status", "✅ آموزش فعال است");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['HelpStatuson'], null);
}
#-------------------------#
if ($text == "🎁 ساخت کد هدیه") {
    sendmessage($from_id, $textbotlang['Admin']['Discount']['GetCode'], $backadmin, 'HTML');
    step('get_code', $from_id);
} elseif ($user['step'] == "get_code") {
    if (!preg_match('/^[A-Za-z]+$/', $text)) {
        sendmessage($from_id, $textbotlang['Admin']['Discount']['ErrorCode'], null, 'HTML');
        return;
    }
    $stmt = $pdo->prepare("INSERT INTO Discount (code) VALUES (?)");
    $stmt->bindParam(1, $text);
    $stmt->execute();

    sendmessage($from_id, $textbotlang['Admin']['Discount']['PriceCode'], null, 'HTML');
    step('get_price_code', $from_id);
    update("user", "Processing_value", $text, "id", $from_id);
} elseif ($user['step'] == "get_price_code") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Balance']['Invalidprice'], $backadmin, 'HTML');
        return;
    }
    update("Discount", "price", $text, "code", $user['Processing_value']);
    sendmessage($from_id, $textbotlang['Admin']['Discount']['SaveCode'], $keyboardadmin, 'HTML');
    step('home', $from_id);
}
#-------------------------#
$getNumberIran = json_encode([
    'inline_keyboard' => [
        [
            ['text' => $setting['iran_number'], 'callback_data' => $setting['iran_number']],
        ],
    ]
]);
if ($text == "تایید شماره ایرانی 🇮🇷") {
    sendmessage($from_id, $textbotlang['Admin']['Status']['PhoneIranTitle'], $getNumberIran, 'HTML');
}
if ($datain == "✅ احرازشماره ایرانی روشن است") {
    update("setting", "iran_number", "❌ بررسی شماره ایرانی غیرفعال است");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['PhoneIranStatusOff'], null);
} elseif ($datain == "❌ بررسی شماره ایرانی غیرفعال است") {
    update("setting", "iran_number", "✅ احرازشماره ایرانی روشن است");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['PhoneIranStatuson'], null);
}
#-------------------------#
if ($text == "🔗 ارسال لینک سابسکرایبشن") {
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($panel['sublink'] == null) {
        update("marzban_panel", "sublink", "onsublink", "name_panel", $user['Processing_value']);
    }
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $sublinkkeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $panel['sublink'], 'callback_data' => $panel['sublink']],
            ],
        ]
    ]);
    if ($panel['configManual'] == "onconfig") {
        sendmessage($from_id, "ابتدا  ارسال کانفیگ را خاموش کنید", null, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['Status']['subTitle'], $sublinkkeyboard, 'HTML');
}
if ($datain == "onsublink") {
    update("marzban_panel", "sublink", "offsublink", "name_panel", $user['Processing_value']);
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $sublinkkeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $panel['sublink'], 'callback_data' => $panel['sublink']],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['subStatusOff'], $sublinkkeyboard);

} elseif ($datain == "offsublink") {
    update("marzban_panel", "sublink", "onsublink", "name_panel", $user['Processing_value']);
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $sublinkkeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $panel['sublink'], 'callback_data' => $panel['sublink']],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['subStatuson'], $sublinkkeyboard);
}
#-------------------------#
if ($text == "⚙️ارسال کانفیگ") {
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($panel['configManual'] == null) {
        update("marzban_panel", "configManual", "offconfig", "name_panel", $user['Processing_value']);
    }
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $configkeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $panel['configManual'], 'callback_data' => $panel['configManual']],
            ],
        ]
    ]);
    if ($panel['sublink'] == "onsublink") {
        sendmessage($from_id, "ابتدا لینک اشتراک را خاموش کنید", null, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['Status']['configTitle'], $configkeyboard, 'HTML');
}
if ($datain == "onconfig") {
    update("marzban_panel", "configManual", "offconfig", "name_panel", $user['Processing_value']);
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $configkeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $panel['configManual'], 'callback_data' => $panel['configManual']],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['configStatusOff'], $configkeyboard);
} elseif ($datain == "offconfig") {
    update("marzban_panel", "configManual", "onconfig", "name_panel", $user['Processing_value']);
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $configkeyboard = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $panel['configManual'], 'callback_data' => $panel['configManual']],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['configStatuson'], $configkeyboard);
}
#----------------[ allow_delete toggle ]------------------#
if ($text == "🗑 قابلیت حذف سرویس توسط کاربر") {
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if (empty($panel['allow_delete'])) {
        update("marzban_panel", "allow_delete", "offdelete", "name_panel", $user['Processing_value']);
        $panel['allow_delete'] = "offdelete";
    }
    $deleteStatusKeyboard = json_encode([
        'inline_keyboard' => [
            [['text' => $panel['allow_delete'] === 'ondelete' ? '✅ روشن' : '❌ خاموش', 'callback_data' => $panel['allow_delete']]]
        ]
    ]);
    sendmessage($from_id, "🗑 قابلیت حذف سرویس توسط کاربر\n\nوضعیت فعلی: " . ($panel['allow_delete'] === 'ondelete' ? '✅ روشن' : '❌ خاموش') . "\n\nدر صورت روشن بودن، دکمه «حذف سرویس» برای کاربران این پنل نمایش داده می‌شود.", $deleteStatusKeyboard, 'HTML');
}
if ($datain == "ondelete") {
    update("marzban_panel", "allow_delete", "offdelete", "name_panel", $user['Processing_value']);
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $deleteStatusKeyboard = json_encode([
        'inline_keyboard' => [
            [['text' => '❌ خاموش', 'callback_data' => 'offdelete']]
        ]
    ]);
    Editmessagetext($from_id, $message_id, "🗑 قابلیت حذف سرویس توسط کاربر\n\nوضعیت: ❌ خاموش\n\nدکمه حذف سرویس برای کاربران این پنل مخفی شد.", $deleteStatusKeyboard);
} elseif ($datain == "offdelete") {
    update("marzban_panel", "allow_delete", "ondelete", "name_panel", $user['Processing_value']);
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $deleteStatusKeyboard = json_encode([
        'inline_keyboard' => [
            [['text' => '✅ روشن', 'callback_data' => 'ondelete']]
        ]
    ]);
    Editmessagetext($from_id, $message_id, "🗑 قابلیت حذف سرویس توسط کاربر\n\nوضعیت: ✅ روشن\n\nدکمه حذف سرویس برای کاربران این پنل نمایش داده می‌شود.", $deleteStatusKeyboard);
}
#----------------[ sell_enabled toggle ]------------------#
if ($text == "🛒 قابلیت خرید اشتراک جدید") {
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if (!isset($panel['sell_enabled'])) {
        update("marzban_panel", "sell_enabled", "1", "name_panel", $user['Processing_value']);
        $panel['sell_enabled'] = "1";
    }
    $isOn = ($panel['sell_enabled'] ?? '1') === '1';
    $sellKeyboard = json_encode([
        'inline_keyboard' => [
            [['text' => $isOn ? '✅ فعال (کلیک برای غیرفعال)' : '❌ غیرفعال (کلیک برای فعال)', 'callback_data' => $isOn ? 'selldisable' : 'sellenable']]
        ]
    ]);
    sendmessage($from_id, "🛒 قابلیت خرید اشتراک جدید\n\nوضعیت فعلی: " . ($isOn ? '✅ فعال' : '❌ غیرفعال (فقط تمدید)') . "\n\nاگر غیرفعال باشد این پنل در لیست خرید اشتراک نمایش داده نمی‌شود ولی کاربران فعلی همچنان می‌توانند سرویس خود را تمدید کنند.", $sellKeyboard, 'HTML');
}
if ($datain == "selldisable") {
    update("marzban_panel", "sell_enabled", "0", "name_panel", $user['Processing_value']);
    $sellKeyboard = json_encode([
        'inline_keyboard' => [
            [['text' => '❌ غیرفعال (کلیک برای فعال)', 'callback_data' => 'sellenable']]
        ]
    ]);
    Editmessagetext($from_id, $message_id, "🛒 قابلیت خرید اشتراک جدید\n\nوضعیت: ❌ غیرفعال\n\nاین پنل در لیست خرید اشتراک مخفی شد. کاربران فعلی همچنان می‌توانند تمدید کنند.", $sellKeyboard);
} elseif ($datain == "sellenable") {
    update("marzban_panel", "sell_enabled", "1", "name_panel", $user['Processing_value']);
    $sellKeyboard = json_encode([
        'inline_keyboard' => [
            [['text' => '✅ فعال (کلیک برای غیرفعال)', 'callback_data' => 'selldisable']]
        ]
    ]);
    Editmessagetext($from_id, $message_id, "🛒 قابلیت خرید اشتراک جدید\n\nوضعیت: ✅ فعال\n\nاین پنل در لیست خرید اشتراک نمایش داده می‌شود.", $sellKeyboard);
}
#----------------[ renew_mode toggle ]------------------#
if ($text == "🔄 حالت تمدید سرویس") {
    $panel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if (empty($panel['renew_mode'])) {
        update("marzban_panel", "renew_mode", "addvolume", "name_panel", $user['Processing_value']);
        $panel['renew_mode'] = "addvolume";
    }
    $isAdd = ($panel['renew_mode'] ?? 'addvolume') === 'addvolume';
    $renewModeKeyboard = json_encode([
        'inline_keyboard' => [
            [['text' => $isAdd ? '➕ جمع با باقی‌مانده (فعلی — کلیک برای تغییر)' : '🔃 جایگزینی کامل (فعلی — کلیک برای تغییر)', 'callback_data' => $isAdd ? 'renewreplace' : 'renewadd']]
        ]
    ]);
    sendmessage($from_id,
        "🔄 حالت تمدید سرویس\n\nوضعیت فعلی: " . ($isAdd ? '➕ جمع با حجم باقی‌مانده' : '🔃 جایگزینی کامل') .
        "\n\n<b>➕ جمع:</b> حجم جدید به حجم باقی‌مانده کاربر اضافه می‌شود.\n<b>🔃 جایگزینی:</b> حجم قبلی حذف و فقط حجم سرویس جدید جایگزین می‌شود.",
        $renewModeKeyboard, 'HTML');
}
if ($datain == "renewreplace") {
    update("marzban_panel", "renew_mode", "replaceVolume", "name_panel", $user['Processing_value']);
    $renewModeKeyboard = json_encode([
        'inline_keyboard' => [
            [['text' => '🔃 جایگزینی کامل (فعلی — کلیک برای تغییر)', 'callback_data' => 'renewadd']]
        ]
    ]);
    Editmessagetext($from_id, $message_id, "🔄 حالت تمدید سرویس\n\nوضعیت: 🔃 جایگزینی کامل\n\nاز این پس در تمدید سرویس، حجم قبلی کاربر حذف و فقط حجم خریداری‌شده جایگزین می‌شود.", $renewModeKeyboard);
} elseif ($datain == "renewadd") {
    update("marzban_panel", "renew_mode", "addvolume", "name_panel", $user['Processing_value']);
    $renewModeKeyboard = json_encode([
        'inline_keyboard' => [
            [['text' => '➕ جمع با باقی‌مانده (فعلی — کلیک برای تغییر)', 'callback_data' => 'renewreplace']]
        ]
    ]);
    Editmessagetext($from_id, $message_id, "🔄 حالت تمدید سرویس\n\nوضعیت: ➕ جمع با حجم باقی‌مانده\n\nاز این پس در تمدید سرویس، حجم جدید به حجم باقی‌مانده کاربر اضافه می‌شود.", $renewModeKeyboard);
}
#----------------[  view order user  ]------------------#
if ($text == "🛍 مشاهده سفارشات کاربر") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['ViewOrder'], $backadmin, 'HTML');
    step('GetIdAndOrdedrs', $from_id);
} elseif ($user['step'] == "GetIdAndOrdedrs") {
    if (!in_array($text, $users_ids)) {
        sendmessage($from_id, $textbotlang['Admin']['not-user'], $backadmin, 'HTML');
        return;
    }
    $OrderUsers = select("invoice", "*", "id_user", $text, "fetchAll");
    foreach ($OrderUsers as $OrderUser) {
        if (isset ($OrderUser['time_sell'])) {
            $datatime = $OrderUser['time_sell'];
        } else {
            $datatime = $textbotlang['Admin']['ManageUser']['dataorder'];
        }
        $text_order = "
🛒 شماره سفارش  :  <code>{$OrderUser['id_invoice']}</code>
🙍‍♂️ شناسه کاربر : <code>{$OrderUser['id_user']}</code>
👤 نام کاربری اشتراک :  <code>{$OrderUser['username']}</code> 
📍 لوکیشن سرویس :  {$OrderUser['Service_location']}
🛍 نام محصول :  {$OrderUser['name_product']}
💰 قیمت پرداختی سرویس : {$OrderUser[$x]} تومان
⚜️ حجم سرویس خریداری شده : {$OrderUser['Volume']}
⏳ زمان سرویس خریداری شده : {$OrderUser['Service_time']} روزه
📆 تاریخ خرید : $datatime
                ";
        sendmessage($from_id, $text_order, null, 'HTML');
    }
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['SendOrder'], $User_Services, 'HTML');
    step('home', $from_id);
}
#----------------[  remove Discount   ]------------------#
if ($text == "❌ حذف کد هدیه") {
    sendmessage($from_id, $textbotlang['Admin']['Discount']['RemoveCode'], $json_list_Discount_list_admin, 'HTML');
    step('remove-Discount', $from_id);
} elseif ($user['step'] == "remove-Discount") {
    if (!in_array($text, $code_Discount)) {
        sendmessage($from_id, $textbotlang['Admin']['Discount']['NotCode'], null, 'HTML');
        return;
    }
    $stmt = $pdo->prepare("DELETE FROM Discount WHERE code = ?");
    $stmt->bindParam(1, $text);
    $stmt->execute();
    sendmessage($from_id, $textbotlang['Admin']['Discount']['RemovedCode'], $shopkeyboard, 'HTML');
}
#----------------[  REMOVE protocol   ]------------------#
if ($text == "🗑 حذف پروتکل") {
    sendmessage($from_id, $textbotlang['Admin']['Protocol']['RemoveProtocol'], $keyboardprotocollist, 'HTML');
    step('removeprotocol', $from_id);
} elseif ($user['step'] == "removeprotocol") {
    if (!in_array($text, $protocoldata)) {
        sendmessage($from_id, $textbotlang['Admin']['Protocol']['invalidProtocol'], null, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['Protocol']['RemovedProtocol'], $keyboardadmin, 'HTML');
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(1, $text);
    $stmt->execute();
    step('home', $from_id);
}
if ($text == "❌ حذف سرویس کاربر") {
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['RemoveService'], $backadmin, 'HTML');
    step('removeservice', $from_id);
} elseif ($user['step'] == "removeservice") {
    $info_product = select("invoice", "*", "username", $text, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $info_product['Service_location'], "select");
    if ($marzban_list_get) {
        panelRemoveUserOrQueue((string)$marzban_list_get['name_panel'], (string)$text, (string)($info_product['id_user'] ?? ''));
    }
    $stmt = $pdo->prepare("DELETE FROM invoice WHERE username = ?");
    $stmt->bindParam(1, $text);
    $stmt->execute();
    sendmessage($from_id, $textbotlang['Admin']['ManageUser']['RemovedService'], $keyboardadmin, 'HTML');
    step('home', $from_id);
}
if ($text == "💡 روش ساخت نام کاربری") {
    $text_username = "⭕️ روش ساخت نام کاربری برای اکانت ها را از دکمه زیر انتخاب نمایید.
    
    ⚠️ در صورتی که کاربری نام کاربری نداشته باشه کلمه NOT_USERNAME جای نام کاربری اعمال خواهد شد.
    
    ⚠️ در صورتی که نام کاربری وجود داشته باشه یک عدد رندوم به نام کاربری اضافه خواهد شد";
    sendmessage($from_id, $text_username, $MethodUsername, 'HTML');
    step('updatemethodusername', $from_id);
} elseif ($user['step'] == "updatemethodusername") {
    update("marzban_panel", "MethodUsername", $text, "name_panel", $user['Processing_value']);
    sendmessage($from_id, $textbotlang['Admin']['AlgortimeUsername']['SaveData'], $keyboardadmin, 'HTML');
    if ($text == "متن دلخواه + عدد رندوم") {
        step('getnamecustom', $from_id);
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['customnamesend'], $backuser, 'HTML');
        return;
    }
    step('home', $from_id);
} elseif ($user['step'] == "getnamecustom") {
    if (!preg_match('/^\w{3,32}$/', $text)) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['invalidname'], $backadmin, 'html');
        return;
    }
    update("setting", "namecustome", $text);
    step('home', $from_id);
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['savedname'], $optionMarzban, 'HTML');
}
#----------------[  MANAGE PAYMENT   ]------------------#

if ($text == "💵 مالی") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $keyboardpaymentManage, 'HTML');
}
if ($text == "💳 تنظبمات درگاه آفلاین") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $CartManage, 'HTML');
}
if ($text == "💳 تنظیم شماره کارت") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "CartDescription", "select");
    $textcart = "💳 شماره کارت خود را ارسال کنید
    
    ⭕️ همراه با شماره کارت می توانید نام صاحب کارت هم ارسال نمایید.
    
    💳 شماره کارت فعلی شما : {$PaySetting['ValuePay']}";
    sendmessage($from_id, $textcart, $backadmin, 'HTML');
    step('changecard', $from_id);
} elseif ($user['step'] == "changecard") {
    sendmessage($from_id, $textbotlang['Admin']['SettingPayment']['Savacard'], $CartManage, 'HTML');
    update("PaySetting", "ValuePay", $text, "NamePay", "CartDescription");
    step('home', $from_id);
}
if ($text == "🔌 وضعیت درگاه آفلاین") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "Cartstatus", "select")['ValuePay'];
    $card_Status = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $PaySetting, 'callback_data' => $PaySetting],
            ],
        ]
    ]);
    sendmessage($from_id, $textbotlang['Admin']['Status']['cardTitle'], $card_Status, 'HTML');
}
if ($text == "🤖 تایید خودکار رسید") {
    sendmessage($from_id, cartAutoApproveSettingsText(), cartAutoApproveKeyboard(), 'HTML');
}
if ($datain == "oncard") {
    update("PaySetting", "ValuePay", "offcard", "NamePay", "Cartstatus");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['cardStatusOff'], null);
} elseif ($datain == "offcard") {
    update("PaySetting", "ValuePay", "oncard", "NamePay", "Cartstatus");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['cardStatuson'], null);
}
if ($datain == "cart_auto_approve_on") {
    update("PaySetting", "ValuePay", "on", "NamePay", "cart_auto_approve");
    Editmessagetext($from_id, $message_id, "🤖 تایید خودکار رسید کارت به کارت\n\nوضعیت: ✅ روشن", cartAutoApproveKeyboard());
} elseif ($datain == "cart_auto_approve_off") {
    update("PaySetting", "ValuePay", "off", "NamePay", "cart_auto_approve");
    Editmessagetext($from_id, $message_id, "🤖 تایید خودکار رسید کارت به کارت\n\nوضعیت: ❌ خاموش", cartAutoApproveKeyboard());
} elseif ($datain == "cart_auto_approve_all_two_on" || $datain == "cart_auto_approve_all_two_off") {
    setPaySettingValue("cart_auto_approve_all_two", $datain == "cart_auto_approve_all_two_on" ? "on" : "off");
    Editmessagetext($from_id, $message_id, cartAutoApproveSettingsText(), cartAutoApproveKeyboard());
}
if ($datain == "auto_approved_info") {
    telegram('answerCallbackQuery', [
        'callback_query_id' => $callback_query_id,
        'text' => 'این رسید قبلاً به‌صورت خودکار تایید شده است.',
        'show_alert' => false,
        'cache_time' => 5,
    ]);
}
if ($text == "💵 تنظیمات nowpayment") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $NowPaymentsManage, 'HTML');
}
if ($text == "🧩 api nowpayment") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "apinowpayment", "select")['ValuePay'];
    $textcart = "⚙️ api سایت nowpayments.io را ارسال نمایید
    
    api nowpayment :$PaySetting";
    sendmessage($from_id, $textcart, $backadmin, 'HTML');
    step('apinowpayment', $from_id);
} elseif ($user['step'] == "apinowpayment") {
    sendmessage($from_id, $textbotlang['Admin']['SettingnowPayment']['Savaapi'], $NowPaymentsManage, 'HTML');
    update("PaySetting", "ValuePay", $text, "NamePay", "apinowpayment");
    step('home', $from_id);
}
if ($text == "🔌 وضعیت درگاه nowpayments") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "nowpaymentstatus", "select")['ValuePay'];
    $now_Status = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $PaySetting, 'callback_data' => $PaySetting],
            ],
        ]
    ]);
    sendmessage($from_id, $textbotlang['Admin']['Status']['nowpaymentsTitle'], $now_Status, 'HTML');
}
if ($datain == "onnowpayment") {
    update("PaySetting", "ValuePay", "offnowpayment", "NamePay", "nowpaymentstatus");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['nowpaymentsStatusOff'], null);
} elseif ($datain == "offnowpayment") {
    update("PaySetting", "ValuePay", "onnowpayment", "NamePay", "nowpaymentstatus");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['nowpaymentsStatuson'], null);
}
if ($text == "💎 درگاه ارزی ریالی") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "digistatus", "select")['ValuePay'];
    $digi_Status = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $PaySetting, 'callback_data' => $PaySetting],
            ],
        ]
    ]);
    sendmessage($from_id, $textbotlang['Admin']['Status']['digiTitle'], $digi_Status, 'HTML');
}
if ($datain == "offdigi") {
    update("PaySetting", "ValuePay", "ondigi", "NamePay", "digistatus");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['digiStatuson'], null);
} elseif ($datain == "ondigi") {
    update("PaySetting", "ValuePay", "offdigi", "NamePay", "digistatus");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['digiStatusOff'], null);
}
if ($text == "🟡  درگاه زرین پال") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $zarinpal, 'HTML');
}
if ($text == "تنظیم مرچنت") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "merchant_id", "select");
    $textzarinpal = "💳 مرچنت کد خود را از زرین پال دریافت و در این قسمت وارد کنید
    
    مرچنت کد فعلی شما : {$PaySetting['ValuePay']}";
    sendmessage($from_id, $textzarinpal, $backadmin, 'HTML');
    step('merchant_id', $from_id);
} elseif ($user['step'] == "merchant_id") {
    sendmessage($from_id, $textbotlang['Admin']['SettingnowPayment']['Savaapi'], $zarinpal, 'HTML');
    update("PaySetting", "ValuePay", $text, "NamePay", "merchant_id");
    step('home', $from_id);
}
if ($text == "وضعیت درگاه زرین پال") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "statuszarinpal", "select")['ValuePay'];
    $zarinpal_Status = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $PaySetting, 'callback_data' => $PaySetting],
            ],
        ]
    ]);
    sendmessage($from_id, $textbotlang['Admin']['Status']['zarinpalTitle'], $zarinpal_Status, 'HTML');
}
if ($datain == "offzarinpal") {
    update("PaySetting", "ValuePay", "onzarinpal", "NamePay", "statuszarinpal");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['zarinpalStatuson'], null);
} elseif ($datain == "onzarinpal") {
    update("PaySetting", "ValuePay", "offzarinpal", "NamePay", "statuszarinpal");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['zarrinpalStatusOff'], null);
}
if ($text == "🔵 درگاه آقای پرداخت") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $aqayepardakht, 'HTML');
}
if ($text == "تنظیم مرچنت آقای پرداخت") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "merchant_id_aqayepardakht", "select");
    $textaqayepardakht = "💳 مرچنت کد خود را ازآقای پرداخت دریافت و در این قسمت وارد کنید
    
    مرچنت کد فعلی شما : {$PaySetting['ValuePay']}";
    sendmessage($from_id, $textaqayepardakht, $backadmin, 'HTML');
    step('merchant_id_aqayepardakht', $from_id);
} elseif ($user['step'] == "merchant_id_aqayepardakht") {
    sendmessage($from_id, $textbotlang['Admin']['SettingnowPayment']['Savaapi'], $aqayepardakht, 'HTML');
    update("PaySetting", "ValuePay", $text, "NamePay", "merchant_id_aqayepardakht");
    step('home', $from_id);
}
if ($text == "وضعیت درگاه آقای پرداخت") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "statusaqayepardakht", "select")['ValuePay'];
    $aqayepardakht_Status = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $PaySetting, 'callback_data' => $PaySetting],
            ],
        ]
    ]);
    sendmessage($from_id, $textbotlang['Admin']['Status']['aqayepardakhtTitle'], $aqayepardakht_Status, 'HTML');
}
if ($datain == "offaqayepardakht") {
    update("PaySetting", "ValuePay", "onaqayepardakht", "NamePay", "statusaqayepardakht");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['aqayepardakhtStatuson'], null);
} elseif ($datain == "onaqayepardakht") {
    update("PaySetting", "ValuePay", "offaqayepardakht", "NamePay", "statusaqayepardakht");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['aqayepardakhtStatusOff'], null);
}
if ($text == "✏️ مدیریت پنل") {
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['getloc'], $json_list_marzban_panel, 'HTML');
    step('GetLocationEdit', $from_id);
} elseif ($user['step'] == "GetLocationEdit") {
    $listpanel = select("marzban_panel", "*", "name_panel", $text, "select");
    update("user", "Processing_value", $text, "id", $from_id);
    if ($listpanel['type'] == "marzban") {
        sendmessage($from_id, $textbotlang['users']['selectoption'], $optionMarzban, 'HTML');
    } elseif ($listpanel['type'] == "x-ui_single") {
        sendmessage($from_id, $textbotlang['users']['selectoption'], $optionX_ui_single, 'HTML');
    }
    step('home', $from_id);
} elseif ($text == "✍️ نام پنل") {
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['GetNameNew'], $backadmin, 'HTML');
    step('GetNameNew', $from_id);
} elseif ($user['step'] == "GetNameNew") {
    $typepanel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($typepanel['type'] == "marzban") {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['ChangedNmaePanel'], $optionMarzban, 'HTML');
    } elseif ($typepanel['type'] == "x-ui_single") {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['ChangedNmaePanel'], $optionX_ui_single, 'HTML');
    }
    update("marzban_panel", "name_panel", $text, "name_panel", $user['Processing_value']);
    update("invoice", "Service_location", $text, "Service_location", $user['Processing_value']);
    update("product", "Location", $text, "Location", $user['Processing_value']);
    update("TestAccount", "Service_location", $text, "Service_location", $user['Processing_value']);
    update("user", "Processing_value", $text, "id", $from_id);
    step('home', $from_id);
} elseif ($text == "🔗 ویرایش آدرس پنل") {
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['geturlnew'], $backadmin, 'HTML');
    step('GeturlNew', $from_id);
} elseif ($user['step'] == "GeturlNew") {
    if (!filter_var($text, FILTER_VALIDATE_URL)) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['Invalid-domain'], $backadmin, 'HTML');
        return;
    }
    $typepanel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($typepanel['type'] == "marzban") {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['ChangedurlPanel'], $optionMarzban, 'HTML');
    } elseif ($typepanel['type'] == "x-ui_single") {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['ChangedurlPanel'], $optionX_ui_single, 'HTML');
    }
    update("marzban_panel", "url_panel", $text, "name_panel", $user['Processing_value']);
    step('home', $from_id);
} elseif ($text == "👤 ویرایش نام کاربری") {
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['getusernamenew'], $backadmin, 'HTML');
    step('GetusernameNew', $from_id);
} elseif ($user['step'] == "GetusernameNew") {
    $typepanel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($typepanel['type'] == "marzban") {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['ChangedusernamePanel'], $optionMarzban, 'HTML');
    } elseif ($typepanel['type'] == "x-ui_single") {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['ChangedusernamePanel'], $optionX_ui_single, 'HTML');
    }
    update("marzban_panel", "username_panel", $text, "name_panel", $user['Processing_value']);
    step('home', $from_id);
} elseif ($text == "🔐 ویرایش رمز عبور") {
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['getpasswordnew'], $backadmin, 'HTML');
    step('GetpaawordNew', $from_id);
} elseif ($user['step'] == "GetpaawordNew") {
    $typepanel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($typepanel['type'] == "marzban") {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['ChangedpasswordPanel'], $optionMarzban, 'HTML');
    } elseif ($typepanel['type'] == "x-ui_single") {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['ChangedpasswordPanel'], $optionX_ui_single, 'HTML');
    }
    update("marzban_panel", "password_panel", $text, "name_panel", $user['Processing_value']);
    step('home', $from_id);
} elseif ($text == "💎 تنظیم شناسه اینباند") {
    sendmessage($from_id, "📌 شناسه اینباندی که می خواهید کانفیگ از آن ساخته شود را ارسال نمایید.", $backadmin, 'HTML');
    step('getinboundiid', $from_id);
} elseif ($user['step'] == "getinboundiid") {
    sendmessage($from_id, "✅ شناسه اینباند با موفقیت ذخیره گردید", $optionX_ui_single, 'HTML');
    update("marzban_panel", "inboundid", $text, "name_panel", $user['Processing_value']);
    step('home', $from_id);
} elseif ($text == "🔗 دامنه لینک ساب") {
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['geturlnew'], $backadmin, 'HTML');
    step('GeturlNewx', $from_id);
} elseif ($user['step'] == "GeturlNewx") {
    if (!filter_var($text, FILTER_VALIDATE_URL)) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['Invalid-domain'], $backadmin, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['ChangedurlPanel'], $optionX_ui_single, 'HTML');
    update("marzban_panel", "linksubx", $text, "name_panel", $user['Processing_value']);
    step('home', $from_id);
// } elseif ($text == "⚙️ تنظیمات پروتکل") {
//     sendmessage($from_id, $textbotlang['Admin']['managepanel']['settingprotocol'], $keyboardprotocol, 'HTML');
// } elseif ($text == "vless") {
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $vless = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['vless'], 'callback_data' => $marzbanprotocol['vless']],
//             ],
//         ]
//     ]);

//     sendmessage($from_id, $textbotlang['Admin']['managepanel']['staatusprotocol'], $vless, 'HTML');
// } elseif ($datain == "onvless") {
//     update("marzban_panel", "vless", "offvless", "name_panel", $user['Processing_value']);
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $vless = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['vless'], 'callback_data' => $marzbanprotocol['vless']],
//             ],
//         ]
//     ]);
//     Editmessagetext($from_id, $message_id, $textbotlang['Admin']['managepanel']['onprotocol'], $vless);
// } elseif ($datain == "offvless") {
//     update("marzban_panel", "vless", "onvless", "name_panel", $user['Processing_value']);
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $vless = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['vless'], 'callback_data' => $marzbanprotocol['vless']],
//             ],
//         ]
//     ]);
//     Editmessagetext($from_id, $message_id, $textbotlang['Admin']['managepanel']['offprotocol'], $vless);
// } elseif ($text == "vmess") {
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $vmess = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['vmess'], 'callback_data' => $marzbanprotocol['vmess']],
//             ],
//         ]
//     ]);

//     sendmessage($from_id, $textbotlang['Admin']['managepanel']['staatusprotocol'], $vmess, 'HTML');
// } elseif ($datain == "onvmess") {
//     update("marzban_panel", "vmess", "offvmess", "name_panel", $user['Processing_value']);
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $vmess = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['vmess'], 'callback_data' => $marzbanprotocol['vmess']],
//             ],
//         ]
//     ]);
//     Editmessagetext($from_id, $message_id, $textbotlang['Admin']['managepanel']['onprotocol'], $vmess);
// } elseif ($datain == "offvmess") {
//     update("marzban_panel", "vmess", "onvmess", "name_panel", $user['Processing_value']);
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $vmess = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['vmess'], 'callback_data' => $marzbanprotocol['vmess']],
//             ],
//         ]
//     ]);
//     Editmessagetext($from_id, $message_id, $textbotlang['Admin']['managepanel']['offprotocol'], $vmess);
// } elseif ($text == "trojan") {
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $trojan = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['trojan'], 'callback_data' => $marzbanprotocol['trojan']],
//             ],
//         ]
//     ]);

//     sendmessage($from_id, $textbotlang['Admin']['managepanel']['staatusprotocol'], $trojan, 'HTML');
// } elseif ($datain == "ontrojan") {
//     update("marzban_panel", "trojan", "offtrojan", "name_panel", $user['Processing_value']);
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $trojan = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['trojan'], 'callback_data' => $marzbanprotocol['trojan']],
//             ],
//         ]
//     ]);
//     Editmessagetext($from_id, $message_id, $textbotlang['Admin']['managepanel']['onprotocol'], $trojan);
// } elseif ($datain == "offtrojan") {
//     update("marzban_panel", "trojan", "ontrojan", "name_panel", $user['Processing_value']);
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $trojan = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['trojan'], 'callback_data' => $marzbanprotocol['trojan']],
//             ],
//         ]
//     ]);
//     Editmessagetext($from_id, $message_id, $textbotlang['Admin']['managepanel']['offprotocol'], $trojan);
// } elseif ($text == "shadowsocks") {
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $shadowsocks = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['shadowsocks'], 'callback_data' => $marzbanprotocol['shadowsocks']],
//             ],
//         ]
//     ]);

//     sendmessage($from_id, $textbotlang['Admin']['managepanel']['staatusprotocol'], $shadowsocks, 'HTML');
// } elseif ($datain == "onshadowsocks") {
//     update("marzban_panel", "shadowsocks", "offshadowsocks", "name_panel", $user['Processing_value']);
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $shadowsocks = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['shadowsocks'], 'callback_data' => $marzbanprotocol['shadowsocks']],
//             ],
//         ]
//     ]);
//     Editmessagetext($from_id, $message_id, $textbotlang['Admin']['managepanel']['onprotocol'], $shadowsocks);
// } elseif ($datain == "offshadowsocks") {
//     update("marzban_panel", "shadowsocks", "onshadowsocks", "name_panel", $user['Processing_value']);
//     $marzbanprotocol = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
//     $shadowsocks = json_encode([
//         'inline_keyboard' => [
//             [
//                 ['text' => $marzbanprotocol['shadowsocks'], 'callback_data' => $marzbanprotocol['shadowsocks']],
//             ],
//         ]
//     ]);
//     Editmessagetext($from_id, $message_id, $textbotlang['Admin']['managepanel']['offprotocol'], $shadowsocks);
} elseif ($text == "⚙️ تنظیمات پروتکل") {
    $textsetprotocol = "📌 برای تنظیم اینباند  و پروتکل باید یک کانفیگ در پنل خود ساخته و  پروتکل و اینباند هایی که میخواهید فعال باشند. را داخل پنل فعال کرده و نام کاربری کانفیگ را ارسال نمایید
    
⚠️ در صورتی که ادمین غیرسودو هستید بجای ارسال نام کاربری  یک لینک ساب ارسال نمایید";
    sendmessage($from_id, $textsetprotocol, $backadmin, 'HTML');
    step("setinboundandprotocol",$from_id);
}elseif($user['step'] == "setinboundandprotocol"){
    if (filter_var($text, FILTER_VALIDATE_URL)) {
        $data = json_decode(outputlunk("$text/info"),true);
        if(!isset($data['proxies'])){
            sendmessage($from_id, "❌ لینک ساب نامعتبر است", null, 'html');
            return;
        }
        $DataUserOut = $data;
    }else{
        $DataUserOut = getuser($text,$user['Processing_value']);
    }
    if ((isset($DataUserOut['msg']) && $DataUserOut['msg'] == "User not found") or !isset($DataUserOut['proxies'])) {
        sendmessage($from_id,$textbotlang['users']['stateus']['usernotfound'], null, 'html');
        return;
    }
    foreach ($DataUserOut['proxies'] as $key => &$value){
        if($key == "shadowsocks"){
            unset($DataUserOut['proxies'][$key]['password']);
        }
        elseif($key == "trojan"){
            unset($DataUserOut['proxies'][$key]['password']);
        }
        else{
            unset($DataUserOut['proxies'][$key]['id']);
        }
        if(count($DataUserOut['proxies'][$key]) == 0){
            $DataUserOut['proxies'][$key] = new stdClass();
        }
    }
    update("marzban_panel","inbounds",json_encode($DataUserOut['inbounds']),"name_panel",$user['Processing_value']);
    update("marzban_panel","proxies",json_encode($DataUserOut['proxies']),"name_panel",$user['Processing_value']);
    sendmessage($from_id, "✅ اینباند و پروتکل های شما با موفقیت تنظیم گردیدند.", $optionMarzban, 'HTML');
    step("home",$from_id);
} elseif ($user['step'] == "GetpaawordNew") {
    sendmessage($from_id, $textbotlang['Admin']['managepanel']['ChangedpasswordPanel'], $optionMarzban, 'HTML');
    update("marzban_panel", "password_panel", $text, "name_panel", $user['Processing_value']);
    step('home', $from_id);
}
if ($text == "❌ حذف پنل") {
    $typepanel = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($typepanel['type'] == "marzban") {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['RemovedPanel'], $optionMarzban, 'HTML');
    } elseif ($typepanel['type'] == "x-ui_single") {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['RemovedPanel'], $optionX_ui_single, 'HTML');
    }
    $stmt = $pdo->prepare("DELETE FROM marzban_panel WHERE name_panel = ?");
    $stmt->bindParam(1, $user['Processing_value']);
    $stmt->execute();
}
if ($text == "➕ تنظیم قیمت حجم اضافه") {
    sendmessage($from_id, $textbotlang['users']['Extra_volume']['SetPrice'] . $setting['Extra_volume'], $backadmin, 'HTML');
    step('GetPriceExtra', $from_id);
} elseif ($user['step'] == "GetPriceExtra") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Balance']['Invalidprice'], $backadmin, 'HTML');
        return;
    }
    update("setting", "Extra_volume", $text);
    sendmessage($from_id, $textbotlang['users']['Extra_volume']['ChangedPrice'], $shopkeyboard, 'HTML');
    step('home', $from_id);
}
#-------------------------#
if ($text == "👥 شارژ همگانی") {
    sendmessage($from_id, $textbotlang['Admin']['Balance']['addallbalance'], $backadmin, 'HTML');
    step('add_Balance_all', $from_id);
} elseif ($user['step'] == "add_Balance_all") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Balance']['Invalidprice'], $backadmin, 'HTML');
        return;
    }
    sendmessage($from_id, $textbotlang['Admin']['Balance']['AddBalanceUsers'], $User_Services, 'HTML');
    $Balance_user = select("user", "*", null, null, "fetchAll");
    foreach ($Balance_user as $balance) {
        $Balance_add_user = $balance['Balance'] + $text;
        update("user", "Balance", $Balance_add_user, "id", $balance['id']);
    }
    step('home', $from_id);
}
if ($text == "🔴 درگاه پرفکت مانی") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $perfectmoneykeyboard, 'HTML');
} elseif ($text == "تنظیم شماره اکانت") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "perfectmoney_AccountID", "select")['ValuePay'];
    sendmessage($from_id, "⭕️ شماره اکانت پرفکت مانی خود را ارسال کنید
    مثال : 93293828
    شماره اکانت فعلی : $PaySetting", $backadmin, 'HTML');
    step('setnumberaccount', $from_id);
} elseif ($user['step'] == "setnumberaccount") {
    sendmessage($from_id, $textbotlang['Admin']['perfectmoney']['setnumberacount'], $perfectmoneykeyboard, 'HTML');
    update("PaySetting", "ValuePay", $text, "NamePay", "perfectmoney_AccountID");
    step('home', $from_id);
}
if ($text == "تنظیم شماره کیف پول") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "perfectmoney_Payer_Account", "select")['ValuePay'];
    sendmessage($from_id, "⭕️ شماره کیف پولی که میخواهید ووچر پرفکت مانی به آن واریز شود را ارسال کنید 
    مثال : u234082394
    شماره کیف پول فعلی : $PaySetting", $backadmin, 'HTML');
    step('perfectmoney_Payer_Account', $from_id);
} elseif ($user['step'] == "perfectmoney_Payer_Account") {
    sendmessage($from_id, $textbotlang['Admin']['perfectmoney']['setnumberacount'], $perfectmoneykeyboard, 'HTML');
    update("PaySetting", "ValuePay", $text, "NamePay", "perfectmoney_Payer_Account");
    step('home', $from_id);
}
if ($text == "تنظیم رمز اکانت") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "perfectmoney_PassPhrase", "select")['ValuePay'];
    sendmessage($from_id, "⭕️ رمز اکانت پرفکت مانی خود را ارسال کنید
    رمز عبور فعلی : $PaySetting", $backadmin, 'HTML');
    step('perfectmoney_PassPhrase', $from_id);
} elseif ($user['step'] == "perfectmoney_PassPhrase") {
    sendmessage($from_id, $textbotlang['Admin']['perfectmoney']['setnumberacount'], $perfectmoneykeyboard, 'HTML');
    update("PaySetting", "ValuePay", $text, "NamePay", "perfectmoney_PassPhrase");
    step('home', $from_id);
}
if ($text == "وضعیت پرفکت مانی") {
    $PaySetting = select("PaySetting", "ValuePay", "NamePay", "status_perfectmoney", "select")['ValuePay'];
    $status_perfectmoney = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $PaySetting, 'callback_data' => $PaySetting],
            ],
        ]
    ]);
    sendmessage($from_id, $textbotlang['Admin']['Status']['perfectmoneyTitle'], $status_perfectmoney, 'HTML');
}
if ($datain == "offperfectmoney") {
    update("PaySetting", "ValuePay", "onperfectmoney", "NamePay", "status_perfectmoney");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['perfectmoneyStatuson'], null);
} elseif ($datain == "onperfectmoney") {
    update("PaySetting", "ValuePay", "offperfectmoney", "NamePay", "status_perfectmoney");
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['perfectmoneyStatusOff'], null);
}
if ($text == "🎁 ساخت کد تخفیف") {
    sendmessage($from_id, $textbotlang['Admin']['Discountsell']['GetCode'], $backadmin, 'HTML');
    step('get_codesell', $from_id);
} elseif ($user['step'] == "get_codesell") {
    if (!preg_match('/^[A-Za-z]+$/', $text)) {
        sendmessage($from_id, $textbotlang['Admin']['Discount']['ErrorCode'], null, 'HTML');
        return;
    }
    $values = "0";
    $stmt = $pdo->prepare("INSERT INTO DiscountSell (codeDiscount, usedDiscount, price, limitDiscount, usefirst) VALUES (?, ?, ?, ?,?)");
    $stmt->bindParam(1, $text);
    $stmt->bindParam(2, $values);
    $stmt->bindParam(3, $values);
    $stmt->bindParam(4, $values);
    $stmt->bindParam(5, $values);
    $stmt->execute();

    sendmessage($from_id, $textbotlang['Admin']['Discount']['PriceCodesell'], null, 'HTML');
    step('get_price_codesell', $from_id);
    update("user", "Processing_value", $text, "id", $from_id);
} elseif ($user['step'] == "get_price_codesell") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Balance']['Invalidprice'], $backadmin, 'HTML');
        return;
    }
    update("DiscountSell", "price", $text, "codeDiscount", $user['Processing_value']);
    sendmessage($from_id, $textbotlang['Admin']['Discountsell']['getlimit'], $backadmin, 'HTML');
    step('getlimitcode', $from_id);
} elseif ($user['step'] == "getlimitcode") {
    update("DiscountSell", "limitDiscount", $text, "codeDiscount", $user['Processing_value']);
    sendmessage($from_id, "📌 نوع کد تخفیف را مشخص کنید
0 : همه خرید ها
1 : خرید اول
3 : فقط کاربرانی که قبلا خرید داشته‌اند و الان اشتراک فعال ندارند", $backadmin, 'HTML');
    step('getusefirst', $from_id);
} elseif ($user['step'] == "getusefirst") {
    if (!in_array($text, ['0', '1', '3'], true)) {
        sendmessage($from_id, "❌ مقدار نامعتبر است
0 : همه خرید ها
1 : خرید اول
3 : فقط کاربرانی که قبلا خرید داشته‌اند و الان اشتراک فعال ندارند", $backadmin, 'HTML');
        return;
    }
    update("DiscountSell", "usefirst", $text, "codeDiscount", $user['Processing_value']);
    sendmessage($from_id, $textbotlang['Admin']['Discount']['SaveCode'], $keyboardadmin, 'HTML');
    step('home', $from_id);
}
if ($text == "❌ حذف کد تخفیف") {
    sendmessage($from_id, $textbotlang['Admin']['Discount']['RemoveCode'], $json_list_Discount_list_admin_sell, 'HTML');
    step('remove-Discountsell', $from_id);
} elseif ($user['step'] == "remove-Discountsell") {
    if (!in_array($text, $SellDiscount)) {
        sendmessage($from_id, $textbotlang['Admin']['Discount']['NotCode'], null, 'HTML');
        return;
    }
    $stmt = $pdo->prepare("DELETE FROM DiscountSell WHERE codeDiscount = ?");
    $stmt->bindParam(1, $text);
    $stmt->execute();
    sendmessage($from_id, $textbotlang['Admin']['Discount']['RemovedCode'], $shopkeyboard, 'HTML');
    step('home', $from_id);
}
if ($text == "👥 تنظیمات زیر مجموعه گیری") {
    sendmessage($from_id, $textbotlang['users']['selectoption'], $affiliates, 'HTML');
} elseif ($text == "🎁 وضعیت زیرمجموعه گیری") {
    $affiliatesvalue = select("affiliates", "*", null, null, "select")['affiliatesstatus'];
    $keyboardaffiliates = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $affiliatesvalue, 'callback_data' => $affiliatesvalue],
            ],
        ]
    ]);
    sendmessage($from_id, $textbotlang['Admin']['Status']['affiliates'], $keyboardaffiliates, 'HTML');
} elseif ($datain == "onaffiliates") {
    update("affiliates", "affiliatesstatus", "offaffiliates");
    $affiliatesvalue = select("affiliates", "*", null, null, "select")['affiliatesstatus'];
    $keyboardaffiliates = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $affiliatesvalue, 'callback_data' => $affiliatesvalue],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['affiliatesStatusOff'], $keyboardaffiliates);
} elseif ($datain == "offaffiliates") {
    update("affiliates", "affiliatesstatus", "onaffiliates");
    $affiliatesvalue = select("affiliates", "*", null, null, "select")['affiliatesstatus'];
    $keyboardaffiliates = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $affiliatesvalue, 'callback_data' => $affiliatesvalue],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['affiliatesStatuson'], $keyboardaffiliates);
}
if ($text == "🧮 تنظیم درصد زیرمجموعه") {
    sendmessage($from_id, $textbotlang['users']['affiliates']['setpercentage'], $backadmin, 'HTML');
    step('setpercentage', $from_id);
} elseif ($user['step'] == "setpercentage") {
    sendmessage($from_id, $textbotlang['users']['affiliates']['changedpercentage'], $affiliates, 'HTML');
    update("affiliates", "affiliatespercentage", $text);
    step('home', $from_id);
} elseif ($text == "🏞 تنظیم بنر زیرمجموعه گیری") {
    sendmessage($from_id, $textbotlang['users']['affiliates']['banner'], $backadmin, 'HTML');
    step('setbanner', $from_id);
} elseif ($user['step'] == "setbanner") {
    if (!$photo) {
        sendmessage($from_id, $textbotlang['users']['affiliates']['invalidbanner'], $backadmin, 'HTML');
        return;
    }
    update("affiliates", "description", $caption);
    update("affiliates", "id_media", $photoid);
    sendmessage($from_id, $textbotlang['users']['affiliates']['insertbanner'], $affiliates, 'HTML');
    step('home', $from_id);
} elseif ($text == "🎁 پورسانت بعد از خرید") {
    $marzbancommission = select("affiliates", "*", null, null, "select");
    $keyboardcommission = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $marzbancommission['status_commission'], 'callback_data' => $marzbancommission['status_commission']],
            ],
        ]
    ]);
    sendmessage($from_id, $textbotlang['Admin']['Status']['commission'], $keyboardcommission, 'HTML');
} elseif ($datain == "oncommission") {
    update("affiliates", "status_commission", "offcommission");
    $marzbancommission = select("affiliates", "*", null, null, "select");
    $keyboardcommission = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $marzbancommission['status_commission'], 'callback_data' => $marzbancommission['status_commission']],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['commissionStatusOff'], $keyboardcommission);
} elseif ($datain == "offcommission") {
    update("affiliates", "status_commission", "oncommission");
    $marzbancommission = select("affiliates", "*", null, null, "select");
    $keyboardcommission = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $marzbancommission['status_commission'], 'callback_data' => $marzbancommission['status_commission']],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['commissionStatuson'], $keyboardcommission);
} elseif ($text == "🎁 دریافت هدیه") {
    $marzbanDiscountaffiliates = select("affiliates", "*", null, null, "select");
    $keyboardDiscountaffiliates = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $marzbanDiscountaffiliates['Discount'], 'callback_data' => $marzbanDiscountaffiliates['Discount']],
            ],
        ]
    ]);
    sendmessage($from_id, $textbotlang['Admin']['Status']['Discountaffiliates'], $keyboardDiscountaffiliates, 'HTML');
} elseif ($datain == "onDiscountaffiliates") {
    update("affiliates", "Discount", "offDiscountaffiliates");
    $marzbanDiscountaffiliates = select("affiliates", "*", null, null, "select");
    $keyboardDiscountaffiliates = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $marzbanDiscountaffiliates['Discount'], 'callback_data' => $marzbanDiscountaffiliates['Discount']],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['DiscountaffiliatesStatusOff'], $keyboardDiscountaffiliates);
} elseif ($datain == "offDiscountaffiliates") {
    update("affiliates", "Discount", "onDiscountaffiliates");
    $marzbanDiscountaffiliates = select("affiliates", "*", null, null, "select");
    $keyboardDiscountaffiliates = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $marzbanDiscountaffiliates['Discount'], 'callback_data' => $marzbanDiscountaffiliates['Discount']],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['Admin']['Status']['DiscountaffiliatesStatuson'], $keyboardDiscountaffiliates);
}
if ($text == "🌟 مبلغ هدیه استارت") {
    sendmessage($from_id, $textbotlang['users']['affiliates']['priceDiscount'], $backadmin, 'HTML');
    step('getdiscont', $from_id);
} elseif ($user['step'] == "getdiscont") {
    sendmessage($from_id, $textbotlang['users']['affiliates']['changedpriceDiscount'], $affiliates, 'HTML');
    update("affiliates", "price_Discount", $text);
    step('home', $from_id);
} elseif (preg_match('/rejectremoceserviceadmin-(\w+)/', $datain, $dataget)) {
    $usernamepanel = $dataget[1];
    $requestcheck = select("cancel_service", "*", "username", $usernamepanel, "select");
    if ($requestcheck['status'] == "accept" || $requestcheck['status'] == "reject") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => "این درخواست توسط ادمین دیگری بررسی شده است",
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
        return;
    }
    step("descriptionsrequsts", $from_id);
    update("user", "Processing_value", $usernamepanel, "id", $from_id);
    sendmessage($from_id, "📌 درخواست رد کردن حذف با موفقیت ثبت شد دلیل عدم تایید را ارسال کنید", $backuser, 'HTML');

} elseif ($user['step'] == "descriptionsrequsts") {
    sendmessage($from_id, "✅ با موفقیت ثبت گردید", $keyboardadmin, 'HTML');
    $nameloc = select("invoice", "*", "username", $user['Processing_value'], "select");
    update("cancel_service", "status", "reject", "username", $user['Processing_value']);
    update("cancel_service", "description", $text, "username", $user['Processing_value']);
    step("home", $from_id);
    sendmessage($nameloc['id_user'], "❌ کاربری گرامی درخواست حذف شما با نام کاربری  {$user['Processing_value']} موافقت نگردید.
            
            دلیل عدم تایید : $text", null, 'HTML');

} elseif (preg_match('/remoceserviceadmin-(\w+)/', $datain, $dataget)) {
    $username = $dataget[1];
    $requestcheck = select("cancel_service", "*", "username", $username, "select");
    if ($requestcheck['status'] == "accept" || $requestcheck['status'] == "reject") {
        telegram('answerCallbackQuery', array(
            'callback_query_id' => $callback_query_id,
            'text' => "این درخواست توسط ادمین دیگری بررسی شده است",
            'show_alert' => true,
            'cache_time' => 5,
        )
        );
        return;
    }
    step("getpricerequests", $from_id);
    update("user", "Processing_value", $username, "id", $from_id);
    sendmessage($from_id, "💰 مقدار مبلغی که میخواهید به موجودی کاربر اضافه شود را ارسال کنید.", $backuser, 'HTML');

} elseif ($user['step'] == "getpricerequests") {
    if (!ctype_digit($text)) {
        sendmessage($from_id, "⭕️ ورودی نا معتبر", null, 'HTML');
    }
    $nameloc = select("invoice", "*", "username", $user['Processing_value'], "select");
    if ($nameloc[$x] < $text) {
        sendmessage($from_id, "❌ مبلغ بازگشتی بزرگ تر از مبلغ محصول است!", $backuser, 'HTML');
        return;
    }
    sendmessage($from_id, "✅ با موفقیت ثبت گردید", $keyboardadmin, 'HTML');
    step("home", $from_id);
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    if ($marzban_list_get) {
        panelRemoveUserOrQueue((string)$marzban_list_get['name_panel'], (string)$user['Processing_value'], (string)($nameloc['id_user'] ?? ''));
    }
    update("cancel_service", "status", "accept", "username", $user['Processing_value']);
    update("invoice", "status", "removedbyadmin", "username", $user['Processing_value']);
    step("home", $from_id);
    sendmessage($nameloc['id_user'], "✅ کاربری گرامی درخواست حذف شما با نام کاربری  {$user['Processing_value']} موافقت گردید.", null, 'HTML');
    $pricecancel = number_format(intval($text));
    if (intval($text) != 0) {
        // افزایش اتمی موجودی تا با پرداخت هم‌زمان تداخل نکند
        $pdo->prepare("UPDATE user SET Balance = Balance + ? WHERE id = ?")->execute([intval($text), $nameloc['id_user']]);
        sendmessage($nameloc['id_user'], "💰کاربر گرامی مبلغ $pricecancel تومان به موجودی شما اضافه گردید.", null, 'HTML');
    }
    $text_report = "⭕️ یک ادمین سرویس کاربر که درخواست حذف داشت را تایید کرد
            
            اطلاعات کاربر تایید کننده  : 
            
            🪪 آیدی عددی : <code>$from_id</code>
            💰 مبلغ بازگشتی : $pricecancel تومان
            👤 نام کاربری : $username
            آیدی عددی درخواست کننده کنسل کردن : {$nameloc['id_user']}";
if (!empty($setting['Channel_Report'])) {
        sendmessage($setting['Channel_Report'], $text_report, null, 'HTML');
    }
}

if ($connect instanceof mysqli) {
    $connect->close();
}
