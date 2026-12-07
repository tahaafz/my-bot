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
    // در صورت شکست، performServiceRenewal مبلغ را برگشت داده و به کاربر اطلاع داده است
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
function performServiceRenewal(array $userRow, array $nameloc, array $product, array $marzban_list_get, int $priceProduct, bool $deferred = false): bool
{
    global $pdo, $report_admin_id, $textbotlang, $ManagePanel;
    if (!isset($ManagePanel)) {
        $ManagePanel = new ManagePanel();
    }
    $from_id = (string)$userRow['id'];
    $username = (string)($userRow['username'] ?? '');
    $serviceUsername = (string)$nameloc['username'];
    $usernamepanel = $serviceUsername;

    $currentData = null;
    for ($di = 1; $di <= 3; $di++) {
        $currentData = $ManagePanel->DataUser($nameloc['Service_location'], $serviceUsername);
        if (!empty($currentData) && isset($currentData['username'])) break;
        if ($di < 3) sleep(1);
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
        reservationRefundBalance($from_id, $priceProduct);
        update("user", "Processing_value_one", "none", "id", $from_id);
        sendmessage($from_id, "❌ در حال حاضر امکان دریافت اطلاعات سرویس از پنل وجود ندارد.\n\nمبلغ به کیف پول شما برگشت. لطفاً چند دقیقه دیگر مجدد تلاش کنید.", null, 'HTML');
        sendmessage($report_admin_id, "⚠️ خطا در دریافت اطلاعات سرویس (تمدید لغو شد)\n👤 یوزر: <code>$from_id</code> @$username\n🖥 پنل: {$nameloc['Service_location']}\n👤 نام کاربری پنل: <code>$usernamepanel</code>", null, 'HTML');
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
    $maxRetries = 5;
    $data_limit = 0;
    $newDate = 0;
    if ($marzban_list_get['type'] == "marzban" || $marzban_list_get['type'] == "x-ui_single") {
        $date = strtotime("+" . $product['Service_time'] . "day");
        $newDate = strtotime(date("Y-m-d H:i:s", $date));
        $renewalVolume = (int)$product['Volume_constraint'] * 1024 * 1024 * 1024;
        $currentLimit = (int)($currentData['data_limit'] ?? 0);
        $renewMode = $marzban_list_get['renew_mode'] ?? 'addvolume';
        if ($renewMode === 'replaceVolume') {
            $data_limit = $renewalVolume;
        } else {
            $data_limit = $currentLimit > 0 ? $currentLimit + $renewalVolume : $renewalVolume;
        }
        $datam = array(
            "expire" => $newDate,
            "data_limit" => $data_limit
        );
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $modifyResult = $ManagePanel->Modifyuser($serviceUsername, $nameloc['Service_location'], $datam);
            if (is_array($modifyResult) && ($modifyResult['status'] ?? '') === 'successful') {
                break;
            }
            if ($attempt < $maxRetries) {
                sleep(3);
            }
        }
        if ($renewMode === 'replaceVolume' && is_array($modifyResult) && ($modifyResult['status'] ?? '') === 'successful') {
            $ManagePanel->ResetUserDataUsage($nameloc['Service_location'], $serviceUsername);
        }
    }
    if (!is_array($modifyResult) || ($modifyResult['status'] ?? '') !== 'successful') {
        if ($deferred) {
            return false;
        }
        reservationRefundBalance($from_id, $priceProduct);
        $msgPanel = is_array($modifyResult) ? ($modifyResult['msg'] ?? 'خطای نامشخص پنل') : 'پاسخ نامعتبر از پنل';
        $msgPanel = htmlspecialchars((string) $msgPanel, ENT_QUOTES, 'UTF-8');
        sendmessage($from_id, "❌ تمدید سرویس در پنل انجام نشد و مبلغ به کیف پول شما برگشت.\n\nلطفا مجدد امتحان کنید", null, 'HTML');
        sendmessage($report_admin_id, "⚠️ خطا در تمدید سرویس\n\n👤 یوزر: <code>$from_id</code> @$username\n🖥 پنل: {$nameloc['Service_location']}\n👤 نام کاربری پنل: <code>$usernamepanel</code>\n❌ خطای پنل: <code>$msgPanel</code>", null, 'HTML');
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
    sendmessage('1201211766', $text_report, null, 'HTML');
    return true;
}

// ---------------------------------------------------------------------------
// منطق مشترک خرید سرویس جدید. مبلغ قبلاً از کیف پول کسر شده است؛
// در صورت شکست ساخت، مبلغ برگشت داده می‌شود.
// ---------------------------------------------------------------------------
function performServicePurchase(array $userRow, array $marzban_list_get, array $info_product, string $username_ac, int $priceproduct, ?string $discountCode = null): bool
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
    $dataoutput = $ManagePanel->createUser($location, $username_ac, $datac);
    if (empty($dataoutput['username'])) {
        reservationRefundBalance($from_id, $priceproduct);
        $pdo->prepare("DELETE FROM invoice WHERE id_invoice = ? AND id_user = ?")->execute([$randomString, $from_id]);
        $errMsg = json_encode($dataoutput['msg'] ?? null, JSON_UNESCAPED_UNICODE);
        sendmessage($from_id, $textbotlang['users']['sell']['ErrorConfig'], mainMenuKeyboard($from_id), 'HTML');
        $texterros = "
⭕️ یک کاربر قصد دریافت اکانت داشت که ساخت کانفیگ با خطا مواجه شده و به کاربر کانفیگ داده نشد
✍️ دلیل خطا :
{$errMsg}
آیدی کابر : $from_id
نام کاربری کاربر : @$username";
        foreach ((array)$admin_ids as $admin) {
            sendmessage($admin, $texterros, null, 'HTML');
        }
        step('home', $from_id);
        return false;
    }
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
    step('home', $from_id);
    return true;
}

// ---------------------------------------------------------------------------
// تمدید در پایان دوره (برای سرورهای «جایگزینی حجم»)
// مبلغ همان لحظه کسر می‌شود و ردیف با وضعیت queued ذخیره می‌شود. کرون هر دقیقه
// وضعیت سرویس را از پنل می‌گیرد و وقتی حجم یا زمان تمام شد تمدید را اعمال می‌کند.
// ---------------------------------------------------------------------------
const DEFERRED_LOW_BYTES = 209715200;        // ۲۰۰ مگ یا کمتر باقی‌مانده = پایان حجم
const DEFERRED_EXPIRE_MARGIN = 1800;         // ۳۰ دقیقه یا کمتر تا انقضا = پایان زمان
const DEFERRED_GIVE_UP_SECONDS = 21600;      // اگر ۶ ساعت اعمال نشد، پول برگشت داده می‌شود
const DEFERRED_STALE_PROCESSING = 900;       // ردیف گیرکرده در processing بعد از ۱۵ دقیقه آزاد می‌شود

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
    if (deferredRenewalForService($userId, $serviceUsername, $reservationId)) {
        return ['ok' => false, 'reason' => 'already_queued'];
    }
    if (!reservationChargeBalance($userId, $price)) {
        return ['ok' => false, 'retry' => true];
    }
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
    reservationClearPending($userId, ['renew', 'renew_deferred'], $serviceUsername);
    update("user", "Processing_value_one", "none", "id", $userId);

    $svc = htmlspecialchars($serviceUsername, ENT_QUOTES, 'UTF-8');
    sendmessage($userId, "✅ تمدید سرویس <code>{$svc}</code> در صف قرار گرفت.\n\n💰 مبلغ " . number_format($price) . " تومان از کیف پول شما کسر شد.\n⏳ به محض اتمام حجم یا زمان فعلی سرویس، تمدید به‌صورت خودکار اعمال می‌شود و چیزی از حجم یا روزهای باقی‌مانده شما از بین نمی‌رود.\n\nدر صورت انصراف، با دکمه زیر تمدید لغو و مبلغ به کیف پول برگشت داده می‌شود.", json_encode([
        'inline_keyboard' => [
            [['text' => '❌ لغو تمدید در صف', 'callback_data' => 'cancel_deferred_' . $id]],
            [['text' => '🏠 بازگشت به اطلاعات سرویس', 'callback_data' => 'product_' . $serviceUsername]],
        ]
    ]), 'HTML');
    if (!empty($report_admin_id)) {
        $tg = htmlspecialchars((string)($userRow['username'] ?? ''), ENT_QUOTES, 'UTF-8');
        sendmessage($report_admin_id, "⏳ تمدید در پایان دوره ثبت شد\n\n🪪 آیدی: <code>{$userId}</code> @{$tg}\n👤 نام کاربری پنل: <code>{$svc}</code>\n🛍 محصول: " . htmlspecialchars((string)($product['name_product'] ?? ''), ENT_QUOTES, 'UTF-8') . "\n💰 مبلغ: " . number_format($price) . " تومان", null, 'HTML');
    }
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
        $data = $ManagePanel->DataUser($invoice['Service_location'], $serviceUsername);
    }
    if (!$panel || (int)($panel['status'] ?? 1) !== 1 || empty($data['username'])) {
        // وضعیت سرویس معلوم نیست؛ دقیقه‌ی بعد دوباره بررسی می‌شود (پنل قطع بودن، شمارش خطا نیست)
        reservationSetStatus($id, 'queued', 'panel_unreachable', 'processing');
        return 'retry';
    }
    if (!deferredRenewalIsDue($data)) {
        reservationSetStatus($id, 'queued', null, 'processing');
        return 'not_due';
    }
    $userRow = select("user", "*", "id", $userId, "select");
    if (!$userRow) {
        reservationSetStatus($id, 'queued', null, 'processing');
        return 'retry';
    }
    $product = (array)($payload['product'] ?? []);
    if (!isset($payload['notified_at'])) {
        sendmessage($userId, "⏳ حجم یا زمان سرویس <code>{$svc}</code> به پایان رسید؛ تمدید در صف شما در حال اعمال است...", null, 'HTML');
        $payload['notified_at'] = time();
    }
    if (performServiceRenewal($userRow, $invoice, $product, $panel, $price, true)) {
        $pdo->prepare("UPDATE reservation SET status = 'done', payload = ?, updated_at = ? WHERE id = ?")
            ->execute([json_encode($payload, JSON_UNESCAPED_UNICODE), time(), $id]);
        return 'applied';
    }
    return deferredRenewalRetry($row, $payload, 'panel_modify_failed');
}

function deferredRenewalRetry(array $row, array $payload, string $reason): string
{
    global $pdo, $report_admin_id;
    $id = (int)$row['id'];
    $payload['first_failed_at'] = $payload['first_failed_at'] ?? time();
    if (time() - (int)$payload['first_failed_at'] >= DEFERRED_GIVE_UP_SECONDS) {
        $svc = htmlspecialchars((string)($payload['username'] ?? ''), ENT_QUOTES, 'UTF-8');
        deferredRenewalRefund($row, 'failed', "❌ اعمال تمدید در صف سرویس <code>{$svc}</code> به دلیل خطای سرور ممکن نشد و مبلغ " . number_format((int)$row['price']) . " تومان به کیف پول شما برگشت. لطفاً دوباره تمدید کنید.");
        if (!empty($report_admin_id)) {
            sendmessage($report_admin_id, "⚠️ تمدید در صف بعد از ۶ ساعت اعمال نشد و مبلغ برگشت داده شد\n\n🪪 آیدی: <code>{$row['id_user']}</code>\n👤 نام کاربری پنل: <code>{$svc}</code>\n❌ دلیل: {$reason}", null, 'HTML');
        }
        return 'refunded';
    }
    $pdo->prepare("UPDATE reservation SET status = 'queued', payload = ?, note = ?, updated_at = ? WHERE id = ? AND status = 'processing'")
        ->execute([json_encode($payload, JSON_UNESCAPED_UNICODE), $reason, time(), $id]);
    return 'retry';
}

// از کرون (هر دقیقه) صدا زده می‌شود
function processDueDeferredRenewals(int $limit = 100): array
{
    global $pdo;
    $counts = [];
    try {
        reservationEnsureTable();
        $pdo->prepare("UPDATE reservation SET status = 'queued', updated_at = ? WHERE type = 'renew_deferred' AND status = 'processing' AND updated_at < ?")
            ->execute([time(), time() - DEFERRED_STALE_PROCESSING]);
        $stmt = $pdo->prepare("SELECT * FROM reservation WHERE type = 'renew_deferred' AND status = 'queued' ORDER BY updated_at ASC LIMIT " . (int)$limit);
        $stmt->execute();
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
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

function deferredRenewalCancelByUser(string $userId, int $id): bool
{
    global $pdo;
    reservationEnsureTable();
    $stmt = $pdo->prepare("UPDATE reservation SET status = 'cancelled', updated_at = ? WHERE id = ? AND id_user = ? AND type = 'renew_deferred' AND status = 'queued'");
    $stmt->execute([time(), $id, $userId]);
    if ($stmt->rowCount() === 0) {
        return false;
    }
    $row = reservationById($id);
    reservationRefundBalance($userId, (int)$row['price']);
    return true;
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
