<?php
function botReleasePlan($src,$root)
{
    $required = ['index.php','functions.php','admin.php','botapi.php','keyboard.php','text.php','marzban.php',
        'panels.php','pasarguard.php','panel_api.php','vendor/autoload.php','runtime/schema.php','runtime/finance.php',
        'runtime/operations.php','runtime/release.php','runtime/privacy.php','runtime/approve.php','runtime/gift.php','runtime/fulfilment.php','runtime/panel_policy.php','cron/smart_cron.php','cron/sendmessage.php','cron/croncard.php'];
    foreach ($required as $rel) {
        if (!is_file("$src/$rel") || !filesize("$src/$rel")) throw new RuntimeException("Missing file: $rel");
    }
    $plan = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src,FilesystemIterator::SKIP_DOTS));
    foreach ($it as $item) {
        if (!$item->isFile() || $item->isLink()) continue;
        $path = $item->getPathname();
        $rel = str_replace('\\','/',substr($path,strlen($src)+1));
        if (!preg_match('~^(?:(?:runtime|cron|vendor)/)?[a-z0-9_./-]+$~iD',$rel)
            || strpos($rel,'..') !== false || preg_match('~^(tests|installer|\.git[^/]*)/~',$rel)
            || isBotUpdateProtectedFile(basename($rel))) continue;
        if (substr($rel,-4) !== '.php' && basename($rel) !== '.htaccess' && strpos($rel,'vendor/') !== 0) continue;
        $cursor = $root;
        foreach (explode('/',$rel) as $segment) {
            $cursor .= '/'.$segment;
            if (is_link($cursor)) throw new RuntimeException("Unsafe destination: $rel");
        }
        if (is_file($cursor) && hash_file('sha256',$cursor) === hash_file('sha256',$path)) continue;
        if (substr($rel,-4) === '.php') {
            $source = file_get_contents($path);
            if (!$source || strpos($source,'<?php') === false) throw new RuntimeException("Empty PHP file: $rel");
            token_get_all($source,TOKEN_PARSE);
        }
        $plan[$rel] = $path;
    }
    // Load dependencies first, expose the new version last.
    if (isset($plan['index.php'])) {
        unset($plan['index.php']);
        $plan['index.php'] = "$src/index.php";
    }
    return $plan;
}

function botPublishFile($source,$dest)
{
    $dir = dirname($dest);
    if (!is_dir($dir) && !mkdir($dir,0755,true)) throw new RuntimeException('Cannot create directory');
    $temp = $dest.'.'.bin2hex(random_bytes(8)).'.part';
    try {
        if (!copy($source,$temp) || hash_file('sha256',$temp) !== hash_file('sha256',$source)) {
            throw new RuntimeException('File validation failed');
        }
        if (!rename($temp,$dest)) throw new RuntimeException('Atomic replacement failed');
        if (function_exists('opcache_invalidate')) @opcache_invalidate($dest,true);
    } finally {
        if (is_file($temp)) unlink($temp);
    }
}

function botApplyRelease($root,$backup,$plan, $publisher = 'botPublishFile')
{
    $previous = [];
    foreach ($plan as $rel=>$path) {
        $old = "$root/$rel";
        $previous[$rel] = is_file($old) ? "$backup/files/$rel" : null;
        if ($previous[$rel]) botPublishFile($old,$previous[$rel]);
    }
    if (!file_put_contents("$backup/manifest.json",json_encode($previous,JSON_THROW_ON_ERROR))) throw new RuntimeException('Snapshot failed');
    $changed = [];
    try {
        foreach ($plan as $rel=>$path) {
            $publisher($path,"$root/$rel");
            $changed[] = $rel;
        }
    } catch (Throwable $e) {
        $failed = [];
        foreach (array_reverse($changed) as $rel) {
            try {
                if ($previous[$rel]) botPublishFile($previous[$rel],"$root/$rel");
                elseif (!unlink("$root/$rel")) $failed[] = $rel;
            } catch (Throwable $failure) { $failed[] = $rel; }
        }
        if ($failed) throw new RuntimeException('Rollback incomplete: '.implode(', ',$failed));
        throw $e;
    }
}

function botBackupRelease($root)
{
    $base = getenv('MIRZA_BACKUP_DIR') ?: sys_get_temp_dir();
    $base = realpath($base);
    $public = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: $root;
    if (!$base || strpos($base.'/',rtrim($public,'/').'/') === 0 || strpos($base.'/',$root.'/') === 0) {
        throw new RuntimeException('A backup directory outside the web root is required');
    }
    $dir = $base.'/mirza-'.date('Ymd-His').'-'.bin2hex(random_bytes(6));
    if (!mkdir($dir,0700)) throw new RuntimeException('Cannot create backup');
    $dump = createDatabaseBackupFile();
    if (empty($dump['ok'])) throw new RuntimeException('Database backup failed');
    try {
        if (empty(verifyDatabaseBackupFile($dump['path'])['ok'])) throw new RuntimeException('Database backup verification failed');
        botPublishFile($dump['path'],$dir.'/database.sql');
    } finally {
        @unlink($dump['path']);
    }
    foreach (botUpdateProtectedBasenames() as $file) {
        if ($file !== 'error_log' && is_file("$root/$file")) botPublishFile("$root/$file","$dir/$file");
    }
    return $dir;
}
