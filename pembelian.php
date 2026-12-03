<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('purchasing.read');

$canCreate  = can('purchasing.create');
$canReceive = can('purchasing.receive');
$canClose   = can('purchasing.close') || has_role('Admin');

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
        'SELECT d.*, pr.kode, pr.nama, pr.satuan,
                GREATEST(d.qty - d.qty_diterima, 0) AS sisa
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
            $ppnAktif   = post('ppn_aktif') === '1';
            $noFaktur   = trim((string) post('no_faktur_pajak', ''));
            $tanggalFaktur = trim((string) post('tanggal_faktur', ''));

            $parsedTanggal = DateTime::createFromFormat('Y-m-d', $tanggal);
            if (!$parsedTanggal || $parsedTanggal->format('Y-m-d') !== $tanggal) {
                throw new RuntimeException('Tanggal PO tidak valid.');
            }
            if ($tanggalFaktur !== '') {
                $parsedFaktur = DateTime::createFromFormat('Y-m-d', $tanggalFaktur);
                if (!$parsedFaktur || $parsedFaktur->format('Y-m-d') !== $tanggalFaktur) {
                    throw new RuntimeException('Tanggal faktur pajak tidak valid.');
                }
            }

            $stmt = $pdo->prepare('SELECT id, nama, tipe, termin_hari FROM mitra WHERE id = ? AND deleted_at IS NULL');
            $stmt->execute([$supplierId]);
            $supplier = $stmt->fetch();
            if (!$supplier || $supplier['tipe'] !== 'supplier') {
                throw new RuntimeException('Supplier yang dipilih tidak valid.');
            }
            $jatuhTempo = date('Y-m-d', strtotime($tanggal . ' +' . max(0, (int) $supplier['termin_hari']) . ' days'));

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
                $diskon   = (float) ($row['diskon'] ?? 0);

                if ($produkId <= 0) {
                    continue;
                }
                if ($qty <= 0) {
                    throw new RuntimeException('Qty setiap item harus lebih besar dari 0.');
                }
                if ($harga < 0) {
                    throw new RuntimeException('Harga item tidak boleh negatif.');
                }
                if ($diskon < 0 || $diskon > 100) {
                    throw new RuntimeException('Diskon item harus antara 0 dan 100 persen.');
                }

                $gross = round($qty * $harga, 2);
                $discNominal = round($gross * $diskon / 100, 2);
                $net = round($gross - $discNominal, 2);

                if (isset($clean[$produkId])) {
                    $old = $clean[$produkId];
                    $newQty = $old['qty'] + $qty;
                    $newGross = $old['gross'] + $gross;
                    $newDisc = $old['diskon_nominal'] + $discNominal;
                    $newNet = $old['net'] + $net;
                    $clean[$produkId] = [
                        'produk_id' => $produkId,
                        'qty' => $newQty,
                        'harga' => $newQty > 0 ? round($newNet / $newQty, 2) : 0,
                        'diskon_persen' => $newGross > 0 ? round($newDisc / $newGross * 100, 2) : 0,
                        'diskon_nominal' => round($newDisc, 2),
                        'subtotal' => round($newNet, 2),
                        'gross' => $newGross,
                        'net' => $newNet,
                    ];
                } else {
                    $clean[$produkId] = [
                        'produk_id' => $produkId,
                        'qty' => $qty,
                        'harga' => $qty > 0 ? round($net / $qty, 2) : 0,
                        'diskon_persen' => round($diskon, 2),
                        'diskon_nominal' => $discNominal,
                        'subtotal' => $net,
                        'gross' => $gross,
                        'net' => $net,
                    ];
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
                    "INSERT INTO pembelian
                        (no_po, tanggal, jatuh_tempo, supplier_id, status, total,
                         no_faktur_pajak, tanggal_faktur, catatan, created_by)
                     VALUES (?, ?, ?, ?, 'Draft', 0, ?, ?, ?, ?)"
                )->execute([
                    $noPo, $tanggal, $jatuhTempo, $supplierId,
                    $noFaktur !== '' ? $noFaktur : null,
                    $tanggalFaktur !== '' ? $tanggalFaktur : null,
                    $catatan !== '' ? $catatan : null, (int) auth_user()['id'],
                ]);

                $poId = (int) $pdo->lastInsertId();

                $insertDetail = $pdo->prepare(
                    'INSERT INTO pembelian_detail
                        (pembelian_id, produk_id, qty, harga, diskon_persen, diskon_nominal, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );

                $dpp = 0.0;
                foreach ($clean as $row) {
                    $subtotal = round((float) $row['subtotal'], 2);
                    $dpp += $subtotal;
                    $insertDetail->execute([
                        $poId, $row['produk_id'], $row['qty'], $row['harga'],
                        $row['diskon_persen'], $row['diskon_nominal'], $subtotal,
                    ]);
                }
                $dpp = round($dpp, 2);

                $ppn = $ppnAktif
                    ? hitung_ppn($dpp)
                    : ['tarif' => 0.0, 'nominal' => 0.0];
                $total = round($dpp + (float) $ppn['nominal'], 2);

                $pdo->prepare(
                    'UPDATE pembelian
                     SET total = ?, dpp = ?, ppn_tarif = ?, ppn_nominal = ?
                     WHERE id = ?'
                )->execute([$total, $dpp, (float) $ppn['tarif'], (float) $ppn['nominal'], $poId]);

                audit_log('create', 'purchasing', 'pembelian', $poId, null, [
                    'no_po' => $noPo, 'tanggal' => $tanggal, 'jatuh_tempo' => $jatuhTempo,
                    'supplier_id' => $supplierId, 'dpp' => $dpp, 'ppn' => (float) $ppn['nominal'], 'total' => $total,
                ]);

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

            $id        = (int) post('id', 0);
            $qtyInput  = post('qty', []);
            $catatan   = trim((string) post('catatan', ''));
            if (!is_array($qtyInput)) {
                $qtyInput = [];
            }

            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare('SELECT * FROM pembelian WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $po = $stmt->fetch();

                if (!$po) {
                    throw new RuntimeException('Purchase Order tidak ditemukan.');
                }
                if (!in_array($po['status'], ['Draft', 'Partially Received'], true)) {
                    throw new RuntimeException('PO ' . $po['no_po'] . ' tidak dapat diterima (status: ' . $po['status'] . ').');
                }

                $stmt = $pdo->prepare(
                    'SELECT d.*, pr.nama AS produk_nama
                     FROM pembelian_detail d
                     JOIN produk pr ON pr.id = d.produk_id
                     WHERE d.pembelian_id = ?
                     ORDER BY d.produk_id
                     FOR UPDATE'
                );
                $stmt->execute([$id]);
                $details = $stmt->fetchAll();

                if (!$details) {
                    throw new RuntimeException('PO tidak memiliki item untuk diterima.');
                }

                $received = [];
                foreach ($details as $detail) {
                    $produkId = (int) $detail['produk_id'];
                    $sisa     = max(0.0, (float) $detail['qty'] - (float) $detail['qty_diterima']);
                    $qty      = array_key_exists($produkId, $qtyInput)
                        ? (float) $qtyInput[$produkId]
                        : $sisa;

                    if ($qty < 0) {
                        throw new RuntimeException('Qty diterima tidak boleh negatif.');
                    }
                    if ($qty > $sisa + 0.0001) {
                        throw new RuntimeException('Qty diterima untuk ' . $detail['produk_nama'] . ' melebihi sisa PO (' . format_qty($sisa) . ').');
                    }
                    if ($qty > 0) {
                        $received[$produkId] = [
                            'produk_id' => $produkId,
                            'qty'       => $qty,
                            'harga'     => (float) $detail['qty'] > 0
                                ? round((float) $detail['subtotal'] / (float) $detail['qty'], 4)
                                : (float) $detail['harga'],
                            'nama'      => $detail['produk_nama'],
                        ];
                    }
                }

                if (!$received) {
                    throw new RuntimeException('Isi minimal satu qty penerimaan yang lebih besar dari 0.');
                }

                $grTotal = 0.0;
                foreach ($received as $row) {
                    $grTotal += $row['qty'] * $row['harga'];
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
                    $catatan !== '' ? $catatan : 'Penerimaan barang ' . $po['no_po'],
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

                foreach ($received as $row) {
                    $lockProduk->execute([$row['produk_id']]);
                    $stokLama = (float) $lockProduk->fetchColumn();
                    $stokBaru = $stokLama + $row['qty'];

                    $updateStok->execute([$stokBaru, $row['harga'], $row['produk_id']]);

                    fifo_add_layer(
                        $pdo,
                        $row['produk_id'],
                        $row['qty'],
                        $row['harga'],
                        'pembelian',
                        $id,
                        $po['no_po']
                    );

                    $insertMutasi->execute([
                        $row['produk_id'],
                        $id,
                        $po['no_po'],
                        'Penerimaan barang PO ' . $po['no_po'],
                        $row['qty'],
                        $stokBaru,
                    ]);

                    $insertGrDetail->execute([
                        $grId,
                        $row['produk_id'],
                        $row['qty'],
                        $row['harga'],
                        round($row['qty'] * $row['harga'], 2),
                    ]);
                }

                $updateDetail = $pdo->prepare(
                    'UPDATE pembelian_detail d
                     SET d.qty_diterima = LEAST(d.qty, d.qty_diterima + ?)
                     WHERE d.pembelian_id = ? AND d.produk_id = ?'
                );
                foreach ($received as $row) {
                    $updateDetail->execute([$row['qty'], $id, $row['produk_id']]);
                }

                $stmt = $pdo->prepare('SELECT COUNT(*) FROM pembelian_detail WHERE pembelian_id = ? AND qty_diterima < qty');
                $stmt->execute([$id]);
                $status = (int) $stmt->fetchColumn() > 0 ? 'Partially Received' : 'Completed';

                $pdo->prepare('UPDATE pembelian SET status = ?, received_at = NOW() WHERE id = ?')
                    ->execute([$status, $id]);

                audit_log('receive', 'purchasing', 'pembelian', $id, ['status' => $po['status']], [
                    'status' => $status,
                    'no_gr' => $noGr,
                    'items' => array_values($received),
                    'total' => $grTotal,
                ]);

                $pdo->commit();
                set_flash(
                    'success',
                    'Penerimaan ' . $noGr . ' untuk ' . $po['no_po'] . ' berhasil. Status PO: ' . $status . '.'
                );
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'close') {
            if (!$canClose) {
                throw new RuntimeException('Anda tidak berhak menutup Purchase Order.');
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
                if (!in_array($po['status'], ['Draft', 'Partially Received'], true)) {
                    throw new RuntimeException('Hanya PO Draft / Partially Received yang dapat ditutup.');
                }

                $pdo->prepare("UPDATE pembelian SET status = 'Closed', closed_at = NOW() WHERE id = ?")
                    ->execute([$id]);
                audit_log('close', 'purchasing', 'pembelian', $id, ['status' => $po['status']], ['status' => 'Closed']);
                $pdo->commit();
                set_flash('success', 'PO ' . $po['no_po'] . ' ditutup. Sisa barang tidak akan diterima lagi.');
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
                audit_log('delete', 'purchasing', 'pembelian', $id, $po, null);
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

    $suppliers = $pdo->query("SELECT id, kode, nama, termin_hari FROM mitra WHERE tipe = 'supplier' AND deleted_at IS NULL ORDER BY nama")->fetchAll();
    $products  = $pdo->query("SELECT id, kode, nama, satuan, harga_beli, stok FROM produk WHERE deleted_at IS NULL AND aktif = 1 ORDER BY nama")->fetchAll();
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
                    <div class="col-md-4">
                        <label class="form-label" for="noFakturPajak">No. Faktur Pajak</label>
                        <input type="text" class="form-control" id="noFakturPajak" name="no_faktur_pajak"
                               placeholder="Opsional" maxlength="40">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="tanggalFaktur">Tanggal Faktur</label>
                        <input type="date" class="form-control" id="tanggalFaktur" name="tanggal_faktur">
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
                                <th style="width:100px">Diskon %</th>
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
                    <div class="form-check form-check-inline mb-2">
                        <input class="form-check-input" type="checkbox" name="ppn_aktif" id="ppnAktif" value="1" <?= ppn_aktif() ? 'checked' : '' ?>>
                        <label class="form-check-label" for="ppnAktif">PPN <?= e((string) (float) ppn_tarif()) ?>%</label>
                    </div>
                    <div class="text-muted" style="font-size:12px">DPP <span id="ppnDpp">Rp 0</span></div>
                    <div class="text-muted" style="font-size:12px">PPN <span id="ppnNominal">Rp 0</span></div>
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
    $page_scripts = 'window.PRODUCTS = ' . $productsJson . ";\n"
        . 'window.PPN_RATE = ' . json_encode(ppn_tarif()) . ";\n"
        . 'window.PPN_FACTOR = ' . json_encode(ppn_dpp_faktor()) . ";\n" . <<<'JS'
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
            var diskon = parseFloat(tr.querySelector('.diskon-input').value) || 0;
            var subtotal = qty * harga * (1 - Math.min(Math.max(diskon, 0), 100) / 100);
            tr.querySelector('.subtotal-cell').textContent = window.formatRupiah(subtotal);
            if (select && select.value) {
                total += subtotal;
                count++;
            }
        });
        var ppn = 0;
        var ppnCheckbox = document.getElementById('ppnAktif');
        if (ppnCheckbox && ppnCheckbox.checked) {
            ppn = Math.round(total * (window.PPN_RATE || 0) / 100 * (window.PPN_FACTOR || 1) * 100) / 100;
        }
        document.getElementById('ppnDpp').textContent = window.formatRupiah(total);
        document.getElementById('ppnNominal').textContent = window.formatRupiah(ppn);
        document.getElementById('grandTotal').textContent = window.formatRupiah(total + ppn);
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
            '<td><input type="number" name="items[' + idx + '][diskon]" class="form-control form-control-sm diskon-input" min="0" max="100" step="0.01" value="0"></td>' +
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
        if (event.target.classList.contains('qty-input') || event.target.classList.contains('harga-input') || event.target.classList.contains('diskon-input')) {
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
            tr.querySelector('.diskon-input').value = 0;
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

    var ppnCheckbox = document.getElementById('ppnAktif');
    if (ppnCheckbox) ppnCheckbox.addEventListener('change', recalc);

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
                            <td class="text-end money fw-semibold" data-order="<?= (float) $po['total'] ?>">
                                <?= rupiah($po['total']) ?>
                                <div class="mt-1"><?= payment_badge($po['status_bayar'] ?? 'Belum Bayar') ?></div>
                            </td>
                            <td>
                                <?= status_badge($po['status']) ?>
                                <?php if ($po['received_at']): ?>
                                    <div class="cell-sub"><?= e(datetime_id($po['received_at'])) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a href="cetak_dokumen.php?tipe=po&amp;id=<?= (int) $po['id'] ?>" target="_blank"
                                       class="btn btn-light border" title="Cetak PO">
                                        <i class="bi bi-printer"></i>
                                    </a>

                                    <button type="button" class="btn btn-light border" title="Detail"
                                            data-bs-toggle="modal" data-bs-target="#modalDetailPO"
                                            data-detail="<?= (int) $po['id'] ?>">
                                        <i class="bi bi-eye"></i>
                                    </button>

                                    <?php if (in_array($po['status'], ['Draft', 'Partially Received'], true) && $canReceive): ?>
                                        <button type="button" class="btn btn-success"
                                                data-bs-toggle="modal" data-bs-target="#modalTerimaPO"
                                                data-id="<?= (int) $po['id'] ?>">
                                            <i class="bi bi-box-arrow-in-down me-1"></i> Terima Barang
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($po['status'] === 'Partially Received' && $canClose): ?>
                                        <form method="post" class="d-inline"
                                              onsubmit="return confirm('Tutup PO ini? Sisa barang tidak dapat diterima lagi.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="close">
                                            <input type="hidden" name="id" value="<?= (int) $po['id'] ?>">
                                            <button type="submit" class="btn btn-light border" title="Tutup PO">
                                                <i class="bi bi-lock"></i>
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

<div class="modal fade" id="modalTerimaPO" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="post" id="formTerimaPO">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="receive">
            <input type="hidden" name="id" id="terimaPoId" value="">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="terimaPoTitle">Terima Barang</h5>
                    <small class="text-muted" id="terimaPoSubtitle">&nbsp;</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="terimaPoBody">
                <div class="text-center text-muted py-4">Memuat data…</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success">
                    <i class="bi bi-box-arrow-in-down me-1"></i> Simpan Penerimaan
                </button>
            </div>
        </form>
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
        var color = status === 'Completed' ? 'success'
            : (status === 'Cancelled' ? 'danger'
            : (status === 'Partially Received' ? 'warning' : 'secondary'));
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

                var footer = '<tr><td colspan="4" class="text-end fw-semibold">Subtotal (DPP)</td><td class="text-end">' +
                    window.formatRupiah(Number(po.dpp) > 0 ? po.dpp : po.total) + '</td></tr>';
                if (Number(po.ppn_nominal) > 0) {
                    footer += '<tr><td colspan="4" class="text-end fw-semibold">PPN ' + po.ppn_tarif + '%</td><td class="text-end">' +
                        window.formatRupiah(po.ppn_nominal) + '</td></tr>';
                }
                footer += '<tr><td colspan="4" class="text-end fw-semibold">Total</td><td class="text-end fw-bold">' +
                    window.formatRupiah(po.total) + '</td></tr>';

                body.innerHTML =
                    '<div class="row g-3 mb-3">' +
                        '<div class="col-md-6"><div class="text-muted" style="font-size:11px">SUPPLIER</div><div class="fw-semibold">' + escapeHtml(po.supplier_nama) + '</div><div class="cell-sub">' + escapeHtml(po.alamat || '-') + '</div></div>' +
                        '<div class="col-md-3"><div class="text-muted" style="font-size:11px">TANGGAL</div><div class="fw-semibold">' + escapeHtml(po.tanggal) + '</div></div>' +
                        '<div class="col-md-3"><div class="text-muted" style="font-size:11px">STATUS</div>' + statusBadge(po.status) + '</div>' +
                    '</div>' +
                    (po.no_faktur_pajak ? '<div class="alert alert-light border py-2" style="font-size:12.5px"><strong>Faktur Pajak:</strong> ' + escapeHtml(po.no_faktur_pajak) + (po.tanggal_faktur ? ' &middot; ' + escapeHtml(po.tanggal_faktur) : '') + '</div>' : '') +
                    (po.catatan ? '<div class="alert alert-light border py-2" style="font-size:12.5px"><strong>Catatan:</strong> ' + escapeHtml(po.catatan) + '</div>' : '') +
                    '<div class="table-responsive"><table class="table align-middle">' +
                        '<thead><tr><th>#</th><th>Produk</th><th class="text-end">Qty</th><th class="text-end">Harga</th><th class="text-end">Subtotal</th></tr></thead>' +
                        '<tbody>' + rows + '</tbody>' +
                        '<tfoot>' + footer + '</tfoot>' +
                    '</table></div>' +
                    '<div class="text-muted mt-2" style="font-size:11.5px">Dibuat oleh: ' + escapeHtml(po.creator_nama || '-') +
                    (po.received_at ? ' · Diterima: ' + escapeHtml(po.received_at) : '') + '</div>';
            })
            .catch(function () {
                body.innerHTML = '<div class="alert alert-danger mb-0">Gagal memuat detail PO.</div>';
            });
    });
})();

(function () {
    var modal = document.getElementById('modalTerimaPO');
    if (!modal) return;

    var body = document.getElementById('terimaPoBody');
    var title = document.getElementById('terimaPoTitle');
    var subtitle = document.getElementById('terimaPoSubtitle');
    var idInput = document.getElementById('terimaPoId');

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    modal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        var id = trigger ? trigger.getAttribute('data-id') : null;
        if (!id) return;

        idInput.value = id;
        body.innerHTML = '<div class="text-center text-muted py-4">Memuat data…</div>';

        fetch('pembelian.php?ajax=detail&id=' + encodeURIComponent(id))
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.error) {
                    body.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(data.error) + '</div>';
                    return;
                }

                var po = data.header;
                title.textContent = 'Terima Barang · ' + po.no_po;
                subtitle.textContent = 'Supplier: ' + po.supplier_nama;

                var rows = '';
                data.details.forEach(function (d) {
                    var sisa = Number(d.sisa || 0);
                    rows += '<tr>' +
                        '<td><div class="fw-semibold">' + escapeHtml(d.nama) + '</div><div class="cell-sub mono">' + escapeHtml(d.kode) + '</div></td>' +
                        '<td class="text-end">' + window.formatQty(d.qty) + ' ' + escapeHtml(d.satuan) + '</td>' +
                        '<td class="text-end">' + window.formatQty(d.qty_diterima) + '</td>' +
                        '<td class="text-end fw-semibold">' + window.formatQty(sisa) + '</td>' +
                        '<td style="min-width:140px"><input type="number" class="form-control form-control-sm text-end" ' +
                            'name="qty[' + d.produk_id + ']" min="0" max="' + sisa + '" step="0.01" value="' + sisa + '" ' +
                            (sisa <= 0 ? 'disabled' : '') + '></td>' +
                        '</tr>';
                });

                body.innerHTML =
                    '<div class="alert alert-info py-2 px-3" style="font-size:12.5px">' +
                        '<i class="bi bi-info-circle me-1"></i> Isi qty yang benar-benar diterima. Qty boleh sebagian; sisa PO tetap terbuka.' +
                    '</div>' +
                    '<div class="table-responsive"><table class="table align-middle">' +
                        '<thead><tr><th>Produk</th><th class="text-end">Qty PO</th><th class="text-end">Sudah Diterima</th><th class="text-end">Sisa</th><th class="text-end">Qty Diterima</th></tr></thead>' +
                        '<tbody>' + rows + '</tbody>' +
                    '</table></div>' +
                    '<div class="mt-3"><label class="form-label" for="terimaCatatan">Catatan Penerimaan</label>' +
                    '<input type="text" class="form-control" id="terimaCatatan" name="catatan" maxlength="255" placeholder="Opsional"></div>';
            })
            .catch(function () {
                body.innerHTML = '<div class="alert alert-danger mb-0">Gagal memuat data PO.</div>';
            });
    });
})();
JS;

require __DIR__ . '/includes/footer.php';
?>
