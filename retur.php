<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/accounting.php';
require_once __DIR__ . '/includes/inventory.php';
require_login();

$tipe = (string) query('tipe', 'penjualan');
if (!in_array($tipe, ['penjualan', 'pembelian'], true)) {
    $tipe = 'penjualan';
}
$permission = $tipe === 'penjualan' ? 'sales.return' : 'purchasing.return';
if (!can($permission)) {
    set_flash('danger', 'Anda tidak memiliki hak akses ke retur ini.');
    redirect('index.php');
}

if (query('ajax') === 'sumber') {
    header('Content-Type: application/json; charset=utf-8');
    $id = (int) query('id', 0);

    if ($tipe === 'penjualan') {
        $stmt = $pdo->prepare(
            "SELECT p.*, m.nama AS mitra_nama
             FROM penjualan p JOIN mitra m ON m.id = p.customer_id
             WHERE p.id = ? AND p.status = 'Delivered'"
        );
        $stmt->execute([$id]);
        $source = $stmt->fetch();
        if (!$source) {
            http_response_code(404);
            echo json_encode(['error' => 'Sales Order tidak ditemukan atau belum dikirim.']);
            exit;
        }
        $stmt = $pdo->prepare(
            "SELECT d.*, pr.kode, pr.nama, pr.satuan,
                    COALESCE((SELECT SUM(rd.qty)
                              FROM retur_penjualan_detail rd
                              JOIN retur_penjualan r ON r.id = rd.retur_id
                              WHERE r.penjualan_id = ? AND r.status <> 'Cancelled' AND rd.produk_id = d.produk_id), 0) AS qty_retur
             FROM penjualan_detail d
             JOIN produk pr ON pr.id = d.produk_id
             WHERE d.penjualan_id = ?
             ORDER BY d.id"
        );
        $stmt->execute([$id, $id]);
    } else {
        $stmt = $pdo->prepare(
            "SELECT p.*, m.nama AS mitra_nama
             FROM pembelian p JOIN mitra m ON m.id = p.supplier_id
             WHERE p.id = ? AND p.status = 'Completed'"
        );
        $stmt->execute([$id]);
        $source = $stmt->fetch();
        if (!$source) {
            http_response_code(404);
            echo json_encode(['error' => 'Purchase Order tidak ditemukan atau belum selesai.']);
            exit;
        }
        $stmt = $pdo->prepare(
            "SELECT d.*, pr.kode, pr.nama, pr.satuan,
                    COALESCE((SELECT SUM(rd.qty)
                              FROM retur_pembelian_detail rd
                              JOIN retur_pembelian r ON r.id = rd.retur_id
                              WHERE r.pembelian_id = ? AND r.status <> 'Cancelled' AND rd.produk_id = d.produk_id), 0) AS qty_retur
             FROM pembelian_detail d
             JOIN produk pr ON pr.id = d.produk_id
             WHERE d.pembelian_id = ?
             ORDER BY d.id"
        );
        $stmt->execute([$id, $id]);
    }

    echo json_encode(['header' => $source, 'details' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) post('action', '');
    $postTipe = (string) post('tipe', $tipe);
    if (!in_array($postTipe, ['penjualan', 'pembelian'], true)) {
        $postTipe = 'penjualan';
    }
    $postPermission = $postTipe === 'penjualan' ? 'sales.return' : 'purchasing.return';
    if (!can($postPermission)) {
        set_flash('danger', 'Anda tidak memiliki hak akses untuk aksi ini.');
        redirect('retur.php?tipe=' . urlencode($postTipe));
    }

    try {
        if ($action === 'create') {
            $sourceId = (int) post('source_id', 0);
            $tanggal = (string) post('tanggal', date('Y-m-d'));
            $alasan = trim((string) post('alasan', ''));
            $qtyInput = post('qty', []);
            if (!is_array($qtyInput)) {
                $qtyInput = [];
            }
            $parsed = DateTime::createFromFormat('Y-m-d', $tanggal);
            if (!$parsed || $parsed->format('Y-m-d') !== $tanggal) {
                throw new RuntimeException('Tanggal retur tidak valid.');
            }
            if ($alasan === '') {
                throw new RuntimeException('Alasan retur wajib diisi.');
            }

            $pdo->beginTransaction();
            try {
                if ($postTipe === 'penjualan') {
                    $stmt = $pdo->prepare(
                        'SELECT p.*, m.nama AS mitra_nama
                         FROM penjualan p JOIN mitra m ON m.id = p.customer_id
                         WHERE p.id = ? AND p.status = \'Delivered\' FOR UPDATE'
                    );
                    $stmt->execute([$sourceId]);
                    $source = $stmt->fetch();
                    if (!$source) {
                        throw new RuntimeException('Sales Order sumber tidak valid.');
                    }
                    $stmt = $pdo->prepare(
                        "SELECT d.*, pr.nama, pr.kode, pr.satuan,
                                COALESCE((SELECT SUM(rd.qty) FROM retur_penjualan_detail rd
                                          JOIN retur_penjualan r ON r.id = rd.retur_id
                                          WHERE r.penjualan_id = ? AND r.status <> 'Cancelled' AND rd.produk_id = d.produk_id), 0) AS qty_retur
                         FROM penjualan_detail d JOIN produk pr ON pr.id = d.produk_id
                         WHERE d.penjualan_id = ? ORDER BY d.id"
                    );
                    $stmt->execute([$sourceId, $sourceId]);
                } else {
                    $stmt = $pdo->prepare(
                        'SELECT p.*, m.nama AS mitra_nama
                         FROM pembelian p JOIN mitra m ON m.id = p.supplier_id
                         WHERE p.id = ? AND p.status = \'Completed\' FOR UPDATE'
                    );
                    $stmt->execute([$sourceId]);
                    $source = $stmt->fetch();
                    if (!$source) {
                        throw new RuntimeException('Purchase Order sumber tidak valid.');
                    }
                    $stmt = $pdo->prepare(
                        "SELECT d.*, pr.nama, pr.kode, pr.satuan,
                                COALESCE((SELECT SUM(rd.qty) FROM retur_pembelian_detail rd
                                          JOIN retur_pembelian r ON r.id = rd.retur_id
                                          WHERE r.pembelian_id = ? AND r.status <> 'Cancelled' AND rd.produk_id = d.produk_id), 0) AS qty_retur
                         FROM pembelian_detail d JOIN produk pr ON pr.id = d.produk_id
                         WHERE d.pembelian_id = ? ORDER BY d.id"
                    );
                    $stmt->execute([$sourceId, $sourceId]);
                }
                $sourceDetails = $stmt->fetchAll();

                $clean = [];
                foreach ($sourceDetails as $detail) {
                    $produkId = (int) $detail['produk_id'];
                    $sisa = max(0.0, (float) $detail['qty'] - (float) $detail['qty_retur']);
                    $qty = array_key_exists($produkId, $qtyInput) ? (float) $qtyInput[$produkId] : 0;
                    if ($qty < 0) {
                        throw new RuntimeException('Qty retur tidak boleh negatif.');
                    }
                    if ($qty > $sisa + 0.0001) {
                        throw new RuntimeException('Qty retur ' . $detail['nama'] . ' melebihi sisa yang dapat diretur (' . format_qty($sisa) . ').');
                    }
                    if ($qty > 0) {
                        $clean[$produkId] = [
                            'produk_id' => $produkId,
                            'qty' => $qty,
                            'harga' => (float) $detail['harga'],
                            'hpp' => (float) ($detail['hpp'] ?? 0),
                            'nama' => $detail['nama'],
                        ];
                    }
                }
                if (!$clean) {
                    throw new RuntimeException('Isi minimal satu qty retur.');
                }

                $total = 0.0;
                foreach ($clean as $row) {
                    $total += $row['qty'] * $row['harga'];
                }

                if ($postTipe === 'penjualan') {
                    $noRetur = generate_document_no($pdo, 'retur_penjualan', 'no_retur', 'RJ');
                    $pdo->prepare(
                        'INSERT INTO retur_penjualan
                            (no_retur, tanggal, penjualan_id, customer_id, alasan, total, status, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, \'Draft\', ?)'
                    )->execute([
                        $noRetur, $tanggal, $sourceId, $source['customer_id'], $alasan,
                        $total, (int) auth_user()['id'],
                    ]);
                    $returId = (int) $pdo->lastInsertId();
                    $insert = $pdo->prepare(
                        'INSERT INTO retur_penjualan_detail (retur_id, produk_id, qty, harga, hpp, subtotal)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    foreach ($clean as $row) {
                        $insert->execute([$returId, $row['produk_id'], $row['qty'], $row['harga'], $row['hpp'], round($row['qty'] * $row['harga'], 2)]);
                    }
                } else {
                    $noRetur = generate_document_no($pdo, 'retur_pembelian', 'no_retur', 'RB');
                    $pdo->prepare(
                        'INSERT INTO retur_pembelian
                            (no_retur, tanggal, pembelian_id, supplier_id, alasan, total, status, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, \'Draft\', ?)'
                    )->execute([
                        $noRetur, $tanggal, $sourceId, $source['supplier_id'], $alasan,
                        $total, (int) auth_user()['id'],
                    ]);
                    $returId = (int) $pdo->lastInsertId();
                    $insert = $pdo->prepare(
                        'INSERT INTO retur_pembelian_detail (retur_id, produk_id, qty, harga, subtotal)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    foreach ($clean as $row) {
                        $insert->execute([$returId, $row['produk_id'], $row['qty'], $row['harga'], round($row['qty'] * $row['harga'], 2)]);
                    }
                }

                audit_log('create', 'return_' . $postTipe, $postTipe === 'penjualan' ? 'retur_penjualan' : 'retur_pembelian', $returId, null, [
                    'no_retur' => $noRetur, 'source_id' => $sourceId, 'total' => $total,
                ]);
                $pdo->commit();
                set_flash('success', 'Retur ' . $noRetur . ' dibuat sebagai Draft.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'complete') {
            $id = (int) post('id', 0);
            $table = $postTipe === 'penjualan' ? 'retur_penjualan' : 'retur_pembelian';
            $detailTable = $postTipe === 'penjualan' ? 'retur_penjualan_detail' : 'retur_pembelian_detail';

            $pdo->beginTransaction();
            try {
                if ($postTipe === 'penjualan') {
                    $stmt = $pdo->prepare(
                        'SELECT r.*, p.gudang_id FROM retur_penjualan r
                         JOIN penjualan p ON p.id = r.penjualan_id
                         WHERE r.id = ? FOR UPDATE'
                    );
                } else {
                    $stmt = $pdo->prepare(
                        'SELECT r.*, p.gudang_id FROM retur_pembelian r
                         JOIN pembelian p ON p.id = r.pembelian_id
                         WHERE r.id = ? FOR UPDATE'
                    );
                }
                $stmt->execute([$id]);
                $retur = $stmt->fetch();
                if (!$retur) {
                    throw new RuntimeException('Retur tidak ditemukan.');
                }
                if ($retur['status'] !== 'Draft') {
                    throw new RuntimeException('Retur sudah selesai atau dibatalkan.');
                }

                $stmt = $pdo->prepare("SELECT * FROM {$detailTable} WHERE retur_id = ? ORDER BY id");
                $stmt->execute([$id]);
                $details = $stmt->fetchAll();
                if (!$details) {
                    throw new RuntimeException('Retur tidak memiliki item.');
                }

                $refType = $postTipe === 'penjualan' ? 'retur_penjualan' : 'retur_pembelian';
                $insertMutasi = $pdo->prepare(
                    "INSERT INTO mutasi_stok
                        (tanggal, produk_id, gudang_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir)
                     VALUES (NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );

                foreach ($details as $detail) {
                    $qty = (float) $detail['qty'];
                    if ($postTipe === 'penjualan') {
                        $deltaStok = $qty;
                        $qtyMasuk = $qty;
                        $qtyKeluar = 0;
                    } else {
                        $deltaStok = -$qty;
                        $qtyMasuk = 0;
                        $qtyKeluar = $qty;
                    }
                    $stock = change_warehouse_stock(
                        $pdo,
                        (int) $detail['produk_id'],
                        (int) $retur['gudang_id'],
                        $deltaStok,
                        null,
                        null,
                        $refType,
                        $id
                    );
                    $insertMutasi->execute([
                        $detail['produk_id'], (int) $retur['gudang_id'], $refType, $id, $retur['no_retur'],
                        'Retur ' . $retur['no_retur'], $qtyMasuk, $qtyKeluar, $stock['warehouse_after'],
                    ]);
                }

                $pdo->prepare("UPDATE {$table} SET status = 'Completed', completed_at = NOW() WHERE id = ?")
                    ->execute([$id]);

                $pdo->prepare(
                    "INSERT INTO jurnal_keuangan (tanggal, ref_type, ref_id, ref_no, keterangan, jenis, nominal)
                     VALUES (CURDATE(), ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $refType,
                    $id,
                    $retur['no_retur'],
                    'Retur ' . $postTipe . ' ' . $retur['no_retur'],
                    $postTipe === 'penjualan' ? 'keluar' : 'masuk',
                    $retur['total'],
                ]);

                if ($postTipe === 'penjualan') {
                    $costTotal = 0.0;
                    foreach ($details as $detail) {
                        $costTotal += (float) ($detail['hpp'] ?? 0) * (float) $detail['qty'];
                    }
                    $ledgerLines = [
                        ['account_code' => '4100', 'debit' => (float) $retur['total'], 'credit' => 0],
                        ['account_code' => '1000', 'debit' => 0, 'credit' => (float) $retur['total']],
                    ];
                    if ($costTotal > 0) {
                        $ledgerLines[] = ['account_code' => '1200', 'debit' => $costTotal, 'credit' => 0];
                        $ledgerLines[] = ['account_code' => '5000', 'debit' => 0, 'credit' => $costTotal];
                    }
                } else {
                    $ledgerLines = [
                        ['account_code' => '1000', 'debit' => (float) $retur['total'], 'credit' => 0],
                        ['account_code' => '1200', 'debit' => 0, 'credit' => (float) $retur['total']],
                    ];
                }
                post_double_entry($pdo, date('Y-m-d'), 'Retur ' . $postTipe . ' ' . $retur['no_retur'], $refType, $id, $ledgerLines);

                audit_log('complete', 'return_' . $postTipe, $table, $id, ['status' => 'Draft'], [
                    'status' => 'Completed', 'total' => $retur['total'],
                ]);
                $pdo->commit();
                set_flash('success', 'Retur ' . $retur['no_retur'] . ' selesai dan stok telah disesuaikan.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'cancel') {
            $id = (int) post('id', 0);
            $table = $postTipe === 'penjualan' ? 'retur_penjualan' : 'retur_pembelian';
            $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = ? AND status = 'Draft'");
            $stmt->execute([$id]);
            $retur = $stmt->fetch();
            if (!$retur) {
                throw new RuntimeException('Hanya retur Draft yang dapat dibatalkan.');
            }
            $pdo->prepare("UPDATE {$table} SET status = 'Cancelled' WHERE id = ?")->execute([$id]);
            audit_log('cancel', 'return_' . $postTipe, $table, $id, $retur, ['status' => 'Cancelled']);
            set_flash('success', 'Retur ' . $retur['no_retur'] . ' dibatalkan.');
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }

    redirect('retur.php?tipe=' . urlencode($postTipe));
}

if ($tipe === 'penjualan') {
    $sources = $pdo->query(
        "SELECT p.id, p.no_so, p.invoice_no, p.tanggal, m.nama AS mitra_nama
         FROM penjualan p JOIN mitra m ON m.id = p.customer_id
         WHERE p.status = 'Delivered'
         ORDER BY p.tanggal DESC, p.id DESC"
    )->fetchAll();
    $daftar = $pdo->query(
        "SELECT r.*, p.invoice_no, p.no_so, m.nama AS mitra_nama, u.nama AS user_nama,
                (SELECT COUNT(*) FROM retur_penjualan_detail d WHERE d.retur_id = r.id) AS item_count
         FROM retur_penjualan r
         JOIN penjualan p ON p.id = r.penjualan_id
         JOIN mitra m ON m.id = r.customer_id
         LEFT JOIN users u ON u.id = r.created_by
         ORDER BY r.tanggal DESC, r.id DESC"
    )->fetchAll();
    $history = $pdo->query(
        "SELECT d.*, p.nama, p.kode, p.satuan, r.no_retur, r.tanggal, r.status
         FROM retur_penjualan_detail d
         JOIN produk p ON p.id = d.produk_id
         JOIN retur_penjualan r ON r.id = d.retur_id
         ORDER BY r.tanggal DESC, r.id DESC, d.id"
    )->fetchAll();
} else {
    $sources = $pdo->query(
        "SELECT p.id, p.no_po, p.tanggal, m.nama AS mitra_nama
         FROM pembelian p JOIN mitra m ON m.id = p.supplier_id
         WHERE p.status = 'Completed'
         ORDER BY p.tanggal DESC, p.id DESC"
    )->fetchAll();
    $daftar = $pdo->query(
        "SELECT r.*, p.no_po, m.nama AS mitra_nama, u.nama AS user_nama,
                (SELECT COUNT(*) FROM retur_pembelian_detail d WHERE d.retur_id = r.id) AS item_count
         FROM retur_pembelian r
         JOIN pembelian p ON p.id = r.pembelian_id
         JOIN mitra m ON m.id = r.supplier_id
         LEFT JOIN users u ON u.id = r.created_by
         ORDER BY r.tanggal DESC, r.id DESC"
    )->fetchAll();
    $history = $pdo->query(
        "SELECT d.*, p.nama, p.kode, p.satuan, r.no_retur, r.tanggal, r.status
         FROM retur_pembelian_detail d
         JOIN produk p ON p.id = d.produk_id
         JOIN retur_pembelian r ON r.id = d.retur_id
         ORDER BY r.tanggal DESC, r.id DESC, d.id"
    )->fetchAll();
}

$page_title = 'Retur ' . ($tipe === 'penjualan' ? 'Penjualan' : 'Pembelian');
$active     = $tipe === 'penjualan' ? 'retur_penjualan' : 'retur_pembelian';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Transaksi <i class="bi bi-chevron-right"></i> Retur</div>
        <h1>Retur <?= $tipe === 'penjualan' ? 'Penjualan' : 'Pembelian' ?></h1>
        <p>Catat pengembalian barang, sesuaikan stok, dan posting jurnal koreksi.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="retur.php?tipe=penjualan" class="btn <?= $tipe === 'penjualan' ? 'btn-primary' : 'btn-light border' ?>">Retur Penjualan</a>
        <a href="retur.php?tipe=pembelian" class="btn <?= $tipe === 'pembelian' ? 'btn-primary' : 'btn-light border' ?>">Retur Pembelian</a>
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalBuatRetur">
            <i class="bi bi-plus-lg me-1"></i> Buat Retur
        </button>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h6><i class="bi bi-arrow-return-left me-1 text-primary"></i> Dokumen Retur</h6>
        <span class="sub"><?= count($daftar) ?> dokumen</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>No. Retur / Tanggal</th>
                        <th>Dokumen Sumber</th>
                        <th>Mitra</th>
                        <th>Alasan</th>
                        <th class="text-end">Total</th>
                        <th>Status</th>
                        <th class="text-end no-sort">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftar as $row): ?>
                        <tr>
                            <td>
                                <div class="cell-title mono"><?= e($row['no_retur']) ?></div>
                                <div class="cell-sub"><?= e(tanggal_id($row['tanggal'])) ?></div>
                            </td>
                            <td class="mono"><?= e($tipe === 'penjualan' ? ($row['invoice_no'] ?? $row['no_so']) : $row['no_po']) ?></td>
                            <td><?= e($row['mitra_nama']) ?></td>
                            <td class="text-muted" style="max-width:240px"><?= e($row['alasan']) ?></td>
                            <td class="text-end money"><?= rupiah($row['total']) ?></td>
                            <td><?= status_badge($row['status']) ?></td>
                            <td>
                                <div class="table-actions">
                                    <?php if ($row['status'] === 'Draft'): ?>
                                        <form method="post" class="d-inline"
                                              onsubmit="return confirm('Selesaikan retur dan sesuaikan stok?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="complete">
                                            <input type="hidden" name="tipe" value="<?= e($tipe) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                            <button type="submit" class="btn btn-success btn-sm">
                                                <i class="bi bi-check2-circle me-1"></i> Selesaikan
                                            </button>
                                        </form>
                                        <form method="post" class="d-inline"
                                              onsubmit="return confirm('Batalkan retur ini?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="tipe" value="<?= e($tipe) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                            <button type="submit" class="btn btn-light border text-danger btn-sm" title="Batalkan">
                                                <i class="bi bi-x-lg"></i>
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

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-list-ul me-1 text-primary"></i> Rincian Item Retur</h6>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>No. Retur</th>
                        <th>Produk</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Harga</th>
                        <th class="text-end">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $row): ?>
                        <tr>
                            <td class="mono"><?= e($row['no_retur']) ?></td>
                            <td>
                                <div><?= e($row['nama']) ?></div>
                                <div class="cell-sub mono"><?= e($row['kode']) ?></div>
                            </td>
                            <td class="text-end"><?= format_qty($row['qty']) ?> <?= e($row['satuan']) ?></td>
                            <td class="text-end money"><?= rupiah($row['harga']) ?></td>
                            <td class="text-end money"><?= rupiah($row['subtotal']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalBuatRetur" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="post" id="formRetur">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="tipe" value="<?= e($tipe) ?>">
            <div class="modal-header">
                <h5 class="modal-title">Buat Retur <?= $tipe === 'penjualan' ? 'Penjualan' : 'Pembelian' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-7">
                        <label class="form-label required" for="returSource">Dokumen Sumber</label>
                        <select class="form-select" id="returSource" name="source_id" required>
                            <option value="">Pilih dokumen…</option>
                            <?php foreach ($sources as $source): ?>
                                <option value="<?= (int) $source['id'] ?>">
                                    <?= e($tipe === 'penjualan' ? ($source['invoice_no'] ?? $source['no_so']) : $source['no_po']) ?>
                                    — <?= e($source['mitra_nama']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label required" for="returTanggal">Tanggal</label>
                        <input type="date" class="form-control" id="returTanggal" name="tanggal"
                               value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label required" for="returAlasan">Alasan</label>
                        <input type="text" class="form-control" id="returAlasan" name="alasan"
                               maxlength="255" placeholder="contoh: Barang rusak / salah kirim" required>
                    </div>
                </div>
                <div id="returItems"><div class="text-muted small">Pilih dokumen sumber untuk memuat item.</div></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success">
                    <i class="bi bi-save me-1"></i> Simpan Retur
                </button>
            </div>
        </form>
    </div>
</div>

<?php
$page_scripts = <<<'JS'
(function () {
    var source = document.getElementById('returSource');
    var items = document.getElementById('returItems');
    if (!source || !items) return;

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    source.addEventListener('change', function () {
        if (!source.value) {
            items.innerHTML = '<div class="text-muted small">Pilih dokumen sumber untuk memuat item.</div>';
            return;
        }
        items.innerHTML = '<div class="text-muted small">Memuat item…</div>';
        fetch('retur.php?ajax=sumber&tipe=<?= e($tipe) ?>&id=' + encodeURIComponent(source.value))
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.error) {
                    items.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(data.error) + '</div>';
                    return;
                }
                var rows = '';
                var any = false;
                data.details.forEach(function (d) {
                    var sisa = Math.max(0, Number(d.qty) - Number(d.qty_retur || 0));
                    if (sisa > 0) any = true;
                    rows += '<tr>' +
                        '<td><div class="fw-semibold">' + escapeHtml(d.nama) + '</div><div class="cell-sub mono">' + escapeHtml(d.kode) + '</div></td>' +
                        '<td class="text-end">' + window.formatQty(d.qty) + ' ' + escapeHtml(d.satuan) + '</td>' +
                        '<td class="text-end">' + window.formatQty(d.qty_retur || 0) + '</td>' +
                        '<td class="text-end fw-semibold">' + window.formatQty(sisa) + '</td>' +
                        '<td style="min-width:120px"><input type="number" class="form-control form-control-sm text-end" name="qty[' + d.produk_id + ']" min="0" max="' + sisa + '" step="0.01" value="0" ' + (sisa <= 0 ? 'disabled' : '') + '></td>' +
                        '</tr>';
                });
                items.innerHTML = '<div class="table-responsive"><table class="table align-middle">' +
                    '<thead><tr><th>Produk</th><th class="text-end">Qty Sumber</th><th class="text-end">Sudah Retur</th><th class="text-end">Sisa</th><th class="text-end">Qty Retur</th></tr></thead>' +
                    '<tbody>' + rows + '</tbody></table></div>' +
                    (any ? '' : '<div class="alert alert-warning py-2 mb-0">Semua item sudah diretur.</div>');
            })
            .catch(function () {
                items.innerHTML = '<div class="alert alert-danger mb-0">Gagal memuat item sumber.</div>';
            });
    });
})();
JS;

require __DIR__ . '/includes/footer.php';
?>
