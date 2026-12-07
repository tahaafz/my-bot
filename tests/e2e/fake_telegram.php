<?php
if (PHP_SAPI !== 'cli-server' || !getenv('E2E_TELEGRAM_LOG')) { http_response_code(404); exit; }
// Fake Telegram Bot API: logs each call as one JSON line and answers ok.
$log = getenv('E2E_TELEGRAM_LOG');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (!preg_match('~^/bot[^/]+/(\w+)$~', $path, $m)) {
    http_response_code(404);
    echo json_encode(['ok' => false]);
    return;
}
$method = strtolower($m[1]);
$params = $_POST + $_GET;
if (!empty($_FILES)) {
    foreach ($_FILES as $k => $f) {
        $params[$k] = '[file]';
    }
}
$raw = file_get_contents('php://input');
if ($params === [] && $raw !== '') {
    $params = json_decode($raw, true) ?: ['raw' => $raw];
}
$fp = fopen($log, 'a');
flock($fp, LOCK_EX);
fwrite($fp, json_encode(['method' => $method, 'params' => $params], JSON_UNESCAPED_UNICODE) . "\n");
flock($fp, LOCK_UN);
fclose($fp);
header('Content-Type: application/json');
if ($method === 'getchatmember') {
    echo json_encode(['ok' => true, 'result' => ['status' => 'member']]);
    return;
}
echo json_encode(['ok' => true, 'result' => ['message_id' => random_int(1000, 999999), 'chat' => ['id' => $params['chat_id'] ?? 0]]]);
