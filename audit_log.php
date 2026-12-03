<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
if (!can('audit.view') && !has_role('Admin')) {
    set_flash('danger', 'Halaman audit hanya dapat diakses Admin.');
    redirect('index.php');
}

function valid_date_audit(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

$dari = (string) query('dari', date('Y-m-d', strtotime('-30 days')));
$sampai = (string) query('sampai', date('Y-m-d'));
$modul = trim((string) query('modul', ''));
$username = trim((string) query('username', ''));

if (!valid_date_audit($dari)) {
    $dari = date('Y-m-d', strtotime('-30 days'));
}
if (!valid_date_audit($sampai)) {
    $sampai = date('Y-m-d');
}
if ($dari > $sampai) {
    [$dari, $sampai] = [$sampai, $dari];
}

$where = ['DATE(a.created_at) BETWEEN ? AND ?'];
$params = [$dari, $sampai];
if ($modul !== '') {
    $where[] = 'a.modul = ?';
    $params[] = $modul;
}
if ($username !== '') {
    $where[] = 'a.username LIKE ?';
    $params[] = '%' . $username . '%';
}

$stmt = $pdo->prepare(
    'SELECT a.*, u.nama AS user_nama
     FROM audit_log a
     LEFT JOIN users u ON u.id = a.user_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT 300'
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$modulList = $pdo->query('SELECT DISTINCT modul FROM audit_log ORDER BY modul')->fetchAll(PDO::FETCH_COLUMN);

$stmt = $pdo->prepare(
    'SELECT l.*, u.nama AS user_nama
     FROM login_history l
     LEFT JOIN users u ON u.id = l.user_id
     WHERE DATE(l.created_at) BETWEEN ? AND ?
     ORDER BY l.created_at DESC, l.id DESC
     LIMIT 150'
);
$stmt->execute([$dari, $sampai]);
$logins = $stmt->fetchAll();

$page_title = 'Audit Log';
$active     = 'audit_log';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Sistem <i class="bi bi-chevron-right"></i> Audit Log</div>
        <h1>Audit Log</h1>
        <p>Jejak aktivitas pengguna, perubahan data, dan riwayat login.</p>
    </div>
</div>

<div class="card mb-3 no-print">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="dari">Dari Tanggal</label>
                <input type="date" class="form-control" id="dari" name="dari" value="<?= e($dari) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="sampai">Sampai Tanggal</label>
                <input type="date" class="form-control" id="sampai" name="sampai" value="<?= e($sampai) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="modul">Modul</label>
                <select class="form-select" id="modul" name="modul">
                    <option value="">Semua modul</option>
                    <?php foreach ($modulList as $m): ?>
                        <option value="<?= e($m) ?>" <?= selected($modul, $m) ?>><?= e($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="username">Username</label>
                <input type="text" class="form-control" id="username" name="username" value="<?= e($username) ?>" placeholder="Cari user">
            </div>
            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1"></i> Filter</button>
                <a href="audit_log.php" class="btn btn-light border">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h6><i class="bi bi-journal-text me-1 text-primary"></i> Aktivitas Aplikasi</h6>
        <span class="sub"><?= count($logs) ?> baris</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>User</th>
                        <th>Aksi</th>
                        <th>Modul</th>
                        <th>Objek</th>
                        <th>IP</th>
                        <th class="no-sort">Perubahan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $row): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(datetime_id($row['created_at'])) ?></td>
                            <td>
                                <div><?= e($row['user_nama'] ?? $row['username'] ?? '-') ?></div>
                                <div class="cell-sub mono"><?= e($row['username'] ?? '-') ?></div>
                            </td>
                            <td><span class="badge rounded-pill bg-light text-dark border"><?= e($row['aksi']) ?></span></td>
                            <td><?= e($row['modul']) ?></td>
                            <td class="mono" style="font-size:12px">
                                <?= e($row['tabel'] ?? '-') ?><?= $row['record_id'] ? '#' . e($row['record_id']) : '' ?>
                            </td>
                            <td class="mono" style="font-size:12px"><?= e($row['ip_address'] ?? '-') ?></td>
                            <td>
                                <?php if ($row['data_lama'] || $row['data_baru']): ?>
                                    <details>
                                        <summary class="small text-primary" style="cursor:pointer">Lihat</summary>
                                        <?php if ($row['data_lama']): ?>
                                            <div class="mt-2 small"><strong>Sebelum:</strong>
                                                <pre class="bg-light border rounded p-2 mb-1" style="white-space:pre-wrap;font-size:11px;max-width:420px"><?= e($row['data_lama']) ?></pre>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($row['data_baru']): ?>
                                            <div class="mt-2 small"><strong>Sesudah:</strong>
                                                <pre class="bg-light border rounded p-2 mb-0" style="white-space:pre-wrap;font-size:11px;max-width:420px"><?= e($row['data_baru']) ?></pre>
                                            </div>
                                        <?php endif; ?>
                                    </details>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-shield-check me-1 text-primary"></i> Riwayat Login</h6>
        <span class="sub"><?= count($logins) ?> baris</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Username</th>
                        <th>User</th>
                        <th>Status</th>
                        <th>Alasan</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logins as $row): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(datetime_id($row['created_at'])) ?></td>
                            <td class="mono"><?= e($row['username']) ?></td>
                            <td><?= e($row['user_nama'] ?? '-') ?></td>
                            <td>
                                <?php if ((int) $row['berhasil'] === 1): ?>
                                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Berhasil</span>
                                <?php else: ?>
                                    <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle">Gagal</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($row['alasan'] ?? '-') ?></td>
                            <td class="mono" style="font-size:12px"><?= e($row['ip_address'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
