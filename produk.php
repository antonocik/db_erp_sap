<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();

$canManage = has_role('Admin', 'Staff Purchasing');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!$canManage) {
        set_flash('danger', 'Anda tidak berhak mengubah data master produk.');
        redirect('produk.php');
    }

    $action = (string) post('action', '');

    try {
        if ($action === 'save') {
            $id        = (int) post('id', 0);
            $kode      = strtoupper(trim((string) post('kode', '')));
            $nama      = trim((string) post('nama', ''));
            $satuan    = (string) post('satuan', 'PCS');
            $hargaBeli = (float) post('harga_beli', 0);
            $hargaJual = (float) post('harga_jual', 0);
            $stok      = (float) post('stok', 0);

            if ($kode === '' || $nama === '') {
                throw new RuntimeException('Kode material dan nama produk wajib diisi.');
            }
            if (!in_array($satuan, ['PCS', 'KG', 'BOX'], true)) {
                throw new RuntimeException('Satuan tidak valid.');
            }
            if ($hargaBeli < 0 || $hargaJual < 0 || $stok < 0) {
                throw new RuntimeException('Harga dan stok tidak boleh bernilai negatif.');
            }

            $check = $pdo->prepare('SELECT id FROM produk WHERE kode = ? AND id <> ? LIMIT 1');
            $check->execute([$kode, $id]);
            if ($check->fetchColumn()) {
                throw new RuntimeException('Kode material "' . $kode . '" sudah digunakan produk lain.');
            }

            $pdo->beginTransaction();

            try {
                if ($id > 0) {
                    $lock = $pdo->prepare('SELECT * FROM produk WHERE id = ? FOR UPDATE');
                    $lock->execute([$id]);
                    $old = $lock->fetch();
                    if (!$old) {
                        throw new RuntimeException('Produk tidak ditemukan.');
                    }

                    $pdo->prepare(
                        'UPDATE produk SET kode = ?, nama = ?, satuan = ?, harga_beli = ?, harga_jual = ?, stok = ? WHERE id = ?'
                    )->execute([$kode, $nama, $satuan, $hargaBeli, $hargaJual, $stok, $id]);

                    $selisih = $stok - (float) $old['stok'];
                    if (abs($selisih) > 0.0001) {
                        $pdo->prepare(
                            "INSERT INTO mutasi_stok
                                (tanggal, produk_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir)
                             VALUES (NOW(), ?, 'adjustment', NULL, 'ADJ-MANUAL', ?, ?, ?, ?)"
                        )->execute([
                            $id,
                            'Penyesuaian stok manual saat edit produk (dari ' . format_qty($old['stok']) . ' menjadi ' . format_qty($stok) . ')',
                            $selisih > 0 ? $selisih : 0,
                            $selisih < 0 ? abs($selisih) : 0,
                            $stok,
                        ]);
                    }

                    set_flash('success', 'Produk "' . $nama . '" berhasil diperbarui.');
                } else {
                    $pdo->prepare(
                        'INSERT INTO produk (kode, nama, satuan, harga_beli, harga_jual, stok) VALUES (?, ?, ?, ?, ?, ?)'
                    )->execute([$kode, $nama, $satuan, $hargaBeli, $hargaJual, $stok]);
                    $newId = (int) $pdo->lastInsertId();

                    if ($stok > 0) {
                        $pdo->prepare(
                            "INSERT INTO mutasi_stok
                                (tanggal, produk_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir)
                             VALUES (NOW(), ?, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal produk baru', ?, 0, ?)"
                        )->execute([$newId, $stok, $stok]);
                    }

                    set_flash('success', 'Produk baru "' . $nama . '" berhasil ditambahkan.');
                }

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'delete') {
            $id = (int) post('id', 0);

            $stmt = $pdo->prepare(
                'SELECT
                    (SELECT COUNT(*) FROM pembelian_detail WHERE produk_id = ?) +
                    (SELECT COUNT(*) FROM penerimaan_barang_detail WHERE produk_id = ?) +
                    (SELECT COUNT(*) FROM penjualan_detail WHERE produk_id = ?) AS total_ref'
            );
            $stmt->execute([$id, $id, $id]);
            if ((int) $stmt->fetchColumn() > 0) {
                throw new RuntimeException('Produk tidak dapat dihapus karena sudah dipakai pada transaksi pembelian/penjualan.');
            }

            $stmt = $pdo->prepare('SELECT nama FROM produk WHERE id = ?');
            $stmt->execute([$id]);
            $nama = $stmt->fetchColumn();
            if ($nama === false) {
                throw new RuntimeException('Produk tidak ditemukan.');
            }

            $pdo->prepare('DELETE FROM produk WHERE id = ?')->execute([$id]);
            set_flash('success', 'Produk "' . $nama . '" berhasil dihapus.');
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }

    redirect('produk.php');
}

$produkList = $pdo->query('SELECT * FROM produk ORDER BY nama ASC')->fetchAll();

$totalProduk = count($produkList);
$nilaiStok   = 0.0;
$stokMenipis = 0;
foreach ($produkList as $p) {
    $nilaiStok += (float) $p['stok'] * (float) $p['harga_beli'];
    if ((float) $p['stok'] <= STOK_MINIMUM) {
        $stokMenipis++;
    }
}

$page_title = 'Master Produk';
$active     = 'produk';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Master Data <i class="bi bi-chevron-right"></i> Produk</div>
        <h1>Master Produk</h1>
        <p>Kelola data material, harga, dan satuan yang dipakai pada transaksi pembelian &amp; penjualan.</p>
    </div>
    <?php if ($canManage): ?>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalProduk" data-mode="add">
            <i class="bi bi-plus-lg me-1"></i> Tambah Produk
        </button>
    <?php endif; ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-box-seam"></i></div>
            <div>
                <div class="stat-label">Total Produk</div>
                <div class="stat-value"><?= number_format($totalProduk, 0, ',', '.') ?></div>
                <div class="stat-hint">Material terdaftar</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-label">Nilai Persediaan</div>
                <div class="stat-value"><?= rupiah($nilaiStok) ?></div>
                <div class="stat-hint">Berdasarkan harga beli</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-exclamation-triangle"></i></div>
            <div>
                <div class="stat-label">Stok Menipis</div>
                <div class="stat-value"><?= number_format($stokMenipis, 0, ',', '.') ?></div>
                <div class="stat-hint">Stok &le; <?= number_format(STOK_MINIMUM, 0, ',', '.') ?> unit</div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-table me-1 text-primary"></i> Daftar Produk</h6>
        <span class="sub"><?= number_format($totalProduk, 0, ',', '.') ?> item</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Kode / Produk</th>
                        <th>Satuan</th>
                        <th class="text-end">Harga Beli</th>
                        <th class="text-end">Harga Jual</th>
                        <th class="text-end">Stok Saat Ini</th>
                        <th>Status</th>
                        <?php if ($canManage): ?><th class="text-end no-sort">Aksi</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($produkList as $p): ?>
                        <?php
                        $stok = (float) $p['stok'];
                        if ($stok <= 0) {
                            $statusHtml = '<span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle">Habis</span>';
                        } elseif ($stok <= STOK_MINIMUM) {
                            $statusHtml = '<span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">Menipis</span>';
                        } else {
                            $statusHtml = '<span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Tersedia</span>';
                        }
                        ?>
                        <tr>
                            <td>
                                <div class="cell-title"><?= e($p['nama']) ?></div>
                                <div class="cell-sub mono"><?= e($p['kode']) ?></div>
                            </td>
                            <td><span class="badge rounded-pill bg-light text-dark border"><?= e($p['satuan']) ?></span></td>
                            <td class="text-end money" data-order="<?= (float) $p['harga_beli'] ?>"><?= rupiah($p['harga_beli']) ?></td>
                            <td class="text-end money" data-order="<?= (float) $p['harga_jual'] ?>"><?= rupiah($p['harga_jual']) ?></td>
                            <td class="text-end money fw-semibold" data-order="<?= $stok ?>"><?= format_qty($p['stok']) ?></td>
                            <td><?= $statusHtml ?></td>
                            <?php if ($canManage): ?>
                                <td>
                                    <div class="table-actions">
                                        <button type="button" class="btn btn-light border" title="Edit"
                                                data-bs-toggle="modal" data-bs-target="#modalProduk" data-mode="edit"
                                                data-id="<?= (int) $p['id'] ?>"
                                                data-kode="<?= e($p['kode']) ?>"
                                                data-nama="<?= e($p['nama']) ?>"
                                                data-satuan="<?= e($p['satuan']) ?>"
                                                data-harga-beli="<?= (float) $p['harga_beli'] ?>"
                                                data-harga-jual="<?= (float) $p['harga_jual'] ?>"
                                                data-stok="<?= (float) $p['stok'] ?>">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                        <form method="post" class="d-inline"
                                              onsubmit="return confirm('Hapus produk ini? Tindakan ini tidak dapat dibatalkan.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                            <button type="submit" class="btn btn-light border text-danger" title="Hapus">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="modalProduk" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" method="post" id="formProduk">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="produkId" value="">

            <div class="modal-header">
                <h5 class="modal-title" id="modalProdukTitle">Tambah Produk</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label required" for="produkKode">Kode Material (SKU)</label>
                        <input type="text" class="form-control" id="produkKode" name="kode" maxlength="30"
                               placeholder="contoh: SKU-006" required>
                        <div class="form-text">Kode unik, tidak boleh sama antar produk.</div>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label required" for="produkNama">Nama Produk</label>
                        <input type="text" class="form-control" id="produkNama" name="nama" maxlength="150"
                               placeholder="contoh: Kertas A4 80 gsm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required" for="produkSatuan">Satuan</label>
                        <select class="form-select" id="produkSatuan" name="satuan" required>
                            <option value="PCS">PCS</option>
                            <option value="KG">KG</option>
                            <option value="BOX">BOX</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required" for="produkHargaBeli">Harga Beli</label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="number" class="form-control" id="produkHargaBeli" name="harga_beli"
                                   min="0" step="0.01" value="0" required>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required" for="produkHargaJual">Harga Jual</label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="number" class="form-control" id="produkHargaJual" name="harga_jual"
                                   min="0" step="0.01" value="0" required>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required" for="produkStok">Stok Saat Ini</label>
                        <input type="number" class="form-control" id="produkStok" name="stok"
                               min="0" step="0.01" value="0" required>
                    </div>
                    <div class="col-md-8 d-flex align-items-end">
                        <div class="alert alert-info py-2 px-3 mb-0 w-100" style="font-size:12px">
                            <i class="bi bi-info-circle me-1"></i>
                            Perubahan stok lewat form ini otomatis tercatat sebagai penyesuaian (adjustment) pada kartu stok.
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary" id="btnSimpanProduk">
                    <i class="bi bi-save me-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php
$page_scripts = <<<'JS'
(function () {
    var modal = document.getElementById('modalProduk');
    if (!modal) return;

    var form = document.getElementById('formProduk');
    var title = document.getElementById('modalProdukTitle');
    var btn = document.getElementById('btnSimpanProduk');

    modal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        var isEdit = trigger && trigger.getAttribute('data-mode') === 'edit';

        form.reset();
        document.getElementById('produkId').value = '';
        document.getElementById('produkStok').value = '0';
        document.getElementById('produkHargaBeli').value = '0';
        document.getElementById('produkHargaJual').value = '0';

        if (isEdit) {
            document.getElementById('produkId').value = trigger.getAttribute('data-id');
            document.getElementById('produkKode').value = trigger.getAttribute('data-kode');
            document.getElementById('produkNama').value = trigger.getAttribute('data-nama');
            document.getElementById('produkSatuan').value = trigger.getAttribute('data-satuan');
            document.getElementById('produkHargaBeli').value = trigger.getAttribute('data-harga-beli');
            document.getElementById('produkHargaJual').value = trigger.getAttribute('data-harga-jual');
            document.getElementById('produkStok').value = trigger.getAttribute('data-stok');
            title.textContent = 'Edit Produk';
            btn.innerHTML = '<i class="bi bi-save me-1"></i> Simpan Perubahan';
        } else {
            title.textContent = 'Tambah Produk';
            btn.innerHTML = '<i class="bi bi-save me-1"></i> Simpan';
        }
    });
})();
JS;

require __DIR__ . '/includes/footer.php';
?>
