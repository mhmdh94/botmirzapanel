<?php
require_once 'functions.php';

# timeoutهای مشترک برای جلوگیری از گیر کردن workerها
function marzban_curl_init()
{
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);  // حداکثر ۵ ثانیه برای اتصال
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);         // حداکثر ۱۰ ثانیه کل درخواست
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    return $ch;
}
#-----------------------------#

/**
 * آخرین خطای خواندن گروه/اتصال پنل (برای پیام واضح‌تر به ادمین)
 */
function panel_set_last_error($code, $message = '')
{
    $GLOBALS['panel_api_last_error'] = [
        'code' => strval($code),
        'message' => strval($message),
        'time' => time(),
    ];
}

function panel_get_last_error()
{
    return is_array($GLOBALS['panel_api_last_error'] ?? null) ? $GLOBALS['panel_api_last_error'] : null;
}

/**
 * تشخیص علت نداشتن group_ids و متن فارسی مناسب
 */
function diagnose_panel_group_failure($location)
{
    $location = strval($location);
    $panel = select("marzban_panel", "*", "name_panel", $location, "select");
    if (!$panel || !is_array($panel)) {
        return 'پنل «' . $location . '» در ربات یافت نشد. از مدیریت پنل‌ها تنظیمات را چک کنید.';
    }
    // رفرش توکن برای تشخیص اتصال
    update("marzban_panel", "datelogin", null, "name_panel", $location);
    $tok = token_panel($panel['id']);
    if (!is_array($tok) || empty($tok['access_token'])) {
        $err = '';
        if (is_array($tok)) {
            $err = strval($tok['errror'] ?? $tok['error'] ?? $tok['detail'] ?? $tok['msg'] ?? '');
        }
        $err_l = mb_strtolower($err, 'UTF-8');
        if ($err !== '' && (
            strpos($err_l, 'timed out') !== false
            || strpos($err_l, 'timeout') !== false
            || strpos($err_l, 'could not resolve') !== false
            || strpos($err_l, 'failed to connect') !== false
            || strpos($err_l, 'connection') !== false
            || strpos($err_l, 'curl') !== false
            || strpos($err_l, 'ssl') !== false
            || strpos($err_l, 'network') !== false
        )) {
            return 'ارتباط با پنل برقرار نشد (قطع شبکه/DNS یا خاموش بودن سرور پنل). پنل را از نظر دسترسی و روشن بودن چک کنید.'
                . ($err !== '' ? "\nجزئیات: " . $err : '');
        }
        if ($err !== '' && (
            stripos($err, 'password') !== false
            || stripos($err, 'Incorrect') !== false
            || stripos($err, '401') !== false
            || stripos($err, 'Unauthorized') !== false
        )) {
            return 'ورود به پنل ناموفق بود (نام کاربری یا رمز اشتباه). تنظیمات پنل در ربات را بررسی کنید.';
        }
        return 'پنل در دسترس نیست یا پاسخ معتبری نداد. احتمالاً پنل قطع است یا آدرس/پورت اشتباه است.'
            . ($err !== '' ? "\nجزئیات: " . $err : '');
    }
    $resp = get_groups($location);
    $list = function_exists('_extract_groups_array') ? _extract_groups_array($resp) : [];
    if (!is_array($list) || count($list) === 0) {
        $last = panel_get_last_error();
        $code = is_array($last) ? strval($last['code'] ?? '') : '';
        if (in_array($code, ['token_failed', 'connection', 'http_error', 'empty_response'], true)) {
            return 'پنل وصل شد ولی خواندن گروه‌ها ناموفق بود (قطعی موقت یا خطای API). چند دقیقه بعد دوباره تلاش کنید یا وضعیت پنل را چک کنید.';
        }
        return 'پنل در دسترس است ولی هیچ گروهی برای ادمین تعریف نشده. در پاسارگارد حداقل یک گروه برای این ادمین بسازید.';
    }
    return 'گروه پنل قابل استفاده نبود. تنظیمات inbound/گروه پنل را در ربات و پاسارگارد بررسی کنید.';
}

function token_panel($code_panel){
    $panel = select("marzban_panel","*","id",$code_panel,"select");
    if (!$panel || !is_array($panel)) {
        return ['error' => 'panel_not_found', 'access_token' => null];
    }
    if(($panel['datelogin'] ?? null) != null){
        $date = json_decode($panel['datelogin'],true);
        if(isset($date['time'])){
        $timecurrent = time();
        $start_date = time() - strtotime($date['time']);
        if($start_date <= 3600){
            return $date;
        }
        }
    }
    $url_get_token = $panel['url_panel'].'/api/admin/token';
    $data_token = array(
        'username' => $panel['username_panel'],
        'password' => $panel['password_panel']
    );
    $options = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_CONNECTTIMEOUT_MS => 5000,
        CURLOPT_TIMEOUT_MS => 10000,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_POSTFIELDS => http_build_query($data_token),
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/x-www-form-urlencoded',
            'accept: application/json'
        )
    );
    $curl_token = curl_init($url_get_token);
    curl_setopt_array($curl_token, $options);
    $token = curl_exec($curl_token);
    if (curl_error($curl_token)) {
        $token = [];
        $token['errror'] = curl_error($curl_token);
        if (function_exists('botPanelHealthMark')) {
            botPanelHealthMark($panel['name_panel'] ?? '', false, 'net: ' . $token['errror']);
        }
        return $token;
    }
    curl_close($curl_token);

    $body = json_decode( $token, true);
    if(isset($body['access_token'])){
        $time = date('Y/m/d H:i:s');
        $data = json_encode(array(
            'time' => $time,
            'access_token' => $body['access_token']
            ));
        update("marzban_panel","datelogin",$data,'name_panel',$panel['name_panel']);
        if (function_exists('botPanelHealthMark')) {
            botPanelHealthMark($panel['name_panel'], true);
        }
    }
    if (!(is_array($body) && isset($body['access_token'])) && function_exists('botPanelHealthMark')) {
        botPanelHealthMark($panel['name_panel'] ?? '', false, is_array($body) ? json_encode($body['detail'] ?? $body, JSON_UNESCAPED_UNICODE) : 'invalid response');
    }
    return $body;
}

#-----------------------------#

function getuser($usernameac,$location)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location,"select");
    if (!$marzban_list_get || !is_array($marzban_list_get)) {
        return ['detail' => 'Panel Not Found', 'username' => null];
    }
    $Check_token = token_panel($marzban_list_get['id']);
    if (!is_array($Check_token) || empty($Check_token['access_token'])) {
        $te = is_array($Check_token) ? strval($Check_token['errror'] ?? $Check_token['error'] ?? $Check_token['detail'] ?? '') : '';
        return ['detail' => ($te !== '' ? $te : 'ارتباط با پنل برقرار نشد'), 'username' => null];
    }
    $url =  $marzban_list_get['url_panel'].'/api/user/' . $usernameac;
    $header_value = 'Bearer ';

    $ch = marzban_curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Accept: application/json',
        'Authorization: ' . $header_value .  $Check_token['access_token']
    ));

    $output = curl_exec($ch);
    $__http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $__curl_err = curl_error($ch);
    curl_close($ch);
    @file_put_contents(__DIR__ . '/diag_getuser.log', date('Y-m-d H:i:s') . " | url={$url} | http={$__http_code} | curl_err={$__curl_err} | body=" . substr(strval($output), 0, 2000) . "\n\n", FILE_APPEND);
    if ($output === false || $output === null || $output === '') {
        return ['detail' => 'پاسخ خالی از پنل (قطع یا timeout)', 'username' => null];
    }
    $data_useer = json_decode($output, true);
    if (!is_array($data_useer)) {
        return ['detail' => 'پاسخ نامعتبر از پنل', 'username' => null];
    }
    return $data_useer;
}
#-----------------------------#
function ResetUserDataUsage($usernameac,$location)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location,"select");
    $Check_token = token_panel($marzban_list_get['id']);
    $url =  $marzban_list_get['url_panel'].'/api/user/' . $usernameac.'/reset';
    $header_value = 'Bearer ';

    $ch = marzban_curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST , true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Accept: application/json',
        'Authorization: ' . $header_value .  $Check_token['access_token']
    ));

    $output = curl_exec($ch);
    curl_close($ch);
    $data_useer = json_decode($output, true);
    return $data_useer;
}
#-----------------------------#
function adduser($username,$expire,$data_limit,$location,$is_test = false)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location,"select");
    if (!$marzban_list_get || !is_array($marzban_list_get)) {
        return json_encode(['detail' => 'Panel Not Found', 'msg' => 'Panel Not Found', 'username' => null], JSON_UNESCAPED_UNICODE);
    }
    $Check_token = token_panel($marzban_list_get['id']);
    if (!is_array($Check_token) || empty($Check_token['access_token'])) {
        $te = is_array($Check_token) ? strval($Check_token['errror'] ?? $Check_token['error'] ?? $Check_token['detail'] ?? '') : '';
        $msg = $te !== '' ? $te : 'ارتباط با پنل برقرار نشد (قطع شبکه یا خاموش بودن سرور پنل)';
        return json_encode(['detail' => $msg, 'msg' => $msg, 'username' => null], JSON_UNESCAPED_UNICODE);
    }
    $url = $marzban_list_get['url_panel']."/api/user";
    $header_value = 'Bearer ';
    
    // گروه را از خود پنل می‌خوانیم (بدون ساخت mirza_paid / mirza_test)
    $data = array(
        "data_limit" => $data_limit,
        "username" => $username
    );
    // proxies فقط اگر در پنل تنظیم شده باشد (حالت قدیمی)
    if (!empty($marzban_list_get['proxies']) && $marzban_list_get['proxies'] != "null") {
        $decoded_proxies = json_decode($marzban_list_get['proxies'], true);
        if (is_array($decoded_proxies) && count($decoded_proxies) > 0) {
            $data["proxies"] = $decoded_proxies;
        }
    }

    // group_ids الزامی در پاسارگارد — همه گروه‌های ادمین پنل
    $group_ids = resolve_panel_group_ids($location, $is_test, $marzban_list_get);
    if (!is_array($group_ids) || count($group_ids) === 0) {
        // تلاش مجدد با رفرش توکن
        update("marzban_panel", "datelogin", null, "name_panel", $location);
        $group_ids = resolve_panel_group_ids($location, $is_test, $marzban_list_get);
    }
    if (is_array($group_ids) && count($group_ids) > 0) {
        $data['group_ids'] = array_map('intval', array_values($group_ids));
    } else {
        if (function_exists('botErrorLog')) { botErrorLog('adduser no group_ids', ['panel' => $location], 'ERROR', 'panel'); } else { error_log("marzban adduser: no group_ids for panel={$location}"); }
        $diag = function_exists('diagnose_panel_group_failure')
            ? diagnose_panel_group_failure($location)
            : 'خواندن گروه از پنل ناموفق بود. اتصال پنل و تعریف گروه را بررسی کنید.';
        return json_encode([
            'detail' => $diag,
            'msg' => 'no_group_ids',
            'username' => null,
            'status' => 'Unsuccessful',
        ], JSON_UNESCAPED_UNICODE);
    }

    if ($marzban_list_get['inbounds'] != null && $marzban_list_get['inbounds'] != "null") {
        $decoded_inbounds = json_decode($marzban_list_get['inbounds'], true);
        if (is_array($decoded_inbounds) && count($decoded_inbounds) > 0) {
            $data['inbounds'] = $decoded_inbounds;
        }
    }
    if($expire == "0"){
        $data['expire'] = 0;
    }else {
        if($marzban_list_get['onholdstatus'] == "ononhold"){
            $data["expire"] = 0;
            $data["status"] = "on_hold";
            $data["on_hold_expire_duration"] = $expire - time();
        }else{
        $data['expire'] = $expire;
        }
    }
    $payload = json_encode($data);

    $ch = marzban_curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Accept: application/json',
        'Authorization: ' . $header_value .  $Check_token['access_token'],
        'Content-Type: application/json'
    ));
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);

    $response = curl_exec($ch);
    curl_close($ch);

    return $response;
}
//----------------------------------
function Get_System_Stats($location){
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location,"select");
    $Check_token = token_panel($marzban_list_get['id']);
    $url =  $marzban_list_get['url_panel'].'/api/system';
    $header_value = 'Bearer ';

    $ch = marzban_curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Accept: application/json',
        'Authorization: ' . $header_value .  $Check_token['access_token'],
    ));

    $output = curl_exec($ch);
    curl_close($ch);
    $Get_System_Stats = json_decode($output, true);
    return $Get_System_Stats;
}
//----------------------------------
function removeuser($location,$username)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location,"select");
    $Check_token = token_panel($marzban_list_get['id']);
    $url =  $marzban_list_get['url_panel'].'/api/user/'.$username;
    $header_value = 'Bearer ';

    $ch = marzban_curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Accept: application/json',
        'Authorization: ' . $header_value .  $Check_token['access_token']
    ));

    $output = curl_exec($ch);
    curl_close($ch);
    $data_useer = json_decode($output, true);
    return $data_useer;
}
//----------------------------------
function Modifyuser($location,$username,array $data)
{
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location,"select");
    $Check_token = token_panel($marzban_list_get['id']);
    $url =  $marzban_list_get['url_panel'].'/api/user/'.$username;
    $payload = json_encode($data);
$ch = marzban_curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
$headers = array();
$headers[] = 'Accept: application/json';
$headers[] = 'Authorization: Bearer '.$Check_token['access_token'];
$headers[] = 'Content-Type: application/json';
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

$result = curl_exec($ch);
curl_close($ch);
     $data_useer = json_decode($result, true);
    return $data_useer;
}

#-----------------------------------------------#
function revoke_sub($username,$location)
{
    global $connect;
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location,"select");
    $Check_token = token_panel($marzban_list_get['id']);
    $usernameac = $username;
    $url =  $marzban_list_get['url_panel'].'/api/user/' . $usernameac.'/revoke_sub';
    $header_value = 'Bearer ';

    $ch = marzban_curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST , true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Accept: application/json',
        'Authorization: ' . $header_value .  $Check_token['access_token']
    ));

    $output = curl_exec($ch);
    curl_close($ch);
    $data_useer = json_decode($output, true);
    return $data_useer;
}

//----------------------------------
// Check if Marzban version is above 0.8.4
function is_marzban_version_above_084($location) {
    try {
        $system_stats = Get_System_Stats($location);
        if (isset($system_stats['version'])) {
            $version = $system_stats['version'];
            // Extract numeric version part (e.g., from 'beta 1.0.0' get '1.0.0')
            if (preg_match('/(\d+\.\d+\.\d+)/', $version, $matches)) {
                $numeric_version = $matches[1];
            } else {
                $numeric_version = $version; // fallback if no match
            }
            return version_compare($numeric_version, '0.8.4', '>');
        }
    } catch (Exception $e) {
        error_log("Error checking Marzban version: " . $e->getMessage());
    }
    return false;
}

//----------------------------------
// Get all available inbounds for a panel
function get_all_inbounds($location) {
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location, "select");
    $Check_token = token_panel($marzban_list_get['id']);
    $url = $marzban_list_get['url_panel'] . '/api/inbounds';
    $header_value = 'Bearer ';

    $ch = marzban_curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Accept: application/json',
        'Authorization: ' . $header_value . $Check_token['access_token']
    ));

    $output = curl_exec($ch);
    curl_close($ch);
    $inbounds = json_decode($output, true);
    
    // Extract inbound tags
    $inbound_tags = array();
    if (is_array($inbounds)) {
        foreach ($inbounds as $inbound) {
            if (isset($inbound['tag'])) {
                $inbound_tags[] = $inbound['tag'];
            }
        }
    }
    
    return $inbound_tags;
}

//----------------------------------
// NEW: Fetch inbound tags via /api/cores (more reliable for newer Marzban versions)
function get_inbound_tags_from_cores($location) {
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location, "select");
    $Check_token = token_panel($marzban_list_get['id']);
    $url = rtrim($marzban_list_get['url_panel'], '/') . '/api/cores';
    $header_value = 'Bearer ';

    $ch = marzban_curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPGET, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Accept: application/json',
        'Authorization: ' . $header_value . $Check_token['access_token']
    ));

    $output = curl_exec($ch);
    curl_close($ch);

    $cores_data = json_decode($output, true);
    $all_inbound_tags = array();

    if (isset($cores_data['cores']) && is_array($cores_data['cores'])) {
        foreach ($cores_data['cores'] as $core) {
            if (isset($core['config']['inbounds']) && is_array($core['config']['inbounds'])) {
                foreach ($core['config']['inbounds'] as $inbound) {
                    if (isset($inbound['tag'])) {
                        $all_inbound_tags[] = $inbound['tag'];
                    }
                }
            }
        }
    }
    $all_inbound_tags = array_values(array_unique($all_inbound_tags));
    return $all_inbound_tags;
}

//----------------------------------
// Helper: normalize groups response and return array of group objects
function _extract_groups_array($existing_groups) {
    if (!is_array($existing_groups)) {
        return array();
    }
    // شکل استاندارد پاسارگارد/مرزبان: { "groups": [ {...}, ... ], "total": N }
    foreach (array('groups', 'data', 'items', 'result') as $key) {
        if (isset($existing_groups[$key]) && is_array($existing_groups[$key])) {
            return array_values($existing_groups[$key]);
        }
    }
    // خود پاسخ یک لیست است
    $keys = array_keys($existing_groups);
    $numeric = true;
    foreach ($keys as $k) {
        if (!is_int($k) && !(is_string($k) && ctype_digit(strval($k)))) {
            $numeric = false;
            break;
        }
    }
    if ($numeric && count($existing_groups) > 0) {
        return array_values($existing_groups);
    }
    // تک‌گروه
    if (isset($existing_groups['id']) && (isset($existing_groups['name']) || isset($existing_groups['inbound_tags']))) {
        return array($existing_groups);
    }
    return array();
}

// Helper: get single group by name (case-insensitive)
function get_group_by_name($location, $group_name) {
    $existing_groups = get_groups($location);
    $groups_list = _extract_groups_array($existing_groups);
    foreach ($groups_list as $g) {
        if (isset($g['name']) && strcasecmp($g['name'], $group_name) === 0) {
            return $g;
        }
    }
    return null;
}

// Create a group in Marzban (updated to auto-populate inbound_tags like working sample)
function create_group($location, $group_name, $inbound_tags = null) {
    // Avoid duplicate creation attempt if it already exists
    $existing = get_group_by_name($location, $group_name);
    if ($existing !== null) {
        return $existing; // Return existing group instead of creating new duplicate
    }
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location, "select");
    $Check_token = token_panel($marzban_list_get['id']);
    $url = rtrim($marzban_list_get['url_panel'], '/') . '/api/group';
    $header_value = 'Bearer ';

    // If no inbound tags explicitly passed, try to fetch from /api/cores first, then fallback to previous method
    if ($inbound_tags === null || !is_array($inbound_tags) || count($inbound_tags) === 0) {
        $inbound_tags = get_inbound_tags_from_cores($location);
        if (count($inbound_tags) === 0) {
            // Fallback to old /api/inbounds endpoint if cores returned nothing
            $inbound_tags = get_all_inbounds($location);
        }
    }

    $data = array(
        "name" => $group_name
    );

    if (is_array($inbound_tags) && count($inbound_tags) > 0) {
        $data["inbound_tags"] = array_values($inbound_tags);
    }

    $payload = json_encode($data);

    $ch = marzban_curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Accept: application/json',
        'Authorization: ' . $header_value . $Check_token['access_token'],
        'Content-Type: application/json'
    ));
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Basic debug logging (can be removed/adjusted)
    if ($http_code !== 200 && $http_code !== 201) {
        error_log('create_group failed: HTTP ' . $http_code . ' response: ' . $response);
    }

    return json_decode($response, true);
}

//----------------------------------
// Get all groups from Marzban
function get_groups($location) {
    $marzban_list_get = select("marzban_panel", "*", "name_panel", $location, "select");
    if (!$marzban_list_get || !is_array($marzban_list_get)) {
        if (function_exists('panel_set_last_error')) {
            panel_set_last_error('panel_missing', 'panel row not found');
        }
        return null;
    }
    $Check_token = token_panel($marzban_list_get['id']);
    if (!is_array($Check_token) || empty($Check_token['access_token'])) {
        if (function_exists('botErrorLog')) { botErrorLog('get_groups token failed', ['panel' => $location, 'token_resp' => is_array($Check_token) ? array_intersect_key($Check_token, array_flip(['error','errror','detail','msg'])) : null], 'ERROR', 'panel'); } else { error_log("get_groups: token failed for {$location}"); }
        if (function_exists('panel_set_last_error')) {
            $te = is_array($Check_token) ? strval($Check_token['errror'] ?? $Check_token['error'] ?? $Check_token['detail'] ?? '') : '';
            panel_set_last_error('token_failed', $te !== '' ? $te : 'no access_token');
        }
        return null;
    }
    $base = rtrim(strval($marzban_list_get['url_panel']), '/');
    $token = $Check_token['access_token'];
    // endpoints پاسارگارد: GET /api/groups  و  GET /api/groups/simple?all=true
    // نسخه 2.6.140: endpoint سبک (simple) اول امتحان میشود چون در اکثر نقشهای ادمین پاسارگارد مجاز است،
    // در حالی که /api/groups کامل معمولاً نیاز به دسترسی groups.read دارد که خیلی نقشها ندارند (باعث 403 و لاگ اضافه میشد)
    $urls = array(
        $base . '/api/groups/simple?all=true',
        $base . '/api/groups/simple?offset=0&limit=200',
        $base . '/api/groups?offset=0&limit=200',
        $base . '/api/groups',
        $base . '/api/group',
    );
    $__gg_last_err = null;
    foreach ($urls as $url) {
        $ch = marzban_curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Accept: application/json',
            'Authorization: Bearer ' . $token
        ));
        $output = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);
        if ($output === false || $code === 0) {
            if (function_exists('panel_set_last_error')) {
                panel_set_last_error('connection', 'curl failed or http 0');
            }
            $__gg_last_err = ['panel' => $location, 'http' => $code, 'url' => $url, 'body' => 'curl failed or http 0'];
            continue;
        }
        // اگر 401 بود توکن را تازه کن و یک‌بار دیگر همین URL
        if ($code === 401) {
            update("marzban_panel", "datelogin", null, "name_panel", $location);
            $Check_token = token_panel($marzban_list_get['id']);
            if (!is_array($Check_token) || empty($Check_token['access_token'])) {
                continue;
            }
            $token = $Check_token['access_token'];
            $ch = marzban_curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_HTTPGET, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Accept: application/json',
                'Authorization: Bearer ' . $token
            ));
            $output = curl_exec($ch);
            $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
            curl_close($ch);
        }
        if ($code >= 400 || $output === false) {
            $__gg_last_err = ['panel' => $location, 'http' => $code, 'url' => $url, 'body' => substr(strval($output), 0, 200)];
            if (function_exists('panel_set_last_error')) {
                if ($code === 521 || $code === 522 || $code === 523 || $code === 525 || $code === 0) {
                    panel_set_last_error('connection', "HTTP {$code}");
                } else {
                    panel_set_last_error('http_error', "HTTP {$code}");
                }
            }
            continue;
        }
        $decoded = json_decode($output, true);
        if (!is_array($decoded)) {
            continue;
        }
        $list = _extract_groups_array($decoded);
        if (count($list) > 0) {
            return array('groups' => $list, 'total' => count($list));
        }
    }
    // نسخه 2.6.142: فقط وقتی همه endpoint ها شکست خوردند یکبار لاگ/گزارش بده (نه برای هر URL جدا) تا اسپم خطا به ادمین کم شود
    if ($__gg_last_err !== null) {
        if (function_exists('botErrorLog')) { botErrorLog('get_groups HTTP error', $__gg_last_err, 'ERROR', 'panel'); } else { error_log('get_groups HTTP ' . ($__gg_last_err['http'] ?? '')); }
    } else {
        if (function_exists('botErrorLog')) { botErrorLog('get_groups empty', ['panel' => $location], 'WARN', 'panel'); } else { error_log("get_groups: no groups for panel={$location}"); }
    }
    if (function_exists('panel_set_last_error')) {
        $prev = panel_get_last_error();
        if (!$prev || ($prev['code'] ?? '') === '') {
            panel_set_last_error('empty_groups', 'no groups in response');
        }
    }
    return null;
}

//----------------------------------
// Ensure default groups exist for Marzban >0.8.4 (now passes inbound_tags) (updated to avoid duplicates)

/**
 * انتخاب group_ids از گروه‌های موجود در پنل پاسارگارد/مرزبان
 * اولویت:
 * 1) inboundid عددی = همان id گروه
 * 2) inboundid متنی = نام گروه
 * 3) اکانت تست → گروهی که نامش test/تست دارد
 * 4) همه گروه‌های فعال موجود در پنل (هرچه ادمین تعریف کرده)
 */
function resolve_panel_group_ids($location, $is_test = false, $panel_row = null)
{
    if ($panel_row === null) {
        $panel_row = select("marzban_panel", "*", "name_panel", $location, "select");
    }
    $resp = get_groups($location);
    $list = _extract_groups_array($resp);
    if (!is_array($list) || count($list) === 0) {
        if (function_exists('botErrorLog')) { botErrorLog('resolve_panel_group_ids empty', ['panel' => $location], 'WARN', 'panel'); } else { error_log("resolve_panel_group_ids: empty for {$location}"); }
        return null;
    }

    $ids_all = array();
    $by_name = array();
    foreach ($list as $g) {
        if (!is_array($g)) {
            continue;
        }
        // پشتیبانی از id به صورت عدد یا رشته
        $id = null;
        if (isset($g['id'])) {
            $id = intval($g['id']);
        } elseif (isset($g['group_id'])) {
            $id = intval($g['group_id']);
        }
        if ($id === null || $id <= 0) {
            continue;
        }
        if (!empty($g['is_disabled']) || !empty($g['disabled'])) {
            continue;
        }
        $ids_all[] = $id;
        $n = isset($g['name']) ? strtolower(trim(strval($g['name']))) : '';
        if ($n !== '') {
            $by_name[$n] = $id;
        }
    }
    $ids_all = array_values(array_unique($ids_all));
    if (count($ids_all) === 0) {
        return null;
    }

    // اگر ادمین در inboundid یک id یا نام مشخص کرده فقط همان
    if ($panel_row && isset($panel_row['inboundid'])) {
        $pref = trim(strval($panel_row['inboundid']));
        if ($pref !== '' && $pref !== '0' && $pref !== 'null') {
            if (ctype_digit($pref)) {
                return array(intval($pref));
            }
            $key = strtolower($pref);
            if (isset($by_name[$key])) {
                return array($by_name[$key]);
            }
        }
    }

    // اکانت تست: گروه تست اگر باشد
    if ($is_test) {
        foreach ($by_name as $n => $id) {
            if (strpos($n, 'test') !== false || strpos($n, 'تست') !== false) {
                return array($id);
            }
        }
    }

    // پیش‌فرض: همه گروه‌های موجود برای ادمین پنل
    return $ids_all;
}

function ensure_default_groups($location) {
    static $already_ran = array();
    if (isset($already_ran[$location])) { return array(); }
    $already_ran[$location] = true; // guard for repeated calls within same request
    try {
        if (!is_marzban_version_above_084($location)) {
            return false; // Not needed for older versions
        }

        $existing_groups_resp = get_groups($location);
        $groups_list = _extract_groups_array($existing_groups_resp);
        $group_names = array();
        foreach ($groups_list as $group) {
            if (isset($group['name'])) {
                $group_names[] = strtolower($group['name']); // case-insensitive tracking
            }
        }

        // دیگر گروه‌های mirza_paid / mirza_test ساخته نمی‌شوند.
        // گروه از پنل (گروه‌های موجود ادمین) خوانده می‌شود.
        return array();
    } catch (Exception $e) {
        error_log("Error ensuring default groups: " . $e->getMessage());
        return false;
    }
}


#-----------------------------#
# ادمین‌های پنل (برای خرید حجم Reseller) — جدا از یوزر VPN
#-----------------------------#

/**
 * توکن برای پنل ریسلر مستقل (جدول reseller_panel_cfg — بدون marzban_panel)
 */
function token_reseller_standalone($panel_row)
{
    global $pdo;
    if (!is_array($panel_row)) {
        return ['error' => true];
    }
    $token = $panel_row['token'] ?? null;
    $token_time = intval($panel_row['token_time'] ?? 0);
    if ($token && $token_time > 0 && (time() - $token_time) < 3000) {
        return ['access_token' => $token];
    }
    $url = rtrim(strval($panel_row['url_panel'] ?? ''), '/') . '/api/admin/token';
    $data_token = [
        'username' => $panel_row['username_panel'] ?? '',
        'password' => $panel_row['password_panel'] ?? '',
        'grant_type' => 'password',
    ];
    $ch = marzban_curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data_token));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/x-www-form-urlencoded',
        'accept: application/json',
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    $body = json_decode($raw, true);
    if (!is_array($body) || empty($body['access_token'])) {
        return is_array($body) ? $body : ['error' => true, 'detail' => 'token failed'];
    }
    // کش در جدول اختصاصی
    try {
        if (function_exists('ensureResellerPanelTable')) {
            ensureResellerPanelTable();
        }
        $st = $pdo->prepare("UPDATE reseller_panel_cfg SET token = ?, token_time = ? WHERE id = 1");
        $st->execute([strval($body['access_token']), time()]);
    } catch (Throwable $e) {
        error_log('token_reseller cache: ' . $e->getMessage());
    }
    return $body;
}

function _token_for_any_panel($panel_row)
{
    if (is_array($panel_row) && !empty($panel_row['is_reseller_cfg'])) {
        return token_reseller_standalone($panel_row);
    }
    if (is_array($panel_row) && !empty($panel_row['id']) && empty($panel_row['is_reseller_cfg'])) {
        return token_panel(intval($panel_row['id']));
    }
    return ['error' => true, 'detail' => 'no panel'];
}

function getPanelAdmin($username, $panel_row)
{
    if (!is_array($panel_row) || empty($panel_row['id'])) {
        return ['error' => true, 'detail' => 'panel invalid'];
    }
    $username = trim(strval($username));
    if ($username === '') {
        return ['error' => true, 'detail' => 'username empty'];
    }
    $Check_token = _token_for_any_panel($panel_row);
    if (!is_array($Check_token) || empty($Check_token['access_token'])) {
        return ['error' => true, 'detail' => 'token failed'];
    }
    $base = rtrim(strval($panel_row['url_panel']), '/');
    $header = [
        'Accept: application/json',
        'Authorization: Bearer ' . $Check_token['access_token'],
    ];
    $paths = [
        $base . '/api/admins?username=' . rawurlencode($username) . '&limit=50',
        $base . '/api/admins/simple?search=' . rawurlencode($username) . '&limit=50',
    ];
    foreach ($paths as $url) {
        $ch = marzban_curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        $output = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);
        if ($output === false || $code < 200 || $code >= 300) {
            continue;
        }
        $data = json_decode($output, true);
        if (!$data) {
            continue;
        }
        $found = _pickPanelAdminFromResponse($data, $username);
        if ($found !== null) {
            return $found;
        }
    }
    return ['error' => true, 'detail' => 'admin not found'];
}

function _pickPanelAdminFromResponse($data, $username)
{
    $username_l = strtolower($username);
    $candidates = [];
    if (isset($data['username']) && is_string($data['username'])) {
        $candidates[] = $data;
    }
    foreach (['admins', 'items', 'data', 'results'] as $key) {
        if (isset($data[$key]) && is_array($data[$key])) {
            foreach ($data[$key] as $row) {
                if (is_array($row)) {
                    $candidates[] = $row;
                }
            }
        }
    }
    if (is_array($data) && array_keys($data) === range(0, count($data) - 1)) {
        foreach ($data as $row) {
            if (is_array($row)) {
                $candidates[] = $row;
            }
        }
    }
    foreach ($candidates as $row) {
        $u = strtolower(strval($row['username'] ?? ''));
        if ($u !== '' && $u === $username_l) {
            return $row;
        }
    }
    return null;
}

/**
 * جستجوی ادمین در پنل‌های پاسارگارد/مرزبان فعال
 * @return array{ok:bool,admin?:array,panel?:array,message?:string}
 */
function findPanelAdminAcrossPanels($username)
{
    global $pdo;
    $username = trim(strval($username));
    if ($username === '') {
        return ['ok' => false, 'message' => 'نام کاربری خالی است.'];
    }
    try {
        $st = $pdo->query("SELECT * FROM marzban_panel WHERE status = 'activepanel' OR status IS NULL OR status = ''");
        $panels = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        try {
            $st = $pdo->query("SELECT * FROM marzban_panel");
            $panels = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable $e2) {
            return ['ok' => false, 'message' => 'خطا در خواندن لیست پنل‌ها.'];
        }
    }
    if (empty($panels)) {
        return ['ok' => false, 'message' => 'هیچ پنلی در ربات ثبت نشده است.'];
    }
    $pg_panels = [];
    foreach ($panels as $p) {
        $type = strtolower(trim(strval($p['type'] ?? '')));
        if (in_array($type, ['pasarguard', 'pasar_guard', 'pasarguard_panel', 'marzban', ''], true) || $type === '') {
            // ترجیح پاسارگارد؛ مرزبان هم API مشابه ادمین دارد
            $pg_panels[] = $p;
        }
    }
    if (empty($pg_panels)) {
        $pg_panels = $panels;
    }
    $last_err = 'ادمین در پنل پیدا نشد.';
    foreach ($pg_panels as $p) {
        $res = getPanelAdmin($username, $p);
        if (is_array($res) && empty($res['error']) && !empty($res['username'])) {
            return ['ok' => true, 'admin' => $res, 'panel' => $p];
        }
        if (is_array($res) && !empty($res['detail'])) {
            $last_err = strval($res['detail']);
        }
    }
    return ['ok' => false, 'message' => 'ادمین «' . $username . '» در هیچ پنلی پیدا نشد. نام را دقیق وارد کنید.'];
}


/**
 * افزودن حجم (گیگ) به ادمین پنل پاسارگارد
 * @return array{success:bool,message:string,old_limit_gb?:float,new_limit_gb?:float}
 */
function addVolumeToPanelAdmin($username, $extra_gb, $panel_row)
{
    $username = trim(strval($username));
    $extra_gb = intval($extra_gb);
    if ($username === '' || $extra_gb <= 0 || !is_array($panel_row)) {
        return ['success' => false, 'message' => 'پارامتر نامعتبر'];
    }
    $admin = getPanelAdmin($username, $panel_row);
    if (!is_array($admin) || !empty($admin['error']) || empty($admin['username'])) {
        return ['success' => false, 'message' => 'ادمین «' . $username . '» در پنل پیدا نشد.'];
    }
    $current_limit = $admin['data_limit'] ?? 0;
    if ($current_limit === null) {
        $current_limit = 0;
    }
    // نامحدود (بعضی پنل‌ها 0 یا null = unlimited)
    // حجم را روی مقدار فعلی اضافه می‌کنیم
    $extra_bytes = $extra_gb * 1024 * 1024 * 1024;
    $new_limit = intval($current_limit) + intval($extra_bytes);

    $Check_token = _token_for_any_panel($panel_row);
    if (!is_array($Check_token) || empty($Check_token['access_token'])) {
        return ['success' => false, 'message' => 'خطا در دریافت توکن پنل'];
    }
    $base = rtrim(strval($panel_row['url_panel']), '/');
    $paths = [
        $base . '/api/admin/by-username/' . rawurlencode($username),
        $base . '/api/admin/' . rawurlencode($username),
    ];
    $payload = json_encode(['data_limit' => $new_limit]);
    $header = [
        'Accept: application/json',
        'Content-Type: application/json',
        'Authorization: Bearer ' . $Check_token['access_token'],
    ];
    $ok = false;
    $last_detail = '';
    foreach ($paths as $url) {
        $ch = marzban_curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        $output = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);
        if ($code >= 200 && $code < 300) {
            $ok = true;
            break;
        }
        $last_detail = is_string($output) ? substr($output, 0, 200) : '';
    }
    if (!$ok) {
        return ['success' => false, 'message' => 'خطا در افزودن حجم به پنل: ' . $last_detail];
    }
    return [
        'success' => true,
        'message' => "✅ {$extra_gb} گیگ به ادمین «{$username}» اضافه شد.",
        'old_limit_gb' => round(intval($current_limit) / (1024 ** 3), 2),
        'new_limit_gb' => round($new_limit / (1024 ** 3), 2),
    ];
}


/**
 * تغییر رمز ادمین پنل (Reseller) — فقط password، حجم دست نمی‌خورد
 */
function changePanelAdminPassword($username, $new_password, $panel_row)
{
    $username = trim(strval($username));
    $new_password = strval($new_password);
    if ($username === '' || $new_password === '' || !is_array($panel_row)) {
        return ['success' => false, 'message' => 'پارامتر نامعتبر'];
    }
    if (function_exists('validateResellerPanelPassword')) {
        $v = validateResellerPanelPassword($new_password);
        if (empty($v['ok'])) {
            return ['success' => false, 'message' => $v['message'] ?? 'رمز عبور نامعتبر است.'];
        }
    } elseif (strlen($new_password) < 8) {
        return ['success' => false, 'message' => 'رمز باید حداقل ۸ کاراکتر باشد.'];
    }
    $admin = getPanelAdmin($username, $panel_row);
    if (!is_array($admin) || !empty($admin['error']) || empty($admin['username'])) {
        return ['success' => false, 'message' => 'ادمین «' . $username . '» در پنل پیدا نشد.'];
    }
    $Check_token = _token_for_any_panel($panel_row);
    if (!is_array($Check_token) || empty($Check_token['access_token'])) {
        return ['success' => false, 'message' => 'خطا در دریافت توکن پنل'];
    }
    $base = rtrim(strval($panel_row['url_panel']), '/');
    $paths = [
        $base . '/api/admin/by-username/' . rawurlencode($username),
        $base . '/api/admin/' . rawurlencode($username),
    ];
    $payload = json_encode(['password' => $new_password]);
    $header = [
        'Accept: application/json',
        'Content-Type: application/json',
        'Authorization: Bearer ' . $Check_token['access_token'],
    ];
    $ok = false;
    $last_detail = '';
    foreach ($paths as $url) {
        $ch = marzban_curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        $output = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);
        if ($code >= 200 && $code < 300) {
            $ok = true;
            break;
        }
        $last_detail = is_string($output) ? substr($output, 0, 200) : '';
    }
    if (!$ok) {
        return ['success' => false, 'message' => 'خطا در تغییر رمز پنل: ' . $last_detail];
    }
    return [
        'success' => true,
        'message' => '✅ رمز ورود ادمین «' . $username . '» با موفقیت تغییر کرد.',
    ];
}

