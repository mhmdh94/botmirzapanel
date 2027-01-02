<?php
if (!isset($pdo,$from_id,$user)) return;
if ($datain == "Discount") {
    sendmessage($from_id, $textbotlang['users']['Discount']['getcode'], $backuser, 'HTML');
    step('get_code_user', $from_id);
} elseif ($user['step'] == "get_code_user") {
    // نسخه 2.6.19: بدون حساسیت به حروف بزرگ/کوچک
    $text = function_exists('botCanonCode') ? botCanonCode($text, (array) $code_Discount) : $text;
    // جلوگیری از ثبت همزمان یک کد هدیه (دو پیام پشت سر هم = دو بار شارژ)
    if (!walletLock('gift_' . $from_id)) {
        sendmessage($from_id, $textbotlang['users']['busy_or_balance'] ?? "⏳ لطفاً چند ثانیه دیگر دوباره تلاش کنید.", $keyboard, 'HTML');
        return;
    }
    if (!in_array($text, $code_Discount)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['notcode'], null, 'HTML');
        return;
    }

    $get_codesql = botRedeemGift($pdo,$from_id,$text);
    if (!$get_codesql) {
        sendmessage($from_id, $textbotlang['users']['Discount']['onecode'], $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    $balance_user = $get_codesql['balance'];
    logWalletTx($from_id,'deposit',$get_codesql['price'],$balance_user,'کد هدیه / اعتبار');
    step('home', $from_id);
    number_format($get_codesql['price']);
    $text_balance_code = sprintf($textbotlang['users']['Discount']['acceptdiscount'], number_format(intval($get_codesql['price']))) . botBalanceLine($balance_user);
    sendmessage($from_id, $text_balance_code, (botMenuForBalance($from_id) ?: $keyboard), 'HTML');
    $text_report = sprintf($textbotlang['users']['Report']['discountuser'], $text, $from_id, $username, number_format(intval($get_codesql['price'])));
    if (function_exists('sendChannelReport')) { sendChannelReport('rpt_gift', $text_report); }
    elseif (isset($setting['Channel_Report']) && strlen($setting['Channel_Report']) > 0) {
        sendmessage($setting['Channel_Report'], $text_report, null, 'HTML');
    }
}
