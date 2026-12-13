


<h1 align="center"/>Bot Mirza Panel</h1>

<p align="center">Bot for VPN Sale with Auto Build</p>



<br/>
<p align="center">
    <a href="https://t.me/mirzapanel" target="_blank">
        <img src="https://img.shields.io/badge/telegram-group-blue?style=flat-square&logo=telegram" />
    </a>
    <a href="#">
        <img src="https://img.shields.io/github/stars/mahdigholipour3/botmirzapanel?style=social" />
    </a>
</p>

## Table of Contents
- [Overview](#overview)
- [Features](#features)
- [Prerequisites](#prerequisites)
- [Installation Guide](#installation-guide)
- [FAQ](#faq)
- [Financial Support](#financial-support)

# Overview

Bot Mirza Panel is a bot for selling VPN services specifically for the Marzban. It is not currently compatible with other panels. This bot offers features such as purchasing VPNs, automatic configuration building, viewing purchased services, and test accounts.

### Features

- Purchase VPN and auto-build configuration
- View purchased services
- Test accounts
- Support section
- Verification with phone number
- Card-to-card payment method
- Payment via NowPayments gateway
- Payment via ZarinPal gateway
- Automatic configuration building
- Compatibility with all protocols
- Mandatory membership in the channel
- Sending purchase reports and test accounts
- Includes a tutorial section and customizable tutorials from the admin panel
- User balance management from the admin panel
- Ability to define multiple admins
- Ability to manage purchased services by users, including renewals, additional volume purchases, configuration retrieval, link updates, etc.
- Frequently Asked Questions section
- Text customization from the bot
- Product and panel management
- Ability to define a username generation method
- Ability to specify configuration building based on the selected protocol (admin-side)
- Gateway management from the bot

# Prerequisites
- Hosting (preferably cPanel)
- Domain with SSL
- PHP version 7.4 or higher
- cURL extension

# Installation Guide

1. Download the latest public version from the link below:
   [Download](https://github.com/mahdigholipour3/botmirzapanel/releases).

2. After downloading the source, upload it to the "public_html" folder of your hosting file manager. Once uploaded, extract the source from the compressed file.

3. Execute the "install" folder in your browser.

   For example, if your hosting domain is "botdomain.com" and the source files are inside the "bot" folder, you should enter the following URL in your browser:
   `https://botdomain.com/bot/install`

4. After accessing the installation page, click the "Install" button and proceed to the installation page. Complete the requested information on this page and click the "Install Bot" button to install the bot.

5. After clicking the "Install Bot" button, you will be taken to the final installation page. The bot will be installed, and a message will be sent to the bot for the admin ID you defined. If the installation is not successful, an error message will be displayed.

6. The installation file will be deleted for security reasons after the installation is complete.

# FAQ

To view frequently asked questions, click on the link below:
[Frequently Asked Questions](https://t.me/mirzapanelgroup/1230).

# Financial Support

If Mirza Panel has been helpful to you and you would like to support its development, you can contribute financially using one of the following crypto networks:

- TRX Network (TRC20): `TJxoQEyCEs36Cf8R9MjapFsT6vpm9aRArS`
- TON Network: `EQA0KjWeODV8CDloEp_d3fBJ71xHMVv77ydQWjVr-fAtZSqw`

Thank you for your support!

# Connection troubleshooting (`diag.php`): status and next step

## What exists (branch `feature/connection-diag`)
- `diag.php`: the web page plus its JSON endpoints (`?a=start|ping|dl|ul|report&t=TOKEN`). `diag_lib.php` holds the logic: signed tokens, config-link parsing, ip-api lookup, the verdict, the admin report and the 24h stats. `functions.php` loads it.
- Access is per user. An admin opens or closes it from the user profile ("👁‍🗨 مشاهده اطلاعات کاربر", button `toggle_diag_user_{id}`). The setting lives in table `diag_access`. Admins always have access.
- Tables are created lazily: `diag_access`, `diag_report` (one row per test, used for patterns per operator), `diag_ipinfo` (24h ip-api cache).
- Optional config keys (in `env/config.php`, outside the repo):
  - `$diag_base_url`: default `https://iranify.xyz/bot`.
  - `$diag_ipinfo_url`: default ip-api.com. The free ip-api plan is HTTP only and non-commercial.
- Tests: scenarios 47–53 in `tests/e2e/scenarios.php`. The `/ipapi/{ip}` fake lives in `fake_panel.php`, and the `X-E2E-IP` header in `prepend.php` sets the visitor's IP.
- Limits that are known and shown in the UI:
  - The browser can only make HTTP(S) requests. Domain/TLS (CDN) targets are tested reliably. Reality/raw TCP targets are only "rough": a fast error means the port is reachable, a timeout means it is probably blocked.
  - The speed test currently measures speed to the bot host, not to the nodes.

## Next step: real speed test to each node (not done yet)
Rule: never change anything on the panel, nodes or relay without the owner's explicit approval. The owner does the server part, or approves each step.

### Server part (done by the owner, once per node)
1. **Placement.** Put the endpoint on the address users' configs actually connect to: the node, or the relay/GRE server if configs point there. Never put it on the panel, whose CPU is near full.
2. **Domain.** Add a subdomain per node, e.g. `speed-de.iranify.xyz`. Set it to **DNS only** (not proxied by Cloudflare), or it measures speed to Cloudflare instead of the node.
3. **Port.** Choose a free port not used by xray, e.g. `8443` (`ss -ltnp`). It must be HTTPS, because the page is HTTPS and browsers block mixed content.
4. **Install:**
   - `apt install nginx certbot`
   - `head -c 10M /dev/urandom > /var/www/speed/10mb.bin`
   - Get a cert with `certbot certonly --standalone -d …`, or use the DNS challenge if port 80 is taken.
5. **nginx config.** `/ping` returns 204. `/dl` serves the 10 MB file. `/ul` reads the body and returns 204 (`proxy_pass` to a local `return 204` server). Both `/dl` and `/ul` are protected with nginx `secure_link`:
   ```nginx
   secure_link $arg_s,$arg_e;
   secure_link_md5 "$secure_link_expires$uri SECRET";
   if ($secure_link = "")  { return 403; }
   if ($secure_link = "0") { return 410; }
   ```
   Also add `Access-Control-Allow-Origin: https://iranify.xyz`, `Cache-Control: no-store`, `client_max_body_size 5m` on `/ul`, and `access_log off`.
6. **Check from Iran without VPN:** `curl -s -o /dev/null -w '%{http_code}' https://speed-de.iranify.xyz:8443/ping` must return 204.

### Bot part (for the next agent, on this branch)
- **New config keys** in `env/config.php` on the host, never in the repo:
  - `$diag_speed_secret`: the same `SECRET` as nginx.
  - `$diag_speed_nodes`, e.g. `['germa' => 'https://speed-de.iranify.xyz:8443', …]`.
- **Signed URLs.** In `diag_lib.php`, build signed URLs per node for `/dl` and `/ul`:
  - `e = time() + DIAG_TOKEN_TTL`
  - `s = rtrim(strtr(base64_encode(md5(e . uri . ' ' . secret, true)), '+/', '-_'), '=')`, where `uri` is `/dl` or `/ul`.
  - Return them from `diagStart` as `speed_nodes`.
- **Page (`diag.php`).** Ping each node, run download and upload per node (reuse `download()`/`upload()`), and send the results in `report`. Send the upload body as `text/plain` to avoid a CORS preflight.
- **Storage.** Save per-node `ping_ms`, `dl_kbps` and `ul_kbps` in `diag_report` (a JSON column).
- **Reports.** Show the per-node results in the admin report and in `diagStatsText` (per node × operator). Add a verdict note when one node is much slower than the others on the user's operator.
- **Tests.**
  - Add a fake node route to `tests/e2e/fake_panel.php`.
  - Add scenarios: signed URL format, which can be checked against PHP's own computation of the nginx `secure_link` hash; results stored; admin report.
  - Run `tests/e2e/run.sh` until it is green.
- **Do not commit or push to `main`** until the owner says "Push it".
