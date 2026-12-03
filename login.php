<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';

if (is_logged_in()) {
    redirect('index.php');
}

$error    = null;
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) post('username', ''));
    $password = (string) post('password', '');

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Username atau password salah.';
        } elseif ((int) $user['aktif'] !== 1) {
            $error = 'Akun Anda dinonaktifkan. Hubungi administrator.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'       => (int) $user['id'],
                'nama'     => $user['nama'],
                'username' => $user['username'],
                'role'     => $user['role'],
            ];
            set_flash('success', 'Selamat datang kembali, ' . $user['nama'] . '!');
            redirect('index.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk &middot; <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<div class="auth-page">
    <section class="auth-visual">
        <div>
            <div class="d-flex align-items-center gap-3 mb-5">
                <div class="brand-mark"><i class="bi bi-boxes"></i></div>
                <div class="brand-text">
                    <strong><?= APP_NAME ?></strong>
                    <small><?= APP_SUBTITLE ?></small>
                </div>
            </div>
            <h2>Kelola persediaan, pembelian, dan penjualan dalam satu sistem.</h2>
            <p class="mt-3">Pantau pergerakan stok secara real-time, terbitkan invoice, dan ketahui laba usaha dari satu dashboard.</p>

            <div class="auth-features">
                <div class="auth-feature"><i class="bi bi-check-circle"></i><span>Kartu stok otomatis dari setiap transaksi PO &amp; SO.</span></div>
                <div class="auth-feature"><i class="bi bi-check-circle"></i><span>Jurnal kas masuk/keluar dan laporan laba rugi siap cetak.</span></div>
                <div class="auth-feature"><i class="bi bi-check-circle"></i><span>Hak akses terpisah untuk Admin, Gudang, Purchasing, dan Sales.</span></div>
            </div>
        </div>
        <small class="text-white-50 position-relative">&copy; <?= date('Y') ?> <?= APP_COMPANY ?></small>
    </section>

    <section class="auth-panel">
        <div class="auth-card">
            <div class="brand-mark"><i class="bi bi-boxes"></i></div>
            <h4 class="mb-1">Masuk ke akun Anda</h4>
            <p class="text-muted-2 mb-4" style="font-size:13px">Gunakan kredensial yang diberikan administrator.</p>

            <?php if ($error): ?>
                <div class="alert alert-danger d-flex align-items-start gap-2">
                    <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                    <div><?= e($error) ?></div>
                </div>
            <?php endif; ?>

            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label required" for="username">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" id="username" name="username"
                               value="<?= e($username) ?>" placeholder="contoh: admin" required autofocus>
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label required" for="password">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password" placeholder="••••••••" required>
                        <button class="btn btn-light border" type="button" id="togglePassword" tabindex="-1" aria-label="Tampilkan password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>
                <button class="btn btn-primary w-100 py-2" type="submit">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Masuk
                </button>
            </form>

            <div class="auth-demo mt-4">
                <div class="fw-semibold text-dark mb-1">Akun demo</div>
                admin / admin123 &nbsp;&middot;&nbsp; gudang / gudang123<br>
                purchasing / purchasing123 &nbsp;&middot;&nbsp; sales / sales123
            </div>
        </div>
    </section>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('togglePassword').addEventListener('click', function () {
    var input = document.getElementById('password');
    var icon = this.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'bi bi-eye-slash';
    } else {
        input.type = 'password';
        icon.className = 'bi bi-eye';
    }
});
</script>
</body>
</html>
