<?php
function botFulfilPayment($order_id, $job)
{
    global $pdo, $ManagePanel, $textbotlang, $keyboard, $from_id, $message_id, $callback_query_id;
    $setting = select("setting", "*");
    $admin_ids = select("admin", "id_admin", null, null, "FETCH_COLUMN");
    $Payment_report = select("Payment_report", "*", "id_order", $order_id, "select");
    $format_price_cart = number_format($Payment_report['price']);
    $Balance_id = select("user", "*", "id", $Payment_report['id_user'], "select");
    $steppay = explode("|", $Payment_report['invoice']);
    if ($steppay[0] == "getconfigafterpay") {
        $get_invoice = $job['invoice'];
        if (!$get_invoice || !is_array($get_invoice)) {
            // فاکتور unpaid پیدا نشد — فقط شارژ کیف + اطلاع به کاربر و ادمین
            $uname_try = strval($steppay[1] ?? '-');
            // نسخه 2.6.143: این خطا دیگر به چت خطای ادمین (botErrorLog) ارسال نمیشود، فقط در فایل لاگ ثبت و در کانال گزارش (پایینتر) اطلاع داده میشود — تا اسپم کم شود. شارژ کیف پول (زیر) بدون تغییر باقی مانده.
            error_log('DirectPayment getconfigafterpay: invoice not found for ' . $uname_try . ' order=' . strval($order_id));
            $uid = intval($Payment_report['id_user']);
            $credit_amount = function_exists('getPaymentCreditAmount') ? intval(getPaymentCreditAmount($Payment_report)) : intval($Payment_report['price']);
            $Balance_id = select("user", "*", "id", $uid, "select");
            $bal_before = intval(is_array($Balance_id) ? ($Balance_id['Balance'] ?? 0) : 0);
            // قبلاً اینجا مبلغ واریز به جای موجودی جدید در لاگ ثبت می‌شد
            $bal_now = $bal_before;
            if (function_exists('logWalletTx')) {
                logWalletTx($uid, 'deposit', $credit_amount, intval($bal_now), 'واریز پس از خرید (فاکتور unpaid یافت نشد): ' . $uname_try);
            }
            update("Payment_report", "payment_Status", "paid", "id_order", $order_id);
            $credit_fmt = number_format($credit_amount);
            $user_msg = "✅ مبلغ <b>{$credit_fmt}</b> تومان به کیف پول شما اضافه شد.\n"
                . "سرویس به‌صورت خودکار ساخته نشد.\n"
                . "چند لحظه دیگر دوباره از منوی خرید اقدام کنید؛ مبلغ از موجودی کم می‌شود.\n"
                . "🧾 <code>{$order_id}</code>";
            sendmessage($uid, $user_msg, null, 'HTML');
            $GLOBALS['payment_user_notified'] = true;
            $uname_tg = is_array($Balance_id) ? strval($Balance_id['username'] ?? '-') : '-';
            $admin_msg = "⚠️ <b>خرید پس از پرداخت — ساخت خودکار ناموفق</b>\n"
                . "🆔 کاربر: <code>{$uid}</code>\n"
                . "👤 @{$uname_tg}\n"
                . "🔑 یوزرنیم درخواستی: <code>" . htmlspecialchars($uname_try, ENT_QUOTES, 'UTF-8') . "</code>\n"
                . "💰 مبلغ واریز به کیف: <b>{$credit_fmt}</b> تومان\n"
                . "🧾 سفارش: <code>{$order_id}</code>\n"
                . "📝 دلیل: فاکتور unpaid پیدا نشد (یوزر تکراری/INSERT ناموفق، وضعیت عوض‌شده، یا حذف فاکتور).";
            // نسخه 2.6.143: پیام مستقیم به چت تکتک ادمین ها حذف شد (تکراری بود) — فقط در کانال گزارش ارسال میشود
            if (function_exists('sendChannelReport')) {
                sendChannelReport('rpt_create_error', $admin_msg);
            }
            return;
        }
        $username_ac = $get_invoice['username'];
        $randomString = bin2hex(random_bytes(2));
        $marzban_list_get = select("marzban_panel", "*", "name_panel", $get_invoice['Service_location'], "select");
        $date = strtotime("+" . $get_invoice['Service_time'] . "days");
        if (intval($get_invoice['Service_time']) == 0) {
            $timestamp = 0;
        } else {
            $timestamp = strtotime(date("Y-m-d H:i:s", $date));
        }
        $datac = array(
            'expire' => $timestamp,
            'data_limit' => $get_invoice['Volume'] * pow(1024, 3),
        );
        $dataoutput = createUserWithRetry($marzban_list_get['name_panel'], $username_ac, $datac);
        if (!empty($dataoutput['username_final'])) {
            $username_ac = $dataoutput['username_final'];
        }

        if (($dataoutput['status'] ?? '') === 'review') {
            botQuery($pdo,"UPDATE bot_jobs SET state='review' WHERE payment_id=?",$Payment_report['id']);
            $GLOBALS['payment_user_notified'] = true;
            sendmessage($Payment_report['id_user'],'⏳ پرداخت ثبت شد. نتیجه ساخت سرویس در حال بررسی است. دوباره پرداخت نکنید.',null,'HTML');
            return;
        }
        if ($dataoutput['username'] == null) {
            if (function_exists('botErrorLog')) {
                botErrorLog('create user failed after payment', [
                    'order' => $order_id,
                    'uid' => intval($Payment_report['id_user'] ?? 0),
                    'username' => $username_ac ?? null,
                    'panel' => $marzban_list_get['name_panel'] ?? null,
                    'panel_msg' => is_string($dataoutput['msg'] ?? null) ? $dataoutput['msg'] : json_encode($dataoutput['msg'] ?? null, JSON_UNESCAPED_UNICODE),
                ], 'ERROR', 'panel');
            }
            $err_msg = formatPanelErrorMsg($dataoutput['msg'] ?? null);
            $refunded = botFailPurchase($pdo, $Payment_report, $job);
            $pay_amount = $refunded;
            if ($refunded > 0 && function_exists('logWalletTx')) {
                $__rb = select("user", "Balance", "id", $Payment_report['id_user'], "select");
                logWalletTx($Payment_report['id_user'], 'refund', $refunded, intval(is_array($__rb) ? ($__rb['Balance'] ?? 0) : 0), 'برگشت وجه: ساخت سرویس ناموفق (سفارش ' . $order_id . ')');
            }
            update("Payment_report", "payment_Status", "paid", "id_order", $Payment_report['id_order']);
            $price_fmt = number_format($pay_amount);
            if ($refunded > 0) {
                $msg_user = "❌ در ساخت سرویس خطایی رخ داد.

"
                    . "💰 مبلغ {$price_fmt} تومان به کیف پول شما برگشت داده شد.
"
                    . "لطفاً دوباره از منو مراحل خرید را انجام دهید.

"
                    . "🛒 کد پی‌گیری: {$order_id}";
                $admin_extra = "

💰 مبلغ {$price_fmt} تومان به کیف پول کاربر برگشت داده شد.";
            } else {
                $msg_user = "❌ در ساخت سرویس خطایی رخ داد.

"
                    . "لطفاً دوباره تلاش کنید یا با پشتیبانی در ارتباط باشید.

"
                    . "🛒 کد پی‌گیری: {$order_id}";
                $admin_extra = "

ℹ️ مبلغی به کیف پول اضافه نشد.";
            }
            sendmessage($Balance_id['id'], $msg_user, $keyboard, 'HTML');
            $GLOBALS['payment_user_notified'] = true;
            $texterros = sprintf($textbotlang['users']['buy']['errorInCreate'], $err_msg, $Balance_id['id'], $Balance_id['username']);
            $texterros .= $admin_extra;
            foreach ($admin_ids as $admin) {
                sendmessage($admin, $texterros, null, 'HTML');
            }
            if (function_exists('sendChannelReport') && isset($textbotlang['Admin']['Report']['create_error'])) {
                $refund_txt = ($refunded > 0) ? (number_format($refunded) . ' تومان برگشت شد') : 'برگشت وجه نداشت';
                $panel_n = $get_invoice['Service_location'] ?? '-';
                $uname_try = $get_invoice['username'] ?? ($dataoutput['username_final'] ?? '-');
                $ch_err = sprintf(
                    $textbotlang['Admin']['Report']['create_error'],
                    $Balance_id['id'],
                    $Balance_id['username'] ?? '-',
                    $uname_try,
                    $panel_n,
                    $err_msg,
                    $refund_txt,
                    'خرید پس از پرداخت / DirectPayment'
                );
                sendChannelReport('rpt_create_error', $ch_err);
            }
            return;
        }
        if (!empty($get_invoice['username']) && $get_invoice['username'] !== $username_ac) {
            update("invoice", "username", $username_ac, "id_invoice", $get_invoice['id_invoice']);
            $get_invoice['username'] = $username_ac;
        }
        botQuery($pdo, "UPDATE invoice SET Status='active' WHERE id_invoice=? AND Status='provisioning'", $get_invoice['id_invoice']);
        $uid_buyer = intval($get_invoice['id_user'] ?? ($Balance_id['id'] ?? 0));
        $output_config_link = "";
        $config = "";
        $configqr = "";
        if (($marzban_list_get['sublink'] ?? '') == "onsublink") {
            $output_config_link = strval($dataoutput['subscription_url'] ?? '');
        }
        if (($marzban_list_get['configManual'] ?? '') == "onconfig") {
            if (isset($dataoutput['configs']) && is_array($dataoutput['configs']) && count($dataoutput['configs']) != 0) {
                foreach ($dataoutput['configs'] as $configs) {
                    $config .= "\n" . $configs;
                    $configqr .= $configs;
                }
            }
        }
        $__svc_kb = null;
        // نسخه 2.6.12: serviceInfoKeyboard لینک کپی را از $dataoutput سراسری می‌خواند
        $GLOBALS['dataoutput'] = $dataoutput;
        $textcreatuser = sprintf($textbotlang['users']['buy']['createservice'], $dataoutput['username'], $get_invoice['name_product'], $config, $output_config_link);
        $GLOBALS['__bot_buy_effect'] = '5046509860389126442';
        $__svc_kb = function_exists('serviceInfoKeyboard') ? serviceInfoKeyboard(intval($get_invoice['Service_time'] ?? 0) . ' روز', intval($get_invoice['Volume'] ?? 0) . ' گیگابایت') : null;
        // نسخه 2.6.14: مبلغ و موجودی فعلی زیر پیام سرویس (خرید بعد از تأیید رسید)
        try {
            $__br_pay = select("user", "Balance", "id", $uid_buyer, "select");
            // نسخه 2.6.119: مبلغ نمایشی باید همان مبلغ واقعا کسرشده (با تخفیف وفاداری) باشد، نه قیمت خام ذخیرهشده در فاکتور unpaid
            // نسخه 2.6.137: price_product فاکتور از ابتدا مبلغ نهایی تخفیفخورده است - دیگر محاسبه دوباره نمیشود
            $__pp_pay = intval($get_invoice['price_product'] ?? 0);
            $textcreatuser .= "\n\n" . ($__pp_pay > 0 ? "💰 مبلغ: <b>" . number_format($__pp_pay) . "</b> تومان\n" : '')
                . "👛 موجودی فعلی: <b>" . number_format(intval(is_array($__br_pay) ? ($__br_pay['Balance'] ?? 0) : 0)) . "</b> تومان";
        } catch (Throwable $e) {
        }
        if ($output_config_link === '' && $config === '') {
            $textcreatuser .= "\n\n⚠️ لینک اشتراک از پنل دریافت نشد. از «سرویس‌های من» وضعیت را بررسی کنید یا با پشتیبانی در تماس باشید.";
        }

        // ارسال کانفیگ به کاربر با retry شبکه (QR یا متن)
        $__sent_cfg = false;
        $qr_payload = '';
        if (true) {
            if (($marzban_list_get['configManual'] ?? '') == "onconfig" && !empty($configqr)) {
                $qr_payload = $configqr;
            } elseif (($marzban_list_get['sublink'] ?? '') == "onsublink" && $output_config_link !== '') {
                $qr_payload = $output_config_link;
            }
            // نسخه 2.6.12: پیام «رسید ارسال شد» قبلی حذف شود تا با پیام سرویس تناقض نداشته باشد
            if (function_exists('botTakeReceiptUserMsg')) {
                $__rm = botTakeReceiptUserMsg($Payment_report['id_order'] ?? '');
                if ($__rm && strval($__rm['chat_id']) === strval($uid_buyer)) {
                    deletemessage($uid_buyer, intval($__rm['message_id']));
                }
            }
            if (function_exists('deliverServiceConfigToUser')) {
                $__sent_cfg = deliverServiceConfigToUser($uid_buyer, $textcreatuser, $__svc_kb ?? null, $qr_payload !== '' ? $qr_payload : null);
            } else {
                $r = sendmessage($uid_buyer, $textcreatuser, $__svc_kb ?? null, 'HTML');
                $__sent_cfg = function_exists('telegramOk') ? telegramOk($r) : true;
            }
        }
        if ($__sent_cfg) {
            $GLOBALS['payment_user_notified'] = true;
        }
        if (!$__sent_cfg) {
            if (function_exists('botErrorLog')) { botErrorLog('config message not delivered to user', ['order' => $order_id, 'uid' => $uid_buyer, 'username' => $username_ac ?? null], 'ERROR', 'buy'); } else { error_log("DirectPayment: config NOT sent to user {$uid_buyer} order={$order_id}"); }
            // یک تلاش تأخیری آخر (بعد از قطع کوتاه شبکه)
            @usleep(500000);
            if (function_exists('deliverServiceConfigToUser')) {
                $__sent_cfg = deliverServiceConfigToUser(
                    $uid_buyer,
                    $textcreatuser . "\n\n⚠️ ارسال قبلی ناموفق بود؛ لینک اشتراک:",
                    $__svc_kb ?? null,
                    $qr_payload !== '' ? $qr_payload : ($output_config_link !== '' ? $output_config_link : null)
                );
            }
            if ($__sent_cfg) {
                $GLOBALS['payment_user_notified'] = true;
            }
        }
        if (!$__sent_cfg) {
            botQueueAdd($pdo,'delivery','invoice:'.$get_invoice['id_invoice'],[$uid_buyer,$get_invoice['id_invoice']]);
            try {
                foreach ($admin_ids as $admin) {
                    sendmessage($admin, "⚠️ سرویس ساخته شد ولی پیام/QR به کاربر <code>{$uid_buyer}</code> ارسال نشد (خطای شبکه تلگرام).\n🔑 <code>{$username_ac}</code>\n🛒 {$order_id}\nاز «سرویس‌های من» لینک قابل مشاهده است.", null, 'HTML');
                }
            } catch (Throwable $e) {
            }
            try {
                // حداقل به کاربر بگو سرویس ساخته شده حتی اگر جزئیات نرفت
                telegramRetry('sendMessage', [
                    'chat_id' => $uid_buyer,
                    'text' => "✅ پرداخت تأیید و سرویس <code>{$username_ac}</code> ساخته شد.\nاگر لینک را دریافت نکردید از «سرویس‌های من» باز کنید یا با پشتیبانی در تماس باشید.",
                    'parse_mode' => 'HTML',
                ], 3);
            } catch (Throwable $e) {
            }
        }
        // نسخه 2.6.92: بعد از تایید رسید کارت‌به‌کارت (غیر mikrotik)، کیبورد منوی اصلی هم باز شود
        try {
            sendmessage($uid_buyer, ($textbotlang['users']['menu_main'] ?? '🏠 منوی اصلی'), (function_exists('botMenuForBalance') ? (botMenuForBalance($uid_buyer) ?: ($keyboard ?? null)) : ($keyboard ?? null)), 'HTML');
        } catch (Throwable $e) {
        }
        $__buy_dc_code_ap = $job['discount'];
        $pricediscount = $__buy_dc_code_ap !== '' ? $get_invoice['price_product'] : null;
        $affiliatescommission = select("affiliates", "*", null, null, "select");
        if (is_array($affiliatescommission)
            && (($affiliatescommission['status_commission'] ?? '') == "oncommission")
            && !empty($Balance_id['affiliates'])
            && intval($Balance_id['affiliates']) > 0
        ) {
            $aff_pct = floatval($affiliatescommission['affiliatespercentage'] ?? 0);
            $base_price = ($pricediscount === null)
                ? floatval($get_invoice['price_product'] ?? 0)
                : floatval($pricediscount);
            $result = ($base_price * $aff_pct) / 100.0;
            $result_int = intval(round($result / 1000)) * 1000;
            $aff_uid = intval($Balance_id['affiliates']);
            if ($result_int > 0 && $aff_uid > 0 && $aff_uid !== intval($Balance_id['id'] ?? 0)) {
                $user_Balance = select("user", "*", "id", $aff_uid, "select");
                if (is_array($user_Balance)) {
                    if (function_exists('atomicAddBalance')) {
                        atomicAddBalance($aff_uid, $result_int);
                    } else {
                        $Balance_prim = intval($user_Balance['Balance'] ?? 0) + $result_int;
                        update("user", "Balance", $Balance_prim, "id", $aff_uid);
                    }
                    if (function_exists("addAffiliatesBalance")) {
                        addAffiliatesBalance($aff_uid, $result_int);
                    }
                    $result_fmt = number_format($result_int);
                    $textadd = sprintf(
                        $textbotlang['users']['affiliates']['porsantuser'] ?? "🎁 پورسانت %s تومان واریز شد.",
                        $result_fmt
                    ) . botUserBalanceLine($aff_uid);
                    sendmessage($aff_uid, $textadd, botMenuForBalance($aff_uid), 'HTML');
                    if (function_exists('sendChannelReport')) {
                        $__buy_amt = number_format(intval(round($base_price)));
                        $__pct_l = rtrim(rtrim(number_format($aff_pct, 2, '.', ''), '0'), '.');
                        sendChannelReport(
                            'rpt_affiliate_buy',
                            "🤝 <b>پورسانت خرید (مشارکت در فروش)</b>
"
                            . "👤 معرف: <code>{$aff_uid}</code>
"
                            . "🛒 خریدار: <code>" . intval($Balance_id['id'] ?? 0) . "</code>
"
                            . "📦 مبلغ خرید: <b>{$__buy_amt}</b> تومان
"
                            . "📊 درصد: <b>{$__pct_l}٪</b>
"
                            . "💰 پورسانت واریزی: <b>{$result_fmt}</b> تومان
"
                            . "🔑 سرویس: <code>" . htmlspecialchars(strval($get_invoice['username'] ?? ''), ENT_QUOTES, 'UTF-8') . "</code>
"
                        );
                    }
                }
            }
        }
        $Balance_prims = $job['balance'];
        $balanceformatsell = number_format($Balance_prims, 0);
        if (function_exists('logWalletTx')) {
            logWalletTx($Balance_id['id'], 'buy', intval($get_invoice['price_product']), $Balance_prims, 'خرید سرویس: ' . ($get_invoice['username'] ?? ''));
        }
        if (function_exists('recordSale')) {
            recordSale($get_invoice['id_user'], $get_invoice['price_product'], 'buy', $get_invoice['username'], $get_invoice['id_invoice'] ?? null);
        }
        $pay_amt_fmt = number_format(intval($Payment_report['price'] ?? 0));
        $buy_amt_fmt = number_format(intval($get_invoice['price_product']));
        $order_id_rep = $Payment_report['id_order'] ?? $order_id ?? '-';
        $active_svc_ap = function_exists('countUserTrulyActiveServices') ? countUserTrulyActiveServices($get_invoice['id_user']) : 0;
        $text_report = sprintf(
            $textbotlang['users']['Report']['reportbuyafterpay'],
            $get_invoice['username'],
            $buy_amt_fmt,
            $pay_amt_fmt,
            $get_invoice['Volume'],
            $get_invoice['id_user'],
            $Balance_id['username'] ?? '-',
            $active_svc_ap,
            $get_invoice['Service_location'],
            $balanceformatsell,
            $order_id_rep
        );
        // نسخه 2.6.62: کد تخفیف در همان گزارش خرید
        if (!empty($__buy_dc_code_ap) && function_exists('botReceiptDiscountLine')) {
            $text_report .= "\n" . botReceiptDiscountLine('extdis|' . $__buy_dc_code_ap)
                . (isset($pricediscount) && $pricediscount !== null ? "\n💸 قیمت بعد از تخفیف: <b>" . number_format(intval(round($pricediscount))) . "</b> تومان" : '');
        }
        if (function_exists('sendChannelReport')) {
            sendChannelReport('rpt_buy_after_pay', $text_report);
        } elseif (strlen($setting['Channel_Report'] ?? '') > 0) {
            telegram('sendmessage', [
                'chat_id' => $setting['Channel_Report'],
                'text' => $text_report,
                'parse_mode' => "HTML"
            ]);
        }
    } elseif (($steppay[0] ?? '') === 'extendafterpay') {
        // تمدید بعد از تأیید رسید
        $ext_username = $steppay[1] ?? '';
        $ext_code = $steppay[2] ?? '';
        $uid = intval($Payment_report['id_user']);
        $credit_amount = function_exists('getPaymentCreditAmount') ? intval(getPaymentCreditAmount($Payment_report)) : intval($Payment_report['price']);
        // ۱) واریز مبلغ پرداختی
        $bal_now = intval($Balance_id['Balance']);
        $Balance_id = select("user", "*", "id", $uid, "select");
        if (function_exists('logWalletTx')) {
            logWalletTx($uid, 'deposit', $credit_amount, $bal_now, 'واریز برای تمدید سرویس: ' . $ext_username);
        }
        $nameloc = select("invoice", "*", "username", $ext_username, "select");
        $product = false;
        if ($nameloc && (string)$nameloc['id_user'] === (string)$uid && $ext_code !== '') {
            global $pdo;
            $stmt = $pdo->prepare("SELECT * FROM product WHERE (Location = :Location OR location = '/all') AND code_product = :code_product LIMIT 1");
            $stmt->bindValue(':Location', $nameloc['Service_location']);
            $stmt->bindValue(':code_product', $ext_code);
            $stmt->execute();
            $product = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        if (!$nameloc || !$product) {
            update("Payment_report", "payment_Status", "paid", "id_order", $Payment_report['id_order']);
            sendmessage($uid, "✅ مبلغ " . number_format($credit_amount) . " تومان به کیف پول واریز شد.\n⚠️ تمدید خودکار انجام نشد؛ از «سرویس‌های من» دوباره تمدید کنید.", null, 'HTML');
            return;
        }
        // نسخه 2.6.137: مبلغ نهایی (وفاداری + کد تخفیف دستی در صورت وجود) از قبل در لحظه ثبت رسید قفل و در steppay[3] ذخیره شده بود -
        // اینجا دیگر تخفیف وفاداری از نو محاسبه نمیشود، چون ممکن است سطح وفاداری کاربر در فاصله تا تأیید رسید تغییر کرده باشد
        // و مبلغی که از کاربر خواسته شده (و او واریز کرده) باید دقیقا همان مبلغی باشد که کسر/ثبت میشود.
        $__locked_price = (isset($steppay[3]) && is_numeric($steppay[3])) ? intval($steppay[3]) : -1;
        $price_ext = ($__locked_price >= 0) ? $__locked_price : ((function_exists('applyLoyaltyDiscount')) ? applyLoyaltyDiscount($uid, intval($product['price_product'])) : intval($product['price_product']));
        // نسخه 2.6.7: کد تخفیف تمدید که قبل از پرداخت ثبت شده بود (مبلغ از قبل در price_ext لحاظ شده - اینجا فقط رزرو نهایی ظرفیت کد انجام میشود)
        $__xd_code = strval($steppay[4] ?? '');
        $__xd_used = false;
        $__xd_release = function () use (&$__xd_used, $__xd_code, $pdo) {
            if (!$__xd_used) {
                return;
            }
            try {
                $pdo->prepare("UPDATE DiscountSell SET usedDiscount = GREATEST(CAST(usedDiscount AS SIGNED) - 1, 0) WHERE codeDiscount = ?")->execute([$__xd_code]);
            } catch (Throwable $e) {
            }
            $__xd_used = false;
        };
        if ($__xd_code !== '') {
            try {
                $__xr = $pdo->prepare("UPDATE DiscountSell SET usedDiscount = CAST(usedDiscount AS SIGNED) + 1 WHERE codeDiscount = ? AND CAST(usedDiscount AS SIGNED) < CAST(limitDiscount AS SIGNED) AND (expire_at = 0 OR expire_at > UNIX_TIMESTAMP())");
                $__xr->execute([$__xd_code]);
                if ($__xr->rowCount() > 0) {
                    $__xd_used = true;
                }
            } catch (Throwable $e) {
            }
        }
        if ($__xd_code !== '' && !$__xd_used) {
            sendmessage($uid,'اعتبار پرداخت ثبت شد. ظرفیت تخفیف تمدید تمام شده است.',null,'HTML');
            return;
        }
        $bal_row = select("user", "Balance", "id", $uid, "select");
        $bal_now = is_array($bal_row) ? intval($bal_row['Balance'] ?? 0) : intval($bal_row);
        if ($bal_now < $price_ext) {
            $__xd_release();
            update("Payment_report", "payment_Status", "paid", "id_order", $Payment_report['id_order']);
            sendmessage($uid, "✅ مبلغ " . number_format($credit_amount) . " تومان واریز شد.\n⚠️ موجودی برای تکمیل تمدید کافی نیست. از «سرویس‌های من» تمدید را دوباره بزنید.", null, 'HTML');
            return;
        }
        // ۲) کسر هزینه تمدید
        if (function_exists('atomicDeductBalance')) {
            $bal_after = atomicDeductBalance($uid, $price_ext);
            if ($bal_after === false) {
                $__xd_release();
                update("Payment_report", "payment_Status", "paid", "id_order", $Payment_report['id_order']);
                sendmessage($uid, "✅ مبلغ واریز شد ولی کسر تمدید ممکن نشد. از «سرویس‌های من» تمدید کنید.", null, 'HTML');
                return;
            }
        } else {
            $bal_after = $bal_now - $price_ext;
            update("user", "Balance", $bal_after, "id", $uid);
        }
        if (function_exists('logWalletTx')) {
            logWalletTx($uid, 'renew', $price_ext, $bal_after, 'تمدید سرویس (پس از پرداخت): ' . $ext_username);
        }
        $marzban_list_get = select("marzban_panel", "*", "name_panel", $nameloc['Service_location'], "select");
        try {
            if (!$ManagePanel || !$marzban_list_get) throw new RuntimeException('Panel unavailable');
            botRenewPanel($ManagePanel,$nameloc,$product);
            $renewApplied = true;
            update("invoice", "Status", "active", "id_invoice", $nameloc['id_invoice']);
            update("invoice", "time_sell", date('Y-m-d H:i:s'), "id_invoice", $nameloc['id_invoice']);
            update("invoice", "Service_time", $product['Service_time'], "username", $ext_username);
            update("invoice", "Volume", $product['Volume_constraint'], "username", $ext_username);
            // نسخه 2.6.137: فاکتور باید مبلغ واقعا کسرشده (price_ext، شامل تخفیف وفاداری/کد) را ثبت کند، نه قیمت خام محصول
            update("invoice", "price_product", $price_ext, "username", $ext_username);
            if (!empty($product['name_product'])) {
                update("invoice", "name_product", $product['name_product'], "username", $ext_username);
            }
            if (function_exists('resetSmartCronWarnings')) {
                resetSmartCronWarnings($ext_username, $nameloc['Service_location']);
            }
            if (function_exists('recordSale')) {
                recordSale($uid, $price_ext, 'renew', $ext_username, $nameloc['id_invoice'] ?? null);
            }
            $keyb = json_encode([
                'inline_keyboard' => [
                    [['text' => $textbotlang['users']['status']['backlist'] ?? 'سرویس‌های من', 'callback_data' => 'backorder']],
                    [['text' => $textbotlang['users']['status']['backservice'] ?? 'جزئیات سرویس', 'callback_data' => 'product_' . $ext_username]],
                ]
            ]);
            // نسخه 2.6.16: پیام «رسید ارسال شد» تمدید حذف شود
            if (function_exists('botTakeReceiptUserMsg')) {
                $__rm_x = botTakeReceiptUserMsg($Payment_report['id_order'] ?? '');
                if ($__rm_x && strval($__rm_x['chat_id']) === strval($uid)) {
                    deletemessage($uid, intval($__rm_x['message_id']));
                }
            }
            sendmessage($uid, function_exists('botRenewDoneText') ? botRenewDoneText($ext_username, $product, $price_ext, $bal_after ?? null, (!empty($__xd_used) ? $__xd_code : '')) : ($textbotlang['users']['extend']['thanks'] ?? '✅ تمدید با موفقیت انجام شد.'), $keyb, 'HTML');
            $GLOBALS['payment_user_notified'] = true;
            $tg_name = $Balance_id['username'] ?? '-';
            $active_svc = function_exists('countUserTrulyActiveServices') ? countUserTrulyActiveServices($uid) : 0;
            $bal_fmt = number_format(intval(select("user", "Balance", "id", $uid, "select")['Balance'] ?? $bal_after));
            $text_report = sprintf(
                $textbotlang['Admin']['Report']['extend'],
                $ext_username,
                number_format($price_ext),
                $product['name_product'],
                $uid,
                $tg_name,
                $active_svc,
                $nameloc['Service_location'],
                $bal_fmt
            );
            // نسخه 2.6.54: کد تخفیف تمدید (کارت‌به‌کارت) در گزارش کانال
            if (!empty($__xd_used) && $__xd_code !== '' && function_exists('botReceiptDiscountLine')) {
                $text_report .= "\n" . botReceiptDiscountLine('extdis|' . $__xd_code);
            }
            if (function_exists('sendChannelReport')) {
                sendChannelReport('rpt_extend', $text_report);
            }
            // نسخه 2.6.58: پورسانت معرف از تمدید (کارت‌به‌کارت)
            if (function_exists('botPayRenewCommission')) {
                botPayRenewCommission($uid, $price_ext, $ext_username);
            }
        } catch (Throwable $e) {
            if (!empty($renewApplied)) throw $e;
            // برگرداندن هزینه تمدید در صورت خطای پنل
            if (isset($__xd_release) && is_callable($__xd_release)) {
                $__xd_release();
            }
            if (function_exists('atomicAddBalance')) {
                atomicAddBalance($uid, $price_ext);
            } else {
                $br = select("user", "Balance", "id", $uid, "select");
                $bv = is_array($br) ? intval($br['Balance'] ?? 0) : intval($br);
                update("user", "Balance", $bv + $price_ext, "id", $uid);
            }
            sendmessage($uid, "❌ تمدید با خطا مواجه شد. مبلغ تمدید به کیف پول برگشت.\nاز «سرویس‌های من» دوباره تلاش کنید.", null, 'HTML');
            if (function_exists('botLogException')) { botLogException($e, 'renew'); } else { error_log('extendafterpay fail: ' . $e->getMessage()); }
            // نسخه 2.4.6: ثبت برگشت وجه + خبر به ادمین و کانال
            try {
                $__rb = select("user", "Balance", "id", $uid, "select");
                $__rb_v = intval(is_array($__rb) ? ($__rb['Balance'] ?? 0) : 0);
                if (function_exists('logWalletTx')) {
                    logWalletTx($uid, 'refund', $price_ext, $__rb_v, 'برگشت وجه: تمدید ناموفق ' . $ext_username);
                }
                $__em = "⚠️ <b>تمدید پس از پرداخت ناموفق</b>\n\n🆔 کاربر: <code>{$uid}</code>\n🔑 سرویس: <code>" . htmlspecialchars(strval($ext_username), ENT_QUOTES, 'UTF-8') . "</code>\n📍 پنل: " . htmlspecialchars(strval($nameloc['Service_location'] ?? '-'), ENT_QUOTES, 'UTF-8') . "\n💰 " . number_format($price_ext) . " تومان به کیف پول برگشت داده شد (موجودی: " . number_format($__rb_v) . ")\n📝 خطا: <code>" . htmlspecialchars(mb_substr($e->getMessage(), 0, 200), ENT_QUOTES, 'UTF-8') . "</code>";
                foreach ((array)($GLOBALS['admin_ids'] ?? []) as $__adm) {
                    if (intval($__adm) > 0) {
                        sendmessage($__adm, $__em, null, 'HTML');
                    }
                }
                if (function_exists('sendChannelReport')) {
                    sendChannelReport('rpt_create_error', $__em);
                }
            } catch (Throwable $__e2) {
            }
        }
        update("Payment_report", "payment_Status", "paid", "id_order", $Payment_report['id_order']);
        if (in_array(strval($Payment_report['Payment_Method'] ?? ''), ['cart to cart', 'sheba'], true) && !empty($callback_query_id)) {
            telegram('answerCallbackQuery', [
                'callback_query_id' => $callback_query_id,
                'text' => $textbotlang['users']['moeny']['acceptedcart'] ?? 'تأیید شد',
                'show_alert' => true,
                'cache_time' => 5,
            ]);
        }
        // پاک کردن state کاربر
        update("user", "Processing_value_tow", "0", "id", $uid);
        update("user", "Processing_value", "0", "id", $uid);
    } elseif (($steppay[0] ?? '') === 'reseller_volume') {
        // خرید حجم پنل ریسلر بعد از تأیید رسید
        $uid = intval($Payment_report['id_user']);
        $plan_id = intval($steppay[1] ?? 0);
        $admin_name = isset($steppay[2]) ? trim(strval($steppay[2])) : null;
        if ($admin_name === '') {
            $admin_name = null;
        }
        $credit_amount = function_exists('getPaymentCreditAmount') ? intval(getPaymentCreditAmount($Payment_report)) : intval($Payment_report['price']);
        $bal_now = intval($Balance_id['Balance']);
        $Balance_id = select("user", "*", "id", $uid, "select");
        if (function_exists('logWalletTx')) {
            logWalletTx($uid, 'deposit', $credit_amount, $bal_now, 'واریز برای خرید حجم پنل ریسلر');
        }
        update("Payment_report", "payment_Status", "paid", "id_order", $Payment_report['id_order']);
        if (in_array(strval($Payment_report['Payment_Method'] ?? ''), ['cart to cart', 'sheba'], true) && !empty($callback_query_id)) {
            telegram('answerCallbackQuery', [
                'callback_query_id' => $callback_query_id,
                'text' => $textbotlang['users']['moeny']['acceptedcart'] ?? 'تأیید شد',
                'show_alert' => true,
                'cache_time' => 5,
            ]);
        }
        $credit_fmt = number_format($credit_amount);
        sendmessage($uid, sprintf($textbotlang['users']['moeny']['Charged.'] ?? "✅ مبلغ %s تومان به کیف پول واریز شد.\nکد: %s", $credit_fmt, $Payment_report['id_order']), null, 'HTML');
        $GLOBALS['payment_user_notified'] = true;
        // سپس خرید حجم
        if (!function_exists('resellerPurchaseVolume')) {
            $f = dirname(__DIR__) . '/reseller_volume.php';
            if (is_file($f)) {
                require_once $f;
            }
        }
        if (function_exists('resellerPurchaseVolume') && $plan_id > 0) {
            $result = resellerPurchaseVolume($uid, $plan_id, $admin_name);
            $msg = is_array($result) ? strval($result['message'] ?? '') : '❌ خطا در افزودن حجم';
            sendmessage($uid, $msg !== '' ? $msg : ( (!empty($result['ok'])) ? '✅ حجم اضافه شد.' : '❌ افزودن حجم ناموفق بود. موجودی در کیف پول است؛ دوباره خرید را انجام دهید.'), null, 'HTML');
            if (!empty($result['ok']) && function_exists('sendChannelReport')) {
                $pa = $admin_name ?: (function_exists('getUserPanelAdminUsername') ? getUserPanelAdminUsername($uid) : '');
                sendChannelReport(
                    'rpt_reseller_volume',
                    "📦 <b>خرید حجم پنل نمایندگی</b> (پس از پرداخت)\n\n"
                    . "👤 کاربر: <code>{$uid}</code>\n"
                    . "🛠 ادمین پنل: <code>" . htmlspecialchars(strval($pa), ENT_QUOTES, 'UTF-8') . "</code>\n"
                    . $msg
                );
            }
        } else {
            sendmessage($uid, '💰 موجودی شارژ شد. لطفاً دوباره از Reseller Panel حجم بخرید.', null, 'HTML');
        }
        update("user", "Processing_value_tow", "0", "id", $uid);
        update("user", "Processing_value", "0", "id", $uid);
    } else {
        $credit_amount = getPaymentCreditAmount($Payment_report);
        $Balance_confrim = intval($Balance_id['Balance']);
        if (function_exists('logWalletTx')) {
            logWalletTx($Payment_report['id_user'], 'deposit', intval($credit_amount), $Balance_confrim, 'شارژ کیف پول');
        }
        update("Payment_report", "payment_Status", "paid", "id_order", $Payment_report['id_order']);
        $credit_fmt = number_format($credit_amount, 0);
        $pay_fmt = number_format(intval($Payment_report['price']), 0);
        $format_price_cart = $credit_fmt;
        if (in_array(strval($Payment_report['Payment_Method'] ?? ''), ['cart to cart', 'sheba'], true)) {
            telegram(
                'answerCallbackQuery',
                array(
                    'callback_query_id' => $callback_query_id,
                    'text' => $textbotlang['users']['moeny']['acceptedcart'],
                    'show_alert' => true,
                    'cache_time' => 5,
                )
            );
        }
        // نسخه 2.6.11: ترتیب: مبلغ، (هدیه پکیج)، موجودی فعلی، کد پیگیری، تشکر
        $textpay = sprintf($textbotlang['users']['moeny']['Charged.'], $credit_fmt, $Payment_report['id_order']);
        $__ins = '';
        if ($credit_amount > intval($Payment_report['price'])) {
            $__ins .= "\n🎁 مبلغ پرداختی: {$pay_fmt} تومان — اعتبار واریزی: {$credit_fmt} تومان";
        }
        $__ins .= botBalanceLine($Balance_confrim);
        $__pos = strpos($textpay, "\n🧾");
        $textpay = ($__pos !== false) ? (substr($textpay, 0, $__pos) . $__ins . substr($textpay, $__pos)) : ($textpay . $__ins);
        // نسخه 2.2.4: پیام تأیید با دکمه خرید / سرویس‌های من؛ منوی به‌روز (موجودی) جدا
        $__kb_after = function_exists('botAfterDepositKeyboard') ? botAfterDepositKeyboard() : null;
        $__menu_bal = botMenuForBalance($Payment_report['id_user']);
        // نسخه 2.6.11: اگر پیام «رسید ارسال شد» تازه است (مثلاً تأیید خودکار)، همان پیام به «شارژ انجام شد» تبدیل شود
        $__rcpt_msg = function_exists('botTakeReceiptUserMsg') ? botTakeReceiptUserMsg($Payment_report['id_order']) : null;
        $__rcpt_edited = false;
        if ($__rcpt_msg && strval($__rcpt_msg['chat_id']) === strval($Payment_report['id_user'])) {
            $__er = Editmessagetext($Payment_report['id_user'], intval($__rcpt_msg['message_id']), $textpay, $__kb_after ?: json_encode(['inline_keyboard' => []]));
            $__rcpt_edited = is_array($__er) && !empty($__er['ok']);
            if (!$__rcpt_edited) {
                // نسخه 2.6.12: ویرایش ممکن نشد (مثلاً پیام با کیبورد اصلی فرستاده شده) → پیام قبلی حذف و پیام جدید ارسال شود
                deletemessage($Payment_report['id_user'], intval($__rcpt_msg['message_id']));
            }
        }
        if ($__rcpt_edited) {
            if ($__menu_bal) {
                sendmessage($Payment_report['id_user'], $textbotlang['users']['menu_main'] ?? '🏠 منوی اصلی', $__menu_bal, 'HTML');
            }
        } elseif ($__kb_after) {
            sendmessage($Payment_report['id_user'], $textpay, $__kb_after, 'HTML');
            if ($__menu_bal) {
                sendmessage($Payment_report['id_user'], $textbotlang['users']['menu_main'] ?? '🏠 منوی اصلی', $__menu_bal, 'HTML');
            }
        } else {
            sendmessage($Payment_report['id_user'], $textpay, $__menu_bal, 'HTML');
        }
        $GLOBALS['payment_user_notified'] = true;
    }
}
