<?php
require_once 'vendor/autoload.php';
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;

function ActiveVoucher($ev_number, $ev_code)
{
    // PerfectMoney حذف شده — غیرفعال
    return false;
}
function update($table, $field, $newValue, $whereField = null, $whereValue = null)
{
    global $pdo, $user;
    $tables = [
        "user",
        "help",
        "setting",
        "admin",
        "channels",
        "marzban_panel",
        "product",
        "invoice",
        "Payment_report",
        "Discount",
        "Giftcodeconsumed",
        "textbot",
        "PaySetting",
        "DiscountSell",
        "affiliates",
        "cancel_service",
        "category"
    ];
    if(!in_array($table, $tables))return;
    if ($whereField !== null) {
        $sql = "UPDATE $table SET $field = ? WHERE $whereField = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$newValue, $whereValue]);
    } else {
        $sql = "UPDATE $table SET $field = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$newValue]);
    }
}
function step($step, $from_id)
{
    global $pdo;
    $stmt = $pdo->prepare('UPDATE user SET step = ? WHERE id = ?');
    $stmt->execute([$step, $from_id]);


}
function select($table, $field, $whereField = null, $whereValue = null, $type = "select")
{
    global $pdo;

    $query = "SELECT $field FROM $table";

    if ($whereField !== null) {
        $query .= " WHERE $whereField = :whereValue";
    }

    try {
        $stmt = $pdo->prepare($query);

        if ($whereField !== null) {
            $stmt->bindParam(':whereValue', $whereValue, PDO::PARAM_STR);
        }

        $stmt->execute();

        if ($type == "count") {
            return $stmt->rowCount();
        } elseif ($type == "FETCH_COLUMN") {
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($type == "fetchAll") {
            return $stmt->fetchAll();
        } else {
            return $stmt->fetch(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        // نسخه 2.4.6: به‌جای توقف کل ربات → ثبت خطا + هشدار + ادامه
        if (function_exists('botErrorLog')) {
            botErrorLog('DB select failed', ['table' => strval($table), 'field' => strval($field), 'where' => strval($whereField), 'err' => $e->getMessage()], 'ERROR', 'db');
        } else {
            error_log('select failed: ' . $e->getMessage());
        }
        if (function_exists('botTechAlert')) {
            botTechAlert('db:' . $table . ':' . $whereField, "🚨 <b>خطای دیتابیس</b>\n\nجدول: <code>" . htmlspecialchars(strval($table), ENT_QUOTES, 'UTF-8') . "</code>\n<code>" . htmlspecialchars(mb_substr($e->getMessage(), 0, 300), ENT_QUOTES, 'UTF-8') . "</code>");
        }
        if ($type == "count") {
            return 0;
        }
        if ($type == "FETCH_COLUMN" || $type == "fetchAll") {
            return [];
        }
        return false;
    }
}

function generateUUID()
{
    $data = openssl_random_pseudo_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);

    $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));

    return $uuid;
}
function tronratee()
{
    $tronrate = [];
    $requeststron = json_decode(file_get_contents('https://api.diadata.org/v1/assetQuotation/Tron/0x0000000000000000000000000000000000000000'), true);
    $requestsusd = json_decode(file_get_contents('https://api.wallex.ir/v1/markets'), true);
    $tronrate['result']['USD'] = intval($requestsusd['result']['symbols']['USDTTMN']['stats']['lastPrice']);
    $tronrate['result']['TRX'] = intval($requeststron['Price'] * $tronrate['result']['USD']);
    return $tronrate;
}

/**
 * نرخ‌های تومانی از نوبیتکس (قیمت هر واحد ارز به تومان)
 * کلیدها: usdt, trx, ton  — در صورت خطا null
 */

/**
 * نرخ تومانی هر واحد ارز از والکس
 * @return array{usdt:?float,trx:?float,ton:?float}
 */

/**
 * تنظیمات ارزهای قابل واریز (ارزی ریالی)
 * enabled_key / wallet_key در PaySetting
 */
function getCurrencyCoinsMeta()
{
    return [
        'trx' => [
            'title' => '🔶 TRON (TRX)',
            'unit' => 'TRX',
            'wallet_key' => 'wallet_tron',
            'enabled_key' => 'currency_show_trx',
            'rate_symbols' => ['TRXTMN', 'TRXIRT', 'TRX-TMN'],
        ],
        'gram' => [
            'title' => '💎 GRAM (گرام)',
            'unit' => 'GRAM',
            'wallet_key' => 'wallet_gram',
            'enabled_key' => 'currency_show_gram',
            // گرام جایگزین TON در والکس — نمادهای احتمالی
            'rate_symbols' => ['GRAMTMN', 'GRAMIRT', 'TONTMN', 'TONIRT', 'TON-TMN'],
            'legacy_wallet_key' => 'wallet_ton',
        ],
        'usdt' => [
            'title' => '🟢 USDT (BEP20)',
            'unit' => 'USDT',
            'wallet_key' => 'wallet_usdt_bep20',
            'enabled_key' => 'currency_show_usdt',
            'rate_symbols' => ['USDTTMN', 'USDTIRT', 'USDT-TMN'],
        ],
        'bnb' => [
            'title' => '🟡 BNB (BEP20)',
            'unit' => 'BNB',
            'wallet_key' => 'wallet_bnb',
            'enabled_key' => 'currency_show_bnb',
            'rate_symbols' => ['BNBTMN', 'BNBIRT', 'BNB-TMN'],
        ],
    ];
}

function ensureCurrencyPaySettings()
{
    foreach (getCurrencyCoinsMeta() as $coin => $meta) {
        ensurePaySetting($meta['wallet_key'], '');
        ensurePaySetting($meta['enabled_key'], '1'); // پیش‌فرض روشن
        if (!empty($meta['legacy_wallet_key'])) {
            ensurePaySetting($meta['legacy_wallet_key'], '');
        }
    }
    ensurePaySetting('currency_discount_status', '0');
    ensurePaySetting('currency_discount_percent', '10');
}

function isCurrencyDiscountEnabled()
{
    ensureCurrencyPaySettings();
    $v = getPaySettingValue('currency_discount_status', '0');
    $p = floatval(getPaySettingValue('currency_discount_percent', '0'));
    return ($v === '1' || $v === 'on') && $p > 0;
}

function getCurrencyDiscountPercent()
{
    ensureCurrencyPaySettings();
    $p = floatval(getPaySettingValue('currency_discount_percent', '0'));
    if ($p < 0) {
        $p = 0;
    }
    if ($p > 90) {
        $p = 90;
    }
    return $p;
}

/** مبلغ قابل پرداخت کریپتو پس از تخفیف (تومان) */
function getCurrencyPayableAmount($amount_toman)
{
    $amount = floatval($amount_toman);
    if (isCurrencyDiscountEnabled()) {
        $p = getCurrencyDiscountPercent();
        $amount = $amount * (100.0 - $p) / 100.0;
    }
    return max(1, intval(round($amount)));
}

/** متن دکمه روش پرداخت کریپتو */
function getCurrencyPaymentButtonText()
{
    global $textbotlang;
    $base = $textbotlang['users']['moeny']['currency_rial_gateway'] ?? '💎 کریپتو';
    if (isCurrencyDiscountEnabled()) {
        $p = getCurrencyDiscountPercent();
        $pshow = rtrim(rtrim(number_format($p, 1, '.', ''), '0'), '.');
        return $base . " | 🎁 {$pshow}٪ تخفیف";
    }
    return $base;
}


function getCurrencyWalletAddress($coin)
{
    $meta = getCurrencyCoinsMeta()[$coin] ?? null;
    if (!$meta) {
        return '';
    }
    $addr = trim((string) getPaySettingValue($meta['wallet_key'], ''));
    if ($addr === '' && !empty($meta['legacy_wallet_key'])) {
        $addr = trim((string) getPaySettingValue($meta['legacy_wallet_key'], ''));
    }
    return $addr;
}

function isCurrencyCoinEnabled($coin)
{
    $meta = getCurrencyCoinsMeta()[$coin] ?? null;
    if (!$meta) {
        return false;
    }
    ensurePaySetting($meta['enabled_key'], '1');
    $v = getPaySettingValue($meta['enabled_key'], '1');
    return ($v === '1' || $v === 'on' || $v === 'true');
}

/**
 * نرخ تومانی از والکس
 * @return array<string,?float>
 */
function getCryptoRatesToman()
{
    $meta = getCurrencyCoinsMeta();
    $out = [];
    foreach ($meta as $coin => $_) {
        $out[$coin] = null;
    }
    $raw = null;
    if (function_exists('curl_init')) {
        $ch = curl_init('https://api.wallex.ir/v1/markets');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: MirzaBot'],
        ]);
        $raw = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);
        if ($code < 200 || $code >= 300) {
            $raw = null;
        }
    }
    if (!$raw) {
        $raw = @file_get_contents('https://api.wallex.ir/v1/markets', false, stream_context_create([
            'http' => ['timeout' => 10, 'header' => "Accept: application/json\r\nUser-Agent: MirzaBot\r\n"],
        ]));
    }
    if (!$raw) {
        return $out;
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return $out;
    }
    $symbols = $data['result']['symbols'] ?? $data['symbols'] ?? null;
    if (!is_array($symbols)) {
        return $out;
    }
    foreach ($meta as $coin => $info) {
        foreach ($info['rate_symbols'] as $sym) {
            if (!isset($symbols[$sym]) || !is_array($symbols[$sym])) {
                continue;
            }
            $st = $symbols[$sym]['stats'] ?? $symbols[$sym];
            foreach (['lastPrice', 'bidPrice', 'askPrice'] as $fk) {
                if (isset($st[$fk]) && is_numeric($st[$fk]) && floatval($st[$fk]) > 0) {
                    $out[$coin] = floatval($st[$fk]);
                    break 2;
                }
            }
        }
    }
    return $out;
}


function buildCurrencyAdminKeyboard()
{
    global $textbotlang;
    ensureCurrencyPaySettings();
    $rows = [];
    foreach (getCurrencyCoinsMeta() as $coin => $meta) {
        $enabled = isCurrencyCoinEnabled($coin);
        $status = $enabled ? '✅ نمایش' : '❌ مخفی';
        $addr = getCurrencyWalletAddress($coin);
        $addr_short = $addr !== '' ? (mb_substr($addr, 0, 10) . '…') : 'بدون آدرس';
        $rows[] = [
            ['text' => $meta['title'] . ' | ' . $addr_short, 'callback_data' => 'cur_setaddr_' . $coin],
            ['text' => $status, 'callback_data' => 'cur_toggle_' . $coin],
        ];
    }
    $disc_on = isCurrencyDiscountEnabled();
    $p = getCurrencyDiscountPercent();
    $pshow = rtrim(rtrim(number_format($p, 1, '.', ''), '0'), '.');
    $rows[] = [
        ['text' => '🎁 تخفیف کریپتو: ' . ($disc_on ? "✅ {$pshow}٪" : '❌ خاموش'), 'callback_data' => 'cur_discount_toggle'],
    ];
    $rows[] = [
        ['text' => '✏️ تنظیم درصد تخفیف', 'callback_data' => 'cur_discount_set'],
    ];
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

function getNobitexRates()
{
    return getCryptoRatesToman();
}

function formatCryptoAmount($tomanAmount, $rateToman)
{
    if ($rateToman === null || $rateToman <= 0) {
        return '—';
    }
    $amt = floatval($tomanAmount) / floatval($rateToman);
    if ($amt >= 100) {
        return rtrim(rtrim(number_format($amt, 2, '.', ''), '0'), '.');
    }
    if ($amt >= 1) {
        return rtrim(rtrim(number_format($amt, 4, '.', ''), '0'), '.');
    }
    return rtrim(rtrim(number_format($amt, 6, '.', ''), '0'), '.');
}

/**
 * ساخت متن پرداخت ارزی برای کاربر
 */
function buildCurrencyPaymentText($amount_toman)
{
    global $textbotlang;
    ensureCurrencyPaySettings();
    $original = intval($amount_toman);
    $payable = getCurrencyPayableAmount($original);
    $rates = getCryptoRatesToman();
    $lines = [];
    $any = false;
    $has_rate = false;
    foreach (getCurrencyCoinsMeta() as $coin => $meta) {
        if (!isCurrencyCoinEnabled($coin)) {
            continue;
        }
        $addr = getCurrencyWalletAddress($coin);
        if ($addr === '') {
            continue;
        }
        $any = true;
        $rate = $rates[$coin] ?? null;
        if ($rate !== null) {
            $has_rate = true;
        }
        $amt = formatCryptoAmount($payable, $rate);
        $lines[] = $meta['title']
            . "\nمبلغ واریزی: <code>{$amt}</code> {$meta['unit']}"
            . "\nآدرس:\n<code>{$addr}</code>";
    }
    if (!$any) {
        return ['ok' => false, 'error' => 'empty'];
    }
    if (!$has_rate) {
        return ['ok' => false, 'error' => 'rate'];
    }
    if (isCurrencyDiscountEnabled()) {
        $p = getCurrencyDiscountPercent();
        $pshow = rtrim(rtrim(number_format($p, 1, '.', ''), '0'), '.');
        $header = sprintf(
            $textbotlang['users']['moeny']['currency_text_header_discount'] ?? "🎁 با پرداخت کریپتو <b>%s٪</b> تخفیف دارید!\nاعتبار درخواستی: <b>%s</b> تومان\nمبلغ قابل پرداخت: <b>%s</b> تومان\n\nیکی از ارزهای زیر را واریز کنید:\n",
            $pshow,
            number_format($original, 0),
            number_format($payable, 0)
        );
    } else {
        $header = sprintf(
            $textbotlang['users']['moeny']['currency_text_header'] ?? "برای افزایش موجودی معادل <b>%s</b> تومان، یکی از ارزهای زیر را واریز کنید:\n",
            number_format($original, 0)
        );
    }
    $footer = $textbotlang['users']['moeny']['currency_text_footer'] ?? "\n\n⚠️ مبلغ را دقیقاً مطابق عدد بالا واریز کنید.\n🌅 بعد از واریز، <b>عکس رسید</b> را همینجا ارسال کنید.";
    return ['ok' => true, 'text' => $header . "\n" . implode("\n\n", $lines) . $footer];
}

function formatBytes($bytes, $precision = 2): string
{
    global $textbotlang;
    $base = log($bytes, 1024);
    $power = $bytes > 0 ? floor($base) : 0;
    $suffixes = [$textbotlang['users']['format']['byte'], $textbotlang['users']['format']['kilobyte'], $textbotlang['users']['format']['MBbyte'], $textbotlang['users']['format']['GBbyte'], $textbotlang['users']['format']['TBbyte']];
    return round(pow(1024, $base - $power), $precision) . ' ' . $suffixes[$power];
}
#---------------------[ ]--------------------------#
function generateUsername($from_id, $Metode, $username, $randomString, $text)
{
    global $connect, $textbotlang;
    $setting = select("setting", "*");
    global $connect;
    if ($Metode == $textbotlang['users']['customidAndRandom']) {
        return $from_id . "_" . $randomString;
    } elseif ($Metode == $textbotlang['users']['customusernameandorder']) {
        return $username . "_" . $randomString;
    } elseif ($Metode == $textbotlang['users']['customusernameorder']) {
        global $pdo;
        $st_cnt = $pdo->prepare("SELECT COUNT(id_user) FROM invoice WHERE id_user = ?");
        $st_cnt->execute([strval($from_id)]);
        $countInvoice = intval($st_cnt->fetchColumn()) + 1;
        return $username . "_" . $countInvoice;
    } elseif ($Metode == $textbotlang['users']['customusername'])
        return $text;
    elseif ($Metode == $textbotlang['users']['customtextandrandom'])
        return $setting['namecustome'] . "_" . $randomString;
}

/**
 * ساخت نام کاربری رندوم که در پنل و جدول invoice موجود نباشد
 */
function generateAvailableUsername($panel_name)
{
    global $ManagePanel, $usernameinvoice;
    // فرمت: ۵ حرف کوچک + ۲ رقم (مثلاً kxmqp47) — کوتاه و خوانا
    $make = function () {
        $letters = '';
        for ($j = 0; $j < 5; $j++) {
            $letters .= chr(random_int(97, 122)); // a-z
        }
        return $letters . strval(random_int(10, 99));
    };
    for ($i = 0; $i < 20; $i++) {
        $candidate = $make();
        if (is_array($usernameinvoice) && in_array($candidate, $usernameinvoice)) {
            continue;
        }
        $row = select("invoice", "username", "username", $candidate, "select");
        if ($row) {
            continue;
        }
        if ($panel_name && isset($ManagePanel) && is_object($ManagePanel)) {
            $DataUserOut = $ManagePanel->DataUser($panel_name, $candidate);
            if (isset($DataUserOut['username']) && $DataUserOut['username'] && ($DataUserOut['msg'] ?? '') !== 'User not found') {
                if (($DataUserOut['status'] ?? '') === 'Unsuccessful' && ($DataUserOut['msg'] ?? '') === 'User not found') {
                    return $candidate;
                }
                if (($DataUserOut['status'] ?? '') !== 'Unsuccessful') {
                    continue;
                }
                if (($DataUserOut['msg'] ?? '') === 'User not found') {
                    return $candidate;
                }
                continue;
            }
        }
        return $candidate;
    }
    // آخرین تلاش
    return $make() . strval(random_int(0, 9));
}


/**
 * تلاش مجدد فقط برای دو حالت:
 * 1) Panel Not Found → تا ۳ بار با همان یوزرنیم
 * 2) یوزرنیم تکراری → دو رقم رندوم به انتها + ساخت دوباره (تا ۳ بار)
 * سایر ارورها: بدون تلاش اضافه (مسیر برگشت پول و ... مثل قبل می‌ماند)
 */

/**
 * نرمال‌سازی پیام خطای پنل برای نمایش به ادمین/کاربر
 */
function formatPanelErrorMsg($msg)
{
    if (is_array($msg) || is_object($msg)) {
        $msg = json_encode($msg, JSON_UNESCAPED_UNICODE);
    }
    if ($msg === null || $msg === '' || $msg === false) {
        return 'پاسخ نامعتبر از پنل (بدون متن خطا)';
    }
    $msg = trim((string) $msg);
    if ($msg === '' || strtolower($msg) === 'null' || $msg === '[]' || $msg === '{}') {
        return 'پاسخ نامعتبر از پنل (بدون متن خطا)';
    }
    // جلوگیری از پیام خیلی بلند
    if (mb_strlen($msg, 'UTF-8') > 500) {
        $msg = mb_substr($msg, 0, 500, 'UTF-8') . '…';
    }
    return $msg;
}

/**
 * برگشت مبلغ به کیف پول فقط اگر واقعاً از موجودی کم شده باشد
 * (با مقایسه موجودی قبل/بعد یا مبلغ مشخص)
 * @return int مبلغ برگشتی (0 اگر برنگشت)
 */

/**
 * قفل فایل کوتاه‌مدت برای عملیات پولی (خرید/تمدید/حجم) — بدون تداخل با فیلدهای user
 * @return array{0:resource,1:string}|null
 */
function paymentAcquireLock($user_id, $kind = 'pay')
{
    $kind = preg_replace('/[^a-z0-9_]/', '', strtolower(strval($kind)));
    if ($kind === '') {
        $kind = 'pay';
    }
    $path = sys_get_temp_dir() . '/mirza_' . $kind . '_' . intval($user_id) . '.lock';
    $fp = @fopen($path, 'c+');
    if (!$fp) {
        return null;
    }
    if (!@flock($fp, LOCK_EX | LOCK_NB)) {
        $stale = false;
        if (is_file($path) && (time() - intval(@filemtime($path))) > 90) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
            @unlink($path);
            $stale = true;
            $fp = @fopen($path, 'c+');
            if ($fp && @flock($fp, LOCK_EX | LOCK_NB)) {
                // ok after stale reclaim
            } else {
                if ($fp) {
                    @fclose($fp);
                }
                return null;
            }
        } else {
            @fclose($fp);
            return null;
        }
    }
    @ftruncate($fp, 0);
    @fwrite($fp, strval(time()));
    @fflush($fp);
    return [$fp, $path];
}

function paymentReleaseLock($lock)
{
    if (!is_array($lock) || count($lock) < 2) {
        return;
    }
    $fp = $lock[0];
    $path = $lock[1];
    if (is_resource($fp)) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
    if (!empty($path) && is_file($path)) {
        @unlink($path);
    }
}

/**
 * کسر اتمیک موجودی. در موفقیت موجودی جدید، در شکست false
 */
function atomicDeductBalance($user_id, $amount)
{
    global $pdo;
    $amount = intval($amount);
    if ($amount <= 0) {
        $row = select("user", "Balance", "id", $user_id, "select");
        return is_array($row) ? intval($row['Balance'] ?? 0) : 0;
    }
    try {
        $st = $pdo->prepare("UPDATE user SET Balance = Balance - :p WHERE id = :id AND CAST(Balance AS SIGNED) >= :p2");
        $st->execute([':p' => $amount, ':id' => $user_id, ':p2' => $amount]);
        if ($st->rowCount() < 1) {
            return false;
        }
    } catch (Throwable $e) {
        if (function_exists('botErrorLog')) {
            botErrorLog('atomicDeductBalance failed', ['uid' => strval($user_id), 'amount' => $amount, 'err' => $e->getMessage()], 'ERROR', 'wallet');
        }
        return false;
    }
    $row = select("user", "Balance", "id", $user_id, "select");
    return is_array($row) ? intval($row['Balance'] ?? 0) : 0;
}

/**
 * افزایش اتمیک موجودی (برگشت وجه)
 */
function atomicAddBalance($user_id, $amount)
{
    global $pdo;
    $amount = intval($amount);
    if ($amount <= 0) {
        return 0;
    }
    try {
        $st = $pdo->prepare("UPDATE user SET Balance = Balance + :p WHERE id = :id");
        $st->execute([':p' => $amount, ':id' => $user_id]);
    } catch (Throwable $e) {
        if (function_exists('botErrorLog')) {
            botErrorLog('atomicAddBalance fallback', ['uid' => strval($user_id), 'amount' => $amount, 'err' => $e->getMessage()], 'ERROR', 'wallet');
        }
        $row = select("user", "Balance", "id", $user_id, "select");
        $cur = is_array($row) ? intval($row['Balance'] ?? 0) : 0;
        update("user", "Balance", $cur + $amount, "id", $user_id);
    }
    return $amount;
}

/**
 * تغییر اتمیک موجودی (+ یا -) در یک دستور SQL — بدون «خواندن، محاسبه، نوشتن».
 * دو درخواست همزمان هر دو اعمال می‌شوند و هیچ‌کدام گم نمی‌شود. موجودی جدید را برمی‌گرداند.
 */
function atomicAdjustBalance($user_id, $delta)
{
    global $pdo;
    $delta = intval($delta);
    if ($delta !== 0) {
        $st = $pdo->prepare("UPDATE user SET Balance = CAST(Balance AS SIGNED) + :d WHERE id = :id");
        $st->execute([':d' => $delta, ':id' => $user_id]);
    }
    $row = select("user", "Balance", "id", $user_id, "select");
    return is_array($row) ? intval($row['Balance'] ?? 0) : 0;
}

/** کسر اتمیک با کف صفر (موجودی منفی نمی‌شود). موجودی جدید را برمی‌گرداند. */
function atomicDeductBalanceFloorZero($user_id, $amount)
{
    global $pdo;
    $amount = intval($amount);
    if ($amount > 0) {
        $st = $pdo->prepare("UPDATE user SET Balance = GREATEST(CAST(Balance AS SIGNED) - :p, 0) WHERE id = :id");
        $st->execute([':p' => $amount, ':id' => $user_id]);
    }
    $row = select("user", "Balance", "id", $user_id, "select");
    return is_array($row) ? intval($row['Balance'] ?? 0) : 0;
}

/** خط «موجودی فعلی» برای انتهای پیام‌های کیف پول (به متن‌های قابل ویرایش دست نمی‌زند) */
function botBalanceLine($balance)
{
    return "\n👛 موجودی فعلی: <b>" . number_format(intval($balance)) . "</b> تومان";
}

/** همان خط، با خواندن موجودی تازه از دیتابیس */
function botUserBalanceLine($user_id)
{
    $row = select("user", "Balance", "id", $user_id, "select");
    return botBalanceLine(is_array($row) ? ($row['Balance'] ?? 0) : 0);
}

/** نوار پیشرفت مصرف حجم؛ برای سرویس نامحدود رشته خالی */
function botUsageBar($used, $limit)
{
    $limit = floatval($limit);
    if ($limit <= 0) {
        return '';
    }
    $pct = max(0, min(100, (floatval($used) / $limit) * 100));
    $filled = intval(round($pct / 10));
    // نسخه 2.5.4: رنگ بر اساس مصرف + حجم باقی‌مانده
    $dot = $pct >= 90 ? '🔴' : ($pct >= 70 ? '🟡' : '🟢');
    $rem = max(0, $limit - floatval($used));
    $rem_t = function_exists('formatBytes') ? formatBytes($rem) : (round($rem / 1073741824, 2) . ' GB');
    return "\n\n{$dot} " . str_repeat('▓', $filled) . str_repeat('░', 10 - $filled) . ' <b>' . number_format($pct, 0) . "٪</b> مصرف شده\n📦 باقی‌مانده: <b>" . $rem_t . '</b>';
}

/**
 * ارسال عکس با دکمه «کپی لینک» (copy_text). اگر تلگرام دکمه را نپذیرفت، همان عکس بدون دکمه ارسال می‌شود.
 */
function botSendPhotoWithCopy(array $params, $copyText)
{
    $copyText = strval($copyText);
    if ($copyText !== '' && strlen($copyText) <= 256) {
        $withKb = $params;
        $withKb['reply_markup'] = json_encode(['inline_keyboard' => [
            [['text' => '📋 کپی لینک اشتراک', 'copy_text' => ['text' => $copyText]]],
            [['text' => '📖 راهنمای اتصال', 'callback_data' => 'guide_menu']],
        ]], JSON_UNESCAPED_UNICODE);
        $res = telegram('sendphoto', $withKb);
        if (is_array($res) && !empty($res['ok'])) {
            return $res;
        }
    }
    // نسخه 2.5.2: حتی بدون دکمه کپی، راهنمای اتصال زیر QR
    if (!isset($params['reply_markup'])) {
        $params['reply_markup'] = json_encode(['inline_keyboard' => [[['text' => '📖 راهنمای اتصال', 'callback_data' => 'guide_menu']]]], JSON_UNESCAPED_UNICODE);
    }
    return telegram('sendphoto', $params);
}

/** متن دکمه‌های منو از جدول textbot (برای ساخت منو خارج از keyboard.php، مثلاً در کرون) */
/**
 * نسخه 2.2.2: متن جدید دکمه‌های منو + متن‌های قدیمی (پیش‌فرض) برای مهاجرت.
 * فقط اگر متن دیتابیس دقیقاً یکی از پیش‌فرض‌های قدیمی باشد عوض می‌شود؛ متن سفارشی ادمین دست نمی‌خورد.
 */
function botMenuLabelMigrations()
{
    return [
        'text_account' => ['👤 مشخصات کاربری', ['🏧 مشخصات کاربری', '👨🏻‍💻 مشخصات کاربری', '👨🏻💻 مشخصات کاربری']],
        'text_support' => ['☎️ پشتیبانی', ['☎️ ارسال پیام به پشتیبانی', '☎ ارسال پیام به پشتیبانی', '📨 ارسال پیام به پشتیبانی']],
        'text_Purchased_services' => ['🛍 سرویس‌های من', ['🛍 سرویس های من', '🛍️ سرویس های من']],
        'text_sell' => ['🛒 خرید اشتراک', ['🔐 خرید اشتراک']],
    ];
}

/** اگر متن دیتابیس پیش‌فرض قدیمی است، در دیتابیس به‌روز کن و متن جدید را برگردان */
function botMigrateMenuLabel($id_text, $text)
{
    $map = botMenuLabelMigrations();
    if (!isset($map[$id_text])) {
        return $text;
    }
    list($new, $legacy) = $map[$id_text];
    if (in_array(strval($text), $legacy, true)) {
        try {
            update("textbot", "text", $new, "id_text", $id_text);
            return $new;
        } catch (Throwable $e) {
            return $text;
        }
    }
    return $text;
}

/**
 * کاربرانی که هنوز کیبورد قدیمی را دارند: متن دکمه قدیمی را به متن فعلی نگاشت کن
 * تا خرید/پشتیبانی/... بعد از تغییر نام دکمه از کار نیفتد.
 */
function botAliasLegacyMenuText($text, $datatextbot)
{
    if (!is_string($text) || $text === '') {
        return $text;
    }
    foreach (botMenuLabelMigrations() as $key => $pair) {
        $current = strval($datatextbot[$key] ?? '');
        if ($current === '') {
            continue;
        }
        foreach ($pair[1] as $old) {
            if ($old === $current) {
                continue;
            }
            if ($text === $old) {
                return $current;
            }
            // دکمه حساب همراه موجودی: «متن قدیمی | 530,000 ت»
            if ($key === 'text_account' && strpos($text, $old . ' |') === 0) {
                return $current . substr($text, strlen($old));
            }
        }
    }
    return $text;
}

function botLoadMenuTexts()
{
    $d = [
        'text_sell' => '', 'text_usertest' => '', 'text_Purchased_services' => '', 'text_Add_Balance' => '',
        'text_account' => '', 'text_Tariff_list' => '', 'text_support' => '',
    ];
    try {
        $rows = select("textbot", "*", null, null, "fetchAll");
        if (is_array($rows)) {
            foreach ($rows as $r) {
                if (isset($r['id_text']) && array_key_exists($r['id_text'], $d)) {
                    $d[$r['id_text']] = botMigrateMenuLabel($r['id_text'], $r['text']);
                }
            }
        }
    } catch (Throwable $e) {}
    return $d;
}

/**
 * منوی اصلی کاربر (همان منطق قبلی keyboard.php، بدون تغییر چیدمان).
 * پارامترهای اختیاری برای جلوگیری از کوئری تکراری در keyboard.php.
 */
function buildUserMainKeyboard($from_id, $datatextbot = null, $setting = null, $admin_ids = null)
{
    global $textbotlang;
    if ($setting === null) {
        $setting = select("setting", "*");
    }
    if ($admin_ids === null) {
        $admin_ids = select("admin", "id_admin", null, null, "FETCH_COLUMN");
    }
    if ($datatextbot === null) {
        $datatextbot = botLoadMenuTexts();
    }
// ---- Main keyboard (dynamic by feature flags) ----
$row1 = [];
// دکمه خرید همیشه هست؛ اگر خرید خاموش باشد در index پیام «بسته است» می‌دهد
$row1[] = ['text' => $datatextbot['text_sell']];
if (!isset($setting['status_usertest']) || $setting['status_usertest'] == '1' || $setting['status_usertest'] === 1) {
    // نسخه 2.2.2: اگر سهمیه تست کاربر صفر شده، دکمه نمایش داده نشود (با افزایش سهمیه دوباره می‌آید)
    $__show_test = true;
    if (isset($from_id) && intval($from_id) > 0) {
        try {
            $__u_lim = select("user", "limit_usertest", "id", $from_id, "select");
            if (is_array($__u_lim) && array_key_exists('limit_usertest', $__u_lim) && intval($__u_lim['limit_usertest']) <= 0) {
                $__show_test = false;
            }
        } catch (Throwable $e) {}
    }
    if ($__show_test) {
        $row1[] = ['text' => $datatextbot['text_usertest']];
    }
}
$keyboard_rows = [];
// Reseller — بالاترین ردیف (فقط پنل‌دار + قابلیت روشن)
try {
    if (
        isset($from_id) && intval($from_id) > 0
        && function_exists('isResellerFeatureEnabled') && isResellerFeatureEnabled()
        && function_exists('isUserPanelAdmin') && isUserPanelAdmin($from_id)
    ) {
        $keyboard_rows[] = [[
            'text' => ($textbotlang['users']['reseller_volume']['btn'] ?? 'پنل نمایندگی')
        ]];
    }
} catch (Throwable $e) {}
if (!empty($row1)) {
    $keyboard_rows[] = $row1;
}
// ردیف: سرویس‌های من (+ افزایش موجودی در صورت فعال بودن واریز)
// نسخه 2.2.7: تعداد سرویس‌های فعال کنار دکمه «سرویس‌های من»
$__svc_label = $datatextbot['text_Purchased_services'];
if (isset($from_id) && intval($from_id) > 0 && function_exists('botCountActiveServices')) {
    $__svc_n = botCountActiveServices($from_id);
    if ($__svc_n > 0) {
        $__svc_label .= " (" . $__svc_n . ")";
    }
}
$row_svc = [['text' => $__svc_label]];
$__dep_on = true;
if (isset($setting['status_deposit']) && ($setting['status_deposit'] == '0' || $setting['status_deposit'] === 0)) {
    $__dep_on = false;
}
if ($__dep_on) {
    $row_svc[] = ['text' => $datatextbot['text_Add_Balance']];
}
$keyboard_rows[] = $row_svc;

// ردیف: حساب کاربری (+موجودی) + تعرفه اشتراک (در صورت فعال بودن)
$account_btn = $datatextbot['text_account'];
// نسخه 2.6.113: ایموجی سطح وفاداری کنار دکمه مشخصات کاربری (فقط اگر قابلیت روشن و کاربر واجد شرایط باشد)
if (function_exists('getUserLoyaltyTierInfo') && isset($from_id) && $from_id) {
    $__loy_info = getUserLoyaltyTierInfo($from_id);
    if (is_array($__loy_info) && !empty($__loy_info['label'])) {
        $__loy_emoji = mb_substr($__loy_info['label'], 0, mb_strpos($__loy_info['label'] . ' ', ' '), 'UTF-8');
        $account_btn = $__loy_emoji . ' ' . $account_btn;
    }
}
if (isset($setting['show_balance']) && ($setting['show_balance'] == '1' || $setting['show_balance'] === 1)) {
    $bal_user = 0;
    if (isset($from_id) && $from_id) {
        $u_bal = select("user", "Balance", "id", $from_id, "select");
        if ($u_bal && isset($u_bal['Balance'])) {
            $bal_user = intval($u_bal['Balance']);
        }
    }
    $account_btn = $account_btn . " | " . number_format($bal_user) . " ت";
}
$row_account = [['text' => $account_btn]];
if (!isset($setting['status_tariff_list']) || $setting['status_tariff_list'] == '1' || $setting['status_tariff_list'] === 1) {
    $row_account[] = ['text' => $datatextbot['text_Tariff_list']];
}
$keyboard_rows[] = $row_account;

$row_sup = [];
$__sup_on = true;
if (isset($setting['status_support']) && ($setting['status_support'] == '0' || $setting['status_support'] === 0)) {
    $__sup_on = false;
}
if ($__sup_on) {
    $row_sup[] = ['text' => $datatextbot['text_support']];
}
$aff_on = true;
if (isset($setting['status_affiliates_btn']) && ($setting['status_affiliates_btn'] == '0' || $setting['status_affiliates_btn'] === 0)) {
    $aff_on = false;
}
// اگر در جدول affiliates هم خاموش باشد دکمه را نشان نده
try {
    $aff_row = select("affiliates", "*", null, null, "select");
    if ($aff_row && isset($aff_row['affiliatesstatus']) && $aff_row['affiliatesstatus'] == 'offaffiliates') {
        $aff_on = false;
    }
} catch (Throwable $e) {}
if ($aff_on) {
    $row_sup[] = ['text' => $textbotlang['users']['affiliates']['btn']];
}
if (!empty($row_sup)) {
    $keyboard_rows[] = $row_sup;
}
// درخواست پنل نمایندگی — فقط اگر قابلیت روشن باشد و کاربر پنل‌دار نباشد
try {
    if (
        isset($from_id) && intval($from_id) > 0
        && function_exists('isResellerRequestEnabled') && isResellerRequestEnabled()
        && !(function_exists('isUserPanelAdmin') && isUserPanelAdmin($from_id))
    ) {
        $keyboard_rows[] = [[
            'text' => ($textbotlang['users']['reseller_request']['btn'] ?? 'درخواست پنل نمایندگی')
        ]];
    }
} catch (Throwable $e) {}

$keyboard = [
    'keyboard' => $keyboard_rows,
    'resize_keyboard' => true
];
if (isset($from_id) && is_array($admin_ids) && in_array($from_id, $admin_ids)) {
    $keyboard['keyboard'][] = [
        ['text' => $textbotlang['Admin']['commendadmin']],
    ];
}
    return json_encode($keyboard);
}

/**
 * منوی تازه (با موجودی به‌روز روی دکمه حساب) برای فرستادن همراه پیام‌های کیف پول.
 * فقط وقتی «نمایش موجودی روی دکمه» روشن است؛ وگرنه null (یعنی کیبورد کاربر دست نمی‌خورد).
 */
function botMenuForBalance($user_id)
{
    try {
        $st = select("setting", "*");
        if (!is_array($st) || strval($st['show_balance'] ?? '0') !== '1') {
            return null;
        }
        return buildUserMainKeyboard($user_id, null, $st, null);
    } catch (Throwable $e) {
        return null;
    }
}

/** خط «موجودی بعد از خرید» یا «کسری» در پیش‌فاکتور */
function botInvoiceBalanceLine($price, $balance)
{
    $price = intval($price);
    $balance = intval($balance);
    if ($balance >= $price) {
        return "🧮 موجودی بعد از خرید: <b>" . number_format($balance - $price) . "</b> تومان";
    }
    return "⚠️ کسری موجودی: <b>" . number_format($price - $balance) . "</b> تومان (در مرحله بعد پرداخت می‌کنید)";
}

/** دکمه «🔐 خرید اشتراک» (اینلاین) */
function botBuyButtonKeyboard()
{
    return json_encode(['inline_keyboard' => [[['text' => '🔐 خرید اشتراک', 'callback_data' => 'buy']]]]);
}

/**
 * متن دکمه هر سرویس در «سرویس‌های من»: ایموجی + یوزرنیم + روزهای باقی‌مانده (تخمین از دیتابیس ربات).
 * برای سرویس نامحدود یا تمام‌شده، روز نشان داده نمی‌شود.
 */
function serviceListButtonLabel(array $row)
{
    $emoji = serviceListEmojiFromInvoice($row);
    $label = $emoji . " " . strval($row['username'] ?? '');
    // نسخه 2.6.31: متن روشن «… مانده» / «تمام شده»
    if ($emoji === '🔴') {
        return $label . " — تمام شده";
    }
    $amount = intval($row['Service_time'] ?? $row['service_time'] ?? 0);
    // اکانت تست: Service_time به «ساعت» ذخیره می‌شود (time_usertest)، نه روز
    $is_test = (strval($row['name_product'] ?? '') === 'usertest');
    $seconds = $is_test ? ($amount * 3600) : ($amount * 86400);
    $ts_raw = $row['time_sell'] ?? '';
    if ($amount > 0 && $ts_raw !== '' && $ts_raw !== null) {
        $start = (is_numeric($ts_raw) && intval($ts_raw) > 100000) ? intval($ts_raw) : strtotime(strval($ts_raw));
        if ($start && $start > 0) {
            $left = ($start + $seconds) - time();
            if ($left > 0) {
                if ($left < 86400) {
                    $label .= " — " . intval(ceil($left / 3600)) . " ساعت مانده";
                } else {
                    $label .= " — " . intval(ceil($left / 86400)) . " روز مانده";
                }
            }
        }
    }
    return $label;
}

/**
 * قفل MySQL برای جلوگیری از اجرای همزمان یک عملیات (مثلاً دو بار ثبت کد هدیه).
 * در پایان درخواست خودکار آزاد می‌شود. نام با دیتابیس پیشوند می‌خورد تا ربات‌های مختلف تداخل نکنند.
 */
function walletLock($name, $timeout = 10)
{
    global $pdo, $dbname;
    try {
        $st = $pdo->prepare("SELECT GET_LOCK(?, ?)");
        $st->execute([substr(strval($dbname) . ':' . strval($name), 0, 64), intval($timeout)]);
        return intval($st->fetchColumn()) === 1;
    } catch (Throwable $e) {
        return true; // اگر قفل در دسترس نبود، ربات متوقف نشود
    }
}



/**
 * متن قابل ویرایش از جدول textbot با fallback
 */
function ensureEditableStatusTexts()
{
    global $pdo, $textbotlang;
    $defaults = [
        'msg_buy_disabled' => $textbotlang['users']['sell']['buy_disabled'] ?? "⛔️ فعلا امکان خرید سرویس جدید وجود ندارد.\nلطفا بعداً دوباره تلاش کنید.",
        'msg_deposit_closed' => $textbotlang['users']['Balance']['deposit_closed'] ?? "⛔️ واریز به حساب بسته است.\nلطفاً بعداً تلاش کنید.",
        'msg_extend_disabled' => $textbotlang['users']['extend']['disabled'] ?? "⛔️ تمدید سرویس فعلاً غیرفعال است.",
        'msg_support_disabled' => $textbotlang['users']['support']['disabled'] ?? "⛔️ پشتیبانی فعلاً در دسترس نیست.\nلطفاً بعداً تلاش کنید.",
        'msg_support_prompt' => $textbotlang['users']['support']['sendmessageuser'] ?? "📨 پیام خود را برای پشتیبانی بنویسید و ارسال کنید.\nدر صورتی که اختلال در اتصال دارید لطفا اینترنتی که استفاده می‌کنید + شهر را هم به پشتیبانی اعلام کنید.",
        'msg_support_sent' => $textbotlang['users']['support']['sendmessageadmin'] ?? "✅ پیام شما برای پشتیبانی ارسال شد.\nبه‌زودی از همین ربات پاسخ می‌گیرید.",
        'msg_receipt_sent' => $textbotlang['users']['Balance']['Send-receipt'] ?? "🚀 رسید ارسال شد\n\nپس از تأیید مدیریت، مبلغ به کیف پول واریز می‌شود.\nلطفاً صبور باشید و از ارسال دوباره رسید خودداری کنید.\n\nاگر تا یک ساعت تأیید نشد، به پشتیبانی پیام دهید.",
        'msg_receipt_need_photo' => "📸 لطفاً <b>عکس رسید</b> را ارسال کنید.\nمتن پذیرفته نمی‌شود؛ فقط تصویر رسید را بفرستید.",
    
        'msg_reseller_request_info' => $textbotlang['users']['reseller_request']['info'] ?? "📋 درخواست پنل نمایندگی — در صورت بیش از ۱۰۰ کاربر فعال ماهانه می‌توانید درخواست دهید.",
        'msg_affiliates_info' => $textbotlang['users']['affiliates']['infotext'] ?? "🤝 مشارکت در فروش

🎁 هدیه دعوت: <b>%s</b>
📊 درصد پورسانت: <b>%s</b>",
        'msg_phone_verify' => $textbotlang['users']['number']['Confirming'] ?? "📞 برای ادامه شماره موبایل خود را با دکمه ارسال شماره تلفن تأیید کنید.",
        'text_bot_off' => $textbotlang['users']['updatingbot'] ?? "❌ ربات در حال حاضر غیرفعال است.",
];
    foreach ($defaults as $id => $def) {
        try {
            $st = $pdo->prepare("SELECT id_text FROM textbot WHERE id_text = ? LIMIT 1");
            $st->execute([$id]);
            if (!$st->fetch()) {
                $ins = $pdo->prepare("INSERT INTO textbot (id_text, text) VALUES (?, ?)");
                $ins->execute([$id, $def]);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
}

function getEditableBotText($id_text, $fallback = '')
{
    global $pdo;
    static $cache = [];
    $id_text = strval($id_text);
    if (array_key_exists($id_text, $cache)) {
        return $cache[$id_text];
    }
    try {
        $st = $pdo->prepare("SELECT text FROM textbot WHERE id_text = ? LIMIT 1");
        $st->execute([$id_text]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row && isset($row['text']) && strval($row['text']) !== '') {
            $cache[$id_text] = strval($row['text']);
            return $cache[$id_text];
        }
    } catch (Throwable $e) {
    }
    $cache[$id_text] = strval($fallback);
    return $cache[$id_text];
}

/**
 * ذخیره متن قابل‌ویرایش (INSERT یا UPDATE)
 */
function upsertEditableBotText($id_text, $text)
{
    global $pdo;
    $id_text = strval($id_text);
    $text = strval($text);
    if ($id_text === '') {
        return false;
    }
    try {
        if (function_exists('ensureEditableStatusTexts')) {
            ensureEditableStatusTexts();
        }
        $st = $pdo->prepare("SELECT id_text FROM textbot WHERE id_text = ? LIMIT 1");
        $st->execute([$id_text]);
        if ($st->fetch()) {
            $up = $pdo->prepare("UPDATE textbot SET text = ? WHERE id_text = ?");
            return $up->execute([$text, $id_text]);
        }
        $ins = $pdo->prepare("INSERT INTO textbot (id_text, text) VALUES (?, ?)");
        return $ins->execute([$id_text, $text]);
    } catch (Throwable $e) {
        error_log('upsertEditableBotText: ' . $e->getMessage());
        return false;
    }
}

/**
 * کاتالوگ دکمه‌های «تنظیم متن ربات» — label باید دقیقاً با کیبورد یکی باشد
 * type: message = متن پیام | button = متن دکمه منو
 */
function getBotTextSettingsCatalog()
{
    global $textbotlang, $datatextbot;
    $tb = is_array($datatextbot ?? null) ? $datatextbot : [];
    return [
        // پیام‌ها
        'text_start' => [
            'label' => $textbotlang['users']['changetext']['set_start_text'] ?? 'تنظیم متن شروع',
            'fallback' => $tb['text_start'] ?? ($textbotlang['users']['start'] ?? 'سلام خوش آمدید'),
            'type' => 'message',
        ],
        'rule_text' => [
            'label' => $textbotlang['users']['changetext']['law_text'] ?? '⚖️ متن قانون',
            'fallback' => $tb['text_rules'] ?? ($textbotlang['users']['rules'] ?? ''),
            'type' => 'message',
            'id' => 'text_rules',
        ],
        'text_channel' => [
            'label' => $textbotlang['users']['changetext']['mandatory_membership_description'] ?? '📝 تنظیم متن توضیحات عضویت اجباری',
            'fallback' => $tb['text_channel'] ?? '',
            'type' => 'message',
        ],
        'text_dec_fq' => [
            'label' => $textbotlang['users']['changetext']['faq_description'] ?? '📝 تنظیم متن توضیحات سوالات متداول',
            'fallback' => $tb['text_dec_fq'] ?? '',
            'type' => 'message',
        ],
        // دکمه‌ها
        'text_sell' => [
            'label' => $textbotlang['users']['changetext']['buy_subscription_button'] ?? 'متن دکمه خرید اشتراک',
            'fallback' => $tb['text_sell'] ?? '🛒 خرید سرویس',
            'type' => 'button',
        ],
        'text_Purchased_services' => [
            'label' => $textbotlang['users']['changetext']['purchased_service_button'] ?? 'دکمه سرویس خریداری شده',
            'fallback' => $tb['text_Purchased_services'] ?? 'سرویس‌های من',
            'type' => 'button',
        ],
        'text_Add_Balance' => [
            'label' => $textbotlang['users']['changetext']['increase_balance_button'] ?? 'دکمه افزایش موجودی',
            'fallback' => $tb['text_Add_Balance'] ?? 'افزایش موجودی',
            'type' => 'button',
        ],
        'text_account' => [
            'label' => $textbotlang['users']['changetext']['user_account_button'] ?? 'متن دکمه حساب کاربری',
            'fallback' => $tb['text_account'] ?? 'مشخصات کاربری',
            'type' => 'button',
        ],
        'text_usertest' => [
            'label' => $textbotlang['users']['changetext']['test_account_button'] ?? 'دکمه اکانت تست',
            'fallback' => $tb['text_usertest'] ?? 'اکانت تست',
            'type' => 'button',
        ],
        'text_support' => [
            'label' => $textbotlang['users']['changetext']['support_button'] ?? 'متن دکمه ☎️ پشتیبانی',
            'fallback' => $tb['text_support'] ?? 'پشتیبانی',
            'type' => 'button',
        ],
        'text_Tariff_list' => [
            'label' => $textbotlang['users']['changetext']['tariff_list_button'] ?? 'متن دکمه لیست تعرفه',
            'fallback' => $tb['text_Tariff_list'] ?? 'تعرفه‌ها',
            'type' => 'button',
        ],
        'text_dec_Tariff_list' => [
            'label' => $textbotlang['users']['changetext']['tariff_list_description'] ?? 'متن توضیحات لیست تعرفه',
            'fallback' => $tb['text_dec_Tariff_list'] ?? '',
            'type' => 'message',
        ],
        'text_fq' => [
            'label' => $textbotlang['users']['changetext']['faq_button'] ?? 'دکمه سوالات متداول',
            'fallback' => $tb['text_fq'] ?? 'سوالات متداول',
            'type' => 'button',
        ],
        'text_help' => [
            'label' => $textbotlang['users']['changetext']['tutorial_button'] ?? 'متن دکمه 📚 آموزش',
            'fallback' => $tb['text_help'] ?? 'آموزش',
            'type' => 'button',
        ],
        // سیستم
        'msg_support_prompt' => [
            'label' => $textbotlang['Admin']['changetext']['msg_support_prompt'] ?? 'متن: درخواست پیام پشتیبانی',
            'fallback' => $textbotlang['users']['support']['sendmessageuser'] ?? '📨 پیام خود را برای پشتیبانی بنویسید و ارسال کنید.',
            'type' => 'message',
        ],
        'msg_support_sent' => [
            'label' => $textbotlang['Admin']['changetext']['msg_support_sent'] ?? 'متن: تأیید ارسال به پشتیبانی',
            'fallback' => $textbotlang['users']['support']['sendmessageadmin'] ?? '✅ پیام شما برای پشتیبانی ارسال شد.',
            'type' => 'message',
        ],
        'msg_receipt_sent' => [
            'label' => $textbotlang['Admin']['changetext']['msg_receipt_sent'] ?? 'متن: رسید ارسال شد',
            'fallback' => $textbotlang['users']['Balance']['Send-receipt'] ?? '🚀 رسید ارسال شد',
            'type' => 'message',
        ],
        'msg_receipt_need_photo' => [
            'label' => $textbotlang['Admin']['changetext']['msg_receipt_need_photo'] ?? 'متن: فقط عکس رسید',
            'fallback' => '📸 لطفاً <b>عکس رسید</b> را ارسال کنید.\nمتن پذیرفته نمی‌شود؛ فقط تصویر رسید را بفرستید.',
            'type' => 'message',
        ],
        'msg_buy_disabled' => [
            'label' => $textbotlang['Admin']['changetext']['msg_buy_disabled'] ?? 'متن: خرید سرویس بسته',
            'fallback' => $textbotlang['users']['sell']['buy_disabled'] ?? '',
            'type' => 'message',
        ],
        'msg_deposit_closed' => [
            'label' => $textbotlang['Admin']['changetext']['msg_deposit_closed'] ?? 'متن: واریز بسته',
            'fallback' => $textbotlang['users']['Balance']['deposit_closed'] ?? '',
            'type' => 'message',
        ],
        'msg_extend_disabled' => [
            'label' => $textbotlang['Admin']['changetext']['msg_extend_disabled'] ?? 'متن: تمدید بسته',
            'fallback' => $textbotlang['users']['extend']['disabled'] ?? '',
            'type' => 'message',
        ],
        'msg_support_disabled' => [
            'label' => $textbotlang['Admin']['changetext']['msg_support_disabled'] ?? 'متن: پشتیبانی بسته',
            'fallback' => $textbotlang['users']['support']['disabled'] ?? '',
            'type' => 'message',
        ],
        'msg_reseller_request_info' => [
            'label' => $textbotlang['Admin']['changetext']['msg_reseller_request_info'] ?? 'متن: درخواست پنل نمایندگی',
            'fallback' => $textbotlang['users']['reseller_request']['info'] ?? '',
            'type' => 'message',
        ],
        'msg_affiliates_info' => [
            'label' => $textbotlang['Admin']['changetext']['msg_affiliates_info'] ?? 'متن: مشارکت در فروش',
            'fallback' => $textbotlang['users']['affiliates']['infotext'] ?? '',
            'type' => 'message',
        ],
        'msg_phone_verify' => [
            'label' => $textbotlang['Admin']['changetext']['msg_phone_verify'] ?? 'متن: احراز هویت شماره',
            'fallback' => $textbotlang['users']['number']['Confirming'] ?? '',
            'type' => 'message',
        ],
        'text_bot_off' => [
            'label' => $textbotlang['Admin']['changetext']['text_bot_off'] ?? 'متن: ربات خاموش',
            'fallback' => $textbotlang['users']['updatingbot'] ?? '❌ ربات در حال حاضر غیرفعال است.',
            'type' => 'message',
        ],

    ];
}






/**
 * پنل تنظیم متن ربات — ۲ ستون، گروه‌بندی مرتبط
 * @return array [string $text, string $reply_markup_json]
 */
function buildBotTextSettingsPanel()
{
    $text = "📝 <b>تنظیم متن ربات</b>\n\n"
        . "متن پیام‌ها و دکمه‌ها را از این صفحه مدیریت کنید.\n"
        . "روی مورد بزنید → متن فعلی را ببینید → متن جدید را بفرستید.";

    // هر ردیف: دو مورد مرتبط [id, label]
    $rows_src = [
        [['text_start', 'متن شروع'], ['text_rules', 'متن قانون']],
        [['text_channel', 'عضویت اجباری'], ['text_bot_off', 'ربات خاموش']],
        [['text_sell', 'دکمه خرید'], ['text_Purchased_services', 'دکمه سرویس‌ها']],
        [['text_Add_Balance', 'دکمه موجودی'], ['text_account', 'دکمه حساب']],
        [['text_usertest', 'دکمه اکانت تست'], ['text_support', 'دکمه پشتیبانی']],
        [['text_Tariff_list', 'دکمه تعرفه'], ['text_dec_Tariff_list', 'توضیح تعرفه']],
        [['text_dec_fq', 'توضیح FAQ'], ['msg_phone_verify', 'احراز شماره']],
        [['msg_support_prompt', 'درخواست پشتیبانی'], ['msg_support_sent', 'تأیید ارسال پشتیبانی']],
        [['msg_receipt_sent', 'رسید ارسال شد'], ['msg_receipt_need_photo', 'فقط عکس رسید']],
        [['msg_buy_disabled', 'خرید بسته'], ['msg_deposit_closed', 'واریز بسته']],
        [['msg_extend_disabled', 'تمدید بسته'], ['msg_support_disabled', 'پشتیبانی بسته']],
        [['msg_affiliates_info', 'مشارکت در فروش'], ['msg_reseller_request_info', 'درخواست نمایندگی']],
    ];

    $ik = [];
    foreach ($rows_src as $pair) {
        $row = [];
        foreach ($pair as $it) {
            $id = preg_replace('/[^a-zA-Z0-9_]/', '', strval($it[0]));
            $label = strval($it[1]);
            if ($id === '' || $label === '') {
                continue;
            }
            $row[] = [
                'text' => $label,
                'callback_data' => 'btxt_' . $id,
            ];
        }
        if (!empty($row)) {
            $ik[] = $row;
        }
    }
    $ik[] = [
        ['text' => '🔄 بروزرسانی', 'callback_data' => 'btxt_menu'],
        ['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'nav_settings'],
    ];

    $kb = json_encode(['inline_keyboard' => $ik], JSON_UNESCAPED_UNICODE);
    if (!is_string($kb) || $kb === '') {
        $kb = '{"inline_keyboard":[[{"text":"🔙 بازگشت به تنظیمات","callback_data":"nav_settings"}]]}';
    }
    return [$text, $kb];
}

function buildBotTextSettingsInlineKeyboard()
{
    $pair = buildBotTextSettingsPanel();
    return is_array($pair) ? $pair[1] : '{"inline_keyboard":[]}';
}


function refundBalanceIfDeducted($user_id, $amount, $balance_before = null)
{
    $amount = intval($amount);
    if ($amount <= 0) {
        return 0;
    }
    $row = select("user", "Balance", "id", $user_id, "select");
    if (!is_array($row)) {
        return 0;
    }
    $current = intval($row['Balance'] ?? 0);
    // اگر موجودی قبل داده شده و کم نشده → چیزی برنگردان
    if ($balance_before !== null) {
        $before = intval($balance_before);
        if ($current >= $before) {
            return 0;
        }
        // فقط به اندازه کسری واقعی (حداکثر amount)
        $need = min($amount, $before - $current);
        if ($need <= 0) {
            return 0;
        }
        atomicAdjustBalance($user_id, $need);
        return $need;
    }
    // بدون balance_before: فرض بر این است که caller مطمئن است باید برگردد
    atomicAdjustBalance($user_id, $amount);
    return $amount;
}

function createUserWithRetry($panel_name, $username_ac, array $datac, $is_test = false)
{
    global $ManagePanel;
    $max_panel_tries = 3;
    $max_username_tries = 3;
    $panel_try = 0;
    $username_try = 0;
    $current_username = $username_ac;
    $dataoutput = ['username' => null, 'msg' => '', 'status' => 'Unsuccessful'];

    while ($panel_try < $max_panel_tries && $username_try < $max_username_tries) {
        $dataoutput = $ManagePanel->createUser($panel_name, $current_username, $datac, $is_test);
        if (!is_array($dataoutput)) {
            $dataoutput = ['username' => null, 'msg' => 'Invalid panel response', 'status' => 'Unsuccessful'];
        }

        if (!empty($dataoutput['username'])) {
            $dataoutput['username_final'] = $dataoutput['username'];
            return $dataoutput;
        }

        $msg = $dataoutput['msg'] ?? '';
        if (is_array($msg) || is_object($msg)) {
            $msg = json_encode($msg, JSON_UNESCAPED_UNICODE);
        }
        $msg = (string) $msg;
        $msg_l = mb_strtolower($msg, 'UTF-8');

        // خطاهای موقتی پنل/اتصال → تا ۳ بار تلاش
        $is_panel_retryable = (
            stripos($msg, 'Panel Not Found') !== false
            || stripos($msg_l, 'panel not found') !== false
            || stripos($msg_l, 'پاسخ خالی') !== false
            || stripos($msg_l, 'پاسخ نامعتبر') !== false
            || stripos($msg_l, 'timeout') !== false
            || stripos($msg_l, 'timed out') !== false
            || stripos($msg_l, 'could not resolve') !== false
            || stripos($msg_l, 'connection') !== false
            || stripos($msg_l, 'curl') !== false
            || stripos($msg_l, 'failed to connect') !== false
            || stripos($msg_l, 'empty reply') !== false
            || stripos($msg, 'خطا در ارتباط') !== false
            || stripos($msg, 'ارتباط با پنل برقرار نشد') !== false
            || stripos($msg, 'پنل در دسترس نیست') !== false
            || stripos($msg, 'قطع شبکه') !== false
            || stripos($msg, 'قطعی موقت') !== false
            || (stripos($msg_l, 'no_group') !== false && (
                stripos($msg, 'ارتباط') !== false
                || stripos($msg, 'در دسترس نیست') !== false
                || stripos($msg, 'قطع') !== false
            ))
        );

        // فقط تکراری بودن یوزرنیم
        $is_user_duplicate = (
            strpos($msg_l, 'already') !== false
            || strpos($msg_l, 'exist') !== false
            || strpos($msg_l, 'duplicate') !== false
            || strpos($msg_l, 'taken') !== false
            || strpos($msg_l, 'in use') !== false
            || strpos($msg, 'وجود') !== false
            || strpos($msg, 'تکراری') !== false
            || strpos($msg, 'قبلا') !== false
        );

        if ($is_panel_retryable) {
            $panel_try++;
            if ($panel_try >= $max_panel_tries) {
                break;
            }
            // رفرش توکن پنل و ۵ ثانیه صبر قبل از تلاش بعدی (حداکثر ۳ بار)
            try {
                update("marzban_panel", "datelogin", null, "name_panel", $panel_name);
            } catch (Exception $e) {}
            usleep(800000); // ~0.8s instead of 5s — avoid worker freeze
            continue;
        }

        if ($is_user_duplicate) {
            $username_try++;
            if ($username_try >= $max_username_tries) {
                break;
            }
            $current_username = $current_username . random_int(10, 99);
            continue;
        }

        // هر ارور دیگری → همان‌جا قطع؛ caller مثل قبل (برگشت پول و ...)
        break;
    }

    $dataoutput['username_final'] = $current_username;
    return $dataoutput;
}

function removeReplyKeyboard($chat_id)
{
    // باید با sendmessage و remove_keyboard باشد تا کیبورد پایین تلگرام واقعاً حذف شود
    sendmessage($chat_id, "✅", json_encode(['remove_keyboard' => true]), 'HTML');
}


function outputlink($text)
{
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $text);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36';
    curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
    $response = curl_exec($ch);
    if ($response === false) {
        $error = curl_error($ch);
        return "";
    } else {
        return $response;
    }

    curl_close($ch);
}

/**
 * پیام قطعی به کاربر بعد از تأیید رسید (دستی یا خودکار)
 * مستقل از مسیر خرید/شارژ — تا اگر پیام جزئیات fail شد حداقل تأیید برسد.
 */
function notifyUserReceiptAccepted($user_id, $order_id, $price = 0, $extra = '')
{
    // اگر DirectPayment قبلاً به کاربر پیام داده، دوباره نفرست
    if (!empty($GLOBALS['payment_user_notified'])) {
        return true;
    }
    global $textbotlang, $keyboard;
    $uid = intval($user_id);
    if ($uid <= 0) {
        return false;
    }
    $price_fmt = number_format(intval($price));
    $order_s = htmlspecialchars(strval($order_id), ENT_QUOTES, 'UTF-8');
    $tpl = $textbotlang['users']['moeny']['receipt_accepted'] ?? null;
    if (is_string($tpl) && strpos($tpl, '%s') !== false) {
        $msg = sprintf($tpl, $price_fmt, $order_s);
    } else {
        $msg = "✅ <b>رسید پرداخت شما تأیید شد</b>\n\n"
            . "💰 مبلغ: <b>{$price_fmt}</b> تومان\n"
            . "🛒 کد پی‌گیری: <code>{$order_s}</code>";
    }
    if (is_string($extra) && $extra !== '') {
        $msg .= "\n\n" . $extra;
    }
    try {
        $kb = isset($keyboard) ? $keyboard : null;
        sendmessage($uid, $msg, $kb, 'HTML');
        $GLOBALS['payment_user_notified'] = true;
        return true;
    } catch (Throwable $e) {
        if (function_exists('botErrorLog')) { botErrorLog('notifyUserReceiptAccepted fail', ['uid' => $uid, 'order' => $order_id, 'error' => $e->getMessage()], 'ERROR', 'payment'); } else { error_log('notifyUserReceiptAccepted fail uid=' . $uid); }
        try {
            sendmessage($uid, $msg, null, 'HTML');
            $GLOBALS['payment_user_notified'] = true;
            return true;
        } catch (Throwable $e2) {
            error_log('notifyUserReceiptAccepted retry fail: ' . $e2->getMessage());
            return false;
        }
    }
}


/**
 * ارسال کانفیگ سرویس به کاربر با چند تلاش (شبکه تلگرام)
 * اول QR در صورت امکان، وگرنه متن؛ فقط وقتی API ok باشد موفق حساب می‌شود.
 * @return bool
 */
function deliverServiceConfigToUser($uid, $textHtml, $replyMarkup = null, $qrPayload = null)
{
    $uid = intval($uid);
    if ($uid <= 0) {
        return false;
    }
    $textHtml = strval($textHtml);
    // نسخه 2.6.51: افکت پیام (🎉) فقط یک بار و فقط اگر تنظیم شده باشد؛ اگر تلگرام نپذیرفت بدون افکت
    $__eff = strval($GLOBALS['__bot_buy_effect'] ?? '');
    unset($GLOBALS['__bot_buy_effect']);
    $sendText = function () use ($uid, $textHtml, $replyMarkup, &$__eff) {
        $payload = [
            'chat_id' => $uid,
            'text' => $textHtml,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ];
        if ($__eff !== '') {
            $payload['message_effect_id'] = $__eff;
        }
        if (!empty($replyMarkup)) {
            $payload['reply_markup'] = $replyMarkup;
        }
        if (function_exists('telegramRetry')) {
            return telegramRetry('sendMessage', $payload, 3);
        }
        return telegram('sendMessage', $payload);
    };

    $qrPayload = is_string($qrPayload) ? trim($qrPayload) : '';
    if ($qrPayload !== '' && class_exists('Endroid\\QrCode\\Writer\\PngWriter')) {
        $urlimage = sys_get_temp_dir() . '/mirza_cfg_' . $uid . '_' . mt_rand(10000, 99999) . '.png';
        try {
            $writer = new PngWriter();
            $qrCode = QrCode::create($qrPayload)
                ->setEncoding(new Encoding('UTF-8'))
                ->setErrorCorrectionLevel(ErrorCorrectionLevel::Low)
                ->setSize(400)
                ->setMargin(0)
                ->setRoundBlockSizeMode(RoundBlockSizeMode::Margin);
            $result = $writer->write($qrCode, null, null);
            $result->saveToFile($urlimage);
            $photo_payload = [
                'chat_id' => $uid,
                'photo' => new CURLFile($urlimage),
                'caption' => mb_substr($textHtml, 0, 1024),
                'parse_mode' => 'HTML',
            ];
            if (!empty($replyMarkup)) {
                $photo_payload['reply_markup'] = $replyMarkup;
            }
            if ($__eff !== '') {
                $photo_payload['message_effect_id'] = $__eff;
            }
            $photo_res = function_exists('telegramRetry')
                ? telegramRetry('sendPhoto', $photo_payload, 3)
                : telegram('sendPhoto', $photo_payload);
            if ($__eff !== '' && !(function_exists('telegramOk') ? telegramOk($photo_res) : (is_array($photo_res) && !empty($photo_res['ok'])))) {
                $__eff = '';
                unset($photo_payload['message_effect_id']);
                $photo_res = function_exists('telegramRetry')
                    ? telegramRetry('sendPhoto', $photo_payload, 2)
                    : telegram('sendPhoto', $photo_payload);
            }
            @unlink($urlimage);
            if (function_exists('telegramOk') ? telegramOk($photo_res) : (is_array($photo_res) && !empty($photo_res['ok']))) {
                return true;
            }
            if (function_exists('botErrorLog')) {
                botErrorLog('config QR send failed, fallback text', [
                    'uid' => $uid,
                    'desc' => is_array($photo_res) ? ($photo_res['description'] ?? '') : 'false',
                ]);
            }
        } catch (Throwable $e) {
            @unlink($urlimage);
            error_log('deliverServiceConfigToUser QR: ' . $e->getMessage());
        }
    }

    // چند تلاش متنی با فاصله کوتاه
    for ($i = 0; $i < 3; $i++) {
        $res = $sendText();
        if (function_exists('telegramOk') ? telegramOk($res) : (is_array($res) && !empty($res['ok']))) {
            return true;
        }
        $__eff = '';
        if ($i < 2) {
            @usleep(350000);
        }
    }
    if (function_exists('botErrorLog')) {
        botErrorLog('config text send failed after retries', ['uid' => $uid]);
    }
    return false;
}

function DirectPayment($order_id)
{
    global $pdo, $ManagePanel, $textbotlang, $keyboard, $from_id, $message_id, $callback_query_id;
    $setting = select("setting", "*");
    $admin_ids = select("admin", "id_admin", null, null, "FETCH_COLUMN");
    $Payment_report = select("Payment_report", "*", "id_order", $order_id, "select");
    $format_price_cart = number_format($Payment_report['price']);
    $Balance_id = select("user", "*", "id", $Payment_report['id_user'], "select");
    $steppay = explode("|", $Payment_report['invoice']);
    if ($steppay[0] == "getconfigafterpay") {
        $uname_pay = strval($steppay[1] ?? '');
        $uid_pay = intval($Payment_report['id_user'] ?? 0);
        $get_invoice = false;
        // 1) یوزرنیم + unpaid
        if ($uname_pay !== '') {
            $stmt = $pdo->prepare("SELECT * FROM invoice WHERE username = :username AND (Status = 'unpaid' OR status = 'unpaid') LIMIT 1");
            $stmt->bindParam(':username', $uname_pay, PDO::PARAM_STR);
            $stmt->execute();
            $get_invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        // 2) همان کاربر + unpaid (اگر یوزرنیم عوض/ناسازگار شده)
        if ((!$get_invoice || !is_array($get_invoice)) && $uid_pay > 0) {
            $stmt = $pdo->prepare("SELECT * FROM invoice WHERE id_user = :uid AND (Status = 'unpaid' OR status = 'unpaid') ORDER BY time_sell DESC LIMIT 1");
            $stmt->bindParam(':uid', $uid_pay, PDO::PARAM_STR);
            $stmt->execute();
            $get_invoice = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($get_invoice)) {
                error_log("DirectPayment: unpaid found by id_user={$uid_pay} username=" . ($get_invoice['username'] ?? ''));
            }
        }
        // 3) یوزرنیم بدون فیلتر status — فقط اگر هنوز active نشده و مال همین کاربر است
        if ((!$get_invoice || !is_array($get_invoice)) && $uname_pay !== '' && $uid_pay > 0) {
            $stmt = $pdo->prepare("SELECT * FROM invoice WHERE username = :username AND id_user = :uid ORDER BY time_sell DESC LIMIT 1");
            $stmt->bindParam(':username', $uname_pay, PDO::PARAM_STR);
            $stmt->bindParam(':uid', $uid_pay, PDO::PARAM_STR);
            $stmt->execute();
            $row_any = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row_any)) {
                $st = strtolower(strval($row_any['Status'] ?? $row_any['status'] ?? ''));
                if ($st === 'unpaid' || $st === '' || $st === '0') {
                    $get_invoice = $row_any;
                } else {
                    error_log("DirectPayment: invoice exists but status={$st} for {$uname_pay}");
                }
            }
        }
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
            $bal_now = atomicAdjustBalance($uid, $credit_amount);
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
            $pay_amount = intval($Payment_report['price']);
            $refunded = refundBalanceIfDeducted($Payment_report['id_user'], $pay_amount, null);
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
        $partsdic = explode("_", $Balance_id['Processing_value_four']);

        // نسخه 2.6.122: تخفیف وفاداری قبل از کد تخفیف دستی و محاسبه پورسانت اعمال میشود (در مسیر خرید بعد از تایید رسید کارت به کارت)
        // نسخه 2.6.137: get_invoice['price_product'] از ابتدا (در لحظه پیشفاکتور) مبلغ نهایی تخفیفخورده را دارد - دیگر محاسبه دوباره نمیشود
        if ($partsdic[0] == "dis") {
            $SellDiscountlimit = select("DiscountSell", "*", "codeDiscount", $partsdic[1], "select");
            // نسخه 2.6.41: کد ممکن است بعد از رسید (با رسیدن تاریخ) حذف شده باشد
            if (is_array($SellDiscountlimit)) {
                $value = intval($SellDiscountlimit['usedDiscount']) + 1;
                update("DiscountSell", "usedDiscount", $value, "codeDiscount", $partsdic[1]);
            }
            $stmt = $pdo->prepare("INSERT INTO Giftcodeconsumed (id_user,code) VALUES (:id_user,:code)");
            $stmt->bindParam(':id_user', $Balance_id['id']);
            $stmt->bindParam(':code', $partsdic[1]);
            $stmt->execute();
            // نسخه 2.6.137: get_invoice['price_product'] از ابتدا مبلغ نهایی (شامل همین کد تخفیف دستی) است - دوباره کسر نمیشود، وگرنه تخفیف دوبار اعمال میشد
            $pricediscount = $get_invoice['price_product'];
            // نسخه 2.6.62: گزارش جدای کد تخفیف حذف شد؛ کد در همان گزارش خرید می‌آید
            $__buy_dc_code_ap = strval($partsdic[1] ?? '');
        } else {
            $pricediscount = null;
        }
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
        $Balance_prims = atomicDeductBalanceFloorZero($Balance_id['id'], intval($get_invoice['price_product']));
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
        // همیشه با id_invoice تا بعد از تغییر یوزرنیم گم نشود
        if (!empty($get_invoice['id_invoice'])) {
            update("invoice", "Status", "active", "id_invoice", $get_invoice['id_invoice']);
            update("invoice", "status", "active", "id_invoice", $get_invoice['id_invoice']);
        } else {
            update("invoice", "Status", "active", "username", $username_ac);
            update("invoice", "status", "active", "username", $username_ac);
        }
    } elseif (($steppay[0] ?? '') === 'extendafterpay') {
        // تمدید بعد از تأیید رسید
        $ext_username = $steppay[1] ?? '';
        $ext_code = $steppay[2] ?? '';
        $uid = intval($Payment_report['id_user']);
        $credit_amount = function_exists('getPaymentCreditAmount') ? intval(getPaymentCreditAmount($Payment_report)) : intval($Payment_report['price']);
        // ۱) واریز مبلغ پرداختی
        $bal_now = atomicAdjustBalance($uid, $credit_amount);
        $Balance_id = select("user", "*", "id", $uid, "select");
        if (function_exists('logWalletTx')) {
            logWalletTx($uid, 'deposit', $credit_amount, $bal_now, 'واریز برای تمدید سرویس: ' . $ext_username);
        }
        $nameloc = select("invoice", "*", "username", $ext_username, "select");
        $product = false;
        if ($nameloc && $ext_code !== '') {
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
            if ($ManagePanel && $marzban_list_get) {
                $ManagePanel->ResetUserDataUsage($nameloc['Service_location'], $ext_username);
                $ptype = $marzban_list_get['type'] ?? '';
                if (intval($product['Service_time']) == 0) {
                    $newDate = 0;
                } else {
                    $newDate = strtotime(date("Y-m-d H:i:s", strtotime("+" . $product['Service_time'] . "day")));
                }
                $data_limit = intval($product['Volume_constraint']) * pow(1024, 3);
                $datam = ["expire" => $newDate, "data_limit" => $data_limit];
                $ManagePanel->Modifyuser($ext_username, $nameloc['Service_location'], $datam);
            }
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
        $bal_now = atomicAdjustBalance($uid, $credit_amount);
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
            $f = __DIR__ . '/reseller_volume.php';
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
        $Balance_confrim = atomicAdjustBalance($Payment_report['id_user'], intval($credit_amount));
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

/** نسخه 2.2.4: خط «کسری» در پیام موجودی ناکافی */
/** نسخه 2.2.6: تعداد سرویس‌هایی که در «سرویس‌های من» نمایش داده می‌شوند (برای صفحه‌بندی) */
function botCountListedServices($user_id)
{
    global $pdo;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = :u AND (status = 'active' OR status = 'end_of_time' OR status = 'end_of_volume' OR status = 'sendedwarn')");
        $st->execute([':u' => strval($user_id)]);
        return intval($st->fetchColumn());
    } catch (Throwable $e) {
        return intval(select("invoice", "id_user", "id_user", $user_id, "count"));
    }
}

/** نسخه 2.2.7: تعداد سرویس‌های فعال کاربر (برای دکمه منو) */
function botCountActiveServices($user_id)
{
    global $pdo;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = :u AND (status = 'active' OR status = 'sendedwarn')");
        $st->execute([':u' => strval($user_id)]);
        return intval($st->fetchColumn());
    } catch (Throwable $e) {
        return 0;
    }
}

/** نسخه 2.2.7: «🛍 سرویس‌های من (3)» → متن اصلی دکمه، تا هندلرها درست کار کنند */
function botStripServiceCount($text, $datatextbot)
{
    if (!is_string($text) || $text === '') {
        return $text;
    }
    $base = strval($datatextbot['text_Purchased_services'] ?? '');
    if ($base === '' || $text === $base) {
        return $text;
    }
    if (strpos($text, $base) === 0 && preg_match('/^\s*\(\d+\)\s*$/u', substr($text, strlen($base)))) {
        return $base;
    }
    return $text;
}

/** نسخه 2.2.7: آیا کاربر می‌تواند اکانت تست بگیرد (تست روشن + سهمیه > 0) */
function botUserCanGetTest($user_id)
{
    try {
        $st = select("setting", "*");
        if (is_array($st) && isset($st['status_usertest']) && strval($st['status_usertest']) === '0') {
            return false;
        }
        $u = select("user", "limit_usertest", "id", $user_id, "select");
        return is_array($u) && intval($u['limit_usertest'] ?? 0) > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/** نسخه 2.2.9: ستون is_hidden محصول وجود دارد؟ (بدون ساختن) */
function botProductHiddenColumnExists()
{
    global $pdo;
    if (array_key_exists('__prod_hidden_col', $GLOBALS)) {
        return $GLOBALS['__prod_hidden_col'];
    }
    $ok = false;
    try {
        $st = $pdo->query("SHOW COLUMNS FROM product LIKE 'is_hidden'");
        $ok = ($st && $st->fetch()) ? true : false;
    } catch (Throwable $e) {
        $ok = false;
    }
    $GLOBALS['__prod_hidden_col'] = $ok;
    return $ok;
}

/** نسخه 2.2.9: ساخت ستون is_hidden (فقط اضافه کردن، پیش‌فرض ۰ = نمایش) */
function botEnsureProductHiddenColumn()
{
    global $pdo;
    if (botProductHiddenColumnExists()) {
        return true;
    }
    try {
        $pdo->exec("ALTER TABLE product ADD is_hidden TINYINT(1) NOT NULL DEFAULT 0");
    } catch (Throwable $e) {
        error_log('ensure is_hidden: ' . $e->getMessage());
    }
    unset($GLOBALS['__prod_hidden_col']);
    return botProductHiddenColumnExists();
}

/** شرط SQL برای نمایش فقط محصولات غیرمخفی به کاربر (اگر ستون نباشد، خالی) */
function botProductVisibleSql()
{
    return botProductHiddenColumnExists() ? " AND (is_hidden IS NULL OR is_hidden = 0) " : '';
}

function botProductIsHidden($code)
{
    if (!botProductHiddenColumnExists()) {
        return false;
    }
    $p = function_exists('shopGetProductByCode') ? shopGetProductByCode($code) : null;
    return is_array($p) && intval($p['is_hidden'] ?? 0) === 1;
}

/** تعداد رسیدهای در انتظار تأیید */
function botCountWaitingReceipts()
{
    global $pdo;
    try {
        $st = $pdo->query("SELECT COUNT(*) FROM Payment_report WHERE payment_Status = 'waiting'");
        return $st ? intval($st->fetchColumn()) : 0;
    } catch (Throwable $e) {
        return 0;
    }
}

/** نسخه 2.2.9: خلاصه بالای صفحه مالی */
function buildFinanceSummaryText()
{
    $card = '';
    $card_on = false;
    $digi_on = false;
    $auto_on = false;
    $min = 0;
    $max = 0;
    try {
        $r = select("PaySetting", "ValuePay", "NamePay", "CartDescription", "select");
        $card = is_array($r) ? trim(strval($r['ValuePay'] ?? '')) : '';
        $r = select("PaySetting", "ValuePay", "NamePay", "Cartstatus", "select");
        $card_on = is_array($r) && strval($r['ValuePay'] ?? '') === 'oncard';
        $r = select("PaySetting", "ValuePay", "NamePay", "digistatus", "select");
        $digi_on = is_array($r) && strval($r['ValuePay'] ?? '') === 'ondigi';
        $auto_on = function_exists('isAutomaticCartConfirmEnabled') && isAutomaticCartConfirmEnabled();
        if (function_exists('getDepositLimits')) {
            $lim = getDepositLimits();
            $min = intval($lim['min'] ?? 0);
            $max = intval($lim['max'] ?? 0);
        }
    } catch (Throwable $e) {}
    $wait = botCountWaitingReceipts();
    if ($card === '' || $card === '0') {
        $card_disp = '❗️ ثبت نشده';
    } else {
        if (mb_strlen($card) > 200) {
            $card = mb_substr($card, 0, 200) . '…';
        }
        $card_disp = "<code>" . htmlspecialchars($card, ENT_QUOTES, 'UTF-8') . "</code>";
    }
    $on = '✅ روشن';
    $off = '❌ خاموش';
    return "💳 <b>مالی و پرداخت</b>\n\n"
        . "💳 کارت به کارت: <b>" . ($card_on ? $on : $off) . "</b>\n"
        . ((function_exists('botGetCardList') && count(botGetCardList()) > 1) ? ("🔢 کارت‌ها: <b>" . count(botGetCardList()) . "</b> عدد (نوبتی)\n") : ("🔢 کارت فعلی: " . $card_disp . "\n"))
        . "🏦 واریز به شبا: <b>" . ((function_exists('isShebaPaymentEnabled') && isShebaPaymentEnabled()) ? $on : $off) . "</b>\n"
        . "💎 کریپتو: <b>" . ($digi_on ? $on : $off) . "</b>\n"
        . "🤖 تأیید خودکار رسید: <b>" . ($auto_on ? $on : $off) . "</b>\n"
        . "💰 حداقل واریز: <b>" . number_format($min) . "</b> تومان | حداکثر: <b>" . number_format($max) . "</b> تومان\n"
        . "🧾 رسیدهای در انتظار: <b>" . number_format($wait) . "</b>\n\n"
        . "برای تغییر، یکی از گزینه‌ها را بزنید.";
}

/** نسخه 2.3.3: نگهداری پیام‌های رسید نزد ادمین‌ها، تا بعد از تأیید/رد همه ویرایش شوند */
function botEnsureReceiptMsgsTable()
{
    global $pdo;
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS receipt_msgs (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            id_order VARCHAR(64) NOT NULL,
            chat_id VARCHAR(64) NOT NULL,
            message_id BIGINT NOT NULL,
            kind VARCHAR(10) NOT NULL DEFAULT 'photo',
            caption TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
            INDEX (id_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_bin");
        $ok = true;
    } catch (Throwable $e) {
        error_log('receipt_msgs table: ' . $e->getMessage());
        $ok = false;
    }
    return $ok;
}

function botSaveReceiptMsgs($order, $msgs, $kind = 'photo', $caption = '')
{
    global $pdo;
    if (!is_array($msgs) || !$msgs || !botEnsureReceiptMsgsTable()) {
        return;
    }
    try {
        $st = $pdo->prepare("INSERT INTO receipt_msgs (id_order, chat_id, message_id, kind, caption) VALUES (?, ?, ?, ?, ?)");
        foreach ($msgs as $chat => $mid) {
            if (intval($mid) > 0) {
                $st->execute([strval($order), strval($chat), intval($mid), $kind === 'text' ? 'text' : 'photo', strval($caption)]);
            }
        }
    } catch (Throwable $e) {
        error_log('receipt_msgs save: ' . $e->getMessage());
    }
}

/**
 * همه نسخه‌های پیام رسید را ویرایش کن (وضعیت + برداشتن دکمه‌های تأیید/رد).
 * $skip_chat/$skip_mid: پیامی که خود ادمین روی آن کلیک کرده (جدا ویرایش می‌شود).
 */
/** نسخه 2.6.29: خطای «پیام قابل ویرایش نیست» یا «پیام پیدا نشد» از تلگرام */
function botTgCantEdit($res)
{
    if (!is_array($res) || !empty($res['ok'])) {
        return false;
    }
    $d = strtolower(strval($res['description'] ?? ''));
    return $d !== '' && (strpos($d, "can't be edited") !== false || strpos($d, 'message to edit not found') !== false);
}

function botMarkReceiptMsgs($order, $note, $skip_chat = 0, $skip_mid = 0, $uid = 0, $style = '', $header = '')
{
    global $pdo;
    if (!botEnsureReceiptMsgsTable()) {
        return 0;
    }
    try {
        $st = $pdo->prepare("SELECT * FROM receipt_msgs WHERE id_order = ?");
        $st->execute([strval($order)]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return 0;
    }
    // نسخه 2.4.5: دکمه رنگی (style) + خط بالای وضعیت
    $__btn = ['text' => $note, 'callback_data' => 'none'];
    if ($style !== '') {
        $__btn['style'] = $style;
    }
    $rows_kb = [[$__btn]];
    if (intval($uid) > 0) {
        $rows_kb[] = [['text' => '👤 اطلاعات کاربر', 'callback_data' => 'userinfo_pay_' . intval($uid)]];
    }
    $kb = json_encode(['inline_keyboard' => $rows_kb], JSON_UNESCAPED_UNICODE);
    $rows_plain = $rows_kb;
    unset($rows_plain[0][0]['style']);
    $kb_plain = json_encode(['inline_keyboard' => $rows_plain], JSON_UNESCAPED_UNICODE);
    // نسخه 2.6.40: اگر خط بالا (header) داریم، متن دکمه دوباره در متن تکرار نشود
    $__stamp = $header !== ''
        ? '<b>' . htmlspecialchars($header, ENT_QUOTES, 'UTF-8') . '</b>'
        : '<b>' . htmlspecialchars($note, ENT_QUOTES, 'UTF-8') . '</b>';
    $done = 0;
    foreach ($rows as $r) {
        $chat = strval($r['chat_id']);
        $mid = intval($r['message_id']);
        if ($mid <= 0 || ($chat === strval($skip_chat) && $mid === intval($skip_mid))) {
            continue;
        }
        $cap = strval($r['caption'] ?? '');
        // نسخه 2.6.57: بعد از تأیید/رد، خط «در صورت صحت رسید، تأیید کنید.» از رسید حذف شود
        $cap = rtrim(preg_replace('/\n*در صورت صحت رسید،?\s*تأیید کنید\.?\s*$/u', '', $cap));
        $max = ($r['kind'] === 'text') ? 4000 : 1000;
        $new = $cap !== '' ? ($cap . "\n\n" . $__stamp) : '';
        $ok = false;
        if ($new !== '' && mb_strlen($new) <= $max) {
            $res = ($r['kind'] === 'text')
                ? telegram('editMessageText', ['chat_id' => $chat, 'message_id' => $mid, 'text' => $new, 'parse_mode' => 'HTML', 'reply_markup' => $kb, 'disable_web_page_preview' => true])
                : telegram('editMessageCaption', ['chat_id' => $chat, 'message_id' => $mid, 'caption' => $new, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
            $ok = is_array($res) && !empty($res['ok']);
            // نسخه 2.6.29: پیامی که تلگرام اجازه ویرایشش را نمی‌دهد (پاک‌شده/فورواردی/قدیمی) → تلاش دوباره بیفایده است
            if (!$ok && botTgCantEdit($res)) {
                $done++;
                continue;
            }
            if (!$ok && $style !== '') {
                // اگر تلگرام style را نپذیرفت، بدون رنگ
                $res = ($r['kind'] === 'text')
                    ? telegram('editMessageText', ['chat_id' => $chat, 'message_id' => $mid, 'text' => $new, 'parse_mode' => 'HTML', 'reply_markup' => $kb_plain, 'disable_web_page_preview' => true])
                    : telegram('editMessageCaption', ['chat_id' => $chat, 'message_id' => $mid, 'caption' => $new, 'parse_mode' => 'HTML', 'reply_markup' => $kb_plain]);
                $ok = is_array($res) && !empty($res['ok']);
            }
        }
        if (!$ok) {
            // متن بلند بود یا ویرایش نشد → فقط دکمه‌ها عوض شوند
            $res = telegram('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $mid, 'reply_markup' => $kb]);
            if (!(is_array($res) && !empty($res['ok'])) && $style !== '' && !botTgCantEdit($res)) {
                telegram('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $mid, 'reply_markup' => $kb_plain]);
            }
        }
        $done++;
    }
    try {
        $pdo->prepare("DELETE FROM receipt_msgs WHERE id_order = ?")->execute([strval($order)]);
    } catch (Throwable $e) {
    }
    return $done;
}

/** نسخه 2.4.0: پاک‌سازی ردیف‌های قدیمی receipt_msgs (رسیدهای بررسی‌شده یا قدیمی‌تر از ۷ روز) */
function botCleanupReceiptMsgs()
{
    global $pdo;
    if (!function_exists('botEnsureReceiptMsgsTable') || !botEnsureReceiptMsgsTable()) {
        return 0;
    }
    $n = 0;
    try {
        // رسیدهایی که دیگر در انتظار نیستند یا گزارششان پاک شده
        $n += intval($pdo->exec("DELETE r FROM receipt_msgs r LEFT JOIN Payment_report p ON p.id_order = r.id_order WHERE p.id_order IS NULL OR p.payment_Status != 'waiting'"));
        // رسیدهای در انتظار که بیش از ۷ روز از ثبتشان گذشته
        $n += intval($pdo->exec("DELETE r FROM receipt_msgs r JOIN Payment_report p ON p.id_order = r.id_order WHERE COALESCE(STR_TO_DATE(p.`time`, '%Y/%m/%d %H:%i:%s'), STR_TO_DATE(p.`time`, '%Y-%m-%d %H:%i:%s')) < (NOW() - INTERVAL 7 DAY)"));
    } catch (Throwable $e) {
        error_log('receipt_msgs cleanup: ' . $e->getMessage());
    }
    return $n;
}

/** نسخه 2.3.3: صفحه شیشه‌ای حداقل/حداکثر واریز */
function buildDepositLimitsPage($prefix = '')
{
    $lim = getDepositLimits();
    $t = ($prefix !== '' ? $prefix . "\n\n" : '')
        . "💰 <b>حداقل / حداکثر واریز</b>\n\n"
        . "🔻 حداقل: <b>" . number_format(intval($lim['min'])) . "</b> تومان\n"
        . "🔺 حداکثر: <b>" . number_format(intval($lim['max'])) . "</b> تومان\n\n"
        . "این محدوده برای افزایش موجودی و کسری خرید/تمدید اعمال می‌شود.";
    $kb = json_encode(['inline_keyboard' => [
        [['text' => '✏️ تغییر حداقل', 'callback_data' => 'dep_set_min'], ['text' => '✏️ تغییر حداکثر', 'callback_data' => 'dep_set_max']],
        [['text' => '↩️ بازگشت به مالی', 'callback_data' => 'finance_menu_back']],
    ]], JSON_UNESCAPED_UNICODE);
    return [$t, $kb];
}

/** نسخه 2.3.2: لیست کارت‌ها (JSON در PaySetting.card_list)؛ اگر خالی بود همان CartDescription قدیمی */
function botGetCardList()
{
    $list = [];
    try {
        $raw = function_exists('getPaySettingValue') ? strval(getPaySettingValue('card_list', '')) : '';
        if ($raw !== '') {
            $j = json_decode($raw, true);
            if (is_array($j)) {
                foreach ($j as $c) {
                    $c = trim(strval($c));
                    if ($c !== '') {
                        $list[] = $c;
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $list = [];
    }
    if (!$list) {
        $r = select("PaySetting", "ValuePay", "NamePay", "CartDescription", "select");
        $d = is_array($r) ? trim(strval($r['ValuePay'] ?? '')) : '';
        if ($d !== '') {
            $list[] = $d;
        }
    }
    return $list;
}

/** ذخیره لیست کارت‌ها + همگام‌سازی CartDescription با کارت اول (برای سازگاری) */
function botSaveCardList(array $list)
{
    $clean = [];
    foreach ($list as $c) {
        $c = trim(strval($c));
        if ($c !== '') {
            $clean[] = $c;
        }
    }
    if (function_exists('ensurePaySetting')) {
        ensurePaySetting('card_list', '');
    }
    update("PaySetting", "ValuePay", json_encode(array_values($clean), JSON_UNESCAPED_UNICODE), "NamePay", "card_list");
    if (function_exists('botAdminActionReport')) {
        botAdminActionReport('تغییر کارت‌های مقصد', '💳 تعداد کارت: <b>' . count($clean) . '</b>' . ($clean ? "\n" . implode('، ', array_map('botMaskTail', $clean)) : ''));
    }
    if ($clean) {
        update("PaySetting", "ValuePay", $clean[0], "NamePay", "CartDescription");
    }
    return $clean;
}

function botEnsureCardShownTable()
{
    global $pdo;
    static $done = false;
    if ($done) {
        return true;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS card_shown (
            id_user VARCHAR(64) NOT NULL PRIMARY KEY,
            card TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
            ts INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_bin");
        $done = true;
    } catch (Throwable $e) {
        error_log('card_shown table: ' . $e->getMessage());
    }
    return $done;
}

/** نسخه 2.3.2: انتخاب کارت برای کاربر (چرخشی اگر بیش از یک کارت باشد) */
function botPickCardForUser($user_id)
{
    global $pdo;
    $list = botGetCardList();
    $n = count($list);
    if ($n === 0) {
        return '';
    }
    if ($n === 1) {
        return $list[0];
    }
    $idx = intval(getPaySettingValue('card_rr_idx', '0'));
    if ($idx < 0) {
        $idx = 0;
    }
    $pick = $list[$idx % $n];
    if (function_exists('setPaySettingValue')) {
        setPaySettingValue('card_rr_idx', strval(($idx + 1) % 1000000));
    }
    if (botEnsureCardShownTable()) {
        try {
            $st = $pdo->prepare("INSERT INTO card_shown (id_user, card, ts) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE card = VALUES(card), ts = VALUES(ts)");
            $st->execute([strval($user_id), $pick, time()]);
        } catch (Throwable $e) {
            error_log('card_shown save: ' . $e->getMessage());
        }
    }
    return $pick;
}

/** کارتی که آخرین بار به کاربر نشان داده شد (فقط وقتی چند کارت فعال است) */
function botGetCardShownForUser($user_id)
{
    global $pdo;
    if (count(botGetCardList()) <= 1) {
        return '';
    }
    if (!botEnsureCardShownTable()) {
        return '';
    }
    try {
        $st = $pdo->prepare("SELECT card FROM card_shown WHERE id_user = ? LIMIT 1");
        $st->execute([strval($user_id)]);
        $v = $st->fetchColumn();
        return $v === false ? '' : strval($v);
    } catch (Throwable $e) {
        return '';
    }
}

/** نسخه 2.3.2: دلیل‌های آماده رد رسید */
function botRejectReasons()
{
    return [
        1 => 'مبلغ واریزی با مبلغ فاکتور یکسان نیست.',
        2 => 'این رسید تکراری است و قبلاً ثبت شده.',
        3 => 'رسید ناخوانا یا ناقص است؛ عکس واضح و کامل بفرستید.',
        4 => 'واریزی به حساب ما نرسیده است.',
        5 => 'رسید مربوط به کارت/حساب ما نیست.',
    ];
}

/** نسخه 2.3.0: تبدیل ارقام فارسی/عربی به انگلیسی */
function botNormalizeDigits($t)
{
    $t = strval($t);
    $fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
    $en = ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'];
    return str_replace($fa, $en, $t);
}

/** شماره کارت ۱۶ رقمی داخل متن (با فاصله/خط تیره هم) — خالی اگر نبود */
function botExtractCardNumber($t)
{
    $t = botNormalizeDigits($t);
    if (preg_match('/(?<!\d)(\d{4})[\s\-]?(\d{4})[\s\-]?(\d{4})[\s\-]?(\d{4})(?!\d)/u', $t, $m)) {
        return $m[1] . $m[2] . $m[3] . $m[4];
    }
    return '';
}

/** اعتبار رقم کنترل کارت (Luhn) */
function botCardLuhnOk($n)
{
    $n = strval($n);
    if (!preg_match('/^\d{16}$/', $n)) {
        return false;
    }
    $sum = 0;
    for ($i = 0; $i < 16; $i++) {
        $d = intval($n[$i]);
        if ($i % 2 === 0) {
            $d *= 2;
            if ($d > 9) {
                $d -= 9;
            }
        }
        $sum += $d;
    }
    return $sum % 10 === 0;
}

/** شماره شبا داخل متن → IR + ۲۴ رقم (خالی اگر نبود) */
function botExtractSheba($t)
{
    $t = strtoupper(botNormalizeDigits($t));
    $t2 = preg_replace('/[\s\-]+/u', '', $t);
    if (preg_match('/IR(\d{24})(?!\d)/', $t2, $m)) {
        return 'IR' . $m[1];
    }
    if (preg_match('/(?<!\d)(\d{24})(?!\d)/', $t2, $m)) {
        return 'IR' . $m[1];
    }
    return '';
}

/** اعتبار رقم کنترل شبا (IBAN mod 97) */
function botShebaChecksumOk($iban)
{
    $iban = strtoupper(strval($iban));
    if (!preg_match('/^IR\d{24}$/', $iban)) {
        return false;
    }
    // I=18 , R=27
    $r = substr($iban, 4) . '1827' . substr($iban, 2, 2);
    $mod = 0;
    $len = strlen($r);
    for ($i = 0; $i < $len; $i++) {
        $mod = ($mod * 10 + intval($r[$i])) % 97;
    }
    return $mod === 1;
}

/** پرداخت شبا روشن است و شبای معتبر ثبت شده؟ */
function isShebaPaymentEnabled()
{
    if (!function_exists('getPaySettingValue')) {
        return false;
    }
    if (strval(getPaySettingValue('shebastatus', 'offsheba')) !== 'onsheba') {
        return false;
    }
    return botExtractSheba(getPaySettingValue('ShebaDescription', '')) !== '';
}

/** نسخه 2.3.2: صفحه شیشه‌ای تنظیم کارت به کارت (چند کارت) */
function buildCardSettingsPage()
{
    $r = select("PaySetting", "ValuePay", "NamePay", "Cartstatus", "select");
    $on = is_array($r) && strval($r['ValuePay'] ?? '') === 'oncard';
    $list = botGetCardList();
    $n = count($list);
    $t = "💳 <b>تنظیم کارت به کارت</b>\n\n"
        . "🔌 وضعیت: <b>" . ($on ? '✅ روشن' : '❌ خاموش') . "</b>\n"
        . "🔢 تعداد کارت: <b>{$n}</b>" . ($n > 1 ? " (به نوبت به کاربران نشان داده می‌شوند)" : '') . "\n\n";
    $kb = ['inline_keyboard' => []];
    if ($n === 0) {
        $t .= "❗️ هنوز کارتی ثبت نشده.";
    }
    foreach ($list as $i => $c) {
        $cn = botExtractCardNumber($c);
        $t .= ($i + 1) . ") <code>" . htmlspecialchars($c, ENT_QUOTES, 'UTF-8') . "</code>\n";
        if ($cn === '') {
            $t .= "   ⚠️ شماره ۱۶ رقمی پیدا نشد؛ دکمه کپی نمایش داده نمی‌شود.\n";
        } elseif (!botCardLuhnOk($cn)) {
            $t .= "   ⚠️ رقم کنترل این کارت درست نیست؛ دوباره چک کنید.\n";
        }
        $label = $cn !== '' ? ('💳 ' . substr($cn, 0, 4) . '…' . substr($cn, -4)) : ('💳 کارت ' . ($i + 1));
        $kb['inline_keyboard'][] = [
            ['text' => '🗑', 'callback_data' => 'fin_card_del_' . $i],
            ['text' => $label, 'callback_data' => 'adm_noop'],
        ];
    }
    if ($n < 10) {
        $kb['inline_keyboard'][] = [['text' => '➕ افزودن کارت', 'callback_data' => 'fin_card_edit']];
    }
    $kb['inline_keyboard'][] = [['text' => '♻️ جایگزینی همه با یک کارت', 'callback_data' => 'fin_card_replace']];
    $kb['inline_keyboard'][] = [['text' => '↩️ بازگشت به مالی', 'callback_data' => 'finance_menu_back']];
    return [$t, json_encode($kb, JSON_UNESCAPED_UNICODE)];
}

/** نسخه 2.3.0: صفحه شیشه‌ای تنظیم شبا */
function buildShebaSettingsPage()
{
    if (function_exists('ensurePaySetting')) {
        ensurePaySetting('shebastatus', 'offsheba');
        ensurePaySetting('ShebaDescription', '');
    }
    $txt = trim(strval(getPaySettingValue('ShebaDescription', '')));
    $on = strval(getPaySettingValue('shebastatus', 'offsheba')) === 'onsheba';
    $sh = botExtractSheba($txt);
    $t = "🏦 <b>تنظیم واریز به شبا</b>\n\n"
        . "🔌 وضعیت: <b>" . ($on ? '✅ روشن' : '❌ خاموش') . "</b>\n\n"
        . "📝 متنی که به کاربر نشان داده می‌شود:\n"
        . ($txt !== '' ? "<code>" . htmlspecialchars($txt, ENT_QUOTES, 'UTF-8') . "</code>" : '❗️ ثبت نشده') . "\n\n"
        . ($sh !== '' ? "🔢 شبا: <code>{$sh}</code>" : "⚠️ هنوز شبای معتبری ثبت نشده؛ تا ثبت نشود این روش به کاربر نشان داده نمی‌شود.") . "\n\n"
        . "ℹ️ روشن/خاموش کردن از ردیف «🏦 واریز به شبا» در صفحه مالی است.\n"
        . "ℹ️ اگر «🤖 تأیید خودکار رسید» روشن باشد، رسیدهای شبا هم مثل کارت به کارت خودکار تأیید می‌شوند.";
    $kb = json_encode(['inline_keyboard' => [
        [['text' => '✏️ تغییر شماره شبا', 'callback_data' => 'fin_sheba_edit']],
        [['text' => '↩️ بازگشت به مالی', 'callback_data' => 'finance_menu_back']],
    ]], JSON_UNESCAPED_UNICODE);
    return [$t, $kb];
}

function botShortfallLine($amount)
{
    $amount = intval($amount);
    if ($amount <= 0) {
        return '';
    }
    return "\n\n💳 کسری: <b>" . number_format($amount) . "</b> تومان";
}

/** نسخه 2.2.4: دکمه‌های زیر پیام «موجودی شارژ شد» */
function botAfterDepositKeyboard()
{
    global $textbotlang;
    try {
        $t = function_exists('botLoadMenuTexts') ? botLoadMenuTexts() : [];
        $st = select("setting", "*");
        $row = [];
        if (!(is_array($st) && isset($st['status_buy']) && strval($st['status_buy']) === '0')) {
            $row[] = ['text' => (strval($t['text_sell'] ?? '') !== '' ? $t['text_sell'] : ($textbotlang['users']['buybtn'] ?? '🛒 خرید اشتراک')), 'callback_data' => 'goto_buy'];
        }
        $row[] = ['text' => (strval($t['text_Purchased_services'] ?? '') !== '' ? $t['text_Purchased_services'] : '🛍 سرویس‌های من'), 'callback_data' => 'goto_services'];
        return json_encode(['inline_keyboard' => [$row]], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        return null;
    }
}

/** نسخه 2.2.4: اگر متن رسید ذخیره‌شده همان پیش‌فرض قدیمی است، به املای «تأیید» به‌روز شود */
function botMigrateEditableDefaults()
{
    global $textbotlang;
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $new = strval($textbotlang['users']['Balance']['Send-receipt'] ?? '');
        if ($new === '') {
            return;
        }
        // نسخه 2.3.4: پیش‌فرض‌های قدیمی → متن جدید (فقط اگر ادمین متن را عوض نکرده باشد)
        $__nl = 'اگر تا یک ساعت تأیید نشد، به پشتیبانی پیام دهید.';
        $__legacy = [
            str_replace($__nl, 'فقط در صورت عدم تأیید تا یک ساعت، به پشتیبانی پیام بدید.', $new),
            str_replace($__nl, 'فقط در صورت عدم تایید تا یک ساعت، به پشتیبانی پیام بدید.', $new),
        ];
        $cur = select("textbot", "text", "id_text", "msg_receipt_sent", "select");
        if (is_array($cur) && strval($cur['text'] ?? '') !== $new && in_array(strval($cur['text'] ?? ''), $__legacy, true)) {
            update("textbot", "text", $new, "id_text", "msg_receipt_sent");
        }
    } catch (Throwable $e) {
    }
}
function savedata($type, $namefiled, $valuefiled)
{
    global $from_id;
    if ($type == "clear") {
        $datauser = [];
        $datauser[$namefiled] = $valuefiled;
        $data = json_encode($datauser);
        update("user", "Processing_value", $data, "id", $from_id);
    } elseif ($type == "save") {
        $userdata = select("user", "*", "id", $from_id, "select");
        $dataperevieos = json_decode($userdata['Processing_value'], true);
        $dataperevieos[$namefiled] = $valuefiled;
        update("user", "Processing_value", json_encode($dataperevieos), "id", $from_id);
    }
}
function sanitizeUserName($string)
{
    $forbiddenCharacters = ["'", "\"", "<", ">", "--", "#", ";", "\\", "%", "(", ")"];
    return str_replace($forbiddenCharacters, "", $string);
}
function checktelegramip()
{

    $telegram_ip_ranges = [
        ['lower' => '149.154.160.0', 'upper' => '149.154.175.255'],
        ['lower' => '91.108.4.0', 'upper' => '91.108.7.255']
    ];
    $ip_dec = (float) sprintf("%u", ip2long($_SERVER['REMOTE_ADDR']));
    $ok = false;
    foreach ($telegram_ip_ranges as $telegram_ip_range)
        if (!$ok) {
            $lower_dec = (float) sprintf("%u", ip2long($telegram_ip_range['lower']));
            $upper_dec = (float) sprintf("%u", ip2long($telegram_ip_range['upper']));
            if ($ip_dec >= $lower_dec and $ip_dec <= $upper_dec)
                $ok = true;
        }
    return $ok;

}
function generateAuthStr($length = 10)
{
    $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    return substr(str_shuffle(str_repeat($characters, ceil($length / strlen($characters)))), 0, $length);
}
function channel($id_channel)
{
    global $from_id, $APIKEY;
    $channel_link = array();
    if(!$id_channel)return [];
    $response = telegram('getChatMember', [
        "chat_id" => "@$id_channel",
        "user_id" => $from_id,
    ]);
    // telegram() ممکن است false برگرداند (timeout/SSL)
    if (is_array($response) && !empty($response['ok'])) {
        $status = $response['result']['status'] ?? '';
        if (!in_array($status, ['member', 'creator', 'administrator'])) {
            $channel_link[] = $id_channel;
        }
    }
    if (count($channel_link) == 0) {
        return [];
    } else {
        return $channel_link;
    }
}


/** پکیج‌های افزایش موجودی: [{id, amount, discount, title}] */
/** نسخه 2.6.106: قابلیت مشتری وفادار - تخفیف خودکار بر اساس تعداد سرویس فعال کاربر (پیشفرض خاموش) */
function ensureLoyaltySettings()
{
    ensurePaySetting('loyalty_enabled', '0');
    ensurePaySetting('loyalty_tiers', json_encode([
        ['min_services' => 5, 'percent' => 3],
        ['min_services' => 25, 'percent' => 5],
        ['min_services' => 50, 'percent' => 7],
        ['min_services' => 100, 'percent' => 10],
    ], JSON_UNESCAPED_UNICODE));
    // نسخه 2.6.134: مهاجرت خودکار - اصلاح/افزودن سطوح برای نصبهایی که قبلاً مقادیر قدیمی (3 سطح) ذخیره کرده بودند
    $__raw = getPaySettingValue('loyalty_tiers', '[]');
    $__list = json_decode($__raw, true);
    if (is_array($__list) && count($__list) !== 4) {
        update("PaySetting", "ValuePay", json_encode([
            ['min_services' => 5, 'percent' => 3],
            ['min_services' => 25, 'percent' => 5],
            ['min_services' => 50, 'percent' => 7],
            ['min_services' => 100, 'percent' => 10],
        ], JSON_UNESCAPED_UNICODE), "NamePay", "loyalty_tiers");
    }
}

function isLoyaltyEnabled()
{
    ensureLoyaltySettings();
    return strval(getPaySettingValue('loyalty_enabled', '0')) === '1';
}

/** لیست سطوح وفاداری: هرکدام {min_services, percent} - مرتبشده صعودی بر اساس min_services */
function getLoyaltyTiers()
{
    ensureLoyaltySettings();
    $raw = getPaySettingValue('loyalty_tiers', '[]');
    $list = json_decode($raw, true);
    if (!is_array($list)) {
        return [];
    }
    $out = [];
    foreach ($list as $row) {
        if (!is_array($row)) {
            continue;
        }
        $min = intval($row['min_services'] ?? 0);
        $pct = floatval($row['percent'] ?? 0);
        if ($min <= 0 || $pct <= 0) {
            continue;
        }
        if ($pct > 90) {
            $pct = 90;
        }
        $out[] = ['min_services' => $min, 'percent' => $pct];
    }
    usort($out, function ($a, $b) {
        return $a['min_services'] <=> $b['min_services'];
    });
    return $out;
}

/**
 * نسخه 2.6.125: تعداد کاربران هر سطح وفاداری - یک کوئری SQL برای شمارش سرویس فعال هر کاربر، سپس گروهبندی بر اساس آستانهها
 * خروجی: آرایهای با همان اندیس سطوح getLoyaltyTiers، هرکدام ['min_services'=>.., 'percent'=>.., 'count'=>N]
 */
function getLoyaltyTierUserCounts()
{
    global $pdo;
    $tiers = getLoyaltyTiers();
    if (empty($tiers)) {
        return [];
    }
    $counts = array_fill(0, count($tiers), 0);
    try {
        $st = $pdo->query("SELECT id_user, COUNT(*) AS cnt FROM invoice WHERE (status = 'active' OR status = 'sendedwarn' OR Status = 'active' OR Status = 'sendedwarn') GROUP BY id_user");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $active = intval($row['cnt'] ?? 0);
            $matchIndex = -1;
            foreach ($tiers as $i => $t) {
                if ($active >= $t['min_services']) {
                    $matchIndex = $i;
                }
            }
            if ($matchIndex >= 0) {
                $counts[$matchIndex]++;
            }
        }
    } catch (Throwable $e) {
        error_log('getLoyaltyTierUserCounts: ' . $e->getMessage());
    }
    $out = [];
    foreach ($tiers as $i => $t) {
        $out[] = ['min_services' => $t['min_services'], 'percent' => $t['percent'], 'count' => $counts[$i]];
    }
    return $out;
}

/**
 * نسخه 2.6.125: لیست کاربران یک سطح خاص وفاداری (حداکثر 50 نفر برای جلوگیری از پیام خیلی طولانی)
 * خروجی: آرایهای از ['id'=>.., 'username'=>.., 'active'=>N]
 */
function getLoyaltyTierUserList($tierIndex, $limit = 50)
{
    global $pdo;
    $tiers = getLoyaltyTiers();
    if (!isset($tiers[$tierIndex])) {
        return [];
    }
    $minReq = intval($tiers[$tierIndex]['min_services']);
    // سقف این سطح: آستانهٔ سطح بعدی (اگر بود)، وگرنه بدون سقف
    $maxExclusive = isset($tiers[$tierIndex + 1]) ? intval($tiers[$tierIndex + 1]['min_services']) : null;
    $out = [];
    try {
        $st = $pdo->query("SELECT id_user, COUNT(*) AS cnt FROM invoice WHERE (status = 'active' OR status = 'sendedwarn' OR Status = 'active' OR Status = 'sendedwarn') GROUP BY id_user HAVING cnt >= {$minReq}" . ($maxExclusive !== null ? " AND cnt < {$maxExclusive}" : "") . " ORDER BY cnt DESC LIMIT " . intval($limit));
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $uid = intval($row['id_user'] ?? 0);
            $u = select("user", "*", "id", $uid, "select");
            $uname = is_array($u) ? strval($u['username'] ?? '') : '';
            $out[] = ['id' => $uid, 'username' => $uname, 'active' => intval($row['cnt'] ?? 0)];
        }
    } catch (Throwable $e) {
        error_log('getLoyaltyTierUserList: ' . $e->getMessage());
    }
    return $out;
}

function saveLoyaltyTiers(array $tiers)
{
    $clean = [];
    foreach ($tiers as $row) {
        if (!is_array($row)) {
            continue;
        }
        $min = intval($row['min_services'] ?? 0);
        $pct = floatval($row['percent'] ?? 0);
        if ($min <= 0 || $pct <= 0) {
            continue;
        }
        if ($pct > 90) {
            $pct = 90;
        }
        $clean[] = ['min_services' => $min, 'percent' => $pct];
    }
    usort($clean, function ($a, $b) {
        return $a['min_services'] <=> $b['min_services'];
    });
    update("PaySetting", "ValuePay", json_encode($clean, JSON_UNESCAPED_UNICODE), "NamePay", "loyalty_tiers");
}

/**
 * درصد تخفیف وفاداری کاربر (0 اگر قابلیت خاموش است یا واجد شرایط هیچ سطحی نیست).
 * بالاترین سطحی که کاربر واجد شرایطش است انتخاب میشود (نه جمع همه سطوح).
 */
function getUserLoyaltyDiscountPercent($uid)
{
    if (!isLoyaltyEnabled()) {
        return 0.0;
    }
    $uid = intval($uid);
    if ($uid <= 0) {
        return 0.0;
    }
    $tiers = getLoyaltyTiers();
    if (empty($tiers)) {
        return 0.0;
    }
    $active = function_exists('countUserTrulyActiveServices') ? intval(countUserTrulyActiveServices($uid)) : 0;
    $percent = 0.0;
    foreach ($tiers as $t) {
        if ($active >= $t['min_services']) {
            $percent = floatval($t['percent']); // چون tiers صعودی مرتب است، آخرین match بالاترین سطح است
        }
    }
    return $percent;
}

/** نسخه 2.6.109: صفحه مدیریت سطوح وفاداری در ادمین */
function buildLoyaltyAdminKeyboard()
{
    $on = isLoyaltyEnabled();
    $st = $on ? '✅ روشن' : '❌ خاموش';
    $tiers = getLoyaltyTiers();
    // نسخه 2.6.125: تعداد کاربر هر سطح + دکمه لیست کاربران
    $tiersWithCount = $on ? getLoyaltyTierUserCounts() : [];
    $rows = [];
    $rows[] = [['text' => $st, 'callback_data' => 'loyaltyadm_toggle']];
    foreach ($tiers as $i => $t) {
        $label = botLoyaltyTierLabel($i);
        // نسخه 2.6.128: جداکننده قبل از هر سطح، با نام همان سطحی که زیرش میآید
        $rows[] = [array_merge(['text' => "➖➖ {$label} ➖➖", 'callback_data' => 'adm_noop'], (!function_exists('botButtonColorsOn') || botButtonColorsOn()) ? ['style' => 'primary'] : [])];
        $pct_s = rtrim(rtrim(number_format($t['percent'], 2, '.', ''), '0'), '.');
        $cnt = isset($tiersWithCount[$i]['count']) ? intval($tiersWithCount[$i]['count']) : null;
        $cnt_btn_s = $cnt !== null ? " ({$cnt} کاربر)" : '';
        $rows[] = [['text' => "حداقل {$t['min_services']} سرویس فعال — {$pct_s}٪ تخفیف", 'callback_data' => 'adm_noop']];
        $rows[] = [
            ['text' => '✏️ تعداد سرویس', 'callback_data' => "loyaltyadm_set_min_{$i}"],
            ['text' => '✏️ درصد تخفیف', 'callback_data' => "loyaltyadm_set_pct_{$i}"],
        ];
        $rows[] = [
            ['text' => "👥 لیست کاربران این سطح{$cnt_btn_s}", 'callback_data' => "loyaltyadm_users_{$i}"],
        ];
    }
    $rows[] = [['text' => '↩️ بازگشت به مالی', 'callback_data' => 'finance_menu_back']];
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

function botLoyaltyAdminText()
{
    $on = isLoyaltyEnabled();
    $t = "🎖 <b>تنظیمات مشتری وفادار</b>\n\nوضعیت: " . ($on ? '✅ روشن' : '❌ خاموش');
    $t .= "\n\nهر سطح بر اساس تعداد سرویس فعال کاربر فعال میشود. با دکمههای پایین هر سطح، تعداد سرویس یا درصد تخفیف را تغییر دهید.";
    if (!$on) {
        $t .= "\n\n⚠️ قابلیت خاموش است — این تنظیمات تا روشن شدن اثری ندارند.";
    }
    return $t;
}

/** نام + ایموجی سطح بر اساس ترتیب (۱م برنزی، ۲م نقره ‌ای، ۳م طلایی، بعدی ویژه) - نسخه 2.6.107 */
function botLoyaltyTierLabel($index)
{
    $labels = ['🥉 برنزی', '🥈 نقره ‌ای', '🥇 طلایی', '💎 پلاتینیوم'];
    if ($index >= 0 && $index < count($labels)) {
        return $labels[$index];
    }
    return '💎 ویژه';
}

/**
 * اطلاعات سطح وفاداری فعلی کاربر: ['label' => '🥉 برنزی', 'percent' => 5.0] یا null
 * اگر قابلیت خاموش باشد یا کاربر واجد شرایط هیچ سطحی نباشد null برمیگرداند.
 */
function getUserLoyaltyTierInfo($uid)
{
    if (!isLoyaltyEnabled()) {
        return null;
    }
    $uid = intval($uid);
    if ($uid <= 0) {
        return null;
    }
    $tiers = getLoyaltyTiers();
    if (empty($tiers)) {
        return null;
    }
    $active = function_exists('countUserTrulyActiveServices') ? intval(countUserTrulyActiveServices($uid)) : 0;
    $matchIndex = -1;
    foreach ($tiers as $i => $t) {
        if ($active >= $t['min_services']) {
            $matchIndex = $i; // tiers صعودی مرتبند، آخرین match بالاترین سطح است
        }
    }
    $__next = null;
    $__nextIndex = $matchIndex + 1;
    if (isset($tiers[$__nextIndex])) {
        $__next = [
            'label' => botLoyaltyTierLabel($__nextIndex),
            'percent' => floatval($tiers[$__nextIndex]['percent']),
            'remaining' => max(0, intval($tiers[$__nextIndex]['min_services']) - $active),
        ];
    }
    if ($matchIndex < 0) {
        return ($__next !== null) ? ['label' => null, 'percent' => 0.0, 'next' => $__next] : null;
    }
    return [
        'label' => botLoyaltyTierLabel($matchIndex),
        'percent' => floatval($tiers[$matchIndex]['percent']),
        'next' => $__next,
    ];
}

/** خط «سطح شما: ...» برای صفحه مشخصات کاربری - خالی اگر قابلیت خاموش یا کاربر واجد شرایط نباشد */
function botLoyaltyAccountLine($uid, $forAdmin = false)
{
    $info = getUserLoyaltyTierInfo($uid);
    if ($info === null) {
        return '';
    }
    $__who = $forAdmin ? 'کاربر' : 'شما';
    $__next_line = '';
    if (!$forAdmin && !empty($info['next'])) {
        $__n = $info['next'];
        $__n_pct_s = rtrim(rtrim(number_format($__n['percent'], 2, '.', ''), '0'), '.');
        $__next_line = "\nتا سطح {$__n['label']} ({$__n_pct_s}٪ تخفیف)، {$__n['remaining']} سرویس فعال دیگر نیاز دارید.";
    }
    if ($info['label'] === null) {
        return $__next_line !== '' ? "\n\n🎖" . $__next_line : '';
    }
    $pct_s = rtrim(rtrim(number_format($info['percent'], 2, '.', ''), '0'), '.');
    // نسخه 2.6.121: در گزارشهای ادمین/کانال «سطح وفاداری کاربر» نوشته شود، نه «سطح وفاداری شما»
    return "\n\n🎖 سطح وفاداری {$__who}: <b>{$info['label']}</b> ({$pct_s}٪ تخفیف){$__next_line}";
}

/** خط «سطح شما: X - Y% تخفیف داری» برای صفحه خرید/تمدید - خالی اگر قابلیت خاموش یا کاربر واجد شرایط نباشد */
function botLoyaltyBuyLine($uid)
{
    $info = getUserLoyaltyTierInfo($uid);
    if ($info === null || $info['label'] === null) {
        return '';
    }
    $pct_s = rtrim(rtrim(number_format($info['percent'], 2, '.', ''), '0'), '.');
    return "\n\n🎖 سطح شما: <b>{$info['label']}</b> — {$pct_s}٪ تخفیف داری";
}

/**
 * قیمت را با تخفیف وفاداری کاربر محاسبه میکند، سپس به نزدیکترین مضرب 500 تومان رند میکند.
 * اگر قابلیت خاموش باشد یا کاربر واجد شرایط نباشد، همان قیمت اصلی برمیگردد (بدون رند).
 */
function applyLoyaltyDiscount($uid, $price)
{
    $price = intval($price);
    if ($price <= 0) {
        return $price;
    }
    $pct = getUserLoyaltyDiscountPercent($uid);
    if ($pct <= 0) {
        return $price;
    }
    $discounted = intval(floor($price * (1 - ($pct / 100))));
    $discounted = max(0, $discounted);
    // نسخه 2.6.136: رند به نزدیکترین مضرب 1000 تومان
    $rounded = intval(round($discounted / 1000) * 1000);
    return max(0, $rounded);
}

function getBalancePackages()
{
    ensurePaySetting('balance_packages', '[]');
    $raw = getPaySettingValue('balance_packages', '[]');
    $list = json_decode($raw, true);
    if (!is_array($list)) {
        return [];
    }
    $out = [];
    foreach ($list as $row) {
        if (!is_array($row) || empty($row['id'])) {
            continue;
        }
        $amount = intval($row['amount'] ?? 0);
        $discount = floatval($row['discount'] ?? 0);
        if ($amount <= 0) {
            continue;
        }
        if ($discount < 0) {
            $discount = 0;
        }
        if ($discount > 90) {
            $discount = 90;
        }
        $out[] = [
            'id' => strval($row['id']),
            'amount' => $amount,
            'discount' => $discount,
            'title' => strval($row['title'] ?? ''),
        ];
    }
    return $out;
}

function saveBalancePackages(array $list)
{
    ensurePaySetting('balance_packages', '[]');
    update("PaySetting", "ValuePay", json_encode(array_values($list), JSON_UNESCAPED_UNICODE), "NamePay", "balance_packages");
}

function getBalancePackageById($id)
{
    foreach (getBalancePackages() as $p) {
        if ($p['id'] === strval($id)) {
            return $p;
        }
    }
    return null;
}

/** مبلغ پرداختی پکیج پس از تخفیف */
function getBalancePackagePayAmount($amount, $discount)
{
    $amount = floatval($amount);
    $discount = floatval($discount);
    if ($discount < 0) {
        $discount = 0;
    }
    if ($discount > 90) {
        $discount = 90;
    }
    return max(1, intval(round($amount * (100.0 - $discount) / 100.0)));
}

/** مبلغ اعتبار نهایی که باید به کیف پول اضافه شود */


/**
 * ارسال مجدد رسیدهای payment_Status=waiting برای ادمین
 * @return array{ok:bool,count:int,msg:string}
 */
function resendWaitingPaymentReceipts($admin_id, $limit = 40)
{
    global $pdo, $textbotlang, $username;
    $admin_id = intval($admin_id);
    $limit = max(1, min(80, intval($limit)));
    if ($admin_id <= 0) {
        return ['ok' => false, 'count' => 0, 'msg' => 'ادمین نامعتبر'];
    }
    try {
        $st = $pdo->prepare("SELECT * FROM Payment_report WHERE payment_Status = 'waiting' ORDER BY id ASC LIMIT " . intval($limit));
        $st->execute();
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return ['ok' => false, 'count' => 0, 'msg' => 'خطا در خواندن دیتابیس: ' . $e->getMessage()];
    }
    if (!$rows) {
        return ['ok' => true, 'count' => 0, 'msg' => 'هیچ رسید در انتظار تأییدی نیست.'];
    }
    $sent = 0;
    foreach ($rows as $pr) {
        if (!is_array($pr)) {
            continue;
        }
        $order = strval($pr['id_order'] ?? '');
        $uid = intval($pr['id_user'] ?? 0);
        $price = intval($pr['price'] ?? 0);
        $price_fmt = number_format($price);
        $method = strval($pr['Payment_Method'] ?? 'cart to cart');
        $time = strval($pr['time'] ?? '-');
        $invoice = strval($pr['invoice'] ?? '');
        $u = select("user", "*", "id", $uid, "select");
        $uname = '';
        if (is_array($u) && !empty($u['username'])) {
            $uname = '@' . $u['username'];
        }
        $active_svc = function_exists('countUserTrulyActiveServices') ? countUserTrulyActiveServices($uid) : 0;
        $desc = function_exists('describePaymentReport') ? describePaymentReport($pr) : null;
        $type_line = is_array($desc) ? strval($desc['type_label'] ?? 'پرداخت') : 'پرداخت';
        $method_lbl = is_array($desc) ? strval($desc['method_label'] ?? $method) : $method;
        $credit_fmt = is_array($desc) ? strval($desc['credit_fmt'] ?? $price_fmt) : $price_fmt;

        $text = "🧾 <b>رسید در انتظار تأیید</b> (ارسال مجدد)\n\n"
            . "💰 مبلغ رسید: <b>{$price_fmt}</b> تومان\n"
            . "💎 اعتبار: <b>{$credit_fmt}</b> تومان\n"
            . "👤 کاربر: <a href=\"tg://user?id={$uid}\">{$uid}</a>"
            . ($uname !== '' ? " ({$uname})" : '') . "\n"
            . "📦 سرویس فعال: <b>{$active_svc}</b>\n"
            . "🔖 کد: <code>{$order}</code>\n"
            . "💳 روش: {$method_lbl}\n"
            . "🕐 زمان: <code>{$time}</code>\n"
            . "📌 {$type_line}";

        $kb = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => ($textbotlang['users']['Balance']['Confirmpaying'] ?? '✅ تأیید'), 'callback_data' => "Confirm_pay_{$order}"],
                    ['text' => ($textbotlang['users']['Balance']['reject_pay'] ?? '❌ رد'), 'callback_data' => "reject_pay_{$order}"],
                ],
                [
                    ['text' => '👤 اطلاعات کاربر', 'callback_data' => "userinfo_pay_{$uid}"],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE);

        try {
            $__rs = sendmessage($admin_id, $text, $kb, 'HTML');
            if (function_exists('botSaveReceiptMsgs') && is_array($__rs) && isset($__rs['result']['message_id'])) {
                botSaveReceiptMsgs($order, [$admin_id => intval($__rs['result']['message_id'])], 'text', $text);
            }
            $sent++;
            // کمی فاصله برای جلوگیری از flood تلگرام
            if ($sent % 5 === 0) {
                usleep(300000);
            }
        } catch (Throwable $e) {
            error_log('resendWaitingPaymentReceipts: ' . $e->getMessage());
        }
    }
    return [
        'ok' => true,
        'count' => $sent,
        'msg' => "✅ تعداد <b>{$sent}</b> رسید در انتظار تأیید دوباره ارسال شد.",
    ];
}

function describePaymentReport($Payment_report)
{
    $method_raw = strval($Payment_report['Payment_Method'] ?? 'cart to cart');
    $method_low = mb_strtolower($method_raw);
    if ($method_low === 'crypto' || strpos($method_low, 'crypto') !== false || strpos($method_low, 'iranpay') !== false || strpos($method_low, 'currency') !== false) {
        $method_label = '🪙 کریپتو';
    } elseif ($method_low === 'sheba') {
        $method_label = '🏦 شبا';
    } else {
        $method_label = '💳 کارت‌به‌کارت';
    }
    $invoice = strval($Payment_report['invoice'] ?? '');
    $parts = explode('|', $invoice);
    $type_label = 'افزایش موجودی (مبلغ دلخواه)';
    $pay_amount = intval($Payment_report['price'] ?? 0);
    $credit_amount = $pay_amount;
    $is_package = false;
    if (($parts[0] ?? '') === 'balpkg' && isset($parts[1]) && intval($parts[1]) > 0) {
        $is_package = true;
        $credit_amount = intval($parts[1]);
        $disc = 0;
        if ($pay_amount > 0 && $credit_amount > $pay_amount) {
            $disc = round((1 - ($pay_amount / $credit_amount)) * 100, 1);
        }
        $type_label = '🎁 پکیج افزایش موجودی';
        if ($disc > 0) {
            $type_label .= " (تخفیف {$disc}٪)";
        }
    } elseif (($parts[0] ?? '') === 'getconfigafterpay') {
        $uname = $parts[1] ?? '-';
        $type_label = "🛒 پرداخت برای خرید سرویس\n   └ نام کاربری سرویس: <code>{$uname}</code>";
    } elseif (($parts[0] ?? '') === 'extendafterpay') {
        // نسخه 2.6.69: رسید تمدید دیگر «افزایش موجودی» نوشته نمیشود
        $uname = htmlspecialchars(strval($parts[1] ?? '-'), ENT_QUOTES, 'UTF-8');
        $type_label = "🔄 پرداخت برای تمدید سرویس\n   └ نام کاربری سرویس: <code>{$uname}</code>";
        $dc = trim(strval($parts[4] ?? ''));
        if ($dc !== '') {
            $type_label .= "\n   └ کد تخفیف: <code>" . htmlspecialchars($dc, ENT_QUOTES, 'UTF-8') . "</code>";
        }
    } elseif (($parts[0] ?? '') === 'reseller_volume') {
        $type_label = "📦 خرید حجم پنل نمایندگی";
    }
    if (function_exists('getPaymentCreditAmount')) {
        $credit_amount = intval(getPaymentCreditAmount($Payment_report));
    }
    return [
        'method_label' => $method_label,
        'type_label' => $type_label,
        'pay_amount' => $pay_amount,
        'credit_amount' => $credit_amount,
        'pay_fmt' => number_format($pay_amount),
        'credit_fmt' => number_format($credit_amount),
        'is_package' => $is_package,
    ];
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


/**
 * تعداد سرویس‌های فعال/نمایش‌داده‌شده کاربر در «سرویس‌های من»
 */
function countUserActiveServices($user_id)
{
    global $pdo;
    $user_id = intval($user_id);
    if ($user_id <= 0) {
        return 0;
    }
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = ? AND (status = 'active' OR status = 'end_of_time' OR status = 'end_of_volume' OR status = 'sendedwarn' OR Status = 'active' OR Status = 'end_of_time' OR Status = 'end_of_volume' OR Status = 'sendedwarn')");
        $st->execute([$user_id]);
        return intval($st->fetchColumn());
    } catch (Throwable $e) {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = ? AND status = 'active'");
            $st->execute([$user_id]);
            return intval($st->fetchColumn());
        } catch (Throwable $e2) {
            return 0;
        }
    }
}

/**
 * نسخه 2.6.112: سرویسهای واقعاً فعال (active یا sendedwarn - که طبق چرخهٔ وضعیت ربات یعنی فعال با اخطار نزدیک به پایان)
 * بدون end_of_time/end_of_volume (منقضیشده). مخصوص معیار سطح وفاداری.
 * از countUserActiveServices جدا است تا روی 9 مصرفکنندهٔ دیگر آن اثر نگذارد.
 */
function countUserTrulyActiveServices($user_id)
{
    global $pdo;
    $user_id = intval($user_id);
    if ($user_id <= 0) {
        return 0;
    }
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = ? AND (status = 'active' OR status = 'sendedwarn' OR Status = 'active' OR Status = 'sendedwarn')");
        $st->execute([$user_id]);
        return intval($st->fetchColumn());
    } catch (Throwable $e) {
        return 0;
    }
}



/**
 * لیست روش‌های پرداخت فعال (کارت / کریپتو)
 * @return array [['id'=>'cart_to_offline','label'=>...], ...]
 */

/**
 * کیبورد اطلاعات سرویس: زمان و حجم (بدون دکمه‌های اضافه)
 */
function serviceInfoKeyboard($time_label, $volume_label, $with_buy = false)
{
    global $datatextbot, $textbotlang;
    $time_label = strval($time_label);
    $volume_label = strval($volume_label);
    $rows = [
        [
            ['text' => $time_label, 'callback_data' => 'svc_info_noop'],
            ['text' => '⏳ زمان اشتراک', 'callback_data' => 'svc_info_noop'],
        ],
        [
            ['text' => $volume_label, 'callback_data' => 'svc_info_noop'],
            ['text' => '🌐 حجم سرویس', 'callback_data' => 'svc_info_noop'],
        ],
    ];
    // نسخه 2.2.3: زیر پیام اکانت تست دکمه خرید (اگر خرید روشن باشد)
    global $setting;
    $__buy_on = !(is_array($setting) && isset($setting['status_buy']) && strval($setting['status_buy']) === '0');
    // نسخه 2.5.7: کپی لینک اشتراک با یک لمس
    global $dataoutput;
    $__cl = is_array($dataoutput ?? null) ? trim(strval($dataoutput['subscription_url'] ?? '')) : '';
    if ($__cl !== '' && preg_match('~^https?://~i', $__cl) && strlen($__cl) <= 256) {
        $rows[] = [['text' => '📋 کپی لینک اشتراک', 'copy_text' => ['text' => $__cl]]];
    }
    // نسخه 2.5.0: دکمه راهنمای اتصال زیر پیام ساخت سرویس/اکانت تست
    // نسخه 2.6.51: راهنمای اتصال + سرویس‌های من در یک ردیف
    $rows[] = [
        // نسخه 2.6.53: زیر پیام ساخت سرویس «راهنمای اتصال» آبی و «سرویس‌های من» بی‌رنگ
        array_merge(['text' => '📖 راهنمای اتصال', 'callback_data' => 'guide_menu'], (!function_exists('botButtonColorsOn') || botButtonColorsOn()) ? ['style' => 'primary'] : []),
        ['text' => '🛍 سرویس‌های من', 'callback_data' => 'goto_services_c'],
    ];
    if ($with_buy && $__buy_on) {
        $lbl = strval($datatextbot['text_sell'] ?? '');
        if ($lbl === '') {
            $lbl = $textbotlang['users']['buybtn'] ?? '🛒 خرید اشتراک';
        }
        $rows[] = [['text' => $lbl, 'callback_data' => 'buy_fromtest']];
    }
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

function getActivePaymentMethods()
{
    global $textbotlang;
    $methods = [];
    $card = select("PaySetting", "ValuePay", "NamePay", 'Cartstatus', "select");
    $card_v = is_array($card) ? ($card['ValuePay'] ?? '') : '';
    if ($card_v === 'oncard') {
        $methods[] = [
            'id' => 'cart_to_offline',
            'label' => $textbotlang['users']['moeny']['cart_to_Cart_btn'] ?? '💳 کارت به کارت',
        ];
    }
    // نسخه 2.3.0: واریز به شبا
    if (function_exists('isShebaPaymentEnabled') && isShebaPaymentEnabled()) {
        $methods[] = [
            'id' => 'sheba_offline',
            'label' => '🏦 واریز به شبا (پایا/ساتنا)',
        ];
    }
    $digi = select("PaySetting", "ValuePay", "NamePay", 'digistatus', "select");
    $digi_v = is_array($digi) ? ($digi['ValuePay'] ?? '') : '';
    if ($digi_v === 'ondigi') {
        $label = function_exists('getCurrencyPaymentButtonText')
            ? getCurrencyPaymentButtonText()
            : ($textbotlang['users']['moeny']['currency_rial_gateway'] ?? '💎 کریپتو');
        $methods[] = [
            'id' => 'iranpay',
            'label' => $label,
        ];
    }
    return $methods;
}

/**
 * کیبورد انتخاب روش پرداخت بر اساس درگاه‌های روشن
 */
function buildPaymentMethodsKeyboard()
{
    global $textbotlang;
    $kb = ['inline_keyboard' => []];
    foreach (getActivePaymentMethods() as $m) {
        $kb['inline_keyboard'][] = [
            ['text' => $m['label'], 'callback_data' => $m['id']],
        ];
    }
    $kb['inline_keyboard'][] = [
        ['text' => $textbotlang['users']['closelist'] ?? '❌ بستن', 'callback_data' => 'closelist'],
    ];
    return json_encode($kb);
}

/**
 * اجرای مستقیم یک روش پرداخت (کارت یا کریپتو)
 */

/**
 * جزئیات مبلغ قابل پرداخت وقتی کمبود موجودی (ریسلر و مشابه)
 * برای نمایش زیر/بالای فاکتور کارت یا کریپتو
 */
function buildPaymentAmountContextNote($user)
{
    if (!is_array($user)) {
        return '';
    }
    $tow = strval($user['Processing_value_tow'] ?? '');
    $pay = intval($user['Processing_value'] ?? 0);
    $bal = intval($user['Balance'] ?? 0);
    if ($pay <= 0) {
        return '';
    }
    // خرید حجم پنل ریسلر با کمبود موجودی
    if (strpos($tow, 'reseller_volume|') === 0) {
        $parts = explode('|', $tow);
        $plan_id = intval($parts[1] ?? 0);
        $admin = trim(strval($parts[2] ?? ''));
        $plan_price = 0;
        $vol_lbl = '';
        if ($plan_id > 0) {
            if (!function_exists('resellerGetPlan')) {
                $f = __DIR__ . '/reseller_volume.php';
                if (is_file($f)) {
                    require_once $f;
                }
            }
            if (function_exists('resellerGetPlan')) {
                $pl = resellerGetPlan($plan_id);
                if ($pl) {
                    $plan_price = intval($pl['price'] ?? 0);
                    $gb = intval($pl['volume_gb'] ?? 0);
                    $vol_lbl = function_exists('formatResellerVolumeLabel')
                        ? formatResellerVolumeLabel($gb)
                        : (number_format($gb) . ' گیگ');
                }
            }
        }
        if ($plan_price <= 0) {
            $plan_price = $bal + $pay; // تقریب
        }
        $lines = ["📦 <b>جزئیات پرداخت — خرید حجم پنل</b>"];
        if ($vol_lbl !== '') {
            $lines[] = "📊 حجم: <b>{$vol_lbl}</b>";
        }
        if ($admin !== '') {
            $lines[] = "👤 ادمین پنل: <code>" . htmlspecialchars($admin, ENT_QUOTES, 'UTF-8') . "</code>";
        } elseif (function_exists('getUserPanelAdminUsernames')) {
            $all = getUserPanelAdminUsernames(intval($user['id'] ?? 0));
            if ($all) {
                $lines[] = "👤 ادمین(های) پنل: <code>" . htmlspecialchars(implode(', ', $all), ENT_QUOTES, 'UTF-8') . "</code>";
            }
        }
        $lines[] = "💵 مبلغ کل پلن: <b>" . number_format($plan_price) . "</b> تومان";
        $lines[] = "💰 موجودی فعلی: <b>" . number_format($bal) . "</b> تومان";
        $lines[] = "💳 مبلغ قابل پرداخت: <b>" . number_format($pay) . "</b> تومان";
        $lines[] = "";
        return implode("\n", $lines);
    }
    return '';
}

function executePaymentMethod($from_id, $method_id, $message_id = null)
{
    global $textbotlang, $keyboard, $backuser, $setting, $user;

    $user = select("user", "*", "id", $from_id, "select");
    if (!is_array($user)) {
        return false;
    }
    $message_id = $message_id ? intval($message_id) : 0;

    if ($method_id === 'cart_to_offline') {
        $PaySetting = select("PaySetting", "ValuePay", "NamePay", "CartDescription", "select");
        $PaySetting = is_array($PaySetting) ? ($PaySetting['ValuePay'] ?? '') : '';
        // نسخه 2.3.2: چند کارت → به نوبت
        if (function_exists('botPickCardForUser')) {
            $__picked = botPickCardForUser($from_id);
            if ($__picked !== '') {
                $PaySetting = $__picked;
            }
        }
        $amount_toman = intval($user['Processing_value'] ?? 0);
        $amount_rial = $amount_toman * 10;
        $Processing_value = number_format($amount_toman);
        $Processing_rial = number_format($amount_rial);
        $textcart = sprintf($textbotlang['users']['moeny']['carttext'], $Processing_value, $Processing_rial, $PaySetting);
        $ctx = function_exists('buildPaymentAmountContextNote') ? buildPaymentAmountContextNote($user) : '';
        if ($ctx !== '') {
            $textcart = $ctx . $textcart;
        }
        preg_match_all('/\d+/', $PaySetting, $Matches);
        // نسخه 2.2.8: فقط شماره کارت ۱۶ رقمی کپی شود (نه شبا یا اعداد دیگر توضیحات)
        $card_number = '';
        if (function_exists('botExtractCardNumber') && botExtractCardNumber($PaySetting) !== '') {
            $card_number = botExtractCardNumber($PaySetting);
        } elseif (!empty($Matches[0]) && strlen(implode('', $Matches[0])) === 16) {
            $card_number = implode('', $Matches[0]);
        }
        if ($card_number !== '') {
            $KEYBOARD = json_encode([
                "inline_keyboard" => [
                    [
                        ['text' => $textbotlang['users']['moeny']['copy_card_number'], 'copy_text' => ['text' => $card_number]],
                        ['text' => $textbotlang['users']['moeny']['copy_price'], 'copy_text' => ['text' => strval($amount_rial)]],
                    ],
                    [
                        ['text' => $textbotlang['users']['backhome'] ?? '🏠 بازگشت به منوی اصلی', 'callback_data' => 'backuser'],
                    ],
                ],
            ]);
        } else {
            $KEYBOARD = json_encode([
                "inline_keyboard" => [
                    [['text' => $textbotlang['users']['backhome'] ?? '🏠 بازگشت به منوی اصلی', 'callback_data' => 'backuser']],
                ],
            ]);
        }
        if ($message_id > 0) {
            Editmessagetext($from_id, $message_id, $textcart, $KEYBOARD);
        } else {
            sendmessage($from_id, $textcart, $KEYBOARD, 'HTML');
        }
        step('cart_to_cart_user', $from_id);
        return true;
    }

    if ($method_id === 'sheba_offline') {
        if (!function_exists('isShebaPaymentEnabled') || !isShebaPaymentEnabled()) {
            $kb_off = json_encode(["inline_keyboard" => [[['text' => $textbotlang['users']['backhome'] ?? '🏠 بازگشت', 'callback_data' => 'backuser']]]]);
            $msg_off = "⛔️ واریز به شبا در حال حاضر فعال نیست. روش دیگری را انتخاب کنید.";
            if ($message_id > 0) {
                Editmessagetext($from_id, $message_id, $msg_off, $kb_off);
            } else {
                sendmessage($from_id, $msg_off, $keyboard, 'HTML');
            }
            step('home', $from_id);
            return false;
        }
        $sheba_txt = trim(strval(getPaySettingValue('ShebaDescription', '')));
        $sheba = botExtractSheba($sheba_txt);
        $amount_toman = intval($user['Processing_value'] ?? 0);
        $amount_rial = $amount_toman * 10;
        $textsheba = "🏦 <b>واریز به شماره شبا</b>\n\n"
            . "💰 مبلغ: <b>" . number_format($amount_toman) . "</b> تومان (" . number_format($amount_rial) . " ریال)\n\n"
            . "🔢 شبا:\n<code>" . htmlspecialchars($sheba_txt, ENT_QUOTES, 'UTF-8') . "</code>\n\n"
            . "⏳ واریز پایا/ساتنا ممکن است چند ساعت طول بکشد.\n"
            . "📸 بعد از واریز، <b>عکس رسید</b> را همینجا ارسال کنید.\n"
            . "⏳ تا تأیید مدیریت صبر کنید.";
        $ctx = function_exists('buildPaymentAmountContextNote') ? buildPaymentAmountContextNote($user) : '';
        if ($ctx !== '') {
            $textsheba = $ctx . $textsheba;
        }
        $KEYBOARD = json_encode([
            "inline_keyboard" => [
                [
                    ['text' => '📋 کپی شماره شبا', 'copy_text' => ['text' => $sheba]],
                    ['text' => $textbotlang['users']['moeny']['copy_price'] ?? '📋 کپی مبلغ (ریال)', 'copy_text' => ['text' => strval($amount_rial)]],
                ],
                [
                    ['text' => $textbotlang['users']['backhome'] ?? '🏠 بازگشت به منوی اصلی', 'callback_data' => 'backuser'],
                ],
            ],
        ]);
        if ($message_id > 0) {
            Editmessagetext($from_id, $message_id, $textsheba, $KEYBOARD);
        } else {
            sendmessage($from_id, $textsheba, $KEYBOARD, 'HTML');
        }
        step('sheba_receipt_user', $from_id);
        return true;
    }

    if ($method_id === 'iranpay') {
        $amount_toman = intval($user['Processing_value'] ?? 0);
        $built = buildCurrencyPaymentText($amount_toman);
        if (!$built['ok']) {
            $err = (($built['error'] ?? '') === 'rate')
                ? ($textbotlang['users']['moeny']['currency_rate_error'] ?? 'خطا در دریافت نرخ')
                : ($textbotlang['users']['moeny']['currency_empty'] ?? 'ارز فعال نیست');
            $kb_err = json_encode([
                "inline_keyboard" => [
                    [['text' => $textbotlang['users']['backhome'] ?? '🏠 بازگشت', 'callback_data' => 'backuser']],
                ],
            ]);
            if ($message_id > 0) {
                Editmessagetext($from_id, $message_id, $err, $kb_err);
            } else {
                sendmessage($from_id, $err, $keyboard, 'HTML');
            }
            step('home', $from_id);
            return false;
        }
        $kb_crypto = json_encode([
            "inline_keyboard" => [
                [['text' => $textbotlang['users']['backhome'] ?? '🏠 بازگشت به منوی اصلی', 'callback_data' => 'backuser']],
            ],
        ]);
        $ctx = function_exists('buildPaymentAmountContextNote') ? buildPaymentAmountContextNote($user) : '';
        $crypto_body = ($ctx !== '' ? $ctx : '') . $built['text'];
        if ($message_id > 0) {
            Editmessagetext($from_id, $message_id, $crypto_body, $kb_crypto);
        } else {
            sendmessage($from_id, $crypto_body, $kb_crypto, 'HTML');
        }
        step('crypto_receipt_user', $from_id);
        return true;
    }
    return false;
}

/**
 * شروع جریان پرداخت:
 * 0 روش → پیام خطا
 * 1 روش → مستقیم همان
 * 2+ → کیبورد انتخاب
 *
 * @param string $intro_text متن راهنما وقتی چند روش هست / کمبود موجودی و ...
 * @return string 'none'|'single'|'multi'
 */
function presentPaymentMethods($from_id, $intro_text = null, $message_id = null)
{
    global $textbotlang, $keyboard;

    $methods = getActivePaymentMethods();
    $n = count($methods);
    $message_id = $message_id ? intval($message_id) : 0;

    if ($n === 0) {
        $msg = $textbotlang['users']['moeny']['no_payment_method']
            ?? "⚠️ در حال حاضر هیچ روش پرداختی فعال نیست.\nلطفاً با پشتیبانی در تماس باشید.";
        $kb_home = json_encode([
            'inline_keyboard' => [
                [['text' => $textbotlang['users']['backhome'] ?? '🏠 بازگشت', 'callback_data' => 'backuser']],
            ],
        ]);
        if ($message_id > 0) {
            Editmessagetext($from_id, $message_id, $msg, $kb_home);
        } else {
            sendmessage($from_id, $msg, $keyboard, 'HTML');
        }
        step('home', $from_id);
        return 'none';
    }

    if ($n === 1) {
        // مستقیم همان روش — جایگزین همان پیام (پیش‌فاکتور)
        executePaymentMethod($from_id, $methods[0]['id'], $message_id > 0 ? $message_id : null);
        return 'single';
    }

    // چند روش → فقط ویرایش همان پیام
    $text = $intro_text;
    if ($text === null || $text === '') {
        $text = $textbotlang['users']['Balance']['selectPatment'] ?? '💵 روش پرداخت خود را انتخاب نمایید';
    }
    $kb = buildPaymentMethodsKeyboard();
    if ($message_id > 0) {
        Editmessagetext($from_id, $message_id, $text, $kb);
    } else {
        sendmessage($from_id, $text, $kb, 'HTML');
    }
    step('get_step_payment', $from_id);
    return 'multi';
}


function buildBalancePackageUserKeyboard()
{
    global $textbotlang;
    $rows = [];
    $packages = getBalancePackages();
    // v2.6.196: دکمه واریز حداقل مبلغ در بالای این منو هم اضافه شود
    $__min_dep = intval(getDepositLimits()['min']);
    if ($__min_dep > 0) {
        $rows[] = [['text' => "\xF0\x9F\x92\xB0\x20\xD9\xBE\xD8\xB1\xD8\xAF\xD8\xA7\xD8\xAE\xD8\xAA\x20\xD8\xAD\xD8\xAF\xD8\xA7\xD9\x82\xD9\x84\x20\xD9\x85\xD8\xA8\xD9\x84\xD8\xBA\x20\xC2\xB7\x20" . number_format($__min_dep) . ' تومان', 'callback_data' => 'dep_min_go']];
    }
    // صفحه اول: فقط مبلغ دلخواه + ورود به لیست پکیج‌ها
    $rows[] = [['text' => $textbotlang['users']['Balance']['custom_amount_btn'] ?? '✍️ مبلغ دلخواه', 'callback_data' => 'balpkg_custom']];
    if (count($packages) > 0) {
        $rows[] = [['text' => $textbotlang['users']['Balance']['packages_btn'] ?? '🎁 پکیج‌های واریزی تخفیف‌دار', 'callback_data' => 'balpkg_list']];
    }
    // v2.6.206: دکمه منوی اصلی حذف شد
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

/** لیست پکیج‌ها (بعد از زدن دکمه پکیج‌های تخفیف‌دار) */
/** نسخه 2.6.31: متن منوی افزایش موجودی با موجودی فعلی */
function botBalanceMenuText($user)
{
    $bal = is_array($user) ? intval($user['Balance'] ?? 0) : 0;
    return "💰 <b>افزایش موجودی</b>\n\n👛 موجودی فعلی: <b>" . number_format($bal) . "</b> تومان\n\nروش افزایش موجودی را انتخاب کنید:";
}

function buildBalancePackageListKeyboard()
{
    global $textbotlang;
    $rows = [];
    foreach (getBalancePackages() as $p) {
        $pay = getBalancePackagePayAmount($p['amount'], $p['discount']);
        $disc = rtrim(rtrim(number_format($p['discount'], 1, '.', ''), '0'), '.');
        // نسخه 2.6.31: «پرداخت ← دریافت» تا معلوم باشد چقدر می‌پردازد و چقدر می‌گیرد
        $label = $p['title'] !== '' ? $p['title'] . ' — ' : '';
        if ($p['discount'] > 0) {
            // نسخه 2.6.35: بدون پرانتز (در متن راستبهچپ تلگرام پرانتز و ایموجی بههم می‌ریخت)
            $label .= "🎁 {$disc}٪ تخفیف | پرداخت " . formatToman($pay) . " ← دریافت " . formatToman($p['amount']);
        } else {
            $label .= "💳 " . formatToman($p['amount']) . " تومان";
        }
        $rows[] = [['text' => $label, 'callback_data' => 'balpkg_' . $p['id']]];
    }
    $rows[] = [['text' => $textbotlang['users']['Balance']['back_to_deposit'] ?? '🔙 بازگشت', 'callback_data' => 'balpkg_menu']];
    $rows[] = [['text' => $textbotlang['users']['backhome'] ?? '🏠 منوی اصلی', 'callback_data' => 'backuser']];
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

function buildBalancePackageAdminKeyboard()
{
    global $textbotlang;
    $rows = [];
    foreach (getBalancePackages() as $p) {
        $disc = rtrim(rtrim(number_format($p['discount'], 1, '.', ''), '0'), '.');
        $rows[] = [[
            'text' => formatToman($p['amount']) . "ت | {$disc}٪ تخفیف",
            'callback_data' => 'balpkgadm_del_' . $p['id'],
        ]];
    }
    $rows[] = [['text' => '➕ افزودن پکیج', 'callback_data' => 'balpkgadm_add']];
    $rows[] = [['text' => '↩️ بازگشت به مالی', 'callback_data' => 'balpkgadm_back']];
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}


/** تنظیمات کرون هوشمند */


/**
 * جدول لاگ تغییرات کیف پول
 */

/**
 * پنل یکپارچه تنظیمات مشارکت در فروش (ادمین)
 */


function buildAdminSettingsSectionText()
{
    // نسخه 2.4.3: خلاصه وضعیت
    $st = select("setting", "*");
    $st = is_array($st) ? $st : [];
    $bot_on = strval($st['Bot_Status'] ?? '1') !== '0';
    $buy_on = strval($st['status_buy'] ?? '1') !== '0';
    $rc = trim(strval($st['Channel_Report'] ?? ''));
    $jr = select('channels', 'link', null, null, 'select');
    $jl = is_array($jr) ? trim(strval($jr['link'] ?? '')) : '';
    $force = strval($st['force_channel'] ?? '1') !== '0';
    $join = ($jl === '') ? '❌ تنظیم نشده' : ('@' . htmlspecialchars($jl, ENT_QUOTES, 'UTF-8') . ($force ? ' (✅ قفل روشن)' : ' (❌ قفل خاموش)'));
    return "⚙️ <b>تنظیمات</b>\n\n"
        . "🤖 ربات: <b>" . ($bot_on ? '✅ روشن' : '❌ خاموش') . "</b>\n"
        . "🛒 خرید سرویس: <b>" . ($buy_on ? '✅ باز' : '❌ بسته') . "</b>\n"
        . "⏱ کرون هوشمند: " . botSmartCronStatusLine() . "\n"
        . "📣 کانال گزارش: " . (($rc !== '' && $rc !== '0') ? '✅ تنظیم شده' : '❌ تنظیم نشده') . "\n"
        . "📢 کانال عضویت: " . $join . "\n\n"
        . "یک بخش را انتخاب کنید:";
}

function buildAdminSettingsInlineKeyboard()
{
    global $textbotlang;
    $rows = [
        [
            ['text' => $textbotlang['Admin']['keyboardadmin']['seetingstatus'] ?? '🎛 روشن/خاموش قابلیت‌ها', 'callback_data' => 'navset_features'],
            ['text' => $textbotlang['Admin']['keyboardadmin']['settingscron'] ?? '⏱ زمان‌بندی‌ها (کرون)', 'callback_data' => 'navset_cron'],
        ],
        [
            ['text' => $textbotlang['Admin']['channel']['channelreport'] ?? '📣 کانال گزارش', 'callback_data' => 'navset_chreport'],
            ['text' => $textbotlang['Admin']['channel']['setting'] ?? '📢 کانال عضویت', 'callback_data' => 'navset_chjoin'],
        ],
        [
            ['text' => $textbotlang['Admin']['keyboardadmin']['affiliate_settings'] ?? '👥 مشارکت در فروش', 'callback_data' => 'navset_aff'],
            ['text' => $textbotlang['Admin']['keyboardadmin']['bot_text_settings'] ?? '📝 تنظیم متن ربات', 'callback_data' => 'navset_btxt'],
        ],
    ];
    // نسخه 2.4.3: دکمه آپدیت فقط برای ادمین اصلی
    global $from_id;
    $__last = [];
    if (!function_exists('isMainBotAdmin') || isMainBotAdmin($from_id ?? 0)) {
        $__upd = ['text' => $textbotlang['Admin']['keyboardadmin']['bot_update'] ?? '🔄 آپدیت ربات', 'callback_data' => 'navset_update'];
        // نسخه 2.6.44: فقط وقتی نسخه جدید روی گیتهاب هست سبز شود
        if (function_exists('botUpdateAvailable') && botUpdateAvailable() && (!function_exists('botButtonColorsOn') || botButtonColorsOn())) {
            $__upd['text'] = '🆕 ' . $__upd['text'];
            $__upd['style'] = 'success';
        }
        $__last[] = $__upd;
    }
    $__last[] = ['text' => $textbotlang['Admin']['keyboardadmin']['db_backup'] ?? '💾 پشتیبان‌گیری', 'callback_data' => 'navset_backup'];
    $rows[] = $__last;
    // نسخه 2.6.27: دکمه رنگی فقط در «روشن/خاموش قابلیت‌ها»؛ سلامت ربات کنار آمار ربات
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

function buildAdminShopInlineKeyboard()
{
    global $textbotlang;
    $vol = $textbotlang['Admin']['managepanel']['keyboardpanel']['setvolume'] ?? '➕ حجم اضافه';
    $codes = $textbotlang['Admin']['keyboardadmin']['codes_section'] ?? '🎟 کد تخفیف';
    $test = $textbotlang['Admin']['keyboardadmin']['test_account_settings'] ?? '🔑 اکانت تست';
    $kb = [
        'inline_keyboard' => [
            [
                ['text' => '📦 مدیریت محصولات', 'callback_data' => 'navshop_prod'],
                ['text' => '📁 دسته‌بندی', 'callback_data' => 'navshop_cat'],
            ],
            [
                ['text' => $vol, 'callback_data' => 'navshop_vol'],
                ['text' => $codes, 'callback_data' => 'navshop_codes'],
            ],
            [
                ['text' => $test, 'callback_data' => 'navshop_test'],
            ],
        ],
    ];
    return json_encode($kb, JSON_UNESCAPED_UNICODE);
}

function botAdmCount($sql)
{
    global $pdo;
    try {
        $st = $pdo->query($sql);
        return $st ? intval($st->fetchColumn()) : 0;
    } catch (Throwable $e) {
        return 0;
    }
}
function buildAdminShopSectionText()
{
    // نسخه 2.4.2: خلاصه عددی فروشگاه
    $prod = botAdmCount("SELECT COUNT(*) FROM product");
    $hid = (function_exists('botProductHiddenColumnExists') && botProductHiddenColumnExists()) ? botAdmCount("SELECT COUNT(*) FROM product WHERE is_hidden = 1") : 0;
    $cat = botAdmCount("SELECT COUNT(*) FROM category");
    $dsc_all = botAdmCount("SELECT COUNT(*) FROM DiscountSell");
    $dsc_act = botAdmCount("SELECT COUNT(*) FROM DiscountSell WHERE CAST(usedDiscount AS SIGNED) < CAST(limitDiscount AS SIGNED)");
    $gift = botAdmCount("SELECT COUNT(*) FROM Discount");
    $st = select("setting", "*");
    $ut_on = !(is_array($st) && isset($st['status_usertest']) && strval($st['status_usertest']) === '0');
    return "🏬 <b>بخش فروشگاه</b>\n\n"
        . "📦 محصولات: <b>" . number_format($prod) . "</b> (نمایش: <b>" . number_format(max(0, $prod - $hid)) . "</b> | مخفی: <b>" . number_format($hid) . "</b>)\n"
        . "📁 دسته‌بندی‌ها: <b>" . number_format($cat) . "</b>\n"
        . "🎟 کد تخفیف: <b>" . number_format($dsc_act) . "</b> فعال از <b>" . number_format($dsc_all) . "</b>\n"
        . "🎁 کد هدیه: <b>" . number_format($gift) . "</b>\n"
        . "🔑 اکانت تست: <b>" . ($ut_on ? '✅ روشن' : '❌ خاموش') . "</b>\n"
        . botFeaturedProductLine()
        . (function_exists('botBestSellerLine') ? botBestSellerLine() : '')
        . (function_exists('botWorstSellerLine') ? botWorstSellerLine() : '') . "\n"
        . "یک بخش را انتخاب کنید:";
}

/** نسخه 2.4.2: شمارنده‌های صفحه مدیریت کاربران */
function botAdminUserCounts()
{
    static $c = null;
    if ($c !== null) {
        return $c;
    }
    $c = [
        'users' => botAdmCount("SELECT COUNT(*) FROM user"),
        'blocked' => botAdmCount("SELECT COUNT(*) FROM user WHERE User_Status = 'block'"),
        // نسخه 2.6.60
        'botblocked' => (function_exists('botEnsureBotBlockedCol') && botEnsureBotBlockedCol()) ? botAdmCount("SELECT COUNT(*) FROM user WHERE bot_blocked = 1") : 0,
        'rcpt' => botAdmCount("SELECT COUNT(*) FROM Payment_report WHERE payment_Status = 'waiting'"),
        'rich' => botAdmCount("SELECT COUNT(*) FROM user WHERE CAST(Balance AS SIGNED) >= 500000"),
    ];
    return $c;
}
function buildAdminUserServicesInlineKeyboard()
{
    global $textbotlang;
    $c = botAdminUserCounts();
    $kb = [
        'inline_keyboard' => [
            [
                // نسخه 2.6.39: متن کوتاهتر و روشنتر (callback همان قبلی)
                ['text' => '🔎 جستجوی سفارش', 'callback_data' => 'navuser_search'],
                ['text' => '🗑 حذف سرویس کاربر', 'callback_data' => 'navuser_del'],
            ],
            [
                ['text' => $textbotlang['Admin']['Balance']['SendBalanceAll'] ?? '👥 شارژ همگانی', 'callback_data' => 'navuser_ball'],
                ['text' => ($textbotlang['Admin']['ManageUser']['list_blocked'] ?? '🚫 مسدود شده‌ها') . ' (' . number_format($c['blocked']) . ')', 'callback_data' => 'navuser_block'],
            ],
            [
                // نسخه 2.6.44: وقتی رسید منتظر هست قرمز
                array_merge(
                    ['text' => ($textbotlang['Admin']['ManageUser']['pending_receipts'] ?? '🧾 رسیدهای تایید نشده') . ' (' . number_format($c['rcpt']) . ')', 'callback_data' => 'navuser_rcpt'],
                    (intval($c['rcpt']) > 0 && (!function_exists('botButtonColorsOn') || botButtonColorsOn())) ? ['style' => 'danger'] : []
                ),
                ['text' => '💰 موجودی بالای 500 هزار (' . number_format($c['rich']) . ')', 'callback_data' => 'navuser_rich'],
            ],
            [
                ['text' => '🔄 بروزرسانی', 'callback_data' => 'nav_user'],
            ],
        ],
    ];
    return json_encode($kb, JSON_UNESCAPED_UNICODE);
}

function buildAdminUserServicesText()
{
    $c = botAdminUserCounts();
    return "👥 <b>مدیریت کاربران</b>\n\n"
        . "👤 کل کاربران: <b>" . number_format($c['users']) . "</b>\n"
        . "🚫 مسدود: <b>" . number_format($c['blocked']) . "</b>\n"
        . "📵 ربات را بلاک کردهاند: <b>" . number_format(intval($c['botblocked'] ?? 0)) . "</b>\n"
        . "🧾 رسید در انتظار تأیید: <b>" . number_format($c['rcpt']) . "</b>\n"
        . "💰 موجودی بالای 500 هزار تومان: <b>" . number_format($c['rich']) . "</b>\n\n"
        . "برای پیدا کردن یک کاربر از «🔍 جستجوی کاربر» در منوی مدیریت استفاده کنید.";
}

function buildAdminBroadcastInlineKeyboard()
{
    global $textbotlang;
    $rows = [[
        ['text' => $textbotlang['Admin']['systemsms']['sendbulkbtn'] ?? '✉️ ارسال همگانی', 'callback_data' => 'navcast_text'],
        ['text' => $textbotlang['Admin']['systemsms']['forwardbulkbtn'] ?? '📤 فوروارد همگانی', 'callback_data' => 'navcast_fwd'],
    ]];
    if (is_file(__DIR__ . '/cron/info')) {
        $rows[] = [['text' => '⏹ توقف ارسال در حال اجرا', 'callback_data' => 'cancel_sendmessage']];
    }
    $rows[] = [
        ['text' => '📋 گزارش آخرین ارسال', 'callback_data' => 'cast_last'],
        ['text' => '🔄 بروزرسانی', 'callback_data' => 'nav_cast'],
    ];
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

function buildAdminBroadcastText()
{
    $t = "📨 <b>ارسال پیام همگانی</b>\n\nمتن، عکس با کپشن یا فوروارد. بعد از پیش‌نمایش، گروه گیرنده‌ها (همه / دارای سرویس فعال / بدون خرید / انقضا تا ۷ روز) را انتخاب می‌کنید.";
    $fi = __DIR__ . '/cron/info';
    if (is_file($fi)) {
        $i = json_decode(strval(@file_get_contents($fi)), true);
        if (is_array($i)) {
            $t .= "\n\n📨 <b>در حال ارسال</b> — " . htmlspecialchars(strval($i['target_label'] ?? 'همه کاربران'), ENT_QUOTES, 'UTF-8')
                . "\n✅ " . number_format(intval($i['sent'] ?? 0)) . " | ❌ " . number_format(intval($i['fail'] ?? 0)) . " از " . number_format(intval($i['total'] ?? 0));
        }
    } else {
        $d = botCastLastData();
        if (is_array($d)) {
            $t .= "\n\n📋 آخرین ارسال: " . botCastFmtTime(intval($d['ended'] ?? 0)) . " — ✅ " . number_format(intval($d['sent'] ?? 0)) . " | ❌ " . number_format(intval($d['fail'] ?? 0));
        }
    }
    return $t;
}

/** نسخه 2.4.2: گیرنده‌های پیام همگانی بر اساس گروه — فقط کاربران فعال (غیر مسدود) */
/** نسخه 2.6.60: ستون «ربات را بلاک کرده» (یک بار ساخته میشود) */
function botEnsureBotBlockedCol()
{
    global $pdo;
    static $done = false;
    if ($done) {
        return true;
    }
    $flag = __DIR__ . '/cron/bot_blocked_col.ok';
    if (is_file($flag)) {
        $done = true;
        return true;
    }
    try {
        $c = $pdo->query("SHOW COLUMNS FROM user LIKE 'bot_blocked'");
        if ($c && $c->rowCount() == 0) {
            $pdo->exec("ALTER TABLE user ADD COLUMN bot_blocked TINYINT NOT NULL DEFAULT 0");
        }
        @file_put_contents($flag, strval(time()));
        $done = true;
        return true;
    } catch (Throwable $e) {
        error_log('bot_blocked col: ' . $e->getMessage());
        return false;
    }
}

/** نسخه 2.6.60: علامت کاربری که ربات را بلاک کرده (1) یا برداشتن علامت (0) */
function botMarkBotBlocked($uid, $flag = 1)
{
    global $pdo;
    $uid = strval($uid);
    if ($uid === '' || !ctype_digit($uid) || !botEnsureBotBlockedCol()) {
        return;
    }
    try {
        $pdo->prepare("UPDATE user SET bot_blocked = ? WHERE id = ? AND bot_blocked <> ?")->execute([intval($flag) ? 1 : 0, $uid, intval($flag) ? 1 : 0]);
    } catch (Throwable $e) {
    }
}

/** نسخه 2.6.60: شناسه کاربرانی که ربات را بلاک کردهاند */
function botBlockedUserIds()
{
    global $pdo;
    $out = [];
    if (!botEnsureBotBlockedCol()) {
        return $out;
    }
    try {
        $st = $pdo->query("SELECT id FROM user WHERE bot_blocked = 1");
        while ($st && ($r = $st->fetch(PDO::FETCH_ASSOC))) {
            $out[strval($r['id'])] = 1;
        }
    } catch (Throwable $e) {
    }
    return $out;
}

function botCastRecipientSets()
{
    global $pdo;
    $out = ['all' => [], 'act' => [], 'nobuy' => [], 'exp7' => [], 'ended' => [], 'bal' => [], 'panel' => []];
    $balpos = [];
    $active = [];
    try {
        // نسخه 2.6.60: کاربرانی که ربات را بلاک کردهاند گیرنده همگانی نباشند
        $__bb = function_exists('botEnsureBotBlockedCol') && botEnsureBotBlockedCol();
        $st = $pdo->query("SELECT id, Balance FROM user WHERE User_Status = 'Active'" . ($__bb ? " AND bot_blocked = 0" : ''));
        while ($st && ($r = $st->fetch(PDO::FETCH_ASSOC))) {
            $active[] = strval($r['id']);
            if (intval($r['Balance'] ?? 0) > 0) {
                $balpos[strval($r['id'])] = 1;
            }
        }
    } catch (Throwable $e) {
        return $out;
    }
    $inv_ok = true;
    $buyers = [];
    $act = [];
    $exp = [];
    $ts = "(CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END)";
    try {
        $st = $pdo->query("SELECT DISTINCT id_user FROM invoice WHERE name_product != 'usertest'");
        while ($st && ($r = $st->fetch(PDO::FETCH_ASSOC))) {
            $buyers[strval($r['id_user'])] = 1;
        }
        $st = $pdo->query("SELECT DISTINCT id_user FROM invoice WHERE (Status = 'active' OR Status = 'sendedwarn') AND name_product != 'usertest'");
        while ($st && ($r = $st->fetch(PDO::FETCH_ASSOC))) {
            $act[strval($r['id_user'])] = 1;
        }
        $st = $pdo->prepare("SELECT DISTINCT id_user FROM invoice WHERE (Status = 'active' OR Status = 'sendedwarn') AND name_product != 'usertest'
            AND CAST(Service_time AS UNSIGNED) > 0 AND {$ts} > 0
            AND ({$ts} + CAST(Service_time AS UNSIGNED) * 86400) BETWEEN ? AND ?");
        $st->execute([time(), time() + 7 * 86400]);
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $exp[strval($r['id_user'])] = 1;
        }
    } catch (Throwable $e) {
        error_log('cast recipients: ' . $e->getMessage());
        $inv_ok = false;
    }
    // نسخه 2.6.65: کاربران دارای پنل نمایندگی (فقط اگر قابلیت روشن باشد)
    $panelers = [];
    if (function_exists('isResellerFeatureEnabled') && isResellerFeatureEnabled()) {
        try {
            $st = $pdo->query("SELECT id FROM user WHERE panel_admin_enabled = 1");
            while ($st && ($r = $st->fetch(PDO::FETCH_ASSOC))) {
                $panelers[strval($r['id'])] = 1;
            }
        } catch (Throwable $e) {
        }
    }
    foreach ($active as $id) {
        $row = ['id' => $id];
        $out['all'][] = $row;
        if (isset($panelers[$id])) {
            $out['panel'][] = $row;
        }
        if (isset($balpos[$id])) {
            $out['bal'][] = $row;
        }
        if (!$inv_ok) {
            continue;
        }
        if (isset($act[$id])) {
            $out['act'][] = $row;
        }
        if (!isset($buyers[$id])) {
            $out['nobuy'][] = $row;
        }
        if (isset($exp[$id])) {
            $out['exp7'][] = $row;
        }
        // نسخه 2.6.6: قبلاً خرید کرده ولی الان سرویس فعالی ندارد
        if (isset($buyers[$id]) && !isset($act[$id])) {
            $out['ended'][] = $row;
        }
    }
    return $out;
}

function botCastFmtTime($t)
{
    $t = intval($t);
    if ($t <= 0) {
        return '-';
    }
    return function_exists('jdate') ? jdate('Y/m/d H:i', $t) : date('Y-m-d H:i', $t);
}

function botCastLastData()
{
    $f = __DIR__ . '/cron/cast_last.json';
    if (!is_file($f)) {
        return null;
    }
    $d = json_decode(strval(@file_get_contents($f)), true);
    return is_array($d) ? $d : null;
}

function botCastSaveLast($info, $status)
{
    if (!is_array($info)) {
        return;
    }
    $d = [
        'status' => $status,
        'type' => strval($info['type'] ?? 'text'),
        'target_label' => strval($info['target_label'] ?? 'همه کاربران'),
        'total' => intval($info['total'] ?? 0),
        'sent' => intval($info['sent'] ?? 0),
        'fail' => intval($info['fail'] ?? 0),
        'started' => intval($info['started'] ?? 0),
        'ended' => time(),
    ];
    @file_put_contents(__DIR__ . '/cron/cast_last.json', json_encode($d, JSON_UNESCAPED_UNICODE));
}

/** کرون بعد از توقف: آمار دسته آخر را به گزارش اضافه می‌کند */
function botCastUpdateCancelled($info)
{
    $d = botCastLastData();
    if (!is_array($d) || !is_array($info) || ($d['status'] ?? '') !== 'cancelled' || intval($d['started'] ?? 0) !== intval($info['started'] ?? -1)) {
        return;
    }
    $d['sent'] = max(intval($d['sent'] ?? 0), intval($info['sent'] ?? 0));
    $d['fail'] = max(intval($d['fail'] ?? 0), intval($info['fail'] ?? 0));
    @file_put_contents(__DIR__ . '/cron/cast_last.json', json_encode($d, JSON_UNESCAPED_UNICODE));
}

function botCastLastText()
{
    $d = botCastLastData();
    if (!is_array($d)) {
        return "📋 <b>گزارش آخرین ارسال همگانی</b>\n\nهنوز گزارشی ثبت نشده است.";
    }
    $types = ['text' => 'متن', 'photo' => 'عکس', 'forward' => 'فوروارد'];
    $tot = intval($d['total'] ?? 0);
    $s = intval($d['sent'] ?? 0);
    $f = intval($d['fail'] ?? 0);
    $rem = max(0, $tot - $s - $f);
    return "📋 <b>گزارش آخرین ارسال همگانی</b>\n\n"
        . "📌 وضعیت: " . ((($d['status'] ?? '') === 'done') ? '✅ کامل ارسال شد' : '⏹ توسط ادمین متوقف شد') . "\n"
        . "📝 نوع: " . ($types[$d['type'] ?? 'text'] ?? 'متن') . "\n"
        . "🎯 گروه: " . htmlspecialchars(strval($d['target_label'] ?? '-'), ENT_QUOTES, 'UTF-8') . "\n"
        . "👥 گیرنده‌ها: <b>" . number_format($tot) . "</b>\n"
        . "✅ ارسال‌شده: <b>" . number_format($s) . "</b>\n"
        . "❌ ناموفق: <b>" . number_format($f) . "</b>\n"
        . ($rem > 0 ? "⏳ ارسال‌نشده: <b>" . number_format($rem) . "</b>\n" : '')
        . "\n🕐 شروع: " . botCastFmtTime(intval($d['started'] ?? 0)) . "\n🏁 پایان: " . botCastFmtTime(intval($d['ended'] ?? 0))
        . "\n\nℹ️ ناموفق‌ها معمولاً کاربرانی هستند که ربات را بلاک کرده‌اند.";
}

/** نسخه 2.4.2: لیست صفحه‌بندی‌شده کاربران مسدود با رفع مسدودی سریع */
function botBlockedListPage($page = 0)
{
    global $pdo;
    $per = 10;
    $total = botAdmCount("SELECT COUNT(*) FROM user WHERE User_Status = 'block'");
    $pages = max(1, intval(ceil($total / $per)));
    $page = max(0, min(intval($page), $pages - 1));
    $back = [['text' => '🔙 بازگشت به مدیریت کاربران', 'callback_data' => 'nav_user']];
    if ($total === 0) {
        return ["✅ هیچ کاربر مسدودی نیست.", json_encode(['inline_keyboard' => [$back]], JSON_UNESCAPED_UNICODE)];
    }
    $rows = [];
    try {
        $st = $pdo->query("SELECT id, username, description_blocking FROM user WHERE User_Status = 'block' ORDER BY id DESC LIMIT " . intval($per) . " OFFSET " . intval($page * $per));
        $rows = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $e) {
    }
    $lines = [];
    $kb = [];
    $i = $page * $per;
    foreach ($rows as $r) {
        $i++;
        $uid = strval($r['id'] ?? '');
        $un = trim(strval($r['username'] ?? ''));
        $un_s = ($un !== '' && $un !== 'none' && $un !== 'NOT_USERNAME') ? '@' . htmlspecialchars($un, ENT_QUOTES, 'UTF-8') : '—';
        $reason = trim(strval($r['description_blocking'] ?? ''));
        if ($reason === '') {
            $reason = '-';
        }
        $reason = htmlspecialchars(function_exists('mb_substr') ? mb_substr($reason, 0, 60) : substr($reason, 0, 60), ENT_QUOTES, 'UTF-8');
        $lines[] = "{$i}. 🆔 <code>" . htmlspecialchars($uid, ENT_QUOTES, 'UTF-8') . "</code> | {$un_s}\n✍️ {$reason}";
        if (ctype_digit($uid)) {
            $kb[] = [['text' => "✅ رفع مسدودی {$i} ({$uid})", 'callback_data' => "blk_ub_{$uid}_{$page}"]];
        }
    }
    $nav = [];
    if ($page > 0) {
        $nav[] = ['text' => '◀️ قبلی', 'callback_data' => 'blk_pg_' . ($page - 1)];
    }
    $nav[] = ['text' => 'صفحه ' . ($page + 1) . ' از ' . $pages, 'callback_data' => 'adm_noop'];
    if ($page < $pages - 1) {
        $nav[] = ['text' => 'بعدی ▶️', 'callback_data' => 'blk_pg_' . ($page + 1)];
    }
    $kb[] = $nav;
    $kb[] = [['text' => '✅ خارج کردن همه از مسدودی', 'callback_data' => 'unblock_all_users_confirm']];
    $kb[] = $back;
    $t = "🚫 <b>کاربران مسدود</b>\nتعداد کل: <b>" . number_format($total) . "</b>\n\n" . implode("\n\n", $lines);
    return [$t, json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE)];
}

function buildAffiliatesAdminPanel()
{
    global $textbotlang;
    $aff = select("affiliates", "*", null, null, "select");
    if (!is_array($aff)) {
        $aff = [];
    }
    $on_lbl = '✅ روشن';
    $off_lbl = '❌ خاموش';
    $sys_on = (($aff['affiliatesstatus'] ?? '') === 'onaffiliates');
    $com_on = (($aff['status_commission'] ?? '') === 'oncommission');
    $gift_on = (($aff['Discount'] ?? '') === 'onDiscountaffiliates');
    $pct = intval($aff['affiliatespercentage'] ?? 0);
    // نسخه 2.6.61: پورسانت تمدید (پیش‌فرض روشن)
    if (function_exists('ensurePaySetting')) {
        ensurePaySetting('aff_renew_commission', '1');
    }
    $renew_on = !function_exists('getPaySettingValue') || strval(getPaySettingValue('aff_renew_commission', '1')) === '1';
    $gift_price = number_format(intval($aff['price_Discount'] ?? 0));
    $has_banner = !empty($aff['id_media']) && $aff['id_media'] !== 'none';

    $text = "👥 <b>تنظیمات مشارکت در فروش</b>\n\n"
        . "از این صفحه همه گزینه‌ها را یک‌جا مدیریت کنید.\n\n"
        . "📊 <b>وضعیت فعلی</b>\n"
        . "• سیستم مشارکت در فروش: " . ($sys_on ? $on_lbl : $off_lbl) . "\n"
        . "• پورسانت بعد از خرید: " . ($com_on ? $on_lbl : $off_lbl) . "\n"
        . "• پورسانت تمدید: " . ($renew_on ? $on_lbl : $off_lbl) . "\n"
        . "• هدیه استارت برای معرف: " . ($gift_on ? $on_lbl : $off_lbl) . "\n"
        . "• درصد پورسانت: <b>{$pct}٪</b>\n"
        . "• مبلغ هدیه استارت: <b>{$gift_price}</b> تومان\n"
        . "• بنر: " . ($has_banner ? '✅ تنظیم شده' : '❌ تنظیم نشده');

    $kb = [
        'inline_keyboard' => [
            [
                ['text' => $sys_on ? $on_lbl : $off_lbl, 'callback_data' => 'affpanel_toggle_system'],
                ['text' => 'سیستم مشارکت در فروش', 'callback_data' => 'affpanel_noop'],
            ],
            [
                ['text' => $com_on ? $on_lbl : $off_lbl, 'callback_data' => 'affpanel_toggle_commission'],
                ['text' => 'پورسانت بعد خرید', 'callback_data' => 'affpanel_noop'],
            ],
            [
                ['text' => $renew_on ? $on_lbl : $off_lbl, 'callback_data' => 'affpanel_toggle_renew'],
                ['text' => 'پورسانت تمدید', 'callback_data' => 'affpanel_noop'],
            ],
            [
                ['text' => $gift_on ? $on_lbl : $off_lbl, 'callback_data' => 'affpanel_toggle_gift'],
                ['text' => 'هدیه استارت معرف', 'callback_data' => 'affpanel_noop'],
            ],
            [
                ['text' => "🧮 درصد پورسانت ({$pct}٪)", 'callback_data' => 'affpanel_set_pct'],
            ],
            [
                ['text' => "🌟 مبلغ هدیه استارت ({$gift_price})", 'callback_data' => 'affpanel_set_giftprice'],
            ],
            [
                ['text' => $has_banner ? '🏞 تغییر بنر مشارکت در فروش' : '🏞 تنظیم بنر مشارکت در فروش', 'callback_data' => 'affpanel_set_banner'],
            ],
            [
                ['text' => '👥 کاربران فعال در طرح', 'callback_data' => 'affpanel_active_users'],
            ],
            [
                ['text' => '🔄 بروزرسانی', 'callback_data' => 'affpanel_refresh'],
                ['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'nav_settings'],
            ],
        ]
    ];
    return [$text, json_encode($kb, JSON_UNESCAPED_UNICODE)];
}


function ensureWalletLog()
{
    global $pdo;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS wallet_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_user BIGINT NOT NULL,
            type VARCHAR(32) NOT NULL,
            amount INT NOT NULL DEFAULT 0,
            balance_after INT DEFAULT NULL,
            detail VARCHAR(500) DEFAULT NULL,
            created_at INT NOT NULL,
            INDEX (id_user),
            INDEX (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Exception $e) {
        error_log('ensureWalletLog: ' . $e->getMessage());
    }
}

/**
 * ثبت تراکنش کیف پول
 * type: deposit | admin_add | admin_low | buy | renew | extra_volume | refund | affiliate
 * amount: همیشه مثبت؛ جهت از روی type مشخص می‌شود
 */
function logWalletTx($id_user, $type, $amount, $balance_after = null, $detail = '')
{
    global $pdo;
    ensureWalletLog();
    $id_user = intval($id_user);
    $amount = abs(intval($amount));
    if ($id_user <= 0 || $amount <= 0) {
        return;
    }
    try {
        $st = $pdo->prepare("INSERT INTO wallet_log (id_user, type, amount, balance_after, detail, created_at) VALUES (?,?,?,?,?,?)");
        $st->execute([
            $id_user,
            strval($type),
            $amount,
            $balance_after !== null ? intval($balance_after) : null,
            mb_substr(strval($detail), 0, 500),
            time()
        ]);
    } catch (Exception $e) {
        if (function_exists('botLogException')) { botLogException($e, 'wallet'); } else { error_log('logWalletTx: ' . $e->getMessage()); }
    }
}


function ensureSalesLedger()
{
    global $pdo;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS sales_ledger (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_user BIGINT NOT NULL,
            username VARCHAR(191) DEFAULT NULL,
            price INT NOT NULL DEFAULT 0,
            sale_type VARCHAR(32) NOT NULL DEFAULT 'buy',
            id_invoice VARCHAR(64) DEFAULT NULL,
            created_at INT NOT NULL,
            INDEX (created_at),
            INDEX (id_user),
            INDEX (sale_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Exception $e) {
        error_log('ensureSalesLedger: ' . $e->getMessage());
    }
}

function recordSale($id_user, $price, $sale_type = 'buy', $username = null, $id_invoice = null)
{
    global $pdo;
    ensureSalesLedger();
    $price = intval($price);
    if ($price <= 0) {
        return;
    }
    // یکسان‌سازی نوع فروش برای جلوگیری از ردیف‌های هم‌معنی با نام متفاوت
    $sale_type = strval($sale_type);
    if ($sale_type === 'extend') {
        $sale_type = 'renew';
    } elseif ($sale_type === 'extra') {
        $sale_type = 'extra_volume';
    }
    try {
        $st = $pdo->prepare("INSERT INTO sales_ledger (id_user, username, price, sale_type, id_invoice, created_at) VALUES (?,?,?,?,?,?)");
        $st->execute([intval($id_user), $username, $price, $sale_type, $id_invoice, time()]);
    } catch (Exception $e) {
        if (function_exists('botLogException')) { botLogException($e, 'sales'); } else { error_log('recordSale: ' . $e->getMessage()); }
    }
}

function salesLedgerSum($since_ts = 0, $until_ts = null)
{
    global $pdo;
    ensureSalesLedger();
    if ($until_ts === null) {
        $until_ts = time() + 10;
    }
    $st = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(price),0) AS sm FROM sales_ledger WHERE created_at > ? AND created_at <= ?");
    $st->execute([intval($since_ts), intval($until_ts)]);
    $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    return ['cnt' => intval($r['cnt'] ?? 0), 'sum' => intval($r['sm'] ?? 0)];
}

function ensureAffiliatesBalanceColumn()
{
    global $pdo;
    try {
        $chk = $pdo->query("SHOW COLUMNS FROM user LIKE 'affiliates_balance'");
        if ($chk && $chk->rowCount() == 0) {
            $pdo->exec("ALTER TABLE user ADD COLUMN affiliates_balance INT NOT NULL DEFAULT 0");
        }
    } catch (Exception $e) {}
}


/**
 * لیست کاربرانی که از مشارکت در فروش پورسانت گرفته‌اند
 * @return array [text, keyboard_json]
 */
function listAffiliatesActiveUsersPanel($page = 0)
{
    global $pdo;
    ensureAffiliatesBalanceColumn();
    $page = max(0, intval($page));
    $per = 15;
    $offset = $page * $per;

    $total = 0;
    $rows = [];
    try {
        $total = intval($pdo->query("SELECT COUNT(*) FROM user WHERE affiliates_balance > 0")->fetchColumn());
        $st = $pdo->prepare(
            "SELECT id, username, Balance, affiliates_balance, affiliates
             FROM user
             WHERE affiliates_balance > 0
             ORDER BY affiliates_balance DESC
             LIMIT " . intval($per) . " OFFSET " . intval($offset)
        );
        $st->execute();
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [
            "❌ خطا در دریافت لیست:\n<code>" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</code>",
            json_encode(['inline_keyboard' => [[['text' => '🔙 بازگشت', 'callback_data' => 'affpanel_refresh']]]], JSON_UNESCAPED_UNICODE),
        ];
    }

    if ($total <= 0) {
        $text = "👥 <b>کاربران فعال در طرح</b>\n\n"
            . "هنوز هیچ کاربری پورسانت دریافت نکرده است.";
        $kb = json_encode([
            'inline_keyboard' => [
                [['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'nav_settings']],
            ],
        ], JSON_UNESCAPED_UNICODE);
        return [$text, $kb];
    }

    $pages = max(1, intval(ceil($total / $per)));
    if ($page >= $pages) {
        $page = $pages - 1;
        $offset = $page * $per;
        $st = $pdo->prepare(
            "SELECT id, username, Balance, affiliates_balance, affiliates
             FROM user
             WHERE affiliates_balance > 0
             ORDER BY affiliates_balance DESC
             LIMIT " . intval($per) . " OFFSET " . intval($offset)
        );
        $st->execute();
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $sum = 0;
    try {
        $sum = intval($pdo->query("SELECT COALESCE(SUM(affiliates_balance),0) FROM user WHERE affiliates_balance > 0")->fetchColumn());
    } catch (Throwable $e) {}

    $text = "👥 <b>کاربران فعال در طرح</b>\n"
        . "کاربرانی که حداقل یک‌بار پورسانت گرفته‌اند.\n\n"
        . "📊 تعداد: <b>" . number_format($total) . "</b> نفر\n"
        . "💰 مجموع پورسانت پرداخت‌شده: <b>" . number_format($sum) . "</b> تومان\n"
        . "📄 صفحه " . ($page + 1) . " از {$pages}\n\n";

    $n = $offset + 1;
    foreach ($rows as $row) {
        $uid = intval($row['id'] ?? 0);
        $uname = trim(strval($row['username'] ?? ''));
        if ($uname === '' || $uname === '0') {
            $uname = '-';
        } else {
            $uname = '@' . ltrim($uname, '@');
        }
        $earned = number_format(intval($row['affiliates_balance'] ?? 0));
        $bal = number_format(intval(str_replace(',', '', strval($row['Balance'] ?? 0))));
        $text .= "{$n}. <code>{$uid}</code> | {$uname}\n"
            . "    🎁 پورسانت: <b>{$earned}</b> ت | 💳 موجودی: {$bal} ت\n";
        $n++;
    }

    $nav = [];
    if ($page > 0) {
        $nav[] = ['text' => '◀️ قبلی', 'callback_data' => 'affpanel_active_users_' . ($page - 1)];
    }
    if ($page < $pages - 1) {
        $nav[] = ['text' => 'بعدی ▶️', 'callback_data' => 'affpanel_active_users_' . ($page + 1)];
    }
    $kb_rows = [];
    if ($nav) {
        $kb_rows[] = $nav;
    }
    $kb_rows[] = [['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'nav_settings']];
    $kb = json_encode(['inline_keyboard' => $kb_rows], JSON_UNESCAPED_UNICODE);
    return [$text, $kb];
}

function addAffiliatesBalance($user_id, $amount)
{
    global $pdo;
    ensureAffiliatesBalanceColumn();
    $amount = intval($amount);
    $user_id = intval($user_id);
    if ($amount <= 0 || $user_id <= 0) return;
    try {
        $pdo->prepare("UPDATE user SET affiliates_balance = affiliates_balance + ? WHERE id = ?")->execute([$amount, $user_id]);
    } catch (Exception $e) {}
}

/**
 * مجموع پورسانت دریافتی از مشارکت در فروش
 * affiliates_balance ثبت‌شده را با تخمین از خرید مشارکت‌کنندگان مقایسه می‌کند
 */
function getAffiliatesEarned($user_id)
{
    global $pdo;
    $user_id = intval($user_id);
    if ($user_id <= 0) {
        return 0;
    }
    ensureAffiliatesBalanceColumn();
    $tracked = 0;
    try {
        $st = $pdo->prepare("SELECT affiliates_balance FROM user WHERE id = ? LIMIT 1");
        $st->execute([$user_id]);
        $tracked = intval($st->fetchColumn());
    } catch (Exception $e) {
        $tracked = 0;
    }
    $estimated = 0;
    try {
        $aff = select("affiliates", "*", null, null, "select");
        $pct = floatval(is_array($aff) ? ($aff['affiliatespercentage'] ?? 0) : 0);
        if ($pct > 0) {
            $sql = "SELECT COALESCE(SUM(CAST(i.price_product AS DECIMAL(18,0))),0) FROM invoice i
                INNER JOIN user u ON u.id = i.id_user
                WHERE CAST(u.affiliates AS CHAR) = ?
                AND (
                    i.status = 'active' OR i.status = 'end_of_time' OR i.status = 'end_of_volume' OR i.status = 'sendedwarn'
                    OR i.Status = 'active' OR i.Status = 'end_of_time' OR i.Status = 'end_of_volume' OR i.Status = 'sendedwarn'
                )
                AND (i.name_product IS NULL OR i.name_product != 'usertest')";
            $st = $pdo->prepare($sql);
            $st->execute([strval($user_id)]);
            $sum = floatval($st->fetchColumn());
            $estimated = intval(($sum * $pct) / 100);
        }
    } catch (Exception $e) {
        $estimated = 0;
    }
    return max($tracked, $estimated);
}


/**
 * نمایش کامل اطلاعات کاربر برای ادمین (متن + دکمه‌های مدیریت)
 * همان صفحه‌ای که از «جستجوی کاربر» می‌آید
 */
function botSupportUserStats($uid)
{
    global $pdo;
    $uid = intval($uid);
    $balance = 0;
    $services = 0;
    try {
        $st = $pdo->prepare('SELECT Balance FROM user WHERE id = :id LIMIT 1');
        $st->execute([':id' => $uid]);
        $balance = intval($st->fetchColumn());
    } catch (Exception $e) {
    }
    try {
        $statuses = ['active', 'end_of_time', 'end_of_volume', 'sendedwarn'];
        $in = implode(',', array_map([$pdo, 'quote'], $statuses));
        $st = $pdo->prepare('SELECT COUNT(*) FROM invoice WHERE id_user = :id AND status IN (' . $in . ')');
        $st->execute([':id' => $uid]);
        $services = intval($st->fetchColumn());
    } catch (Exception $e) {
    }
    return '💰 موجودی: ' . number_format($balance) . ' تومان' . PHP_EOL . '🟢 سرویس فعال: ' . $services;
}

function sendAdminUserInfo($admin_id, $target_user_id, $edit_mid = 0)
{
    global $pdo, $textbotlang, $keyboardadmin, $setting;
    $target_user_id = intval($target_user_id);
    $admin_id = intval($admin_id);
    if ($target_user_id <= 0 || $admin_id <= 0) {
        return false;
    }
    $u = select("user", "*", "id", $target_user_id, "select");
    if (!$u || !is_array($u)) {
        sendmessage($admin_id, $textbotlang['Admin']['not-user'] ?? '❌ کاربر یافت نشد.', null, 'HTML');
        return false;
    }

    $status_ok = "(status = 'active' OR status = 'end_of_time' OR status = 'end_of_volume' OR status = 'sendedwarn' OR Status = 'active' OR Status = 'end_of_time' OR Status = 'end_of_volume' OR Status = 'sendedwarn')";
    $dayListSell = 0;
    $balanceall = 0;
    $subbuyuser = 0;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE {$status_ok} AND id_user = :id");
        $st->execute([':id' => $target_user_id]);
        $dayListSell = intval($st->fetchColumn());
    } catch (Exception $e) {}
    try {
        $st = $pdo->prepare("SELECT COALESCE(SUM(price),0) FROM Payment_report WHERE payment_Status = 'paid' AND id_user = :id");
        $st->execute([':id' => $target_user_id]);
        $balanceall = $st->fetchColumn();
    } catch (Exception $e) {}
    try {
        $st = $pdo->prepare("SELECT COALESCE(SUM(price_product),0) FROM invoice WHERE {$status_ok} AND id_user = :id");
        $st->execute([':id' => $target_user_id]);
        $subbuyuser = $st->fetchColumn();
    } catch (Exception $e) {}
    if ($subbuyuser === null || $subbuyuser === false) {
        $subbuyuser = 0;
    }
    if ($balanceall === null || $balanceall === false) {
        $balanceall = 0;
    }

    $roll_Status = [
        '1' => $textbotlang['Admin']['ManageUser']['Acceptedphone'] ?? 'تایید شده',
        '0' => $textbotlang['Admin']['ManageUser']['Failedphone'] ?? 'تایید نشده',
    ][strval($u['roll_Status'] ?? '0')] ?? ($textbotlang['Admin']['ManageUser']['Failedphone'] ?? 'تایید نشده');

    $uid = strval($target_user_id);
    // نسخه 2.6.66: صفحه اطلاعات کاربر بازطراحی شد (متن گروهبندی‌شده، دکمه‌های وابسته به وضعیت)
    $is_block = strval($u['User_Status'] ?? '') === 'block';
    $is_verify = strval($u['verify'] ?? '0') === '1';
    $is_botblocked = !empty($u['bot_blocked']);
    $h = function ($v) {
        return htmlspecialchars(strval($v), ENT_QUOTES, 'UTF-8');
    };
    $__prevuser_feature_on = (isset($setting['require_prev_user']) && strval($setting['require_prev_user']) === '1');
    $keyboardmanage = ['inline_keyboard' => [
        [
            ['text' => '➕ افزایش موجودی', 'callback_data' => "addbalanceuser_" . $uid],
            ['text' => '➖ کم کردن موجودی', 'callback_data' => "lowbalanceuser_" . $uid],
        ],
        [
            $is_block
                ? ['text' => '🔓 رفع مسدودی کاربر', 'callback_data' => "unbanuserr_" . $uid]
                : ['text' => '🔒 مسدود کردن کاربر', 'callback_data' => "banuserlist_" . $uid],
            $is_verify
                ? ['text' => '🚫 حذف احراز هویت', 'callback_data' => "verifyun_" . $uid]
                : ['text' => '🪪 احراز هویت', 'callback_data' => "verify_" . $uid],
        ],
        [
            ['text' => '🧪 محدودیت اکانت تست', 'callback_data' => "limitusertest_" . $uid],
            ['text' => '📱 تأیید دستی شماره', 'callback_data' => "confirmnumber_" . $uid],
        ],
        // v2.6.188_STEP3
        // v2.6.171: تایید دستی قابلیت "تایید معرف قبلی" توسط ادمین (مجزا از مشارکت در فروش)
        (intval($u['prev_user_check'] ?? 0) === 1
            ? [['text' => '🚫 لغو تایید معرف قبلی', 'callback_data' => "prevuserun_" . $uid]]
            : [['text' => '🔓 تایید دستی معرف قبلی', 'callback_data' => "prevuserok_" . $uid]]
        ),
        [
            ['text' => '🛍 سرویس‌های کاربر', 'callback_data' => "vieworderall_" . $uid],
            ['text' => '🛒 افزودن دستی سفارش', 'callback_data' => "addordermanualـ" . $uid],
        ],
        [
            ['text' => '📜 تاریخچه تراکنش‌ها', 'callback_data' => "uinfo_tx_" . $uid],
            ['text' => '🧾 رسیدهای کاربر', 'callback_data' => "uinfo_rcpt_" . $uid],
        ],
        [
            ['text' => '✉️ ارسال پیام به کاربر', 'callback_data' => "Response_" . $uid],
        ],
    ]];
    // v2.6.188: ردیف «تایید/لغو دستی معرف قبلی» فقط وقتی قابلیت require_prev_user روشن است باقی میماند
    if (!$__prevuser_feature_on) {
        $keyboardmanage['inline_keyboard'] = array_values(array_filter($keyboardmanage['inline_keyboard'], function ($__row) {
            foreach ($__row as $__btn) {
                if (isset($__btn['callback_data']) && (strpos($__btn['callback_data'], 'prevuserok_') === 0 || strpos($__btn['callback_data'], 'prevuserun_') === 0)) {
                    return false;
                }
            }
            return true;
        }));
    }

    if (function_exists('ensureUserCartAutoColumn')) {
        ensureUserCartAutoColumn();
    }
    $aff_earn = function_exists('getAffiliatesEarned') ? getAffiliatesEarned($target_user_id) : intval($u['affiliates_balance'] ?? 0);
    $cart_auto_off = intval($u['cart_auto_off'] ?? 0);
    $global_auto = function_exists('isAutomaticCartConfirmEnabled') ? isAutomaticCartConfirmEnabled() : false;
    if ($global_auto) {
        $keyboardmanage['inline_keyboard'][] = [[
            'text' => $cart_auto_off
                ? ($textbotlang['Admin']['ManageUser']['cart_auto_off'] ?? '❌ تأیید خودکار رسید کاربر: غیرفعال')
                : ($textbotlang['Admin']['ManageUser']['cart_auto_on'] ?? '✅ تأیید خودکار رسید کاربر: فعال'),
            'callback_data' => 'toggle_cart_auto_' . $uid
        ]];
    }

    // Reseller Panel — فقط اگر قابلیت روشن باشد
    $pa_en = 0;
    $pa_user = '';
    $pa_vol_bought = 0;
    try {
        if (function_exists('isResellerFeatureEnabled') && isResellerFeatureEnabled()) {
            if (function_exists('ensurePanelAdminSchema')) {
                ensurePanelAdminSchema();
            }
            $pa_en = intval($u['panel_admin_enabled'] ?? 0);
            $pa_list = function_exists('getUserPanelAdminUsernames') ? getUserPanelAdminUsernames($uid) : parsePanelAdminUsernames($u['panel_admin_username'] ?? '');
            $pa_user = implode(', ', $pa_list);
            $keyboardmanage['inline_keyboard'][] = [[
                'text' => $pa_en
                    ? (isset($textbotlang['Admin']['ManageUser']['panel_admin_on']) ? $textbotlang['Admin']['ManageUser']['panel_admin_on'] : '🛠 پنل‌دار: فعال ✅')
                    : (isset($textbotlang['Admin']['ManageUser']['panel_admin_off']) ? $textbotlang['Admin']['ManageUser']['panel_admin_off'] : '🛠 پنل‌دار: غیرفعال ❌'),
                'callback_data' => 'toggle_panel_admin_' . $uid
            ]];
            // نسخه 2.6.66: مدیریت ادمین‌های پنل فقط وقتی پنل‌دار فعال است
            if ($pa_en) {
                // v2.6.207: نام واقعی ادمین در callback (نه اندیس ناپایدار) تا در صورت تغییر لیست بین نمایش و کلیک، ادمین اشتباه حذف نشود
                foreach ($pa_list as $idx => $paname) {
                    $keyboardmanage['inline_keyboard'][] = [[
                        'text' => '👤 ' . $paname . '  — 🗑 حذف',
                        'callback_data' => 'pa_rmv_' . $uid . '_' . rawurlencode($paname)
                    ]];
                }
                if (count($pa_list) < (defined('PANEL_ADMIN_MAX_PER_USER') ? PANEL_ADMIN_MAX_PER_USER : 5)) {
                    $keyboardmanage['inline_keyboard'][] = [[
                        'text' => '➕ افزودن ادمین پنل' . (count($pa_list) ? ' (' . count($pa_list) . '/' . PANEL_ADMIN_MAX_PER_USER . ')' : ''),
                        'callback_data' => 'set_panel_admin_user_' . $uid
                    ]];
                }
            }
            if ($pa_en && $pa_list && function_exists('getResellerVolumePurchasedGb')) {
                $pa_vol_bought = getResellerVolumePurchasedGb($target_user_id);
            }
        }
    } catch (Throwable $e) {}
    // v2.6.208: دکمههای «بروزرسانی» و «مدیریت کاربران» از پایین صفحه اطلاعات کاربر حذف شد

    $lmt = intval($u['last_message_time'] ?? 0);
    $lastmessage = $lmt > 0
        ? (function_exists('jdate') ? jdate('Y/m/d H:i', $lmt, '', 'Asia/Tehran', 'en') : date('Y/m/d H:i', $lmt))
        : '-';
    $username_disp = trim(strval($u['username'] ?? ''));
    $username_disp = ($username_disp === '' || $username_disp === 'none') ? 'ندارد' : '@' . $h($username_disp);
    $number_disp = trim(strval($u['number'] ?? ''));
    $number_disp = ($number_disp === '' || $number_disp === 'none') ? 'ثبت نشده' : '<code>' . $h($number_disp) . '</code>';
    $active_svc_cnt = function_exists('countUserTrulyActiveServices') ? countUserTrulyActiveServices($target_user_id) : intval($dayListSell);
    $ref = intval($u['affiliates'] ?? 0);
    $ref_disp = $ref > 0 ? '<a href="tg://user?id=' . $ref . '">' . $ref . '</a>' : 'ندارد';
    $status_disp = $is_block ? '🔒 مسدود' : '✅ فعال';
    if ($is_botblocked) {
        $status_disp .= ' | 📵 ربات را بلاک کرده';
    }
    $roll_disp = (strval($u['roll_Status'] ?? '0') === '1') ? '✅ تأیید شده' : '❌ تأیید نشده';
    $cart_disp = !$global_auto ? '—' : ($cart_auto_off ? '❌ غیرفعال' : '✅ فعال');
    $text_msg = "👤 <b>اطلاعات کاربر</b>\n━━━━━━━━━━\n"
        . "🆔 <a href=\"tg://user?id={$uid}\">{$uid}</a> | {$username_disp}\n"
        . "📌 وضعیت: {$status_disp}\n"
        . "🕒 آخرین فعالیت: {$lastmessage}\n"
        . "📱 موبایل: {$number_disp}\n"
        . "🪪 احراز هویت: " . ($is_verify ? '✅ احراز شده' : '❌ احراز نشده') . "\n"
        . "📋 قوانین: {$roll_disp} | 🧪 محدودیت تست: " . intval($u['limit_usertest'] ?? 0) . "\n"
        . "\n💰 <b>مالی</b>\n"
        . "👛 موجودی: <b>" . number_format(intval($u['Balance'] ?? 0)) . "</b> تومان\n"
        . "💵 مبلغ پرداختی: " . number_format(intval($balanceall)) . " تومان\n"
        . "🛍 جمع خرید: " . number_format(intval($subbuyuser)) . " تومان\n"
        . "🟢 سرویس فعال: <b>" . intval($active_svc_cnt) . "</b>\n"
        . "⚙️ تأیید خودکار رسید: {$cart_disp}\n"
        . "\n🤝 <b>دعوت</b>\n"
        . "👥 معرف: {$ref_disp} | دعوت‌شده‌ها: " . intval($u['affiliatescount'] ?? 0) . "\n"
        . "💸 پورسانت: " . number_format(intval($aff_earn)) . " تومان";
    try {
        if (function_exists('isResellerFeatureEnabled') && isResellerFeatureEnabled() && !empty($pa_en) && $pa_user !== '') {
            $vol_lbl = function_exists('formatResellerVolumeLabel') ? formatResellerVolumeLabel($pa_vol_bought) : (number_format(intval($pa_vol_bought)) . ' گیگ');
            $text_msg .= "\n\n🛠 <b>پنل نمایندگی</b>\n👤 ادمین(ها): <code>" . $h($pa_user) . "</code>\n📊 حجم خریداری‌شده: <b>" . $vol_lbl . "</b>";
        }
    } catch (Throwable $e) {}
    $text_msg .= "\n━━━━━━━━━━";
    $kb_json = json_encode($keyboardmanage, JSON_UNESCAPED_UNICODE);
    if (intval($edit_mid) > 0) {
        $r = Editmessagetext($admin_id, intval($edit_mid), $text_msg, $kb_json);
        if (is_array($r) && !empty($r['ok'])) {
            return true;
        }
        if (is_array($r) && stripos(strval($r['description'] ?? ''), 'not modified') !== false) {
            return true;
        }
    }
    sendmessage($admin_id, $text_msg, $kb_json, 'HTML');
    return true;
}

/** نسخه 2.6.66: تاریخچه تراکنش‌های یک کاربر برای ادمین */
function botAdminUserTxText($uid)
{
    global $pdo;
    $uid = intval($uid);
    if (function_exists('ensureWalletLog')) {
        ensureWalletLog();
    }
    $map = [
        'deposit' => ['🟢', 'شارژ کیف پول', '+'], 'admin_add' => ['🟢', 'افزایش توسط ادمین', '+'],
        'admin_low' => ['🔴', 'کاهش توسط ادمین', '-'], 'buy' => ['🔴', 'خرید سرویس', '-'],
        'renew' => ['🔴', 'تمدید سرویس', '-'], 'extra_volume' => ['🔴', 'حجم اضافه', '-'],
        'refund' => ['🟢', 'بازگشت وجه', '+'], 'affiliate' => ['🟢', 'پورسانت', '+'],
    ];
    $lines = [];
    try {
        $st = $pdo->prepare("SELECT * FROM wallet_log WHERE id_user = ? ORDER BY created_at DESC, id DESC LIMIT 15");
        $st->execute([$uid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $t = strval($r['type'] ?? '');
            $m = $map[$t] ?? ['⚪', $t, ''];
            $tm = !empty($r['created_at']) ? (function_exists('jdate') ? jdate('Y/m/d H:i', intval($r['created_at']), '', 'Asia/Tehran', 'en') : date('Y/m/d H:i', intval($r['created_at']))) : '-';
            $d = trim(strval($r['detail'] ?? ''));
            $lines[] = "{$m[0]} <b>{$m[1]}</b> {$m[2]}" . number_format(intval($r['amount'] ?? 0)) . " ت\n"
                . "🕒 {$tm}" . ($r['balance_after'] !== null ? " | 👛 " . number_format(intval($r['balance_after'])) . " ت" : '')
                . ($d !== '' ? "\n📝 " . htmlspecialchars(mb_substr($d, 0, 80), ENT_QUOTES, 'UTF-8') : '');
        }
    } catch (Throwable $e) {
    }
    return "📜 <b>تاریخچه تراکنش‌های کاربر</b> <code>{$uid}</code>\n━━━━━━━━━━\n"
        . ($lines ? implode("\n\n", $lines) : '📭 تراکنشی ثبت نشده است.')
        . "\n━━━━━━━━━━\n(۱۵ مورد آخر)";
}

/** نسخه 2.6.66: رسیدهای یک کاربر برای ادمین */
function botAdminUserReceiptsText($uid)
{
    global $pdo;
    $uid = strval(intval($uid));
    $stmap = ['paid' => '✅ تأیید شده', 'waiting' => '⏳ در انتظار', 'reject' => '❌ رد شده', 'Unpaid' => '⚪ پرداخت نشده', 'unpaid' => '⚪ پرداخت نشده', 'expire' => '⌛ منقضی'];
    $lines = [];
    try {
        $st = $pdo->prepare("SELECT * FROM Payment_report WHERE id_user = ? ORDER BY id DESC LIMIT 10");
        $st->execute([$uid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $s = strval($r['payment_Status'] ?? '');
            $why = trim(strval($r['dec_not_confirmed'] ?? ''));
            $lines[] = ($stmap[$s] ?? ('• ' . htmlspecialchars($s, ENT_QUOTES, 'UTF-8')))
                . " | 💰 " . number_format(intval($r['price'] ?? 0)) . " ت\n"
                . "🧾 <code>" . htmlspecialchars(strval($r['id_order'] ?? ''), ENT_QUOTES, 'UTF-8') . "</code> | 🕒 " . htmlspecialchars(strval($r['time'] ?? '-'), ENT_QUOTES, 'UTF-8')
                . (($s === 'reject' && $why !== '') ? "\n✍️ " . htmlspecialchars(mb_substr($why, 0, 80), ENT_QUOTES, 'UTF-8') : '');
        }
    } catch (Throwable $e) {
    }
    return "🧾 <b>رسیدهای کاربر</b> <code>{$uid}</code>\n━━━━━━━━━━\n"
        . ($lines ? implode("\n\n", $lines) : '📭 رسیدی ثبت نشده است.')
        . "\n━━━━━━━━━━\n(۱۰ مورد آخر)";
}


function setPaySettingValue($name, $value)
{
    global $pdo;
    if (!function_exists('ensurePaySetting')) {
        return false;
    }
    ensurePaySetting($name, $value);
    try {
        $stmt = $pdo->prepare("UPDATE PaySetting SET ValuePay = ? WHERE NamePay = ?");
        $stmt->execute([strval($value), $name]);
        return true;
    } catch (Throwable $e) {
        error_log('setPaySettingValue: ' . $e->getMessage());
        return false;
    }
}

/** فاصله تأیید خودکار کارت‌به‌کارت (دقیقه) — پیش‌فرض ۴ */

/**
 * کیبورد تنظیمات مالی (کارت / کریپتو / تأیید خودکار / محدودیت / پکیج)
 */
function buildFinanceKeyboard()
{
    global $textbotlang;
    $sqlstatus_cart = select("PaySetting", "ValuePay", "NamePay", "Cartstatus", "select");
    $sqlstatus_cart = is_array($sqlstatus_cart) ? ($sqlstatus_cart['ValuePay'] ?? 'offcard') : 'offcard';
    $sqlstatus_iranpay = select("PaySetting", "ValuePay", "NamePay", "digistatus", "select");
    $sqlstatus_iranpay = is_array($sqlstatus_iranpay) ? ($sqlstatus_iranpay['ValuePay'] ?? 'offdigi') : 'offdigi';
    $status_cart = [
        'oncard' => $textbotlang['Admin']['turnon'] ?? 'روشن ✅',
        'offcard' => $textbotlang['Admin']['turnoff'] ?? 'خاموش ❌',
    ][$sqlstatus_cart] ?? $sqlstatus_cart;
    $status_iranpay = [
        'ondigi' => $textbotlang['Admin']['turnon'] ?? 'روشن ✅',
        'offdigi' => $textbotlang['Admin']['turnoff'] ?? 'خاموش ❌',
    ][$sqlstatus_iranpay] ?? $sqlstatus_iranpay;
    if (function_exists('ensurePaySetting')) {
        ensurePaySetting('auto_cart_confirm', '0');
        ensurePaySetting('auto_cart_interval', '4');
    }
    $auto_on = function_exists('isAutomaticCartConfirmEnabled') ? isAutomaticCartConfirmEnabled() : false;
    $auto_status_txt = $auto_on
        ? ($textbotlang['Admin']['turnon'] ?? 'روشن ✅')
        : ($textbotlang['Admin']['turnoff'] ?? 'خاموش ❌');
    // نسخه 2.3.0: شبا (پیش‌فرض خاموش)
    if (function_exists('ensurePaySetting')) {
        ensurePaySetting('shebastatus', 'offsheba');
        ensurePaySetting('ShebaDescription', '');
    }
    $sqlstatus_sheba = (strval(getPaySettingValue('shebastatus', 'offsheba')) === 'onsheba') ? 'onsheba' : 'offsheba';
    $status_sheba = ($sqlstatus_sheba === 'onsheba')
        ? ($textbotlang['Admin']['turnon'] ?? 'روشن ✅')
        : ($textbotlang['Admin']['turnoff'] ?? 'خاموش ❌');
    $rows = [
        [
            ['text' => $textbotlang['users']['moeny']['setting'] ?? '⚙️ تنظیمات', 'callback_data' => 'settingcart'],
            ['text' => $status_cart, 'callback_data' => 'editpay-cart-' . $sqlstatus_cart],
            ['text' => $textbotlang['users']['moeny']['cart_to_Cart_btn'] ?? '💳 کارت به کارت', 'callback_data' => 'none'],
        ],
        [
            ['text' => $textbotlang['users']['moeny']['setting'] ?? '⚙️ تنظیمات', 'callback_data' => 'settingsheba'],
            ['text' => $status_sheba, 'callback_data' => 'editpay-sheba-' . $sqlstatus_sheba],
            ['text' => '🏦 واریز به شبا', 'callback_data' => 'none'],
        ],
        [
            ['text' => $textbotlang['users']['moeny']['setting'] ?? '⚙️ تنظیمات', 'callback_data' => 'setting_currency_wallets'],
            ['text' => $status_iranpay, 'callback_data' => 'editpay-iranpay-' . $sqlstatus_iranpay],
            ['text' => $textbotlang['users']['moeny']['currency_rial_gateway'] ?? '💎 کریپتو', 'callback_data' => 'none'],
        ],
        [
            ['text' => $textbotlang['users']['moeny']['setting'] ?? '⚙️ تنظیمات', 'callback_data' => 'finance_auto_cart_settings'],
            ['text' => $auto_status_txt, 'callback_data' => 'finance_auto_cart_toggle'],
            ['text' => ($textbotlang['Admin']['Automatic_confirmation']['finance_line'] ?? '🤖 تأیید خودکار بدون بررسی'), 'callback_data' => 'finance_auto_cart_settings'],
        ],
        [
            ['text' => $textbotlang['Admin']['deposit']['menu'] ?? '💰 حداقل / حداکثر واریز', 'callback_data' => 'deposit_limits_settings'],
            ['text' => $textbotlang['Admin']['balance_pkg']['menu'] ?? '🎁 پکیج افزایش موجودی', 'callback_data' => 'balance_packages_settings'],
        ],
    ];
    // نسخه 2.6.131: چیدمان دو ستونه - مشتری وفادار و رسیدهای در انتظار کنار هم
    $__wr = function_exists('botCountWaitingReceipts') ? botCountWaitingReceipts() : 0;
    $__fin_rcpt_btn = ['text' => '🧾 رسیدهای در انتظار' . ($__wr > 0 ? " ({$__wr})" : ''), 'callback_data' => 'fin_rcpt'];
    if (function_exists('isLoyaltyEnabled') && isLoyaltyEnabled()) {
        $rows[] = [
            ['text' => '🎖 مشتری وفادار', 'callback_data' => 'loyalty_settings'],
            $__fin_rcpt_btn,
        ];
    } else {
        $rows[] = [$__fin_rcpt_btn];
    }
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

// نسخه 2.2.9: میان‌بر رسیدهای در انتظار

/**
 * زیرمنوی تنظیمات تأیید خودکار (فاصله دقیقه)
 */
function buildAutoCartSettingsKeyboard()
{
    global $textbotlang;
    $auto_min = function_exists('getAutoCartIntervalMinutes') ? getAutoCartIntervalMinutes() : 4;
    $auto_on = function_exists('isAutomaticCartConfirmEnabled') ? isAutomaticCartConfirmEnabled() : false;
    $st = $auto_on
        ? ($textbotlang['Admin']['turnon'] ?? 'روشن ✅')
        : ($textbotlang['Admin']['turnoff'] ?? 'خاموش ❌');
    return json_encode([
        'inline_keyboard' => [
            [
                ['text' => $st, 'callback_data' => 'finance_auto_cart_toggle'],
                ['text' => ($textbotlang['Admin']['Automatic_confirmation']['finance_line'] ?? 'تأیید خودکار'), 'callback_data' => 'finance_auto_cart_info'],
            ],
            [
                ['text' => "هر {$auto_min} دقیقه", 'callback_data' => 'finance_auto_cart_interval'],
                ['text' => ($textbotlang['Admin']['Automatic_confirmation']['interval_btn'] ?? '⏱ فاصله تأیید خودکار'), 'callback_data' => 'finance_auto_cart_interval'],
            ],
            [
                ['text' => '↩️ بازگشت به مالی', 'callback_data' => 'finance_menu_back'],
            ],
        ],
    ]);
}


function getAutoCartIntervalMinutes()
{
    if (function_exists('ensurePaySetting')) {
        ensurePaySetting('auto_cart_interval', '4');
    }
    $m = intval(function_exists('getPaySettingValue') ? getPaySettingValue('auto_cart_interval', '4') : 4);
    if ($m < 1) {
        $m = 1;
    }
    if ($m > 60) {
        $m = 60;
    }
    return $m;
}

function getAutoCartCronCommand($minutes = null)
{
    global $domainhosts;
    $m = $minutes !== null ? intval($minutes) : getAutoCartIntervalMinutes();
    if ($m < 1) {
        $m = 1;
    }
    if ($m > 60) {
        $m = 60;
    }
    $host = strval($domainhosts ?? '');
    return "*/{$m} * * * * curl -s " . botCronUrl('croncard.php') . " >/dev/null 2>&1";
}

/** دامنه این ربات برای تطبیق خطوط crontab */
function getBotCronHostKey()
{
    global $domainhosts;
    $host = trim(strval($domainhosts ?? ''));
    $host = preg_replace('#^https?://#i', '', $host);
    $host = rtrim($host, '/');
    if (strpos($host, '/') !== false) {
        $host = explode('/', $host, 2)[0];
    }
    return strtolower($host);
}

/**
 * مسیر یکتای این ربات برای تطبیق crontab (دامنه + پوشه، بدون پروتکل)
 * مثال: example.com/vipvpnbot  — تا ربات‌های هم‌دامنه با هم قاطی نشوند
 */
function getBotCronPathKey()
{
    global $domainhosts;
    $path = trim(strval($domainhosts ?? ''));
    $path = preg_replace('#^https?://#i', '', $path);
    $path = rtrim($path, '/');
    return strtolower($path);
}

/**
 * آیا مسیر ربات به‌صورت دقیق (با مرز مسیر) داخل خط کرون هست؟
 * جلوی قاطی شدن example.com/bot با example.com/bot2 را می‌گیرد.
 */
function cronLineContainsBotPath($line, $path_key)
{
    $line = strtolower(strval($line));
    $path_key = strtolower(trim(strval($path_key)));
    if ($path_key === '') {
        return false;
    }
    $pos = 0;
    $len = strlen($path_key);
    while (($i = strpos($line, $path_key, $pos)) !== false) {
        $end = $i + $len;
        $next = ($end < strlen($line)) ? $line[$end] : '';
        // بعد از path باید پایان / ? فاصله یا نقل‌قول باشد — نه ادامه نام پوشه
        if ($next === '' || $next === '/' || $next === '?' || $next === ' ' || $next === "\t" || $next === '"' || $next === "'") {
            return true;
        }
        $pos = $i + 1;
    }
    return false;
}

/**
 * خط crontab متعلق به همین ربات است؟
 * حتماً مسیر کامل (دامنه/پوشه) + نام فایل کرون باید یکی باشد.
 * فقط hostname کافی نیست — روی سرور چندرباته کرون بقیه پاک نمی‌شود.
 */
function isCronLineForThisBot($line, $patterns = null)
{
    $path_key = function_exists('getBotCronPathKey') ? getBotCronPathKey() : '';
    if ($path_key === '' || !cronLineContainsBotPath($line, $path_key)) {
        return false;
    }
    if ($patterns === null) {
        $patterns = getBotManagedCronPatterns();
    }
    foreach ($patterns as $pat) {
        if (strpos($line, $pat) !== false) {
            return true;
        }
    }
    return false;
}

/** حذف/نصب کرون croncard فقط برای دامنه همین ربات */
function syncAutoCartCron($enabled)
{
    $enabled = (bool) $enabled;
    if (!(function_exists('shell_exec') && is_callable('shell_exec'))) {
        return false;
    }
    if ((function_exists('getBotCronPathKey') ? getBotCronPathKey() : getBotCronHostKey()) === '') {
        return false;
    }
    $existing = @shell_exec('crontab -l 2>/dev/null');
    if (!is_string($existing) || stripos($existing, 'no crontab') !== false) {
        $existing = '';
    }
    $kept = [];
    foreach (preg_split("/\r\n|\n|\r/", $existing) as $line) {
        if ($line === '' || $line === false) {
            continue;
        }
        if (isCronLineForThisBot($line, ['croncard.php'])) {
            continue;
        }
        $kept[] = $line;
    }
    if ($enabled) {
        $kept[] = getAutoCartCronCommand();
    }
    $content = implode("\n", $kept);
    if ($content !== '' && substr($content, -1) !== "\n") {
        $content .= "\n";
    }
    $tmp = '/tmp/crontab_mirza_autocart_' . getmypid() . '.txt';
    if (@file_put_contents($tmp, $content) === false) {
        return false;
    }
    if (trim($content) === '') {
        @shell_exec('crontab -r 2>/dev/null');
    } else {
        @shell_exec('crontab ' . escapeshellarg($tmp) . ' 2>/dev/null');
    }
    @unlink($tmp);
    $after = @shell_exec('crontab -l 2>/dev/null');
    if (!is_string($after)) {
        $after = '';
    }
    $has = false;
    foreach (preg_split("/\r\n|\n|\r/", $after) as $ln) {
        if (isCronLineForThisBot($ln, ['croncard.php'])) {
            $has = true;
            break;
        }
    }
    return $enabled ? $has : !$has;
}

function botCronShellAvailable()
{
    return function_exists('shell_exec') && is_callable('shell_exec');
}

function getBotManagedCronPatterns()
{
    return [
        'smart_cron.php',
        'croncard.php',
        'cronvolume.php',
        'cronday.php',
        'removeexpire.php',
        'configtest.php',
        'cleanorphan.php',
        'smartwarn.php',
        'backup_cron.php',
    ];
}

function getSmartCronCommandLine()
{
    global $domainhosts;
    $host = trim(strval($domainhosts ?? ''));
    return "*/30 * * * * curl -s " . botCronUrl('smart_cron.php') . " >/dev/null 2>&1";
}

/**
 * همگام‌سازی crontab فقط برای دامنه همین ربات
 */
function syncBotCrontabs()
{
    global $domainhosts;
    $wanted = [];
    $wanted[] = getSmartCronCommandLine();
    $auto_on = false;
    if (function_exists('getPaySettingValue')) {
        if (function_exists('ensurePaySetting')) {
            ensurePaySetting('auto_cart_confirm', '0');
        }
        $auto_on = (getPaySettingValue('auto_cart_confirm', '0') === '1');
    }
    if ($auto_on && function_exists('getAutoCartCronCommand')) {
        $wanted[] = getAutoCartCronCommand();
    }
    if (function_exists('getPaySettingValue') && function_exists('ensureDatabaseBackupSettings')) {
        ensureDatabaseBackupSettings();
        if (getPaySettingValue('backup_cron_enabled', '0') === '1' && function_exists('getBackupCronCommandLine')) {
            $wanted[] = getBackupCronCommandLine();
        }
    }

    if (!botCronShellAvailable()) {
        return [
            'ok' => false,
            'message' => 'shell_exec روی سرور غیرفعال است؛ نمی‌توان از داخل ربات crontab را تغییر داد.',
            'lines' => $wanted,
            'installed' => [],
        ];
    }
    $path_key = function_exists('getBotCronPathKey') ? getBotCronPathKey() : getBotCronHostKey();
    if ($path_key === '') {
        return [
            'ok' => false,
            'message' => 'دامنه ربات (domainhosts) خالی است؛ برای جلوگیری از حذف اشتباه کرون‌های دیگر متوقف شد.',
            'lines' => $wanted,
            'installed' => [],
        ];
    }

    $existing = @shell_exec('crontab -l 2>/dev/null');
    if (!is_string($existing) || stripos($existing, 'no crontab') !== false) {
        $existing = '';
    }

    $patterns = getBotManagedCronPatterns();
    $kept = [];
    foreach (preg_split("/\r\n|\n|\r/", $existing) as $line) {
        if ($line === '' || $line === false) {
            continue;
        }
        if (isCronLineForThisBot($line, $patterns)) {
            continue;
        }
        $kept[] = $line;
    }
    foreach ($wanted as $w) {
        $kept[] = $w;
    }

    $content = implode("\n", $kept);
    if ($content !== '' && substr($content, -1) !== "\n") {
        $content .= "\n";
    }
    $tmp = '/tmp/crontab_mirza_bot_' . getmypid() . '.txt';
    if (@file_put_contents($tmp, $content) === false) {
        return [
            'ok' => false,
            'message' => 'نوشتن فایل موقت crontab ناموفق بود.',
            'lines' => $wanted,
            'installed' => [],
        ];
    }
    @shell_exec('crontab ' . escapeshellarg($tmp) . ' 2>/dev/null');
    @unlink($tmp);

    $after = @shell_exec('crontab -l 2>/dev/null');
    if (!is_string($after)) {
        $after = '';
    }
    $installed = [];
    $host = getBotCronHostKey();
    foreach ($wanted as $w) {
        $needle = '';
        if (strpos($w, 'smart_cron.php') !== false) {
            $needle = 'smart_cron.php';
        } elseif (strpos($w, 'croncard.php') !== false) {
            $needle = 'croncard.php';
        } elseif (strpos($w, 'backup_cron.php') !== false) {
            $needle = 'backup_cron.php';
        }
        if ($needle === '') {
            continue;
        }
        foreach (preg_split("/\r\n|\n|\r/", $after) as $ln) {
            if (strpos($ln, $needle) !== false && stripos($ln, $host) !== false) {
                $installed[] = $w;
                break;
            }
        }
    }
    $ok = (count($installed) === count($wanted));
    return [
        'ok' => $ok,
        'message' => $ok
            ? 'کرون‌جاب‌های این ربات (دامنه: ' . $host . ') با موفقیت نصب/همگام شدند.'
            : 'دستور crontab اجرا شد ولی همه خطوط این دامنه تأیید نشدند.',
        'lines' => $wanted,
        'installed' => $installed,
        'user' => function_exists('getBotCronShellUser') ? getBotCronShellUser() : '',
    ];
}

/**
 * حذف کرون‌های فقط همین ربات (بر اساس دامنه) از crontab
 */
/** نسخه 2.6.23: کاربر لینوکسی که PHP با آن اجرا می‌شود (کرون در crontab همین کاربر نصب می‌شود) */
function getBotCronShellUser()
{
    $who = '';
    if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
        $pw = @posix_getpwuid(@posix_geteuid());
        if (is_array($pw) && !empty($pw['name'])) {
            $who = strval($pw['name']);
        }
    }
    if ($who === '' && botCronShellAvailable()) {
        $who = trim(strval(@shell_exec('whoami 2>/dev/null') ?: ''));
    }
    return preg_match('/^[A-Za-z0-9._-]+$/', $who) ? $who : '';
}

function removeBotCrontabs()
{
    if (!botCronShellAvailable()) {
        return [
            'ok' => false,
            'message' => 'shell_exec غیرفعال است؛ خطوط دامنه این ربات را دستی از crontab حذف کنید.',
            'removed' => [],
        ];
    }
    $host = getBotCronHostKey();
    if ($host === '') {
        return [
            'ok' => false,
            'message' => 'دامنه ربات خالی است؛ حذف انجام نشد تا کرون ربات‌های دیگر آسیب نبیند.',
            'removed' => [],
        ];
    }
    $existing = @shell_exec('crontab -l 2>/dev/null');
    if (!is_string($existing) || stripos($existing, 'no crontab') !== false) {
        $existing = '';
    }
    $patterns = getBotManagedCronPatterns();
    $kept = [];
    $removed = [];
    foreach (preg_split("/\r\n|\n|\r/", $existing) as $line) {
        if ($line === '' || $line === false) {
            continue;
        }
        if (isCronLineForThisBot($line, $patterns)) {
            $removed[] = $line;
            continue;
        }
        $kept[] = $line;
    }
    $content = implode("\n", $kept);
    if ($content !== '' && substr($content, -1) !== "\n") {
        $content .= "\n";
    }
    $tmp = '/tmp/crontab_mirza_bot_rm_' . getmypid() . '.txt';
    if (@file_put_contents($tmp, $content) === false) {
        return ['ok' => false, 'message' => 'نوشتن فایل موقت ناموفق بود.', 'removed' => []];
    }
    if (trim($content) === '') {
        @shell_exec('crontab -r 2>/dev/null');
    } else {
        @shell_exec('crontab ' . escapeshellarg($tmp) . ' 2>/dev/null');
    }
    @unlink($tmp);
    $n = count($removed);
    return [
        'ok' => true,
        'message' => $n > 0
            ? "تعداد {$n} خط کرون مربوط به دامنه {$host} حذف شد."
            : "هیچ خط کرونی برای دامنه {$host} در crontab نبود.",
        'removed' => $removed,
    ];
}

function isAutomaticCartConfirmEnabled()
{
    // فقط تنظیم دیتابیس — نه وجود خط در crontab (تا روشن/خاموش از ربات دقیق باشد)
    if (function_exists('getPaySettingValue')) {
        if (function_exists('ensurePaySetting')) {
            ensurePaySetting('auto_cart_confirm', '0');
        }
        return getPaySettingValue('auto_cart_confirm', '0') === '1';
    }
    $row = select("PaySetting", "ValuePay", "NamePay", "auto_cart_confirm", "select");
    if (is_array($row)) {
        return strval($row['ValuePay'] ?? '0') === '1';
    }
    if (is_string($row) || is_numeric($row)) {
        return strval($row) === '1';
    }
    return false;
}

function ensureUserCartAutoColumn()
{
    global $pdo;
    try {
        $chk = $pdo->query("SHOW COLUMNS FROM user LIKE 'cart_auto_off'");
        if ($chk && $chk->rowCount() == 0) {
            $pdo->exec("ALTER TABLE user ADD COLUMN cart_auto_off TINYINT NOT NULL DEFAULT 0");
        }
    } catch (Exception $e) {
        error_log('ensureUserCartAutoColumn: ' . $e->getMessage());
    }
}

function ensureSupportPendingTable()
{
    global $pdo;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS support_pending (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_user BIGINT NOT NULL,
            username VARCHAR(191) DEFAULT NULL,
            message_text TEXT,
            created_at INT NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'waiting',
            INDEX (status),
            INDEX (id_user)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Exception $e) {
        error_log('ensureSupportPendingTable: ' . $e->getMessage());
    }
}

function ensureSmartCronSettings()
{
    // پیش‌فرض همه قابلیت‌ها خاموش — ادمین از ربات روشن می‌کند
    ensurePaySetting('smart_clean_missing', '0');
    ensurePaySetting('smart_warn_volume', '0');
    ensurePaySetting('smart_warn_time', '0');
    ensurePaySetting('smart_warn_expired', '0');
    ensurePaySetting('smart_emergency', '0');
    ensurePaySetting('smart_vol_levels', '90');
    ensurePaySetting('smart_time_days', '3,1');
    ensurePaySetting('smart_emergency_gb', '1');
    ensurePaySetting('smart_emergency_days', '1');
    ensurePaySetting('smart_debug', '0');
    ensurePaySetting('smart_cron_cursor', '0');
    ensurePaySetting('smart_batch_limit', '20');
    // هشدار حجم پنل ریسلر (زیر‌مجموعه اسمارت کرون)
    ensurePaySetting('smart_reseller_warn', '0');
    ensurePaySetting('smart_reseller_vol_levels', '80,90,95');
    // نسخه 2.6.46: پیام پیگیری بعد از پایان اکانت تست
    ensurePaySetting('smart_test_followup', '0');
    // نسخه 2.6.48: راهنمای اتصال برای سرویس وصل‌نشده + یادآوری رسید بررسی‌نشده
    // نسخه 2.6.49: پیش‌فرض خاموش
    ensurePaySetting('smart_onhold_guide', '0');
    ensurePaySetting('smart_rcpt_remind', '0');
    // نسخه 2.6.63: کد برگشت مشتری (پیش‌فرض خاموش)
    ensurePaySetting('smart_winback', '0');
    ensurePaySetting('smart_winback_days', '3');
    ensurePaySetting('smart_winback_pct', '15');
}

/** نسخه 2.6.48: سرویسی که 24 ساعت بعد از خرید هنوز وصل نشده → یک بار پیام راهنمای اتصال */
function botOnholdGuide($uid, $username, $location)
{
    global $pdo;
    static $col = false;
    try {
        if (!$col) {
            $c = $pdo->query("SHOW COLUMNS FROM smart_cron_state LIKE 'onhold_guided'");
            if ($c && $c->rowCount() == 0) {
                $pdo->exec("ALTER TABLE smart_cron_state ADD COLUMN onhold_guided TINYINT NOT NULL DEFAULT 0");
            }
            $col = true;
        }
        getSmartCronState($username, $location);
        $st = $pdo->prepare("SELECT onhold_guided FROM smart_cron_state WHERE username = ? AND service_location = ? LIMIT 1");
        $st->execute([$username, $location]);
        if (intval($st->fetchColumn()) === 1) {
            return false;
        }
        $pdo->prepare("UPDATE smart_cron_state SET onhold_guided = 1 WHERE username = ? AND service_location = ?")->execute([$username, $location]);
        $u = htmlspecialchars(strval($username), ENT_QUOTES, 'UTF-8');
        $msg = "📖 <b>هنوز به سرویس وصل نشدهاید</b>\n\n"
            . "سرویس <code>{$u}</code> آماده است ولی هنوز به آن متصل نشدهاید.\n"
            . "با راهنمای اتصال در کمتر از یک دقیقه وصل شوید. اگر مشکلی بود، به پشتیبانی پیام دهید.";
        sendmessage($uid, $msg, json_encode(['inline_keyboard' => [
            [['text' => '📖 راهنمای اتصال', 'callback_data' => 'guide_menu']],
            [['text' => '🔗 دریافت لینک اشتراک', 'callback_data' => 'subscriptionurl_' . $username]],
            [['text' => '🎟 پشتیبانی', 'callback_data' => 'support']],
        ]], JSON_UNESCAPED_UNICODE), 'HTML');
        return true;
    } catch (Throwable $e) {
        error_log('onhold guide: ' . $e->getMessage());
        return false;
    }
}

/** نسخه 2.6.48: جدول یادآوری رسید */
function botReceiptRemindTable()
{
    global $pdo;
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS receipt_remind (
            id_order VARCHAR(64) NOT NULL PRIMARY KEY,
            user_notified_at INT NOT NULL DEFAULT 0,
            admin_reminded_at INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ok = true;
    } catch (Throwable $e) {
        error_log('receipt_remind table: ' . $e->getMessage());
        $ok = false;
    }
    return $ok;
}

/** نسخه 2.6.48: رسید کارت‌به‌کارتی که 30 دقیقه بررسی نشده → یک بار به کاربر دکمه «یادآوری به مدیریت» */
function botReceiptRemindTick()
{
    global $pdo;
    if (!botReceiptRemindTable()) {
        return 0;
    }
    $n = 0;
    try {
        $st = $pdo->query("SELECT id_user, id_order, time, price FROM Payment_report WHERE payment_Status = 'waiting' AND Payment_Method = 'cart to cart' ORDER BY id DESC LIMIT 200");
        foreach (($st ? $st->fetchAll(PDO::FETCH_ASSOC) : []) as $r) {
            $t = intval(strtotime(strval($r['time'] ?? '')));
            $age = time() - $t;
            if ($t <= 0 || $age < 1800 || $age > 86400) {
                continue;
            }
            $order = strval($r['id_order'] ?? '');
            $uid = strval($r['id_user'] ?? '');
            if ($order === '' || $uid === '') {
                continue;
            }
            $ins = $pdo->prepare("INSERT IGNORE INTO receipt_remind (id_order, user_notified_at) VALUES (?, ?)");
            $ins->execute([$order, time()]);
            if ($ins->rowCount() === 0) {
                continue;
            }
            sendmessage($uid, "⏳ <b>رسید شما هنوز بررسی نشده است</b>\n\n"
                . "💰 مبلغ: <b>" . number_format(intval($r['price'] ?? 0)) . "</b> تومان\n\n"
                . "اگر می‌خواهید، با دکمه زیر به مدیریت یادآوری کنید تا رسیدتان را بررسی کند.", json_encode(['inline_keyboard' => [
                [['text' => '🔔 یادآوری به مدیریت', 'callback_data' => 'rcpt_remind_' . $order]],
                [['text' => '🎟 پشتیبانی', 'callback_data' => 'support']],
            ]], JSON_UNESCAPED_UNICODE), 'HTML');
            $n++;
        }
    } catch (Throwable $e) {
        error_log('receipt remind tick: ' . $e->getMessage());
    }
    return $n;
}

/** نسخه 2.6.48: کاربر «یادآوری به مدیریت» را زد → رسید دوباره به ادمین‌ها یادآوری شود (یک بار برای هر رسید) */
function botReceiptRemindAdmins($order, $uid)
{
    global $pdo;
    if (!botReceiptRemindTable()) {
        return 'done';
    }
    $pr = select("Payment_report", "*", "id_order", strval($order), "select");
    if (!is_array($pr) || strval($pr['id_user'] ?? '') !== strval($uid)) {
        return 'notyours';
    }
    if (strval($pr['payment_Status'] ?? '') !== 'waiting') {
        return 'done';
    }
    try {
        $st = $pdo->prepare("SELECT admin_reminded_at FROM receipt_remind WHERE id_order = ? LIMIT 1");
        $st->execute([strval($order)]);
        if (intval($st->fetchColumn()) > 0) {
            return 'already';
        }
        $pdo->prepare("INSERT INTO receipt_remind (id_order, admin_reminded_at) VALUES (?, ?) ON DUPLICATE KEY UPDATE admin_reminded_at = VALUES(admin_reminded_at)")
            ->execute([strval($order), time()]);
    } catch (Throwable $e) {
        return 'done';
    }
    $t = intval(strtotime(strval($pr['time'] ?? '')));
    $mins = $t > 0 ? max(1, intval((time() - $t) / 60)) : 0;
    $body = "🔔 <b>یادآوری رسید</b>\n\n"
        . "کاربر <code>" . htmlspecialchars(strval($uid), ENT_QUOTES, 'UTF-8') . "</code> درخواست بررسی رسیدش را دارد.\n"
        . "🧾 سفارش: <code>" . htmlspecialchars(strval($order), ENT_QUOTES, 'UTF-8') . "</code>\n"
        . "💰 مبلغ: <b>" . number_format(intval($pr['price'] ?? 0)) . "</b> تومان"
        . ($mins > 0 ? "\n⏱ ارسال رسید: {$mins} دقیقه پیش" : '');
    $sent = 0;
    // پاسخ به همان پیام رسید نزد هر ادمین تا دکمه‌های تأیید/رد همانجا باشد
    try {
        if (function_exists('botEnsureReceiptMsgsTable') && botEnsureReceiptMsgsTable()) {
            $rs = $pdo->prepare("SELECT chat_id, message_id FROM receipt_msgs WHERE id_order = ?");
            $rs->execute([strval($order)]);
            foreach ($rs->fetchAll(PDO::FETCH_ASSOC) as $m) {
                $res = telegram('sendMessage', [
                    'chat_id' => strval($m['chat_id']),
                    'text' => $body . "\n\n👆 رسید اصلی همین پیام است.",
                    'parse_mode' => 'HTML',
                    'reply_to_message_id' => intval($m['message_id']),
                    'allow_sending_without_reply' => true,
                ]);
                if (is_array($res) && !empty($res['ok'])) {
                    $sent++;
                }
            }
        }
    } catch (Throwable $e) {
    }
    if ($sent === 0) {
        $kb = json_encode(['inline_keyboard' => [[['text' => '🧾 رسیدهای تایید نشده', 'callback_data' => 'navuser_rcpt']]]], JSON_UNESCAPED_UNICODE);
        foreach ((array) select("admin", "id_admin", null, null, "FETCH_COLUMN") as $aid) {
            sendmessage($aid, $body, $kb, 'HTML');
        }
    }
    return 'ok';
}

/** نسخه 2.6.46: پیام پیگیری بعد از پایان اکانت تست (یک بار برای هر تست؛ فقط اگر کاربر هنوز خرید نکرده) */
function botTestFollowup($uid, $username, $location)
{
    global $pdo, $textbotlang;
    try {
        $c = $pdo->query("SHOW COLUMNS FROM smart_cron_state LIKE 'test_followup'");
        if ($c && $c->rowCount() == 0) {
            $pdo->exec("ALTER TABLE smart_cron_state ADD COLUMN test_followup TINYINT NOT NULL DEFAULT 0");
        }
        getSmartCronState($username, $location);
        $st = $pdo->prepare("SELECT test_followup FROM smart_cron_state WHERE username = ? AND service_location = ? LIMIT 1");
        $st->execute([$username, $location]);
        if (intval($st->fetchColumn()) === 1) {
            return false;
        }
        $pdo->prepare("UPDATE smart_cron_state SET test_followup = 1 WHERE username = ? AND service_location = ?")->execute([$username, $location]);
        // اگر کاربر خرید کرده، پیام نرود
        $b = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = ? AND name_product <> 'usertest' AND Status <> 'unpaid'");
        $b->execute([strval($uid)]);
        if (intval($b->fetchColumn()) > 0) {
            return false;
        }
        $msg = $textbotlang['users']['cron']['test_followup']
            ?? "🧪 <b>اکانت تست شما تمام شد</b>\n\nاگر از کیفیت راضی بودید، می‌توانید همین حالا اشتراک بگیرید.";
        // نسخه 2.6.49: فقط دکمه خرید (بدون پشتیبانی)
        sendmessage($uid, $msg, json_encode(['inline_keyboard' => [
            [['text' => '🛒 خرید اشتراک', 'callback_data' => 'buy_fromtest']],
        ]], JSON_UNESCAPED_UNICODE), 'HTML');
        return true;
    } catch (Throwable $e) {
        error_log('test followup: ' . $e->getMessage());
        return false;
    }
}

function smartCronFlag($name, $default = '0')
{
    ensureSmartCronSettings();
    $v = getPaySettingValue($name, $default);
    return ($v === '1' || $v === 'on' || $v === 'true');
}

function smartCronLevelsVolume()
{
    ensureSmartCronSettings();
    $raw = getPaySettingValue('smart_vol_levels', '90');
    $out = [];
    foreach (explode(',', $raw) as $p) {
        $p = floatval(trim($p));
        if ($p > 0 && $p <= 100) {
            $out[] = $p;
        }
    }
    sort($out);
    return $out ?: [90, 95, 99];
}

function smartCronLevelsTime()
{
    ensureSmartCronSettings();
    $raw = getPaySettingValue('smart_time_days', '3,1');
    $out = [];
    foreach (explode(',', $raw) as $p) {
        $p = intval(trim($p));
        if ($p > 0) {
            $out[] = $p;
        }
    }
    rsort($out); // 7,3,1
    return $out ?: [7, 3, 1];
}

function ensureSmartCronStateTable()
{
    global $pdo;
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS smart_cron_state (
        username VARCHAR(191) NOT NULL,
        service_location VARCHAR(191) NOT NULL,
        warn_time_level INT NOT NULL DEFAULT 0,
        warn_vol_level INT NOT NULL DEFAULT 0,
        expired_notified TINYINT NOT NULL DEFAULT 0,
        emergency_used TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (username, service_location)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function getSmartCronState($username, $location)
{
    global $pdo;
    ensureSmartCronStateTable();
    $st = $pdo->prepare("SELECT * FROM smart_cron_state WHERE username = ? AND service_location = ? LIMIT 1");
    $st->execute([$username, $location]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        return $row;
    }
    $ins = $pdo->prepare("INSERT IGNORE INTO smart_cron_state (username, service_location) VALUES (?, ?)");
    $ins->execute([$username, $location]);
    return [
        'username' => $username,
        'service_location' => $location,
        'warn_time_level' => 0,
        'warn_vol_level' => 0,
        'expired_notified' => 0,
        'emergency_used' => 0,
    ];
}

function updateSmartCronState($username, $location, $field, $value)
{
    global $pdo;
    ensureSmartCronStateTable();
    getSmartCronState($username, $location);
    $allowed = ['warn_time_level', 'warn_vol_level', 'expired_notified', 'emergency_used'];
    if (!in_array($field, $allowed, true)) {
        return;
    }
    $st = $pdo->prepare("UPDATE smart_cron_state SET {$field} = ? WHERE username = ? AND service_location = ?");
    $st->execute([$value, $username, $location]);
}


function smartCronDebugLog($message)
{
    if (!smartCronFlag('smart_debug', '0')) {
        return;
    }
    sendChannelReport('rpt_smart_debug', "🛠 <b>دیباگ کرون هوشمند</b>
" . $message);
}



/**
 * همگام‌سازی Status فاکتور از وضعیت واقعی پنل (کرون هوشمند)
 * هیچ سرویسی را در پنل حذف/قطع نمی‌کند؛ فقط فیلد Status در دیتابیس ربات را به‌روز می‌کند.
 * end_of_time | end_of_volume | disabled | sendedwarn | active
 */
function applySmartCronInvoiceStatus(array $row, array $dataUser)
{
    if (!is_array($dataUser)) {
        return null;
    }
    $ps = strtolower(trim(strval($dataUser['status'] ?? '')));
    if ($ps === '' || $ps === 'unsuccessful') {
        return null;
    }
    $expire = intval($dataUser['expire'] ?? 0);
    $data_limit = floatval($dataUser['data_limit'] ?? 0);
    $used = floatval($dataUser['used_traffic'] ?? 0);

    $new = null;
    $reason = '';

    if ($ps === 'expired' || ($expire > 0 && $expire <= time())) {
        $new = 'end_of_time';
        $reason = 'expired_or_time';
    } elseif ($ps === 'limited' || ($data_limit > 0 && $used >= $data_limit - 0.000001)) {
        $new = 'end_of_volume';
        $reason = 'limited_or_volume';
    } elseif ($ps === 'disabled') {
        $new = 'disabled';
        $reason = 'panel_disabled';
    } elseif ($ps === 'on_hold') {
        $new = 'sendedwarn';
        $reason = 'on_hold';
    } elseif ($ps === 'active') {
        $near = false;
        if ($expire > time() && ($expire - time()) <= 3 * 86400) {
            $near = true;
            $reason = 'near_time';
        }
        if ($data_limit > 0) {
            $pct = ($used / $data_limit) * 100.0;
            if ($pct >= 90.0) {
                $near = true;
                $reason = 'near_volume';
            }
        }
        $new = $near ? 'sendedwarn' : 'active';
        if (!$near) {
            $reason = 'active';
        }
    } else {
        return null;
    }

    $cur = strtolower(trim(strval($row['Status'] ?? $row['status'] ?? '')));
    if ($cur === $new) {
        return $new;
    }

    $id = $row['id_invoice'] ?? null;
    $uname = strval($row['username'] ?? '');
    $ok = false;
    try {
        if (!empty($id)) {
            update('invoice', 'Status', $new, 'id_invoice', $id);
            $ok = true;
        } elseif ($uname !== '') {
            update('invoice', 'Status', $new, 'username', $uname);
            $ok = true;
        }
    } catch (Throwable $e) {
        if (function_exists('botLogException')) {
            botLogException($e, 'smart_cron');
        }
    }
    // بعضی نصب‌ها ستون status با حرف کوچک دارند
    try {
        if (!empty($id)) {
            update('invoice', 'status', $new, 'id_invoice', $id);
        } elseif ($uname !== '') {
            update('invoice', 'status', $new, 'username', $uname);
        }
    } catch (Throwable $e2) {
        // نادیده
    }

    if ($ok && function_exists('smartCronDebugLog')) {
        smartCronDebugLog(
            "🔄 Status فاکتور به‌روز شد\n"
            . "👤 <code>" . htmlspecialchars($uname, ENT_QUOTES, 'UTF-8') . "</code>\n"
            . "📌 {$cur} → <b>{$new}</b> ({$reason})"
        );
    }
    return $new;
}

function resetSmartCronWarnings($username, $location)
{
    if (!function_exists('updateSmartCronState')) {
        return;
    }
    updateSmartCronState($username, $location, 'warn_time_level', 0);
    updateSmartCronState($username, $location, 'warn_vol_level', 0);
    updateSmartCronState($username, $location, 'expired_notified', 0);
}


function reportChannelTypes()
{
    return [
        'rpt_buy' => '🛍 خرید سرویس',
        'rpt_buy_after_pay' => '🛍 واریز + خرید',
        'rpt_extend' => '🔄 تمدید سرویس',
        'rpt_extra_volume' => '➕ حجم اضافه',
        'rpt_test' => '🧪 اکانت تست',
        'rpt_winback' => '🎁 کد برگشت مشتری',
        'rpt_gift' => '🎁 کد هدیه',
        'rpt_affiliate_buy' => '🤝 پورسانت (خرید و تمدید)',
        'rpt_cart_accept' => '✅ تأیید رسید (ادمین)',
        'rpt_cart_auto' => '🤖 تأیید خودکار رسید',
        'rpt_reject' => '🚫 رد رسید',
        'rpt_remove' => '🗑 حذف سرویس + بازگشت وجه',
        'rpt_remove_user' => '🗑 حذف سرویس توسط کاربر',
        'rpt_emergency' => '🚨 تمدید اضطراری',
        'rpt_admin_balance' => '💰 تغییر موجودی توسط ادمین',
        'rpt_smart_debug' => '🛠 دیباگ کرون هوشمند',
        'rpt_block' => '🔒 مسدودسازی کاربر',
        'rpt_unblock' => '🔓 رفع مسدودی',
        'rpt_spam_block' => '⛔ مسدود خودکار اسپم',
        'rpt_create_error' => '⚠️ خطای ساخت سرویس',
        'rpt_reseller_warn' => '⚠️ هشدار حجم پنل ریسلر',
        'rpt_reseller_volume' => '📦 خرید حجم پنل ریسلر',
        'rpt_newuser' => '👤 کاربر جدید',
        'rpt_prevuser_verified' => '🔒 تأیید معرف قبلی',
        'rpt_admin_action' => '🛡 تغییرات حساس ادمین',
        'rpt_broadcast' => '📨 پیام همگانی',
        'rpt_tech_error' => '🚨 خطاهای فنی',
        'rpt_daily' => '📊 گزارش روزانه',
        'rpt_weekly' => '🗓 گزارش هفتگی (شنبه)',
        'rpt_monthly' => '📅 گزارش ماهانه (اول ماه)',
    ];
}

function ensureReportChannelSettings()
{
    // نسخه 2.4.4: فقط یک‌بار در هر درخواست + پیش‌فرض جدا برای کلیدهای پرحجم
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $defaults = ['rpt_newuser' => '0', 'rpt_prevuser_verified' => '0'];
    // نسخه 2.5.4: بررسی کلیدها حداکثر هر ۶ ساعت (کاهش کوئری در هر گزارش)
    $__ck = __DIR__ . '/cron/rpt_keys.ok';
    $__sig = md5(implode(',', array_keys(reportChannelTypes())));
    $__cv = @file_get_contents($__ck);
    if (is_string($__cv) && strpos($__cv, $__sig) === 0 && (time() - intval(substr($__cv, 33))) < 21600) {
        return;
    }
    @file_put_contents($__ck, $__sig . '|' . time());
    foreach (array_keys(reportChannelTypes()) as $k) {
        if (function_exists('ensurePaySetting')) {
            ensurePaySetting($k, $defaults[$k] ?? '1');
        }
    }
}

/** نسخه 2.4.4: ارسال واقعی گزارش + زمان + ثبت خطا */
function botReportSend($key, $text)
{
    static $ch = null;
    if ($ch === null) {
        $st = select("setting", "*", null, null, "select");
        $ch = is_array($st) ? trim(strval($st['Channel_Report'] ?? '')) : '';
    }
    if ($ch === '' || $ch === '0') {
        return false;
    }
    $text = trim(strval($text));
    // نسخه 2.6.70: کاربر بدون یوزرنیم «@NOT_USERNAME» یا «@» خالی نشان داده نشود
    $text = str_replace(['@NOT_USERNAME', '@-'], 'بدون یوزرنیم', $text);
    $text = preg_replace('/👤 @(?=\s*(\n|$))/u', '👤 بدون یوزرنیم', $text);
    // نسخه 2.4.6: قالب یک‌دست — نام ربات بالا، خط جداکننده و زمان پایین
    global $usernamebot;
    $__bn = trim(strval($usernamebot ?? ''));
    if ($__bn !== '' && strpos($__bn, '{') === false) {
        $__bn = ltrim($__bn, '@');
        if (mb_stripos($text, '@' . $__bn) === false) {
            // نسخه 2.5.7: قالب یکدست — جداکننده زیر عنوان گزارش
            $__lines = explode("\n", $text, 2);
            if (count($__lines) === 2 && mb_strpos($__lines[1], '━━') === false) {
                $text = $__lines[0] . "\n━━━━━━━━━━\n" . ltrim($__lines[1], "\n");
            }
            $text = "🤖 <b>@" . htmlspecialchars($__bn, ENT_QUOTES, 'UTF-8') . "</b>\n" . $text;
        }
    }
    if (mb_strpos($text, '🕐') === false) {
        $text .= "\n━━━━━━━━━━\n🕐 " . (function_exists('jdate') ? jdate('Y/m/d H:i') : date('Y-m-d H:i'));
    }
    if (mb_strlen($text) > 4000) {
        $text = mb_substr($text, 0, 3990) . '…';
    }
    $r = telegram('sendmessage', ['chat_id' => $ch, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true]);
    // نسخه 2.6.70: اگر HTML خراب بود، گزارش بدون قالب برود و گم نشود
    if (is_array($r) && empty($r['ok']) && stripos(strval($r['description'] ?? ''), 'parse') !== false) {
        $r = telegram('sendmessage', ['chat_id' => $ch, 'text' => html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8'), 'disable_web_page_preview' => true]);
    }
    if (is_array($r) && !empty($r['ok'])) {
        return true;
    }
    $d = is_array($r) ? strval($r['description'] ?? '') : 'no response';
    error_log('channel report fail [' . $key . ']: ' . $d);
    // نسخه 2.4.6: ربات دسترسی کانال گزارش را ندارد → روزی یک‌بار به ادمین اصلی
    if (preg_match('/rights|not enough|chat not found|forbidden|kicked|not a member|CHAT_WRITE|have no rights/i', $d) && function_exists('botAlertThrottle') && botAlertThrottle('chlost', 86400)) {
        global $adminnumber;
        if (!empty($adminnumber) && strpos(strval($adminnumber), '{') === false) {
            telegram('sendmessage', ['chat_id' => $adminnumber, 'text' => "⚠️ <b>گزارش‌ها به کانال گزارش نمی‌رسند</b>\n\nکانال: <code>" . htmlspecialchars($ch, ENT_QUOTES, 'UTF-8') . "</code>\nخطای تلگرام: <code>" . htmlspecialchars(mb_substr($d, 0, 200), ENT_QUOTES, 'UTF-8') . "</code>\n\nربات را دوباره در کانال ادمین کنید (با اجازه ارسال پیام) یا از تنظیمات ← کانال گزارش، کانال را دوباره ثبت کنید.\n(این پیام حداکثر روزی یک‌بار ارسال می‌شود.)", 'parse_mode' => 'HTML']);
        }
    }
    if (stripos($d, "can't parse") !== false) {
        // HTML خراب: نسخه ساده ارسال شود تا گزارش گم نشود
        $r2 = telegram('sendmessage', ['chat_id' => $ch, 'text' => strip_tags($text), 'disable_web_page_preview' => true]);
        return is_array($r2) && !empty($r2['ok']);
    }
    return false;
}

/** نسخه 2.4.4: گزارش کارهای حساس ادمین */
function botAdminActionReport($title, $body = '')
{
    global $from_id, $username;
    if (!function_exists('sendChannelReport')) {
        return;
    }
    $un = trim(strval($username ?? ''));
    $u = ($un !== '' && $un !== 'none') ? ' (@' . htmlspecialchars($un, ENT_QUOTES, 'UTF-8') . ')' : '';
    sendChannelReport('rpt_admin_action', "🛡 <b>" . $title . "</b>\n\n👨‍💼 ادمین: <code>" . htmlspecialchars(strval($from_id ?? '-'), ENT_QUOTES, 'UTF-8') . "</code>{$u}" . ($body !== '' ? "\n" . $body : ''));
}

/** نسخه 2.4.4: گزارش تغییر قابلیت‌های حساس */
function botFeatureToggleReport($type, $newval)
{
    $sens = ['statusbot', 'status_buy', 'status_extend', 'status_deposit', 'status_extra_volume', 'force_channel', 'verify', 'get_number', 'iran_number', 'roll_Status', 'status_usertest'];
    if (!in_array(strval($type), $sens, true) || ($newval !== '0' && $newval !== '1')) {
        return;
    }
    $label = $type;
    if (function_exists('botFeatureGroups')) {
        foreach (botFeatureGroups() as $g) {
            foreach ($g[1] as $f) {
                if ($f[0] === $type) {
                    $label = $f[3];
                }
            }
        }
    }
    botAdminActionReport('تغییر قابلیت', $label . ': <b>' . ($newval === '1' ? '✅ روشن' : '❌ خاموش') . '</b>');
}

/** نسخه 2.4.4: ۴ رقم آخر کارت/شبا برای گزارش */
function botMaskTail($t)
{
    $d = preg_replace('/\D/', '', botNormalizeDigits(strval($t)));
    return strlen($d) >= 4 ? '…' . substr($d, -4) : '-';
}

/** نسخه 2.4.4: هشدار اجرا نشدن کرون هوشمند (از وب‌هوک، حداکثر هر ۳۰ دقیقه بررسی) */
/**
 * نسخه 2.6.24: کرون‌های لازمی که تنظیم نشدهاند یا اجرا نمی‌شوند
 */
function botCronReminderIssues()
{
    $dir = __DIR__ . '/cron';
    $out = [];
    $sc = intval(@file_get_contents($dir . '/smart_cron.last'));
    if ($sc <= 0) {
        $out[] = "🛡 <b>کرون هوشمند</b> هنوز یک‌بار هم اجرا نشده؛ اخطار حجم و زمان، تمدید اضطراری و حذف فاکتورهای پرداخت‌نشده انجام نمی‌شود.";
    } elseif (time() - $sc > 7200) {
        $out[] = "🛡 <b>کرون هوشمند</b> از " . (function_exists('botAgoText') ? botAgoText($sc) : '') . " اجرا نشده؛ اخطارها و کارهای خودکار متوقف است.";
    }
    $bk_on = false;
    $h = 24;
    try {
        if (function_exists('getPaySettingValue')) {
            $bk_on = getPaySettingValue('backup_cron_enabled', '0') === '1';
            if ($bk_on && function_exists('getBackupCronHours')) {
                $h = max(1, intval(getBackupCronHours()));
            }
        }
    } catch (Throwable $e) {
        $bk_on = false;
    }
    if ($bk_on) {
        $bk = intval(@file_get_contents($dir . '/backup.last'));
        $grace = intval($h * 3600 * 1.5) + 1800;
        if ($bk <= 0) {
            $out[] = "📦 <b>بک‌آپ خودکار</b> روشن است ولی هنوز هیچ بک‌آپی گرفته نشده؛ کرون بک‌آپ روی سرور تنظیم نیست.";
        } elseif (time() - $bk > $grace) {
            $out[] = "📦 <b>بک‌آپ خودکار</b> هر {$h} ساعت تنظیم شده، ولی آخرین بک‌آپ موفق " . (function_exists('botAgoText') ? botAgoText($bk) : '') . " بوده است.";
        }
    }
    return $out;
}

/** نسخه 2.6.24: متن یادآوری کرون (خالی یعنی همه چیز درست است) */
function botCronReminderText($short = false)
{
    $iss = botCronReminderIssues();
    if (count($iss) === 0) {
        return '';
    }
    if ($short) {
        return "\n\n⚠️ <b>کرون تنظیم نیست:</b> " . count($iss) . " مورد — از «🛡 کرون هوشمند» گزینه «🛠 نصب خودکار کرون در سرور» را بزنید.";
    }
    return "⏰ <b>یادآوری: کرون ربات تنظیم نشده</b>\n\n• " . implode("\n\n• ", $iss)
        . "\n\n🛠 دکمه «نصب خودکار کرون» را بزنید. اگر نصب خودکار ممکن نبود، با «📋 دستور کرون» خط‌ها را بگیرید و دستی در crontab سرور بگذارید."
        . "\n\nℹ️ تا وقتی مشکل حل نشود، این یادآوری هر ۶ ساعت یک‌بار تکرار می‌شود.";
}

function botCronReminderKeyboard()
{
    return json_encode(['inline_keyboard' => [
        [['text' => '🛠 نصب خودکار کرون', 'callback_data' => 'smartcron_install_crontab']],
        [['text' => '📋 دستور کرون', 'callback_data' => 'smartcron_show_cmd']],
    ]], JSON_UNESCAPED_UNICODE);
}

/** نسخه 2.6.24: یادآوری به ادمین‌ها در پیوی (بدون نیاز به کرون؛ با هر پیام به ربات، حداکثر هر ۶ ساعت) */
function botCronReminderTick($admin_ids)
{
    $dir = __DIR__ . '/cron';
    $tf = $dir . '/cron_reminder.ts';
    $last = is_file($tf) ? intval(@file_get_contents($tf)) : 0;
    if ($last <= 0) {
        // اولین اجرا بعد از آپدیت: ۳۰ دقیقه مهلت تا کرون فرصت اجرا داشته باشد
        @file_put_contents($tf, strval(time() - 21600 + 1800));
        return;
    }
    if ((time() - $last) < 21600) {
        return;
    }
    @file_put_contents($tf, strval(time()));
    $txt = botCronReminderText(false);
    if ($txt === '' || !function_exists('sendmessage')) {
        return;
    }
    $kb = botCronReminderKeyboard();
    foreach ((array) $admin_ids as $ad) {
        if (strval($ad) !== '') {
            @sendmessage($ad, $txt, $kb, 'HTML');
        }
    }
}

function botWatchdogTick()
{
    $dir = __DIR__ . '/cron';
    $tf = $dir . '/watchdog.ts';
    if (is_file($tf) && (time() - intval(@file_get_contents($tf))) < 1800) {
        return;
    }
    @file_put_contents($tf, strval(time()));
    $last = intval(@file_get_contents($dir . '/smart_cron.last'));
    if ($last <= 0 || (time() - $last) < 7200) {
        return;
    }
    $af = $dir . '/watchdog_alert.ts';
    if (is_file($af) && (time() - intval(@file_get_contents($af))) < 21600) {
        return;
    }
    @file_put_contents($af, strval(time()));
    if (function_exists('sendChannelReport')) {
        global $usernamebot;
        $__bn = trim(strval($usernamebot ?? ''));
        $__bn = ($__bn !== '' && strpos($__bn, '{') === false) ? '@' . ltrim($__bn, '@') : '-';
        $__ago = time() - $last;
        $__ago_t = $__ago >= 7200 ? (intval($__ago / 3600) . ' ساعت و ' . intval(($__ago % 3600) / 60) . ' دقیقه') : (intval($__ago / 60) . ' دقیقه');
        sendChannelReport('rpt_tech_error', "🚨 <b>کرون هوشمند اجرا نمی‌شود</b>\n🤖 ربات: <b>{$__bn}</b>\n\nآخرین اجرا: {$__ago_t} پیش\nاخطار حجم/زمان و حذف فاکتورهای پرداخت‌نشده انجام نمی‌شود.\nکرون سرور را بررسی کنید (تنظیمات ← کرون ← «📋 دستور کرون سیستم»).");
    }
}

/** نسخه 2.4.4: خلاصه روزانه (از کرون هوشمند، ۲۳:۵۵ به بعد، روزی یک‌بار) */
function botRptJ($fmt, $ts, $tr = 'fa')
{
    if (function_exists('jdate')) {
        return jdate($fmt, intval($ts), '', 'Asia/Tehran', $tr);
    }
    return date('Y-m-d', intval($ts));
}

/** نسخه 2.6.6: دوره‌های گزارش در ساعت اول روز (روزانه؛ شنبه هفتگی؛ اول ماه شمسی ماهانه) */
function botReportPeriods(DateTime $now)
{
    $tz = $now->getTimezone();
    $out = [];
    $today0 = (clone $now)->setTime(0, 0, 0);
    $yest0 = (clone $today0)->modify('-1 day');
    $out[] = [
        'kind' => 'daily', 'rpt' => 'rpt_daily', 'key' => $yest0->format('Y-m-d'),
        'from' => $yest0->getTimestamp(), 'to' => $today0->getTimestamp(),
        'title' => "📊 <b>گزارش روزانه</b>\n🗓 " . botRptJ('l j F Y', $yest0->getTimestamp()),
    ];
    if ($now->format('w') === '6') {
        $w0 = (clone $today0)->modify('-7 days');
        $out[] = [
            'kind' => 'weekly', 'rpt' => 'rpt_weekly', 'key' => $w0->format('Y-m-d'),
            'from' => $w0->getTimestamp(), 'to' => $today0->getTimestamp(),
            'title' => "🗓 <b>گزارش هفتگی</b>\n📆 " . botRptJ('j F', $w0->getTimestamp()) . ' تا ' . botRptJ('j F Y', $yest0->getTimestamp()),
        ];
    }
    if (function_exists('jdate') && function_exists('jalali_to_gregorian')
        && intval(jdate('j', $now->getTimestamp(), '', 'Asia/Tehran', 'en')) === 1) {
        $jy = intval(jdate('Y', $now->getTimestamp(), '', 'Asia/Tehran', 'en'));
        $jm = intval(jdate('n', $now->getTimestamp(), '', 'Asia/Tehran', 'en'));
        $pm = $jm - 1;
        $py = $jy;
        if ($pm < 1) {
            $pm = 12;
            $py--;
        }
        $g = jalali_to_gregorian($py, $pm, 1);
        if (is_array($g) && count($g) >= 3) {
            $m0 = new DateTime(sprintf('%04d-%02d-%02d 00:00:00', $g[0], $g[1], $g[2]), $tz);
            $out[] = [
                'kind' => 'monthly', 'rpt' => 'rpt_monthly', 'key' => sprintf('%04d-%02d', $py, $pm),
                'from' => $m0->getTimestamp(), 'to' => $today0->getTimestamp(),
                'title' => "📅 <b>گزارش ماهانه</b>\n🗓 " . botRptJ('F Y', $m0->getTimestamp()),
            ];
        }
    }
    return $out;
}

/** نسخه 2.6.6: عکس تعداد کل کاربران در شروع هر روز (برای «کاربر جدید» هر دوره) */
function botReportUserSnapshot(DateTime $now)
{
    global $pdo;
    $dir = __DIR__ . '/cron';
    $key = $now->format('Y-m-d');
    $mf = $dir . '/user_snapshot.date';
    if (trim(strval(@file_get_contents($mf))) === $key) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS report_user_snapshot (
            d CHAR(10) NOT NULL PRIMARY KEY,
            total INT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ins = $pdo->prepare("INSERT IGNORE INTO report_user_snapshot (d, total) VALUES (?, ?)");
        // عدد ذخیره‌شده نسخه‌های قبل (ساعت ۲۳:۵۵) ≈ شروع روز بعد
        $prev = json_decode(strval(@file_get_contents($dir . '/daily_users.json')), true);
        if (is_array($prev) && !empty($prev['date']) && isset($prev['total'])) {
            $pd = DateTime::createFromFormat('Y-m-d H:i:s', strval($prev['date']) . ' 00:00:00', $now->getTimezone());
            if ($pd) {
                $pd->modify('+1 day');
                $ins->execute([$pd->format('Y-m-d'), intval($prev['total'])]);
            }
        }
        $ins->execute([$key, botAdmCount("SELECT COUNT(*) FROM user")]);
        @file_put_contents($mf, $key);
    } catch (Throwable $e) {
        error_log('user snapshot: ' . $e->getMessage());
    }
}

function botReportUsersAt($ts)
{
    global $pdo;
    try {
        $d = (new DateTime('@' . intval($ts)))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('Y-m-d');
        $st = $pdo->prepare("SELECT total FROM report_user_snapshot WHERE d = ? LIMIT 1");
        $st->execute([$d]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null) ? null : intval($v);
    } catch (Throwable $e) {
        return null;
    }
}

/** نسخه 2.6.6: متن گزارش یک دوره [from, to) */
function botPeriodReportText($title, $from, $to)
{
    global $pdo;
    $from = intval($from);
    $to = intval($to);
    $len = max(1, $to - $from);
    $n = function ($v) {
        return number_format(intval($v));
    };
    if (function_exists('ensureSalesLedger')) {
        ensureSalesLedger();
    }
    if (function_exists('ensureWalletLog')) {
        ensureWalletLog();
    }
    // فروش به تفکیک نوع
    $types = [];
    $cnt = 0;
    $sum = 0;
    try {
        $st = $pdo->prepare("SELECT sale_type, COUNT(*) AS c, COALESCE(SUM(price),0) AS s FROM sales_ledger WHERE created_at >= ? AND created_at < ? GROUP BY sale_type");
        $st->execute([$from, $to]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $types[strval($r['sale_type'])] = [intval($r['c']), intval($r['s'])];
            $cnt += intval($r['c']);
            $sum += intval($r['s']);
        }
    } catch (Throwable $e) {
    }
    $prev = 0;
    try {
        $st = $pdo->prepare("SELECT COALESCE(SUM(price),0) FROM sales_ledger WHERE created_at >= ? AND created_at < ?");
        $st->execute([$from - $len, $from]);
        $prev = intval($st->fetchColumn());
    } catch (Throwable $e) {
    }
    $cmp = '';
    if ($prev > 0) {
        $pc = intval(round(($sum - $prev) * 100 / $prev));
        $cmp = "\n" . ($pc >= 0 ? '📈' : '📉') . " نسبت به دوره قبل: <b>" . ($pc > 0 ? '+' : '') . $pc . "٪</b>";
    }
    $names = ['buy' => 'خرید', 'renew' => 'تمدید', 'extra_volume' => 'حجم اضافه', 'reseller_volume' => 'حجم نمایندگی'];
    $brk = '';
    foreach (array_merge(array_keys($names), array_diff(array_keys($types), array_keys($names))) as $k) {
        if (!isset($types[$k])) {
            continue;
        }
        $brk .= "\n   • " . ($names[$k] ?? $k) . ": " . $n($types[$k][0]) . " عدد | " . $n($types[$k][1]) . " ت";
    }
    // واریز به کیف پول
    $dep_c = 0;
    $dep_s = 0;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) AS c, COALESCE(SUM(amount),0) AS s FROM wallet_log WHERE type = 'deposit' AND created_at >= ? AND created_at < ?");
        $st->execute([$from, $to]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        $dep_c = intval($r['c'] ?? 0);
        $dep_s = intval($r['s'] ?? 0);
    } catch (Throwable $e) {
    }
    // کاربر جدید
    $total_users = botAdmCount("SELECT COUNT(*) FROM user");
    $ua = botReportUsersAt($from);
    $ub = botReportUsersAt($to);
    $new_users = ($ua !== null && $ub !== null) ? $n(max(0, $ub - $ua)) : '—';
    // تبدیل تست به خرید
    $testers = 0;
    $conv = 0;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) AS testers, COALESCE(SUM(x.conv),0) AS conv FROM (
                SELECT t.id_user, ((SELECT COUNT(*) FROM sales_ledger s WHERE s.id_user = t.id_user AND s.sale_type = 'buy' AND s.created_at >= t.ts) > 0) AS conv
                FROM (SELECT id_user, MIN(CAST(time_sell AS UNSIGNED)) AS ts FROM invoice
                      WHERE name_product = 'usertest' AND time_sell REGEXP '^[0-9]{9,}$'
                        AND CAST(time_sell AS UNSIGNED) >= ? AND CAST(time_sell AS UNSIGNED) < ?
                      GROUP BY id_user) t
            ) x");
        $st->execute([$from, $to]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        $testers = intval($r['testers'] ?? 0);
        $conv = intval($r['conv'] ?? 0);
    } catch (Throwable $e) {
    }
    $conv_pct = $testers > 0 ? (' (' . intval(round($conv * 100 / $testers)) . '٪)') : '';
    // در حال انقضا
    $tsx = "(CASE WHEN time_sell REGEXP '^[0-9]{9,}$' THEN CAST(time_sell AS UNSIGNED) ELSE UNIX_TIMESTAMP(time_sell) END)";
    $exp3 = 0;
    $exp7 = 0;
    try {
        $st = $pdo->prepare("SELECT
                SUM(({$tsx} + CAST(Service_time AS UNSIGNED) * 86400) BETWEEN :n AND :n3) AS e3,
                SUM(({$tsx} + CAST(Service_time AS UNSIGNED) * 86400) BETWEEN :n2 AND :n7) AS e7
            FROM invoice WHERE (Status = 'active' OR Status = 'sendedwarn') AND name_product != 'usertest'
              AND CAST(Service_time AS UNSIGNED) > 0 AND {$tsx} > 0");
        $now = time();
        $st->execute([':n' => $now, ':n3' => $now + 3 * 86400, ':n2' => $now, ':n7' => $now + 7 * 86400]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        $exp3 = intval($r['e3'] ?? 0);
        $exp7 = intval($r['e7'] ?? 0);
    } catch (Throwable $e) {
    }
    $wait_c = 0;
    $wait_s = 0;
    try {
        $r = $pdo->query("SELECT COUNT(*) AS c, COALESCE(SUM(CAST(price AS UNSIGNED)),0) AS s FROM Payment_report WHERE payment_Status = 'waiting'")->fetch(PDO::FETCH_ASSOC);
        $wait_c = intval($r['c'] ?? 0);
        $wait_s = intval($r['s'] ?? 0);
    } catch (Throwable $e) {
    }
    $act = botAdmCount("SELECT COUNT(*) FROM invoice WHERE (Status = 'active' OR Status = 'sendedwarn') AND name_product != 'usertest'");
    $bal = botAdmCount("SELECT COALESCE(SUM(CAST(Balance AS SIGNED)),0) FROM user");

    return $title . "\n\n"
        . "🛒 <b>فروش و درآمد:</b> <b>" . $n($cnt) . "</b> عدد | <b>" . $n($sum) . "</b> تومان" . $cmp . $brk
        . "\n\n💳 واریز به کیف پول: <b>" . $n($dep_s) . "</b> تومان (" . $n($dep_c) . " تراکنش)"
        . "\n👤 کاربر جدید: <b>{$new_users}</b> (کل: " . $n($total_users) . ")"
        . "\n🧪 اکانت تست: <b>" . $n($testers) . "</b> | خرید بعد از تست: <b>" . $n($conv) . "</b>" . $conv_pct
        . "\n\n⏳ در حال انقضا: ۳ روز آینده <b>" . $n($exp3) . "</b> | ۷ روز آینده <b>" . $n($exp7) . "</b>"
        . "\n📦 سرویس فعال: <b>" . $n($act) . "</b>"
        . "\n🧾 رسید در انتظار: <b>" . $n($wait_c) . "</b> (" . $n($wait_s) . " تومان)"
        . "\n👛 موجودی کیف پول کاربران: <b>" . $n($bal) . "</b> تومان";
}

/**
 * نسخه 2.6.6: گزارش خودکار در ساعت اول روز جدید (۰۰:۰۰ تا ۰۰:۵۹ تهران)
 * روزانه = روز قبل؛ شنبه = هفته قبل؛ اول ماه شمسی = ماه قبل. هر گزارش فقط یک‌بار.
 */
function botDailySummaryTick()
{
    try {
        $tz = new DateTimeZone('Asia/Tehran');
        $now = new DateTime('now', $tz);
    } catch (Throwable $e) {
        return;
    }
    if (!function_exists('jdate') && is_file(__DIR__ . '/jdf.php')) {
        require_once __DIR__ . '/jdf.php';
    }
    botReportUserSnapshot($now);
    if (intval($now->format('G')) !== 0) {
        return;
    }
    $dir = __DIR__ . '/cron';
    foreach (botReportPeriods($now) as $p) {
        $mf = $dir . '/' . $p['kind'] . '_report.date';
        if (trim(strval(@file_get_contents($mf))) === $p['key']) {
            continue;
        }
        @file_put_contents($mf, $p['key']);
        if (function_exists('sendChannelReport')) {
            sendChannelReport($p['rpt'], botPeriodReportText($p['title'], $p['from'], $p['to']));
        }
    }
}

function isReportChannelEnabled($key)
{
    if (!function_exists('getPaySettingValue')) {
        return true;
    }
    ensureReportChannelSettings();
    return strval(getPaySettingValue($key, '1')) === '1';
}


/**
 * اطلاع‌رسانی مسدود شدن کاربر به ادمین‌ها (داخل ربات) و کانال گزارش
 * @param int|string $user_id
 * @param string $username بدون @
 * @param string $reason
 * @param string $source auto_spam | admin
 * @param int|string|null $admin_id اگر توسط ادمین باشد
 */
function notifyUserBlocked($user_id, $username = '-', $reason = '', $source = 'auto_spam', $admin_id = null)
{
    global $textbotlang, $admin_ids;
    $user_id = strval($user_id);
    $username = $username ? ltrim(strval($username), '@') : '-';
    if ($username === '') {
        $username = '-';
    }
    $reason = trim(strval($reason));
    if ($reason === '') {
        $reason = $textbotlang['users']['spamtext'] ?? 'مسدود';
    }

    if ($source === 'admin') {
        $txt = sprintf(
            $textbotlang['Admin']['Report']['block_user']
                ?? "🔒 مسدودسازی\nمدیر: %s\nکاربر: %s\n@%s\nدلیل: %s",
            strval($admin_id ?? '-'),
            $user_id,
            $username,
            $reason
        );
        $channel_key = 'rpt_block';
    } else {
        $txt = sprintf(
            $textbotlang['Admin']['Report']['spam_block']
                ?? "⛔ مسدود خودکار (اسپم)\n🆔 %s\n👤 @%s\n✍️ %s",
            $user_id,
            $username,
            $reason
        );
        $channel_key = 'rpt_spam_block';
    }

    // مسدود دستی ادمین: فقط کانال گزارش
    // مسدود اسپم: هم ربات ادمین هم کانال گزارش
    if ($source !== 'admin') {
        $kb = json_encode([
            'inline_keyboard' => [
                [
                    ['text' => '👤 اطلاعات کاربر', 'callback_data' => 'userinfo_pay_' . $user_id],
                ],
            ],
        ]);
        $admins = is_array($admin_ids ?? null) ? $admin_ids : [];
        if (function_exists('notifyAdmins') && count($admins) > 0) {
            try {
                notifyAdmins('sendmessage', [
                    'text' => $txt,
                    'parse_mode' => 'HTML',
                    'reply_markup' => $kb,
                    'disable_web_page_preview' => true,
                ], $admins);
            } catch (Throwable $e) {
                foreach ($admins as $aid) {
                    if (function_exists('sendmessage')) {
                        sendmessage($aid, $txt, $kb, 'HTML');
                    }
                }
            }
        } else {
            foreach ($admins as $aid) {
                if (function_exists('sendmessage')) {
                    sendmessage($aid, $txt, $kb, 'HTML');
                }
            }
        }
    }

    // کانال گزارش (هر دو حالت)
    if (function_exists('sendChannelReport')) {
        sendChannelReport($channel_key, $txt);
    }
}



/**
 * ساخت بک‌آپ SQL از دیتابیس همین ربات (فقط DB فعلی از config)
 * @return array{ok:bool,path?:string,message?:string,size?:int}
 */
function createDatabaseBackupFile()
{
    global $dbname, $usernamedb, $passworddb, $pdo;
    $db = strval($dbname ?? '');
    $user = strval($usernamedb ?? '');
    $pass = strval($passworddb ?? '');
    if ($db === '' || $user === '') {
        return ['ok' => false, 'message' => 'اطلاعات دیتابیس در config ناقص است.'];
    }
    $dir = sys_get_temp_dir();
    $fname = 'backup_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $db) . '_' . date('Ymd_His') . '.sql';
    $path = rtrim($dir, '/') . '/' . $fname;

    // 1) تلاش با mysqldump
    $mysqldump = trim(strval(@shell_exec('command -v mysqldump 2>/dev/null') ?: ''));
    if ($mysqldump !== '') {
        $cmd = escapeshellcmd($mysqldump)
            . ' --single-transaction --quick --skip-lock-tables --skip-extended-insert --default-character-set=utf8mb4'
            . ' -u ' . escapeshellarg($user);
        if ($pass !== '') {
            $cmd .= ' -p' . escapeshellarg($pass);
        }
        $cmd .= ' ' . escapeshellarg($db) . ' > ' . escapeshellarg($path) . ' 2>/tmp/mirza_mysqldump_err.txt';
        @exec($cmd, $out, $code);
        if ($code === 0 && is_file($path) && filesize($path) > 50) {
            return ['ok' => true, 'path' => $path, 'size' => filesize($path)];
        }
        @unlink($path);
    }

    // 2) بک‌آپ خالص PHP از جداول همین دیتابیس
    try {
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            return ['ok' => false, 'message' => 'اتصال PDO در دسترس نیست.'];
        }
        $fh = fopen($path, 'w');
        if (!$fh) {
            return ['ok' => false, 'message' => 'ساخت فایل موقت ناموفق بود.'];
        }
        fwrite($fh, "-- Mirza bot DB backup\n-- Database: {$db}\n-- Date: " . date('Y-m-d H:i:s') . "\n\n");
        fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $table = strval($table);
            $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`')->fetch(PDO::FETCH_NUM);
            if ($create && isset($create[1])) {
                fwrite($fh, "DROP TABLE IF EXISTS `{$table}`;\n");
                fwrite($fh, $create[1] . ";\n\n");
            }
            $rows = $pdo->query('SELECT * FROM `' . str_replace('`', '``', $table) . '`');
            while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                $cols = array_map(function ($c) {
                    return '`' . str_replace('`', '``', $c) . '`';
                }, array_keys($row));
                $vals = [];
                foreach ($row as $v) {
                    if ($v === null) {
                        $vals[] = 'NULL';
                    } else {
                        $vals[] = $pdo->quote(strval($v));
                    }
                }
                fwrite($fh, 'INSERT INTO `' . $table . '` (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ");\n");
            }
            fwrite($fh, "\n");
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);
        if (!is_file($path) || filesize($path) < 20) {
            @unlink($path);
            return ['ok' => false, 'message' => 'فایل بک‌آپ خالی است.'];
        }
        return ['ok' => true, 'path' => $path, 'size' => filesize($path)];
    } catch (Throwable $e) {
        @unlink($path);
        return ['ok' => false, 'message' => 'خطا: ' . $e->getMessage()];
    }
}

/**
 * بک‌آپ می‌گیرد و برای ادمین + کانال گزارش (در صورت تنظیم) می‌فرستد
 */
/** v2.6.162: تست سلامت فایل بکاپ - کامل بودن، وجود همه جدولها، تعداد ردیف جدولهای اصلی */
function verifyDatabaseBackupFile($path)
{
    global $pdo;
    $out = ['ok' => false, 'problems' => [], 'tables' => []];
    if (!is_file($path) || filesize($path) < 50) {
        $out['problems'][] = 'فایل بکاپ وجود ندارد یا خالی است';
        return $out;
    }
    $fh = @fopen($path, 'rb');
    if (!$fh) {
        $out['problems'][] = 'فایل بکاپ باز نشد';
        return $out;
    }
    $counts = [];
    $creates = [];
    $last = '';
    while (($ln = fgets($fh)) !== false) {
        if (strncmp($ln, 'INSERT INTO `', 13) === 0) {
            $e = strpos($ln, '`', 13);
            if ($e !== false) {
                $t = substr($ln, 13, $e - 13);
                $counts[$t] = ($counts[$t] ?? 0) + 1;
            }
        } elseif (strncmp($ln, 'CREATE TABLE `', 14) === 0) {
            $e = strpos($ln, '`', 14);
            if ($e !== false) {
                $creates[substr($ln, 14, $e - 14)] = true;
            }
        }
        $tr = trim($ln);
        if ($tr !== '') {
            $last = $tr;
        }
    }
    fclose($fh);
    if (strpos($last, 'Dump completed') === false && strpos($last, 'FOREIGN_KEY_CHECKS=1') === false) {
        $out['problems'][] = 'فایل ناقص است (انتهای بکاپ پیدا نشد)';
    }
    try {
        $live = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $missing = [];
        foreach ($live as $lt) {
            if (!isset($creates[strval($lt)])) {
                $missing[] = strval($lt);
            }
        }
        if (!empty($missing)) {
            $out['problems'][] = 'جدول در بکاپ نیست: ' . implode(', ', array_slice($missing, 0, 10));
        }
        foreach (['user', 'invoice', 'Payment_report'] as $kt) {
            if (!in_array($kt, $live, true)) {
                continue;
            }
            $lc = intval($pdo->query('SELECT COUNT(*) FROM `' . $kt . '`')->fetchColumn());
            $bc = intval($counts[$kt] ?? 0);
            $out['tables'][$kt] = [$lc, $bc];
            $tol = max(5, intval(ceil($lc * 0.01)));
            if (abs($lc - $bc) > $tol) {
                $out['problems'][] = "ردیفهای {$kt}: بکاپ {$bc} / دیتابیس {$lc}";
            }
        }
    } catch (Throwable $e) {
        $out['problems'][] = 'خطا در مقایسه با دیتابیس: ' . $e->getMessage();
    }
    $out['ok'] = empty($out['problems']);
    return $out;
}

function ensureDatabaseBackupSettings()
{
    ensurePaySetting('backup_send_admin', '0');
    ensurePaySetting('backup_send_channel', '0');
    ensurePaySetting('backup_cron_enabled', '0');
    ensurePaySetting('backup_cron_hours', '24');
}

function getBackupCronHours()
{
    ensureDatabaseBackupSettings();
    $h = intval(getPaySettingValue('backup_cron_hours', '24'));
    if ($h < 1) {
        $h = 1;
    }
    if ($h > 168) {
        $h = 168;
    }
    return $h;
}

function getBotDomainPathForCron()
{
    global $domainhosts;
    $host = trim(strval($domainhosts ?? ''));
    $host = preg_replace('#^https?://#i', '', $host);
    $host = rtrim($host, '/');
    return $host;
}

/** آیا این خط کرون، بک‌آپ همین ربات است؟ (فقط مسیر کامل دامنه+پوشه با مرز دقیق) */
function isBackupCronLineForThisBot($line)
{
    $line = strval($line);
    if (strpos($line, 'backup_cron.php') === false) {
        return false;
    }
    $full = '';
    if (function_exists('getBotCronPathKey')) {
        $full = getBotCronPathKey();
    } elseif (function_exists('getBotDomainPathForCron')) {
        $full = strtolower(getBotDomainPathForCron());
    }
    if ($full === '') {
        return false;
    }
    if (function_exists('cronLineContainsBotPath')) {
        return cronLineContainsBotPath($line, $full);
    }
    return strpos(strtolower($line), strtolower($full)) !== false;
}

function getBackupCronCommandLine()
{
    $host = getBotDomainPathForCron();
    $h = getBackupCronHours();
    if ($h >= 24 && $h % 24 === 0) {
        $days = max(1, intval($h / 24));
        if ($days === 1) {
            $sched = '0 3 * * *';
        } else {
            $sched = '0 3 */' . $days . ' * *';
        }
    } elseif ($h >= 1) {
        $sched = '0 */' . $h . ' * * *';
    } else {
        $sched = '0 3 * * *';
    }
    // مثل بقیه کرون‌های ربات — با path کامل دامنه
    return "{$sched} curl -s " . botCronUrl('backup_cron.php') . " >/dev/null 2>&1";
}

/**
 * نصب/حذف کرون بک‌آپ فقط برای همین ربات (دامنه + backup_cron.php)
 * توجه: crontab کاربر اجرای PHP (معمولاً www-data) است نه لزوماً root
 */
function syncBackupCron($enabled)
{
    $enabled = (bool) $enabled;
    $who = '';
    if (botCronShellAvailable()) {
        $who = trim(strval(@shell_exec('whoami 2>/dev/null') ?: ''));
    }
    if (!botCronShellAvailable()) {
        return [
            'ok' => false,
            'message' => '❌ shell_exec روی سرور غیرفعال است؛ نمی‌توان crontab را از ربات تغییر داد.',
            'line' => '',
            'user' => $who,
        ];
    }
    $path = function_exists('getBotCronPathKey') ? getBotCronPathKey() : getBotDomainPathForCron();
    if ($path === '') {
        return [
            'ok' => false,
            'message' => '❌ دامنه ربات (domainhosts در config) خالی است.',
            'line' => '',
            'user' => $who,
        ];
    }

    $existing = @shell_exec('crontab -l 2>/dev/null');
    if (!is_string($existing) || stripos($existing, 'no crontab') !== false) {
        $existing = '';
    }

    $kept = [];
    foreach (preg_split("/\r\n|\n|\r/", $existing) as $line) {
        if ($line === '' || $line === false) {
            continue;
        }
        // فقط خط backup همین ربات را بردار
        if (isBackupCronLineForThisBot($line)) {
            continue;
        }
        $kept[] = $line;
    }

    $new_line = '';
    if ($enabled) {
        $new_line = getBackupCronCommandLine();
        $kept[] = $new_line;
    }

    $content = implode("\n", $kept);
    if ($content !== '' && substr($content, -1) !== "\n") {
        $content .= "\n";
    }

    $tmp = '/tmp/crontab_mirza_backup_' . getmypid() . '_' . time() . '.txt';
    if (@file_put_contents($tmp, $content) === false) {
        return [
            'ok' => false,
            'message' => '❌ نوشتن فایل موقت crontab ناموفق بود.',
            'line' => $new_line,
            'user' => $who,
        ];
    }

    // اعمال crontab
    $out = [];
    $code = 0;
    if (trim($content) === '') {
        @exec('crontab -r 2>/tmp/mirza_cron_err.txt', $out, $code);
    } else {
        @exec('crontab ' . escapeshellarg($tmp) . ' 2>/tmp/mirza_cron_err.txt', $out, $code);
    }
    @unlink($tmp);

    $after = @shell_exec('crontab -l 2>/dev/null');
    if (!is_string($after)) {
        $after = '';
    }
    $found = false;
    $found_line = '';
    foreach (preg_split("/\r\n|\n|\r/", $after) as $ln) {
        if (isBackupCronLineForThisBot($ln)) {
            $found = true;
            $found_line = $ln;
            break;
        }
    }

    $user_hint = $who !== '' ? "\n👤 کاربر crontab: <code>{$who}</code>\n(اگر با root چک می‌کنید: <code>crontab -u {$who} -l | grep backup_cron</code>)" : '';

    if ($enabled) {
        if ($found) {
            return [
                'ok' => true,
                'message' => '✅ کرون بک‌آپ نصب شد (هر ' . getBackupCronHours() . " ساعت).\n<code>" . htmlspecialchars($found_line, ENT_QUOTES, 'UTF-8') . '</code>' . $user_hint,
                'line' => $found_line,
                'user' => $who,
            ];
        }
        $err = @file_get_contents('/tmp/mirza_cron_err.txt');
        return [
            'ok' => false,
            'message' => '❌ کرون در crontab تأیید نشد.'
                . ($err ? ("\n" . htmlspecialchars(trim($err), ENT_QUOTES, 'UTF-8')) : '')
                . $user_hint
                . "\nخط موردنظر:\n<code>" . htmlspecialchars($new_line, ENT_QUOTES, 'UTF-8') . '</code>',
            'line' => $new_line,
            'user' => $who,
        ];
    }

    // disable
    if (!$found) {
        return [
            'ok' => true,
            'message' => '✅ کرون بک‌آپ این ربات از crontab حذف شد.' . $user_hint,
            'line' => '',
            'user' => $who,
        ];
    }
    return [
        'ok' => false,
        'message' => '⚠️ حذف کامل تأیید نشد؛ هنوز خطی با backup_cron برای این دامنه هست.' . $user_hint,
        'line' => $found_line,
        'user' => $who,
    ];
}

function buildBackupSettingsKeyboard()
{
    ensureDatabaseBackupSettings();
    $on = '✅';
    $off = '❌';
    $to_admin = getPaySettingValue('backup_send_admin', '0') === '1';
    $to_ch = getPaySettingValue('backup_send_channel', '0') === '1';
    $cron_on = getPaySettingValue('backup_cron_enabled', '0') === '1';
    $hours = getBackupCronHours();
    return json_encode([
        'inline_keyboard' => [
            [['text' => '📥 بک‌آپ الان', 'callback_data' => 'backup_now']],
            [
                ['text' => ($to_admin ? $on : $off) . ' ارسال به ربات (ادمین)', 'callback_data' => 'backup_tog_admin'],
                ['text' => ($to_ch ? $on : $off) . ' ارسال به کانال گزارش', 'callback_data' => 'backup_tog_channel'],
            ],
            [['text' => ($cron_on ? $on : $off) . ' بک‌آپ خودکار (کرون)', 'callback_data' => 'backup_tog_cron']],
            [['text' => '⏱ فاصله: هر ' . $hours . ' ساعت', 'callback_data' => 'backup_set_hours']],
            [['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'nav_settings']],
        ],
    ], JSON_UNESCAPED_UNICODE);
}

function backupSettingsText()
{
    ensureDatabaseBackupSettings();
    $to_admin = getPaySettingValue('backup_send_admin', '0') === '1';
    $to_ch = getPaySettingValue('backup_send_channel', '0') === '1';
    $cron_on = getPaySettingValue('backup_cron_enabled', '0') === '1';
    $hours = getBackupCronHours();
    $txt = "💾 <b>پشتیبان‌گیری دیتابیس</b>\n\n";
    $txt .= "از این بخش می‌توانید بک‌آپ بگیرید و مقصد ارسال و کرون خودکار را تنظیم کنید.\n\n";
    $txt .= "🤖 ارسال به ربات: <b>" . ($to_admin ? 'روشن' : 'خاموش') . "</b>\n";
    $txt .= "📢 ارسال به کانال گزارش: <b>" . ($to_ch ? 'روشن' : 'خاموش') . "</b>\n";
    $txt .= "⏰ بک‌آپ خودکار: <b>" . ($cron_on ? 'روشن' : 'خاموش') . "</b>\n";
    $txt .= "⏱ فاصله: <b>هر {$hours} ساعت</b>\n\n";
    $txt .= "• دکمه «بک‌آپ الان» همیشه فایل را برای شما می‌فرستد.\n";
    $txt .= "• اگر «ارسال به کانال گزارش» روشن باشد، همان فایل به کانال هم می‌رود.\n";
    $txt .= "• کرون خودکار فقط وقتی مقصدی روشن باشد مفید است.";
    return $txt;
}

/**
 * @param int|null $admin_chat_id اگر ست شود (دستی)، همیشه به این چت هم ارسال می‌شود
 * @param bool $force_admin_chat برای بک‌آپ دستی
 */
function runDatabaseBackupAndSend($admin_chat_id = null, $force_admin_chat = false)
{
    global $dbname, $setting, $adminnumber, $admin_ids;

    ensureDatabaseBackupSettings();
    $to_admin_setting = getPaySettingValue('backup_send_admin', '0') === '1';
    $to_channel = getPaySettingValue('backup_send_channel', '0') === '1';

    $res = createDatabaseBackupFile();
    if (empty($res['ok']) || empty($res['path'])) {
        return ['ok' => false, 'message' => $res['message'] ?? 'بک‌آپ ناموفق بود.'];
    }
    $path = $res['path'];
    $size = intval($res['size'] ?? @filesize($path));
    $__vf = function_exists('verifyDatabaseBackupFile') ? verifyDatabaseBackupFile($path) : null;
    $__vf_line = '';
    if (is_array($__vf)) {
        $__vf_parts = [];
        foreach ($__vf['tables'] as $__vt => $__vc) {
            $__vf_parts[] = "{$__vt}: {$__vc[1]}/{$__vc[0]}";
        }
        $__vf_tbl = !empty($__vf_parts) ? ' (' . implode(' | ', $__vf_parts) . ')' : '';
        if (!empty($__vf['ok'])) {
            $__vf_line = "\n✅ تست سلامت بکاپ: سالم" . $__vf_tbl;
        } else {
            $__vf_line = "\n⚠️ تست سلامت بکاپ: ناموفق";
            if (function_exists('sendChannelReport')) {
                $__vf_msg = "🚨 <b>تست سلامت بکاپ ناموفق بود</b>\n\n";
                foreach ($__vf['problems'] as $__vp) {
                    $__vf_msg .= '• ' . htmlspecialchars(strval($__vp), ENT_QUOTES, 'UTF-8') . "\n";
                }
                if ($__vf_tbl !== '') {
                    $__vf_msg .= "\n📊 بکاپ/دیتابیس:" . htmlspecialchars($__vf_tbl, ENT_QUOTES, 'UTF-8');
                }
                $__vf_msg .= "\n\nفایل بکاپ همچنان ارسال میشود، ولی قبل از اتکا به آن بررسیاش کنید.";
                sendChannelReport('rpt_tech_error', $__vf_msg);
            }
        }
    }
    $size_h = $size >= 1048576
        ? (round($size / 1048576, 2) . ' MB')
        : (round($size / 1024, 1) . ' KB');
    $caption_plain = "💾 بک‌آپ دیتابیس\n"
        . "🗄 " . strval($dbname ?? '') . "\n"
        . "📦 حجم: {$size_h}\n"
        . "🕐 " . date('Y-m-d H:i:s');

    $caption_plain .= $__vf_line;
    $sent_admin = false;
    $sent_channel = false;
    $targets_admin = [];

    if ($force_admin_chat && $admin_chat_id) {
        $targets_admin[] = intval($admin_chat_id);
    }
    if ($to_admin_setting) {
        $main = intval($adminnumber ?? 0);
        if ($main > 0) {
            $targets_admin[] = $main;
        }
        if (!empty($admin_ids) && is_array($admin_ids)) {
            foreach ($admin_ids as $aid) {
                $targets_admin[] = intval($aid);
            }
        }
    }
    $targets_admin = array_values(array_unique(array_filter($targets_admin)));

    foreach ($targets_admin as $cid) {
        try {
            if (function_exists('sendDocument')) {
                sendDocument($cid, $path, $caption_plain);
            } else {
                telegram('sendDocument', [
                    'chat_id' => $cid,
                    'document' => new CURLFile($path),
                    'caption' => mb_substr($caption_plain, 0, 900),
                ]);
            }
            $sent_admin = true;
        } catch (Throwable $e) {
            error_log('backup send admin ' . $cid . ': ' . $e->getMessage());
        }
    }

    if ($to_channel) {
        try {
            $ch = '';
            if (is_array($setting ?? null) && !empty($setting['Channel_Report']) && strval($setting['Channel_Report']) !== '0' && strval($setting['Channel_Report']) !== '-') {
                $ch = strval($setting['Channel_Report']);
            } else {
                $st = select('setting', '*', null, null, 'select');
                if (is_array($st) && !empty($st['Channel_Report']) && strval($st['Channel_Report']) !== '0' && strval($st['Channel_Report']) !== '-') {
                    $ch = strval($st['Channel_Report']);
                }
            }
            if ($ch !== '') {
                telegram('sendDocument', [
                    'chat_id' => $ch,
                    'document' => new CURLFile($path),
                    'caption' => mb_substr($caption_plain, 0, 900),
                ]);
                $sent_channel = true;
            }
        } catch (Throwable $e) {
            error_log('backup send channel: ' . $e->getMessage());
        }
    }

    @unlink($path);

    if (!$sent_admin && !$sent_channel) {
        return [
            'ok' => false,
            'message' => 'فایل ساخته شد ولی به هیچ مقصدی ارسال نشد. مقصد ارسال را روشن کنید یا دوباره دستی بگیرید.',
        ];
    }
    $msg = "✅ بک‌آپ ارسال شد.\n📦 حجم: {$size_h}";
    if ($sent_admin) {
        $msg .= "\n🤖 به ربات (ادمین) ارسال شد.";
    }
    if ($sent_channel) {
        $msg .= "\n📢 به کانال گزارش ارسال شد.";
    } elseif ($to_channel) {
        $msg .= "\n⚠️ کانال گزارش تنظیم نشده یا ارسال نشد.";
    }
    return ['ok' => true, 'message' => $msg, 'size' => $size];
}

/** سازگاری با نام قبلی */
function runManualDatabaseBackupAndSend($admin_chat_id)
{
    return runDatabaseBackupAndSend($admin_chat_id, true);
}

// v2.6.171: قابلیت "تایید معرف قبلی" - کاملا مجزا از سیستم مشارکت در فروش/پورسانت.
// فقط کاربر تازه‌وارد (نه عضو قدیمی) و فقط وقتی قابلیت روشن باشد را قفل می‌کند.
// خروجی true یعنی پردازش فعلی باید متوقف شود (return در index.php)؛ false یعنی ادامه بده.
function botRequirePrevUserGate($from_id, &$user, $text, $datain, $username, $user_existed_before = true)
{
    global $pdo, $setting, $admin_ids, $textbotlang, $datatextbot;
    if (!isset($setting['require_prev_user']) || strval($setting['require_prev_user']) !== '1') {
        return false;
    }
    if (!is_array($user)) {
        return false;
    }
    // تایید شده (یوزرنیم درست یا تایید دستی ادمین) -- همیشه آزاد
    if (intval($user['prev_user_check'] ?? 0) === 1) {
        return false;
    }
    // v2.6.176: اگر این کاربر قبلاً صراحتاً وارد گیت شده و پیام سوال را دیده (prev_user_locked=1)،
    // باید قفل بماند حتی اگر prev_user_exempt به هر دلیلی (مثلاً یک migration آینده که به اشتباه
    // آن را برای کل جدول 1 میکند) دوباره 1 شده باشد. این یک محافظ غیرقابلدورزدن است.
    if (intval($user['prev_user_locked'] ?? 0) !== 1 && intval($user['prev_user_exempt'] ?? 0) === 1) {
        return false;
    }
    // دکمه پشتیبانی همیشه باز است
    if (isset($datain) && $datain === 'support') {
        return false;
    }
    // v2.6.179: کاربری که در میانه نوشتن پیام پشتیبانی است (step=gettextpm) نباید پیام بعدیاش
    // به عنوان تلاش برای ارسال یوزرنیم بررسی شود؛ باید مستقیم به مسیر پشتیبانی برسد
    if (is_array($user) && strval($user['step'] ?? '') === 'gettextpm') {
        return false;
    }
    $__support_label = ($textbotlang['users']['status']['Support'] ?? null) ?: "\xF0\x9F\x8E\x9F\x20\xD9\xBE\xD8\xB4\xD8\xAA\xDB\x8C\xD8\xA8\xD8\xA7\xD9\x86\xDB\x8C";
    $kb_support = json_encode(['inline_keyboard' => [[['text' => $__support_label, 'callback_data' => 'support']]]], JSON_UNESCAPED_UNICODE);
    $ask_text = "\xF0\x9F\x94\x92\x20\xD9\x84\xD8\xB7\xD9\x81\xD8\xA7\x20\xD8\xAC\xD9\x87\xD8\xAA\x20\xD8\xA7\xD8\xAD\xD8\xB1\xD8\xA7\xD8\xB2\x20\xD9\x87\xD9\x88\xDB\x8C\xD8\xAA\xD8\x8C\x20\xD8\xA2\xDB\x8C\xD8\xAF\xDB\x8C\x20\xD8\xAA\xD9\x84\xDA\xAF\xD8\xB1\xD8\xA7\xD9\x85\x20\xDB\x8C\xD8\xA7\x20\xD8\xB4\xD9\x86\xD8\xA7\xD8\xB3\xD9\x87\x20\xD8\xB9\xD8\xAF\xD8\xAF\xDB\x8C\x20\xD9\x85\xD8\xB9\xD8\xB1\xD9\x81\x20\xD8\xAE\xD9\x88\xD8\xAF\xD8\xAA\xD9\x88\xD9\x86\x20\xD8\xA8\xD9\x87\x20\xD8\xB1\xD8\xA8\xD8\xA7\xD8\xAA\x20\xD8\xB1\xD9\x88\x20\xD9\x87\xD9\x85\xDB\x8C\xD9\x86\xD8\xAC\xD8\xA7\x20\xD8\xA7\xD8\xB1\xD8\xB3\xD8\xA7\xD9\x84\x20\xDA\xA9\xD9\x86\xDB\x8C\xD8\xAF\x2E\x0A\x28\xD9\x85\xD8\xB9\xD8\xB1\xD9\x81\x20\xD8\xA8\xD8\xA7\xDB\x8C\xD8\xAF\x20\xD8\xA7\xD8\xB2\x20\xD9\x82\xD8\xA8\xD9\x84\x20\xD8\xB9\xD8\xB6\xD9\x88\x20\xD8\xB1\xD8\xA8\xD8\xA7\xD8\xAA\x20\xD8\xA8\xD8\xA7\xD8\xB4\xD8\xAF\x29\x0A\x28\xD8\xB4\xD9\x86\xD8\xA7\xD8\xB3\xD9\x87\x20\xD8\xB9\xD8\xAF\xD8\xAF\xDB\x8C\x20\xD8\xAF\xD8\xA7\xD8\xAE\xD9\x84\x20\xD9\x85\xD8\xB4\xD8\xAE\xD8\xB5\xD8\xA7\xD8\xAA\x20\xDA\xA9\xD8\xA7\xD8\xB1\xD8\xA8\xD8\xB1\xDB\x8C\x20\xD9\x85\xD8\xB9\xD8\xB1\xD9\x81\x20\xD8\xAF\xD8\xB1\x20\xD8\xB1\xD8\xA8\xD8\xA7\xD8\xAA\x20\xD9\x86\xD9\x88\xD8\xB4\xD8\xAA\xD9\x87\x20\xD8\xB4\xD8\xAF\xD9\x87\x20\xD8\xA7\xD8\xB3\xD8\xAA\x2E\x29";
    $err_text = "\xE2\x9D\x8C\x20\xD8\xA7\xDB\x8C\xD9\x86\x20\xDB\x8C\xD9\x88\xD8\xB2\xD8\xB1\xD9\x86\xDB\x8C\xD9\x85\x20\xD8\xAF\xD8\xB1\x20\xD8\xB1\xD8\xA8\xD8\xA7\xD8\xAA\x20\xD9\xBE\xDB\x8C\xD8\xAF\xD8\xA7\x20\xD9\x86\xD8\xB4\xD8\xAF\x2E\x20\xD9\x84\xD8\xB7\xD9\x81\xD8\xA7\x20\xDB\x8C\xD9\x88\xD8\xB2\xD8\xB1\xD9\x86\xDB\x8C\xD9\x85\x20\xD8\xAA\xD9\x84\xDA\xAF\xD8\xB1\xD8\xA7\xD9\x85\x20\xDB\x8C\xD8\xA7\x20\xD8\xB4\xD9\x86\xD8\xA7\xD8\xB3\xD9\x87\x20\xD8\xB9\xD8\xAF\xD8\xAF\xDB\x8C\x20\xD9\x85\xD8\xB9\xD8\xB1\xD9\x81\x20\xD8\xAE\xD9\x88\xD8\xAF\xD8\xAA\xD8\xA7\xD9\x86\x20\xD8\xA8\xD9\x87\x20\xD8\xB1\xD8\xA8\xD8\xA7\xD8\xAA\x20\xD8\xB1\xD9\x88\x20\xD8\xA7\xD8\xB1\xD8\xB3\xD8\xA7\xD9\x84\x20\xDA\xA9\xD9\x86\xDB\x8C\xD8\xAF\xD8\x8C\x20\xD8\xAF\xD8\xB1\x20\xD9\x86\xD9\x87\xD8\xA7\xDB\x8C\xD8\xAA\x20\xD8\xAF\xD8\xB1\x20\xD8\xB5\xD9\x88\xD8\xB1\xD8\xAA\x20\xD9\x88\xD8\xAC\xD9\x88\xD8\xAF\x20\xD9\x85\xD8\xB4\xDA\xA9\xD9\x84\x20\xD8\xA8\xD9\x87\x20\xD9\xBE\xD8\xB4\xD8\xAA\xDB\x8C\xD8\xA8\xD8\xA7\xD9\x86\xDB\x8C\x20\xD9\xBE\xDB\x8C\xD8\xA7\xD9\x85\x20\xD8\xA8\xD8\xAF\xDB\x8C\xD9\x86\x2E";
    // v2.6.176: از همینجا به بعد کاربر صراحتاً وارد گیت شده؛ این پرچم غیرقابلبازگشت ثبت میشود
    // تا حتی اگر prev_user_exempt بعداً به اشتباه دوباره 1 شود، این کاربر همچنان قفل بماند
    if (intval($user['prev_user_locked'] ?? 0) !== 1) {
        try {
            $pdo->prepare("UPDATE user SET prev_user_locked = '1' WHERE id = :id")->execute([':id' => $from_id]);
            $user['prev_user_locked'] = 1;
        } catch (Throwable $e) {
        }
        // v2.6.183: کیبورد پایین صفحه (منوی اصلی) باید تا تایید نشدن کاربر مخفی بماند.
        // نسخه قبلی از یک کاراکتر نامرئی (Zero Width) استفاده میکرد که تلگرام آن را متن خالی
        // در نظر میگرفت و با خطای 400 (text must be non-empty) رد میکرد -- همین باعث میشد
        // پیام اصلاً ارسال نشود و کیبورد قبلی کاربر (مثلاً خرید اشتراک) دست نخورده و قابل کلیک بماند.
        // به جای کاراکتر نامرئی، از یک نویسه واقعی و قابل مشاهده استفاده میشود.
        sendmessage($from_id, "\xF0\x9F\x94\x92", json_encode(['remove_keyboard' => true]), 'HTML');
    }
    // v2.6.184: دکمه پشتیبانی فقط زیر پیام خطا نشان داده شود، نه زیر پیام سوال اولیه
    if (!isset($text) || !is_string($text) || trim($text) === '' || strpos(trim($text), '/') === 0) {
        sendmessage($from_id, $ask_text, null, 'HTML');
        return true;
    }
    $cand = ltrim(trim($text), '@');
    // v2.6.185: احراز با یوزرنیم تلگرام یا شناسه عددی (آیدی) معرف -- هر دو قابل قبول است
    $__is_numeric_id = (bool) preg_match('/^\d{5,15}$/', $cand);
    if (!$__is_numeric_id && !preg_match('/^\w{3,32}$/', $cand)) {
        sendmessage($from_id, $err_text, $kb_support, 'HTML');
        return true;
    }
    try {
        if ($__is_numeric_id) {
            $st = $pdo->prepare("SELECT id, username FROM user WHERE id = :u AND id != :me LIMIT 1");
        } else {
            $st = $pdo->prepare("SELECT id, username FROM user WHERE LOWER(username) = LOWER(:u) AND id != :me LIMIT 1");
        }
        $st->execute([':u' => $cand, ':me' => $from_id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $row = false;
    }
    if (!is_array($row) || empty($row['id'])) {
        sendmessage($from_id, $err_text, $kb_support, 'HTML');
        return true;
    }
    // معتبر: کاربر قدیمی با این یوزرنیم پیدا شد
    $real_username = strval($row['username']);
    try {
        $pdo->prepare("UPDATE user SET prev_user_check = '1', prev_user_verified_by = :u WHERE id = :id")
            ->execute([':u' => $real_username, ':id' => $from_id]);
    } catch (Throwable $e) {
    }
    $user['prev_user_check'] = 1;
    $user['prev_user_verified_by'] = $real_username;
    $ok_text = "\xE2\x9C\x85\x20\xD8\xAA\xD8\xA7\xDB\x8C\xDB\x8C\xD8\xAF\x20\xD8\xB4\xD8\xAF\xD8\x8C\x20\xD8\xAE\xD9\x88\xD8\xB4\x20\xD8\xA7\xD9\x88\xD9\x85\xD8\xAF\xDB\x8C\xD8\xAF\x21";
    // v2.6.186: بعد از تایید موفق، کیبورد اصلی منو باید دوباره نشان داده شود
    // (قبلاً با remove_keyboard حذف شده بود و کاربر هیچ دکمهای نمیدید)
    $__ok_kb = function_exists('buildUserMainKeyboard') ? buildUserMainKeyboard($from_id, $datatextbot ?? null, $setting, $admin_ids) : null;
    sendmessage($from_id, $ok_text, $__ok_kb, 'HTML');
    $uname_disp = ($username && $username !== 'none') ? ('@' . $username) : strval($from_id);
    $admin_text = "\xF0\x9F\x94\x92 <b>\xD8\xAA\xD8\xA7\xDB\x8C\xDB\x8C\xD8\xAF \xD9\x85\xD8\xB9\xD8\xB1\xD9\x81 \xD9\x82\xD8\xA8\xD9\x84\xDB\x8C</b>\n\n\xDA\xA9\xD8\xA7\xD8\xB1\xD8\xA8\xD8\xB1 \xD8\xAC\xD8\xAF\xDB\x8C\xD8\xAF: <a href=\"tg://user?id={$from_id}\">{$uname_disp}</a> ({$from_id})\n\xD9\x85\xD8\xB9\xD8\xB1\xD9\x81: @{$real_username}";
    if (is_array($admin_ids)) {
        foreach ($admin_ids as $aid) {
            sendmessage($aid, $admin_text, null, 'HTML');
        }
    }
    if (function_exists('sendChannelReport')) {
        sendChannelReport('rpt_prevuser_verified', $admin_text);
    }
    return false;
}


function sendChannelReport($key, $text)
{
    if ($text === null || $text === '') {
        return;
    }
    // اگر تأیید رسید در جریان است، گزارش خرید/تمدید را نگه دار تا بعد از پیام تأیید برسد
    $defer_keys = ['rpt_buy', 'rpt_buy_after_pay', 'rpt_extend', 'rpt_extra_volume'];
    if (!empty($GLOBALS['defer_post_payment_reports']) && in_array($key, $defer_keys, true)) {
        if (!isset($GLOBALS['deferred_channel_reports']) || !is_array($GLOBALS['deferred_channel_reports'])) {
            $GLOBALS['deferred_channel_reports'] = [];
        }
        $GLOBALS['deferred_channel_reports'][] = ['key' => $key, 'text' => $text];
        return;
    }
    if (!isReportChannelEnabled($key)) {
        return;
    }
    $setting = select("setting", "*", null, null, "select");
    if (!$setting || empty($setting['Channel_Report'])) {
        return;
    }
    botReportSend($key, $text);
}

/** ارسال گزارش‌های به‌تعویق‌افتاده خرید بعد از پیام تأیید رسید */
function flushDeferredChannelReports()
{
    $list = $GLOBALS['deferred_channel_reports'] ?? [];
    $GLOBALS['deferred_channel_reports'] = [];
    $GLOBALS['defer_post_payment_reports'] = false;
    if (!is_array($list) || count($list) === 0) {
        return;
    }
    foreach ($list as $item) {
        if (!is_array($item) || empty($item['text'])) {
            continue;
        }
        $key = $item['key'] ?? 'rpt_buy';
        // مستقیم ارسال (بدون defer دوباره)
        if (function_exists('isReportChannelEnabled') && !isReportChannelEnabled($key)) {
            continue;
        }
        $setting = select("setting", "*", null, null, "select");
        if (!$setting || empty($setting['Channel_Report'])) {
            continue;
        }
        if (isReportChannelEnabled(strval($item['key'] ?? ''))) {
            botReportSend(strval($item['key'] ?? ''), $item['text']);
        }
    }
}

function buildReportChannelKeyboardBase()
{
    global $textbotlang;
    ensureReportChannelSettings();
    $types = reportChannelTypes();
    $rows = [];
    // نسخه 2.6.26: روشن/خاموش کردن همه با یک دکمه
    $rows[] = [
        ['text' => '✅ همه روشن', 'callback_data' => 'rptall_1'],
        ['text' => '❌ همه خاموش', 'callback_data' => 'rptall_0'],
    ];
    foreach ($types as $key => $label) {
        $on = isReportChannelEnabled($key);
        $mark = $on ? '✅' : '❌';
        $rows[] = [[
            'text' => "{$mark} {$label}",
            'callback_data' => "rptoggle_{$key}"
        ]];
    }
    $rows[] = [['text' => '🔙 بازگشت', 'callback_data' => 'rpch_menu']];
    return json_encode(['inline_keyboard' => $rows]);
}


function logChannelReport($message)
{
    sendChannelReport('rpt_smart_debug', $message);
}

function isPanelUserMissing($dataUser)
{
    // فقط وقتی پنل صریحاً «یوزر نیست» بگوید — خطای شبکه/توکن/timeout هرگز حذف نمی‌کند
    if (!is_array($dataUser) || $dataUser === []) {
        return false;
    }
    $status = strval($dataUser['status'] ?? '');
    if ($status !== 'Unsuccessful') {
        return false;
    }
    $msg = $dataUser['msg'] ?? ($dataUser['detail'] ?? ($dataUser['message'] ?? ''));
    if (is_array($msg) || is_object($msg)) {
        $msg = json_encode($msg, JSON_UNESCAPED_UNICODE);
    }
    $msg = mb_strtolower(trim((string) $msg), 'UTF-8');
    if ($msg === '') {
        return false; // بدون متن مشخص حذف نکن
    }
    // خطاهای دسترسی/شبکه را با «not found» اشتباه نگیر
    foreach (['permission', 'denied', 'timeout', 'timed out', 'connection', 'curl', 'ssl', 'unauthorized', '401', '403', '500', '502', '503'] as $bad) {
        if (strpos($msg, $bad) !== false) {
            return false;
        }
    }
    if (
        strpos($msg, 'not found') !== false
        || strpos($msg, 'does not exist') !== false
        || strpos($msg, 'user not found') !== false
        || strpos($msg, 'یافت نشد') !== false
        || strpos($msg, 'وجود ندارد') !== false
    ) {
        return true;
    }
    return false;
}

/** نسخه 2.6.45: دکمه‌های زیر پیام خطا (پشتیبانی + منوی اصلی) */
function botErrorKeyboard()
{
    global $textbotlang;
    return json_encode(['inline_keyboard' => [
        [['text' => '🎟 پشتیبانی', 'callback_data' => 'support'], ['text' => $textbotlang['users']['backhome'] ?? '🏠 منوی اصلی', 'callback_data' => 'backuser']],
    ]], JSON_UNESCAPED_UNICODE);
}

/** نسخه 2.6.45: پیشنهاد یکباره اکانت تست به کاربری که سرویس ندارد ($mark_only = فقط علامت بزن) */
function botMaybeOfferTest($uid, $mark_only = false)
{
    global $pdo;
    $uid = intval($uid);
    if ($uid <= 0) {
        return;
    }
    try {
        $c = $pdo->query("SHOW COLUMNS FROM user LIKE 'test_offered'");
        if ($c && $c->rowCount() == 0) {
            $pdo->exec("ALTER TABLE user ADD COLUMN test_offered TINYINT NOT NULL DEFAULT 0");
        }
        if ($mark_only) {
            $pdo->prepare("UPDATE user SET test_offered = 1 WHERE id = ?")->execute([strval($uid)]);
            return;
        }
        $u = select("user", "test_offered", "id", $uid, "select");
        if (is_array($u) && intval($u['test_offered'] ?? 0) === 1) {
            return;
        }
        if (!function_exists('botUserCanGetTest') || !botUserCanGetTest($uid)) {
            return;
        }
        $pdo->prepare("UPDATE user SET test_offered = 1 WHERE id = ?")->execute([strval($uid)]);
        $st = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = ?");
        $st->execute([strval($uid)]);
        if (intval($st->fetchColumn()) > 0) {
            return;
        }
        sendmessage($uid, "🧪 <b>اکانت تست رایگان</b>\n\nقبل از خرید، کیفیت سرویس را رایگان امتحان کنید.", json_encode(['inline_keyboard' => [
            [['text' => '🔑 دریافت اکانت تست رایگان', 'callback_data' => 'goto_usertest']],
        ]], JSON_UNESCAPED_UNICODE), 'HTML');
    } catch (Throwable $e) {
    }
}

function buildServiceWarnKeyboard($username, $show_emergency = false, $only_same = false)
{
    global $textbotlang;
    $rows = [];
    // نسخه 2.6.4: تمدید یک‌لمسی با همان پلن فعلی (مستقیم به پیش‌فاکتور تمدید)
    try {
        $__inv = select("invoice", "*", "username", $username, "select");
        $__rp = function_exists('botFindRenewProduct') ? botFindRenewProduct($__inv) : null;
        if ($__rp) {
            $rows[] = [['text' => '🔁 تمدید همان پلن (' . number_format(intval($__rp['price_product'])) . ' ت)', 'callback_data' => 'renewsame_' . $username]];
        }
    } catch (Throwable $e) {
    }
    // نسخه 2.6.45: اخطار زمان/حجم فقط «تمدید همان پلن» (اگر پلن پیدا نشد، دکمه تمدید معمولی)
    if (!$only_same || !$rows) {
        $rows[] = [['text' => $textbotlang['users']['extend']['title'] ?? '🔄 تمدید سرویس', 'callback_data' => 'extend_' . $username]];
    }
    if ($show_emergency) {
        $rows[] = [['text' => $textbotlang['users']['cron']['emergency_btn'] ?? '🆘 تمدید اضطراری (۱روز / ۱گیگ)', 'callback_data' => 'emergency_ext_' . $username]];
    }
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

function buildSmartCronAdminKeyboard()
{
    global $textbotlang;
    ensureSmartCronSettings();
    $on = '✅';
    $off = '❌';
    $hdr = function ($t) {
        return [['text' => $t, 'callback_data' => 'none']];
    };
    $rows = [];
    // نسخه 2.6.71: دستهبندی شده + تنظیم هر گزینه بلافاصله زیر خودش
    $rows[] = $hdr('🧹 — پاکسازی —');
    $rows[] = [['text' => (smartCronFlag('smart_clean_missing', '0') ? $on : $off) . ' حذف فاکتور یوزر غایب پنل', 'callback_data' => 'smartcron_toggle_clean']];

    $rows[] = $hdr('⚠️ — اخطارها —');
    $row_vol = [['text' => (smartCronFlag('smart_warn_volume', '0') ? $on : $off) . ' اخطار حجم', 'callback_data' => 'smartcron_toggle_vol']];
    if (smartCronFlag('smart_warn_volume', '0')) {
        $row_vol[] = ['text' => '⚙️ ' . getPaySettingValue('smart_vol_levels', '90') . '٪', 'callback_data' => 'smartcron_set_vol'];
    }
    $rows[] = $row_vol;
    $row_time = [['text' => (smartCronFlag('smart_warn_time', '0') ? $on : $off) . ' اخطار زمان', 'callback_data' => 'smartcron_toggle_time']];
    if (smartCronFlag('smart_warn_time', '0')) {
        $row_time[] = ['text' => '⚙️ ' . getPaySettingValue('smart_time_days', '3,1') . ' روز', 'callback_data' => 'smartcron_set_time'];
    }
    $rows[] = $row_time;
    $rows[] = [['text' => (smartCronFlag('smart_warn_expired', '0') ? $on : $off) . ' اخطار اتمام سرویس', 'callback_data' => 'smartcron_toggle_exp']];
    $row_rs = [['text' => (smartCronFlag('smart_reseller_warn', '0') ? $on : $off) . ' اخطار حجم Reseller Panel', 'callback_data' => 'smartcron_toggle_reseller']];
    if (smartCronFlag('smart_reseller_warn', '0')) {
        $row_rs[] = ['text' => '⚙️ ' . getPaySettingValue('smart_reseller_vol_levels', '80,90,95') . '٪', 'callback_data' => 'smartcron_set_reseller_vol'];
    }
    $rows[] = $row_rs;

    $rows[] = $hdr('💬 — پیامهای خودکار —');
    $rows[] = [['text' => (smartCronFlag('smart_test_followup', '0') ? $on : $off) . ' پیام بعد از پایان اکانت تست', 'callback_data' => 'smartcron_toggle_tf']];
    $rows[] = [['text' => (smartCronFlag('smart_onhold_guide', '0') ? $on : $off) . ' راهنمای اتصال (24 ساعت وصل نشده)', 'callback_data' => 'smartcron_toggle_og']];
    $rows[] = [['text' => (smartCronFlag('smart_rcpt_remind', '0') ? $on : $off) . ' یادآوری رسید بررسی نشده (30 دقیقه)', 'callback_data' => 'smartcron_toggle_rr']];
    $row_wb = [['text' => (smartCronFlag('smart_winback', '0') ? $on : $off) . ' کد برگشت مشتری (تمدیدنکرده)', 'callback_data' => 'smartcron_toggle_wb']];
    $rows[] = $row_wb;
    if (smartCronFlag('smart_winback', '0')) {
        $rows[] = [
            ['text' => '🏷 درصد: ' . botWinbackSetting('smart_winback_pct', 15, 1, 90) . '٪', 'callback_data' => 'smartcron_set_wb_pct'],
            ['text' => '⏳ بعد از: ' . botWinbackSetting('smart_winback_days', 3, 1, 6) . ' روز', 'callback_data' => 'smartcron_set_wb_days'],
        ];
    }
    $rows[] = [['text' => (smartCronFlag('smart_emergency', '0') ? $on : $off) . ' تمدید اضطراری', 'callback_data' => 'smartcron_toggle_emg']];

    $rows[] = $hdr('🛠 — ابزار و دیباگ —');
    $rows[] = [['text' => (smartCronFlag('smart_debug', '0') ? $on : $off) . ' دیباگ لاگ کانال', 'callback_data' => 'smartcron_toggle_dbg']];
    $rows[] = [['text' => '🔢 تعداد هر اجرا: ' . getPaySettingValue('smart_batch_limit', '20'), 'callback_data' => 'smartcron_set_limit']];
    $rows[] = [
        ['text' => '📋 دستور کرون', 'callback_data' => 'smartcron_show_cmd'],
        ['text' => '🛠 نصب کرون', 'callback_data' => 'smartcron_install_crontab'],
        ['text' => '🗑 حذف کرون', 'callback_data' => 'smartcron_remove_crontab'],
    ];
    $rows[] = [['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'nav_settings']];
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}


function ensurePaySetting($name, $value)
{
    global $pdo;
    $row = select("PaySetting", "ValuePay", "NamePay", $name, "select");
    if ($row === false || $row === null) {
        try {
            $stmt = $pdo->prepare("INSERT INTO PaySetting (NamePay, ValuePay) VALUES (?, ?)");
            $stmt->execute([$name, $value]);
        } catch (Throwable $e) {
        }
    }
}

function getPaySettingValue($name, $default = '')
{
    $row = select("PaySetting", "ValuePay", "NamePay", $name, "select");
    if ($row === false || $row === null || !isset($row['ValuePay']) || $row['ValuePay'] === '') {
        return $default;
    }
    return $row['ValuePay'];
}

/** حداقل و حداکثر مبلغ واریز/فاکتور (تومان) */
function getDepositLimits()
{
    ensurePaySetting('min_deposit', '100000');
    ensurePaySetting('max_deposit', '10000000');
    $min = intval(getPaySettingValue('min_deposit', '100000'));
    $max = intval(getPaySettingValue('max_deposit', '10000000'));
    if ($min < 1000) {
        $min = 1000;
    }
    if ($max < $min) {
        $max = $min;
    }
    return ['min' => $min, 'max' => $max];
}

function formatToman($amount)
{
    return number_format(intval($amount), 0);
}

/**
 * مبلغ برای ساخت فاکتور پرداخت مجاز است؟
 * @return true|string  true یا متن خطا
 */
function validateDepositAmount($amount)
{
    $lim = getDepositLimits();
    $amount = intval($amount);
    if ($amount < $lim['min'] || $amount > $lim['max']) {
        return sprintf(
            "❌ مبلغ باید حداقل %s و حداکثر %s تومان باشد.",
            formatToman($lim['min']),
            formatToman($lim['max'])
        );
    }
    return true;
}

/**
 * وقتی کسری موجودی کمتر از حداقل واریز است — نمی‌توان فاکتور ساخت
 */
function msgShortfallBelowMin($context = 'buy', $short = 0)
{
    $lim = getDepositLimits();
    $minf = formatToman($lim['min']);
    // نسخه 2.3.5: پیشنهاد مستقیم واریز حداقل مبلغ (دکمه زیر پیام)
    $map = [
        'buy' => "بعد از تأیید واریز، دوباره «🛒 خرید اشتراک» را بزنید؛ مبلغ از کیف پول کم می‌شود.",
        'extend' => "بعد از تأیید واریز، دوباره تمدید را بزنید؛ مبلغ از کیف پول کم می‌شود.",
        'extra' => "بعد از تأیید واریز، دوباره حجم اضافه بخرید؛ مبلغ از کیف پول کم می‌شود.",
        'pay' => "لطفاً از بخش افزایش موجودی حداقل این مبلغ را واریز کنید.",
    ];
    $tail = $map[$context] ?? $map['pay'];
    $short = intval($short);
    $line = $short > 0 ? ("💳 کسری: <b>" . number_format($short) . "</b> تومان\n") : '';
    if ($context === 'pay') {
        return "❌ مبلغ پرداختی کمتر از حداقل واریز به ربات ({$minf} تومان) است.\n\n{$tail}";
    }
    return "⚠️ <b>موجودی کافی نیست</b>\n\n"
        . $line
        . "🔻 حداقل واریز به ربات: <b>{$minf}</b> تومان\n\n"
        . "برای شارژ کیف پول، یکی از گزینه های زیر را انتخاب کنید:\n"
        . $tail . "\n"
        . "💰 مابقی مبلغ در کیف پول شما می‌ماند.";
}

/** نسخه 2.3.5: دکمه «واریز حداقل مبلغ» زیر پیام کسری */
function botShortfallMinKeyboard()
{
    global $textbotlang;
    $minf = formatToman(getDepositLimits()['min']);
    $__rows = [
        [['text' => "\xF0\x9F\x92\xB0\x20\xD9\x88\xD8\xA7\xD8\xB1\xDB\x8C\xD8\xB2\x20\xD8\xAD\xD8\xAF\xD8\xA7\xD9\x82\xD9\x84\x20" . $minf . ' تومان', 'callback_data' => 'dep_min_go']],
        [['text' => $textbotlang['users']['Balance']['custom_amount_btn'] ?? "\xE2\x9C\x8D\xEF\xB8\x8F\x20\xD9\x85\xD8\xA8\xD9\x84\xD8\xBA\x20\xD8\xAF\xD9\x84\xD8\xAE\xD9\x88\xD8\xA7\xD9\x87", 'callback_data' => 'balpkg_custom']],
    ];
    if (function_exists('getBalancePackages') && is_array(getBalancePackages()) && count(getBalancePackages()) > 0) {
        $__rows[] = [['text' => $textbotlang['users']['Balance']['packages_btn'] ?? "\xF0\x9F\x8E\x81\x20\xD9\xBE\xDA\xA9\xDB\x8C\xD8\xAC\xD9\x87\xD8\xA7\xDB\x8C\x20\xD9\x88\xD8\xA7\xD8\xB1\xDB\x8C\xD8\xB2\xDB\x8C\x20\xD8\xAA\xD8\xAE\xD9\x81\xDB\x8C\xD9\x81\xD8\xAF\xD8\xA7\xD8\xB1", 'callback_data' => 'balpkg_list']];
    }
    // v2.6.206: دکمه منوی اصلی حذف شد (این صفحه خودش گزینههای کافی برای شارژ دارد)
    return json_encode(['inline_keyboard' => $__rows], JSON_UNESCAPED_UNICODE);
}

function addFieldToTable($tableName, $fieldName, $defaultValue = null, $datatype = "VARCHAR(500)")
{
    global $pdo;
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM information_schema.tables WHERE table_name = :tableName");
    $stmt->bindParam(':tableName', $tableName);
    $stmt->execute();
    $tableExists = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$tableExists || intval($tableExists['count'] ?? 0) == 0)
        return;
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->execute([$pdo->query("SELECT DATABASE()")->fetchColumn(), $tableName, $fieldName]);
    $filedExists = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$filedExists || intval($filedExists['count'] ?? 0) != 0)
        return;
    $query = "ALTER TABLE $tableName ADD $fieldName $datatype";
    $statement = $pdo->prepare($query);
    $statement->execute();
    if ($defaultValue != null) {
        $stmt = $pdo->prepare("UPDATE $tableName SET $fieldName= ?");
        $stmt->bindParam(1, $defaultValue);
        $stmt->execute();
    }
    echo "The $fieldName field was added ✅";
}

function publickey()
{
    $privateKey = sodium_crypto_box_keypair();
    $privateKeyEncoded = base64_encode(sodium_crypto_box_secretkey($privateKey));
    $publicKey = sodium_crypto_box_publickey($privateKey);
    $publicKeyEncoded = base64_encode($publicKey);
    $presharedKey = base64_encode(random_bytes(32));
    return [
        'private_key' => $privateKeyEncoded,
        'public_key' => $publicKeyEncoded,
        'preshared_key' => $presharedKey
    ];

}
function deleteFolder($folderPath)
{
    if (!is_dir($folderPath))
        return false;

    $files = array_diff(scandir($folderPath), ['.', '..']);

    foreach ($files as $file) {
        $filePath = $folderPath . DIRECTORY_SEPARATOR . $file;
        if (is_dir($filePath)) {
            deleteFolder($filePath);
        } else {
            unlink($filePath);
        }
    }

    return rmdir($folderPath);
}
function outtypepanel($typepanel, $message)
{
    global $from_id, $optionMarzban, $optionPasarguard, $optionMarzbanPanel;
    $typepanel = strval($typepanel);
    // پاسارگارد: بدون اینباند
    if ($typepanel === 'pasarguard') {
        $kb = isset($optionPasarguard) ? $optionPasarguard : $optionMarzban;
        sendmessage($from_id, $message, $kb, 'HTML');
        return;
    }
    // مرزبان: با تنظیم اینباند/پروتکل
    // توجه: پنل‌های قدیمی با type=marzban که در عمل پاسارگارد بودند هم این منو را می‌بینند؛
    // API همان است و بدون تنظیم اینباند همچنان با گروه پنل کار می‌کند.
    if ($typepanel === 'marzban') {
        $kb = isset($optionMarzbanPanel) ? $optionMarzbanPanel : $optionMarzban;
        sendmessage($from_id, $message, $kb, 'HTML');
        return;
    }
    sendmessage($from_id, $message, $optionMarzban, 'HTML');
}



function isBase64($string)
{
    if (base64_encode(base64_decode($string, true)) === $string) {
        return true;
    }
    return false;
}


/**
 * آپدیت فایل‌های ربات از گیتهاب فورک (بدون دست زدن به config و فایل‌های حساس)
 * @return array{ok:bool,msg:string,updated:int,skipped:int,errors:array}
 */

/**
 * ادمین اصلی = adminnumber در config.php
 * اگر خالی/placeholder باشد، اولین رکورد جدول admin
 */
function isMainBotAdmin($user_id)
{
    global $adminnumber, $pdo;
    $uid = intval($user_id);
    if ($uid <= 0) {
        return false;
    }
    // از config
    if (isset($adminnumber)) {
        $main = trim(strval($adminnumber));
        // placeholder نصب را نادیده بگیر
        if ($main !== '' && $main !== '{ADMIN_#ID}' && ctype_digit(str_replace(['-', ' '], '', $main))) {
            if (intval($main) === $uid) {
                return true;
            }
        }
    }
    // fallback: اولین ادمین ثبت‌شده در جدول
    try {
        if (isset($pdo) && $pdo instanceof PDO) {
            $st = $pdo->query("SELECT id_admin FROM admin ORDER BY id_admin ASC LIMIT 1");
            $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : false;
            if ($row && intval($row['id_admin']) === $uid) {
                return true;
            }
        }
    } catch (Throwable $e) {
    }
    // اگر فقط یک ادمین در لیست هست، همان را اصلی بدان
    try {
        $ids = select("admin", "id_admin", null, null, "FETCH_COLUMN");
        if (is_array($ids) && count($ids) === 1 && intval($ids[0]) === $uid) {
            return true;
        }
        // اگر کاربر در جدول admin است و adminnumber ست نشده
        if (is_array($ids) && in_array($uid, array_map('intval', $ids), true)) {
            $main = isset($adminnumber) ? trim(strval($adminnumber)) : '';
            if ($main === '' || $main === '{ADMIN_#ID}') {
                return true;
            }
        }
    } catch (Throwable $e) {
    }
    return false;
}


/**
 * کیبورد بخش ادمین‌ها — دکمه «مشاهده لیست» فقط برای ادمین اصلی
 */
function getAdminSectionPanelKeyboard($user_id = null)
{
    global $textbotlang, $from_id;
    if ($user_id === null) {
        $user_id = $from_id ?? 0;
    }
    $rows = [
        [
            ['text' => $textbotlang['Admin']['Addedadmin']],
            ['text' => $textbotlang['Admin']['Removeedadmin']],
        ],
    ];
    if (function_exists('isMainBotAdmin') && isMainBotAdmin($user_id)) {
        $rows[] = [
            ['text' => $textbotlang['Admin']['manageadmin']['showlistbtn']],
        ];
    }
    $rows[] = [
        ['text' => $textbotlang['Admin']['Back-Adminment']],
    ];
    return json_encode([
        'keyboard' => $rows,
        'resize_keyboard' => true,
    ], JSON_UNESCAPED_UNICODE);
}

function updateBotFromGithub()
{
    // سازگاری با نام قدیمی — همان منطق اسکریپت نصب
    if (function_exists('runBotSelfUpdate')) {
        $r = runBotSelfUpdate();
        return [
            'ok' => !empty($r['ok']),
            'msg' => $r['message'] ?? '',
            'updated' => intval($r['files'] ?? 0),
            'skipped' => 0,
            'errors' => empty($r['ok']) ? [$r['message'] ?? 'fail'] : [],
            'backup' => $r['backup'] ?? '',
        ];
    }
    return ['ok' => false, 'msg' => 'تابع runBotSelfUpdate موجود نیست.', 'updated' => 0, 'skipped' => 0, 'errors' => []];
}


function botUpdateProtectedBasenames()
{
    return [
        'config.php',
        'config.local.php',
        '.env',
        'error_log',
    ];
}

function isBotUpdateProtectedFile($basename)
{
    $basename = strval($basename);
    $list = botUpdateProtectedBasenames();
    if (in_array($basename, $list, true)) {
        return true;
    }
    // config.php.* بک‌آپ‌های محلی
    if (strpos($basename, 'config.php.') === 0) {
        return true;
    }
    return false;
}


/**
 * آپدیت امن کد ربات از گیتهاب فورک — فقط فایل‌های غیرحساس
 * - Zip Slip و symlink مسدود می‌شود
 * - فقط از آدرس ثابت گیتهاب فورک دانلود می‌شود
 * @return array{ok:bool, message:string, files?:int}
 */
function runBotSelfUpdate($repoZipUrl = null)
{
    $root = realpath(__DIR__);
    if ($root === false || !is_dir($root)) {
        return ['ok' => false, 'message' => 'مسیر ربات یافت نشد.'];
    }
    if (!is_writable($root)) {
        return ['ok' => false, 'message' => 'پوشه ربات قابل نوشتن نیست (مجوز www-data/apache را چک کنید).'];
    }
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'message' => 'افزونه ZipArchive روی سرور فعال نیست.'];
    }

    $url = 'https://github.com/mhmdh94/botmirzapanel/archive/refs/heads/main.zip';

    @set_time_limit(300);
    @ini_set('max_execution_time', '300');
    @ini_set('memory_limit', '512M');

    $lockFile = $root . DIRECTORY_SEPARATOR . '.update_lock';
    $lockFp = @fopen($lockFile, 'c+');
    if (!$lockFp || !@flock($lockFp, LOCK_EX | LOCK_NB)) {
        if ($lockFp) {
            @fclose($lockFp);
        }
        return ['ok' => false, 'message' => 'آپدیت دیگری در حال اجراست یا قفل آزاد نیست.'];
    }

    $stamp = date('Ymd_His');
    $tmpBase = rtrim(sys_get_temp_dir(), '/\\') . '/mirza_upd_' . getmypid() . '_' . $stamp;
    $zipPath = $tmpBase . '.zip';
    $extractDir = $tmpBase . '_ex';
    $bakDir = $root . DIRECTORY_SEPARATOR . '.update_backups' . DIRECTORY_SEPARATOR . $stamp;
    $filesUpdated = 0;
    $copyFail = 0;
    $copyErrors = [];

    $rmTree = function ($p) {
        if ($p === '' || $p === '/' || $p === '.') {
            return;
        }
        if (is_file($p) || is_link($p)) {
            @unlink($p);
            return;
        }
        if (!is_dir($p)) {
            return;
        }
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($p, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $f) {
                $path = $f->getPathname();
                if ($f->isLink() || $f->isFile()) {
                    @unlink($path);
                } elseif ($f->isDir()) {
                    @rmdir($path);
                }
            }
        } catch (Throwable $e) {
        }
        @rmdir($p);
    };

    $cleanup = function () use ($zipPath, $extractDir, $lockFp, $lockFile, $rmTree) {
        $rmTree($zipPath);
        $rmTree($extractDir);
        if (is_resource($lockFp)) {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
        @unlink($lockFile);
    };

    $safeRel = function ($rel) {
        $rel = str_replace('\\', '/', strval($rel));
        $rel = ltrim($rel, '/');
        if ($rel === '' || strpos($rel, "\0") !== false) {
            return false;
        }
        $parts = [];
        foreach (explode('/', $rel) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                return false;
            }
            $parts[] = $seg;
        }
        if (count($parts) === 0) {
            return false;
        }
        return implode('/', $parts);
    };

    try {
        // ---- دانلود روی دیسک (نه حافظه) ----
        $fp = @fopen($zipPath, 'wb');
        if (!$fp) {
            // اگر tmp سیستم مشکل داشت داخل پوشه ربات
            $zipPath = $root . DIRECTORY_SEPARATOR . '.update_tmp_' . $stamp . '.zip';
            $extractDir = $root . DIRECTORY_SEPARATOR . '.update_tmp_' . $stamp . '_ex';
            $fp = @fopen($zipPath, 'wb');
        }
        if (!$fp) {
            $cleanup();
            return ['ok' => false, 'message' => 'نمی‌توان فایل zip موقت ساخت (مجوز نوشتن).'];
        }

        $downloadOk = false;
        $lastErr = '';
        foreach ([true] as $verifySsl) { // دانلود کد بدون بررسی گواهی = خطر اجرای کد مخرب
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FILE => $fp,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_CONNECTTIMEOUT => 30,
                CURLOPT_TIMEOUT => 180,
                CURLOPT_SSL_VERIFYPEER => $verifySsl,
                CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
                CURLOPT_USERAGENT => 'MirzaBot-SelfUpdate/1.1',
            ]);
            // بعد از تلاش اول فایل را از نو بنویس
            if (!$verifySsl) {
                ftruncate($fp, 0);
                rewind($fp);
            }
            $ok = curl_exec($ch);
            $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
            $lastErr = curl_error($ch);
            curl_close($ch);
            if ($ok && $code >= 200 && $code < 300 && filesize($zipPath) > 5000) {
                $downloadOk = true;
                break;
            }
            $lastErr = "HTTP $code " . $lastErr;
        }
        fclose($fp);

        if (!$downloadOk) {
            $cleanup();
            return ['ok' => false, 'message' => 'دانلود از گیتهاب ناموفق: ' . $lastErr];
        }

        @mkdir($extractDir, 0755, true);
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            $cleanup();
            return ['ok' => false, 'message' => 'باز کردن zip ناموفق بود.'];
        }
        if (!$zip->extractTo($extractDir)) {
            $zip->close();
            $cleanup();
            return ['ok' => false, 'message' => 'استخراج zip ناموفق بود.'];
        }
        $zip->close();
        @unlink($zipPath);

        // پیدا کردن ریشه کد (botmirzapanel-main)
        $srcRoot = null;
        $entries = @scandir($extractDir) ?: [];
        foreach ($entries as $e) {
            if ($e === '.' || $e === '..') {
                continue;
            }
            $p = $extractDir . DIRECTORY_SEPARATOR . $e;
            if (is_dir($p) && is_file($p . '/index.php') && is_file($p . '/functions.php')) {
                $srcRoot = realpath($p);
                break;
            }
        }
        if ($srcRoot === null && is_file($extractDir . '/index.php')) {
            $srcRoot = realpath($extractDir);
        }
        if ($srcRoot === null || !is_file($srcRoot . '/index.php') || !is_file($srcRoot . '/functions.php')) {
            $cleanup();
            return ['ok' => false, 'message' => 'ساختار zip نامعتبر است (index/functions پیدا نشد).'];
        }

        // ---- بک‌آپ فایل‌های حساس ----
        if (!@mkdir($bakDir, 0755, true) && !is_dir($bakDir)) {
            $cleanup();
            return ['ok' => false, 'message' => 'ساخت پوشه بک‌آپ ناموفق: ' . $bakDir];
        }
        foreach (botUpdateProtectedBasenames() as $prot) {
            $cur = $root . DIRECTORY_SEPARATOR . $prot;
            if (is_file($cur) && !is_link($cur)) {
                if (!@copy($cur, $bakDir . DIRECTORY_SEPARATOR . $prot)) {
                    $cleanup();
                    return ['ok' => false, 'message' => 'بک‌آپ ناموفق: ' . $prot];
                }
            }
        }
        foreach (glob($root . '/config.php.*') ?: [] as $cf) {
            if (is_file($cf) && !is_link($cf)) {
                @copy($cf, $bakDir . DIRECTORY_SEPARATOR . basename($cf));
            }
        }
        if (is_file($root . '/config.php') && !is_file($bakDir . '/config.php')) {
            $cleanup();
            return ['ok' => false, 'message' => 'بک‌آپ config.php انجام نشد — آپدیت لغو شد.'];
        }

        // ---- کپی فایل‌ها ----
        $srcRootLen = strlen($srcRoot);
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($srcRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            /** @var SplFileInfo $item */
            if ($item->isLink()) {
                continue;
            }
            $full = $item->getPathname();
            if (strpos($full, $srcRoot) !== 0) {
                continue;
            }
            $rel = substr($full, $srcRootLen + 1);
            $rel = $safeRel($rel);
            if ($rel === false) {
                continue;
            }
            $base = basename($rel);
            $top = explode('/', $rel)[0];

            if ($top === '.git' || $top === '.update_backups' || $top === '.github') {
                continue;
            }
            // vendor را از گیتهاب همگام کن اگر در ریپو هست؛ اگر نه، دست نزن
            // (اسکریپت هم vendor را کپی می‌کند مگر protected)

            if (isBotUpdateProtectedFile($base)) {
                continue;
            }

            $dest = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);

            if ($item->isDir()) {
                if (!is_dir($dest)) {
                    @mkdir($dest, 0755, true);
                }
                continue;
            }
            if (!$item->isFile()) {
                continue;
            }

            $destDir = dirname($dest);
            if (!is_dir($destDir)) {
                @mkdir($destDir, 0755, true);
            }
            if (is_link($dest)) {
                @unlink($dest);
            }

            // نوشتن قوی: chmod → temp+rename → copy → put_contents
            $copied = false;
            $data = @file_get_contents($full);
            if ($data === false) {
                $copyFail++;
                if (count($copyErrors) < 12) {
                    $copyErrors[] = $rel . ' (خواندن منبع)';
                }
                continue;
            }
            if (is_file($dest)) {
                @chmod($dest, 0666);
            }
            $tmpWrite = $dest . '.upd.' . getmypid();
            if (@file_put_contents($tmpWrite, $data) !== false) {
                if (@rename($tmpWrite, $dest)) {
                    $copied = true;
                } else {
                    // rename بین فایل‌سیستم‌ها گاهی fail — unlink+copy
                    @unlink($dest);
                    $copied = @rename($tmpWrite, $dest);
                    if (!$copied) {
                        $copied = @copy($tmpWrite, $dest);
                        @unlink($tmpWrite);
                    }
                }
            }
            if (!$copied) {
                @unlink($tmpWrite);
                $copied = @copy($full, $dest);
            }
            if (!$copied) {
                $copied = (@file_put_contents($dest, $data) !== false);
            }
            if ($copied) {
                @chmod($dest, 0644);
                $filesUpdated++;
            } else {
                $copyFail++;
                $why = is_writable(dirname($dest)) ? (is_file($dest) && !is_writable($dest) ? 'مجوز فایل' : 'نوشتن ناموفق') : 'مجوز پوشه';
                if (count($copyErrors) < 12) {
                    $copyErrors[] = $rel . " ($why)";
                }
            }
        }

        // بازگردانی فایل‌های حساس از بک‌آپ
        foreach (scandir($bakDir) ?: [] as $bf) {
            if ($bf === '.' || $bf === '..') {
                continue;
            }
            if (!isBotUpdateProtectedFile($bf) && strpos($bf, 'config.php.') !== 0) {
                continue;
            }
            $srcB = $bakDir . DIRECTORY_SEPARATOR . $bf;
            if (is_file($srcB) && !is_link($srcB)) {
                @copy($srcB, $root . DIRECTORY_SEPARATOR . $bf);
            }
        }

        if (!is_file($root . '/config.php')) {
            $cleanup();
            return ['ok' => false, 'message' => 'خطای بحرانی: config.php بعد از آپدیت نیست.'];
        }
        foreach (['index.php', 'admin.php', 'functions.php'] as $need) {
            if (!is_file($root . DIRECTORY_SEPARATOR . $need)) {
                $cleanup();
                return ['ok' => false, 'message' => 'فایل ضروری کم است: ' . $need];
            }
        }

        $cleanup();

        $critical = ['index.php', 'admin.php', 'functions.php', 'keyboard.php', 'text.php', 'marzban.php', 'panels.php', 'botapi.php'];
        $criticalFailed = [];
        foreach ($copyErrors as $ce) {
            $bn = explode(' ', $ce)[0];
            $bn = basename(str_replace('\\', '/', $bn));
            if (in_array($bn, $critical, true)) {
                $criticalFailed[] = $bn;
            }
        }

        if ($filesUpdated < 1) {
            $hint = $copyFail > 0
                ? ('هیچ فایلی کپی نشد: ' . implode(', ', $copyErrors) . '\nروی سرور اجرا کنید:\nchown -R www-data:www-data ' . $root . '\nchmod -R u+w ' . $root)
                : 'هیچ فایلی برای کپی پیدا نشد.';
            return ['ok' => false, 'message' => $hint, 'files' => 0, 'backup' => $bakDir];
        }

        if (count($criticalFailed) > 0) {
            return [
                'ok' => false,
                'message' => 'فایل‌های حیاتی جایگزین نشدند: ' . implode(', ', array_unique($criticalFailed)) .
                    '\nعلت معمولاً مالکیت root است. روی سرور:\n' .
                    'chown -R www-data:www-data ' . $root . '\n' .
                    'chmod -R u+w ' . $root . '\n' .
                    'بعد دوباره از ربات آپدیت کنید.\nجزئیات: ' . implode(', ', $copyErrors),
                'files' => $filesUpdated,
                'backup' => $bakDir,
                'failed' => $copyFail,
            ];
        }

        $msg = 'ok';
        if ($copyFail > 0) {
            $msg = "بخشی از فایل‌ها کپی نشد ($copyFail): " . implode(', ', $copyErrors);
        }

        return [
            'ok' => true,
            'message' => $msg,
            'files' => $filesUpdated,
            'backup' => $bakDir,
            'failed' => $copyFail,
        ];
    } catch (Throwable $e) {
        if (is_dir($bakDir)) {
            foreach (scandir($bakDir) ?: [] as $bf) {
                if ($bf === '.' || $bf === '..') {
                    continue;
                }
                $srcB = $bakDir . DIRECTORY_SEPARATOR . $bf;
                if (is_file($srcB)) {
                    @copy($srcB, $root . DIRECTORY_SEPARATOR . $bf);
                }
            }
        }
        $cleanup();
        return ['ok' => false, 'message' => 'خطا: ' . $e->getMessage()];
    }
}

/**
 * ثبت دستورات منوی تلگرام (Bot Commands)
 * فقط در صورت تغییر یا نبود کش، یک‌بار به API زده می‌شود.
 */
function ensureBotCommands($force = false)
{
    $cache = __DIR__ . '/.bot_commands_ok';
    $signature = 'v2_start_new_renew_only';
    if (!$force && is_file($cache) && trim(@file_get_contents($cache)) === $signature) {
        return true;
    }
    if (!function_exists('telegram')) {
        return false;
    }
    $commands = [
        ['command' => 'start', 'description' => 'شروع مجدد'],
        ['command' => 'new', 'description' => 'خرید سرویس جدید'],
        ['command' => 'renew', 'description' => 'تمدید سرویس'],
    ];
    $res = telegram('setMyCommands', [
        'commands' => json_encode($commands, JSON_UNESCAPED_UNICODE),
    ]);
    if (is_array($res) && !empty($res['ok'])) {
        @file_put_contents($cache, $signature);
        return true;
    }
    return false;
}

/**
 * کیبورد حالت خالی «سرویس‌های من»: دکمه خرید (+ اختیاری افزودن دستی)
 */

/**
 * ایموجی لیست سرویس‌های من
 * 🟢 فعال | 🟡 نزدیک اتمام | 🔴 تمام‌شده / غیرفعال
 * علاوه بر Status دیتابیس، از time_sell + Service_time هم استفاده می‌کند
 * چون خیلی وقت‌ها Status روی active می‌ماند ولی سرویس تمام شده.
 */
function serviceListEmoji($status)
{
    return serviceListEmojiFromInvoice(['Status' => $status, 'status' => $status]);
}

function serviceListEmojiFromInvoice(array $row)
{
    $s = strtolower(trim(strval($row['Status'] ?? $row['status'] ?? '')));
    // وضعیت‌های صریح تمام‌شده
    if (in_array($s, [
        'end_of_time', 'end_of_volume', 'disabled', 'disabledn', 'inactive',
        'expire', 'expired', 'deactive', 'limited', 'off',
    ], true)) {
        return '🔴';
    }
    if (in_array($s, ['sendedwarn', 'warn', 'warning'], true)) {
        return '🟡';
    }

    $days = intval($row['Service_time'] ?? $row['service_time'] ?? 0);
    $ts_raw = $row['time_sell'] ?? $row['Time'] ?? '';
    $left = null;
    if ($days > 0 && $ts_raw !== '' && $ts_raw !== null) {
        if (is_numeric($ts_raw) && intval($ts_raw) > 100000) {
            $start = intval($ts_raw);
        } else {
            $start = strtotime(strval($ts_raw));
        }
        if ($start && $start > 0) {
            // اکانت تست: Service_time به ساعت است
            $__mul = (strval($row['name_product'] ?? '') === 'usertest') ? 3600 : 86400;
            $left = ($start + ($days * $__mul)) - time();
        }
    }

    // اگر Status صریحاً active است، time_sell قدیمی را برای قرمز کردن نادیده بگیر
    // (بعد از تمدید ممکن است پنل تمدید شده باشد ولی time_sell هنوز آپدیت نشده باشد)
    if ($s === 'active') {
        if ($left !== null && $left > 0 && $left <= 3 * 86400) {
            return '🟡';
        }
        return '🟢';
    }

    // بدون وضعیت معتبر — از تاریخ استفاده کن
    if ($left !== null) {
        if ($left <= 0) {
            return '🔴';
        }
        if ($left <= 3 * 86400) {
            return '🟡';
        }
    }
    return '🟢';
}

/**
 * همگام‌سازی Status فاکتور با وضعیت واقعی پنل (بدون حذف فاکتور)
 */
function syncInvoiceStatusFromPanel($invoice_row, $panel_status)
{
    if (!is_array($invoice_row)) {
        return;
    }
    $ps = strtolower(trim(strval($panel_status)));
    // disabled را روی فاکتور نمی‌نویسیم: کاربر باید بتواند دوباره فعال کند
    // و سرویس در لیست «سرویس‌های من» بماند.
    $map = [
        'expired' => 'end_of_time',
        'limited' => 'end_of_volume',
        'on_hold' => 'sendedwarn',
        'active' => 'active',
    ];
    if (!isset($map[$ps])) {
        return;
    }
    $new = $map[$ps];
    $cur = strtolower(trim(strval($invoice_row['Status'] ?? $invoice_row['status'] ?? '')));
    if ($cur === $new) {
        return;
    }
    $id = $invoice_row['id_invoice'] ?? null;
    $user = $invoice_row['username'] ?? null;
    if (!empty($id)) {
        update('invoice', 'Status', $new, 'id_invoice', $id);
    } elseif (!empty($user)) {
        update('invoice', 'Status', $new, 'username', $user);
    }
}


function emptyServicesKeyboard()
{
    global $setting, $textbotlang, $datatextbot;
    $rows = [];
    $buy_label = $datatextbot['text_sell'] ?? ($textbotlang['users']['buybtn'] ?? '🛒 خرید سرویس');
    if (function_exists('isBuyEnabled') && !isBuyEnabled()) {
        // اگر خرید خاموش است دکمه را نگذار
    } else {
        $rows[] = [['text' => $buy_label, 'callback_data' => 'buy']];
    }
    // نسخه 2.2.7: اگر کاربر سهمیه تست دارد، دکمه اکانت تست هم باشد
    global $from_id;
    if (isset($from_id) && intval($from_id) > 0 && function_exists('botUserCanGetTest') && botUserCanGetTest($from_id)) {
        $test_label = strval($datatextbot['text_usertest'] ?? '');
        if ($test_label === '') {
            $test_label = $textbotlang['users']['usertest']['usertestbtn'] ?? '🔑 اکانت تست';
        }
        $rows[] = [['text' => $test_label, 'callback_data' => 'goto_usertest']];
    }
    if (($setting['NotUser'] ?? '') == "1" || ($setting['NotUser'] ?? '') === 1) {
        $rows[] = [[
            'text' => $textbotlang['Admin']['Status']['notusenameinbot'] ?? 'افزودن سرویس',
            'callback_data' => 'usernotlist',
        ]];
    }
    if (!$rows) {
        return null;
    }
    return json_encode(['inline_keyboard' => $rows]);
}


/**
 * بازه‌های هفته‌های شمسی‌وار (شنبه تا جمعه) داخل یک ماه میلادی — به وقت تهران
 * @return array[] each: n, from_ts, to_ts, from_label, to_label
 */
function statsMonthWeekRanges($year, $month)
{
    $tz = new DateTimeZone('Asia/Tehran');
    $month = intval($month);
    $year = intval($year);
    $start = new DateTime(sprintf('%04d-%02d-01 00:00:00', $year, $month), $tz);
    $end = (clone $start)->modify('last day of this month')->setTime(23, 59, 59);
    $w = intval($start->format('w')); // 0=Sun ... 6=Sat
    $days_since_sat = ($w + 1) % 7;
    $cursor = (clone $start)->modify('-' . $days_since_sat . ' days')->setTime(0, 0, 0);
    $weeks = [];
    $n = 1;
    while ($cursor->getTimestamp() <= $end->getTimestamp()) {
        $w_end = (clone $cursor)->modify('+6 days')->setTime(23, 59, 59);
        $from_ts = max($cursor->getTimestamp(), $start->getTimestamp());
        $to_ts = min($w_end->getTimestamp(), $end->getTimestamp());
        if ($from_ts <= $to_ts) {
            $from_dt = (new DateTime('@' . $from_ts))->setTimezone($tz);
            $to_dt = (new DateTime('@' . $to_ts))->setTimezone($tz);
            $weeks[] = [
                'n' => $n,
                'from_ts' => $from_ts,
                'to_ts' => $to_ts,
                'from_label' => $from_dt->format('Y-m-d'),
                'to_label' => $to_dt->format('Y-m-d'),
            ];
            $n++;
        }
        $cursor->modify('+7 days');
    }
    return $weeks;
}

/**
 * ساخت فایل CSV گزارش ماهانه (فروش + واریزی) با تفکیک هفته — قابل باز شدن در Excel
 * @param string $which 'current' | 'prev'
 * @return array{path:string,caption:string}|array{error:string}
 */
function buildMonthlyStatsExcel($which = 'current')
{
    global $pdo;
    if (function_exists('ensureSalesLedger')) {
        ensureSalesLedger();
    }
    $tz = new DateTimeZone('Asia/Tehran');
    $now = new DateTime('now', $tz);
    if ($which === 'prev') {
        $now->modify('first day of last month');
    } else {
        $now->modify('first day of this month');
    }
    $year = intval($now->format('Y'));
    $month = intval($now->format('m'));
    $month_start = new DateTime(sprintf('%04d-%02d-01 00:00:00', $year, $month), $tz);
    $month_end = (clone $month_start)->modify('last day of this month')->setTime(23, 59, 59);
    $from_ts = $month_start->getTimestamp();
    $to_ts = $month_end->getTimestamp();
    $month_label = $month_start->format('Y-m');
    if (function_exists('jdate')) {
        $month_label_fa = jdate('Y/m', $from_ts);
    } else {
        $month_label_fa = $month_label;
    }

    $weeks = statsMonthWeekRanges($year, $month);

    // فروش از sales_ledger
    $sales = [];
    try {
        $st = $pdo->prepare("SELECT id_user, username, price, sale_type, id_invoice, created_at FROM sales_ledger WHERE created_at >= ? AND created_at <= ? ORDER BY created_at ASC");
        $st->execute([$from_ts, $to_ts]);
        $sales = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        $sales = [];
    }

    // واریزی paid
    $deps = [];
    try {
        $from_a = $month_start->format('Y/m/d H:i:s');
        $to_a = $month_end->format('Y/m/d H:i:s');
        $from_b = $month_start->format('Y-m-d H:i:s');
        $to_b = $month_end->format('Y-m-d H:i:s');
        $sql = "SELECT id_user, price, Payment_Method, `time`, invoice, id_order
            FROM Payment_report
            WHERE payment_Status = 'paid'
            AND (
                (`time` >= :fa AND `time` <= :ta AND `time` REGEXP '^[0-9]{4}/[0-9]{2}/')
                OR (`time` >= :fb AND `time` <= :tb AND `time` REGEXP '^[0-9]{4}-[0-9]{2}-')
            )
            ORDER BY id ASC";
        $st = $pdo->prepare($sql);
        $st->execute([
            ':fa' => $from_a, ':ta' => $to_a,
            ':fb' => $from_b, ':tb' => $to_b,
        ]);
        $deps = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        $deps = [];
    }

    $type_label = function ($t) {
        $t = strval($t);
        if ($t === 'buy') return 'خرید';
        if ($t === 'renew' || $t === 'extend') return 'تمدید';
        if ($t === 'extra_volume' || $t === 'extra') return 'حجم اضافه';
        return $t !== '' ? $t : 'سایر';
    };

    $lines = [];
    $lines[] = ["گزارش ماهانه فروش و واریزی"];
    $lines[] = ["ماه", $month_label, $month_label_fa];
    $lines[] = ["از", $month_start->format('Y-m-d 00:00'), "تا", $month_end->format('Y-m-d 23:59'), "وقت تهران"];
    $lines[] = [];

    // خلاصه فروش
    $sale_sum = 0;
    $sale_cnt = count($sales);
    foreach ($sales as $r) {
        $sale_sum += intval($r['price'] ?? 0);
    }
    $dep_sum = 0;
    $dep_cnt = 0;
    foreach ($deps as $r) {
        $pr = preg_replace('/[^0-9]/', '', strval($r['price'] ?? ''));
        if ($pr === '') continue;
        $dep_cnt++;
        $dep_sum += intval($pr);
    }
    $lines[] = ["خلاصه ماه"];
    $lines[] = ["تعداد فروش", $sale_cnt, "مبلغ فروش (تومان)", $sale_sum];
    $lines[] = ["تعداد واریزی", $dep_cnt, "مبلغ واریزی (تومان)", $dep_sum];
    $lines[] = [];

    // تفکیک هفته‌ای فروش
    $lines[] = ["تفکیک فروش بر اساس هفته (شنبه تا جمعه)"];
    $lines[] = ["هفته", "از", "تا", "تعداد", "مبلغ", "خرید", "تمدید", "حجم اضافه"];
    foreach ($weeks as $w) {
        $c = $s = 0;
        $by = ['buy' => 0, 'renew' => 0, 'extra_volume' => 0];
        foreach ($sales as $r) {
            $ts = intval($r['created_at'] ?? 0);
            if ($ts < $w['from_ts'] || $ts > $w['to_ts']) continue;
            $p = intval($r['price'] ?? 0);
            $c++;
            $s += $p;
            $t = strval($r['sale_type'] ?? 'buy');
            if ($t === 'extend') $t = 'renew';
            if ($t === 'extra') $t = 'extra_volume';
            if (!isset($by[$t])) $by[$t] = 0;
            $by[$t] += $p;
        }
        $lines[] = [
            'هفته ' . $w['n'],
            $w['from_label'],
            $w['to_label'],
            $c,
            $s,
            $by['buy'] ?? 0,
            $by['renew'] ?? 0,
            $by['extra_volume'] ?? 0,
        ];
    }
    $lines[] = [];

    // تفکیک هفته‌ای واریزی
    $lines[] = ["تفکیک واریزی بر اساس هفته"];
    $lines[] = ["هفته", "از", "تا", "تعداد", "مبلغ"];
    foreach ($weeks as $w) {
        $c = $s = 0;
        foreach ($deps as $r) {
            $ts = null;
            $tm = strval($r['time'] ?? '');
            if (preg_match('/^\d{4}\/\d{2}\/\d{2}/', $tm)) {
                $ts = strtotime(str_replace('/', '-', $tm));
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}/', $tm)) {
                $ts = strtotime($tm);
            }
            if ($ts === false || $ts === null) continue;
            if ($ts < $w['from_ts'] || $ts > $w['to_ts']) continue;
            $pr = preg_replace('/[^0-9]/', '', strval($r['price'] ?? ''));
            if ($pr === '') continue;
            $c++;
            $s += intval($pr);
        }
        $lines[] = ['هفته ' . $w['n'], $w['from_label'], $w['to_label'], $c, $s];
    }
    $lines[] = [];

    // جزئیات فروش
    $lines[] = ["جزئیات فروش"];
    $lines[] = ["تاریخ", "نوع", "آیدی کاربر", "یوزرنیم سرویس", "مبلغ", "شناسه فاکتور"];
    foreach ($sales as $r) {
        $ts = intval($r['created_at'] ?? 0);
        $dt = $ts > 0 ? (new DateTime('@' . $ts))->setTimezone($tz)->format('Y-m-d H:i:s') : '';
        $lines[] = [
            $dt,
            $type_label($r['sale_type'] ?? ''),
            $r['id_user'] ?? '',
            $r['username'] ?? '',
            intval($r['price'] ?? 0),
            $r['id_invoice'] ?? '',
        ];
    }
    $lines[] = [];

    // جزئیات واریزی
    $lines[] = ["جزئیات واریزی"];
    $lines[] = ["زمان", "آیدی کاربر", "مبلغ", "روش", "سفارش", "invoice"];
    foreach ($deps as $r) {
        $pr = preg_replace('/[^0-9]/', '', strval($r['price'] ?? ''));
        if ($pr === '') continue;
        $lines[] = [
            $r['time'] ?? '',
            $r['id_user'] ?? '',
            intval($pr),
            $r['Payment_Method'] ?? '',
            $r['id_order'] ?? '',
            $r['invoice'] ?? '',
        ];
    }

    // نوشتن CSV با BOM برای Excel
    $dir = sys_get_temp_dir();
    $fname = 'report_' . $month_label . '_' . ($which === 'prev' ? 'prev' : 'cur') . '_' . time() . '.csv';
    $path = rtrim($dir, '/') . '/' . $fname;
    $fh = fopen($path, 'w');
    if (!$fh) {
        return ['error' => 'ساخت فایل ممکن نشد'];
    }
    // UTF-8 BOM
    fwrite($fh, "\xEF\xBB\xBF");
    foreach ($lines as $row) {
        if (!is_array($row)) {
            $row = [$row];
        }
        // تبدیل به رشته و جلوگیری از فرمول اکسل
        $out = [];
        foreach ($row as $cell) {
            $cell = strval($cell);
            if (isset($cell[0]) && in_array($cell[0], ['=', '+', '-', '@'], true)) {
                $cell = "'" . $cell;
            }
            $out[] = $cell;
        }
        fputcsv($fh, $out);
    }
    fclose($fh);

    $caption = "📊 گزارش " . ($which === 'prev' ? 'ماه قبل' : 'این ماه') . " ({$month_label_fa})\n";
    $caption .= "🛒 فروش: " . number_format($sale_cnt) . " عدد | " . number_format($sale_sum) . " تومان\n";
    $caption .= "💳 واریزی: " . number_format($dep_cnt) . " عدد | " . number_format($dep_sum) . " تومان\n";
    $caption .= "📁 فایل CSV — در Excel باز کنید";

    return ['path' => $path, 'caption' => $caption, 'month' => $month_label];
}




/* ===================== Reseller Panel (isolated, default OFF) ===================== */


/**
 * همه ستون‌های setting که ربات استفاده می‌کند — اگر نبود ساخته می‌شود
 * برای نصب جدید و آپدیت؛ جلوی Fatal error ستون گم‌شده را می‌گیرد
 */
function ensureFeatureSettingsColumns()
{
    global $pdo, $connect;
    static $done = false;
    if ($done) {
        return true;
    }
    // col => default
    $cols = [
        // هسته قدیمی
        'Bot_Status' => '1',
        'roll_Status' => '1',
        'get_number' => '0',
        'iran_number' => '0',
        'help_Status' => '0',
        'NotUser' => '0',
        'limit_usertest_all' => '1',
        'time_usertest' => '1',
        'val_usertest' => '100',
        'namecustome' => '0',
        'removedayc' => '1',
        'Extra_volume' => '0',
        'Channel_Report' => '0',
        'copy_cart' => '0',
        'status_verify' => '0',
        'statuscategory' => '1',
        // قابلیت‌های فورک
        'force_channel' => '1',
        'show_balance' => '0',
        'status_usertest' => '1',
        'status_buy' => '1',
        'status_search_service' => '1',
        'status_affiliates_btn' => '1',
        'status_tariff_list' => '1',
        'status_extra_volume' => '1',
        'status_deposit' => '1',
        'status_support' => '1',
        'status_extend' => '1',
        'status_reseller_panel' => '0',
        'status_reseller_request' => '0',
    ];
    try {
        foreach ($cols as $col => $default) {
            $exists = false;
            try {
                if (isset($pdo) && $pdo instanceof PDO) {
                    $st = $pdo->query("SHOW COLUMNS FROM `setting` LIKE " . $pdo->quote($col));
                    $exists = ($st && $st->fetch()) ? true : false;
                } elseif (isset($connect) && $connect) {
                    $r = @$connect->query("SHOW COLUMNS FROM `setting` LIKE '" . $connect->real_escape_string($col) . "'");
                    $exists = ($r && $r->num_rows > 0);
                }
            } catch (Throwable $e) {
                $exists = false;
            }
            if ($exists) {
                continue;
            }
            $def = str_replace("'", "\\'", strval($default));
            $sql = "ALTER TABLE `setting` ADD COLUMN `{$col}` VARCHAR(50) NOT NULL DEFAULT '{$def}'";
            try {
                if (isset($pdo) && $pdo instanceof PDO) {
                    $pdo->exec($sql);
                } elseif (isset($connect) && $connect) {
                    @$connect->query($sql);
                }
            } catch (Throwable $e) {
                error_log('ensureFeature col ' . $col . ': ' . $e->getMessage());
            }
        }
        $done = true;
        return true;
    } catch (Throwable $e) {
        error_log('ensureFeatureSettingsColumns: ' . $e->getMessage());
        return false;
    }
}

/**
 * اسکیمای ضروری ربات در هر درخواست (یک‌بار در هر process)
 */
function ensureBotRuntimeSchema()
{
    static $done = false;
    if ($done) {
        return;
    }
    if (function_exists('ensureFeatureSettingsColumns')) {
        ensureFeatureSettingsColumns();
    }
    if (function_exists('ensurePanelAdminSchema')) {
        try { ensurePanelAdminSchema(); } catch (Throwable $e) {}
    }
    // cart_auto_off
    global $pdo;
    try {
        if (isset($pdo) && $pdo instanceof PDO) {
            $chk = $pdo->query("SHOW COLUMNS FROM `user` LIKE 'cart_auto_off'");
            if (!$chk || !$chk->fetch()) {
                $pdo->exec("ALTER TABLE `user` ADD COLUMN `cart_auto_off` TINYINT NOT NULL DEFAULT 0");
            }
        }
    } catch (Throwable $e) {}
    // جداول کمکی
    foreach (['ensureWalletLog', 'ensureSalesLedger', 'ensureSmartCronStateTable', 'ensureResellerPlanTables', 'ensureResellerWarnStateTable', 'ensureResellerFeatureSetting', 'ensureSmartCronSettings'] as $fn) {
        if (function_exists($fn)) {
            try { $fn(); } catch (Throwable $e) {}
        }
    }
    $done = true;
}


function ensureResellerFeatureSetting()
{
    global $pdo;
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $chk = $pdo->query("SHOW COLUMNS FROM setting LIKE 'status_reseller_panel'");
        if ($chk && $chk->rowCount() == 0) {
            $pdo->exec("ALTER TABLE setting ADD COLUMN status_reseller_panel VARCHAR(10) NOT NULL DEFAULT '0'");
        }
    } catch (Throwable $e) {
        error_log('ensureResellerFeatureSetting: ' . $e->getMessage());
    }
}

/** پیش‌فرض خاموش — خرید اشتراک عادی را تحت تأثیر قرار نمی‌دهد
 *  نتیجه در همان درخواست کش می‌شود تا کیبورد چندبار SELECT نزند.
 */
function isResellerFeatureEnabled()
{
    global $pdo;
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        ensureResellerFeatureSetting();
        $st = $pdo->query("SELECT status_reseller_panel FROM setting LIMIT 1");
        $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : false;
        if (is_array($row)) {
            $cached = (strval($row['status_reseller_panel'] ?? '0') === '1');
            return $cached;
        }
    } catch (Throwable $e) {
        error_log('isResellerFeatureEnabled: ' . $e->getMessage());
    }
    $cached = false;
    return false;
}

function isResellerRequestEnabled()
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        global $pdo;
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            $cached = false;
            return false;
        }
        if (function_exists('ensureFeatureSettingsColumns')) {
            ensureFeatureSettingsColumns();
        }
        $st = $pdo->query("SELECT status_reseller_request FROM setting LIMIT 1");
        $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : false;
        $cached = (is_array($row) && strval($row['status_reseller_request'] ?? '0') === '1');
        return $cached;
    } catch (Throwable $e) {
        $cached = false;
        return false;
    }
}



/**
 * مدیریت محصولات فروشگاه (ادمین) — لیست اینلاین؛ بدون تأثیر روی خرید کاربر
 */

/**
 * مدیریت کد تخفیف (DiscountSell) و کد هدیه (Discount) — پنل اینلاین
 */

/**
 * ——— پنل‌های مدیریتی اینلاین (ادمین) ———
 */

function adminPanelsListKeyboard()
{
    global $pdo;
    $rows = [];
    try {
        $st = $pdo->query("SELECT id, name_panel, type, status, url_panel FROM marzban_panel ORDER BY id ASC");
        $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        $rows = [];
    }
    $kb = ['inline_keyboard' => []];
    $n = count($rows);
    $__uc = function_exists('botPanelUsageCounts') ? botPanelUsageCounts() : [];
    if (!$rows) {
        $kb['inline_keyboard'][] = [['text' => 'هنوز پنلی ثبت نشده', 'callback_data' => 'adm_noop']];
    } else {
        foreach ($rows as $p) {
            $id = intval($p['id'] ?? 0);
            $name = strval($p['name_panel'] ?? '-');
            if (mb_strlen($name) > 24) {
                $name = mb_substr($name, 0, 22) . '…';
            }
            $type = strval($p['type'] ?? '');
            $st = strval($p['status'] ?? '');
            $icon = ($st === 'activepanel' || $st === 'active' || $st === '') ? '🟢' : '🔴';
            $type_lbl = $type !== '' ? $type : 'panel';
            $__svc_n = intval(($__uc[strval($p['name_panel'] ?? '')]['svc'] ?? 0));
            $kb['inline_keyboard'][] = [[
                'text' => "{$icon} {$name} ({$type_lbl}) · 📦 {$__svc_n}",
                'callback_data' => 'adm_pan_' . $id,
            ]];
        }
    }
    $kb['inline_keyboard'][] = [
        ['text' => '➕ افزودن پنل', 'callback_data' => 'adm_pan_add'],
        ['text' => '🔄 بروزرسانی', 'callback_data' => 'adm_pan_list'],
    ];
    $text = "🖥 <b>مدیریت پنل‌ها</b>\nتعداد: <b>{$n}</b>\n\nروی پنل بزنید تا تنظیمات باز شود.\nبرای پنل جدید «افزودن پنل» را بزنید.";
        return [$text, json_encode($kb, JSON_UNESCAPED_UNICODE)];
}

function adminPanelGetById($id)
{
    global $pdo;
    $id = intval($id);
    if ($id <= 0) {
        return null;
    }
    try {
        $st = $pdo->prepare("SELECT * FROM marzban_panel WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/** نسخه 2.3.6: تعداد سرویس فعال و محصول هر پنل (بر اساس نام پنل) */
function botPanelUsageCounts()
{
    global $pdo;
    $out = [];
    try {
        $st = $pdo->query("SELECT Service_location AS loc, COUNT(*) AS c FROM invoice WHERE (Status = 'active' OR Status = 'sendedwarn') AND name_product != 'usertest' GROUP BY Service_location");
        foreach (($st ? $st->fetchAll(PDO::FETCH_ASSOC) : []) as $r) {
            $out[strval($r['loc'])]['svc'] = intval($r['c']);
        }
        $st = $pdo->query("SELECT Location AS loc, COUNT(*) AS c FROM product GROUP BY Location");
        foreach (($st ? $st->fetchAll(PDO::FETCH_ASSOC) : []) as $r) {
            $out[strval($r['loc'])]['prod'] = intval($r['c']);
        }
    } catch (Throwable $e) {
    }
    return $out;
}

/** نسخه 2.3.6: بعد از تغییر آدرس/یوزر/پسورد، توکن کش‌شده پاک و اتصال تست شود */
function botPanelAutoTest($panel)
{
    global $pdo;
    if (!is_array($panel) || empty($panel['id'])) {
        return '';
    }
    try {
        $pdo->prepare("UPDATE marzban_panel SET datelogin = NULL WHERE id = ?")->execute([intval($panel['id'])]);
    } catch (Throwable $e) {
    }
    $fresh = function_exists('adminPanelGetById') ? adminPanelGetById($panel['id']) : $panel;
    if (!function_exists('adminPanelTestConnectionText') || !is_array($fresh)) {
        return '';
    }
    return "\n\n" . adminPanelTestConnectionText($fresh)
        . "\n\nℹ️ اگر یوزرنیم و پسورد هر دو را عوض می‌کنید، بعد از ثبت هر دو دوباره «🔗 تست اتصال» را بزنید.";
}

function adminPanelDetailKeyboard($panel, $extra_msg = '')
{
    $id = intval($panel['id'] ?? 0);
    $raw_name = strval($panel['name_panel'] ?? '');
    $name = htmlspecialchars($raw_name, ENT_QUOTES, 'UTF-8');
    $type = htmlspecialchars(strval($panel['type'] ?? ''), ENT_QUOTES, 'UTF-8');
    $url = htmlspecialchars(strval($panel['url_panel'] ?? ''), ENT_QUOTES, 'UTF-8');
    $status = strval($panel['status'] ?? '');
    $is_on = !($status === 'disablepanel' || $status === 'inactive');
    $test_on = strval($panel['statusTest'] ?? '') === 'ontestshowpanel';
    $sub_on = strval($panel['sublink'] ?? '') === 'onsublink';
    $cfg_on = strval($panel['configManual'] ?? '') === 'onconfig';
    $method = htmlspecialchars(strval($panel['MethodUsername'] ?? '-'), ENT_QUOTES, 'UTF-8');
    $uc = botPanelUsageCounts();
    $svc = intval($uc[$raw_name]['svc'] ?? 0);
    $prod = intval($uc[$raw_name]['prod'] ?? 0);
    $text = "🖥 <b>پنل:</b> <code>{$name}</code>\n"
        . "نوع: <b>{$type}</b>\n"
        . "آدرس: <code>{$url}</code>\n\n"
        . "🔌 وضعیت فروش: " . ($is_on ? '🟢 فعال' : '🔴 غیرفعال') . "\n"
        . "🧪 نمایش در اکانت تست: " . ($test_on ? '✅' : '❌') . "\n"
        . "🔗 لینک اشتراک: " . ($sub_on ? '✅' : '❌') . " | 📄 کانفیگ دستی: " . ($cfg_on ? '✅' : '❌') . "\n"
        . "🔤 ساخت نام کاربری: {$method}\n\n"
        . "📦 سرویس فعال: <b>{$svc}</b> | 🛒 محصول: <b>{$prod}</b>";
    if ($extra_msg !== '') {
        $text .= "\n\n" . $extra_msg;
    } else {
        $text .= "\n\nیک گزینه را انتخاب کنید:";
    }
    $kb = ['inline_keyboard' => [
        [
            ['text' => ($is_on ? '🟢 فروش: فعال' : '🔴 فروش: غیرفعال'), 'callback_data' => 'adm_pan_tg_status_' . $id],
            ['text' => ($test_on ? '🧪 تست: روشن' : '🧪 تست: خاموش'), 'callback_data' => 'adm_pan_tg_test_' . $id],
        ],
        [
            ['text' => ($sub_on ? '🔗 لینک: روشن' : '🔗 لینک: خاموش'), 'callback_data' => 'adm_pan_tg_sub_' . $id],
            ['text' => ($cfg_on ? '📄 کانفیگ: روشن' : '📄 کانفیگ: خاموش'), 'callback_data' => 'adm_pan_tg_cfg_' . $id],
        ],
        [
            ['text' => '🔗 تست اتصال', 'callback_data' => 'adm_pan_act_connect_' . $id],
            ['text' => '📂 گروه‌ها', 'callback_data' => 'adm_pan_act_groups_' . $id],
        ],
        [
            ['text' => '✏️ نام', 'callback_data' => 'adm_pan_act_name_' . $id],
            ['text' => '🌐 آدرس', 'callback_data' => 'adm_pan_act_url_' . $id],
        ],
        [
            ['text' => '👤 یوزرنیم', 'callback_data' => 'adm_pan_act_user_' . $id],
            ['text' => '🔑 پسورد', 'callback_data' => 'adm_pan_act_pass_' . $id],
        ],
        [
            ['text' => '🔤 روش نام کاربری', 'callback_data' => 'adm_pan_act_method_' . $id],
        ],
        [
            ['text' => '🗑 حذف پنل', 'callback_data' => 'adm_pan_act_delask_' . $id],
        ],
        [
            ['text' => '🔙 لیست پنل‌ها', 'callback_data' => 'adm_pan_list'],
        ],
    ]];
    return [$text, json_encode($kb, JSON_UNESCAPED_UNICODE)];
}

/** نتیجه تست اتصال پنل — متن HTML */
function adminPanelTestConnectionText($panel)
{
    if (!is_array($panel) || empty($panel['name_panel'])) {
        return "❌ پنل نامعتبر است.";
    }
    $name = $panel['name_panel'];
    $type = strval($panel['type'] ?? '');
    $lines = ["🔗 <b>نتیجه تست اتصال</b>
پنل: <code>" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "</code>"];

    try {
        if ($type === 'marzban' || $type === 'pasarguard') {
            // نسخه 2.3.7: آیا توکن از کش است؟ (کمتر از ۱ ساعت قبل گرفته شده)
            $__tok_cached = false;
            $__dl = json_decode(strval($panel['datelogin'] ?? ''), true);
            if (is_array($__dl) && !empty($__dl['time']) && (time() - strtotime($__dl['time'])) <= 3600) {
                $__tok_cached = true;
            }
            $t0 = microtime(true);
            $Check_token = function_exists('token_panel') ? token_panel($panel['id']) : null;
            $ms_token = (int) round((microtime(true) - $t0) * 1000);
            if (is_array($Check_token) && isset($Check_token['access_token'])) {
                $t1 = microtime(true);
                $System_Stats = function_exists('Get_System_Stats') ? Get_System_Stats($name) : null;
                $ms_stats = (int) round((microtime(true) - $t1) * 1000);
                $active = is_array($System_Stats) ? ($System_Stats['users_active'] ?? $System_Stats['active_users'] ?? '-') : '-';
                $total = is_array($System_Stats) ? ($System_Stats['total_user'] ?? $System_Stats['total_users'] ?? '-') : '-';
                $ver = is_array($System_Stats) ? ($System_Stats['version'] ?? '-') : '-';
                $g_count = 0;
                try {
                    $g_resp = function_exists('get_groups') ? get_groups($name) : null;
                    $g_list = function_exists('_extract_groups_array') ? _extract_groups_array($g_resp) : [];
                    $g_count = is_array($g_list) ? count($g_list) : 0;
                } catch (Throwable $e) {}
                $lines[] = "✅ <b>اتصال موفق</b>";
                $lines[] = "نسخه: <code>{$ver}</code>";
                $lines[] = "👥 کاربران پنل: <b>{$active}</b> فعال از <b>{$total}</b>";
                // نسخه 2.3.7: جزئیات بیشتر (اگر پنل برگرداند)
                $__extra = [];
                foreach ([['online_users', '🟢 آنلاین'], ['on_hold_users', '⏳ متصل‌نشده'], ['expired_users', '🔚 منقضی'], ['limited_users', '🚫 پایان حجم'], ['disabled_users', '⛔ غیرفعال']] as $__f) {
                    if (is_array($System_Stats) && isset($System_Stats[$__f[0]]) && is_numeric($System_Stats[$__f[0]])) {
                        $__extra[] = $__f[1] . ' ' . number_format(intval($System_Stats[$__f[0]]));
                    }
                }
                if ($__extra) {
                    $lines[] = implode(' | ', $__extra);
                }
                $__uc = function_exists('botPanelUsageCounts') ? botPanelUsageCounts() : [];
                $lines[] = "🤖 سرویس فعال ثبت‌شده در ربات: <b>" . number_format(intval($__uc[strval($name)]['svc'] ?? 0)) . "</b>";
                $lines[] = "📂 گروه‌ها: <b>{$g_count}</b>";
                $lines[] = "⏱ " . ($__tok_cached ? "توکن از کش" : "ورود {$ms_token}ms") . " · آمار {$ms_stats}ms";
                $lines[] = "ℹ️ عدد پنل شامل کاربرانی هم هست که بیرون از ربات ساخته شده‌اند؛ عدد ربات فقط فروش‌های ربات (بدون تست) است.";
            } elseif (is_array($Check_token) && (($Check_token['detail'] ?? '') == 'Incorrect username or password' || stripos(strval($Check_token['detail'] ?? ''), 'password') !== false)) {
                $lines[] = "❌ یوزرنیم یا پسورد اشتباه است.";
            } else {
                $err = is_array($Check_token) ? json_encode($Check_token, JSON_UNESCAPED_UNICODE) : 'بدون پاسخ';
                $lines[] = "❌ اتصال ناموفق
<code>" . htmlspecialchars(substr(strval($err), 0, 400), ENT_QUOTES, 'UTF-8') . "</code>";
            }
        } else {
            // تلاش عمومی با token_panel اگر باشد
            if (function_exists('token_panel')) {
                $Check_token = token_panel($panel['id']);
                if (is_array($Check_token) && (isset($Check_token['access_token']) || !empty($Check_token['success']))) {
                    $lines[] = "✅ اتصال برقرار شد.";
                } else {
                    $lines[] = "❌ اتصال ناموفق برای نوع <code>{$type}</code>.";
                }
            } else {
                $lines[] = "⚠️ تست خودکار برای نوع <code>{$type}</code> پشتیبانی نشده؛ تنظیمات را دستی چک کنید.";
            }
        }
    } catch (Throwable $e) {
        $lines[] = "❌ خطا: <code>" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</code>";
    }
    return implode("
", $lines);
}

/** لیست گروه‌های پنل — متن HTML */
function adminPanelGroupsText($panel)
{
    if (!is_array($panel) || empty($panel['name_panel'])) {
        return "❌ پنل نامعتبر است.";
    }
    $name = $panel['name_panel'];
    $type = strval($panel['type'] ?? '');
    if (!in_array($type, ['marzban', 'pasarguard'], true)) {
        return "📂 گروه‌ها فقط برای پاسارگارد/مرزبان در دسترس است.";
    }
    try {
        $g_resp = function_exists('get_groups') ? get_groups($name) : null;
        $g_list = function_exists('_extract_groups_array') ? _extract_groups_array($g_resp) : (is_array($g_resp) ? $g_resp : []);
        if (!is_array($g_list) || count($g_list) === 0) {
            return "❌ گروهی از پنل خوانده نشد.
آدرس و یوزر/پسورد را چک کنید.";
        }
        $lines = ["📂 <b>گروه‌های پنل</b> <code>" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "</code>
"];
        foreach ($g_list as $g) {
            if (!is_array($g)) {
                continue;
            }
            $gid = $g['id'] ?? $g['group_id'] ?? '?';
            $gn = htmlspecialchars(strval($g['name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $dis = (!empty($g['is_disabled']) || !empty($g['disabled'])) ? ' (غیرفعال)' : '';
            $lines[] = "• <code>{$gid}</code> — {$gn}{$dis}";
        }
        $lines[] = "
✅ ساخت کاربر با این گروه‌ها انجام می‌شود.";
        return implode("
", $lines);
    } catch (Throwable $e) {
        return "❌ خطا در خواندن گروه: <code>" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</code>";
    }
}

function adminCategoriesListKeyboard()
{
    global $pdo;
    $rows = [];
    try {
        $st = $pdo->query("SELECT * FROM category ORDER BY id ASC");
        $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        $rows = [];
    }
    $kb = ['inline_keyboard' => []];
    $n = count($rows);
    if (!$rows) {
        $kb['inline_keyboard'][] = [['text' => 'هنوز دسته‌ای نیست', 'callback_data' => 'adm_noop']];
    } else {
        foreach ($rows as $c) {
            $id = intval($c['id'] ?? 0);
            $remark = strval($c['remark'] ?? '-');
            if (mb_strlen($remark) > 30) {
                $remark = mb_substr($remark, 0, 28) . '…';
            }
            $kb['inline_keyboard'][] = [
                ['text' => '🗑', 'callback_data' => 'adm_cat_del_' . $id],
                ['text' => '✏️', 'callback_data' => 'adm_cat_ren_' . $id],
                ['text' => $remark, 'callback_data' => 'adm_noop'],
            ];
        }
    }
    $kb['inline_keyboard'][] = [['text' => '➕ افزودن دسته', 'callback_data' => 'adm_cat_add']];
    $kb['inline_keyboard'][] = [['text' => '🔄 بروزرسانی', 'callback_data' => 'adm_cat_list']];
    $kb['inline_keyboard'][] = [['text' => '🔙 بازگشت به فروشگاه', 'callback_data' => 'nav_shop']];
    $text = "📁 <b>مدیریت دسته‌بندی محصولات</b>\nتعداد: <b>{$n}</b>\n\n🗑 = حذف دسته | ✏️ = تغییر نام";
    return [$text, json_encode($kb, JSON_UNESCAPED_UNICODE)];
}

function adminAdminsListKeyboard($viewer_id)
{
    global $pdo, $adminnumber;
    $ids = [];
    try {
        $st = $pdo->query("SELECT id_admin FROM admin ORDER BY id_admin ASC");
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $ids[] = strval($r['id_admin']);
        }
    } catch (Throwable $e) {}
    if ($adminnumber && !in_array(strval($adminnumber), $ids, true)) {
        array_unshift($ids, strval($adminnumber));
        $ids = array_values(array_unique($ids));
    }
    $kb = ['inline_keyboard' => []];
    $n = count($ids);
    if (!$ids) {
        $kb['inline_keyboard'][] = [['text' => 'ادمینی ثبت نشده', 'callback_data' => 'adm_noop']];
    } else {
        foreach ($ids as $aid) {
            $is_main = (strval($adminnumber) === strval($aid));
            // نسخه 2.4.1: نمایش یوزرنیم کنار آیدی
            $__au = select("user", "username", "id", $aid, "select");
            $__un = is_array($__au) ? trim(strval($__au['username'] ?? '')) : '';
            $__lab = $aid . (($__un !== '' && $__un !== 'none' && $__un !== 'NOT_USERNAME') ? " @{$__un}" : '');
            $label = $is_main ? "⭐ {$__lab} (اصلی)" : $__lab;
            $row = [['text' => $label, 'callback_data' => 'adm_noop']];
            if (!$is_main && strval($aid) !== strval($viewer_id)) {
                $row[] = ['text' => '🗑', 'callback_data' => 'adm_adm_del_' . $aid];
            }
            $kb['inline_keyboard'][] = $row;
        }
    }
    $kb['inline_keyboard'][] = [['text' => '➕ افزودن ادمین', 'callback_data' => 'adm_adm_add']];
    $kb['inline_keyboard'][] = [['text' => '🔄 بروزرسانی', 'callback_data' => 'adm_adm_list']];
    $text = "👮 <b>مدیریت ادمین‌ها</b>\nتعداد: <b>{$n}</b>\n\nادمین اصلی قابل حذف نیست.";
        return [$text, json_encode($kb, JSON_UNESCAPED_UNICODE)];
}

/** نسخه 2.4.1: عدد صحیح از ورودی ادمین (رقم فارسی/جداکننده) — null اگر نامعتبر */
function botAdmInt($t, $min, $max)
{
    $v = str_replace([',', '٬', '،', ' '], '', botNormalizeDigits(trim(is_scalar($t) ? strval($t) : '')));
    if ($v === '' || !ctype_digit($v) || strlen($v) > 15) {
        return null;
    }
    $n = intval($v);
    if ($n < intval($min) || $n > intval($max)) {
        return null;
    }
    return $n;
}

/** نسخه 2.4.1: آیدی کانال از @name / name / t.me/name — خالی اگر نامعتبر */
function botNormalizeChannelInput($t)
{
    $t = trim(is_scalar($t) ? strval($t) : '');
    $t = preg_replace('~^(https?://)?(www\.)?(t|telegram)\.me/~i', '', $t);
    $t = rtrim(ltrim($t, '@'), '/');
    return preg_match('/^[A-Za-z][A-Za-z0-9_]{3,31}$/', $t) ? $t : '';
}

/** نسخه 2.4.1: [true|false|null, پیام] — null یعنی تلگرام در دسترس نبود */
function botCheckBotChannelAdmin($ch)
{
    $me = telegram('getMe');
    $bid = is_array($me) ? intval($me['result']['id'] ?? 0) : 0;
    if ($bid <= 0) {
        return [null, 'بررسی ادمین بودن ربات ممکن نشد (اتصال به تلگرام).'];
    }
    $r = telegram('getChatMember', ['chat_id' => '@' . $ch, 'user_id' => $bid]);
    if (!is_array($r) || empty($r['ok'])) {
        $d = is_array($r) ? strval($r['description'] ?? '') : '';
        return [false, 'کانال پیدا نشد یا ربات در آن ادمین نیست.' . ($d !== '' ? "\n<code>" . htmlspecialchars($d, ENT_QUOTES, 'UTF-8') . '</code>' : '')];
    }
    $st = strval($r['result']['status'] ?? '');
    if ($st === 'administrator' || $st === 'creator') {
        return [true, 'ربات در کانال ادمین است.'];
    }
    return [false, 'ربات در کانال ادمین نیست (وضعیت: ' . htmlspecialchars($st, ENT_QUOTES, 'UTF-8') . ').'];
}

/** نسخه 2.4.1: صفحه شیشه‌ای کانال عضویت اجباری */
function botChannelJoinPage($note = '')
{
    $row = select('channels', 'link', null, null, 'select');
    $link = is_array($row) ? trim(strval($row['link'] ?? '')) : '';
    $t = ($note !== '' ? $note . "\n\n" : '') . "📢 <b>کانال عضویت اجباری</b>\n\n"
        . ($link !== '' ? "کانال فعلی: @" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') : "❌ کانالی تنظیم نشده؛ کاربران بدون عضویت از ربات استفاده می‌کنند.");
    $rows = [[['text' => ($link !== '' ? '✏️ تغییر کانال' : '➕ تنظیم کانال'), 'callback_data' => 'chjoin_set']]];
    if ($link !== '') {
        $rows[] = [
            ['text' => '🔍 بررسی ادمین بودن ربات', 'callback_data' => 'chjoin_test'],
            ['text' => '🗑 برداشتن قفل', 'callback_data' => 'chjoin_del'],
        ];
    }
    $rows[] = [['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'nav_settings']];
    return [$t, json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE)];
}

/** نسخه 2.4.1: پیام تأیید ریست سقف تست همه کاربران */
function botUsertestResetConfirm()
{
    global $pdo;
    $lim = 1;
    $chg = 0;
    try {
        $r = $pdo->query("SELECT limit_usertest_all FROM setting LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $lim = max(0, intval(is_array($r) ? ($r['limit_usertest_all'] ?? 1) : 1));
        $st = $pdo->prepare("SELECT COUNT(*) FROM user WHERE CAST(limit_usertest AS SIGNED) <> ?");
        $st->execute([$lim]);
        $chg = intval($st->fetchColumn());
    } catch (Throwable $e) {}
    $t = "⚠️ <b>ریست سقف تست همه کاربران</b>\n\nسهمیه تست همه کاربران روی <b>{$lim}</b> گذاشته می‌شود.\n👥 کاربرانی که تغییر می‌کنند: <b>" . number_format($chg) . "</b>\n\nانجام شود؟";
    $kb = json_encode(['inline_keyboard' => [
        [['text' => '✅ بله، ریست شود', 'callback_data' => 'adm_ut_resetok']],
        [['text' => '❌ انصراف', 'callback_data' => 'adm_ut_panel']],
    ]], JSON_UNESCAPED_UNICODE);
    return [$t, $kb];
}

/** نسخه 2.4.3: کیبورد فعالیت‌های گزارش + دکمه بازگشت */
function buildReportChannelKeyboard()
{
    $kb = json_decode(strval(buildReportChannelKeyboardBase()), true);
    if (!is_array($kb) || !isset($kb['inline_keyboard']) || !is_array($kb['inline_keyboard'])) {
        $kb = ['inline_keyboard' => []];
    }
    $has = false;
    foreach ($kb['inline_keyboard'] as $row) {
        foreach ((array)$row as $b) {
            if (is_array($b) && in_array(($b['callback_data'] ?? ''), ['rpch_menu', 'navset_chreport'], true)) {
                $has = true;
            }
        }
    }
    if (!$has) {
        $kb['inline_keyboard'][] = [['text' => '🔙 بازگشت به کانال گزارش', 'callback_data' => 'rpch_menu']];
    }
    return json_encode($kb, JSON_UNESCAPED_UNICODE);
}

/** نسخه 2.4.3: آیدی کانال گزارش (@name / t.me / -100…) — خالی اگر نامعتبر */
function botNormalizeReportChannel($t)
{
    $t = trim(botNormalizeDigits(is_scalar($t) ? strval($t) : ''));
    if (preg_match('/^-\d{6,20}$/', $t)) {
        return $t;
    }
    $n = function_exists('botNormalizeChannelInput') ? botNormalizeChannelInput($t) : '';
    return $n !== '' ? '@' . $n : '';
}

/** نسخه 2.4.3: صفحه کانال گزارش با نام کانال */
function botReportChannelPage($note = '')
{
    $st = select("setting", "*", null, null, "select");
    $ch = is_array($st) ? trim(strval($st['Channel_Report'] ?? '')) : '';
    if ($ch === '' || $ch === '0') {
        $info = "❌ تنظیم نشده — گزارش‌ها جایی فرستاده نمی‌شوند.";
    } else {
        $r = telegram('getChat', ['chat_id' => $ch]);
        if (is_array($r) && !empty($r['ok'])) {
            $title = strval($r['result']['title'] ?? '');
            $info = "✅ <b>" . htmlspecialchars($title !== '' ? $title : $ch, ENT_QUOTES, 'UTF-8') . "</b> (<code>" . htmlspecialchars($ch, ENT_QUOTES, 'UTF-8') . "</code>)";
        } else {
            $info = "⚠️ <code>" . htmlspecialchars($ch, ENT_QUOTES, 'UTF-8') . "</code> — ربات به این کانال دسترسی ندارد؛ گزارش‌ها ارسال نمی‌شوند.";
        }
    }
    $t = ($note !== '' ? $note . "\n\n" : '') . "📣 <b>کانال گزارش</b>\n\nکانال: {$info}\n\nگزارش خرید، تمدید، واریز و کارهای ادمین به این کانال فرستاده می‌شود.";
    $kb = json_encode(['inline_keyboard' => [
        [['text' => '📡 تنظیم آیدی کانال گزارش', 'callback_data' => 'rpch_setid']],
        [['text' => '⚙️ فعالیت‌های گزارش (روشن/خاموش)', 'callback_data' => 'rpch_toggles']],
        [['text' => '📨 ارسال پیام تست', 'callback_data' => 'rpch_test'], ['text' => '🔄 بروزرسانی', 'callback_data' => 'rpch_menu']],
        [['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'nav_settings']],
    ]], JSON_UNESCAPED_UNICODE);
    return [$t, $kb];
}

/** نسخه 2.4.3: لیست اعداد با کاما (رقم فارسی/«،») — '' اگر نامعتبر */
function botParseNumList($t, $min, $max, $maxCount = 5)
{
    $t = botNormalizeDigits(trim(is_scalar($t) ? strval($t) : ''));
    $t = str_replace(['،', '٬', ' ', '-'], ',', $t);
    $out = [];
    foreach (explode(',', $t) as $p) {
        if ($p === '') {
            continue;
        }
        if (!ctype_digit($p) || strlen($p) > 4) {
            return '';
        }
        $n = intval($p);
        if ($n < intval($min) || $n > intval($max)) {
            return '';
        }
        $out[$n] = $n;
    }
    if (count($out) < 1 || count($out) > intval($maxCount)) {
        return '';
    }
    return implode(',', array_values($out));
}

/** نسخه 2.4.3: وضعیت آخرین اجرای کرون هوشمند */
function botSmartCronStatusLine()
{
    $last = intval(@file_get_contents(__DIR__ . '/cron/smart_cron.last'));
    if ($last <= 0) {
        return "⚠️ اجرایی ثبت نشده";
    }
    $ago = max(0, time() - $last);
    $txt = $ago < 120 ? ($ago . ' ثانیه پیش') : (intval($ago / 60) < 120 ? (intval($ago / 60) . ' دقیقه پیش') : (intval($ago / 3600) . ' ساعت پیش'));
    return ($ago > 7200 ? '🔴 ' : '🟢 ') . "آخرین اجرا {$txt}";
}

function botSmartCronMenuText()
{
    // نسخه 2.6.26: متن کوتاه‌تر + هشدار یادآوری کرون
    $last = intval(@file_get_contents(__DIR__ . '/cron/smart_cron.last'));
    if ($last <= 0) {
        $st = "⚠️ هنوز اجرای کرون هوشمند ثبت نشده؛ کرون روی سرور نصب نیست.";
    } elseif (time() - $last > 7200) {
        $st = "🔴 " . botSmartCronStatusLine() . " — کرون احتمالاً کار نمی‌کند.";
    } else {
        $st = botSmartCronStatusLine() . " — کرون کار می‌کند.";
    }
    $iss_t = '';
    foreach ((function_exists('botCronReminderIssues') ? botCronReminderIssues() : []) as $__i) {
        if (strpos($__i, 'smart') !== false || strpos($__i, '🛡') === 0) {
            continue; // همان خط وضعیت بالا
        }
        $iss_t .= "\n⚠️ " . $__i;
    }
    return "🛡 <b>کرون هوشمند</b>\n\n"
        . "اخطارهای کاربر و پاکسازی فاکتورها. هیچ کاربری از پنل حذف نمی‌شود و هر گزینه جدا روشن می‌شود.\n\n"
        . $st . $iss_t
        . "\n\nℹ️ <b>حذف فاکتور یوزر غایب:</b> فقط وقتی پنل صریحاً بگوید کاربر وجود ندارد، فاکتور از ربات حذف می‌شود."
        . "\nℹ️ <b>اخطارها:</b> طبق درصدها و روزهای تنظیم‌شده فرستاده می‌شوند؛ تنظیم هر اخطار وقتی روشن شود زیر آن می‌آید.";
}

/** نسخه 2.6.44: نسخه گیتهاب از کش (بدون اتصال به اینترنت؛ کش را کرون هوشمند و صفحه آپدیت تازه می‌کنند) */
function botRemoteVersionCached()
{
    $d = json_decode(strval(@file_get_contents(__DIR__ . '/cron/remote_version.json')), true);
    return is_array($d) ? strval($d['v'] ?? '') : '';
}

/** نسخه 2.6.44: کش نسخه گیتهاب را تازه کن (حداکثر هر $ttl ثانیه یک بار) */
function botRemoteVersionRefresh($ttl = 3600)
{
    $f = __DIR__ . '/cron/remote_version.json';
    $d = json_decode(strval(@file_get_contents($f)), true);
    if (is_array($d) && (time() - intval($d['t'] ?? 0)) < $ttl) {
        return strval($d['v'] ?? '');
    }
    $v = botRemoteVersion();
    if ($v !== '') {
        @file_put_contents($f, json_encode(['v' => $v, 't' => time()]));
    } else {
        // خطای اتصال: نسخه قبلی کش بماند، فقط زمان تلاش ثبت شود تا هر بار تلاش نکند
        @file_put_contents($f, json_encode(['v' => is_array($d) ? strval($d['v'] ?? '') : '', 't' => time()]));
    }
    return $v !== '' ? $v : (is_array($d) ? strval($d['v'] ?? '') : '');
}

/** نسخه 2.6.44: آیا نسخه جدیدتری روی گیتهاب هست؟ (فقط از کش) */
function botUpdateAvailable()
{
    global $version;
    $rv = botRemoteVersionCached();
    return $rv !== '' && isset($version) && version_compare($rv, strval($version), '>');
}

/** نسخه 2.6.44: آیا سلامت ربات مشکل دارد؟ (کرون/بکاپ از فایل‌ها؛ وب‌هوک با کش ۱۰ دقیقه) */
function botHealthHasIssue()
{
    static $res = null;
    if ($res !== null) {
        return $res;
    }
    $res = false;
    try {
        if (function_exists('botCronReminderIssues') && count(botCronReminderIssues()) > 0) {
            $res = true;
            return $res;
        }
    } catch (Throwable $e) {
    }
    $f = __DIR__ . '/cron/webhook_health.json';
    $d = json_decode(strval(@file_get_contents($f)), true);
    if (!is_array($d) || (time() - intval($d['t'] ?? 0)) > 600) {
        $bad = false;
        try {
            $w = telegram('getWebhookInfo', []);
            $wr = (is_array($w) && !empty($w['ok']) && is_array($w['result'] ?? null)) ? $w['result'] : null;
            if (is_array($wr)) {
                $le = intval($wr['last_error_date'] ?? 0);
                // نسخه 2.6.83: بهجای پنجره ثابت یک ساعته، خطا را فقط وقتی «فعال» در نظر بگیر که
                // از زمان آن خطا، هیچ آپدیت موفقی از تلگرام دریافت نشده باشد. این از قرمزماندن
                // دکمه برای یک ساعت کامل بعد از یک قطعی موقت و رفعشده جلوگیری میکند.
                $lu_f = __DIR__ . '/cron/webhook_last_update.json';
                $lu_d = json_decode(strval(@file_get_contents($lu_f)), true);
                $last_update_t = is_array($lu_d) ? intval($lu_d['t'] ?? 0) : 0;
                $error_still_active = ($le > 0) && ($last_update_t <= $le) && (time() - $le < 3600);
                $bad = strval($wr['url'] ?? '') === ''
                    || intval($wr['pending_update_count'] ?? 0) > 100
                    || $error_still_active;
            }
        } catch (Throwable $e) {
        }
        $d = ['bad' => $bad ? 1 : 0, 't' => time()];
        @file_put_contents($f, json_encode($d));
    }
    $res = !empty($d['bad']);
    return $res;
}

/** نسخه 2.4.3: نسخه index.php روی گیتهاب */
function botRemoteVersion()
{
    if (!function_exists('curl_init')) {
        return '';
    }
    $ch = curl_init('https://raw.githubusercontent.com/mhmdh94/botmirzapanel/main/index.php');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_RANGE => '0-4000',
        CURLOPT_USERAGENT => 'MirzaBot-VersionCheck',
    ]);
    $b = curl_exec($ch);
    curl_close($ch);
    if (is_string($b) && preg_match('/\$version\s*=\s*"([0-9][0-9.]*)"/', $b, $m)) {
        return $m[1];
    }
    return '';
}

/** نسخه 2.4.3: تعریف قابلیت‌ها [type, ستون, پیش‌فرض, عنوان] */
function botFeatureGroups()
{
    return [
        ['⚙️ عمومی', [
            ['statusbot', 'Bot_Status', '1', '📡 روشن بودن ربات'],
            ['roll_Status', 'roll_Status', '0', '📜 تأیید قوانین'],
            ['force_channel', 'force_channel', '1', '📢 عضویت اجباری کانال'],
            ['NotUser', 'NotUser', '0', '👤 دکمه نام کاربری'],
            ['show_balance', 'show_balance', '0', '👛 نمایش موجودی در منو'],
        ]],
        ['🔐 احراز کاربر', [
            ['get_number', 'get_number', '0', '📱 احراز شماره موبایل'],
            ['iran_number', 'iran_number', '0', '🇮🇷 فقط شماره ایرانی'],
            ['verify', 'status_verify', '0', '🛂 احراز هویت (تأیید ادمین)'],
            ['require_prev_user', 'require_prev_user', '0', '🔒 تأیید معرف قبلی (کاربر جدید)'],
        ]],
        ['🛒 فروش', [
            ['status_buy', 'status_buy', '1', '🛒 خرید سرویس جدید'],
            ['status_extend', 'status_extend', '1', '🔄 تمدید سرویس'],
            ['status_extra_volume', 'status_extra_volume', '1', '➕ خرید حجم اضافه'],
            ['status_deposit', 'status_deposit', '1', '💰 افزایش موجودی'],
            ['status_usertest', 'status_usertest', '1', '🔑 اکانت تست'],
            ['category', 'statuscategory', '0', '📁 دسته‌بندی محصولات'],
            ['status_tariff_list', 'status_tariff_list', '0', '📋 لیست تعرفه'],
            ['status_search_service', 'status_search_service', '1', '🔍 جستجوی سرویس'],
        ]],
        ['🤝 سایر', [
            ['status_support', 'status_support', '1', '☎️ پشتیبانی'],
            ['status_affiliates_btn', 'status_affiliates_btn', '1', '🤝 مشارکت در فروش'],
            ['status_reseller_panel', 'status_reseller_panel', '0', '🏢 پنل نمایندگان'],
            ['status_reseller_request', 'status_reseller_request', '0', '📝 درخواست نمایندگی'],
        ]],
        ['🎖 وفاداری', [
            ['loyalty_enabled', null, '0', '🎖 مشتری وفادار'],
        ]],
    ];
}

function botFeatureValue($st, $col, $def)
{
    $v = is_array($st) ? strval($st[$col] ?? '') : '';
    return ($v === '0' || $v === '1') ? $v : strval($def);
}

function botFeaturesPage()
{
    if (function_exists('ensureFeatureSettingsColumns')) {
        ensureFeatureSettingsColumns();
    }
    if (function_exists('ensureResellerFeatureSetting')) {
        ensureResellerFeatureSetting();
    }
    $st = select("setting", "*");
    $rows = [];
    $reseller_on = botFeatureValue($st, 'status_reseller_panel', '0') === '1';
    foreach (botFeatureGroups() as $g) {
        $rows[] = [['text' => '— ' . $g[0] . ' —', 'callback_data' => 'adm_noop']];
        foreach ($g[1] as $f) {
            if ($f[0] === 'status_reseller_request' && !$reseller_on) {
                continue;
            }
            // نسخه 2.6.26: «فقط شماره ایرانی» فقط وقتی احراز شماره روشن است
            if ($f[0] === 'iran_number' && botFeatureValue($st, 'get_number', '0') !== '1') {
                continue;
            }
            // نسخه 2.6.108: قابلیت وفاداری مقدارش را در PaySetting نگه میدارد نه ستون جدول setting
            if ($f[1] === null) {
                $v = function_exists('getPaySettingValue') ? strval(getPaySettingValue($f[0], $f[2])) : $f[2];
                $v = ($v === '1') ? '1' : '0';
            } else {
                $v = botFeatureValue($st, $f[1], $f[2]);
            }
            $rows[] = [
                ['text' => ($v === '1' ? '✅ ' : '❌ ') . $f[3], 'callback_data' => "editstsuts-{$f[0]}-{$v}"],
            ];
        }
    }
    // نسخه 2.5.5: دکمه‌های رنگی (پیش‌فرض روشن)
    $__bc_on = function_exists('botButtonColorsOn') ? botButtonColorsOn() : true;
    $rows[] = [['text' => '— 🎨 ظاهر —', 'callback_data' => 'adm_noop']];
    $rows[] = [
        ['text' => ($__bc_on ? '✅ ' : '❌ ') . '🎨 دکمه‌های رنگی', 'callback_data' => 'btncolor_tgf'],
    ];
    $rows[] = [['text' => 'ℹ️ راهنمای همه گزینه‌ها', 'callback_data' => 'ftinfo_all']];
    $rows[] = [['text' => '🔙 بازگشت به تنظیمات', 'callback_data' => 'nav_settings']];
    $t = "🎛 <b>روشن/خاموش قابلیت‌ها</b>\n\nروی هر گزینه بزنید تا روشن/خاموش شود. ℹ️ توضیح همان گزینه را نشان می‌دهد.\nگزینه‌های حساس قبل از تغییر تأیید می‌خواهند.";
    if (botFeatureValue($st, 'Bot_Status', '1') === '0') {
        $t .= "\n\n🔴 <b>ربات الان برای کاربران خاموش است.</b>";
    }
    if (botFeatureValue($st, 'status_buy', '1') === '0') {
        $t .= "\n🔴 <b>خرید سرویس جدید بسته است.</b>";
    }
    return [$t, json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE)];
}

/** نسخه 2.6.26: راهنمای همه قابلیت‌ها در یک صفحه */
function botFeaturesHelpPage()
{
    $t = "ℹ️ <b>راهنمای قابلیت‌ها</b>\n";
    foreach (botFeatureGroups() as $g) {
        $t .= "\n<b>" . $g[0] . "</b>\n";
        foreach ($g[1] as $f) {
            $t .= "• <b>" . $f[3] . ":</b> " . botFeatureInfo($f[0]) . "\n";
        }
    }
    $t .= "\n<b>🎨 ظاهر</b>\n• <b>🎨 دکمه‌های رنگی:</b> " . botFeatureInfo('btncolor');
    if (function_exists('mb_strlen') && mb_strlen($t, 'UTF-8') > 4000) {
        $t = mb_substr($t, 0, 3990, 'UTF-8') . '…';
    }
    $kb = json_encode(['inline_keyboard' => [
        [['text' => '🔙 بازگشت به قابلیت‌ها', 'callback_data' => 'navset_features']],
    ]], JSON_UNESCAPED_UNICODE);
    return [$t, $kb];
}

function botFeatureInfo($type)
{
    $m = [
        'statusbot' => 'اگر خاموش شود، ربات برای همه کاربران (غیر ادمین) از کار می‌افتد و فقط پیام «ربات خاموش است» می‌بینند.',
        'roll_Status' => 'کاربر قبل از استفاده باید قوانین ربات را تأیید کند.',
        'force_channel' => 'کاربر تا عضو کانال عضویت اجباری نشود نمی‌تواند از ربات استفاده کند. کانال از «📢 کانال عضویت» تنظیم می‌شود.',
        'NotUser' => 'مربوط به دکمه/درخواست نام کاربری در بخش کاربر.',
        'show_balance' => 'موجودی کیف پول کاربر روی دکمه منو نمایش داده می‌شود.',
        'get_number' => 'کاربر قبل از استفاده باید شماره موبایلش را با دکمه تلگرام بفرستد.',
        'iran_number' => 'وقتی احراز شماره روشن است، فقط شماره ایرانی (+98) پذیرفته می‌شود.',
        'verify' => 'کاربران جدید تا وقتی ادمین تأییدشان نکند نمی‌توانند از ربات استفاده کنند.',
        'status_buy' => 'خرید سرویس جدید. اگر خاموش باشد، تمدید و بقیه بخش‌ها کار می‌کنند.',
        'status_extend' => 'امکان تمدید سرویس توسط کاربر.',
        'status_extra_volume' => 'امکان خرید حجم اضافه برای سرویس.',
        'status_deposit' => 'امکان افزایش موجودی کیف پول (واریز).',
        'status_usertest' => 'دکمه دریافت اکانت تست در منوی کاربر.',
        'category' => 'محصولات هنگام خرید بر اساس دسته‌بندی نمایش داده می‌شوند.',
        'status_tariff_list' => 'دکمه لیست تعرفه‌ها در منوی کاربر.',
        'status_search_service' => 'امکان جستجوی سرویس توسط کاربر.',
        'status_support' => 'دکمه پشتیبانی در منوی کاربر.',
        'status_affiliates_btn' => 'دکمه مشارکت در فروش (لینک دعوت) در منوی کاربر.',
        'status_reseller_panel' => 'بخش پنل نمایندگان (فروش حجمی پنل).',
        'status_reseller_request' => 'امکان ثبت درخواست نمایندگی توسط کاربر.',
        'btncolor' => 'رنگی شدن دکمه‌ها (سبز: خرید/تمدید/تأیید، قرمز: حذف/انصراف/افزایش موجودی، آبی: تست/سرویس‌ها). اگر خاموش شود هیچ دکمه‌ای در ربات رنگی نمی‌شود.',
        'loyalty_enabled' => 'تخفیف خودکار بر اساس تعداد سرویس فعال کاربر (۳ سطح قابل تنظیم). وقتی روشن شود، در خرید و تمدید اعمال و در مشخصات کاربری نمایش داده میشود. آستانهها و درصدها را از بخش مالی/وفاداری تنظیم کنید.',
    ];
    return $m[$type] ?? 'توضیحی ثبت نشده است.';
}

/** نسخه 2.4.3: هشدار تغییرهای حساس — '' یعنی بدون تأیید */
function botFeatureDangerWarning($type, $cur)
{
    $cur = strval($cur);
    if ($type === 'statusbot' && $cur === '1') {
        return "⚠️ <b>خاموش کردن ربات</b>\n\nربات برای همه کاربران (غیر ادمین) از کار می‌افتد: نه خرید، نه تمدید، نه دیدن سرویس‌ها.\nخاموش شود؟";
    }
    if ($type === 'status_buy' && $cur === '1') {
        return "⚠️ <b>بستن خرید سرویس جدید</b>\n\nهیچ کاربری نمی‌تواند سرویس جدید بخرد (تمدید طبق تنظیم خودش ادامه دارد).\nبسته شود؟";
    }
    if ($type === 'status_extend' && $cur === '1') {
        return "⚠️ <b>بستن تمدید سرویس</b>\n\nکاربران نمی‌توانند سرویسشان را تمدید کنند.\nبسته شود؟";
    }
    if ($type === 'verify' && $cur === '0') {
        $n = function_exists('botAdmCount') ? botAdmCount("SELECT COUNT(*) FROM user WHERE COALESCE(verify, '0') IN ('0', '')") : 0;
        return "⚠️ <b>روشن کردن احراز هویت</b>\n\nکاربرانی که تأیید نشده‌اند تا تأیید ادمین نتوانند از ربات استفاده کنند.\n👥 کاربران تأیید‌نشده: <b>" . number_format($n) . "</b>\nروشن شود؟";
    }
    if ($type === 'get_number' && $cur === '0') {
        return "⚠️ <b>روشن کردن احراز شماره</b>\n\nکاربرانی که شماره نفرستاده‌اند تا شماره نفرستند نمی‌توانند از ربات استفاده کنند.\nروشن شود؟";
    }
    if ($type === 'force_channel' && $cur === '0') {
        $jr = select('channels', 'link', null, null, 'select');
        $jl = is_array($jr) ? trim(strval($jr['link'] ?? '')) : '';
        if ($jl === '') {
            return "⚠️ <b>عضویت اجباری</b>\n\nهنوز کانالی تنظیم نشده؛ تا کانال را از «📢 کانال عضویت» تنظیم نکنید این گزینه اثری ندارد.\nروشن شود؟";
        }
        $chk = function_exists('botCheckBotChannelAdmin') ? botCheckBotChannelAdmin($jl) : [null, ''];
        $line = ($chk[0] === true) ? "✅ ربات در @{$jl} ادمین است." : ("❌ " . $chk[1] . "\nتا ربات ادمین نباشد، عضویت کاربران درست بررسی نمی‌شود.");
        return "⚠️ <b>روشن کردن عضویت اجباری</b>\n\nکاربرانی که عضو @" . htmlspecialchars($jl, ENT_QUOTES, 'UTF-8') . " نیستند تا عضو نشوند نمی‌توانند از ربات استفاده کنند.\n{$line}\nروشن شود؟";
    }
    return '';
}

/** نسخه 2.4.6: محدودکننده تکرار هشدار — true یعنی اجازه ارسال */
function botAlertThrottle($sig, $sec)
{
    $f = __DIR__ . '/cron/alerts.json';
    $h = @fopen($f, 'c+');
    if (!$h) {
        return true;
    }
    @flock($h, LOCK_EX);
    $d = json_decode(strval(stream_get_contents($h)) ?: '[]', true);
    if (!is_array($d)) {
        $d = [];
    }
    $k = md5(strval($sig));
    $now = time();
    if (!empty($d[$k]) && ($now - intval($d[$k])) < intval($sec)) {
        @flock($h, LOCK_UN);
        fclose($h);
        return false;
    }
    $d[$k] = $now;
    foreach ($d as $kk => $tt) {
        if ($now - intval($tt) > 172800) {
            unset($d[$kk]);
        }
    }
    ftruncate($h, 0);
    rewind($h);
    fwrite($h, json_encode($d));
    fflush($h);
    @flock($h, LOCK_UN);
    fclose($h);
    return true;
}

/** نسخه 2.4.6: هشدار فنی به کانال با محدودیت تکرار */
function botTechAlert($sig, $text, $throttle = 1800)
{
    static $busy = false;
    if ($busy) {
        return false;
    }
    $busy = true;
    $sent = false;
    try {
        if (botAlertThrottle($sig, $throttle) && function_exists('sendChannelReport')) {
            sendChannelReport('rpt_tech_error', $text);
            $sent = true;
        }
    } catch (Throwable $e) {
    }
    $busy = false;
    return $sent;
}

/** نسخه 2.4.6: وضعیت اتصال پنل + هشدار قطع (بعد از ۲ خطای پیاپی) و وصل شدن دوباره */
function botPanelHealthMark($name, $ok, $err = '')
{
    $name = strval($name);
    if ($name === '') {
        return;
    }
    $f = __DIR__ . '/cron/panel_health.json';
    $d = json_decode(strval(@file_get_contents($f)), true);
    if (!is_array($d)) {
        $d = [];
    }
    $s = is_array($d[$name] ?? null) ? $d[$name] : [];
    $now = time();
    $hn = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    if ($ok) {
        if (($s['ok'] ?? null) === false && !empty($s['alerted']) && function_exists('sendChannelReport')) {
            $mins = max(1, intval(($now - intval($s['since'] ?? $now)) / 60));
            sendChannelReport('rpt_tech_error', "✅ <b>پنل دوباره وصل شد</b>\n\n🖥 پنل: <b>{$hn}</b>\n⏱ مدت قطعی: حدود {$mins} دقیقه");
        }
        if (($s['ok'] ?? null) !== true || ($now - intval($s['checked'] ?? 0)) > 600) {
            $d[$name] = ['ok' => true, 'since' => (($s['ok'] ?? null) === true ? intval($s['since'] ?? $now) : $now), 'checked' => $now];
            @file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
        return;
    }
    if (($s['ok'] ?? null) !== false) {
        $s = ['ok' => false, 'since' => $now, 'fails' => 0, 'alerted' => 0];
    }
    $s['fails'] = intval($s['fails'] ?? 0) + 1;
    $s['err'] = mb_substr(strval($err), 0, 300);
    $s['checked'] = $now;
    if ($s['fails'] >= 2 && ($now - intval($s['alerted'] ?? 0)) > 1800 && function_exists('sendChannelReport')) {
        $s['alerted'] = $now;
        $e = strval($err);
        if (preg_match('/password|incorrect|401|unauthor/i', $e)) {
            $cause = 'ورود ناموفق (نام کاربری یا رمز پنل اشتباه است)';
        } elseif (stripos($e, 'net:') === 0 || preg_match('/timed out|resolve|connect|ssl/i', $e)) {
            $cause = 'ارتباط برقرار نشد (قطعی شبکه یا خاموش بودن سرور پنل)';
        } else {
            $cause = 'پاسخ نامعتبر از API پنل';
        }
        sendChannelReport('rpt_tech_error', "🚨 <b>پنل در دسترس نیست</b>\n\n🖥 پنل: <b>{$hn}</b>\n📝 علت: {$cause}\n<code>" . htmlspecialchars(mb_substr($e, 0, 200), ENT_QUOTES, 'UTF-8') . "</code>\n\nساخت و تمدید سرویس روی این پنل انجام نمی‌شود. وقتی وصل شد خبر می‌دهم.");
    }
    $d[$name] = $s;
    @file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/** v2.6.211: safely coerce any API field (string/int/array/null) to a display-safe string, to avoid "Array to string conversion" warnings when panel APIs change response shape */
function botSafeStr($v, $fallback = '')
{
    if (is_string($v) || is_numeric($v)) {
        return strval($v);
    }
    if (is_array($v)) {
        foreach ($v as $item) {
            if (is_string($item) && $item !== '') {
                return $item;
            }
        }
        return $fallback;
    }
    return $fallback;
}

/** v2.6.210: prune lines older than N days from an error_log file (date-based, run once/day by smart cron) */
function pruneLogOlderThanDays($path, $days = 3)
{
    if (!is_file($path)) {
        return false;
    }
    $size = @filesize($path);
    if ($size === false || $size <= 0) {
        return false;
    }
    $h = @fopen($path, 'rb');
    if (!$h) {
        return false;
    }
    $cutoff = time() - (max(1, intval($days)) * 86400);
    $keep_lines = [];
    $keep_current = true;
    while (($ln = fgets($h)) !== false) {
        if (preg_match('/^\[([^\]]+)\]/', $ln, $m)) {
            $ts = @strtotime($m[1]);
            $keep_current = (!$ts || $ts >= $cutoff);
        }
        if ($keep_current) {
            $keep_lines[] = $ln;
        }
    }
    fclose($h);
    $tmp = $path . '.tmp_prune';
    $written = @file_put_contents($tmp, implode('', $keep_lines));
    if ($written === false) {
        @unlink($tmp);
        return false;
    }
    return @rename($tmp, $path);
}

/** v2.4.6: 24h log stats (error/warn counts) */
function botLogStats($path)
{
    $out = ['size' => 0, 'err' => 0, 'warn' => 0];
    if (!is_file($path)) {
        return $out;
    }
    $out['size'] = intval(@filesize($path));
    $h = @fopen($path, 'rb');
    if (!$h) {
        return $out;
    }
    $len = 1500000;
    if ($out['size'] > $len) {
        fseek($h, -$len, SEEK_END);
    }
    $buf = strval(stream_get_contents($h));
    fclose($h);
    $since = time() - 86400;
    foreach (explode("\n", $buf) as $ln) {
        if (!preg_match('/^\[([^\]]+)\]/', $ln, $m)) {
            continue;
        }
        $ts = @strtotime($m[1]);
        if (!$ts || $ts < $since) {
            continue;
        }
        if (stripos($ln, '[ERROR]') !== false || stripos($ln, 'fatal') !== false) {
            $out['err']++;
        } elseif (stripos($ln, 'warn') !== false) {
            $out['warn']++;
        }
    }
    return $out;
}

/** نسخه 2.6.154: متن خطوط خطا (نه فقط شمارش) برای دکمه «جزئیات خطاها» در سلامت ربات - حداکثر $limit خط آخر، 24 ساعت اخیر */
function botLogErrorSample($path, $limit = 5)
{
    $out = [];
    if (!is_file($path)) {
        return $out;
    }
    $size = intval(@filesize($path));
    $h = @fopen($path, 'rb');
    if (!$h) {
        return $out;
    }
    $len = 1500000;
    if ($size > $len) {
        fseek($h, -$len, SEEK_END);
    }
    $buf = strval(stream_get_contents($h));
    fclose($h);
    $since = time() - 86400;
    foreach (explode("\n", $buf) as $ln) {
        if (!preg_match('/^\[([^\]]+)\]/', $ln, $m)) {
            continue;
        }
        $ts = @strtotime($m[1]);
        if (!$ts || $ts < $since) {
            continue;
        }
        if (stripos($ln, '[ERROR]') !== false || stripos($ln, 'fatal') !== false) {
            $out[] = trim($ln);
        }
    }
    if (count($out) > $limit) {
        $out = array_slice($out, -$limit);
    }
    return $out;
}

function botFmtSize($b)
{
    $b = intval($b);
    if ($b >= 1048576) {
        return round($b / 1048576, 1) . ' MB';
    }
    if ($b >= 1024) {
        return round($b / 1024) . ' KB';
    }
    return $b . ' B';
}

function botAgoText($ts)
{
    $ts = intval($ts);
    if ($ts <= 0) {
        return 'ثبت نشده';
    }
    $a = max(0, time() - $ts);
    if ($a < 120) {
        return $a . ' ثانیه پیش';
    }
    if ($a < 7200) {
        return intval($a / 60) . ' دقیقه پیش';
    }
    if ($a < 172800) {
        return intval($a / 3600) . ' ساعت پیش';
    }
    return intval($a / 86400) . ' روز پیش';
}

/** نسخه 2.4.6: صفحه سلامت ربات */
/** نسخه 2.6.30: وب‌هوک تلگرام + وضعیت تنظیم‌های ربات (بدون اطلاعات سرور و دیتابیس) */
function botHealthExtraSection()
{
    $t = '';
    // وب‌هوک تلگرام
    $t .= "\n🌐 <b>وب‌هوک تلگرام</b>\n";
    try {
        $w = telegram('getWebhookInfo', []);
        $wr = (is_array($w) && !empty($w['ok']) && is_array($w['result'] ?? null)) ? $w['result'] : null;
        if ($wr === null) {
            $t .= "• ⚠️ اطلاعات وب‌هوک دریافت نشد\n";
        } else {
            $url = strval($wr['url'] ?? '');
            $pend = intval($wr['pending_update_count'] ?? 0);
            $t .= "• وضعیت: " . ($url !== '' ? '🟢 تنظیم شده' : '🔴 تنظیم نشده') . " | صف: " . ($pend > 100 ? '🔴 ' : ($pend > 20 ? '🟡 ' : '🟢 ')) . number_format($pend) . "\n";
            // نسخه 2.6.98: خط «آخرین خطا» حذف شد (طبق درخواست کاربر)
        }
    } catch (Throwable $e) {
        $t .= "• ⚠️ خطا در بررسی وب‌هوک\n";
    }

    // تنظیم‌های ربات
    $t .= "\n⚙️ <b>تنظیم‌های ربات</b>\n";
    try {
        $st = select("setting", "*", null, null, "select");
        $fv = function ($col, $def) use ($st) {
            return function_exists('botFeatureValue') ? botFeatureValue($st, $col, $def) : $def;
        };
        $t .= "• ربات: " . ($fv('Bot_Status', '1') === '1' ? '🟢 روشن' : '🔴 خاموش برای کاربران') . "\n";
        $t .= "• خرید سرویس: " . ($fv('status_buy', '1') === '1' ? '🟢 باز' : '🔴 بسته') . " | تمدید: " . ($fv('status_extend', '1') === '1' ? '🟢 باز' : '🔴 بسته') . " | واریز: " . ($fv('status_deposit', '1') === '1' ? '🟢 باز' : '🔴 بسته') . "\n";
        // عضویت اجباری
        if ($fv('force_channel', '1') === '1') {
            $chs = select("channels", "*");
            $lnk = is_array($chs) ? trim(strval($chs['link'] ?? '')) : '';
            $t .= "• عضویت اجباری: " . ($lnk !== '' ? '🟢 روشن (' . htmlspecialchars($lnk, ENT_QUOTES, 'UTF-8') . ')' : '🟡 روشن ولی کانالی تنظیم نشده') . "\n";
        } else {
            $t .= "• عضویت اجباری: ⚪️ خاموش\n";
        }
    } catch (Throwable $e) {
    }
    // کرون هوشمند: کدام اخطارها روشن است
    if (function_exists('smartCronFlag')) {
        $on = [];
        foreach (['smart_warn_volume' => 'حجم', 'smart_warn_time' => 'زمان', 'smart_warn_expired' => 'اتمام', 'smart_emergency' => 'تمدید اضطراری', 'smart_clean_missing' => 'حذف فاکتور غایب', 'smart_reseller_warn' => 'Reseller'] as $k => $lab) {
            if (smartCronFlag($k, '0')) {
                $on[] = $lab;
            }
        }
        $t .= "• کارهای کرون هوشمند: " . ($on ? '🟢 ' . implode('، ', $on) : '⚪️ همه خاموش') . "\n";
    }
    // بک‌آپ خودکار
    if (function_exists('getPaySettingValue')) {
        $bk_on = getPaySettingValue('backup_cron_enabled', '0') === '1';
        if ($bk_on) {
            $h = function_exists('getBackupCronHours') ? intval(getBackupCronHours()) : 24;
            $to = [];
            if (getPaySettingValue('backup_send_admin', '0') === '1') {
                $to[] = 'ادمین';
            }
            if (getPaySettingValue('backup_send_channel', '0') === '1') {
                $to[] = 'کانال';
            }
            $t .= "• بک‌آپ خودکار: 🟢 هر {$h} ساعت" . ($to ? ' → ' . implode(' و ', $to) : ' — 🟡 مقصد ارسال انتخاب نشده') . "\n";
        } else {
            $t .= "• بک‌آپ خودکار: ⚪️ خاموش\n";
        }
    }
    // یادآوری کرون
    $iss = function_exists('botCronReminderIssues') ? botCronReminderIssues() : [];
    $t .= "• یادآوری کرون: " . (count($iss) === 0 ? '🟢 مشکلی نیست' : '🔴 ' . count($iss) . ' مورد نیاز به رسیدگی') . "\n";
    return $t;
}

function botHealthPage($note = '')
{
    $dir = __DIR__ . '/cron';
    $t = ($note !== '' ? $note . "\n\n" : '') . "🩺 <b>سلامت ربات</b>\n";
    // پنل‌ها
    $t .= "\n🖥 <b>پنل‌ها</b>\n";
    $ph = json_decode(strval(@file_get_contents($dir . '/panel_health.json')), true);
    $ph = is_array($ph) ? $ph : [];
    $panels = select("marzban_panel", "name_panel", null, null, "fetchAll");
    if (!is_array($panels) || !$panels) {
        $t .= "• پنلی ثبت نشده\n";
    } else {
        foreach ($panels as $pr) {
            $n = strval(is_array($pr) ? ($pr['name_panel'] ?? '') : $pr);
            $st = $ph[$n] ?? null;
            $hn = htmlspecialchars($n, ENT_QUOTES, 'UTF-8');
            if (!is_array($st)) {
                $t .= "• {$hn}: ℹ️ هنوز بررسی نشده\n";
            } elseif (!empty($st['ok'])) {
                $t .= "• {$hn}: 🟢 وصل (آخرین ورود موفق " . botAgoText($st['checked'] ?? 0) . ")\n";
            } else {
                $t .= "• {$hn}: 🔴 قطع از " . botAgoText($st['since'] ?? 0) . "\n";
            }
        }
    }
    // کرون‌ها
    $sc = intval(@file_get_contents($dir . '/smart_cron.last'));
    $cc = intval(@file_get_contents($dir . '/croncard.last'));
    $bk = intval(@file_get_contents($dir . '/backup.last'));
    $t .= "\n⏱ <b>کرون‌ها</b>\n";
    $t .= "• کرون هوشمند: " . ($sc > 0 && time() - $sc <= 7200 ? '🟢 ' : '🔴 ') . botAgoText($sc) . "\n";
    $auto = function_exists('isAutomaticCartConfirmEnabled') ? isAutomaticCartConfirmEnabled() : false;
    $t .= "• تأیید خودکار رسید: " . ($auto ? (($cc > 0 && time() - $cc <= 1800 ? '🟢 ' : '🔴 ') . botAgoText($cc)) : '⚪️ خاموش') . "\n";
    $bk_on = function_exists('getPaySettingValue') && getPaySettingValue('backup_cron_enabled', '0') === '1';
    $__bk_ok = true;
    if ($bk_on) {
        $__bh = function_exists('getBackupCronHours') ? max(1, intval(getBackupCronHours())) : 24;
        $__bk_ok = $bk > 0 && (time() - $bk) <= intval($__bh * 3600 * 1.5) + 1800;
    }
    $t .= "• آخرین بکاپ موفق: " . ($bk_on ? ($__bk_ok ? '🟢 ' : '🔴 ') : '') . botAgoText($bk) . ($bk_on ? '' : ' (بکاپ خودکار خاموش)') . "\n";
    // نسخه 2.6.78: وضعیت کرون صف ارسال همگانی (قبلاً از مسیر وبهوک نصب میشد؛ حذف شد، حالا باید دستی نصب شود)
    $sm = intval(@file_get_contents($dir . '/sendmessage.last'));
    $t .= "• کرون صف ارسال همگانی: " . ($sm > 0 && time() - $sm <= 300 ? '🟢 ' . botAgoText($sm) : ($sm > 0 ? '🔴 ' . botAgoText($sm) : '⚠️ هرگز اجرا نشده — باید دستی در crontab اضافه شود (راهنما در README)')) . "\n";
    $t .= "• پیام همگانی: " . (is_file($dir . '/info') ? '📨 در حال ارسال' : '—') . "\n";
    // نسخه 2.6.27: وب‌هوک تلگرام، دیتابیس و سرور
    $t .= botHealthExtraSection();
    // کانال گزارش
    $st = select("setting", "*", null, null, "select");
    $rc = is_array($st) ? trim(strval($st['Channel_Report'] ?? '')) : '';
    if ($rc === '' || $rc === '0') {
        $t .= "\n📣 کانال گزارش: ❌ تنظیم نشده\n";
    } else {
        // نسخه 2.6.30: بررسی دسترسی واقعی ربات به کانال + تعداد گزارش‌های روشن
        $__gc = telegram('getChat', ['chat_id' => $rc]);
        $__acc = is_array($__gc) && !empty($__gc['ok']);
        $__on = 0;
        $__all = 0;
        if (function_exists('reportChannelTypes') && function_exists('isReportChannelEnabled')) {
            foreach (array_keys(reportChannelTypes()) as $__rk) {
                $__all++;
                if (isReportChannelEnabled($__rk)) {
                    $__on++;
                }
            }
        }
        $t .= "\n📣 کانال گزارش: " . ($__acc ? '🟢 ربات دسترسی دارد' : '🔴 ربات به کانال دسترسی ندارد') . ($__all > 0 ? " | {$__on} از {$__all} گزارش روشن" : '') . "\n";
    }
    // لاگ
    $l1 = botLogStats(__DIR__ . '/error_log');
    $l2 = botLogStats($dir . '/error_log');
    $t .= "\n📄 <b>لاگ خطا (۲۴ ساعت اخیر)</b>\n";
    $t .= "• خطا: <b>" . number_format($l1['err'] + $l2['err']) . "</b> | هشدار: <b>" . number_format($l1['warn'] + $l2['warn']) . "</b>\n";
    $t .= "• حجم: ربات " . botFmtSize($l1['size']) . " | کرون " . botFmtSize($l2['size']) . " (بالای ۵ مگ خودکار جابه‌جا می‌شود)";
    $__err_total = $l1['err'] + $l2['err'];
    $__kb_rows = [];
    if ($__err_total > 0) {
        $__kb_rows[] = [['text' => '🔎 جزئیات خطاها', 'callback_data' => 'bothealth_errdetail']];
    }
    $__kb_rows[] = [['text' => '📄 ۵۰ خط آخر لاگ', 'callback_data' => 'bothealth_log'], ['text' => '🔄 بروزرسانی', 'callback_data' => 'bothealth']];
    $kb = json_encode(['inline_keyboard' => $__kb_rows], JSON_UNESCAPED_UNICODE);
    return [$t, $kb];
}

/** نسخه 2.4.6: فایل متنی آخرین خطوط لاگ (توکن‌ها حذف می‌شوند) */
function botLogTailFile($lines = 50)
{
    $parts = [];
    foreach (['ربات' => __DIR__ . '/error_log', 'کرون' => __DIR__ . '/cron/error_log'] as $lab => $path) {
        if (!is_file($path) || @filesize($path) === 0) {
            continue;
        }
        $h = @fopen($path, 'rb');
        if (!$h) {
            continue;
        }
        $sz = intval(@filesize($path));
        if ($sz > 200000) {
            fseek($h, -200000, SEEK_END);
        }
        $buf = strval(stream_get_contents($h));
        fclose($h);
        $arr = array_values(array_filter(explode("\n", $buf), 'strlen'));
        $n = ($lab === 'ربات') ? intval($lines) : 20;
        $parts[] = "===== {$lab} ({$path}) =====\n" . implode("\n", array_slice($arr, -$n));
    }
    if (!$parts) {
        return '';
    }
    $txt = implode("\n\n", $parts);
    $txt = preg_replace('/\d{6,12}:[A-Za-z0-9_-]{30,}/', '[TOKEN]', $txt);
    $txt = preg_replace('/(password|passwd|secret)(["\']?\s*[:=]\s*)["\']?[^\s"\',}]+/i', '$1$2[HIDDEN]', $txt);
    $f = rtrim(sys_get_temp_dir(), '/') . '/bot_log_' . time() . '_' . mt_rand(1000, 9999) . '.txt';
    if (@file_put_contents($f, $txt) === false) {
        return '';
    }
    return $f;
}

/** نسخه 2.5.0: کد محصول پیشنهادی (PaySetting: featured_product) */
/** نسخه 2.6.68: راهنمای ⭐ و 🔥 زیر متن لیست محصولات (فقط اگر در لیست باشند) */
function botProductLegend()
{
    $p = [];
    if (function_exists('botFeaturedProductCode') && botFeaturedProductCode() !== '') {
        $p[] = '⭐ پیشنهاد ما';
    }
    if (function_exists('botBestSellerName') && botBestSellerName() !== '') {
        $p[] = '🔥 پرفروشترین ۳۰ روز اخیر';
    }
    $legend = $p ? "\n\n" . implode(' | ', $p) : '';
    // نسخه 2.6.104: راهنمای پکیج تخفیف شارژ کیف پول زیر لیست محصولات (فقط اگر پکیج تعریف شده باشد)
    $pkgs = function_exists('getBalancePackages') ? getBalancePackages() : [];
    if (is_array($pkgs) && !empty($pkgs)) {
        $legend .= "\n\n💡 برای تخفیف، پکیج شارژ کیف پول تهیه کنید";
    }
    return $legend;
}

function botFeaturedProductCode()
{
    static $v = null;
    if ($v === null) {
        $v = function_exists('getPaySettingValue') ? trim(strval(getPaySettingValue('featured_product', ''))) : '';
    }
    return $v;
}

/** نسخه 2.5.0: لینک‌های برنامه اتصال */
function botGuideApps()
{
    return [
        'android' => ['title' => '📱 اندروید', 'apps' => [
            ['Happ (گوگل پلی)', 'https://play.google.com/store/apps/details?id=com.happproxy'],
            ['Happ (دانلود مستقیم APK)', 'https://github.com/Happ-proxy/happ-android/releases/latest/download/Happ.apk'],
        ]],
        'ios' => ['title' => '🍏 آیفون / آیپد', 'apps' => [
            ['Happ (اپ استور)', 'https://apps.apple.com/us/app/happ-proxy-utility/id6504287215'],
            ['Streisand (اپ استور)', 'https://apps.apple.com/us/app/streisand/id6450534064'],
        ]],
        'win' => ['title' => '💻 ویندوز', 'apps' => [
            ['Happ (ویندوز ۶۴ بیتی)', 'https://github.com/Happ-proxy/happ-desktop/releases/latest/download/setup-Happ.x64.exe'],
        ]],
        'mac' => ['title' => '🖥 مک', 'apps' => [
            ['Happ (اپ استور)', 'https://apps.apple.com/us/app/happ-proxy-utility/id6504287215'],
            ['Happ (فایل dmg)', 'https://github.com/Happ-proxy/happ-desktop/releases/latest/download/Happ.macOS.universal.dmg'],
        ]],
    ];
}

/** نسخه 2.5.0: صفحه راهنمای اتصال — $os خالی = انتخاب سیستم‌عامل */
function botGuidePage($os = '')
{
    $apps = botGuideApps();
    if (!isset($apps[$os])) {
        $t = "📖 <b>راهنمای اتصال</b>\n━━━━━━━━━━\n\nسیستم‌عامل دستگاهتان را انتخاب کنید تا برنامه مناسب و مراحل اتصال را ببینید 👇";
        $kb = [
            [['text' => $apps['android']['title'], 'callback_data' => 'guide_android'], ['text' => $apps['ios']['title'], 'callback_data' => 'guide_ios']],
            [['text' => $apps['win']['title'], 'callback_data' => 'guide_win'], ['text' => $apps['mac']['title'], 'callback_data' => 'guide_mac']],
            [['text' => '🛍 سرویس‌های من', 'callback_data' => 'backorder']],
        ];
        return [$t, json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE)];
    }
    $a = $apps[$os];
    $names = ($os === 'ios') ? '<b>Happ</b> یا <b>Streisand</b>' : '<b>Happ</b>';
    $t = "📖 <b>راهنمای اتصال — {$a['title']}</b>\n━━━━━━━━━━\n\n"
        . "<b>۱. نصب برنامه</b>\nبرنامه {$names} را از دکمه‌های زیر نصب کنید.\n\n"
        . "<b>۲. کپی لینک اشتراک</b>\nاز پیام ساخت سرویس یا «🛍 سرویس‌های من» ← سرویس ← «لینک اشتراک»، روی لینک بزنید تا کپی شود.\n\n"
        . "<b>۳. اضافه کردن به برنامه</b>\n"
        . "<blockquote>• <b>روش اول (کپی):</b> برنامه را باز کنید، دکمه <b>+</b> بالای صفحه را بزنید و «<b>افزودن از کلیپ‌بورد</b>» (Import from Clipboard) را انتخاب کنید.\n"
        . "• <b>روش دوم (اسکن):</b> در سرویس‌های من «📷 QR Code» را بگیرید؛ در برنامه دکمه <b>+</b> ← «<b>اسکن QR</b>» را بزنید و کد را اسکن کنید.</blockquote>\n\n"
        . "<b>۴. اتصال</b>\nسرور اضافه‌شده را انتخاب کنید و دکمه اتصال را بزنید. اولین بار اجازه VPN را تأیید کنید ✅\n\n"
        . "💡 اگر وصل نشد، در برنامه «بروزرسانی اشتراک» (Update) را بزنید یا با پشتیبانی تماس بگیرید.";
    $kb = [];
    foreach ($a['apps'] as $ap) {
        $kb[] = [['text' => '⬇️ ' . $ap[0], 'url' => $ap[1]]];
    }
    $kb[] = [['text' => '🔙 انتخاب سیستم‌عامل دیگر', 'callback_data' => 'guide_menu_e'], ['text' => '🛍 سرویس‌های من', 'callback_data' => 'backorder']];
    return [$t, json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE)];
}

/** نسخه 2.5.0: خط خلاصه بالای منوی ادمین */
function botAdminDashLine()
{
    try {
        $tz = new DateTimeZone('Asia/Tehran');
        $d0 = (new DateTime('now', $tz))->setTime(0, 0, 0)->getTimestamp() - 1;
        $sd = function_exists('salesLedgerSum') ? salesLedgerSum($d0) : ['cnt' => 0, 'sum' => 0];
        $wait = botAdmCount("SELECT COUNT(*) FROM Payment_report WHERE payment_Status = 'waiting'");
        $ph = json_decode(strval(@file_get_contents(__DIR__ . '/cron/panel_health.json')), true);
        $g = 0;
        $r = 0;
        if (is_array($ph)) {
            foreach ($ph as $st) {
                if (is_array($st) && !empty($st['ok'])) {
                    $g++;
                } elseif (is_array($st)) {
                    $r++;
                }
            }
        }
        $pl = ($g + $r) > 0 ? ("🖥 پنل: {$g}🟢" . ($r > 0 ? " {$r}🔴" : '')) : '';
        return "\n\n📊 <b>امروز:</b> " . number_format(intval($sd['cnt'] ?? 0)) . " فروش (" . number_format(intval($sd['sum'] ?? 0)) . " تومان)"
            . " | 🧾 " . number_format($wait) . " رسید در انتظار" . ($pl !== '' ? " | {$pl}" : '');
    } catch (Throwable $e) {
        return '';
    }
}

/** نسخه 2.5.4: خط محصول پیشنهادی در صفحه فروشگاه */
function botFeaturedProductLine()
{
    $c = function_exists('botFeaturedProductCode') ? botFeaturedProductCode() : '';
    if ($c === '') {
        return "⭐ محصول پیشنهادی: —\n";
    }
    $p = function_exists('shopGetProductByCode') ? shopGetProductByCode($c) : null;
    if (!is_array($p)) {
        return "⭐ محصول پیشنهادی: ⚠️ محصول حذف شده\n";
    }
    return "⭐ محصول پیشنهادی: <b>" . htmlspecialchars(strval($p['name_product'] ?? ''), ENT_QUOTES, 'UTF-8') . "</b>\n";
}

/** نسخه 2.6.103: راهنمای پکیج تخفیف شارژ کیف پول - فقط اگر حداقل یک پکیج فعال تعریف شده باشد */
function botBalancePackageHintLine()
{
    $list = function_exists('getBalancePackages') ? getBalancePackages() : [];
    if (!is_array($list) || empty($list)) {
        return '';
    }
    return "💡 برای تخفیف، پکیج شارژ کیف پول تهیه کنید\n";
}

/** نسخه 2.6.75: خط پرفروشترین ۳۰ روز اخیر در صفحه فروشگاه (زیر محصول پیشنهادی) */
function botBestSellerLine()
{
    $n = function_exists('botBestSellerName') ? botBestSellerName() : '';
    if ($n === '') {
        return "🔥 پرفروشترین (۳۰ روز اخیر): —\n";
    }
    return "🔥 پرفروشترین (۳۰ روز اخیر): <b>" . htmlspecialchars($n, ENT_QUOTES, 'UTF-8') . "</b>\n";
}

function botWorstSellerLine()
{
    $n = function_exists('botWorstSellerName') ? botWorstSellerName() : '';
    if ($n === '') {
        return '';
    }
    return "📉 کمترین فروش (۳۰ روز اخیر): <b>" . htmlspecialchars($n, ENT_QUOTES, 'UTF-8') . "</b>\n";
}

/** نسخه 2.5.4: پیام خوش‌آمد سه‌قدمی (کاربر جدید؛ با یا بدون لینک دعوت) */
function botSendWelcome($uid)
{
    global $setting, $admin_ids;
    if (in_array(strval($uid), array_map('strval', (array)$admin_ids), true)) {
        return;
    }
    $wk = [];
    $ut_on = !(is_array($setting) && isset($setting['status_usertest']) && strval($setting['status_usertest']) === '0');
    if ($ut_on) {
        $wk[] = [['text' => '🔑 دریافت اکانت تست رایگان', 'callback_data' => 'goto_usertest']];
    }
    $wk[] = [['text' => '🛒 خرید اشتراک', 'callback_data' => 'buy_fromtest']];
    $wk[] = [['text' => '📖 راهنمای اتصال', 'callback_data' => 'guide_menu']];
    sendmessage($uid, "👋 <b>خوش آمدید!</b>\n━━━━━━━━━━\n\nشروع در ۳ قدم:\n\n"
        . ($ut_on ? "1️⃣ یک <b>اکانت تست رایگان</b> بگیرید و کیفیت را امتحان کنید\n" : "1️⃣ پلن‌ها را از «خرید اشتراک» ببینید\n")
        . "2️⃣ <b>پلن مناسب</b> خود را انتخاب و خرید کنید\n3️⃣ با <b>راهنمای اتصال</b> در کمتر از یک دقیقه وصل شوید ✅",
        json_encode(['inline_keyboard' => $wk], JSON_UNESCAPED_UNICODE), 'HTML');
}

/* نسخه 2.5.4: تابع‌های قدیمی پنل وایرگارد/مرزنشین که در این نسخه وجود ندارند؛
   بهجای کرش (Fatal) خطای قابل فهم برمی‌گردانند. */
if (!function_exists('get_userwg')) {
    function get_userwg($username = '', $panel = '')
    {
        if (function_exists('botTechAlert')) {
            botTechAlert('missing:get_userwg', "⚠️ <b>نوع پنل پشتیبانی نمی‌شود</b>\n\nبرای پنل <code>" . htmlspecialchars(strval($panel), ENT_QUOTES, 'UTF-8') . "</code> تابع وایرگارد در ربات وجود ندارد.", 86400);
        }
        return ['status' => 'Unsuccessful', 'msg' => 'این نوع پنل در این نسخه ربات پشتیبانی نمی‌شود', 'error' => 'unsupported_panel'];
    }
}
if (!function_exists('getuserm')) {
    function getuserm($username = '', $panel = '')
    {
        return ['status' => 'Unsuccessful', 'msg' => 'این نوع پنل در این نسخه ربات پشتیبانی نمی‌شود', 'error' => 'unsupported_panel'];
    }
}
if (!function_exists('token_panelm')) {
    function token_panelm($url = '', $user = '', $pass = '')
    {
        return ['error' => 'unsupported_panel', 'detail' => 'این نوع پنل در این نسخه ربات پشتیبانی نمی‌شود', 'access_token' => null];
    }
}

/** نسخه 2.5.7: اگر از دکمه شیشه‌ای آمده، همان پیام ویرایش شود؛ وگرنه (یا اگر ویرایش نشد) پیام جدید */
function botShowMsg($chat, $text, $kb, $pm = 'HTML')
{
    global $datain, $message_id, $update;
    $is_text_msg = isset($update['callback_query']['message']['text']);
    if (!empty($datain) && !empty($message_id) && $is_text_msg && (is_string($kb) || $kb === null) && (is_null($kb) || strpos(strval($kb), 'inline_keyboard') !== false)) {
        $r = Editmessagetext($chat, $message_id, $text, $kb, $pm);
        if (is_array($r) && (!empty($r['ok']) || stripos(strval($r['description'] ?? ''), 'not modified') !== false)) {
            return $r;
        }
    }
    return sendmessage($chat, $text, $kb, $pm);
}

function adminUsertestPanel()
{
    global $pdo;
    $time = '-';
    $vol = '-';
    $lim = '-';
    try {
        $st = $pdo->query("SELECT time_usertest, val_usertest, limit_usertest_all FROM setting LIMIT 1");
        $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : null;
        if ($row) {
            $time = strval($row['time_usertest'] ?? '-');
            $vol = strval($row['val_usertest'] ?? '-');
            $lim = strval($row['limit_usertest_all'] ?? '-');
        }
    } catch (Throwable $e) {}
    $__ut_on = true;
    try {
        $__ut_st = select("setting", "*");
        if (is_array($__ut_st) && isset($__ut_st['status_usertest']) && strval($__ut_st['status_usertest']) === '0') {
            $__ut_on = false;
        }
    } catch (Throwable $e) {}
    $text = "🧪 <b>تنظیمات اکانت تست</b>\n\n"
        . "🔌 وضعیت: <b>" . ($__ut_on ? '✅ روشن' : '❌ خاموش') . "</b>\n"
        . "⏱ زمان: <b>{$time}</b> ساعت\n"
        . "📊 حجم: <b>{$vol}</b> مگابایت\n"
        . "🔢 سقف تست برای هر کاربر: <b>{$lim}</b>\n\n"
        . "برای تغییر، گزینه را بزنید:";
    $kb = json_encode([
        'inline_keyboard' => [
            [
                ['text' => ($__ut_on ? '❌ خاموش کردن اکانت تست' : '✅ روشن کردن اکانت تست'), 'callback_data' => 'adm_ut_toggle'],
            ],
            [
                ['text' => "⏱ زمان ({$time}س)", 'callback_data' => 'adm_ut_time'],
                ['text' => "📊 حجم ({$vol}MB)", 'callback_data' => 'adm_ut_vol'],
            ],
            [
                ['text' => "🔢 سقف همه ({$lim})", 'callback_data' => 'adm_ut_limit'],
                ['text' => '👤 سهمیه یک کاربر', 'callback_data' => 'adm_ut_user'],
            ],
            [
                ['text' => '♻️ ریست سقف تست همه کاربران', 'callback_data' => 'adm_ut_reset'],
            ],
            [
                ['text' => '🔄 بروزرسانی', 'callback_data' => 'adm_ut_panel'],
            ],
            [
                ['text' => '🔙 بازگشت به فروشگاه', 'callback_data' => 'nav_shop'],
            ],
        ],
    ], JSON_UNESCAPED_UNICODE);
    return [$text, $kb];
}


function codesAdminHubText()
{
    global $pdo;
    $n_disc = 0;
    $n_gift = 0;
    try {
        $n_disc = intval($pdo->query("SELECT COUNT(*) FROM DiscountSell")->fetchColumn());
    } catch (Throwable $e) {}
    try {
        $n_gift = intval($pdo->query("SELECT COUNT(*) FROM Discount")->fetchColumn());
    } catch (Throwable $e) {}
    return "🎟 <b>مدیریت کد تخفیف و هدیه</b>\n\n"
        . "🏷 کد تخفیف خرید: <b>{$n_disc}</b> عدد\n"
        . "🎁 کد هدیه (شارژ کیف): <b>{$n_gift}</b> عدد\n\n"
        . "یک بخش را انتخاب کنید:";
}

function codesAdminHubKeyboard()
{
    return json_encode([
        'inline_keyboard' => [
            [
                ['text' => '🏷 کدهای تخفیف', 'callback_data' => 'codes_disc_list'],
                ['text' => '🎁 کدهای هدیه', 'callback_data' => 'codes_gift_list'],
            ],
            [
                ['text' => '🔄 بروزرسانی', 'callback_data' => 'codes_hub'],
            ],
            [
                ['text' => '🔙 بازگشت به فروشگاه', 'callback_data' => 'nav_shop'],
            ],
        ],
    ], JSON_UNESCAPED_UNICODE);
}

function codesDiscountListKeyboard($page = 0)
{
    global $pdo;
    $page = max(0, intval($page));
    $per = 12;
    $offset = $page * $per;
    $rows = [];
    $total = 0;
    try {
        // نسخه 2.6.41: کدهای منقضی قبل از نمایش لیست پاک شوند
        if (function_exists('botPurgeExpiredDiscounts')) {
            botPurgeExpiredDiscounts();
        }
        $total = intval($pdo->query("SELECT COUNT(*) FROM DiscountSell")->fetchColumn());
        $st = $pdo->query(
            "SELECT * FROM DiscountSell ORDER BY codeDiscount ASC LIMIT " . intval($per) . " OFFSET " . intval($offset)
        );
        $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        $rows = [];
    }
    $pages = max(1, (int)ceil(max(1, $total) / $per));
    if ($page >= $pages) {
        $page = $pages - 1;
    }
    $kb = ['inline_keyboard' => []];
    if (!$rows) {
        $kb['inline_keyboard'][] = [['text' => 'هنوز کد تخفیفی ثبت نشده', 'callback_data' => 'codes_noop']];
    } else {
        $kb['inline_keyboard'][] = [
            ['text' => 'استفاده/سقف', 'callback_data' => 'codes_noop'],
            ['text' => 'درصد', 'callback_data' => 'codes_noop'],
            ['text' => 'کد', 'callback_data' => 'codes_noop'],
        ];
        foreach ($rows as $r) {
            $code = strval($r['codeDiscount'] ?? '');
            if ($code === '') {
                continue;
            }
            $price = strval($r['price'] ?? '0');
            $used = strval($r['usedDiscount'] ?? '0');
            $lim = strval($r['limitDiscount'] ?? '0');
            $cb = 'codes_disc_v_' . substr(md5($code), 0, 10);
            // store map via Processing not needed — use base64url short in callback max 64 bytes
            $safe = rawurlencode($code);
            if (strlen('codes_disc_v_' . $safe) > 60) {
                $safe = substr(md5($code), 0, 12);
            }
            $label_code = mb_strlen($code) > 16 ? (mb_substr($code, 0, 14) . '…') : $code;
            // نسخه 2.6.63: کد شخصی (برگشت مشتری)
            if (trim(strval($r['owner_id'] ?? '')) !== '') {
                $label_code = '👤 ' . $label_code;
            }
            if (function_exists('botDiscountExpired') && botDiscountExpired($r)) {
                $label_code = '⌛ ' . $label_code;
            }
            $kb['inline_keyboard'][] = [
                ['text' => "{$used}/{$lim}", 'callback_data' => 'codes_disc_v_' . $safe],
                ['text' => $price . '%', 'callback_data' => 'codes_disc_v_' . $safe],
                ['text' => $label_code, 'callback_data' => 'codes_disc_v_' . $safe],
            ];
        }
    }
    $nav = [];
    if ($page > 0) {
        $nav[] = ['text' => '◀️', 'callback_data' => 'codes_disc_list_' . ($page - 1)];
    }
    if ($page < $pages - 1 && $total > $per) {
        $nav[] = ['text' => '▶️', 'callback_data' => 'codes_disc_list_' . ($page + 1)];
    }
    if ($nav) {
        $kb['inline_keyboard'][] = $nav;
    }
    $kb['inline_keyboard'][] = [['text' => '➕ افزودن کد تخفیف', 'callback_data' => 'codes_disc_add']];
    $kb['inline_keyboard'][] = [
        ['text' => '🔙 بازگشت', 'callback_data' => 'codes_hub'],
        ['text' => '🔄 بروزرسانی', 'callback_data' => 'codes_disc_list'],
    ];
    $text = "🏷 <b>کدهای تخفیف خرید</b>\n"
        . "تعداد: <b>{$total}</b>\n"
        . "صفحه " . ($page + 1) . ( $total > $per ? " از {$pages}" : "" ) . "\n\n"
        . "روی یک کد بزنید تا جزئیات و حذف را ببینید.";
    return [$text, json_encode($kb, JSON_UNESCAPED_UNICODE)];
}

function codesGiftListKeyboard($page = 0)
{
    global $pdo;
    $page = max(0, intval($page));
    $per = 12;
    $offset = $page * $per;
    $rows = [];
    $total = 0;
    try {
        $total = intval($pdo->query("SELECT COUNT(*) FROM Discount")->fetchColumn());
        $st = $pdo->query(
            "SELECT * FROM Discount ORDER BY code ASC LIMIT " . intval($per) . " OFFSET " . intval($offset)
        );
        $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        $rows = [];
    }
    $pages = max(1, (int)ceil(max(1, $total) / $per));
    $kb = ['inline_keyboard' => []];
    if (!$rows) {
        $kb['inline_keyboard'][] = [['text' => 'هنوز کد هدیه‌ای ثبت نشده', 'callback_data' => 'codes_noop']];
    } else {
        $kb['inline_keyboard'][] = [
            ['text' => 'مبلغ (تومان)', 'callback_data' => 'codes_noop'],
            ['text' => 'کد', 'callback_data' => 'codes_noop'],
        ];
        foreach ($rows as $r) {
            $code = strval($r['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $price = number_format(intval($r['price'] ?? 0));
            $safe = rawurlencode($code);
            if (strlen('codes_gift_v_' . $safe) > 60) {
                $safe = substr(md5($code), 0, 12);
            }
            $label_code = mb_strlen($code) > 18 ? (mb_substr($code, 0, 16) . '…') : $code;
            $kb['inline_keyboard'][] = [
                ['text' => $price, 'callback_data' => 'codes_gift_v_' . $safe],
                ['text' => $label_code, 'callback_data' => 'codes_gift_v_' . $safe],
            ];
        }
    }
    $nav = [];
    if ($page > 0) {
        $nav[] = ['text' => '◀️', 'callback_data' => 'codes_gift_list_' . ($page - 1)];
    }
    if ($page < $pages - 1 && $total > $per) {
        $nav[] = ['text' => '▶️', 'callback_data' => 'codes_gift_list_' . ($page + 1)];
    }
    if ($nav) {
        $kb['inline_keyboard'][] = $nav;
    }
    $kb['inline_keyboard'][] = [['text' => '➕ افزودن کد هدیه', 'callback_data' => 'codes_gift_add']];
    $kb['inline_keyboard'][] = [
        ['text' => '🔙 بازگشت', 'callback_data' => 'codes_hub'],
        ['text' => '🔄 بروزرسانی', 'callback_data' => 'codes_gift_list'],
    ];
    $text = "🎁 <b>کدهای هدیه (شارژ کیف)</b>\n"
        . "تعداد: <b>{$total}</b>\n"
        . "صفحه " . ($page + 1) . ($total > $per ? " از {$pages}" : "") . "\n\n"
        . "روی یک کد بزنید تا جزئیات و حذف را ببینید.";
    return [$text, json_encode($kb, JSON_UNESCAPED_UNICODE)];
}

function codesResolveDiscountCode($token)
{
    global $pdo;
    $token = strval($token);
    $decoded = rawurldecode($token);
    try {
        $st = $pdo->prepare("SELECT * FROM DiscountSell WHERE codeDiscount = ? LIMIT 1");
        $st->execute([$decoded]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
        // fallback md5 short
        $st = $pdo->query("SELECT * FROM DiscountSell");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $c = strval($r['codeDiscount'] ?? '');
            if (substr(md5($c), 0, 12) === $token || substr(md5($c), 0, 10) === $token) {
                return $r;
            }
        }
    } catch (Throwable $e) {}
    return null;
}

function codesResolveGiftCode($token)
{
    global $pdo;
    $token = strval($token);
    $decoded = rawurldecode($token);
    try {
        $st = $pdo->prepare("SELECT * FROM Discount WHERE code = ? LIMIT 1");
        $st->execute([$decoded]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
        $st = $pdo->query("SELECT * FROM Discount");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $c = strval($r['code'] ?? '');
            if (substr(md5($c), 0, 12) === $token || substr(md5($c), 0, 10) === $token) {
                return $r;
            }
        }
    } catch (Throwable $e) {}
    return null;
}

function codesDiscountDetail($row)
{
    $code = htmlspecialchars(strval($row['codeDiscount'] ?? ''), ENT_QUOTES, 'UTF-8');
    $price = strval($row['price'] ?? '0');
    $used = strval($row['usedDiscount'] ?? '0');
    $lim = strval($row['limitDiscount'] ?? '0');
    $first = strval($row['usefirst'] ?? '0');
    $first_lbl = ($first === '1') ? 'فقط خرید اول' : 'همه خریدها';
    $text = "🏷 <b>جزئیات کد تخفیف</b>\n\n"
        . "کد: <code>{$code}</code>\n"
        . "درصد: <b>{$price}٪</b>\n"
        . "استفاده: <b>{$used}</b> از <b>{$lim}</b>\n"
        . "نوع: {$first_lbl}\n"
        . "⏳ اعتبار: " . (function_exists('botDiscountExpireLabel') ? botDiscountExpireLabel($row) : 'بدون محدودیت زمانی');
    $raw = strval($row['codeDiscount'] ?? '');
    $safe = rawurlencode($raw);
    if (strlen('codes_disc_del_' . $safe) > 60) {
        $safe = substr(md5($raw), 0, 12);
    }
    // نسخه 2.6.41: دکمه تغییر مدت اعتبار
    $safe_x = rawurlencode($raw);
    if (strlen('codes_disc_exp_' . $safe_x) > 60) {
        $safe_x = substr(md5($raw), 0, 12);
    }
    $kb = json_encode([
        'inline_keyboard' => [
            [['text' => '⏳ تغییر مدت اعتبار', 'callback_data' => 'codes_disc_exp_' . $safe_x]],
            [['text' => '🗑 حذف این کد', 'callback_data' => 'codes_disc_del_' . $safe]],
            [['text' => '🔙 لیست کدهای تخفیف', 'callback_data' => 'codes_disc_list']],
        ],
    ], JSON_UNESCAPED_UNICODE);
    return [$text, $kb];
}

function codesGiftDetail($row)
{
    $code = htmlspecialchars(strval($row['code'] ?? ''), ENT_QUOTES, 'UTF-8');
    $price = number_format(intval($row['price'] ?? 0));
    $text = "🎁 <b>جزئیات کد هدیه</b>\n\n"
        . "کد: <code>{$code}</code>\n"
        . "مبلغ شارژ: <b>{$price}</b> تومان";
    $raw = strval($row['code'] ?? '');
    $safe = rawurlencode($raw);
    if (strlen('codes_gift_del_' . $safe) > 60) {
        $safe = substr(md5($raw), 0, 12);
    }
    $kb = json_encode([
        'inline_keyboard' => [
            [['text' => '🗑 حذف این کد', 'callback_data' => 'codes_gift_del_' . $safe]],
            [['text' => '🔙 لیست کدهای هدیه', 'callback_data' => 'codes_gift_list']],
        ],
    ], JSON_UNESCAPED_UNICODE);
    return [$text, $kb];
}


function shopGetAllProducts()
{
    global $pdo;
    try {
        $st = $pdo->query("SELECT * FROM product WHERE (name_product IS NOT NULL AND name_product != '' AND name_product != 'usertest') ORDER BY CAST(Volume_constraint AS UNSIGNED) ASC, CAST(price_product AS UNSIGNED) ASC, id ASC");
        return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function shopGetProductsByLocation($location)
{
    global $pdo;
    $location = strval($location);
    try {
        $st = $pdo->prepare("SELECT * FROM product WHERE Location = ? AND (name_product IS NOT NULL AND name_product != '' AND name_product != 'usertest') ORDER BY CAST(Volume_constraint AS UNSIGNED) ASC, CAST(price_product AS UNSIGNED) ASC, id ASC");
        $st->execute([$location]);
        return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * موقعیت‌های محصول: از خود product + پنل‌های ثبت‌شده
 * @return array list of ['name'=>string,'count'=>int]
 */
function shopGetProductLocations()
{
    global $pdo;
    $map = [];
    try {
        $st = $pdo->query("SELECT Location AS loc, COUNT(*) AS cnt FROM product WHERE (name_product IS NOT NULL AND name_product != '' AND name_product != 'usertest') GROUP BY Location ORDER BY Location ASC");
        $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($rows as $r) {
            $loc = strval($r['loc'] ?? '');
            if ($loc === '') {
                $loc = '(بدون موقعیت)';
            }
            $map[$loc] = intval($r['cnt'] ?? 0);
        }
    } catch (Throwable $e) {
    }
    // پنل‌هایی که هنوز محصول ندارند هم در لیست باشند
    try {
        $st = $pdo->query("SELECT name_panel FROM marzban_panel ORDER BY id ASC");
        $panels = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($panels as $p) {
            $n = strval($p['name_panel'] ?? '');
            if ($n !== '' && !isset($map[$n])) {
                $map[$n] = 0;
            }
        }
    } catch (Throwable $e) {
    }
    $out = [];
    foreach ($map as $name => $cnt) {
        $out[] = ['name' => $name, 'count' => $cnt];
    }
    return $out;
}

function shopLocationKey($location)
{
    return substr(md5(strval($location)), 0, 12);
}

function shopResolveLocationKey($key)
{
    $key = strval($key);
    foreach (shopGetProductLocations() as $item) {
        if (shopLocationKey($item['name']) === $key) {
            return $item['name'];
        }
    }
    // fallback: جستجو در همه محصولات
    foreach (shopGetAllProducts() as $p) {
        $loc = strval($p['Location'] ?? '');
        if ($loc === '') {
            $loc = '(بدون موقعیت)';
        }
        if (shopLocationKey($loc) === $key) {
            return $loc;
        }
    }
    return null;
}

function shopGetProductByCode($code)
{
    global $pdo;
    $code = trim(strval($code));
    if ($code === '') {
        return null;
    }
    try {
        $st = $pdo->prepare("SELECT * FROM product WHERE code_product = ? LIMIT 1");
        $st->execute([$code]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * اگر $location خالی باشد: لیست موقعیت‌ها
 * اگر مقدار داشته باشد: محصولات همان موقعیت
 */
function shopProductListKeyboard($location = null)
{
    $kb = ['inline_keyboard' => []];

    if ($location === null || $location === '') {
        $locs = shopGetProductLocations();
        if (!$locs) {
            $kb['inline_keyboard'][] = [['text' => 'هنوز محصول یا پنلی ثبت نشده', 'callback_data' => 'shop_noop']];
        } else {
            foreach ($locs as $item) {
                $name = strval($item['name']);
                $cnt = intval($item['count']);
                $label = $name;
                if (mb_strlen($label) > 30) {
                    $label = mb_substr($label, 0, 28) . '…';
                }
                $key = shopLocationKey($name);
                $kb['inline_keyboard'][] = [[
                    'text' => "📍 {$label} ({$cnt})",
                    'callback_data' => 'shop_loc_' . $key,
                ]];
            }
        }
        $kb['inline_keyboard'][] = [['text' => '➕ افزودن محصول جدید', 'callback_data' => 'shop_add']];
        $kb['inline_keyboard'][] = [['text' => '🔄 بروزرسانی لیست', 'callback_data' => 'shop_list']];
        $kb['inline_keyboard'][] = [['text' => '🔙 بازگشت به فروشگاه', 'callback_data' => 'nav_shop']];
        return json_encode($kb, JSON_UNESCAPED_UNICODE);
    }

    // محصولات یک موقعیت
    $loc_query = ($location === '(بدون موقعیت)') ? '' : $location;
    if ($location === '(بدون موقعیت)') {
        try {
            global $pdo;
            $st = $pdo->query("SELECT * FROM product WHERE (Location IS NULL OR Location = '') AND (name_product IS NOT NULL AND name_product != '' AND name_product != 'usertest') ORDER BY CAST(Volume_constraint AS UNSIGNED) ASC, CAST(price_product AS UNSIGNED) ASC, id ASC");
            $products = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable $e) {
            $products = [];
        }
    } else {
        $products = shopGetProductsByLocation($location);
    }

    if (!$products) {
        $kb['inline_keyboard'][] = [['text' => 'محصولی در این موقعیت نیست', 'callback_data' => 'shop_noop']];
    } else {
        $kb['inline_keyboard'][] = [
            ['text' => '💵 قیمت', 'callback_data' => 'shop_noop'],
            ['text' => '📦 محصول', 'callback_data' => 'shop_noop'],
        ];
        foreach ($products as $p) {
            $code = strval($p['code_product'] ?? '');
            if ($code === '') {
                continue;
            }
            $name = strval($p['name_product'] ?? '-');
            if (mb_strlen($name) > 28) {
                $name = mb_substr($name, 0, 26) . '…';
            }
            if (intval($p['is_hidden'] ?? 0) === 1) {
                $name = '🙈 ' . $name;
            }
            $price = number_format(intval($p['price_product'] ?? 0));
            $kb['inline_keyboard'][] = [
                ['text' => $price . ' ت', 'callback_data' => 'shop_p_' . $code],
                ['text' => $name, 'callback_data' => 'shop_p_' . $code],
            ];
        }
    }
    $kb['inline_keyboard'][] = [['text' => '➕ افزودن محصول جدید', 'callback_data' => 'shop_add']];
    $kb['inline_keyboard'][] = [['text' => '🔙 همه موقعیت‌ها', 'callback_data' => 'shop_list']];
    $kb['inline_keyboard'][] = [['text' => '🔙 بازگشت به فروشگاه', 'callback_data' => 'nav_shop']];
    return json_encode($kb, JSON_UNESCAPED_UNICODE);
}

function shopProductListTitle($location = null)
{
    if ($location === null || $location === '') {
        $locs = shopGetProductLocations();
        $n = count($locs);
        $total = count(shopGetAllProducts());
        return "🏬 <b>مدیریت محصولات</b>\nموقعیت‌ها: <b>{$n}</b> | کل محصولات: <b>{$total}</b>\n\nروی یک موقعیت بزنید تا محصولات همان پنل را ببینید.";
    }
    $safe = htmlspecialchars(strval($location), ENT_QUOTES, 'UTF-8');
    if ($location === '(بدون موقعیت)') {
        $products = [];
        try {
            global $pdo;
            $st = $pdo->query("SELECT * FROM product WHERE (Location IS NULL OR Location = '') AND (name_product IS NOT NULL AND name_product != '' AND name_product != 'usertest')");
            $products = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable $e) {
        }
    } else {
        $products = shopGetProductsByLocation($location);
    }
    $n = count($products);
    return "🏬 <b>مدیریت محصولات</b>\n📍 موقعیت: <code>{$safe}</code>\nتعداد: <b>{$n}</b>\n\nروی محصول بزنید تا ویرایش کنید.";
}

/** نسخه 2.5.0: + دکمه «⭐ پیشنهادی» */
function shopProductDetailKeyboard($code)
{
    $kb = json_decode(strval(shopProductDetailKeyboardBase($code)), true);
    if (!is_array($kb) || !isset($kb['inline_keyboard']) || !is_array($kb['inline_keyboard'])) {
        return shopProductDetailKeyboardBase($code);
    }
    $is_f = (function_exists('botFeaturedProductCode') && botFeaturedProductCode() === strval($code));
    $row = [['text' => ($is_f ? '⭐ پیشنهادی است (برداشتن)' : '⭐ علامت پیشنهادی'), 'callback_data' => 'shop_feat_' . $code]];
    $n = count($kb['inline_keyboard']);
    array_splice($kb['inline_keyboard'], max(0, $n - 1), 0, [$row]);
    return json_encode($kb, JSON_UNESCAPED_UNICODE);
}

function shopProductDetailKeyboardBase($code)
{
    $code = strval($code);
    return json_encode(['inline_keyboard' => [
        [
            ['text' => '💵 قیمت', 'callback_data' => 'shop_ep_price_' . $code],
            ['text' => '📊 حجم', 'callback_data' => 'shop_ep_vol_' . $code],
            ['text' => '⏳ زمان', 'callback_data' => 'shop_ep_time_' . $code],
        ],
        [
            ['text' => '✏️ نام', 'callback_data' => 'shop_ep_name_' . $code],
            ['text' => '📁 دسته', 'callback_data' => 'shop_ep_cat_' . $code],
        ],
        [
            ['text' => ((function_exists('botProductIsHidden') && botProductIsHidden($code)) ? '👁 نمایش به کاربران' : '🙈 مخفی کردن'), 'callback_data' => 'shop_hide_' . $code],
            ['text' => '📄 کپی محصول', 'callback_data' => 'shop_copy_' . $code],
        ],
        [
            ['text' => '🗑 حذف محصول', 'callback_data' => 'shop_delask_' . $code],
        ],
        [
            ['text' => '🔙 بازگشت به لیست', 'callback_data' => 'shop_list'],
        ],
    ]], JSON_UNESCAPED_UNICODE);
}

function shopProductDetailText($p)
{
    if (!is_array($p)) {
        return 'محصول یافت نشد.';
    }
    $name = htmlspecialchars(strval($p['name_product'] ?? '-'), ENT_QUOTES, 'UTF-8');
    $price = number_format(intval($p['price_product'] ?? 0));
    $vol = htmlspecialchars(strval($p['Volume_constraint'] ?? '-'), ENT_QUOTES, 'UTF-8');
    $time = htmlspecialchars(strval($p['Service_time'] ?? '-'), ENT_QUOTES, 'UTF-8');
    $loc = htmlspecialchars(strval($p['Location'] ?? '-'), ENT_QUOTES, 'UTF-8');
    $code = htmlspecialchars(strval($p['code_product'] ?? '-'), ENT_QUOTES, 'UTF-8');
    $cat = strval($p['Category'] ?? $p['category'] ?? '-');
    return "📦 <b>جزئیات محصول</b>\n\n"
        . "🏷 نام: <b>{$name}</b>\n"
        . "💵 قیمت: <b>{$price}</b> تومان\n"
        . "📊 حجم: <b>{$vol}</b> گیگ\n"
        . "⏳ زمان: <b>{$time}</b> روز\n"
        . "📍 پنل: <code>{$loc}</code>\n"
        . "🔑 کد: <code>{$code}</code>\n"
        . "👁 وضعیت: <b>" . ((intval($p['is_hidden'] ?? 0) === 1) ? '🙈 مخفی از کاربران' : '✅ نمایش به کاربران') . "</b>\n\n"
        . "برای ویرایش یکی از گزینه‌ها را بزنید.";
}


function ensurePanelAdminSchema()
{
    global $pdo;
    try {
        $chk = $pdo->query("SHOW COLUMNS FROM user LIKE 'panel_admin_enabled'");
        if ($chk && $chk->rowCount() == 0) {
            $pdo->exec("ALTER TABLE user ADD COLUMN panel_admin_enabled TINYINT NOT NULL DEFAULT 0");
        }
    } catch (Throwable $e) {}
    try {
        $chk = $pdo->query("SHOW COLUMNS FROM user LIKE 'panel_admin_username'");
        if ($chk && $chk->rowCount() == 0) {
            $pdo->exec("ALTER TABLE user ADD COLUMN panel_admin_username VARCHAR(512) NOT NULL DEFAULT ''");
        } else {
            try {
                $pdo->exec("ALTER TABLE user MODIFY COLUMN panel_admin_username VARCHAR(512) NOT NULL DEFAULT ''");
            } catch (Throwable $e) {}
        }
    } catch (Throwable $e) {}
    try {
        $chk = $pdo->query("SHOW COLUMNS FROM user LIKE 'panel_admin_panel_id'");
        if ($chk && $chk->rowCount() == 0) {
            $pdo->exec("ALTER TABLE user ADD COLUMN panel_admin_panel_id INT NOT NULL DEFAULT 0");
        }
    } catch (Throwable $e) {}
    if (function_exists('ensureResellerPlanTables')) {
        ensureResellerPlanTables();
    }
}

/**
 * جداول پلن/سفارش ریسلر — CREATE + افزودن ستون‌های کم‌بوده (بدون DROP)
 * سازگار با جداول قدیمی که status نداشتند
 */
function ensureResellerPlanTables()
{
    global $pdo;
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS reseller_volume_plan (
            id INT AUTO_INCREMENT PRIMARY KEY,
            volume_gb INT NOT NULL DEFAULT 0,
            price INT NOT NULL DEFAULT 0,
            status TINYINT NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            created_at INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {
        error_log('ensureResellerPlanTables create plan: ' . $e->getMessage());
    }

    // ستون‌های ضروری را در صورت نبود اضافه کن
    $need = [
        'volume_gb' => "INT NOT NULL DEFAULT 0",
        'price' => "INT NOT NULL DEFAULT 0",
        'status' => "TINYINT NOT NULL DEFAULT 1",
        'sort_order' => "INT NOT NULL DEFAULT 0",
        'created_at' => "INT NOT NULL DEFAULT 0",
    ];
    foreach ($need as $col => $def) {
        try {
            $chk = $pdo->query("SHOW COLUMNS FROM reseller_volume_plan LIKE " . $pdo->quote($col));
            if ($chk && $chk->rowCount() == 0) {
                $pdo->exec("ALTER TABLE reseller_volume_plan ADD COLUMN `{$col}` {$def}");
            }
        } catch (Throwable $e) {
            error_log("ensureResellerPlanTables add {$col}: " . $e->getMessage());
        }
    }

    // اگر جدول قدیمی is_active داشت و status تازه اضافه شده، مقدار را کپی کن
    // UNIQUE_MARKER_RV_MIGRATE_209
    try {
        $__rv_migrated_209 = function_exists('getPaySettingValue') ? getPaySettingValue('rv_status_migrated_from_is_active', '0') : '1';
        if ($__rv_migrated_209 !== '1') {
        $chk = $pdo->query("SHOW COLUMNS FROM reseller_volume_plan LIKE 'is_active'");
        if ($chk && $chk->rowCount() > 0) {
            $pdo->exec("UPDATE reseller_volume_plan SET status = IF(is_active IN (1,'1','on'), 1, 0) WHERE status IS NULL");
            // فقط یک‌بار همگام‌سازی ملایم: ردیف‌هایی که is_active=1
            $pdo->exec("UPDATE reseller_volume_plan SET status = 1 WHERE is_active IN (1,'1')");
            $pdo->exec("UPDATE reseller_volume_plan SET status = 0 WHERE is_active IN (0,'0')");
        }
        if (function_exists('setPaySettingValue')) {
            setPaySettingValue('rv_status_migrated_from_is_active', '1');
        }
        }
    } catch (Throwable $e) {}

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS reseller_volume_order (
            id INT AUTO_INCREMENT PRIMARY KEY,
            id_user BIGINT NOT NULL DEFAULT 0,
            plan_id INT NOT NULL DEFAULT 0,
            volume_gb INT NOT NULL DEFAULT 0,
            price INT NOT NULL DEFAULT 0,
            panel_admin_username VARCHAR(191) NOT NULL DEFAULT '',
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            created_at INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {
        error_log('ensureResellerPlanTables create order: ' . $e->getMessage());
    }

    $need_o = [
        'id_user' => "BIGINT NOT NULL DEFAULT 0",
        'plan_id' => "INT NOT NULL DEFAULT 0",
        'volume_gb' => "INT NOT NULL DEFAULT 0",
        'price' => "INT NOT NULL DEFAULT 0",
        'panel_admin_username' => "VARCHAR(191) NOT NULL DEFAULT ''",
        'status' => "VARCHAR(32) NOT NULL DEFAULT 'pending'",
        'created_at' => "INT NOT NULL DEFAULT 0",
    ];
    foreach ($need_o as $col => $def) {
        try {
            $chk = $pdo->query("SHOW COLUMNS FROM reseller_volume_order LIKE " . $pdo->quote($col));
            if ($chk && $chk->rowCount() == 0) {
                $pdo->exec("ALTER TABLE reseller_volume_order ADD COLUMN `{$col}` {$def}");
            }
        } catch (Throwable $e) {
            error_log("ensureResellerPlanTables order {$col}: " . $e->getMessage());
        }
    }

    // نسخه 2.6.77: ستونهای قدیمی/زائدی که ممکن است روی نصبهای قبلی بدون دیفالت مانده باشند
    // (مثلاً admin_username از نسخههای خیلی قدیمی) باعث خطای INSERT میشوند؛ دیفالت امن میدهیم.
    $__legacy_cols = [
        'admin_username' => "VARCHAR(191) NOT NULL DEFAULT ''",
        'panel_id' => "INT NOT NULL DEFAULT 0",
    ];
    foreach ($__legacy_cols as $col => $def) {
        try {
            $chk2 = $pdo->query("SHOW COLUMNS FROM reseller_volume_order LIKE " . $pdo->quote($col));
            if ($chk2 && $chk2->rowCount() > 0) {
                $pdo->exec("ALTER TABLE reseller_volume_order MODIFY `{$col}` {$def}");
            }
        } catch (Throwable $e) {
            error_log("ensureResellerPlanTables legacy {$col}: " . $e->getMessage());
        }
    }
}

/** درج امن پلن حجم ریسلر — سازگار با هر اسکیمای موجود جدول */
function resellerInsertPlan($volume_gb, $price)
{
    global $pdo;
    ensureResellerPlanTables();
    $volume_gb = intval($volume_gb);
    $price = intval($price);
    if ($volume_gb < 1 || $price < 1) {
        return ['ok' => false, 'message' => 'مقادیر نامعتبر'];
    }

    // ستون‌های واقعی جدول را بخوان
    $cols = [];
    try {
        $st = $pdo->query("SHOW COLUMNS FROM reseller_volume_plan");
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $cols[strtolower($row['Field'])] = $row;
        }
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }
    if (!$cols) {
        return ['ok' => false, 'message' => 'جدول پلن یافت نشد'];
    }

    $title = $volume_gb . 'GB';
    $data = [];
    // فقط فیلدهایی که وجود دارند
    if (isset($cols['volume_gb'])) {
        $data['volume_gb'] = $volume_gb;
    } elseif (isset($cols['volume'])) {
        $data['volume'] = $volume_gb;
    } elseif (isset($cols['gb'])) {
        $data['gb'] = $volume_gb;
    }
    if (isset($cols['price'])) {
        $data['price'] = $price;
    } elseif (isset($cols['amount'])) {
        $data['amount'] = $price;
    }
    if (isset($cols['status'])) {
        $data['status'] = 1;
    }
    if (isset($cols['is_active'])) {
        $data['is_active'] = 1;
    }
    if (isset($cols['sort_order'])) {
        $data['sort_order'] = $volume_gb;
    }
    if (isset($cols['created_at'])) {
        $data['created_at'] = time();
    }
    if (isset($cols['title'])) {
        $data['title'] = $title;
    }
    if (isset($cols['name'])) {
        $data['name'] = $title;
    }
    if (isset($cols['label'])) {
        $data['label'] = $title;
    }

    // هر ستون NOT NULL بدون default که پر نشده را با مقدار امن پر کن
    foreach ($cols as $fname => $meta) {
        if ($fname === 'id') {
            continue;
        }
        if (isset($data[$fname])) {
            continue;
        }
        $null = strtoupper(strval($meta['Null'] ?? 'YES'));
        $default = $meta['Default'] ?? null;
        $extra = strtolower(strval($meta['Extra'] ?? ''));
        if (strpos($extra, 'auto_increment') !== false) {
            continue;
        }
        if ($null === 'NO' && $default === null) {
            $type = strtolower(strval($meta['Type'] ?? ''));
            if (strpos($type, 'int') !== false || strpos($type, 'decimal') !== false || strpos($type, 'float') !== false) {
                $data[$fname] = 0;
            } else {
                $data[$fname] = ($fname === 'title' || $fname === 'name') ? $title : '';
            }
        }
    }

    if (!$data) {
        return ['ok' => false, 'message' => 'هیچ ستونی برای درج پیدا نشد'];
    }

    $fields = array_keys($data);
    $placeholders = implode(',', array_fill(0, count($fields), '?'));
    $sql = 'INSERT INTO reseller_volume_plan (`' . implode('`,`', $fields) . '`) VALUES (' . $placeholders . ')';
    try {
        $st = $pdo->prepare($sql);
        $st->execute(array_values($data));
        return ['ok' => true, 'id' => intval($pdo->lastInsertId())];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}


function isUserPanelAdmin($user_id)
{
    static $cache = [];
    $user_id = intval($user_id);
    if ($user_id <= 0) {
        return false;
    }
    if (array_key_exists($user_id, $cache)) {
        return $cache[$user_id];
    }
    try {
        ensurePanelAdminSchema();
        $u = select("user", "panel_admin_enabled", "id", $user_id, "select");
        if (is_array($u)) {
            $cache[$user_id] = (intval($u['panel_admin_enabled'] ?? 0) === 1);
        } else {
            $cache[$user_id] = (intval($u) === 1);
        }
        return $cache[$user_id];
    } catch (Throwable $e) {
        $cache[$user_id] = false;
        return false;
    }
}


/** نمایش حجم ریسلر: از ۱۰۲۴ گیگ به بالا به ترابایت (۱ TB = ۱۰۲۴ GB) */
function formatResellerVolumeLabel($gb, $with_unit = true)
{
    $gb = floatval($gb);
    if ($gb >= 1024) {
        $tb = $gb / 1024;
        if (abs($tb - round($tb)) < 0.001) {
            $s = number_format(intval(round($tb)));
        } else {
            $s = rtrim(rtrim(number_format($tb, 2, '.', ''), '0'), '.');
        }
        return $with_unit ? ($s . ' ترابایت') : $s;
    }
    $s = number_format(intval(round($gb)));
    return $with_unit ? ($s . ' گیگ') : $s;
}

if (!defined('PANEL_ADMIN_MAX_PER_USER')) {
    define('PANEL_ADMIN_MAX_PER_USER', 5);
}

function parsePanelAdminUsernames($raw)
{
    $out = [];
    foreach (preg_split('/\s*,\s*/', trim(strval($raw))) as $p) {
        $p = trim($p);
        if ($p === '') {
            continue;
        }
        if (!in_array($p, $out, true)) {
            $out[] = $p;
        }
        if (count($out) >= PANEL_ADMIN_MAX_PER_USER) {
            break;
        }
    }
    return $out;
}

function formatPanelAdminUsernames(array $list)
{
    $list = array_values(array_unique(array_filter(array_map('trim', $list))));
    return implode(',', array_slice($list, 0, PANEL_ADMIN_MAX_PER_USER));
}

/** همه نام‌های ادمین پنل کاربر */
function getUserPanelAdminUsernames($user_id)
{
    try {
        ensurePanelAdminSchema();
        $u = select("user", "panel_admin_username", "id", intval($user_id), "select");
        if (!$u) {
            return [];
        }
        $raw = is_array($u) ? strval($u['panel_admin_username'] ?? '') : strval($u);
        return parsePanelAdminUsernames($raw);
    } catch (Throwable $e) {
        return [];
    }
}

/** سازگاری: اولین ادمین */
function getUserPanelAdminUsername($user_id)
{
    $list = getUserPanelAdminUsernames($user_id);
    return $list[0] ?? '';
}

/** افزودن ادمین با بررسی پنل */
function addUserPanelAdminUsername($user_id, $username, $verify_panel = true)
{
    $user_id = intval($user_id);
    $username = trim(strval($username));
    if ($user_id <= 0 || $username === '') {
        return ['ok' => false, 'message' => 'نام کاربری نامعتبر است.'];
    }
    ensurePanelAdminSchema();
    if ($verify_panel) {
        if (!function_exists('getResellerPanel')) {
            $f = __DIR__ . '/reseller_volume.php';
            if (is_file($f)) {
                require_once $f;
            }
        }
        if (!function_exists('getPanelAdmin')) {
            $f = __DIR__ . '/pasarguard.php';
            if (is_file($f)) {
                require_once $f;
            }
        }
        if (!function_exists('getResellerPanel') || !function_exists('getPanelAdmin')) {
            return ['ok' => false, 'message' => 'ماژول پنل در دسترس نیست.'];
        }
        $panel = getResellerPanel();
        if (!$panel) {
            return ['ok' => false, 'message' => 'اول در Reseller Panel اطلاعات پنل را تنظیم کنید.'];
        }
        $adm = getPanelAdmin($username, $panel);
        if (!is_array($adm) || !empty($adm['error'])) {
            $detail = is_array($adm) ? strval($adm['detail'] ?? $adm['message'] ?? '') : '';
            return ['ok' => false, 'message' => 'این نام کاربری در پنل یافت نشد.' . ($detail ? " ($detail)" : '')];
        }
    }
    $list = getUserPanelAdminUsernames($user_id);
    if (in_array($username, $list, true)) {
        return ['ok' => true, 'message' => 'قبلاً ثبت شده بود.', 'list' => $list];
    }
    if (count($list) >= PANEL_ADMIN_MAX_PER_USER) {
        return ['ok' => false, 'message' => 'حداکثر ' . PANEL_ADMIN_MAX_PER_USER . ' ادمین پنل برای هر کاربر مجاز است. ابتدا یکی را حذف کنید.'];
    }
    $list[] = $username;
    update("user", "panel_admin_username", formatPanelAdminUsernames($list), "id", $user_id);
    update("user", "panel_admin_enabled", "1", "id", $user_id);
    return ['ok' => true, 'message' => 'ثبت شد.', 'list' => $list];
}

function removeUserPanelAdminUsername($user_id, $username)
{
    $user_id = intval($user_id);
    $username = trim(strval($username));
    $list = getUserPanelAdminUsernames($user_id);
    $list = array_values(array_filter($list, function ($x) use ($username) {
        return $x !== $username;
    }));
    update("user", "panel_admin_username", formatPanelAdminUsernames($list), "id", $user_id);
    if (!$list) {
        // اگر هیچ ادمینی نماند، پنل‌دار را خاموش نکن — ادمین خودش تصمیم می‌گیرد
    }
    return $list;
}

function listResellerPanelUsers($limit = 40)
{
    global $pdo;
    ensurePanelAdminSchema();
    try {
        $st = $pdo->query("SELECT id, username, panel_admin_username, Balance FROM user WHERE panel_admin_enabled = 1 ORDER BY id DESC LIMIT " . intval($limit));
        return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function getResellerVolumePurchasedGb($user_id)
{
    global $pdo;
    $user_id = intval($user_id);
    if ($user_id <= 0) return 0;
    try {
        ensurePanelAdminSchema();
        $st = $pdo->prepare("SELECT COALESCE(SUM(volume_gb),0) FROM reseller_volume_order WHERE id_user = ? AND status = 'paid'");
        $st->execute([$user_id]);
        return intval($st->fetchColumn());
    } catch (Throwable $e) {
        return 0;
    }
}

function resetResellerWarnState($admin_username, $current_hit = null, $data_limit = null)
{
    /**
     * بعد از خرید حجم (ربات) یا تشخیص افزایش حجم در پنل:
     * last_level = آستانه‌های فعلی تا اسپم همان درصد نشود؛
     * با رسیدن دوباره به آستانه بالاتر یا بعد از کاهش درصد، پیام می‌رود.
     */
    global $pdo;
    $admin_username = trim(strval($admin_username));
    if ($admin_username === '') {
        return;
    }
    $lvl = ($current_hit !== null) ? max(0, intval($current_hit)) : 0;
    $lim = ($data_limit !== null) ? max(0, intval($data_limit)) : 0;
    try {
        ensureResellerWarnStateTable();
        $pdo->prepare(
            "INSERT INTO reseller_admin_warn_state (admin_username, last_level, last_data_limit, updated_at)
             VALUES (?,?,?,?)
             ON DUPLICATE KEY UPDATE
                last_level = VALUES(last_level),
                last_data_limit = IF(VALUES(last_data_limit) > 0, VALUES(last_data_limit), last_data_limit),
                updated_at = VALUES(updated_at)"
        )->execute([$admin_username, $lvl, $lim, time()]);
    } catch (Throwable $e) {
        error_log('resetResellerWarnState: ' . $e->getMessage());
    }
}

/** محاسبه بالاترین آستانه هشدار ریسلر برای درصد فعلی */
function resellerWarnHitForPercent($pct)
{
    $pct = intval($pct);
    $levels = [];
    if (function_exists('getPaySettingValue')) {
        $raw = getPaySettingValue('smart_reseller_vol_levels', '80,90,95');
        foreach (explode(',', strval($raw)) as $p) {
            $p = intval(trim($p));
            if ($p >= 1 && $p <= 100) {
                $levels[] = $p;
            }
        }
    }
    if (!$levels) {
        $levels = [80, 90, 95];
    }
    $levels = array_values(array_unique($levels));
    sort($levels);
    $hit = 0;
    foreach ($levels as $lv) {
        if ($pct >= $lv) {
            $hit = $lv;
        }
    }
    return $hit;
}

function ensureResellerWarnStateTable()
{
    global $pdo;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS reseller_admin_warn_state (
            admin_username VARCHAR(191) NOT NULL PRIMARY KEY,
            last_level INT NOT NULL DEFAULT 0,
            last_data_limit BIGINT NOT NULL DEFAULT 0,
            updated_at INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // مهاجرت نصب‌های قبلی بدون ستون last_data_limit
        try {
            $chk = $pdo->query("SHOW COLUMNS FROM reseller_admin_warn_state LIKE 'last_data_limit'");
            if ($chk && !$chk->fetch()) {
                $pdo->exec("ALTER TABLE reseller_admin_warn_state ADD COLUMN last_data_limit BIGINT NOT NULL DEFAULT 0 AFTER last_level");
            }
        } catch (Throwable $e2) {}
        // v2.6.164: dedupe flag for 100% quota alert to bot admins
        try {
            $chk2 = $pdo->query("SHOW COLUMNS FROM reseller_admin_warn_state LIKE 'full_notified'");
            if ($chk2 && !$chk2->fetch()) {
                $pdo->exec("ALTER TABLE reseller_admin_warn_state ADD COLUMN full_notified TINYINT NOT NULL DEFAULT 0");
            }
        } catch (Throwable $e3) {}
    } catch (Throwable $e) {}
}

function processResellerVolumeWarnings()
{
    global $pdo, $textbotlang;
    try {
        if (!function_exists('isResellerFeatureEnabled') || !isResellerFeatureEnabled()) {
            return;
        }
        if (!function_exists('smartCronFlag') || !smartCronFlag('smart_reseller_warn', '0')) {
            return;
        }
        if (!function_exists('getResellerPanel')) {
            $f = __DIR__ . '/reseller_volume.php';
            if (is_file($f)) {
                require_once $f;
            }
        }
        if (!function_exists('getPanelAdmin')) {
            $f = __DIR__ . '/pasarguard.php';
            if (is_file($f)) {
                require_once $f;
            }
        }
        if (!function_exists('getResellerPanel') || !function_exists('getPanelAdmin')) {
            return;
        }
        $panel = getResellerPanel();
        if (!$panel) {
            return;
        }
        ensureResellerWarnStateTable();
        ensureSmartCronSettings();

        $levels = [];
        $raw = getPaySettingValue('smart_reseller_vol_levels', '80,90,95');
        foreach (explode(',', strval($raw)) as $p) {
            $p = intval(trim($p));
            if ($p >= 1 && $p <= 100) {
                $levels[] = $p;
            }
        }
        $levels = array_values(array_unique($levels));
        sort($levels);
        if (!$levels) {
            return;
        }

        $st = $pdo->query("SELECT id, panel_admin_username FROM user WHERE panel_admin_enabled = 1 AND panel_admin_username IS NOT NULL AND TRIM(panel_admin_username) != ''");
        $users = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
        $btn = $textbotlang['users']['reseller_volume']['btn_buy'] ?? 'خرید حجم برای پنل';
        $sent = 0;

        foreach ($users as $urow) {
            $uid = intval($urow['id'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $pa_list = function_exists('parsePanelAdminUsernames')
                ? parsePanelAdminUsernames($urow['panel_admin_username'] ?? '')
                : [trim(strval($urow['panel_admin_username'] ?? ''))];
            foreach ($pa_list as $pa) {
                if ($pa === '') {
                    continue;
                }
                $admin = getPanelAdmin($pa, $panel);
                if (!is_array($admin) || !empty($admin['error'])) {
                    continue;
                }
                $used = intval($admin['used_traffic'] ?? 0);
                $limit = intval($admin['data_limit'] ?? 0);
                if ($limit <= 0) {
                    continue;
                }
                $pct = intval(floor(($used / $limit) * 100));
                if ($pct > 100) {
                    $pct = 100;
                }

                // بالاترین آستانه فعلی + کوچک‌ترین آستانهٔ جدید برای پیام مرحله‌ای
                $hit = 0;
                foreach ($levels as $lv) {
                    if ($pct >= $lv) {
                        $hit = $lv;
                    }
                }

                $st2 = $pdo->prepare("SELECT last_level, last_data_limit, full_notified FROM reseller_admin_warn_state WHERE admin_username = ? LIMIT 1");
                $st2->execute([$pa]);
                $row_st = $st2->fetch(PDO::FETCH_ASSOC);
                $prev = intval($row_st['last_level'] ?? 0);
                $prev_limit = intval($row_st['last_data_limit'] ?? 0);

                // افزایش حجم (دستی از پنل یا از ربات) → سقف هشدار را با درصد جدید هم‌تراز کن
                // تا با رسیدن دوباره به هر آستانه، اطلاع‌رسانی شود
                if ($prev_limit > 0 && $limit > intval($prev_limit * 1.001)) {
                    $prev = $hit; // آستانه‌های فعلی دیگر اسپم نشوند
                    try {
                        $pdo->prepare(
                            "INSERT INTO reseller_admin_warn_state (admin_username, last_level, last_data_limit, updated_at)
                             VALUES (?,?,?,?)
                             ON DUPLICATE KEY UPDATE last_level = VALUES(last_level), last_data_limit = VALUES(last_data_limit), updated_at = VALUES(updated_at)"
                        )->execute([$pa, $prev, $limit, time()]);
                    } catch (Throwable $e) {}
                    // اگر همین الان هنوز بالای آستانه بعدی نیست، پیام نده
                    // (فقط وقتی بعداً به آستانه بالاتر برسد)
                } elseif ($prev_limit <= 0) {
                    // اولین بار: فقط limit را ذخیره کن
                    try {
                        $pdo->prepare(
                            "INSERT INTO reseller_admin_warn_state (admin_username, last_level, last_data_limit, updated_at)
                             VALUES (?,?,?,?)
                             ON DUPLICATE KEY UPDATE last_data_limit = VALUES(last_data_limit), updated_at = VALUES(updated_at)"
                        )->execute([$pa, $prev, $limit, time()]);
                    } catch (Throwable $e) {}
                } else {
                    // limit ثابت یا کمتر: last_data_limit را به‌روز نگه دار
                    try {
                        $pdo->prepare("UPDATE reseller_admin_warn_state SET last_data_limit = ?, updated_at = ? WHERE admin_username = ?")
                            ->execute([$limit, time(), $pa]);
                    } catch (Throwable $e) {}
                }

                // کاهش درصد (مثلاً بعد از افزایش حجم که در اجرای قبل دیده شد)
                // v2.6.164: 100% used -> notify bot admins once (reset when usage drops below 100%)
                $__full_prev = intval($row_st['full_notified'] ?? 0);
                if ($pct >= 100 && $__full_prev === 0) {
                    $__aids = select("admin", "id_admin", null, null, "FETCH_COLUMN");
                    $__pn = is_array($panel) ? strval(parse_url(strval($panel['url_panel'] ?? ''), PHP_URL_HOST) ?: ($panel['name_panel'] ?? '')) : strval($panel);
                    $__lg = round($limit / (1024 ** 3), 2);
                    $__fmsg = "🚫 <b>حجم پنل ادمین تمام شد</b>\n\n"
                        . "🛠 ادمین پنل: <code>" . htmlspecialchars($pa, ENT_QUOTES, 'UTF-8') . "</code>\n"
                        . "📍 پنل: <code>" . htmlspecialchars($__pn, ENT_QUOTES, 'UTF-8') . "</code>\n"
                        . "👤 کاربر ربات: <code>{$uid}</code>\n"
                        . "📊 مصرف: <b>100٪</b> از {$__lg} گیگ";
                    if (is_array($__aids)) {
                        foreach ($__aids as $__aid) {
                            sendmessage($__aid, $__fmsg, null, 'HTML');
                        }
                    }
                    try {
                        $pdo->prepare("UPDATE reseller_admin_warn_state SET full_notified = 1 WHERE admin_username = ?")->execute([$pa]);
                    } catch (Throwable $e) {}
                } elseif ($pct < 100 && $__full_prev === 1) {
                    try {
                        $pdo->prepare("UPDATE reseller_admin_warn_state SET full_notified = 0 WHERE admin_username = ?")->execute([$pa]);
                    } catch (Throwable $e) {}
                }

                if ($hit < $prev) {
                    try {
                        $pdo->prepare(
                            "INSERT INTO reseller_admin_warn_state (admin_username, last_level, last_data_limit, updated_at)
                             VALUES (?,?,?,?)
                             ON DUPLICATE KEY UPDATE last_level = VALUES(last_level), last_data_limit = VALUES(last_data_limit), updated_at = VALUES(updated_at)"
                        )->execute([$pa, $hit, $limit, time()]);
                    } catch (Throwable $e) {}
                    continue;
                }

                // کوچک‌ترین آستانه‌ای که از prev بالاتر است و الان رد شده
                $notify_level = 0;
                foreach ($levels as $lv) {
                    if ($lv > $prev && $pct >= $lv) {
                        $notify_level = $lv;
                        break;
                    }
                }
                if ($notify_level <= 0) {
                    continue;
                }

                $used_gb = round($used / (1024 ** 3), 2);
                $limit_gb = round($limit / (1024 ** 3), 2);
                $remain_gb = max(0, round(($limit - $used) / (1024 ** 3), 2));
                $u_lbl = function_exists('formatResellerVolumeLabel') ? formatResellerVolumeLabel($used_gb) : ($used_gb . ' گیگ');
                $l_lbl = function_exists('formatResellerVolumeLabel') ? formatResellerVolumeLabel($limit_gb) : ($limit_gb . ' گیگ');
                $r_lbl = function_exists('formatResellerVolumeLabel') ? formatResellerVolumeLabel($remain_gb) : ($remain_gb . ' گیگ');
                $msg = "⚠️ <b>هشدار مصرف حجم پنل</b>\n\n"
                    . "👤 ادمین پنل: <code>" . htmlspecialchars($pa, ENT_QUOTES, 'UTF-8') . "</code>\n"
                    . "📊 مصرف: <b>{$pct}٪</b> (آستانه {$notify_level}٪)\n"
                    . "📉 استفاده‌شده: <b>{$u_lbl}</b> از <b>{$l_lbl}</b>\n"
                    . "➕ باقی‌مانده: <b>{$r_lbl}</b>\n\n"
                    . "⚠️ در صورت اتمام حجم، یوزرهای فعال این پنل نیز غیرفعال می‌شوند.\n"
                    . "در صورت نیاز از دکمه زیر حجم بخرید.";
                $kb = json_encode([
                    'inline_keyboard' => [
                        [['text' => $btn, 'callback_data' => 'rv_open_menu']],
                    ],
                ], JSON_UNESCAPED_UNICODE);
                sendmessage($uid, $msg, $kb, 'HTML');

                try {
                    $pdo->prepare(
                        "INSERT INTO reseller_admin_warn_state (admin_username, last_level, last_data_limit, updated_at)
                         VALUES (?,?,?,?)
                         ON DUPLICATE KEY UPDATE last_level = VALUES(last_level), last_data_limit = VALUES(last_data_limit), updated_at = VALUES(updated_at)"
                    )->execute([$pa, $notify_level, $limit, time()]);
                } catch (Throwable $e) {
                    error_log('reseller warn state: ' . $e->getMessage());
                }

                if (function_exists('sendChannelReport')) {
                    sendChannelReport(
                        'rpt_reseller_warn',
                        "⚠️ <b>هشدار حجم پنل ریسلر</b>\n\n"
                        . "👤 کاربر ربات: <code>{$uid}</code>\n"
                        . "🛠 ادمین پنل: <code>" . htmlspecialchars($pa, ENT_QUOTES, 'UTF-8') . "</code>\n"
                        . "📊 مصرف: <b>{$pct}٪</b> (آستانه {$notify_level}٪)\n"
                        . "📉 {$used_gb} / {$limit_gb} گیگ — باقی: {$remain_gb} گیگ"
                    );
                }
                $sent++;
            }
        }
    } catch (Throwable $e) {
        error_log('processResellerVolumeWarnings: ' . $e->getMessage());
    }
}

/** نسخه 2.6.4: نام پرفروش‌ترین محصول ۳۰ روز اخیر (حداقل ۲ فروش) برای برچسب 🔥 */
function botBestSellerName()
{
    global $pdo;
    static $v = null;
    if ($v !== null) {
        return $v;
    }
    $v = '';
    try {
        $since = time() - 30 * 86400;
        $st = $pdo->prepare("SELECT name_product, COUNT(*) AS c FROM invoice
            WHERE name_product IS NOT NULL AND name_product <> '' AND name_product <> 'usertest'
              AND CAST(price_product AS UNSIGNED) > 0
              AND ((time_sell REGEXP '^[0-9]+$' AND CAST(time_sell AS UNSIGNED) >= :t)
                OR (time_sell NOT REGEXP '^[0-9]+$' AND time_sell >= :d))
            GROUP BY name_product ORDER BY c DESC LIMIT 1");
        $st->execute([':t' => $since, ':d' => date('Y-m-d H:i:s', $since)]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if ($r && intval($r['c']) >= 2) {
            $v = strval($r['name_product']);
        }
    } catch (Throwable $e) {
        $v = '';
    }
    return $v;
}

function botWorstSellerName()
{
    global $pdo;
    static $v = null;
    if ($v !== null) {
        return $v;
    }
    $v = '';
    try {
        $since = time() - 30 * 86400;
        // نسخه 2.6.101: فقط محصولاتی که هماکنون در فهرست محصولات فعال وجود دارند (نه محصولات حذف/تغییرنامیافته قدیمی)
        $active_products = select("product", "name_product", null, null, "fetchAll");
        $active_names = [];
        if (is_array($active_products)) {
            foreach ($active_products as $row) {
                $pn = strval($row['name_product'] ?? '');
                if ($pn !== '' && $pn !== 'usertest') {
                    $active_names[] = $pn;
                }
            }
        }
        if (!empty($active_names)) {
            $st = $pdo->prepare("SELECT name_product, COUNT(*) AS c FROM invoice
                WHERE name_product IS NOT NULL AND name_product <> '' AND name_product <> 'usertest'
                  AND CAST(price_product AS UNSIGNED) > 0
                  AND ((time_sell REGEXP '^[0-9]+$' AND CAST(time_sell AS UNSIGNED) >= :t)
                    OR (time_sell NOT REGEXP '^[0-9]+$' AND time_sell >= :d))
                GROUP BY name_product ORDER BY c ASC");
            $st->execute([':t' => $since, ':d' => date('Y-m-d H:i:s', $since)]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    $pname = strval($row['name_product'] ?? '');
                    if (in_array($pname, $active_names, true)) {
                        $v = $pname;
                        break;
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $v = '';
    }
    return $v;
}

/** نسخه 2.6.4: «💡 قیمت هر گیگ» برای پیش‌فاکتور؛ برای حجم نامحدود یا قیمت صفر رشته خالی */
function botPricePerGbText($price, $volume, $suffix = '', $prefix = '')
{
    $p = intval($price);
    $v = is_numeric($volume) ? floatval($volume) : 0;
    if ($p <= 0 || $v <= 0) {
        return '';
    }
    return $prefix . '💡 قیمت هر گیگ: <b>' . number_format(round($p / $v)) . '</b> تومان' . $suffix;
}

/** نسخه 2.6.4: محصول فعلی سرویس برای «تمدید همان پلن» (اگر هنوز فروخته می‌شود) */
function botFindRenewProduct($inv)
{
    global $pdo;
    if (!is_array($inv)) {
        return null;
    }
    $name = strval($inv['name_product'] ?? '');
    if ($name === '' || $name === 'usertest') {
        return null;
    }
    try {
        $st = $pdo->prepare("SELECT * FROM product WHERE name_product = :n AND (Location = :l OR Location = '/all') "
            . (function_exists('botProductVisibleSql') ? botProductVisibleSql() : '') . " LIMIT 1");
        $st->execute([':n' => $name, ':l' => strval($inv['Service_location'] ?? '')]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        return $p ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/** نسخه 2.6.6: آمار دعوت کاربر */
function botAffiliateStats($uid)
{
    global $pdo;
    $o = ['invited' => 0, 'buyers' => 0, 'recent' => 0];
    try {
        if (function_exists('ensureSalesLedger')) {
            ensureSalesLedger();
        }
        $st = $pdo->prepare("SELECT COUNT(*) FROM user WHERE affiliates = ?");
        $st->execute([strval($uid)]);
        $o['invited'] = intval($st->fetchColumn());
        $st = $pdo->prepare("SELECT COUNT(*) FROM user u WHERE u.affiliates = ? AND (
                EXISTS (SELECT 1 FROM invoice i WHERE i.id_user = u.id AND i.name_product <> 'usertest' AND CAST(i.price_product AS UNSIGNED) > 0)
                OR EXISTS (SELECT 1 FROM sales_ledger s WHERE s.id_user = u.id AND s.sale_type = 'buy'))");
        $st->execute([strval($uid)]);
        $o['buyers'] = intval($st->fetchColumn());
        if (function_exists('ensureWalletLog')) {
            ensureWalletLog();
        }
        $st = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM wallet_log WHERE id_user = ? AND type = 'affiliate' AND created_at >= ?");
        $st->execute([intval($uid), time() - 30 * 86400]);
        $o['recent'] = intval($st->fetchColumn());
    } catch (Throwable $e) {
        error_log('affiliate stats: ' . $e->getMessage());
    }
    return $o;
}

/** نسخه 2.6.10: پیام کامل «تمدید با موفقیت انجام شد» */
function botRenewDoneText($username, $product, $paid, $balance_after, $discount_code = '')
{
    $paid = intval($paid);
    $days = intval(is_array($product) ? ($product['Service_time'] ?? 0) : 0);
    if ($days > 0) {
        $exp_ts = time() + $days * 86400;
        $exp = function_exists('jdate') ? jdate('Y/m/d', $exp_ts) : date('Y/m/d', $exp_ts);
        $exp .= " ({$days} روز)";
    } else {
        $exp = 'نامحدود';
    }
    $vol = is_array($product) ? strval($product['Volume_constraint'] ?? '') : '';
    $vol_txt = (is_numeric($vol) && floatval($vol) > 0) ? ($vol . ' گیگ') : 'نامحدود';
    $h = function ($v) {
        return htmlspecialchars(strval($v), ENT_QUOTES, 'UTF-8');
    };
    $t = "✅ <b>تمدید با موفقیت انجام شد</b>\n\n"
        . "👤 سرویس: <code>" . $h($username) . "</code>\n"
        . "📦 پلن: " . $h(is_array($product) ? ($product['name_product'] ?? '') : '') . "\n"
        . "📊 حجم: " . $h($vol_txt) . "\n"
        . "📅 تاریخ پایان جدید: <b>" . $h($exp) . "</b>\n";
    if ($paid <= 0) {
        $t .= "🎁 با کد تخفیف" . ($discount_code !== '' ? " <code>" . $h($discount_code) . "</code>" : '') . " رایگان تمدید شد\n";
    } else {
        $t .= "💰 مبلغ کسرشده: <b>" . number_format($paid) . "</b> تومان"
            . ($discount_code !== '' ? " (با کد <code>" . $h($discount_code) . "</code>)" : '') . "\n";
    }
    if ($balance_after !== null) {
        $t .= "👛 موجودی فعلی: <b>" . number_format(intval($balance_after)) . "</b> تومان\n";
    }
    $t .= "\nبرای مشاهده سرویس یا بازگشت به لیست، از دکمه‌های زیر استفاده کنید.";
    return $t;
}

/** نسخه 2.6.11: پیام «رسید ارسال شد» کاربر را نگه دار تا بعد از تأیید همان پیام به «شارژ انجام شد» تبدیل شود */
function botReceiptUserMsgTable()
{
    global $pdo;
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS receipt_user_msg (
            id_order VARCHAR(64) NOT NULL PRIMARY KEY,
            chat_id VARCHAR(64) NOT NULL,
            message_id BIGINT NOT NULL,
            created_at INT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ok = true;
    } catch (Throwable $e) {
        $ok = false;
    }
    return $ok;
}

function botSaveReceiptUserMsg($order, $chat_id, $res)
{
    global $pdo;
    $mid = (is_array($res) && isset($res['result']['message_id'])) ? intval($res['result']['message_id']) : 0;
    if ($mid <= 0 || strval($order) === '' || !botReceiptUserMsgTable()) {
        return;
    }
    try {
        $pdo->prepare("REPLACE INTO receipt_user_msg (id_order, chat_id, message_id, created_at) VALUES (?, ?, ?, ?)")
            ->execute([strval($order), strval($chat_id), $mid, time()]);
        $pdo->prepare("DELETE FROM receipt_user_msg WHERE created_at < ?")->execute([time() - 7 * 86400]);
    } catch (Throwable $e) {
    }
}

/** پیام ذخیره‌شده را برمیگرداند و حذف می‌کند؛ فقط اگر جوانتر از $max_age ثانیه باشد */
function botTakeReceiptUserMsg($order, $max_age = 900)
{
    global $pdo;
    if (strval($order) === '' || !botReceiptUserMsgTable()) {
        return null;
    }
    try {
        $st = $pdo->prepare("SELECT chat_id, message_id, created_at FROM receipt_user_msg WHERE id_order = ? LIMIT 1");
        $st->execute([strval($order)]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        $pdo->prepare("DELETE FROM receipt_user_msg WHERE id_order = ?")->execute([strval($order)]);
        if (!$r || (time() - intval($r['created_at'])) > $max_age) {
            return null;
        }
        return $r;
    } catch (Throwable $e) {
        return null;
    }
}

/** نسخه 2.6.14: برچسب حجم برای پیش‌فاکتورها («50 گیگ» یا «نامحدود») */
function botVolLabel($v)
{
    if (is_numeric($v)) {
        return floatval($v) > 0 ? (rtrim(rtrim(strval($v), '0'), '.') === '' ? strval($v) : strval($v + 0)) . ' گیگ' : 'نامحدود';
    }
    $v = trim(strval($v));
    return $v === '' ? 'نامحدود' : $v;
}

/** نسخه 2.6.14: کیبورد «خرید دوباره همان پلن» برای سرویس حذف‌شده/تمام‌شده */
function botRebuyKeyboard($inv)
{
    global $textbotlang;
    $rows = [];
    $p = function_exists('botFindRenewProduct') ? botFindRenewProduct($inv) : null;
    if ($p && is_array($inv)) {
        $rows[] = [['text' => '🔁 خرید دوباره همان پلن (' . number_format(intval($p['price_product'])) . ' ت)', 'callback_data' => 'rebuy_' . strval($inv['username'])]];
    }
    $rows[] = [['text' => '🛒 خرید سرویس جدید', 'callback_data' => 'buy']];
    $rows[] = [['text' => $textbotlang['users']['backhome'] ?? '🏠 منوی اصلی', 'callback_data' => 'backuser']];
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

/** نسخه 2.6.15: به‌روزرسانی پیش‌فاکتور «در حال ساخت سرویس» بعد از پایان ساخت */
function botFinishBuyInvoiceMsg($chat_id, $mid, $product_name, $amount, $ok)
{
    $mid = intval($mid);
    if ($mid <= 0) {
        return;
    }
    $txt = "🧾 <b>پیش‌فاکتور خرید</b> — ✅ <b>پرداخت شد</b>\n\n"
        . "📦 محصول: " . htmlspecialchars(strval($product_name), ENT_QUOTES, 'UTF-8') . "\n"
        . "💰 مبلغ: <b>" . number_format(intval($amount)) . "</b> تومان\n\n"
        . ($ok ? "✅ سرویس ساخته شد؛ اطلاعات آن در پیام زیر است." : "⚠️ ساخت سرویس ناموفق بود؛ مبلغ به کیف پول برگشت داده شد.");
    Editmessagetext($chat_id, $mid, $txt, json_encode(['inline_keyboard' => []]));
}

/** نسخه 2.6.18: ستون مدت اعتبار کد تخفیف (expire_at = unix time، صفر = بدون محدودیت) */
function botEnsureDiscountExpireCol()
{
    global $pdo;
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $flag = __DIR__ . '/cron/dsc_expire.ok';
    if (is_file($flag)) {
        return;
    }
    try {
        $c = $pdo->query("SHOW COLUMNS FROM DiscountSell LIKE 'expire_at'");
        if ($c && $c->rowCount() == 0) {
            $pdo->exec("ALTER TABLE DiscountSell ADD COLUMN expire_at INT NOT NULL DEFAULT 0");
        }
        @file_put_contents($flag, strval(time()));
    } catch (Throwable $e) {
        error_log('discount expire col: ' . $e->getMessage());
    }
}

/** کد تخفیف منقضی شده؟ */
/** نسخه 2.6.40: پایان اعتبار کد = ساعت 23:59:59 روز Nام (1 = امشب ساعت 12) به وقت تهران */
function botDiscountExpireAt($days)
{
    $days = intval($days);
    if ($days <= 0) {
        return 0;
    }
    $tz = new DateTimeZone('Asia/Tehran');
    $d = new DateTime('now', $tz);
    if ($days > 1) {
        $d->modify('+' . ($days - 1) . ' days');
    }
    $d->setTime(23, 59, 59);
    return $d->getTimestamp();
}

/** نسخه 2.6.40: خط کد تخفیف در رسید پرداخت برای ادمین */
function botReceiptDiscountLine($pv4)
{
    $pv4 = strval($pv4);
    $code = '';
    if (strpos($pv4, 'dis_') === 0) {
        $p = explode('_', $pv4);
        $code = strval($p[1] ?? '');
    } elseif (strpos($pv4, 'extdis|') === 0) {
        $p = explode('|', $pv4);
        $code = strval($p[1] ?? '');
    }
    if ($code === '') {
        return '';
    }
    $row = function_exists('select') ? select("DiscountSell", "*", "codeDiscount", $code, "select") : null;
    $pct = is_array($row) ? rtrim(rtrim(number_format(floatval($row['price'] ?? 0), 2, '.', ''), '0'), '.') : '';
    return "\n🏷 کد تخفیف: <code>" . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . "</code>" . ($pct !== '' ? " ({$pct}٪)" : '');
}

/** نسخه 2.6.41: حذف خودکار کدهای تخفیفی که تاریخشان گذشته؛ تعداد حذف‌شده را برمیگرداند */
function botPurgeExpiredDiscounts()
{
    global $pdo;
    if (function_exists('botEnsureDiscountExpireCol')) {
        botEnsureDiscountExpireCol();
    }
    try {
        $st = $pdo->prepare("DELETE FROM DiscountSell WHERE expire_at > 0 AND expire_at <= ?");
        $st->execute([time()]);
        return $st->rowCount();
    } catch (Throwable $e) {
        return 0;
    }
}

/** نسخه 2.6.58: پورسانت معرف از تمدید (همان درصد خرید، روی مبلغ پرداختی بعد از تخفیف) */
function botPayRenewCommission($buyer_id, $amount, $svc = '')
{
    global $textbotlang;
    try {
        $buyer_id = intval($buyer_id);
        $amount = intval($amount);
        if ($buyer_id <= 0 || $amount <= 0) {
            return 0;
        }
        $aff = select("affiliates", "*", null, null, "select");
        if (!is_array($aff) || strval($aff['status_commission'] ?? '') !== 'oncommission') {
            return 0;
        }
        // نسخه 2.6.61: پورسانت تمدید از تنظیمات مشارکت در فروش قابل خاموش شدن است
        if (function_exists('getPaySettingValue') && strval(getPaySettingValue('aff_renew_commission', '1')) !== '1') {
            return 0;
        }
        $bu = select("user", "*", "id", $buyer_id, "select");
        $aff_uid = is_array($bu) ? intval($bu['affiliates'] ?? 0) : 0;
        if ($aff_uid <= 0 || $aff_uid === $buyer_id) {
            return 0;
        }
        $pct = floatval($aff['affiliatespercentage'] ?? 0);
        $res = intval(round(($amount * $pct) / 100.0 / 1000)) * 1000;
        if ($res <= 0 || !is_array(select("user", "id", "id", $aff_uid, "select"))) {
            return 0;
        }
        if (function_exists('atomicAddBalance')) {
            atomicAddBalance($aff_uid, $res);
        } else {
            $r = select("user", "Balance", "id", $aff_uid, "select");
            update("user", "Balance", intval(is_array($r) ? ($r['Balance'] ?? 0) : 0) + $res, "id", $aff_uid);
        }
        if (function_exists('addAffiliatesBalance')) {
            addAffiliatesBalance($aff_uid, $res);
        }
        $fmt = number_format($res);
        $msg = sprintf($textbotlang['users']['affiliates']['porsantuser'] ?? "🎁 پورسانت %s تومان واریز شد.", $fmt)
            . (function_exists('botUserBalanceLine') ? botUserBalanceLine($aff_uid) : '');
        sendmessage($aff_uid, $msg, function_exists('botMenuForBalance') ? botMenuForBalance($aff_uid) : null, 'HTML');
        if (function_exists('sendChannelReport')) {
            $pl = rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.');
            $s = htmlspecialchars(strval($svc), ENT_QUOTES, 'UTF-8');
            sendChannelReport('rpt_affiliate_buy',
                "🤝 <b>پورسانت تمدید (مشارکت در فروش)</b>\n"
                . "👤 معرف: <code>{$aff_uid}</code>\n"
                . "🔄 تمدیدکننده: <code>{$buyer_id}</code>\n"
                . "📦 مبلغ تمدید: <b>" . number_format($amount) . "</b> تومان\n"
                . "📊 درصد: <b>{$pl}٪</b>\n"
                . "💰 پورسانت واریزی: <b>{$fmt}</b> تومان\n"
                . "🔑 سرویس: <code>{$s}</code>\n");
        }
        return $res;
    } catch (Throwable $e) {
        error_log('renew commission: ' . $e->getMessage());
        return 0;
    }
}

/** نسخه 2.6.63: ستون‌های لازم کد برگشت مشتری (یک بار) */
function botWinbackEnsure()
{
    global $pdo;
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    $ok = false;
    try {
        if (function_exists('botEnsureDiscountExpireCol')) {
            botEnsureDiscountExpireCol();
        }
        $f1 = __DIR__ . '/cron/dsc_owner.ok';
        if (!is_file($f1)) {
            $c = $pdo->query("SHOW COLUMNS FROM DiscountSell LIKE 'owner_id'");
            if ($c && $c->rowCount() == 0) {
                $pdo->exec("ALTER TABLE DiscountSell ADD COLUMN owner_id VARCHAR(32) NOT NULL DEFAULT ''");
            }
            @file_put_contents($f1, strval(time()));
        }
        if (function_exists('ensureSmartCronStateTable')) {
            ensureSmartCronStateTable();
        }
        $f2 = __DIR__ . '/cron/winback_state.ok';
        if (!is_file($f2)) {
            foreach (['ended_at' => "INT NOT NULL DEFAULT 0", 'winback_sent' => "TINYINT NOT NULL DEFAULT 0"] as $col => $def) {
                $c = $pdo->query("SHOW COLUMNS FROM smart_cron_state LIKE '{$col}'");
                if ($c && $c->rowCount() == 0) {
                    $pdo->exec("ALTER TABLE smart_cron_state ADD COLUMN {$col} {$def}");
                }
            }
            @file_put_contents($f2, strval(time()));
        }
        $ok = true;
    } catch (Throwable $e) {
        error_log('winback ensure: ' . $e->getMessage());
    }
    return $ok;
}

/** نسخه 2.6.63: کد شخصی فقط برای صاحبش؛ true یعنی این کاربر اجازه ندارد */
function botDiscountNotOwner($row, $uid)
{
    $o = is_array($row) ? trim(strval($row['owner_id'] ?? '')) : '';
    return $o !== '' && $o !== strval($uid);
}

/** نسخه 2.6.63: مقدار عددی تنظیم در بازه */
function botWinbackSetting($name, $def, $min, $max)
{
    $v = function_exists('getPaySettingValue') ? intval(getPaySettingValue($name, strval($def))) : intval($def);
    return max($min, min($max, $v > 0 ? $v : intval($def)));
}

/**
 * نسخه 2.6.63: کد برگشت مشتری
 * سرویس پولی که N روز بعد از پایان تمدید نشده → یک بار کد تخفیف شخصی، یکبارمصرف، 24 ساعته
 */
function botWinbackTick($uid, $username, $location, $is_ended, $is_test)
{
    global $pdo;
    if (!botWinbackEnsure()) {
        return false;
    }
    $uid = strval($uid);
    try {
        getSmartCronState($username, $location);
        $st = $pdo->prepare("SELECT ended_at, winback_sent FROM smart_cron_state WHERE username = ? AND service_location = ? LIMIT 1");
        $st->execute([$username, $location]);
        $s = $st->fetch(PDO::FETCH_ASSOC) ?: ['ended_at' => 0, 'winback_sent' => 0];
        $set = function ($ended_at, $sent) use ($pdo, $username, $location) {
            $pdo->prepare("UPDATE smart_cron_state SET ended_at = ?, winback_sent = ? WHERE username = ? AND service_location = ?")
                ->execute([intval($ended_at), intval($sent), $username, $location]);
        };
        // سرویس دوباره فعال شد → آماده برای دفعه بعد
        if (!$is_ended) {
            if (intval($s['ended_at']) !== 0 || intval($s['winback_sent']) !== 0) {
                $set(0, 0);
            }
            return false;
        }
        if ($is_test || intval($s['winback_sent']) === 1) {
            return false;
        }
        $ended_at = intval($s['ended_at']);
        if ($ended_at <= 0) {
            $set(time(), 0);
            return false;
        }
        $days = botWinbackSetting('smart_winback_days', 3, 1, 6);
        $age = time() - $ended_at;
        if ($age < $days * 86400) {
            return false;
        }
        // دیرتر از 7 روز (سرویس از سرور حذف شده) → فقط علامت
        if ($age > 7 * 86400) {
            $set($ended_at, 1);
            return false;
        }
        // کاربری که سرویس پولی فعال دیگری دارد یا کد شخصی معتبر دارد → نفرست
        $q = $pdo->prepare("SELECT COUNT(*) FROM invoice WHERE id_user = ? AND username <> ? AND name_product <> 'usertest' AND (Status = 'active' OR Status = 'sendedwarn')");
        $q->execute([$uid, $username]);
        $q2 = $pdo->prepare("SELECT COUNT(*) FROM DiscountSell WHERE owner_id = ? AND (expire_at = 0 OR expire_at > ?)");
        $q2->execute([$uid, time()]);
        if (intval($q->fetchColumn()) > 0 || intval($q2->fetchColumn()) > 0) {
            $set($ended_at, 1);
            return false;
        }
        $pct = botWinbackSetting('smart_winback_pct', 15, 1, 90);
        $code = '';
        for ($t = 0; $t < 5 && $code === ''; $t++) {
            $try = 'BACK' . strtoupper(bin2hex(random_bytes(3)));
            $ex = $pdo->prepare("SELECT COUNT(*) FROM DiscountSell WHERE codeDiscount = ?");
            $ex->execute([$try]);
            if (intval($ex->fetchColumn()) === 0) {
                $code = $try;
            }
        }
        if ($code === '') {
            return false;
        }
        $exp = time() + 86400;
        $pdo->prepare("INSERT INTO DiscountSell (codeDiscount, usedDiscount, price, limitDiscount, usefirst, expire_at, owner_id) VALUES (?, '0', ?, '1', '0', ?, ?)")
            ->execute([$code, strval($pct), $exp, $uid]);
        $set($ended_at, 1);
        $u = htmlspecialchars(strval($username), ENT_QUOTES, 'UTF-8');
        $msg = "🎁 <b>یک هدیه مخصوص شما</b>\n━━━━━━━━━━\n"
            . "سرویس <code>{$u}</code> چند روز است تمام شده.\n"
            . "با کد زیر روی تمدید یا خرید جدید <b>{$pct}٪</b> تخفیف دارید:\n\n"
            . "🏷 کد: <code>{$code}</code>\n"
            . "⏳ فقط تا 24 ساعت و فقط یک بار معتبر است.\n"
            . "👤 این کد فقط برای شماست.\n━━━━━━━━━━\n"
            . "👇 کد را کپی کنید و هنگام تمدید در بخش کد تخفیف وارد کنید.";
        sendmessage($uid, $msg, json_encode(['inline_keyboard' => [
            [['text' => '📋 کپی کد', 'copy_text' => ['text' => $code]]],
            [['text' => '🔄 تمدید سرویس', 'callback_data' => 'extend_' . $username]],
        ]], JSON_UNESCAPED_UNICODE), 'HTML');
        // نسخه 2.6.64: گزارش کانال
        if (function_exists('sendChannelReport')) {
            $__tu = select("user", "username", "id", $uid, "select");
            $__tg = is_array($__tu) ? trim(strval($__tu['username'] ?? '')) : '';
            $__tg = ($__tg !== '' && $__tg !== 'none') ? '@' . htmlspecialchars($__tg, ENT_QUOTES, 'UTF-8') : '-';
            $__exp_txt = function_exists('jdate') ? jdate('Y/m/d H:i', $exp) : date('Y-m-d H:i', $exp);
            sendChannelReport('rpt_winback', "🎁 <b>کد برگشت مشتری ارسال شد</b>\n━━━━━━━━━━\n"
                . "🆔 کاربر: <code>{$uid}</code>\n"
                . "👤 {$__tg}\n"
                . "🔑 سرویس: <code>{$u}</code>\n"
                . "🏷 کد: <code>{$code}</code>\n"
                . "📊 تخفیف: <b>{$pct}٪</b>\n"
                . "⏳ اعتبار تا: {$__exp_txt}");
        }
        return $code;
    } catch (Throwable $e) {
        error_log('winback tick: ' . $e->getMessage());
        return false;
    }
}

function botDiscountExpired($row)
{
    $e = is_array($row) ? intval($row['expire_at'] ?? 0) : 0;
    return $e > 0 && $e <= time();
}

/** متن اعتبار کد برای ادمین */
function botDiscountExpireLabel($row)
{
    $e = is_array($row) ? intval($row['expire_at'] ?? 0) : 0;
    if ($e <= 0) {
        return 'بدون محدودیت زمانی';
    }
    $d = function_exists('jdate') ? jdate('Y/m/d H:i', $e) : date('Y/m/d H:i', $e);
    if ($e <= time()) {
        return "⌛ منقضی شده ({$d})";
    }
    $left = $e - time();
    $ltxt = $left >= 86400 ? (intval(ceil($left / 86400)) . ' روز مانده') : (intval(ceil($left / 3600)) . ' ساعت مانده');
    return "تا {$d} ({$ltxt})";
}

/** نسخه 2.6.19: کد واردشده را بدون حساسیت به حروف بزرگ/کوچک به کد ثبت‌شده تبدیل می‌کند */
function botCanonCode($input, $list)
{
    $in = trim(str_replace(["\u{200C}", "\u{200E}", "\u{200F}"], '', strval($input)));
    if ($in === '' || !is_array($list)) {
        return $in;
    }
    if (in_array($in, $list, true)) {
        return $in;
    }
    $low = strtolower($in);
    foreach ($list as $c) {
        if (strtolower(strval($c)) === $low) {
            return strval($c);
        }
    }
    return $in;
}

/** آیا کد (بدون حساسیت به حروف) وجود دارد؟ */
function botCodeExists($input, $list)
{
    $low = strtolower(trim(strval($input)));
    foreach ((array) $list as $c) {
        if (strtolower(strval($c)) === $low) {
            return true;
        }
    }
    return false;
}

/** نسخه 2.6.20: دکمه پرداخت حداقل مبلغ زیر پیام مبلغ دلخواه */
function botMinDepositKeyboard($min, $show_min_btn = true, $back_callback = 'backuser', $back_label = null)
{
    global $textbotlang;
    $min = intval($min);
    $rows = [];
    if ($min > 0 && $show_min_btn) {
        // نسخه 2.6.97: اعداد دکمه با ارقام انگلیسی (قبلاً به فارسی تبدیل میشد)
        $minLabel = number_format($min);
        $rows[] = [['text' => '💰 پرداخت حداقل مبلغ · ' . $minLabel . ' تومان', 'callback_data' => 'dep_min_go']];
    }
    $rows[] = [['text' => $back_label ?? ($textbotlang['users']['backhome'] ?? '🏠 بازگشت'), 'callback_data' => $back_callback]];
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

