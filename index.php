<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();

$totalPenjualanBulan = (float) $pdo->query(
    "SELECT COALESCE(SUM(total), 0)
     FROM penjualan
     WHERE status = 'Delivered'
       AND DATE(delivered_at) >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"
)->fetchColumn();

$totalPembelian = (float) $pdo->query(
    "SELECT COALESCE(SUM(total), 0)
     FROM pembelian
     WHERE status = 'Completed'"
)->fetchColumn();

$totalPembelianBulan = (float) $pdo->query(
    "SELECT COALESCE(SUM(total), 0)
     FROM pembelian
     WHERE status = 'Completed'
       AND DATE(received_at) >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"
)->fetchColumn();

$totalProduk = (int) $pdo->query('SELECT COUNT(*) FROM produk WHERE deleted_at IS NULL AND aktif = 1')->fetchColumn();
$nilaiStok   = (float) $pdo->query(
    'SELECT COALESCE(SUM(l.qty_sisa * l.harga_satuan), 0)
     FROM stok_layer l
     JOIN produk p ON p.id = l.produk_id
     WHERE p.deleted_at IS NULL AND p.aktif = 1'
)->fetchColumn();

$layerMismatch = (int) $pdo->query(
    'SELECT COUNT(*)
     FROM produk p
     LEFT JOIN (
        SELECT produk_id, SUM(qty_sisa) AS qty_layer
        FROM stok_layer
        GROUP BY produk_id
     ) l ON l.produk_id = p.id
     WHERE p.deleted_at IS NULL AND p.aktif = 1
       AND ABS(p.stok - COALESCE(l.qty_layer, 0)) > 0.0001'
)->fetchColumn();

$stokMenipisCount = (int) $pdo->query(
    'SELECT COUNT(*) FROM produk WHERE deleted_at IS NULL AND aktif = 1 AND stok <= stok_minimum'
)->fetchColumn();

$stokMenipis = $pdo->query(
    'SELECT * FROM produk
     WHERE deleted_at IS NULL AND aktif = 1 AND stok <= stok_minimum
     ORDER BY (stok - stok_minimum) ASC, nama ASC
     LIMIT 5'
)->fetchAll();

$poDraft = (int) $pdo->query("SELECT COUNT(*) FROM pembelian WHERE status = 'Draft'")->fetchColumn();
$poPartial = (int) $pdo->query("SELECT COUNT(*) FROM pembelian WHERE status = 'Partially Received'")->fetchColumn();
$soDraft = (int) $pdo->query("SELECT COUNT(*) FROM penjualan WHERE status = 'Draft'")->fetchColumn();

$totalPiutang = (float) $pdo->query(
    "SELECT COALESCE(SUM(total - total_dibayar), 0) FROM penjualan
     WHERE status = 'Delivered' AND status_bayar <> 'Lunas'"
)->fetchColumn();
$totalUtang = (float) $pdo->query(
    "SELECT COALESCE(SUM(total - total_dibayar), 0) FROM pembelian
     WHERE status = 'Completed' AND status_bayar <> 'Lunas'"
)->fetchColumn();
$piutangJatuhTempo = (int) $pdo->query(
    "SELECT COUNT(*) FROM penjualan
     WHERE status = 'Delivered' AND status_bayar <> 'Lunas'
       AND jatuh_tempo IS NOT NULL AND jatuh_tempo < CURDATE()"
)->fetchColumn();
$utangJatuhTempo = (int) $pdo->query(
    "SELECT COUNT(*) FROM pembelian
     WHERE status = 'Completed' AND status_bayar <> 'Lunas'
       AND jatuh_tempo IS NOT NULL AND jatuh_tempo < CURDATE()"
)->fetchColumn();

$mutasiTerakhir = $pdo->query(
    'SELECT m.*, p.kode, p.nama, p.satuan
     FROM mutasi_stok m
     JOIN produk p ON p.id = m.produk_id
     WHERE p.deleted_at IS NULL
     ORDER BY m.tanggal DESC, m.id DESC
     LIMIT 8'
)->fetchAll();

$poTerbaru = $pdo->query(
    'SELECT p.*, m.nama AS supplier_nama
     FROM pembelian p
     JOIN mitra m ON m.id = p.supplier_id
     ORDER BY p.id DESC
     LIMIT 5'
)->fetchAll();

$soTerbaru = $pdo->query(
    'SELECT p.*, m.nama AS customer_nama
     FROM penjualan p
     JOIN mitra m ON m.id = p.customer_id
     ORDER BY p.id DESC
     LIMIT 5'
)->fetchAll();

$page_title    = 'Dashboard';
$page_subtitle = 'Ringkasan operasional ' . APP_COMPANY;
$active        = 'dashboard';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-grid-1x2"></i> Dashboard <span class="crumb-sep">/</span> Ringkasan</div>
        <h1>Ringkasan operasional</h1>
        <p>Selamat datang kembali, <?= e(auth_user()['nama']) ?>. Pantau arus penjualan, pembelian, dan kesehatan stok hari ini.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if (can('purchasing.create')): ?>
            <a href="pembelian.php?mode=create" class="btn btn-primary">
                <i class="bi bi-plus-lg me-1"></i> Buat PO
            </a>
        <?php endif; ?>
        <?php if (can('sales.create')): ?>
            <a href="penjualan.php?mode=create" class="btn btn-soft">
                <i class="bi bi-plus-lg me-1"></i> Buat SO
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($stokMenipisCount > 0): ?>
    <div class="alert alert-warning border-0 shadow-sm d-flex align-items-start gap-3" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
        <div class="flex-grow-1">
            <strong>Peringatan stok menipis.</strong>
            <?= number_format($stokMenipisCount, 0, ',', '.') ?> produk berada pada atau di bawah batas stok minimumnya.
            <a href="produk.php" class="alert-link">Kelola produk</a>
        </div>
    </div>
<?php endif; ?>

<?php if ($layerMismatch > 0): ?>
    <div class="alert alert-danger border-0 shadow-sm d-flex align-items-start gap-3" role="alert">
        <i class="bi bi-exclamation-octagon-fill fs-5"></i>
        <div class="flex-grow-1">
            <strong>Layer FIFO tidak seimbang.</strong>
            <?= number_format($layerMismatch, 0, ',', '.') ?> produk memiliki total qty layer yang berbeda dari stok sistem.
            <a href="laporan_persediaan.php" class="alert-link">Periksa nilai persediaan</a>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-cash-coin"></i></div>
            <div>
                <div class="stat-label">Total Penjualan</div>
                <div class="stat-value"><?= rupiah($totalPenjualanBulan) ?></div>
                <div class="stat-hint">
                    Bulan ini &middot;
                    <?= number_format($soDraft, 0, ',', '.') ?> SO draft
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-cart-check"></i></div>
            <div>
                <div class="stat-label">Total Pembelian</div>
                <div class="stat-value"><?= rupiah($totalPembelian) ?></div>
                <div class="stat-hint">
                    Bulan ini <?= rupiah($totalPembelianBulan) ?> &middot;
                    <?= number_format($poDraft + $poPartial, 0, ',', '.') ?> PO terbuka
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon violet"><i class="bi bi-box-seam"></i></div>
            <div>
                <div class="stat-label">Jumlah Produk</div>
                <div class="stat-value"><?= number_format($totalProduk, 0, ',', '.') ?></div>
                <div class="stat-hint">Nilai persediaan <?= rupiah($nilaiStok) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-exclamation-triangle"></i></div>
            <div>
                <div class="stat-label">Stok Menipis</div>
                <div class="stat-value"><?= number_format($stokMenipisCount, 0, ',', '.') ?></div>
                <div class="stat-hint">Ambang stok minimum per produk</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <?php $linkPiutang = can('finance.payment.customer'); ?>
        <?php if ($linkPiutang): ?><a href="pembayaran.php?tipe=piutang" class="stat-card text-decoration-none h-100"><?php else: ?><div class="stat-card h-100"><?php endif; ?>
            <div class="stat-icon green"><i class="bi bi-arrow-down-left"></i></div>
            <div>
                <div class="stat-label">Piutang Usaha</div>
                <div class="stat-value"><?= rupiah($totalPiutang) ?></div>
                <div class="stat-hint"><?= $piutangJatuhTempo ?> dokumen jatuh tempo</div>
            </div>
        <?php if ($linkPiutang): ?></a><?php else: ?></div><?php endif; ?>
    </div>
    <div class="col-6 col-xl-3">
        <?php $linkUtang = can('finance.payment.supplier'); ?>
        <?php if ($linkUtang): ?><a href="pembayaran.php?tipe=utang" class="stat-card text-decoration-none h-100"><?php else: ?><div class="stat-card h-100"><?php endif; ?>
            <div class="stat-icon amber"><i class="bi bi-arrow-up-right"></i></div>
            <div>
                <div class="stat-label">Utang Usaha</div>
                <div class="stat-value"><?= rupiah($totalUtang) ?></div>
                <div class="stat-hint"><?= $utangJatuhTempo ?> dokumen jatuh tempo</div>
            </div>
        <?php if ($linkUtang): ?></a><?php else: ?></div><?php endif; ?>
    </div>
    <div class="col-6 col-xl-3">
        <?php $linkPo = can('purchasing.read'); ?>
        <?php if ($linkPo): ?><a href="pembelian.php" class="stat-card text-decoration-none h-100"><?php else: ?><div class="stat-card h-100"><?php endif; ?>
            <div class="stat-icon blue"><i class="bi bi-truck"></i></div>
            <div>
                <div class="stat-label">PO Terbuka</div>
                <div class="stat-value"><?= number_format($poDraft + $poPartial, 0, ',', '.') ?></div>
                <div class="stat-hint"><?= $poPartial ?> menunggu sisa kirim</div>
            </div>
        <?php if ($linkPo): ?></a><?php else: ?></div><?php endif; ?>
    </div>
    <div class="col-6 col-xl-3">
        <?php $linkSo = can('sales.read'); ?>
        <?php if ($linkSo): ?><a href="penjualan.php" class="stat-card text-decoration-none h-100"><?php else: ?><div class="stat-card h-100"><?php endif; ?>
            <div class="stat-icon violet"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="stat-label">SO Draft</div>
                <div class="stat-value"><?= number_format($soDraft, 0, ',', '.') ?></div>
                <div class="stat-hint">Belum diproses kirim</div>
            </div>
        <?php if ($linkSo): ?></a><?php else: ?></div><?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-arrow-left-right me-1 text-primary"></i> Mutasi Stok Terakhir</h6>
                <?php if (can('inventory.read')): ?>
                    <a href="kartu_stok.php" class="ms-auto btn btn-sm btn-light border">Lihat semua</a>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Produk</th>
                            <th>Referensi</th>
                            <th class="text-end">Masuk</th>
                            <th class="text-end">Keluar</th>
                            <th class="text-end">Stok</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$mutasiTerakhir): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada mutasi stok.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($mutasiTerakhir as $m): ?>
                            <tr>
                                <td class="text-muted" style="font-size:12px" data-order="<?= e($m['tanggal']) ?>"><?= e(datetime_id($m['tanggal'])) ?></td>
                                <td>
                                    <div class="cell-title"><?= e($m['nama']) ?></div>
                                    <div class="cell-sub mono"><?= e($m['kode']) ?></div>
                                </td>
                                <td><span class="mono"><?= e($m['ref_no'] ?: '-') ?></span></td>
                                <td class="text-end money text-success"><?= (float) $m['qty_masuk'] > 0 ? '+' . format_qty($m['qty_masuk']) : '-' ?></td>
                                <td class="text-end money text-danger"><?= (float) $m['qty_keluar'] > 0 ? '-' . format_qty($m['qty_keluar']) : '-' ?></td>
                                <td class="text-end money fw-semibold"><?= format_qty($m['stok_akhir']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-exclamation-triangle me-1 text-warning"></i> Peringatan Stok Menipis</h6>
                <?php if (can('inventory.opname')): ?>
                    <a href="stock_opname.php" class="ms-auto btn btn-sm btn-light border">Opname</a>
                <?php endif; ?>
            </div>
            <div class="card-body pt-2">
                <?php if (!$stokMenipis): ?>
                    <div class="empty-state py-4">
                        <i class="bi bi-check2-circle"></i>
                        <div>Semua stok dalam kondisi aman.</div>
                    </div>
                <?php endif; ?>
                <?php foreach ($stokMenipis as $p): ?>
                    <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
                        <div>
                            <div class="fw-semibold"><?= e($p['nama']) ?></div>
                            <div class="cell-sub mono"><?= e($p['kode']) ?> &middot; <?= e($p['satuan']) ?></div>
                        </div>
                        <span class="badge rounded-pill <?= (float) $p['stok'] <= 0 ? 'bg-danger-subtle text-danger-emphasis border border-danger-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' ?>">
                            <?= format_qty($p['stok']) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
                <?php if (can('master.produk.manage')): ?>
                    <a href="produk.php" class="btn btn-light border w-100 mt-3">Kelola produk</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-cart-plus me-1 text-primary"></i> Purchase Order Terbaru</h6>
                <?php if (can('purchasing.read')): ?>
                    <a href="pembelian.php" class="ms-auto btn btn-sm btn-light border">Buka</a>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>No. PO</th><th>Supplier</th><th>Status</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                        <?php if (!$poTerbaru): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">Belum ada PO.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($poTerbaru as $po): ?>
                            <tr>
                                <td class="mono"><?= e($po['no_po']) ?></td>
                                <td><?= e($po['supplier_nama']) ?></td>
                                <td><?= status_badge($po['status']) ?></td>
                                <td class="text-end money"><?= rupiah($po['total']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-receipt me-1 text-primary"></i> Sales Order Terbaru</h6>
                <?php if (can('sales.read')): ?>
                    <a href="penjualan.php" class="ms-auto btn btn-sm btn-light border">Buka</a>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>No. SO</th><th>Customer</th><th>Status</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                        <?php if (!$soTerbaru): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">Belum ada SO.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($soTerbaru as $so): ?>
                            <tr>
                                <td class="mono"><?= e($so['no_so']) ?></td>
                                <td><?= e($so['customer_nama']) ?></td>
                                <td><?= status_badge($so['status']) ?></td>
                                <td class="text-end money"><?= rupiah($so['total']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
