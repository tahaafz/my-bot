<?php
if (PHP_SAPI !== 'cli-server') { return; }
// Requests in the e2e harness come from localhost; pretend they come from Telegram's range.
$_SERVER['REMOTE_ADDR'] = '149.154.160.10';
// Troubleshooting page tests pick the visitor's IP with this header (test copy only)
if (!empty($_SERVER['HTTP_X_E2E_IP'])) { $_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_X_E2E_IP']; }
