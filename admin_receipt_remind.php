<?php
/**
 * یادآوری هر نیم ساعت به ادمین برای رسیدهای کارت‌به‌کارتی که هنوز بررسی نشده‌اند.
 * از cron.php (هر ۵ دقیقه) اجرا می‌شود؛ هر رسید حداکثر هر ۳۰ دقیقه یک بار یادآوری می‌شود.
 */

require_once __DIR__ . '/../../env/config.php';
require_once __DIR__ . '/botapi.php';
require_once __DIR__ . '/functions.php';

const ADMIN_RECEIPT_REMIND_EVERY = 1800;

function adminReceiptRemind(): int
{
    global $pdo, $receipt_admin_id;
    if (empty($receipt_admin_id)) {
        return 0;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_receipt_reminder (
        id_order VARCHAR(64) NOT NULL PRIMARY KEY,
        reminded_at INT NOT NULL
    )");

    $now = time();
    $sent = 0;
    foreach (pendingCartReceipts() as $receipt) {
        $orderId = (string)$receipt['id_order'];
        $stmt = $pdo->prepare("SELECT reminded_at FROM admin_receipt_reminder WHERE id_order = ?");
        $stmt->execute([$orderId]);
        $last = $stmt->fetchColumn();
        $since = $last === false ? (int)$receipt['ts'] : (int)$last;
        if ($now - $since < ADMIN_RECEIPT_REMIND_EVERY) {
            continue;
        }
        $pdo->prepare("REPLACE INTO admin_receipt_reminder (id_order, reminded_at) VALUES (?, ?)")
            ->execute([$orderId, $now]);

        $waitedMinutes = max(1, intdiv($now - (int)$receipt['ts'], 60));
        $waited = intdiv($waitedMinutes, 60) > 0
            ? intdiv($waitedMinutes, 60) . ' ساعت' . ($waitedMinutes % 60 > 0 ? ' و ' . ($waitedMinutes % 60) . ' دقیقه' : '')
            : $waitedMinutes . ' دقیقه';
        $text = "⚠️ این رسید را بررسی نکردی.\n\n"
            . "👤 شناسه کاربر: <code>{$receipt['id_user']}</code>\n"
            . "🛒 کد پیگیری: <code>{$orderId}</code>\n"
            . "💸 مبلغ: " . number_format((int)$receipt['price']) . " تومان\n"
            . "⏱ در انتظار بررسی: {$waited}\n\n"
            . "تا این رسید بررسی نشود، کاربر نمی‌تواند واریزی جدید ثبت کند.";
        telegram('sendmessage', [
            'chat_id' => $receipt_admin_id,
            'text' => $text,
            'parse_mode' => 'HTML',
            'reply_markup' => json_encode([
                'inline_keyboard' => [[
                    ['text' => '✅ تایید پرداخت', 'callback_data' => "Confirm_pay_{$orderId}"],
                    ['text' => '❌ رد پرداخت', 'callback_data' => "reject_pay_{$orderId}"],
                ]],
            ]),
        ]);
        $sent++;
    }
    return $sent;
}

try {
    adminReceiptRemind();
} catch (Throwable $e) {
    error_log('admin_receipt_remind failed: ' . $e->getMessage());
}
