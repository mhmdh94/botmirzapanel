<?php
function botProtectSecret($value,$maxLength)
{
    $key = getenv('MIRZA_STORAGE_KEY');
    if (!$key) return $value;
    $key = base64_decode($key,true);
    if (!is_string($key) || strlen($key)!==32 || !function_exists('openssl_encrypt')) throw new RuntimeException('Invalid storage key or missing OpenSSL');
    $nonce = random_bytes(12);
    $cipher = openssl_encrypt($value,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$nonce,$tag);
    if ($cipher === false) throw new RuntimeException('Encryption failed');
    $stored = 'mirza:v1:'.base64_encode($nonce.$tag.$cipher);
    if (strlen($stored)>$maxLength) throw new LengthException('Encrypted credential exceeds column size');
    return $stored;
}

function botReadSecret($value)
{
    if (strpos((string)$value,'mirza:v1:')!==0) return $value;
    $key = base64_decode((string)getenv('MIRZA_STORAGE_KEY'),true);
    $raw = base64_decode(substr($value,9),true);
    if (!is_string($key) || strlen($key)!==32 || !is_string($raw) || strlen($raw)<28 || !function_exists('openssl_decrypt')) throw new RuntimeException('Stored credential unavailable');
    $plain = openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
    if ($plain===false) throw new RuntimeException('Stored credential authentication failed');
    return $plain;
}

function botRedact($value, $depth = 0)
{
    if ($depth > 6 || is_object($value)) return '[hidden]';
    if (is_array($value)) {
        foreach ($value as $key=>$item) {
            $value[$key] = preg_match('/pass|token|secret|authorization|api.?key|card|phone|config|subscription|user_text|callback|payload|cookie|raw|body|caption|^text$/i',$key)
                ? '[hidden]' : botRedact($item,$depth+1);
        }
        return $value;
    }
    if (!is_string($value)) return $value;
    return preg_replace([
        '~(?:https?|vless|ss|trojan|vmess)://[^\s]+~i',
        '~(?:bearer\s+|(?:token|secret|pass(?:word)?|api.?key)\s*[:=]\s*)[^\s,]+~i',
        '~\b\d{6,}:[A-Za-z0-9_-]{20,}\b~',
        '~(?<!\d)(?:\d[ -]?){15}\d(?!\d)~',
    ],'[hidden]',$value);
}

// Existing administrators retain their role unless the owner sets MIRZA_ADMIN_ROLES.
function botAdminAccess($uid,$callback,$step)
{
    global $pdo,$adminnumber;
    $roles = json_decode((string)getenv('MIRZA_ADMIN_ROLES'),true);
    if (getenv('MIRZA_ADMIN_ROLES') && !is_array($roles) && (string)$adminnumber !== (string)$uid) return false;
    $role = (string)$adminnumber === (string)$uid ? 'full' : ($roles[$uid] ?? 'full');
    $action = preg_replace('/[^a-z_].*$/is','',(string)($callback ?: $step));
    $allowed = $role === 'full' || ($role === 'receipts' &&
        (preg_match('/^(Confirm_pay_|reject_pay_|rjr_)[a-z0-9_-]+$/iD',$callback) || ($step==='reject-dec' && $callback==='')));
    botQuery($pdo,'INSERT INTO bot_audit(uid,action_name,created) VALUES (?,?,?)',
        $uid,substr(($allowed?'':'deny:').($action ?: 'menu'),0,64),time());
    if (!$allowed) sendmessage($uid,'این بخش برای سطح دسترسی شما فعال نیست.',null,'HTML');
    return (bool)$allowed;
}
