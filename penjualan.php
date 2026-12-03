<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('sales.read');

$canCreate  = can('sales.create');
$canDeliver = can('sales.deliver');

/* ---------------------------------------------------------------------
|  Endpoint AJAX: detail SO (JSON)
| -------------------------------------------------------------------- */
if (query('ajax') === 'detail') {
    header('Content-Type: application/json; charset=utf-8');

    $id = (int) query('id', 0);
    $stmt = $pdo->prepare(
        'SELECT p.*, m.nama AS customer_nama, m.kode AS customer_kode, m.alamat, m.telepon,
                u.nama AS creator_nama
         FROM penjualan p
         JOIN mitra m ON m.id = p.customer_id
         LEFT JOIN users u ON u.id = p.created_by
         WHERE p.id = ?'
    );
    $stmt->execute([$id]);
    $so = $stmt->fetch();

    if (!$so) {
        http_response_code(404);
        echo json_encode(['error' => 'SO tidak ditemukan.']);
        exit;
    }

    $stmt = $pdo->prepare(
        'SELECT d.*, pr.kode, pr.nama, pr.satuan
         FROM penjualan_detail d
         JOIN produk pr ON pr.id = d.produk_id
         WHERE d.penjualan_id = ?
         ORDER BY d.id'
    );
    $stmt->execute([$id]);

    echo json_encode(['header' => $so, 'details' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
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
                throw new RuntimeException('Anda tidak berhak membuat Sales Order.');
            }

            $customerId = (int) post('customer_id', 0);
            $tanggal    = (string) post('tanggal', date('Y-m-d'));
            $catatan    = trim((string) post('catatan', ''));
            $items      = post('items', []);
            $ppnAktif   = post('ppn_aktif') === '1';
            $noFaktur   = trim((string) post('no_faktur_pajak', ''));
            $tanggalFaktur = trim((string) post('tanggal_faktur', ''));

            $parsedTanggal = DateTime::createFromFormat('Y-m-d', $tanggal);
            if (!$parsedTanggal || $parsedTanggal->format('Y-m-d') !== $tanggal) {
                throw new RuntimeException('Tanggal SO tidak valid.');
            }
            if ($tanggalFaktur !== '') {
                $parsedFaktur = DateTime::createFromFormat('Y-m-d', $tanggalFaktur);
                if (!$parsedFaktur || $parsedFaktur->format('Y-m-d') !== $tanggalFaktur) {
                    throw new RuntimeException('Tanggal faktur pajak tidak valid.');
                }
            }

            $stmt = $pdo->prepare('SELECT id, nama, tipe, termin_hari, limit_kredit FROM mitra WHERE id = ? AND deleted_at IS NULL');
            $stmt->execute([$customerId]);
            $customer = $stmt->fetch();
            if (!$customer || $customer['tipe'] !== 'customer') {
                throw new RuntimeException('Customer yang dipilih tidak valid.');
            }
            $jatuhTempo = date('Y-m-d', strtotime($tanggal . ' +' . max(0, (int) $customer['termin_hari']) . ' days'));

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
                throw new RuntimeException('Tambahkan minimal satu item produk pada SO.');
            }

            $lockOrder = array_keys($clean);
            sort($lockOrder);
            $pdo->beginTransaction();

            try {
                $lockProduk = $pdo->prepare('SELECT kode, nama, stok, harga_beli FROM produk WHERE id = ? FOR UPDATE');

                $locked = [];
                foreach ($lockOrder as $produkId) {
                    $lockProduk->execute([$produkId]);
                    $produk = $lockProduk->fetch();

                    if (!$produk) {
                        throw new RuntimeException('Salah satu produk tidak ditemukan.');
                    }
                    $locked[$produkId] = $produk;
                }

                foreach ($clean as $produkId => $row) {
                    $produk = $locked[$produkId];
                    if ($row['qty'] > (float) $produk['stok']) {
                        throw new RuntimeException(sprintf(
                            'Stok %s tidak mencukupi. Tersedia %s, diminta %s.',
                            $produk['nama'],
                            format_qty($produk['stok']),
                            format_qty($row['qty'])
                        ));
                    }

                    $clean[$produkId]['hpp'] = (float) $produk['harga_beli'];
                }

                $noSo = generate_document_no($pdo, 'penjualan', 'no_so', 'SO');

                $pdo->prepare(
                    "INSERT INTO penjualan
                        (no_so, tanggal, jatuh_tempo, customer_id, status, total,
                         no_faktur_pajak, tanggal_faktur, catatan, created_by)
                     VALUES (?, ?, ?, ?, 'Draft', 0, ?, ?, ?, ?)"
                )->execute([
                    $noSo, $tanggal, $jatuhTempo, $customerId,
                    $noFaktur !== '' ? $noFaktur : null,
                    $tanggalFaktur !== '' ? $tanggalFaktur : null,
                    $catatan !== '' ? $catatan : null, (int) auth_user()['id'],
                ]);

                $soId = (int) $pdo->lastInsertId();

                $insertDetail = $pdo->prepare(
                    'INSERT INTO penjualan_detail
                        (penjualan_id, produk_id, qty, harga, diskon_persen, diskon_nominal, hpp, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );

                $dpp = 0.0;
                foreach ($clean as $row) {
                    $subtotal = round((float) $row['subtotal'], 2);
                    $dpp += $subtotal;
                    $insertDetail->execute([
                        $soId,
                        $row['produk_id'],
                        $row['qty'],
                        $row['harga'],
                        $row['diskon_persen'],
                        $row['diskon_nominal'],
                        $row['hpp'],
                        $subtotal,
                    ]);
                }
                $dpp = round($dpp, 2);

                $ppn = $ppnAktif
                    ? hitung_ppn($dpp)
                    : ['tarif' => 0.0, 'nominal' => 0.0];
                $total = round($dpp + (float) $ppn['nominal'], 2);

                $pdo->prepare(
                    'UPDATE penjualan
                     SET total = ?, dpp = ?, ppn_tarif = ?, ppn_nominal = ?
                     WHERE id = ?'
                )->execute([$total, $dpp, (float) $ppn['tarif'], (float) $ppn['nominal'], $soId]);

                $limitKredit = (float) $customer['limit_kredit'];
                if ($limitKredit > 0) {
                    $stmt = $pdo->prepare(
                        "SELECT COALESCE(SUM(total - total_dibayar), 0)
                         FROM penjualan
                         WHERE customer_id = ? AND status = 'Delivered' AND status_bayar <> 'Lunas'"
                    );
                    $stmt->execute([$customerId]);
                    $outstanding = (float) $stmt->fetchColumn();
                    if ($outstanding + $total > $limitKredit + 0.0001) {
                        throw new RuntimeException(sprintf(
                            'Limit kredit customer terlampaui. Outstanding %s + SO %s melebihi limit %s.',
                            rupiah($outstanding),
                            rupiah($total),
                            rupiah($limitKredit)
                        ));
                    }
                }

                audit_log('create', 'sales', 'penjualan', $soId, null, [
                    'no_so' => $noSo, 'tanggal' => $tanggal, 'jatuh_tempo' => $jatuhTempo,
                    'customer_id' => $customerId, 'dpp' => $dpp, 'ppn' => (float) $ppn['nominal'], 'total' => $total,
                ]);

                $pdo->commit();
                set_flash('success', 'Sales Order ' . $noSo . ' berhasil dibuat dengan status Draft.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'deliver') {
            if (!$canDeliver) {
                throw new RuntimeException('Anda tidak berhak memproses pengiriman SO.');
            }

            $id = (int) post('id', 0);

            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare('SELECT * FROM penjualan WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $so = $stmt->fetch();

                if (!$so) {
                    throw new RuntimeException('Sales Order tidak ditemukan.');
                }
                if ($so['status'] !== 'Draft') {
                    throw new RuntimeException('SO ' . $so['no_so'] . ' sudah diproses (status: ' . $so['status'] . ').');
                }

                $stmt = $pdo->prepare(
                    'SELECT d.*, pr.nama AS produk_nama
                     FROM penjualan_detail d
                     JOIN produk pr ON pr.id = d.produk_id
                     WHERE d.penjualan_id = ?
                     ORDER BY d.id'
                );
                $stmt->execute([$id]);
                $details = $stmt->fetchAll();

                if (!$details) {
                    throw new RuntimeException('SO tidak memiliki item untuk dikirim.');
                }

                $aggregate = [];
                foreach ($details as $detail) {
                    $produkId = (int) $detail['produk_id'];
                    $aggregate[$produkId] = ($aggregate[$produkId] ?? 0) + (float) $detail['qty'];
                }
                ksort($aggregate);

                $lockProduk = $pdo->prepare('SELECT nama, stok, harga_beli FROM produk WHERE id = ? FOR UPDATE');
                $stokBaru = [];

                foreach ($aggregate as $produkId => $qty) {
                    $lockProduk->execute([$produkId]);
                    $produk = $lockProduk->fetch();

                    if (!$produk) {
                        throw new RuntimeException('Produk pada SO tidak ditemukan.');
                    }
                    if ($qty > (float) $produk['stok']) {
                        throw new RuntimeException(sprintf(
                            'Stok %s tidak mencukupi saat proses kirim. Tersedia %s, dibutuhkan %s. Transaksi dibatalkan.',
                            $produk['nama'],
                            format_qty($produk['stok']),
                            format_qty($qty)
                        ));
                    }

                    $stokBaru[$produkId] = [
                        'stok' => (float) $produk['stok'] - $qty,
                    ];
                }

                $updateStok   = $pdo->prepare('UPDATE produk SET stok = ? WHERE id = ?');
                $insertMutasi = $pdo->prepare(
                    "INSERT INTO mutasi_stok
                        (tanggal, produk_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir)
                     VALUES (NOW(), ?, 'penjualan', ?, ?, ?, 0, ?, ?)"
                );
                $updateHpp = $pdo->prepare('UPDATE penjualan_detail SET hpp = ? WHERE penjualan_id = ? AND produk_id = ?');

                foreach ($aggregate as $produkId => $qty) {
                    $fifo = fifo_consume($pdo, $produkId, $qty);

                    $updateStok->execute([$stokBaru[$produkId]['stok'], $produkId]);
                    $insertMutasi->execute([
                        $produkId,
                        $id,
                        $so['no_so'],
                        'Pengiriman barang SO ' . $so['no_so'],
                        $qty,
                        $stokBaru[$produkId]['stok'],
                    ]);
                    $updateHpp->execute([$fifo['unit'], $id, $produkId]);
                }

                $invoiceNo = generate_document_no($pdo, 'penjualan', 'invoice_no', 'INV');

                $pdo->prepare(
                    "UPDATE penjualan
                     SET status = 'Delivered', delivered_at = NOW(), invoice_no = ?
                     WHERE id = ?"
                )->execute([$invoiceNo, $id]);

                audit_log('deliver', 'sales', 'penjualan', $id, ['status' => $so['status']], [
                    'status' => 'Delivered',
                    'invoice_no' => $invoiceNo,
                    'total' => $so['total'],
                ]);

                $pdo->commit();

                redirect('cetak_invoice.php?id=' . $id . '&baru=1');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'delete') {
            if (!$canCreate) {
                throw new RuntimeException('Anda tidak berhak menghapus Sales Order.');
            }

            $id = (int) post('id', 0);

            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare('SELECT no_so, status FROM penjualan WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $so = $stmt->fetch();

                if (!$so) {
                    throw new RuntimeException('Sales Order tidak ditemukan.');
                }
                if ($so['status'] !== 'Draft') {
                    throw new RuntimeException('Hanya SO berstatus Draft yang dapat dihapus.');
                }

                $pdo->prepare('DELETE FROM penjualan WHERE id = ?')->execute([$id]);
                audit_log('delete', 'sales', 'penjualan', $id, $so, null);
                $pdo->commit();

                set_flash('success', 'SO ' . $so['no_so'] . ' berhasil dihapus.');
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

    redirect('penjualan.php');
}

$page_title = 'Penjualan (SO)';
$active     = 'penjualan';

/* ---------------------------------------------------------------------
|  Halaman form pembuatan SO
| -------------------------------------------------------------------- */
if (query('mode') === 'create') {
    if (!$canCreate) {
        set_flash('danger', 'Anda tidak berhak membuat Sales Order.');
        redirect('penjualan.php');
    }

    $customers = $pdo->query("SELECT id, kode, nama, termin_hari, limit_kredit FROM mitra WHERE tipe = 'customer' AND deleted_at IS NULL ORDER BY nama")->fetchAll();
    $products  = $pdo->query("SELECT id, kode, nama, satuan, harga_jual, stok FROM produk WHERE deleted_at IS NULL AND aktif = 1 ORDER BY nama")->fetchAll();
    $productsJson = json_encode(
        $products,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );

    require __DIR__ . '/includes/header.php';
    ?>

    <div class="page-heading">
        <div>
            <div class="breadcrumb-mini">
                <a href="penjualan.php" class="text-muted-2">Penjualan</a>
                <i class="bi bi-chevron-right"></i> Buat SO
            </div>
            <h1>Buat Sales Order</h1>
            <p>SO tersimpan sebagai Draft. Stok berkurang dan invoice terbit saat tombol <strong>Proses &amp; Kirim</strong> dijalankan.</p>
        </div>
        <a href="penjualan.php" class="btn btn-light border">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    <form method="post" id="formSO">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">

        <div class="card mb-3">
            <div class="card-header">
                <h6><i class="bi bi-info-circle me-1 text-primary"></i> Informasi SO</h6>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label required" for="customerId">Customer</label>
                        <select class="form-select" id="customerId" name="customer_id" required>
                            <option value="">Pilih customer…</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= (int) $c['id'] ?>"><?= e($c['kode']) ?> — <?= e($c['nama']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$customers): ?>
                            <div class="form-text text-danger">Belum ada customer. Tambahkan dulu di menu Supplier &amp; Customer.</div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label required" for="tanggalSO">Tanggal SO</label>
                        <input type="date" class="form-control" id="tanggalSO" name="tanggal"
                               value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="catatanSO">Catatan</label>
                        <input type="text" class="form-control" id="catatanSO" name="catatan"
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
                                <th style="width:150px">Qty</th>
                                <th style="width:180px">Harga Jual</th>
                                <th style="width:100px">Diskon %</th>
                                <th style="width:160px" class="text-end">Subtotal</th>
                                <th style="width:60px"></th>
                            </tr>
                        </thead>
                        <tbody id="itemRows"></tbody>
                    </table>
                </div>
            </div>
            <div class="card-body border-top">
                <div id="stockAlert" class="alert alert-danger d-none mb-3" style="font-size:12.5px"></div>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div class="text-muted" style="font-size:12.5px">
                        <i class="bi bi-shield-check me-1"></i>Qty tidak boleh melebihi stok tersedia. Validasi dilakukan di browser dan di server.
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
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="penjualan.php" class="btn btn-light border">Batal</a>
            <button type="submit" class="btn btn-primary px-4" id="btnSimpanSO">
                <i class="bi bi-save me-1"></i> Simpan SO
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
    var submitBtn = document.getElementById('btnSimpanSO');
    var stockAlert = document.getElementById('stockAlert');

    function findProduct(id) {
        for (var i = 0; i < PRODUCTS.length; i++) {
            if (String(PRODUCTS[i].id) === String(id)) return PRODUCTS[i];
        }
        return null;
    }

    function rowQtyMap() {
        var totals = {};
        rows.querySelectorAll('tr').forEach(function (tr) {
            var select = tr.querySelector('.produk-select');
            var qty = parseFloat(tr.querySelector('.qty-input').value) || 0;
            if (!select || !select.value) return;
            totals[select.value] = (totals[select.value] || 0) + qty;
        });
        return totals;
    }

    function recalc() {
        var total = 0;
        var count = 0;
        var totals = rowQtyMap();
        var errors = [];

        rows.querySelectorAll('tr').forEach(function (tr) {
            var select = tr.querySelector('.produk-select');
            var qtyInput = tr.querySelector('.qty-input');
            var hargaInput = tr.querySelector('.harga-input');
            var diskonInput = tr.querySelector('.diskon-input');
            var qty = parseFloat(qtyInput.value) || 0;
            var harga = parseFloat(hargaInput.value) || 0;
            var diskon = parseFloat(diskonInput.value) || 0;
            var subtotal = qty * harga * (1 - Math.min(Math.max(diskon, 0), 100) / 100);

            tr.querySelector('.subtotal-cell').textContent = window.formatRupiah(subtotal);

            var errorBox = tr.querySelector('.stock-error');
            var product = select && select.value ? findProduct(select.value) : null;

            qtyInput.classList.remove('is-invalid');
            if (errorBox) errorBox.textContent = '';

            if (product) {
                var totalForProduct = totals[String(product.id)] || 0;
                if (totalForProduct > parseFloat(product.stok)) {
                    qtyInput.classList.add('is-invalid');
                    if (errorBox) {
                        errorBox.textContent = 'Total qty ' + window.formatQty(totalForProduct) +
                            ' melebihi stok ' + window.formatQty(product.stok) + ' ' + product.satuan + '.';
                    }
                    errors.push(product.nama);
                }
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

        if (errors.length) {
            var unique = errors.filter(function (value, index, self) { return self.indexOf(value) === index; });
            stockAlert.classList.remove('d-none');
            stockAlert.innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i><strong>Stok tidak mencukupi:</strong> ' +
                unique.join(', ') + '. Kurangi qty atau pilih produk lain.';
            submitBtn.disabled = true;
        } else {
            stockAlert.classList.add('d-none');
            stockAlert.innerHTML = '';
            submitBtn.disabled = false;
        }
    }

    function addRow() {
        var idx = rowIndex++;
        var options = '<option value="">Pilih produk…</option>';
        PRODUCTS.forEach(function (p) {
            options += '<option value="' + p.id + '" data-harga="' + p.harga_jual +
                '" data-stok="' + p.stok + '" data-satuan="' + p.satuan + '">' +
                p.kode + ' — ' + p.nama + '</option>';
        });

        var tr = document.createElement('tr');
        tr.innerHTML =
            '<td>' +
                '<select name="items[' + idx + '][produk_id]" class="form-select form-select-sm produk-select" required>' + options + '</select>' +
                '<div class="small text-muted mt-1 row-info">Stok tersedia: -</div>' +
            '</td>' +
            '<td>' +
                '<input type="number" name="items[' + idx + '][qty]" class="form-control form-control-sm qty-input" min="0.01" step="0.01" value="1" required>' +
                '<div class="invalid-feedback stock-error"></div>' +
            '</td>' +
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
            hargaInput.value = parseFloat(product.harga_jual) || 0;
            info.textContent = 'Stok tersedia: ' + window.formatQty(product.stok) + ' ' + product.satuan;
        } else {
            hargaInput.value = 0;
            info.textContent = 'Stok tersedia: -';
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
            tr.querySelector('.row-info').textContent = 'Stok tersedia: -';
            recalc();
        } else {
            tr.remove();
            recalc();
        }
    });

    document.getElementById('btnTambahItem').addEventListener('click', addRow);

    document.getElementById('formSO').addEventListener('submit', function (event) {
        var selected = Array.prototype.filter.call(rows.querySelectorAll('.produk-select'), function (select) {
            return select.value !== '';
        });
        if (selected.length === 0) {
            event.preventDefault();
            window.alert('Tambahkan minimal satu item produk terlebih dahulu.');
            return;
        }
        if (submitBtn.disabled) {
            event.preventDefault();
            window.alert('Perbaiki qty yang melebihi stok terlebih dahulu.');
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
|  Halaman daftar SO
| -------------------------------------------------------------------- */
$daftarSO = $pdo->query(
    'SELECT p.*, m.nama AS customer_nama, m.kode AS customer_kode, u.nama AS creator_nama,
            (SELECT COUNT(*) FROM penjualan_detail d WHERE d.penjualan_id = p.id) AS item_count,
            (SELECT COALESCE(SUM(d.qty), 0) FROM penjualan_detail d WHERE d.penjualan_id = p.id) AS total_qty
     FROM penjualan p
     JOIN mitra m ON m.id = p.customer_id
     LEFT JOIN users u ON u.id = p.created_by
     ORDER BY p.tanggal DESC, p.id DESC'
)->fetchAll();

$totalSO      = count($daftarSO);
$totalDraft   = 0;
$totalKirim   = 0;
$totalOmzet   = 0.0;
foreach ($daftarSO as $so) {
    if ($so['status'] === 'Draft') {
        $totalDraft++;
    } elseif ($so['status'] === 'Delivered') {
        $totalKirim++;
        $totalOmzet += (float) $so['total'];
    }
}

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Transaksi <i class="bi bi-chevron-right"></i> Penjualan</div>
        <h1>Sales Order</h1>
        <p>Buat pesanan customer, proses pengiriman, lalu cetak invoice siap kirim.</p>
    </div>
    <?php if ($canCreate): ?>
        <a href="penjualan.php?mode=create" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i> Buat SO
        </a>
    <?php endif; ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="stat-label">Total SO</div>
                <div class="stat-value"><?= number_format($totalSO, 0, ',', '.') ?></div>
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
                <div class="stat-hint">Belum dikirim</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-truck"></i></div>
            <div>
                <div class="stat-label">Delivered</div>
                <div class="stat-value"><?= number_format($totalKirim, 0, ',', '.') ?></div>
                <div class="stat-hint">Sudah dikirim</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon violet"><i class="bi bi-graph-up"></i></div>
            <div>
                <div class="stat-label">Nilai Penjualan</div>
                <div class="stat-value"><?= rupiah($totalOmzet) ?></div>
                <div class="stat-hint">SO terkirim</div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-table me-1 text-primary"></i> Daftar Sales Order</h6>
        <span class="sub"><?= number_format($totalSO, 0, ',', '.') ?> dokumen</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>No. SO / Tanggal</th>
                        <th>Customer</th>
                        <th>Item</th>
                        <th class="text-end">Total</th>
                        <th>Status</th>
                        <th class="text-end no-sort">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftarSO as $so): ?>
                        <tr>
                            <td>
                                <div class="cell-title mono"><?= e($so['no_so']) ?></div>
                                <div class="cell-sub"><?= e(tanggal_id($so['tanggal'])) ?></div>
                            </td>
                            <td>
                                <div class="cell-title"><?= e($so['customer_nama']) ?></div>
                                <div class="cell-sub mono"><?= e($so['customer_kode']) ?></div>
                            </td>
                            <td>
                                <span class="badge rounded-pill bg-light text-dark border"><?= (int) $so['item_count'] ?> produk</span>
                                <div class="cell-sub"><?= format_qty($so['total_qty']) ?> unit</div>
                            </td>
                            <td class="text-end money fw-semibold" data-order="<?= (float) $so['total'] ?>">
                                <?= rupiah($so['total']) ?>
                                <div class="mt-1"><?= payment_badge($so['status_bayar'] ?? 'Belum Bayar') ?></div>
                            </td>
                            <td>
                                <?= status_badge($so['status']) ?>
                                <?php if ($so['invoice_no']): ?>
                                    <div class="cell-sub mono"><?= e($so['invoice_no']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($so['jatuh_tempo'])): ?>
                                    <div class="cell-sub">Jatuh tempo: <?= e(tanggal_id($so['jatuh_tempo'])) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a href="cetak_dokumen.php?tipe=so&amp;id=<?= (int) $so['id'] ?>" target="_blank"
                                       class="btn btn-light border" title="Cetak SO">
                                        <i class="bi bi-printer"></i>
                                    </a>

                                    <button type="button" class="btn btn-light border" title="Detail"
                                            data-bs-toggle="modal" data-bs-target="#modalDetailSO"
                                            data-detail="<?= (int) $so['id'] ?>">
                                        <i class="bi bi-eye"></i>
                                    </button>

                                    <?php if ($so['status'] === 'Draft' && $canDeliver): ?>
                                        <form method="post" class="d-inline"
                                              onsubmit="return confirm('Proses pengiriman SO ini? Stok akan berkurang dan invoice dibuat.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="deliver">
                                            <input type="hidden" name="id" value="<?= (int) $so['id'] ?>">
                                            <button type="submit" class="btn btn-success">
                                                <i class="bi bi-truck me-1"></i> Proses &amp; Kirim
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($so['status'] === 'Delivered'): ?>
                                        <a href="cetak_invoice.php?id=<?= (int) $so['id'] ?>" target="_blank"
                                           class="btn btn-light border" title="Cetak Invoice">
                                            <i class="bi bi-printer"></i>
                                        </a>
                                        <?php if (($so['status_bayar'] ?? 'Belum Bayar') !== 'Lunas' && can('finance.payment.customer')): ?>
                                            <a href="pembayaran.php?tipe=piutang&id=<?= (int) $so['id'] ?>"
                                               class="btn btn-light border text-success" title="Catat Pembayaran">
                                                <i class="bi bi-cash-coin"></i>
                                            </a>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <?php if ($so['status'] === 'Draft' && $canCreate): ?>
                                        <form method="post" class="d-inline"
                                              onsubmit="return confirm('Hapus SO draft ini?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $so['id'] ?>">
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

<div class="modal fade" id="modalDetailSO" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="detailSOTitle">Detail Sales Order</h5>
                    <small class="text-muted" id="detailSOSubtitle">&nbsp;</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="detailSOBody">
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
    var modal = document.getElementById('modalDetailSO');
    if (!modal) return;

    var body = document.getElementById('detailSOBody');
    var title = document.getElementById('detailSOTitle');
    var subtitle = document.getElementById('detailSOSubtitle');

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function statusBadge(status) {
        var color = status === 'Delivered' ? 'success' : (status === 'Cancelled' ? 'danger' : 'secondary');
        return '<span class="badge rounded-pill bg-' + color + '-subtle text-' + color + '-emphasis border border-' + color + '-subtle">' +
            escapeHtml(status) + '</span>';
    }

    modal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        var id = trigger ? trigger.getAttribute('data-detail') : null;
        if (!id) return;

        body.innerHTML = '<div class="text-center text-muted py-4">Memuat data…</div>';

        fetch('penjualan.php?ajax=detail&id=' + encodeURIComponent(id))
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.error) {
                    body.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(data.error) + '</div>';
                    return;
                }

                var so = data.header;
                title.textContent = so.no_so;
                subtitle.textContent = 'Customer: ' + so.customer_nama + ' · Tanggal: ' + so.tanggal;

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
                    window.formatRupiah(Number(so.dpp) > 0 ? so.dpp : so.total) + '</td></tr>';
                if (Number(so.ppn_nominal) > 0) {
                    footer += '<tr><td colspan="4" class="text-end fw-semibold">PPN ' + so.ppn_tarif + '%</td><td class="text-end">' +
                        window.formatRupiah(so.ppn_nominal) + '</td></tr>';
                }
                footer += '<tr><td colspan="4" class="text-end fw-semibold">Total</td><td class="text-end fw-bold">' +
                    window.formatRupiah(so.total) + '</td></tr>';

                body.innerHTML =
                    '<div class="row g-3 mb-3">' +
                        '<div class="col-md-6"><div class="text-muted" style="font-size:11px">CUSTOMER</div><div class="fw-semibold">' + escapeHtml(so.customer_nama) + '</div><div class="cell-sub">' + escapeHtml(so.alamat || '-') + '</div></div>' +
                        '<div class="col-md-3"><div class="text-muted" style="font-size:11px">TANGGAL</div><div class="fw-semibold">' + escapeHtml(so.tanggal) + '</div></div>' +
                        '<div class="col-md-3"><div class="text-muted" style="font-size:11px">STATUS</div>' + statusBadge(so.status) + '</div>' +
                    '</div>' +
                    (so.invoice_no ? '<div class="alert alert-light border py-2" style="font-size:12.5px"><strong>Invoice:</strong> <span class="mono">' + escapeHtml(so.invoice_no) + '</span></div>' : '') +
                    (so.no_faktur_pajak ? '<div class="alert alert-light border py-2" style="font-size:12.5px"><strong>Faktur Pajak:</strong> ' + escapeHtml(so.no_faktur_pajak) + (so.tanggal_faktur ? ' &middot; ' + escapeHtml(so.tanggal_faktur) : '') + '</div>' : '') +
                    (so.catatan ? '<div class="alert alert-light border py-2" style="font-size:12.5px"><strong>Catatan:</strong> ' + escapeHtml(so.catatan) + '</div>' : '') +
                    '<div class="table-responsive"><table class="table align-middle">' +
                        '<thead><tr><th>#</th><th>Produk</th><th class="text-end">Qty</th><th class="text-end">Harga</th><th class="text-end">Subtotal</th></tr></thead>' +
                        '<tbody>' + rows + '</tbody>' +
                        '<tfoot>' + footer + '</tfoot>' +
                    '</table></div>' +
                    '<div class="text-muted mt-2" style="font-size:11.5px">Dibuat oleh: ' + escapeHtml(so.creator_nama || '-') +
                    (so.delivered_at ? ' · Dikirim: ' + escapeHtml(so.delivered_at) : '') + '</div>';
            })
            .catch(function () {
                body.innerHTML = '<div class="alert alert-danger mb-0">Gagal memuat detail SO.</div>';
            });
    });
})();
JS;

require __DIR__ . '/includes/footer.php';
?>
