<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/user_avatar.php';
require_login();

$user = auth_user();
$force = ($_GET['force'] ?? $_POST['force'] ?? '') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $currentPassword = (string) post('current_password', '');
    $newPassword     = (string) post('new_password', '');
    $confirmPassword = (string) post('confirm_password', '');
    $redirectUrl     = 'profil.php' . ($force ? '?force=1' : '');
    $newAvatarPath = null;

    try {
        if ((string) post('action', 'password') === 'save_avatar') {
            $newAvatarPath = save_user_avatar($_FILES['avatar'] ?? []);
            $oldAvatarPath = $user['avatar_path'] ?? null;
            $pdo->prepare('UPDATE users SET avatar_path = ? WHERE id = ?')
                ->execute([$newAvatarPath, (int) $user['id']]);
            $_SESSION['user']['avatar_path'] = $newAvatarPath;
            $newAvatarPath = null;

            audit_log('avatar_change', 'auth', 'users', (int) $user['id'], [
                'has_avatar' => !empty($oldAvatarPath),
            ], ['has_avatar' => true]);
            if (!delete_user_avatar($oldAvatarPath)) {
                error_log('Unable to remove previous avatar for user ' . (int) $user['id']);
            }

            set_flash('success', 'Foto profil berhasil diperbarui.');
            redirect($redirectUrl);
        }

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            throw new RuntimeException('Semua kolom password wajib diisi.');
        }
        if ($newPassword !== $confirmPassword) {
            throw new RuntimeException('Konfirmasi password baru tidak cocok.');
        }
        if ($currentPassword === $newPassword) {
            throw new RuntimeException('Password baru harus berbeda dari password saat ini.');
        }

        $errors = password_policy_errors($newPassword);
        if ($errors) {
            throw new RuntimeException(implode(' ', $errors));
        }

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $user['id']]);
        $hash = $stmt->fetchColumn();

        if (!$hash || !password_verify($currentPassword, (string) $hash)) {
            throw new RuntimeException('Password saat ini tidak sesuai.');
        }

        $pdo->prepare(
            'UPDATE users
             SET password_hash = ?, must_change_password = 0, password_changed_at = NOW()
             WHERE id = ?'
        )->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $user['id']]);

        audit_log('password_change', 'auth', 'users', (int) $user['id'], null, [
            'username' => $user['username'],
        ]);

        $_SESSION['user']['must_change_password'] = 0;
        session_regenerate_id(true);
        set_flash('success', 'Password berhasil diperbarui.');
        redirect('index.php');
    } catch (Throwable $e) {
        if ($newAvatarPath !== null && !delete_user_avatar($newAvatarPath)) {
            error_log('Unable to remove failed avatar upload for user ' . (int) $user['id']);
        }
        set_flash('danger', $e->getMessage());
        redirect($redirectUrl);
    }
}

$stmt = $pdo->prepare(
    'SELECT created_at, password_changed_at
     FROM users WHERE id = ? LIMIT 1'
);
$stmt->execute([(int) $user['id']]);
$account = $stmt->fetch() ?: [];

$page_title = 'Profil & Keamanan';
$active     = 'profil';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-person-gear"></i> Administrasi <i class="bi bi-chevron-right"></i> Profil</div>
        <h1>Profil &amp; Keamanan</h1>
        <p>Kelola identitas akun dan perbarui password secara mandiri.</p>
    </div>
</div>

<?php if ($force): ?>
    <div class="alert alert-warning d-flex align-items-start gap-2" role="alert">
        <i class="bi bi-shield-exclamation mt-1"></i>
        <div>
            <strong>Password Anda perlu diganti.</strong>
            <div class="small">Selesaikan perubahan password untuk membuka modul aplikasi lainnya.</div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-person-vcard me-1 text-primary"></i> Informasi Akun</h6>
            </div>
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <?= user_avatar_markup($user, 'avatar profile-avatar') ?>
                    <div>
                        <div class="cell-title fs-6"><?= e($user['nama']) ?></div>
                        <div class="cell-sub mono">@<?= e($user['username']) ?></div>
                    </div>
                </div>
                <form method="post" action="profil.php<?= $force ? '?force=1' : '' ?>"
                      enctype="multipart/form-data" class="avatar-upload-form mb-4">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_avatar">
                    <label class="form-label" for="profileAvatar">Foto Profil</label>
                    <input type="file" class="form-control form-control-sm" id="profileAvatar" name="avatar"
                           accept="image/jpeg,image/png,image/webp" required>
                    <div class="form-text">JPG, PNG, atau WebP. Maksimal 2 MB.</div>
                    <button type="submit" class="btn btn-light border btn-sm mt-2">
                        <i class="bi bi-camera me-1"></i> Perbarui Foto
                    </button>
                </form>
                <dl class="row mb-0 small">
                    <dt class="col-5 text-muted fw-normal">Role</dt>
                    <dd class="col-7"><?= role_badge((string) $user['role']) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Akun dibuat</dt>
                    <dd class="col-7"><?= e(tanggal_id(substr((string) ($account['created_at'] ?? ''), 0, 10))) ?></dd>
                    <dt class="col-5 text-muted fw-normal">Password terakhir diubah</dt>
                    <dd class="col-7"><?= !empty($account['password_changed_at']) ? e(datetime_id((string) $account['password_changed_at'])) : '<span class="text-muted">Belum pernah</span>' ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-key me-1 text-primary"></i> Ubah Password</h6>
                <span class="sub">Gunakan password yang kuat dan tidak dipakai di layanan lain</span>
            </div>
            <div class="card-body">
                <form method="post" action="profil.php<?= $force ? '?force=1' : '' ?>" autocomplete="off">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_password">
                    <input type="hidden" name="force" value="<?= $force ? '1' : '0' ?>">

                    <div class="mb-3">
                        <label class="form-label required" for="currentPassword">Password Saat Ini</label>
                        <input type="password" class="form-control" id="currentPassword" name="current_password"
                               autocomplete="current-password" required autofocus>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label required" for="newPassword">Password Baru</label>
                            <input type="password" class="form-control" id="newPassword" name="new_password"
                                   autocomplete="new-password" minlength="8" maxlength="72" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required" for="confirmPassword">Konfirmasi Password Baru</label>
                            <input type="password" class="form-control" id="confirmPassword" name="confirm_password"
                                   autocomplete="new-password" minlength="8" maxlength="72" required>
                        </div>
                    </div>
                    <div class="form-text mt-2"><?= e(password_policy_text()) ?></div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-shield-check me-1"></i> Simpan Password
                        </button>
                        <?php if (!$force): ?>
                            <a href="index.php" class="btn btn-light border">Batal</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
