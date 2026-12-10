<?php
// ONE-TIME, to be removed: gives a test account to the users whose test failed while the bot
// could not reach the panel (10 Dec 2026, 03:05-10:30). Run from cron.php; each user gets one account once.
if (!isset($pdo)) {
    return;
}
require_once __DIR__ . '/panels.php';
require_once __DIR__ . '/text.php';
require_once __DIR__ . '/jdf.php';

function oneShotTestAccounts(array $userIds): void
{
    global $pdo, $textbotlang;
    $doneDir = is_writable(__DIR__ . '/../../env') ? __DIR__ . '/../../env' : sys_get_temp_dir();
    $doneFile = $doneDir . '/.oneshot_tests_done_' . md5(__DIR__) . '.json';
    $done = json_decode((string)@file_get_contents($doneFile), true) ?: [];
    $markDone = function (string $id, string $result) use (&$done, $doneFile) {
        $done[$id] = $result . ' ' . date('Y-m-d H:i:s');
        @file_put_contents($doneFile, json_encode($done, JSON_UNESCAPED_UNICODE));
    };

    $setting = select("setting", "*");
    // the first active panel with test accounts on, chosen the same way as the bot's test button
    $panel = null;
    foreach ($pdo->query("SELECT * FROM marzban_panel")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ((!isset($row['status']) || (int)$row['status'] === 1) && ($row['test_enabled'] ?? '0') === '1') {
            $panel = $row;
            break;
        }
    }
    if (!$panel) {
        error_log('oneshot test accounts: no panel with test accounts enabled');
        return;
    }
    $ManagePanel = new ManagePanel();

    foreach ($userIds as $id) {
        $id = (string)$id;
        if (isset($done[$id])) {
            continue;
        }
        $user = select("user", "*", "id", $id, "select");
        if (!$user) {
            $markDone($id, 'no such user');
            continue;
        }
        $has = $pdo->prepare("SELECT COUNT(*) FROM TestAccount WHERE id_user = ?");
        $has->execute([$id]);
        if ((int)$has->fetchColumn() > 0) {
            $markDone($id, 'already has a test account');
            continue;
        }

        $username = generateUsername($id, $panel['MethodUsername'], $user['username'], bin2hex(random_bytes(2)), '');
        if (!is_string($username) || $username === '') {
            $username = $id . '_' . bin2hex(random_bytes(2));
        }
        $existing = $ManagePanel->DataUser($panel['name_panel'], $username);
        if (isset($existing['username'])) {
            $username .= random_int(1000000, 9999999);
        }
        $volumeMb = !empty($panel['test_volume']) ? (int)$panel['test_volume'] : (int)$setting['val_usertest'];
        $out = $ManagePanel->createUser($panel['name_panel'], $username, [
            'expire' => strtotime("+" . $setting['time_usertest'] . "hours"),
            'data_limit' => $volumeMb * 1048576,
        ]);
        if (($out['status'] ?? '') !== 'successful' || empty($out['username'])) {
            // panel problem: the next cron run tries again
            error_log('oneshot test account for ' . $id . ' failed: ' . json_encode($out['msg'] ?? null, JSON_UNESCAPED_UNICODE));
            continue;
        }

        $pdo->prepare("INSERT IGNORE INTO TestAccount (id_user, id_invoice, username, Service_location, time_sell) VALUES (?, ?, ?, ?, ?)")
            ->execute([$id, bin2hex(random_bytes(2)), $username, $panel['name_panel'], jdate('Y/m/d')]);
        update("user", "limit_usertest", max(0, (int)$user['limit_usertest'] - 1), "id", $id);
        $markDone($id, 'created ' . $username);

        $configs = '';
        foreach ($out['configs'] ?? [] as $c) {
            $c = trim((string)$c);
            if ($c !== '') {
                $configs .= "\n<code>" . htmlspecialchars($c) . "</code>";
            }
        }
        $info = json_encode(['inline_keyboard' => [
            [['text' => $setting['time_usertest'] . " ساعت", 'callback_data' => "Service_time"], ['text' => $textbotlang['users']['time-Service'], 'callback_data' => "Service_time"]],
            [['text' => $volumeMb . " مگابایت", 'callback_data' => "Volume_constraint"], ['text' => $textbotlang['users']['Volume-Service'], 'callback_data' => "Volume_constraint"]],
            [['text' => $textbotlang['users']['help']['btninlinebuy'], 'callback_data' => "helpbtn"]],
        ]]);
        sendmessage($id, "🙏 ساخت اکانت تست شما به خاطر یک اختلال موقت انجام نشده بود. اختلال برطرف شد و اکانت تست شما ساخته شد.

🔑 اشتراک تست شما با موفقیت ساخته شد.

👤 نام کاربری شما : <code>$username</code>", $info, 'HTML');
        if ($configs !== '') {
            sendmessage($id, "🔗 کانفیگ‌های دستی اتصال:\n" . $configs, null, 'HTML');
        }
        sendmessage($id, $textbotlang['users']['selectoption'], mainMenuKeyboard($id), 'HTML');
        if (!empty($setting['Channel_Report'])) {
            sendmessage($setting['Channel_Report'], " ⚜️ اکانت تست داده شد (جبران اختلال)

⚙️ کانفیگ <code>$username</code> برای کاربر ساخته شد

⚜️ نام کاربری کاربر: @{$user['username']}
آیدی عددی کاربر : <code>$id</code>", null, 'HTML');
        }
    }
}

oneShotTestAccounts(['970189536', '5885743128', '8280777272']);
