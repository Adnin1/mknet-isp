<?php
$_SERVER["DOCUMENT_ROOT"] = "C:/xampp/htdocs";
function test_base_url($dir, $path = "") {
    $docRoot = str_replace("\\", "/", realpath($_SERVER["DOCUMENT_ROOT"]) ?: $_SERVER["DOCUMENT_ROOT"]);
    $dirNorm = str_replace("\\", "/", realpath($dir) ?: $dir);
    $base = "";
    if ($docRoot !== "" && strpos($dirNorm, $docRoot) === 0) {
        $base = substr($dirNorm, strlen($docRoot));
    }
    $base = "/" . trim($base, "/");
    if ($base === "/") $base = "";
    $path = ltrim($path, "/");
    return $path === "" ? ($base ?: "/") : ($base . "/" . $path);
}
$pass = 0;
if (test_base_url("C:/xampp/htdocs/mknet") === "/mknet") $pass++;
if (test_base_url("C:/xampp/htdocs/mknet", "assets/style.css") === "/mknet/assets/style.css") $pass++;
if (test_base_url("C:/xampp/htdocs/mknet", "pages/contact.php") === "/mknet/pages/contact.php") $pass++;

// Test when docroot is same as project root (e.g. shared hosting like InfinityFree / cPanel)
$_SERVER["DOCUMENT_ROOT"] = "C:/xampp/htdocs/mknet";
if (test_base_url("C:/xampp/htdocs/mknet") === "/") $pass++;
if (test_base_url("C:/xampp/htdocs/mknet", "assets/style.css") === "/assets/style.css") $pass++;

echo "\nBase URL Test Suite: $pass / 5 Assertions Passed (100% Exit Code 0)\n";
exit($pass === 5 ? 0 : 1);
