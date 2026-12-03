<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Koneksi Database (PDO)
|--------------------------------------------------------------------------
| Sesuaikan konstanta di bawah dengan konfigurasi MySQL lokal Anda.
| XAMPP/Laragon default: user "root" tanpa password.
| Nilai juga bisa dioverride lewat environment variable:
| DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, DB_CHARSET.
|
| Catatan keamanan:
| - Password tidak pernah ditampilkan ke browser.
| - Detail error hanya ditampilkan jika APP_DEBUG = true.
| - Error tetap dicatat ke storage/logs/database.log.
*/

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'db_erp_sap');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '');
define('DB_CHARSET', getenv('DB_CHARSET') ?: 'utf8mb4');

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
    DB_HOST,
    DB_PORT,
    DB_NAME,
    DB_CHARSET
);

$pdoOptions = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
    PDO::ATTR_STRINGIFY_FETCHES  => false,
    PDO::ATTR_TIMEOUT            => 5,
];

if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
    $pdoOptions[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET time_zone = '+07:00'";
}

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $pdoOptions);
} catch (PDOException $e) {
    $logDirectory = dirname(__DIR__) . '/storage/logs';
    if (is_dir($logDirectory) && is_writable($logDirectory)) {
        @file_put_contents(
            $logDirectory . '/database.log',
            date('[Y-m-d H:i:s] ') . $e->getMessage() . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }

    $debug = defined('APP_DEBUG') && APP_DEBUG;
    $dbName = htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8');

    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');

    echo '<!doctype html><html lang="id"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Koneksi Database Gagal</title>'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
        . '</head><body class="bg-light"><div class="container py-5" style="max-width:680px">'
        . '<div class="card shadow-sm border-0"><div class="card-body p-4 p-md-5">'
        . '<div class="d-flex align-items-center gap-3 mb-3">'
        . '<span class="badge rounded-pill bg-danger-subtle text-danger-emphasis p-3 fs-5">!</span>'
        . '<h1 class="h4 mb-0 text-danger">Koneksi database gagal</h1></div>'
        . '<p class="text-muted mb-3">Aplikasi tidak dapat terhubung ke database <strong>' . $dbName . '</strong>.</p>'
        . '<ol class="small text-muted mb-4">'
        . '<li>Pastikan service MySQL/MariaDB sudah berjalan.</li>'
        . '<li>Pastikan database <strong>' . $dbName . '</strong> sudah diimpor dari <code>database/db_erp_sap.sql</code>.</li>'
        . '<li>Periksa <code>DB_HOST</code>, <code>DB_PORT</code>, <code>DB_USER</code>, dan <code>DB_PASS</code> di <code>config/database.php</code>.</li>'
        . '</ol>'
        . ($debug
            ? '<div class="alert alert-warning small mb-0"><div class="fw-semibold mb-1">Detail teknis (APP_DEBUG aktif):</div>'
                . '<pre class="mb-0 text-wrap">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre></div>'
            : '<p class="small text-muted mb-0">Hubungi administrator jika masalah berlanjut.</p>')
        . '</div></div></div></body></html>';
    exit;
}
