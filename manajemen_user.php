<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/user_avatar.php';
require_login();
require_permission('user.manage');

$roles = $pdo->query('SELECT id, kode, nama, deskripsi, permissions FROM roles ORDER BY id')->fetchAll();

function other_active_admins(PDO $pdo, int $excludeId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'Admin' AND aktif = 1 AND id <> ?");
    $stmt->execute([$excludeId]);

    return (int) $stmt->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action  = (string) post('action', '');
    $selfId  = (int) auth_user()['id'];
    $uploadedAvatar = null;

    try {
        if ($action === 'save') {
            $id       = (int) post('id', 0);
            $nama     = trim((string) post('nama', ''));
            $username = strtolower(trim((string) post('username', '')));
            $roleId   = (int) post('role_id', 0);
            $password = (string) post('password', '');
            $aktif    = post('aktif') === '1' ? 1 : 0;
            $mustChangePassword = post('must_change_password') === '1' ? 1 : 0;

            $role = null;
            foreach ($roles as $r) {
                if ((int) $r['id'] === $roleId) {
                    $role = $r;
                    break;
                }
            }

            if ($nama === '' || $username === '') {
                throw new RuntimeException('Nama dan username wajib diisi.');
            }
            if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
                throw new RuntimeException('Username hanya boleh huruf kecil, angka, titik, garis bawah, atau strip (3–50 karakter).');
            }
            if (!$role) {
                throw new RuntimeException('Role tidak valid.');
            }
            $roleName = (string) $role['nama'];
            if ($id === 0 && $password === '') {
                throw new RuntimeException('Password wajib diisi untuk pengguna baru.');
            }
            if ($password !== '') {
                $passwordErrors = password_policy_errors($password);
                if ($passwordErrors) {
                    throw new RuntimeException(implode(' ', $passwordErrors));
                }
            }

            $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
            $stmt->execute([$id]);
            $existing = $stmt->fetch();

            if ($id > 0 && !$existing) {
                throw new RuntimeException('Pengguna tidak ditemukan.');
            }

            if ($id === $selfId) {
                if ($roleName !== 'Admin') {
                    throw new RuntimeException('Anda tidak dapat mengubah role akun sendiri.');
                }
                if ($aktif !== 1) {
                    throw new RuntimeException('Anda tidak dapat menonaktifkan akun sendiri.');
                }
            }

            $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
            $stmt->execute([$username, $id]);
            if ($stmt->fetchColumn()) {
                throw new RuntimeException('Username "' . $username . '" sudah digunakan.');
            }

            $wasActiveAdmin = $existing && $existing['role'] === 'Admin' && (int) $existing['aktif'] === 1;
            $willBeActiveAdmin = $roleName === 'Admin' && $aktif === 1;
            if ($wasActiveAdmin && !$willBeActiveAdmin && other_active_admins($pdo, $id) === 0) {
                throw new RuntimeException('Harus ada minimal satu Admin aktif. Ubah role pengguna lain terlebih dahulu.');
            }

            if (isset($_FILES['avatar']) && (int) $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
                $uploadedAvatar = save_user_avatar($_FILES['avatar']);
            }

            if ($id > 0) {
                $sql = 'UPDATE users SET nama = ?, username = ?, role_id = ?, aktif = ?, must_change_password = ?';
                $params = [$nama, $username, $roleId, $aktif, $mustChangePassword];

                if ($uploadedAvatar !== null) {
                    $sql .= ', avatar_path = ?';
                    $params[] = $uploadedAvatar;
                }
                if ($password !== '') {
                    $sql .= ', password_hash = ?, password_changed_at = NOW()';
                    $params[] = password_hash($password, PASSWORD_DEFAULT);
                }

                $sql .= ' WHERE id = ?';
                $params[] = $id;

                $pdo->prepare($sql)->execute($params);
                $newAvatarPath = $uploadedAvatar;
                $uploadedAvatar = null;
                $oldSafe = $existing;
                unset($oldSafe['password_hash']);
                audit_log('update', 'system_user', 'users', $id, $oldSafe, [
                    'nama' => $nama, 'username' => $username, 'role_id' => $roleId, 'aktif' => $aktif,
                    'must_change_password' => $mustChangePassword,
                ]);

                if ($id === $selfId) {
                    $_SESSION['user']['must_change_password'] = $mustChangePassword;
                    if ($newAvatarPath !== null) {
                        $_SESSION['user']['avatar_path'] = $newAvatarPath;
                    }
                    if ($password !== '') {
                        session_regenerate_id(true);
                    }
                }
                if ($newAvatarPath !== null && !delete_user_avatar($existing['avatar_path'] ?? null)) {
                    error_log('Unable to remove previous avatar for user ' . $id);
                }

                set_flash('success', 'Data pengguna "' . $nama . '" berhasil diperbarui.');
            } else {
                $pdo->prepare(
                    'INSERT INTO users (nama, username, avatar_path, password_hash, must_change_password, role_id, aktif)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $nama,
                    $username,
                    $uploadedAvatar,
                    password_hash($password, PASSWORD_DEFAULT),
                    $mustChangePassword,
                    $roleId,
                    $aktif,
                ]);
                $newId = (int) $pdo->lastInsertId();
                $hasAvatar = $uploadedAvatar !== null;
                $uploadedAvatar = null;
                audit_log('create', 'system_user', 'users', $newId, null, [
                    'nama' => $nama, 'username' => $username, 'role_id' => $roleId, 'aktif' => $aktif,
                    'must_change_password' => $mustChangePassword,
                    'has_avatar' => $hasAvatar,
                ]);

                set_flash('success', 'Pengguna baru "' . $nama . '" berhasil ditambahkan.');
            }
        } elseif ($action === 'save_permissions') {
            $roleId = (int) post('role_id', 0);
            $permissions = post('permissions', []);
            if (!is_array($permissions)) {
                $permissions = [];
            }

            $role = null;
            foreach ($roles as $r) {
                if ((int) $r['id'] === $roleId) {
                    $role = $r;
                    break;
                }
            }
            if (!$role) {
                throw new RuntimeException('Role tidak ditemukan.');
            }
            if ($role['nama'] === 'Admin') {
                throw new RuntimeException('Hak akses Admin selalu penuh dan tidak dapat diubah.');
            }

            $valid = [];
            foreach (permission_catalog() as $items) {
                foreach (array_keys($items) as $permission) {
                    $valid[$permission] = true;
                }
            }
            $clean = [];
            foreach ($permissions as $permission) {
                if (is_string($permission) && isset($valid[$permission])) {
                    $clean[] = $permission;
                }
            }
            $clean = array_values(array_unique($clean));
            sort($clean);

            $pdo->prepare('UPDATE roles SET permissions = ? WHERE id = ?')
                ->execute([json_encode($clean, JSON_UNESCAPED_UNICODE), $roleId]);
            audit_log('update', 'system_role', 'roles', $roleId, [
                'permissions' => json_decode((string) $role['permissions'], true),
            ], ['permissions' => $clean]);

            set_flash('success', 'Hak akses role "' . $role['nama'] . '" berhasil diperbarui.');
        } elseif ($action === 'toggle') {
            $id = (int) post('id', 0);

            $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
            $stmt->execute([$id]);
            $target = $stmt->fetch();

            if (!$target) {
                throw new RuntimeException('Pengguna tidak ditemukan.');
            }
            if ($id === $selfId) {
                throw new RuntimeException('Anda tidak dapat menonaktifkan akun sendiri.');
            }
            if ($target['role'] === 'Admin' && (int) $target['aktif'] === 1 && other_active_admins($pdo, $id) === 0) {
                throw new RuntimeException('Tidak dapat menonaktifkan Admin aktif terakhir.');
            }

            $newStatus = (int) $target['aktif'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE users SET aktif = ? WHERE id = ?')->execute([$newStatus, $id]);
            audit_log('toggle', 'system_user', 'users', $id, ['aktif' => (int) $target['aktif']], ['aktif' => $newStatus]);

            set_flash('success', 'Akun "' . $target['nama'] . '" ' . ($newStatus ? 'diaktifkan' : 'dinonaktifkan') . '.');
        } elseif ($action === 'delete') {
            $id = (int) post('id', 0);

            if ($id === $selfId) {
                throw new RuntimeException('Anda tidak dapat menghapus akun sendiri.');
            }

            $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
            $stmt->execute([$id]);
            $target = $stmt->fetch();

            if (!$target) {
                throw new RuntimeException('Pengguna tidak ditemukan.');
            }
            if ($target['role'] === 'Admin' && (int) $target['aktif'] === 1 && other_active_admins($pdo, $id) === 0) {
                throw new RuntimeException('Tidak dapat menghapus Admin aktif terakhir.');
            }

            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            audit_log('delete', 'system_user', 'users', $id, $target, null);
            if (!delete_user_avatar($target['avatar_path'] ?? null)) {
                error_log('Unable to remove avatar for deleted user ' . $id);
            }
            set_flash('success', 'Pengguna "' . $target['nama'] . '" berhasil dihapus.');
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $e) {
        if ($uploadedAvatar !== null && !delete_user_avatar($uploadedAvatar)) {
            error_log('Unable to remove failed avatar upload');
        }
        set_flash('danger', $e->getMessage());
    }

    redirect('manajemen_user.php');
}

$users = $pdo->query(
    "SELECT * FROM users
     ORDER BY role_id ASC, nama ASC"
)->fetchAll();

$totalUser = count($users);
$totalAktif = 0;
$totalAdmin = 0;
foreach ($users as $u) {
    if ((int) $u['aktif'] === 1) {
        $totalAktif++;
    }
    if ($u['role'] === 'Admin') {
        $totalAdmin++;
    }
}

$page_title = 'Manajemen User';
$active     = 'users';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Administrasi <i class="bi bi-chevron-right"></i> User</div>
        <h1>Manajemen User</h1>
        <p>Kelola akun pengguna dan atur hak akses sesuai peran di perusahaan.</p>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalUser" data-mode="add">
        <i class="bi bi-person-plus me-1"></i> Tambah Pengguna
    </button>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-label">Total Pengguna</div>
                <div class="stat-value"><?= number_format($totalUser, 0, ',', '.') ?></div>
                <div class="stat-hint">Seluruh akun terdaftar</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-person-check"></i></div>
            <div>
                <div class="stat-label">Akun Aktif</div>
                <div class="stat-value"><?= number_format($totalAktif, 0, ',', '.') ?></div>
                <div class="stat-hint">Dapat masuk ke sistem</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon red"><i class="bi bi-shield-lock"></i></div>
            <div>
                <div class="stat-label">Administrator</div>
                <div class="stat-value"><?= number_format($totalAdmin, 0, ',', '.') ?></div>
                <div class="stat-hint">Akses penuh</div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-person-gear me-1 text-primary"></i> Daftar Pengguna</h6>
        <span class="sub"><?= number_format($totalUser, 0, ',', '.') ?> akun</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Nama / Username</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Keamanan</th>
                        <th>Dibuat</th>
                        <th class="text-end no-sort">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td>
                                <div class="user-table-identity">
                                    <?= user_avatar_markup($u, 'avatar user-table-avatar') ?>
                                    <div>
                                        <div class="cell-title"><?= e($u['nama']) ?><?= (int) $u['id'] === (int) auth_user()['id'] ? ' <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle">Anda</span>' : '' ?></div>
                                        <div class="cell-sub mono">@<?= e($u['username']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= role_badge($u['role']) ?></td>
                            <td>
                                <?php if ((int) $u['aktif'] === 1): ?>
                                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Aktif</span>
                                <?php else: ?>
                                    <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int) $u['must_change_password'] === 1): ?>
                                    <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">Wajib ganti password</span>
                                <?php elseif (!empty($u['password_changed_at'])): ?>
                                    <span class="cell-sub">Diubah <?= e(tanggal_id(substr((string) $u['password_changed_at'], 0, 10))) ?></span>
                                <?php else: ?>
                                    <span class="cell-sub text-muted">Password awal</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12.5px" data-order="<?= e($u['created_at']) ?>"><?= e(tanggal_id(substr((string) $u['created_at'], 0, 10))) ?></td>
                            <td>
                                <div class="table-actions">
                                    <button type="button" class="btn btn-light border" title="Edit"
                                            data-bs-toggle="modal" data-bs-target="#modalUser" data-mode="edit"
                                            data-id="<?= (int) $u['id'] ?>"
                                            data-nama="<?= e($u['nama']) ?>"
                                            data-username="<?= e($u['username']) ?>"
                                            data-role-id="<?= (int) $u['role_id'] ?>"
                                            data-aktif="<?= (int) $u['aktif'] ?>"
                                            data-must-change="<?= (int) $u['must_change_password'] ?>"
                                            data-avatar="<?= !empty($u['avatar_path']) ? e('avatar.php?id=' . (int) $u['id']) : '' ?>">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>

                                    <?php if ((int) $u['id'] !== (int) auth_user()['id']): ?>
                                        <form method="post" class="d-inline"
                                              onsubmit="return confirm('<?= (int) $u['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?> akun ini?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                            <button type="submit" class="btn btn-light border" title="<?= (int) $u['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                                <i class="bi <?= (int) $u['aktif'] === 1 ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                            </button>
                                        </form>

                                        <form method="post" class="d-inline"
                                              onsubmit="return confirm('Hapus pengguna ini secara permanen?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                            <button type="submit" class="btn btn-light border text-danger" title="Hapus">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card mt-3">
    <div class="card-header">
        <h6><i class="bi bi-shield-lock me-1 text-primary"></i> Hak Akses Role</h6>
        <span class="sub">Atur izin granular per role</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Role</th>
                        <th>Deskripsi</th>
                        <th>Izin</th>
                        <th class="text-end no-sort">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $catalogLabels = [];
                    foreach (permission_catalog() as $items) {
                        foreach ($items as $permission => $label) {
                            $catalogLabels[$permission] = $label;
                        }
                    }
                    ?>
                    <?php foreach ($roles as $r): ?>
                        <?php
                        $rolePerms = json_decode((string) $r['permissions'], true);
                        if (!is_array($rolePerms)) {
                            $rolePerms = [];
                        }
                        ?>
                        <tr>
                            <td>
                                <div class="cell-title"><?= e($r['nama']) ?></div>
                                <div class="cell-sub mono"><?= e($r['kode']) ?></div>
                            </td>
                            <td class="text-muted" style="max-width:320px"><?= e($r['deskripsi'] ?: '-') ?></td>
                            <td>
                                <?php if (in_array('*', $rolePerms, true)): ?>
                                    <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle">Akses penuh</span>
                                <?php elseif (!$rolePerms): ?>
                                    <span class="text-muted small">Tidak ada izin</span>
                                <?php else: ?>
                                    <div class="d-flex flex-wrap gap-1">
                                        <?php foreach ($rolePerms as $permission): ?>
                                            <span class="badge rounded-pill bg-light text-dark border" title="<?= e($permission) ?>">
                                                <?= e($catalogLabels[$permission] ?? $permission) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($r['nama'] !== 'Admin'): ?>
                                    <button type="button" class="btn btn-light border btn-sm"
                                            data-bs-toggle="modal" data-bs-target="#modalRolePermissions"
                                            data-role-id="<?= (int) $r['id'] ?>"
                                            data-role-name="<?= e($r['nama']) ?>"
                                            data-permissions="<?= e($r['permissions'] ?: '[]') ?>">
                                        <i class="bi bi-sliders me-1"></i> Atur
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted small">Terkunci</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalRolePermissions" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_permissions">
            <input type="hidden" name="role_id" id="permissionRoleId" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="permissionTitle">Atur Hak Akses</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info py-2 px-3" style="font-size:12.5px">
                    Perubahan berlaku pada pengecekan izin di seluruh halaman. Admin selalu memiliki akses penuh.
                </div>
                <?php foreach (permission_catalog() as $group => $items): ?>
                    <div class="mb-3">
                        <div class="fw-semibold mb-2"><?= e($group) ?></div>
                        <div class="row g-2">
                            <?php foreach ($items as $permission => $label): ?>
                                <div class="col-md-6">
                                    <div class="form-check">
                                        <input class="form-check-input role-permission" type="checkbox"
                                               name="permissions[]" value="<?= e($permission) ?>"
                                               id="perm-<?= e(str_replace('.', '-', $permission)) ?>">
                                        <label class="form-check-label" for="perm-<?= e(str_replace('.', '-', $permission)) ?>">
                                            <?= e($label) ?>
                                            <span class="d-block cell-sub mono"><?= e($permission) ?></span>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i> Simpan Izin</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalUser" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" method="post" id="formUser" autocomplete="off" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="userId" value="">

            <div class="modal-header">
                <h5 class="modal-title" id="modalUserTitle">Tambah Pengguna</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label required" for="userNama">Nama Lengkap</label>
                        <input type="text" class="form-control" id="userNama" name="nama" maxlength="100" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label required" for="userUsername">Username</label>
                        <input type="text" class="form-control" id="userUsername" name="username" maxlength="50"
                               placeholder="contoh: budi.gudang" required>
                        <div class="form-text">Huruf kecil, angka, titik, garis bawah, atau strip.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label required" for="userRole">Hak Akses (Role)</label>
                        <select class="form-select" id="userRole" name="role_id" required>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= (int) $r['id'] ?>" data-deskripsi="<?= e($r['deskripsi']) ?>"><?= e($r['nama']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" id="roleHint"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="userPassword">Password</label>
                        <input type="password" class="form-control" id="userPassword" name="password"
                               placeholder="Minimal 8 karakter" autocomplete="new-password">
                        <div class="form-text" id="passwordHint">Wajib diisi untuk pengguna baru.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="userAvatar">Foto Profil</label>
                        <div class="user-avatar-editor">
                            <span class="avatar user-avatar-preview" id="userAvatarFallback" aria-hidden="true">U</span>
                            <img class="avatar user-avatar-preview d-none" id="userAvatarPreview" alt="">
                            <div class="flex-grow-1">
                                <input type="file" class="form-control form-control-sm" id="userAvatar" name="avatar"
                                       accept="image/jpeg,image/png,image/webp">
                                <div class="form-text">JPG, PNG, atau WebP. Maksimal 2 MB. Kosongkan jika tidak diubah.</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="userAktif"
                                   name="aktif" value="1" checked>
                            <label class="form-check-label" for="userAktif">Akun aktif (dapat login)</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="userMustChange"
                                   name="must_change_password" value="1" checked>
                            <label class="form-check-label" for="userMustChange">Wajib ganti password saat login berikutnya</label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary" id="btnSimpanUser">
                    <i class="bi bi-save me-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

<?php
$page_scripts = <<<'JS'
(function () {
    var modal = document.getElementById('modalUser');
    if (!modal) return;

    var form = document.getElementById('formUser');
    var title = document.getElementById('modalUserTitle');
    var btn = document.getElementById('btnSimpanUser');
    var password = document.getElementById('userPassword');
    var passwordHint = document.getElementById('passwordHint');
    var roleHint = document.getElementById('roleHint');
    var avatarInput = document.getElementById('userAvatar');
    var avatarPreview = document.getElementById('userAvatarPreview');
    var avatarFallback = document.getElementById('userAvatarFallback');
    var avatarObjectUrl = null;

    var roleSelect = document.getElementById('userRole');

    function updateRoleHint() {
        var option = roleSelect.selectedOptions[0];
        roleHint.textContent = option ? (option.getAttribute('data-deskripsi') || '') : '';
    }

    roleSelect.addEventListener('change', updateRoleHint);

    function showAvatar(src, objectUrl) {
        if (avatarObjectUrl) {
            URL.revokeObjectURL(avatarObjectUrl);
        }
        avatarObjectUrl = objectUrl || null;
        if (src) {
            avatarPreview.src = src;
            avatarPreview.classList.remove('d-none');
            avatarFallback.classList.add('d-none');
        } else {
            avatarPreview.removeAttribute('src');
            avatarPreview.classList.add('d-none');
            avatarFallback.classList.remove('d-none');
        }
    }

    avatarInput.addEventListener('change', function () {
        var file = avatarInput.files && avatarInput.files[0];
        if (file) {
            var previewUrl = URL.createObjectURL(file);
            showAvatar(previewUrl, previewUrl);
        }
    });

    modal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        var isEdit = trigger && trigger.getAttribute('data-mode') === 'edit';

        form.reset();
        showAvatar('');
        document.getElementById('userId').value = '';
        document.getElementById('userAktif').checked = true;
        document.getElementById('userMustChange').checked = true;
        password.value = '';
        password.required = !isEdit;
        passwordHint.textContent = isEdit
            ? 'Kosongkan jika tidak ingin mengubah password. Minimal 8 karakter, huruf besar, huruf kecil, dan angka.'
            : 'Wajib diisi untuk pengguna baru. Minimal 8 karakter, huruf besar, huruf kecil, dan angka.';

        if (isEdit) {
            document.getElementById('userId').value = trigger.getAttribute('data-id');
            document.getElementById('userNama').value = trigger.getAttribute('data-nama');
            document.getElementById('userUsername').value = trigger.getAttribute('data-username');
            document.getElementById('userRole').value = trigger.getAttribute('data-role-id');
            document.getElementById('userAktif').checked = trigger.getAttribute('data-aktif') === '1';
            document.getElementById('userMustChange').checked = trigger.getAttribute('data-must-change') === '1';
            showAvatar(trigger.getAttribute('data-avatar') || '');
            title.textContent = 'Edit Pengguna';
            btn.innerHTML = '<i class="bi bi-save me-1"></i> Simpan Perubahan';
        } else {
            title.textContent = 'Tambah Pengguna';
            btn.innerHTML = '<i class="bi bi-save me-1"></i> Simpan';
        }

        updateRoleHint();
    });
})();

(function () {
    var modal = document.getElementById('modalRolePermissions');
    if (!modal) return;

    var title = document.getElementById('permissionTitle');
    var roleId = document.getElementById('permissionRoleId');

    modal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        if (!trigger) return;

        roleId.value = trigger.getAttribute('data-role-id');
        title.textContent = 'Hak Akses · ' + trigger.getAttribute('data-role-name');

        var permissions = [];
        try {
            permissions = JSON.parse(trigger.getAttribute('data-permissions') || '[]');
        } catch (e) {
            permissions = [];
        }

        modal.querySelectorAll('.role-permission').forEach(function (checkbox) {
            checkbox.checked = permissions.indexOf(checkbox.value) !== -1;
        });
    });
})();
JS;

require __DIR__ . '/includes/footer.php';
?>
