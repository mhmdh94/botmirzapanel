<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = realpath($argv[1] ?? dirname(__DIR__));
if (!$root || !is_file($root . '/config.php') || !is_file($root . '/index.php')) {
    fwrite(STDERR, "Usage: php repair-additional.php /path/to/installed-bot\n");
    exit(1);
}

chdir($root);
require $root . '/config.php';
if (!(($pdo ?? null) instanceof PDO)) {
    fwrite(STDERR, "Database connection unavailable.\n");
    exit(1);
}

$columns = [
    'user' => [
        'prev_user_check' => "VARCHAR(5) DEFAULT '0'",
        'prev_user_verified_by' => "VARCHAR(255) DEFAULT ''",
        'prev_user_exempt' => "VARCHAR(5) DEFAULT '1'",
        'prev_user_locked' => "VARCHAR(5) DEFAULT '0'",
    ],
    'setting' => ['require_prev_user' => "VARCHAR(5) DEFAULT '0'"],
];
$lock = "CONCAT('mirza_prev_', MD5(DATABASE()))";
try {
    if (!$pdo->query("SELECT GET_LOCK($lock, 10)")->fetchColumn()) {
        throw new RuntimeException('Another repair is running');
    }
    try {
        $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
        foreach ($columns as $table => $fields) {
            foreach ($fields as $column => $definition) {
                $check->execute([$table, $column]);
                if (!$check->fetchColumn()) {
                    $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
                    echo "Added $table.$column\n";
                }
            }
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK($lock)");
    }
    echo "Required columns are present.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Repair failed: " . $e->getMessage() . "\n");
    exit(1);
}
