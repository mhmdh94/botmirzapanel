<?php
if (PHP_SAPI !== 'cli') exit;
require_once dirname(__DIR__).'/functions.php';
require_once dirname(__DIR__).'/runtime/privacy.php';
$dir = sys_get_temp_dir().'/mirza_test_'.bin2hex(random_bytes(8));
mkdir($dir,0700);
mkdir("$dir/snapshot",0700);
try {
    $plan = botReleasePlan(dirname(__DIR__), $dir);
    foreach (['index.php','runtime/schema.php','cron/smart_cron.php','runtime/privacy.php'] as $name) {
        if (!isset($plan[$name])) throw new Exception("File not deployed: $name");
    }
    if (isset($plan['config.php']) || isset($plan['installer/index.php']) || array_key_last($plan) !== 'index.php') throw new Exception('Unsafe deployment plan');
    file_put_contents("$dir/old.php",'old');
    file_put_contents("$dir/source.php",'new');
    $files = array_fill_keys(['old.php','new.php','fail.php'],"$dir/source.php");
    try {
        botApplyRelease($dir,"$dir/snapshot",$files,static function ($source,$dest) {
            if (basename($dest)==='fail.php') throw new RuntimeException('test failure');
            botPublishFile($source,$dest);
        });
        throw new Exception('Update unexpectedly succeeded');
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'test failure') throw $e;
    }
    if (file_get_contents("$dir/old.php") !== 'old' || file_exists("$dir/new.php")) throw new Exception('Rollback failed');
    if (strpos(json_encode(botRedact(['data'=>['access_token'=>'secretValue'],'post'=>'https://example.org/secretValue'])),'secretValue') !== false) throw new Exception('Redaction failed');
    $oldKey = getenv('MIRZA_STORAGE_KEY');
    putenv('MIRZA_STORAGE_KEY='.base64_encode(random_bytes(32)));
    $stored = botProtectSecret('fixture',200);
    if ($stored === 'fixture' || botReadSecret($stored)!=='fixture' || botReadSecret('legacy')!=='legacy') throw new Exception('Storage failure');
    putenv('MIRZA_STORAGE_KEY='.base64_encode(random_bytes(32)));
    try {
        botReadSecret($stored);
        throw new Exception('Wrong key accepted');
    } catch (RuntimeException $expected) {}
    putenv($oldKey===false?'MIRZA_STORAGE_KEY':'MIRZA_STORAGE_KEY='.$oldKey);
    echo "Release validation, rollback and redaction passed\n";
} finally {
    foreach (['old.php','source.php','new.php','fail.php','snapshot/manifest.json','snapshot/files/old.php'] as $f) {
        if (is_file("$dir/$f")) unlink("$dir/$f");
    }
    @rmdir("$dir/snapshot/files");
    @rmdir("$dir/snapshot");
    rmdir($dir);
}
