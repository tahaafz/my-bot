<?php
/**
 * cron_renewals.php — کرون تمدیدهای در صف و ساخت خریدهایی که به خاطر خطای پنل ساخته نشدند
 * ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
 * زمان‌بندی: هر ۱ دقیقه یکبار، جدا از Cron_main.php
 *   * * * * * php /path/to/cron_renewals.php >> /dev/null 2>&1
 *
 * جدا از Cron_main.php اجرا می‌شود تا بررسی حجم و زمان سرویس‌ها روی پنل کند،
 * تمدید یا ساخت سرویسِ پرداخت‌شده‌ی کاربر را عقب نیندازد.
 * اگر این کرون اجرا نشود، Cron_main.php بعد از چند دقیقه کار آن را انجام می‌دهد.
 */

ini_set('error_log', __DIR__ . '/cron_renewals_errors.log');
date_default_timezone_set('Asia/Tehran');

require_once __DIR__ . '/../../env/config.php';
require_once __DIR__ . '/apipanel.php';
require_once __DIR__ . '/panels.php';
require_once __DIR__ . '/botapi.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/reservation.php';

// اگر اجرای قبلی هنوز تمام نشده، این اجرا کاری نمی‌کند (قفل با تمام شدن پروسه خودکار آزاد می‌شود)
$lock = cronRenewalsAcquireLock();
if (!$lock) {
    @touch(cronRenewalsHeartbeatPath());
    exit;
}

@touch(cronRenewalsHeartbeatPath());
runRenewalJobs(45, 25);
@touch(cronRenewalsHeartbeatPath());
