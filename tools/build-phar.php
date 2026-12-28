<?php

declare(strict_types=1);

// Packs bin/hachibu and src/ into one executable PHAR.
// Usage: php -d phar.readonly=0 tools/build-phar.php <output.phar>

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php -d phar.readonly=0 tools/build-phar.php <output.phar>\n");
    exit(1);
}

$root = dirname(__DIR__);
$output = $argv[1];

if (is_file($output)) {
    unlink($output);
}

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS));

$phar = new Phar($output, 0, 'hachibu.phar');
$phar->startBuffering();

foreach ($files as $file) {
    $phar->addFile($file->getPathname(), substr($file->getPathname(), strlen($root) + 1));
}

// PHP prints the shebang line of an included file, unlike the one of the main script.
$phar->addFromString('bin/hachibu', (string) preg_replace('/^#!.*\n/', '', (string) file_get_contents($root . '/bin/hachibu')));
$phar->addFile($root . '/LICENSE', 'LICENSE');
$phar->setStub("#!/usr/bin/env php\n<?php Phar::mapPhar('hachibu.phar'); require 'phar://hachibu.phar/bin/hachibu'; __HALT_COMPILER();");
$phar->stopBuffering();

chmod($output, 0755);
