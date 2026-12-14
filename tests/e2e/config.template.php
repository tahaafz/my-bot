<?php
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
// Test-only config for the e2e harness. Never used in production.
$APIKEY = 'E2E_TEST_TOKEN';
$usernamebot = 'e2e_test_bot';
$dbname = getenv('E2E_DB') ?: 'bot_e2e';
$dbuser = getenv('E2E_DB_USER') ?: 'root';
$dbpass = getenv('E2E_DB_PASS') ?: '';
$dbhost = getenv('E2E_DB_HOST') ?: '127.0.0.1';
$pdo = new PDO("mysql:host=$dbhost;dbname=$dbname;charset=utf8mb4", $dbuser, $dbpass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
// مثل config پیشنهادی سرور: وبهوک (index.php) بدون اتصال mysqli اجرا می‌شود
$connect = null;
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') !== 'index.php') {
    $connect = mysqli_connect($dbhost, $dbuser, $dbpass, $dbname);
    mysqli_set_charset($connect, 'utf8mb4');
}
$admin_ids = ['900'];
$report_admin_id = '901';
$receipt_admin_id = '902';
// Connection troubleshooting page: links point at the local bot, ip-api is replaced by fake_panel.php
$diag_base_url = dirname(getenv('E2E_BOT_URL') ?: 'http://127.0.0.1:18080/index.php');
$diag_ipinfo_url = (getenv('E2E_PANEL_URL') ?: 'http://127.0.0.1:18082') . '/ipapi/{ip}';
$diag_speed_secret = 'test-secret';
$diag_speed_nodes = [
    'cdn.example.com:443' => 'https://speed1.example.com:9443',
    'node2.example.com:8443' => 'https://speed2.example.com:9443',
    'node3.example.com:8443' => 'https://speed3.example.com:9443',
    'node4.example.com:8443' => 'https://speed4.example.com:9443',
    'node5.example.com:8443' => 'https://speed5.example.com:9443',
    'node6.example.com:8443' => 'https://speed6.example.com:9443',
];
// صاحب کارت‌های تراستد (کارت ۱ بی‌صدا است، کارت ۲ پیام واریز را می‌گیرد)
$CartTrustedUserId1 = '951';
$CartTrustedUserId2 = '952';
