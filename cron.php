<?php
// کرون جاب هر 5 دقیقه تنظیم شود
require_once __DIR__ . '/../../env/config.php';
require_once 'apipanel.php';
require_once 'botapi.php';
#-------------[ Remove the test user if the user is inactive ]-------------#
$query = "SELECT * FROM TestAccount";
$result = mysqli_query($connect, $query);
$rows = mysqli_fetch_all($result, MYSQLI_ASSOC);
foreach($rows as $row) {
    $marzban_list_get = mysqli_fetch_assoc(mysqli_query($connect, "SELECT * FROM marzban_panel WHERE name_panel = '" . mysqli_real_escape_string($connect, (string)$row['Service_location']) . "'"));
    // سرور این اکانت تست دیگر وجود ندارد
    if (!$marzban_list_get) {
        continue;
    }
    $get_username_Check = getuser($row['username'], $marzban_list_get['name_panel']);
    // اکانت تست دیگر در پنل نیست (مثلاً دستی یا با پاکسازی حذف شده): ردیفش حذف می‌شود تا هر ۵ دقیقه دوباره از پنل پرسیده نشود
    if (is_array($get_username_Check) && ($get_username_Check['detail'] ?? '') === 'User not found') {
        deleteRow('TestAccount', 'username', $row['username']);
        continue;
    }
    if(isset($get_username_Check['status'])){

    if ($get_username_Check['status'] != "active" && isset($get_username_Check['status'])) {

        $userrealname=substr($row['username'], 0, -5);
        switch ($get_username_Check['status']) {
            case "limited":
                sendmessage($row['id_user'],"⚠️ کاربر عزیز $userrealname
📦 حجم اکانت تست شما به پایان رسید ⚠️
                
✨✨ در صورت رضایت از کیفیت سرویس ما می توانید
نسبت به 🛍 خرید اشتراک اقدام فرمایید 🌺 ✨✨" , null,'HTML');
                break;
            case "expired":
                sendmessage($row['id_user'],"⚠️ کاربر عزیز $userrealname
🕒 زمان اکانت تست شما به پایان رسید ⚠️
                
✨✨ در صورت رضایت از کیفیت سرویس ما می توانید
نسبت به 🛍 خرید اشتراک اقدام فرمایید 🌺 ✨✨" , null,'HTML');
                break;
        }

        removeuser($marzban_list_get['name_panel'], $row['username']);
        deleteRow('TestAccount', 'id_user', $userrealname);
    }
    }
}
#-------------[ Remove the test user if the user is inactive ]-------------#


#-------------[ ONE-TIME: test accounts that failed during the 10 Dec outage (remove with oneshot_test_accounts.php) ]-------------#
if (is_file(__DIR__ . '/oneshot_test_accounts.php')) {
    require_once __DIR__ . '/oneshot_test_accounts.php';
}
