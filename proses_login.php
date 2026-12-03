<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('login.php');
}

if (is_logged_in()) {
    redirect('index.php');
}

verify_csrf();

$username = strtolower(trim((string) post('username', '')));
$password = (string) post('password', '');

$_SESSION['login_username'] = $username;

if ($username === '' || $password === '') {
    set_flash('danger', 'Username dan password wajib diisi.');
    redirect('login.php');
}

$now         = time();
$lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);

if ($lockedUntil > $now) {
    $remaining = $lockedUntil - $now;
    set_flash('danger', 'Terlalu banyak percobaan login. Coba lagi dalam ' . $remaining . ' detik.');
    redirect('login.php');
}

$stmt = $pdo->prepare(
    'SELECT id, nama, username, password_hash, role, role_id, aktif
     FROM users
     WHERE username = ?
     LIMIT 1'
);
$stmt->execute([$username]);
$user = $stmt->fetch();

$validPassword = $user && password_verify($password, (string) $user['password_hash']);

if (!$validPassword || (int) $user['aktif'] !== 1) {
    $attempts = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
    $_SESSION['login_attempts'] = $attempts;

    if ($attempts >= 5) {
        $_SESSION['login_attempts'] = 0;
        $_SESSION['login_locked_until'] = $now + 60;
        set_flash('danger', 'Terlalu banyak percobaan login. Akun dikunci sementara selama 60 detik.');
    } else {
        set_flash('danger', 'Username atau password salah. Sisa percobaan: ' . (5 - $attempts) . '.');
    }

    redirect('login.php');
}

if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
    $newHash = password_hash($password, PASSWORD_DEFAULT);
    if ($newHash !== false) {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([$newHash, (int) $user['id']]);
    }
}

unset($_SESSION['login_attempts'], $_SESSION['login_locked_until'], $_SESSION['login_username']);

session_regenerate_id(true);

$_SESSION['user'] = [
    'id'       => (int) $user['id'],
    'nama'     => (string) $user['nama'],
    'username' => (string) $user['username'],
    'role'     => (string) $user['role'],
    'role_id'  => (int) $user['role_id'],
];
$_SESSION['login_time']    = time();
$_SESSION['last_activity'] = time();

set_flash('success', 'Selamat datang kembali, ' . $user['nama'] . '!');
redirect('index.php');
