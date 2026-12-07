<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('inventory.read');

$scan = trim((string) query('scan', ''));
$product = null;
$stocks = [];
$lots = [];
if ($scan !== '') {
    $stmt = $pdo->prepare(
        'SELECT id, kode, barcode, nama, satuan, harga_beli, harga_jual
         FROM produk WHERE (barcode = ? OR kode = ?) AND aktif = 1 AND deleted_at IS NULL LIMIT 1'
    );
    $stmt->execute([$scan, $scan]);
    $product = $stmt->fetch() ?: null;
    if ($product) {
        $stmt = $pdo->prepare(
            'SELECT g.kode, g.nama, COALESCE(s.qty, 0) AS qty
             FROM gudang g LEFT JOIN stok_gudang s ON s.gudang_id = g.id AND s.produk_id = ?
             WHERE g.aktif = 1 ORDER BY g.is_default DESC, g.nama'
        );
        $stmt->execute([(int) $product['id']]);
        $stocks = $stmt->fetchAll();
        $stmt = $pdo->prepare(
            'SELECT lot_code, expiry_date, qty FROM inventory_lots
             WHERE produk_id = ? AND qty > 0
             ORDER BY expiry_date IS NULL, expiry_date'
        );
        $stmt->execute([(int) $product['id']]);
        $lots = $stmt->fetchAll();
    }
}
$page_title = 'Pencarian Barcode';
$active = 'barcode';
require __DIR__ . '/includes/header.php';
?>

<div class="page-heading"><div><div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Inventory <i class="bi bi-chevron-right"></i> Barcode</div><h1>Pencarian Barcode</h1><p>Gunakan scanner sebagai input keyboard untuk mencari produk berdasarkan barcode atau kode material.</p></div></div>
<div class="card mb-4"><div class="card-body"><form method="get" class="row g-2 align-items-end"><div class="col-md-9"><label class="form-label" for="barcodeScan">Barcode / Kode Produk</label><input class="form-control form-control-lg" id="barcodeScan" name="scan" value="<?= e($scan) ?>" placeholder="Pindai barcode lalu tekan Enter" autofocus autocomplete="off"></div><div class="col-md-3"><button class="btn btn-primary btn-lg w-100" type="submit"><i class="bi bi-upc-scan me-1"></i> Cari Produk</button></div></form></div></div>
<?php if ($scan !== '' && !$product): ?>
    <div class="alert alert-warning">Produk dengan barcode atau kode <strong><?= e($scan) ?></strong> tidak ditemukan.</div>
<?php elseif ($product): ?>
    <div class="card mb-4"><div class="card-header"><h6><i class="bi bi-box-seam me-1 text-primary"></i> Hasil Pemindaian</h6></div><div class="card-body"><div class="row g-3"><div class="col-md-6"><div class="cell-sub">NAMA PRODUK</div><div class="h5"><?= e($product['nama']) ?></div><div class="cell-sub">Kode <?= e($product['kode']) ?> · Barcode <?= e($product['barcode'] ?: '-') ?></div></div><div class="col-md-3"><div class="cell-sub">SATUAN</div><div class="fw-semibold"><?= e($product['satuan']) ?></div></div><div class="col-md-3"><div class="cell-sub">HARGA JUAL</div><div class="fw-semibold money"><?= rupiah($product['harga_jual']) ?></div></div></div><hr><h6>Saldo per Gudang</h6><div class="row g-3"><?php foreach ($stocks as $stock): ?><div class="col-md-4"><div class="stat-card"><div class="stat-icon blue"><i class="bi bi-building"></i></div><div><div class="stat-label"><?= e($stock['nama']) ?></div><div class="stat-value"><?= format_qty($stock['qty']) ?> <span class="fs-6 text-muted"><?= e($product['satuan']) ?></span></div><div class="stat-hint mono"><?= e($stock['kode']) ?></div></div></div></div><?php endforeach; ?></div></div></div>
    <?php if ($lots): ?><div class="card"><div class="card-header"><h6><i class="bi bi-upc-scan me-1 text-primary"></i> Batch yang Dapat Ditelusuri</h6></div><div class="card-body"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Kode Batch</th><th>Kedaluwarsa</th><th class="text-end">Qty</th></tr></thead><tbody><?php foreach ($lots as $lot): ?><tr><td class="mono"><?= e($lot['lot_code']) ?></td><td><?= e(tanggal_id($lot['expiry_date'])) ?></td><td class="text-end money"><?= format_qty($lot['qty']) ?> <?= e($product['satuan']) ?></td></tr><?php endforeach; ?></tbody></table></div></div></div><?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
