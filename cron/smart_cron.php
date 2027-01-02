<?php
chdir(__DIR__);
/**
 * کرون هوشمند یکپارچه
 * - هیچ کاربری را از پنل پاک نمی‌کند
 * - حذف فاکتور از دیتابیس ربات فقط اگر پنل صریحاً User not found بدهد و گزینه مربوط روشن باشد
 * - اخطار حجم/زمان/اتمام فقط اگر همان گزینه در تنظیمات روشن باشد
 * - تمدید اضطراری یک‌بارمصرف (اگر روشن باشد)
 * - شامل فاکتورهای تست هم می‌شود
 */
ini_set('error_log', 'error_log');
date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../botapi.php';
botRequireCronAccess();
require_once __DIR__ . '/../panels.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../text.php';

function saveSmartCronCursor($value)
{
    global $pdo;
    $pdo->prepare("UPDATE PaySetting SET ValuePay = ? WHERE NamePay = 'smart_cron_cursor_id'")
        ->execute([strval($value)]);
}

$ManagePanel = new ManagePanel();
ensureSmartCronSettings();
ensureSmartCronStateTable();
// نسخه 2.4.3: زمان آخرین اجرا (برای نمایش در پنل)
botCronStart('smart_cron');
// نسخه 2.4.6: چرخش لاگ کرون بالای 5 مگابایت
if (is_file(__DIR__ . '/error_log') && @filesize(__DIR__ . '/error_log') > 5242880) {
    @rename(__DIR__ . '/error_log', __DIR__ . '/error_log.1');
}
// v2.6.210: حذف خطوط لاگ قدیمیتر از 3 روز — فقط یکبار در روز اجرا میشود (نه هر بار که این کرون اجرا میشود)
if (function_exists('pruneLogOlderThanDays')) {
    $__prune_marker = __DIR__ . '/.log_prune_last';
    $__prune_last = @is_file($__prune_marker) ? intval(@file_get_contents($__prune_marker)) : 0;
    if ((time() - $__prune_last) > 86400) {
        try {
            pruneLogOlderThanDays(__DIR__ . '/../error_log', 3);
            pruneLogOlderThanDays(__DIR__ . '/error_log', 3);
        } catch (Throwable $e) {
        }
        @file_put_contents($__prune_marker, strval(time()));
    }
}
// نسخه 2.4.4: خلاصه روزانه کانال گزارش
if (function_exists('botDailySummaryTick')) {
    try {
        botDailySummaryTick();
    } catch (Throwable $e) {
        error_log('daily summary: ' . $e->getMessage());
    }
}

// نسخه 2.6.44: کش نسخه گیتهاب (هر ۱ ساعت) برای سبز شدن دکمه «آپدیت ربات»
if (function_exists('botRemoteVersionRefresh')) {
    try {
        botRemoteVersionRefresh(3600);
    } catch (Throwable $e) {
    }
}

// نسخه 2.6.41: حذف خودکار کدهای تخفیف منقضی
if (function_exists('botPurgeExpiredDiscounts')) {
    $n_dsc = botPurgeExpiredDiscounts();
    if ($n_dsc > 0 && function_exists('smartCronDebugLog')) {
        smartCronDebugLog("🏷 حذف {$n_dsc} کد تخفیف منقضی");
    }
}

// حذف خودکار فاکتورهای unpaid منقضی (TTL قابل تنظیم، پیش‌فرض ۴۵ دقیقه)
if (function_exists('cleanupExpiredUnpaidInvoices')) {
    $n_unpaid = cleanupExpiredUnpaidInvoices(null);
    if ($n_unpaid > 0 && function_exists('smartCronDebugLog')) {
        smartCronDebugLog("🧹 حذف {$n_unpaid} فاکتور unpaid منقضی");
    }
}


// نسخه 2.6.48: یادآوری رسید کارت‌به‌کارتی که 30 دقیقه بررسی نشده
if (smartCronFlag('smart_rcpt_remind', '0') && function_exists('botReceiptRemindTick')) {
    $n_rr = botReceiptRemindTick();
    if ($n_rr > 0 && function_exists('smartCronDebugLog')) {
        smartCronDebugLog("🔔 یادآوری رسید برای {$n_rr} کاربر ارسال شد");
    }
}

$limit = intval(getPaySettingValue('smart_batch_limit', '20'));
if ($limit < 1) {
    $limit = 20;
}
if ($limit > 200) {
    $limit = 200;
}

// نشانگر بر اساس id_invoice (keyset) به جای OFFSET:
// اگر وسط اجرا فاکتوری حذف شود، ردیف‌های بعدی جابه‌جا نمی‌شوند و کاربری جا نمی‌ماند.
ensurePaySetting('smart_cron_cursor_id', '');
$cursor = strval(getPaySettingValue('smart_cron_cursor_id', ''));

$total = smartCronFlag('smart_debug','0') ? (int)$pdo->query("SELECT COUNT(*) FROM invoice")->fetchColumn() : 0;

$stmt = $pdo->prepare(
    "SELECT * FROM invoice
     WHERE username IS NOT NULL AND username != '' AND id_invoice > ?
       AND (status IS NULL OR status NOT IN ('removebyuser','removedbyadmin','disabledn','failed','unpaid','missing_in_panel','provisioning'))
     ORDER BY id_invoice ASC
     LIMIT " . intval($limit)
);
$stmt->execute([$cursor]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($rows) === 0 && $cursor !== '') {
    // به انتهای جدول رسیدیم — دور بعدی از اول
    $cursor = '';
    $stmt->execute([$cursor]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$batch_count = count($rows);
$next_cursor = '';
if ($batch_count >= $limit) {
    $next_cursor = strval($rows[$batch_count - 1]['id_invoice']);
}
// فقط برای پیام دیباگ
$offset = $cursor === '' ? '(start)' : $cursor;
$next_offset = $next_cursor === '' ? '(start)' : $next_cursor;

$do_clean = smartCronFlag('smart_clean_missing', '0');
$do_vol = smartCronFlag('smart_warn_volume', '0');
$do_time = smartCronFlag('smart_warn_time', '0');
$do_exp = smartCronFlag('smart_warn_expired', '0');
$do_emg = smartCronFlag('smart_emergency', '0');
$do_tf = smartCronFlag('smart_test_followup', '0');
$do_og = smartCronFlag('smart_onhold_guide', '0');
$do_wb = smartCronFlag('smart_winback', '0');

// اگر هیچ‌کدام روشن نیست، فقط نشانگر را جلو ببر و خارج شو (بدون پیام)
if (!$do_clean && !$do_vol && !$do_time && !$do_exp && !$do_tf && !$do_og && !$do_wb) {
    saveSmartCronCursor($next_cursor);
    exit;
}

$__bot_blocked_ids = function_exists('botBlockedUserIds') ? botBlockedUserIds() : [];
foreach ($rows as $row) {
    $username = trim(strval($row['username'] ?? ''));
    $location = strval($row['Service_location'] ?? '');
    $uid = $row['id_user'] ?? null;
    if ($username === '' || $location === '' || !$uid) {
        continue;
    }

    $panel = select("marzban_panel", "*", "name_panel", $location, "select");
    if ($panel == false) {
        continue;
    }

    $dataUser = $ManagePanel->DataUser($location, $username, false);

    // --- فقط پاک‌سازی فاکتور غایب (بدون پیام اخطار حجم/زمان) ---
    if ($do_clean && botCheckMissing($row, isPanelUserMissing($dataUser))) {
        // v2.6.161: keep sales history - mark as missing instead of deleting (hidden from user's service list)
        $del = $pdo->prepare("UPDATE invoice SET status='missing_in_panel' WHERE id_invoice=? AND username=? AND Service_location=? AND Status <=> ? LIMIT 1");
        $del->execute([$row['id_invoice'],$username,$location,$row['Status'] ?? $row['status'] ?? null]);
        if (!$del->rowCount()) continue;
        $pdo->prepare("DELETE FROM smart_cron_state WHERE username = ? AND service_location = ?")->execute([$username, $location]);
        smartCronDebugLog(
            "🗑 فاکتور غیرفعال شد (یوزر در پنل نبود - سابقه فروش حفظ شد)\n"
            . "👤 یوزرنیم: <code>{$username}</code>
"
            . "📍 پنل: {$location}
"
            . "🆔 کاربر: <code>{$uid}</code>\n"
            . "🏷 محصول: " . strval($row['name_product'] ?? '-')
        );
        continue;
    }

    // همگام‌سازی Status حتی اگر اخطارها خاموش باشند (بعد از DataUser معتبر)
    if (!is_array($dataUser) || ($dataUser['status'] ?? '') === 'Unsuccessful') {
        continue;
    }

    // همیشه Status فاکتور را از پنل همگام کن (برای ایموجی لیست سرویس‌ها)
    // مستقل از روشن/خاموش بودن اخطارها — سرویس را در پنل دست نمی‌زند
    if (function_exists('applySmartCronInvoiceStatus')) {
        applySmartCronInvoiceStatus($row, $dataUser);
    }

    // اگر فقط clean روشن است و اخطارها خاموش‌اند، بعد از sync برو بعدی
    if (!$do_vol && !$do_time && !$do_exp && !$do_tf && !$do_og && !$do_wb) {
        continue;
    }

    // نسخه 2.6.60: برای کاربری که ربات را بلاک کرده پیام اخطار نفرست (همگامسازی وضعیت بالا انجام شد)
    if (isset($__bot_blocked_ids[strval($uid)])) {
        continue;
    }
    $state = getSmartCronState($username, $location);
    $pendingLevels = [];
    $status = strval($dataUser['status'] ?? '');
    $expire = intval($dataUser['expire'] ?? 0);
    $data_limit = floatval($dataUser['data_limit'] ?? 0);
    $used = floatval($dataUser['used_traffic'] ?? 0);

    $is_ended = in_array($status, ['expired', 'limited'], true)
        || ($expire > 0 && $expire <= time())
        || ($data_limit > 0 && $used >= $data_limit);

    // اخطار اتمام + دکمه تمدید (+ اضطراری اگر روشن و یک‌بار)
    // نسخه 2.6.48: سرویس پولی که 24 ساعت تا 7 روز بعد از خرید هنوز وصل نشده → یک بار راهنمای اتصال
    if ($do_og && $status === 'on_hold' && strval($row['name_product'] ?? '') !== 'usertest') {
        $__ts_raw = $row['time_sell'] ?? '';
        $__ts = (is_numeric($__ts_raw) && intval($__ts_raw) > 100000) ? intval($__ts_raw) : intval(strtotime(strval($__ts_raw)));
        $__age = $__ts > 0 ? time() - $__ts : 0;
        if ($__age >= 86400 && $__age <= 7 * 86400 && function_exists('botOnholdGuide') && botOnholdGuide($uid, $username, $location)) {
            smartCronDebugLog("📖 راهنمای اتصال ارسال شد (سرویس وصل نشده)\n👤 <code>{$username}</code> | 🆔 <code>{$uid}</code>");
        }
    }
    // نسخه 2.6.46: اکانت تست تمام‌شده → فقط پیام پیگیری خرید (نه اخطار تمدید)
    // نسخه 2.6.63: کد برگشت مشتری (سرویس پولی که N روز بعد از پایان تمدید نشده)
    if ($do_wb && function_exists('botWinbackTick')) {
        $__wb_code = botWinbackTick($uid, $username, $location, $is_ended, strval($row['name_product'] ?? '') === 'usertest');
        if ($__wb_code) {
            smartCronDebugLog("🎁 کد برگشت مشتری ارسال شد\n👤 <code>{$username}</code> | 🆔 <code>{$uid}</code> | 🏷 <code>{$__wb_code}</code>");
        }
    }
    if (strval($row['name_product'] ?? '') === 'usertest' && $is_ended) {
        if ($do_tf && function_exists('botTestFollowup') && botTestFollowup($uid, $username, $location)) {
            smartCronDebugLog("🧪 پیام بعد از پایان تست ارسال شد\n👤 <code>{$username}</code> | 🆔 <code>{$uid}</code>");
        }
        continue;
    }
    if (!$do_vol && !$do_time && !$do_exp) {
        continue;
    }
    if ($is_ended) {
        if ($do_exp && intval($state['expired_notified']) === 0) {
            $show_emg = $do_emg && intval($state['emergency_used']) === 0;
            $msg = sprintf(
                $textbotlang['users']['cron']['service_ended'] ?? "⛔️ سرویس <code>%s</code> به پایان رسیده است.
برای ادامه استفاده تمدید کنید.",
                $username
            );
            if (!telegramOk(sendmessage($uid, $msg, buildServiceWarnKeyboard($username, $show_emg), 'HTML'))) continue;
            updateSmartCronState($username, $location, 'expired_notified', 1);
            smartCronDebugLog(
                "⛔️ اخطار اتمام سرویس ارسال شد
"
                . "👤 یوزرنیم: <code>{$username}</code>
"
                . "📍 پنل: {$location}
"
                . "🆔 کاربر: <code>{$uid}</code>"
                . ($show_emg ? "
🆘 دکمه تمدید اضطراری نمایش داده شد" : "")
            );
        }
        continue;
    }

    // نسخه 2.6.55: اخطار زمان و حجم یک سرویس در یک پیام
    $__warn_t = '';
    $__warn_v = '';
    $__warn_days = 0;
    $__warn_pct = 0.0;
    // اخطار زمان — فقط اگر روشن باشد
    if ($do_time && $expire > time()) {
        $days_left = floor(($expire - time()) / 86400);
        $levels = smartCronLevelsTime();
        $current_level = intval($state['warn_time_level']);
        $idx = 0;
        foreach ($levels as $i => $day_threshold) {
            if ($days_left <= $day_threshold) {
                $idx = $i + 1;
            }
        }
        if ($idx > $current_level && $idx > 0) {
            $msg = sprintf(
                $textbotlang['users']['cron']['warn_time'] ?? "⏰ از زمان سرویس <code>%s</code> حدود <b>%s</b> روز باقی مانده است.",
                $username,
                max(0, $days_left)
            );
            $__warn_t = $msg;
            $__warn_days = max(0, $days_left);
            $pendingLevels['warn_time_level'] = $idx;
            smartCronDebugLog(
                "⏰ اخطار زمان ارسال شد
"
                . "👤 <code>{$username}</code> | روز مانده: {$days_left} | مرحله: {$idx}"
            );
        }
    }

    // اخطار حجم — فقط اگر روشن باشد
    if ($do_vol && $data_limit > 0) {
        $pct = ($used / $data_limit) * 100.0;
        $levels = smartCronLevelsVolume();
        $current_level = intval($state['warn_vol_level']);
        $idx = 0;
        foreach ($levels as $i => $th) {
            if ($pct >= $th) {
                $idx = $i + 1;
            }
        }
        if ($idx > $current_level && $idx > 0) {
            $msg = sprintf(
                $textbotlang['users']['cron']['warn_volume'] ?? "📊 از حجم سرویس <code>%s</code> حدود <b>%s%%</b> مصرف شده است.",
                $username,
                number_format($pct, 1)
            );
            $__warn_v = $msg;
            $__warn_pct = $pct;
            $pendingLevels['warn_vol_level'] = $idx;
            smartCronDebugLog(
                "📊 اخطار حجم ارسال شد
"
                . "👤 <code>{$username}</code> | مصرف: " . number_format($pct, 1) . "% | مرحله: {$idx}"
            );
        }
    }
    if ($__warn_t !== '' && $__warn_v !== '') {
        $__u = htmlspecialchars(strval($username), ENT_QUOTES, 'UTF-8');
        $__warn_msg = "⚠️ <b>سرویس <code>{$__u}</code> رو به پایان است</b>\n\n"
            . "⏰ زمان: حدود <b>{$__warn_days}</b> روز مانده\n"
            . "📊 حجم: <b>" . number_format($__warn_pct, 1) . "٪</b> مصرف شده\n\n"
            . "برای جلوگیری از قطعی، سرویس را تمدید کنید.";
    } else {
        $__warn_msg = $__warn_t !== '' ? $__warn_t : $__warn_v;
    }
    if ($__warn_msg !== '') {
        if (telegramOk(sendmessage($uid, $__warn_msg, buildServiceWarnKeyboard($username, false, true), 'HTML'))) {
            foreach ($pendingLevels as $key=>$level) updateSmartCronState($username,$location,$key,$level);
        }
    }
}

saveSmartCronCursor($next_cursor);
if (function_exists('smartCronDebugLog') && smartCronFlag('smart_debug', '0')) {
    smartCronDebugLog(
        "ℹ️ اجرای کرون هوشمند\n"
        . "📦 این اجرا: <b>{$batch_count}</b> | offset: <code>{$offset}</code> → <code>{$next_offset}</code>\n"
        . "📊 کل فاکتور: <code>{$total}</code> | لیمیت: <code>{$limit}</code>\n"
        . "⚙️ clean=" . ($do_clean ? 'on' : 'off')
        . " vol=" . ($do_vol ? 'on' : 'off')
        . " time=" . ($do_time ? 'on' : 'off')
        . " exp=" . ($do_exp ? 'on' : 'off')
    );
}

if (function_exists('processResellerVolumeWarnings')) {
    processResellerVolumeWarnings();
}
