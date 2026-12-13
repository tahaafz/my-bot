<?php
// عیب‌یابی اتصال: لینک امضاشده، وضعیت سرویس‌ها، اپراتور کاربر، نتیجه‌گیری و گزارش ادمین.
// صفحهٔ وب در diag.php است؛ این فایل فقط منطق و ذخیره‌سازی را دارد (از functions.php لود می‌شود).

const DIAG_BUTTON_TEXT = '🔍 عیب‌یابی اتصال';
const DIAG_STATS_BUTTON_TEXT = '📊 آمار عیب‌یابی';
const DIAG_TOKEN_TTL = 1800;          // اعتبار لینک: ۳۰ دقیقه
const DIAG_MAX_PER_HOUR = 6;          // سقف تست هر کاربر در ساعت (بار پنل)
const DIAG_MAX_SERVICES = 5;
const DIAG_MAX_TARGETS = 12;
const DIAG_CLOCK_LIMIT_MS = 60000;    // VMess بیش از ~۱ تا ۲ دقیقه اختلاف ساعت را رد می‌کند
const DIAG_ROUGH_REACH_MS = 2500;     // تست تخمینی: خطای سریع‌تر از این یعنی پورت در دسترس است
const DIAG_SLOW_KBPS = 1000;
const DIAG_DL_MAX = 8 * 1024 * 1024;
const DIAG_UL_MAX = 4 * 1024 * 1024;

// پورت‌هایی که مرورگرها اصلاً به آن‌ها درخواست نمی‌دهند (Fetch spec "bad ports")
const DIAG_BROWSER_BAD_PORTS = [1, 7, 9, 11, 13, 15, 17, 19, 20, 21, 22, 23, 25, 37, 42, 43, 53, 69, 77, 79, 87, 95, 101, 102, 103, 104, 109, 110, 111, 113, 115, 117, 119, 123, 135, 137, 139, 143, 161, 179, 389, 427, 465, 512, 513, 514, 515, 526, 530, 531, 532, 540, 548, 554, 556, 563, 587, 601, 636, 989, 990, 993, 995, 1719, 1720, 1723, 2049, 3659, 4045, 4190, 5060, 5061, 6000, 6566, 6665, 6666, 6667, 6668, 6669, 6679, 6697, 10080];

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

// ادمین‌ها همیشه؛ بقیه فقط اگر ادمین از پروفایلشان باز کرده باشد
function diagAllowed($userId): bool
{
    $userId = (string)$userId;
    if ($userId === '' || $userId === '0') return false;
    if (diagIsAdmin($userId)) return true;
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
        . "این تست حدود ۳۰ ثانیه طول می‌کشد و بررسی می‌کند چرا وصل نمی‌شوید: وضعیت سرویس، ساعت گوشی، اینترنت و دسترسی به سرورها.\n\n"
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

function diagParseLink(string $link): ?array
{
    $link = trim($link);
    if (!preg_match('~^(vless|vmess|trojan|ss)://~i', $link, $m)) return null;
    $proto = strtolower($m[1]);
    $label = '';
    $hashPos = strpos($link, '#');
    if ($hashPos !== false) {
        $label = rawurldecode(substr($link, $hashPos + 1));
        $link = substr($link, 0, $hashPos);
    }
    if ($proto === 'vmess') {
        $j = json_decode((string)base64_decode(substr($link, 8)), true);
        if (!is_array($j) || empty($j['add'])) return null;
        $tls = strtolower((string)($j['tls'] ?? ''));
        return [
            'proto' => 'vmess', 'address' => (string)$j['add'], 'port' => (int)($j['port'] ?? 0),
            'sni' => (string)($j['sni'] ?? ''), 'host' => (string)($j['host'] ?? ''),
            'net' => strtolower((string)($j['net'] ?? 'tcp')), 'security' => $tls === '' ? 'none' : $tls,
            'label' => (string)($j['ps'] ?? $label),
        ];
    }
    if ($proto === 'ss' && strpos($link, '@') === false) {
        // ss://base64(method:pass@host:port)
        $dec = (string)base64_decode(substr($link, 5));
        $link = 'ss://' . $dec;
    }
    $u = parse_url($link);
    if (!$u || empty($u['host'])) return null;
    parse_str($u['query'] ?? '', $q);
    return [
        'proto' => $proto, 'address' => trim((string)$u['host'], '[]'), 'port' => (int)($u['port'] ?? 443),
        'sni' => (string)($q['sni'] ?? $q['peer'] ?? ''), 'host' => (string)($q['host'] ?? ''),
        'net' => strtolower((string)($q['type'] ?? 'tcp')),
        'security' => strtolower((string)($q['security'] ?? ($proto === 'trojan' ? 'tls' : 'none'))),
        'label' => $label,
    ];
}

function diagIsIp(string $h): bool
{
    return filter_var($h, FILTER_VALIDATE_IP) !== false;
}

function diagValidHost(string $h): bool
{
    return diagIsIp($h) || (bool)preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/i', $h);
}

// هدف تست یک کانفیگ. kind=tls: دامنه با TLS (قابل اعتماد). kind=rough: Reality/TCP/IP (تخمینی).
function diagTargetFromLink(array $p): ?array
{
    $port = (int)$p['port'];
    if ($port < 1 || $port > 65535) return null;
    $kind = 'rough';
    $host = $p['address'];
    if (in_array($p['security'], ['tls', 'xtls'], true)) {
        foreach ([$p['sni'], $p['host'], $p['address']] as $cand) {
            $cand = trim(explode(',', (string)$cand)[0]);
            if ($cand !== '' && !diagIsIp($cand) && diagValidHost($cand)) {
                $host = $cand;
                $kind = 'tls';
                break;
            }
        }
    }
    if (!diagValidHost($host)) return null;
    $hostPart = strpos($host, ':') !== false ? '[' . $host . ']' : $host;
    $untestable = in_array($port, DIAG_BROWSER_BAD_PORTS, true);
    return [
        'key' => $kind . '|' . strtolower($host) . '|' . $port,
        'kind' => $untestable ? 'skip' : $kind,
        'host' => $host, 'port' => $port,
        'url' => 'https://' . $hostPart . ($port === 443 ? '' : ':' . $port) . '/',
        'proto' => $p['proto'], 'net' => $p['net'], 'security' => $p['security'],
        'label' => $p['label'] !== '' ? mb_substr($p['label'], 0, 60) : $p['proto'] . ' ' . $host,
    ];
}

function diagTargetsFromLinks(array $links): array
{
    $out = [];
    foreach ($links as $link) {
        if (!is_string($link) || stripos(trim($link), 'http') === 0) continue;
        $p = diagParseLink($link);
        $t = $p ? diagTargetFromLink($p) : null;
        if (!$t) continue;
        if (isset($out[$t['key']])) {
            if (mb_strpos($out[$t['key']]['label'], $t['label']) === false && mb_strlen($out[$t['key']]['label']) < 80) {
                $out[$t['key']]['label'] .= '، ' . $t['label'];
            }
            continue;
        }
        $out[$t['key']] = $t;
    }
    return array_values($out);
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
function diagIpInfo(string $ip): array
{
    global $pdo, $diag_ipinfo_url;
    $info = ['ip' => $ip, 'ok' => false, 'country' => null, 'asn' => null, 'isp' => '', 'proxy' => false, 'hosting' => false, 'mobile' => false];
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return $info;
    }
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

// null = نامشخص
function diagVpnFromInfo(array $info): ?bool
{
    if (!$info['ok'] || !$info['country']) return null;
    return $info['country'] !== 'IR';
}

// ---------------------------------------------------------------- شروع و پایان تست

function diagStart(array $tok, string $ip, string $ua): array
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
        [$services, $targets] = diagCollectServices($tok['uid'], $tok['service']);
        $info = diagIpInfo($ip);
        $vpn = diagVpnFromInfo($info);
        $pdo->prepare("INSERT IGNORE INTO diag_report (nonce, id_user, service, created_at, ip_masked, asn, operator, country, vpn, services, targets, ua)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$tok['nonce'], $tok['uid'], $tok['service'] ?: null, time(), diagMaskIp($ip), $info['asn'],
                diagOperatorName($info['asn'], $info['isp']), $info['country'], $vpn === null ? null : (int)$vpn,
                json_encode($services, JSON_UNESCAPED_UNICODE), json_encode($targets, JSON_UNESCAPED_UNICODE), mb_substr($ua, 0, 255)]);
        $st = $pdo->prepare("SELECT * FROM diag_report WHERE nonce = ?");
        $st->execute([$tok['nonce']]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
    }
    $services = json_decode((string)$row['services'], true) ?: [];
    $targets = json_decode((string)$row['targets'], true) ?: [];
    return [
        'ok' => true,
        'server_ms' => (int)round(microtime(true) * 1000),
        'operator' => $row['operator'],
        'vpn' => $row['vpn'] === null ? null : (bool)$row['vpn'],
        'services' => array_map(fn($s) => [
            'username' => $s['username'], 'state' => $s['state'], 'state_text' => DIAG_STATE_TEXT[$s['state']] ?? $s['state'],
            'expire' => $s['expire'], 'online' => $s['online_at'] !== null,
        ], $services),
        // فقط آدرس/پورت و نام؛ UUID و کانفیگ کامل به مرورگر نمی‌رود
        'targets' => array_map(fn($i, $t) => ['id' => $i, 'label' => $t['label'], 'kind' => $t['kind'], 'url' => $t['url'],
            'host' => $t['host'], 'port' => $t['port']], array_keys($targets), $targets),
    ];
}

// نتیجهٔ مرورگر برای یک هدف → true (در دسترس) / false (بسته) / null (قابل تست نیست)
function diagTargetOk(array $t, array $r): ?bool
{
    if ($t['kind'] === 'skip') return null;
    $outcome = (string)($r['outcome'] ?? '');
    $ms = (int)($r['ms'] ?? 0);
    if ($outcome === 'resolved') return true;
    if ($t['kind'] === 'rough' && $outcome === 'error' && $ms > 0 && $ms < DIAG_ROUGH_REACH_MS) return true;
    if (in_array($outcome, ['error', 'timeout'], true)) return false;
    return null;
}

function diagBool($v): ?bool
{
    return $v === null ? null : (bool)$v;
}

// منطق نتیجه‌گیری؛ ورودی همان چیزی است که ذخیره می‌شود
function diagVerdict(array $c): array
{
    $services = $c['services'] ?? [];
    $targets = $c['targets'] ?? [];
    $op = ($c['operator'] ?? '') !== '' && $c['operator'] !== 'نامشخص' ? $c['operator'] : 'اینترنت شما';
    $notes = [];
    $bad = array_values(array_filter($services, fn($s) => in_array($s['state'], ['expired', 'limited', 'disabled'], true)));
    $okSvcs = array_values(array_filter($services, fn($s) => $s['state'] === 'ok'));
    foreach ($bad as $s) {
        $notes[] = 'سرویس ' . $s['username'] . ': ' . DIAG_STATE_TEXT[$s['state']];
    }
    if (array_filter($services, fn($s) => $s['state'] === 'unknown')) {
        $notes[] = 'وضعیت بعضی سرویس‌ها از سرور دریافت نشد.';
    }
    if (!empty($c['dl_kbps']) && $c['dl_kbps'] < DIAG_SLOW_KBPS) {
        $notes[] = 'سرعت اینترنت شما پایین است (' . round($c['dl_kbps'] / 1000, 2) . ' مگابیت). اتصال ممکن است کند یا ناپایدار باشد.';
    }
    $okT = array_values(array_filter($targets, fn($t) => ($t['ok'] ?? null) === true));
    $badT = array_values(array_filter($targets, fn($t) => ($t['ok'] ?? null) === false));
    usort($okT, fn($a, $b) => ($a['kind'] === 'tls' ? 0 : 1) <=> ($b['kind'] === 'tls' ? 0 : 1) ?: ($a['ms'] ?? 99999) <=> ($b['ms'] ?? 99999));
    $okLabels = implode('، ', array_slice(array_map(fn($t) => '«' . $t['label'] . '»', $okT), 0, 3));

    $v = fn($code, $title, $advice) => ['code' => $code, 'title' => $title, 'advice' => $advice, 'notes' => $notes];

    if (($c['vpn'] ?? null) === true) {
        return $v('vpn_on', 'VPN یا پروکسی روشن است', ['تست باید بدون VPN انجام شود. VPN (یا هر فیلترشکن دیگری) را کامل خاموش کنید و دوباره از ربات لینک تست بگیرید.']);
    }
    if ($services && !$okSvcs && count($bad) === count($services)) {
        $why = array_unique(array_map(fn($s) => $s['state'], $bad));
        $advice = in_array('disabled', $why, true) && count($why) === 1
            ? ['سرویس شما غیرفعال است. برای بررسی به پشتیبانی پیام دهید.']
            : ['سرویس شما ' . (in_array('limited', $why, true) ? 'حجمش تمام شده' : 'منقضی شده') . '. از بخش «سرویس‌های من» آن را تمدید کنید یا سرویس جدید بخرید.'];
        return $v('renew', 'سرویس شما فعال نیست', $advice);
    }
    if (isset($c['clock_skew_ms']) && $c['clock_skew_ms'] !== null && abs((int)$c['clock_skew_ms']) > DIAG_CLOCK_LIMIT_MS) {
        $min = round(abs((int)$c['clock_skew_ms']) / 60000, 1);
        return $v('clock', 'ساعت گوشی شما ' . $min . ' دقیقه اختلاف دارد', [
            'در تنظیمات گوشی، «تاریخ و ساعت خودکار» و «منطقهٔ زمانی خودکار» را روشن کنید (یا ساعت را دقیق تنظیم کنید).',
            'با ساعت نادرست بعضی کانفیگ‌ها (به‌خصوص VMess) اصلاً وصل نمی‌شوند.',
        ]);
    }
    $ir = $c['inet_ir'] ?? null;
    $foreign = $c['inet_foreign'] ?? null;
    if ($ir === false && $foreign === false) {
        return $v('no_internet', 'اینترنت شما قطع است', ['حتی سایت‌های داخلی باز نشدند. اتصال اینترنت (دیتا یا وای‌فای) را بررسی کنید.']);
    }
    if ($foreign === false) {
        return $v('intl_down', 'اینترنت بین‌الملل روی ' . $op . ' اختلال دارد', array_values(array_filter([
            'سایت‌های داخلی باز می‌شوند ولی خارجی‌ها نه؛ این مشکل از اپراتور است، نه سرویس شما.',
            $okLabels !== '' ? "کانفیگ‌هایی که الان جواب دادند: $okLabels — همین‌ها را امتحان کنید." : 'کمی بعد دوباره امتحان کنید یا اینترنت دیگری (مثلاً وای‌فای یا سیم‌کارت دیگر) را امتحان کنید.',
        ])));
    }
    if ($badT && $okT) {
        return $v('use_config', 'بعضی سرورها روی ' . $op . ' در دسترس نیستند', [
            "روی $op از این کانفیگ استفاده کنید: $okLabels",
            'کانفیگ‌هایی که جواب ندادند: ' . implode('، ', array_slice(array_map(fn($t) => '«' . $t['label'] . '»', $badT), 0, 3)),
        ]);
    }
    if ($badT && !$okT) {
        return $v('servers_blocked', 'سرورهای ما روی ' . $op . ' در دسترس نیستند', [
            'اینترنت شما سالم است ولی هیچ‌کدام از سرورها جواب ندادند؛ گزارش برای پشتیبانی فرستاده شد.',
            'تا رفع مشکل، اگر اینترنت دیگری (اپراتور دیگر یا وای‌فای) دارید آن را امتحان کنید.',
        ]);
    }
    if ($okSvcs && !array_filter($okSvcs, fn($s) => !empty($s['online_at']))) {
        return $v('never_connected', 'همه‌چیز سالم است؛ احتمالاً برنامه درست تنظیم نشده', [
            'این سرویس تا حالا حتی یک بار وصل نشده. لینک اشتراک یا کانفیگ را از ربات دوباره کپی کنید و طبق «آموزش» در برنامه وارد کنید.',
        ]);
    }
    return $v('all_ok', 'مشکلی پیدا نشد', [
        'سرویس فعال است و سرورها در دسترس‌اند. برنامه را کامل ببندید و دوباره باز کنید، و اگر چند کانفیگ دارید یکی دیگر را امتحان کنید.',
        'اگر باز هم وصل نشد به پشتیبانی پیام دهید؛ گزارش این تست برایشان فرستاده شده.',
    ]);
}

function diagFinish(array $tok, array $in): array
{
    global $pdo;
    diagEnsureTables();
    $st = $pdo->prepare("SELECT * FROM diag_report WHERE nonce = ?");
    $st->execute([$tok['nonce']]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row || (string)$row['id_user'] !== (string)$tok['uid']) return ['ok' => false, 'error' => 'not_started'];
    if ($row['finished_at']) return ['ok' => false, 'error' => 'used'];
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
        $t['outcome'] = in_array($r['outcome'] ?? '', ['resolved', 'error', 'timeout', 'skip'], true) ? $r['outcome'] : 'skip';
        $t['ms'] = isset($r['ms']) ? max(0, min(60000, (int)$r['ms'])) : null;
        $t['ok'] = diagTargetOk($t, $r);
    }
    unset($t);
    $num = fn($k, $lo, $hi) => isset($in[$k]) && is_numeric($in[$k]) ? max($lo, min($hi, (int)$in[$k])) : null;
    $ctx = [
        'operator' => $row['operator'],
        'vpn' => $row['vpn'] === null ? null : (bool)$row['vpn'],
        'services' => $services,
        'targets' => $targets,
        'clock_skew_ms' => $num('clock_skew_ms', -86400000 * 400, 86400000 * 400),
        'inet_ir' => array_key_exists('inet_ir', $in) ? diagBool($in['inet_ir']) : null,
        'inet_foreign' => array_key_exists('inet_foreign', $in) ? diagBool($in['inet_foreign']) : null,
        'dl_kbps' => $num('dl_kbps', 0, 10000000),
        'ul_kbps' => $num('ul_kbps', 0, 10000000),
    ];
    // VPN نامشخص بود (ip-api جواب نداد) ولی سایت‌های ایرانی باز نشدند و خارجی باز شد: احتمالاً VPN روشن است
    if ($ctx['vpn'] === null && $ctx['inet_ir'] === false && $ctx['inet_foreign'] === true) {
        $ctx['vpn'] = true;
    }
    $verdict = diagVerdict($ctx);
    $pdo->prepare("UPDATE diag_report SET clock_skew_ms = ?, inet_ir = ?, inet_foreign = ?, dl_kbps = ?, ul_kbps = ?, verdict = ?, targets = ?, vpn = ? WHERE nonce = ?")
        ->execute([$ctx['clock_skew_ms'], $ctx['inet_ir'] === null ? null : (int)$ctx['inet_ir'], $ctx['inet_foreign'] === null ? null : (int)$ctx['inet_foreign'],
            $ctx['dl_kbps'], $ctx['ul_kbps'], $verdict['code'], json_encode($targets, JSON_UNESCAPED_UNICODE),
            $ctx['vpn'] === null ? null : (int)$ctx['vpn'], $tok['nonce']]);
    $row = array_merge($row, ['clock_skew_ms' => $ctx['clock_skew_ms']]);
    diagNotify($row, $ctx, $verdict);
    return ['ok' => true, 'verdict' => $verdict, 'targets' => array_map(fn($t) => ['label' => $t['label'], 'kind' => $t['kind'], 'ok' => $t['ok'], 'ms' => $t['ms']], $targets)];
}

// ---------------------------------------------------------------- گزارش‌ها

function diagYesNo($v, string $yes = '✅', string $no = '❌'): string
{
    return $v === null ? '❔' : ($v ? $yes : $no);
}

function diagAdminReport(array $row, array $ctx, array $verdict): string
{
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
    $lines = [];
    $lines[] = '🔍 <b>گزارش عیب‌یابی اتصال</b>';
    $lines[] = '👤 کاربر: <code>' . $h($row['id_user']) . '</code>' . ($row['service'] ? ' | سرویس: <code>' . $h($row['service']) . '</code>' : '');
    $lines[] = '📡 اپراتور: ' . $h($row['operator'] ?: 'نامشخص') . ($row['asn'] ? ' (AS' . (int)$row['asn'] . ')' : '') . ' | ' . $h($row['country'] ?: '??') . ' | ' . $h($row['ip_masked']);
    $lines[] = '🛡 VPN روشن: ' . diagYesNo($ctx['vpn'], 'بله ⚠️', 'خیر');
    $lines[] = '🕒 اختلاف ساعت: ' . ($ctx['clock_skew_ms'] === null ? '❔' : round($ctx['clock_skew_ms'] / 1000) . ' ثانیه');
    $lines[] = '🌐 اینترنت ایران: ' . diagYesNo($ctx['inet_ir']) . ' | خارج: ' . diagYesNo($ctx['inet_foreign']);
    $lines[] = '⚡️ سرعت (تا هاست ربات): ⬇️ ' . ($ctx['dl_kbps'] === null ? '❔' : round($ctx['dl_kbps'] / 1000, 2) . 'Mbps')
        . ' ⬆️ ' . ($ctx['ul_kbps'] === null ? '❔' : round($ctx['ul_kbps'] / 1000, 2) . 'Mbps');
    $lines[] = '';
    $lines[] = '📦 <b>سرویس‌ها</b>';
    if (!$ctx['services']) $lines[] = '— سرویس فعالی ندارد';
    foreach ($ctx['services'] as $s) {
        $lines[] = '• <code>' . $h($s['username']) . '</code> (' . $h($s['location']) . '): ' . (DIAG_STATE_TEXT[$s['state']] ?? $h($s['state']))
            . ' | آخرین اتصال: ' . $h($s['online_at'] ?: 'هرگز');
    }
    $lines[] = '';
    $lines[] = '🖥 <b>سرورها</b> (تخمینی = Reality/TCP، فقط رسیدن به پورت)';
    if (!$ctx['targets']) $lines[] = '— هدفی برای تست نبود';
    foreach ($ctx['targets'] as $t) {
        $res = $t['ok'] === null ? '⚪️ قابل تست نیست' : ($t['ok'] ? '✅' : '❌');
        $detail = $t['outcome'] === 'timeout' ? 'timeout' : ($t['outcome'] === 'error' ? 'خطا' : '');
        $lines[] = $res . ' ' . $h($t['label']) . ' — ' . $h($t['host']) . ':' . (int)$t['port']
            . ($t['kind'] === 'rough' ? ' (تخمینی)' : '') . ($t['ms'] !== null ? ' ' . (int)$t['ms'] . 'ms' : '') . ($detail ? " $detail" : '');
    }
    $lines[] = '';
    $lines[] = '🧾 نتیجه: <b>' . $h($verdict['title']) . '</b> [' . $h($verdict['code']) . ']';
    return mb_substr(implode("\n", $lines), 0, 4000);
}

function diagNotify(array $row, array $ctx, array $verdict): void
{
    global $report_admin_id, $admin_ids;
    $text = diagAdminReport($row, $ctx, $verdict);
    $to = !empty($report_admin_id) ? $report_admin_id : ($admin_ids[0] ?? null);
    if ($to) sendmessage($to, $text, null, 'HTML');
    try {
        $setting = select("setting", "Channel_Report");
        if (!empty($setting['Channel_Report'])) sendmessage($setting['Channel_Report'], $text, null, 'HTML');
    } catch (Throwable $e) {
    }
    // خلاصه برای خود کاربر در ربات، با دکمهٔ کار بعدی
    $userText = "🔍 <b>نتیجهٔ عیب‌یابی:</b> " . htmlspecialchars($verdict['title']) . "\n\n" . htmlspecialchars(implode("\n", $verdict['advice']));
    $kb = null;
    if ($verdict['code'] === 'renew') {
        $svc = $ctx['services'][0]['username'] ?? '';
        if ($svc !== '' && in_array($ctx['services'][0]['state'], ['expired', 'limited'], true)) {
            $kb = json_encode(['inline_keyboard' => [[['text' => '♻️ تمدید سرویس', 'callback_data' => 'extend_' . $svc]]]]);
        }
    } elseif ($verdict['code'] === 'never_connected') {
        $kb = json_encode(['inline_keyboard' => [[['text' => '📚 آموزش اتصال', 'callback_data' => 'helpbtn']]]]);
    }
    sendmessage($row['id_user'], $userText, $kb, 'HTML');
}

// خلاصهٔ ۲۴ ساعت برای ادمین
function diagStatsText(int $hours = 24): string
{
    global $pdo;
    diagEnsureTables();
    $since = time() - $hours * 3600;
    $st = $pdo->prepare("SELECT operator, verdict, targets FROM diag_report WHERE created_at > ? AND finished_at IS NOT NULL");
    $st->execute([$since]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return "📊 <b>آمار عیب‌یابی ($hours ساعت اخیر)</b>\n\nهنوز تستی انجام نشده.";
    $byOp = [];
    $verdicts = [];
    $targets = [];
    foreach ($rows as $r) {
        $op = $r['operator'] ?: 'نامشخص';
        $byOp[$op] = ($byOp[$op] ?? 0) + 1;
        $verdicts[$r['verdict'] ?: '?'] = ($verdicts[$r['verdict'] ?: '?'] ?? 0) + 1;
        if ($r['verdict'] === 'vpn_on') continue; // با VPN روشن نتیجهٔ سرورها معتبر نیست
        foreach (json_decode((string)$r['targets'], true) ?: [] as $t) {
            if (!isset($t['ok']) || $t['ok'] === null) continue;
            $k = $t['host'] . ':' . $t['port'] . ' | ' . $op;
            $targets[$k] ??= ['ok' => 0, 'all' => 0];
            $targets[$k]['all']++;
            if ($t['ok']) $targets[$k]['ok']++;
        }
    }
    arsort($byOp);
    arsort($verdicts);
    uasort($targets, fn($a, $b) => ($b['all'] - $b['ok']) <=> ($a['all'] - $a['ok']));
    $h = fn($s) => htmlspecialchars((string)$s);
    $out = ["📊 <b>آمار عیب‌یابی ($hours ساعت اخیر)</b>", '', 'تعداد تست: ' . count($rows), '', '📡 <b>اپراتورها</b>'];
    foreach ($byOp as $op => $n) $out[] = '• ' . $h($op) . ": $n";
    $out[] = '';
    $out[] = '🧾 <b>نتیجه‌ها</b>';
    foreach ($verdicts as $code => $n) $out[] = '• ' . $h($code) . ": $n";
    $out[] = '';
    $out[] = '🖥 <b>سرور × اپراتور</b> (ناموفق/کل)';
    foreach (array_slice($targets, 0, 25, true) as $k => $c) {
        $fail = $c['all'] - $c['ok'];
        $out[] = ($fail > 0 ? '❌' : '✅') . ' ' . $h($k) . ": $fail/{$c['all']}";
    }
    return mb_substr(implode("\n", $out), 0, 4000);
}
