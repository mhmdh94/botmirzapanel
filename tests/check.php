<?php
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__));
function runCheck($args) {
    $process = proc_open(array_merge([PHP_BINARY],$args),[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);
    if (!$process || proc_close($process)!==0) throw new RuntimeException('Failed: '.implode(' ', $args));
}
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator('.',FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension()==='php' && !str_contains($file->getPathname(),'.git')) runCheck(['-l',$file->getPathname()]);
}
foreach (glob('tests/*.php') as $file) if (basename($file)!=='check.php') runCheck([$file]);
