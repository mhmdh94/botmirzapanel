<?php
if (PHP_SAPI !== 'cli' || getenv('BOT_TEST_MYSQL') !== '1') exit;
$port = (int)(getenv('BOT_TEST_PORT') ?: 3306);
$passworddb = getenv('MYSQL_ROOT_PASSWORD');
$usernamedb = 'root';
$adminnumber = '1001';
$domainhosts = 'example.invalid';
$usernamebot = 'example_bot';
$dbname = 'mirza_upgrade_'.bin2hex(random_bytes(8));
$pdo = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", $usernamedb,$passworddb,[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false
]);
$pdo->exec("CREATE DATABASE $dbname DEFAULT CHARSET utf8mb4");
$pdo->exec("USE $dbname");
$dir = sys_get_temp_dir().'/'.$dbname;
mkdir($dir,0700);
register_shutdown_function(static function () use ($pdo,$dbname,$dir) {
    $pdo->exec("DROP DATABASE $dbname");
    chdir(__DIR__);
    foreach (['config.php','error_log','table.php'] as $f) if (is_file("$dir/$f")) unlink("$dir/$f");
    @rmdir($dir);
});
$connect = new mysqli('127.0.0.1',$usernamedb,$passworddb,$dbname,$port);
$connect->set_charset('utf8mb4');
$root = dirname(__DIR__);
chdir($dir);
file_put_contents('config.php',"<?php // Isolated fixture");
copy("$root/table.php",'table.php');
set_include_path($dir.PATH_SEPARATOR.$root);
ob_start();
require 'table.php';
foreach (['user' => ['prev_user_check', 'prev_user_verified_by', 'prev_user_exempt', 'prev_user_locked'],
          'setting' => ['require_prev_user']] as $table => $required) {
    $columns = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
    if (array_diff($required, $columns)) throw new RuntimeException("Fresh install missing columns in $table");
}
if ($pdo->query("SHOW TABLES LIKE 'category'")->fetchColumn()) throw new RuntimeException('Unexpected category table on fresh install');
if ($pdo->query("SHOW COLUMNS FROM product LIKE 'Category'")->fetchColumn()) throw new RuntimeException('Unexpected category column');
$pdo->exec("ALTER TABLE product ADD Category VARCHAR(600)");
$pdo->exec("CREATE TABLE category (id INT PRIMARY KEY,remark VARCHAR(64))");
$pdo->exec("INSERT INTO category VALUES (1,'legacy')");
require 'table.php';
ob_end_clean();
if ($pdo->query("SELECT remark FROM category WHERE id=1")->fetchColumn() !== 'legacy') throw new RuntimeException('Legacy category lost');
$pdo->exec('ALTER TABLE user DROP COLUMN prev_user_check');
$pdo->exec('ALTER TABLE setting DROP COLUMN require_prev_user');
$pdo->exec("INSERT INTO invoice(id_invoice,id_user,username,Status,price_product) VALUES ('legacy','2002','old','unpaid','45000')");
botMigrate($pdo);
$pdo->query('SELECT prev_user_check FROM user');
$pdo->query('SELECT require_prev_user FROM setting');
function botTableExists($table) {
    global $pdo;
    return (bool)botQuery($pdo, 'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',$table)->fetchColumn();
}
$from_id = 2002;
require "$root/keyboard.php";
botEnsureProductHiddenColumn();
$pdo->exec("INSERT INTO product(code_product,name_product,Location,Category,is_hidden)
    VALUES ('legacy-cat','Legacy catalog item','demo','1',0),
           ('global-cat','Global catalog item','/all',NULL,0),
           ('hidden-cat','Hidden catalog item','demo','1',1),
           ('other-cat','Other panel item','other','1',0)");
$catalog = KeyboardProduct('demo','buy',$textbotlang['users']['customusername']);
foreach (['legacy-cat','global-cat'] as $code) {
    if (!str_contains($catalog,'prodcutservices_'.$code)) throw new RuntimeException("Catalog missing $code");
}
foreach (['hidden-cat','other-cat','categorylist_'] as $code) {
    if (str_contains($catalog,$code)) throw new RuntimeException("Unexpected catalog entry $code");
}
if (!botFindInvoice($pdo,'2002','old','legacy')) throw new Exception('Lost legacy invoice');
if (is_file('error_log')) throw new Exception(file_get_contents('error_log'));
$indexes = $pdo->query('SHOW INDEX FROM invoice')->fetchAll();
if (count($indexes)<3) throw new Exception('Missing indexes');
botBroadcastBegin(['total'=>2],[100,101]);
if (!botBroadcastInfo()) throw new Exception('Missing broadcast');
botBroadcastCancel(botBroadcastInfo());
if (botBroadcastInfo()) throw new Exception('Cancel failed');
$record=['id_invoice'=>'legacy','username'=>'old','Service_location'=>'demo'];
if (botCheckMissing($record,true) || botCheckMissing($record,true)) throw new Exception('Premature hiding');
botQuery($pdo,"UPDATE bot_state SET v=? WHERE k LIKE 'missing:%'",time()-301);
if (!botCheckMissing($record,true)) throw new Exception('Missing second observation');
botCheckMissing($record,false);
if (botCheckMissing($record,true)) throw new Exception('Failed to clear missing observation');
botPutState('missing:fixture',1);
if (botState('missing:fixture') != 1) throw new Exception('State failed');
function sendmessage(...$args) { return ['ok'=>true]; }
function telegram(...$args) { return ['ok'=>true]; }
$pdo->exec("INSERT IGNORE INTO user(id,ref_code,Balance) VALUES ('2002','legacy',50000)");
$pdo->exec("INSERT INTO Payment_report(id_user,id_order,price,payment_Status,invoice) VALUES ('2002','legacy_deposit',10000,'waiting','0|0')");
if (!botApprove($pdo,'legacy_deposit') || !DirectPayment('legacy_deposit') || DirectPayment('legacy_deposit')) throw new Exception('Receipt replay');
if (botWallet($pdo,2002,0) !== 60000) throw new Exception('Deposit mismatch');
$ManagePanel = new class {
    public $calls = 0;
    public function createUser($panel,$name,$data,$test) {
        ++$this->calls;
        return ['status'=>'successful','username'=>$name,'subscription_url'=>'','configs'=>[]];
    }
};
$pdo->exec("INSERT IGNORE INTO marzban_panel(name_panel,type,status) VALUES ('demo','pasarguard','activepanel')");
$pdo->exec("UPDATE invoice SET name_product='fixture',Service_location='demo',Volume='10',Service_time='30' WHERE id_invoice='legacy'");
$pdo->exec("INSERT INTO Payment_report(id_user,id_order,price,payment_Status,invoice) VALUES ('2002','legacy_buy',15000,'waiting','getconfigafterpay|old|legacy')");
if (!botApprove($pdo,'legacy_buy')) throw new Exception('Cannot approve');
botWallet($pdo,2002,10000);
$pdo->exec("UPDATE bot_jobs SET touched=1 WHERE state='ready'");
botRecoverPayments();
if (botWallet($pdo,2002,0) !== 40000 || $ManagePanel->calls !== 1) throw new Exception('Unexpected purchase amount');
if ($pdo->query("SELECT Status FROM invoice WHERE id_invoice='legacy'")->fetchColumn() !== 'active') throw new Exception('Invoice not activated');
botRecoverPayments();
if ($ManagePanel->calls !== 1) throw new Exception('Duplicate service');
$pdo->exec("UPDATE invoice SET Status='missing_in_panel' WHERE id_invoice='legacy'");
$restorer = new class {
    public function DataUser($panel,$username,$links) {
        return ['username'=>$username,'status'=>'active','expire'=>0,'data_limit'=>1024,'used_traffic'=>0];
    }
};
if (botRestoreMissingBatch($pdo,$restorer) !== [1,1]) throw new Exception('Restore failed');
if (botRestoreMissingBatch($pdo,$restorer) !== [0,0]) throw new Exception('Repeated restoration');
$pdo->exec("UPDATE bot_jobs SET state='review' WHERE payment_id=(SELECT id FROM Payment_report WHERE id_order='legacy_buy')");
$review = botPaymentReviewRows($pdo);
if (count($review)!==1 || !botClosePaymentReview($pdo,$review[0]['payment_id'],1001)
    || botClosePaymentReview($pdo,$review[0]['payment_id'],1001)) throw new Exception('Manual review state failed');
if (botWallet($pdo,2002,0)!==40000) throw new Exception('Manual review changed wallet');
$dump = createDatabaseBackupFile();
if (empty($dump['ok'])) throw new Exception(json_encode($dump));
try {
    $verified = verifyDatabaseBackupFile($dump['path']);
    if (!$verified['ok']) throw new Exception(json_encode($verified));
} finally { unlink($dump['path']); }
echo "Legacy schema, indexes, broadcast and recovery passed\n";
