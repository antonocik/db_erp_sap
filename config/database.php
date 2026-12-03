<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Koneksi Database (PDO)
|--------------------------------------------------------------------------
| Sesuaikan konstanta di bawah dengan konfigurasi MySQL lokal Anda.
| XAMPP/Laragon default: user "root" tanpa password.
| Nilai juga bisa dioverride lewat environment variable (DB_HOST, DB_PORT,
| DB_NAME, DB_USER, DB_PASS).
*/

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'db_erp_sap');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '');

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    DB_HOST,
    DB_PORT,
    DB_NAME
);

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8">'
        . '<title>Koneksi Database Gagal</title>'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
        . '</head><body class="bg-light"><div class="container py-5" style="max-width:640px">'
        . '<div class="card shadow-sm"><div class="card-body p-4">'
        . '<h4 class="text-danger mb-3">Koneksi database gagal</h4>'
        . '<p class="mb-2">Pastikan MySQL/MariaDB sudah berjalan dan database <strong>'
        . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</strong> sudah diimpor.</p>'
        . (defined('APP_DEBUG') && APP_DEBUG
            ? '<pre class="bg-light border rounded p-3 small mb-0">'
                . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>'
            : '<p class="mb-0">Silakan periksa konfigurasi koneksi atau hubungi administrator.</p>')
        . '</div></div></div></body></html>';
    exit;
}
