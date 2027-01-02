<?php
// Additive, resumable upgrades. Keep old rows and old columns readable by the previous release.
const BOT_SCHEMA_REV = 217;

function botEnsureReferralColumns(PDO $db)
{
    $required = [
        'user' => [
            'prev_user_check' => "VARCHAR(5) DEFAULT '0'",
            'prev_user_verified_by' => "VARCHAR(255) DEFAULT ''",
            'prev_user_exempt' => "VARCHAR(5) DEFAULT '1'",
            'prev_user_locked' => "VARCHAR(5) DEFAULT '0'",
        ],
        'setting' => ['require_prev_user' => "VARCHAR(5) DEFAULT '0'"],
    ];
    $check = $db->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    foreach ($required as $table => $columns) {
        $check->execute([$table]);
        $existing = $check->fetchAll(PDO::FETCH_COLUMN);
        if (!$existing) continue;
        foreach (array_diff_key($columns, array_flip($existing)) as $column => $definition) {
            $db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }
}
function botMigrate(PDO $db)
{
    static $done = false;
    if ($db->inTransaction()) throw new LogicException('Migrations require a separate transaction');
    if ($done) return;
    $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $engine = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $auto = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT AUTO_INCREMENT PRIMARY KEY';
    try {
        if ((int)$db->query("SELECT MAX(rev) FROM bot_schema")->fetchColumn() >= BOT_SCHEMA_REV) {
            $done = true;
            return;
        }
    } catch (PDOException $e) {
        if (!$sqlite && $e->getCode() !== '42S02') throw $e;
    }
    if (!$sqlite && !$db->query("SELECT GET_LOCK(CONCAT('mirza_',MD5(DATABASE())),15)")->fetchColumn()) {
        throw new RuntimeException('Migration already running');
    }
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS bot_schema (rev INT PRIMARY KEY, applied BIGINT NOT NULL)$engine");
        if ((int)$db->query("SELECT MAX(rev) FROM bot_schema")->fetchColumn() >= BOT_SCHEMA_REV) return;
        if (!$sqlite) {
            $engines = $db->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach (['user','Payment_report','invoice','DiscountSell','Giftcodeconsumed','Discount'] as $name) {
                if (isset($engines[$name]) && $engines[$name] !== 'InnoDB') throw new RuntimeException('InnoDB required for '.$name);
            }
        }
        $tables = [
            'bot_ledger' => "id $auto, ref VARCHAR(64) UNIQUE NOT NULL, uid BIGINT NOT NULL, before_amount BIGINT NOT NULL, delta BIGINT NOT NULL, after_amount BIGINT NOT NULL, created BIGINT NOT NULL",
            'bot_jobs' => "payment_id BIGINT PRIMARY KEY, state VARCHAR(24) NOT NULL, touched BIGINT NOT NULL, invoice_id VARCHAR(200), discount_code VARCHAR(255)",
            'bot_state' => "k VARCHAR(160) PRIMARY KEY, v TEXT NOT NULL, touched BIGINT NOT NULL",
            'bot_queue' => "id $auto, kind VARCHAR(24) NOT NULL, ref VARCHAR(128) NOT NULL, payload MEDIUMTEXT NOT NULL, state VARCHAR(24) NOT NULL, due BIGINT NOT NULL, tries INT NOT NULL DEFAULT 0, UNIQUE(kind,ref)",
            'bot_audit' => "id $auto, uid BIGINT NOT NULL, action_name VARCHAR(64) NOT NULL, created BIGINT NOT NULL",
        ];
        foreach ($tables as $table=>$fields) $db->exec("CREATE TABLE IF NOT EXISTS $table ($fields)$engine");
        $indexes = ['bot_ledger'=>['uid,id'], 'bot_jobs'=>['state,touched'], 'bot_queue'=>['kind,state,due'],
            'invoice'=>['username','id_user,Status'], 'Payment_report'=>['id_order','id_user,id']];
        foreach ($indexes as $table=>$sets) {
            if ($sqlite) continue;
            $keys = $db->query("SHOW INDEX FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
            $existing = [];
            foreach ($keys as $key) $existing[$key['Key_name']][$key['Seq_in_index']] = $key['Column_name'];
            foreach ($sets as $fields) {
                foreach ($existing as $cols) {
                    if (stripos(implode(',', $cols).',', $fields.',') === 0) continue 2;
                }
                $name = 'mirza_'.str_replace(',', '_', $fields);
                $sql = str_replace(['id_order','id_user,Status','username'], ['id_order(64)','id_user(24),Status(32)','username(96)'], $fields);
                if ($fields === 'id_user,id') $sql = 'id_user(24),id';
                $db->exec("CREATE INDEX $name ON `$table` ($sql)");
            }
        }
        if (!$sqlite) {
            botEnsureReferralColumns($db);
            if (function_exists('ensureBotRuntimeSchema')) ensureBotRuntimeSchema();
        }
        $db->prepare('INSERT INTO bot_schema VALUES (?,?)')->execute([BOT_SCHEMA_REV,time()]);
        $done = true;
    } finally {
        if (!$sqlite) $db->query("SELECT RELEASE_LOCK(CONCAT('mirza_',MD5(DATABASE())))");
    }
}

function botQuery(PDO $db, $sql, ...$args)
{
    $st = $db->prepare($sql);
    $st->execute($args);
    return $st;
}

function botTransaction(PDO $db, callable $operation)
{
    if ($db->inTransaction()) return $operation();
    $db->beginTransaction();
    try {
        $result = $operation();
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function botForUpdate(PDO $db)
{
    return $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
}

function botState($key, $ttl = 0)
{
    global $pdo;
    return botQuery($pdo, 'SELECT v FROM bot_state WHERE k=? AND touched>=?', $key, $ttl ? time()-$ttl : 0)->fetchColumn();
}

function botPutState($key, $value)
{
    global $pdo;
    botQuery($pdo, 'REPLACE INTO bot_state(k,v,touched) VALUES (?,?,?)', $key, $value, time());
}
