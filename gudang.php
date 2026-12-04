<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/inventory.php';
require_login();
require_permission('inventory.warehouse.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        $action = (string) post('action', '');
        if ($action === 'save') {
            $id = (int) post('id', 0);
            $kode = strtoupper(trim((string) post('kode', '')));
            $nama = trim((string) post('nama', ''));
            $alamat = trim((string) post('alamat', ''));
            $aktif = post('aktif') === '0' ? 0 : 1;
            $default = post('is_default') === '1';

            if ($kode === '' || $nama === '') {
                throw new RuntimeException('Kode dan nama gudang wajib diisi.');
            }
            if (!$aktif && $default) {
                throw new RuntimeException('Gudang nonaktif tidak dapat menjadi gudang utama.');
            }

            $pdo->beginTransaction();
            try {
                $check = $pdo->prepare('SELECT id FROM gudang WHERE kode = ? AND id <> ? LIMIT 1');
                $check->execute([$kode, $id]);
                if ($check->fetchColumn()) {
                    throw new RuntimeException('Kode gudang sudah digunakan.');
                }

                if ($id > 0) {
                    $lock = $pdo->prepare('SELECT * FROM gudang WHERE id = ? FOR UPDATE');
                    $lock->execute([$id]);
                    $before = $lock->fetch();
                    if (!$before) {
                        throw new RuntimeException('Gudang tidak ditemukan.');
                    }
                    if ((int) $before['is_default'] === 1 && !$aktif && !$default) {
                        throw new RuntimeException('Tetapkan gudang lain sebagai utama sebelum menonaktifkan gudang utama.');
                    }
                } else {
                    $before = null;
                }

                if ($default) {
                    $pdo->exec('UPDATE gudang SET is_default = 0');
                }

                if ($id > 0) {
                    $pdo->prepare(
                        'UPDATE gudang SET kode = ?, nama = ?, alamat = ?, aktif = ?, is_default = ? WHERE id = ?'
                    )->execute([$kode, $nama, $alamat !== '' ? $alamat : null, $aktif, (int) $default, $id]);
                    audit_log('update', 'inventory_warehouse', 'gudang', $id, $before, [
                        'kode' => $kode, 'nama' => $nama, 'alamat' => $alamat, 'aktif' => $aktif, 'is_default' => (int) $default,
                    ]);
                } else {
                    $pdo->prepare(
                        'INSERT INTO gudang (kode, nama, alamat, aktif, is_default) VALUES (?, ?, ?, ?, ?)'
                    )->execute([$kode, $nama, $alamat !== '' ? $alamat : null, $aktif, (int) $default]);
                    $id = (int) $pdo->lastInsertId();
                    audit_log('create', 'inventory_warehouse', 'gudang', $id, null, [
                        'kode' => $kode, 'nama' => $nama, 'alamat' => $alamat, 'aktif' => $aktif, 'is_default' => (int) $default,
                    ]);
                }

                if (!$pdo->query('SELECT 1 FROM gudang WHERE is_default = 1 AND aktif = 1 LIMIT 1')->fetchColumn()) {
                    throw new RuntimeException('Harus tersedia satu gudang utama yang aktif.');
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            set_flash('success', 'Data gudang berhasil disimpan.');
        } elseif ($action === 'default') {
            $id = (int) post('id', 0);
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('SELECT id FROM gudang WHERE id = ? AND aktif = 1 FOR UPDATE');
                $stmt->execute([$id]);
                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException('Gudang tidak ditemukan atau tidak aktif.');
                }
                $pdo->exec('UPDATE gudang SET is_default = 0');
                $pdo->prepare('UPDATE gudang SET is_default = 1 WHERE id = ?')->execute([$id]);
                audit_log('update', 'inventory_warehouse', 'gudang', $id, null, ['is_default' => 1]);
                $pdo->commit();
                set_flash('success', 'Gudang utama berhasil diperbarui.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } else {
            throw new RuntimeException('Aksi gudang tidak dikenali.');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }

    redirect('gudang.php');
}

$warehouses = $pdo->query(
    'SELECT g.*,
            COUNT(DISTINCT s.produk_id) AS jumlah_produk,
            COALESCE(SUM(s.qty), 0) AS total_stok
     FROM gudang g
     LEFT JOIN stok_gudang s ON s.gudang_id = g.id
     GROUP BY g.id
     ORDER BY g.is_default DESC, g.nama'
)->fetchAll();

$page_title = 'Kelola Gudang';
$active = 'gudang';
require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Inventory <i class="bi bi-chevron-right"></i> Gudang</div>
        <h1>Kelola Gudang</h1>
        <p>Atur lokasi persediaan dan gudang utama untuk transaksi baru.</p>
    </div>
    <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#modalGudang">
        <i class="bi bi-plus-lg me-1"></i> Tambah Gudang
    </button>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-buildings me-1 text-primary"></i> Daftar Gudang</h6>
        <span class="sub"><?= count($warehouses) ?> lokasi</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead><tr><th>Kode / Nama</th><th>Alamat</th><th>Produk</th><th class="text-end">Total Qty</th><th>Status</th><th class="text-end no-sort">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($warehouses as $warehouse): ?>
                        <tr>
                            <td>
                                <div class="cell-title"><?= e($warehouse['nama']) ?> <?= (int) $warehouse['is_default'] === 1 ? '<span class="badge bg-primary-subtle text-primary-emphasis">Utama</span>' : '' ?></div>
                                <div class="cell-sub mono"><?= e($warehouse['kode']) ?></div>
                            </td>
                            <td><?= e($warehouse['alamat'] ?: '-') ?></td>
                            <td><?= number_format((int) $warehouse['jumlah_produk'], 0, ',', '.') ?></td>
                            <td class="text-end money"><?= format_qty($warehouse['total_stok']) ?></td>
                            <td><?= (int) $warehouse['aktif'] === 1 ? '<span class="badge bg-success-subtle text-success-emphasis">Aktif</span>' : '<span class="badge bg-secondary-subtle text-secondary-emphasis">Nonaktif</span>' ?></td>
                            <td>
                                <div class="table-actions">
                                    <button class="btn btn-light border" type="button" title="Ubah"
                                            data-bs-toggle="modal" data-bs-target="#modalGudang"
                                            data-id="<?= (int) $warehouse['id'] ?>"
                                            data-kode="<?= e($warehouse['kode']) ?>"
                                            data-nama="<?= e($warehouse['nama']) ?>"
                                            data-alamat="<?= e($warehouse['alamat'] ?? '') ?>"
                                            data-aktif="<?= (int) $warehouse['aktif'] ?>"
                                            data-default="<?= (int) $warehouse['is_default'] ?>">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <?php if ((int) $warehouse['is_default'] !== 1 && (int) $warehouse['aktif'] === 1): ?>
                                        <form method="post" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="default">
                                            <input type="hidden" name="id" value="<?= (int) $warehouse['id'] ?>">
                                            <button class="btn btn-light border" type="submit" title="Jadikan utama"><i class="bi bi-star"></i></button>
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

<div class="modal fade" id="modalGudang" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="gudangId" value="0">
            <div class="modal-header"><h5 class="modal-title">Tambah Gudang</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label required" for="gudangKode">Kode</label><input class="form-control" id="gudangKode" name="kode" maxlength="30" required></div>
                <div class="mb-3"><label class="form-label required" for="gudangNama">Nama</label><input class="form-control" id="gudangNama" name="nama" maxlength="100" required></div>
                <div class="mb-3"><label class="form-label" for="gudangAlamat">Alamat</label><input class="form-control" id="gudangAlamat" name="alamat" maxlength="255"></div>
                <div class="mb-3"><label class="form-label" for="gudangAktif">Status</label><select class="form-select" id="gudangAktif" name="aktif"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="gudangDefault" name="is_default" value="1"><label class="form-check-label" for="gudangDefault">Jadikan gudang utama</label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary">Simpan</button></div>
        </form>
    </div>
</div>

<?php
$page_scripts = <<<'JS'
(function () {
    var modal = document.getElementById('modalGudang');
    modal.addEventListener('show.bs.modal', function (event) {
        var button = event.relatedTarget;
        var form = modal.querySelector('form');
        form.reset();
        modal.querySelector('.modal-title').textContent = button && button.dataset.id ? 'Ubah Gudang' : 'Tambah Gudang';
        document.getElementById('gudangId').value = button && button.dataset.id ? button.dataset.id : '0';
        document.getElementById('gudangKode').value = button ? button.dataset.kode || '' : '';
        document.getElementById('gudangNama').value = button ? button.dataset.nama || '' : '';
        document.getElementById('gudangAlamat').value = button ? button.dataset.alamat || '' : '';
        document.getElementById('gudangAktif').value = button ? button.dataset.aktif || '1' : '1';
        document.getElementById('gudangDefault').checked = button ? button.dataset.default === '1' : false;
    });
})();
JS;
require __DIR__ . '/includes/footer.php';
