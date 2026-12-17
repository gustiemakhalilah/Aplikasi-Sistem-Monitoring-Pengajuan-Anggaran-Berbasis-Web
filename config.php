<?php

$envPath = __DIR__ . '/config/env.php';
$appConfig = file_exists($envPath) ? require $envPath : [];

$timezone = $appConfig['timezone'] ?? 'Asia/Makassar';
date_default_timezone_set($timezone);

$isProduction = (($appConfig['app_env'] ?? 'local') === 'production');
ini_set('display_errors', $isProduction ? '0' : '1');
error_reporting($isProduction ? E_ALL & ~E_DEPRECATED & ~E_STRICT : E_ALL);

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    );

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$host = $appConfig['db_host'] ?? '127.0.0.1';
$port = $appConfig['db_port'] ?? '3306';
$dbname = $appConfig['db_name'] ?? 'monitoring_anggaran_bpkad';
$username = $appConfig['db_user'] ?? 'root';
$password = $appConfig['db_pass'] ?? '';

try {
    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
    $pdo = new PDO(
        $dsn,
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    exit('Koneksi database gagal. Periksa pengaturan di config/env.php.');
}

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}
