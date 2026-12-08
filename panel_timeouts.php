<?php
// زمان انتظار برای جواب پنل‌ها (مرزبان و x-ui) در همه‌ی بخش‌ها.
// پنل ممکن است کند باشد ولی معمولاً جواب می‌دهد؛ پس برای جواب زیاد صبر می‌کنیم،
// ولی اگر اصلاً وصل نشد (قطعی شبکه یا پنل) زودتر خطا می‌دهیم. اتصال عادی به پنل کمتر از یک ثانیه طول می‌کشد.
if (!defined('PANEL_CONNECT_TIMEOUT')) {
    define('PANEL_CONNECT_TIMEOUT', 10);  // ثانیه: حداکثر انتظار برای برقرار شدن اتصال
}
if (!defined('PANEL_TIMEOUT')) {
    define('PANEL_TIMEOUT', 120);         // ثانیه: حداکثر انتظار برای جواب کامل پنل
}
if (!defined('PANEL_CONNECT_RETRY_DELAY')) {
    define('PANEL_CONNECT_RETRY_DELAY', 2); // ثانیه: فاصله تا تلاش دوباره وقتی اتصال اصلاً برقرار نشد
}

// اجرای درخواست پنل و ثبت اینکه آیا پنل اصلاً جواب داد یا نه (قطع، تایم‌اوت یا خطای ۵xx).
// «کاربر پیدا نشد» جواب معتبر پنل است و قطعی حساب نمی‌شود.
// اگر اتصال اصلاً برقرار نشد (درخواست به پنل نرسیده)، یک بار دیگر تلاش می‌شود؛ قطعی‌های شبکه معمولاً چند ثانیه‌اند.
// درخواستی که به پنل رسیده دوباره فرستاده نمی‌شود تا کاری دو بار انجام نشود.
function panelCurlExec($handle)
{
    $raw = curl_exec($handle);
    if ($raw === false && !panelCurlConnected($handle)) {
        sleep(PANEL_CONNECT_RETRY_DELAY);
        $raw = curl_exec($handle);
    }
    $code = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $GLOBALS['panel_last_transport_failed'] = ($raw === false || $raw === '' || $code === 0 || $code >= 500);
    return $raw;
}

// آیا اتصال TCP به پنل برقرار شد؟ (اگر نه، درخواست اصلاً به پنل نرسیده است)
function panelCurlConnected($handle): bool
{
    $errno = curl_errno($handle);
    if (in_array($errno, [6, 7], true)) { // پیدا نشدن آدرس یا رد شدن اتصال
        return false;
    }
    return (float)curl_getinfo($handle, CURLINFO_CONNECT_TIME) > 0;
}
