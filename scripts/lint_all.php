<?php
$dir = dirname(__DIR__);
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
$phpFiles = [];
foreach ($iterator as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $phpFiles[] = $file->getPathname();
    }
}

echo "Checking " . count($phpFiles) . " PHP files for syntax errors...\n";
$errors = 0;
foreach ($phpFiles as $f) {
    $out = [];
    $ret = 0;
    exec("php -l \"$f\" 2>&1", $out, $ret);
    if ($ret !== 0) {
        echo "❌ Syntax error in $f: " . implode(" ", $out) . "\n";
        $errors++;
    }
}

if ($errors === 0) {
    echo "✅ ALL " . count($phpFiles) . " PHP files passed syntax check with 0 errors!\n";
    exit(0);
} else {
    echo "⚠️ Found $errors syntax errors!\n";
    exit(1);
}
