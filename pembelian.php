<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();

$canCreate  = has_role('Admin', 'Staff Purchasing');
$canReceive = has_role('Admin', 'Staff Gudang');

/* ---------------------------------------------------------------------
|  Endpoint AJAX: detail PO (JSON)
| -------------------------------------------------------------------- */
if (query('ajax') === 'detail') {
    header('Content-Type: application/json; charset=utf-8');

    $id = (int) query('id', 0);
    $stmt = $pdo->prepare(
        'SELECT p.*, m.nama AS supplier_nama, m.kode AS supplier_kode, m.alamat, m.telepon,
                u.nama AS creator_nama
         FROM pembelian p
         JOIN mitra m ON m.id = p.supplier_id
         LEFT JOIN users u ON u.id = p.created_by
         WHERE p.id = ?'
    );
    $stmt->execute([$id]);
    $po = $stmt->fetch();

    if (!$po) {
        http_response_code(404);
        echo json_encode(['error' => 'PO tidak ditemukan.']);
        exit;
    }

    $stmt = $pdo->prepare(
        'SELECT d.*, pr.kode, pr.nama, pr.satuan
         FROM pembelian_detail d
         JOIN produk pr ON pr.id = d.produk_id
         WHERE d.pembelian_id = ?
         ORDER BY d.id'
    );
    $stmt->execute([$id]);

    echo json_encode(['header' => $po, 'details' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------------------------------------------------------------------
|  Aksi POST
| -------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) post('action', '');

    try {
        if ($action === 'create') {
            if (!$canCreate) {
                throw new RuntimeException('Anda tidak berhak membuat Purchase Order.');
            }

            $supplierId = (int) post('supplier_id', 0);
            $tanggal    = (string) post('tanggal', date('Y-m-d'));
            $catatan    = trim((string) post('catatan', ''));
            $items      = post('items', []);

            $parsedTanggal = DateTime::createFromFormat('Y-m-d', $tanggal);
            if (!$parsedTanggal || $parsedTanggal->format('Y-m-d') !== $tanggal) {
                throw new RuntimeException('Tanggal PO tidak valid.');
            }

            $stmt = $pdo->prepare('SELECT id, nama, tipe FROM mitra WHERE id = ?');
            $stmt->execute([$supplierId]);
            $supplier = $stmt->fetch();
            if (!$supplier || $supplier['tipe'] !== 'supplier') {
                throw new RuntimeException('Supplier yang dipilih tidak valid.');
            }

            if (!is_array($items)) {
                $items = [];
            }

            $clean = [];
            foreach ($items as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $produkId = (int) ($row['produk_id'] ?? 0);
                $qty      = (float) ($row['qty'] ?? 0);
                $harga    = (float) ($row['harga'] ?? 0);

                if ($produkId <= 0) {
                    continue;
                }
                if ($qty <= 0) {
                    throw new RuntimeException('Qty setiap item harus lebih besar dari 0.');
                }
                if ($harga < 0) {
                    throw new RuntimeException('Harga item tidak boleh negatif.');
                }

                if (isset($clean[$produkId])) {
                    $old = $clean[$produkId];
                    $newQty = $old['qty'] + $qty;
                    $clean[$produkId]['harga'] = round((($old['qty'] * $old['harga']) + ($qty * $harga)) / $newQty, 2);
                    $clean[$produkId]['qty'] = $newQty;
                } else {
                    $clean[$produkId] = ['produk_id' => $produkId, 'qty' => $qty, 'harga' => $harga];
                }
            }

            if (!$clean) {
                throw new RuntimeException('Tambahkan minimal satu item produk pada PO.');
            }

            $lockOrder = array_keys($clean);
            sort($lockOrder);
            $pdo->beginTransaction();

            try {
                $checkProduk = $pdo->prepare('SELECT kode, nama FROM produk WHERE id = ? FOR UPDATE');
                foreach ($lockOrder as $produkId) {
                    $checkProduk->execute([$produkId]);
                    if (!$checkProduk->fetch()) {
                        throw new RuntimeException('Salah satu produk tidak ditemukan.');
                    }
                }

                $noPo = generate_document_no($pdo, 'pembelian', 'no_po', 'PO');

                $pdo->prepare(
                    "INSERT INTO pembelian (no_po, tanggal, supplier_id, status, total, catatan, created_by)
                     VALUES (?, ?, ?, 'Draft', 0, ?, ?)"
                )->execute([$noPo, $tanggal, $supplierId, $catatan !== '' ? $catatan : null, (int) auth_user()['id']]);

                $poId = (int) $pdo->lastInsertId();

                $insertDetail = $pdo->prepare(
                    'INSERT INTO pembelian_detail (pembelian_id, produk_id, qty, harga, subtotal) VALUES (?, ?, ?, ?, ?)'
                );

                $total = 0.0;
                foreach ($clean as $row) {
                    $subtotal = round($row['qty'] * $row['harga'], 2);
                    $total += $subtotal;
                    $insertDetail->execute([$poId, $row['produk_id'], $row['qty'], $row['harga'], $subtotal]);
                }

                $pdo->prepare('UPDATE pembelian SET total = ? WHERE id = ?')->execute([$total, $poId]);

                $pdo->commit();
                set_flash('success', 'Purchase Order ' . $noPo . ' berhasil dibuat dengan status Draft.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'receive') {
            if (!$canReceive) {
                throw new RuntimeException('Anda tidak berhak melakukan penerimaan barang.');
            }

            $id = (int) post('id', 0);

            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare('SELECT * FROM pembelian WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $po = $stmt->fetch();

                if (!$po) {
                    throw new RuntimeException('Purchase Order tidak ditemukan.');
                }
                if ($po['status'] !== 'Draft') {
                    throw new RuntimeException('PO ' . $po['no_po'] . ' sudah diproses (status: ' . $po['status'] . ').');
                }

                $stmt = $pdo->prepare(
                    'SELECT d.*, pr.nama AS produk_nama
                     FROM pembelian_detail d
                     JOIN produk pr ON pr.id = d.produk_id
                     WHERE d.pembelian_id = ?
                     ORDER BY d.produk_id'
                );
                $stmt->execute([$id]);
                $details = $stmt->fetchAll();

                if (!$details) {
                    throw new RuntimeException('PO tidak memiliki item untuk diterima.');
                }

                $grTotal = 0.0;
                foreach ($details as $detail) {
                    $grTotal += (float) $detail['subtotal'];
                }

                $noGr = generate_document_no($pdo, 'penerimaan_barang', 'no_gr', 'GR');
                $pdo->prepare(
                    'INSERT INTO penerimaan_barang (no_gr, pembelian_id, tanggal, diterima_oleh, total, catatan)
                     VALUES (?, ?, CURDATE(), ?, ?, ?)'
                )->execute([
                    $noGr,
                    $id,
                    (int) auth_user()['id'],
                    $grTotal,
                    'Penerimaan barang ' . $po['no_po'],
                ]);
                $grId = (int) $pdo->lastInsertId();

                $lockProduk = $pdo->prepare('SELECT stok FROM produk WHERE id = ? FOR UPDATE');
                $updateStok = $pdo->prepare('UPDATE produk SET stok = ?, harga_beli = ? WHERE id = ?');
                $insertMutasi = $pdo->prepare(
                    "INSERT INTO mutasi_stok
                        (tanggal, produk_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir)
                     VALUES (NOW(), ?, 'pembelian', ?, ?, ?, ?, 0, ?)"
                );
                $insertGrDetail = $pdo->prepare(
                    'INSERT INTO penerimaan_barang_detail (penerimaan_id, produk_id, qty, harga, subtotal)
                     VALUES (?, ?, ?, ?, ?)'
                );

                foreach ($details as $detail) {
                    $lockProduk->execute([$detail['produk_id']]);
                    $stokLama = (float) $lockProduk->fetchColumn();
                    $stokBaru = $stokLama + (float) $detail['qty'];

                    $updateStok->execute([$stokBaru, $detail['harga'], $detail['produk_id']]);

                    $insertMutasi->execute([
                        $detail['produk_id'],
                        $id,
                        $po['no_po'],
                        'Penerimaan barang PO ' . $po['no_po'],
                        $detail['qty'],
                        $stokBaru,
                    ]);

                    $insertGrDetail->execute([
                        $grId,
                        $detail['produk_id'],
                        $detail['qty'],
                        $detail['harga'],
                        $detail['subtotal'],
                    ]);
                }

                $pdo->prepare("UPDATE pembelian SET status = 'Completed', received_at = NOW() WHERE id = ?")
                    ->execute([$id]);

                $pdo->prepare(
                    "INSERT INTO jurnal_keuangan (tanggal, ref_type, ref_id, ref_no, keterangan, jenis, nominal)
                     VALUES (CURDATE(), 'pembelian', ?, ?, ?, 'keluar', ?)"
                )->execute([
                    $id,
                    $po['no_po'],
                    'Pembayaran pembelian ' . $po['no_po'],
                    $po['total'],
                ]);

                $pdo->commit();
                set_flash('success', 'Barang untuk ' . $po['no_po'] . ' berhasil diterima (dokumen ' . $noGr . '). Stok produk telah diperbarui dan jurnal kas keluar tercatat.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'delete') {
            if (!$canCreate) {
                throw new RuntimeException('Anda tidak berhak menghapus Purchase Order.');
            }

            $id = (int) post('id', 0);

            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare('SELECT no_po, status FROM pembelian WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $po = $stmt->fetch();

                if (!$po) {
                    throw new RuntimeException('Purchase Order tidak ditemukan.');
                }
                if ($po['status'] !== 'Draft') {
                    throw new RuntimeException('Hanya PO berstatus Draft yang dapat dihapus.');
                }

                $pdo->prepare('DELETE FROM pembelian WHERE id = ?')->execute([$id]);
                $pdo->commit();

                set_flash('success', 'PO ' . $po['no_po'] . ' berhasil dihapus.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }

    redirect('pembelian.php');
}

$page_title = 'Pembelian (PO)';
$active     = 'pembelian';

/* ---------------------------------------------------------------------
|  Halaman form pembuatan PO
| -------------------------------------------------------------------- */
if (query('mode') === 'create') {
    if (!$canCreate) {
        set_flash('danger', 'Anda tidak berhak membuat Purchase Order.');
        redirect('pembelian.php');
    }

    $suppliers = $pdo->query("SELECT id, kode, nama FROM mitra WHERE tipe = 'supplier' ORDER BY nama")->fetchAll();
    $products  = $pdo->query('SELECT id, kode, nama, satuan, harga_beli, stok FROM produk ORDER BY nama')->fetchAll();
    $productsJson = json_encode(
        $products,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );

    require __DIR__ . '/includes/header.php';
    ?>

    <div class="page-heading">
        <div>
            <div class="breadcrumb-mini">
                <a href="pembelian.php" class="text-muted-2">Pembelian</a>
                <i class="bi bi-chevron-right"></i> Buat PO
            </div>
            <h1>Buat Purchase Order</h1>
            <p>PO akan tersimpan sebagai Draft. Stok baru bertambah setelah tombol <strong>Terima Barang</strong> dijalankan.</p>
        </div>
        <a href="pembelian.php" class="btn btn-light border">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    <form method="post" id="formPO">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">

        <div class="card mb-3">
            <div class="card-header">
                <h6><i class="bi bi-info-circle me-1 text-primary"></i> Informasi PO</h6>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label required" for="supplierId">Supplier</label>
                        <select class="form-select" id="supplierId" name="supplier_id" required>
                            <option value="">Pilih supplier…</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= (int) $s['id'] ?>"><?= e($s['kode']) ?> — <?= e($s['nama']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$suppliers): ?>
                            <div class="form-text text-danger">Belum ada supplier. Tambahkan dulu di menu Supplier &amp; Customer.</div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label required" for="tanggalPO">Tanggal PO</label>
                        <input type="date" class="form-control" id="tanggalPO" name="tanggal"
                               value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="catatanPO">Catatan</label>
                        <input type="text" class="form-control" id="catatanPO" name="catatan"
                               placeholder="Opsional" maxlength="255">
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h6><i class="bi bi-list-check me-1 text-primary"></i> Item Produk</h6>
                <span class="sub" id="itemCount">0 item</span>
                <button type="button" class="btn btn-soft btn-sm ms-auto" id="btnTambahItem">
                    <i class="bi bi-plus-lg me-1"></i> Tambah Item
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table align-middle mb-0" id="tableItems">
                        <thead>
                            <tr>
                                <th style="min-width:280px">Produk</th>
                                <th style="width:130px">Qty</th>
                                <th style="width:180px">Harga Beli</th>
                                <th style="width:160px" class="text-end">Subtotal</th>
                                <th style="width:60px"></th>
                            </tr>
                        </thead>
                        <tbody id="itemRows"></tbody>
                    </table>
                </div>
            </div>
            <div class="card-body border-top d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="text-muted" style="font-size:12.5px">
                    <i class="bi bi-info-circle me-1"></i>Harga beli terisi otomatis dari master produk dan masih bisa diubah.
                </div>
                <div class="text-end">
                    <div class="text-muted" style="font-size:12px">Grand Total</div>
                    <div class="fs-4 fw-bold" id="grandTotal">Rp 0</div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="pembelian.php" class="btn btn-light border">Batal</a>
            <button type="submit" class="btn btn-primary px-4">
                <i class="bi bi-save me-1"></i> Simpan PO
            </button>
        </div>
    </form>

    <?php
    $page_scripts = 'window.PRODUCTS = ' . $productsJson . ";\n" . <<<'JS'
(function () {
    var PRODUCTS = window.PRODUCTS || [];
    var rows = document.getElementById('itemRows');
    var rowIndex = 0;

    function findProduct(id) {
        for (var i = 0; i < PRODUCTS.length; i++) {
            if (String(PRODUCTS[i].id) === String(id)) return PRODUCTS[i];
        }
        return null;
    }

    function recalc() {
        var total = 0;
        var count = 0;
        rows.querySelectorAll('tr').forEach(function (tr) {
            var select = tr.querySelector('.produk-select');
            var qty = parseFloat(tr.querySelector('.qty-input').value) || 0;
            var harga = parseFloat(tr.querySelector('.harga-input').value) || 0;
            var subtotal = qty * harga;
            tr.querySelector('.subtotal-cell').textContent = window.formatRupiah(subtotal);
            if (select && select.value) {
                total += subtotal;
                count++;
            }
        });
        document.getElementById('grandTotal').textContent = window.formatRupiah(total);
        document.getElementById('itemCount').textContent = count + ' item';
    }

    function addRow() {
        var idx = rowIndex++;
        var options = '<option value="">Pilih produk…</option>';
        PRODUCTS.forEach(function (p) {
            options += '<option value="' + p.id + '" data-harga="' + p.harga_beli +
                '" data-stok="' + p.stok + '" data-satuan="' + p.satuan + '">' +
                p.kode + ' — ' + p.nama + '</option>';
        });

        var tr = document.createElement('tr');
        tr.innerHTML =
            '<td>' +
                '<select name="items[' + idx + '][produk_id]" class="form-select form-select-sm produk-select" required>' + options + '</select>' +
                '<div class="small text-muted mt-1 row-info">Stok saat ini: -</div>' +
            '</td>' +
            '<td><input type="number" name="items[' + idx + '][qty]" class="form-control form-control-sm qty-input" min="0.01" step="0.01" value="1" required></td>' +
            '<td><input type="number" name="items[' + idx + '][harga]" class="form-control form-control-sm harga-input" min="0" step="0.01" value="0" required></td>' +
            '<td class="text-end money subtotal-cell">Rp 0</td>' +
            '<td class="text-end"><button type="button" class="btn btn-sm btn-light border text-danger remove-row" title="Hapus baris"><i class="bi bi-x-lg"></i></button></td>';

        rows.appendChild(tr);
        recalc();
    }

    rows.addEventListener('change', function (event) {
        var target = event.target;
        if (!target.classList.contains('produk-select')) return;

        var tr = target.closest('tr');
        var product = findProduct(target.value);
        var hargaInput = tr.querySelector('.harga-input');
        var info = tr.querySelector('.row-info');

        if (product) {
            hargaInput.value = parseFloat(product.harga_beli) || 0;
            info.textContent = 'Stok saat ini: ' + window.formatQty(product.stok) + ' ' + product.satuan;
        } else {
            hargaInput.value = 0;
            info.textContent = 'Stok saat ini: -';
        }
        recalc();
    });

    rows.addEventListener('input', function (event) {
        if (event.target.classList.contains('qty-input') || event.target.classList.contains('harga-input')) {
            recalc();
        }
    });

    rows.addEventListener('click', function (event) {
        var button = event.target.closest('.remove-row');
        if (!button) return;
        var tr = button.closest('tr');
        if (rows.querySelectorAll('tr').length === 1) {
            tr.querySelector('.produk-select').value = '';
            tr.querySelector('.qty-input').value = 1;
            tr.querySelector('.harga-input').value = 0;
            tr.querySelector('.row-info').textContent = 'Stok saat ini: -';
            recalc();
        } else {
            tr.remove();
            recalc();
        }
    });

    document.getElementById('btnTambahItem').addEventListener('click', addRow);

    document.getElementById('formPO').addEventListener('submit', function (event) {
        var selected = Array.prototype.filter.call(rows.querySelectorAll('.produk-select'), function (select) {
            return select.value !== '';
        });
        if (selected.length === 0) {
            event.preventDefault();
            window.alert('Tambahkan minimal satu item produk terlebih dahulu.');
        }
    });

    addRow();
})();
JS;

    require __DIR__ . '/includes/footer.php';
    exit;
}

/* ---------------------------------------------------------------------
|  Halaman daftar PO
| -------------------------------------------------------------------- */
$daftarPO = $pdo->query(
    'SELECT p.*, m.nama AS supplier_nama, m.kode AS supplier_kode, u.nama AS creator_nama,
            (SELECT COUNT(*) FROM pembelian_detail d WHERE d.pembelian_id = p.id) AS item_count,
            (SELECT COALESCE(SUM(d.qty), 0) FROM pembelian_detail d WHERE d.pembelian_id = p.id) AS total_qty
     FROM pembelian p
     JOIN mitra m ON m.id = p.supplier_id
     LEFT JOIN users u ON u.id = p.created_by
     ORDER BY p.tanggal DESC, p.id DESC'
)->fetchAll();

$totalPO      = count($daftarPO);
$totalDraft   = 0;
$totalSelesai = 0;
$nilaiSelesai = 0.0;
foreach ($daftarPO as $po) {
    if ($po['status'] === 'Draft') {
        $totalDraft++;
    } elseif ($po['status'] === 'Completed') {
        $totalSelesai++;
        $nilaiSelesai += (float) $po['total'];
    }
}

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Transaksi <i class="bi bi-chevron-right"></i> Pembelian</div>
        <h1>Purchase Order</h1>
        <p>Buat PO ke supplier, lalu terima barang untuk menambah stok secara otomatis.</p>
    </div>
    <?php if ($canCreate): ?>
        <a href="pembelian.php?mode=create" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i> Buat PO
        </a>
    <?php endif; ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-cart"></i></div>
            <div>
                <div class="stat-label">Total PO</div>
                <div class="stat-value"><?= number_format($totalPO, 0, ',', '.') ?></div>
                <div class="stat-hint">Semua dokumen</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="stat-label">Draft</div>
                <div class="stat-value"><?= number_format($totalDraft, 0, ',', '.') ?></div>
                <div class="stat-hint">Menunggu penerimaan</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="stat-label">Completed</div>
                <div class="stat-value"><?= number_format($totalSelesai, 0, ',', '.') ?></div>
                <div class="stat-hint">Barang sudah diterima</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon violet"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-label">Nilai Pembelian</div>
                <div class="stat-value"><?= rupiah($nilaiSelesai) ?></div>
                <div class="stat-hint">PO selesai</div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-table me-1 text-primary"></i> Daftar Purchase Order</h6>
        <span class="sub"><?= number_format($totalPO, 0, ',', '.') ?> dokumen</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>No. PO / Tanggal</th>
                        <th>Supplier</th>
                        <th>Item</th>
                        <th class="text-end">Total</th>
                        <th>Status</th>
                        <th class="text-end no-sort">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftarPO as $po): ?>
                        <tr>
                            <td>
                                <div class="cell-title mono"><?= e($po['no_po']) ?></div>
                                <div class="cell-sub"><?= e(tanggal_id($po['tanggal'])) ?></div>
                            </td>
                            <td>
                                <div class="cell-title"><?= e($po['supplier_nama']) ?></div>
                                <div class="cell-sub mono"><?= e($po['supplier_kode']) ?></div>
                            </td>
                            <td>
                                <span class="badge rounded-pill bg-light text-dark border"><?= (int) $po['item_count'] ?> produk</span>
                                <div class="cell-sub"><?= format_qty($po['total_qty']) ?> unit</div>
                            </td>
                            <td class="text-end money fw-semibold" data-order="<?= (float) $po['total'] ?>"><?= rupiah($po['total']) ?></td>
                            <td>
                                <?= status_badge($po['status']) ?>
                                <?php if ($po['received_at']): ?>
                                    <div class="cell-sub"><?= e(datetime_id($po['received_at'])) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <button type="button" class="btn btn-light border" title="Detail"
                                            data-bs-toggle="modal" data-bs-target="#modalDetailPO"
                                            data-detail="<?= (int) $po['id'] ?>">
                                        <i class="bi bi-eye"></i>
                                    </button>

                                    <?php if ($po['status'] === 'Draft' && $canReceive): ?>
                                        <form method="post" class="d-inline"
                                              onsubmit="return confirm('Terima seluruh barang pada PO ini? Stok produk akan bertambah dan jurnal kas keluar tercatat.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="receive">
                                            <input type="hidden" name="id" value="<?= (int) $po['id'] ?>">
                                            <button type="submit" class="btn btn-success">
                                                <i class="bi bi-box-arrow-in-down me-1"></i> Terima Barang
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($po['status'] === 'Draft' && $canCreate): ?>
                                        <form method="post" class="d-inline"
                                              onsubmit="return confirm('Hapus PO draft ini?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $po['id'] ?>">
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

<div class="modal fade" id="modalDetailPO" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="detailPOTitle">Detail Purchase Order</h5>
                    <small class="text-muted" id="detailPOSubtitle">&nbsp;</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="detailPOBody">
                <div class="text-center text-muted py-4">Memuat data…</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php
$page_scripts = <<<'JS'
(function () {
    var modal = document.getElementById('modalDetailPO');
    if (!modal) return;

    var body = document.getElementById('detailPOBody');
    var title = document.getElementById('detailPOTitle');
    var subtitle = document.getElementById('detailPOSubtitle');

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function statusBadge(status) {
        var color = status === 'Completed' ? 'success' : (status === 'Cancelled' ? 'danger' : 'secondary');
        return '<span class="badge rounded-pill bg-' + color + '-subtle text-' + color + '-emphasis border border-' + color + '-subtle">' +
            escapeHtml(status) + '</span>';
    }

    modal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        var id = trigger ? trigger.getAttribute('data-detail') : null;
        if (!id) return;

        body.innerHTML = '<div class="text-center text-muted py-4">Memuat data…</div>';

        fetch('pembelian.php?ajax=detail&id=' + encodeURIComponent(id))
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.error) {
                    body.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(data.error) + '</div>';
                    return;
                }

                var po = data.header;
                title.textContent = po.no_po;
                subtitle.textContent = 'Supplier: ' + po.supplier_nama + ' · Tanggal: ' + po.tanggal;

                var rows = '';
                data.details.forEach(function (d, index) {
                    rows += '<tr>' +
                        '<td>' + (index + 1) + '</td>' +
                        '<td><div class="fw-semibold">' + escapeHtml(d.nama) + '</div><div class="cell-sub mono">' + escapeHtml(d.kode) + '</div></td>' +
                        '<td class="text-end">' + window.formatQty(d.qty) + ' ' + escapeHtml(d.satuan) + '</td>' +
                        '<td class="text-end">' + window.formatRupiah(d.harga) + '</td>' +
                        '<td class="text-end fw-semibold">' + window.formatRupiah(d.subtotal) + '</td>' +
                        '</tr>';
                });

                body.innerHTML =
                    '<div class="row g-3 mb-3">' +
                        '<div class="col-md-6"><div class="text-muted" style="font-size:11px">SUPPLIER</div><div class="fw-semibold">' + escapeHtml(po.supplier_nama) + '</div><div class="cell-sub">' + escapeHtml(po.alamat || '-') + '</div></div>' +
                        '<div class="col-md-3"><div class="text-muted" style="font-size:11px">TANGGAL</div><div class="fw-semibold">' + escapeHtml(po.tanggal) + '</div></div>' +
                        '<div class="col-md-3"><div class="text-muted" style="font-size:11px">STATUS</div>' + statusBadge(po.status) + '</div>' +
                    '</div>' +
                    (po.catatan ? '<div class="alert alert-light border py-2" style="font-size:12.5px"><strong>Catatan:</strong> ' + escapeHtml(po.catatan) + '</div>' : '') +
                    '<div class="table-responsive"><table class="table align-middle">' +
                        '<thead><tr><th>#</th><th>Produk</th><th class="text-end">Qty</th><th class="text-end">Harga</th><th class="text-end">Subtotal</th></tr></thead>' +
                        '<tbody>' + rows + '</tbody>' +
                        '<tfoot><tr><td colspan="4" class="text-end fw-semibold">Total</td><td class="text-end fw-bold">' + window.formatRupiah(po.total) + '</td></tr></tfoot>' +
                    '</table></div>' +
                    '<div class="text-muted mt-2" style="font-size:11.5px">Dibuat oleh: ' + escapeHtml(po.creator_nama || '-') +
                    (po.received_at ? ' · Diterima: ' + escapeHtml(po.received_at) : '') + '</div>';
            })
            .catch(function () {
                body.innerHTML = '<div class="alert alert-danger mb-0">Gagal memuat detail PO.</div>';
            });
    });
})();
JS;

require __DIR__ . '/includes/footer.php';
?>
