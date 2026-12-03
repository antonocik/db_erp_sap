<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();

$canManage = can('master.produk.manage');

if (query('export') === 'csv') {
    require_permission('master.produk.manage');

    $filename = 'produk_' . date('Ymd') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['kode', 'barcode', 'nama', 'kategori', 'satuan', 'harga_beli', 'harga_jual', 'stok', 'stok_minimum', 'stok_maksimum', 'lokasi_rak', 'aktif']);
    $export = $pdo->query('SELECT * FROM produk WHERE deleted_at IS NULL ORDER BY kode ASC');
    foreach ($export as $row) {
        fputcsv($output, [
            $row['kode'], $row['barcode'], $row['nama'], $row['kategori'], $row['satuan'],
            number_format((float) $row['harga_beli'], 2, '.', ''),
            number_format((float) $row['harga_jual'], 2, '.', ''),
            number_format((float) $row['stok'], 2, '.', ''),
            number_format((float) $row['stok_minimum'], 2, '.', ''),
            $row['stok_maksimum'] !== null ? number_format((float) $row['stok_maksimum'], 2, '.', '') : '',
            $row['lokasi_rak'], (int) $row['aktif'],
        ]);
    }
    fclose($output);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!$canManage) {
        set_flash('danger', 'Anda tidak berhak mengubah data master produk.');
        redirect('produk.php');
    }

    $action = (string) post('action', '');

    try {
        if ($action === 'save') {
            $id          = (int) post('id', 0);
            $kode        = strtoupper(trim((string) post('kode', '')));
            $barcode     = trim((string) post('barcode', ''));
            $nama        = trim((string) post('nama', ''));
            $kategori    = trim((string) post('kategori', ''));
            $satuan      = (string) post('satuan', 'PCS');
            $hargaBeli   = (float) post('harga_beli', 0);
            $hargaJual   = (float) post('harga_jual', 0);
            $stok        = (float) post('stok', 0);
            $stokMinimum = (float) post('stok_minimum', STOK_MINIMUM);
            $stokMaksimum = post('stok_maksimum') !== null && post('stok_maksimum') !== ''
                ? (float) post('stok_maksimum') : null;
            $lokasiRak   = trim((string) post('lokasi_rak', ''));
            $aktif       = post('aktif') === '0' ? 0 : 1;

            if ($kode === '' || $nama === '') {
                throw new RuntimeException('Kode material dan nama produk wajib diisi.');
            }
            if (!in_array($satuan, ['PCS', 'KG', 'BOX'], true)) {
                throw new RuntimeException('Satuan tidak valid.');
            }
            if ($hargaBeli < 0 || $hargaJual < 0 || $stok < 0 || $stokMinimum < 0) {
                throw new RuntimeException('Harga, stok, dan stok minimum tidak boleh bernilai negatif.');
            }
            if ($stokMaksimum !== null && $stokMaksimum < $stokMinimum) {
                throw new RuntimeException('Stok maksimum tidak boleh lebih kecil dari stok minimum.');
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
                        'UPDATE produk
                         SET kode = ?, barcode = ?, nama = ?, kategori = ?, satuan = ?,
                             harga_beli = ?, harga_jual = ?, stok = ?, stok_minimum = ?,
                             stok_maksimum = ?, lokasi_rak = ?, aktif = ?
                         WHERE id = ?'
                    )->execute([
                        $kode, $barcode !== '' ? $barcode : null, $nama,
                        $kategori !== '' ? $kategori : null, $satuan, $hargaBeli, $hargaJual,
                        $stok, $stokMinimum, $stokMaksimum,
                        $lokasiRak !== '' ? $lokasiRak : null, $aktif, $id,
                    ]);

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

                        if ($selisih > 0) {
                            fifo_add_layer($pdo, $id, $selisih, $hargaBeli, 'adjustment', null, 'ADJ-MANUAL');
                        } else {
                            fifo_consume($pdo, $id, abs($selisih));
                        }
                    }

                    audit_log('update', 'master_produk', 'produk', $id, $old, [
                        'kode' => $kode, 'barcode' => $barcode, 'nama' => $nama,
                        'kategori' => $kategori, 'satuan' => $satuan,
                        'harga_beli' => $hargaBeli, 'harga_jual' => $hargaJual,
                        'stok' => $stok, 'stok_minimum' => $stokMinimum,
                        'stok_maksimum' => $stokMaksimum, 'lokasi_rak' => $lokasiRak,
                        'aktif' => $aktif,
                    ]);

                    set_flash('success', 'Produk "' . $nama . '" berhasil diperbarui.');
                } else {
                    $pdo->prepare(
                        'INSERT INTO produk
                            (kode, barcode, nama, kategori, satuan, harga_beli, harga_jual, stok,
                             stok_minimum, stok_maksimum, lokasi_rak, aktif)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([
                        $kode, $barcode !== '' ? $barcode : null, $nama,
                        $kategori !== '' ? $kategori : null, $satuan, $hargaBeli, $hargaJual,
                        $stok, $stokMinimum, $stokMaksimum,
                        $lokasiRak !== '' ? $lokasiRak : null, $aktif,
                    ]);
                    $newId = (int) $pdo->lastInsertId();

                    if ($stok > 0) {
                        $pdo->prepare(
                            "INSERT INTO mutasi_stok
                                (tanggal, produk_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir)
                             VALUES (NOW(), ?, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal produk baru', ?, 0, ?)"
                        )->execute([$newId, $stok, $stok]);
                        fifo_add_layer($pdo, $newId, $stok, $hargaBeli, 'opening', null, 'SALDO-AWAL');
                    }

                    audit_log('create', 'master_produk', 'produk', $newId, null, [
                        'kode' => $kode, 'barcode' => $barcode, 'nama' => $nama,
                        'kategori' => $kategori, 'satuan' => $satuan,
                        'harga_beli' => $hargaBeli, 'harga_jual' => $hargaJual,
                        'stok' => $stok, 'stok_minimum' => $stokMinimum,
                        'stok_maksimum' => $stokMaksimum, 'lokasi_rak' => $lokasiRak,
                        'aktif' => $aktif,
                    ]);

                    set_flash('success', 'Produk baru "' . $nama . '" berhasil ditambahkan.');
                }

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'import') {
            $file = $_FILES['file'] ?? null;
            if (!$file || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Pilih file CSV yang akan diimpor.');
            }
            if ((int) $file['size'] > 2 * 1024 * 1024) {
                throw new RuntimeException('Ukuran file maksimal 2 MB.');
            }

            $handle = fopen((string) $file['tmp_name'], 'r');
            if ($handle === false) {
                throw new RuntimeException('File CSV tidak dapat dibaca.');
            }

            $header = fgetcsv($handle);
            if (!$header) {
                fclose($handle);
                throw new RuntimeException('File CSV kosong.');
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $map = array_map(static fn ($value): string => strtolower(trim((string) $value)), $header);
            foreach (['kode', 'nama'] as $required) {
                if (!in_array($required, $map, true)) {
                    fclose($handle);
                    throw new RuntimeException('Kolom wajib tidak ditemukan: ' . $required . '.');
                }
            }

            $num = static function ($value): float {
                $value = trim((string) $value);
                if ($value === '') {
                    return 0.0;
                }
                $value = str_replace(' ', '', $value);
                if (strpos($value, ',') !== false) {
                    $value = str_replace('.', '', $value);
                    $value = str_replace(',', '.', $value);
                }

                return is_numeric($value) ? (float) $value : 0.0;
            };

            $created = 0;
            $updated = 0;
            $line = 1;
            $pdo->beginTransaction();

            try {
                while (($row = fgetcsv($handle)) !== false) {
                    $line++;
                    if (count($row) === 1 && trim((string) $row[0]) === '') {
                        continue;
                    }

                    $data = [];
                    foreach ($map as $index => $key) {
                        $data[$key] = trim((string) ($row[$index] ?? ''));
                    }

                    $kode = strtoupper($data['kode'] ?? '');
                    $nama = $data['nama'] ?? '';
                    if ($kode === '' || $nama === '') {
                        throw new RuntimeException('Baris ' . $line . ': kode dan nama wajib diisi.');
                    }

                    $satuan = strtoupper($data['satuan'] ?? 'PCS');
                    if (!in_array($satuan, ['PCS', 'KG', 'BOX'], true)) {
                        throw new RuntimeException('Baris ' . $line . ': satuan harus PCS, KG, atau BOX.');
                    }

                    $hargaBeli = $num($data['harga_beli'] ?? 0);
                    $hargaJual = $num($data['harga_jual'] ?? 0);
                    $stok = $num($data['stok'] ?? 0);
                    $stokMinimum = $num($data['stok_minimum'] ?? STOK_MINIMUM);
                    $stokMaksimum = ($data['stok_maksimum'] ?? '') !== '' ? $num($data['stok_maksimum']) : null;
                    if ($hargaBeli < 0 || $hargaJual < 0 || $stok < 0 || $stokMinimum < 0) {
                        throw new RuntimeException('Baris ' . $line . ': nilai harga/stok tidak boleh negatif.');
                    }
                    if ($stokMaksimum !== null && $stokMaksimum < $stokMinimum) {
                        throw new RuntimeException('Baris ' . $line . ': stok maksimum lebih kecil dari stok minimum.');
                    }

                    $barcode = $data['barcode'] ?? '';
                    $kategori = $data['kategori'] ?? '';
                    $lokasiRak = $data['lokasi_rak'] ?? '';
                    $aktif = in_array(strtolower($data['aktif'] ?? '1'), ['1', 'aktif', 'ya', 'yes', 'true'], true) ? 1 : 0;

                    $stmt = $pdo->prepare('SELECT * FROM produk WHERE kode = ? AND deleted_at IS NULL LIMIT 1');
                    $stmt->execute([$kode]);
                    $old = $stmt->fetch();

                    if ($old) {
                        $pdo->prepare(
                            'UPDATE produk
                             SET barcode = ?, nama = ?, kategori = ?, satuan = ?, harga_beli = ?, harga_jual = ?,
                                 stok = ?, stok_minimum = ?, stok_maksimum = ?, lokasi_rak = ?, aktif = ?
                             WHERE id = ?'
                        )->execute([
                            $barcode !== '' ? $barcode : null, $nama, $kategori !== '' ? $kategori : null,
                            $satuan, $hargaBeli, $hargaJual, $stok, $stokMinimum, $stokMaksimum,
                            $lokasiRak !== '' ? $lokasiRak : null, $aktif, (int) $old['id'],
                        ]);

                        $selisih = $stok - (float) $old['stok'];
                        if (abs($selisih) > 0.0001) {
                            $pdo->prepare(
                                "INSERT INTO mutasi_stok
                                    (tanggal, produk_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir)
                                 VALUES (NOW(), ?, 'adjustment', NULL, 'IMPORT-CSV', ?, ?, ?, ?)"
                            )->execute([
                                (int) $old['id'],
                                'Penyesuaian stok dari import CSV (dari ' . format_qty($old['stok']) . ' menjadi ' . format_qty($stok) . ')',
                                $selisih > 0 ? $selisih : 0,
                                $selisih < 0 ? abs($selisih) : 0,
                                $stok,
                            ]);
                            if ($selisih > 0) {
                                fifo_add_layer($pdo, (int) $old['id'], $selisih, $hargaBeli, 'adjustment', null, 'IMPORT-CSV');
                            } else {
                                fifo_consume($pdo, (int) $old['id'], abs($selisih));
                            }
                        }

                        audit_log('update', 'master_produk', 'produk', (int) $old['id'], $old, ['kode' => $kode, 'nama' => $nama, 'stok' => $stok]);
                        $updated++;
                    } else {
                        $pdo->prepare(
                            'INSERT INTO produk
                                (kode, barcode, nama, kategori, satuan, harga_beli, harga_jual, stok,
                                 stok_minimum, stok_maksimum, lokasi_rak, aktif)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                        )->execute([
                            $kode, $barcode !== '' ? $barcode : null, $nama, $kategori !== '' ? $kategori : null,
                            $satuan, $hargaBeli, $hargaJual, $stok, $stokMinimum, $stokMaksimum,
                            $lokasiRak !== '' ? $lokasiRak : null, $aktif,
                        ]);
                        $newId = (int) $pdo->lastInsertId();

                        if ($stok > 0) {
                            $pdo->prepare(
                                "INSERT INTO mutasi_stok
                                    (tanggal, produk_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir)
                                 VALUES (NOW(), ?, 'opening', NULL, 'IMPORT-CSV', 'Saldo awal dari import CSV', ?, 0, ?)"
                            )->execute([$newId, $stok, $stok]);
                            fifo_add_layer($pdo, $newId, $stok, $hargaBeli, 'opening', null, 'IMPORT-CSV');
                        }

                        audit_log('create', 'master_produk', 'produk', $newId, null, ['kode' => $kode, 'nama' => $nama, 'stok' => $stok]);
                        $created++;
                    }
                }

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                fclose($handle);
                throw $e;
            }
            fclose($handle);

            set_flash('success', 'Import selesai: ' . ($created + $updated) . ' baris (' . $created . ' baru, ' . $updated . ' diperbarui).');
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

            $stmt = $pdo->prepare('SELECT * FROM produk WHERE id = ? AND deleted_at IS NULL');
            $stmt->execute([$id]);
            $old = $stmt->fetch();
            if (!$old) {
                throw new RuntimeException('Produk tidak ditemukan.');
            }

            $pdo->prepare('UPDATE produk SET aktif = 0, deleted_at = NOW() WHERE id = ?')->execute([$id]);
            audit_log('delete', 'master_produk', 'produk', $id, $old, ['deleted_at' => date('Y-m-d H:i:s')]);
            set_flash('success', 'Produk "' . $old['nama'] . '" berhasil dihapus.');
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }

    redirect('produk.php');
}

$produkList = $pdo->query('SELECT * FROM produk WHERE deleted_at IS NULL ORDER BY nama ASC')->fetchAll();

$fifoValues = [];
foreach ($pdo->query('SELECT produk_id, SUM(qty_sisa * harga_satuan) AS nilai FROM stok_layer GROUP BY produk_id')->fetchAll() as $row) {
    $fifoValues[(int) $row['produk_id']] = (float) $row['nilai'];
}

$totalProduk = count($produkList);
$nilaiStok   = 0.0;
$stokMenipis = 0;
foreach ($produkList as $p) {
    $nilaiStok += $fifoValues[(int) $p['id']] ?? 0.0;
    if ((float) $p['stok'] <= (float) ($p['stok_minimum'] ?? STOK_MINIMUM)) {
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
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-light border" href="produk.php?export=csv">
                <i class="bi bi-file-earmark-excel me-1"></i> Export CSV
            </a>
            <button class="btn btn-light border" type="button" data-bs-toggle="modal" data-bs-target="#modalImport">
                <i class="bi bi-upload me-1"></i> Import CSV
            </button>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalProduk" data-mode="add">
                <i class="bi bi-plus-lg me-1"></i> Tambah Produk
            </button>
        </div>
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
                <div class="stat-hint">Berdasarkan layer FIFO</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-exclamation-triangle"></i></div>
            <div>
                <div class="stat-label">Stok Menipis</div>
                <div class="stat-value"><?= number_format($stokMenipis, 0, ',', '.') ?></div>
                <div class="stat-hint">Stok &le; batas minimum produk</div>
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
                        $stokMinimum = (float) ($p['stok_minimum'] ?? STOK_MINIMUM);
                        if ($stok <= 0) {
                            $statusHtml = '<span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle">Habis</span>';
                        } elseif ($stok <= $stokMinimum) {
                            $statusHtml = '<span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">Menipis</span>';
                        } elseif (!(int) $p['aktif']) {
                            $statusHtml = '<span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">Nonaktif</span>';
                        } else {
                            $statusHtml = '<span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Tersedia</span>';
                        }
                        ?>
                        <tr>
                            <td>
                                <div class="cell-title"><?= e($p['nama']) ?></div>
                                <div class="cell-sub mono">
                                    <?= e($p['kode']) ?>
                                    <?php if (!empty($p['barcode'])): ?> · <?= e($p['barcode']) ?><?php endif; ?>
                                    <?php if (!empty($p['kategori'])): ?> · <?= e($p['kategori']) ?><?php endif; ?>
                                </div>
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
                                                data-barcode="<?= e($p['barcode'] ?? '') ?>"
                                                data-nama="<?= e($p['nama']) ?>"
                                                data-kategori="<?= e($p['kategori'] ?? '') ?>"
                                                data-satuan="<?= e($p['satuan']) ?>"
                                                data-harga-beli="<?= (float) $p['harga_beli'] ?>"
                                                data-harga-jual="<?= (float) $p['harga_jual'] ?>"
                                                data-stok="<?= (float) $p['stok'] ?>"
                                                data-stok-minimum="<?= (float) ($p['stok_minimum'] ?? STOK_MINIMUM) ?>"
                                                data-stok-maksimum="<?= $p['stok_maksimum'] !== null ? (float) $p['stok_maksimum'] : '' ?>"
                                                data-lokasi-rak="<?= e($p['lokasi_rak'] ?? '') ?>"
                                                data-aktif="<?= (int) $p['aktif'] ?>">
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
                    <div class="col-md-4">
                        <label class="form-label required" for="produkKode">Kode Material (SKU)</label>
                        <input type="text" class="form-control" id="produkKode" name="kode" maxlength="30"
                               placeholder="contoh: SKU-006" required>
                        <div class="form-text">Kode unik, tidak boleh sama antar produk.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="produkBarcode">Barcode</label>
                        <input type="text" class="form-control" id="produkBarcode" name="barcode" maxlength="50"
                               placeholder="opsional">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="produkKategori">Kategori</label>
                        <input type="text" class="form-control" id="produkKategori" name="kategori" maxlength="60"
                               placeholder="contoh: ATK">
                    </div>
                    <div class="col-12">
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
                    <div class="col-md-4">
                        <label class="form-label required" for="produkStokMinimum">Stok Minimum</label>
                        <input type="number" class="form-control" id="produkStokMinimum" name="stok_minimum"
                               min="0" step="0.01" value="<?= STOK_MINIMUM ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="produkStokMaksimum">Stok Maksimum</label>
                        <input type="number" class="form-control" id="produkStokMaksimum" name="stok_maksimum"
                               min="0" step="0.01" placeholder="opsional">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="produkLokasiRak">Lokasi Rak</label>
                        <input type="text" class="form-control" id="produkLokasiRak" name="lokasi_rak"
                               maxlength="50" placeholder="contoh: A-01">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="produkAktif">Status</label>
                        <select class="form-select" id="produkAktif" name="aktif">
                            <option value="1">Aktif</option>
                            <option value="0">Nonaktif</option>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <div class="alert alert-info py-2 px-3 mb-0 w-100" style="font-size:12px">
                            <i class="bi bi-info-circle me-1"></i>
                            Perubahan stok manual tercatat sebagai adjustment pada kartu stok.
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

<div class="modal fade" id="modalImport" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="import">
            <div class="modal-header">
                <h5 class="modal-title">Import Produk dari CSV</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label required" for="produkFile">File CSV</label>
                    <input class="form-control" type="file" id="produkFile" name="file" accept=".csv,text/csv" required>
                </div>
                <div class="alert alert-light border mb-0" style="font-size:12.5px">
                    <div class="fw-semibold mb-1">Format kolom</div>
                    <div class="mono">kode, barcode, nama, kategori, satuan, harga_beli, harga_jual, stok, stok_minimum, stok_maksimum, lokasi_rak, aktif</div>
                    <div class="mt-2 text-muted">Kode yang sudah ada akan diperbarui. Perubahan stok otomatis membuat penyesuaian layer FIFO. Maksimal 2 MB.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-upload me-1"></i> Import</button>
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
        document.getElementById('produkStokMinimum').value = '<?= STOK_MINIMUM ?>';
        document.getElementById('produkStokMaksimum').value = '';
        document.getElementById('produkBarcode').value = '';
        document.getElementById('produkKategori').value = '';
        document.getElementById('produkLokasiRak').value = '';
        document.getElementById('produkAktif').value = '1';
        document.getElementById('produkHargaBeli').value = '0';
        document.getElementById('produkHargaJual').value = '0';

        if (isEdit) {
            document.getElementById('produkId').value = trigger.getAttribute('data-id');
            document.getElementById('produkKode').value = trigger.getAttribute('data-kode');
            document.getElementById('produkBarcode').value = trigger.getAttribute('data-barcode');
            document.getElementById('produkNama').value = trigger.getAttribute('data-nama');
            document.getElementById('produkKategori').value = trigger.getAttribute('data-kategori');
            document.getElementById('produkSatuan').value = trigger.getAttribute('data-satuan');
            document.getElementById('produkHargaBeli').value = trigger.getAttribute('data-harga-beli');
            document.getElementById('produkHargaJual').value = trigger.getAttribute('data-harga-jual');
            document.getElementById('produkStok').value = trigger.getAttribute('data-stok');
            document.getElementById('produkStokMinimum').value = trigger.getAttribute('data-stok-minimum');
            document.getElementById('produkStokMaksimum').value = trigger.getAttribute('data-stok-maksimum');
            document.getElementById('produkLokasiRak').value = trigger.getAttribute('data-lokasi-rak');
            document.getElementById('produkAktif').value = trigger.getAttribute('data-aktif');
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
