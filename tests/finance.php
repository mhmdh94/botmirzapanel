<?php
if (PHP_SAPI !== 'cli') exit;
require_once dirname(__DIR__).'/runtime/finance.php';
$mysql = getenv('BOT_TEST_MYSQL') === '1';
if ($mysql) {
    $port = (int)(getenv('BOT_TEST_PORT') ?: 3306);
    $db = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4",'root',getenv('MYSQL_ROOT_PASSWORD'));
    $testName = 'mirza_ci_'.bin2hex(random_bytes(6));
    $db->exec("CREATE DATABASE $testName");
    $db->exec("USE $testName");
    register_shutdown_function(static function () use ($db,$testName) { $db->exec("DROP DATABASE $testName"); });
} else {
    $db = new PDO('sqlite::memory:');
}
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
$db->exec('CREATE TABLE user (id VARCHAR(200) PRIMARY KEY,Balance INT)');
$db->exec('CREATE TABLE invoice (id_invoice VARCHAR(200) PRIMARY KEY, id_user VARCHAR(200), username VARCHAR(200), Status VARCHAR(200), price_product INT)');
$db->exec('CREATE TABLE Payment_report (id INT PRIMARY KEY,id_order VARCHAR(500),id_user VARCHAR(200),payment_Status VARCHAR(40),invoice VARCHAR(300),price INT,dec_not_confirmed TEXT)');
$db->exec('CREATE TABLE DiscountSell (id INT PRIMARY KEY,codeDiscount VARCHAR(100),limitDiscount INT,usedDiscount INT,expire_at INT)');
$db->exec('CREATE TABLE Discount (code VARCHAR(100),price INT)');
$db->exec('CREATE TABLE Giftcodeconsumed (id_user BIGINT,code VARCHAR(100))');
$db->exec("INSERT INTO user VALUES ('1',50000),('2',0)");
$db->exec("INSERT INTO invoice VALUES ('a','1','demo','unpaid',200000),('b','2','other','unpaid',8000)");
$db->exec("INSERT INTO Payment_report VALUES (1,'x','1','waiting','getconfigafterpay|demo|a|save',150000,NULL),(2,'y','2','waiting','getconfigafterpay|other|b',7000,NULL),(3,'z','1','waiting','balpkg|200',100,NULL)");
$db->exec("INSERT INTO DiscountSell VALUES (1,'save',1,0,0)");
$db->exec("INSERT INTO Discount VALUES ('gift',500)");
botMigrate($db);
function verifyMoney($ok) {
    global $checks;
    if (!$ok) throw new RuntimeException('Failed at line '.debug_backtrace()[0]['line']);
    ++$checks;
}
$checks = 0;
verifyMoney(botApprove($db,'x'));
verifyMoney(!botApprove($db,'x',true));
verifyMoney(botWallet($db,1,100000) === 300000);
$p = $db->query('SELECT * FROM Payment_report WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$job = botStartJob($db,$p);
verifyMoney($job['balance'] === 100000);
verifyMoney(botStartJob($db,$p) === false);
verifyMoney(!botReserveDiscount($db,'save'));
verifyMoney(!botFindInvoice($db,1,'other','b'));
verifyMoney(botFailPurchase($db,$p,$job) === 200000);
verifyMoney(botFailPurchase($db,$p,$job) === 0);
verifyMoney(botWallet($db,1,0) === 300000);
verifyMoney(botApprove($db,'y',true));
$p = $db->query('SELECT * FROM Payment_report WHERE id=2')->fetch(PDO::FETCH_ASSOC);
verifyMoney(botStartJob($db,$p)['invoice'] === null);
verifyMoney(botWallet($db,2,0) === 7000);
verifyMoney(botWallet($db,2,-8000) === false);
verifyMoney(botRedeemGift($db,1,'gift')['balance'] === 300500);
verifyMoney(!botRedeemGift($db,1,'gift'));
verifyMoney(botApprove($db,'z'));
verifyMoney(botWallet($db,1,0) === 300700);
try {
    botTransaction($db, function () use ($db) {
        botWallet($db,1,-600);
        throw new LogicException('rollback');
    });
} catch (LogicException $e) {}
verifyMoney(botWallet($db,1,0) === 300700);
verifyMoney((int)$db->query('SELECT COUNT(*) FROM bot_ledger WHERE after_amount<>before_amount+delta')->fetchColumn()===0);
$quote = botCreateExtraQuote($db,1,'a',1,1000);
verifyMoney(strlen($quote) === 24);
verifyMoney(botConsumeExtraQuote($db,2,$quote) === null);
verifyMoney(botConsumeExtraQuote($db,1,$quote) === ['a',1,1000]);
verifyMoney(botConsumeExtraQuote($db,1,$quote) === null);
verifyMoney(botCreateExtraQuote($db,1,'a',1,0) === null);
$expired = botCreateExtraQuote($db,1,'a',2,1000);
botQuery($db,'UPDATE bot_state SET touched=? WHERE k=?',time()-901,'extra-quote:1:'.$expired);
verifyMoney(botConsumeExtraQuote($db,1,$expired) === null);
$db->exec("INSERT INTO Payment_report VALUES (10,'duplicate','1','waiting','0|0',100,NULL),(11,'duplicate','2','waiting','0|0',100,NULL),(12,'reject-me','2','waiting','0|0',100,NULL)");
verifyMoney(botFindReceipt($db,'duplicate') === null);
verifyMoney(botApprove($db,'duplicate') === false);
verifyMoney(botRejectReceipt($db,'duplicate') === null);
verifyMoney((int)$db->query("SELECT COUNT(*) FROM Payment_report WHERE id_order='duplicate' AND payment_Status='waiting'")->fetchColumn() === 2);
verifyMoney((int)botRejectReceipt($db,'reject-me')['id'] === 12);
verifyMoney(botRejectReceipt($db,'reject-me') === null);
verifyMoney(botApprove($db,'reject-me') === false);
verifyMoney(botWallet($db,2,0) === 7000);
echo "$checks financial checks passed\n";
