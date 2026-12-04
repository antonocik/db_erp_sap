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
$ip       = client_ip();
$agent    = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null;

$_SESSION['login_username'] = $username;

if ($username === '' || $password === '') {
    set_flash('danger', 'Username dan password wajib diisi.');
    redirect('login.php');
}

function catat_login(PDO $pdo, ?int $userId, string $username, ?string $ip, ?string $agent, bool $berhasil, string $alasan = ''): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO login_history (user_id, username, ip_address, user_agent, berhasil, alasan)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $username, $ip, $agent, $berhasil ? 1 : 0, $alasan !== '' ? $alasan : null]);
    } catch (Throwable) {
        // Pencatatan login tidak boleh menghalangi proses autentikasi.
    }
}

function login_terkunci(PDO $pdo, string $username, ?string $ip): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM login_history
             WHERE berhasil = 0
               AND username = ?
               AND ip_address <=> ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL ' . (int) LOGIN_LOCKOUT_MINUTES . ' MINUTE)'
        );
        $stmt->execute([$username, $ip]);

        return (int) $stmt->fetchColumn() >= LOGIN_MAX_ATTEMPTS;
    } catch (Throwable) {
        return false;
    }
}

if (login_terkunci($pdo, $username, $ip)) {
    catat_login($pdo, null, $username, $ip, $agent, false, 'locked');
    set_flash('danger', 'Terlalu banyak percobaan login. Coba lagi dalam ' . LOGIN_LOCKOUT_MINUTES . ' menit.');
    redirect('login.php');
}

$stmt = $pdo->prepare(
    'SELECT id, nama, username, avatar_path, password_hash, role, role_id, aktif, must_change_password
     FROM users
     WHERE username = ?
     LIMIT 1'
);
$stmt->execute([$username]);
$user = $stmt->fetch();

$validPassword = $user && password_verify($password, (string) $user['password_hash']);

if (!$validPassword || (int) $user['aktif'] !== 1) {
    catat_login($pdo, $user ? (int) $user['id'] : null, $username, $ip, $agent, false, 'invalid_credentials');

    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM login_history
             WHERE berhasil = 0
               AND username = ?
               AND ip_address <=> ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL ' . (int) LOGIN_LOCKOUT_MINUTES . ' MINUTE)'
        );
        $stmt->execute([$username, $ip]);
        $attempts = (int) $stmt->fetchColumn();
    } catch (Throwable) {
        $attempts = 1;
    }

    if ($attempts >= LOGIN_MAX_ATTEMPTS) {
        set_flash('danger', 'Terlalu banyak percobaan login. Akun dikunci sementara selama ' . LOGIN_LOCKOUT_MINUTES . ' menit.');
    } else {
        set_flash('danger', 'Username atau password salah. Sisa percobaan: ' . (LOGIN_MAX_ATTEMPTS - $attempts) . '.');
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

catat_login($pdo, (int) $user['id'], $username, $ip, $agent, true, 'ok');

unset($_SESSION['login_attempts'], $_SESSION['login_locked_until'], $_SESSION['login_username']);

session_regenerate_id(true);
unset($_SESSION['csrf_token']);

$_SESSION['user'] = [
    'id'                   => (int) $user['id'],
    'nama'                 => (string) $user['nama'],
    'username'             => (string) $user['username'],
    'avatar_path'          => $user['avatar_path'],
    'role'                 => (string) $user['role'],
    'role_id'              => (int) $user['role_id'],
    'must_change_password' => (int) $user['must_change_password'],
];
$_SESSION['login_time']    = time();
$_SESSION['last_activity'] = time();

audit_log('login', 'auth', 'users', (int) $user['id'], null, ['username' => $user['username']]);

if ((int) $user['must_change_password'] === 1) {
    set_flash('warning', 'Password Anda perlu diganti sebelum menggunakan aplikasi.');
    redirect('profil.php?force=1');
}

set_flash('success', 'Selamat datang kembali, ' . $user['nama'] . '!');
redirect('index.php');
