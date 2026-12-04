<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/inventory.php';
require_login();
require_permission('inventory.transfer');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        $tanggal = (string) post('tanggal', date('Y-m-d'));
        $asalId = (int) post('gudang_asal_id', 0);
        $tujuanId = (int) post('gudang_tujuan_id', 0);
        $catatan = trim((string) post('catatan', ''));
        $produkIds = post('produk_id', []);
        $qtys = post('qty', []);

        $parsed = DateTime::createFromFormat('Y-m-d', $tanggal);
        if (!$parsed || $parsed->format('Y-m-d') !== $tanggal) {
            throw new RuntimeException('Tanggal transfer tidak valid.');
        }
        if ($asalId <= 0 || $tujuanId <= 0 || $asalId === $tujuanId) {
            throw new RuntimeException('Pilih dua gudang aktif yang berbeda.');
        }
        if (!is_array($produkIds) || !is_array($qtys)) {
            throw new RuntimeException('Daftar item transfer tidak valid.');
        }

        $items = [];
        foreach ($produkIds as $index => $rawProductId) {
            $produkId = (int) $rawProductId;
            $qty = round((float) ($qtys[$index] ?? 0), 2);
            if ($produkId <= 0 && $qty <= 0) {
                continue;
            }
            if ($produkId <= 0 || !is_finite($qty) || $qty <= 0) {
                throw new RuntimeException('Setiap baris item harus memiliki produk dan qty lebih dari 0.');
            }
            if (isset($items[$produkId])) {
                throw new RuntimeException('Produk yang sama hanya boleh muncul satu kali pada transfer.');
            }
            $items[$produkId] = $qty;
        }
        if (!$items) {
            throw new RuntimeException('Tambahkan minimal satu produk untuk ditransfer.');
        }

        ksort($items);
        $pdo->beginTransaction();
        try {
            $warehouseIds = [$asalId, $tujuanId];
            sort($warehouseIds);
            $warehouseLock = $pdo->prepare('SELECT id FROM gudang WHERE id = ? AND aktif = 1 FOR UPDATE');
            foreach ($warehouseIds as $warehouseId) {
                $warehouseLock->execute([$warehouseId]);
                if (!$warehouseLock->fetchColumn()) {
                    throw new RuntimeException('Gudang asal atau tujuan tidak aktif.');
                }
            }

            $productLock = $pdo->prepare('SELECT id, nama FROM produk WHERE id = ? AND aktif = 1 AND deleted_at IS NULL FOR UPDATE');
            foreach ($items as $produkId => $qty) {
                $productLock->execute([$produkId]);
                if (!$productLock->fetch()) {
                    throw new RuntimeException('Salah satu produk tidak ditemukan atau tidak aktif.');
                }
            }

            $noTransfer = generate_document_no($pdo, 'transfer_stok', 'no_transfer', 'TRF');
            $pdo->prepare(
                'INSERT INTO transfer_stok (no_transfer, tanggal, gudang_asal_id, gudang_tujuan_id, catatan, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $noTransfer, $tanggal, $asalId, $tujuanId, $catatan !== '' ? $catatan : null, (int) auth_user()['id'],
            ]);
            $transferId = (int) $pdo->lastInsertId();

            $insertDetail = $pdo->prepare('INSERT INTO transfer_stok_detail (transfer_id, produk_id, qty) VALUES (?, ?, ?)');
            $insertMovement = $pdo->prepare(
                "INSERT INTO mutasi_stok
                    (tanggal, produk_id, gudang_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir)
                 VALUES (?, ?, ?, 'transfer', ?, ?, ?, ?, ?, ?)"
            );
            foreach ($items as $produkId => $qty) {
                $source = change_warehouse_stock($pdo, (int) $produkId, $asalId, -$qty, null, null, 'transfer', $transferId);
                $destinationStock = null;
                if ($source['lots_issued']) {
                    foreach ($source['lots_issued'] as $lot) {
                        $destinationStock = change_warehouse_stock(
                            $pdo,
                            (int) $produkId,
                            $tujuanId,
                            (float) $lot['qty'],
                            $lot['lot_code'],
                            $lot['expiry_date'],
                            'transfer',
                            $transferId
                        );
                    }
                } else {
                    $destinationStock = change_warehouse_stock($pdo, (int) $produkId, $tujuanId, $qty, null, null, 'transfer', $transferId);
                }
                $insertDetail->execute([$transferId, $produkId, $qty]);
                $insertMovement->execute([
                    $tanggal . ' ' . date('H:i:s'), $produkId, $asalId, $transferId, $noTransfer,
                    'Transfer keluar ke gudang ' . $tujuanId, 0, $qty, $source['warehouse_after'],
                ]);
                $insertMovement->execute([
                    $tanggal . ' ' . date('H:i:s'), $produkId, $tujuanId, $transferId, $noTransfer,
                    'Transfer masuk dari gudang ' . $asalId, $qty, 0, $destinationStock['warehouse_after'],
                ]);
            }

            audit_log('create', 'inventory_transfer', 'transfer_stok', $transferId, null, [
                'no_transfer' => $noTransfer, 'gudang_asal_id' => $asalId,
                'gudang_tujuan_id' => $tujuanId, 'items' => count($items),
            ]);
            $pdo->commit();
            set_flash('success', 'Transfer ' . $noTransfer . ' berhasil diposting.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }

    redirect('transfer_stok.php');
}

$warehouses = active_warehouses($pdo);
$products = $pdo->query('SELECT id, kode, nama, satuan FROM produk WHERE aktif = 1 AND deleted_at IS NULL ORDER BY nama')->fetchAll();
$transfers = $pdo->query(
    'SELECT t.*, a.nama AS asal_nama, b.nama AS tujuan_nama, u.nama AS petugas,
            COUNT(d.id) AS item_count, COALESCE(SUM(d.qty), 0) AS total_qty
     FROM transfer_stok t
     JOIN gudang a ON a.id = t.gudang_asal_id
     JOIN gudang b ON b.id = t.gudang_tujuan_id
     LEFT JOIN transfer_stok_detail d ON d.transfer_id = t.id
     LEFT JOIN users u ON u.id = t.created_by
     GROUP BY t.id
     ORDER BY t.tanggal DESC, t.id DESC'
)->fetchAll();
$defaultId = default_warehouse_id($pdo);

$page_title = 'Transfer Antar Gudang';
$active = 'transfer_stok';
require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Inventory <i class="bi bi-chevron-right"></i> Transfer</div>
        <h1>Transfer Antar Gudang</h1>
        <p>Pindahkan stok antar lokasi secara terlacak. Saldo total produk tetap sama.</p>
    </div>
    <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#modalTransfer">
        <i class="bi bi-plus-lg me-1"></i> Transfer Stok
    </button>
</div>

<div class="card">
    <div class="card-header"><h6><i class="bi bi-arrow-left-right me-1 text-primary"></i> Riwayat Transfer</h6><span class="sub"><?= count($transfers) ?> dokumen</span></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead><tr><th>No. Transfer / Tanggal</th><th>Asal</th><th>Tujuan</th><th>Item</th><th class="text-end">Total Qty</th><th>Petugas</th></tr></thead>
                <tbody>
                    <?php foreach ($transfers as $transfer): ?>
                        <tr>
                            <td><div class="cell-title mono"><?= e($transfer['no_transfer']) ?></div><div class="cell-sub"><?= e(tanggal_id($transfer['tanggal'])) ?></div></td>
                            <td><?= e($transfer['asal_nama']) ?></td>
                            <td><?= e($transfer['tujuan_nama']) ?></td>
                            <td><?= (int) $transfer['item_count'] ?> produk</td>
                            <td class="text-end money"><?= format_qty($transfer['total_qty']) ?></td>
                            <td><?= e($transfer['petugas'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalTransfer" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="post">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title">Transfer Stok</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-4"><label class="form-label required" for="transferTanggal">Tanggal</label><input class="form-control" type="date" id="transferTanggal" name="tanggal" value="<?= date('Y-m-d') ?>" required></div>
                    <div class="col-md-4"><label class="form-label required" for="transferAsal">Gudang Asal</label><select class="form-select" id="transferAsal" name="gudang_asal_id" required><?php foreach ($warehouses as $warehouse): ?><option value="<?= (int) $warehouse['id'] ?>" <?= selected($warehouse['id'], $defaultId) ?>><?= e($warehouse['kode']) ?> — <?= e($warehouse['nama']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-4"><label class="form-label required" for="transferTujuan">Gudang Tujuan</label><select class="form-select" id="transferTujuan" name="gudang_tujuan_id" required><?php foreach ($warehouses as $warehouse): ?><option value="<?= (int) $warehouse['id'] ?>" <?= selected($warehouse['id'], $defaultId) ?>><?= e($warehouse['kode']) ?> — <?= e($warehouse['nama']) ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle" id="transferItems">
                        <thead><tr><th>Produk</th><th style="width:220px">Qty Transfer</th><th class="no-sort" style="width:60px"></th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-sm btn-light border" id="addTransferItem"><i class="bi bi-plus-lg me-1"></i> Tambah Produk</button>
                <div class="mt-3"><label class="form-label" for="transferCatatan">Catatan</label><input class="form-control" id="transferCatatan" name="catatan" maxlength="255"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i> Posting Transfer</button></div>
        </form>
    </div>
</div>

<?php
$productOptions = '<option value="">Pilih produk</option>';
foreach ($products as $product) {
    $productOptions .= '<option value="' . (int) $product['id'] . '">' . e($product['kode']) . ' — ' . e($product['nama']) . ' (' . e($product['satuan']) . ')</option>';
}
$page_scripts = <<<'JS'
(function () {
    var body = document.querySelector('#transferItems tbody');
    var add = document.getElementById('addTransferItem');
    var options = __PRODUCT_OPTIONS__;
    function addRow() {
        var row = document.createElement('tr');
        row.innerHTML = '<td><select class="form-select" name="produk_id[]" required>' + options + '</select></td>' +
            '<td><input class="form-control" type="number" name="qty[]" min="0.01" step="0.01" required></td>' +
            '<td><button class="btn btn-light border text-danger" type="button" aria-label="Hapus produk"><i class="bi bi-trash"></i></button></td>';
        row.querySelector('button').addEventListener('click', function () { row.remove(); });
        body.appendChild(row);
    }
    add.addEventListener('click', addRow);
    addRow();
})();
JS;
$page_scripts = str_replace('__PRODUCT_OPTIONS__', json_encode($productOptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), $page_scripts);
require __DIR__ . '/includes/footer.php';
