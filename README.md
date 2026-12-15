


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

# Connection troubleshooting

Troubleshooting is off by default for everyone, including admins. Only an admin can enable «عیب‌یابی اتصال» from the recipient’s profile. Existing grants in `diag_access` persist across deployments. The main menu checks up to five services. The service button checks only the selected subscription. Each signed link lasts 30 minutes and accepts one completed report. Non-admin users can start six tests per hour.

The page checks panel status, clock skew, IP-based operator and country, and access to domestic and international sites. Diagnostics require a verified Iranian IP with no proxy flag at start, before each node speed test, and at report submission. Unknown countries and lookup failures block testing. Retry refreshes the lookup without a manual override. The default IP lookup sends the visitor IP to ip-api over HTTP. Configure `$diag_ipinfo_url` with an appropriate HTTPS provider using the same response format and `{ip}` placeholder. Set `$diag_base_url` to the public bot directory.

Only VLESS TCP/TLS links are considered. The browser probes up to six unique address/port pairs via configured HTTPS endpoints. Shared SNI and Host values do not merge routes. The browser receives signed URLs and labels, without VLESS credentials. The results describe the HTTPS path from that device, with one warm-up followed by three HTTPS latency samples per reachable node. They do not verify VLESS authentication or the Xray listener. Downloads and uploads run sequentially after parallel pings, with a six-second timeout per request. The report distinguishes upload and download timeouts, network errors and invalid server responses. Each download uses four 1 MiB files. The first warms the connection and the next three are timed together. With 256 KiB uploaded per node, a full six-node test transfers 25.5 MiB plus overhead. Users see their results only on the web page. Admin and reporting-channel notifications remain enabled.

Ping grades change at 50, 100, 150 and 250 ms, from excellent to very poor. Latency warnings start at 150 ms. Routes at 350 ms or above are excluded from recommendations. The summary uses the median of successful route pings when a majority responded, independently of transfer results. A failed sample or a spread of at least 200 ms flags instability. The support thresholds are 16 Mbps for download and 6 Mbps for upload. Thresholds stay on the server. A speed strictly below its threshold on a majority of at least two tested routes triggers a connection-wide warning. Timeouts are reported separately and never count as measured speeds. The diagnosis identifies the current internet connection as a likely cause only when no VPN was detected. A full run uses nine requests per node. The page retries failed report delivery while open until the link expires. The admin summary counts reports missing after three minutes separately because the visitor may have closed the page. Run `node tests/e2e/diag-client.cjs` to simulate temporary disconnection.

The bot creates `diag_access`, `diag_report` and `diag_ipinfo` on demand. Per-node measurements are stored in the existing `targets` JSON field. Admin reports include individual results and 24-hour operator statistics. Client-submitted results are advisory.

See [node setup](install/diag/README.md). Run `bash tests/e2e/run.sh` for the bot and `bash tests/e2e/diag-node.sh` for a local TLS integration test with nginx, secure_link, OpenSSL, curl and PHP.
