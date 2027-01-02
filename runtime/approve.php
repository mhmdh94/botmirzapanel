<?php
if (!isset($pdo,$from_id,$admin_ids) || !in_array((string)$from_id,array_map('strval',$admin_ids),true)) return;
if (preg_match('/^Confirm_pay_(\w+)$/D', $datain, $dataget)) {
    $order_id = $dataget[1];
    $Payment_report = select("Payment_report", "*", "id_order", $order_id, "select");
    if (!$Payment_report || !is_array($Payment_report)) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => 'سفارش یافت نشد',
            'show_alert' => true,
            'cache_time' => 5,
        ]);
        return;
    }
    if (($Payment_report['payment_Status'] ?? '') == "paid" || ($Payment_report['payment_Status'] ?? '') == "reject") {
        telegram(
            'answerCallbackQuery',
            array(
                'callback_query_id' => $callback_query_id,
                'text' => $textbotlang['Admin']['Payment']['reviewedpayment'],
                'show_alert' => true,
                'cache_time' => 5,
            )
        );
        return;
    }
    // قفل اتمیک: فقط اگر هنوز waiting باشد paid می‌شود — جلوگیری از تأیید دوبار
    global $pdo;
    try {
        if (!botApprove($pdo, $order_id)) {
            telegram(
                'answerCallbackQuery',
                array(
                    'callback_query_id' => $callback_query_id,
                    'text' => $textbotlang['Admin']['Payment']['reviewedpayment'],
                    'show_alert' => true,
                    'cache_time' => 5,
                )
            );
            return;
        }
    } catch (Exception $e) {
        telegram('answerCallbackQuery', [
            'callback_query_id' => $callback_query_id,
            'text' => 'خطا در قفل سفارش',
            'show_alert' => true,
        ]);
        return;
    }
    $Balance_id = select("user", "*", "id", $Payment_report['id_user'], "select");
    $GLOBALS['defer_post_payment_reports'] = true;
    $GLOBALS['deferred_channel_reports'] = [];
    $GLOBALS['payment_user_notified'] = false;
    DirectPayment($order_id);
    // فقط اگر DirectPayment پیامی نفرستاده بود
    if (function_exists('notifyUserReceiptAccepted')) {
        notifyUserReceiptAccepted(
            $Payment_report['id_user'],
            $order_id,
            intval($Payment_report['price'] ?? 0)
        );
    }
    $id_user_pay = $Payment_report['id_user'];
    $keyboard_accept = json_encode([
        'inline_keyboard' => [
            [
                ['text' => $textbotlang['users']['moeny']['paymentaccepted'], 'callback_data' => "none"],
            ],
            [
                ['text' => '👤 اطلاعات کاربر', 'callback_data' => "userinfo_pay_{$id_user_pay}"],
            ],
        ]
    ]);
    // نسخه 2.6.59: رسیدی که همین ادمین تأیید کرد هم خط «در صورت صحت رسید، تأیید کنید.» را نداشته باشد
    $__acc_cap = rtrim(preg_replace('/\n*در صورت صحت رسید،?\s*تأیید کنید\.?\s*$/u', '', strval($caption ?? '')));
    telegram('editMessageCaption',[
        'chat_id' => $from_id,
        'message_id' => $message_id,
        'caption' => $__acc_cap !== '' ? $__acc_cap : strval($caption ?? ''),
        'reply_markup' => $keyboard_accept
    ]);
    // نسخه 2.3.3: نسخه همین رسید نزد ادمین‌های دیگر هم «تأیید شد» شود
    if (function_exists('botMarkReceiptMsgs')) {
        botMarkReceiptMsgs($order_id, '✅ تأیید شد (ادمین ' . $from_id . ')', $from_id, $message_id, intval($id_user_pay));
    }
    if (is_array($Balance_id)) {
        update("user", "Processing_value", "0", "id", $Balance_id['id']);
        update("user", "Processing_value_one", "0", "id", $Balance_id['id']);
        update("user", "Processing_value_tow", "0", "id", $Balance_id['id']);
    }
    if (function_exists('sendChannelReport')) {
        $u_pay = select("user", "*", "id", $Payment_report['id_user'], "select");
        $bal_after = number_format(intval(str_replace(',', '', strval($u_pay['Balance'] ?? 0))));
        $uname_tg = $u_pay['username'] ?? '-';
        $pd = function_exists('describePaymentReport') ? describePaymentReport($Payment_report) : [
            'method_label' => '💳 کارت‌به‌کارت',
            'type_label' => 'افزایش موجودی',
            'pay_fmt' => number_format(intval($Payment_report['price'])),
            'credit_fmt' => number_format(intval($Payment_report['price'])),
        ];
        if (!empty($pd['is_package'])) {
            $tpl = $textbotlang['Admin']['Report']['acceptcartresid_pkg'] ?? $textbotlang['Admin']['Report']['acceptcartresid'];
            sendChannelReport('rpt_cart_accept', sprintf(
                $tpl,
                $from_id,
                $Payment_report['id_user'],
                $uname_tg,
                $pd['method_label'],
                $pd['type_label'],
                $pd['pay_fmt'],
                $pd['credit_fmt'],
                $bal_after,
                $Payment_report['id_order']
            ));
        } else {
            sendChannelReport('rpt_cart_accept', sprintf(
                $textbotlang['Admin']['Report']['acceptcartresid'],
                $from_id,
                $Payment_report['id_user'],
                $uname_tg,
                $pd['method_label'],
                $pd['type_label'],
                $pd['pay_fmt'],
                $bal_after,
                $Payment_report['id_order']
            ));
        }
    }
    // بعد از پیام تأیید رسید، گزارش خرید/تمدید ارسال شود
    if (function_exists('flushDeferredChannelReports')) {
        flushDeferredChannelReports();
    } else {
        $GLOBALS['defer_post_payment_reports'] = false;
    }
}
