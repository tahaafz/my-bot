<?php
// آدرس Bot API؛ در محیط تست با متغیر محیطی TELEGRAM_API_BASE به سرور ساختگی اشاره می‌کند
function telegramApiBase(): string
{
    $base = getenv('TELEGRAM_API_BASE');
    return rtrim($base !== false && $base !== '' ? $base : 'https://api.telegram.org', '/');
}
// رنگ دکمه‌ها (Bot API 9.4): سبز برای تأیید و پرداخت، قرمز برای کارهای حذفی، آبی برای انتخاب‌ها
function buttonStyleFor(array $button): ?string
{
    $data = (string)($button['callback_data'] ?? '');
    if ($data !== '') {
        $rules = [
            'success' => '/^(confirmandgetservice|confirmandgetserviceDiscount|confirm_wallet_charge|confirm_wallet_charge_order|confirmchannel|sellenable)$|^(confirmserivce-|confirmdeferred-|Confirm_pay_|Confirmpay_user_|extend_)/',
            'danger'  => '/^(selldisable)$|^(deleteservice_|confirmdeleteservice_|changelink_|confirmchangelink_|cancel_deferred_|reject_pay_|revert_auto_pay_|remoceserviceadmin-|confirmremoveservices-)/',
            'primary' => '/^(cart_to_offline|aqayepardakht|nowpayments|iranpay|perfectmoney|wallet_custom_amount|sellnew)$|^(subscriptionurl_|config_|sellduration_|renewdur_|location_|locationtests_|prodcutservice_|prodcutservices_|serviceextendselect_|wallet_amount_)/',
        ];
        foreach ($rules as $style => $pattern) {
            if (preg_match($pattern, $data)) {
                return $style;
            }
        }
        return null;
    }
    // دکمه‌های منوی پایین صفحه
    if (!isset($button['url']) && mb_strpos((string)($button['text'] ?? ''), 'خرید اشتراک') !== false) {
        return 'success';
    }
    return null;
}

function styleReplyMarkup($markup)
{
    if (!is_string($markup) || $markup === '') {
        return $markup;
    }
    $decoded = json_decode($markup, true);
    if (!is_array($decoded)) {
        return $markup;
    }
    $changed = false;
    foreach (['inline_keyboard', 'keyboard'] as $kind) {
        if (empty($decoded[$kind]) || !is_array($decoded[$kind])) {
            continue;
        }
        foreach ($decoded[$kind] as $r => $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach ($row as $c => $button) {
                if (!is_array($button) || isset($button['style'])) {
                    continue;
                }
                $style = buttonStyleFor($button);
                if ($style !== null) {
                    $decoded[$kind][$r][$c]['style'] = $style;
                    $changed = true;
                }
            }
        }
    }
    return $changed ? json_encode($decoded, JSON_UNESCAPED_UNICODE) : $markup;
}

function telegram($method, $datas = [])
{
    global $APIKEY;
    if (isset($datas['reply_markup'])) {
        $datas['reply_markup'] = styleReplyMarkup($datas['reply_markup']);
    }
    $url = telegramApiBase() . "/bot" . $APIKEY . "/" . $method;
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $datas);
    // اگر اتصال به تلگرام قطع بود، درخواست بی‌نهایت معطل نمی‌ماند
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 40);
    $res = curl_exec($ch);
    if (curl_error($ch)) {
        var_dump(curl_error($ch));
    } else {
        return json_decode($res);
    }
}
function sendmessage($chat_id,$text,$keyboard,$parse_mode){
    return telegram('sendmessage',[
        'chat_id' => $chat_id,
        'text' => $text,
        'reply_markup' => $keyboard,
        'parse_mode' => $parse_mode,
        
        ]);
}

function forwardMessage($chat_id,$message_id,$chat_id_user){
    telegram('forwardMessage',[
        'from_chat_id'=> $chat_id,
        'message_id'=> $message_id,
        'chat_id'=> $chat_id_user,
    ]);
}
function sendphoto($chat_id,$photoid,$caption,$parse_mode = "HTML",$keyboard = null){
    $params = [
        'chat_id' => $chat_id,
        'photo'=> $photoid,
        'caption'=> $caption,
        'parse_mode' => $parse_mode,
    ];
    if ($keyboard !== null) {
        $params['reply_markup'] = $keyboard;
    }
    return telegram('sendphoto', $params);
}
function sendvideo($chat_id,$videoid,$caption){
    telegram('sendvideo',[
        'chat_id' => $chat_id,
        'video'=> $videoid,
        'caption'=> $caption,
    ]);
}
function pinChatMessage($chat_id, $message_id) {
    telegram('pinChatMessage', [
        'chat_id'    => $chat_id,
        'message_id' => $message_id,
    ]);
}
function Editmessagetext($chat_id, $message_id, $text, $keyboard, $parse_mode = null){
    $params = [
        'chat_id' => $chat_id,
        'message_id' => $message_id,
        'text' => $text,
        'reply_markup' => $keyboard
    ];
    if ($parse_mode !== null) {
        $params['parse_mode'] = $parse_mode;
    }
    telegram('editmessagetext', $params);
}
 function deletemessage($chat_id, $message_id){
  telegram('deletemessage', [
'chat_id' => $chat_id, 
'message_id' => $message_id,
]);
 }
#-----------------------------#
$update = json_decode(file_get_contents("php://input"), true);
$from_id = $update['message']['from']['id'] ?? $update['callback_query']['from']['id'] ?? 0;
$Chat_type = $update["message"]["chat"]["type"] ?? '';
$text = $update["message"]["text"] ?? $update["callback_query"]["message"]["text"] ?? '';
$message_id = $update["message"]["message_id"] ?? $update["callback_query"]["message"]["message_id"] ?? 0;
$photo = $update["message"]["photo"] ?? 0;
$photoid = $photo ? end($photo)["file_id"] : '';
$caption = $update["message"]["caption"] ?? '';
$video = $update["message"]["video"] ?? 0;
$videoid = $video ? $video["file_id"] : 0;
$forward_from_id = $update["message"]["reply_to_message"]["forward_from"]["id"] ?? 0;
$datain = $update["callback_query"]["data"] ?? '';
$username = $update['message']['from']['username'] ?? $update['callback_query']['from']['username'] ?? 'NOT_USERNAME';
$user_phone =$update["message"]["contact"]["phone_number"] ?? 0;
$contact_id = $update["message"]["contact"]["user_id"] ?? 0;
$first_name = $update['message']['from']['first_name']  ?? '';
$callback_query_id = $update["callback_query"]["id"] ?? 0;
