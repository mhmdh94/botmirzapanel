<?php
chdir(__DIR__);
ini_set('error_log', 'error_log');
date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../botapi.php';
botRequireCronAccess();
require_once __DIR__ . '/../panels.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../jdf.php';
require_once __DIR__ . '/../text.php';
require_once __DIR__ . '/../vendor/autoload.php';
$ManagePanel = new ManagePanel();
$setting = select("setting", "*");
// نسخه 2.4.6: زمان آخرین اجرا (صفحه سلامت ربات)
botCronStart('croncard');
botRecoverPayments();
botRetryDelivery();
botProcessBackups();
// فقط اگر در دیتابیس صریحاً روشن باشد اجرا شود — در غیر این صورت خروج
// (اگر تابع نبود یا مقدار غیر از 1 بود، هیچ رسیدی تأیید نشود)
// نسخه 2.4.0: پاک‌سازی ردیف‌های قدیمی پیام رسید (حداکثر یک‌بار در ساعت)
if (function_exists('botCleanupReceiptMsgs')) {
    $__cl_f = __DIR__ . '/receipt_cleanup.ts';
    if (!is_file($__cl_f) || (time() - intval(@file_get_contents($__cl_f))) > 3600) {
        @file_put_contents($__cl_f, strval(time()));
        botCleanupReceiptMsgs();
    }
}
$__auto_cart_on = false;
if (function_exists('isAutomaticCartConfirmEnabled')) {
    $__auto_cart_on = (bool) isAutomaticCartConfirmEnabled();
} elseif (function_exists('getPaySettingValue')) {
    $__auto_cart_on = (strval(getPaySettingValue('auto_cart_confirm', '0')) === '1');
} else {
    try {
        global $pdo;
        if (isset($pdo) && $pdo) {
            $st = $pdo->query("SELECT ValuePay FROM PaySetting WHERE NamePay = 'auto_cart_confirm' LIMIT 1");
            $v = $st ? $st->fetchColumn() : null;
            $__auto_cart_on = (strval($v) === '1');
        }
    } catch (Throwable $e) {
        $__auto_cart_on = false;
    }
}
if (!$__auto_cart_on) {
    exit;
}
$datatextbotget = select("textbot", "*",null ,null ,"fetchAll");
$datatxtbot = array();
foreach ($datatextbotget as $row) {
    $datatxtbot[] = array(
        'id_text' => $row['id_text'],
        'text' => $row['text']
    );
}
$datatextbot = array(
    'textafterpay' => '',
    'textaftertext' => '',
    'textmanual' => '',
    'textselectlocation' => ''
);
foreach ($datatxtbot as $item) {
    if (isset($datatextbot[$item['id_text']])) {
        $datatextbot[$item['id_text']] = $item['text'];
    }
}
// نسخه 2.3.1: تأیید خودکار شامل واریز به شبا هم می‌شود
$stmt = $pdo->prepare("SELECT * FROM Payment_report WHERE payment_Status = 'waiting' AND Payment_Method IN ('cart to cart', 'sheba')");
$stmt->execute();
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $since_start = time() - strtotime($row['time']);
    if ($since_start >=3600)continue;
    $Payment_report = select("Payment_report","*","id_order",$row['id_order'],"select");
    $Balance_id = select("user","*","id",$Payment_report['id_user'],"select");
    if (($Payment_report['payment_Status'] ?? '') == "paid" || ($Payment_report['payment_Status'] ?? '') == "reject") {
        continue;
    }
    // کاربر ریسکی: تأیید خودکار برای او غیرفعال است
    if (function_exists('ensureUserCartAutoColumn')) { ensureUserCartAutoColumn(); }
    if (is_array($Balance_id) && intval($Balance_id['cart_auto_off'] ?? 0) === 1) {
        continue;
    }
    // قفل اتمیک تا با تأیید دستی ادمین دوبار شارژ نشود
    global $pdo;
    try {
        if (!botApprove($pdo, $Payment_report['id_order'], true)) {
            continue;
        }
    } catch (Exception $e) {
        continue;
    }
    $GLOBALS['defer_post_payment_reports'] = true;
    $GLOBALS['deferred_channel_reports'] = [];
    $GLOBALS['payment_user_notified'] = false;
    try {
        DirectPayment($Payment_report['id_order']);
    } catch (Throwable $e) {
        $GLOBALS['bot_cron_failed'] = true;
        error_log('Automatic payment fulfillment interrupted');
        continue;
    }
    // نسخه 2.3.3: پیام رسید نزد ادمین‌ها → «تأیید خودکار شد»
    if (function_exists('botMarkReceiptMsgs')) {
        botMarkReceiptMsgs($Payment_report['id_order'], '✅ پرداخت تأیید شده است', 0, 0, intval($Payment_report['id_user'] ?? 0), 'success', '🤖 تأیید خودکار شد');
    }
    if (function_exists('notifyUserReceiptAccepted')) {
        notifyUserReceiptAccepted(
            $Payment_report['id_user'],
            $Payment_report['id_order'],
            intval($Payment_report['price'] ?? 0)
        );
    }

    // موجودی واقعی بعد از DirectPayment
    $u_after = select("user", "*", "id", $Balance_id['id'], "select");
    $bal_after = number_format(intval(is_array($u_after) ? ($u_after['Balance'] ?? 0) : 0));
    $pd = function_exists('describePaymentReport') ? describePaymentReport($Payment_report) : null;
    // قالب autocart: id, @user, method, type, پرداخت, موجودی‌بعد, سفارش — بدون credit_fmt
    // قالب autocart_pkg: ... پرداخت, اعتبار, موجودی‌بعد, سفارش
    if (is_array($pd) && !empty($pd['is_package'])) {
        $tpl = $textbotlang['Admin']['Report']['autocart_pkg'] ?? $textbotlang['Admin']['Report']['autocart'];
        $auto_txt = sprintf(
            $tpl,
            $Balance_id['id'],
            $Balance_id['username'] ?? '-',
            $pd['method_label'],
            $pd['type_label'],
            $pd['pay_fmt'],
            $pd['credit_fmt'],
            $bal_after,
            $Payment_report['id_order']
        );
    } elseif (is_array($pd)) {
        $auto_txt = sprintf(
            $textbotlang['Admin']['Report']['autocart'],
            $Balance_id['id'],
            $Balance_id['username'] ?? '-',
            $pd['method_label'],
            $pd['type_label'],
            $pd['pay_fmt'],
            $bal_after,
            $Payment_report['id_order']
        );
    } else {
        $auto_txt = sprintf(
            $textbotlang['Admin']['Report']['autocart'],
            $Balance_id['id'],
            $Balance_id['username'] ?? '-',
            '💳 کارت‌به‌کارت',
            'افزایش موجودی',
            number_format(intval($Payment_report['price'] ?? 0)),
            $bal_after,
            $Payment_report['id_order']
        );
    }
    if (function_exists('sendChannelReport')) {
        sendChannelReport('rpt_cart_auto', $auto_txt);
    } elseif (strlen($setting['Channel_Report'] ?? '') > 0) {
        telegram('sendmessage',[
            'chat_id' => $setting['Channel_Report'],
            'text' => $auto_txt,
            'parse_mode' => "HTML"
        ]);
    }
    if (function_exists('flushDeferredChannelReports')) {
        flushDeferredChannelReports();
    } else {
        $GLOBALS['defer_post_payment_reports'] = false;
    }
}
