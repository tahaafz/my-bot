<?php
/**
 * cron_renewals.php — کرون تمدیدهای در صف و ساخت خریدهایی که به خاطر خطای پنل ساخته نشدند
 * ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
 * زمان‌بندی: هر ۱ دقیقه یکبار، جدا از Cron_main.php
 * در هر اجرا، اگر تمدید فوری یا خریدی در صف تلاش دوباره باشد، حدود ۳۰ ثانیه بعد یک بار دیگر امتحان می‌شود
 * (قطعی‌های شبکه بین بات و پنل معمولاً چند ده ثانیه‌اند).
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

$startedAt = time();
@touch(cronRenewalsHeartbeatPath());
runRenewalJobs(30, 15);
@touch(cronRenewalsHeartbeatPath());

// دور دوم در همان دقیقه
$secondPassAt = (int)(getenv('CRON_RENEWALS_SECOND_PASS_AT') ?: 30);
if (renewalRetriesPending()) {
    $wait = $startedAt + $secondPassAt - time();
    if ($wait > 0) {
        sleep($wait);
    }
    // اگر دور اول طول کشید، دور دوم کوتاه‌تر است تا اجرا تا دقیقه‌ی بعد تمام شود
    $left = max(0, 55 - (time() - $startedAt));
    if ($left >= 10) {
        runRenewalRetryPass(max(5, $left - 15), max(5, (int)floor(($left - 15) / 2)));
        @touch(cronRenewalsHeartbeatPath());
    }
}
