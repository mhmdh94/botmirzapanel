<?php
if (PHP_SAPI !== 'cli') exit;
require_once dirname(__DIR__) . '/panel_api.php';

$count = 0;
function checkPanel($actual, $expected)
{
    global $count;
    ++$count;
    if ($actual !== $expected) {
        throw new RuntimeException("Case $count: " . var_export([$actual, $expected], true));
    }
}
foreach ([
    ['marzban', '', '/api/user/'],
    ['pasarguard', 'v5.4.0', '/api/user/'],
    ['pasarguard', '6.0.0', '/api/user/by-username/'],
    ['pasarguard', 'v7.1.0', '/api/user/by-username/'],
    ['pasarguard', '', '/api/user/by-username/'],
] as [$type, $version, $prefix]) {
    checkPanel(botUserPath($type, $version, '123'), $prefix . '123');
}
foreach ([
    [404, 'User not found', true], [404, 'Not Found', false],
    [404, 'Panel Not Found', false], [500, 'User not found', false],
    [403, 'User not found', false], [200, 'User not found', false],
    [404, [['msg'=>'User not found']], false],
] as [$code, $detail, $missing]) {
    $response = botUserResponse('GET', $code, json_encode(['detail'=>$detail]), 'demo');
    checkPanel(isPanelUserMissing(botPanelFailure($response)), $missing);
}
checkPanel(botSafeStr([['type'=>'validation', 'msg'=>'Invalid username']]), 'Invalid username');
foreach (['DELETE', 'POST', 'PUT', 'GET'] as $method) {
    checkPanel(isset(botUserResponse($method, 0, false, 'demo')['detail']), true);
    checkPanel(isset(botUserResponse($method, 502, '<html>', 'demo')['detail']), true);
    checkPanel(isset(botUserResponse($method, 200, '{"username":"demo"}', 'demo')['detail']), false);
}
checkPanel(botUserResponse('DELETE', 204, '', 'demo')['username'], 'demo');
checkPanel(isset(botUserResponse('PUT', 200, '{"username":"other"}', 'demo')['detail']), true);
$base = 'https://example.org';
foreach (['', null, [], '/', $base, 'bad link', '//other.org/a'] as $invalid) {
    checkPanel(botSubscriptionUrl($base, $invalid), '');
}
checkPanel(botSubscriptionUrl($base, ['/sub/a']), $base . '/sub/a');
checkPanel(botSubscriptionUrl($base, 'https://127.0.0.1:8000/sub/a'), 'https://127.0.0.1:8000/sub/a');
foreach ([0, null, '123', [], -1, 'bad'] as $limit) {
    checkPanel(botPanelUsageValid(['status'=>'active','data_limit'=>$limit,'used_traffic'=>0]),
        in_array($limit, [0, null, '123'], true));
}
checkPanel(botPanelLinks([['bad'], 'ss://link', null]), ['ss://link']);
checkPanel(botPanelChangeConfirmed(['username'=>'u', 'data_limit'=>'42'], ['data_limit'=>42]), true);
checkPanel(botPanelChangeConfirmed(['username'=>'u', 'data_limit'=>40], ['data_limit'=>42]), false);
checkPanel(botPanelChangeConfirmed(['username'=>'u', 'expire'=>'2026-01-01T00:00:00Z'], ['expire'=>1767225600]), true);
checkPanel(botPanelChangeConfirmed(['username'=>'u', 'status'=>'active'], ['status'=>'disabled']), false);
checkPanel(botPanelChangeConfirmed(['username'=>'u'], ['expire'=>0]), false);
checkPanel(isset(botUserResponse('DELETE', 202, '', 'demo')['detail']), true);
checkPanel(isset(botUserResponse('DELETE', 200, '{"success":false}', 'demo')['detail']), true);
checkPanel(!empty(botUserResponse('DELETE', 500, '{"detail":""}', 'demo')['detail']), true);
echo "$count panel compatibility checks passed\n";
