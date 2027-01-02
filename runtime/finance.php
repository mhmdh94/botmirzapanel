<?php
require_once __DIR__.'/schema.php';

function botWallet(PDO $db, $uid, $delta, $ref = null, $allowNegative = false)
{
    $delta = (int)$delta;
    return botTransaction($db, static function () use ($db,$uid,$delta,$ref,$allowNegative) {
        $before = botQuery($db, 'SELECT Balance FROM user WHERE id=?'.botForUpdate($db), $uid)->fetchColumn();
        if (!is_numeric($before)) throw new RuntimeException('Unknown wallet');
        $after = (int)$before + $delta;
        if (!$allowNegative && $delta < 0 && $after < 0) return false;
        if ($after > 2147483647 || $after < -2147483648) throw new OverflowException('Wallet capacity exceeded');
        if (!$delta) return $after;
        $ref = $ref ?? bin2hex(random_bytes(16));
        botQuery($db,'INSERT INTO bot_ledger(ref,uid,before_amount,delta,after_amount,created) VALUES (?,?,?,?,?,?)',
            $ref,$uid,$before,$delta,$after,time());
        botQuery($db,'UPDATE user SET Balance=? WHERE id=?',$after,$uid);
        return $after;
    });
}

function atomicAdjustBalance($user_id, $delta)
{
    global $pdo;
    return botWallet($pdo, $user_id, $delta);
}

function atomicAddBalance($user_id, $amount)
{
    if ((int)$amount <= 0) return 0;
    atomicAdjustBalance($user_id, $amount);
    return (int)$amount;
}

function atomicDeductBalance($user_id, $amount)
{
    if ((int)$amount < 0) return false;
    try {
        return atomicAdjustBalance($user_id, -(int)$amount);
    } catch (Throwable $error) {
        error_log('Wallet debit failed: '.$error->getCode());
        return false;
    }
}

function botRedeemGift(PDO $db, $uid, $code)
{
    return botTransaction($db, static function () use ($db,$uid,$code) {
        $row = botQuery($db,'SELECT code,price FROM Discount WHERE code=? LIMIT 1'.botForUpdate($db),$code)->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int)$row['price'] <= 0) return false;
        if (botQuery($db,'SELECT 1 FROM Giftcodeconsumed WHERE id_user=? AND code=?'.botForUpdate($db),$uid,$code)->fetchColumn()) return false;
        botQuery($db,'INSERT INTO Giftcodeconsumed(id_user,code) VALUES (?,?)',$uid,$code);
        $row['balance'] = botWallet($db,$uid,$row['price']);
        return $row;
    });
}

function botFindInvoice(PDO $db, $uid, $username, $invoiceId = '')
{
    if ($username === '') return false;
    $sql = "SELECT * FROM invoice WHERE id_user=? AND username=? AND Status='unpaid'";
    $args = [$uid,$username];
    if ($invoiceId !== '') {
        $sql .= ' AND id_invoice=?';
        $args[] = $invoiceId;
    }
    $rows = botQuery($db,$sql.' LIMIT 2'.botForUpdate($db),...$args)->fetchAll(PDO::FETCH_ASSOC);
    return count($rows) === 1 ? $rows[0] : false;
}

function botFindReceipt(PDO $db, $order, $lock = false)
{
    $rows = botQuery($db, 'SELECT * FROM Payment_report WHERE id_order=? LIMIT 2'
        . ($lock ? botForUpdate($db) : ''), $order)->fetchAll(PDO::FETCH_ASSOC);
    return count($rows) === 1 ? $rows[0] : null;
}

function botRejectReceipt(PDO $db, $order)
{
    return botTransaction($db, static function () use ($db,$order) {
        $receipt = botFindReceipt($db,$order,true);
        if (!$receipt || $receipt['payment_Status'] !== 'waiting') return null;
        $changed = botQuery($db,"UPDATE Payment_report SET payment_Status='reject' WHERE id=? AND payment_Status='waiting'",
            $receipt['id'])->rowCount();
        return $changed ? $receipt : null;
    });
}

function botApprove(PDO $db, $order, $auto = false)
{
    return botTransaction($db, static function () use ($db,$order,$auto) {
        $p = botFindReceipt($db,$order,true);
        if (!$p || $p['payment_Status'] !== 'waiting') return false;
        if ($auto) {
            $flags = botQuery($db,"SELECT * FROM user WHERE id=?".botForUpdate($db),$p['id_user'])->fetch(PDO::FETCH_ASSOC);
            if (!$flags || !empty($flags['cart_auto_off'])) return false;
        }
        $amount = getPaymentCreditAmount($p);
        if ($amount <= 0) throw new DomainException('Invalid receipt');
        $sql = "UPDATE Payment_report SET payment_Status='paid'".($auto ? ",dec_not_confirmed='Confirmed by robot'" : '')." WHERE id=? AND payment_Status='waiting'";
        if (!botQuery($db,$sql,$p['id'])->rowCount()) return false;
        botWallet($db,$p['id_user'],$amount,'receipt:'.$p['id']);
        botQuery($db,"INSERT INTO bot_jobs(payment_id,state,touched) VALUES (?,'ready',?)",$p['id'],time());
        return true;
    });
}

function botReserveDiscount(PDO $db, $code)
{
    if ($code === '') return true;
    $rows = botQuery($db,'SELECT * FROM DiscountSell WHERE codeDiscount=? LIMIT 2'.botForUpdate($db),$code)->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) !== 1) return false;
    $item = $rows[0];
    if ((int)$item['usedDiscount'] >= (int)$item['limitDiscount'] ||
        (!empty($item['expire_at']) && (int)$item['expire_at'] <= time())) return false;
    return botQuery($db,'UPDATE DiscountSell SET usedDiscount=? WHERE id=?',(int)$item['usedDiscount']+1,$item['id'])->rowCount() === 1;
}

function botReleaseDiscount(PDO $db, $code)
{
    if ($code !== '') botQuery($db,'UPDATE DiscountSell SET usedDiscount=usedDiscount-1 WHERE codeDiscount=? AND usedDiscount>0',$code);
}

function botStartJob(PDO $db, $p)
{
    return botTransaction($db, static function () use ($db,$p) {
        if (!botQuery($db,"UPDATE bot_jobs SET state='processing',touched=? WHERE payment_id=? AND state='ready'",time(),$p['id'])->rowCount()) return false;
        $parts = explode('|', $p['invoice'] ?? '');
        $job = ['invoice'=>null, 'discount'=>''];
        if ($parts[0] !== 'getconfigafterpay') return $job;
        $invoice = botFindInvoice($db,$p['id_user'],$parts[1] ?? '',$parts[2] ?? '');
        $code = rawurldecode($parts[3] ?? '');
        if (!$invoice || !is_numeric($invoice['price_product']) || (int)$invoice['price_product'] < 0) return $job;
        if (!botReserveDiscount($db, $code)) return $job;
        $balance = botWallet($db,$p['id_user'],-(int)$invoice['price_product'],'purchase:'.$p['id']);
        if ($balance === false) {
            botReleaseDiscount($db,$code);
            return $job;
        }
        botQuery($db,"UPDATE invoice SET Status='provisioning' WHERE id_invoice=?",$invoice['id_invoice']);
        botQuery($db,'UPDATE bot_jobs SET invoice_id=?,discount_code=? WHERE payment_id=?',$invoice['id_invoice'],$code,$p['id']);
        return ['invoice'=>$invoice,'discount'=>$code,'balance'=>$balance];
    });
}

function botFailPurchase(PDO $db, $p, $job)
{
    return botTransaction($db, static function () use ($db,$p,$job) {
        $invoice = $job['invoice'];
        if (!botQuery($db,"UPDATE invoice SET Status='failed' WHERE id_invoice=? AND Status='provisioning'",$invoice['id_invoice'])->rowCount()) return 0;
        $price = (int)$invoice['price_product'];
        botWallet($db,$p['id_user'],$price,'refund:'.$p['id']);
        botReleaseDiscount($db,$job['discount']);
        if (is_numeric($p['id'])) botQuery($db,"UPDATE bot_jobs SET state='refunded',touched=? WHERE payment_id=?",time(),$p['id']);
        return $price;
    });
}

function DirectPayment($order_id)
{
    global $pdo;
    $p = botFindReceipt($pdo,$order_id);
    if (!$p || $p['payment_Status']!=='paid') return false;
    if (!$p || !($job = botStartJob($pdo,$p))) return false;
    try {
        botFulfilPayment($order_id,$job);
        botQuery($pdo,"UPDATE bot_jobs SET state='done',touched=? WHERE payment_id=? AND state='processing'",time(),$p['id']);
        return true;
    } catch (Throwable $e) {
        botQuery($pdo,"UPDATE bot_jobs SET state='review',touched=? WHERE payment_id=? AND state='processing'",time(),$p['id']);
        throw $e;
    }
}

function botInvoiceExists($column, $value)
{
    global $pdo;
    if (!in_array($column,['username','id_invoice'],true)) throw new InvalidArgumentException();
    return (bool)botQuery($pdo,"SELECT 1 FROM invoice WHERE $column=? LIMIT 1",$value)->fetchColumn();
}

function botCreateExtraQuote(PDO $db, $uid, $invoice, int $volume, int $unitPrice)
{
    if ($volume < 1 || $unitPrice < 1 || $volume > intdiv(2147483647,$unitPrice)) {
        return null;
    }
    $token = bin2hex(random_bytes(12));
    botQuery($db,'INSERT INTO bot_state(k,v,touched) VALUES (?,?,?)',
        'extra-quote:'.$uid.':'.$token,
        json_encode([$invoice,$volume,$unitPrice*$volume],JSON_THROW_ON_ERROR),time());
    return $token;
}

function botConsumeExtraQuote(PDO $db, $uid, $token)
{
    return botTransaction($db,static function () use ($db,$uid,$token) {
        $key = 'extra-quote:'.$uid.':'.$token;
        $quote = botQuery($db,'SELECT v FROM bot_state WHERE k=? AND touched>=?'.botForUpdate($db),
            $key,time()-900)->fetchColumn();
        if ($quote === false || !botQuery($db,'DELETE FROM bot_state WHERE k=?',$key)->rowCount()) return null;
        return json_decode($quote,true,512,JSON_THROW_ON_ERROR);
    });
}

function getPaymentCreditAmount($Payment_report)
{
    $invoice = strval($Payment_report['invoice'] ?? '');
    $parts = explode('|', $invoice);
    if (($parts[0] ?? '') === 'balpkg' && isset($parts[1]) && intval($parts[1]) > 0) {
        return intval($parts[1]);
    }
    return intval($Payment_report['price'] ?? 0);
}
