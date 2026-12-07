<?php
if (PHP_SAPI !== 'cli-server') { return; }
// Requests in the e2e harness come from localhost; pretend they come from Telegram's range.
$_SERVER['REMOTE_ADDR'] = '149.154.160.10';
