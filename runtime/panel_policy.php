<?php
// Kept separate so callers never have to guess whether a numeric name is an ID.
interface BotPanelRoutes
{
    public function path($username);
}
final class BotMarzbanRoutes implements BotPanelRoutes
{
    public function path($username) { return '/api/user/'.rawurlencode($username); }
}
final class BotPasarGuardRoutes implements BotPanelRoutes
{
    private $legacy;
    public function __construct($version)
    {
        $this->legacy = preg_match('/^(?:v|version\s*)?(\d+)\.\d+/i',trim(botSafeStr($version)),$m) && (int)$m[1] < 6;
    }
    public function path($username)
    {
        return '/api/user/'.($this->legacy ? '' : 'by-username/').rawurlencode($username);
    }
}
function botUserPath($type,$version,$username)
{
    $routes = $type === 'marzban' ? new BotMarzbanRoutes() : new BotPasarGuardRoutes($version);
    return $routes->path($username);
}

function botPanelAvailable($panel)
{
    if (!$panel || in_array($panel['status'] ?? '',['disablepanel','inactive'],true)) return false;
    $name = $panel['name_panel'];
    $health = json_decode((string)@file_get_contents(dirname(__DIR__).'/cron/panel_health.json'),true);
    $state = $health[$name] ?? [];
    if (($state['ok'] ?? true) || ($state['fails'] ?? 0)<2) return true;
    if (time()-(int)($state['checked'] ?? 0)<60) return false;
    $stats = Get_System_Stats($name);
    $ok = is_array($stats) && !empty($stats) && empty($stats['detail']);
    botPanelHealthMark($name,$ok,'System API unavailable');
    return $ok;
}

function botRenewPanel($manager,$invoice,$product)
{
    $panel = $invoice['Service_location'];
    $name = $invoice['username'];
    $days = (int)$product['Service_time'];
    $payload = ['expire'=>$days ? strtotime("+{$days} days") : 0,
        'data_limit'=>(int)$product['Volume_constraint'] * 1073741824];
    $manager->ResetUserDataUsage($panel,$name);
    try {
        $manager->Modifyuser($name,$panel,$payload);
    } catch (Throwable $e) {
        // A reset cannot be undone. Flag the partial operation rather than silently retrying it.
        botTechAlert('renew:'.$invoice['id_invoice'],'⚠️ مصرف ریست شد اما تمدید تأیید نشد. فاکتور '.htmlspecialchars($invoice['id_invoice'],ENT_QUOTES,'UTF-8'));
        throw $e;
    }
}
