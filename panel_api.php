<?php

// Pure helpers shared by the HTTP client and the offline compatibility tests.
function botSafeStr($value, $fallback = '')
{
    if (is_string($value) || is_numeric($value)) {
        return (string) $value;
    }
    if (is_array($value)) {
        foreach (['msg', 'message', 'detail', 'error'] as $key) {
            if (isset($value[$key])) {
                $text = botSafeStr($value[$key]);
                if ($text !== '') return $text;
            }
        }
        foreach ($value as $key => $item) {
            if (!is_int($key)) continue;
            $text = botSafeStr($item);
            if ($text !== '') return $text;
        }
    }
    return $fallback;
}

function botUserPath($type, $version, $username)
{
    // A numeric username on v6 must never be sent to the ID endpoint.
    $legacy = $type === 'marzban' ||
        (preg_match('/^(?:v|version\s*)?(\d+)\.\d+/i', trim(botSafeStr($version)), $m) && (int) $m[1] < 6);
    return '/api/user/' . ($legacy ? '' : 'by-username/') . rawurlencode($username);
}

function botSubscriptionUrl($base, $value)
{
    if (is_array($value)) $value = $value[0] ?? null;
    if (!is_string($value)) return '';
    $value = trim($value);
    if ($value === '' || preg_match('/\s|[<>"]/', $value) || strpos($value, '//') === 0) return '';
    if (!preg_match('~^https?://~i', $value)) {
        if (strpos($value, ':') !== false || strpos($value, '/') === false) return '';
        $value = rtrim($base, '/') . '/' . ltrim($value, '/');
    }
    if (!filter_var($value, FILTER_VALIDATE_URL) || parse_url($value, PHP_URL_USER) !== null) return '';
    if (trim((string) parse_url($value, PHP_URL_PATH), '/') === '' || rtrim($value, '/') === rtrim($base, '/')) return '';
    return $value;
}

function botUserResponse($method, $code, $body, $username)
{
    $data = is_string($body) ? json_decode($body, true) : null;
    $detail = $data['detail'] ?? $data['message'] ?? null;
    if ($code < 200 || $code >= 300 || $body === false || $code === 202) {
        $missing = $method === 'GET' && $code === 404 && is_string($detail)
            && preg_match('/^user (?:not found|does not exist)\.?$/iD', trim($detail));
        return ['detail' => botSafeStr($detail) ?: 'Panel HTTP ' . $code, 'http_code' => $code,
            'missing_user' => (bool) $missing];
    }
    if ($method === 'DELETE' && ($code === 204 || trim($body) === '' || trim($body) === 'null')) {
        return ['username' => $username];
    }
    if (!is_array($data) || !empty($data['detail']) || !empty($data['error'])
        || ($data['success'] ?? true) === false
        || ($method === 'DELETE' && $data !== [] && ($data['username'] ?? null) !== $username && ($data['success'] ?? null) !== true)
        || ($method !== 'DELETE' && (!is_string($data['username'] ?? null)
            || strcasecmp($data['username'], $username) !== 0))) {
        return ['detail' => botSafeStr($detail) ?: 'Invalid panel response', 'http_code' => $code];
    }
    unset($data['missing_user']);
    return $data;
}

function botPanelLinks($links)
{
    if (!is_array($links)) return [];
    return array_values(array_filter($links, static function ($link) {
        return is_string($link) && trim($link) !== '';
    }));
}

function botPanelChangeConfirmed($result, $changes)
{
    if (empty($result['username']) || isset($result['detail'])) return false;
    foreach (['data_limit', 'status', 'expire'] as $key) {
        if (!array_key_exists($key, $changes)) continue;
        if (!array_key_exists($key, $result)) return false;
        $actual = $result[$key];
        if ($key === 'status') {
            if ($actual !== $changes[$key]) return false;
            continue;
        }
        if ($actual === null) $actual = 0;
        if ($key === 'expire' && is_string($actual) && !is_numeric($actual)) {
            $actual = strtotime($actual);
        }
        if (!is_numeric($actual) || (int) $actual !== (int) $changes[$key]) return false;
    }
    return true;
}

function isPanelUserMissing($dataUser)
{
    return ($dataUser['status'] ?? '') === 'Unsuccessful'
        && ($dataUser['http_code'] ?? 0) === 404 && ($dataUser['missing_user'] ?? false) === true;
}

function botPanelFailure($response)
{
    return ['status' => 'Unsuccessful', 'msg' => botSafeStr($response['detail'] ?? null, 'Invalid panel response'),
        'http_code' => $response['http_code'] ?? 0, 'missing_user' => $response['missing_user'] ?? false];
}

function botPanelUsageValid($data)
{
    foreach (['data_limit', 'used_traffic'] as $key) {
        if (!array_key_exists($key, $data)) return false;
        if ($key === 'data_limit' && $data[$key] === null) continue;
        if (!is_numeric($data[$key]) || $data[$key] < 0) return false;
    }
    return is_string($data['status'] ?? null) && $data['status'] !== '';
}
