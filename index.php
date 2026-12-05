<?php

if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} elseif (function_exists('litespeed_finish_request')) {
    litespeed_finish_request();
} else {
    error_log('Neither fastcgi_finish_request nor litespeed_finish_request is available.');
}

ini_set('error_log', 'error_log');
// نسخه ربات — با هر تغییر یک عدد بالا می‌رود (در پیام ورود ادمین نمایش داده می‌شود)
$version = "2.6.144";
date_default_timezone_set('Asia/Tehran');
require_once 'config.php';
require_once 'botapi.php';
require_once 'jdf.php';
require_once 'text.php';
require_once 'keyboard.php';
require_once 'functions.php';
if (function_exists('ensureBotRuntimeSchema')) {
    ensureBotRuntimeSchema();
} elseif (function_exists('ensureFeatureSettingsColumns')) {
    ensureFeatureSettingsColumns();
}
require_once 'panels.php';
require_once 'vendor/autoload.php';

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
if (is_dir('installer')) {
    deleteFolder('installer');
}
$first_name = sanitizeUserName($first_name);
if (!in_array($Chat_type, ["private"]))
    return;
#-----------telegram_ip_ranges------------#
if (!checktelegramip())
    die("Unauthorized access");
#-----------webhook secret_token------------#
if (!botVerifyWebhookSecret()) {
    http_response_code(403);
    die("Unauthorized access");
}
#-----------نسخه 2.6.83: ثبت زمان آخرین آپدیت موفق دریافتی (برای تشخیص درست سلامت وبهوک)------------#
@file_put_contents(__DIR__ . '/cron/webhook_last_update.json', json_encode(['t' => time()]));
#----------- نسخه 2.6.20: بستن چرخش دکمه + «در حال نوشتن» برای کارهای کند -----------#
if (!empty($callback_query_id)) {
    register_shutdown_function(function () use ($callback_query_id) {
        if (empty($GLOBALS['__cb_answered'])) {
            $GLOBALS['__cb_answered'] = true;
            telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id]);
        }
    });
    if (is_string($datain) && preg_match('/^(confirmandgetservice|confirmandgetserviceDiscount|confirmserivce-|product_|extend_|renewsame_|rebuy_|serviceextendselect_|prodcutservice|qrcode_|Confirm_pay_|remoceserviceadmin-|rfamt_|user_tx_history|backorder|next_page|previous_page)/', $datain)) {
        telegram('sendChatAction', ['chat_id' => $from_id, 'action' => 'typing']);
    }
} elseif (isset($text) && is_string($text) && $text !== '' && isset($datatextbot) && is_array($datatextbot)
    && in_array($text, array_filter([$datatextbot['text_Purchased_services'] ?? '', $datatextbot['text_usertest'] ?? '']), true)) {
    telegram('sendChatAction', ['chat_id' => $from_id, 'action' => 'typing']);
}
#-----------duplicate update guard------------#
if (!botClaimUpdate($update['update_id'] ?? 0))
    return;
// نسخه 2.6.51: دکمه‌های بازگشت یکدست شدند (🔙)؛ دکمه قدیمی «↩️ …» روی کیبورد کاربران هم کار کند
if (isset($text) && is_string($text)) {
    $__legacy_back = [
    '↩️ بازگشت' => '🔙 بازگشت',
    '↩️ جزئیات سرویس' => '🔙 جزئیات سرویس',
    '↩️ لیست سرویس‌ها' => '🔙 لیست سرویس‌ها',
    ];
    if (isset($__legacy_back[$text])) {
        $text = $__legacy_back[$text];
    }
}
#-------------Variable----------#
$users_ids = select("user", "id", null, null, "FETCH_COLUMN");
// قبل از INSERT: آیا این کاربر از قبل عضو ربات بوده؟
$__user_existed_before = (intval($from_id) != 0 && is_array($users_ids) && in_array($from_id, $users_ids));
$setting = select("setting", "*");
$admin_ids = select("admin", "id_admin", null, null, "FETCH_COLUMN");
if (!in_array($from_id, $users_ids) && intval($from_id) != 0) {
    $Response = json_encode([
        'inline_keyboard' => [
            [
                ['text' => '👤 اطلاعات کاربر', 'callback_data' => 'userinfo_pay_' . $from_id],
            ],
        ]
    ]);
    $newuser = sprintf($textbotlang['Admin']['ManageUser']['NewUserMessage'], $first_name, $username, $from_id, $from_id);
    // اگر با لینک مشارکت در فروش آمده، فقط در این حالت معرف را بنویس
    if (isset($text) && is_string($text) && strpos($text, "/start ") === 0) {
        $token = trim(str_replace("/start ", "", $text));
        $affiliatesid = 0;
        if ($token !== '') {
            $refRow = select("user", "id", "ref_code", $token, "select");
            if ($refRow !== false && isset($refRow['id'])) {
                $affiliatesid = intval($refRow['id']);
            } elseif (ctype_digit($token)) {
                $affiliatesid = intval($token);
            }
        }
        if ($affiliatesid > 0 && $affiliatesid != intval($from_id) && in_array($affiliatesid, $users_ids)) {
            $inv = select("user", "*", "id", $affiliatesid, "select");
            $inv_user = is_array($inv) && !empty($inv['username']) ? '@' . $inv['username'] : '';
            $newuser .= "\n👥 معرف: <a href=\"tg://user?id={$affiliatesid}\">{$affiliatesid}</a>";
            if ($inv_user !== '') {
                $newuser .= " ({$inv_user})";
            }
        }
    }
    foreach ($admin_ids as $admin) {
        sendmessage($admin, $newuser, $Response, 'html');
    }
    // نسخه 2.4.4: گزارش کاربر جدید در کانال (کلید rpt_newuser، پیش‌فرض خاموش)
    if (function_exists('sendChannelReport')) {
        sendChannelReport('rpt_newuser', $newuser);
    }
    // گزارش استارت کاربر جدید در کانال گزارش ارسال نمی‌شود (فقط به ادمین)
}
if (intval($from_id) != 0) {
    if (intval($setting['status_verify']) == 1) {
        $verify = 0;
    } else {
        $verify = 1;
    }

    // نسخه 2.6.25: ساخت ref_code و INSERT فقط برای کاربری که هنوز در دیتابیس نیست
    $__ex = $pdo->prepare("SELECT 1 FROM user WHERE id = :id LIMIT 1");
    $__ex->execute([':id' => $from_id]);
    if (!$__ex->fetchColumn()) {
        do {
            $ref_code = bin2hex(random_bytes(16));
            $stmt_check = $pdo->prepare("SELECT 1 FROM user WHERE ref_code = :ref_code");
            $stmt_check->bindParam(':ref_code', $ref_code);
            $stmt_check->execute();

        } while ($stmt_check->fetchColumn());

        $stmt = $pdo->prepare(
            "INSERT IGNORE INTO user
                (id, ref_code, step, limit_usertest, User_Status, number, Balance,
                pagenumber, username, message_count, last_message_time,
                affiliatescount, affiliates, verify)
            VALUES
                (:from_id, :ref_code, 'none', :limit_usertest_all, 'Active', 'none', '0',
                '1', :username, '0', '0', '0', '0', :verify)"
        );
        $stmt->bindParam(':ref_code', $ref_code);
        $stmt->bindParam(':verify', $verify);
        $stmt->bindParam(':from_id', $from_id);
        $stmt->bindParam(':limit_usertest_all', $setting['limit_usertest_all']);
        $stmt->bindParam(':username', $username, PDO::PARAM_STR);
        $stmt->execute();
    }
}
$user = select("user", "*", "id", $from_id, "select");
// نسخه 2.6.60: کاربری که دوباره به ربات پیام داد دیگر «بلاک‌کرده» نیست
if (is_array($user) && !empty($user['bot_blocked']) && function_exists('botMarkBotBlocked')) {
    botMarkBotBlocked($from_id, 0);
    $user['bot_blocked'] = 0;
}
// نسخه 2.6.25: بهروزرسانی یوزرنیم تلگرام اگر کاربر آن را عوض کرده باشد
// فقط وقتی آپدیت از پیام یا دکمه خود کاربر است (نه آپدیت‌هایی که یوزرنیم ندارند و NOT_USERNAME می‌دهند)
$__un_from = $update['message']['from'] ?? $update['callback_query']['from'] ?? null;
if (is_array($user) && isset($user['id']) && is_array($__un_from) && intval($from_id) != 0 && intval($__un_from['id'] ?? 0) === intval($from_id)) {
    $__un = strval($__un_from['username'] ?? 'NOT_USERNAME');
    if ($__un !== '' && strlen($__un) <= 64 && $__un !== strval($user['username'] ?? '')) {
        try {
            $pdo->prepare("UPDATE user SET username = :u WHERE id = :id")->execute([':u' => $__un, ':id' => $from_id]);
            $user['username'] = $__un;
        } catch (Throwable $e) {
            error_log('username sync: ' . $e->getMessage());
        }
    }
}
if ($user == false) {
    $user = array();
    $user = array(
        'step' => '',
        'Processing_value' => '',
        'User_Status' => '',
        'username' => '',
        'limit_usertest' => '',
        'last_message_time' => '',
        'affiliates' => '',
    );
}
if (($setting['status_verify'] == "1" && intval($user['verify']) == 0) && !in_array($from_id, $admin_ids)) {
    sendmessage($from_id, $textbotlang['users']['VerifyUser'], null, 'html');
    return;
}
;
$channels = array();
$helpdata = select("help", "*");
$datatextbotget = select("textbot", "*", null, null, "fetchAll");
$id_invoice = select("invoice", "id_invoice", null, null, "FETCH_COLUMN");
$channels = select("channels", "*");
$usernameinvoice = select("invoice", "username", null, null, "FETCH_COLUMN");
$code_Discount = select("Discount", "code", null, null, "FETCH_COLUMN");
$users_ids = select("user", "id", null, null, "FETCH_COLUMN");
$marzban_list = select("marzban_panel", "name_panel", null, null, "FETCH_COLUMN");
$name_product = select("product", "name_product", null, null, "FETCH_COLUMN");
$SellDiscount = select("DiscountSell", "codeDiscount", null, null, "FETCH_COLUMN");
$ManagePanel = new ManagePanel();
$datatxtbot = array();
foreach ($datatextbotget as $row) {
    $datatxtbot[] = array(
        'id_text' => $row['id_text'],
        'text' => $row['text']
    );
}

$datatextbot = array(
    'text_usertest' => '',
    'text_Purchased_services' => '',
    'text_support' => '',
    'text_help' => '',
    'text_start' => '',
    'text_bot_off' => '',
    'text_roll' => '',
    'text_fq' => '',
    'text_dec_fq' => '',
    'text_account' => '',
    'text_sell' => '',
    'text_Add_Balance' => '',
    'text_channel' => '',
    'text_Discount' => '',
    'text_Tariff_list' => '',
    'text_dec_Tariff_list' => '',
);
foreach ($datatxtbot as $item) {
    if (isset($datatextbot[$item['id_text']])) {
        $datatextbot[$item['id_text']] = $item['text'];
    }
}
if (function_exists('ensureEditableStatusTexts')) { ensureEditableStatusTexts(); }
if (function_exists('botMigrateEditableDefaults')) { botMigrateEditableDefaults(); }
// نسخه 2.2.2: دکمه‌های منوی قدیمی (کیبورد ذخیره‌شده نزد کاربر) به متن جدید نگاشت شوند
if (isset($text) && is_string($text) && function_exists('botAliasLegacyMenuText')
    && !(isset($user['step']) && is_string($user['step']) && strpos($user['step'], 'edit_bottext_') === 0)) {
    $text = botAliasLegacyMenuText($text, $datatextbot);
}
// نسخه 2.2.7: دکمه «سرویس‌های من (N)»
if (isset($text) && is_string($text) && function_exists('botStripServiceCount')) {
    $text = botStripServiceCount($text, $datatextbot);
}
// نسخه 2.2.3: دکمه خرید زیر پیام اکانت تست — پیام تست (لینک) ویرایش نشود، منوی خرید در پیام جدید
# نسخه 2.5.0: راهنمای اتصال (اندروید / آیفون / ویندوز / مک)
if (isset($datain) && is_string($datain) && preg_match('/^guide_(menu|menu_e|android|ios|win|mac)$/', $datain, $__gm)) {
    if ($__gm[1] === 'menu') {
        list($__gt, $__gk) = botGuidePage('');
        sendmessage($from_id, $__gt, $__gk, 'HTML');
    } else {
        list($__gt, $__gk) = botGuidePage($__gm[1] === 'menu_e' ? '' : $__gm[1]);
        Editmessagetext($from_id, $message_id, $__gt, $__gk);
    }
    return;
}
// نسخه 2.6.48: کاربر «🔔 یادآوری به مدیریت» را زد (رسید بررسی‌نشده)
if (isset($datain) && is_string($datain) && preg_match('/^rcpt_remind_(\w+)$/', $datain, $__rr)) {
    $__rr_res = function_exists('botReceiptRemindAdmins') ? botReceiptRemindAdmins($__rr[1], $from_id) : 'done';
    $__rr_msg = [
        'ok' => '✅ یادآوری برای مدیریت ارسال شد.',
        'already' => 'یادآوری قبلاً ارسال شده است؛ لطفاً کمی صبر کنید.',
        'done' => 'این رسید قبلاً بررسی شده است.',
        'notyours' => '❌ این رسید متعلق به شما نیست.',
    ][$__rr_res] ?? 'انجام نشد.';
    if (!empty($callback_query_id)) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => $__rr_msg, 'show_alert' => true]);
    }
    if (!empty($message_id) && in_array($__rr_res, ['ok', 'already', 'done'], true)) {
        $__rr_kb = json_encode(['inline_keyboard' => [[['text' => '🎟 پشتیبانی', 'callback_data' => 'support']]]], JSON_UNESCAPED_UNICODE);
        $__rr_tx = $__rr_res === 'done'
            ? "✅ <b>رسید شما بررسی شده است</b>\n\nنتیجه در پیام جداگانه برایتان ارسال شده است."
            : "🔔 <b>یادآوری ارسال شد</b>\n\nرسید شما دوباره برای مدیریت فرستاده شد و به‌زودی بررسی می‌شود.";
        Editmessagetext($from_id, $message_id, $__rr_tx, $__rr_kb);
    }
    return;
}
if (isset($datain) && $datain === 'buy_fromtest') {
    $datain = '';
    $text = $datatextbot['text_sell'];
}
// نسخه 2.2.4: دکمه‌های زیر پیام تأیید پرداخت (پیام تأیید ویرایش نشود)
if (isset($datain) && $datain === 'goto_buy') {
    $datain = '';
    $text = $datatextbot['text_sell'];
} elseif (isset($datain) && ($datain === 'goto_services' || $datain === 'goto_services_c')) {
    $datain = '';
    $text = $datatextbot['text_Purchased_services'];
} elseif (isset($datain) && $datain === 'dep_min_go') {
    // نسخه 2.3.5: واریز حداقل مبلغ به کیف پول (همان مسیر عادی افزایش موجودی)
    $datain = '';
    if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_deposit_closed', $textbotlang['users']['Balance']['deposit_closed']), $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    $__min_dep = intval(getDepositLimits()['min']);
    update("user", "Processing_value", strval($__min_dep), "id", $from_id);
    update("user", "Processing_value_one", "0", "id", $from_id);
    update("user", "Processing_value_tow", "0", "id", $from_id);
    step('home', $from_id);
    if (function_exists('presentPaymentMethods')) {
        presentPaymentMethods($from_id, "💰 <b>افزایش موجودی</b>\n\nمبلغ: <b>" . number_format($__min_dep) . "</b> تومان\n\n" . ($textbotlang['users']['Balance']['selectPatment'] ?? '💵 روش پرداخت را انتخاب کنید:'), $message_id);
    } else {
        sendmessage($from_id, $textbotlang['users']['Balance']['selectPatment'], $step_payment, 'HTML');
        step('get_step_payment', $from_id);
    }
    return;
} elseif (isset($datain) && $datain === 'goto_usertest') {
    // نسخه 2.2.7: دکمه اکانت تست در «هنوز سرویسی ندارید»
    $datain = '';
    $text = $datatextbot['text_usertest'];
}

#----- ادمین در حال ویرایش متن / پاسخ به کاربر: منوی کاربر قورت ندهد -----
if (
    isset($from_id, $admin_ids, $user)
    && in_array(strval($from_id), array_map('strval', (array)$admin_ids), true)
    && isset($user['step']) && is_string($user['step'])
    && (
        strpos($user['step'], 'edit_bottext_') === 0
        || $user['step'] === 'getmessageAsAdmin'
    )
) {
    require_once __DIR__ . '/admin.php';
    return;
}




// نسخه 2.6.78: نصب خودکار crontab از مسیر وبهوک حذف شد (ریسک امنیتی/عملکردی).
// کرون cron/sendmessage.php باید دستی نصب شود (راهنما در README.md)؛
// وضعیتش از پنل ادمین → تنظیمات قابل مشاهده است (botCronHealthCheck).
#---------channel--------------#
if ($user['username'] == "none" || $user['username'] == null) {
    update("user", "username", $username, "id", $from_id);
}
#----------- نسخه 2.6.22: دکمه منوی اصلی وسط مرحله ورود مبلغ → مرحله لغو و همان دکمه اجرا شود -----------#
if (isset($user['step']) && in_array(strval($user['step']), ['getprice'], true) && isset($text) && is_string($text) && $text !== '' && empty($datain)) {
    $__nav = [];
    foreach ((array) ($datatextbot ?? []) as $__k => $__v) {
        if (is_string($__v) && $__v !== '' && strpos(strval($__k), 'text_') === 0) {
            $__nav[] = $__v;
        }
    }
    $__nav[] = $textbotlang['Admin']['commendadmin'] ?? '';
    $__nav[] = $textbotlang['Admin']['commendadminmanagment'] ?? '';
    $__nav[] = $textbotlang['Admin']['keyboardadmin']['bot_statistics'] ?? '';
    $__nav[] = $textbotlang['Admin']['keyboardadmin']['bot_health'] ?? '';
    $__nav[] = $textbotlang['users']['affiliates']['btn'] ?? '';
    $__nav[] = $textbotlang['users']['reseller_volume']['btn'] ?? '';
    $__nav[] = $textbotlang['users']['reseller_request']['btn'] ?? '';
    $__nav[] = $textbotlang['users']['backhome'] ?? '';
    $__nav[] = 'ادمین';
    $__t = trim($text);
    $__is_nav = in_array($__t, array_filter($__nav), true) || strpos($__t, '/') === 0;
    if (!$__is_nav && isset($datatextbot['text_account']) && $datatextbot['text_account'] !== '' && strpos($__t, $datatextbot['text_account']) === 0) {
        $__is_nav = true; // دکمه حساب کاربری با موجودی روی آن
    }
    if ($__is_nav) {
        step('home', $from_id);
        $user['step'] = 'home';
    }
}
#-----------User_Status------------#
// ادمین‌ها حتی اگر وضعیت block داشته باشند محدود نمی‌شوند
if ($user['User_Status'] == "block" && !in_array(strval($from_id), array_map('strval', (array)$admin_ids), true)) {
    $kb_block_support = json_encode([
        'inline_keyboard' => [
            [
                [
                    'text' => $textbotlang['users']['spam']['btn_support']
                        ?? ($textbotlang['users']['sendmessagesupport'] ?? '📨 ارسال پیام به پشتیبانی'),
                    'callback_data' => 'support_blocked',
                ],
            ],
        ],
    ]);
    // آیا این درخواست مربوط به پشتیبانی است؟
    $__block_is_support = (
        $datain == 'support'
        || $datain == 'support_blocked'
        || (isset($user['step']) && $user['step'] == 'gettextpm_blocked')
        || (isset($text) && is_string($text) && ($text === '/support' || $text === ($datatextbot['text_support'] ?? '')))
    );
    /*
     * ضد‌فشار / ضد‌اتک برای کاربر مسدود:
     * غیر از مسیر پشتیبانی، حداکثر هر ۶۰ ثانیه یک پاسخ داده می‌شود.
     * بقیه آپدیت‌ها بدون sendMessage و کار اضافه قطع می‌شوند.
     */
    if (!$__block_is_support) {
        $__now = time();
        $__last_block_reply = intval($user['last_message_time'] ?? 0);
        $__block_throttle = 60; // ثانیه
        if ($__last_block_reply > 0 && ($__now - $__last_block_reply) < $__block_throttle) {
            // فقط loading کال‌بک را ببند؛ هیچ پیام و کوئری اضافه‌ای نزن
            if (!empty($callback_query_id)) {
                telegram('answerCallbackQuery', [
                    'callback_query_id' => $callback_query_id,
                    'text' => '',
                    'show_alert' => false,
                ]);
            }
            return;
        }
        update("user", "last_message_time", $__now, "id", $from_id);
    }
    // ورود به پشتیبانی برای کاربر مسدود
    if (
        $datain == 'support'
        || $datain == 'support_blocked'
        || (isset($text) && is_string($text) && ($text === '/support' || $text === ($datatextbot['text_support'] ?? '')))
    ) {
        sendmessage(
            $from_id,
            (function_exists('getEditableBotText') ? getEditableBotText('msg_support_prompt', $textbotlang['users']['support']['sendmessageuser'] ?? 'پیام خود را برای پشتیبانی بنویسید و ارسال کنید.') : ($textbotlang['users']['support']['sendmessageuser'] ?? 'پیام خود را برای پشتیبانی بنویسید و ارسال کنید.')),
            null,
            'HTML'
        );
        step('gettextpm_blocked', $from_id);
        return;
    }
    // دریافت متن پشتیبانی در حالت مسدود
    if (isset($user['step']) && $user['step'] == 'gettextpm_blocked') {
        if ($datain == 'support_blocked' || $datain == 'support') {
            sendmessage(
                $from_id,
                (function_exists('getEditableBotText') ? getEditableBotText('msg_support_prompt', $textbotlang['users']['support']['sendmessageuser'] ?? 'پیام خود را برای پشتیبانی بنویسید و ارسال کنید.') : ($textbotlang['users']['support']['sendmessageuser'] ?? 'پیام خود را برای پشتیبانی بنویسید و ارسال کنید.')),
                null,
                'HTML'
            );
            return;
        }
        // دستورات منو نباید به‌عنوان پیام پشتیبانی بروند
        if ($datain == 'backuser' || (isset($text) && is_string($text) && function_exists('isSupportNavKeyboardText') && isSupportNavKeyboardText($text))) {
            step('home', $from_id);
            $user['step'] = 'home';
            // کاربر مسدود: فقط پیام مسدودی پایین نشان داده می‌شود
        } elseif ((empty($text) || !is_string($text) || trim($text) === '') && empty($photo)) {
            sendmessage(
                $from_id,
                (function_exists('getEditableBotText') ? getEditableBotText('msg_support_prompt', $textbotlang['users']['support']['sendmessageuser'] ?? 'پیام خود را برای پشتیبانی بنویسید و ارسال کنید.') : ($textbotlang['users']['support']['sendmessageuser'] ?? 'پیام خود را برای پشتیبانی بنویسید و ارسال کنید.')),
                null,
                'HTML'
            );
            return;
        } else {
        // ارسال به ادمین‌ها
        if (function_exists('ensureSupportPendingTable')) {
            ensureSupportPendingTable();
            global $pdo;
            try {
                $st = $pdo->prepare("INSERT INTO support_pending (id_user, username, message_text, created_at, status) VALUES (?,?,?,?, 'waiting')");
                $st->execute([$from_id, $username ?? '', isset($text) && is_string($text) ? $text : ($caption ?? ''), time()]);
            } catch (Exception $e) {
            }
        }
        $Response = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => $textbotlang['users']['support']['answermessage'] ?? 'پاسخ', 'callback_data' => 'Response_' . $from_id],
                ],
                [
                    ['text' => '👤 اطلاعات کاربر', 'callback_data' => 'userinfo_pay_' . $from_id],
                ],
            ],
        ]);
        $body = (isset($text) && is_string($text) && trim($text) !== '') ? $text : ($caption ?? '[رسانه]');
        $textsendadmin = sprintf(
            $textbotlang['users']['support']['GetMessageOfUser'] ?? "📥 پیام پشتیبانی\n\n🆔 %s\n👤 @%s\n%s\n\n%s",
            $from_id,
            $username ?? '-',
            botSupportUserStats($from_id),
            $body
        );
        $textsendadmin = "⛔ <b>پیام از کاربر مسدود</b>\n" . $textsendadmin;
        if (function_exists('notifyAdmins')) {
            if (!empty($photo) && !empty($photoid)) {
                notifyAdmins('sendphoto', [
                    'photo' => $photoid,
                    'reply_markup' => $Response,
                    'caption' => $textsendadmin,
                    'parse_mode' => 'HTML',
                ], $admin_ids);
            } else {
                notifyAdmins('sendmessage', [
                    'text' => $textsendadmin,
                    'reply_markup' => $Response,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ], $admin_ids);
            }
        } else {
            foreach ($admin_ids as $id_admin) {
                if (!empty($photo) && !empty($photoid)) {
                    telegram('sendphoto', [
                        'chat_id' => $id_admin,
                        'photo' => $photoid,
                        'caption' => $textsendadmin,
                        'reply_markup' => $Response,
                        'parse_mode' => 'HTML',
                    ]);
                } else {
                    sendmessage($id_admin, $textsendadmin, $Response, 'HTML');
                }
            }
        }
        sendmessage(
            $from_id,
            $textbotlang['users']['spam']['support_sent']
                ?? ($textbotlang['users']['support']['sendmessageadmin'] ?? '✅ پیام ارسال شد.'),
            $kb_block_support,
            'HTML'
        );
        step('home', $from_id);
        return;
        } // end else: real support message
    }
    // هر چیز دیگر برای کاربر مسدود: پیام مناسب (اسپم ≠ دستی)
    $reason = trim(strval($user['description_blocking'] ?? ''));
    $spam_reason = strval($textbotlang['users']['spamtext'] ?? 'ارسال بیش از حد پیام (اسپم)');
    $is_spam = ($reason !== '' && $reason === $spam_reason);
    if ($is_spam) {
        $textblock = $textbotlang['users']['spam']['spamedmessage']
            ?? "⛔ مسدود خودکار — اسپم
فقط می‌توانید به پشتیبانی پیام دهید.";
    } elseif ($reason !== '') {
        $textblock = sprintf(
            $textbotlang['users']['spam']['blocked_manual']
                ?? ($textbotlang['users']['spam']['blocked_only_support'] ?? "🔒 حساب شما مسدود است.
✍️ دلیل: %s"),
            $reason
        );
    } else {
        $textblock = $textbotlang['users']['spam']['blocked_generic']
            ?? "🔒 حساب شما مسدود است.
فقط امکان ارسال پیام به پشتیبانی وجود دارد.";
    }
    sendmessage($from_id, $textblock, $kb_block_support, 'HTML');
    return;
}
if (strpos($text, "/start ") !== false) {
    // لینک مشارکت فقط برای اولین ورود (کاربر جدید) — عضو قبلی زیر‌مجموعه نمی‌شود
    if (!empty($__user_existed_before)) {
        if (intval($user['affiliates'] ?? 0) != 0) {
            sendmessage($from_id, $textbotlang['users']['affiliates']['affiliateseduser'], $keyboard, 'HTML');
        } else {
            $msg_al = $textbotlang['users']['affiliates']['already_member']
                ?? "❌ شما از قبل عضو ربات هستید و امکان ثبت از طریق لینک دعوت وجود ندارد.";
            sendmessage($from_id, $msg_al, $keyboard, 'HTML');
        }
        return;
    }
    if (intval($user['affiliates'] ?? 0) != 0) {
        sendmessage($from_id, $textbotlang['users']['affiliates']['affiliateseduser'], $keyboard, 'HTML');
        return;
    }
    $__aff_row = select("affiliates", "*", null, null, "select");
    $affiliatesvalue = is_array($__aff_row) ? ($__aff_row['affiliatesstatus'] ?? 'offaffiliates') : 'offaffiliates';
    if ($affiliatesvalue == "offaffiliates") {
        sendmessage($from_id, $textbotlang['users']['affiliates']['offaffiliates'], $keyboard, 'HTML');
        return;
    }
    $token = trim(str_replace("/start ", "", $text));
    $affiliatesid = 0;
    $refRow = select("user", "id", "ref_code", $token, "select");
    if ($refRow !== false && isset($refRow['id'])) {
        $affiliatesid = intval($refRow['id']); // لینک مدرن ref_code
    } elseif ($token !== '' && ctype_digit(strval($token))) {
        $affiliatesid = intval($token); // لینک قدیمی عددی
    }
    // فقط شناسه معتبر > 0 (ctype_digit روی int کار نمی‌کند)
    if ($affiliatesid > 0) {
        if (!in_array($affiliatesid, $users_ids) && !in_array(strval($affiliatesid), array_map('strval', (array)$users_ids))) {
            sendmessage($from_id, $textbotlang['users']['affiliates']['affiliatesyou'], $keyboard, 'HTML');
            return;
        }
        if (intval($affiliatesid) === intval($from_id)) {
            sendmessage($from_id, $textbotlang['users']['affiliates']['invalidaffiliates'], $keyboard, 'HTML');
            return;
        }
        $inviterData = select("user", "affiliates", "id", $affiliatesid, "select");
        if ($inviterData && intval($inviterData['affiliates']) === intval($from_id)) {
            sendmessage(
                $from_id,
                $textbotlang['users']['affiliates']['invalidMutual'],
                null,
                'html'
            );
            return;
        }
        $marzbanDiscountaffiliates = select("affiliates", "*", null, null, "select");
        if ($marzbanDiscountaffiliates['Discount'] == "onDiscountaffiliates") {
            $marzbanDiscountaffiliates = select("affiliates", "*", null, null, "select");
            $Balance_user = select("user", "*", "id", $affiliatesid, "select");
            $Balance_add_user = atomicAdjustBalance($affiliatesid, intval($marzbanDiscountaffiliates['price_Discount']));
            $addbalancediscount = number_format($marzbanDiscountaffiliates['price_Discount'], 0);
            sendmessage($affiliatesid, sprintf($textbotlang['users']['affiliates']['giftuser'], $addbalancediscount, $from_id), null, 'html');
        }
        sendmessage($from_id, $datatextbot['text_start'], $keyboard, 'html');
        // نسخه 2.5.4: خوش‌آمد برای کاربر جدیدی که با لینک دعوت آمده
        if (function_exists('botSendWelcome')) {
            botSendWelcome($from_id);
        }
        $useraffiliates = select("user", "*", "id", $affiliatesid, "select");
        $addcountaffiliates = intval($useraffiliates['affiliatescount']) + 1;
        update("user", "affiliates", $affiliatesid, "id", $from_id);
        update("user", "affiliatescount", $addcountaffiliates, "id", $affiliatesid);
    }
}
$timebot = time();
$__last_msg_ts = intval($user['last_message_time'] ?? 0);
$__gap = ($__last_msg_ts > 0) ? ($timebot - $__last_msg_ts) : 999;
// همیشه زمان آخرین پیام به‌روز شود
update("user", "last_message_time", $timebot, "id", $from_id);
/*
 * ضداسپم صحیح:
 * فقط کلیک/پیام پشت‌سرهم سریع اسپم است.
 * اگر فاصله از پیام قبلی >= 3 ثانیه باشد → استفاده عادی → شمارنده ریست.
 * اگر فاصله < 3 ثانیه باشد → شمارنده +1؛ با رسیدن به 25 بلاک (اسپم واقعی).
 * استفاده عادی خرید/منو دیگر با جمع‌شدن شمارنده در چند دقیقه بلاک نمی‌شود.
 */
$__spam_gap_reset = 3;
$__spam_limit = 25;
$__is_admin = in_array(strval($from_id), array_map('strval', (array)($admin_ids ?? [])), true);
if (!$__is_admin) {
    if ($__gap >= $__spam_gap_reset) {
        update("user", "message_count", "1", "id", $from_id);
    } else {
        $addmessage = intval($user['message_count'] ?? 0) + 1;
        update("user", "message_count", $addmessage, "id", $from_id);
        if ($addmessage >= $__spam_limit) {
            $User_Status = "block";
            update("user", "User_Status", $User_Status, "id", $from_id);
            update("user", "description_blocking", $textbotlang['users']['spamtext'], "id", $from_id);
            update("user", "message_count", "0", "id", $from_id);
            $kb_spam = json_encode([
                'inline_keyboard' => [
                    [
                        [
                            'text' => $textbotlang['users']['spam']['btn_support']
                                ?? ($textbotlang['users']['sendmessagesupport'] ?? '📨 ارسال پیام به پشتیبانی'),
                            'callback_data' => 'support_blocked',
                        ],
                    ],
                ],
            ]);
            sendmessage(
                $from_id,
                $textbotlang['users']['spam']['spamedmessage']
                    ?? "⛔ به دلیل اسپم مسدود شدید. فقط می‌توانید به پشتیبانی پیام دهید.",
                $kb_spam,
                'HTML'
            );
            if (function_exists('notifyUserBlocked')) {
                notifyUserBlocked(
                    $from_id,
                    $username ?? ($user['username'] ?? '-'),
                    $textbotlang['users']['spamtext'] ?? 'ارسال بیش از حد پیام (اسپم)',
                    'auto_spam',
                    null
                );
            } elseif (function_exists('sendChannelReport') && isset($textbotlang['Admin']['Report']['spam_block'])) {
                $spam_txt = sprintf(
                    $textbotlang['Admin']['Report']['spam_block'],
                    $from_id,
                    $username ?? ($user['username'] ?? '-'),
                    $textbotlang['users']['spamtext'] ?? 'spam'
                );
                sendChannelReport('rpt_spam_block', $spam_txt);
            }
            return;
        }
    }
}
// نسخه 2.4.4: هشدار اجرا نشدن کرون (حداکثر هر ۳۰ دقیقه)
if (function_exists('botWatchdogTick')) {
    try {
        botWatchdogTick();
    } catch (Throwable $e) {
    }
}
// نسخه 2.6.24: یادآوری کرون تنظیم‌نشده به ادمین‌ها (حداکثر هر ۶ ساعت)
if (function_exists('botCronReminderTick')) {
    try {
        botCronReminderTick($admin_ids ?? []);
    } catch (Throwable $e) {
    }
}
#-----------Channel------------#
$force_channel_on = !isset($setting['force_channel']) || $setting['force_channel'] == '1' || $setting['force_channel'] === 1;
$chanelcheck = ($force_channel_on && !empty($channels['link'])) ? channel($channels['link']) : [];
if ($datain == "confirmchannel") {
    if (count($chanelcheck) != 0 && !in_array($from_id, $admin_ids)) {
        telegram(
            'answerCallbackQuery',
            array(
                'callback_query_id' => $callback_query_id,
                'text' => $textbotlang['users']['channel']['notconfirmed'],
                'show_alert' => true,
                'cache_time' => 5,
            )
        );
    } else {
        deletemessage($from_id, $message_id);
        sendmessage($from_id, $textbotlang['users']['channel']['confirmed'], $keyboard, 'html');
    }
    return;
}
if (count($chanelcheck) != 0 && !in_array($from_id, $admin_ids)) {
    $link_channel = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['channel']['text_join'], 'url' => "https://t.me/" . $chanelcheck[0]],
            ],
            [
                ['text' => $textbotlang['users']['channel']['confirmjoin'], 'callback_data' => "confirmchannel"],
            ],
        ]
    ]);
    sendmessage($from_id, $datatextbot['text_channel'], $link_channel, 'html');
    return;
}
#-----------roll------------#
if ($setting['roll_Status'] == "1" && $user['roll_Status'] == 0 && $text != $textbotlang['users']['rulesaccept'] && !in_array($from_id, $admin_ids)) {
    sendmessage($from_id, $datatextbot['text_roll'], $confrimrolls, 'html');
    return;
}
if ($text == $textbotlang['users']['rulesaccept']) {
    sendmessage($from_id, $textbotlang['users']['Rules'], $keyboard, 'html');
    $confrim = true;
    update("user", "roll_Status", $confrim, "id", $from_id);
}

#-----------Bot_Status------------#
if ($setting['Bot_Status'] == "0" && !in_array($from_id, $admin_ids)) {
    sendmessage($from_id, (function_exists('getEditableBotText') ? getEditableBotText('text_bot_off', $datatextbot['text_bot_off'] ?? ($textbotlang['users']['updatingbot'] ?? '❌ ربات غیرفعال است.')) : ($datatextbot['text_bot_off'] ?? '')), null, 'html');
    return;
}
#-----------clear_data (unpaid TTL)------------#
if (function_exists('cleanupExpiredUnpaidInvoices') && intval($from_id) != 0) {
    cleanupExpiredUnpaidInvoices($from_id);
}
#-----------cancel receipt wait on menu navigation only------------#
// منتظر عکس رسید: فقط دکمه‌های منو / بازگشت انتظار را کنسل می‌کنند
// متن آزاد → step را نگه می‌داریم تا کاربر بتواند بعداً عکس بفرستد
if (isset($user['step']) && in_array(strval($user['step']), ['cart_to_cart_user', 'crypto_receipt_user', 'sheba_receipt_user'], true)) {
    $__has_photo = !empty($photo);
    $__has_doc_img = false;
    if (!$__has_photo && !empty($update['message']['document'])) {
        $__mime = strval($update['message']['document']['mime_type'] ?? '');
        if (strpos($__mime, 'image/') === 0) {
            $__has_photo = true; // در handler پایین به‌عنوان رسید قبول می‌شود
            $__has_doc_img = true;
        }
    }
    $__has_text = isset($text) && is_string($text) && trim($text) !== '';
    $__has_cb = isset($datain) && is_string($datain) && $datain !== '';
    if (!$__has_photo && ($__has_text || $__has_cb)) {
        $__is_menu = false;
        if ($__has_cb && in_array($datain, ['backuser', 'mainmenu'], true)) {
            $__is_menu = true;
        }
        if ($__has_text) {
            if (function_exists('isSupportNavKeyboardText') && isSupportNavKeyboardText($text)) {
                $__is_menu = true;
            } else {
                // دکمه‌های کپی مبلغ/کارت در صفحه پرداخت — انتظار را کنسل نکن
                $__copy_btns = false;
                if (function_exists('mb_strpos')) {
                    $__copy_btns = (mb_strpos($text, 'کپی') !== false);
                } else {
                    $__copy_btns = (strpos($text, 'کپی') !== false);
                }
                if ($__copy_btns) {
                    $__is_menu = false;
                }
            }
        }
        if ($__is_menu) {
            step('home', $from_id);
            $user['step'] = 'home';
        }
        // متن آزاد: step دست نخورده می‌ماند
    }
}
#-----------/start------------#
if ($text == "/start") {
    if (function_exists('ensureBotCommands')) {
        ensureBotCommands(false);
    }
    update("user", "Processing_value", "0", "id", $from_id);
    update("user", "Processing_value_one", "0", "id", $from_id);
    update("user", "Processing_value_tow", "0", "id", $from_id);
    sendmessage($from_id, $datatextbot['text_start'], $keyboard, 'html');
    // نسخه 2.5.0: خوش‌آمد سه‌قدمی برای کاربر جدید
    if (empty($__user_existed_before) && !in_array($from_id, (array)$admin_ids)) {
        $__wk = [];
        $__ut_on = !(isset($setting['status_usertest']) && strval($setting['status_usertest']) === '0');
        if ($__ut_on) {
            $__wk[] = [['text' => '🔑 دریافت اکانت تست رایگان', 'callback_data' => 'goto_usertest']];
        }
        $__wk[] = [['text' => '🛒 خرید اشتراک', 'callback_data' => 'buy_fromtest']];
        $__wk[] = [['text' => '📖 راهنمای اتصال', 'callback_data' => 'guide_menu']];
        sendmessage($from_id, "👋 <b>خوش آمدید!</b>\n━━━━━━━━━━\n\nشروع در ۳ قدم:\n\n" . ($__ut_on ? "1️⃣ یک <b>اکانت تست رایگان</b> بگیرید و کیفیت را امتحان کنید\n" : "1️⃣ پلن‌ها را از «خرید اشتراک» ببینید\n") . "2️⃣ <b>پلن مناسب</b> خود را انتخاب و خرید کنید\n3️⃣ با <b>راهنمای اتصال</b> در کمتر از یک دقیقه وصل شوید ✅", json_encode(['inline_keyboard' => $__wk], JSON_UNESCAPED_UNICODE), 'HTML');
    }
    // نسخه 2.6.45: کاربر قدیمی بدون سرویس → یک بار پیشنهاد اکانت تست (کاربر جدید همان خوش‌آمد را می‌بیند)
    if (!in_array($from_id, (array)$admin_ids) && function_exists('botMaybeOfferTest')) {
        botMaybeOfferTest($from_id, empty($__user_existed_before));
    }
    step('home', $from_id);
    return;
}
#-----------/new (buy service)------------#
if ($text == "/new") {
    $__st_buy_new = select("setting", "*", null, null, "select");
    $__buy_flag_new = '1';
    if (is_array($__st_buy_new) && array_key_exists('status_buy', $__st_buy_new) && $__st_buy_new['status_buy'] !== null && $__st_buy_new['status_buy'] !== '') {
        $__buy_flag_new = strval($__st_buy_new['status_buy']);
    } elseif (isset($setting['status_buy']) && $setting['status_buy'] !== null && $setting['status_buy'] !== '') {
        $__buy_flag_new = strval($setting['status_buy']);
    }
    if ($__buy_flag_new === '0') {
        sendmessage($from_id, getEditableBotText('msg_buy_disabled', $textbotlang['users']['sell']['buy_disabled']), $keyboard, 'HTML');
        return;
    }
    $locationproduct = select("marzban_panel", "*", "status", "activepanel", "count");
    if ($locationproduct == 0) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['nullpanel'], null, 'HTML');
        return;
    }
    if ($setting['get_number'] == "1" && $user['step'] != "get_number" && $user['number'] == "none") {
        sendmessage($from_id, (function_exists('getEditableBotText') ? getEditableBotText('msg_phone_verify', $textbotlang['users']['number']['Confirming']) : $textbotlang['users']['number']['Confirming']), $request_contact, 'HTML');
        step('get_number', $from_id);
        return;
    }
    if ($user['number'] == "none" && $setting['get_number'] == "1")
        return;
    #-----------------------#
    if ($locationproduct == 1) {
        $panel = select("marzban_panel", "*", "status", "activepanel", "select");
        update("user", "Processing_value", $panel['name_panel'], "id", $from_id, "select");
        if ($setting['statuscategory'] == "0") {
            $nullproduct = select("product", "*", null, null, "count");
            if ($nullproduct == 0) {
                sendmessage($from_id, $textbotlang['Admin']['Product']['nullpProduct'], null, 'HTML');
                return;
            }
            $textproduct = (sprintf($textbotlang['users']['buy']['selectService'], $panel['name_panel']) . (function_exists('botProductLegend') ? botProductLegend() : '') . (function_exists('botLoyaltyBuyLine') ? botLoyaltyBuyLine($from_id) : ''));
            $kbprod = KeyboardProduct($panel['name_panel'], "backuser", $panel['MethodUsername'], null, $from_id);
            if ($datain == "buy" && !empty($message_id)) {
                Editmessagetext($from_id, $message_id, $textproduct, $kbprod);
            } else {
                sendmessage($from_id, $textproduct, $kbprod, 'HTML');
            }
        } else {
            $emptycategory = select("category", "*", null, null, "count");
            if ($emptycategory == 0) {
                sendmessage($from_id, $textbotlang['users']['category']['NotFound'], null, 'HTML');
                return;
            }
            sendmessage($from_id, $textbotlang['users']['category']['selectCategory'], KeyboardCategorybuy("backuser", $panel['name_panel']), 'HTML');
        }
    } else {
        sendmessage($from_id, $textbotlang['users']['Service']['Location'], $list_marzban_panel_user, 'HTML');
    }
    return;
}
#-----------/status (my packages)------------#
if ($text == "/status") {
    $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :id_user AND (status = 'active' OR status = 'end_of_time'  OR status = 'end_of_volume' OR status = 'sendedwarn')");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $invoices = $stmt->rowCount();
    if ($invoices == 0) {
        $empty_kb = function_exists('emptyServicesKeyboard') ? emptyServicesKeyboard() : null;
        $msg_empty = $textbotlang['users']['sell']['service_not_available'];
        if ($datain == "backorder" && !empty($message_id)) {
            Editmessagetext($from_id, $message_id, $msg_empty, $empty_kb);
        } else {
            sendmessage($from_id, $msg_empty, $empty_kb, 'HTML');
        }
        return;
    }
    update("user", "pagenumber", "1", "id", $from_id);
    $page = 1;
    $items_per_page = 10;
    $start_index = ($page - 1) * $items_per_page;
    $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :id_user AND (status = 'active' OR status = 'end_of_time'  OR status = 'end_of_volume' OR status = 'sendedwarn') ORDER BY (CASE WHEN status IN ('end_of_time','end_of_volume') THEN 1 ELSE 0 END), (CASE WHEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) > 0 AND CAST(Service_time AS UNSIGNED) > 0 THEN 0 ELSE 1 END), (CASE WHEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) > 0 AND CAST(Service_time AS UNSIGNED) > 0 THEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) + CAST(Service_time AS UNSIGNED) * (CASE WHEN name_product = 'usertest' THEN 3600 ELSE 86400 END) ELSE 0 END), time_sell DESC LIMIT $start_index, $items_per_page");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $keyboardlists = [
        'inline_keyboard' => [],
    ];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $keyboardlists['inline_keyboard'][] = [
            [
                'text' => serviceListButtonLabel($row),
                'callback_data' => "product_" . $row['username']
            ],
        ];
        if (function_exists('serviceListEmojiFromInvoice') && serviceListEmojiFromInvoice($row) === '🔴') {
            $__has_ended = true;
        }
    }
    if ($setting['NotUser'] == "onnotuser") {
        $keyboardlists['inline_keyboard'][] = [
            [
                'text' => $textbotlang['Admin']['Status']['notusenameinbot'],
                'callback_data' => "notusernameget"
            ],
        ];
    }
    $total_items = select("invoice", "*", "id_user", $from_id, "count");
    $total_pages = ceil($total_items / $items_per_page);
    $__pg_row = [];
    if ($page > 1) {
        $__pg_row[] = ['text' => $textbotlang['users']['page']['previous'], 'callback_data' => 'previous_page'];
    }
    if ($page < $total_pages) {
        $__pg_row[] = ['text' => $textbotlang['users']['page']['next'], 'callback_data' => 'next_page'];
    }
    if (!empty($__pg_row)) {
        $keyboardlists['inline_keyboard'][] = $__pg_row;
    }
    $keyboardlists['inline_keyboard'][] = [
        ['text' => $textbotlang['users']['backhome'], 'callback_data' => "backuser"],
    ];
    $keyboardlistss = json_encode($keyboardlists);
    sendmessage($from_id, $textbotlang['users']['sell']['service_sell'] . (!empty($__has_ended) ? ($textbotlang['users']['sell']['service_sell_endwarn'] ?? '') : ''), $keyboardlistss, 'HTML');
    step('userservices', $from_id);
    return;
}
#-----------/renew (renew service)------------#
if ($text == "/renew") {
    if (function_exists('isExtendEnabled') && !isExtendEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_extend_disabled', $textbotlang['users']['extend']['disabled']), $keyboard, 'HTML');
        return;
    }
    $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :id_user AND (status = 'active' OR status = 'end_of_time'  OR status = 'end_of_volume' OR status = 'sendedwarn')");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $invoices = $stmt->rowCount();
    if ($invoices == 0) {
        $empty_json = function_exists('emptyServicesKeyboard') ? emptyServicesKeyboard() : null;
        sendmessage($from_id, $textbotlang['users']['sell']['service_not_available'], $empty_json, 'HTML');
        return;
    }
    $keyboardlists = [
        'inline_keyboard' => [],
    ];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $keyboardlists['inline_keyboard'][] = [
            [
                'text' => serviceListButtonLabel($row),
                'callback_data' => "extend_" . $row['username']
            ],
        ];
    }
    $keyboardlists['inline_keyboard'][] = [
        ['text' => $textbotlang['users']['backhome'], 'callback_data' => "backuser"],
    ];
    $keyboardlistss = json_encode($keyboardlists);
    sendmessage($from_id, ($textbotlang['users']['extend']['selectservice'] . (function_exists('botProductLegend') ? botProductLegend() : '') . (function_exists('botLoyaltyBuyLine') ? botLoyaltyBuyLine($from_id) : '')), $keyboardlistss, 'HTML');
    return;
}
#-----------back------------#
if ($text == $textbotlang['users']['backhome'] || $datain == "backuser") {
    if ($datain == "backuser")
        deletemessage($from_id, $message_id);
    sendmessage($from_id, $textbotlang['users']['back'], $keyboard, 'html');
    step('home', $from_id);
    update("user", "Processing_value", "0", "id", $from_id);
    update("user", "Processing_value_one", "0", "id", $from_id);
    update("user", "Processing_value_tow", "0", "id", $from_id);
    return;
}
#-----------get_number (احراز هویت موبایل)------------#
if (isset($user['step']) && $user['step'] == 'get_number') {
    if (empty($user_phone) || $user_phone === 0 || $user_phone === '0') {
        if (isset($text) && is_string($text) && (strpos($text, 'بازگشت') !== false)) {
            step('home', $from_id);
            sendmessage($from_id, $textbotlang['users']['back'] ?? 'به منوی اصلی بازگشتید.', $keyboard, 'HTML');
            return;
        }
        sendmessage($from_id, $textbotlang['users']['number']['false'], $request_contact, 'HTML');
        return;
    }
    if (!empty($contact_id) && intval($contact_id) !== intval($from_id)) {
        sendmessage($from_id, $textbotlang['users']['number']['Warning'], $request_contact, 'HTML');
        return;
    }
    $phone_norm = preg_replace('/[^0-9]/', '', strval($user_phone));
    if (strpos($phone_norm, '09') === 0 && strlen($phone_norm) === 11) {
        $phone_norm = '98' . substr($phone_norm, 1);
    }
    if (strpos($phone_norm, '9') === 0 && strlen($phone_norm) === 10) {
        $phone_norm = '98' . $phone_norm;
    }
    if (isset($setting['iran_number']) && strval($setting['iran_number']) === '1') {
        if (!preg_match('/^989[0-9]{9}$/', $phone_norm)) {
            sendmessage($from_id, $textbotlang['users']['number']['erroriran'], $request_contact, 'HTML');
            return;
        }
    }
    update("user", "number", $phone_norm, "id", $from_id);
    step('home', $from_id);
    $user['number'] = $phone_norm;
    $user['step'] = 'home';
    sendmessage($from_id, $textbotlang['users']['number']['active'], $keyboard, 'HTML');
    return;
}

#-----------Purchased services------------#
if ($text == $datatextbot['text_Purchased_services'] || $datain == "backorder" || $text == "/services") {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = :id_user AND (status = 'active' OR status = 'end_of_time' OR status = 'end_of_volume' OR status = 'sendedwarn')");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $invoices = intval($stmt->fetchColumn());
    if ($invoices <= 0) {
        $empty_json = function_exists('emptyServicesKeyboard') ? emptyServicesKeyboard() : null;
        $msg_empty = $textbotlang['users']['sell']['service_not_available'];
        if ($datain == "backorder" && !empty($message_id)) {
            Editmessagetext($from_id, $message_id, $msg_empty, $empty_json);
        } else {
            sendmessage($from_id, $msg_empty, $empty_json, 'HTML');
        }
        return;
    }
    update("user", "pagenumber", "1", "id", $from_id);
    $page = 1;
    $items_per_page = 10;
    $start_index = ($page - 1) * $items_per_page;
    $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :id_user AND (status = 'active' OR status = 'end_of_time' OR status = 'end_of_volume' OR status = 'sendedwarn') ORDER BY (CASE WHEN status IN ('end_of_time','end_of_volume') THEN 1 ELSE 0 END), (CASE WHEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) > 0 AND CAST(Service_time AS UNSIGNED) > 0 THEN 0 ELSE 1 END), (CASE WHEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) > 0 AND CAST(Service_time AS UNSIGNED) > 0 THEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) + CAST(Service_time AS UNSIGNED) * (CASE WHEN name_product = 'usertest' THEN 3600 ELSE 86400 END) ELSE 0 END), time_sell DESC LIMIT $start_index, $items_per_page");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $keyboardlists = [
        'inline_keyboard' => [],
    ];
    $service_count = 0;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if (empty($row['username'])) {
            continue;
        }
        $service_count++;
        $keyboardlists['inline_keyboard'][] = [
            [
                'text' => serviceListButtonLabel($row),
                'callback_data' => "product_" . $row['username']
            ],
        ];
        if (function_exists('serviceListEmojiFromInvoice') && serviceListEmojiFromInvoice($row) === '🔴') {
            $__has_ended = true;
        }
    }
    // اگر به هر دلیل لیست خالی بود
    if ($service_count === 0) {
        $msg_empty = $textbotlang['users']['sell']['service_not_available'];
        $empty_json = function_exists('emptyServicesKeyboard') ? emptyServicesKeyboard() : null;
        if ($datain == "backorder" && !empty($message_id)) {
            Editmessagetext($from_id, $message_id, $msg_empty, $empty_json);
        } else {
            sendmessage($from_id, $msg_empty, $empty_json, 'HTML');
        }
        return;
    }
    if (!isset($setting['status_search_service']) || $setting['status_search_service'] == '1' || $setting['status_search_service'] === 1) {
        $keyboardlists['inline_keyboard'][] = [
            ['text' => '🔎 جستجوی سرویس', 'callback_data' => 'search_myservice']
        ];
    }
    if (($setting['NotUser'] ?? '') == "1") {
        $keyboardlists['inline_keyboard'][] = [
            ['text' => $textbotlang['Admin']['Status']['notusenameinbot'], 'callback_data' => 'usernotlist']
        ];
    }
    // صفحه‌بندی فقط وقتی بیش از یک صفحه سرویس هست
    if ($invoices > $items_per_page) {
        $keyboardlists['inline_keyboard'][] = [
            ['text' => $textbotlang['users']['page']['previous'], 'callback_data' => 'previous_page'],
            ['text' => $textbotlang['users']['page']['next'], 'callback_data' => 'next_page'],
        ];
    }
    // نسخه 2.6.80: شماره صفحه («صفحه N از M») زیر عنوان لیست
    $keyboard_json = json_encode($keyboardlists);
    if ($datain == "backorder") {
        Editmessagetext($from_id, $message_id, $textbotlang['users']['sell']['service_sell'] . (!empty($__has_ended) ? ($textbotlang['users']['sell']['service_sell_endwarn'] ?? '') : ''), $keyboard_json);
    } else {
        sendmessage($from_id, $textbotlang['users']['sell']['service_sell'] . (!empty($__has_ended) ? ($textbotlang['users']['sell']['service_sell_endwarn'] ?? '') : ''), $keyboard_json, 'html');
    }
}
if ($datain == 'next_page') {
    $numpage = (function_exists('botCountListedServices') ? botCountListedServices($from_id) : select("invoice", "id_user", "id_user", $from_id, "count"));
    $page = $user['pagenumber'];
    $items_per_page = 10;
    $sum = $user['pagenumber'] * $items_per_page;
    if ($sum > $numpage) {
        $next_page = 1;
    } else {
        $next_page = $page + 1;
    }
    $start_index = ($next_page - 1) * $items_per_page;
    $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :id_user AND (status = 'active' OR status = 'end_of_time'  OR status = 'end_of_volume' OR status = 'sendedwarn') ORDER BY (CASE WHEN status IN ('end_of_time','end_of_volume') THEN 1 ELSE 0 END), (CASE WHEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) > 0 AND CAST(Service_time AS UNSIGNED) > 0 THEN 0 ELSE 1 END), (CASE WHEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) > 0 AND CAST(Service_time AS UNSIGNED) > 0 THEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) + CAST(Service_time AS UNSIGNED) * (CASE WHEN name_product = 'usertest' THEN 3600 ELSE 86400 END) ELSE 0 END), time_sell DESC LIMIT $start_index, $items_per_page");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $keyboardlists = [
        'inline_keyboard' => [],
    ];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $keyboardlists['inline_keyboard'][] = [
            [
                'text' => serviceListButtonLabel($row),
                'callback_data' => "product_" . $row['username']
            ],
        ];
        if (function_exists('serviceListEmojiFromInvoice') && serviceListEmojiFromInvoice($row) === '🔴') {
            $__has_ended = true;
        }
    }
    $pagination_buttons = [
        [
            'text' => $textbotlang['users']['page']['previous'],
            'callback_data' => 'previous_page'
        ],
        [
            'text' => $textbotlang['users']['page']['next'],
            'callback_data' => 'next_page'
        ]
    ];
    $usernotlist = [
        [
            'text' => $textbotlang['Admin']['Status']['notusenameinbot'],
            'callback_data' => 'usernotlist'
        ]
    ];
    if (!isset($setting['status_search_service']) || $setting['status_search_service'] == '1' || $setting['status_search_service'] === 1) {
        $keyboardlists['inline_keyboard'][] = [
            ['text' => '🔎 جستجوی سرویس', 'callback_data' => 'search_myservice']
        ];
    }
    if ($setting['NotUser'] == "1") {
        $keyboardlists['inline_keyboard'][] = $usernotlist;
    }
    $keyboardlists['inline_keyboard'][] = $pagination_buttons;
    // نسخه 2.6.80: شماره صفحه («صفحه N از M») زیر عنوان لیست
    $keyboard_json = json_encode($keyboardlists);
    update("user", "pagenumber", $next_page, "id", $from_id);
    Editmessagetext($from_id, $message_id, $text_callback, $keyboard_json);
} elseif ($datain == 'previous_page') {
    $page = $user['pagenumber'];
    $items_per_page = 10;
    if ($user['pagenumber'] <= 1) {
        $next_page = 1;
    } else {
        $next_page = $page - 1;
    }
    $start_index = ($next_page - 1) * $items_per_page;
    $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :id_user AND (status = 'active' OR status = 'end_of_time'  OR status = 'end_of_volume' OR status = 'sendedwarn') ORDER BY (CASE WHEN status IN ('end_of_time','end_of_volume') THEN 1 ELSE 0 END), (CASE WHEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) > 0 AND CAST(Service_time AS UNSIGNED) > 0 THEN 0 ELSE 1 END), (CASE WHEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) > 0 AND CAST(Service_time AS UNSIGNED) > 0 THEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) + CAST(Service_time AS UNSIGNED) * (CASE WHEN name_product = 'usertest' THEN 3600 ELSE 86400 END) ELSE 0 END), time_sell DESC LIMIT $start_index, $items_per_page");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $keyboardlists = [
        'inline_keyboard' => [],
    ];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $keyboardlists['inline_keyboard'][] = [
            [
                'text' => serviceListButtonLabel($row),
                'callback_data' => "product_" . $row['username']
            ],
        ];
        if (function_exists('serviceListEmojiFromInvoice') && serviceListEmojiFromInvoice($row) === '🔴') {
            $__has_ended = true;
        }
    }
    $pagination_buttons = [
        [
            'text' => $textbotlang['users']['page']['previous'],
            'callback_data' => 'previous_page'
        ],
        [
            'text' => $textbotlang['users']['page']['next'],
            'callback_data' => 'next_page'
        ]
    ];
    $usernotlist = [
        [
            'text' => $textbotlang['Admin']['Status']['notusenameinbot'],
            'callback_data' => 'usernotlist'
        ]
    ];
    if (!isset($setting['status_search_service']) || $setting['status_search_service'] == '1' || $setting['status_search_service'] === 1) {
        $keyboardlists['inline_keyboard'][] = [
            ['text' => '🔎 جستجوی سرویس', 'callback_data' => 'search_myservice']
        ];
    }
    if ($setting['NotUser'] == "1") {
        $keyboardlists['inline_keyboard'][] = $usernotlist;
    }
    $keyboardlists['inline_keyboard'][] = $pagination_buttons;
    // نسخه 2.6.80: شماره صفحه («صفحه N از M») زیر عنوان لیست
    $keyboard_json = json_encode($keyboardlists);
    update("user", "pagenumber", $next_page, "id", $from_id);
    Editmessagetext($from_id, $message_id, $text_callback, $keyboard_json);
}
if ($datain == "usernotlist") {
    sendmessage($from_id, $textbotlang['users']['status']['SendUsername'], $backuser, 'html');
    step('getusernameinfo', $from_id);
}

#----------- Search My Service ------------#
if ($datain == "search_myservice") {
    if (isset($setting['status_search_service']) && ($setting['status_search_service'] == '0' || $setting['status_search_service'] === 0)) {
        sendmessage($from_id, $textbotlang['users']['search']['disabled'], $keyboard, 'HTML');
        return;
    }

    sendmessage($from_id, $textbotlang['users']['search']['prompt'], $backuser, 'HTML');
    step('search_myservice', $from_id);
}

// تغییر رمز پنل ریسلر — دریافت رمز دستی
if (isset($user['step']) && $user['step'] == 'rv_wait_newpass' && isset($text) && is_string($text) && $text !== '' && empty($datain)) {
    if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) {
        step('home', $from_id);
        return;
    }
    if (!function_exists('isUserPanelAdmin') || !isUserPanelAdmin($from_id)) {
        step('home', $from_id);
        return;
    }
    if (is_file(__DIR__ . '/reseller_volume.php')) require_once __DIR__ . '/reseller_volume.php';
    // ناوبری منو
    if ($text === ($textbotlang['users']['backhome'] ?? '🏠 بازگشت به منوی اصلی') || strpos($text, 'منوی اصلی') !== false) {
        step('home', $from_id);
        sendmessage($from_id, $textbotlang['users']['back'] ?? 'منوی اصلی', $keyboard, 'HTML');
        return;
    }
    $raw = strval($user['Processing_value'] ?? '');
    $parts = explode('|', $raw, 3);
    $pa = $parts[1] ?? '';
    $list = function_exists('getUserPanelAdminUsernames') ? getUserPanelAdminUsernames($from_id) : [];
    if ($pa === '' || !in_array($pa, $list, true)) {
        step('home', $from_id);
        sendmessage($from_id, '❌ نشست منقضی شده؛ دوباره از منوی پنل اقدام کنید.', $keyboard, 'HTML');
        return;
    }
    $pass = trim($text);
    $v = function_exists('validateResellerPanelPassword') ? validateResellerPanelPassword($pass) : ['ok' => strlen($pass) >= 8];
    if (empty($v['ok'])) {
        sendmessage($from_id, $v['message'] ?? 'رمز نامعتبر است.', null, 'HTML');
        return;
    }
    $i = intval($parts[0] ?? 0);
    update("user", "Processing_value", $i . '|' . $pa . '|' . $pass, "id", $from_id);
    step('rv_confirm_pass', $from_id);
    $msg = "👤 پنل: <code>" . htmlspecialchars($pa, ENT_QUOTES, 'UTF-8') . "</code>\n\n"
        . "رمز واردشده ثبت شد. برای اعمال تأیید کنید.";
    $kb = json_encode([
        'inline_keyboard' => [
            [['text' => '✅ تأیید و اعمال رمز', 'callback_data' => 'rv_pass_do']],
            [['text' => '❌ انصراف', 'callback_data' => 'rv_open_menu']],
        ],
    ], JSON_UNESCAPED_UNICODE);
    sendmessage($from_id, $msg, $kb, 'HTML');
    return;
}


if ($user['step'] == "search_myservice") {
    if ($text == $textbotlang['users']['backhome'] || $text == "/start") {
        step('home', $from_id);
        sendmessage($from_id, $textbotlang['users']['back'], $keyboard, 'HTML');
        return;
    }
    $username = trim($text);
    $username = ltrim($username, '@');
    $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :id_user AND username = :username AND (status = 'active' OR status = 'end_of_time' OR status = 'end_of_volume' OR status = 'sendedwarn') LIMIT 1");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->bindParam(':username', $username);
    $stmt->execute();
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$invoice) {
        $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :id_user AND username LIKE :username AND (status = 'active' OR status = 'end_of_time' OR status = 'end_of_volume' OR status = 'sendedwarn') ORDER BY (CASE WHEN status IN ('end_of_time','end_of_volume') THEN 1 ELSE 0 END), (CASE WHEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) > 0 AND CAST(Service_time AS UNSIGNED) > 0 THEN 0 ELSE 1 END), (CASE WHEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) > 0 AND CAST(Service_time AS UNSIGNED) > 0 THEN (CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END) + CAST(Service_time AS UNSIGNED) * (CASE WHEN name_product = 'usertest' THEN 3600 ELSE 86400 END) ELSE 0 END), time_sell DESC LIMIT 10");
        $like = '%' . $username . '%';
        $stmt->bindParam(':id_user', $from_id);
        $stmt->bindParam(':username', $like);
        $stmt->execute();
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($results) == 0) {
            sendmessage($from_id, $textbotlang['users']['search']['notfound'], $backuser, 'HTML');
            return;
        }
        $keyboardlists = ['inline_keyboard' => []];
        foreach ($results as $row) {
            $keyboardlists['inline_keyboard'][] = [
                ['text' => serviceListButtonLabel($row), 'callback_data' => "product_" . $row['username']]
            ];
        }
        $keyboardlists['inline_keyboard'][] = [
            ['text' => $textbotlang['users']['search']['again'], 'callback_data' => 'search_myservice']
        ];
        $keyboardlists['inline_keyboard'][] = [
            ['text' => $textbotlang['users']['status']['backlist'], 'callback_data' => 'backorder']
        ];
        step('home', $from_id);
        sendmessage($from_id, $textbotlang['users']['search']['multiple'], json_encode($keyboardlists), 'HTML');
        return;
    }
    step('home', $from_id);
    $keyboardfound = json_encode([
        'inline_keyboard' => [
            [
                ['text' => serviceListEmojiFromInvoice($invoice) . " " . $invoice['username'], 'callback_data' => "product_" . $invoice['username']]
            ],
            [
                ['text' => $textbotlang['users']['search']['again'], 'callback_data' => 'search_myservice']
            ],
            [
                ['text' => $textbotlang['users']['status']['backlist'], 'callback_data' => 'backorder']
            ]
        ]
    ]);
    sendmessage($from_id, $textbotlang['users']['search']['found'], $keyboardfound, 'HTML');
}
if ($user['step'] == "getusernameinfo") {
    if (!preg_match('/^\w{3,32}$/', $text)) {
        sendmessage($from_id, $textbotlang['users']['status']['Invalidusername'], $backuser, 'html');
        return;
    }
    update("user", "Processing_value", $text, "id", $from_id);
    sendmessage($from_id, $textbotlang['users']['Service']['Location'], $list_marzban_panel_user, 'html');
    step('getdata', $from_id);
} elseif (preg_match('/locationnotuser_(.*)/', $datain, $dataget)) {
    $locationid = $dataget[1];
    $marzban_list_get = select("marzban_panel", "name_panel", "id", $locationid, "select");
    $location = $marzban_list_get['name_panel'];
    $DataUserOut = $ManagePanel->DataUser($marzban_list_get['name_panel'], $user['Processing_value']);
    if ($DataUserOut['status'] == "Unsuccessful") {
        if ($DataUserOut['msg'] == "User not found") {
            sendmessage($from_id, $textbotlang['users']['status']['notUsernameget'], $keyboard, 'html');
            step('home', $from_id);
            return;
        }
    }
    #-------------[ status ]----------------#
    $status = $DataUserOut['status'];
    if (isset($nameloc) && is_array($nameloc) && function_exists('syncInvoiceStatusFromPanel')) {
        syncInvoiceStatusFromPanel($nameloc, $status);
    }
    $__status_map = [
        'active' => $textbotlang['users']['status']['active'],
        'limited' => $textbotlang['users']['status']['limited'],
        'disabled' => $textbotlang['users']['status']['disabled'],
        'expired' => $textbotlang['users']['status']['expired'],
        'on_hold' => $textbotlang['users']['status']['onhold'],
    ];
    $status_var = $__status_map[$status] ?? ($status !== '' && $status !== null ? strval($status) : ($textbotlang['users']['status']['disabled'] ?? 'نامشخص'));
    #--------------[ expire ]---------------#
    $expirationDate = $DataUserOut['expire'] ? jdate('l Y/m/d', $DataUserOut['expire']) : $textbotlang['users']['status']['Unlimited'];
    #-------------[ data_limit ]----------------#
    $LastTraffic = $DataUserOut['data_limit'] ? formatBytes($DataUserOut['data_limit']) : $textbotlang['users']['status']['Unlimited'];
    #---------------[ RemainingVolume ]--------------#
    $output = $DataUserOut['data_limit'] - $DataUserOut['used_traffic'];
    $RemainingVolume = $DataUserOut['data_limit'] ? formatBytes($output) : $textbotlang['users']['unlimited'];
    #---------------[ used_traffic ]--------------#
    $usedTrafficGb = $DataUserOut['used_traffic'] ? formatBytes($DataUserOut['used_traffic']) : $textbotlang['users']['status']['Notconsumed'];
    #--------------[ day ]---------------#
    $timeDiff = $DataUserOut['expire'] - time();
    $day = $DataUserOut['expire'] ? floor($timeDiff / 86400) + 1 . ' ' . $textbotlang['users']['status']['day'] : $textbotlang['users']['status']['Unlimited'];
    #-----------------------------#


    $keyboardinfo = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $DataUserOut['username'], 'callback_data' => "username"],
                ['text' => $textbotlang['users']['status']['username'], 'callback_data' => 'username'],
            ],
            [
                ['text' => $status_var, 'callback_data' => 'status_var'],
                ['text' => $textbotlang['users']['status']['status'], 'callback_data' => 'status_var'],
            ],
            [
                ['text' => $expirationDate, 'callback_data' => 'expirationDate'],
                ['text' => $textbotlang['users']['status']['expirationDate'], 'callback_data' => 'expirationDate'],
            ],
            [],
            [
                ['text' => $day, 'callback_data' => 'day'],
                ['text' => $textbotlang['users']['status']['daysleft'], 'callback_data' => 'day'],
            ],
            [
                ['text' => $LastTraffic, 'callback_data' => 'LastTraffic'],
                ['text' => $textbotlang['users']['status']['LastTraffic'], 'callback_data' => 'LastTraffic'],
            ],
            [
                ['text' => $usedTrafficGb, 'callback_data' => 'expirationDate'],
                ['text' => $textbotlang['users']['status']['usedTrafficGb'], 'callback_data' => 'expirationDate'],
            ],
            [
                ['text' => $RemainingVolume, 'callback_data' => 'RemainingVolume'],
                ['text' => $textbotlang['users']['status']['RemainingVolume'], 'callback_data' => 'RemainingVolume'],
            ]
        ]
    ]);
    sendmessage($from_id, $textbotlang['users']['status']['info'], $keyboardinfo, 'html');
    step('home', $from_id);
}
#-----------product list header (noop) — نسخه 2.6.33: قبل از هندلر product_ تا خطای «سرویس پیدا نشد» ندهد------------#
if (is_string($datain) && ($datain === 'prodlist_header' || $datain === 'product_header')) {
    if (!empty($callback_query_id)) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => '👇 یک محصول از لیست زیر انتخاب کنید',
            'show_alert' => false,
        ]);
    }
    return;
}
#-----------ownership guard: کاربر فقط سرویس خودش را ببیند/تغییر دهد------------#
// قبلاً چند دکمه (product_ / config_ / subscriptionurl_ / extend_ / changelink_ / confirmchange_ / removebyuser-)
// مالکیت را چک نمی‌کردند؛ با callback دستساز می‌شد لینک یا سرویس کاربر دیگری را دید یا تغییر داد.
if (is_string($datain) && $datain !== '' && !in_array($from_id, $admin_ids)) {
    $__own_patterns = [
        '/product_(\w+)/', '/qrcode_(\w+)/', '/subscriptionurl_(\w+)/', '/config_(\w+)/',
        '/extend_(\w+)/', '/renewsame_(\w+)/', '/rebuy_(\w+)/', '/changelink_(\w+)/', '/confirmchange_(\w+)/', '/toggleserv_(\w+)/',
        '/Extra_volume_(\w+)/', '/removeserviceuserco-(\w+)/', '/removebyuser-(\w+)/',
        '/confirmremoveservices-(\w+)/',
    ];
    foreach ($__own_patterns as $__own_re) {
        if (preg_match($__own_re, $datain, $__own_m)) {
            $__own_inv = select("invoice", "id_user", "username", $__own_m[1], "select");
            if (is_array($__own_inv) && strval($__own_inv['id_user'] ?? '') !== strval($from_id)) {
                botLog('security', 'blocked access to another user service', ['callback' => $datain], 'WARN');
                if (!empty($callback_query_id)) {
                    telegram('answerCallbackQuery', [
                        'callback_query_id' => $callback_query_id,
                        'text' => '❌ این سرویس متعلق به شما نیست.',
                        'show_alert' => true,
                    ]);
                }
                return;
            }
            break;
        }
    }
}
// نسخه 2.6.14: «🔁 خرید دوباره همان پلن» برای سرویس حذف‌شده/تمام‌شده → مستقیم مرحله خرید همان محصول
if (is_string($datain) && preg_match('/^rebuy_(\w+)$/', $datain, $__rb)) {
    $__rb_st = select("setting", "*");
    if (is_array($__rb_st) && strval($__rb_st['status_buy'] ?? '1') === '0') {
        sendmessage($from_id, getEditableBotText('msg_buy_disabled', $textbotlang['users']['sell']['buy_disabled']), $keyboard, 'HTML');
        return;
    }
    $__rb_inv = select("invoice", "*", "username", $__rb[1], "select");
    $__rb_p = (is_array($__rb_inv) && strval($__rb_inv['id_user'] ?? '') === strval($from_id) && function_exists('botFindRenewProduct')) ? botFindRenewProduct($__rb_inv) : null;
    $__rb_panel = $__rb_p ? select("marzban_panel", "*", "name_panel", strval($__rb_inv['Service_location'] ?? ''), "select") : false;
    if ($__rb_p && is_array($__rb_panel) && strval($__rb_panel['status'] ?? 'activepanel') === 'activepanel') {
        update("user", "Processing_value", $__rb_panel['name_panel'], "id", $from_id);
        $user['Processing_value'] = $__rb_panel['name_panel'];
        $datain = (($__rb_panel['MethodUsername'] ?? '') == ($textbotlang['users']['customusername'] ?? '___'))
            ? "prodcutservices_" . $__rb_p['code_product']
            : "prodcutservice_" . $__rb_p['code_product'];
    } else {
        if (!empty($callback_query_id)) {
            telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'این پلن دیگر فروخته نمی‌شود؛ یک پلن دیگر انتخاب کنید.', 'show_alert' => true]);
        }
        $datain = "buy";
    }
}
// نسخه 2.6.4: «🔁 تمدید همان پلن» از پیام هشدار → مستقیم پیش‌فاکتور تمدید
if (is_string($datain) && preg_match('/^renewsame_(\w+)$/', $datain, $__rs)) {
    $__rs_inv = select("invoice", "*", "username", $__rs[1], "select");
    $__rs_p = (is_array($__rs_inv) && strval($__rs_inv['id_user'] ?? '') === strval($from_id) && function_exists('botFindRenewProduct')) ? botFindRenewProduct($__rs_inv) : null;
    if ($__rs_p) {
        update("user", "Processing_value", $__rs[1], "id", $from_id);
        $user['Processing_value'] = $__rs[1];
        if (isset($user['Processing_value_tow']) && preg_match('/^[0-9]{9,}$/', strval($user['Processing_value_tow']))) {
            update("user", "Processing_value_tow", "0", "id", $from_id);
        }
        $datain = "serviceextendselect_" . $__rs_p['code_product'];
    } else {
        if (!empty($callback_query_id)) {
            telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'این پلن دیگر فروخته نمی‌شود؛ یک پلن دیگر انتخاب کنید.', 'show_alert' => true]);
        }
        $datain = "extend_" . $__rs[1];
    }
}
if (preg_match('/product_(\w+)/', $datain, $dataget)) {
    $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    if (!$nameloc || !is_array($nameloc)) {
        sendmessage($from_id, $textbotlang['users']['status']['usernotfound'] ?? '❌ سرویس یافت نشد.', (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $DataUserOut = $ManagePanel->DataUser($nameloc['Service_location'], $username);
    if (!is_array($DataUserOut)) {
        sendmessage($from_id, $textbotlang['users']['status']['error'] ?? '❌ خطا در دریافت اطلاعات سرویس.', (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    if (isset($DataUserOut['msg']) && $DataUserOut['msg'] == "User not found") {
        sendmessage($from_id, $textbotlang['users']['status']['usernotfound'], (function_exists('botRebuyKeyboard') ? botRebuyKeyboard($nameloc) : $keyboard), 'html');
        if (!empty($nameloc['id_invoice'])) {
            update("invoice", "Status", "disabledn", "id_invoice", $nameloc['id_invoice']);
        }
        return;
    }
    if (($DataUserOut['status'] ?? '') == "Unsuccessful") {
        sendmessage($from_id, $textbotlang['users']['status']['error'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'html');
        return;
    }
    if ($DataUserOut['online_at'] == "online") {
        $lastonline = $textbotlang['users']['online'];
    } elseif ($DataUserOut['online_at'] == "offline") {
        $lastonline = $textbotlang['users']['offline'];
    } else {
        if (isset($DataUserOut['online_at']) && $DataUserOut['online_at'] !== null) {
            $dateString = $DataUserOut['online_at'];
            $lastonline = jdate('Y/m/d h:i:s', strtotime($dateString));
        } else {
            $lastonline = $textbotlang['users']['status']['notconnected'];
        }
    }
    #-------------status----------------#
    $status = $DataUserOut['status'];
    if (isset($nameloc) && is_array($nameloc) && function_exists('syncInvoiceStatusFromPanel')) {
        syncInvoiceStatusFromPanel($nameloc, $status);
    }
    $__status_map = [
        'active' => $textbotlang['users']['status']['active'],
        'limited' => $textbotlang['users']['status']['limited'],
        'disabled' => $textbotlang['users']['status']['disabled'],
        'expired' => $textbotlang['users']['status']['expired'],
        'on_hold' => $textbotlang['users']['status']['onhold'],
    ];
    $status_var = $__status_map[$status] ?? ($status !== '' && $status !== null ? strval($status) : ($textbotlang['users']['status']['disabled'] ?? 'نامشخص'));
    #--------------[ expire ]---------------#
    $expirationDate = $DataUserOut['expire'] ? jdate('l Y/m/d', $DataUserOut['expire']) : $textbotlang['users']['status']['Unlimited'];
    #-------------[ data_limit ]----------------#
    $LastTraffic = $DataUserOut['data_limit'] ? formatBytes($DataUserOut['data_limit']) : $textbotlang['users']['status']['Unlimited'];
    #---------------[ RemainingVolume ]--------------#
    $output = $DataUserOut['data_limit'] - $DataUserOut['used_traffic'];
    $RemainingVolume = $DataUserOut['data_limit'] ? formatBytes($output) : $textbotlang['users']['unlimited'];
    #---------------[ used_traffic ]--------------#
    $usedTrafficGb = $DataUserOut['used_traffic'] ? formatBytes($DataUserOut['used_traffic']) : $textbotlang['users']['status']['Notconsumed'];
    #--------------[ day ]---------------#
    $timeDiff = $DataUserOut['expire'] - time();
    $day = $DataUserOut['expire'] ? floor($timeDiff / 86400) + 1 . ' ' . $textbotlang['users']['status']['day'] : $textbotlang['users']['status']['Unlimited'];
    #-----------------------------#
    if ($status === 'disabled') {
        // سرویس غیرفعال: فعال‌سازی، بازگشت وجه، حذف، لیست سرویس‌ها
        $__kb_dis = [
            [['text' => $textbotlang['users']['togglestatus']['enable_btn'], 'callback_data' => 'toggleserv_' . $username]],
            [['text' => $textbotlang['users']['removeconfig']['btnremoveuser'], 'callback_data' => 'removeserviceuserco-' . $username]],
            [['text' => $textbotlang['users']['status']['RemoveSerivecbtn'], 'callback_data' => 'removebyuser-' . $username]],
            [['text' => $textbotlang['users']['status']['backlist'], 'callback_data' => 'backorder']],
        ];
        $keyboardsetting = json_encode(['inline_keyboard' => $__kb_dis]);
        $textinfo = sprintf($textbotlang['users']['status']['InfoSerivceDisable'], $status_var, $DataUserOut['username'], $nameloc['Service_location'], $nameloc['id_invoice'], $LastTraffic, $usedTrafficGb, $expirationDate, $day);
        $textinfo .= botUsageBar($DataUserOut['used_traffic'] ?? 0, $DataUserOut['data_limit'] ?? 0);
    } elseif (!in_array($status, ['active', 'on_hold'], true)) {
        // منقضی (زمان) / محدود (حجم) و ...
        // بازگشت وجه فقط برای active و disabled
        // خرید حجم اضافه فقط وقتی حجم تمام شده (limited)
        $__kb_dis = [];
        if (!isset($setting['status_extend']) || $setting['status_extend'] == '1' || $setting['status_extend'] === 1) {
            $__kb_dis[] = [['text' => $textbotlang['users']['extend']['title'], 'callback_data' => 'extend_' . $username]];
        }
        if ($status === 'limited') {
            if (!isset($setting['status_extra_volume']) || $setting['status_extra_volume'] == '1' || $setting['status_extra_volume'] === 1) {
                if (!isset($marzban_list_get['type']) || $marzban_list_get['type'] != 'mikrotik') {
                    $__kb_dis[] = [['text' => $textbotlang['users']['Extra_volume']['sellextra'], 'callback_data' => 'Extra_volume_' . $username]];
                }
            }
        }
        $__kb_dis[] = [['text' => $textbotlang['users']['status']['RemoveSerivecbtn'], 'callback_data' => 'removebyuser-' . $username]];
        $__kb_dis[] = [['text' => $textbotlang['users']['status']['backlist'], 'callback_data' => 'backorder']];
        $keyboardsetting = json_encode(['inline_keyboard' => $__kb_dis]);
        $textinfo = sprintf($textbotlang['users']['status']['InfoSerivceDisable'], $status_var, $DataUserOut['username'], $nameloc['Service_location'], $nameloc['id_invoice'], $LastTraffic, $usedTrafficGb, $expirationDate, $day);
        $textinfo .= botUsageBar($DataUserOut['used_traffic'] ?? 0, $DataUserOut['data_limit'] ?? 0);
    } else {
        // ترتیب دکمه‌ها: لینک/کانفیگ | تمدید/تغییر لینک | غیرفعال/حجم اضافه | بازگشت وجه | بازگشت لیست
        $keyboarddate = array(
            'qrcode' => array(
                'text' => '📷 دریافت QR Code',
                'callback_data' => "qrcode_"
            ),
            'config' => array(
                'text' => $textbotlang['users']['status']['config'],
                'callback_data' => "config_"
            ),
            'extend' => array(
                'text' => $textbotlang['users']['extend']['title'],
                'callback_data' => "extend_"
            ),
            'changelink' => array(
                'text' => $textbotlang['users']['changelink']['btntitle'],
                'callback_data' => "changelink_"
            ),
            'togglestatus' => array(
                'text' => ($status === 'disabled'
                    ? $textbotlang['users']['togglestatus']['enable_btn']
                    : $textbotlang['users']['togglestatus']['disable_btn']),
                'callback_data' => "toggleserv_"
            ),
            'Extra_volume' => array(
                'text' => $textbotlang['users']['Extra_volume']['sellextra'],
                'callback_data' => "Extra_volume_"
            ),
            'removeservice' => array(
                'text' => $textbotlang['users']['removeconfig']['btnremoveuser'],
                'callback_data' => "removeserviceuserco-"
            ),
        );
        if ($marzban_list_get['type'] == "wgdashboard") {
            unset($keyboarddate['config']);
            unset($keyboarddate['changelink']);
            unset($keyboarddate['togglestatus']);
        }
        if ($marzban_list_get['type'] == "mikrotik") {
            unset($keyboarddate['Extra_volume']);
            unset($keyboarddate['linksub']);
            unset($keyboarddate['qrcode']);
            unset($keyboarddate['config']);
            unset($keyboarddate['extend']);
            unset($keyboarddate['changelink']);
            unset($keyboarddate['togglestatus']);
            unset($keyboarddate['Extra_volume']);
        }
        if (isset($setting['status_extra_volume']) && ($setting['status_extra_volume'] == '0' || $setting['status_extra_volume'] === 0)) {
            unset($keyboarddate['Extra_volume']);
        }
        if (isset($setting['status_extend']) && ($setting['status_extend'] == '0' || $setting['status_extend'] === 0)) {
            unset($keyboarddate['extend']);
        }
        if ($nameloc['name_product'] == "usertest") {
            unset($keyboarddate['removeservice']);
        }
        // چیدمان: QR تنهایی | بعد ۲ستونه
        // کانفیگ | تمدید
        // تغییر لینک | غیرفعال/فعال
        // حجم اضافه | بازگشت وجه
        // لیست سرویس‌ها
        $keyboardsetting = ['inline_keyboard' => []];
        // نسخه 2.2.3: سرویس فعالی که ≤۳ روز وقت یا ≥۹۰٪ مصرف دارد → «تمدید» تمامعرض در ردیف اول
        $__urgent = false;
        $__exp_ts = intval($DataUserOut['expire'] ?? 0);
        if ($__exp_ts > 0 && ($__exp_ts - time()) <= 3 * 86400) {
            $__urgent = true;
        }
        $__lim_b = floatval($DataUserOut['data_limit'] ?? 0);
        if ($__lim_b > 0 && (floatval($DataUserOut['used_traffic'] ?? 0) / $__lim_b) >= 0.9) {
            $__urgent = true;
        }
        if ($__urgent && isset($keyboarddate['extend'])) {
            $keyboardsetting['inline_keyboard'][] = [[
                'text' => $keyboarddate['extend']['text'],
                'callback_data' => $keyboarddate['extend']['callback_data'] . $username,
            ]];
            unset($keyboarddate['extend']);
        }
        if (isset($keyboarddate['qrcode'])) {
            $q = $keyboarddate['qrcode'];
            $keyboardsetting['inline_keyboard'][] = [[
                'text' => $q['text'],
                'callback_data' => $q['callback_data'] . $username,
            ]];
        }
        // جای غیرفعال و حجم اضافه عوض شده نسبت به قبل
        $order_keys = ['config', 'extend', 'changelink', 'togglestatus', 'Extra_volume', 'removeservice'];
        $tempArray = [];
        foreach ($order_keys as $okey) {
            if (!isset($keyboarddate[$okey])) {
                continue;
            }
            $keyboardtext = $keyboarddate[$okey];
            $tempArray[] = ['text' => $keyboardtext['text'], 'callback_data' => $keyboardtext['callback_data'] . $username];
            if (count($tempArray) == 2) {
                $keyboardsetting['inline_keyboard'][] = $tempArray;
                $tempArray = [];
            }
        }
        if (count($tempArray) > 0) {
            $keyboardsetting['inline_keyboard'][] = $tempArray;
        }
        // نسخه 2.5.7: کپی لینک اشتراک با یک لمس + راهنمای اتصال
        $__sl = trim(strval($DataUserOut['subscription_url'] ?? ''));
        if ($__sl !== '' && preg_match('~^https?://~i', $__sl) && strlen($__sl) <= 256 && ($marzban_list_get['type'] ?? '') !== 'wgdashboard') {
            $keyboardsetting['inline_keyboard'][] = [
                ['text' => '📋 کپی لینک اشتراک', 'copy_text' => ['text' => $__sl]],
                ['text' => '📖 راهنمای اتصال', 'callback_data' => 'guide_menu'],
            ];
        }
        $keyboardsetting['inline_keyboard'][] = [['text' => $textbotlang['users']['status']['backlist'], 'callback_data' => 'backorder']];
        $keyboardsetting = json_encode($keyboardsetting);
        if ($marzban_list_get['type'] == "mikrotik") {
            $textinfo = sprintf($textbotlang['users']['status']['InfoSerivceActive_mikrotik'], $status_var, $DataUserOut['username'], $DataUserOut['subscription_url'], $nameloc['Service_location'], $nameloc['id_invoice'], $LastTraffic, $usedTrafficGb, $expirationDate, $day);
            $textinfo .= botUsageBar($DataUserOut['used_traffic'] ?? 0, $DataUserOut['data_limit'] ?? 0);
        } else {
            $textinfo = sprintf($textbotlang['users']['status']['InfoSerivceActive'], $status_var, $DataUserOut['username'], $nameloc['Service_location'], $nameloc['id_invoice'], $lastonline, $LastTraffic, $usedTrafficGb, $expirationDate, $day);
            $textinfo .= botUsageBar($DataUserOut['used_traffic'] ?? 0, $DataUserOut['data_limit'] ?? 0);
        }
    }
    Editmessagetext($from_id, $message_id, $textinfo, $keyboardsetting);
}

if (preg_match('/qrcode_(\w+)/', $datain, $dataget)) {
    $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    if ($nameloc == false || !is_array($nameloc)) {
        sendmessage($from_id, $textbotlang['users']['status']['usernotfound'] ?? 'سرویس یافت نشد.', (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    // فقط سرویس خود کاربر
    if (strval($nameloc['id_user'] ?? '') !== strval($from_id) && !(isset($admin_ids) && in_array($from_id, $admin_ids))) {
        sendmessage($from_id, '❌ دسترسی ندارید.', $keyboard, 'HTML');
        return;
    }
    $DataUserOut = $ManagePanel->DataUser($nameloc['Service_location'], $username);
    if (!is_array($DataUserOut) || ($DataUserOut['status'] ?? '') === 'Unsuccessful') {
        sendmessage($from_id, $textbotlang['users']['status']['error'] ?? 'خطا در دریافت اطلاعات سرویس.', (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    $subscriptionurl = strval($DataUserOut['subscription_url'] ?? '');
    if ($subscriptionurl === '' && !empty($DataUserOut['links'][0])) {
        $subscriptionurl = strval($DataUserOut['links'][0]);
    }
    if ($subscriptionurl === '') {
        sendmessage($from_id, '❌ لینک اشتراک در دسترس نیست.', $keyboard, 'HTML');
        return;
    }
    try {
        $randomString = bin2hex(random_bytes(2));
        $urlimage = sys_get_temp_dir() . "/qr_{$from_id}_{$randomString}.png";
        $writer = new PngWriter();
        $qrCode = QrCode::create($subscriptionurl)
            ->setEncoding(new Encoding('UTF-8'))
            ->setErrorCorrectionLevel(ErrorCorrectionLevel::Low)
            ->setSize(400)
            ->setMargin(0)
            ->setRoundBlockSizeMode(RoundBlockSizeMode::Margin);
        $result = $writer->write($qrCode, null, null);
        $result->saveToFile($urlimage);
        $caption = "📷 QR Code سرویس <code>" . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . "</code>\n\n"
            . "📎 لینک را داخل برنامه <b>Happ</b> (پیشنهادی) اضافه کنید:\n"
            . "<code>" . htmlspecialchars($subscriptionurl, ENT_QUOTES, 'UTF-8') . "</code>";
        botSendPhotoWithCopy([
            'chat_id' => $from_id,
            'photo' => new CURLFile($urlimage),
            'caption' => mb_substr($caption, 0, 1024),
            'parse_mode' => "HTML",
        ], $subscriptionurl);
        @unlink($urlimage);
    } catch (Throwable $e) {
        error_log('qrcode_ service: ' . $e->getMessage());
        sendmessage($from_id, "❌ خطا در ساخت QR Code.\n<code>" . htmlspecialchars($subscriptionurl, ENT_QUOTES, 'UTF-8') . "</code>", $keyboard, 'HTML');
    }
    return;
}

if (preg_match('/subscriptionurl_(\w+)/', $datain, $dataget)) {
    $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $DataUserOut = $ManagePanel->DataUser($nameloc['Service_location'], $username);
    $subscriptionurl = $DataUserOut['subscription_url'];
    if ($marzban_list_get['type'] == "wgdashboard") {
        $textsub = "";
    } else {
        $textsub = "<code>$subscriptionurl</code>";
    }
    $randomString = bin2hex(random_bytes(2));
    $urlimage = "$from_id$randomString.png";
    $writer = new PngWriter();
    $qrCode = QrCode::create($subscriptionurl)
        ->setEncoding(new Encoding('UTF-8'))
        ->setErrorCorrectionLevel(ErrorCorrectionLevel::Low)
        ->setSize(400)
        ->setMargin(0)
        ->setRoundBlockSizeMode(RoundBlockSizeMode::Margin);
    $result = $writer->write($qrCode, null, null);
    $result->saveToFile($urlimage);
    botSendPhotoWithCopy([
        'chat_id' => $from_id,
        'photo' => new CURLFile($urlimage),
        'caption' => $textsub,
        'parse_mode' => "HTML",
    ], $marzban_list_get['type'] == "wgdashboard" ? '' : $subscriptionurl);
    if ($marzban_list_get['type'] == "wgdashboard") {
        $urldocs = "{$marzban_list_get['inboundid']}_{$nameloc['id_invoice']}.conf";
        file_put_contents($urldocs, $DataUserOut['subscription_url']);
        sendDocument($from_id, $urldocs, $textbotlang['users']['buy']['configwg']);
        unlink($urlimage);
    }
    unlink($urlimage);
} elseif (preg_match('/config_(\w+)/', $datain, $dataget)) {
    $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $DataUserOut = $ManagePanel->DataUser($nameloc['Service_location'], $username);
    foreach ($DataUserOut['links'] as $configs) {
        $randomString = bin2hex(random_bytes(2));
        $urlimage = "$from_id$randomString.png";
        $writer = new PngWriter();
        $qrCode = QrCode::create($configs)
            ->setEncoding(new Encoding('UTF-8'))
            ->setErrorCorrectionLevel(ErrorCorrectionLevel::Low)
            ->setSize(400)
            ->setMargin(0)
            ->setRoundBlockSizeMode(RoundBlockSizeMode::Margin);
        $result = $writer->write($qrCode, null, null);
        $result->saveToFile($urlimage);
        telegram('sendphoto', [
            'chat_id' => $from_id,
            'photo' => new CURLFile($urlimage),
            'caption' => "<code>$configs</code>",
            'parse_mode' => "HTML",
        ]);
        unlink($urlimage);
    }
} elseif (preg_match('/emergency_ext_(.+)/', strval($datain), $emg)) {
    $username_emg = $emg[1];
    if (!smartCronFlag('smart_emergency', '0')) {
        sendmessage($from_id, $textbotlang['users']['cron']['emergency_off'], $keyboard, 'HTML');
        return;
    }
    $inv = null;
    $stmt_e = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :u AND username = :un AND (status = 'active' OR status = 'end_of_time' OR status = 'end_of_volume' OR status = 'sendedwarn') LIMIT 1");
    $stmt_e->execute([':u' => $from_id, ':un' => $username_emg]);
    $inv = $stmt_e->fetch(PDO::FETCH_ASSOC);
    if (!$inv) {
        sendmessage($from_id, $textbotlang['users']['cron']['emergency_fail'], $keyboard, 'HTML');
        return;
    }
    $state = getSmartCronState($username_emg, $inv['Service_location']);
    if (intval($state['emergency_used']) === 1) {
        sendmessage($from_id, $textbotlang['users']['cron']['emergency_used'], $keyboard, 'HTML');
        return;
    }
    $DataUserOut = $ManagePanel->DataUser($inv['Service_location'], $username_emg);
    if (!is_array($DataUserOut) || ($DataUserOut['status'] ?? '') === 'Unsuccessful') {
        // حتی اگر منقضی باشد بعضی پنل‌ها داده می‌دهند؛ اگر کاملاً نیست خطا
        if (isPanelUserMissing($DataUserOut)) {
            sendmessage($from_id, $textbotlang['users']['cron']['emergency_fail'], $keyboard, 'HTML');
            return;
        }
    }
    $days = intval(getPaySettingValue('smart_emergency_days', '1'));
    $gb = floatval(getPaySettingValue('smart_emergency_gb', '1'));
    if ($days < 1) $days = 1;
    if ($gb <= 0) $gb = 1;
    $add_bytes = $gb * pow(1024, 3);
    $used = floatval($DataUserOut['used_traffic'] ?? 0);
    $old_limit = floatval($DataUserOut['data_limit'] ?? 0);
    $new_limit = max($old_limit, $used) + $add_bytes;
    $base_expire = intval($DataUserOut['expire'] ?? 0);
    if ($base_expire < time()) {
        $base_expire = time();
    }
    $new_expire = $base_expire + ($days * 86400);
    $config = [
        'expire' => $new_expire,
        'data_limit' => $new_limit,
        'status' => 'active',
    ];
    $ManagePanel->Modifyuser($username_emg, $inv['Service_location'], $config);
    updateSmartCronState($username_emg, $inv['Service_location'], 'emergency_used', 1);
    updateSmartCronState($username_emg, $inv['Service_location'], 'expired_notified', 0);
    updateSmartCronState($username_emg, $inv['Service_location'], 'warn_time_level', 0);
    updateSmartCronState($username_emg, $inv['Service_location'], 'warn_vol_level', 0);
    update("invoice", "status", "active", "username", $username_emg);
    sendmessage($from_id, sprintf($textbotlang['users']['cron']['emergency_ok'], $username_emg), $keyboard, 'HTML');
    $emg_log = "🆘 <b>تمدید اضطراری</b>\n\n"
        . "🔑 کانفیگ: <code>{$username_emg}</code>\n"
        . "📍 پنل: {$inv['Service_location']}\n\n"
        . "🆔 کاربر: <code>{$from_id}</code>\n"
        . "👤 @" . strval($user['username'] ?? '-');
    if (function_exists('logChannelReport')) {
        sendChannelReport('rpt_emergency', $emg_log); // نسخه 2.6.70
    } elseif (function_exists('smartCronDebugLog')) {
        smartCronDebugLog($emg_log);
    } else {
        $setting_emg = select("setting", "*", null, null, "select");
        if (function_exists('sendChannelReport')) {
            sendChannelReport('rpt_emergency', $emg_log);
        } elseif ($setting_emg && !empty($setting_emg['Channel_Report'])) {
            sendmessage($setting_emg['Channel_Report'], $emg_log, null, 'HTML');
        }
    }
    step('home', $from_id);
} elseif (preg_match('/extend_(\w+)/', $datain, $dataget)) {
    if (function_exists('isExtendEnabled') && !isExtendEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_extend_disabled', $textbotlang['users']['extend']['disabled']), $keyboard, 'HTML');
        return;
    }
    $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    if (!$nameloc || !is_array($nameloc)) {
        sendmessage($from_id, $textbotlang['users']['status']['usernotfound'] ?? '❌ سرویس یافت نشد.', (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $DataUserOut = $ManagePanel->DataUser($nameloc['Service_location'], $username);
    if (!is_array($DataUserOut) || ($DataUserOut['status'] ?? '') == "Unsuccessful") {
        sendmessage($from_id, $textbotlang['users']['status']['error'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : null), 'html');
        return;
    }
    if (($DataUserOut['status'] ?? '') == "on_hold") {
        sendmessage($from_id, $textbotlang['users']['status']['error_onhold'], null, 'html');
        return;
    }
    update("user", "Processing_value", $username, "id", $from_id);
    // آزاد کردن قفل تمدید گیرکرده از نسخه قبلی
    if (isset($user['Processing_value_tow']) && preg_match('/^[0-9]{9,}$/', strval($user['Processing_value_tow']))) {
        update("user", "Processing_value_tow", "0", "id", $from_id);
    }
    $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :Location OR location = '/all') " . (function_exists('botProductVisibleSql') ? botProductVisibleSql() : '') . " ORDER BY CAST(Volume_constraint AS UNSIGNED) ASC, CAST(price_product AS UNSIGNED) ASC, id ASC");
    $stmt->bindValue(':Location', $nameloc['Service_location']);
    $stmt->execute();
    $productextend = ['inline_keyboard' => []];
    // نسخه 2.6.31: مثل خرید، هر محصول یک دکمه «نام — قیمت»
    while ($result = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $cb = "serviceextendselect_" . $result['code_product'];
        $name = strval($result['name_product'] ?? '');
        $__ext_base_price = intval($result['price_product'] ?? 0);
        $__ext_final_price = (function_exists('applyLoyaltyDiscount')) ? applyLoyaltyDiscount($from_id, $__ext_base_price) : $__ext_base_price;
        $price = number_format($__ext_final_price) . ' تومان';
        // نسخه 2.6.130: چیدمان دو ستونه مثل صفحه خرید (قیمت | محصول) بهجای یک دکمه تمامعرض
        $__feat_ext = false;
        if (function_exists('botFeaturedProductCode') && botFeaturedProductCode() !== '' && botFeaturedProductCode() === strval($result['code_product'] ?? '')) {
            $name = '⭐ ' . $name;
            $__feat_ext = true;
        }
        if (function_exists('botBestSellerName') && botBestSellerName() !== '' && botBestSellerName() === strval($result['name_product'] ?? '')) {
            $name = '🔥 ' . $name;
        }
        $__b1 = ['text' => $price, 'callback_data' => $cb];
        $__b2 = ['text' => $name, 'callback_data' => $cb];
        if ($__feat_ext && function_exists('botButtonColorsOn') && botButtonColorsOn()) {
            $__b1['style'] = 'success';
            $__b2['style'] = 'success';
        }
        $productextend['inline_keyboard'][] = [$__b1, $__b2];
    }
    $productextend['inline_keyboard'][] = [
        ['text' => $textbotlang['users']['backorder'], 'callback_data' => "product_" . $username]
    ];

    $json_list_product_lists = json_encode($productextend);
    Editmessagetext($from_id, $message_id, ($textbotlang['users']['extend']['selectservice'] . (function_exists('botProductLegend') ? botProductLegend() : '') . (function_exists('botLoyaltyBuyLine') ? botLoyaltyBuyLine($from_id) : '')), $json_list_product_lists);
} elseif (preg_match('/serviceextendselect_(\w+)/', $datain, $dataget)) {
    if (function_exists('isExtendEnabled') && !isExtendEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_extend_disabled', $textbotlang['users']['extend']['disabled']), $keyboard, 'HTML');
        return;
    }

    $codeproduct = $dataget[1];
    $nameloc = select("invoice", "*", "username", $user['Processing_value'], "select");
    if ($nameloc == false) {
        sendmessage($from_id, $textbotlang['users']['extend']['error2'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :Location OR location = '/all') AND code_product = :code_product " . (function_exists('botProductVisibleSql') ? botProductVisibleSql() : '') . " LIMIT 1");
    $stmt->bindValue(':Location', $nameloc['Service_location']);
    $stmt->bindValue(':code_product', $codeproduct);
    $stmt->execute();
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($product == false) {
        sendmessage($from_id, $textbotlang['users']['extend']['error2'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    // نسخه 2.2.6: اطلاعات فاکتور فقط بعد از پرداخت موفق تمدید عوض می‌شود (نه هنگام انتخاب پلن)
    update("user", "Processing_value_one", $codeproduct, "id", $from_id);
    if (strpos(strval($user['Processing_value_four'] ?? ''), 'extdis|') === 0) {
        update("user", "Processing_value_four", "0", "id", $from_id);
    }
    // نسخه 2.6.7: دکمه کد تخفیف در تمدید (فقط اگر کد تخفیف فعال وجود دارد)
    $__ext_rows = [[['text' => $textbotlang['users']['extend']['confirm'], 'callback_data' => "confirmserivce-" . $codeproduct]]];
    if (!empty($__has_sell_discount)) {
        $__ext_rows[] = [['text' => $textbotlang['users']['buy']['discount'], 'callback_data' => "extdc_" . $codeproduct]];
    }
    $__ext_rows[] = [['text' => $textbotlang['users']['backhome'], 'callback_data' => "backuser"]];
    $keyboardextend = json_encode(['inline_keyboard' => $__ext_rows]);
    $__ext_inv_base = intval($product['price_product']);
    $__ext_inv_final = (function_exists('applyLoyaltyDiscount')) ? applyLoyaltyDiscount($from_id, $__ext_inv_base) : $__ext_inv_base;
    $textextend = sprintf($textbotlang['users']['extend']['invoicExtend'], $nameloc['username'], $product['name_product'], number_format($__ext_inv_final), $product['Service_time'], botVolLabel($product['Volume_constraint']), botPricePerGbText($__ext_inv_final, $product['Volume_constraint'], '', "\n"));
    Editmessagetext($from_id, $message_id, $textextend, $keyboardextend);
} elseif (is_string($datain) && preg_match('/^extdc_(\w+)$/', $datain, $dataget)) {
    // نسخه 2.6.7: کد تخفیف در تمدید
    if (empty($__has_sell_discount)) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'در حال حاضر کد تخفیف فعالی وجود ندارد.', 'show_alert' => true]);
        return;
    }
    update("user", "Processing_value_one", $dataget[1], "id", $from_id);
    sendmessage($from_id, $textbotlang['users']['Discount']['getcodesell'], $backuser, 'HTML');
    step('getcodeextDiscount', $from_id);
    deletemessage($from_id, $message_id);
    return;
} elseif ($user['step'] == "getcodeextDiscount") {
    // نسخه 2.6.19: بدون حساسیت به حروف بزرگ/کوچک
    $text = function_exists('botCanonCode') ? botCanonCode($text, (array) $SellDiscount) : $text;
    $__xd_code = trim(strval($text));
    if ($__xd_code === '' || !in_array($__xd_code, (array) $SellDiscount, true)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['notcode'], $backuser, 'HTML');
        return;
    }
    $__xd = select("DiscountSell", "*", "codeDiscount", $__xd_code, "select");
    if (!is_array($__xd)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['notcode'], $backuser, 'HTML');
        return;
    }
    // نسخه 2.6.63: کد شخصی فقط برای صاحبش
    if (function_exists('botDiscountNotOwner') && botDiscountNotOwner($__xd, $from_id)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['notcode'], $backuser, 'HTML');
        return;
    }
    if (intval($__xd['usedDiscount'] ?? 0) >= intval($__xd['limitDiscount'] ?? 0)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['erorrlimit'], $backuser, 'HTML');
        return;
    }
    if (function_exists('botDiscountExpired') && botDiscountExpired($__xd)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['expired'] ?? '⌛ مهلت این کد تخفیف تمام شده است.', $backuser, 'HTML');
        return;
    }
    if (strval($__xd['usefirst'] ?? '0') === '1') {
        sendmessage($from_id, $textbotlang['users']['Discount']['firstdiscount'], $backuser, 'HTML');
        return;
    }
    $nameloc = select("invoice", "*", "username", $user['Processing_value'], "select");
    if (!is_array($nameloc) || strval($nameloc['id_user'] ?? '') !== strval($from_id)) {
        sendmessage($from_id, $textbotlang['users']['extend']['error2'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        step('home', $from_id);
        return;
    }
    $codeproduct = strval($user['Processing_value_one'] ?? '');
    $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :Location OR location = '/all') AND code_product = :code_product LIMIT 1");
    $stmt->bindValue(':Location', $nameloc['Service_location']);
    $stmt->bindValue(':code_product', $codeproduct);
    $stmt->execute();
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($product == false) {
        sendmessage($from_id, $textbotlang['users']['extend']['error2'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        step('home', $from_id);
        return;
    }
    $__orig = intval($product['price_product']);
    // نسخه 2.6.106: تخفیف وفاداری قبل از کد تخفیف دستی اعمال میشود (هر دو روی هم اعمال میشوند)
    $__orig = (function_exists('applyLoyaltyDiscount')) ? applyLoyaltyDiscount($from_id, $__orig) : $__orig;
    $__pct = floatval($__xd['price'] ?? 0);
    $__new = max(0, intval(round($__orig - ($__pct / 100) * $__orig)));
    update("user", "Processing_value_four", "extdis|" . $__xd_code . "|" . $codeproduct . "|" . $__new . "|" . $nameloc['username'], "id", $from_id);
    step('home', $from_id);
    sendmessage($from_id, $textbotlang['users']['Discount']['correctcode'], $keyboard, 'HTML');
    $__pct_s = rtrim(rtrim(number_format($__pct, 2, '.', ''), '0'), '.');
    $__extra = "\n🏷 کد تخفیف: <code>" . htmlspecialchars($__xd_code, ENT_QUOTES, 'UTF-8') . "</code> ({$__pct_s}٪)"
        . "\n💸 قیمت قبل از تخفیف: <s>" . number_format($__orig) . "</s> تومان"
        . (function_exists('botPricePerGbText') ? botPricePerGbText($__new, $product['Volume_constraint'], '', "\n") : '');
    $textextend = sprintf($textbotlang['users']['extend']['invoicExtend'], $nameloc['username'], $product['name_product'], number_format($__new), $product['Service_time'], botVolLabel($product['Volume_constraint']), $__extra);
    $keyboardextend = json_encode(['inline_keyboard' => [
        [['text' => $textbotlang['users']['extend']['confirm'], 'callback_data' => "confirmserivce-" . $codeproduct]],
        [['text' => $textbotlang['users']['backhome'], 'callback_data' => "backuser"]],
    ]]);
    sendmessage($from_id, $textextend, $keyboardextend, 'HTML');
    return;
} elseif (preg_match('/confirmserivce-(.*)/', $datain, $dataget)) {
    if (function_exists('isExtendEnabled') && !isExtendEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_extend_disabled', $textbotlang['users']['extend']['disabled']), $keyboard, 'HTML');
        return;
    }

    $codeproduct = $dataget[1];
    // پیام پیش‌فاکتور تمدید را حذف نکن — اگر موجودی کم باشد همان پیام باید به صفحه پرداخت تبدیل شود
    $nameloc = select("invoice", "*", "username", $user['Processing_value'], "select");
    if ($nameloc == false) {
        sendmessage($from_id, $textbotlang['users']['extend']['error2'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    if ($marzban_list_get == false) {
        sendmessage($from_id, $textbotlang['users']['extend']['error2'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :Location OR location = '/all') AND code_product = :code_product LIMIT 1");
    $stmt->bindValue(':Location', $nameloc['Service_location']);
    $stmt->bindValue(':code_product', $codeproduct);
    $stmt->execute();
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($product == false) {
        sendmessage($from_id, $textbotlang['users']['extend']['error2'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }

    // پاک‌سازی قفل قدیمی نسخه قبل (اگر روی Processing_value_tow مانده)
    if (isset($user['Processing_value_tow']) && preg_match('/^[0-9]{9,}$/', strval($user['Processing_value_tow']))) {
        update("user", "Processing_value_tow", "0", "id", $from_id);
        $user['Processing_value_tow'] = '0';
    }

    // ضد دابل‌کلیک با قفل فایل (بدون تداخل با فیلدهای دیتابیس خرید/شارژ)
    $__lock_path = sys_get_temp_dir() . '/mirza_extend_' . intval($from_id) . '.lock';
    $__lock_fp = @fopen($__lock_path, 'c+');
    $__lock_ok = ($__lock_fp && @flock($__lock_fp, LOCK_EX | LOCK_NB));
    if (!$__lock_ok) {
        // اگر قفل گیر کرده و بیش از ۹۰ ثانیه مانده، احتمالاً پروسه قبلی کرش کرده
        $__stale = false;
        if (is_file($__lock_path) && (time() - intval(@filemtime($__lock_path))) > 90) {
            @unlink($__lock_path);
            $__stale = true;
        }
        if ($__lock_fp) {
            @fclose($__lock_fp);
        }
        if ($__stale) {
            $__lock_fp = @fopen($__lock_path, 'c+');
            $__lock_ok = ($__lock_fp && @flock($__lock_fp, LOCK_EX | LOCK_NB));
        }
        if (!$__lock_ok) {
            if ($__lock_fp) {
                @fclose($__lock_fp);
            }
            sendmessage($from_id, $textbotlang['users']['busy_request'] ?? "⏳ درخواست قبلی در حال انجام است. چند لحظه صبر کنید.", $keyboard, 'HTML');
            return;
        }
    }
    @ftruncate($__lock_fp, 0);
    @fwrite($__lock_fp, strval(time()));
    @fflush($__lock_fp);

    $__price_ext = intval($product['price_product']);
    // نسخه 2.6.106: تخفیف وفاداری در تمدید (فقط وقتی کد تخفیف دستی رزروشده در کار نباشد - آن مسیر قیمت خودش را جدا دارد)
    $__price_ext = (function_exists('applyLoyaltyDiscount')) ? applyLoyaltyDiscount($from_id, $__price_ext) : $__price_ext;
    // نسخه 2.6.7: کد تخفیف تمدید (رزرو اتمیک ظرفیت کد)
    $__ext_dc = '';
    $__ext_dc_carry = '';
    $__ext_dc_release = function () use (&$__ext_dc, $pdo) {
        if ($__ext_dc === '') {
            return;
        }
        try {
            $pdo->prepare("UPDATE DiscountSell SET usedDiscount = GREATEST(CAST(usedDiscount AS SIGNED) - 1, 0) WHERE codeDiscount = ?")->execute([$__ext_dc]);
        } catch (Throwable $e) {
        }
        $__ext_dc = '';
    };
    $__pv4x = strval($user['Processing_value_four'] ?? '');
    if (strpos($__pv4x, 'extdis|') === 0) {
        update("user", "Processing_value_four", "0", "id", $from_id);
        $__dp = explode('|', $__pv4x);
        if (count($__dp) >= 5 && $__dp[2] === strval($codeproduct) && $__dp[4] === strval($nameloc['username'] ?? '')
            && intval($__dp[3]) >= 0 && intval($__dp[3]) <= $__price_ext) {
            $__rsv_ok = false;
            try {
                $__rsv = $pdo->prepare("UPDATE DiscountSell SET usedDiscount = CAST(usedDiscount AS SIGNED) + 1 WHERE codeDiscount = ? AND CAST(usedDiscount AS SIGNED) < CAST(limitDiscount AS SIGNED) AND (expire_at = 0 OR expire_at > UNIX_TIMESTAMP())");
                $__rsv->execute([$__dp[1]]);
                $__rsv_ok = $__rsv->rowCount() > 0;
            } catch (Throwable $e) {
                $__rsv_ok = false;
            }
            if (!$__rsv_ok) {
                @flock($__lock_fp, LOCK_UN);
                @fclose($__lock_fp);
                @unlink($__lock_path);
                sendmessage($from_id, $textbotlang['users']['Discount']['erorrlimit'], $keyboard, 'HTML');
                return;
            }
            $__price_ext = intval($__dp[3]);
            $__ext_dc = $__dp[1];
        }
    }
    // موجودی را زنده از دیتابیس بخوان (نه از کش ابتدای ریکوئست)
    $__bal_row = select("user", "Balance", "id", $from_id, "select");
    $__bal_now = is_array($__bal_row) ? intval($__bal_row['Balance'] ?? 0) : intval($__bal_row);

    if ($__bal_now < $__price_ext) {
        $__ext_dc_carry = $__ext_dc;
        $__ext_dc_release();
        @flock($__lock_fp, LOCK_UN);
        @fclose($__lock_fp);
        @unlink($__lock_path);
        if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
            sendmessage($from_id, getEditableBotText('msg_deposit_closed', $textbotlang['users']['Balance']['deposit_closed']), $keyboard, 'HTML');
            step('home', $from_id);
            return;
        }
        $Balance_prim = $__price_ext - $__bal_now;
        if ($Balance_prim < getDepositLimits()['min']) {
            sendmessage($from_id, msgShortfallBelowMin('extend', $Balance_prim), (function_exists('botShortfallMinKeyboard') ? botShortfallMinKeyboard() : $keyboard), 'HTML');
            step('home', $from_id);
            return;
        }
        // قصد تمدید بعد از پرداخت
        $ext_user = strval($nameloc['username'] ?? '');
        $ext_code = strval($codeproduct ?? '');
        // نسخه 2.6.137: مبلغ نهایی (با تخفیف وفاداری، + کد تخفیف دستی در صورت وجود) همیشه در رشته قفل شود
        // تا هنگام تأیید رسید دوباره محاسبه نشود (ممکن است سطح وفاداری کاربر در این فاصله تغییر کرده باشد)
        update("user", "Processing_value_tow", "extendafterpay|" . $ext_user . "|" . $ext_code . "|" . $__price_ext . "|" . $__ext_dc_carry, "id", $from_id);
        update("user", "Processing_value_one", $ext_code, "id", $from_id);
        update("user", "Processing_value", $Balance_prim, "id", $from_id);
        if (function_exists('presentPaymentMethods')) {
            presentPaymentMethods($from_id, $textbotlang['users']['sell']['None-credit'] . (function_exists('botShortfallLine') ? botShortfallLine($Balance_prim) : '') . "\n\n" . ($textbotlang['users']['Balance']['selectPatment'] ?? '💵 روش پرداخت را انتخاب کنید'), $message_id);
        } else {
            sendmessage($from_id, $textbotlang['users']['sell']['None-credit'], $step_payment, 'HTML');
            step('get_step_payment', $from_id);
        }
        return;
    }

    // کسر اتمیک موجودی — اگر همزمان دو درخواست بیاید فقط یکی موفق می‌شود
    $Balance_Low_user = null;
    try {
        $__ded = $pdo->prepare("UPDATE user SET Balance = Balance - :p WHERE id = :id AND CAST(Balance AS SIGNED) >= :p2");
        $__ded->execute([':p' => $__price_ext, ':id' => $from_id, ':p2' => $__price_ext]);
        // نسخه 2.6.9: تمدید رایگان (کد تخفیف ۱۰۰٪) — UPDATE با مبلغ صفر ردیفی تغییر نمی‌دهد و rowCount صفر است
        if ($__price_ext > 0 && $__ded->rowCount() < 1) {
            $__ext_dc_release();
            @flock($__lock_fp, LOCK_UN);
            @fclose($__lock_fp);
            @unlink($__lock_path);
            sendmessage($from_id, $textbotlang['users']['busy_or_balance'] ?? "⏳ امکان انجام همزمان نیست یا موجودی کافی نیست.", $keyboard, 'HTML');
            return;
        }
        $__bal_after = select("user", "Balance", "id", $from_id, "select");
        $Balance_Low_user = is_array($__bal_after) ? intval($__bal_after['Balance'] ?? 0) : intval($__bal_after);
    } catch (Throwable $e) {
        // fallback غیراتمیک (نباید در حالت عادی برسد)
        $Balance_Low_user = $__bal_now - $__price_ext;
        update("user", "Balance", $Balance_Low_user, "id", $from_id);
    }

    $usernamepanel = $nameloc['username'];
    if (function_exists('logWalletTx')) {
        logWalletTx($from_id, 'renew', $__price_ext, $Balance_Low_user, 'تمدید سرویس: ' . ($usernamepanel ?? ($nameloc['username'] ?? '')) . ($__ext_dc !== '' ? ' (کد تخفیف ' . $__ext_dc . ')' : ''));
    }
    // نسخه 2.6.62: گزارش جدای کد تخفیف تمدید حذف شد (کد در گزارش «تمدید سرویس» می‌آید)
    if (function_exists('recordSale')) {
        recordSale($from_id, $__price_ext, 'renew', $usernamepanel ?? ($nameloc['username'] ?? null), $nameloc['id_invoice'] ?? null);
    }
    // دکمه تأیید را غیرفعال کن تا دوباره زده نشود
    if (!empty($message_id)) {
        Editmessagetext($from_id, $message_id, "⏳ در حال تمدید سرویس <code>{$usernamepanel}</code> ...", json_encode(['inline_keyboard' => []]));
    }
    // نسخه 2.6.94: عملیات پنل تمدید (کیف پول) در try/catch تا در صورت خطا پول کسرشده برگردد
    try {
    $ManagePanel->ResetUserDataUsage($nameloc['Service_location'], $user['Processing_value']);
    if (($marzban_list_get['type'] == "marzban" || $marzban_list_get['type'] == "pasarguard")) {
        if (intval($product['Service_time']) == 0) {
            $newDate = 0;
        } else {
            $date = strtotime("+" . $product['Service_time'] . "day");
            $newDate = strtotime(date("Y-m-d H:i:s", $date));
        }
        $data_limit = intval($product['Volume_constraint']) * pow(1024, 3);
        $datam = array(
            "expire" => $newDate,
            "data_limit" => $data_limit
        );
        $ManagePanel->Modifyuser($user['Processing_value'], $nameloc['Service_location'], $datam);
    } elseif ($marzban_list_get['type'] == "marzneshin") {
        if (intval($product['Service_time']) == 0) {
            $newDate = 0;
        } else {
            $date = strtotime("+" . $product['Service_time'] . "day");
            $newDate = strtotime(date("Y-m-d H:i:s", $date));
        }
        $data_limit = intval($product['Volume_constraint']) * pow(1024, 3);
        $datam = array(
            "expire_date" => $newDate,
            "data_limit" => $data_limit
        );
        $ManagePanel->Modifyuser($user['Processing_value'], $nameloc['Service_location'], $datam);
    } elseif ($marzban_list_get['type'] == "x-ui_single") {
        $date = strtotime("+" . $product['Service_time'] . "day");
        $newDate = strtotime(date("Y-m-d H:i:s", $date)) * 1000;
        $data_limit = intval($product['Volume_constraint']) * pow(1024, 3);
        $config = array(
            'settings' => json_encode(
                array(
                    'clients' => array(
                        array(
                            "totalGB" => $data_limit,
                            "expiryTime" => $newDate,
                            "enable" => true,
                        )
                    ),
                )
            ),
        );
        $ManagePanel->Modifyuser($user['Processing_value'], $nameloc['Service_location'], $config);
    } elseif ($marzban_list_get['type'] == "alireza") {
        $date = strtotime("+" . $product['Service_time'] . "day");
        $newDate = strtotime(date("Y-m-d H:i:s", $date)) * 1000;
        $data_limit = intval($product['Volume_constraint']) * pow(1024, 3);
        $config = array(
            'id' => intval($marzban_list_get['inboundid']),
            'settings' => json_encode(
                array(
                    'clients' => array(
                        array(
                            "totalGB" => $data_limit,
                            "expiryTime" => $newDate,
                            "enable" => true,
                        )
                    ),
                )
            ),
        );
        $ManagePanel->Modifyuser($user['Processing_value'], $nameloc['Service_location'], $config);
    } elseif ($marzban_list_get['type'] == "s_ui") {
        $date = strtotime("+" . $product['Service_time'] . "day");
        $newDate = strtotime(date("Y-m-d H:i:s", $date));
        $data_limit = intval($product['Volume_constraint']) * pow(1024, 3);
        $config = array(
            "volume" => $data_limit,
            "expiry" => $newDate,
            "enable" => true,
        );
        $ManagePanel->Modifyuser($user['Processing_value'], $nameloc['Service_location'], $config);
    } elseif ($marzban_list_get['type'] == "wgdashboard") {
        $usernamepanel = $nameloc['username'];
        $namepanel = $nameloc['Service_location'];
        allowAccessPeers($namepanel, $usernamepanel);
        $datauser = get_userwg($usernamepanel, $namepanel);
        $count = 0;
        foreach ($datauser['jobs'] as $jobsvolume) {
            if ($jobsvolume['Field'] == "date") {
                break;
            }
            $count += 1;
        }
        $datam = array(
            "Job" => $datauser['jobs'][$count],
        );
        deletejob($namepanel, $datam);
        $count = 0;
        foreach ($datauser['jobs'] as $jobsvolume) {
            if ($jobsvolume['Field'] == "total_data") {
                break;
            }
            $count += 1;
        }
        $datam = array(
            "Job" => $datauser['jobs'][$count],
        );
        deletejob($namepanel, $datam);

        if (intval($product['Service_time']) == 0) {
            $newDate = 0;
        } else {
            $date = strtotime("+" . $product['Service_time'] . "day");
            $newDate = strtotime(date("Y-m-d H:i:s", $date));
        }
        if ($newDate != 0) {
            $newDate = date("Y-m-d H:i:s", $newDate);
            setjob($namepanel, "date", $newDate, $datauser['id']);
        }
        setjob($namepanel, "total_data", $product['Volume_constraint'], $datauser['id']);
    }
    } catch (Throwable $e_ext_panel) {
        // نسخه 2.6.94: خطای پنل در تمدید کیف پول — پول کسرشده را برگردان تا کاربر بدون سرویس تمدیدشده پول از دست نداده باشد
        if (function_exists('atomicAddBalance')) {
            atomicAddBalance($from_id, $__price_ext);
        } else {
            $__br_ext = select("user", "Balance", "id", $from_id, "select");
            $__bv_ext = is_array($__br_ext) ? intval($__br_ext['Balance'] ?? 0) : intval($__br_ext);
            update("user", "Balance", $__bv_ext + $__price_ext, "id", $from_id);
        }
        if (isset($__ext_dc_release) && is_callable($__ext_dc_release)) {
            $__ext_dc_release();
        }
        if (isset($__lock_fp) && is_resource($__lock_fp)) {
            @flock($__lock_fp, LOCK_UN);
            @fclose($__lock_fp);
        }
        if (!empty($__lock_path) && is_file($__lock_path)) {
            @unlink($__lock_path);
        }
        if (function_exists('botLogException')) {
            botLogException($e_ext_panel, 'renew');
        } else {
            error_log('extend wallet panel fail: ' . $e_ext_panel->getMessage());
        }
        sendmessage($from_id, "❌ تمدید با خطا مواجه شد. مبلغ تمدید به کیف پول برگشت.\nاز «سرویسهای من» دوباره تلاش کنید.", $keyboard, 'HTML');
        return;
    }
    $keyboardextendfnished = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['status']['backlist'], 'callback_data' => "backorder"],
            ],
            [
                ['text' => $textbotlang['users']['status']['backservice'], 'callback_data' => "product_" . $usernamepanel],
            ]
        ]
    ]);
    // نسخه 2.6.117: گزارش کانال تمدید باید مبلغ واقعا کسرشده (با تخفیف وفاداری/کد) را نشان دهد، نه قیمت خام محصول
    $priceproductformat = number_format(intval($__price_ext));
    $balanceformatsell = number_format(intval(select("user", "Balance", "id", $from_id, "select")['Balance'] ?? 0));
    update("invoice", "Status", "active", "id_invoice", $nameloc['id_invoice']);
    // ریست تاریخ فروش برای محاسبه صحیح ایموجی/انقضا بعد از تمدید
    try {
        $__ts_now = date('Y-m-d H:i:s');
        update("invoice", "time_sell", $__ts_now, "id_invoice", $nameloc['id_invoice']);
        if (!empty($product['Service_time'])) {
            update("invoice", "Service_time", $product['Service_time'], "id_invoice", $nameloc['id_invoice']);
        }
        if (!empty($product['name_product'])) {
            update("invoice", "name_product", $product['name_product'], "id_invoice", $nameloc['id_invoice']);
        }
        if (isset($product['price_product']) && $product['price_product'] !== '') {
            update("invoice", "price_product", $product['price_product'], "id_invoice", $nameloc['id_invoice']);
        }
        if (!empty($product['Volume_constraint'])) {
            update("invoice", "Volume", $product['Volume_constraint'], "id_invoice", $nameloc['id_invoice']);
        }
    } catch (Throwable $e_ts) {
        if (function_exists('botLogException')) {
            botLogException($e_ts, 'renew');
        }
    }
    if (function_exists('resetSmartCronWarnings')) {
        resetSmartCronWarnings($nameloc['username'], $nameloc['Service_location']);
    }
    if (isset($__lock_fp) && is_resource($__lock_fp)) {
        @flock($__lock_fp, LOCK_UN);
        @fclose($__lock_fp);
    }
    if (!empty($__lock_path) && is_file($__lock_path)) {
        @unlink($__lock_path);
    }
    // نسخه 2.6.10: پیام «در حال تمدید» به پیام کامل موفقیت تبدیل می‌شود (نه پیام جدا)
    $__done_txt = function_exists('botRenewDoneText')
        ? botRenewDoneText($usernamepanel, $product, $__price_ext, $Balance_Low_user, $__ext_dc ?? '')
        : $textbotlang['users']['extend']['thanks'];
    $__done_ok = false;
    if (!empty($message_id)) {
        $__done_r = Editmessagetext($from_id, $message_id, $__done_txt, $keyboardextendfnished);
        $__done_ok = is_array($__done_r) && !empty($__done_r['ok']);
    }
    if (!$__done_ok) {
        sendmessage($from_id, $__done_txt, $keyboardextendfnished, 'HTML');
    }
    // recordSale تمدید قبلاً در ابتدای مسیر ثبت شده — از ثبت تکراری جلوگیری می‌شود

    $tg_name = $user['username'] ?? ($username ?? '');
    $active_svc_ext = function_exists('countUserActiveServices') ? countUserActiveServices($from_id) : 0;
    // نسخه 2.6.124: خط سطح وفاداری زیر سرویس فعال در گزارش کانال تمدید هم (مثل گزارش خرید)
    $__loy_line_ext_rpt = (function_exists('botLoyaltyAccountLine')) ? botLoyaltyAccountLine($from_id, true) : '';
    $text_report = sprintf($textbotlang['Admin']['Report']['extend'], $nameloc['username'], $priceproductformat, $product['name_product'], $from_id, $tg_name, $active_svc_ext . $__loy_line_ext_rpt, $nameloc['Service_location'], $balanceformatsell);
    // نسخه 2.6.54: کد تخفیف تمدید (کیف پول) در گزارش کانال
    if (!empty($__ext_dc) && function_exists('botReceiptDiscountLine')) {
        $text_report .= "\n" . botReceiptDiscountLine('extdis|' . $__ext_dc);
    }
    if (function_exists('sendChannelReport')) { sendChannelReport('rpt_extend', $text_report); }
    elseif (isset($setting['Channel_Report']) && strlen($setting['Channel_Report']) > 0) {
        sendmessage($setting['Channel_Report'], $text_report, null, 'HTML');
    }
    // نسخه 2.6.58: پورسانت معرف از تمدید (کیف پول)
    if (function_exists('botPayRenewCommission')) {
        botPayRenewCommission($from_id, $__price_ext, $nameloc['username'] ?? '');
    }
} elseif (preg_match('/changelink_(\w+)/', $datain, $dataget)) {
    $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    $keyboardchange = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['changelink']['confirm'], 'callback_data' => "confirmchange_" . $username],
            ],
            [
                ['text' => $textbotlang['users']['status']['backservice'], 'callback_data' => "product_" . $username],
            ]
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['users']['changelink']['warnchange'], $keyboardchange);
} elseif (preg_match('/confirmchange_(\w+)/', $datain, $dataget)) {
    $usernameconfig = $dataget[1];
    $nameloc = select("invoice", "*", "username", $usernameconfig, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $ManagePanel->Revoke_sub($marzban_list_get['name_panel'], $usernameconfig);
    $keyboardchange = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['status']['backservice'], 'callback_data' => "product_" . $usernameconfig],
            ]
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['users']['changelink']['confirmed'], $keyboardchange);
} elseif (preg_match('/toggleserv_(\w+)/', $datain, $dataget)) {
    $usernameconfig = $dataget[1];
    $nameloc = select("invoice", "*", "username", $usernameconfig, "select");
    if ($nameloc == false || intval($nameloc['id_user']) !== intval($from_id)) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['togglestatus']['notowner'],
            'show_alert' => true,
        ]);
        return;
    }
    $invStatus = strtolower(trim(strval(isset($nameloc['Status']) ? $nameloc['Status'] : (isset($nameloc['status']) ? $nameloc['status'] : ''))));
    // active + اخطار/اتمام + disabled/disabledn (بعد از غیرفعال‌سازی یا sync پنل)
    $__toggle_ok_status = ['active', 'end_of_time', 'end_of_volume', 'sendedwarn', 'disabled', 'disabledn', 'inactive', 'deactive'];
    if ($invStatus !== '' && !in_array($invStatus, $__toggle_ok_status, true)) {
        // unpaid / delete و مشابه: اجازه نده
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['togglestatus']['notallowed'],
            'show_alert' => true,
        ]);
        return;
    }
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    if ($marzban_list_get == false || in_array($marzban_list_get['type'], ['mikrotik', 'wgdashboard'])) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['togglestatus']['notallowed'],
            'show_alert' => true,
        ]);
        return;
    }
    $DataUserOut = $ManagePanel->DataUser($marzban_list_get['name_panel'], $usernameconfig);
    if (!is_array($DataUserOut) || ($DataUserOut['status'] ?? '') === 'Unsuccessful') {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['togglestatus']['error'],
            'show_alert' => true,
        ]);
        return;
    }
    $cur = $DataUserOut['status'] ?? 'active';
    if (in_array($cur, ['expired', 'limtied', 'limited'])) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['togglestatus']['notallowed'],
            'show_alert' => true,
        ]);
        return;
    }
    $ptype = $marzban_list_get['type'];
    $enabled_now = false;
    if (in_array($ptype, ['marzban', 'pasarguard', 'marzneshin'])) {
        $newstatus = ($cur === 'disabled') ? 'active' : 'disabled';
        $ManagePanel->Modifyuser($usernameconfig, $marzban_list_get['name_panel'], ['status' => $newstatus]);
        $enabled_now = ($newstatus === 'active');
    } elseif (in_array($ptype, ['x-ui_single', 'alireza'])) {
        $new_enable = ($cur === 'disabled') ? true : false;
        $config = [
            'settings' => json_encode([
                'clients' => [[
                    'enable' => $new_enable,
                ]],
            ]),
        ];
        $ManagePanel->Modifyuser($usernameconfig, $marzban_list_get['name_panel'], $config);
        $enabled_now = $new_enable;
    } elseif ($ptype == 's_ui') {
        $new_enable = ($cur === 'disabled') ? true : false;
        $ManagePanel->Modifyuser($usernameconfig, $marzban_list_get['name_panel'], ['enable' => $new_enable]);
        $enabled_now = $new_enable;
    } else {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => $textbotlang['users']['togglestatus']['notallowed'],
            'show_alert' => true,
        ]);
        return;
    }
    // فاکتور: با فعال‌سازی → active؛ با غیرفعال‌سازی Status را active نگه دار
    // تا سرویس از «سرویس‌های من» حذف نشود (لیست فقط active/end_*/sendedwarn را نشان می‌دهد)
    if (!empty($nameloc['id_invoice'])) {
        if ($enabled_now) {
            update('invoice', 'Status', 'active', 'id_invoice', $nameloc['id_invoice']);
        } else {
            // عمداً disabled نمی‌نویسیم تا از لیست نپرد
            if (in_array($invStatus, ['disabled', 'disabledn', 'inactive', 'deactive'], true)) {
                update('invoice', 'Status', 'active', 'id_invoice', $nameloc['id_invoice']);
            }
        }
    }
    $msg = $enabled_now
        ? $textbotlang['users']['togglestatus']['enabled_ok']
        : $textbotlang['users']['togglestatus']['disabled_ok'];
    $keyboardchange = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['status']['backservice'], 'callback_data' => "product_" . $usernameconfig],
            ]
        ]
    ]);
    Editmessagetext($from_id, $message_id, $msg, $keyboardchange);
} elseif (preg_match('/Extra_volume_(\w+)/', $datain, $dataget)) {
    if (function_exists('isExtraVolumeEnabled') && !isExtraVolumeEnabled()) {
        sendmessage($from_id, $textbotlang['users']['Extra_volume']['disabled'], $keyboard, 'HTML');
        return;
    }

    $username = $dataget[1];
    // فقط وقتی حجم سرویس تمام شده (limited)
    $__inv_ev = select("invoice", "*", "username", $username, "select");
    if (!$__inv_ev || !is_array($__inv_ev) || strval($__inv_ev['id_user'] ?? '') !== strval($from_id)) {
        sendmessage($from_id, $textbotlang['users']['status']['error'] ?? 'خطا', (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    $__du_ev = $ManagePanel->DataUser($__inv_ev['Service_location'], $username);
    $__st_ev = is_array($__du_ev) ? strval($__du_ev['status'] ?? '') : '';
    if (!in_array($__st_ev, ['active', 'limited', 'on_hold'], true)) {
        sendmessage($from_id, '❌ در این وضعیت امکان خرید حجم اضافه نیست.', $keyboard, 'HTML');
        return;
    }
    update("user", "Processing_value", $username, "id", $from_id);
    $textextra = " .";
    sendmessage($from_id, sprintf($textbotlang['users']['Extra_volume']['VolumeValue'], $setting['Extra_volume']), $backuser, 'HTML');
    step('getvolumeextra', $from_id);
} elseif ($user['step'] == "getvolumeextra") {
    // نسخه 2.3.4: ارقام فارسی/عربی قبول شود
    if (isset($text) && is_string($text) && function_exists('botNormalizeDigits')) {
        $text = trim(botNormalizeDigits($text));
    }
    if (!is_string($text) || !ctype_digit($text)) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['Invalidvolume'], $backuser, 'HTML');
        return;
    }
    if ($text < 1) {
        sendmessage($from_id, $textbotlang['users']['Extra_volume']['invalidprice'], $backuser, 'HTML');
        return;
    }
    $priceextra = $text;
    $keyboardsetting = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['Extra_volume']['extracheck'], 'callback_data' => 'confirmaextra_' . $text],
            ]
        ]
    ]);
    $priceextra = number_format($priceextra * $setting['Extra_volume']);
    $setting['Extra_volume'] = number_format($setting['Extra_volume']);
    $textextra = sprintf($textbotlang['users']['Extra_volume']['invoiceExtraVolume'], $setting['Extra_volume'], $priceextra, $text);
    sendmessage($from_id, $textextra, $keyboardsetting, 'HTML');
    step('home', $from_id);
} elseif (preg_match('/confirmaextra_(\w+)/', $datain, $dataget)) {
    $volume = $dataget[1];
    $price_extra = intval($setting['Extra_volume']) * intval($volume);
    Editmessagetext($from_id, $message_id, $text_callback, json_encode(['inline_keyboard' => []]));
    $nameloc = select("invoice", "*", "username", $user['Processing_value'], "select");
    if ($nameloc == false) {
        sendmessage($from_id, $textbotlang['users']['status']['error'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : null), 'html');
        return;
    }
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    if ($marzban_list_get == false) {
        sendmessage($from_id, $textbotlang['users']['status']['error'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : null), 'html');
        return;
    }

    $__extra_lock = null;
    $Balance_Low_user = null;
    if (intval($setting['Extra_volume']) != 0 && $price_extra > 0) {
        $__extra_lock = function_exists('paymentAcquireLock') ? paymentAcquireLock($from_id, 'extra') : true;
        if ($__extra_lock === null) {
            sendmessage($from_id, $textbotlang['users']['busy_request'] ?? "⏳ درخواست قبلی در حال انجام است. چند لحظه صبر کنید.", $keyboard, 'HTML');
            return;
        }
        $__bal_row = select("user", "Balance", "id", $from_id, "select");
        $__bal_now = is_array($__bal_row) ? intval($__bal_row['Balance'] ?? 0) : intval($user['Balance'] ?? 0);
        if ($__bal_now < $price_extra) {
            if (function_exists('paymentReleaseLock') && is_array($__extra_lock)) {
                paymentReleaseLock($__extra_lock);
            }
            if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
                sendmessage($from_id, getEditableBotText('msg_deposit_closed', $textbotlang['users']['Balance']['deposit_closed']), $keyboard, 'HTML');
                step('home', $from_id);
                return;
            }
            $Balance_prim = $price_extra - $__bal_now;
            if ($Balance_prim < getDepositLimits()['min']) {
                sendmessage($from_id, msgShortfallBelowMin('extra', $Balance_prim), (function_exists('botShortfallMinKeyboard') ? botShortfallMinKeyboard() : $keyboard), 'HTML');
                step('home', $from_id);
                return;
            }
            update("user", "Processing_value", $Balance_prim, "id", $from_id);
            if (function_exists('presentPaymentMethods')) {
                presentPaymentMethods($from_id, $textbotlang['users']['sell']['None-credit'] . (function_exists('botShortfallLine') ? botShortfallLine($Balance_prim) : '') . "\n\n" . ($textbotlang['users']['Balance']['selectPatment'] ?? '💵 روش پرداخت را انتخاب کنید'), $message_id);
            } else {
                sendmessage($from_id, $textbotlang['users']['sell']['None-credit'], $step_payment, 'HTML');
                step('get_step_payment', $from_id);
            }
            return;
        }
        $Balance_Low_user = function_exists('atomicDeductBalance')
            ? atomicDeductBalance($from_id, $price_extra)
            : false;
        if ($Balance_Low_user === false) {
            if (function_exists('paymentReleaseLock') && is_array($__extra_lock)) {
                paymentReleaseLock($__extra_lock);
            }
            sendmessage($from_id, $textbotlang['users']['busy_or_balance'] ?? "⏳ امکان انجام همزمان نیست یا موجودی کافی نیست.", $keyboard, 'HTML');
            return;
        }
        if (function_exists('logWalletTx')) {
            logWalletTx($from_id, 'extra_volume', intval($price_extra), $Balance_Low_user, 'خرید حجم اضافه: ' . ($nameloc['username'] ?? ''));
        }
        if (function_exists('recordSale')) {
            recordSale($from_id, $price_extra, 'extra_volume', $nameloc['username'] ?? ($user['Processing_value'] ?? null), $nameloc['id_invoice'] ?? null);
        }
    }
    $DataUserOut = $ManagePanel->DataUser($marzban_list_get['name_panel'], $user['Processing_value']);
    $data_limit = $DataUserOut['data_limit'] + ($volume * pow(1024, 3));
    if (($marzban_list_get['type'] == "marzban" || $marzban_list_get['type'] == "pasarguard")) {
        $datam = array(
            "data_limit" => $data_limit
        );
    } elseif ($marzban_list_get['type'] == "marzneshin") {
        $datam = array(
            "data_limit" => $data_limit
        );
    } elseif ($marzban_list_get['type'] == "x-ui_single") {
        $datam = array(
            'settings' => json_encode(
                array(
                    'clients' => array(
                        array(
                            "totalGB" => $data_limit,
                        )
                    ),
                )
            ),
        );
    } elseif ($marzban_list_get['type'] == "alireza") {
        $datam = array(
            'id' => intval($marzban_list_get['inboundid']),
            'settings' => json_encode(
                array(
                    'clients' => array(
                        array(
                            "totalGB" => $data_limit,
                        )
                    ),
                )
            ),
        );
    } elseif ($marzban_list_get['type'] == "s_ui") {
        $datam = array(
            "volume" => $data_limit,
        );
    } elseif ($marzban_list_get['type'] == "wgdashboard") {
        $data_limit = ($DataUserOut['data_limit'] / pow(1024, 3)) + ($volume / $setting['Extra_volume']);
        $datauser = get_userwg($nameloc['username'], $nameloc['Service_location']);
        $count = 0;
        foreach ($datauser['jobs'] as $jobsvolume) {
            if ($jobsvolume['Field'] == "total_data") {
                break;
            }
            $count += 1;
        }
        allowAccessPeers($nameloc['Service_location'], $nameloc['username']);
        if (isset($datauser['jobs'][$count])) {
            $datam = array(
                "Job" => $datauser['jobs'][$count],
            );
            deletejob($nameloc['Service_location'], $datam);
        } else {
            ResetUserDataUsagewg($datauser['id'], $nameloc['Service_location']);
        }
        setjob($nameloc['Service_location'], "total_data", $data_limit, $datauser['id']);
    }
    $ManagePanel->Modifyuser($nameloc['username'], $marzban_list_get['name_panel'], $datam);
    $keyboardextrafnished = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['status']['backservice'], 'callback_data' => "product_" . $user['Processing_value']],
            ]
        ]
    ]);
    if (function_exists('resetSmartCronWarnings')) {
        // فقط سطح حجم را صفر می‌کنیم؛ زمان را دست نمی‌زنیم — یا همه هشدارها
        resetSmartCronWarnings($nameloc['username'], $nameloc['Service_location']);
    }
    if (function_exists('paymentReleaseLock') && isset($__extra_lock) && is_array($__extra_lock)) {
        paymentReleaseLock($__extra_lock);
    }
    sendmessage($from_id, $textbotlang['users']['Extra_volume']['extraadded'], $keyboardextrafnished, 'HTML');
    $volumes = $volume;
    $price_extra_fmt = number_format($price_extra);
    $bal_after = select("user", "Balance", "id", $from_id, "select");
    $bal_after = is_array($bal_after) ? ($bal_after['Balance'] ?? $bal_after) : $bal_after;
    $tg_user = $username ?? ($user['username'] ?? '');
    // recordSale حجم اضافه قبلاً ثبت شده — جلوگیری از ردیف تکراری در sales_ledger
    $text_report = sprintf(
        $textbotlang['Admin']['Report']['Extra_volume'],
        $from_id,
        $nameloc['username'],
        $volumes,
        $price_extra_fmt,
        $nameloc['Service_location'],
        $tg_user,
        number_format(intval($bal_after))
    );
    if (function_exists('sendChannelReport')) {
        sendChannelReport('rpt_extra_volume', $text_report);
    } elseif (isset($setting['Channel_Report']) && strlen($setting['Channel_Report']) > 0) {
        sendmessage($setting['Channel_Report'], $text_report, null, 'HTML');
    }
} elseif (preg_match('/removeserviceuserco-(\w+)/', $datain, $dataget)) {
    $username = $dataget[1];
    // بازگشت وجه فقط برای وضعیت فعال یا غیرفعال
    $__inv_rf = select("invoice", "*", "username", $username, "select");
    if (!$__inv_rf || !is_array($__inv_rf) || strval($__inv_rf['id_user'] ?? '') !== strval($from_id)) {
        sendmessage($from_id, $textbotlang['users']['status']['error'] ?? 'خطا', (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    $__du_rf = $ManagePanel->DataUser($__inv_rf['Service_location'], $username);
    $__st_rf = is_array($__du_rf) ? strval($__du_rf['status'] ?? '') : '';
    if (!in_array($__st_rf, ['active', 'disabled', 'on_hold'], true)) {
        sendmessage($from_id, '❌ درخواست بازگشت وجه فقط برای سرویس فعال یا غیرفعال امکان‌پذیر است.', $keyboard, 'HTML');
        return;
    }

    $nameloc = select("invoice", "*", "username", $username, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $DataUserOut = $ManagePanel->DataUser($marzban_list_get['name_panel'], $username);
    // expired/limited قبلاً در گارد بالا رد شده‌اند؛ disabled مجاز است
    if (isset($DataUserOut['status']) && in_array($DataUserOut['status'], ["expired", "limited"], true)) {
        sendmessage($from_id, $textbotlang['users']['status']['notusername'], null, 'html');
        return;
    }
    $requestcheck = select("cancel_service", "*", "username", $username, "count");
    if ($requestcheck != 0) {
        sendmessage($from_id, $textbotlang['users']['status']['errorexits'], null, 'html');
        return;
    }
    $confirmremove = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['status']['RequestRemove'], 'callback_data' => "confirmremoveservices-$username"],
            ],
        ]
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['users']['status']['descriptions_removeservice'], $confirmremove);
} elseif (preg_match('/removebyuser-(\w+)/', $datain, $dataget)) {
    $username = $dataget[1];
    $nameloc = select("invoice", "*", "username", $username, "select");
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $ManagePanel->RemoveUser($nameloc['Service_location'], $nameloc['username']);
    update('invoice', 'status', 'removebyuser', 'id_invoice', $nameloc['id_invoice']);
    $tetremove = sprintf(
        $textbotlang['Admin']['Report']['NotifRemoveByUser'],
        $nameloc['username'],
        $nameloc['id_user'],
        $nameloc['Service_location']
    );
    if (function_exists('sendChannelReport')) {
        sendChannelReport('rpt_remove_user', $tetremove);
    } elseif (strlen($setting['Channel_Report'] ?? '') > 0) {
        telegram('sendmessage', [
            'chat_id' => $setting['Channel_Report'],
            'text' => $tetremove,
            'parse_mode' => "HTML"
        ]);
    }
    deletemessage($from_id, $message_id);
    sendmessage($from_id, $textbotlang['users']['status']['RemovedService'], null, 'html');
} elseif (preg_match('/confirmremoveservices-(\w+)/', $datain, $dataget)) {
    $usernamepanel = $dataget[1];
    // فقط برای همین فاکتور/یوزرنیم یک درخواست مجاز است (سرویس‌های دیگر آزاد)
    $exists_this = select("cancel_service", "*", "username", $usernamepanel, "count");
    if (intval($exists_this) > 0) {
        sendmessage($from_id, $textbotlang['users']['status']['errorexits'] ?? '❌ برای این سرویس قبلاً درخواست بازگشت وجه ثبت شده است.', null, 'HTML');
        return;
    }
    $nameloc = select("invoice", "*", "username", $usernamepanel, "select");
    if (!$nameloc || !is_array($nameloc)) {
        sendmessage($from_id, $textbotlang['users']['status']['usernotfound'] ?? 'سرویس یافت نشد.', (function_exists('botErrorKeyboard') ? botErrorKeyboard() : null), 'HTML');
        return;
    }
    // اطمینان از مالکیت فاکتور
    if (strval($nameloc['id_user'] ?? '') !== strval($from_id) && !in_array($from_id, $admin_ids ?? [])) {
        sendmessage($from_id, '❌ این سرویس متعلق به شما نیست.', null, 'HTML');
        return;
    }
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
    $stmt = $connect->prepare("INSERT IGNORE INTO cancel_service (id_user, username,description,status) VALUES (?, ?, ?, ?)");
    $descriptions = "0";
    $Status = "waiting";
    $stmt->bind_param("ssss", $from_id, $usernamepanel, $descriptions, $Status);
    $stmt->execute();
    $stmt->close();
    $DataUserOut = $ManagePanel->DataUser($marzban_list_get['name_panel'], $usernamepanel);
    #-------------status----------------#
    $status = $DataUserOut['status'];
    if (isset($nameloc) && is_array($nameloc) && function_exists('syncInvoiceStatusFromPanel')) {
        syncInvoiceStatusFromPanel($nameloc, $status);
    }
    $__status_map = [
        'active' => $textbotlang['users']['status']['active'],
        'limited' => $textbotlang['users']['status']['limited'],
        'disabled' => $textbotlang['users']['status']['disabled'],
        'expired' => $textbotlang['users']['status']['expired'],
        'on_hold' => $textbotlang['users']['status']['onhold'],
    ];
    $status_var = $__status_map[$status] ?? ($status !== '' && $status !== null ? strval($status) : ($textbotlang['users']['status']['disabled'] ?? 'نامشخص'));
    #--------------[ expire ]---------------#
    $expirationDate = $DataUserOut['expire'] ? jdate('l Y/m/d', $DataUserOut['expire']) : $textbotlang['users']['status']['Unlimited'];
    #-------------[ data_limit ]----------------#
    $LastTraffic = $DataUserOut['data_limit'] ? formatBytes($DataUserOut['data_limit']) : $textbotlang['users']['status']['Unlimited'];
    #---------------[ RemainingVolume ]--------------#
    $output = $DataUserOut['data_limit'] - $DataUserOut['used_traffic'];
    $RemainingVolume = $DataUserOut['data_limit'] ? formatBytes($output) : $textbotlang['users']['unlimited'];
    #---------------[ used_traffic ]--------------#
    $usedTrafficGb = $DataUserOut['used_traffic'] ? formatBytes($DataUserOut['used_traffic']) : $textbotlang['users']['status']['Notconsumed'];
    #--------------[ day ]---------------#
    $timeDiff = $DataUserOut['expire'] - time();
    $day = $DataUserOut['expire'] ? floor($timeDiff / 86400) . ' ' . $textbotlang['users']['status']['day'] : $textbotlang['users']['status']['Unlimited'];
    #-----------------------------#
    // مبلغ پرداختی از فاکتور (و در صورت خالی بودن از جدول محصول)
    $paid_raw = $nameloc['price_product'] ?? ($nameloc['price'] ?? 0);
    if (is_string($paid_raw)) {
        $paid_raw = str_replace([',', ' ', 'تومان', 'تومن'], '', $paid_raw);
    }
    $paid_int = intval($paid_raw);
    $prod_name = strval($nameloc['name_product'] ?? '');
    if ($paid_int <= 0 && $prod_name !== '') {
        $prod_row = select("product", "*", "name_product", $prod_name, "select");
        if (is_array($prod_row) && isset($prod_row['price_product'])) {
            $paid_int = intval(str_replace([',', ' '], '', strval($prod_row['price_product'])));
        }
    }
    $paid_fmt = number_format($paid_int);
    $prod_safe = htmlspecialchars($prod_name, ENT_QUOTES, 'UTF-8');
    $price_block = "💰 <b>مبلغ پرداختی کاربر برای این سرویس:</b> <code>{$paid_fmt}</code> تومان";
    if ($prod_safe !== '') {
        $price_block .= "\n📦 محصول: <b>{$prod_safe}</b>";
    }
    $textinfoadmin = sprintf(
        $textbotlang['users']['status']['RequestInfoRemove'],
        $from_id,
        $username,
        $nameloc['username'],
        $status_var,
        $nameloc['Service_location'],
        $nameloc['id_invoice'],
        $usedTrafficGb,
        $LastTraffic,
        $RemainingVolume,
        $expirationDate,
        $day,
        $price_block
    );
    $confirmremoveadmin = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['removeconfig']['btnremoveuser'], 'callback_data' => "remoceserviceadmin-$usernamepanel"],
                ['text' => $textbotlang['users']['removeconfig']['rejectremove'], 'callback_data' => "rejectremoceserviceadmin-$usernamepanel"],
            ],
            [
                ['text' => '👤 اطلاعات کاربر', 'callback_data' => 'userinfo_pay_' . $from_id],
            ],
        ]
    ]);
    if (function_exists('notifyAdmins')) {
        notifyAdmins('sendmessage', [
            'text' => $textinfoadmin,
            'reply_markup' => $confirmremoveadmin,
            'parse_mode' => 'html',
            'disable_web_page_preview' => true,
        ], $admin_ids);
    } else {
        foreach ($admin_ids as $admin) {
            if (function_exists('telegramRetry')) {
                telegramRetry('sendmessage', [
                    'chat_id' => $admin,
                    'text' => $textinfoadmin,
                    'reply_markup' => $confirmremoveadmin,
                    'parse_mode' => 'html',
                    'disable_web_page_preview' => true,
                ], 3);
            } else {
                sendmessage($admin, $textinfoadmin, $confirmremoveadmin, 'html');
            }
        }
    }
    // همیشه در کانال گزارش ثبت شود (همان لحظه ارسال به ادمین — نه فقط بعد از تأیید/رد)
    $ch_txt = "🗑 <b>درخواست بازگشت وجه / حذف سرویس</b>\n\n" . $textinfoadmin;
    $ch_id = $setting['Channel_Report'] ?? '';
    if ($ch_id !== '' && $ch_id !== null) {
        if (function_exists('telegramRetry')) {
            telegramRetry('sendmessage', [
                'chat_id' => $ch_id,
                'text' => $ch_txt,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ], 3);
        } else {
            sendmessage($ch_id, $ch_txt, null, 'HTML');
        }
    }
    // step ادمین را تغییر نده (باگ قبلی)
    deletemessage($from_id, $message_id);
    sendmessage($from_id, ($textbotlang['users']['removeconfig']['acceptrequest'] ?? $textbotlang['users']['removeconfig']['accepetrequest']), $keyboard, 'html');
}
#-----------usertest------------#
if ($text == $datatextbot['text_usertest']) {
    // وضعیت تست را زنده از دیتابیس بخوان (برای همه، حتی ادمین — هم‌راستا با خرید)
    $__st_test = select("setting", "*", null, null, "select");
    $__test_flag = '1';
    if (is_array($__st_test) && array_key_exists('status_usertest', $__st_test) && $__st_test['status_usertest'] !== null && $__st_test['status_usertest'] !== '') {
        $__test_flag = strval($__st_test['status_usertest']);
    } elseif (isset($setting['status_usertest']) && $setting['status_usertest'] !== null && $setting['status_usertest'] !== '') {
        $__test_flag = strval($setting['status_usertest']);
    }
    if ($__test_flag === '0') {
        sendmessage($from_id, $textbotlang['users']['usertest']['disabled'], $keyboard, 'HTML');
        return;
    }

    $locationproduct = select("marzban_panel", "*", null, null, "count");
    if ($locationproduct == 0) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['nullpanel'], $keyboard, 'HTML');
        return;
    }
    if ($setting['get_number'] == "1" && $user['step'] != "get_number" && $user['number'] == "none") {
        sendmessage($from_id, (function_exists('getEditableBotText') ? getEditableBotText('msg_phone_verify', $textbotlang['users']['number']['Confirming']) : $textbotlang['users']['number']['Confirming']), $request_contact, 'HTML');
        step('get_number', $from_id);
    }
    if ($user['number'] == "none" && $setting['get_number'] == "1")
        return;
    if ($user['limit_usertest'] <= 0) {
        sendmessage($from_id, $textbotlang['users']['usertest']['limitwarning'], botBuyButtonKeyboard(), 'html');
        return;
    }
    // نسخه 2.2: اگر فقط یک لوکیشن تست هست، مرحله انتخاب رد می‌شود (مثل خرید)
    $__test_panels = [];
    try {
        $__test_panels = $pdo->query("SELECT id FROM marzban_panel WHERE statusTest = 'ontestshowpanel'")->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        $__test_panels = [];
    }
    if (is_array($__test_panels) && count($__test_panels) === 1) {
        $datain = "locationtests_" . $__test_panels[0];
    } else {
        sendmessage($from_id, $textbotlang['users']['Service']['Location'], $list_marzban_usertest, 'html');
    }
}
if ($user['step'] == "createusertest" || preg_match('/locationtests_(.*)/', $datain, $dataget)) {
    if ($user['limit_usertest'] <= 0) {
        sendmessage($from_id, $textbotlang['users']['usertest']['limitwarning'], botBuyButtonKeyboard(), 'html');
        return;
    }
    if ($user['step'] == "createusertest") {
        $name_panel = $user['Processing_value_one'];
        // دکمه خودکار انتخاب کن (اینلاین یا متن)
        $is_auto_username = (
            $datain == 'auto_username'
            || $text === '🎲 خودکار انتخاب کن'
            || $text === 'خودکار انتخاب کن'
        );
        if (!$is_auto_username && !preg_match('~(?!_)^[a-z][a-z\d_]{2,32}(?<!_)$~i', strval($text))) {
            $kb_un = isset($inline_getusername) ? $inline_getusername : $keyboard_getusername;
            sendmessage($from_id, $textbotlang['users']['invalidusername'], $kb_un, 'HTML');
            return;
        }
    } else {
        deletemessage($from_id, $message_id);
        $id_panel = $dataget[1];
        $marzban_list_get = select("marzban_panel", "*", "id", $id_panel, "select");
        $name_panel = $marzban_list_get['name_panel'];
    }
    $randomString = bin2hex(random_bytes(2));
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $name_panel, "select");

    if ($marzban_list_get['MethodUsername'] == $textbotlang['users']['customusername']) {
        if ($user['step'] != "createusertest") {
            step('createusertest', $from_id);
            update("user", "Processing_value_one", $name_panel, "id", $from_id);
            $kb_un = isset($inline_getusername) ? $inline_getusername : $keyboard_getusername;
            sendmessage($from_id, $textbotlang['users']['selectusername'], $kb_un, 'html');
            return;
        }
    }
    if ($marzban_list_get['MethodUsername'] == $textbotlang['users']['customusername'] && (
        $datain == 'auto_username'
        || $text === '🎲 خودکار انتخاب کن'
        || $text === 'خودکار انتخاب کن'
    )) {
        $text = generateAvailableUsername($marzban_list_get['name_panel']);
    }
    $username_ac = strtolower(generateUsername($from_id, $marzban_list_get['MethodUsername'], $user['username'], $randomString, $text));
    $DataUserOut = $ManagePanel->DataUser($marzban_list_get['name_panel'], $username_ac);
    if (isset($DataUserOut['username']) || in_array($username_ac, $usernameinvoice)) {
        $random_number = random_int(1000000, 9999999);
        $username_ac = $username_ac . $random_number;
    }
    $datac = array(
        'expire' => strtotime(date("Y-m-d H:i:s", strtotime("+" . $setting['time_usertest'] . "hours"))),
        'data_limit' => $setting['val_usertest'] * 1048576,
    );
    $dataoutput = createUserWithRetry($name_panel, $username_ac, $datac, true);
    if (!empty($dataoutput['username_final'])) {
        $username_ac = $dataoutput['username_final'];
    }
    if ($dataoutput['username'] == null) {
        $dataoutput['msg'] = json_encode($dataoutput['msg']);
        sendmessage($from_id, $textbotlang['users']['usertest']['errorcreat'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'html');
        $texterros = sprintf($textbotlang['users']['buy']['errorInCreate'], $dataoutput['msg'], $from_id, $username);
        foreach ($admin_ids as $admin) {
            sendmessage($admin, $texterros, null, 'html');
        }
        if (function_exists('sendChannelReport') && isset($textbotlang['Admin']['Report']['create_error'])) {
            $ch_err = sprintf(
                $textbotlang['Admin']['Report']['create_error'],
                $from_id,
                $username ?? '-',
                $username_ac ?? '-',
                $name_panel ?? ($marzban_list_get['name_panel'] ?? '-'),
                is_string($dataoutput['msg']) ? $dataoutput['msg'] : json_encode($dataoutput['msg']),
                'بدون کسر موجودی (تست)',
                'اکانت تست'
            );
            sendChannelReport('rpt_create_error', $ch_err);
        }
        step('home', $from_id);
        return;
    }
    $date = time();
    $randomString = bin2hex(random_bytes(4));
    $sql = "INSERT IGNORE INTO invoice (id_user, id_invoice, username, time_sell, Service_location, name_product, price_product, Volume, Service_time, Status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $Status = "active";
    $usertest = "usertest";
    $price = "0";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(1, $from_id);
    $stmt->bindParam(2, $randomString);
    $stmt->bindParam(3, $username_ac, PDO::PARAM_STR);
    $stmt->bindParam(4, $date);
    $stmt->bindParam(5, $name_panel, PDO::PARAM_STR);
    $stmt->bindParam(6, $usertest, PDO::PARAM_STR);
    $stmt->bindParam(7, $price);
    $stmt->bindParam(8, $setting['val_usertest']);
    $stmt->bindParam(9, $setting['time_usertest']);
    $stmt->bindParam(10, $Status);
    $stmt->execute();
    $config = "";
    $text_config = "";
    $output_config_link = "";
    if ($marzban_list_get['sublink'] == "onsublink") {
        $output_config_link = $dataoutput['subscription_url'];
    }
    if ($marzban_list_get['configManual'] == "onconfig") {
        if (is_array($dataoutput['configs'])) {
            foreach ($dataoutput['configs'] as $configs) {
                $config .= "\n" . $configs;
            }
        }
        $text_config = $config;
    }
    $Shoppinginfo = null; // دکمه آموزش استفاده حذف شد
    if ($marzban_list_get['type'] == "wgdashboard") {
        $textcreatuser = sprintf($textbotlang['users']['buy']['createservicewg'], $username_ac);
        $Shoppinginfo = function_exists('serviceInfoKeyboard') ? serviceInfoKeyboard(intval($setting['time_usertest'] ?? 0) . ' ساعت', intval($setting['val_usertest'] ?? 0) . ' مگابایت', true) : null;
    } elseif ($marzban_list_get['type'] == "mikrotik") {
        $textcreatuser = sprintf($textbotlang['users']['buy']['createservice_mikrotik_test'], $username_ac, $dataoutput['subscription_url']);
        $Shoppinginfo = function_exists('serviceInfoKeyboard') ? serviceInfoKeyboard(intval($setting['time_usertest'] ?? 0) . ' ساعت', intval($setting['val_usertest'] ?? 0) . ' مگابایت', true) : null;
    } else {
        $textcreatuser = sprintf($textbotlang['users']['buy']['createservicetest'], $username_ac, $output_config_link, $text_config);
        $Shoppinginfo = function_exists('serviceInfoKeyboard') ? serviceInfoKeyboard(intval($setting['time_usertest'] ?? 0) . ' ساعت', intval($setting['val_usertest'] ?? 0) . ' مگابایت', true) : null;
    }
    // نسخه 2.2.2: کم کردن سهمیه تست قبل از ارسال منو، تا منوی بعدی دکمه تست را (در صورت صفر شدن) نشان ندهد
    $limit_usertest = $user['limit_usertest'] - 1;
    update("user", "limit_usertest", $limit_usertest, "id", $from_id);
    $__menu_after_test = function_exists('buildUserMainKeyboard') ? buildUserMainKeyboard($from_id) : $keyboard;
    if ($marzban_list_get['sublink'] == "onsublink" && $marzban_list_get['type'] != "mikrotik") {
        $urlimage = "$from_id$randomString.png";
        $writer = new PngWriter();
        $qrCode = QrCode::create($output_config_link)
            ->setEncoding(new Encoding('UTF-8'))
            ->setErrorCorrectionLevel(ErrorCorrectionLevel::Low)
            ->setSize(400)
            ->setMargin(0)
            ->setRoundBlockSizeMode(RoundBlockSizeMode::Margin);
        $result = $writer->write($qrCode, null, null);
        $result->saveToFile($urlimage);
        telegram('sendphoto', [
            'chat_id' => $from_id,
            'photo' => new CURLFile($urlimage),
            'reply_markup' => $Shoppinginfo,
            'caption' => $textcreatuser,
            'parse_mode' => "HTML",
        ]);
        if ($marzban_list_get['type'] == "wgdashboard") {
            $urldocs = "{$marzban_list_get['inboundid']}_{$randomString}.conf";
            file_put_contents($urldocs, $output_config_link);
            sendDocument($from_id, $urldocs, $textbotlang['users']['buy']['configwg']);
            unlink($urlimage);
        }
        unlink($urlimage);
    } else {
        sendmessage($from_id, $textcreatuser, $Shoppinginfo, 'HTML');
    }
    step('home', $from_id);
    step('home', $from_id);
    $text_report = sprintf($textbotlang['Admin']['Report']['ReportTestCreate'], $from_id, $username, $username_ac, $first_name, $marzban_list_get['name_panel']);
    if (function_exists('sendChannelReport')) { sendChannelReport('rpt_test', $text_report); }
    elseif (isset($setting['Channel_Report']) && strlen($setting['Channel_Report']) > 0) {
        sendmessage($setting['Channel_Report'], $text_report, null, 'HTML');
    }
}
#-----------help------------#
if ($text == $datatextbot['text_help'] || $datain == "helpbtn" || $text == "/help") {
    sendmessage($from_id, "این بخش غیرفعال است.", $keyboard, 'HTML');
    return;
} elseif ($user['step'] == "sendhelp") {
    step('home', $from_id);
    sendmessage($from_id, "این بخش غیرفعال است.", $keyboard, 'HTML');
    return;
}


#-----------reseller panel request------------#
if (
    (isset($textbotlang['users']['reseller_request']['btn']) && $text == $textbotlang['users']['reseller_request']['btn'])
    || $datain == 'reseller_request_info'
) {
    if (function_exists('isResellerRequestEnabled') && !isResellerRequestEnabled()) {
        sendmessage($from_id, '❌ این بخش فعلاً غیرفعال است.', $keyboard, 'HTML');
        return;
    }
    if (function_exists('isUserPanelAdmin') && isUserPanelAdmin($from_id)) {
        sendmessage($from_id, '✅ شما هم‌اکنون به پنل نمایندگی دسترسی دارید.', $keyboard, 'HTML');
        return;
    }
    $info = function_exists('getEditableBotText')
        ? getEditableBotText('msg_reseller_request_info', $textbotlang['users']['reseller_request']['info'] ?? "📋 <b>درخواست پنل نمایندگی</b>")
        : ($textbotlang['users']['reseller_request']['info'] ?? "📋 <b>درخواست پنل نمایندگی</b>");
    $kb_req = json_encode([
        'inline_keyboard' => [
            [[
                'text' => $textbotlang['users']['reseller_request']['btn_support'] ?? '📨 ارسال پیام به پشتیبانی',
                'callback_data' => 'support',
            ]],
            [[
                'text' => $textbotlang['users']['backhome'] ?? '🏠 منوی اصلی',
                'callback_data' => 'backuser',
            ]],
        ],
    ]);
    if (!empty($datain) && !empty($message_id)) {
        Editmessagetext($from_id, $message_id, $info, $kb_req);
    } else {
        sendmessage($from_id, $info, $kb_req, 'HTML');
    }
    return;
}


/**
 * آیا این متن، دکمه منوی اصلی / ناوبری است؟ (نه پیام واقعی پشتیبانی)
 * شامل دکمه مشخصات با پسوند موجودی مثل «مشخصات کاربری | 12,000 ت»
 */
function isSupportNavKeyboardText($text)
{
    global $datatextbot, $textbotlang, $setting, $from_id;
    if (!is_string($text) || trim($text) === '') {
        return false;
    }
    $t = trim($text);

    // 1) الگوی دکمه حساب + موجودی: «... | 20,000 ت» یا «...|20000ت»
    if (preg_match('/\|\s*[\d,،.\s]+\s*ت/u', $t)) {
        return true;
    }

    // 2) ساخت همان متن دکمه حساب مثل keyboard.php
    $acc_base = trim(strval($datatextbot['text_account'] ?? ''));
    if ($acc_base !== '') {
        if ($t === $acc_base || strpos($t, $acc_base) === 0 || mb_strpos($t, $acc_base) !== false) {
            return true;
        }
        // نسخه با موجودی (حتی اگر جداکننده فرق کند)
        if (isset($setting['show_balance']) && ($setting['show_balance'] == '1' || $setting['show_balance'] === 1)) {
            $bal = 0;
            if (!empty($from_id)) {
                $u_bal = select("user", "Balance", "id", $from_id, "select");
                if ($u_bal && isset($u_bal['Balance'])) {
                    $bal = intval($u_bal['Balance']);
                }
            }
            $btn1 = $acc_base . " | " . number_format($bal) . " ت";
            $btn2 = $acc_base . "|" . number_format($bal) . "ت";
            $btn3 = $acc_base . " | " . number_format($bal) . "ت";
            if ($t === $btn1 || $t === $btn2 || $t === $btn3) {
                return true;
            }
        }
    }

    // 3) لیست دقیق دکمه‌های منو
    $exact = array_filter([
        $textbotlang['users']['backhome'] ?? null,
        $textbotlang['users']['backmenu'] ?? null,
        $textbotlang['users']['back'] ?? null,
        $textbotlang['users']['affiliates']['btn'] ?? null,
        $textbotlang['users']['reseller_volume']['btn'] ?? null,
        $textbotlang['users']['reseller_request']['btn'] ?? null,
        $datatextbot['text_support'] ?? null,
        $datatextbot['text_sell'] ?? null,
        $datatextbot['text_Purchased_services'] ?? null,
        $datatextbot['text_Add_Balance'] ?? null,
        $datatextbot['text_account'] ?? null,
        $datatextbot['text_Tariff_list'] ?? null,
        $datatextbot['text_start'] ?? null,
        $datatextbot['text_usertest'] ?? null,
        $datatextbot['text_help'] ?? null,
        $datatextbot['text_fq'] ?? null,
        $datatextbot['text_Discount'] ?? null,
        '/start',
        '/support',
        '/help',
    ]);
    if (in_array($t, $exact, true)) {
        return true;
    }

    // 4) هر دکمه منو که با متن دیتابیس شروع شود
    foreach (['text_sell', 'text_Purchased_services', 'text_Add_Balance', 'text_support', 'text_Tariff_list', 'text_usertest'] as $k) {
        $lab = trim(strval($datatextbot[$k] ?? ''));
        if ($lab !== '' && (strpos($t, $lab) === 0 || $t === $lab)) {
            return true;
        }
    }

    // 5) کلمات کلیدی منو (حتی با ایموجی جلوی متن)
    $needles = [
        'منوی اصلی', 'بازگشت', 'خرید اشتراک', 'سرویس های من', 'سرویس‌های من',
        'افزایش موجودی', 'مشخصات', 'تعرفه', 'پشتیبانی', 'مشارکت',
        'Reseller', 'نمایندگی', 'اکانت تست', 'ارسال پیام به پشتیبانی',
    ];
    foreach ($needles as $n) {
        if ($n !== '' && mb_strpos($t, $n) !== false) {
            return true;
        }
    }
    return false;
}

#-----------support------------#
if ($text == $datatextbot['text_support'] || $text == "/support" || $datain == "support") {
    if (function_exists('isSupportEnabled') && !isSupportEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_support_disabled', $textbotlang['users']['support']['disabled']), $keyboard, 'HTML');
        return;
    }
    // مستقیم درخواست پیام پشتیبانی — بدون منوی وسط سوالات متداول
    sendmessage($from_id, (function_exists('getEditableBotText') ? getEditableBotText('msg_support_prompt', $textbotlang['users']['support']['sendmessageuser']) : $textbotlang['users']['support']['sendmessageuser']), $backuser, 'HTML');
    step('gettextpm', $from_id);
} elseif ($user['step'] == 'gettextpm') {
    // دکمه‌های منو نباید به‌عنوان پیام پشتیبانی ارسال شوند (مثلاً مشخصات کاربری | 67,000 ت)
    if ($datain == 'backuser' || (isset($text) && is_string($text) && function_exists('isSupportNavKeyboardText') && isSupportNavKeyboardText($text))) {
        step('home', $from_id);
        $user['step'] = 'home';
        $__is_only_back = ($datain == 'backuser') || (isset($text) && is_string($text) && (
            $text === ($textbotlang['users']['backhome'] ?? '___')
            || $text === ($textbotlang['users']['backmenu'] ?? '___')
            || $text === ($textbotlang['users']['back'] ?? '___')
            || (mb_strpos($text, 'منوی اصلی') !== false && mb_strpos($text, 'خرید') === false && mb_strpos($text, 'سرویس') === false)
        ));
        if ($__is_only_back) {
            sendmessage($from_id, $textbotlang['users']['back'] ?? 'به منوی اصلی برگشتید.', $keyboard, 'HTML');
            return;
        }
        // دکمه منو: step پاک شد — هندلرهای بعدی همان دکمه را پردازش می‌کنند
    } elseif ((empty($text) || !is_string($text) || trim($text) === '') && empty($photo)) {
        sendmessage($from_id, $textbotlang['users']['support']['sendmessageuser'], $backuser, 'HTML');
        return;
    } else {
        // پیام واقعی کاربر برای پشتیبانی — آخرین خط دفاع اگر دکمه منو بود
        if (isset($text) && is_string($text) && function_exists('isSupportNavKeyboardText') && isSupportNavKeyboardText($text)) {
            step('home', $from_id);
            $user['step'] = 'home';
            return;
        }
        sendmessage($from_id, (function_exists('getEditableBotText') ? getEditableBotText('msg_support_sent', $textbotlang['users']['support']['sendmessageadmin']) : $textbotlang['users']['support']['sendmessageadmin']), $keyboard, 'HTML');
        if (function_exists('ensureSupportPendingTable')) {
            ensureSupportPendingTable();
            global $pdo;
            try {
                $st = $pdo->prepare("INSERT INTO support_pending (id_user, username, message_text, created_at, status) VALUES (?,?,?,?, 'waiting')");
                $st->execute([$from_id, $username ?? '', isset($text) ? $text : ($caption ?? ''), time()]);
            } catch (Exception $e) {}
        }

        $Response = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => $textbotlang['users']['support']['answermessage'], 'callback_data' => 'Response_' . $from_id],
                ],
                [
                    ['text' => '👤 اطلاعات کاربر', 'callback_data' => 'userinfo_pay_' . $from_id],
                ],
            ]
        ]);
        if ($text) {
            $textsendadmin = sprintf($textbotlang['users']['support']['GetMessageOfUser'], $from_id, $username, botSupportUserStats($from_id), $text);
            if (function_exists('notifyAdmins')) {
                notifyAdmins('sendmessage', [
                    'text' => $textsendadmin,
                    'reply_markup' => $Response,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ], $admin_ids);
            } else {
                foreach ($admin_ids as $id_admin) {
                    sendmessage($id_admin, $textsendadmin, $Response, 'HTML');
                }
            }
        }
        if ($photo) {
            $textsendadmin = sprintf($textbotlang['users']['support']['GetMessageOfUser'], $from_id, $username, botSupportUserStats($from_id), $caption);
            if (function_exists('notifyAdmins')) {
                notifyAdmins('sendphoto', [
                    'photo' => $photoid,
                    'reply_markup' => $Response,
                    'caption' => $textsendadmin,
                    'parse_mode' => 'HTML',
                ], $admin_ids);
            } else {
                foreach ($admin_ids as $id_admin) {
                    telegram('sendphoto', [
                        'chat_id' => $id_admin,
                        'photo' => $photoid,
                        'reply_markup' => $Response,
                        'caption' => $textsendadmin,
                        'parse_mode' => 'HTML',
                    ]);
                }
            }
        }
        step('home', $from_id);
        return;
    }
}

#-----------fq------------#
if ($datain == "fqQuestions") {
    sendmessage($from_id, $datatextbot['text_dec_fq'], null, 'HTML');
}
if ($text == $datatextbot['text_account'] || (isset($setting['show_balance']) && ($setting['show_balance']=='1'||$setting['show_balance']===1) && mb_strpos(strval($text), strval($datatextbot['text_account']), 0, 'UTF-8') !== false)) {
    // نسخه 2.6.113: mb_strpos (نه strpos===0) چون حالا ممکن است ایموجی سطح وفاداری قبل از متن دکمه اضافه شده باشد
    $dateacc = jdate('Y/m/d');
    $timeacc = jdate('H:i:s');
    $countorder = select("invoice", "*", "id_user", $from_id, "count");
    $aff_earn = number_format(function_exists('getAffiliatesEarned') ? getAffiliatesEarned($from_id) : 0);
    $Balanceuser = number_format($user['Balance'], 0);
    $text_account = sprintf($textbotlang['users']['account'], $first_name, $from_id, $Balanceuser, $countorder, $user['affiliatescount'], $aff_earn, $dateacc, $timeacc);
    // نسخه 2.6.107: نمایش سطح وفاداری در مشخصات کاربری (فقط اگر قابلیت فعال و کاربر واجد شرایط باشد)
    if (function_exists('botLoyaltyAccountLine')) {
        $text_account .= botLoyaltyAccountLine($from_id);
    }
    try {
        if (function_exists('isResellerFeatureEnabled') && isResellerFeatureEnabled()
            && function_exists('isUserPanelAdmin') && isUserPanelAdmin($from_id)) {
            $pa_list = function_exists('getUserPanelAdminUsernames') ? getUserPanelAdminUsernames($from_id) : [];
            $pa_u = $pa_list ? implode(', ', $pa_list) : (function_exists('getUserPanelAdminUsername') ? getUserPanelAdminUsername($from_id) : '');
            $pa_g = function_exists('getResellerVolumePurchasedGb') ? getResellerVolumePurchasedGb($from_id) : 0;
            if ($pa_u !== '') {
                $text_account .= "\n\n🛠 ادمین(های) پنل: <code>" . htmlspecialchars($pa_u, ENT_QUOTES, 'UTF-8') . "</code>";
                $vol_lbl = function_exists('formatResellerVolumeLabel') ? formatResellerVolumeLabel($pa_g) : (number_format(intval($pa_g)) . ' گیگ');
                $text_account .= "\n📊 حجم خریداری‌شده: <b>" . $vol_lbl . "</b>";
            }
        }
    } catch (Throwable $e) {}
    sendmessage($from_id, $text_account, $keyboardPanel, 'HTML');
}

#----------------[ user transaction history ]------------------#
if ($datain == "user_tx_history") {
    global $pdo;
    if (function_exists('ensureWalletLog')) {
        ensureWalletLog();
    }
    if (function_exists('ensureSalesLedger')) {
        ensureSalesLedger();
    }
    $uid = strval($from_id);
    $uid_i = intval($from_id);
    $items = [];
    $fps = []; // fingerprint برای جلوگیری از تکرار

    $addItem = function ($ts, $text, $fp) use (&$items, &$fps) {
        $fp = mb_strtolower(trim(strval($fp)));
        if ($fp !== '' && isset($fps[$fp])) {
            return;
        }
        if ($fp !== '') {
            $fps[$fp] = true;
        }
        $items[] = ['ts' => intval($ts), 'text' => $text];
    };

    // 1) لاگ کیف پول — منبع اصلی
    try {
        $st = $pdo->prepare("SELECT * FROM wallet_log WHERE id_user = :u ORDER BY created_at DESC, id DESC LIMIT 30");
        $st->execute([':u' => $uid_i]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $type = strval($row['type'] ?? '');
            $amount = intval($row['amount'] ?? 0);
            $amt = number_format($amount);
            $bal = isset($row['balance_after']) && $row['balance_after'] !== null ? number_format(intval($row['balance_after'])) : '-';
            $tm = !empty($row['created_at']) ? date('Y/m/d H:i', intval($row['created_at'])) : '-';
            $detail = htmlspecialchars(strval($row['detail'] ?? ''), ENT_QUOTES, 'UTF-8');
            $map = [
                'deposit' => ['🟢', 'شارژ کیف پول', '+'],
                'admin_add' => ['🟢', 'افزایش موجودی توسط ادمین', '+'],
                'admin_low' => ['🔴', 'کاهش موجودی توسط ادمین', '-'],
                'buy' => ['🔴', 'خرید سرویس', '-'],
                'renew' => ['🔴', 'تمدید سرویس', '-'],
                'extra_volume' => ['🔴', 'خرید حجم اضافه', '-'],
                'refund' => ['🟢', 'بازگشت وجه', '+'],
                'affiliate' => ['🟢', 'پورسانت مشارکت در فروش', '+'],
            ];
            $icon = $map[$type][0] ?? '⚪';
            $title = $map[$type][1] ?? $type;
            $sign = $map[$type][2] ?? '';
            $text = "{$icon} <b>{$title}</b>\n💰 مبلغ: {$sign}{$amt} تومان\n💳 موجودی بعد: {$bal} تومان";
            if ($detail !== '') {
                $text .= "\n📝 {$detail}";
            }
            $text .= "\n🕐 {$tm}";
            // fingerprint: type + amount + username از detail
            $uname = '';
            if (preg_match('/user[a-z0-9_\-]+/i', strval($row['detail'] ?? ''), $m)) {
                $uname = $m[0];
            }
            $fp = $type . '|' . $amount . '|' . mb_strtolower($uname);
            $addItem(intval($row['created_at'] ?? 0), $text, $fp);
        }
    } catch (Throwable $e) {}

    // 2) واریزهای تاییدشده — فقط اگر در wallet_log نبود
    try {
        $st = $pdo->prepare("SELECT * FROM Payment_report WHERE id_user = :u AND payment_Status = 'paid' ORDER BY id DESC LIMIT 30");
        $st->execute([':u' => $uid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $credit = intval($p['price'] ?? 0);
            if (function_exists('getPaymentCreditAmount')) {
                $credit = intval(getPaymentCreditAmount($p));
            }
            $fp = 'deposit|' . $credit . '|';
            $method = $p['Payment_Method'] ?? '';
            $ml = (stripos(strval($method), 'crypto') !== false) ? 'کریپتو' : 'کارت‌به‌کارت';
            $tm_raw = strval($p['time'] ?? '');
            $text = "🟢 <b>شارژ کیف پول</b>\n💳 روش: {$ml}\n➕ اعتبار: " . number_format($credit) . " تومان\n💵 پرداختی: " . number_format(intval($p['price'] ?? 0)) . " تومان\n🕐 " . ($tm_raw !== '' ? $tm_raw : '-');
            $addItem(intval($p['id'] ?? 0), $text, $fp);
        }
    } catch (Throwable $e) {}

    // 3) sales_ledger — فقط اگر همان خرید در wallet_log نبود
    try {
        $st = $pdo->prepare("SELECT * FROM sales_ledger WHERE id_user = :u ORDER BY created_at DESC LIMIT 30");
        $st->execute([':u' => $uid_i]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $stype = strval($s['sale_type'] ?? 'buy');
            if ($stype === 'extend') {
                $stype = 'renew';
            } elseif ($stype === 'extra') {
                $stype = 'extra_volume';
            }
            if (!in_array($stype, ['buy', 'renew', 'extra_volume'], true)) {
                $stype = 'buy';
            }
            $amount = intval($s['price'] ?? 0);
            $un = strval($s['username'] ?? '');
            $fp = $stype . '|' . $amount . '|' . mb_strtolower($un);
            $titles = ['buy' => 'خرید سرویس', 'renew' => 'تمدید سرویس', 'extra_volume' => 'حجم اضافه'];
            $title = $titles[$stype] ?? 'خرید';
            $un_h = htmlspecialchars($un !== '' ? $un : '-', ENT_QUOTES, 'UTF-8');
            $tm = !empty($s['created_at']) ? date('Y/m/d H:i', intval($s['created_at'])) : '-';
            $text = "🔴 <b>{$title}</b>\n👤 سرویس: <code>{$un_h}</code>\n➖ مبلغ: " . number_format($amount) . " تومان\n🕐 {$tm}";
            $addItem(intval($s['created_at'] ?? 0), $text, $fp);
        }
    } catch (Throwable $e) {}

    // 4) فاکتور — فقط اگر خرید معادل در منابع بالا نبود
    try {
        $st = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :u AND (Status = 'active' OR Status = 'end_of_time' OR Status = 'end_of_volume' OR Status = 'sendedwarn') AND CAST(price_product AS UNSIGNED) > 0 ORDER BY time_sell DESC LIMIT 30");
        $st->execute([':u' => $uid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $inv) {
            $amount = intval($inv['price_product'] ?? 0);
            $un = strval($inv['username'] ?? '');
            $fp = 'buy|' . $amount . '|' . mb_strtolower($un);
            // اگر تمدید در نام محصول باشد
            $np = strval($inv['name_product'] ?? '');
            if (mb_stripos($np, 'تمدید') !== false || mb_stripos($np, 'renew') !== false) {
                $fp = 'renew|' . $amount . '|' . mb_strtolower($un);
            }
            $un_h = htmlspecialchars($un !== '' ? $un : '-', ENT_QUOTES, 'UTF-8');
            $np_h = htmlspecialchars($np !== '' ? $np : '-', ENT_QUOTES, 'UTF-8');
            $tm = $inv['time_sell'] ?? '-';
            $text = "🔴 <b>خرید / تمدید</b>\n👤 <code>{$un_h}</code>\n📦 {$np_h}\n➖ مبلغ: " . number_format($amount) . " تومان\n🕐 {$tm}";
            $addItem(0, $text, $fp);
        }
    } catch (Throwable $e) {}

    usort($items, function ($a, $b) {
        if ($a['ts'] == $b['ts']) {
            return 0;
        }
        return ($a['ts'] > $b['ts']) ? -1 : 1;
    });
    $final = array_slice($items, 0, 10);

    if (empty($final)) {
        $msg = "📜 <b>تاریخچه تراکنش‌ها</b>\n\nهنوز تراکنشی ثبت نشده است.";
    } else {
        $bal = number_format(intval($user['Balance'] ?? 0));
        $body = [];
        $i = 1;
        foreach ($final as $L) {
            $body[] = "<b>#{$i}</b>\n" . $L['text'];
            $i++;
        }
        $msg = "📜 <b>۱۰ تراکنش اخیر شما</b>\n💰 موجودی فعلی: <b>{$bal}</b> تومان\n\n" . implode("\n\n────────────\n\n", $body);
    }
    $kb_back = json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'user_tx_back']]]]);
    Editmessagetext($from_id, $message_id, $msg, $kb_back);
    return;
}
if ($datain == "user_tx_back") {
    $dateacc = jdate('Y/m/d');
    $timeacc = jdate('H:i:s');
    $countorder = select("invoice", "*", "id_user", $from_id, "count");
    $aff_earn = number_format(function_exists('getAffiliatesEarned') ? getAffiliatesEarned($from_id) : 0);
    $Balanceuser = number_format(intval($user['Balance'] ?? 0), 0);
    $text_account = sprintf($textbotlang['users']['account'], $first_name, $from_id, $Balanceuser, $countorder, $user['affiliatescount'] ?? 0, $aff_earn, $dateacc, $timeacc);
    // نسخه 2.6.107: نمایش سطح وفاداری در مشخصات کاربری (فقط اگر قابلیت فعال و کاربر واجد شرایط باشد)
    if (function_exists('botLoyaltyAccountLine')) {
        $text_account .= botLoyaltyAccountLine($from_id);
    }
    Editmessagetext($from_id, $message_id, $text_account, $keyboardPanel);
    return;
}


if ($text == $datatextbot['text_sell'] || $datain == "buy" || $text == "/buy") {
    // وضعیت خرید را زنده از دیتابیس بخوان (برای همه، حتی ادمین)
    $__st_buy = select("setting", "*", null, null, "select");
    $__buy_flag = '1';
    if (is_array($__st_buy) && array_key_exists('status_buy', $__st_buy) && $__st_buy['status_buy'] !== null && $__st_buy['status_buy'] !== '') {
        $__buy_flag = strval($__st_buy['status_buy']);
    } elseif (isset($setting['status_buy']) && $setting['status_buy'] !== null && $setting['status_buy'] !== '') {
        $__buy_flag = strval($setting['status_buy']);
    }
    if ($__buy_flag === '0') {
        sendmessage($from_id, getEditableBotText('msg_buy_disabled', $textbotlang['users']['sell']['buy_disabled']), $keyboard, 'HTML');
        return;
    }

    $locationproduct = select("marzban_panel", "*", "status", "activepanel", "count");
    if ($locationproduct == 0) {
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['nullpanel'], $keyboard, 'HTML');
        return;
    }
    if ($setting['get_number'] == "1" && $user['step'] != "get_number" && $user['number'] == "none") {
        sendmessage($from_id, (function_exists('getEditableBotText') ? getEditableBotText('msg_phone_verify', $textbotlang['users']['number']['Confirming']) : $textbotlang['users']['number']['Confirming']), $request_contact, 'HTML');
        step('get_number', $from_id);
    }
    if ($user['number'] == "none" && $setting['get_number'] == "1")
        return;
    #-----------------------#
    if ($locationproduct == 1) {
        $panel = select("marzban_panel", "*", "status", "activepanel", "select");
        update("user", "Processing_value", $panel['name_panel'], "id", $from_id, "select");
        if ($setting['statuscategory'] == "0") {
            $nullproduct = select("product", "*", null, null, "count");
            if ($nullproduct == 0) {
                sendmessage($from_id, $textbotlang['Admin']['Product']['nullpProduct'], $keyboard, 'HTML');
                return;
            }
            $textproduct = (sprintf($textbotlang['users']['buy']['selectService'], $panel['name_panel']) . (function_exists('botProductLegend') ? botProductLegend() : '') . (function_exists('botLoyaltyBuyLine') ? botLoyaltyBuyLine($from_id) : ''));
            $kbprod = KeyboardProduct($panel['name_panel'], "backuser", $panel['MethodUsername'], null, $from_id);
            if ($datain == "buy" && !empty($message_id)) {
                Editmessagetext($from_id, $message_id, $textproduct, $kbprod);
            } else {
                sendmessage($from_id, $textproduct, $kbprod, 'HTML');
            }
        } else {
            $emptycategory = select("category", "*", null, null, "count");
            if ($emptycategory == 0) {
                sendmessage($from_id, $textbotlang['users']['category']['NotFound'], $keyboard, 'HTML');
                return;
            }
            if ($datain == "buy") {
                Editmessagetext($from_id, $message_id, $textbotlang['users']['category']['selectCategory'], KeyboardCategorybuy("backuser", $panel['name_panel']));
            } else {
                sendmessage($from_id, $textbotlang['users']['category']['selectCategory'], KeyboardCategorybuy("backuser", $panel['name_panel']), 'HTML');
            }
        }
    } else {
        if ($datain == "buy") {
            Editmessagetext($from_id, $message_id, $textbotlang['users']['Service']['Location'], $list_marzban_panel_user);
        } else {
            sendmessage($from_id, $textbotlang['users']['Service']['Location'], $list_marzban_panel_user, 'HTML');
        }
    }
} elseif (preg_match('/^categorylist_(.*)/', $datain, $dataget)) {
    $categoryid = $dataget[1];
    $product = [];
    $nullproduct = select("product", "*", null, null, "count");
    if ($nullproduct == 0) {
        sendmessage($from_id, $textbotlang['Admin']['Product']['nullpProduct'], $keyboard, 'HTML');
        return;
    }
    $location = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($location == false) {
        sendmessage($from_id, $textbotlang['users']['category']['error'], $keyboard, 'HTML');
        return;
    }
    Editmessagetext($from_id, $message_id, (sprintf($textbotlang['users']['buy']['selectService'], $location['name_panel']) . (function_exists('botProductLegend') ? botProductLegend() : '') . (function_exists('botLoyaltyBuyLine') ? botLoyaltyBuyLine($from_id) : '')), KeyboardProduct($location['name_panel'], "buy", $location['MethodUsername'], $categoryid, $from_id));
    update("user", "Processing_value", $location['name_panel'], "id", $from_id);
} elseif (preg_match('/^location_(.*)/', $datain, $dataget)) {
    $locationid = $dataget[1];
    $panellist = select("marzban_panel", "*", "id", $locationid, "select");
    $location = $panellist['name_panel'];
    update("user", "Processing_value", $location, "id", $from_id);
    if ($setting['statuscategory'] == "0") {
        $nullproduct = select("product", "*", null, null, "count");
        if ($nullproduct == 0) {
            sendmessage($from_id, $textbotlang['Admin']['Product']['nullpProduct'], $keyboard, 'HTML');
            return;
        }
        Editmessagetext($from_id, $message_id, (sprintf($textbotlang['users']['buy']['selectService'], $panellist['name_panel']) . (function_exists('botProductLegend') ? botProductLegend() : '') . (function_exists('botLoyaltyBuyLine') ? botLoyaltyBuyLine($from_id) : '')), KeyboardProduct($panellist['name_panel'], "buy", $panellist['MethodUsername'], null, $from_id));
    } else {
        $emptycategory = select("category", "*", null, null, "count");
        if ($emptycategory == 0) {
            sendmessage($from_id, $textbotlang['users']['category']['NotFound'], $keyboard, 'HTML');
            return;
        }
        Editmessagetext($from_id, $message_id, $textbotlang['users']['category']['selectCategory'], KeyboardCategorybuy("buy", $panellist['name_panel']));
    }

} elseif (preg_match('/^prodcutservices_(.*)/', $datain, $dataget)) {
    $prodcut = $dataget[1];
    update("user", "Processing_value_one", $prodcut, "id", $from_id);
    // همان پیام محصول → درخواست یوزرنیم + دکمه اینلاین خودکار
    $kb_un = isset($inline_getusername) ? $inline_getusername : json_encode([
        'inline_keyboard' => [
            [['text' => '🎲 خودکار انتخاب کن', 'callback_data' => 'auto_username']],
            [['text' => $textbotlang['users']['backhome'] ?? '🏠 بازگشت', 'callback_data' => 'backuser']],
        ],
    ]);
    Editmessagetext($from_id, $message_id, $textbotlang['users']['selectusername'], $kb_un);
    // ذخیره message_id برای ویرایش بعدی (پیش‌فاکتور)
    update("user", "Processing_value_four", strval($message_id), "id", $from_id);
    step('endstepuser', $from_id);
} elseif ($user['step'] == "endstepuser" || preg_match('/prodcutservice_(.*)/', strval($datain), $dataget)) {
    // فقط در مرحله endstepuser دکمه خودکار معتبر است
    if ($datain == "auto_username" && $user['step'] != "endstepuser") {
        return;
    }
    if ($user['step'] != "endstepuser" && preg_match('/prodcutservice_(.*)/', strval($datain), $dg2)) {
        $prodcut = $dg2[1];
    }
    $panellist = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($panellist == false) {
        sendmessage($from_id, $textbotlang['users']['category']['error'], $keyboard, 'html');
        step("home", $from_id);
        return;
    }
    // message_id پیام یوزرنیم برای ویرایش به پیش‌فاکتور
    $edit_mid = 0;
    if ($datain == "auto_username" && !empty($message_id)) {
        $edit_mid = intval($message_id);
    } elseif (!empty($user['Processing_value_four']) && ctype_digit(strval($user['Processing_value_four']))) {
        $edit_mid = intval($user['Processing_value_four']);
    } elseif (!empty($message_id) && isset($update['callback_query'])) {
        $edit_mid = intval($message_id);
    }

    if ($panellist['MethodUsername'] == $textbotlang['users']['customusername']) {
        if ($datain == "auto_username" || $text === '🎲 خودکار انتخاب کن' || $text === 'خودکار انتخاب کن') {
            $text = generateAvailableUsername($panellist['name_panel']);
        }
        if (!preg_match('~(?!_)^[a-z][a-z\d_]{2,32}(?<!_)$~i', strval($text))) {
            $kb_un = isset($inline_getusername) ? $inline_getusername : $keyboard_getusername;
            if ($edit_mid > 0) {
                Editmessagetext($from_id, $edit_mid, $textbotlang['users']['invalidusername'] . "\n\n" . $textbotlang['users']['selectusername'], $kb_un);
            } else {
                sendmessage($from_id, $textbotlang['users']['invalidusername'], $kb_un, 'HTML');
            }
            return;
        }
        $loc = $user['Processing_value_one'];
    } else {
        if (!empty($message_id)) {
            // مسیر بدون یوزرنیم سفارشی — همان پیام محصول
            $edit_mid = intval($message_id);
        }
        $loc = $prodcut ?? ($user['Processing_value_one'] ?? null);
    }
    if ($loc == null) {
        sendmessage($from_id, $textbotlang['users']['category']['error'], $keyboard, 'html');
        step("home", $from_id);
        return;
    }
    update("user", "Processing_value_one", $loc, "id", $from_id);
    $stmt = $pdo->prepare("SELECT * FROM product WHERE code_product = :code_product AND (location = :loc1 OR location = '/all') " . (function_exists('botProductVisibleSql') ? botProductVisibleSql() : '') . " LIMIT 1");
    $stmt->bindValue(':code_product', $loc);
    $stmt->bindValue(':loc1', $user['Processing_value']);
    $stmt->execute();
    $info_product = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($info_product == false) {
        sendmessage($from_id, $textbotlang['users']['status']['error2'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        step("home", $from_id);
        return;
    }
    $randomString = bin2hex(random_bytes(2));
    $panellist = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    $username_ac = strtolower(generateUsername($from_id, $panellist['MethodUsername'], $username, $randomString, $text));
    $DataUserOut = $ManagePanel->DataUser($panellist['name_panel'], $username_ac);
    $random_number = random_int(1000000, 9999999);
    if (isset($DataUserOut['username']) || in_array($username_ac, $usernameinvoice)) {
        $username_ac = $random_number . $username_ac;
    }
    update("user", "Processing_value_tow", $username_ac, "id", $from_id);
    if ($info_product['Volume_constraint'] == 0)
        $info_product['Volume_constraint'] = $textbotlang['users']['status']['Unlimited'];
    // نسخه 2.6.114: تخفیف وفاداری در پیشفاکتور خرید (بدون کد تخفیف دستی)
    $__buy_price_loy = (function_exists('applyLoyaltyDiscount')) ? applyLoyaltyDiscount($from_id, intval($info_product['price_product'])) : intval($info_product['price_product']);
    $price_disp = number_format($__buy_price_loy, 0);
    $bal_disp = number_format(intval($user['Balance']), 0);
    $textin = sprintf($textbotlang['users']['buy']['invoicebuy'], $username_ac, $info_product['name_product'], $info_product['Service_time'], $price_disp, botVolLabel($info_product['Volume_constraint']), $bal_disp, botPricePerGbText($__buy_price_loy, $info_product['Volume_constraint'], "\n") . botInvoiceBalanceLine($__buy_price_loy, $user['Balance']));
    // پیش‌فاکتور جایگزین همان پیام یوزرنیم (نه پیام جدید)
    if ($edit_mid > 0) {
        Editmessagetext($from_id, $edit_mid, $textin, $payment);
        update("user", "Processing_value_four", strval($edit_mid), "id", $from_id);
    } else {
        $sent = sendmessage($from_id, $textin, $payment, 'HTML');
        $new_mid = is_array($sent) && isset($sent['result']['message_id']) ? intval($sent['result']['message_id']) : 0;
        if ($new_mid > 0) {
            update("user", "Processing_value_four", strval($new_mid), "id", $from_id);
        }
    }
    step('payment', $from_id);
} elseif ($user['step'] == "payment" && ($datain == "confirmandgetservice" || $datain == "confirmandgetserviceDiscount")) {
    $partsdic = explode("_", $user['Processing_value_four']);
    $stmt = $pdo->prepare("SELECT * FROM product WHERE code_product = :code AND (location = :loc1 OR location = '/all') LIMIT 1");
    $stmt->bindValue(':code', $user['Processing_value_one']);
    $stmt->bindValue(':loc1', $user['Processing_value']);
    $stmt->execute();
    $info_product = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($info_product == false) {
        sendmessage($from_id, $textbotlang['users']['status']['error2'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $user['Processing_value'], "select");
    if ($marzban_list_get == false) {
        sendmessage($from_id, $textbotlang['users']['status']['error2'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        return;
    }
    if ($marzban_list_get['linksubx'] == null and in_array($marzban_list_get['type'], ["x-ui_single", "alireza"])) {
        foreach ($admin_ids as $admin) {
            sendmessage($admin, sprintf($textbotlang['Admin']['managepanel']['notsetlinksub'], $marzban_list_get['name_panel']), null, 'HTML');
        }
        sendmessage($from_id, $textbotlang['Admin']['managepanel']['paneldeactive'], $keyboard, 'HTML');
        return;
    }
    $username_ac = $user['Processing_value_tow'];
    $date = time();
    $randomString = bin2hex(random_bytes(4));
    if (empty($info_product['price_product']) || empty($info_product['price_product']))
        return;
    if ($datain == "confirmandgetserviceDiscount") {
        $priceproduct = $partsdic[2];
    } else {
        // نسخه 2.6.114: تخفیف وفاداری در تایید نهایی خرید (بدون کد تخفیف دستی)
        $priceproduct = (function_exists('applyLoyaltyDiscount')) ? applyLoyaltyDiscount($from_id, intval($info_product['price_product'])) : $info_product['price_product'];
    }
    if ($priceproduct > $user['Balance']) {
        // واریز خاموش باشد → فقط پیام بسته بودن، بدون ساخت فاکتور unpaid
        if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
            sendmessage($from_id, getEditableBotText('msg_deposit_closed', $textbotlang['users']['Balance']['deposit_closed']), $keyboard, 'HTML');
            step('home', $from_id);
            return;
        }
        $Balance_prim = $priceproduct - $user['Balance'];
        if ($Balance_prim < getDepositLimits()['min']) {
            sendmessage($from_id, msgShortfallBelowMin('buy', $Balance_prim), (function_exists('botShortfallMinKeyboard') ? botShortfallMinKeyboard() : $keyboard), 'HTML');
            step('home', $from_id);
            return;
        }
        update("user", "Processing_value", $Balance_prim, "id", $from_id);
        if (function_exists('presentPaymentMethods')) {

            presentPaymentMethods($from_id, $textbotlang['users']['sell']['None-credit'] . (function_exists('botShortfallLine') ? botShortfallLine($Balance_prim) : '') . "\n\n" . ($textbotlang['users']['Balance']['selectPatment'] ?? '💵 روش پرداخت را انتخاب کنید'), $message_id);

        } else {

            sendmessage($from_id, $textbotlang['users']['sell']['None-credit'], $step_payment, 'HTML');

            step('get_step_payment', $from_id);

        }
        // نسخه 2.6.137: فاکتور unpaid باید مبلغ نهایی تخفیفخورده (priceproduct) را ثبت کند، نه قیمت خام محصول -
        // تا هنگام تأیید رسید در DirectPayment دوباره محاسبه نشود (ممکن است سطح وفاداری کاربر در این فاصله تغییر کند)
        $__unpaid_price = strval(intval($priceproduct));
        $stmt = $connect->prepare("INSERT IGNORE INTO invoice(id_user, id_invoice, username,time_sell, Service_location, name_product, price_product, Volume, Service_time,Status) VALUES (?, ?, ?, ?, ?, ?, ?, ?,?,?)");
        $Status = "unpaid";
        $stmt->bind_param("ssssssssss", $from_id, $randomString, $username_ac, $date, $marzban_list_get['name_panel'], $info_product['name_product'], $__unpaid_price, $info_product['Volume_constraint'], $info_product['Service_time'], $Status);
        $stmt->execute();
        $ins_ok = ($stmt->affected_rows > 0);
        $stmt->close();
        // اگر INSERT IGNORE به‌خاطر یوزرنیم تکراری چیزی ننوشت، وضعیت unpaid را بازیابی/ثبت کن
        if (!$ins_ok) {
            global $pdo;
            try {
                $st_chk = $pdo->prepare("SELECT id, Status, status, id_user FROM invoice WHERE username = ? LIMIT 1");
                $st_chk->execute([$username_ac]);
                $ex = $st_chk->fetch(PDO::FETCH_ASSOC);
                if (is_array($ex)) {
                    $stv = strtolower(strval($ex['Status'] ?? $ex['status'] ?? ''));
                    if ($stv !== 'unpaid') {
                        // فاکتور قدیمی — به unpaid برای این خرید برنگردان اگر active است؛ یوزرنیم جدید بساز
                        $username_ac = $username_ac . random_int(10, 99);
                        $stmt2 = $connect->prepare("INSERT INTO invoice(id_user, id_invoice, username,time_sell, Service_location, name_product, price_product, Volume, Service_time,Status) VALUES (?, ?, ?, ?, ?, ?, ?, ?,?,?)");
                        $stmt2->bind_param("ssssssssss", $from_id, $randomString, $username_ac, $date, $marzban_list_get['name_panel'], $info_product['name_product'], $__unpaid_price, $info_product['Volume_constraint'], $info_product['Service_time'], $Status);
                        $stmt2->execute();
                        $stmt2->close();
                    } elseif (intval($ex['id_user'] ?? 0) !== intval($from_id)) {
                        $username_ac = $username_ac . random_int(10, 99);
                        $stmt2 = $connect->prepare("INSERT INTO invoice(id_user, id_invoice, username,time_sell, Service_location, name_product, price_product, Volume, Service_time,Status) VALUES (?, ?, ?, ?, ?, ?, ?, ?,?,?)");
                        $stmt2->bind_param("ssssssssss", $from_id, $randomString, $username_ac, $date, $marzban_list_get['name_panel'], $info_product['name_product'], $__unpaid_price, $info_product['Volume_constraint'], $info_product['Service_time'], $Status);
                        $stmt2->execute();
                        $stmt2->close();
                    }
                    // اگر unpaid و مال همین کاربر است، همان فاکتور قابل استفاده است
                } else {
                    $stmt2 = $connect->prepare("INSERT INTO invoice(id_user, id_invoice, username,time_sell, Service_location, name_product, price_product, Volume, Service_time,Status) VALUES (?, ?, ?, ?, ?, ?, ?, ?,?,?)");
                    $stmt2->bind_param("ssssssssss", $from_id, $randomString, $username_ac, $date, $marzban_list_get['name_panel'], $info_product['name_product'], $__unpaid_price, $info_product['Volume_constraint'], $info_product['Service_time'], $Status);
                    $stmt2->execute();
                    $stmt2->close();
                }
            } catch (Throwable $e_ins) {
                error_log('invoice unpaid ensure: ' . $e_ins->getMessage());
            }
        }
        update("user", "Processing_value_one", $username_ac, "id", $from_id);
        update("user", "Processing_value_tow", "getconfigafterpay", "id", $from_id);
        return;
    }
    // نسخه 2.6.93: خط Editmessagetext با متغیر $text_callback تعریفنشده حذف شد (باعث خطای تلگرام "text must be non-empty" میشد)
    // قفل + کسر اتمیک قبل از ساخت سرویس (ضد دابل‌کلیک)
    $__price_buy = intval($priceproduct);
    $__buy_lock = function_exists('paymentAcquireLock') ? paymentAcquireLock($from_id, 'buy') : true;
    if ($__buy_lock === null) {
        sendmessage($from_id, $textbotlang['users']['busy_request'] ?? "⏳ درخواست قبلی در حال انجام است. چند لحظه صبر کنید.", $keyboard, 'HTML');
        return;
    }
    $__bal_row = select("user", "Balance", "id", $from_id, "select");
    $__bal_before = is_array($__bal_row) ? intval($__bal_row['Balance'] ?? 0) : intval($user['Balance'] ?? 0);
    if ($__price_buy > $__bal_before) {
        if (function_exists('paymentReleaseLock') && is_array($__buy_lock)) {
            paymentReleaseLock($__buy_lock);
        }
        if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
            sendmessage($from_id, getEditableBotText('msg_deposit_closed', $textbotlang['users']['Balance']['deposit_closed']), $keyboard, 'HTML');
            step('home', $from_id);
            return;
        }
        $Balance_prim = $__price_buy - $__bal_before;
        if ($Balance_prim < getDepositLimits()['min']) {
            sendmessage($from_id, msgShortfallBelowMin('buy', $Balance_prim), (function_exists('botShortfallMinKeyboard') ? botShortfallMinKeyboard() : $keyboard), 'HTML');
            step('home', $from_id);
            return;
        }
        update("user", "Processing_value", $Balance_prim, "id", $from_id);
        if (function_exists('presentPaymentMethods')) {

            presentPaymentMethods($from_id, $textbotlang['users']['sell']['None-credit'] . (function_exists('botShortfallLine') ? botShortfallLine($Balance_prim) : '') . "\n\n" . ($textbotlang['users']['Balance']['selectPatment'] ?? '💵 روش پرداخت را انتخاب کنید'), $message_id);

        } else {

            sendmessage($from_id, $textbotlang['users']['sell']['None-credit'], $step_payment, 'HTML');

            step('get_step_payment', $from_id);

        }
        return;
    }
    $Balance_prim = function_exists('atomicDeductBalance')
        ? atomicDeductBalance($from_id, $__price_buy)
        : false;
    if ($Balance_prim === false) {
        if (function_exists('paymentReleaseLock') && is_array($__buy_lock)) {
            paymentReleaseLock($__buy_lock);
        }
        sendmessage($from_id, $textbotlang['users']['busy_or_balance'] ?? "⏳ امکان انجام همزمان نیست یا موجودی کافی نیست.", $keyboard, 'HTML');
        return;
    }
    $__buy_deducted = $__price_buy;
    $__inv_mid = (!empty($message_id) && ($datain == "confirmandgetservice" || $datain == "confirmandgetserviceDiscount")) ? intval($message_id) : 0;
    // نسخه 2.6.11: موجودی بعد از خرید (برای پیام سرویس) + بستن پیش‌فاکتور تا دوباره زده نشود
    $__bal_after_buy = intval($Balance_prim);
    if (!empty($message_id) && ($datain == "confirmandgetservice" || $datain == "confirmandgetserviceDiscount")) {
        Editmessagetext($from_id, $message_id,
            "🧾 <b>پیش‌فاکتور خرید</b> — ✅ <b>پرداخت شد</b>\n\n"
            . "📦 محصول: " . htmlspecialchars(strval($info_product['name_product'] ?? ''), ENT_QUOTES, 'UTF-8') . "\n"
            . "💰 مبلغ: <b>" . number_format($__buy_deducted) . "</b> تومان\n\n"
            . "⏳ در حال ساخت سرویس…",
            json_encode(['inline_keyboard' => []]));
    }

    if (in_array($randomString, $id_invoice)) {
        $random_number = random_int(1000000, 9999999);
        $randomString = $random_number . $randomString;
    }
    $sql = "INSERT IGNORE INTO invoice (id_user, id_invoice, username, time_sell, Service_location, name_product, price_product, Volume, Service_time, Status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $Status = "active";
    // نسخه 2.6.114: فاکتور باید مبلغ واقعا کسرشده (با تخفیف وفاداری/کد) را ثبت کند، نه قیمت خام محصول
    $__inv_price_final = intval($__buy_deducted);
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(1, $from_id);
    $stmt->bindParam(2, $randomString);
    $stmt->bindParam(3, $username_ac, PDO::PARAM_STR);
    $stmt->bindParam(4, $date);
    $stmt->bindParam(5, $user['Processing_value'], PDO::PARAM_STR);
    $stmt->bindParam(6, $info_product['name_product'], PDO::PARAM_STR);
    $stmt->bindParam(7, $__inv_price_final);
    $stmt->bindParam(8, $info_product['Volume_constraint']);
    $stmt->bindParam(9, $info_product['Service_time']);
    $stmt->bindParam(10, $Status);
    $stmt->execute();
    if ($info_product['Service_time'] == "0") {
        $data = "0";
    } else {
        $date = strtotime("+" . $info_product['Service_time'] . "days");
        $data = strtotime(date("Y-m-d H:i:s", $date));
    }
    $datac = array(
        'expire' => $data,
        'data_limit' => $info_product['Volume_constraint'] * pow(1024, 3),
    );
    $dataoutput = createUserWithRetry($marzban_list_get['name_panel'], $username_ac, $datac);
    if (!empty($dataoutput['username_final'])) {
        $username_ac = $dataoutput['username_final'];
    }
    if ($dataoutput['username'] == null) {
        $err_msg = formatPanelErrorMsg($dataoutput['msg'] ?? null);
        // نسخه 2.6.85: فاکتوری که با وضعیت «active» ثبت شده بود ولی ساخت سرویس روی پنل شکست خورد،
        // باید failed شود تا فاکتور یتیم (active بدون سرویس واقعی) در دیتابیس باقی نماند.
        try {
            update("invoice", "Status", "failed", "id_invoice", $randomString);
        } catch (Throwable $e_fail) {
            error_log('invoice fail-mark: ' . $e_fail->getMessage());
        }
        // موجودی قبل از ساخت کسر شده — در صورت خطا برگردان
        $price_try = intval($__buy_deducted ?? $priceproduct ?? 0);
        $bal_before = intval($__bal_before ?? $user['Balance'] ?? 0);
        $refunded = 0;
        if ($price_try > 0) {
            if (function_exists('atomicAddBalance')) {
                $refunded = atomicAddBalance($from_id, $price_try);
            } else {
                $refunded = refundBalanceIfDeducted($from_id, $price_try, $bal_before);
            }
        }
        if (function_exists('paymentReleaseLock') && isset($__buy_lock) && is_array($__buy_lock)) {
            paymentReleaseLock($__buy_lock);
        }
        if ($refunded > 0) {
            $price_fmt = number_format($refunded);
            if (function_exists('botFinishBuyInvoiceMsg')) { botFinishBuyInvoiceMsg($from_id, $__inv_mid ?? 0, $info_product['name_product'] ?? '', $__buy_deducted ?? 0, false); }
            sendmessage($from_id, sprintf($textbotlang['users']['buy']['create_failed_refund'], $price_fmt), $keyboard, 'HTML');
            $admin_extra = "

💰 مبلغ {$price_fmt} تومان به کیف پول کاربر برگشت داده شد.";
        } else {
            sendmessage($from_id, $textbotlang['users']['sell']['ErrorConfig'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
            $admin_extra = "

ℹ️ موجودی کاربر کم نشده بود؛ برگشت وجه انجام نشد.";
        }
        $texterros = sprintf($textbotlang['users']['buy']['errorInCreate'], $err_msg, $from_id, $username);
        $texterros .= $admin_extra;
        foreach ($admin_ids as $admin) {
            sendmessage($admin, $texterros, null, 'HTML');
        }
        if (function_exists('sendChannelReport') && isset($textbotlang['Admin']['Report']['create_error'])) {
            $refund_txt = ($refunded > 0) ? (number_format($refunded) . ' تومان برگشت شد') : 'برگشت وجه نداشت';
            $panel_n = $user['Processing_value'] ?? ($info_product['Location'] ?? '-');
            $uname_try = $username_ac ?? '-';
            $ch_err = sprintf(
                $textbotlang['Admin']['Report']['create_error'],
                $from_id,
                $username ?? '-',
                $uname_try,
                $panel_n,
                $err_msg,
                $refund_txt,
                'خرید از کیف پول'
            );
            sendChannelReport('rpt_create_error', $ch_err);
        }
        step('home', $from_id);
        return;
    }
    if (!empty($dataoutput['username']) && isset($randomString)) {
        update("invoice", "username", $dataoutput['username'], "id_invoice", $randomString);
        $username_ac = $dataoutput['username'];
    }
    if ($datain == "confirmandgetserviceDiscount") {
        // نسخه 2.6.47: کد در $partsdic[1] است (dis_CODE_PRICE)؛ قبلاً «dis» خوانده می‌شد و شمارش استفاده کد بالا نمی‌رفت
        $__dcode = strval($partsdic[1] ?? '');
        $SellDiscountlimit = $__dcode !== '' ? select("DiscountSell", "*", "codeDiscount", $__dcode, "select") : false;
        if (is_array($SellDiscountlimit)) {
            $value = intval($SellDiscountlimit['usedDiscount']) + 1;
            update("DiscountSell", "usedDiscount", $value, "codeDiscount", $__dcode);
        }
        // نسخه 2.6.62: گزارش جدای کد تخفیف حذف شد؛ کد در همان گزارش خرید می‌آید
        $__buy_dc_code = $__dcode;
    }
    $affiliatescommission = select("affiliates", "*", null, null, "select");
    if (is_array($affiliatescommission)
        && (($affiliatescommission['status_commission'] ?? '') == "oncommission")
        && !empty($user['affiliates'])
        && strval($user['affiliates']) !== "0"
        && intval($user['affiliates']) > 0
        && intval($user['affiliates']) !== intval($from_id)
    ) {
        $aff_pct = floatval($affiliatescommission['affiliatespercentage'] ?? 0);
        $result_int = intval(round((floatval($priceproduct) * $aff_pct) / 100.0));
        $aff_uid = intval($user['affiliates']);
        if ($result_int > 0) {
            $user_Balance = select("user", "*", "id", $aff_uid, "select");
            if (is_array($user_Balance)) {
                if (function_exists('atomicAddBalance')) {
                    atomicAddBalance($aff_uid, $result_int);
                } else {
                    $Balance_prim = intval($user_Balance['Balance'] ?? 0) + $result_int;
                    update("user", "Balance", $Balance_prim, "id", $aff_uid);
                }
                if (function_exists('addAffiliatesBalance')) {
                    addAffiliatesBalance($aff_uid, $result_int);
                }
                $result_fmt = number_format($result_int);
                $textadd = sprintf($textbotlang['users']['affiliates']['porsantuser'] ?? "🎁 پورسانت %s تومان واریز شد.", $result_fmt) . botUserBalanceLine($aff_uid);
                sendmessage($aff_uid, $textadd, botMenuForBalance($aff_uid), 'HTML');
                if (function_exists('sendChannelReport')) {
                    $__buy_amt = number_format(intval($priceproduct));
                    $__pct_l = rtrim(rtrim(number_format($aff_pct, 2, '.', ''), '0'), '.');
                    $__svc = htmlspecialchars(strval($username_ac ?? $user['Processing_value'] ?? ''), ENT_QUOTES, 'UTF-8');
                    sendChannelReport(
                        'rpt_affiliate_buy',
                        "🤝 <b>پورسانت خرید (مشارکت در فروش)</b>
"
                        . "👤 معرف: <code>{$aff_uid}</code>
"
                        . "🛒 خریدار: <code>" . intval($from_id) . "</code>
"
                        . "📦 مبلغ خرید: <b>{$__buy_amt}</b> تومان
"
                        . "📊 درصد: <b>{$__pct_l}٪</b>
"
                        . "💰 پورسانت واریزی: <b>{$result_fmt}</b> تومان
"
                        . "🔑 سرویس: <code>{$__svc}</code>
"
                    );
                }
            }
        }
    }
    $link_config = "";
    $text_config = "";
    $config = "";
    $configqr = "";
    if ($marzban_list_get['sublink'] == "onsublink") {
        $output_config_link = $dataoutput['subscription_url'];
        $link_config = $output_config_link;
    }
    if ($marzban_list_get['configManual'] == "onconfig") {
        if (is_array($dataoutput['configs']) and count($dataoutput['configs']) != 0) {
            foreach ($dataoutput['configs'] as $configs) {
                $config .= "\n" . $configs;
                $configqr .= $configs;
            }
        } else {
            $config .= "";
            $configqr .= "";
        }
        $text_config = $config;
    }
    $Shoppinginfo = null; // دکمه آموزش استفاده حذف شد
    if ($marzban_list_get['type'] == "wgdashboard") {
        $textcreatuser = sprintf($textbotlang['users']['buy']['createservicewgbuy'], $username_ac, $info_product['name_product']);
        $Shoppinginfo = function_exists('serviceInfoKeyboard') ? serviceInfoKeyboard(intval($info_product['Service_time'] ?? 0) . ' روز', intval($info_product['Volume_constraint'] ?? 0) . ' گیگابایت') : null;
    } elseif ($marzban_list_get['type'] == "mikrotik") {
        $textcreatuser = sprintf($textbotlang['users']['buy']['createservice_mikrotik_buy'], $username_ac, $dataoutput['subscription_url'], $info_product['name_product']);
        $Shoppinginfo = function_exists('serviceInfoKeyboard') ? serviceInfoKeyboard(intval($info_product['Service_time'] ?? 0) . ' روز', intval($info_product['Volume_constraint'] ?? 0) . ' گیگابایت') : null;
    } else {
        $textcreatuser = sprintf($textbotlang['users']['buy']['createservice'], $username_ac, $info_product['name_product'], $text_config, $link_config);
        $GLOBALS['__bot_buy_effect'] = '5046509860389126442'; // نسخه 2.6.51: افکت 🎉
        $Shoppinginfo = function_exists('serviceInfoKeyboard') ? serviceInfoKeyboard(intval($info_product['Service_time'] ?? 0) . ' روز', intval($info_product['Volume_constraint'] ?? 0) . ' گیگابایت') : null;
    }
    // نسخه 2.6.11: مبلغ کسرشده و موجودی فعلی زیر پیام «سرویس فعال شد»
    if (isset($__bal_after_buy)) {
        $textcreatuser .= "\n\n" . (intval($__buy_deducted ?? 0) > 0
            ? "💰 مبلغ کسرشده: <b>" . number_format(intval($__buy_deducted)) . "</b> تومان"
            : "🎁 با کد تخفیف رایگان")
            . "\n👛 موجودی فعلی: <b>" . number_format($__bal_after_buy) . "</b> تومان";
    }
    if ($marzban_list_get['type'] == "mikrotik") {
        sendmessage($from_id, $textcreatuser, $Shoppinginfo, 'HTML');
        if (function_exists('botFinishBuyInvoiceMsg')) { botFinishBuyInvoiceMsg($from_id, $__inv_mid ?? 0, $info_product['name_product'] ?? '', $__buy_deducted ?? 0, true); }
        sendmessage($from_id, ($textbotlang['users']['menu_main'] ?? '🏠 منوی اصلی'), (botMenuForBalance($from_id) ?: $keyboard), 'HTML');
    } else {
        if ($marzban_list_get['sublink'] == "onsublink") {
            $urlimage = "$from_id$randomString.png";
            $writer = new PngWriter();
            $qrCode = QrCode::create($output_config_link)
                ->setEncoding(new Encoding('UTF-8'))
                ->setErrorCorrectionLevel(ErrorCorrectionLevel::Low)
                ->setSize(400)
                ->setMargin(0)
                ->setRoundBlockSizeMode(RoundBlockSizeMode::Margin);
            $result = $writer->write($qrCode, null, null);
            $result->saveToFile($urlimage);
            $__photo_ok = false;
            if (function_exists('deliverServiceConfigToUser') && !empty($output_config_link)) {
                $__photo_ok = deliverServiceConfigToUser($from_id, $textcreatuser, $Shoppinginfo, $output_config_link);
            } else {
                $__pr = function_exists('telegramRetry')
                    ? telegramRetry('sendPhoto', [
                        'chat_id' => $from_id,
                        'photo' => new CURLFile($urlimage),
                        'reply_markup' => $Shoppinginfo,
                        'caption' => $textcreatuser,
                        'parse_mode' => "HTML",
                    ], 3)
                    : telegram('sendphoto', [
                        'chat_id' => $from_id,
                        'photo' => new CURLFile($urlimage),
                        'reply_markup' => $Shoppinginfo,
                        'caption' => $textcreatuser,
                        'parse_mode' => "HTML",
                    ]);
                $__photo_ok = function_exists('telegramOk') ? telegramOk($__pr) : (is_array($__pr) && !empty($__pr['ok']));
                if (!$__photo_ok) {
                    sendmessage($from_id, $textcreatuser, $Shoppinginfo, 'HTML');
                }
            }
            @unlink($urlimage);
            if ($marzban_list_get['type'] == "wgdashboard") {
                $urldocs = "{$marzban_list_get['inboundid']}_{$randomString}.conf";
                file_put_contents($urldocs, $output_config_link);
                sendDocument($from_id, $urldocs, $textbotlang['users']['buy']['configwg']);
                @unlink($urldocs);
            }
            if (function_exists('botFinishBuyInvoiceMsg')) { botFinishBuyInvoiceMsg($from_id, $__inv_mid ?? 0, $info_product['name_product'] ?? '', $__buy_deducted ?? 0, true); }
            sendmessage($from_id, ($textbotlang['users']['menu_main'] ?? '🏠 منوی اصلی'), (botMenuForBalance($from_id) ?: $keyboard), 'HTML');
        } elseif ($marzban_list_get['config'] == "onconfig") {
            if (count($dataoutput['configs']) == 1) {
                $urlimage = "$from_id$randomString.png";
                $writer = new PngWriter();
                $qrCode = QrCode::create($configqr)
                    ->setEncoding(new Encoding('UTF-8'))
                    ->setErrorCorrectionLevel(ErrorCorrectionLevel::Low)
                    ->setSize(400)
                    ->setMargin(0)
                    ->setRoundBlockSizeMode(RoundBlockSizeMode::Margin);
                $result = $writer->write($qrCode, null, null);
                $result->saveToFile($urlimage);
                telegram('sendphoto', [
                    'chat_id' => $from_id,
                    'photo' => new CURLFile($urlimage),
                    'reply_markup' => $Shoppinginfo,
                    'caption' => $textcreatuser,
                    'parse_mode' => "HTML",
                ]);
                unlink($urlimage);
                // نسخه 2.6.91: بعد از ارسال کانفیگ، کیبورد منوی اصلی هم باز شود
                sendmessage($from_id, ($textbotlang['users']['menu_main'] ?? '🏠 منوی اصلی'), (botMenuForBalance($from_id) ?: $keyboard), 'HTML');
            } else {
                sendmessage($from_id, $textcreatuser, $Shoppinginfo, 'HTML');
                // نسخه 2.6.91: بعد از ارسال کانفیگ، کیبورد منوی اصلی هم باز شود
                sendmessage($from_id, ($textbotlang['users']['menu_main'] ?? '🏠 منوی اصلی'), (botMenuForBalance($from_id) ?: $keyboard), 'HTML');
            }
        } else {
            sendmessage($from_id, $textcreatuser, $Shoppinginfo, 'HTML');
            if (function_exists('botFinishBuyInvoiceMsg')) { botFinishBuyInvoiceMsg($from_id, $__inv_mid ?? 0, $info_product['name_product'] ?? '', $__buy_deducted ?? 0, true); }
            sendmessage($from_id, ($textbotlang['users']['menu_main'] ?? '🏠 منوی اصلی'), (botMenuForBalance($from_id) ?: $keyboard), 'HTML');
        }
    }
    // موجودی قبلاً اتمیک کسر شده — فقط لاگ و آزادسازی قفل
    $Balance_prim = intval($Balance_prim ?? 0);
    if (function_exists('paymentReleaseLock') && isset($__buy_lock) && is_array($__buy_lock)) {
        paymentReleaseLock($__buy_lock);
    }
    if (function_exists('logWalletTx')) {
        logWalletTx($from_id, 'buy', intval($priceproduct), $Balance_prim, 'خرید سرویس: ' . ($username_ac ?? ''));
    }
    if (function_exists('recordSale')) {
        recordSale($from_id, intval($priceproduct), 'buy', $username_ac ?? null, null);
    }
    // موجودی بعد از کسر — از مقدار محاسبه‌شده (نه number_format+intval که برای اعداد بالای 999 می‌شود 1)
    $bal_after_fmt = number_format($Balance_prim);
    // نسخه 2.6.115: گزارش کانال باید مبلغ واقعا کسرشده (با تخفیف وفاداری/کد) را نشان دهد، نه قیمت خام محصول
    $price_fmt = number_format(intval($priceproduct));
    $active_svc_buy = function_exists('countUserActiveServices') ? countUserActiveServices($from_id) : 0;
    // نسخه 2.6.118: خط سطح وفاداری زیر سرویس فعال در گزارش کانال خرید جدید (فقط اگر قابلیت روشن و کاربر واجد شرایط باشد)
    $__loy_line_buy_rpt = (function_exists('botLoyaltyAccountLine')) ? botLoyaltyAccountLine($from_id, true) : '';
    $text_report = sprintf($textbotlang['users']['Report']['reportbuy'], $username_ac, $price_fmt, $info_product['Volume_constraint'], $from_id, $username, $active_svc_buy . $__loy_line_buy_rpt, $user['Processing_value'], $bal_after_fmt);
    // نسخه 2.6.62: کد تخفیف و مبلغ پرداختی در همان گزارش خرید
    if (!empty($__buy_dc_code) && function_exists('botReceiptDiscountLine')) {
        $text_report .= "\n" . botReceiptDiscountLine('extdis|' . $__buy_dc_code)
            . "\n💸 پرداختی بعد از تخفیف: <b>" . number_format(intval($priceproduct)) . "</b> تومان";
    }
    if (function_exists('sendChannelReport')) { sendChannelReport('rpt_buy', $text_report); }
    elseif (isset($setting['Channel_Report']) && strlen($setting['Channel_Report']) > 0) {
        sendmessage($setting['Channel_Report'], $text_report, null, 'HTML');
    }
    step('home', $from_id);
} elseif ($datain == "aptdc") {
    // دکمه قدیمی روی پیش‌فاکتورهای قبلی: اگر کد تخفیفی نمانده، فقط اطلاع بده
    if (empty($__has_sell_discount)) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'در حال حاضر کد تخفیف فعالی وجود ندارد.', 'show_alert' => true]);
        return;
    }
    sendmessage($from_id, $textbotlang['users']['Discount']['getcodesell'], $backuser, 'HTML');
    step('getcodesellDiscount', $from_id);
    deletemessage($from_id, $message_id);
} elseif ($user['step'] == "getcodesellDiscount") {
    // نسخه 2.6.19: بدون حساسیت به حروف بزرگ/کوچک
    $text = function_exists('botCanonCode') ? botCanonCode($text, (array) $SellDiscount) : $text;
    if (!in_array($text, $SellDiscount)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['notcode'], $backuser, 'HTML');
        return;
    }
    $SellDiscountlimit = select("DiscountSell", "*", "codeDiscount", $text, "select");
    if ($SellDiscountlimit == false) {
        sendmessage($from_id, $textbotlang['Admin']['Discount']['invalidcodedis'], null, 'HTML');
        return;
    }
    // نسخه 2.6.63: کد شخصی فقط برای صاحبش
    if (function_exists('botDiscountNotOwner') && botDiscountNotOwner($SellDiscountlimit, $from_id)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['notcode'], $backuser, 'HTML');
        return;
    }
    $stmt = $pdo->prepare("SELECT * FROM product WHERE code_product = :code AND (location = :loc1 OR location = '/all') LIMIT 1");
    $stmt->bindValue(':code', $user['Processing_value_one']);
    $stmt->bindValue(':loc1', $user['Processing_value']);
    $stmt->execute();
    $info_product = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($info_product == false) {
        sendmessage($from_id, $textbotlang['users']['status']['error2'], (function_exists('botErrorKeyboard') ? botErrorKeyboard() : $keyboard), 'HTML');
        step('home', $from_id);
        return;
    }
    // نسخه 2.6.47: >= به جای == (اگر شمارش از سقف رد شده بود، کد باز هم قبول می‌شد)
    if (intval($SellDiscountlimit['usedDiscount']) >= intval($SellDiscountlimit['limitDiscount'])) {
        sendmessage($from_id, $textbotlang['users']['Discount']['erorrlimit'], null, 'HTML');
        return;
    }
    if (function_exists('botDiscountExpired') && botDiscountExpired($SellDiscountlimit)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['expired'] ?? '⌛ مهلت این کد تخفیف تمام شده است.', $backuser, 'HTML');
        return;
    }
    if ($SellDiscountlimit['usefirst'] == "1") {
        $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :id_user");
        $stmt->bindParam(':id_user', $from_id);
        $stmt->execute();
        $countinvoice = $stmt->rowCount();
        if ($countinvoice != 0) {
            sendmessage($from_id, $textbotlang['users']['Discount']['firstdiscount'], null, 'HTML');
            return;
        }
    }
    sendmessage($from_id, $textbotlang['users']['Discount']['correctcode'], $keyboard, 'HTML');
    step('payment', $from_id);
    // نسخه 2.6.114: تخفیف وفاداری قبل از کد تخفیف دستی اعمال میشود (هر دو روی هم اعمال میشوند)
    $info_product['price_product'] = (function_exists('applyLoyaltyDiscount')) ? applyLoyaltyDiscount($from_id, intval($info_product['price_product'])) : $info_product['price_product'];
    $result = ($SellDiscountlimit['price'] / 100) * $info_product['price_product'];

    $info_product['price_product'] = $info_product['price_product'] - $result;
    $info_product['price_product'] = round($info_product['price_product']);
    if ($info_product['price_product'] < 0)
        $info_product['price_product'] = 0;
    $textin = sprintf(
        $textbotlang['users']['buy']['invoicebuy'],
        $user['Processing_value_tow'],
        $info_product['name_product'],
        $info_product['Service_time'],
        number_format(intval($info_product['price_product'])),
        botVolLabel($info_product['Volume_constraint']),
        number_format(intval($user['Balance'])),
        botPricePerGbText($info_product['price_product'], $info_product['Volume_constraint'], "\n") . botInvoiceBalanceLine($info_product['price_product'], $user['Balance'])
    );
    $paymentDiscount = json_encode([
        'inline_keyboard' => [
            [['text' => $textbotlang['users']['buy']['payandGet'], 'callback_data' => "confirmandgetserviceDiscount"]],
            [['text' => $textbotlang['users']['buy']['cancel'] ?? '❌ انصراف', 'callback_data' => "backuser"]]
        ]
    ]);
    $parametrsendvalue = "dis_" . $text . "_" . $info_product['price_product'];
    update("user", "Processing_value_four", $parametrsendvalue, "id", $from_id);
    sendmessage($from_id, $textin, $paymentDiscount, 'HTML');
}



#-------------------[ text_Add_Balance ]---------------------#
if ($text == $datatextbot['text_Add_Balance'] || $text == "/wallet" || $datain == "acc_wallet") {
    if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_deposit_closed', $textbotlang['users']['Balance']['deposit_closed']), $keyboard, 'HTML');
        return;
    }

    update("user", "Processing_value", "0", "id", $from_id);
    update("user", "Processing_value_one", "0", "id", $from_id);
    update("user", "Processing_value_tow", "0", "id", $from_id);
    if ($setting['get_number'] == "1" && $user['step'] != "get_number" && $user['number'] == "none") {
        sendmessage($from_id, (function_exists('getEditableBotText') ? getEditableBotText('msg_phone_verify', $textbotlang['users']['number']['Confirming']) : $textbotlang['users']['number']['Confirming']), $request_contact, 'HTML');
        step('get_number', $from_id);
    }
    if ($user['number'] == "none" && $setting['get_number'] == "1")
        return;
    $pkgs = getBalancePackages();
    if (count($pkgs) > 0) {
        botShowMsg($from_id, (function_exists('botBalanceMenuText') ? botBalanceMenuText($user) : ($textbotlang['users']['Balance']['choose_package'] ?? "یک پکیج انتخاب کنید یا مبلغ دلخواه وارد کنید:")), buildBalancePackageUserKeyboard(), 'HTML');
        step('home', $from_id);
    } else {
        $depLim = getDepositLimits();
        sendmessage($from_id, sprintf($textbotlang['users']['Balance']['priceinput'], formatToman($depLim['min']), formatToman($depLim['max'])), (function_exists('botMinDepositKeyboard') ? botMinDepositKeyboard($depLim['min']) : $backuser), 'HTML');
        step('getprice', $from_id);
    }
} elseif ($datain == "balpkg_list" || $datain == "balpkg_header") {
    if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_deposit_closed', $textbotlang['users']['Balance']['deposit_closed']), $keyboard, 'HTML');
        return;
    }
    $pkgs = function_exists('getBalancePackages') ? getBalancePackages() : [];
    if (count($pkgs) === 0) {
        if (!empty($callback_query_id)) {
            telegram('answerCallbackQuery', [
                'callback_query_id' => $callback_query_id,
                'text' => 'پکیجی تعریف نشده است',
                'show_alert' => true,
            ]);
        }
        return;
    }
    $list_text = $textbotlang['users']['Balance']['packages_list_title'] ?? "🎁 پکیج‌های تخفیف‌دار (قیمت به تومان)\n\nیک پکیج را انتخاب کنید:";
    $list_kb = function_exists('buildBalancePackageListKeyboard') ? buildBalancePackageListKeyboard() : null;
    if (!empty($message_id)) {
        Editmessagetext($from_id, $message_id, $list_text, $list_kb);
    } else {
        sendmessage($from_id, $list_text, $list_kb, 'HTML');
    }
} elseif ($datain == "balpkg_menu") {
    $menu_text = function_exists('botBalanceMenuText') ? botBalanceMenuText($user) : ($textbotlang['users']['Balance']['choose_package'] ?? "💰 افزایش موجودی");
    $menu_kb = function_exists('buildBalancePackageUserKeyboard') ? buildBalancePackageUserKeyboard() : null;
    if (!empty($message_id)) {
        Editmessagetext($from_id, $message_id, $menu_text, $menu_kb);
    } else {
        sendmessage($from_id, $menu_text, $menu_kb, 'HTML');
    }
} elseif ($datain == "balpkg_custom") {
    if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_deposit_closed', $textbotlang['users']['Balance']['deposit_closed']), $keyboard, 'HTML');
        return;
    }
    $depLim = getDepositLimits();
    deletemessage($from_id, $message_id);
    update("user", "Processing_value_tow", "0", "id", $from_id);
    update("user", "Processing_value_one", "0", "id", $from_id);
    sendmessage($from_id, sprintf($textbotlang['users']['Balance']['priceinput'], formatToman($depLim['min']), formatToman($depLim['max'])), (function_exists('botMinDepositKeyboard') ? botMinDepositKeyboard($depLim['min']) : $backuser), 'HTML');
    step('getprice', $from_id);
} elseif (preg_match('/^balpkg_(.+)$/', strval($datain), $m_bp) && $datain != "balpkg_custom" && $datain != "balpkg_header" && $datain != "balpkg_list" && $datain != "balpkg_menu") {
    if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_deposit_closed', $textbotlang['users']['Balance']['deposit_closed']), $keyboard, 'HTML');
        return;
    }
    $pkg = getBalancePackageById($m_bp[1]);
    if (!$pkg) {
        sendmessage($from_id, $textbotlang['users']['buy']['package_not_found'], $keyboard, 'HTML');
        return;
    }
    $pay = getBalancePackagePayAmount($pkg['amount'], $pkg['discount']);
    $depLim = getDepositLimits();
    if ($pay < $depLim['min'] || $pay > $depLim['max']) {
        sendmessage($from_id, sprintf($textbotlang['users']['Balance']['errorpricelimit'], formatToman($depLim['min']), formatToman($depLim['max'])), $keyboard, 'HTML');
        return;
    }
    update("user", "Processing_value", strval($pay), "id", $from_id);
    update("user", "Processing_value_one", strval($pkg['amount']), "id", $from_id);
    update("user", "Processing_value_tow", "balpkg", "id", $from_id);
    deletemessage($from_id, $message_id);
    $disc = rtrim(rtrim(number_format($pkg['discount'], 1, '.', ''), '0'), '.');
    $info = sprintf(
        $textbotlang['users']['Balance']['package_selected'] ?? "🎁 پکیج انتخاب شد
اعتبار: %s تومان
تخفیف: %s٪
مبلغ قابل پرداخت: %s تومان

روش پرداخت را انتخاب کنید:",
        formatToman($pkg['amount']),
        $disc,
        formatToman($pay)
    );
    if (function_exists('presentPaymentMethods')) {
        presentPaymentMethods($from_id, $info);
    } else {
        sendmessage($from_id, $info, $step_payment, 'HTML');
        step('get_step_payment', $from_id);
    }
} elseif ($user['step'] == "getprice") {
    if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_deposit_closed', $textbotlang['users']['Balance']['deposit_closed']), $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    // نسخه 2.3.4: ارقام فارسی/عربی و جداکننده قبول شود
    if (isset($text) && is_string($text)) {
        $text = str_replace([',', '٬', '،', ' '], '', function_exists('botNormalizeDigits') ? botNormalizeDigits(trim($text)) : trim($text));
    }
    if (!is_string($text) || $text === '' || !ctype_digit($text))
        return sendmessage($from_id, $textbotlang['users']['Balance']['errorprice'], $backuser, 'HTML');
    $depLim = getDepositLimits();
    if (intval($text) > $depLim['max'] || intval($text) < $depLim['min']) {
        return sendmessage($from_id, sprintf($textbotlang['users']['Balance']['errorpricelimit'], formatToman($depLim['min']), formatToman($depLim['max'])), null, 'HTML');
    }
    update("user", "Processing_value", $text, "id", $from_id);
    update("user", "Processing_value_one", "0", "id", $from_id);
    update("user", "Processing_value_tow", "0", "id", $from_id);
    if (function_exists('presentPaymentMethods')) {
        presentPaymentMethods($from_id, $textbotlang['users']['Balance']['selectPatment']);
    } else {
        sendmessage($from_id, $textbotlang['users']['Balance']['selectPatment'], $step_payment, 'HTML');
        step('get_step_payment', $from_id);
    }
} elseif ($user['step'] == "get_step_payment") {
    if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
        sendmessage($from_id, getEditableBotText('msg_deposit_closed', $textbotlang['users']['Balance']['deposit_closed']), $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    if (isset($user['Processing_value']) && is_numeric($user['Processing_value']) && intval($user['Processing_value']) > 0 && intval($user['Processing_value']) < getDepositLimits()['min']) {
        sendmessage($from_id, msgShortfallBelowMin('pay'), $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    if ($datain == "svc_info_noop") {
    return;
}
if ($datain == "cart_to_offline" || $datain == "iranpay" || $datain == "sheba_offline") {
        if (function_exists('executePaymentMethod')) {
            executePaymentMethod($from_id, $datain, $message_id);
        }
    }

} elseif ($user['step'] == "cart_to_cart_user" || $user['step'] == "crypto_receipt_user" || $user['step'] == "sheba_receipt_user") {
    // قبول عکس عادی یا فایل تصویری (document با mime image/*)
    $__receipt_file_id = '';
    if (!empty($photo) && !empty($photoid)) {
        $__receipt_file_id = $photoid;
    } elseif (!empty($update['message']['document'])) {
        $__doc = $update['message']['document'];
        $__mime = strval($__doc['mime_type'] ?? '');
        if (strpos($__mime, 'image/') === 0 && !empty($__doc['file_id'])) {
            $__receipt_file_id = strval($__doc['file_id']);
            $photo = true;
            $photoid = $__receipt_file_id;
        }
    }

    if ($__receipt_file_id === '') {
        // متن آزاد → راهنمایی بده و در همین مرحله بمان
        if (isset($text) && is_string($text) && trim($text) !== '') {
            $__is_menu = (function_exists('isSupportNavKeyboardText') && isSupportNavKeyboardText($text));
            $__is_copy = (function_exists('mb_strpos') ? mb_strpos($text, 'کپی') !== false : strpos($text, 'کپی') !== false);
            $__is_back = (
                $text === ($textbotlang['users']['backhome'] ?? '')
                || $text === ($textbotlang['users']['backmenu'] ?? '')
                || (function_exists('mb_strpos') && mb_strpos($text, 'منوی اصلی') !== false)
            );
            if ($__is_menu || $__is_back) {
                step('home', $from_id);
                $user['step'] = 'home';
                if ($__is_back) {
                    sendmessage($from_id, $textbotlang['users']['back'] ?? 'به منوی اصلی برگشتید.', $keyboard, 'HTML');
                    return;
                }
                // دکمه منو: step پاک شد تا هندلر اصلی کار کند
            } elseif ($__is_copy) {
                // کپی مبلغ/کارت — step را نگه دار
                return;
            } else {
                sendmessage(
                    $from_id,
                    (function_exists('getEditableBotText') ? getEditableBotText('msg_receipt_need_photo', "📸 لطفاً <b>عکس رسید</b> را ارسال کنید.
متن پذیرفته نمی‌شود؛ فقط تصویر رسید را بفرستید.") : "📸 لطفاً <b>عکس رسید</b> را ارسال کنید.
متن پذیرفته نمی‌شود؛ فقط تصویر رسید را بفرستید."),
                    $backuser ?? $keyboard,
                    'HTML'
                );
                // step همان cart_to_cart_user / crypto_receipt_user می‌ماند
                return;
            }
        } elseif (isset($datain) && is_string($datain) && $datain !== '') {
            if (in_array($datain, ['backuser', 'mainmenu'], true)) {
                step('home', $from_id);
                sendmessage($from_id, $textbotlang['users']['back'] ?? 'به منوی اصلی برگشتید.', $keyboard, 'HTML');
                return;
            }
            // سایر کالبک‌ها: step را نگه دار مگر منو
            return;
        } else {
            sendmessage(
                $from_id,
                $textbotlang['users']['Balance']['Invalid-receipt']
                    ?? "❌ رسید نامعتبر است.
فقط <b>عکس</b> رسید را ارسال کنید.",
                $backuser ?? null,
                'HTML'
            );
            return;
        }
    }

    if ($__receipt_file_id === '' && empty($photo)) {
        return;
    }
    if ($__receipt_file_id !== '') {
        $photoid = $__receipt_file_id;
        $photo = true;
    }

    // اگر از قبل رسید waiting دارد: فقط اگر تازه باشد بلاک کن؛ قدیمی‌ها را منقضی کن
    try {
        $st_dup = $pdo->prepare("SELECT id, id_order, price, time FROM Payment_report WHERE id_user = ? AND payment_Status = 'waiting' ORDER BY id DESC LIMIT 5");
        $st_dup->execute([strval($from_id)]);
        $dups = $st_dup->fetchAll(PDO::FETCH_ASSOC) ?: [];
        // اگر با str پیدا نشد (نوع id_user)، با int هم امتحان کن
        if (!$dups) {
            $st_dup->execute([intval($from_id)]);
            $dups = $st_dup->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        $__wait_limit_sec = 3600; // 1 ساعت — مطابق متن راهنما
        $__now = time();
        $__fresh = null;
        foreach ($dups as $__row) {
            $__ts = 0;
            $__traw = strval($__row['time'] ?? '');
            if ($__traw !== '') {
                // فرمت ذخیره‌شده: Y/m/d H:i:s
                $__norm = str_replace('/', '-', $__traw);
                $__parsed = strtotime($__norm);
                if ($__parsed !== false) {
                    $__ts = intval($__parsed);
                }
            }
            $__age = ($__ts > 0) ? ($__now - $__ts) : 999999;
            if ($__age <= $__wait_limit_sec) {
                $__fresh = $__row;
                break;
            }
            // قدیمی‌تر از ۱ ساعت → منقضی تا کاربر گیر نکند و لیست ادمین هم تمیز شود
            try {
                $st_exp = $pdo->prepare("UPDATE Payment_report SET payment_Status = 'expired', dec_not_confirmed = COALESCE(NULLIF(dec_not_confirmed,''), 'auto-expired after 1h idle') WHERE id = ? AND payment_Status = 'waiting'");
                $st_exp->execute([intval($__row['id'])]);
            } catch (Throwable $e_exp) {
                try {
                    $st_exp2 = $pdo->prepare("UPDATE Payment_report SET payment_Status = 'expired' WHERE id = ? AND payment_Status = 'waiting'");
                    $st_exp2->execute([intval($__row['id'])]);
                } catch (Throwable $e_exp2) {}
            }
        }
        if ($__fresh) {
            $__oid = htmlspecialchars(strval($__fresh['id_order'] ?? ''), ENT_QUOTES, 'UTF-8');
            $__prc = number_format(intval($__fresh['price'] ?? 0));
            step('home', $from_id);
            sendmessage(
                $from_id,
                "✅ رسید قبلی شما ثبت شده و در انتظار تأیید مدیریت است.\n"
                . "🧾 کد: <code>{$__oid}</code>\n"
                . "💰 مبلغ: {$__prc} تومان\n\n"
                . "لطفاً دوباره ارسال نکنید و صبور باشید.\n"
                . "فقط در صورت عدم تأیید تا یک ساعت، به پشتیبانی پیام بدهید.",
                $keyboard,
                'HTML'
            );
            return;
        }
    } catch (Throwable $e) {
        // ادامه ثبت عادی
    }

    // قفل کوتاه برای جلوگیری از race (webhook retry همزمان)
    $__rcpt_lock = sys_get_temp_dir() . '/mirza_receipt_' . intval($from_id) . '.lock';
    $__rcpt_fp = @fopen($__rcpt_lock, 'c+');
    if ($__rcpt_fp) {
        if (!@flock($__rcpt_fp, LOCK_EX | LOCK_NB)) {
            step('home', $from_id);
            sendmessage($from_id, "⏳ رسید شما در حال ثبت است؛ لطفاً چند لحظه صبر کنید و دوباره نفرستید.", $keyboard, 'HTML');
            return;
        }
    }

    // زود step را عوض کن تا retry تلگرام دوباره وارد این شاخه نشود
    step('home', $from_id);

    $dateacc = date('Y/m/d H:i:s');
    $randomString = bin2hex(random_bytes(5));
    $payment_Status = "waiting";
    $Payment_Method = ($user['step'] == "crypto_receipt_user") ? "crypto" : (($user['step'] == "sheba_receipt_user") ? "sheba" : "cart to cart");
    $pv_tow = strval($user['Processing_value_tow'] ?? '');
    if ($pv_tow == "getconfigafterpay") {
        $invoice = "{$user['Processing_value_tow']}|{$user['Processing_value_one']}";
    } elseif (strpos($pv_tow, 'extendafterpay|') === 0) {
        $invoice = $pv_tow;
    } elseif (strpos($pv_tow, 'reseller_volume|') === 0) {
        $invoice = $pv_tow;
    } elseif ($pv_tow == "balpkg" && intval($user['Processing_value_one']) > 0) {
        $invoice = "balpkg|" . intval($user['Processing_value_one']);
    } else {
        $invoice = "0|0";
    }

    // مبلغ باید عددی باشد (گاهی Processing_value به‌اشتباه یوزرنیم می‌ماند)
    $pay_price_raw = strval($user['Processing_value'] ?? '0');
    $pay_price = intval(preg_replace('/[^0-9]/', '', $pay_price_raw));
    if ($pay_price <= 0 && strpos($pv_tow, 'extendafterpay|') === 0) {
        $parts_e = explode('|', $pv_tow);
        $code_e = strval($parts_e[2] ?? ($user['Processing_value_one'] ?? ''));
        if ($code_e !== '') {
            $prod_e = select("product", "*", "code_product", $code_e, "select");
            if (is_array($prod_e) && intval($prod_e['price_product'] ?? 0) > 0) {
                $bal_row_e = select("user", "Balance", "id", $from_id, "select");
                $bal_e = is_array($bal_row_e) ? intval($bal_row_e['Balance'] ?? 0) : intval($bal_row_e);
                $full_e = intval($prod_e['price_product']);
                $pay_price = max(1, $full_e - max(0, $bal_e));
            }
        }
    }
    if ($pay_price <= 0) {
        if ($__rcpt_fp) {
            @flock($__rcpt_fp, LOCK_UN);
            @fclose($__rcpt_fp);
            @unlink($__rcpt_lock);
        }
        sendmessage(
            $from_id,
            "❌ مبلغ پرداخت نامعتبر است.\nلطفاً دوباره از ابتدا تمدید/افزایش موجودی را انجام دهید.",
            $keyboard,
            'HTML'
        );
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO Payment_report (id_user, id_order, time, price, payment_Status, Payment_Method,invoice) VALUES (?, ?, ?, ?, ?, ?,?)");
    $stmt->bindParam(1, $from_id);
    $stmt->bindParam(2, $randomString);
    $stmt->bindParam(3, $dateacc);
    $stmt->bindParam(4, $pay_price, PDO::PARAM_STR);
    $stmt->bindParam(5, $payment_Status);
    $stmt->bindParam(6, $Payment_Method);
    $stmt->bindParam(7, $invoice);
    $stmt->execute();

    $Confirm_pay = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['Balance']['Confirmpaying'], 'callback_data' => "Confirm_pay_{$randomString}"],
                ['text' => $textbotlang['users']['Balance']['reject_pay'], 'callback_data' => "reject_pay_{$randomString}"],
            ],
            [
                ['text' => '👤 اطلاعات کاربر', 'callback_data' => "userinfo_pay_{$from_id}"],
            ]
        ]
    ]);
    $Processing_value = number_format($pay_price);
    $pay_note = '';
    $pv_tow_note = strval($user['Processing_value_tow'] ?? '');
    if (strpos($pv_tow_note, 'extendafterpay|') === 0) {
        $parts_n = explode('|', $pv_tow_note);
        // نسخه 2.6.40: بدون «نوع:» تکراری و خط خالی
        $pay_note = "🔄 تمدید سرویس <code>" . htmlspecialchars($parts_n[1] ?? '', ENT_QUOTES, 'UTF-8') . "</code>";
        // نسخه 2.6.50: در تمدید کارت‌به‌کارت، کد تخفیف در Processing_value_tow است (extendafterpay|user|code|price|DC)
        if (function_exists('botReceiptDiscountLine')) {
            $__rc_dc = strval($parts_n[4] ?? '');
            $pay_note .= $__rc_dc !== '' ? botReceiptDiscountLine('extdis|' . $__rc_dc) : botReceiptDiscountLine($user['Processing_value_four'] ?? '');
        }
    } elseif (strpos($pv_tow_note, 'reseller_volume|') === 0) {
        $parts_n = explode('|', $pv_tow_note);
        $adm_n = htmlspecialchars($parts_n[2] ?? '', ENT_QUOTES, 'UTF-8');
        $pay_note = "📦 خرید حجم پنل ریسلر" . ($adm_n !== '' ? "\n👤 ادمین: <code>{$adm_n}</code>" : '');
    } elseif (($user['Processing_value_tow'] ?? '') === 'balpkg' && intval($user['Processing_value_one'] ?? 0) > 0) {
        $credit_fmt = number_format(intval($user['Processing_value_one']));
        $pay_note = "🎁 <b>پکیج افزایش موجودی</b>\n💎 اعتبار واریزی: <b>{$credit_fmt}</b> تومان\n💰 مبلغ قابل پرداخت: <b>{$Processing_value}</b> تومان";
    } elseif (($user['Processing_value_tow'] ?? '') === 'getconfigafterpay') {
        $svc = htmlspecialchars(strval($user['Processing_value_one'] ?? '-'), ENT_QUOTES, 'UTF-8');
        $pay_note = "🛒 پرداخت برای خرید سرویس\n🔑 نام کاربری: <code>{$svc}</code>";
        // نسخه 2.6.40: اگر کد تخفیف زده، در رسید ادمین هم بیاید
        if (function_exists('botReceiptDiscountLine')) {
            $pay_note .= botReceiptDiscountLine($user['Processing_value_four'] ?? '');
        }
    } else {
        $pay_note = 'افزایش موجودی (مبلغ دلخواه)';
        if (!empty($caption)) {
            $pay_note .= "\n" . $caption;
        }
    }
    // نسخه 2.3.2: وقتی چند کارت فعال است، کارتی که به این کاربر نشان داده شد
    if ($Payment_Method === 'cart to cart' && function_exists('botGetCardShownForUser')) {
        $__shown = botGetCardShownForUser($from_id);
        $__shown_n = ($__shown !== '' && function_exists('botExtractCardNumber')) ? botExtractCardNumber($__shown) : '';
        if ($__shown !== '') {
            $pay_note .= "\n💳 کارت مقصد: <code>" . htmlspecialchars($__shown_n !== '' ? $__shown_n : mb_substr($__shown, 0, 60), ENT_QUOTES, 'UTF-8') . "</code>";
        }
    }
    // اگر تأیید خودکار کلی روشن است ولی برای این کاربر خاموش شده، زیر رسید به ادمین هشدار بده
    try {
        $global_auto = '0';
        if (function_exists('getPaySettingValue')) {
            $global_auto = strval(getPaySettingValue('auto_cart_confirm', '0'));
        } else {
            $row_ac = select("PaySetting", "ValuePay", "NamePay", "auto_cart_confirm", "select");
            if (is_array($row_ac)) {
                $global_auto = strval($row_ac['ValuePay'] ?? '0');
            } elseif (is_string($row_ac) || is_numeric($row_ac)) {
                $global_auto = strval($row_ac);
            }
        }
        if (function_exists('ensureUserCartAutoColumn')) {
            ensureUserCartAutoColumn();
        }
        $u_cart = select("user", "cart_auto_off", "id", $from_id, "select");
        $user_auto_off = 0;
        if (is_array($u_cart)) {
            $user_auto_off = intval($u_cart['cart_auto_off'] ?? 0);
        } elseif ($u_cart !== null && $u_cart !== false) {
            $user_auto_off = intval($u_cart);
        }
        if ($global_auto === '1' && $user_auto_off === 1) {
            $pay_note .= "\n\n<blockquote>🔴 <b>تأیید خودکار برای این کاربر غیرفعال است</b>\nباید دستی تأیید یا رد کنید.</blockquote>";
        }
    } catch (Throwable $e) {
        // نادیده
    }
    $active_svc = function_exists('countUserActiveServices') ? countUserActiveServices($from_id) : 0;
    // نسخه 2.6.116: خط سطح وفاداری زیر سرویس فعال در رسید واریزی (فقط اگر قابلیت روشن و کاربر واجد شرایط باشد)
    $__loy_line_rcpt = (function_exists('botLoyaltyAccountLine')) ? botLoyaltyAccountLine($from_id, true) : '';
    $textsendrasid = sprintf($textbotlang['users']['moeny']['cartresid'], $Processing_value, $from_id, $randomString, $username, $active_svc . $__loy_line_rcpt, $pay_note);
    $__adm_photo = [
        'photo' => $photoid,
        'reply_markup' => $Confirm_pay,
        'caption' => $textsendrasid,
        'parse_mode' => "HTML",
    ];
    $__admin_ok = 0;
    if (function_exists('notifyAdmins')) {
        $__nr = notifyAdmins('sendphoto', $__adm_photo, $admin_ids);
        $__admin_ok = intval($__nr['ok'] ?? 0);
        if (function_exists('botSaveReceiptMsgs')) {
            botSaveReceiptMsgs($randomString, $__nr['msgs'] ?? [], 'photo', $textsendrasid);
        }
        if ($__admin_ok === 0 && !empty($setting['Channel_Report'])) {
            $ch = telegramRetry('sendphoto', array_merge($__adm_photo, ['chat_id' => $setting['Channel_Report']]), 2);
            if (function_exists('telegramOk') && telegramOk($ch)) {
                $__admin_ok = 1;
                if (function_exists('botSaveReceiptMsgs') && isset($ch['result']['message_id'])) {
                    botSaveReceiptMsgs($randomString, [$setting['Channel_Report'] => intval($ch['result']['message_id'])], 'photo', $textsendrasid);
                }
            }
            telegramRetry('sendmessage', [
                'chat_id' => $setting['Channel_Report'],
                'text' => "⚠️ فیش واریزی به ادمین‌ها نرسید — در کانال ثبت شد.\n" . $textsendrasid,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ], 2);
        }
    } else {
        foreach ($admin_ids as $id_admin) {
            $r = telegramRetry('sendphoto', array_merge($__adm_photo, ['chat_id' => $id_admin]), 2);
            if (function_exists('telegramOk') && telegramOk($r)) {
                $__admin_ok++;
                if (function_exists('botSaveReceiptMsgs') && isset($r['result']['message_id'])) {
                    botSaveReceiptMsgs($randomString, [$id_admin => intval($r['result']['message_id'])], 'photo', $textsendrasid);
                }
            }
        }
    }

    // پیام کاربر بعد از تلاش ارسال به ادمین
    if ($user['Processing_value_tow'] == "getconfigafterpay") {
        $__rsb = sendmessage($from_id, $textbotlang['users']['Balance']['Send-receip-buy'], $keyboard, 'HTML');
        if (function_exists('botSaveReceiptUserMsg')) {
            botSaveReceiptUserMsg($randomString, $from_id, $__rsb);
        }
    } else {
        $__pvt_r = strval($user['Processing_value_tow'] ?? '');
        if (strpos($__pvt_r, 'extendafterpay|') === 0) {
            // نسخه 2.6.16: رسید تمدید — متن مخصوص تمدید
            $__rs_res = sendmessage($from_id, "🚀 <b>رسید ارسال شد</b>\n\nپس از تأیید مدیریت، سرویس شما <b>خودکار تمدید</b> می‌شود و نتیجه همینجا اعلام می‌شود.\nلطفاً صبور باشید و از ارسال دوباره رسید خودداری کنید.\n\nاگر تا یک ساعت تأیید نشد، به پشتیبانی پیام دهید.", $keyboard, 'HTML');
        } else {
            $__rs_res = sendmessage($from_id, (function_exists('getEditableBotText') ? getEditableBotText('msg_receipt_sent', $textbotlang['users']['Balance']['Send-receipt']) : $textbotlang['users']['Balance']['Send-receipt']), $keyboard, 'HTML');
        }
        if (function_exists('botSaveReceiptUserMsg') && (strpos($__pvt_r, '|') === false || strpos($__pvt_r, 'extendafterpay|') === 0)) {
            botSaveReceiptUserMsg($randomString, $from_id, $__rs_res);
        }
    }
    if ($__admin_ok === 0) {
        // فقط لاگ؛ به کاربر پیام اضافه نده که گیج نشود
        error_log("receipt notify failed user={$from_id} order={$randomString}");
    }

    if ($__rcpt_fp) {
        @flock($__rcpt_fp, LOCK_UN);
        @fclose($__rcpt_fp);
        @unlink($__rcpt_lock);
    }
}

#----------- اطلاعات کاربر از روی رسید پرداخت ------------#
if (preg_match('/userinfo_pay_(\d+)/', $datain, $dataget)) {
    if (!in_array($from_id, $admin_ids)) {
        return;
    }
    $id_user_info = intval($dataget[1]);
    if (function_exists('sendAdminUserInfo')) {
        sendAdminUserInfo($from_id, $id_user_info);
    } else {
        sendmessage($from_id, $textbotlang['users']['admin']['userinfo_unavailable'], null, 'HTML');
    }
}

#----------------Discount------------------#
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

    $stmt = $pdo->prepare("SELECT * FROM Giftcodeconsumed WHERE id_user = :id_user");
    $stmt->bindParam(':id_user', $from_id);
    $stmt->execute();
    $Checkcode = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $Checkcode[] = $row['code'];
    }
    if (in_array($text, $Checkcode)) {
        sendmessage($from_id, $textbotlang['users']['Discount']['onecode'], $keyboard, 'HTML');
        step('home', $from_id);
        return;
    }
    $stmt = $pdo->prepare("SELECT * FROM Discount WHERE code = :code LIMIT 1");
    $stmt->bindParam(':code', $text, PDO::PARAM_STR);
    $stmt->execute();
    $get_codesql = $stmt->fetch(PDO::FETCH_ASSOC);
    $balance_user = atomicAdjustBalance($from_id, intval($get_codesql['price']));
    if (function_exists('logWalletTx')) {
        logWalletTx($from_id, 'deposit', intval($get_codesql['price']), $balance_user, 'کد هدیه / اعتبار');
    }
    $stmt = $pdo->prepare("SELECT * FROM Discount WHERE code = :code");
    $stmt->bindParam(':code', $text, PDO::PARAM_STR);
    $stmt->execute();
    $get_codesql = $stmt->fetch(PDO::FETCH_ASSOC);
    step('home', $from_id);
    number_format($get_codesql['price']);
    $text_balance_code = sprintf($textbotlang['users']['Discount']['acceptdiscount'], number_format(intval($get_codesql['price']))) . botBalanceLine($balance_user);
    sendmessage($from_id, $text_balance_code, (botMenuForBalance($from_id) ?: $keyboard), 'HTML');
    $stmt = $pdo->prepare("INSERT INTO Giftcodeconsumed (id_user, code) VALUES (?, ?)");
    $stmt->bindParam(1, $from_id);
    $stmt->bindParam(2, $text, PDO::PARAM_STR);
    $stmt->execute();
    $text_report = sprintf($textbotlang['users']['Report']['discountuser'], $text, $from_id, $username, number_format(intval($get_codesql['price'])));
    if (function_exists('sendChannelReport')) { sendChannelReport('rpt_gift', $text_report); }
    elseif (isset($setting['Channel_Report']) && strlen($setting['Channel_Report']) > 0) {
        sendmessage($setting['Channel_Report'], $text_report, null, 'HTML');
    }
}
#----------------[  text_Tariff_list  ]------------------#
if ($text == $datatextbot['text_Tariff_list']) {
    if (isset($setting['status_tariff_list']) && ($setting['status_tariff_list'] == '0' || $setting['status_tariff_list'] === 0) && !in_array($from_id, $admin_ids)) {
        sendmessage($from_id, $textbotlang['users']['sell']['tariff_disabled'], $keyboard, 'HTML');
        return;
    }
    sendmessage($from_id, $datatextbot['text_dec_Tariff_list'], botBuyButtonKeyboard(), 'HTML');
}
if ($datain == "closelist") {
    deletemessage($from_id, $message_id);
    sendmessage($from_id, $textbotlang['users']['back'], $keyboard, 'HTML');
}
if ($text == $textbotlang['users']['affiliates']['btn'] || $datain == "acc_invite") {
    if (isset($setting['status_affiliates_btn']) && ($setting['status_affiliates_btn'] == '0' || $setting['status_affiliates_btn'] === 0)) {
        sendmessage($from_id, $textbotlang['users']['affiliates']['offaffiliates'], $keyboard, 'HTML');
        return;
    }
    $__aff_row = select("affiliates", "*", null, null, "select");
    $affiliatesvalue = is_array($__aff_row) ? ($__aff_row['affiliatesstatus'] ?? 'offaffiliates') : 'offaffiliates';
    if ($affiliatesvalue == "offaffiliates") {
        sendmessage($from_id, $textbotlang['users']['affiliates']['offaffiliates'], $keyboard, 'HTML');
        return;
    }
    $affiliates = select("affiliates", "*", null, null, "select");
    if (!is_array($affiliates)) {
        $affiliates = [];
    }
    $my_code = $user['ref_code'];
    $affiliatescommission = select("affiliates", "*", null, null, "select");
    if (is_array($affiliatescommission) && (($affiliatescommission['status_commission'] ?? '') == "oncommission")) {
        $affiliatespercentage = number_format(floatval($affiliatescommission['affiliatespercentage'])) . ' درصد';
    } else {
        $affiliatespercentage = $textbotlang['users']['status']['disabled'] ?? 'غیرفعال';
    }
    if (is_array($affiliatescommission) && (($affiliatescommission['Discount'] ?? '') == "onDiscountaffiliates")) {
        $price_Discount = number_format(intval($affiliatescommission['price_Discount'] ?? 0)) . ' تومان';
    } else {
        $price_Discount = $textbotlang['users']['status']['disabled'] ?? 'غیرفعال';
    }
    // اول متن توضیحات مشارکت، بعد لینک
    $__aff_tpl = function_exists('getEditableBotText')
        ? getEditableBotText('msg_affiliates_info', $textbotlang['users']['affiliates']['infotext'])
        : $textbotlang['users']['affiliates']['infotext'];
    if (is_string($__aff_tpl) && substr_count($__aff_tpl, '%s') >= 2) {
        $textaffiliates_info = sprintf($__aff_tpl, $price_Discount, $affiliatespercentage);
    } elseif (is_string($__aff_tpl) && substr_count($__aff_tpl, '%s') == 1) {
        $textaffiliates_info = sprintf($__aff_tpl, $affiliatespercentage);
    } else {
        $textaffiliates_info = strval($__aff_tpl) . "\n\n🎁 هدیه دعوت: <b>{$price_Discount}</b>\n📊 درصد پورسانت: <b>{$affiliatespercentage}</b>";
    }
    $invite_link = "https://t.me/{$usernamebot}?start={$my_code}";
    $share_url = "https://t.me/share/url?url=" . rawurlencode($invite_link);
    $keyboard_share = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang["users"]["affiliates"]["share"], 'url' => $share_url],
            ],
        ]
    ]);
    // نسخه 2.2: توضیح + آمار + لینک دعوت در یک پیام
    // نسخه 2.6.6: آمار دعوت (دعوت‌شده، خریدکرده، پورسانت)
    $__aff_st = function_exists('botAffiliateStats') ? botAffiliateStats($from_id) : null;
    $__aff_inv = max(intval($user['affiliatescount'] ?? 0), intval($__aff_st['invited'] ?? 0));
    $__aff_stats = "\n\n📊 <b>آمار دعوت شما</b>"
        . "\n👥 دعوت‌شده: <b>" . number_format($__aff_inv) . "</b> نفر"
        . (is_array($__aff_st) ? "\n🛒 خرید کردهاند: <b>" . number_format(intval($__aff_st['buyers'])) . "</b> نفر" . ($__aff_inv > 0 ? " (" . intval(round(intval($__aff_st['buyers']) * 100 / $__aff_inv)) . "٪)" : '') : '')
        . "\n💸 پورسانت دریافتی: <b>" . number_format(function_exists('getAffiliatesEarned') ? intval(getAffiliatesEarned($from_id)) : 0) . "</b> تومان"
        . (is_array($__aff_st) && intval($__aff_st['recent']) > 0 ? "\n📅 پورسانت ۳۰ روز اخیر: <b>" . number_format(intval($__aff_st['recent'])) . "</b> تومان" : '');
    $__aff_desc = (isset($affiliates['description']) && $affiliates['description'] !== '' && $affiliates['description'] !== 'none')
        ? "\n\n" . $affiliates['description']
        : '';
    $__aff_all = $textaffiliates_info . $__aff_stats . $__aff_desc . "\n\n🔗 " . $invite_link;
    $__aff_media = !empty($affiliates['id_media']) && $affiliates['id_media'] !== 'none';
    if ($__aff_media && mb_strlen(strip_tags($__aff_all)) <= 1000) {
        $__aff_res = telegram('sendphoto', [
            'chat_id' => $from_id,
            'photo' => $affiliates['id_media'],
            'caption' => $__aff_all,
            'parse_mode' => "HTML",
            'reply_markup' => $keyboard_share
        ]);
        if (!is_array($__aff_res) || empty($__aff_res['ok'])) {
            sendmessage($from_id, $__aff_all, $keyboard_share, 'HTML');
        }
    } elseif ($__aff_media) {
        // متن برای کپشن عکس خیلی بلند است: مثل قبل در دو پیام
        sendmessage($from_id, $textaffiliates_info . $__aff_stats, null, 'HTML');
        telegram('sendphoto', [
            'chat_id' => $from_id,
            'photo' => $affiliates['id_media'],
            'caption' => mb_substr(ltrim($__aff_desc) . "\n\n🔗 " . $invite_link, 0, 1024),
            'parse_mode' => "HTML",
            'reply_markup' => $keyboard_share
        ]);
    } else {
        sendmessage($from_id, $__aff_all, $keyboard_share, 'HTML');
    }
}

#----------- Reseller Panel volume purchase (feature-gated, isolated) -----------#
if (isset($textbotlang['users']['reseller_volume']['btn']) && $text == $textbotlang['users']['reseller_volume']['btn']) {
    if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) {
        sendmessage($from_id, '❌ این قابلیت در حال حاضر غیرفعال است.', $keyboard, 'HTML');
        return;
    }
    if (!function_exists('isUserPanelAdmin') || !isUserPanelAdmin($from_id)) {
        global $admin_ids;
        if (isset($admin_ids) && is_array($admin_ids) && in_array($from_id, $admin_ids)) {
            sendmessage($from_id, "برای تنظیمات از دکمه «⚙️ مدیریت Reseller Panel» در منوی ادمین استفاده کنید.", $keyboardadmin ?? $keyboard, 'HTML');
            return;
        }
        sendmessage($from_id, '❌ دسترسی به این بخش ندارید.', $keyboard, 'HTML');
        return;
    }
    if (is_file(__DIR__ . '/reseller_volume.php')) {
        require_once __DIR__ . '/reseller_volume.php';
    }
    $hub = $textbotlang['users']['reseller_volume']['hub_title'] ?? "🛠 <b>Reseller Panel</b>\n\nیک گزینه را انتخاب کنید:";
    $kb = function_exists('buildResellerUserHubKeyboard') ? buildResellerUserHubKeyboard() : null;
    sendmessage($from_id, $hub, $kb, 'HTML');
    return;
}

if ($datain == 'rv_noop') {
    telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => '', 'show_alert' => false]);
    return;
}

if ($datain == 'rv_open_menu') {
    step('home', $from_id);
    update("user", "Processing_value", 'none', "id", $from_id);
    if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'غیرفعال', 'show_alert' => true]);
        return;
    }
    if (!function_exists('isUserPanelAdmin') || !isUserPanelAdmin($from_id)) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'دسترسی ندارید', 'show_alert' => true]);
        return;
    }
    if (is_file(__DIR__ . '/reseller_volume.php')) {
        require_once __DIR__ . '/reseller_volume.php';
    }
    $hub = $textbotlang['users']['reseller_volume']['hub_title'] ?? "🛠 <b>Reseller Panel</b>\n\nیک گزینه را انتخاب کنید:";
    $kb = function_exists('buildResellerUserHubKeyboard') ? buildResellerUserHubKeyboard() : null;
    Editmessagetext($from_id, $message_id, $hub, $kb, 'HTML');
    return;
}

if ($datain == 'rv_user_buy') {
    if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) return;
    if (!function_exists('isUserPanelAdmin') || !isUserPanelAdmin($from_id)) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'دسترسی ندارید', 'show_alert' => true]);
        return;
    }
    if (is_file(__DIR__ . '/reseller_volume.php')) require_once __DIR__ . '/reseller_volume.php';
    $pa_list = function_exists('getUserPanelAdminUsernames') ? getUserPanelAdminUsernames($from_id) : [];
    $pa_user = $pa_list ? implode(', ', $pa_list) : '';
    $bal = number_format(intval($user['Balance'] ?? 0));
    $plans = function_exists('resellerListPlans') ? resellerListPlans(true) : [];
    if (empty($plans)) {
        $msg = sprintf($textbotlang['users']['reseller_volume']['no_plans'] ?? 'پلنی نیست', $pa_user, $bal);
        $kb = json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'rv_open_menu']]]]);
        Editmessagetext($from_id, $message_id, $msg, $kb, 'HTML');
        return;
    }
    $msg = sprintf($textbotlang['users']['reseller_volume']['menu_title'] ?? "خرید حجم\n%s\n%s", $pa_user, $bal);
    $kb = ['inline_keyboard' => [[['text' => '💵 قیمت', 'callback_data' => 'rv_noop'], ['text' => '📊 حجم', 'callback_data' => 'rv_noop']]]];
    foreach ($plans as $pl) {
        $gb = intval($pl['volume_gb'] ?? 0);
        $pr = intval($pl['price'] ?? 0);
        $cb = 'rv_plan_' . intval($pl['id']);
        $kb['inline_keyboard'][] = [
            ['text' => number_format($pr) . ' تومان', 'callback_data' => $cb],
            ['text' => (function_exists('formatResellerVolumeLabel') ? formatResellerVolumeLabel($gb) : (number_format($gb) . ' گیگ')), 'callback_data' => $cb],
        ];
    }
    $kb['inline_keyboard'][] = [['text' => '🔙 بازگشت', 'callback_data' => 'rv_open_menu']];
    Editmessagetext($from_id, $message_id, $msg, json_encode($kb), 'HTML');
    return;
}

if ($datain == 'rv_user_my_panel') {
    if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) return;
    if (!function_exists('isUserPanelAdmin') || !isUserPanelAdmin($from_id)) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'دسترسی ندارید', 'show_alert' => true]);
        return;
    }
    if (is_file(__DIR__ . '/reseller_volume.php')) require_once __DIR__ . '/reseller_volume.php';
    $msg = function_exists('buildResellerMyPanelStatusText')
        ? buildResellerMyPanelStatusText($from_id)
        : '❌ خطا';
    $kb = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['reseller_volume']['btn_buy'] ?? '🛒 خرید حجم', 'callback_data' => 'rv_user_buy'],
                ['text' => '🔄 بروزرسانی', 'callback_data' => 'rv_user_my_panel'],
            ],
            [
                ['text' => '🔐 تغییر رمز', 'callback_data' => 'rv_user_pass'],
            ],
            [['text' => '🔙 بازگشت', 'callback_data' => 'rv_open_menu']],
        ],
    ], JSON_UNESCAPED_UNICODE);
    Editmessagetext($from_id, $message_id, $msg, $kb, 'HTML');
    return;
}

if (preg_match('/^rv_plan_(\d+)$/', strval($datain), $m_rvp)) {
    if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) return;
    if (is_file(__DIR__ . '/reseller_volume.php')) require_once __DIR__ . '/reseller_volume.php';
    $plan = function_exists('resellerGetPlan') ? resellerGetPlan(intval($m_rvp[1])) : null;
    if (!$plan) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'پلن یافت نشد', 'show_alert' => true]);
        return;
    }
    $pa_list = function_exists('getUserPanelAdminUsernames') ? getUserPanelAdminUsernames($from_id) : [];
    $gb = intval($plan['volume_gb']);
    $pr = intval($plan['price']);
    $per = $gb > 0 ? intval(round($pr / $gb)) : 0;
    $pid = intval($plan['id']);
    if (count($pa_list) > 1) {
        $__vl = function_exists('formatResellerVolumeLabel') ? formatResellerVolumeLabel($gb) : (number_format($gb) . ' گیگ');
        $msg = "📦 پلن: <b>{$__vl}</b> — <b>" . number_format($pr) . "</b> تومان\n\nکدام ادمین پنل شارژ شود؟";
        $rows = [];
        foreach ($pa_list as $i => $pan) {
            $rows[] = [['text' => '👤 ' . $pan, 'callback_data' => 'rv_confirm_' . $pid . '_' . $i]];
        }
        $rows[] = [['text' => $textbotlang['users']['reseller_volume']['btn_cancel'] ?? '❌ انصراف', 'callback_data' => 'rv_cancel']];
        Editmessagetext($from_id, $message_id, $msg, json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE), 'HTML');
        return;
    }
    $pa_user = $pa_list[0] ?? '';
    $__vl = function_exists('formatResellerVolumeLabel') ? formatResellerVolumeLabel($gb) : (number_format($gb) . ' گیگ');
    $msg = sprintf(
        $textbotlang['users']['reseller_volume']['confirm'] ?? "تأیید\nادمین: %s\nحجم: %s\nمبلغ: %s تومان\nهر گیگ: %s تومان",
        $pa_user, $__vl, number_format($pr), number_format($per)
    );
    $kb = json_encode(['inline_keyboard' => [
        [['text' => $textbotlang['users']['reseller_volume']['btn_confirm'] ?? '✅ تأیید', 'callback_data' => 'rv_confirm_' . $pid]],
        [['text' => $textbotlang['users']['reseller_volume']['btn_cancel'] ?? '❌ انصراف', 'callback_data' => 'rv_cancel']],
    ]]);
    Editmessagetext($from_id, $message_id, $msg, $kb, 'HTML');
    return;
}

if ($datain == 'rv_cancel') {
    Editmessagetext($from_id, $message_id, '❌ لغو شد.', null, 'HTML');
    return;
}

if (preg_match('/^rv_confirm_(\d+)(?:_(\d+))?$/', strval($datain), $m_rvc)) {
    if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) return;
    if (is_file(__DIR__ . '/reseller_volume.php')) require_once __DIR__ . '/reseller_volume.php';
    if (!function_exists('resellerPurchaseVolume')) {
        sendmessage($from_id, '❌ خطا در ماژول خرید حجم.', $keyboard, 'HTML');
        return;
    }
    $admin_pick = null;
    if (isset($m_rvc[2]) && $m_rvc[2] !== '') {
        $list = function_exists('getUserPanelAdminUsernames') ? getUserPanelAdminUsernames($from_id) : [];
        $admin_pick = $list[intval($m_rvc[2])] ?? null;
    }
    $result = resellerPurchaseVolume($from_id, intval($m_rvc[1]), $admin_pick);
    if (!is_array($result)) {
        sendmessage($from_id, '❌ خطا در خرید.', $keyboard, 'HTML');
        return;
    }
    if (!empty($result['need_payment'])) {
        // کمبود موجودی
        $plan_id = intval($m_rvc[1]);
        $shortfall = intval($result['shortfall'] ?? 0);
        if ($shortfall < 1) {
            $shortfall = 1;
        }
        // اگر واریز/افزایش موجودی در ربات خاموش است → فقط پیام، بدون فاکتور
        if (function_exists('isDepositEnabled') && !isDepositEnabled()) {
            $price_plan = intval($result['price'] ?? 0);
            $bal_now = intval($result['balance'] ?? 0);
            $msg_off = "❌ موجودی کافی نیست و امکان واریز فعلاً غیرفعال است.\n\n"
                . "💵 مبلغ پلن: <b>" . number_format($price_plan) . "</b> تومان\n"
                . "💰 موجودی شما: <b>" . number_format($bal_now) . "</b> تومان\n"
                . "💳 کمبود: <b>" . number_format($shortfall) . "</b> تومان\n\n"
                . "لطفاً بعداً دوباره تلاش کنید یا با پشتیبانی در تماس باشید.";
            Editmessagetext($from_id, $message_id, $msg_off, null, 'HTML');
            return;
        }
        $admin_token = ($admin_pick !== null && $admin_pick !== '') ? strval($admin_pick) : '';
        // invoice: reseller_volume|planId|adminUsername
        $tow = 'reseller_volume|' . $plan_id . ($admin_token !== '' ? ('|' . $admin_token) : '');
        update("user", "Processing_value", strval($shortfall), "id", $from_id);
        update("user", "Processing_value_one", "0", "id", $from_id);
        update("user", "Processing_value_tow", $tow, "id", $from_id);
        $price_plan = intval($result['price'] ?? 0);
        $bal_now = intval($result['balance'] ?? 0);
        $vol_lbl = '';
        if (function_exists('resellerGetPlan')) {
            $pln = resellerGetPlan($plan_id);
            if ($pln) {
                $vol_lbl = function_exists('formatResellerVolumeLabel')
                    ? formatResellerVolumeLabel(intval($pln['volume_gb'] ?? 0))
                    : (number_format(intval($pln['volume_gb'] ?? 0)) . ' گیگ');
            }
        }
        $admins_txt = $admin_token !== '' ? $admin_token : (
            function_exists('getUserPanelAdminUsernames')
                ? implode(', ', getUserPanelAdminUsernames($from_id))
                : ''
        );
        $intro = "📦 <b>خرید حجم پنل — کمبود موجودی</b>\n\n"
            . ($vol_lbl !== '' ? "📊 حجم: <b>{$vol_lbl}</b>\n" : '')
            . "💵 مبلغ پلن: <b>" . number_format($price_plan) . "</b> تومان\n"
            . "💰 موجودی فعلی: <b>" . number_format($bal_now) . "</b> تومان\n"
            . "💳 مبلغ قابل پرداخت: <b>" . number_format($shortfall) . "</b> تومان\n"
            . ($admins_txt !== '' ? "👤 ادمین پنل: <code>" . htmlspecialchars($admins_txt, ENT_QUOTES, 'UTF-8') . "</code>\n" : '')
            . "\nپس از تأیید پرداخت، حجم به‌صورت خودکار اضافه می‌شود.";
        if (function_exists('presentPaymentMethods')) {
            presentPaymentMethods($from_id, $intro, intval($message_id ?? 0) ?: null);
        } else {
            sendmessage($from_id, $intro . "\n\nلطفاً از منوی اصلی افزایش موجودی را انجام دهید.", $keyboard, 'HTML');
        }
        return;
    }
    $msg = $result['message'] ?? ($result['ok'] ? '✅ انجام شد' : '❌ خطا');
    Editmessagetext($from_id, $message_id, $msg, null, 'HTML');
    if (!empty($result['ok']) && function_exists('sendChannelReport')) {
        $pa = function_exists('getUserPanelAdminUsername') ? getUserPanelAdminUsername($from_id) : '';
        sendChannelReport('rpt_reseller_volume', "📦 خرید حجم پنل\n👤 <code>{$from_id}</code>\n🛠 <code>{$pa}</code>\n" . $msg);
    }
    return;
}



/* ---- Reseller: تغییر رمز ---- */

if ($datain == 'rv_user_pass') {
    if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) return;
    if (!function_exists('isUserPanelAdmin') || !isUserPanelAdmin($from_id)) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'دسترسی ندارید', 'show_alert' => true]);
        return;
    }
    if (is_file(__DIR__ . '/reseller_volume.php')) require_once __DIR__ . '/reseller_volume.php';
    $list = function_exists('getUserPanelAdminUsernames') ? getUserPanelAdminUsernames($from_id) : [];
    if (!$list) {
        Editmessagetext($from_id, $message_id, '❌ ادمین پنلی برای شما ثبت نشده است.', null, 'HTML');
        return;
    }
    if (count($list) === 1) {
        $rules = function_exists('resellerPasswordRulesText') ? resellerPasswordRulesText() : 'رمز جدید را ارسال کنید.';
        $msg = "👤 پنل: <code>" . htmlspecialchars($list[0], ENT_QUOTES, 'UTF-8') . "</code>\n\n" . $rules;
        $kb = function_exists('buildResellerPassOptionsKeyboard') ? buildResellerPassOptionsKeyboard(0) : null;
        step('rv_wait_newpass', $from_id);
        update("user", "Processing_value", '0|' . $list[0], "id", $from_id);
        Editmessagetext($from_id, $message_id, $msg, $kb, 'HTML');
        return;
    }
    $title = "🔐 رمز کدام پنل را می‌خواهید تغییر دهید؟";
    $kb = function_exists('buildResellerAdminPickKeyboard')
        ? buildResellerAdminPickKeyboard($from_id, 'pass')
        : null;
    Editmessagetext($from_id, $message_id, $title, $kb, 'HTML');
    return;
}


if (preg_match('/^rv_pass_sel_(\d+)$/', strval($datain), $m_ps)) {
    if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) return;
    if (!function_exists('isUserPanelAdmin') || !isUserPanelAdmin($from_id)) return;
    if (is_file(__DIR__ . '/reseller_volume.php')) require_once __DIR__ . '/reseller_volume.php';
    $list = function_exists('getUserPanelAdminUsernames') ? getUserPanelAdminUsernames($from_id) : [];
    $i = intval($m_ps[1]);
    $pa = $list[$i] ?? null;
    if (!$pa) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'پنل یافت نشد', 'show_alert' => true]);
        return;
    }
    $rules = function_exists('resellerPasswordRulesText') ? resellerPasswordRulesText() : 'رمز جدید را ارسال کنید.';
    $msg = "👤 پنل: <code>" . htmlspecialchars($pa, ENT_QUOTES, 'UTF-8') . "</code>\n\n" . $rules;
    $kb = function_exists('buildResellerPassOptionsKeyboard') ? buildResellerPassOptionsKeyboard($i) : null;
    step('rv_wait_newpass', $from_id);
    update("user", "Processing_value", $i . '|' . $pa, "id", $from_id);
    Editmessagetext($from_id, $message_id, $msg, $kb, 'HTML');
    return;
}

if (preg_match('/^rv_pass_rand_(\d+)$/', strval($datain), $m_pr)) {
    if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) return;
    if (!function_exists('isUserPanelAdmin') || !isUserPanelAdmin($from_id)) return;
    if (is_file(__DIR__ . '/reseller_volume.php')) require_once __DIR__ . '/reseller_volume.php';
    $list = function_exists('getUserPanelAdminUsernames') ? getUserPanelAdminUsernames($from_id) : [];
    $i = intval($m_pr[1]);
    $pa = $list[$i] ?? null;
    if (!$pa) {
        telegram('answerCallbackQuery', ['callback_query_id' => $callback_query_id, 'text' => 'پنل یافت نشد', 'show_alert' => true]);
        return;
    }
    $pass = function_exists('generateResellerPanelPassword') ? generateResellerPanelPassword(12) : ('Aa1!' . bin2hex(random_bytes(4)));
    // ذخیره موقت برای تأیید
    update("user", "Processing_value", $i . '|' . $pa . '|' . $pass, "id", $from_id);
    step('rv_confirm_pass', $from_id);
    $msg = "👤 پنل: <code>" . htmlspecialchars($pa, ENT_QUOTES, 'UTF-8') . "</code>\n\n"
        . "🎲 رمز پیشنهادی:\n<code>" . htmlspecialchars($pass, ENT_QUOTES, 'UTF-8') . "</code>\n\n"
        . "این رمز را ذخیره کنید؛ بعد از تأیید دیگر نمایش داده نمی‌شود.";
    $kb = json_encode([
        'inline_keyboard' => [
            [['text' => '✅ تأیید و اعمال رمز', 'callback_data' => 'rv_pass_do']],
            [['text' => '🎲 تولید دوباره', 'callback_data' => 'rv_pass_rand_' . $i]],
            [['text' => '❌ انصراف', 'callback_data' => 'rv_open_menu']],
        ],
    ], JSON_UNESCAPED_UNICODE);
    Editmessagetext($from_id, $message_id, $msg, $kb, 'HTML');
    return;
}

if ($datain == 'rv_pass_do') {
    if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) return;
    if (!function_exists('isUserPanelAdmin') || !isUserPanelAdmin($from_id)) return;
    if (is_file(__DIR__ . '/reseller_volume.php')) require_once __DIR__ . '/reseller_volume.php';
    if (is_file(__DIR__ . '/pasarguard.php')) require_once __DIR__ . '/pasarguard.php';
    $raw = strval($user['Processing_value'] ?? '');
    $parts = explode('|', $raw, 3);
    $pa = $parts[1] ?? '';
    $pass = $parts[2] ?? '';
    if ($pa === '' || $pass === '') {
        Editmessagetext($from_id, $message_id, '❌ نشست منقضی شده؛ دوباره تلاش کنید.', null, 'HTML');
        step('home', $from_id);
        return;
    }
    // مالکیت ادمین
    $list = function_exists('getUserPanelAdminUsernames') ? getUserPanelAdminUsernames($from_id) : [];
    if (!in_array($pa, $list, true)) {
        Editmessagetext($from_id, $message_id, '❌ دسترسی به این پنل ندارید.', null, 'HTML');
        step('home', $from_id);
        return;
    }
    $panel = function_exists('getResellerPanel') ? getResellerPanel() : null;
    if (!$panel || !function_exists('changePanelAdminPassword')) {
        Editmessagetext($from_id, $message_id, '❌ امکان تغییر رمز الان فراهم نیست.', null, 'HTML');
        step('home', $from_id);
        return;
    }
    $res = changePanelAdminPassword($pa, $pass, $panel);
    update("user", "Processing_value", 'none', "id", $from_id);
    step('home', $from_id);
    if (!empty($res['success'])) {
        $msg = ($res['message'] ?? '✅ رمز تغییر کرد.') . "\n\n"
            . "👤 پنل: <code>" . htmlspecialchars($pa, ENT_QUOTES, 'UTF-8') . "</code>\n"
            . "🔑 رمز جدید: <code>" . htmlspecialchars($pass, ENT_QUOTES, 'UTF-8') . "</code>\n\n"
            . "این پیام را ذخیره کنید.";
        if (function_exists('sendChannelReport')) {
            sendChannelReport(
                'rpt_reseller_volume',
                "🔐 تغییر رمز پنل ریسلر\n👤 <code>{$from_id}</code>\n🛠 <code>" . htmlspecialchars($pa, ENT_QUOTES, 'UTF-8') . "</code>"
            );
        }
    } else {
        $msg = $res['message'] ?? '❌ تغییر رمز ناموفق بود.';
    }
    Editmessagetext($from_id, $message_id, $msg, json_encode([
        'inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'rv_open_menu']]],
    ], JSON_UNESCAPED_UNICODE), 'HTML');
    return;
}



require_once 'admin.php';

$connect->close();
