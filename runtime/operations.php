<?php
require_once __DIR__.'/schema.php';

function botCronStart($name)
{
    global $pdo;
    $lock = fopen(dirname(__DIR__).'/cron/'.$name.'.lock','c');
    if (!$lock || !flock($lock, LOCK_EX|LOCK_NB)) exit;
    botMigrate($pdo);
    botPutState('running:'.$name,time());
    register_shutdown_function(static function () use ($lock,$name) {
        $e = error_get_last();
        $fatal = $e && in_array($e['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true);
        if ($fatal || !empty($GLOBALS['bot_cron_failed'])) {
            error_log('Cron failed: '.$name);
            if (function_exists('botTechAlert')) botTechAlert('cron:'.$name,'⚠️ خطای اجرای کرون '.$name,900);
        } else {
            file_put_contents(dirname(__DIR__).'/cron/'.$name.'.last',(string)time(),LOCK_EX);
        }
        flock($lock,LOCK_UN);
        fclose($lock);
    });
}

function botQueueAdd(PDO $db, $kind, $ref, $payload)
{
    try {
        botQuery($db,"INSERT INTO bot_queue(kind,ref,payload,state,due) VALUES (?,?,?,'ready',?)",
            $kind,$ref,json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),time());
        return true;
    } catch (PDOException $e) {
        if ($e->getCode() !== '23000') throw $e;
        return false;
    }
}

function botBeginWebhook($update, $uid)
{
    global $pdo;
    $id = (int)($update['update_id'] ?? 0);
    if ($uid <= 0 || $id <= 0) return false;
    // No HTTP acknowledgement on contention: Telegram can retry without replaying a claimed update.
    $lock = paymentAcquireLock($uid, 'webhook'.substr(md5(__DIR__),0,8));
    if (!$lock) {
        http_response_code(503);
        return false;
    }
    register_shutdown_function('paymentReleaseLock',$lock);
    // Do not persist passwords, message contents, files or callback payloads.
    $event = ['uid'=>$uid,'id'=>$id,'kind'=>isset($update['callback_query'])?'button':'message'];
    if (!botQueueAdd($pdo,'webhook',(string)$id,$event)) {
        $state = botQuery($pdo,"SELECT state FROM bot_queue WHERE kind='webhook' AND ref=?",$id)->fetchColumn();
        if ($state !== 'ready') return false;
    }
    if (!botQuery($pdo,"UPDATE bot_queue SET state='processing',due=? WHERE kind='webhook' AND ref=? AND state='ready'",time(),$id)->rowCount()) return false;
    register_shutdown_function(static function () use ($pdo,$id) {
        $e = error_get_last();
        $fatal = $e && in_array($e['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true);
        botQuery($pdo,"UPDATE bot_queue SET state=?,payload='',due=? WHERE kind='webhook' AND ref=?",$fatal?'review':'done',time(),$id);
    });
    if (!botClaimUpdate($id)) return false;
    $callback = (string)($update['callback_query']['data'] ?? '');
    // Extra-volume quotes already have an atomic one-time claim.
    if ($callback !== '' && !preg_match('/^confirmaextra_q[a-f0-9]{24}$/D',$callback)) {
        $key = 'tap:'.$uid.':'.md5(($update['callback_query']['message']['message_id'] ?? 0).'|'.$callback);
        $financial = preg_match('/^(confirmandgetservice|confirmserivce-|confirmaextra_|confirmchange_|removebyuser-|Confirm_pay_|rfamt_)/',$callback);
        if (botState($key, $financial ? 30 : 1) !== false) {
            telegram('answerCallbackQuery',['callback_query_id'=>$update['callback_query']['id'],'text'=>'درخواست قبلی ثبت شده است.']);
            return false;
        }
        botPutState($key,1);
    }
    $key = 'rate:'.$uid.':'.intdiv(time(),10);
    $count = (int)botState($key)+1;
    botPutState($key,$count);
    if ($count > 30) return false;
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    return true;
}

function botCheckMissing($row, $missing)
{
    global $pdo;
    $key = 'missing:'.hash('sha256',json_encode([$row['id_invoice'],$row['username'],$row['Service_location']]));
    $since = botState($key,86400);
    if (!$missing) {
        if ($since !== false) botQuery($pdo,'DELETE FROM bot_state WHERE k=?',$key);
        return false;
    }
    if ($since === false) {
        botPutState($key,time());
        return false;
    }
    return time()-(int)$since >= 300;
}

function botRetryDelivery()
{
    global $pdo,$ManagePanel;
    $rows = botQuery($pdo,"SELECT id,payload,tries FROM bot_queue WHERE kind='delivery' AND state='ready' AND due<=? ORDER BY id LIMIT 5",time())->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        [$uid,$id] = json_decode($row['payload'],true);
        if (!botQuery($pdo,"UPDATE bot_queue SET state='processing',due=?,tries=tries+1 WHERE id=? AND state='ready'",time(),$row['id'])->rowCount()) continue;
        $inv = botQuery($pdo,"SELECT * FROM invoice WHERE id_invoice=? AND id_user=? AND Status='active'",$id,$uid)->fetch(PDO::FETCH_ASSOC);
        $sent = false;
        if ($inv) {
            $service = $ManagePanel->DataUser($inv['Service_location'],$inv['username'],false);
            if (!empty($service['subscription_url'])) {
                $sent = deliverServiceConfigToUser($uid,'لینک سرویس شما'.PHP_EOL.'<code>'.htmlspecialchars($service['subscription_url'],ENT_QUOTES,'UTF-8').'</code>');
            }
        }
        $state = $sent ? 'done' : ($row['tries'] >= 2 ? 'review' : 'ready');
        botQuery($pdo,'UPDATE bot_queue SET state=?,due=? WHERE id=?',$state,time()+300,$row['id']);
    }
}

function botProcessBackups()
{
    global $pdo;
    $job = botQuery($pdo,"SELECT id,payload FROM bot_queue WHERE kind='backup' AND state='ready' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if (!$job || !botQuery($pdo,"UPDATE bot_queue SET state='processing',due=? WHERE id=? AND state='ready'",time(),$job['id'])->rowCount()) return;
    [$uid,$messageId] = json_decode($job['payload'],true);
    $result = [];
    $roles = json_decode((string)getenv('MIRZA_ADMIN_ROLES'),true);
    if (botQuery($pdo,"SELECT 1 FROM admin WHERE id_admin=?",$uid)->fetchColumn() && ($roles[$uid] ?? 'full') === 'full') {
        $result = runDatabaseBackupAndSend($uid,true);
        Editmessagetext($uid,$messageId,$result['message'] ?? 'خطای بکاپ',buildBackupSettingsKeyboard());
    }
    botQuery($pdo,"UPDATE bot_queue SET state=?,payload='',due=? WHERE id=?",empty($result['ok'])?'review':'done',time(),$job['id']);
}

function botRecoverPayments()
{
    global $pdo;
    $now = time();
    botQuery($pdo,"UPDATE bot_jobs SET state='review' WHERE state='processing' AND touched<?",$now-1800);
    // Recover queued deliveries and flag interrupted webhooks. Never repeat an uncertain side effect.
    botQuery($pdo,"UPDATE bot_queue SET state='review' WHERE kind='webhook' AND state='ready' AND due<?",$now-1800);
    $ready = botQuery($pdo,"SELECT j.payment_id,p.id_order FROM bot_jobs j LEFT JOIN Payment_report p ON p.id=j.payment_id
        WHERE j.state='ready' AND j.touched<? ORDER BY j.touched LIMIT 5",$now-120)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($ready as $job) {
        try {
            if ($job['id_order'] !== null && DirectPayment($job['id_order'])) continue;
        } catch (Throwable $e) {
            error_log('Payment recovery failed for job '.(int)$job['payment_id']);
        }
        botQuery($pdo,"UPDATE bot_jobs SET state='review',touched=? WHERE payment_id=? AND state='ready'",
            $now,$job['payment_id']);
    }
    botQuery($pdo,"UPDATE bot_queue SET state='review',payload='' WHERE state='processing' AND due<?",$now-1800);
    $review = (int)$pdo->query("SELECT COUNT(*) FROM bot_jobs WHERE state='review'")->fetchColumn();
    $review += (int)botQuery($pdo,"SELECT COUNT(*) FROM invoice WHERE Status='provisioning' AND time_sell<?",$now-1800)->fetchColumn();
    $events = (int)$pdo->query("SELECT COUNT(*) FROM bot_queue WHERE state='review'")->fetchColumn();
    if ($review || $events) botTechAlert('job_review',"⚠️ نیاز به بررسی: $review پرداخت و $events عملیات نیمه‌کاره",21600);
    botQuery($pdo,"DELETE FROM bot_queue WHERE state='done' AND due<? LIMIT 1000",$now-172800);
    botQuery($pdo,"DELETE FROM bot_state WHERE (k LIKE 'tap:%' OR k LIKE 'rate:%' OR k LIKE 'missing:%'
        OR k LIKE 'extra-quote:%' OR k LIKE 'extra-target:%') AND touched<? LIMIT 1000",$now-86400);
    if (!botState('wallet-check',3600)) {
        botPutState('wallet-check',1);
        $diff = $pdo->query("SELECT l.uid FROM bot_ledger l JOIN user u ON u.id=CAST(l.uid AS CHAR)
            WHERE l.id=(SELECT MAX(r.id) FROM bot_ledger r WHERE r.uid=l.uid) AND l.after_amount<>u.Balance LIMIT 10")->fetchAll(PDO::FETCH_COLUMN);
        if ($diff) botTechAlert('wallet-check','⚠️ مغایرت کیف پول: '.implode(', ',$diff),3600);
    }
}

function botPaymentReviewRows(PDO $db)
{
    return $db->query("SELECT j.payment_id,j.invoice_id,p.id_order,p.id_user FROM bot_jobs j
        JOIN Payment_report p ON p.id=j.payment_id WHERE j.state='review' ORDER BY j.touched LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
}

function botClosePaymentReview(PDO $db, $id, $admin)
{
    return botTransaction($db, static function () use ($db,$id,$admin) {
        if (!botQuery($db,"UPDATE bot_jobs SET state='reviewed',touched=? WHERE payment_id=? AND state='review'",time(),$id)->rowCount()) return false;
        botQuery($db,'INSERT INTO bot_audit(uid,action_name,created) VALUES (?,?,?)',$admin,'payment_reviewed:'.$id,time());
        return true;
    });
}

function botRestoreMissingBatch(PDO $db, $manager)
{
    $cursor = (string)botState('restore-missing-cursor');
    $rows = botQuery($db,"SELECT id_invoice,username,Service_location,Status FROM invoice
        WHERE Status='missing_in_panel' AND id_invoice>? ORDER BY id_invoice LIMIT 5",$cursor)->fetchAll(PDO::FETCH_ASSOC);
    $restored = 0;
    foreach ($rows as $row) {
        try {
            $user = $manager->DataUser($row['Service_location'],$row['username'],false);
            if (is_array($user) && applySmartCronInvoiceStatus($row,$user,true) !== null) ++$restored;
        } catch (Throwable $e) {
            error_log('Service recovery check failed: '.$e->getCode());
        }
    }
    botPutState('restore-missing-cursor',count($rows) === 5 ? $rows[4]['id_invoice'] : '');
    return [count($rows),$restored];
}

function botBroadcastInfo()
{
    $current = json_decode((string)botState('broadcast'),true);
    if (is_array($current)) return $current;
    $path = dirname(__DIR__).'/cron/info';
    return is_file($path) ? json_decode(file_get_contents($path),true) : null;
}

function botBroadcastBegin($info,$recipients)
{
    global $pdo;
    return botTransaction($pdo,static function () use ($pdo,$info,$recipients) {
        $info['batch'] = bin2hex(random_bytes(10));
        botQuery($pdo,"INSERT INTO bot_state(k,v,touched) VALUES ('broadcast',?,?)",json_encode($info,JSON_THROW_ON_ERROR),time());
        foreach ($recipients as $row) {
            $uid = is_array($row) ? ($row['id'] ?? 0) : (is_object($row) ? ($row->id ?? 0) : $row);
            if ($uid) botQueueAdd($pdo,'cast',$info['batch'].':'.$uid,(string)$uid);
        }
        return $info;
    });
}

function botBroadcastCancel($info)
{
    global $pdo;
    if (empty($info['batch'])) return;
    botTransaction($pdo,static function () use ($pdo,$info) {
        $current = json_decode((string)botQuery($pdo,"SELECT v FROM bot_state WHERE k='broadcast'".botForUpdate($pdo))->fetchColumn(),true);
        if (($current['batch'] ?? null) !== $info['batch']) return;
        botQuery($pdo,"DELETE FROM bot_queue WHERE kind='cast' AND ref LIKE ?",$info['batch'].':%');
        botQuery($pdo,"DELETE FROM bot_state WHERE k='broadcast'");
    });
}
