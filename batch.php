<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/inventory.php';
require_login();
require_permission('inventory.lot.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $action = (string) post('action', '');
        $warehouseId = (int) post('gudang_id', 0);
        $productIds = post('produk_id', []);
        $lotCodes = post('lot_code', []);
        $expiryDates = post('expiry_date', []);
        $quantities = post('qty', []);
        if (!is_array($productIds) || !is_array($lotCodes) || !is_array($expiryDates) || !is_array($quantities)) {
            throw new RuntimeException('Baris batch tidak valid.');
        }

        $items = [];
        foreach ($productIds as $index => $rawProductId) {
            $productId = (int) $rawProductId;
            $lotCode = trim((string) ($lotCodes[$index] ?? ''));
            $expiry = trim((string) ($expiryDates[$index] ?? ''));
            $qty = round((float) ($quantities[$index] ?? 0), 2);
            if ($productId === 0 && $lotCode === '' && $qty === 0.0) {
                continue;
            }
            if ($productId <= 0 || $lotCode === '' || !is_finite($qty) || $qty <= 0) {
                throw new RuntimeException('Setiap baris harus memiliki produk, kode batch, dan qty positif.');
            }
            if (strlen($lotCode) > 80) {
                throw new RuntimeException('Kode batch maksimal 80 karakter.');
            }
            if ($expiry !== '') {
                $parsed = DateTime::createFromFormat('Y-m-d', $expiry);
                if (!$parsed || $parsed->format('Y-m-d') !== $expiry) {
                    throw new RuntimeException('Tanggal kedaluwarsa tidak valid.');
                }
            }
            $items[] = [
                'produk_id' => $productId, 'lot_code' => $lotCode,
                'expiry_date' => $expiry !== '' ? $expiry : null, 'qty' => $qty,
            ];
        }
        if (!$items) {
            throw new RuntimeException('Tambahkan minimal satu batch.');
        }

        $pdo->beginTransaction();
        try {
            $warehouse = $pdo->prepare('SELECT id FROM gudang WHERE id = ? AND aktif = 1 FOR UPDATE');
            $warehouse->execute([$warehouseId]);
            if (!$warehouse->fetchColumn()) {
                throw new RuntimeException('Gudang tidak aktif atau tidak ditemukan.');
            }
            usort($items, static fn(array $a, array $b): int => [$a['produk_id'], $a['lot_code']] <=> [$b['produk_id'], $b['lot_code']]);
            $productLock = $pdo->prepare('SELECT id FROM produk WHERE id = ? AND aktif = 1 AND deleted_at IS NULL FOR UPDATE');

            if ($action === 'allocate') {
                $groups = [];
                foreach ($items as $item) {
                    $groups[$item['produk_id']][] = $item;
                }
                foreach ($groups as $productId => $productItems) {
                    $productLock->execute([$productId]);
                    if (!$productLock->fetchColumn()) {
                        throw new RuntimeException('Produk batch tidak ditemukan atau tidak aktif.');
                    }
                    $stock = warehouse_stock($pdo, (int) $productId, $warehouseId, true);
                    $existingStmt = $pdo->prepare('SELECT id, qty FROM inventory_lots WHERE produk_id = ? AND gudang_id = ? FOR UPDATE');
                    $existingStmt->execute([$productId, $warehouseId]);
                    $assigned = array_sum(array_map(
                        static fn(array $lot): float => (float) $lot['qty'],
                        $existingStmt->fetchAll()
                    ));
                    $unassigned = round($stock - $assigned, 2);
                    $allocationTotal = array_sum(array_column($productItems, 'qty'));
                    if ($unassigned < 0 || abs($allocationTotal - $unassigned) > 0.0001) {
                        throw new RuntimeException(sprintf(
                            'Batch untuk produk #%d harus menutup seluruh stok yang belum dilacak (%s unit).',
                            $productId,
                            format_qty($unassigned)
                        ));
                    }
                }
                foreach ($items as $item) {
                    $find = $pdo->prepare(
                        'SELECT id, expiry_date FROM inventory_lots WHERE produk_id = ? AND gudang_id = ? AND lot_code = ? FOR UPDATE'
                    );
                    $find->execute([$item['produk_id'], $warehouseId, $item['lot_code']]);
                    $existing = $find->fetch();
                    if ($existing && $existing['expiry_date'] !== $item['expiry_date']) {
                        throw new RuntimeException('Kode batch sudah ada dengan tanggal kedaluwarsa berbeda.');
                    }
                    if ($existing) {
                        $lotId = (int) $existing['id'];
                        $pdo->prepare('UPDATE inventory_lots SET qty = qty + ? WHERE id = ?')->execute([$item['qty'], $lotId]);
                    } else {
                        $pdo->prepare(
                            'INSERT INTO inventory_lots (produk_id, gudang_id, lot_code, expiry_date, qty) VALUES (?, ?, ?, ?, ?)'
                        )->execute([$item['produk_id'], $warehouseId, $item['lot_code'], $item['expiry_date'], $item['qty']]);
                        $lotId = (int) $pdo->lastInsertId();
                    }
                    $pdo->prepare(
                        "INSERT INTO lot_movements (lot_id, ref_type, qty_in, created_by)
                         VALUES (?, 'opening_allocation', ?, ?)"
                    )->execute([$lotId, $item['qty'], (int) auth_user()['id']]);
                }
            } elseif ($action === 'receive') {
                foreach ($items as $item) {
                    $productLock->execute([$item['produk_id']]);
                    if (!$productLock->fetchColumn()) {
                        throw new RuntimeException('Produk batch tidak ditemukan atau tidak aktif.');
                    }
                    $stock = change_warehouse_stock(
                        $pdo,
                        $item['produk_id'],
                        $warehouseId,
                        $item['qty'],
                        $item['lot_code'],
                        $item['expiry_date'],
                        'lot_receipt',
                        null
                    );
                    $pdo->prepare(
                        "INSERT INTO mutasi_stok
                            (tanggal, produk_id, gudang_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir)
                         VALUES (NOW(), ?, ?, 'adjustment', NULL, ?, 'Penerimaan batch manual', ?, 0, ?)"
                    )->execute([
                        $item['produk_id'], $warehouseId, $item['lot_code'], $item['qty'], $stock['warehouse_after'],
                    ]);
                }
            } else {
                throw new RuntimeException('Aksi batch tidak valid.');
            }
            audit_log('update', 'inventory_lots', 'inventory_lots', null, null, [
                'action' => $action, 'warehouse_id' => $warehouseId, 'items' => count($items),
            ]);
            $pdo->commit();
            set_flash('success', $action === 'allocate'
                ? 'Saldo stok awal berhasil dipetakan ke batch.'
                : 'Penerimaan batch berhasil dicatat bersama mutasi stok.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('batch.php');
}

$warehouses = active_warehouses($pdo);
$products = $pdo->query('SELECT id, kode, nama, satuan FROM produk WHERE aktif = 1 AND deleted_at IS NULL ORDER BY nama')->fetchAll();
$defaultId = default_warehouse_id($pdo);
$lots = $pdo->query(
    'SELECT l.*, p.kode, p.nama, p.satuan, g.nama AS gudang_nama
     FROM inventory_lots l
     JOIN produk p ON p.id = l.produk_id
     JOIN gudang g ON g.id = l.gudang_id
     ORDER BY l.expiry_date IS NULL, l.expiry_date, p.nama, l.lot_code'
)->fetchAll();
$page_title = 'Batch & Kedaluwarsa';
$active = 'batch';
require __DIR__ . '/includes/header.php';
?>

<div class="page-heading"><div><div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Inventory <i class="bi bi-chevron-right"></i> Batch</div><h1>Batch &amp; Kedaluwarsa</h1><p>Petakan stok lama ke batch, catat expiry, dan gunakan FIFO/FEFO otomatis saat stok dikeluarkan.</p></div></div>
<div class="alert alert-info"><i class="bi bi-info-circle me-1"></i> Untuk migrasi stok lama, alokasikan seluruh saldo yang belum dilacak dalam satu pengajuan. Pengeluaran batch kedaluwarsa diblokir.</div>
<div class="row g-3 mb-4">
    <div class="col-xl-6"><div class="card h-100"><div class="card-header"><h6><i class="bi bi-boxes me-1 text-primary"></i> Petakan Stok yang Ada</h6></div><div class="card-body">
        <form method="post" class="batch-form"><?= csrf_field() ?><input type="hidden" name="action" value="allocate">
            <div class="mb-3"><label class="form-label required" for="allocateWarehouse">Gudang</label><select class="form-select" name="gudang_id" id="allocateWarehouse" required><?php foreach ($warehouses as $warehouse): ?><option value="<?= (int) $warehouse['id'] ?>" <?= selected($warehouse['id'], $defaultId) ?>><?= e($warehouse['nama']) ?></option><?php endforeach; ?></select></div>
            <div class="table-responsive"><table class="table" data-batch-table><thead><tr><th>Produk</th><th>Kode Batch</th><th>Expiry</th><th>Qty</th><th></th></tr></thead><tbody></tbody></table></div>
            <button type="button" class="btn btn-sm btn-light border add-batch-row"><i class="bi bi-plus-lg me-1"></i> Tambah batch</button>
            <button class="btn btn-primary float-end" type="submit">Petakan Saldo</button>
        </form>
    </div></div></div>
    <div class="col-xl-6"><div class="card h-100"><div class="card-header"><h6><i class="bi bi-box-arrow-in-down me-1 text-success"></i> Terima Batch Manual</h6></div><div class="card-body">
        <form method="post" class="batch-form"><?= csrf_field() ?><input type="hidden" name="action" value="receive">
            <div class="mb-3"><label class="form-label required" for="receiveWarehouse">Gudang</label><select class="form-select" name="gudang_id" id="receiveWarehouse" required><?php foreach ($warehouses as $warehouse): ?><option value="<?= (int) $warehouse['id'] ?>" <?= selected($warehouse['id'], $defaultId) ?>><?= e($warehouse['nama']) ?></option><?php endforeach; ?></select></div>
            <div class="table-responsive"><table class="table" data-batch-table><thead><tr><th>Produk</th><th>Kode Batch</th><th>Expiry</th><th>Qty</th><th></th></tr></thead><tbody></tbody></table></div>
            <button type="button" class="btn btn-sm btn-light border add-batch-row"><i class="bi bi-plus-lg me-1"></i> Tambah batch</button>
            <button class="btn btn-success float-end" type="submit">Catat Penerimaan</button>
        </form>
    </div></div></div>
</div>
<div class="card"><div class="card-header"><h6><i class="bi bi-upc-scan me-1 text-primary"></i> Saldo Batch Aktif</h6><span class="sub"><?= count(array_filter($lots, static fn(array $lot): bool => (float) $lot['qty'] > 0)) ?> batch</span></div><div class="card-body"><div class="table-responsive"><table class="table table-hover align-middle" data-datatable><thead><tr><th>Produk</th><th>Gudang</th><th>Kode Batch</th><th>Kedaluwarsa</th><th class="text-end">Qty Tersedia</th><th>Status</th></tr></thead><tbody><?php foreach ($lots as $lot): ?><?php if ((float) $lot['qty'] <= 0) continue; $expired = $lot['expiry_date'] && $lot['expiry_date'] < date('Y-m-d'); ?><tr><td><?= e($lot['nama']) ?><div class="cell-sub mono"><?= e($lot['kode']) ?></div></td><td><?= e($lot['gudang_nama']) ?></td><td class="mono"><?= e($lot['lot_code']) ?></td><td><?= e(tanggal_id($lot['expiry_date'])) ?></td><td class="text-end money"><?= format_qty($lot['qty']) ?> <?= e($lot['satuan']) ?></td><td><?= $expired ? '<span class="badge bg-danger-subtle text-danger-emphasis">Kedaluwarsa</span>' : '<span class="badge bg-success-subtle text-success-emphasis">Tersedia</span>' ?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
<?php
$productOptions = '<option value="">Pilih produk</option>';
foreach ($products as $product) {
    $productOptions .= '<option value="' . (int) $product['id'] . '">' . e($product['kode'] . ' — ' . $product['nama']) . '</option>';
}
$page_scripts = <<<'JS'
(function () {
    var options = __PRODUCT_OPTIONS__;
    document.querySelectorAll('.batch-form').forEach(function (form) {
        var body = form.querySelector('tbody');
        function addRow() {
            var row = document.createElement('tr');
            row.innerHTML = '<td><select class="form-select form-select-sm" name="produk_id[]" required>' + options + '</select></td>' +
                '<td><input class="form-control form-control-sm" name="lot_code[]" maxlength="80" required></td>' +
                '<td><input class="form-control form-control-sm" type="date" name="expiry_date[]"></td>' +
                '<td><input class="form-control form-control-sm" type="number" name="qty[]" min="0.01" step="0.01" required></td>' +
                '<td><button class="btn btn-sm btn-light border text-danger" type="button" aria-label="Hapus baris"><i class="bi bi-trash"></i></button></td>';
            row.querySelector('button').addEventListener('click', function () { row.remove(); });
            body.appendChild(row);
        }
        form.querySelector('.add-batch-row').addEventListener('click', addRow);
        addRow();
    });
})();
JS;
$page_scripts = str_replace('__PRODUCT_OPTIONS__', json_encode($productOptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), $page_scripts);
require __DIR__ . '/includes/footer.php';
