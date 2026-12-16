<?php
// عیب‌یابی اتصال: لینک امضاشده، وضعیت سرویس‌ها، اپراتور کاربر، نتیجه‌گیری و گزارش ادمین.
// صفحهٔ وب در diag.php است؛ این فایل فقط منطق و ذخیره‌سازی را دارد (از functions.php لود می‌شود).

const DIAG_BUTTON_TEXT = '🔍 عیب‌یابی اتصال';
const DIAG_STATS_BUTTON_TEXT = '📊 آمار عیب‌یابی';
const DIAG_TOKEN_TTL = 1800;          // اعتبار لینک: ۳۰ دقیقه
const DIAG_MAX_PER_HOUR = 6;          // سقف تست هر کاربر در ساعت (بار پنل)
const DIAG_MAX_SERVICES = 5;
const DIAG_MAX_TARGETS = 6;
const DIAG_HIGH_PING_MS = 150;
const DIAG_RECOMMEND_PING_LIMIT_MS = 350;
const DIAG_PING_SPREAD_MS = 200;
const DIAG_LOW_DL_KBPS = 16000;
const DIAG_LOW_UL_KBPS = 6000;
const DIAG_CLOCK_LIMIT_MS = 60000;

const DIAG_OPERATORS = [
    197207 => 'همراه اول', 44244 => 'ایرانسل', 58224 => 'مخابرات', 57218 => 'رایتل', 31549 => 'شاتل',
    43754 => 'آسیاتک', 16322 => 'پارس‌آنلاین', 49100 => 'پیشگامان', 50810 => 'مبین‌نت', 56402 => 'های‌وب',
    42337 => 'رسپینا', 12880 => 'زیرساخت', 48159 => 'مخابرات', 25124 => 'داده‌پردازی فن‌آوا', 24631 => 'فن‌آوا',
    39501 => 'صبانت', 44889 => 'فرداد', 205647 => 'ایرانسل', 51074 => 'مبین‌نت', 64422 => 'سامانتل',
];

const DIAG_STATE_TEXT = [
    'ok' => '✅ فعال', 'expired' => '⏰ منقضی شده', 'limited' => '📦 حجم تمام شده',
    'disabled' => '⛔️ غیرفعال', 'unknown' => '❔ نامشخص (پنل پاسخ نداد)',
];

// ---------------------------------------------------------------- دسترسی

function diagEnsureTables(): void
{
    global $pdo;
    static $done = false;
    if ($done) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS diag_access (
        id_user VARCHAR(64) PRIMARY KEY, enabled_by VARCHAR(64) NULL, enabled_at INT UNSIGNED NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS diag_report (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nonce VARCHAR(32) NOT NULL,
        id_user VARCHAR(64) NOT NULL,
        service VARCHAR(128) NULL,
        created_at INT UNSIGNED NOT NULL,
        finished_at INT UNSIGNED NULL,
        ip_masked VARCHAR(64) NULL,
        asn INT UNSIGNED NULL,
        operator VARCHAR(100) NULL,
        country CHAR(2) NULL,
        vpn TINYINT NULL,
        clock_skew_ms INT NULL,
        inet_ir TINYINT NULL,
        inet_foreign TINYINT NULL,
        dl_kbps INT NULL,
        ul_kbps INT NULL,
        verdict VARCHAR(32) NULL,
        services TEXT NULL,
        targets MEDIUMTEXT NULL,
        ua VARCHAR(255) NULL,
        UNIQUE KEY nonce (nonce),
        KEY user_time (id_user, created_at),
        KEY created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS diag_ipinfo (
        ip VARCHAR(64) PRIMARY KEY, data TEXT NOT NULL, fetched_at INT UNSIGNED NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function diagIsAdmin($userId): bool
{
    global $admin_ids;
    return is_array($admin_ids) && in_array((string)$userId, array_map('strval', $admin_ids), true);
}

// برای همه، حتی ادمین، دسترسی باید از پروفایل همان کاربر فعال شود.
function diagAllowed($userId): bool
{
    $userId = (string)$userId;
    if ($userId === '' || $userId === '0') return false;
    // یک کوئری در هر درخواست برای هر کاربر
    if (!array_key_exists($userId, $GLOBALS['diag_allowed_cache'] ??= [])) {
        $GLOBALS['diag_allowed_cache'][$userId] = diagUserEnabled($userId);
    }
    return $GLOBALS['diag_allowed_cache'][$userId];
}

function diagUserEnabled($userId): bool
{
    global $pdo;
    // جدول هنوز ساخته نشده یعنی برای هیچ‌کس باز نشده
    try {
        $st = $pdo->prepare("SELECT 1 FROM diag_access WHERE id_user = ?");
        $st->execute([(string)$userId]);
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

// باز/بسته کردن دسترسی کاربر؛ وضعیت جدید را برمی‌گرداند
function diagToggleAccess($userId, $adminId): bool
{
    global $pdo;
    diagEnsureTables();
    unset($GLOBALS['diag_allowed_cache'][(string)$userId]);
    if (diagUserEnabled($userId)) {
        $pdo->prepare("DELETE FROM diag_access WHERE id_user = ?")->execute([(string)$userId]);
        return false;
    }
    $pdo->prepare("INSERT IGNORE INTO diag_access (id_user, enabled_by, enabled_at) VALUES (?, ?, ?)")
        ->execute([(string)$userId, (string)$adminId, time()]);
    return true;
}

// ---------------------------------------------------------------- لینک امضاشده

function diagKey(): string
{
    global $APIKEY;
    return hash('sha256', 'diag-v1|' . (string)$APIKEY, true);
}

function diagB64(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function diagUnB64(string $s)
{
    return base64_decode(strtr($s, '-_', '+/'), true);
}

function diagMakeToken($userId, string $service = '', ?int $now = null): string
{
    $exp = ($now ?? time()) + DIAG_TOKEN_TTL;
    $payload = diagB64(implode('|', [(string)$userId, $service, $exp, bin2hex(random_bytes(8))]));
    return $payload . '.' . diagB64(hash_hmac('sha256', $payload, diagKey(), true));
}

// توکن معتبر → [uid, service, exp, nonce]؛ وگرنه null
function diagVerifyToken(string $token): ?array
{
    if (!preg_match('/^([A-Za-z0-9_-]{10,200})\.([A-Za-z0-9_-]{43})$/', $token, $m)) return null;
    $expected = diagB64(hash_hmac('sha256', $m[1], diagKey(), true));
    if (!hash_equals($expected, $m[2])) return null;
    $parts = explode('|', (string)diagUnB64($m[1]));
    if (count($parts) !== 4) return null;
    [$uid, $service, $exp, $nonce] = $parts;
    if (!preg_match('/^\d{1,20}$/', $uid) || !preg_match('/^\w{0,64}$/', $service) || !preg_match('/^[0-9a-f]{16}$/', $nonce)) return null;
    if ((int)$exp < time()) return null;
    return ['uid' => $uid, 'service' => $service, 'exp' => (int)$exp, 'nonce' => $nonce];
}

function diagBaseUrl(): string
{
    global $diag_base_url;
    return rtrim(!empty($diag_base_url) ? $diag_base_url : 'https://iranify.xyz/bot', '/');
}

function diagLink($userId, string $service = ''): string
{
    return diagBaseUrl() . '/diag.php?t=' . diagMakeToken($userId, $service);
}

// پیام ربات با دکمهٔ لینک شخصی
function diagSendLink($chatId, string $service = ''): void
{
    $text = "🔍 <b>عیب‌یابی اتصال</b>\n\n"
        . "تست کامل شش سرور حدود ۲۵٫۵ مگابایت ترافیک مصرف می‌کند و این موارد را بررسی می‌کند: وضعیت سرویس، ساعت گوشی، اینترنت و دسترسی به سرورها.\n\n"
        . "1️⃣ اول <b>VPN را خاموش کنید</b> (تست باید با اینترنت خود اپراتور انجام شود).\n"
        . "2️⃣ دکمهٔ زیر را بزنید و تا پایان تست صفحه را نبندید.\n\n"
        . "🔒 این لینک مخصوص شماست و ۳۰ دقیقه اعتبار دارد؛ آن را برای کسی نفرستید.";
    if ($service !== '') {
        $text .= "\n\n📦 سرویس: <code>" . htmlspecialchars($service) . "</code>";
    }
    $kb = json_encode(['inline_keyboard' => [[['text' => '🚀 شروع تست', 'url' => diagLink($chatId, $service)]]]]);
    sendmessage($chatId, $text, $kb, 'HTML');
}

// ---------------------------------------------------------------- لینک کانفیگ‌ها → اهداف تست

function diagIsIp(string $h): bool
{
    return filter_var($h, FILTER_VALIDATE_IP) !== false;
}

function diagTargetsFromLinks(array $links): array
{
    $out = [];
    foreach ($links as $link) {
        if (!is_string($link)) continue;
        $u = parse_url(trim($link));
        if (strtolower($u['scheme'] ?? '') !== 'vless' || empty($u['user'])) continue;
        parse_str($u['query'] ?? '', $q);
        if (($q['security'] ?? '') !== 'tls' || ($q['type'] ?? 'tcp') !== 'tcp'
            || !in_array($q['headerType'] ?? '', ['', 'none'], true)) continue;
        $host = strtolower($u['host'] ?? '');
        $port = $u['port'] ?? 443;
        if (!$port || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) continue;
        // A shared SNI does not imply a shared route.
        $key = "$host:$port";
        $label = trim(rawurldecode($u['fragment'] ?? ''));
        $out[$key] ??= ['key' => $key, 'host' => $host, 'port' => $port,
            'label' => $label === '' ? $host : mb_substr($label, 0, 60)];
    }
    return array_values($out);
}

// Only the operator's configured HTTPS origins can receive test traffic.
function diagSpeedUrls(string $key, int $expires): ?array
{
    global $diag_speed_nodes, $diag_speed_secret;
    $base = rtrim($diag_speed_nodes[$key] ?? '', '/');
    if (empty($diag_speed_secret) || !preg_match('~^https://[a-z0-9.-]+(:[0-9]{1,5})?$~iD', $base)
        || !filter_var($base, FILTER_VALIDATE_URL)) return null;
    $urls = [];
    foreach (['ping', 'dl', 'ul'] as $action) {
        $uri = '/' . $action;
        $sig = diagB64(md5($expires . $uri . ' ' . $diag_speed_secret, true));
        $urls[$action] = "$base$uri?e=$expires&s=$sig";
    }
    return $urls;
}

// ---------------------------------------------------------------- سرویس‌ها

function diagServiceState(array $d): string
{
    $status = (string)($d['status'] ?? '');
    if (in_array($status, ['expired', 'limited', 'disabled'], true)) return $status;
    if (!empty($d['expire']) && (int)$d['expire'] < time()) return 'expired';
    if (!empty($d['data_limit']) && (float)($d['used_traffic'] ?? 0) >= (float)$d['data_limit']) return 'limited';
    if (in_array($status, ['active', 'on_hold'], true)) return 'ok';
    return 'unknown';
}

// یک بار DataUser برای هر سرویس (همان فراخوانی صفحهٔ اطلاعات سرویس)
function diagCollectServices(string $userId, string $onlyService = ''): array
{
    global $pdo;
    $sql = "SELECT invoice.username, invoice.Service_location, marzban_panel.status AS panel_status
            FROM invoice LEFT JOIN marzban_panel ON marzban_panel.name_panel = invoice.Service_location
            WHERE invoice.id_user = ? AND invoice.Status IN ('active', 'limited')";
    $params = [$userId];
    if ($onlyService !== '') {
        $sql .= " AND invoice.username = ?";
        $params[] = $onlyService;
    }
    $sql .= " ORDER BY invoice.time_sell DESC LIMIT " . DIAG_MAX_SERVICES;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    $services = [];
    $links = [];
    $mp = new ManagePanel();
    foreach ($rows as $r) {
        $svc = ['username' => $r['username'], 'location' => $r['Service_location'], 'state' => 'unknown',
            'expire' => null, 'data_limit' => null, 'used' => null, 'online_at' => null];
        if ((int)($r['panel_status'] ?? 0) === 1) {
            try {
                $d = $mp->DataUser($r['Service_location'], $r['username']);
            } catch (Throwable $e) {
                $d = null;
            }
            if (is_array($d) && !empty($d['username'])) {
                $svc['state'] = diagServiceState($d);
                $svc['expire'] = $d['expire'] ? (int)$d['expire'] : null;
                $svc['data_limit'] = $d['data_limit'] ? (float)$d['data_limit'] : null;
                $svc['used'] = (float)($d['used_traffic'] ?? 0);
                $svc['online_at'] = $d['online_at'] ?? null;
                foreach ((array)($d['links'] ?? []) as $l) $links[] = $l;
            } elseif (is_array($d) && ($d['msg'] ?? '') === 'User not found') {
                $svc['state'] = 'disabled';
            }
        }
        $services[] = $svc;
    }
    return [$services, array_slice(diagTargetsFromLinks($links), 0, DIAG_MAX_TARGETS)];
}

// ---------------------------------------------------------------- IP و اپراتور

const DIAG_CLOUDFLARE_RANGES = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
    '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
    '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

function diagIpInCidr(string $ip, string $cidr): bool
{
    [$net, $bits] = explode('/', $cidr);
    $a = @inet_pton($ip);
    $b = @inet_pton($net);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
    $bits = (int)$bits;
    $bytes = intdiv($bits, 8);
    if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) return false;
    $rem = $bits % 8;
    if ($rem === 0) return true;
    $mask = chr((0xff << (8 - $rem)) & 0xff);
    return (($a[$bytes] & $mask) === ($b[$bytes] & $mask));
}

function diagClientIp(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $cf = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
    if ($cf !== '' && diagIsIp($cf)) {
        foreach (DIAG_CLOUDFLARE_RANGES as $r) {
            if (diagIpInCidr($ip, $r)) return $cf;
        }
    }
    return $ip;
}

function diagMaskIp(string $ip): string
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return implode('.', array_slice(explode('.', $ip), 0, 3)) . '.0/24';
    }
    $bin = @inet_pton($ip);
    if ($bin === false) return '';
    return inet_ntop(substr($bin, 0, 6) . str_repeat("\0", 10)) . '/48';
}

function diagOperatorName(?int $asn, string $isp): string
{
    if ($asn && isset(DIAG_OPERATORS[$asn])) return DIAG_OPERATORS[$asn];
    return $isp !== '' ? mb_substr($isp, 0, 60) : 'نامشخص';
}

// اپراتور از ip-api (سمت سرور، کش ۲۴ ساعته). خطا → فقط ip
function diagIpInfo(string $ip, bool $refresh = false): array
{
    global $pdo, $diag_ipinfo_url;
    $info = ['ip' => $ip, 'ok' => false, 'country' => null, 'asn' => null, 'isp' => '', 'proxy' => false, 'hosting' => false, 'mobile' => false];
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return $info;
    }
    if (!$refresh) {
        try {
            $st = $pdo->prepare("SELECT data FROM diag_ipinfo WHERE ip = ? AND fetched_at > ?");
            $st->execute([$ip, time() - 86400]);
            $cached = $st->fetchColumn();
            if ($cached) {
                $d = json_decode($cached, true);
                if (is_array($d)) return $d;
            }
        } catch (Throwable $e) {
        }
    }
    $tpl = !empty($diag_ipinfo_url) ? $diag_ipinfo_url
        : 'http://ip-api.com/json/{ip}?fields=status,countryCode,isp,org,as,mobile,proxy,hosting';
    $ch = curl_init(str_replace('{ip}', rawurlencode($ip), $tpl));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 4]);
    $raw = curl_exec($ch);
    curl_close($ch);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($j) || ($j['status'] ?? '') !== 'success') return $info;
    $asn = preg_match('/^AS(\d+)/', (string)($j['as'] ?? ''), $m) ? (int)$m[1] : null;
    $info = ['ip' => $ip, 'ok' => true, 'country' => strtoupper((string)($j['countryCode'] ?? '')) ?: null, 'asn' => $asn,
        'isp' => (string)($j['isp'] ?? $j['org'] ?? ''), 'proxy' => !empty($j['proxy']), 'hosting' => !empty($j['hosting']),
        'mobile' => !empty($j['mobile'])];
    try {
        $pdo->prepare("REPLACE INTO diag_ipinfo (ip, data, fetched_at) VALUES (?, ?, ?)")
            ->execute([$ip, json_encode($info, JSON_UNESCAPED_UNICODE), time()]);
    } catch (Throwable $e) {
    }
    return $info;
}

function diagNetworkError(array $info): ?string
{
    if (empty($info['ok']) || empty($info['country'])) return 'country_unknown';
    if ($info['country'] !== 'IR') return 'foreign_ip';
    return !empty($info['proxy']) ? 'vpn_on' : null;
}

// ---------------------------------------------------------------- شروع و پایان تست

function diagStart(array $tok, string $ip, string $ua, string $mode = ''): array
{
    global $pdo;
    diagEnsureTables();
    $st = $pdo->prepare("SELECT * FROM diag_report WHERE nonce = ?");
    $st->execute([$tok['nonce']]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if ($row && $row['finished_at']) {
        return ['ok' => false, 'error' => 'used'];
    }
    if (!$row) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM diag_report WHERE id_user = ? AND created_at > ?");
        $st->execute([$tok['uid'], time() - 3600]);
        if (!diagIsAdmin($tok['uid']) && (int)$st->fetchColumn() >= DIAG_MAX_PER_HOUR) {
            return ['ok' => false, 'error' => 'rate'];
        }
    }
    // Check the current connection on every start, including a reload of an unfinished test.
    $info = diagIpInfo($ip, $mode === 'retry');
    $error = diagNetworkError($info);
    if ($error !== null) return ['ok' => false, 'error' => $error];
    $network = [diagMaskIp($ip), $info['asn'], diagOperatorName($info['asn'], $info['isp']),
        $info['country'], 0];
    if ($row) {
        $pdo->prepare("UPDATE diag_report SET ip_masked = ?, asn = ?, operator = ?, country = ?, vpn = ?
                       WHERE nonce = ? AND finished_at IS NULL")->execute([...$network, $tok['nonce']]);
        $row['operator'] = $network[2];
        $row['vpn'] = 0;
    } else {
        [$services, $targets] = diagCollectServices($tok['uid'], $tok['service']);
        $pdo->prepare("INSERT IGNORE INTO diag_report (nonce, id_user, service, created_at, ip_masked, asn, operator, country, vpn, services, targets, ua)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$tok['nonce'], $tok['uid'], $tok['service'] ?: null, time(), ...$network,
                json_encode($services, JSON_UNESCAPED_UNICODE), json_encode($targets, JSON_UNESCAPED_UNICODE), mb_substr($ua, 0, 255)]);
        $st = $pdo->prepare("SELECT * FROM diag_report WHERE nonce = ?");
        $st->execute([$tok['nonce']]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
    }
    $services = json_decode((string)$row['services'], true) ?: [];
    $targets = json_decode((string)$row['targets'], true) ?: [];
    return [
        'ok' => true,
        'remaining_seconds' => max(0, $tok['exp'] - time()),
        'server_ms' => (int)round(microtime(true) * 1000),
        'operator' => $row['operator'],
        'vpn' => $row['vpn'] === null ? null : (bool)$row['vpn'],
        'services' => array_map(fn($s) => [
            'username' => $s['username'], 'state' => $s['state'], 'state_text' => DIAG_STATE_TEXT[$s['state']] ?? $s['state'],
            'expire' => $s['expire'], 'online' => $s['online_at'] !== null,
        ], $services),
        'targets' => array_map(fn($i, $t) => [
            'id' => $i, 'label' => $t['label'], 'urls' => diagSpeedUrls($t['key'] ?? '', $tok['exp']),
        ], array_keys($targets), $targets),
    ];
}

function diagBool($v): ?bool
{
    return $v === null ? null : (bool)$v;
}

// Compare repeated HTTPS timings after the initial TLS connection.
function diagQuality(array $t): array
{
    $issues = [];
    if (!empty($t['ping_failures']) || ($t['spread_ms'] ?? 0) >= DIAG_PING_SPREAD_MS
        || in_array('error', [$t['dl_status'] ?? '', $t['ul_status'] ?? ''], true)) {
        $issues['unstable'] = 'پاسخ ناپایدار یا وقفه در انتقال';
    }
    if ($t['ping_ms'] >= DIAG_HIGH_PING_MS) $issues['high_ping'] = 'پینگ بالا';
    if (!empty($t['dl_kbps']) && $t['dl_kbps'] < DIAG_LOW_DL_KBPS) $issues['slow_dl'] = 'دانلود کند';
    if (!empty($t['ul_kbps']) && $t['ul_kbps'] < DIAG_LOW_UL_KBPS) $issues['slow_ul'] = 'آپلود کند';
    foreach (['dl' => 'دانلود', 'ul' => 'آپلود'] as $dir => $name) {
        $status = $t[$dir . '_status'] ?? '';
        if ($status === 'timeout') $issues[$dir . '_timeout'] = "$name یک فایل در ۶ ثانیه تمام نشد";
        if ($status === 'invalid') $issues[$dir . '_invalid'] = "پاسخ نامعتبر سرور هنگام $name";
        if ($status === 'error') $issues[$dir . '_error'] = "خطای ارتباط هنگام $name";
    }
    return $issues;
}

function diagFaNumber($value): string
{
    return strtr((string)$value, [
        '0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹','.'=>'٫',
    ]);
}

function diagSpeedGrade(string $dir, ?float $kbps): ?string
{
    if (!$kbps) return null;
    $limits = $dir === 'dl' ? [5000, DIAG_LOW_DL_KBPS, 30000, 60000] : [2000, DIAG_LOW_UL_KBPS, 10000, 20000];
    foreach ($limits as $i => $limit) {
        if ($kbps < $limit) return ['بسیار ضعیف', 'ضعیف', 'متوسط', 'خوب'][$i];
    }
    return 'عالی';
}

function diagPingGrade(float $ms): string
{
    return match (true) {
        $ms < 50 => 'عالی',
        $ms < 100 => 'خوب',
        $ms < DIAG_HIGH_PING_MS => 'متوسط',
        $ms < 250 => 'ضعیف',
        default => 'بسیار ضعیف',
    };
}

function diagSpeedOverview(array $targets): array
{
    $tested = array_filter($targets, fn($t) => $t['ok'] !== null);
    $routes = array_filter($tested, fn($t) => $t['ok']);
    $grades = [];
    // Each metric uses its own valid samples, including pings with failed transfers.
    foreach (['dl' => 'dl_kbps', 'ul' => 'ul_kbps', 'ping' => 'ping_ms'] as $metric => $field) {
        $values = array_filter(array_column($routes, $field));
        sort($values);
        $n = count($values);
        if ($n * 2 <= count($tested)) {
            // Timeouts indicate poor quality without supplying a numeric speed.
            $late = $metric === 'ping' ? 0 : count(array_filter($routes,
                fn($t) => ($t[$metric . '_status'] ?? '') === 'timeout'));
            $grades[$metric] = $late * 2 > count($tested) ? 'بسیار ضعیف' : 'داده کافی نیست';
            continue;
        }
        $median = ($values[intdiv($n - 1, 2)] + $values[intdiv($n, 2)]) / 2;
        $grades[$metric] = $metric === 'ping' ? diagPingGrade($median) : diagSpeedGrade($metric, $median);
    }
    $best = null;
    $rank = null;
    foreach ($routes as $t) {
        if (!$t['dl_kbps'] || !$t['ul_kbps']) continue;
        $issues = diagQuality($t);
        if (isset($issues['unstable']) || $t['ping_ms'] >= DIAG_RECOMMEND_PING_LIMIT_MS) continue;
        // Prefer healthy routes, then balance both speeds against latency and jitter.
        $score = sqrt($t['dl_kbps'] * $t['ul_kbps']) / (100 + $t['ping_ms'] + ($t['spread_ms'] ?? 0));
        $candidate = [empty($issues), $score];
        if ($rank === null || $candidate > $rank) {
            $rank = $candidate;
            $best = $t['label'];
        }
    }
    return ['grades' => $grades, 'recommended' => $best];
}

// Compare each direction separately. A timeout is not a measured speed.
function diagTransferSummary(array $routes, array $counts, int $total, bool $direct): ?array
{
    if ($total < 2) return null;
    $slowDirections = [];
    $timeouts = [];
    $details = [];
    foreach (['dl' => 'دانلود', 'ul' => 'آپلود'] as $dir => $label) {
        $slow = $counts['slow_' . $dir] ?? 0;
        $late = $counts[$dir . '_timeout'] ?? 0;
        $values = array_filter(array_column($routes, $dir . '_kbps'));
        $complete = count($values);
        if ($slow * 2 > $total) $slowDirections[$dir] = $label;
        if (($slow + $late) * 2 > $total && $late) $timeouts[$dir] = $label;
        if ($slow) {
            $n = diagFaNumber($slow);
            $measured = diagFaNumber($complete);
            $scope = $slow === $complete ? "هر $measured تست کامل" : "$n تست از $measured تست کامل";
            if ($complete === 1) $scope = 'تنها تست کامل';
            $detail = "سرعت $label در $scope پایین بود.";
            if ($slow === $complete) {
                $peak = diagFaNumber(round(max($values) / 1000, 3));
                $detail .= " بیشترین سرعت ثبت‌شده $peak مگابیت‌برثانیه بود.";
            }
            $details[] = $detail;
        }
        if ($late) {
            $details[] = "$label در " . diagFaNumber($late) . ' تست از ' . diagFaNumber($total) . ' تست در مهلت ۶ ثانیه‌ای کامل نشد.';
        }
    }
    if (!$slowDirections && !$timeouts) return null;
    if ($slowDirections) {
        $code = count($slowDirections) === 2 ? 'slow_both' : 'slow_' . array_key_first($slowDirections);
        $label = implode(' و ', $slowDirections);
        $title = $direct ? "سرعت $label اینترنت شما پایین است" : "سرعت $label در اتصال فعلی پایین است";
        if ($direct && $code === 'slow_both') $title = 'اینترنت شما در این تست ضعیف بود';
        $stalled = array_diff_key($timeouts, $slowDirections);
        if ($stalled) $title .= ' و ' . implode(' و ', $stalled) . ' هم کند یا ناتمام بود';
        if ($direct) {
            $details[] = match ($code) {
                'slow_dl' => 'کندی دانلود می‌تواند باعث شود صفحات دیر باز شوند و ویدیوها با وقفه پخش شوند.',
                'slow_ul' => 'کندی آپلود می‌تواند ارسال فایل و پیام صوتی را طولانی کند و کیفیت تماس تصویری را کاهش دهد.',
                default => 'سرعت پایین دانلود و آپلود می‌تواند باعث وقفه در پخش ویدیو، کندی ارسال فایل و افت کیفیت تماس تصویری شود.',
            };
            $details[] = 'برای مقایسه، همین تست را با وای‌فای یا سیم‌کارت دیگری تکرار کنید.';
        } else {
            $details[] = 'برای بررسی اینترنت خودتان، تست را بدون VPN یا پروکسی تکرار کنید.';
        }
    } else {
        $code = 'timeout';
        $title = implode(' و ', $timeouts) . ' در بیشتر تست‌ها کند یا ناتمام بود';
        $details[] = 'برای مقایسه، همین تست را با وای‌فای یا سیم‌کارت دیگری تکرار کنید.';
    }
    return [$code, $title, $details];
}

// منطق نتیجه‌گیری؛ ورودی همان چیزی است که ذخیره می‌شود
function diagVerdict(array $c): array
{
    $services = $c['services'] ?? [];
    $targets = $c['targets'] ?? [];
    $op = ($c['operator'] ?? '') !== '' && $c['operator'] !== 'نامشخص' ? $c['operator'] : 'اینترنت شما';
    $notes = [];
    if (($c['vpn'] ?? null) === null) {
        $notes[] = 'وضعیت VPN مشخص نیست. نتایج مربوط به مسیر فعلی اتصال شماست.';
    }
    $bad = array_values(array_filter($services, fn($s) => in_array($s['state'], ['expired', 'limited', 'disabled'], true)));
    $okSvcs = array_values(array_filter($services, fn($s) => $s['state'] === 'ok'));
    foreach ($bad as $s) {
        $notes[] = 'سرویس ' . $s['username'] . ': ' . DIAG_STATE_TEXT[$s['state']];
    }
    if (array_filter($services, fn($s) => $s['state'] === 'unknown')) {
        $notes[] = 'وضعیت بعضی سرویس‌ها از سرور دریافت نشد.';
    }
    $okT = array_values(array_filter($targets, fn($t) => ($t['ok'] ?? null) === true));
    $badT = array_values(array_filter($targets, fn($t) => ($t['ok'] ?? null) === false));
    usort($okT, fn($a, $b) => ($b['dl_kbps'] ?? 0) <=> ($a['dl_kbps'] ?? 0)
        ?: ($a['ping_ms'] ?? 60000) <=> ($b['ping_ms'] ?? 60000));
    $counts = [];
    $healthy = [];
    $routeNotes = [];
    if (!empty($c['offline'])) $notes[] = 'مرورگر هنگام تست قطع شبکه را گزارش کرد.';
    foreach ($okT as $t) {
        $issues = diagQuality($t);
        foreach ($issues as $code => $text) $counts[$code] = ($counts[$code] ?? 0) + 1;
        if ($issues) {
            $routeNotes[] = '«' . $t['label'] . '» — ' . implode('، ', $issues);
        } elseif (empty($t['dl_kbps']) || empty($t['ul_kbps'])) {
            $notes[] = 'تست سرعت «' . $t['label'] . '» کامل نشد.';
        } else {
            $healthy[] = '«' . $t['label'] . '»';
        }
    }
    if ($badT) {
        $notes[] = 'پاسخ پینگ دریافت نشد — ' . implode('، ', array_column($badT, 'label'));
    }

    $v = fn($code, $title, $advice) => ['code' => $code, 'title' => $title, 'advice' => $advice, 'notes' => array_merge($notes, $routeNotes)];

    if (($c['vpn'] ?? null) === true) {
        return $v('vpn_on', 'VPN یا پروکسی روشن است', ['تست باید بدون VPN انجام شود. VPN (یا هر فیلترشکن دیگری) را کامل خاموش کنید و دوباره از ربات لینک تست بگیرید.']);
    }
    if ($services && !$okSvcs && count($bad) === count($services)) {
        $why = array_unique(array_map(fn($s) => $s['state'], $bad));
        $advice = in_array('disabled', $why, true) && count($why) === 1
            ? ['پنل این سرویس را غیرفعال گزارش کرده است. وضعیت آن را در «سرویس‌های من» بررسی کنید.']
            : ['سرویس شما ' . (in_array('limited', $why, true) ? 'حجمش تمام شده' : 'منقضی شده') . '. از بخش «سرویس‌های من» آن را تمدید کنید یا سرویس جدید بخرید.'];
        return $v('renew', 'سرویس شما فعال نیست', $advice);
    }
    if (isset($c['clock_skew_ms']) && $c['clock_skew_ms'] !== null && abs((int)$c['clock_skew_ms']) > DIAG_CLOCK_LIMIT_MS) {
        $min = round(abs((int)$c['clock_skew_ms']) / 60000, 1);
        return $v('clock', 'ساعت گوشی شما ' . $min . ' دقیقه اختلاف دارد', [
            'در تنظیمات گوشی، «تاریخ و ساعت خودکار» و «منطقهٔ زمانی خودکار» را روشن کنید (یا ساعت را دقیق تنظیم کنید).',
            'اختلاف زیاد ساعت ممکن است اعتبارسنجی گواهی TLS را مختل کند.',
        ]);
    }
    if (!empty($c['offline'])) {
        return $v('interrupted', 'ارتباط دستگاه هنگام تست قطع شد', ['پس از پایدار شدن شبکه دوباره تست کنید. اگر مشکل تکرار شد با وای‌فای یا سیم‌کارت دیگری مقایسه کنید.']);
    }
    $ir = $c['inet_ir'] ?? null;
    $foreign = $c['inet_foreign'] ?? null;
    if ($ir === false && $foreign === false) {
        return $v('no_internet', 'اینترنت شما قطع است', ['حتی سایت‌های داخلی باز نشدند. اتصال اینترنت (دیتا یا وای‌فای) را بررسی کنید.']);
    }
    if ($foreign === false) {
        return $v('intl_down', 'اینترنت بین‌الملل روی ' . $op . ' اختلال دارد', array_values(array_filter([
            'سایت‌های داخلی باز شدند اما مقصدهای خارجی تست پاسخ ندادند.',
            'کمی بعد دوباره امتحان کنید یا اینترنت دیگری (مثلاً وای‌فای یا سیم‌کارت دیگر) را امتحان کنید.',
        ])));
    }
    if (!$okT && !$badT) {
        return $v('untested', 'تست سرورها انجام نشد', ['هیچ مقصد قابل آزمایشی برای این اشتراک پیدا نشد. از این نتیجه نمی‌توان کیفیت اینترنت را تعیین کرد.']);
    }
    if ($counts) {
        $measured = count($okT) + count($badT);
        $summary = diagTransferSummary($okT, $counts, $measured, ($c['vpn'] ?? null) === false);
        if ($summary) {
            // The page already lists every route. Keep the final diagnosis concise.
            [$code, $title, $advice] = $summary;
            return compact('code', 'title', 'advice', 'notes');
        }
        $titles = [
            'unstable' => 'ارتباط با چند سرور ناپایدار بود',
            'high_ping' => 'پینگ اینترنت شما بالاست',
            'dl_invalid' => 'چند سرور پاسخ معتبر دانلود ندادند',
            'ul_invalid' => 'چند سرور آپلود را تأیید نکردند',
        ];
        foreach ($titles as $code => $title) {
            if ($measured >= 2 && ($counts[$code] ?? 0) * 2 > $measured) {
                return $v($code, $title, [
                    'تعداد مسیرهای درگیر ' . diagFaNumber($counts[$code]) . ' از ' . diagFaNumber($measured) . ' بود.',
                    'برای مقایسه همین تست را با اینترنت دیگری تکرار کنید.',
                ]);
            }
        }
        $problems = [];
        foreach ($okT as $route) {
            foreach (diagQuality($route) as $code => $text) $problems[$code] = $text;
        }
        return $v('route_quality', implode('، ', array_unique($problems)), [
            'مشکل در همهٔ مسیرها یکسان نبود. جزئیات هر مسیر را جداگانه بررسی کنید.',
        ]);
    }
    if ($badT && $healthy) {
        return $v('use_config', 'بعضی سرورها روی ' . $op . ' در دسترس نیستند', [
            'کانفیگ‌هایی که جواب ندادند: ' . implode('، ', array_slice(array_map(fn($t) => '«' . $t['label'] . '»', $badT), 0, 3)),
        ]);
    }
    if ($badT && !$okT) {
        return $v('servers_blocked', 'مقصدهای تست روی ' . $op . ' در دسترس نیستند', [
            'از مقصدهای تست پاسخی نگرفتیم. این نتیجه به‌تنهایی قطع بودن VLESS را نشان نمی‌دهد.',
            'تا رفع مشکل، اگر اینترنت دیگری (اپراتور دیگر یا وای‌فای) دارید آن را امتحان کنید.',
        ]);
    }
    if (count($okT) < count($targets) || array_filter($okT, fn($t) => empty($t['dl_kbps']) || empty($t['ul_kbps']))) {
        return $v('partial', 'تست بعضی سرورها کامل نشد', ['نتایج هر سرور را جداگانه بررسی کنید.']);
    }
    if ($okSvcs && !array_filter($okSvcs, fn($s) => !empty($s['online_at']))) {
        return $v('never_connected', 'اتصال قبلی برای این سرویس ثبت نشده', [
            'این سرویس تا حالا حتی یک بار وصل نشده. لینک اشتراک یا کانفیگ را از ربات دوباره کپی کنید و طبق «آموزش» در برنامه وارد کنید.',
        ]);
    }
    if (!$okSvcs) return $v('service_unknown', 'وضعیت سرویس مشخص نیست', ['مقصدهای تست پاسخ دادند اما وضعیت اشتراک تأیید نشد.']);
    return $v('all_ok', 'در تست مسیرها مشکلی دیده نشد', [
        'سرویس فعال است و سرورها در دسترس‌اند. اگر مشکل ادامه دارد، برنامه را کامل ببندید و دوباره باز کنید.',
        'این تست اتصال خود VPN را بررسی نمی‌کند. اگر وصل نمی‌شوید، لینک اشتراک را در برنامه به‌روز کنید.',
    ]);
}

function diagFinish(array $tok, array $in, string $ip): array
{
    global $pdo;
    diagEnsureTables();
    $st = $pdo->prepare("SELECT * FROM diag_report WHERE nonce = ?");
    $st->execute([$tok['nonce']]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row || (string)$row['id_user'] !== (string)$tok['uid']) return ['ok' => false, 'error' => 'not_started'];
    if ($row['finished_at']) return ['ok' => false, 'error' => 'used'];
    $error = diagNetworkError(diagIpInfo($ip));
    if ($error !== null) return ['ok' => false, 'error' => $error];
    // Reports started before strict IP checks must restart on a verified connection.
    if ($row['country'] !== 'IR' || $row['vpn'] === null || $row['vpn']) {
        return ['ok' => false, 'error' => 'restart'];
    }
    // تک‌مصرفی: فقط اولین گزارش ثبت می‌شود
    $claim = $pdo->prepare("UPDATE diag_report SET finished_at = ? WHERE nonce = ? AND finished_at IS NULL");
    $claim->execute([time(), $tok['nonce']]);
    if ($claim->rowCount() !== 1) return ['ok' => false, 'error' => 'used'];

    $services = json_decode((string)$row['services'], true) ?: [];
    $targets = json_decode((string)$row['targets'], true) ?: [];
    $results = [];
    foreach ((array)($in['targets'] ?? []) as $r) {
        if (is_array($r) && isset($r['id'])) $results[(int)$r['id']] = $r;
    }
    foreach ($targets as $i => &$t) {
        $r = $results[$i] ?? [];
        $configured = diagSpeedUrls($t['key'] ?? '', $tok['exp']) !== null;
        $t['outcome'] = $configured && in_array($r['outcome'] ?? '', ['resolved', 'error', 'timeout'], true)
            ? $r['outcome'] : 'skip';
        $t['ok'] = $t['outcome'] === 'skip' ? null : $t['outcome'] === 'resolved';
        foreach (['ping_ms' => 60000, 'dl_kbps' => 10000000, 'ul_kbps' => 10000000] as $field => $max) {
            $value = $r[$field] ?? null;
            $t[$field] = $t['ok'] && is_int($value) && $value > 0 && $value <= $max ? $value : null;
        }
        if ($t['ok'] && is_array($r['samples'] ?? null)) {
            $samples = array_filter(array_slice($r['samples'], 0, 3), fn($ms) => is_int($ms) && $ms > 0 && $ms <= 6000);
            sort($samples);
            $n = count($samples);
            $t['ping_failures'] = 3 - $n;
            $t['spread_ms'] = $n ? max($samples) - min($samples) : null;
            $t['ping_ms'] = $n ? (int)round(($samples[intdiv($n - 1, 2)] + $samples[intdiv($n, 2)]) / 2) : null;
            if (!$n) $t['ok'] = false;
        }
        foreach (['dl', 'ul'] as $dir) {
            $status = $r[$dir . '_status'] ?? '';
            $t[$dir . '_status'] = $t[$dir . '_kbps'] ? 'ok'
                : (in_array($status, ['timeout', 'error', 'invalid'], true) ? $status : 'unknown');
        }
        if ($t['ok'] && !$t['ping_ms']) {
            $t['ok'] = null;
            $t['dl_kbps'] = $t['ul_kbps'] = null;
        }
    }
    unset($t);
    $num = fn($k, $lo, $hi) => isset($in[$k]) && is_numeric($in[$k]) ? max($lo, min($hi, (int)$in[$k])) : null;
    $ctx = [
        'operator' => $row['operator'],
        'vpn' => $row['vpn'] === null ? null : (bool)$row['vpn'],
        'services' => $services,
        'targets' => $targets,
        'offline' => ($in['offline'] ?? false) === true,
        'clock_skew_ms' => $num('clock_skew_ms', -86400000 * 400, 86400000 * 400),
        'inet_ir' => array_key_exists('inet_ir', $in) ? diagBool($in['inet_ir']) : null,
        'inet_foreign' => array_key_exists('inet_foreign', $in) ? diagBool($in['inet_foreign']) : null,
    ];
    $verdict = diagVerdict($ctx);
    if (!in_array($verdict['code'], ['vpn_on', 'renew', 'clock', 'interrupted', 'no_internet', 'untested', 'servers_blocked'], true)) {
        $verdict += diagSpeedOverview($targets);
        if ($verdict['code'] === 'timeout' && $verdict['grades']['dl'] === 'بسیار ضعیف' && $verdict['grades']['ul'] === 'بسیار ضعیف') {
            $verdict['title'] = 'کیفیت دانلود و آپلود اینترنت شما در این تست بسیار ضعیف بود';
        }
        if (in_array($verdict['grades']['ping'], ['ضعیف', 'بسیار ضعیف'], true)) {
            $verdict['advice'][] = 'پینگ بالا می‌تواند باعث تأخیر در تماس صوتی و تصویری و لگ در بازی‌های آنلاین شود.';
        }
    }
    $pdo->prepare("UPDATE diag_report SET clock_skew_ms = ?, inet_ir = ?, inet_foreign = ?, verdict = ?, targets = ?, vpn = ? WHERE nonce = ?")
        ->execute([$ctx['clock_skew_ms'], $ctx['inet_ir'] === null ? null : (int)$ctx['inet_ir'], $ctx['inet_foreign'] === null ? null : (int)$ctx['inet_foreign'],
            $verdict['code'], json_encode($targets, JSON_UNESCAPED_UNICODE),
            $ctx['vpn'] === null ? null : (int)$ctx['vpn'], $tok['nonce']]);
    $row = array_merge($row, ['clock_skew_ms' => $ctx['clock_skew_ms']]);
    diagNotify($row, $ctx, $verdict);
    return ['ok' => true, 'verdict' => $verdict, 'targets' => array_map(fn($t) => [
        'label' => $t['label'], 'ok' => $t['ok'], 'ping_ms' => $t['ping_ms'],
        'dl_kbps' => $t['dl_kbps'], 'ul_kbps' => $t['ul_kbps'],
        'grades' => $t['ok'] ? ['dl' => diagSpeedGrade('dl', $t['dl_kbps']), 'ul' => diagSpeedGrade('ul', $t['ul_kbps']), 'ping' => diagPingGrade($t['ping_ms'])] : null,
        'issues' => $t['ok'] ? array_keys(diagQuality($t)) : [],
    ], $targets)];
}

// ---------------------------------------------------------------- گزارش‌ها

function diagYesNo($v, string $yes = '✅', string $no = '❌'): string
{
    return $v === null ? '❔' : ($v ? $yes : $no);
}

function diagMetrics(array $t): string
{
    $speed = fn($v) => $v ? round($v / 1000, 2) . 'Mbps' : '—';
    return ($t['ping_ms'] ? round($t['ping_ms']) . 'ms' : '—')
        . ' ⬇️ ' . $speed($t['dl_kbps']) . ' ⬆️ ' . $speed($t['ul_kbps']);
}

function diagAdminReport(array $row, array $ctx, array $verdict): string
{
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
    $lines = [];
    $lines[] = '🔍 <b>گزارش عیب‌یابی اتصال</b>';
    $lines[] = '👤 کاربر: <code>' . $h($row['id_user']) . '</code>' . ($row['service'] ? ' | سرویس: <code>' . $h($row['service']) . '</code>' : '');
    $lines[] = '📡 اپراتور: ' . $h($row['operator'] ?: 'نامشخص') . ($row['asn'] ? ' (AS' . (int)$row['asn'] . ')' : '') . ' | ' . $h($row['country'] ?: '??') . ' | ' . $h($row['ip_masked']);
    $lines[] = '🛡 VPN روشن: ' . diagYesNo($ctx['vpn'], 'بله ⚠️', 'خیر');
    if (!empty($ctx['offline'])) $lines[] = '⚠️ مرورگر قطع شبکه را گزارش کرد.';
    $lines[] = '🕒 اختلاف ساعت: ' . ($ctx['clock_skew_ms'] === null ? '❔' : round($ctx['clock_skew_ms'] / 1000) . ' ثانیه');
    $lines[] = '🌐 اینترنت ایران: ' . diagYesNo($ctx['inet_ir']) . ' | خارج: ' . diagYesNo($ctx['inet_foreign']);
    $lines[] = '';
    $lines[] = '📦 <b>سرویس‌ها</b>';
    if (!$ctx['services']) $lines[] = '— سرویس فعالی ندارد';
    foreach ($ctx['services'] as $s) {
        $lines[] = '• <code>' . $h($s['username']) . '</code> (' . $h($s['location']) . '): ' . (DIAG_STATE_TEXT[$s['state']] ?? $h($s['state']))
            . ' | آخرین اتصال: ' . $h($s['online_at'] ?: 'هرگز');
    }
    $lines[] = '';
    $lines[] = '🖥 <b>سرورها</b> (HTTPS)';
    if (!$ctx['targets']) $lines[] = '— هدفی برای تست نبود';
    foreach ($ctx['targets'] as $t) {
        $res = $t['ok'] === null ? '⚪️ قابل تست نیست' : ($t['ok'] ? '✅' : '❌');
        $detail = $t['outcome'] === 'timeout' ? 'timeout' : ($t['outcome'] === 'error' ? 'خطا' : '');
        if ($t['ok']) {
            $issues = diagQuality($t);
            if ($issues) $res = '⚠️';
            $detail = implode('، ', $issues);
            if (isset($t['ping_failures'])) $detail .= ' | پینگ ناموفق ' . $t['ping_failures'] . '/3، تغییر ' . $t['spread_ms'] . 'ms';
        }
        $lines[] = $res . ' ' . $h($t['label']) . ' — ' . $h($t['host']) . ':' . (int)$t['port']
            . ($t['ok'] ? ' ' . diagMetrics($t) : '') . ($detail ? " $detail" : '');
    }
    $lines[] = '';
    $lines[] = '🧾 نتیجه: <b>' . $h($verdict['title']) . '</b> [' . $h($verdict['code']) . ']';
    return mb_substr(implode("\n", $lines), 0, 4000);
}

function diagNotify(array $row, array $ctx, array $verdict): void
{
    $text = diagAdminReport($row, $ctx, $verdict);
    sendmessage(RENEWAL_REPORT_ADMIN_ID, $text, null, 'HTML');
    try {
        $setting = select("setting", "Channel_Report");
        if (!empty($setting['Channel_Report']) && (string)$setting['Channel_Report'] !== RENEWAL_REPORT_ADMIN_ID) {
            sendmessage($setting['Channel_Report'], $text, null, 'HTML');
        }
    } catch (Throwable $e) {
    }
}

// خلاصهٔ ۲۴ ساعت برای ادمین
function diagStatsText(int $hours = 24): string
{
    global $pdo;
    diagEnsureTables();
    $since = time() - $hours * 3600;
    $st = $pdo->prepare("SELECT operator, verdict, targets, vpn FROM diag_report WHERE created_at > ? AND finished_at IS NOT NULL");
    $st->execute([$since]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    // A missing report can also mean the visitor closed the page.
    $st = $pdo->prepare("SELECT COUNT(*) FROM diag_report WHERE created_at > ? AND created_at < ? AND finished_at IS NULL");
    $st->execute([$since, time() - 180]);
    $pending = (int)$st->fetchColumn();
    if (!$rows && !$pending) return "📊 <b>آمار عیب‌یابی ($hours ساعت اخیر)</b>\n\nهنوز تستی انجام نشده.";
    $byOp = [];
    $verdicts = [];
    $targets = [];
    foreach ($rows as $r) {
        $op = $r['operator'] ?: 'نامشخص';
        $byOp[$op] = ($byOp[$op] ?? 0) + 1;
        $verdicts[$r['verdict'] ?: '?'] = ($verdicts[$r['verdict'] ?: '?'] ?? 0) + 1;
        if ($r['vpn'] === null || (int)$r['vpn'] !== 0) continue; // مسیر نامطمئن وارد آمار کیفیت اپراتور نشود
        foreach (json_decode((string)$r['targets'], true) ?: [] as $t) {
            if (!isset($t['ok']) || $t['ok'] === null) continue;
            $k = $t['host'] . ':' . $t['port'] . ' | ' . $op;
            $targets[$k] ??= ['ok' => 0, 'all' => 0];
            $targets[$k]['all']++;
            if (!$t['ok']) continue;
            $targets[$k]['ok']++;
            foreach (['ping_ms', 'dl_kbps', 'ul_kbps'] as $field) {
                if (!empty($t[$field])) $targets[$k][$field][] = $t[$field];
            }
        }
    }
    arsort($byOp);
    arsort($verdicts);
    uasort($targets, fn($a, $b) => ($b['all'] - $b['ok']) <=> ($a['all'] - $a['ok']));
    $h = fn($s) => htmlspecialchars((string)$s);
    $out = ["📊 <b>آمار عیب‌یابی ($hours ساعت اخیر)</b>", '', 'تعداد تست: ' . count($rows), 'بدون گزارش بعد از ۳ دقیقه (قطع ارتباط یا خروج): ' . $pending, '', '📡 <b>اپراتورها</b>'];
    foreach ($byOp as $op => $n) $out[] = '• ' . $h($op) . ": $n";
    $out[] = '';
    $out[] = '🧾 <b>نتیجه‌ها</b>';
    foreach ($verdicts as $code => $n) $out[] = '• ' . $h($code) . ": $n";
    $out[] = '';
    $out[] = '🖥 <b>سرور × اپراتور</b> (ناموفق/کل و میانگین)';
    foreach (array_slice($targets, 0, 25, true) as $k => $c) {
        $fail = $c['all'] - $c['ok'];
        $avg = [];
        foreach (['ping_ms', 'dl_kbps', 'ul_kbps'] as $field) {
            $avg[$field] = empty($c[$field]) ? null : array_sum($c[$field]) / count($c[$field]);
        }
        $out[] = ($fail > 0 ? '❌' : '✅') . ' ' . $h($k) . ": $fail/{$c['all']}" . ($c['ok'] ? ' ' . diagMetrics($avg) : '');
    }
    return mb_substr(implode("\n", $out), 0, 4000);
}
