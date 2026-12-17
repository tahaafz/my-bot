<?php
// سیستم رزرو خرید/تمدید
// وقتی کاربر موجودی کافی برای خرید یا تمدید ندارد، سفارش او رزرو می‌شود و پس از
// شارژ کیف پول (از هر روشی: کارت به کارت، درگاه، کد هدیه، شارژ توسط ادمین) خودکار انجام می‌شود.
//
// این فایل هم از index.php و هم از وب‌هوک‌های پرداخت (payment/*) فراخوانی می‌شود،
// پس فقط به config / botapi / functions / panels / text وابسته است و به متغیرهای
// درخواست تلگرام ($from_id، $user، $keyboard و ...) وابسته نیست.

require_once __DIR__ . '/botapi.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/jdf.php';
require_once __DIR__ . '/panels.php';
require_once __DIR__ . '/text.php';
require_once __DIR__ . '/vendor/autoload.php';

const RESERVATION_TTL_SECONDS = 86400; // رزرو بعد از ۲۴ ساعت منقضی می‌شود

function reservationEnsureTable(): void
{
    global $pdo;
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS reservation (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_user VARCHAR(64) NOT NULL,
        type VARCHAR(16) NOT NULL,
        price BIGINT NOT NULL,
        payload TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'pending',
        note TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
        created_at INT NOT NULL,
        updated_at INT NOT NULL,
        KEY idx_user_status (id_user, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_bin");
    $done = true;
}

function reservationSetStatus(int $id, string $status, ?string $note = null, ?string $fromStatus = null): bool
{
    global $pdo;
    reservationEnsureTable();
    $sql = "UPDATE reservation SET status = ?, note = COALESCE(?, note), updated_at = ? WHERE id = ?";
    $params = [$status, $note, time(), $id];
    if ($fromStatus !== null) {
        $sql .= " AND status = ?";
        $params[] = $fromStatus;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount() > 0;
}

// رزرو فعال کاربر را برمی‌گرداند (و رزروهای منقضی‌شده را منقضی علامت می‌زند)
function reservationPendingForUser(string $userId): ?array
{
    global $pdo;
    reservationEnsureTable();
    $pdo->prepare("UPDATE reservation SET status = 'expired', updated_at = ? WHERE id_user = ? AND status = 'pending' AND created_at < ?")
        ->execute([time(), $userId, time() - RESERVATION_TTL_SECONDS]);
    $stmt = $pdo->prepare("SELECT * FROM reservation WHERE id_user = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function userHasPendingReservation(string $userId): bool
{
    try {
        return reservationPendingForUser($userId) !== null;
    } catch (Throwable $e) {
        error_log('reservation check failed: ' . $e->getMessage());
        return false;
    }
}

function reservationCreate(string $userId, string $type, int $price, array $payload): int
{
    global $pdo;
    reservationEnsureTable();
    // هر کاربر فقط یک رزرو فعال دارد؛ رزرو قبلی جایگزین می‌شود
    $pdo->prepare("UPDATE reservation SET status = 'replaced', updated_at = ? WHERE id_user = ? AND status = 'pending'")
        ->execute([time(), $userId]);
    $stmt = $pdo->prepare("INSERT INTO reservation (id_user, type, price, payload, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'pending', ?, ?)");
    $now = time();
    $stmt->execute([$userId, $type, $price, json_encode($payload, JSON_UNESCAPED_UNICODE), $now, $now]);
    return (int)$pdo->lastInsertId();
}

// پیام «موجودی کافی نیست» (همان پیام قبلی، بدون تغییر) + ثبت بی‌صدای انتخاب کاربر
// تا بعد از شارژ کیف پول خودکار انجام شود
function reservationCreateAndNotify(array $userRow, string $type, int $price, array $payload): void
{
    $userId = (string)$userRow['id'];
    try {
        reservationCreate($userId, $type, $price, $payload);
    } catch (Throwable $e) {
        error_log('reservation create failed: ' . $e->getMessage());
    }
    $minimumChargeFormatted = number_format(function_exists('walletChargeMinimum') ? walletChargeMinimum($userRow) : 150000);
    $confirmRenewKeyboard = json_encode([
        'inline_keyboard' => [
            [['text' => '✅ متوجه شدم، ادامه می‌دهم', 'callback_data' => 'confirm_wallet_charge_order']],
            [['text' => '🏠 بازگشت به منوی اصلی', 'callback_data' => 'backuser']],
        ]
    ]);
    sendmessage($userId, "🚨 موجودی حساب کاربری شما کافی نمی‌باشد.\n\n⚠️ <b>توجه:</b>\nبه دلیل محدودیت بانکی، امکان شارژ کیف پول به مبلغ کمتر از <b>{$minimumChargeFormatted} تومان</b> وجود ندارد.\n\nبرای شارژ کیف پول روی دکمه زیر کلیک کنید:", $confirmRenewKeyboard, 'HTML');
}

// وقتی کاربر خودش همان خرید/تمدید را مستقیم انجام می‌دهد، رزرو مشابه کنار گذاشته می‌شود
// تا بعد از شارژ بعدی دوباره اجرا نشود
function reservationClearPending(string $userId, $type, ?string $serviceUsername = null): void
{
    global $pdo;
    try {
        reservationEnsureTable();
        $types = (array)$type;
        $in = implode(',', array_fill(0, count($types), '?'));
        $stmt = $pdo->prepare("SELECT id, payload FROM reservation WHERE id_user = ? AND type IN ($in) AND status = 'pending'");
        $stmt->execute(array_merge([$userId], $types));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $payload = json_decode((string)$row['payload'], true) ?: [];
            if ($serviceUsername !== null && (string)($payload['username'] ?? '') !== $serviceUsername) {
                continue;
            }
            reservationSetStatus((int)$row['id'], 'replaced', null, 'pending');
        }
    } catch (Throwable $e) {
        error_log('reservationClearPending failed: ' . $e->getMessage());
    }
}

// کسر اتمیک موجودی؛ فقط اگر موجودی کافی باشد
function reservationChargeBalance(string $userId, int $price): bool
{
    global $pdo;
    $stmt = $pdo->prepare("UPDATE user SET Balance = Balance - :p WHERE id = :id AND Balance >= :min");
    $stmt->execute([':p' => $price, ':id' => $userId, ':min' => $price]);
    return $stmt->rowCount() > 0;
}

function reservationRefundBalance(string $userId, int $price): void
{
    global $pdo;
    $pdo->prepare("UPDATE user SET Balance = Balance + :p WHERE id = :id")->execute([':p' => $price, ':id' => $userId]);
}

// بعد از هر شارژ کیف پول صدا زده می‌شود
function processPendingReservation($userId): void
{
    $userId = (string)$userId;
    if ($userId === '' || $userId === '0') {
        return;
    }
    try {
        $reservation = reservationPendingForUser($userId);
        if (!$reservation) {
            return;
        }
        $reservationId = (int)$reservation['id'];
        $price = (int)$reservation['price'];
        $userRow = select("user", "*", "id", $userId, "select");
        if (!$userRow) {
            return;
        }
        $balance = (int)$userRow['Balance'];
        if ($balance < $price) {
            // هنوز کافی نیست؛ رزرو می‌ماند تا شارژ بعدی
            return;
        }
        // قفل رزرو تا دو بار اجرا نشود
        if (!reservationSetStatus($reservationId, 'processing', null, 'pending')) {
            return;
        }
        $payload = json_decode((string)$reservation['payload'], true) ?: [];
        if ($reservation['type'] === 'renew') {
            $result = reservationRunRenew($userRow, $price, $payload);
        } elseif ($reservation['type'] === 'renew_deferred') {
            $result = reservationRunDeferred($userRow, $price, $payload, $reservationId);
            if ($result['ok']) {
                return; // ردیف به وضعیت queued رفته است
            }
        } elseif ($reservation['type'] === 'buy') {
            $result = reservationRunBuy($userRow, $price, $payload);
        } else {
            $result = ['ok' => false, 'reason' => 'نوع رزرو نامعتبر'];
        }
        if ($result['ok']) {
            reservationSetStatus($reservationId, 'done');
            return;
        }
        if (!empty($result['retry'])) {
            // موجودی در لحظه‌ی کسر کافی نبود؛ رزرو را دوباره فعال می‌کنیم
            reservationSetStatus($reservationId, 'pending');
            return;
        }
        reservationSetStatus($reservationId, 'failed', (string)($result['reason'] ?? ''));
    } catch (Throwable $e) {
        error_log('processPendingReservation failed for ' . $userId . ': ' . $e->getMessage());
    }
}

function reservationRunRenew(array $userRow, int $price, array $payload): array
{
    global $pdo;
    $userId = (string)$userRow['id'];
    $serviceUsername = (string)($payload['username'] ?? '');
    $codeProduct = (string)($payload['code_product'] ?? '');
    $invoice = select("invoice", "*", "username", $serviceUsername, "select");
    if (!$invoice || (string)($invoice['id_user'] ?? '') !== $userId) {
        return ['ok' => false, 'reason' => 'سرویس مورد نظر یافت نشد'];
    }
    $panel = select("marzban_panel", "*", "name_panel", $invoice['Service_location'], "select");
    if (!$panel || (int)($panel['status'] ?? 1) !== 1) {
        return ['ok' => false, 'reason' => 'سرور این سرویس در حال حاضر در دسترس نیست'];
    }
    $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :Location OR location = '/all') AND code_product = :code_product LIMIT 1");
    $stmt->execute([':Location' => $invoice['Service_location'], ':code_product' => $codeProduct]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$product) {
        return ['ok' => false, 'reason' => 'محصول تمدید دیگر موجود نیست'];
    }
    if (!reservationChargeBalance($userId, $price)) {
        return ['ok' => false, 'retry' => true];
    }
    // دکمه‌ی تایید قبلی دیگر نباید دوباره تمدید کند
    update("user", "Processing_value_one", "none", "id", $userId);
    $ok = performServiceRenewal($userRow, $invoice, $product, $panel, $price);
    // در صورت خطای پنل، تمدید در صف تلاش دوباره رفته و به کاربر اطلاع داده شده است
    return $ok ? ['ok' => true] : ['ok' => false, 'reason' => 'خطا در تمدید از سمت پنل', 'notified' => true];
}

function reservationRunBuy(array $userRow, int $price, array $payload): array
{
    global $pdo;
    $userId = (string)$userRow['id'];
    $location = (string)($payload['location'] ?? '');
    $codeProduct = (string)($payload['code_product'] ?? '');
    $panel = select("marzban_panel", "*", "name_panel", $location, "select");
    if (!$panel || (int)($panel['status'] ?? 1) !== 1 || (string)($panel['sell_enabled'] ?? '1') !== '1') {
        return ['ok' => false, 'reason' => 'این سرور فعلاً برای خرید در دسترس نیست'];
    }
    $stmt = $pdo->prepare("SELECT * FROM product WHERE code_product = :code AND (location = :loc1 OR location = '/all') LIMIT 1");
    $stmt->execute([':code' => $codeProduct, ':loc1' => $location]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$product) {
        return ['ok' => false, 'reason' => 'محصول انتخابی دیگر موجود نیست'];
    }
    $discountCode = (string)($payload['discount_code'] ?? '');
    if ($discountCode !== '') {
        $discount = select("DiscountSell", "*", "codeDiscount", $discountCode, "select");
        if (!$discount || $discount['limitDiscount'] == $discount['usedDiscount']) {
            return ['ok' => false, 'reason' => 'ظرفیت کد تخفیف به پایان رسیده است'];
        }
    }
    if (!reservationChargeBalance($userId, $price)) {
        return ['ok' => false, 'retry' => true];
    }
    $ok = performServicePurchase($userRow, $panel, $product, (string)($payload['username_ac'] ?? ''), $price, $discountCode !== '' ? $discountCode : null);
    return $ok ? ['ok' => true] : ['ok' => false, 'reason' => 'خطا در ساخت سرویس', 'notified' => true];
}

// ---------------------------------------------------------------------------
// منطق مشترک تمدید (هم برای تمدید مستقیم و هم رزرو). مبلغ قبلاً از کیف پول کسر شده است؛
// در صورت شکست، مبلغ برگشت داده می‌شود. خروجی: موفق/ناموفق
// ---------------------------------------------------------------------------
// $deferred = true: تمدید در صف (مبلغ قبلاً گرفته شده)؛ در صورت شکست، پول برنمی‌گردد و به کاربر پیامی داده نمی‌شود
// تا دوباره تلاش شود
// $target: مقدار نهایی expire و data_limit که در تلاش قبلی حساب شده؛ تلاش دوباره همان مقدار را می‌گذارد
// تا حجم دو بار اضافه نشود. $targetOut مقدار حساب‌شده را برمی‌گرداند.
// $waitMessageId: پیام «در حال تمدید» کاربر؛ اگر تمدید به صف رفت، بعداً همین پیام به‌روز می‌شود
function performServiceRenewal(array $userRow, array $nameloc, array $product, array $marzban_list_get, int $priceProduct, bool $deferred = false, ?array $target = null, ?array &$targetOut = null, ?int $waitMessageId = null): bool
{
    global $pdo, $report_admin_id, $textbotlang, $ManagePanel;
    if (!isset($ManagePanel)) {
        $ManagePanel = new ManagePanel();
    }
    $from_id = (string)$userRow['id'];
    $username = (string)($userRow['username'] ?? '');
    $serviceUsername = (string)$nameloc['username'];
    $usernamepanel = $serviceUsername;

    // از کرون هر ۳۰ ثانیه دوباره تلاش می‌شود، پس آنجا یک بار کافی است.
    // تمدید فوری: قطعی‌های شبکه معمولاً چند ثانیه‌اند، پس با فاصله‌ی ۲ و ۵ ثانیه دوباره تلاش می‌شود
    $retryGaps = $deferred ? [] : RENEWAL_RETRY_GAPS;
    $currentData = null;
    for ($di = 0; $di <= count($retryGaps); $di++) {
        $currentData = $ManagePanel->DataUser($nameloc['Service_location'], $serviceUsername);
        if (!empty($currentData) && isset($currentData['username'])) break;
        if ($di < count($retryGaps)) sleep($retryGaps[$di]);
    }
    $remainingVolume = 0;
    if (!empty($currentData['data_limit'])) {
        $remainingVolume = max(0, ($currentData['data_limit'] ?? 0) - ($currentData['used_traffic'] ?? 0));
    }
    $dataFetched = !empty($currentData) && isset($currentData['username']);
    if (!$dataFetched) {
        if ($deferred) {
            return false;
        }
        // تمدید لغو نمی‌شود: مبلغ کسرشده می‌ماند و کرون تا موفقیت دوباره تلاش می‌کند
        update("user", "Processing_value_one", "none", "id", $from_id);
        renewalQueueRetry($userRow, $nameloc, $product, $priceProduct, null, 'panel_data_unavailable', $waitMessageId);
        return false;
    }
    $preRemainGB  = round($remainingVolume / pow(1024, 3), 2);
    $preLimitGB   = $currentData['data_limit']  ? round($currentData['data_limit']  / pow(1024, 3), 2) : 0;
    $preUsedGB    = $currentData['used_traffic'] ? round($currentData['used_traffic'] / pow(1024, 3), 2) : 0;
    $preExpire    = $currentData['expire'] ? date('Y/m/d', $currentData['expire']) : '—';
    $text_pre_report = "🔄 کاربر در حال تمدید سرویس است...

🪪 آیدی عددی : <code>$from_id</code>
🪪 نام کاربری : @$username
🛍 نام محصول : {$product['name_product']}
💰 مبلغ تمدید : " . number_format($priceProduct) . " تومان
👤 نام کاربری پنل : <code>$usernamepanel</code>
📍 لوکیشن : {$nameloc['Service_location']}

📊 وضعیت فعلی سرویس :
• حجم کل : {$preLimitGB} گیگ
• مصرف شده : {$preUsedGB} گیگ
• باقی‌مانده : {$preRemainGB} گیگ
• انقضا : $preExpire";
    sendmessage('1201211766', $text_pre_report, null, 'HTML');

    $modifyResult = array('status' => 'Unsuccessful', 'msg' => 'Panel Not Found');
    $maxRetries = count($retryGaps) + 1;
    $data_limit = 0;
    $newDate = 0;
    if ($marzban_list_get['type'] == "marzban" || $marzban_list_get['type'] == "x-ui_single") {
        $renewMode = $marzban_list_get['renew_mode'] ?? 'addvolume';
        if ($target !== null && isset($target['expire'], $target['data_limit'])) {
            $newDate = (int)$target['expire'];
            $data_limit = (int)$target['data_limit'];
        } else {
            $date = strtotime("+" . $product['Service_time'] . "day");
            $newDate = strtotime(date("Y-m-d H:i:s", $date));
            $renewalVolume = (int)$product['Volume_constraint'] * 1024 * 1024 * 1024;
            $currentLimit = (int)($currentData['data_limit'] ?? 0);
            if ($renewMode === 'replaceVolume') {
                $data_limit = $renewalVolume;
            } else {
                $data_limit = $currentLimit > 0 ? $currentLimit + $renewalVolume : $renewalVolume;
            }
        }
        $targetOut = ['expire' => $newDate, 'data_limit' => $data_limit];
        $datam = array(
            "expire" => $newDate,
            "data_limit" => $data_limit
        );
        // اگر تلاش قبلی در پنل اعمال شده ولی جوابش نرسیده بود، دوباره اعمال نمی‌شود
        $alreadyApplied = $target !== null
            && (int)($currentData['expire'] ?? 0) === $newDate
            && (int)($currentData['data_limit'] ?? 0) === $data_limit;
        if ($alreadyApplied) {
            $modifyResult = ['status' => 'successful'];
            $maxRetries = 0;
        }
        // مصرف قبل از حجم جدید صفر می‌شود. اگر برعکس باشد، چند ثانیه سرویس فعال است ولی مصرف قبلی
        // از حجم جدید بیشتر است و بررسی دوره‌ای مرزبان آن را limited می‌کند (مثل 7479945203_221c).
        if (!$alreadyApplied && $renewMode === 'replaceVolume' && (int)($currentData['used_traffic'] ?? 0) > 0) {
            $resetOk = false;
            for ($attempt = 1; $attempt <= $maxRetries && !$resetOk; $attempt++) {
                $resetResult = $ManagePanel->ResetUserDataUsage($nameloc['Service_location'], $serviceUsername);
                $resetOk = is_array($resetResult) && (isset($resetResult['username']) || ($resetResult['success'] ?? false) === true);
                if (!$resetOk && $attempt < $maxRetries) {
                    sleep($retryGaps[$attempt - 1] ?? 2);
                }
            }
            if (!$resetOk) {
                $modifyResult = ['status' => 'Unsuccessful', 'msg' => 'reset_usage_failed'];
                $maxRetries = 0;
            }
        }
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $modifyResult = $ManagePanel->Modifyuser($serviceUsername, $nameloc['Service_location'], $datam);
            if (is_array($modifyResult) && ($modifyResult['status'] ?? '') === 'successful') {
                break;
            }
            if ($attempt < $maxRetries) {
                sleep($retryGaps[$attempt - 1] ?? 2);
            }
        }
    }
    if (!is_array($modifyResult) || ($modifyResult['status'] ?? '') !== 'successful') {
        if ($deferred) {
            return false;
        }
        $msgPanel = is_array($modifyResult) ? ($modifyResult['msg'] ?? 'خطای نامشخص پنل') : 'پاسخ نامعتبر از پنل';
        renewalQueueRetry($userRow, $nameloc, $product, $priceProduct, $targetOut, (string)$msgPanel, $waitMessageId);
        return false;
    }
    $keyboardextendfnished = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['stateus']['backlist'], 'callback_data' => "backorder"],
            ],
            [
                ['text' => $textbotlang['users']['stateus']['backservice'], 'callback_data' => "product_" . $usernamepanel],
            ]
        ]
    ]);
    sendmessage($from_id, $textbotlang['users']['extend']['thanks'], $keyboardextendfnished, 'HTML');

    $pdo->prepare("
        UPDATE invoice
        SET `3_gig_notified_at` = NULL,
            `1_gig_notified_at` = NULL,
            `5_gig_notified_at` = NULL,
            notif_3day_at       = NULL,
            notif_1day_at       = NULL,
            notif_limited_at    = NULL,
            notif_expired_at    = NULL,
            time_sell           = ?,
            name_product        = ?,
            price_product       = ?,
            Volume              = ?,
            Service_time        = ?
        WHERE id_invoice = ?
    ")->execute([
        time(),
        $product['name_product'],
        $product['price_product'],
        $product['Volume_constraint'],
        $product['Service_time'],
        $nameloc['id_invoice']
    ]);

    $priceproductformat  = number_format($priceProduct);
    $balanceformatsell   = number_format(select("user", "Balance", "id", $from_id, "select")['Balance']);

    $beforeLimitGB    = $currentData['data_limit']  ? round($currentData['data_limit']  / pow(1024, 3), 2) : 0;
    $beforeUsedGB     = $currentData['used_traffic'] ? round($currentData['used_traffic'] / pow(1024, 3), 2) : 0;
    $beforeRemainGB   = round($remainingVolume / pow(1024, 3), 2);
    $beforeExpire     = $currentData['expire'] ? date('Y/m/d', $currentData['expire']) : '—';
    $afterLimitGB     = round($data_limit / pow(1024, 3), 2);
    $afterExpire      = date('Y/m/d', $newDate);

    $text_report = "⭕️ یک کاربر سرویس خود را تمدید کرد.

اطلاعات کاربر :

🪪 آیدی عددی : <code>$from_id</code>
🪪 نام کاربری : @$username
🛍 نام محصول : {$product['name_product']}
💰 مبلغ تمدید : $priceproductformat تومان
👤 نام کاربری پنل : <code>$usernamepanel</code>
💳 موجودی بعد از تمدید : $balanceformatsell تومان
📍 لوکیشن : {$nameloc['Service_location']}

📊 وضعیت قبل از تمدید :
• حجم کل : {$beforeLimitGB} گیگ
• مصرف شده : {$beforeUsedGB} گیگ
• باقی‌مانده : {$beforeRemainGB} گیگ
• انقضا : $beforeExpire

✅ وضعیت بعد از تمدید :
• حجم کل جدید : {$afterLimitGB} گیگ
• انقضا جدید : $afterExpire";
    sendmessage(RENEWAL_REPORT_ADMIN_ID, $text_report, null, 'HTML');
    return true;
}

// ---------------------------------------------------------------------------
// منطق مشترک خرید سرویس جدید. مبلغ قبلاً از کیف پول کسر شده است؛
// در صورت شکست ساخت، مبلغ برگشت داده می‌شود.
// ---------------------------------------------------------------------------
// ساخت کاربر در پنل با تلاش دوباره. اگر پاسخ پنل گم شده ولی کاربر ساخته شده باشد، همان کاربر استفاده می‌شود.
function createPanelUserWithRetry(string $location, string $username, array $data, int $attempts = 2): array
{
    global $ManagePanel;
    if (!isset($ManagePanel)) {
        $ManagePanel = new ManagePanel();
    }
    $last = ['status' => 'Unsuccessful', 'msg' => 'no attempt'];
    for ($i = 1; $i <= $attempts; $i++) {
        $out = $ManagePanel->createUser($location, $username, $data);
        if (is_array($out) && !empty($out['username'])) {
            return $out;
        }
        $last = is_array($out) ? $out : ['status' => 'Unsuccessful', 'msg' => 'empty or unexpected response from panel'];
        sleep(2);
        $existing = $ManagePanel->DataUser($location, $username);
        if (is_array($existing) && !empty($existing['username'])) {
            return [
                'status' => 'successful',
                'username' => $existing['username'],
                'subscription_url' => $existing['subscription_url'] ?? '',
                'configs' => $existing['links'] ?? ($existing['configs'] ?? []),
            ];
        }
    }
    return $last;
}

function performServicePurchase(array $userRow, array $marzban_list_get, array $info_product, string $username_ac, int $priceproduct, ?string $discountCode = null, ?int $waitMessageId = null): bool
{
    global $pdo, $admin_ids, $textbotlang, $ManagePanel;
    if (!isset($ManagePanel)) {
        $ManagePanel = new ManagePanel();
    }
    $from_id = (string)$userRow['id'];
    $username = (string)($userRow['username'] ?? '');
    $setting = select("setting", "*");
    $location = (string)$marzban_list_get['name_panel'];

    $date = jdate('Y/m/d');
    $randomString = bin2hex(random_bytes(2));
    $random_number = random_int(1000000, 9999999);
    $DataUserOut = $ManagePanel->DataUser($location, $username_ac);
    $chk = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE username = ?");
    $chk->execute([$username_ac]);
    if ($username_ac === '' || isset($DataUserOut['username']) || (int)$chk->fetchColumn() > 0) {
        $username_ac = $random_number . $username_ac;
    }
    $chk = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_invoice = ?");
    $chk->execute([$randomString]);
    if ((int)$chk->fetchColumn() > 0) {
        $randomString = $random_number . $randomString;
    }

    $stmt = $pdo->prepare("INSERT IGNORE INTO invoice (id_user, id_invoice, username, time_sell, Service_location, name_product, price_product, Volume, Service_time, Status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([
        $from_id,
        $randomString,
        $username_ac,
        $date,
        $location,
        $info_product['name_product'],
        $info_product['price_product'],
        $info_product['Volume_constraint'],
        $info_product['Service_time'],
        "active",
    ]);
    $expireAt = strtotime("+" . $info_product['Service_time'] . "days");
    $datac = array(
        'expire' => strtotime(date("Y-m-d H:i:s", $expireAt)),
        'data_limit' => $info_product['Volume_constraint'] * pow(1024, 3),
    );
    $dataoutput = createPanelUserWithRetry($location, $username_ac, $datac);
    if (empty($dataoutput['username'])) {
        // خرید لغو نمی‌شود: مبلغ کسرشده می‌ماند و کرون تا ساخته شدن سرویس دوباره تلاش می‌کند
        purchaseQueueRetry($userRow, $marzban_list_get, $info_product, $username_ac, $randomString, $priceproduct, $discountCode, (string)json_encode($dataoutput['msg'] ?? null, JSON_UNESCAPED_UNICODE), $waitMessageId);
        step('home', $from_id);
        return false;
    }
    if ($waitMessageId) {
        Editmessagetext($from_id, $waitMessageId, "✅ سرویس شما ساخته شد و مشخصات آن در پیام زیر ارسال شد.", null);
    }
    purchaseDeliver($userRow, $location, $info_product, $username_ac, $priceproduct, $discountCode, $dataoutput, $randomString);
    step('home', $from_id);
    return true;
}

// بعد از ساخت سرویس در پنل: ثبت کد تخفیف، پورسانت، ارسال کانفیگ و گزارش
function purchaseDeliver(array $userRow, string $location, array $info_product, string $username_ac, int $priceproduct, ?string $discountCode, array $dataoutput, string $randomString): void
{
    global $pdo, $textbotlang;
    $from_id = (string)$userRow['id'];
    $username = (string)($userRow['username'] ?? '');
    $setting = select("setting", "*");
    if ($discountCode !== null && $discountCode !== '') {
        $pdo->prepare("UPDATE DiscountSell SET usedDiscount = usedDiscount + 1 WHERE codeDiscount = ?")->execute([$discountCode]);
        $text_report = "⭕️ یک کاربر با نام کاربری @$username  و آیدی عددی $from_id از کد تخفیف {$discountCode} استفاده کرد.";
        if (!empty($setting['Channel_Report'])) {
            sendmessage($setting['Channel_Report'], $text_report, null, 'HTML');
        }
    }
    $affiliatescommission = select("affiliates", "*", null, null, "select");
    if (($affiliatescommission['status_commission'] ?? '') == "oncommission" && !empty($userRow['affiliates']) && $userRow['affiliates'] != "0") {
        $result = number_format(($priceproduct * $affiliatescommission['affiliatespercentage']) / 100);
        $textadd = "🎁  پرداخت پورسانت

مبلغ $result تومان به حساب شما از طرف  زیر مجموعه تان به کیف پول شما واریز گردید";
        sendmessage($userRow['affiliates'], $textadd, mainMenuKeyboard($userRow['affiliates']), 'HTML');
    }

    $link_config = "";
    $text_config = "";
    $output_config_link = $dataoutput['subscription_url'] ?? '';
    if (!empty($output_config_link)) {
        $link_config = "<code>$output_config_link</code>";
    }
    if (!empty($dataoutput['configs'])) {
        foreach ($dataoutput['configs'] as $configs) {
            $configs = trim($configs);
            if (empty($configs)) continue;
            $text_config .= "\n<code>" . htmlspecialchars($configs) . "</code>";
        }
    }
    $Shoppinginfo = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['help']['btninlinebuy'], 'callback_data' => "helpbtn"],
            ]
        ]
    ]);
    $textcreatuser = "✅ سرویس با موفقیت ایجاد شد

👤 نام کاربری سرویس : <code>$username_ac</code>
🌿 نام سرویس: {$info_product['name_product']}
‏🇺🇳 لوکیشن: {$location}
⏳ مدت زمان: {$info_product['Service_time']}  روز
🗜 حجم سرویس:  {$info_product['Volume_constraint']} گیگ

لینک اتصال:
$link_config

🧑‍🦯 شما میتوانید شیوه اتصال را با فشردن دکمه زیر و انتخاب سیستم عامل خود دریافت کنید";
    $photoSent = false;
    if (!empty($output_config_link)) {
        try {
            $urlimage = rtrim(sys_get_temp_dir(), '/') . "/{$from_id}{$randomString}.png";
            $writer = new \Endroid\QrCode\Writer\PngWriter();
            $qrCode = \Endroid\QrCode\QrCode::create($output_config_link)
                ->setEncoding(new \Endroid\QrCode\Encoding\Encoding('UTF-8'))
                ->setErrorCorrectionLevel(\Endroid\QrCode\ErrorCorrectionLevel::Low)
                ->setSize(400)
                ->setMargin(0)
                ->setRoundBlockSizeMode(\Endroid\QrCode\RoundBlockSizeMode::Margin);
            $writer->write($qrCode, null, null)->saveToFile($urlimage);
            telegram('sendphoto', [
                'chat_id' => $from_id,
                'photo' => new CURLFile($urlimage),
                'reply_markup' => $Shoppinginfo,
                'caption' => $textcreatuser,
                'parse_mode' => "HTML",
            ]);
            @unlink($urlimage);
            $photoSent = true;
        } catch (Throwable $e) {
            error_log('purchase QR failed: ' . $e->getMessage());
        }
    }
    if (!$photoSent) {
        sendmessage($from_id, $textcreatuser, $Shoppinginfo, 'HTML');
    }
    if (!empty($text_config)) {
        sendmessage($from_id, "🔗 کانفیگ‌های دستی اتصال:\n" . $text_config, null, 'HTML');
    }
    sendmessage($from_id, $textbotlang['users']['selectoption'], mainMenuKeyboard($from_id), 'HTML');

    $balanceAfter = number_format((int)(select("user", "Balance", "id", $from_id, "select")['Balance'] ?? 0));
    $text_report = " 🛍 خرید جدید

    ⚙️ یک کاربر اکانت  با نام کانفیگ <code>$username_ac</code> خریداری کرد

    قیمت محصول : {$info_product['price_product']} تومان
    حجم محصول : {$info_product['Volume_constraint']}
    آیدی عددی کاربر : <code>$from_id</code>
    شماره تلفن کاربر : {$userRow['number']}
    موقعیت سرویس کاربر :{$location}
    موجودی کاربر : {$balanceAfter} تومان

        اطلاعات کاربر 👇👇
        ⚜️ نام کاربری کاربر: @$username";
    if (!empty($setting['Channel_Report'])) {
        sendmessage($setting['Channel_Report'], $text_report, null, 'HTML');
    }
}

// ---------------------------------------------------------------------------
// خریدی که به خاطر خطای پنل ساخته نشد: مبلغ کسرشده می‌ماند، فاکتور با وضعیت creating
// نگه داشته می‌شود و کرون هر دقیقه تا ساخته شدن سرویس دوباره تلاش می‌کند.
// ---------------------------------------------------------------------------
function purchaseQueueRetry(array $userRow, array $panel, array $product, string $username_ac, string $invoiceId, int $price, ?string $discountCode, string $reason, ?int $waitMessageId = null): int
{
    global $pdo;
    reservationEnsureTable();
    $userId = (string)$userRow['id'];
    $pdo->prepare("UPDATE invoice SET Status = 'creating' WHERE id_invoice = ? AND id_user = ?")->execute([$invoiceId, $userId]);
    // کاربر تا PURCHASE_NOTICE_SECONDS فقط پیام «در حال ساخت» را می‌بیند؛ اگر تا آن موقع ساخته نشد، به او و ادمین خبر داده می‌شود
    if (!$waitMessageId) {
        $waitMessageId = telegramMessageId(sendmessage($userId, "⏳ سرویس شما در حال ساخت است، لطفاً چند لحظه صبر کنید...", null, 'HTML'));
    }
    $payload = [
        'invoice' => $invoiceId,
        'username_ac' => $username_ac,
        'location' => (string)$panel['name_panel'],
        'product' => deferredRenewalProductSnapshot($product),
        'discount_code' => $discountCode,
        'first_failed_at' => time(),
        'last_error' => mb_substr($reason, 0, 300),
        'tg_username' => (string)($userRow['username'] ?? ''),
        'wait_message_id' => $waitMessageId,
    ];
    $now = time();
    $pdo->prepare("INSERT INTO reservation (id_user, type, price, payload, status, note, created_at, updated_at) VALUES (?, 'buy_retry', ?, ?, 'queued', ?, ?, ?)")
        ->execute([$userId, $price, json_encode($payload, JSON_UNESCAPED_UNICODE), mb_substr($reason, 0, 250), $now, $now]);
    return (int)$pdo->lastInsertId();
}

function telegramMessageId($response): ?int
{
    $id = is_object($response) ? ($response->result->message_id ?? null) : (is_array($response) ? ($response['result']['message_id'] ?? null) : null);
    return $id ? (int)$id : null;
}

// بعد از PURCHASE_NOTICE_SECONDS که سرویس ساخته نشد: پیام «سرور پاسخ نمی‌دهد» به کاربر و گزارش خطا به ادمین
function purchaseRetrySendNotice(string $userId, array &$payload): void
{
    global $admin_ids;
    $payload['notice_sent'] = time();
    $payload['notice_message_id'] = telegramMessageId(sendmessage($userId, "⏳ سرور در حال حاضر پاسخ نمی‌دهد.\n\n✅ خرید شما ثبت شده و مبلغ آن محفوظ است؛ به محض در دسترس شدن سرور، سرویس ساخته و برای شما ارسال می‌شود. نیازی به خرید دوباره نیست.", mainMenuKeyboard($userId), 'HTML'));
    $payload['admin_messages'] = [];
    $text = purchaseRetryAdminText($userId, $payload);
    foreach ((array)$admin_ids as $admin) {
        $mid = telegramMessageId(sendmessage($admin, $text, null, 'HTML'));
        if ($mid) {
            $payload['admin_messages'][(string)$admin] = $mid;
        }
    }
}

function purchaseRetryAdminText(string $userId, array $payload): string
{
    $tg = htmlspecialchars((string)($payload['tg_username'] ?? ''), ENT_QUOTES, 'UTF-8');
    return "⚠️ ساخت سرویس با خطای پنل مواجه شد و در صف تلاش دوباره قرار گرفت (خرید لغو نمی‌شود)\n\n👤 یوزر: <code>{$userId}</code>" . ($tg !== '' ? " @{$tg}" : '')
        . "\n🖥 پنل: " . htmlspecialchars((string)($payload['location'] ?? ''), ENT_QUOTES, 'UTF-8')
        . "\n👤 نام کاربری پنل: <code>" . htmlspecialchars((string)($payload['username_ac'] ?? ''), ENT_QUOTES, 'UTF-8') . "</code>"
        . "\n❌ خطا: <code>" . htmlspecialchars((string)($payload['last_error'] ?? ''), ENT_QUOTES, 'UTF-8') . "</code>";
}

// سرویس بالاخره ساخته شد: پیام‌های انتظار و خطا به‌روز می‌شوند تا در چت نمانند
function purchaseRetryResolveMessages(string $userId, array $payload): void
{
    if (!empty($payload['wait_message_id'])) {
        Editmessagetext($userId, (int)$payload['wait_message_id'], "✅ سرویس شما ساخته شد و مشخصات آن در پیام زیر ارسال شد.", null);
    }
    if (!empty($payload['notice_message_id'])) {
        Editmessagetext($userId, (int)$payload['notice_message_id'], "✅ سرور در دسترس قرار گرفت و سرویس شما ساخته شد؛ مشخصات آن در پیام زیر ارسال شد.", null);
    }
    if (!empty($payload['admin_messages'])) {
        $minutes = max(1, (int)round((time() - (int)($payload['first_failed_at'] ?? time())) / 60));
        $text = purchaseRetryAdminText($userId, $payload) . "\n\n✅ برطرف شد: سرویس بعد از {$minutes} دقیقه ساخته و برای کاربر ارسال شد.";
        foreach ((array)$payload['admin_messages'] as $admin => $mid) {
            Editmessagetext((string)$admin, (int)$mid, $text, null, 'HTML');
        }
    }
}

// خروجی: created | retry | busy
function purchaseRetryApply(array $row): string
{
    global $pdo, $admin_ids;
    $id = (int)$row['id'];
    if (!reservationSetStatus($id, 'processing', null, 'queued')) {
        return 'busy';
    }
    $payload = json_decode((string)$row['payload'], true) ?: [];
    $userId = (string)$row['id_user'];
    $location = (string)($payload['location'] ?? '');
    $username_ac = (string)($payload['username_ac'] ?? '');
    $product = (array)($payload['product'] ?? []);
    $userRow = select("user", "*", "id", $userId, "select");
    $panel = select("marzban_panel", "*", "name_panel", $location, "select");
    $created = null;
    if ($userRow && $panel && (int)($panel['status'] ?? 1) === 1 && !reservationPanelSkipped($location)) {
        // مدت سرویس از لحظه‌ی ساخته شدن حساب می‌شود
        $datac = [
            'expire' => strtotime("+" . (int)($product['Service_time'] ?? 0) . " days"),
            'data_limit' => (float)($product['Volume_constraint'] ?? 0) * pow(1024, 3),
        ];
        $out = createPanelUserWithRetry($location, $username_ac, $datac, 1);
        reservationNotePanelResponse($location, $out);
        if (!empty($out['username'])) {
            $created = $out;
        } else {
            $payload['last_error'] = mb_substr((string)json_encode($out['msg'] ?? null, JSON_UNESCAPED_UNICODE), 0, 300);
        }
    } else {
        $payload['last_error'] = 'panel_unavailable';
    }
    if ($created === null) {
        // ردیف‌های قدیمی (قبل از این نسخه) پیامشان را همان اول گرفته‌اند
        if (empty($payload['notice_sent']) && array_key_exists('wait_message_id', $payload) && time() - (int)($payload['first_failed_at'] ?? time()) >= PURCHASE_NOTICE_SECONDS) {
            purchaseRetrySendNotice($userId, $payload);
        }
        if (empty($payload['admin_alerted']) && time() - (int)($payload['first_failed_at'] ?? time()) >= DEFERRED_ADMIN_ALERT_SECONDS) {
            $payload['admin_alerted'] = time();
            foreach ((array)$admin_ids as $admin) {
                sendmessage($admin, "⚠️ ساخت سرویس بیش از ۳۰ دقیقه است که به خاطر خطای پنل انجام نشده و همچنان در حال تلاش است\n\n🪪 آیدی: <code>{$userId}</code>\n👤 نام کاربری پنل: <code>" . htmlspecialchars($username_ac, ENT_QUOTES, 'UTF-8') . "</code>\n❌ دلیل: " . htmlspecialchars((string)$payload['last_error'], ENT_QUOTES, 'UTF-8'), null, 'HTML');
            }
        }
        $pdo->prepare("UPDATE reservation SET status = 'queued', payload = ?, updated_at = ? WHERE id = ? AND status = 'processing'")
            ->execute([json_encode($payload, JSON_UNESCAPED_UNICODE), time(), $id]);
        return 'retry';
    }
    $pdo->prepare("UPDATE invoice SET Status = 'active', time_sell = ? WHERE id_invoice = ? AND id_user = ?")
        ->execute([jdate('Y/m/d'), (string)($payload['invoice'] ?? ''), $userId]);
    $pdo->prepare("UPDATE reservation SET status = 'done', updated_at = ? WHERE id = ?")->execute([time(), $id]);
    $discount = isset($payload['discount_code']) && $payload['discount_code'] !== '' ? (string)$payload['discount_code'] : null;
    purchaseRetryResolveMessages($userId, $payload);
    purchaseDeliver($userRow, $location, $product, $username_ac, (int)$row['price'], $discount, $created, bin2hex(random_bytes(2)));
    return 'created';
}

function processPurchaseRetries(int $limit = 50, int $budgetSeconds = 0): array
{
    global $pdo;
    $counts = [];
    $startedAt = time();
    try {
        reservationEnsureTable();
        $pdo->prepare("UPDATE reservation SET status = 'queued', updated_at = ? WHERE type = 'buy_retry' AND status = 'processing' AND updated_at < ?")
            ->execute([time(), time() - DEFERRED_STALE_PROCESSING]);
        $stmt = $pdo->prepare("SELECT * FROM reservation WHERE type = 'buy_retry' AND status = 'queued' ORDER BY updated_at ASC LIMIT " . (int)$limit);
        $stmt->execute();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($budgetSeconds > 0 && time() - $startedAt >= $budgetSeconds) {
                $counts['next_run'] = ($counts['next_run'] ?? 0) + 1;
                continue;
            }
            try {
                $r = purchaseRetryApply($row);
            } catch (Throwable $e) {
                error_log('purchase retry ' . $row['id'] . ' failed: ' . $e->getMessage());
                reservationSetStatus((int)$row['id'], 'queued', null, 'processing');
                $r = 'error';
            }
            $counts[$r] = ($counts[$r] ?? 0) + 1;
        }
    } catch (Throwable $e) {
        error_log('processPurchaseRetries failed: ' . $e->getMessage());
    }
    return $counts;
}

// ---------------------------------------------------------------------------
// تمدید در پایان دوره (برای سرورهای «جایگزینی حجم»)
// مبلغ همان لحظه کسر می‌شود و ردیف با وضعیت queued ذخیره می‌شود. کرون هر دقیقه
// وضعیت سرویس را از پنل می‌گیرد و وقتی حجم یا زمان تمام شد تمدید را اعمال می‌کند.
// ---------------------------------------------------------------------------
const DEFERRED_LOW_BYTES = 262144000;        // ۲۵۰ مگ یا کمتر باقی‌مانده = پایان حجم
const DEFERRED_EXPIRE_MARGIN = 3600;         // ۱ ساعت یا کمتر تا انقضا = پایان زمان
const DEFERRED_ADMIN_ALERT_SECONDS = 1800;   // اگر ۳۰ دقیقه اعمال نشد، به ادمین خبر داده می‌شود (تمدید لغو نمی‌شود)
const PURCHASE_NOTICE_SECONDS = 180;         // اگر خرید تا ۳ دقیقه ساخته نشد، «سرور پاسخ نمی‌دهد» به کاربر و ادمین گفته می‌شود
const RENEWAL_NOTICE_SECONDS = 180;          // اگر تمدید فوری تا ۳ دقیقه انجام نشد، «سرور پاسخ نمی‌دهد» به کاربر و ادمین گفته می‌شود
const RENEWAL_RETRY_GAPS = [2, 5];           // تمدید فوری: فاصله‌ی تلاش‌های دوباره (ثانیه) قبل از رفتن به صف
const DEFERRED_STALE_PROCESSING = 900;       // ردیف گیرکرده در processing بعد از ۱۵ دقیقه آزاد می‌شود

// پنلی که در همین اجرای کرون جواب نداده (قطع یا تایم‌اوت)، تا اجرای بعد دوباره صدا زده نمی‌شود تا بقیه‌ی کارها پشت تایم‌اوت آن نمانند
$GLOBALS['reservationDownPanels'] = [];

function reservationPanelSkipped(string $location): bool
{
    return !empty($GLOBALS['reservationDownPanels'][$location]);
}

function reservationNotePanelResponse(string $location, $out): void
{
    if (is_array($out) && !empty($out['username'])) {
        return;
    }
    // فقط وقتی پنل اصلاً جواب نداد (قطع، تایم‌اوت یا خطای ۵xx)؛ جواب کند یا «کاربر پیدا نشد» قطعی نیست
    if (!empty($GLOBALS['panel_last_transport_failed'])) {
        $GLOBALS['reservationDownPanels'][$location] = true;
    }
}

// تمدیدی که به خاطر خطای پنل انجام نشد: مبلغ کسرشده می‌ماند و کرون هر دقیقه تا موفقیت تلاش می‌کند
function renewalQueueRetry(array $userRow, array $invoice, array $product, int $price, ?array $target, string $reason, ?int $waitMessageId = null): int
{
    global $pdo;
    reservationEnsureTable();
    $userId = (string)$userRow['id'];
    $serviceUsername = (string)$invoice['username'];
    // کاربر تا RENEWAL_NOTICE_SECONDS فقط پیام «در حال تمدید» را می‌بیند؛ قطعی‌های کوتاه معمولاً تا آن موقع برطرف
    // و تمدید انجام می‌شود. اگر نشد، به کاربر و ادمین خبر داده می‌شود (deferredRenewalRetry)
    if (!$waitMessageId) {
        $waitMessageId = telegramMessageId(sendmessage($userId, "⏳ در حال انجام فرایند تمدید هستیم، لطفاً چند لحظه صبر کنید...", null, 'HTML'));
    }
    $payload = [
        'username' => $serviceUsername,
        'code_product' => $product['code_product'] ?? '',
        'product' => deferredRenewalProductSnapshot($product),
        'immediate' => true,
        'first_failed_at' => time(),
        'last_error' => mb_substr($reason, 0, 300),
        'location' => (string)($invoice['Service_location'] ?? ''),
        'tg_username' => (string)($userRow['username'] ?? ''),
        'wait_message_id' => $waitMessageId,
    ];
    if ($target !== null) {
        $payload['target'] = $target;
    }
    $now = time();
    $pdo->prepare("INSERT INTO reservation (id_user, type, price, payload, status, note, created_at, updated_at) VALUES (?, 'renew_deferred', ?, ?, 'queued', ?, ?, ?)")
        ->execute([$userId, $price, json_encode($payload, JSON_UNESCAPED_UNICODE), mb_substr($reason, 0, 250), $now, $now]);
    return (int)$pdo->lastInsertId();
}

// بعد از RENEWAL_NOTICE_SECONDS که تمدید انجام نشد: پیام «سرور پاسخ نمی‌دهد» به کاربر و گزارش خطا به ادمین
function renewalRetrySendNotice(string $userId, array &$payload): void
{
    global $report_admin_id;
    $svc = htmlspecialchars((string)($payload['username'] ?? ''), ENT_QUOTES, 'UTF-8');
    $payload['notice_sent'] = time();
    $payload['notice_message_id'] = telegramMessageId(sendmessage($userId, "⏳ سرور سرویس <code>{$svc}</code> در حال حاضر پاسخ نمی‌دهد.\n\n✅ تمدید شما ثبت شده و مبلغ آن محفوظ است؛ به محض در دسترس شدن سرور، تمدید به‌صورت خودکار انجام می‌شود و به شما اطلاع داده می‌شود. نیازی به تمدید دوباره نیست.", json_encode([
        'inline_keyboard' => [
            [['text' => '🏠 بازگشت به اطلاعات سرویس', 'callback_data' => 'product_' . (string)($payload['username'] ?? '')]],
        ]
    ]), 'HTML'));
    if (!empty($report_admin_id)) {
        $payload['admin_message_id'] = telegramMessageId(sendmessage($report_admin_id, renewalRetryAdminText($userId, $payload), null, 'HTML'));
    }
}

function renewalRetryAdminText(string $userId, array $payload): string
{
    $tg = htmlspecialchars((string)($payload['tg_username'] ?? ''), ENT_QUOTES, 'UTF-8');
    return "⚠️ تمدید با خطای پنل مواجه شد و در صف تلاش دوباره قرار گرفت (لغو نمی‌شود)\n\n👤 یوزر: <code>{$userId}</code>" . ($tg !== '' ? " @{$tg}" : '')
        . "\n🖥 پنل: " . htmlspecialchars((string)($payload['location'] ?? ''), ENT_QUOTES, 'UTF-8')
        . "\n👤 نام کاربری پنل: <code>" . htmlspecialchars((string)($payload['username'] ?? ''), ENT_QUOTES, 'UTF-8') . "</code>"
        . "\n❌ خطا: <code>" . htmlspecialchars((string)($payload['last_error'] ?? ''), ENT_QUOTES, 'UTF-8') . "</code>";
}

// تمدید بالاخره انجام شد: پیام‌های انتظار و خطا به‌روز می‌شوند تا در چت نمانند
function renewalRetryResolveMessages(string $userId, array $payload): void
{
    global $report_admin_id;
    if (!empty($payload['wait_message_id'])) {
        Editmessagetext($userId, (int)$payload['wait_message_id'], "✅ تمدید سرویس شما انجام شد.", null);
    }
    if (!empty($payload['notice_message_id'])) {
        Editmessagetext($userId, (int)$payload['notice_message_id'], "✅ سرور در دسترس قرار گرفت و تمدید سرویس شما انجام شد.", null);
    }
    if (!empty($payload['admin_message_id']) && !empty($report_admin_id)) {
        $minutes = max(1, (int)round((time() - (int)($payload['first_failed_at'] ?? time())) / 60));
        Editmessagetext($report_admin_id, (int)$payload['admin_message_id'], renewalRetryAdminText($userId, $payload) . "\n\n✅ برطرف شد: تمدید بعد از {$minutes} دقیقه انجام شد.", null, 'HTML');
    }
}

function renewalIsImmediateRetry(array $row): bool
{
    $payload = json_decode((string)($row['payload'] ?? ''), true) ?: [];
    return !empty($payload['immediate']);
}

function deferredRenewalProductSnapshot(array $product): array
{
    return [
        'code_product' => $product['code_product'] ?? '',
        'name_product' => $product['name_product'] ?? '',
        'price_product' => $product['price_product'] ?? 0,
        'Volume_constraint' => $product['Volume_constraint'] ?? 0,
        'Service_time' => $product['Service_time'] ?? 0,
    ];
}

function deferredRenewalForService(string $userId, string $serviceUsername, int $excludeId = 0): ?array
{
    global $pdo;
    reservationEnsureTable();
    $stmt = $pdo->prepare("SELECT * FROM reservation WHERE id_user = ? AND type = 'renew_deferred' AND status IN ('queued', 'processing') ORDER BY id DESC");
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $payload = json_decode((string)$row['payload'], true) ?: [];
        if ((int)$row['id'] !== $excludeId && (string)($payload['username'] ?? '') === $serviceUsername) {
            return $row;
        }
    }
    return null;
}

function deferredRenewalIsDue(array $data): bool
{
    if (empty($data['username'])) {
        return false;
    }
    if (in_array((string)($data['status'] ?? ''), ['limited', 'expired'], true)) {
        return true;
    }
    $limit = (int)($data['data_limit'] ?? 0);
    if ($limit > 0 && $limit - (int)($data['used_traffic'] ?? 0) <= DEFERRED_LOW_BYTES) {
        return true;
    }
    $expire = (int)($data['expire'] ?? 0);
    return $expire > 0 && $expire - time() <= DEFERRED_EXPIRE_MARGIN;
}

// کسر مبلغ و قرار دادن تمدید در صف. اگر $reservationId داده شود، همان ردیف رزرو (پرداخت بعد از شارژ) به صف می‌رود.
function deferredRenewalQueue(array $userRow, array $invoice, array $product, int $price, int $reservationId = 0): array
{
    global $pdo, $report_admin_id;
    reservationEnsureTable();
    $userId = (string)$userRow['id'];
    $serviceUsername = (string)$invoice['username'];
    // قفل برای هر سرویس تا دو درخواست هم‌زمان دو تمدید در صف نسازند
    $lockName = 'deferred_' . md5($serviceUsername);
    $pdo->prepare("SELECT GET_LOCK(?, 10)")->execute([$lockName]);
    try {
        if (deferredRenewalForService($userId, $serviceUsername, $reservationId)) {
            return ['ok' => false, 'reason' => 'already_queued'];
        }
        if (!reservationChargeBalance($userId, $price)) {
            return ['ok' => false, 'retry' => true];
        }
        $id = deferredRenewalInsertQueued($userId, $serviceUsername, $product, $price, $reservationId);
    } finally {
        $pdo->prepare("SELECT RELEASE_LOCK(?)")->execute([$lockName]);
    }
    return deferredRenewalAfterQueued($userRow, $serviceUsername, $product, $price, $id);
}

function deferredRenewalInsertQueued(string $userId, string $serviceUsername, array $product, int $price, int $reservationId): int
{
    global $pdo;
    $payload = json_encode([
        'username' => $serviceUsername,
        'code_product' => $product['code_product'] ?? '',
        'product' => deferredRenewalProductSnapshot($product),
    ], JSON_UNESCAPED_UNICODE);
    $now = time();
    if ($reservationId > 0) {
        $pdo->prepare("UPDATE reservation SET status = 'queued', payload = ?, price = ?, updated_at = ? WHERE id = ?")
            ->execute([$payload, $price, $now, $reservationId]);
        $id = $reservationId;
    } else {
        $pdo->prepare("INSERT INTO reservation (id_user, type, price, payload, status, created_at, updated_at) VALUES (?, 'renew_deferred', ?, ?, 'queued', ?, ?)")
            ->execute([$userId, $price, $payload, $now, $now]);
        $id = (int)$pdo->lastInsertId();
    }
    return $id;
}

function deferredRenewalAfterQueued(array $userRow, string $serviceUsername, array $product, int $price, int $id): array
{
    $userId = (string)$userRow['id'];
    reservationClearPending($userId, ['renew', 'renew_deferred'], $serviceUsername);
    update("user", "Processing_value_one", "none", "id", $userId);

    $svc = htmlspecialchars($serviceUsername, ENT_QUOTES, 'UTF-8');
    sendmessage($userId, "✅ تمدید سرویس <code>{$svc}</code> در صف قرار گرفت.\n\n💰 مبلغ " . number_format($price) . " تومان از کیف پول شما کسر شد.\n⏳ به محض اتمام حجم یا زمان فعلی سرویس، تمدید به‌صورت خودکار اعمال می‌شود و چیزی از حجم یا روزهای باقی‌مانده شما از بین نمی‌رود.", json_encode([
        'inline_keyboard' => [
            [['text' => '🏠 بازگشت به اطلاعات سرویس', 'callback_data' => 'product_' . $serviceUsername]],
        ]
    ]), 'HTML');
    // همان گیرنده‌ی پیام «🔄 کاربر در حال تمدید سرویس است...»
    $tg = htmlspecialchars((string)($userRow['username'] ?? ''), ENT_QUOTES, 'UTF-8');
    sendmessage('1201211766', "⏳ تمدید در پایان دوره ثبت شد\n\n🪪 آیدی: <code>{$userId}</code> @{$tg}\n👤 نام کاربری پنل: <code>{$svc}</code>\n🛍 محصول: " . htmlspecialchars((string)($product['name_product'] ?? ''), ENT_QUOTES, 'UTF-8') . "\n💰 مبلغ: " . number_format($price) . " تومان", null, 'HTML');
    return ['ok' => true, 'id' => $id];
}

// رزرو «تمدید در پایان دوره» که منتظر شارژ کیف پول بود
function reservationRunDeferred(array $userRow, int $price, array $payload, int $reservationId): array
{
    global $pdo;
    $userId = (string)$userRow['id'];
    $invoice = select("invoice", "*", "username", (string)($payload['username'] ?? ''), "select");
    if (!$invoice || (string)($invoice['id_user'] ?? '') !== $userId) {
        return ['ok' => false, 'reason' => 'سرویس مورد نظر یافت نشد'];
    }
    $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :Location OR location = '/all') AND code_product = :code_product LIMIT 1");
    $stmt->execute([':Location' => $invoice['Service_location'], ':code_product' => (string)($payload['code_product'] ?? '')]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$product) {
        return ['ok' => false, 'reason' => 'محصول تمدید دیگر موجود نیست'];
    }
    $result = deferredRenewalQueue($userRow, $invoice, $product, $price, $reservationId);
    if (($result['reason'] ?? '') === 'already_queued') {
        $result['reason'] = 'این سرویس از قبل تمدید در صف دارد';
    }
    return $result;
}

function deferredRenewalRefund(array $row, string $status, string $userText): void
{
    if (!reservationSetStatus((int)$row['id'], $status, null, 'processing') && !reservationSetStatus((int)$row['id'], $status, null, 'queued')) {
        return;
    }
    reservationRefundBalance((string)$row['id_user'], (int)$row['price']);
    sendmessage((string)$row['id_user'], $userText, mainMenuKeyboard((string)$row['id_user']), 'HTML');
}

// اگر زمان تمدید رسیده باشد اعمالش می‌کند. خروجی: applied | not_due | retry | refunded | busy
function deferredRenewalApply(array $row, ?array $currentData = null): string
{
    global $pdo, $ManagePanel, $report_admin_id;
    if (!isset($ManagePanel)) {
        $ManagePanel = new ManagePanel();
    }
    $id = (int)$row['id'];
    if (!reservationSetStatus($id, 'processing', null, 'queued')) {
        return 'busy';
    }
    $userId = (string)$row['id_user'];
    $price = (int)$row['price'];
    $payload = json_decode((string)$row['payload'], true) ?: [];
    $serviceUsername = (string)($payload['username'] ?? '');
    $svc = htmlspecialchars($serviceUsername, ENT_QUOTES, 'UTF-8');

    $invoice = select("invoice", "*", "username", $serviceUsername, "select");
    if (!$invoice || (string)($invoice['id_user'] ?? '') !== $userId
        || in_array((string)($invoice['Status'] ?? ''), ['deleted', 'removedbyuser', 'removedbyadmin'], true)) {
        deferredRenewalRefund($row, 'refunded', "ℹ️ سرویس <code>{$svc}</code> دیگر وجود ندارد، بنابراین تمدید در صف آن لغو شد و مبلغ " . number_format($price) . " تومان به کیف پول شما برگشت.");
        return 'refunded';
    }
    $panel = select("marzban_panel", "*", "name_panel", $invoice['Service_location'], "select");
    $data = $currentData;
    if ($panel && (int)($panel['status'] ?? 1) === 1 && ($data === null || empty($data['username']))) {
        if (reservationPanelSkipped((string)$invoice['Service_location'])) {
            $data = [];
        } else {
            $data = $ManagePanel->DataUser($invoice['Service_location'], $serviceUsername);
            reservationNotePanelResponse((string)$invoice['Service_location'], $data);
        }
    }
    $immediate = !empty($payload['immediate']);
    if (!$panel || (int)($panel['status'] ?? 1) !== 1 || empty($data['username'])) {
        if ($immediate) {
            return deferredRenewalRetry($row, $payload, 'panel_unreachable');
        }
        // وضعیت سرویس معلوم نیست؛ دقیقه‌ی بعد دوباره بررسی می‌شود (پنل قطع بودن، شمارش خطا نیست)
        reservationSetStatus($id, 'queued', 'panel_unreachable', 'processing');
        return 'retry';
    }
    if (!$immediate && !deferredRenewalIsDue($data)) {
        $delay = deferredRenewalNextCheckDelay($data);
        $payload['next_check_at'] = $delay > 0 ? time() + $delay : 0;
        $pdo->prepare("UPDATE reservation SET status = 'queued', payload = ?, updated_at = ? WHERE id = ? AND status = 'processing'")
            ->execute([json_encode($payload, JSON_UNESCAPED_UNICODE), time(), $id]);
        return 'not_due';
    }
    $userRow = select("user", "*", "id", $userId, "select");
    if (!$userRow) {
        reservationSetStatus($id, 'queued', null, 'processing');
        return 'retry';
    }
    $product = (array)($payload['product'] ?? []);
    if (!$immediate && !isset($payload['notified_at'])) {
        sendmessage($userId, "⏳ حجم یا زمان سرویس <code>{$svc}</code> به پایان رسید؛ تمدید در صف شما در حال اعمال است...", null, 'HTML');
        $payload['notified_at'] = time();
    }
    $targetOut = null;
    $target = isset($payload['target']) && is_array($payload['target']) ? $payload['target'] : null;
    if (performServiceRenewal($userRow, $invoice, $product, $panel, $price, true, $target, $targetOut)) {
        $pdo->prepare("UPDATE reservation SET status = 'done', payload = ?, updated_at = ? WHERE id = ?")
            ->execute([json_encode($payload, JSON_UNESCAPED_UNICODE), time(), $id]);
        if ($immediate) {
            renewalRetryResolveMessages($userId, $payload);
        }
        return 'applied';
    }
    // مقدار نهایی حساب‌شده نگه داشته می‌شود تا تلاش بعدی حجم را دوباره اضافه نکند
    if ($target === null && $targetOut !== null) {
        $payload['target'] = $targetOut;
    }
    return deferredRenewalRetry($row, $payload, 'panel_modify_failed');
}

function deferredRenewalRetry(array $row, array $payload, string $reason): string
{
    global $pdo, $report_admin_id;
    $id = (int)$row['id'];
    $payload['first_failed_at'] = $payload['first_failed_at'] ?? time();
    $payload['last_error'] = $reason;
    // تمدید فوری: اگر تا ۳ دقیقه انجام نشد، به کاربر و ادمین خبر داده می‌شود
    // (ردیف‌های قدیمی که پیامشان را همان اول گرفته‌اند wait_message_id ندارند)
    if (!empty($payload['immediate']) && empty($payload['notice_sent']) && array_key_exists('wait_message_id', $payload)
        && time() - (int)$payload['first_failed_at'] >= RENEWAL_NOTICE_SECONDS) {
        renewalRetrySendNotice((string)$row['id_user'], $payload);
    }
    // تمدید هیچ‌وقت لغو نمی‌شود؛ فقط اگر طولانی شد یک بار به ادمین خبر داده می‌شود
    if (empty($payload['admin_alerted']) && time() - (int)$payload['first_failed_at'] >= DEFERRED_ADMIN_ALERT_SECONDS) {
        $payload['admin_alerted'] = time();
        if (!empty($report_admin_id)) {
            $svc = htmlspecialchars((string)($payload['username'] ?? ''), ENT_QUOTES, 'UTF-8');
            sendmessage($report_admin_id, "⚠️ تمدید سرویس بیش از ۳۰ دقیقه است که به خاطر خطای پنل اعمال نشده و همچنان در حال تلاش است\n\n🪪 آیدی: <code>{$row['id_user']}</code>\n👤 نام کاربری پنل: <code>{$svc}</code>\n❌ دلیل: {$reason}", null, 'HTML');
        }
    }
    $pdo->prepare("UPDATE reservation SET status = 'queued', payload = ?, note = ?, updated_at = ? WHERE id = ? AND status = 'processing'")
        ->execute([json_encode($payload, JSON_UNESCAPED_UNICODE), $reason, time(), $id]);
    return 'retry';
}

// از کرون (هر دقیقه) صدا زده می‌شود. $budgetSeconds: بعد از این مدت ردیف جدیدی شروع نمی‌شود
// تا بقیه‌ی کارهای کرون پشت یک پنل کند نمانند؛ ردیف‌های باقی‌مانده در اجرای بعد اول بررسی می‌شوند.
// $onlyImmediate: فقط تمدیدهای فوری که به خاطر خطای پنل در صف‌اند (برای دور دوم کرون در همان دقیقه)
function processDueDeferredRenewals(int $limit = 100, int $budgetSeconds = 0, bool $onlyImmediate = false): array
{
    global $pdo;
    $counts = [];
    $startedAt = time();
    try {
        reservationEnsureTable();
        $pdo->prepare("UPDATE reservation SET status = 'queued', updated_at = ? WHERE type = 'renew_deferred' AND status = 'processing' AND updated_at < ?")
            ->execute([time(), time() - DEFERRED_STALE_PROCESSING]);
        $stmt = $pdo->prepare("SELECT * FROM reservation WHERE type = 'renew_deferred' AND status = 'queued' ORDER BY updated_at ASC");
        $stmt->execute();
        $done = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            // سرویسی که هنوز حجم و زمان زیادی دارد لازم نیست هر دقیقه از پنل پرسیده شود
            $payload = json_decode((string)$row['payload'], true) ?: [];
            if ($onlyImmediate && empty($payload['immediate'])) {
                continue;
            }
            if (empty($payload['immediate']) && (int)($payload['next_check_at'] ?? 0) > time()) {
                $counts['later'] = ($counts['later'] ?? 0) + 1;
                continue;
            }
            if ($done >= $limit || ($budgetSeconds > 0 && time() - $startedAt >= $budgetSeconds)) {
                $counts['next_run'] = ($counts['next_run'] ?? 0) + 1;
                continue;
            }
            $done++;
            try {
                $r = deferredRenewalApply($row);
            } catch (Throwable $e) {
                error_log('deferred renewal ' . $row['id'] . ' failed: ' . $e->getMessage());
                reservationSetStatus((int)$row['id'], 'queued', null, 'processing');
                $r = 'error';
            }
            $counts[$r] = ($counts[$r] ?? 0) + 1;
        }
    } catch (Throwable $e) {
        error_log('processDueDeferredRenewals failed: ' . $e->getMessage());
    }
    return $counts;
}

// چند دقیقه‌ی دیگر دوباره پرسیده شود: هرچه حجم یا زمان باقی‌مانده کمتر، زودتر
function deferredRenewalNextCheckDelay(array $data): int
{
    $remainBytes = PHP_INT_MAX;
    $limit = (int)($data['data_limit'] ?? 0);
    if ($limit > 0) {
        $remainBytes = $limit - (int)($data['used_traffic'] ?? 0);
    }
    $remainSeconds = PHP_INT_MAX;
    $expire = (int)($data['expire'] ?? 0);
    if ($expire > 0) {
        $remainSeconds = $expire - time();
    }
    if ($remainBytes >= 5 * 1024 ** 3 && $remainSeconds >= 86400) {
        return 600;
    }
    if ($remainBytes >= 2 * 1024 ** 3 && $remainSeconds >= 6 * 3600) {
        return 180;
    }
    return 0;
}

function reservationById(int $id): ?array
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM reservation WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// وقتی کاربر سرویس را حذف می‌کند: تمدید در صف لغو و مبلغ برگشت داده می‌شود. خروجی: مبلغ برگشتی
function deferredRenewalCancelForService(string $userId, string $serviceUsername): int
{
    global $pdo;
    $refunded = 0;
    try {
        reservationClearPending($userId, ['renew', 'renew_deferred'], $serviceUsername);
        $row = deferredRenewalForService($userId, $serviceUsername);
        if ($row && $row['status'] === 'queued') {
            $stmt = $pdo->prepare("UPDATE reservation SET status = 'cancelled', updated_at = ? WHERE id = ? AND status = 'queued'");
            $stmt->execute([time(), (int)$row['id']]);
            if ($stmt->rowCount() > 0) {
                reservationRefundBalance($userId, (int)$row['price']);
                $refunded = (int)$row['price'];
            }
        }
    } catch (Throwable $e) {
        error_log('deferredRenewalCancelForService failed: ' . $e->getMessage());
    }
    return $refunded;
}

// ---------------------------------------------------------------------------
// کرون تمدید و خرید (cron_renewals.php) جدا از کرون بررسی حجم و زمان (Cron_main.php) اجرا می‌شود.
// اگر cron_renewals.php چند دقیقه اجرا نشده باشد (مثلاً هنوز در cPanel اضافه نشده)، Cron_main.php کارش را انجام می‌دهد.
// ---------------------------------------------------------------------------
const CRON_RENEWALS_STALE_SECONDS = 300;

function cronRenewalsLockPath(): string
{
    return sys_get_temp_dir() . '/bot_cron_renewals_' . md5(__DIR__) . '.lock';
}

function cronRenewalsHeartbeatPath(): string
{
    return sys_get_temp_dir() . '/bot_cron_renewals_' . md5(__DIR__) . '.beat';
}

function cronRenewalsIsRunningRegularly(): bool
{
    $path = cronRenewalsHeartbeatPath();
    clearstatcache(true, $path);
    return is_file($path) && time() - (int)filemtime($path) < CRON_RENEWALS_STALE_SECONDS;
}

// قفل کرون تمدید را می‌گیرد؛ اگر اجرای دیگری در حال کار باشد null برمی‌گرداند
function cronRenewalsAcquireLock()
{
    $lock = @fopen(cronRenewalsLockPath(), 'c');
    if (!$lock) {
        return true; // اگر فایل قفل ساخته نشد، کار متوقف نمی‌شود (ردیف‌ها خودشان قفل اتمیک دارند)
    }
    return flock($lock, LOCK_EX | LOCK_NB) ? $lock : null;
}

function runRenewalJobs(int $deferredBudget, int $purchaseBudget): void
{
    $log = function (string $msg): void {
        @error_log('[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, 3, ini_get('error_log'));
    };
    // تمدیدهای در صف (پایان دوره و تمدیدهایی که به خاطر خطای پنل در صف تلاش دوباره هستند)
    try {
        $deferredCounts = processDueDeferredRenewals(100, $deferredBudget);
        if (!empty($deferredCounts['applied']) || !empty($deferredCounts['refunded'])) {
            $log('deferred renewals ' . json_encode($deferredCounts));
        }
    } catch (Throwable $e) {
        $log('deferred renewals failed: ' . $e->getMessage());
    }
    // خریدهایی که به خاطر خطای پنل ساخته نشدند: تا ساخته شدن دوباره تلاش می‌شود
    try {
        $purchaseCounts = processPurchaseRetries(50, $purchaseBudget);
        if (!empty($purchaseCounts['created'])) {
            $log('purchase retries ' . json_encode($purchaseCounts));
        }
    } catch (Throwable $e) {
        $log('purchase retries failed: ' . $e->getMessage());
    }
    // سرویس‌هایی که حذفشان از پنل به خاطر قطعی پنل انجام نشد
    try {
        $removeCounts = processPanelRemovals(50, 15);
        if (!empty($removeCounts['removed'])) {
            $log('panel removals ' . json_encode($removeCounts));
        }
    } catch (Throwable $e) {
        $log('panel removals failed: ' . $e->getMessage());
    }
}

// دور دوم کرون در همان دقیقه (حدود ۳۰ ثانیه بعد از دور اول): فقط تمدیدهای فوری و خریدهایی که به خاطر
// خطای پنل در صف‌اند دوباره امتحان می‌شوند تا بعد از یک قطعی کوتاه، کاربر زودتر سرویسش را بگیرد.
function runRenewalRetryPass(int $deferredBudget, int $purchaseBudget): void
{
    global $pdo;
    $log = function (string $msg): void {
        @error_log('[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, 3, ini_get('error_log'));
    };
    // پنلی که در دور اول جواب نداد، الان دوباره امتحان می‌شود
    $GLOBALS['reservationDownPanels'] = [];
    try {
        $deferredCounts = processDueDeferredRenewals(100, $deferredBudget, true);
        if (!empty($deferredCounts['applied'])) {
            $log('deferred renewals (2nd pass) ' . json_encode($deferredCounts));
        }
    } catch (Throwable $e) {
        $log('deferred renewals (2nd pass) failed: ' . $e->getMessage());
    }
    try {
        $purchaseCounts = processPurchaseRetries(50, $purchaseBudget);
        if (!empty($purchaseCounts['created'])) {
            $log('purchase retries (2nd pass) ' . json_encode($purchaseCounts));
        }
    } catch (Throwable $e) {
        $log('purchase retries (2nd pass) failed: ' . $e->getMessage());
    }
}

// آیا تمدید فوری یا خریدی در صف تلاش دوباره هست؟ (اگر نه، دور دوم کرون لازم نیست)
function renewalRetriesPending(): bool
{
    global $pdo;
    try {
        reservationEnsureTable();
        $stmt = $pdo->query("SELECT COUNT(*) FROM reservation WHERE status = 'queued' AND (type = 'buy_retry' OR (type = 'renew_deferred' AND payload LIKE '%\"immediate\":true%'))");
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

// ---------------------------------------------------------------------------
// حذف سرویس از پنل: اگر پنل در آن لحظه جواب نداد، حذف در صف می‌ماند و کرون تا انجام شدن دوباره تلاش می‌کند
// (قبلاً حذف ناموفق نادیده گرفته می‌شد و کاربر برای همیشه در پنل می‌ماند)
// ---------------------------------------------------------------------------
function panelRemoveUserOrQueue(string $location, string $username, string $userId = ''): bool
{
    global $ManagePanel, $pdo;
    if ($location === '' || $username === '') {
        return false;
    }
    if (!isset($ManagePanel)) {
        $ManagePanel = new ManagePanel();
    }
    $out = $ManagePanel->RemoveUser($location, $username);
    if (is_array($out) && ($out['status'] ?? '') === 'successful') {
        return true;
    }
    try {
        reservationEnsureTable();
        $payload = json_encode(['location' => $location, 'username' => $username, 'last_error' => mb_substr((string)($out['msg'] ?? ''), 0, 200)], JSON_UNESCAPED_UNICODE);
        $exists = $pdo->prepare("SELECT id FROM reservation WHERE type = 'panel_remove' AND status IN ('queued', 'processing') AND payload LIKE ? LIMIT 1");
        $exists->execute(['%"username":' . json_encode($username) . '%']);
        if (!$exists->fetchColumn()) {
            $now = time();
            $pdo->prepare("INSERT INTO reservation (id_user, type, price, payload, status, note, created_at, updated_at) VALUES (?, 'panel_remove', 0, ?, 'queued', ?, ?, ?)")
                ->execute([$userId, $payload, mb_substr((string)($out['msg'] ?? ''), 0, 250), $now, $now]);
        }
    } catch (Throwable $e) {
        error_log('panelRemoveUserOrQueue failed: ' . $e->getMessage());
    }
    return false;
}

// از کرون تمدید هر دقیقه صدا زده می‌شود
function processPanelRemovals(int $limit = 50, int $budgetSeconds = 0): array
{
    global $pdo, $ManagePanel;
    $counts = [];
    $startedAt = time();
    try {
        reservationEnsureTable();
        if (!isset($ManagePanel)) {
            $ManagePanel = new ManagePanel();
        }
        $stmt = $pdo->prepare("SELECT * FROM reservation WHERE type = 'panel_remove' AND status = 'queued' ORDER BY updated_at ASC LIMIT " . (int)$limit);
        $stmt->execute();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $payload = json_decode((string)$row['payload'], true) ?: [];
            $location = (string)($payload['location'] ?? '');
            if (($budgetSeconds > 0 && time() - $startedAt >= $budgetSeconds) || reservationPanelSkipped($location)) {
                $counts['next_run'] = ($counts['next_run'] ?? 0) + 1;
                continue;
            }
            $out = $ManagePanel->RemoveUser($location, (string)($payload['username'] ?? ''));
            if (is_array($out) && ($out['status'] ?? '') === 'successful') {
                $pdo->prepare("UPDATE reservation SET status = 'done', updated_at = ? WHERE id = ?")->execute([time(), (int)$row['id']]);
                $counts['removed'] = ($counts['removed'] ?? 0) + 1;
            } else {
                reservationNotePanelResponse($location, $out);
                $pdo->prepare("UPDATE reservation SET note = ?, updated_at = ? WHERE id = ?")
                    ->execute([mb_substr((string)($out['msg'] ?? ''), 0, 250), time(), (int)$row['id']]);
                $counts['retry'] = ($counts['retry'] ?? 0) + 1;
            }
        }
    } catch (Throwable $e) {
        error_log('processPanelRemovals failed: ' . $e->getMessage());
    }
    return $counts;
}
