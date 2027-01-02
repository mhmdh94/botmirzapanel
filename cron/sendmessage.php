<?php
chdir(__DIR__);
ini_set('error_log', 'error_log');
date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../botapi.php';
botRequireCronAccess();
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../text.php';
botCronStart('sendmessage');
$info = botBroadcastInfo();
if (!$info) return;
if (empty($info['batch'])) {
    $legacy = json_decode((string)@file_get_contents(__DIR__.'/users.json'),true);
    if (!is_array($legacy)) throw new RuntimeException('Invalid legacy broadcast');
    $info = botBroadcastBegin($info,$legacy);
    @unlink(__DIR__.'/info');
    @unlink(__DIR__.'/users.json');
}
$prefix = $info['batch'].':%';
$type = strval($info['type'] ?? 'text');
$admin = $info['id_admin'] ?? 0;
$okf = function ($r) {
    return function_exists('telegramOk') ? telegramOk($r) : (is_array($r) && !empty($r['ok']));
};
$batch = botQuery($pdo,"SELECT * FROM bot_queue WHERE kind='cast' AND ref LIKE ? AND state='ready' AND due<=? ORDER BY id LIMIT 20",$prefix,time())->fetchAll(PDO::FETCH_ASSOC);
foreach ($batch as $row) {
    if (!botQuery($pdo,"UPDATE bot_queue SET state='processing',tries=tries+1,due=? WHERE id=? AND state='ready'",time(),$row['id'])->rowCount()) continue;
    $uid = json_decode($row['payload'],true);
    if ($type === 'forward') {
        $r = telegram('forwardMessage', ['chat_id' => $uid, 'from_chat_id' => $info['from_chat'] ?? $admin, 'message_id' => intval($info['msg_id'] ?? 0)]);
    } elseif ($type === 'photo') {
        $r = telegram('sendphoto', ['chat_id' => $uid, 'photo' => $info['photo'] ?? '', 'caption' => strval($info['text'] ?? ''), 'parse_mode' => 'HTML']);
    } else {
        $r = telegram('sendmessage', ['chat_id' => $uid, 'text' => strval($info['text'] ?? ''), 'parse_mode' => 'HTML', 'disable_web_page_preview' => true]);
    }
    $code = intval($r['error_code'] ?? 0);
    if ($code === 429 || ($code >= 500 && $row['tries'] < 4)) {
        $wait = max(1,intval($r['parameters']['retry_after'] ?? 30));
        botQuery($pdo,"UPDATE bot_queue SET state='ready',due=? WHERE id=?",time()+$wait,$row['id']);
        if ($code === 429) {
            botQuery($pdo,"UPDATE bot_queue SET due=? WHERE kind='cast' AND state='ready' AND due<?",time()+$wait,time()+$wait);
            return;
        }
        continue;
    }
    $outcome = $okf($r) ? 'done' : ($code ? 'failed' : 'review');
    botQuery($pdo,"UPDATE bot_queue SET state=?,payload='',due=? WHERE id=?",$outcome,time(),$row['id']);
    usleep(50000);
}
$current = botBroadcastInfo();
if (($current['batch'] ?? '') !== $info['batch']) return;
$counts = botQuery($pdo,"SELECT state,COUNT(*) FROM bot_queue WHERE kind='cast' AND ref LIKE ? GROUP BY state",$prefix)->fetchAll(PDO::FETCH_KEY_PAIR);
$total = (int)$info['total'];
$sent = $info['sent'] = (int)($info['sent'] ?? 0) + ($counts['done'] ?? 0);
$fail = $info['fail'] = (int)($info['fail'] ?? 0) + ($counts['failed'] ?? 0) + ($counts['review'] ?? 0);
$remaining = ($counts['ready'] ?? 0) + ($counts['processing'] ?? 0);
$done = !$remaining;
$status = ($done ? "✅ <b>ارسال همگانی تمام شد</b>" : "📨 <b>در حال ارسال همگانی…</b>")
    . "\n\n👥 گیرنده‌ها: <b>" . number_format($total) . "</b>"
    . "\n✅ ارسال‌شده: <b>" . number_format($sent) . "</b> | ❌ ناموفق: <b>" . number_format($fail) . "</b>"
    . ($done ? "\n\nℹ️ ناموفق‌ها معمولاً کاربرانی هستند که ربات را بلاک کرده‌اند." : "\n⏳ باقی‌مانده: <b>" . number_format($remaining) . "</b>");
if (!empty($info['progress_mid']) && $admin) {
    $kb = $done ? json_encode(['inline_keyboard' => []]) : json_encode(['inline_keyboard' => [[['text' => '⏹ توقف ارسال', 'callback_data' => 'cancel_sendmessage']]]], JSON_UNESCAPED_UNICODE);
    telegram('editMessageText', ['chat_id' => $admin, 'message_id' => intval($info['progress_mid']), 'text' => $status, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
} elseif ($done && $admin) {
    sendmessage($admin, $status, null, 'HTML');
}
if ($done) {
    if (function_exists('botCastSaveLast')) {
        botCastSaveLast($info, 'done');
    }
    if (function_exists('sendChannelReport')) {
        sendChannelReport('rpt_broadcast', "✅ <b>پیام همگانی تمام شد</b>\n\n🎯 گروه: " . htmlspecialchars(strval($info['target_label'] ?? 'همه کاربران'), ENT_QUOTES, 'UTF-8') . "\n👥 گیرنده‌ها: " . number_format($total) . "\n✅ ارسال‌شده: " . number_format($sent) . " | ❌ ناموفق: " . number_format($fail));
    }
    botBroadcastCancel($info);
}
