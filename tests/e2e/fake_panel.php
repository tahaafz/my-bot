<?php
if (PHP_SAPI !== 'cli-server' || !getenv('E2E_PANEL_STATE')) { http_response_code(404); exit; }
// Fake Marzban panel. State lives in E2E_PANEL_STATE (JSON); a file E2E_PANEL_STATE.fail makes every write fail.
$stateFile = getenv('E2E_PANEL_STATE');
// Fake ip-api.com for the connection-troubleshooting page: /ipapi/{ip}
if (preg_match('~^/ipapi/([^/?]+)~', $_SERVER['REQUEST_URI'] ?? '', $ipm)) {
    header('Content-Type: application/json');
    $ip = urldecode($ipm[1]);
    $map = [
        '5.' => ['countryCode' => 'IR', 'isp' => 'Mobile Communication Company of Iran PLC', 'as' => 'AS197207 Mobile Communication Company of Iran PLC'],
        '2.' => ['countryCode' => 'IR', 'isp' => 'Iran Cell Service and Communication Company', 'as' => 'AS44244 Iran Cell Service and Communication Company'],
        '37.' => ['countryCode' => 'IR', 'proxy' => true],
        '185.' => ['countryCode' => 'DE', 'isp' => 'Hetzner Online GmbH', 'as' => 'AS24940 Hetzner Online GmbH', 'hosting' => true],
    ];
    foreach ($map as $prefix => $d) {
        if (str_starts_with($ip, $prefix)) { echo json_encode(['status' => 'success'] + $d); exit; }
    }
    echo json_encode(['status' => 'fail', 'message' => 'reserved range']);
    exit;
}
$fail = file_exists($stateFile . '.fail');
$fp = fopen($stateFile . '.lock', 'c');
flock($fp, LOCK_EX);
$state = file_exists($stateFile) ? (json_decode(file_get_contents($stateFile), true) ?: []) : [];
$method = $_SERVER['REQUEST_METHOD'];
file_put_contents($stateFile . '.log', $method . ' ' . ($_SERVER['REQUEST_URI'] ?? '') . "\n", FILE_APPEND);
// E2E_PANEL_STATE.down: the panel answers every call with a non-JSON error page (outage)
if (file_exists($stateFile . '.down') && ($_SERVER['REQUEST_URI'] ?? '') !== '/api/admin/token') {
    http_response_code(502);
    echo '<html>502 Bad Gateway</html>';
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// E2E_PANEL_STATE.revoked: tokens listed there (one per line) are refused with 401, like an expired Marzban token
$revoked = file_exists($stateFile . '.revoked') ? array_filter(array_map('trim', file($stateFile . '.revoked'))) : [];
$bearer = preg_replace('/^Bearer\s+/', '', $_SERVER['HTTP_AUTHORIZATION'] ?? '');
if ($path !== '/api/admin/token' && $bearer !== '' && in_array($bearer, $revoked, true)) {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode(['detail' => 'Could not validate credentials']);
    exit;
}
$body = json_decode(file_get_contents('php://input'), true) ?: [];
header('Content-Type: application/json');

function out($code, $data) { http_response_code($code); echo json_encode($data); }
function userView($u) {
    $status = 'active';
    if (!empty($u['expire']) && $u['expire'] < time()) { $status = 'expired'; }
    elseif (!empty($u['data_limit']) && ($u['used_traffic'] ?? 0) >= $u['data_limit']) { $status = 'limited'; }
    return $u + [
        'status' => $status, 'used_traffic' => 0, 'online_at' => null,
        'links' => ['vless://' . $u['username'] . '@example.com:443'],
        'subscription_url' => 'https://sub.example.com/sub/' . $u['username'],
    ];
}

if ($path === '/api/admin/token') {
    out(200, ['access_token' => 'fake-token']);
} elseif ($path === '/api/user' && $method === 'POST') {
    if ($fail) { out(400, ['detail' => 'fake panel failure']); }
    elseif (isset($state[$body['username']])) { out(409, ['detail' => 'User already exists']); }
    else {
        $state[$body['username']] = ['username' => $body['username'], 'expire' => $body['expire'] ?? 0, 'data_limit' => $body['data_limit'] ?? 0, 'used_traffic' => 0];
        // E2E_PANEL_STATE.lose_create: the user is created but the reply is lost (once)
        if (file_exists($stateFile . '.lose_create')) {
            @unlink($stateFile . '.lose_create');
            http_response_code(504);
            echo '';
        } else {
            out(200, userView($state[$body['username']]));
        }
    }
} elseif (preg_match('~^/api/user/([^/]+)(/reset)?$~', $path, $m)) {
    $name = urldecode($m[1]);
    if (!isset($state[$name])) { out(404, ['detail' => 'User not found']); }
    elseif (!empty($m[2])) {
        // E2E_PANEL_STATE.fail_reset: only the usage reset fails
        if ($fail || file_exists($stateFile . '.fail_reset')) { out(400, ['detail' => 'fake panel failure']); }
        else { $state[$name]['used_traffic'] = 0; out(200, userView($state[$name])); }
    } elseif ($method === 'GET') { out(200, userView($state[$name])); }
    elseif ($method === 'PUT') {
        if ($fail) { out(400, ['detail' => 'fake panel failure']); }
        else { $state[$name] = array_merge($state[$name], array_intersect_key($body, ['expire' => 1, 'data_limit' => 1])); out(200, userView($state[$name])); }
    } elseif ($method === 'DELETE') {
        if ($fail) { out(400, ['detail' => 'fake panel failure']); }
        else { unset($state[$name]); out(200, ['detail' => 'User successfully deleted']); }
    }
    else { out(405, ['detail' => 'method']); }
} else {
    out(404, ['detail' => 'not found']);
}
file_put_contents($stateFile, json_encode($state));
flock($fp, LOCK_UN);
