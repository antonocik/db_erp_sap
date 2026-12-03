<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';

if (is_logged_in()) {
    if (!session_expired()) {
        redirect('index.php');
    }

    $_SESSION = [];
    session_regenerate_id(true);
}

$flash    = get_flash();
$username = (string) ($_SESSION['login_username'] ?? '');
unset($_SESSION['login_username']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk &middot; <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/style.css') ?>" rel="stylesheet">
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
            <div class="auth-eyebrow"><i class="bi bi-shield-check"></i> Platform operasional internal</div>
            <h2>Kendali penuh atas persediaan, pembelian, dan penjualan.</h2>
            <p>Pantau pergerakan stok secara real-time, terbitkan invoice, dan ketahui laba usaha dari satu dashboard.</p>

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
            <div class="auth-kicker">Akses sistem</div>
            <h4>Masuk ke akun Anda</h4>
            <p class="text-muted-2 mb-4" style="font-size:12.5px">Gunakan kredensial yang diberikan administrator.</p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> d-flex align-items-start gap-2" role="alert">
                    <i class="bi <?= $flash['type'] === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> mt-1"></i>
                    <div><?= e($flash['message']) ?></div>
                </div>
            <?php endif; ?>

            <form method="post" action="proses_login.php" autocomplete="on">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label required" for="username">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" id="username" name="username"
                               value="<?= e($username) ?>" placeholder="contoh: admin"
                               maxlength="50" autocomplete="username" required autofocus>
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label required" for="password">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password"
                               placeholder="••••••••" maxlength="255" autocomplete="current-password" required>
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
