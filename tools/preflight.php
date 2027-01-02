<?php
if (PHP_SAPI !== 'cli') exit;
$errors = 0;
function preflight($ok, $message) {
    global $errors;
    echo ($ok ? '[OK] ' : '[CHECK] ').$message.PHP_EOL;
    if (!$ok) ++$errors;
}
$root = dirname(__DIR__);
preflight(PHP_VERSION_ID >= 80100,'PHP 8.1+');
foreach (['pdo_mysql','mysqli','mbstring','curl','zip','gd','openssl','tokenizer'] as $ext) preflight(extension_loaded($ext),$ext);
foreach ([$root,$root.'/cron',sys_get_temp_dir()] as $dir) preflight(is_writable($dir),'Writable: '.$dir);
preflight(is_readable($root.'/vendor/autoload.php'),'Composer autoloader');
if (isset($argv[1]) && $argv[1]==='--database') {
    chdir($root);
    require $root.'/config.php';
    $names = ['user','Payment_report','invoice','DiscountSell','Giftcodeconsumed','Discount'];
    $rows = $pdo->query('SHOW TABLE STATUS')->fetchAll(PDO::FETCH_ASSOC);
    $engines = array_column($rows,'Engine','Name');
    foreach ($names as $name) preflight(($engines[$name] ?? '') === 'InnoDB',$name.' InnoDB');
    preflight(!$pdo->query('SELECT 1 FROM Payment_report GROUP BY id_order HAVING COUNT(*)>1 LIMIT 1')->fetchColumn(),'Unique legacy payment references');
    preflight(!$pdo->query("SELECT 1 FROM invoice WHERE Status='unpaid' GROUP BY id_user,username HAVING COUNT(*)>1 LIMIT 1")->fetchColumn(),'Unambiguous pending invoices');
    preflight(!$pdo->query("SELECT 1 FROM marzban_panel WHERE url_panel NOT LIKE 'https://%' LIMIT 1")->fetchColumn(),'HTTPS panel URLs');
}
exit($errors ? 1 : 0);
