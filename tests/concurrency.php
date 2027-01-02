<?php
if (PHP_SAPI !== 'cli' || getenv('BOT_TEST_MYSQL') !== '1') exit;
require_once dirname(__DIR__).'/runtime/finance.php';
$port = (int)(getenv('BOT_TEST_PORT') ?: 3306);
$db = new PDO("mysql:host=127.0.0.1;port=$port",'root',getenv('MYSQL_ROOT_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if (isset($argv[1])) {
    if (!preg_match('/^mirza_race_[0-9a-f]{16}$/D',$argv[1])) exit(1);
    $db->exec('USE '.$argv[1]);
    $accepted = botApprove($db,'order');
    $debit = botWallet($db,1,-70);
    echo (int)$accepted,':',(int)($debit !== false);
    exit;
}
$name = 'mirza_race_'.bin2hex(random_bytes(8));
$db->exec("CREATE DATABASE $name");
register_shutdown_function(static function () use ($db,$name) { $db->exec("DROP DATABASE $name"); });
$db->exec("USE $name");
$db->exec('CREATE TABLE user (id INT PRIMARY KEY, Balance INT)');
$db->exec('CREATE TABLE invoice (id_invoice VARCHAR(64) PRIMARY KEY, username VARCHAR(100), id_user VARCHAR(64), Status VARCHAR(64))');
$db->exec('CREATE TABLE Payment_report (id INT PRIMARY KEY,id_order VARCHAR(200),id_user VARCHAR(200),payment_Status VARCHAR(200),price INT)');
$db->exec("INSERT INTO user VALUES (1,0)");
$db->exec("INSERT INTO Payment_report VALUES (1,'order','1','waiting',100)");
botMigrate($db);
$cmd = [PHP_BINARY];
if (!php_ini_loaded_file()) $cmd = array_merge($cmd,['-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=pdo_mysql']);
$running = [];
for ($i=0;$i<6;$i++) {
    $proc = proc_open(array_merge($cmd,[__FILE__,$name]),[1=>['pipe','w']],$pipes);
    $running[] = [$proc,$pipes[1]];
}
$receipt = $spent = 0;
foreach ($running as [$proc,$pipe]) {
    $out = trim(stream_get_contents($pipe));
    fclose($pipe);
    if (proc_close($proc) !== 0 || !preg_match('/^[01]:[01]$/D',$out)) throw new Exception("Worker failed: $out");
    $receipt += (int)$out[0];
    $spent += (int)$out[2];
}
if ($receipt !== 1 || $spent !== 1 || botWallet($db,1,0) !== 30) throw new Exception('Race failed');
echo "6 concurrent processes: one receipt, one debit, balance 30\n";
