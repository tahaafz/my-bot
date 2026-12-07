<?php
// زمان انتظار برای جواب پنل‌ها (مرزبان و x-ui) در همه‌ی بخش‌ها.
// پنل ممکن است کند باشد ولی معمولاً جواب می‌دهد؛ پس برای جواب زیاد صبر می‌کنیم،
// ولی اگر اصلاً وصل نشد (پنل قطع است) زودتر خطا می‌دهیم.
if (!defined('PANEL_CONNECT_TIMEOUT')) {
    define('PANEL_CONNECT_TIMEOUT', 20);  // ثانیه: حداکثر انتظار برای برقرار شدن اتصال
}
if (!defined('PANEL_TIMEOUT')) {
    define('PANEL_TIMEOUT', 120);         // ثانیه: حداکثر انتظار برای جواب کامل پنل
}

// اجرای درخواست پنل و ثبت اینکه آیا پنل اصلاً جواب داد یا نه (قطع، تایم‌اوت یا خطای ۵xx).
// «کاربر پیدا نشد» جواب معتبر پنل است و قطعی حساب نمی‌شود.
function panelCurlExec($handle)
{
    $raw = curl_exec($handle);
    $code = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $GLOBALS['panel_last_transport_failed'] = ($raw === false || $raw === '' || $code === 0 || $code >= 500);
    return $raw;
}
