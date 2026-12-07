<?php

date_default_timezone_set('Asia/Jakarta');

if (!defined('BASE_URL')) {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $pattern = '#/(auth|admin|dokter|apoteker|pasien|layout|layouts|config)(?:/.*)?$#';

    if (preg_match($pattern, $scriptName, $match, PREG_OFFSET_CAPTURE)) {
        $baseDir = substr($scriptName, 0, $match[0][1]);
    } else {
        $baseDir = dirname($scriptName);
    }

    $baseDir = str_replace('\\', '/', $baseDir);
    $baseDir = ($baseDir === '/' || $baseDir === '.' || $baseDir === '') ? '' : rtrim($baseDir, '/');

    define('BASE_URL', $baseDir);
}

