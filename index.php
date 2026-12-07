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
$nilaiStok   = (float) $pdo->query('SELECT COALESCE(SUM(stok * harga_beli), 0) FROM produk WHERE deleted_at IS NULL AND aktif = 1')->fetchColumn();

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

$currentMonth = new DateTimeImmutable('first day of this month');
$firstChartMonth = $currentMonth->modify('-5 months');
$chartEnd = $currentMonth->modify('+1 month');
$chartStartDate = $firstChartMonth->format('Y-m-01');
$chartEndDate = $chartEnd->format('Y-m-01');
$chartMonths = [];
$chartLabels = [];
for ($offset = 0; $offset < 6; $offset++) {
    $month = $firstChartMonth->modify('+' . $offset . ' months');
    $key = $month->format('Y-m');
    $chartMonths[$key] = ['sales' => 0.0, 'purchases' => 0.0];
    $chartLabels[] = $month->format('m/Y');
}

$salesTrend = $pdo->prepare(
    "SELECT DATE_FORMAT(delivered_at, '%Y-%m') AS month_key, COALESCE(SUM(total), 0) AS total
     FROM penjualan
     WHERE status = 'Delivered' AND delivered_at >= ? AND delivered_at < ?
     GROUP BY month_key"
);
$salesTrend->execute([$chartStartDate, $chartEndDate]);
foreach ($salesTrend->fetchAll() as $row) {
    if (isset($chartMonths[$row['month_key']])) {
        $chartMonths[$row['month_key']]['sales'] = (float) $row['total'];
    }
}

$purchaseTrend = $pdo->prepare(
    "SELECT DATE_FORMAT(received_at, '%Y-%m') AS month_key, COALESCE(SUM(total), 0) AS total
     FROM pembelian
     WHERE status = 'Completed' AND received_at >= ? AND received_at < ?
     GROUP BY month_key"
);
$purchaseTrend->execute([$chartStartDate, $chartEndDate]);
foreach ($purchaseTrend->fetchAll() as $row) {
    if (isset($chartMonths[$row['month_key']])) {
        $chartMonths[$row['month_key']]['purchases'] = (float) $row['total'];
    }
}

$chartDataJson = json_encode([
    'labels' => $chartLabels,
    'sales' => array_column($chartMonths, 'sales'),
    'purchases' => array_column($chartMonths, 'purchases'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);

$page_chart = true;
$page_scripts = <<<'JS'
(() => {
    const canvas = document.getElementById('operationalTrendChart');
    if (!canvas) return;
    if (typeof Chart === 'undefined') {
        canvas.closest('.dashboard-chart-area').innerHTML =
            '<div class="text-muted small py-5 text-center">Grafik tidak dapat dimuat. Periksa koneksi ke CDN.</div>';
        return;
    }

    const trend = __CHART_DATA__;
    const currency = new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0
    });

    new Chart(canvas, {
        type: 'line',
        data: {
            labels: trend.labels,
            datasets: [
                {
                    label: 'Penjualan',
                    data: trend.sales,
                    borderColor: '#168b6b',
                    backgroundColor: 'rgba(22, 139, 107, 0.12)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 3,
                    pointHoverRadius: 5
                },
                {
                    label: 'Pembelian',
                    data: trend.purchases,
                    borderColor: '#4b83df',
                    backgroundColor: 'rgba(75, 131, 223, 0.08)',
                    fill: false,
                    tension: 0.35,
                    pointRadius: 3,
                    pointHoverRadius: 5
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
                tooltip: { callbacks: { label: item => `${item.dataset.label}: ${currency.format(item.raw)}` } }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(111, 125, 117, 0.12)' },
                    ticks: {
                        callback: value => new Intl.NumberFormat('id-ID', {
                            notation: 'compact',
                            maximumFractionDigits: 1
                        }).format(value)
                    }
                },
                x: { grid: { display: false } }
            }
        }
    });
})();
JS;
$page_scripts = str_replace('__CHART_DATA__', $chartDataJson, $page_scripts);

$page_title    = 'Dashboard';
$page_subtitle = 'Ringkasan operasional ' . company_profile()['nama_perusahaan'];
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
    <div class="col-6 col-xl-3 dashboard-stat-low-stock">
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
        <a href="pembayaran.php?tipe=piutang" class="stat-card text-decoration-none h-100">
            <div class="stat-icon green"><i class="bi bi-arrow-down-left"></i></div>
            <div>
                <div class="stat-label">Piutang Usaha</div>
                <div class="stat-value"><?= rupiah($totalPiutang) ?></div>
                <div class="stat-hint"><?= $piutangJatuhTempo ?> dokumen jatuh tempo</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-xl-3">
        <a href="pembayaran.php?tipe=utang" class="stat-card text-decoration-none h-100">
            <div class="stat-icon amber"><i class="bi bi-arrow-up-right"></i></div>
            <div>
                <div class="stat-label">Utang Usaha</div>
                <div class="stat-value"><?= rupiah($totalUtang) ?></div>
                <div class="stat-hint"><?= $utangJatuhTempo ?> dokumen jatuh tempo</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-xl-3">
        <a href="pembelian.php" class="stat-card text-decoration-none h-100">
            <div class="stat-icon blue"><i class="bi bi-truck"></i></div>
            <div>
                <div class="stat-label">PO Terbuka</div>
                <div class="stat-value"><?= number_format($poDraft + $poPartial, 0, ',', '.') ?></div>
                <div class="stat-hint"><?= $poPartial ?> menunggu sisa kirim</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-xl-3">
        <a href="penjualan.php" class="stat-card text-decoration-none h-100">
            <div class="stat-icon violet"><i class="bi bi-receipt"></i></div>
            <div>
                <div class="stat-label">SO Draft</div>
                <div class="stat-value"><?= number_format($soDraft, 0, ',', '.') ?></div>
                <div class="stat-hint">Belum diproses kirim</div>
            </div>
        </a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h6><i class="bi bi-graph-up-arrow me-1 text-primary"></i> Tren Penjualan &amp; Pembelian</h6>
                <span class="ms-auto text-muted small">6 bulan terakhir</span>
            </div>
            <div class="card-body">
                <div class="dashboard-chart-area">
                    <canvas id="operationalTrendChart" role="img"
                            aria-label="Grafik penjualan dan pembelian bulanan selama enam bulan terakhir">
                        Grafik tren penjualan dan pembelian.
                    </canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-arrow-left-right me-1 text-primary"></i> Mutasi Stok Terakhir</h6>
                <a href="kartu_stok.php" class="ms-auto btn btn-sm btn-light border">Lihat semua</a>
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
                <a href="stock_opname.php" class="ms-auto btn btn-sm btn-light border">Opname</a>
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
                <a href="produk.php" class="btn btn-light border w-100 mt-3">Kelola produk</a>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-cart-plus me-1 text-primary"></i> Purchase Order Terbaru</h6>
                <a href="pembelian.php" class="ms-auto btn btn-sm btn-light border">Buka</a>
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
                <a href="penjualan.php" class="ms-auto btn btn-sm btn-light border">Buka</a>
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
