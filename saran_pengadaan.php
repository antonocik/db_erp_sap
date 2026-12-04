<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/inventory.php';
require_login();
require_permission('purchasing.read');

function procurement_recommendations(PDO $pdo): array
{
    return $pdo->query(
        "SELECT p.id, p.kode, p.nama, p.satuan, p.harga_beli, p.stok, p.stok_minimum, p.stok_maksimum,
                COALESCE(open_po.qty_open, 0) AS qty_open,
                GREATEST(
                    0,
                    COALESCE(NULLIF(p.stok_maksimum, 0), GREATEST(p.stok_minimum * 2, p.stok_minimum + 1))
                    - p.stok - COALESCE(open_po.qty_open, 0)
                ) AS qty_rekomendasi
         FROM produk p
         LEFT JOIN (
             SELECT d.produk_id, SUM(GREATEST(d.qty - d.qty_diterima, 0)) AS qty_open
             FROM pembelian_detail d
             JOIN pembelian po ON po.id = d.pembelian_id
             WHERE po.status IN ('Draft', 'Partially Received')
             GROUP BY d.produk_id
         ) open_po ON open_po.produk_id = p.id
         WHERE p.aktif = 1 AND p.deleted_at IS NULL
           AND p.stok + COALESCE(open_po.qty_open, 0) <= p.stok_minimum
         ORDER BY p.stok / NULLIF(p.stok_minimum, 0), p.nama"
    )->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        require_permission('purchasing.create');
        $supplierId = (int) post('supplier_id', 0);
        $warehouseId = (int) post('gudang_id', 0);
        $selectedIds = post('produk_id', []);
        if (!is_array($selectedIds)) {
            throw new RuntimeException('Pilihan produk tidak valid.');
        }

        $supplierStmt = $pdo->prepare("SELECT id, termin_hari FROM mitra WHERE id = ? AND tipe = 'supplier' AND deleted_at IS NULL");
        $supplierStmt->execute([$supplierId]);
        $supplier = $supplierStmt->fetch();
        $warehouseStmt = $pdo->prepare('SELECT id FROM gudang WHERE id = ? AND aktif = 1');
        $warehouseStmt->execute([$warehouseId]);
        if (!$supplier || !$warehouseStmt->fetchColumn()) {
            throw new RuntimeException('Supplier atau gudang tujuan tidak valid.');
        }

        $recommendations = [];
        foreach (procurement_recommendations($pdo) as $row) {
            if (in_array((string) $row['id'], array_map('strval', $selectedIds), true) && (float) $row['qty_rekomendasi'] > 0) {
                $recommendations[(int) $row['id']] = $row;
            }
        }
        if (!$recommendations) {
            throw new RuntimeException('Pilih minimal satu produk yang membutuhkan pengadaan.');
        }

        $pdo->beginTransaction();
        try {
            ksort($recommendations);
            $lock = $pdo->prepare('SELECT id FROM produk WHERE id = ? AND aktif = 1 AND deleted_at IS NULL FOR UPDATE');
            foreach ($recommendations as $id => $row) {
                $lock->execute([$id]);
                if (!$lock->fetchColumn()) {
                    throw new RuntimeException('Salah satu produk rekomendasi tidak lagi aktif.');
                }
            }

            $tanggal = date('Y-m-d');
            $jatuhTempo = date('Y-m-d', strtotime($tanggal . ' +' . max(0, (int) $supplier['termin_hari']) . ' days'));
            $noPo = generate_document_no($pdo, 'pembelian', 'no_po', 'PO');
            $pdo->prepare(
                "INSERT INTO pembelian
                    (no_po, tanggal, jatuh_tempo, supplier_id, gudang_id, status, total, catatan, created_by)
                 VALUES (?, ?, ?, ?, ?, 'Draft', 0, ?, ?)"
            )->execute([
                $noPo, $tanggal, $jatuhTempo, $supplierId, $warehouseId,
                'Dibuat dari saran pengadaan', (int) auth_user()['id'],
            ]);
            $poId = (int) $pdo->lastInsertId();
            $insert = $pdo->prepare('INSERT INTO pembelian_detail (pembelian_id, produk_id, qty, harga, subtotal) VALUES (?, ?, ?, ?, ?)');
            $total = 0.0;
            foreach ($recommendations as $row) {
                $qty = (float) $row['qty_rekomendasi'];
                $price = (float) $row['harga_beli'];
                $subtotal = round($qty * $price, 2);
                $total += $subtotal;
                $insert->execute([$poId, $row['id'], $qty, $price, $subtotal]);
            }
            $approvalStatus = $total >= APPROVAL_THRESHOLD ? 'Pending' : 'Not Required';
            $pdo->prepare('UPDATE pembelian SET total = ?, approval_status = ? WHERE id = ?')
                ->execute([$total, $approvalStatus, $poId]);
            if ($approvalStatus === 'Pending') {
                $pdo->prepare(
                    "INSERT INTO approval_requests (entity_type, entity_id, requested_by, status, catatan)
                     VALUES ('pembelian', ?, ?, 'Pending', 'Persetujuan otomatis: nilai PO mencapai batas')"
                )->execute([$poId, (int) auth_user()['id']]);
            }
            audit_log('create', 'procurement_planning', 'pembelian', $poId, null, [
                'no_po' => $noPo, 'total' => $total, 'source' => 'rekomendasi_pengadaan',
            ]);
            $pdo->commit();
            set_flash('success', 'Draft PO ' . $noPo . ' dibuat dari rekomendasi. Tinjau sebelum penerimaan.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('saran_pengadaan.php');
}

$recommendations = procurement_recommendations($pdo);
$suppliers = $pdo->query("SELECT id, kode, nama FROM mitra WHERE tipe = 'supplier' AND deleted_at IS NULL ORDER BY nama")->fetchAll();
$warehouses = active_warehouses($pdo);
$defaultId = default_warehouse_id($pdo);
$page_title = 'Saran Pengadaan';
$active = 'saran_pengadaan';
require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div><div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Purchasing <i class="bi bi-chevron-right"></i> Saran Pengadaan</div><h1>Saran Pengadaan</h1><p>Perkiraan restock mempertimbangkan stok saat ini, batas minimum/maksimum, dan PO yang masih terbuka.</p></div>
    <?php if (can('purchasing.create') && $recommendations): ?>
        <button class="btn btn-primary" type="submit" form="formProcurement"><i class="bi bi-cart-plus me-1"></i> Buat Draft PO</button>
    <?php endif; ?>
</div>

<form method="post" id="formProcurement">
    <?= csrf_field() ?>
    <div class="row g-3 mb-3">
        <div class="col-md-6"><label class="form-label required" for="supplierId">Supplier</label><select class="form-select" id="supplierId" name="supplier_id" required><option value="">Pilih supplier</option><?php foreach ($suppliers as $supplier): ?><option value="<?= (int) $supplier['id'] ?>"><?= e($supplier['kode']) ?> — <?= e($supplier['nama']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label required" for="warehouseId">Gudang tujuan</label><select class="form-select" id="warehouseId" name="gudang_id" required><?php foreach ($warehouses as $warehouse): ?><option value="<?= (int) $warehouse['id'] ?>" <?= selected($warehouse['id'], $defaultId) ?>><?= e($warehouse['nama']) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="card">
        <div class="card-header"><h6><i class="bi bi-lightbulb me-1 text-warning"></i> Produk yang Perlu Restock</h6><span class="sub"><?= count($recommendations) ?> rekomendasi</span></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th><input type="checkbox" class="form-check-input" id="selectAll" aria-label="Pilih semua"></th><th>Produk</th><th class="text-end">Stok</th><th class="text-end">PO Terbuka</th><th class="text-end">Minimum</th><th class="text-end">Target</th><th class="text-end">Saran Qty</th><th class="text-end">Estimasi</th></tr></thead>
                    <tbody>
                        <?php foreach ($recommendations as $row): ?>
                            <?php $target = $row['stok_maksimum'] ? (float) $row['stok_maksimum'] : max((float) $row['stok_minimum'] * 2, (float) $row['stok_minimum'] + 1); ?>
                            <tr>
                                <td><input class="form-check-input product-check" type="checkbox" name="produk_id[]" value="<?= (int) $row['id'] ?>" aria-label="Pilih <?= e($row['nama']) ?>"></td>
                                <td><div class="cell-title"><?= e($row['nama']) ?></div><div class="cell-sub mono"><?= e($row['kode']) ?></div></td>
                                <td class="text-end"><?= format_qty($row['stok']) ?> <?= e($row['satuan']) ?></td>
                                <td class="text-end"><?= format_qty($row['qty_open']) ?></td>
                                <td class="text-end"><?= format_qty($row['stok_minimum']) ?></td>
                                <td class="text-end"><?= format_qty($target) ?></td>
                                <td class="text-end fw-semibold"><?= format_qty($row['qty_rekomendasi']) ?></td>
                                <td class="text-end money"><?= rupiah((float) $row['qty_rekomendasi'] * (float) $row['harga_beli']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$recommendations): ?><tr><td colspan="8" class="text-center text-muted py-4">Tidak ada produk di bawah batas stok minimum.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="small text-muted">Jumlah disarankan hingga batas maksimum produk (atau dua kali stok minimum bila maksimum belum ditetapkan). PO dibuat sebagai Draft untuk diperiksa sebelum diproses.</div>
        </div>
    </div>
</form>

<?php
$page_scripts = <<<'JS'
document.getElementById('selectAll')?.addEventListener('change', function (event) {
    document.querySelectorAll('.product-check').forEach(function (checkbox) { checkbox.checked = event.target.checked; });
});
JS;
require __DIR__ . '/includes/footer.php';
