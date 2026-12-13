#!/usr/bin/env bash
# Local integration test for the production nginx template and PHP URL signer.
set -euo pipefail
cd "$(dirname "$0")/../.."
work=$(mktemp -d)
trap 'if [[ -f "$work/nginx.pid" ]]; then kill "$(cat "$work/nginx.pid")"; fi; rm -rf "$work"' EXIT
mkdir "$work/logs"
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=localhost \
    -addext subjectAltName=DNS:localhost -keyout "$work/privkey.pem" -out "$work/fullchain.pem" 2>/dev/null
head -c 1048576 /dev/urandom > "$work/1m.bin"
head -c 262144 "$work/1m.bin" > "$work/upload"
{
    echo "pid $work/nginx.pid; error_log stderr; events {} http {"
    sed -e 's/NODE_DOMAIN/localhost/g' -e 's/SPEED_SECRET/local-secret/g' \
        -e 's|BOT_ORIGIN|https://bot.example.com|g' -e "s|/etc/letsencrypt/live/localhost|$work|g" \
        -e "s|/var/www/diag|$work|g" -e 's/listen 9443/listen 127.0.0.1:19443/' install/diag/node.conf.example
    echo '}'
} > "$work/test.conf"
nginx -p "$work/" -c "$work/test.conf"
signed_url() {
    php -r 'require "diag_lib.php"; $diag_speed_secret="local-secret";
        $diag_speed_nodes=["test"=>"https://localhost:19443"];
        echo diagSpeedUrls("test", time() + $argv[2])[$argv[1]];' "$1" "${2:-60}"
}
request() {
    curl -sS --max-time 5 --noproxy '*' -4 --cacert "$work/fullchain.pem" -D "$work/headers" -o "$work/body" -w '%{http_code}' "$@"
}
[[ $(request "$(signed_url ping)") == 204 ]]
grep -qi 'Access-Control-Allow-Origin: https://bot.example.com' "$work/headers"
[[ $(request "$(signed_url dl)") == 200 ]]
cmp "$work/1m.bin" "$work/body"
[[ $(request -H 'Content-Type: text/plain' --data-binary "@$work/upload" "$(signed_url ul)") == 204 ]]
[[ $(request --data-binary "@$work/1m.bin" "$(signed_url ul)") == 413 ]]
[[ $(request "$(signed_url ping -60)") == 410 ]]
[[ $(request 'https://localhost:19443/dl') == 403 ]]
echo 'Node integration checks passed'
