<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('inventory.read');

$produkId = (int) query('produk', 0);

$rows = $pdo->query(
    "SELECT p.id, p.kode, p.nama, p.satuan, p.stok, p.harga_beli,
            COALESCE(SUM(l.qty_sisa), 0) AS qty_layer,
            COALESCE(SUM(l.qty_sisa * l.harga_satuan), 0) AS nilai_fifo,
            MIN(CASE WHEN l.qty_sisa > 0 THEN l.tanggal END) AS layer_tertua
     FROM produk p
     LEFT JOIN stok_layer l ON l.produk_id = p.id
     WHERE p.deleted_at IS NULL
     GROUP BY p.id
     ORDER BY p.nama"
)->fetchAll();

$totalNilai = 0.0;
$selisihCount = 0;
foreach ($rows as $row) {
    $totalNilai += (float) $row['nilai_fifo'];
    if (abs((float) $row['stok'] - (float) $row['qty_layer']) > 0.0001) {
        $selisihCount++;
    }
}

$hpp90 = (float) $pdo->query(
    "SELECT COALESCE(SUM(d.qty * d.hpp), 0)
     FROM penjualan pn
     JOIN penjualan_detail d ON d.penjualan_id = pn.id
     WHERE pn.status = 'Delivered' AND DATE(pn.delivered_at) >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)"
)->fetchColumn();
$returHpp90 = (float) $pdo->query(
    "SELECT COALESCE(SUM(d.qty * d.hpp), 0)
     FROM retur_penjualan r
     JOIN retur_penjualan_detail d ON d.retur_id = r.id
     WHERE r.status = 'Completed' AND r.tanggal >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)"
)->fetchColumn();
$hpp90 -= $returHpp90;
$turnover90 = $totalNilai > 0 ? $hpp90 / $totalNilai : 0.0;

$slowMoving = $pdo->query(
    "SELECT p.id, p.kode, p.nama, p.satuan, p.stok, MAX(m.tanggal) AS last_out
     FROM produk p
     LEFT JOIN mutasi_stok m ON m.produk_id = p.id AND m.qty_keluar > 0
     WHERE p.deleted_at IS NULL AND p.aktif = 1 AND p.stok > 0
     GROUP BY p.id, p.kode, p.nama, p.satuan, p.stok
     HAVING last_out IS NULL OR last_out < DATE_SUB(NOW(), INTERVAL 90 DAY)
     ORDER BY last_out ASC, p.nama ASC
     LIMIT 20"
)->fetchAll();

if (query('export') === 'csv') {
    $filename = 'nilai_persediaan_fifo_' . date('Ymd') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['NILAI PERSEDIAAN FIFO', APP_COMPANY]);
    fputcsv($output, ['Tanggal', date('Y-m-d')]);
    fputcsv($output, ['Total Nilai FIFO', number_format($totalNilai, 2, '.', '')]);
    fputcsv($output, ['Produk Selisih Layer', $selisihCount]);
    fputcsv($output, ['HPP 90 Hari', number_format($hpp90, 2, '.', '')]);
    fputcsv($output, ['Perputaran 90 Hari', number_format($turnover90, 4, '.', '')]);
    fputcsv($output, []);
    fputcsv($output, ['Kode', 'Produk', 'Satuan', 'Stok Sistem', 'Qty Layer', 'Selisih', 'Nilai FIFO', 'Rata-rata', 'Layer Tertua']);
    foreach ($rows as $row) {
        $qtyLayer = (float) $row['qty_layer'];
        fputcsv($output, [
            $row['kode'], $row['nama'], $row['satuan'],
            number_format((float) $row['stok'], 2, '.', ''),
            number_format($qtyLayer, 2, '.', ''),
            number_format((float) $row['stok'] - $qtyLayer, 2, '.', ''),
            number_format((float) $row['nilai_fifo'], 2, '.', ''),
            number_format($qtyLayer > 0 ? (float) $row['nilai_fifo'] / $qtyLayer : 0, 2, '.', ''),
            $row['layer_tertua'],
        ]);
    }

    fputcsv($output, []);
    fputcsv($output, ['SLOW MOVING (> 90 HARI TANPA STOK KELUAR)']);
    fputcsv($output, ['Kode', 'Produk', 'Satuan', 'Stok', 'Keluar Terakhir']);
    foreach ($slowMoving as $row) {
        fputcsv($output, [$row['kode'], $row['nama'], $row['satuan'], number_format((float) $row['stok'], 2, '.', ''), $row['last_out'] ?: 'Belum pernah']);
    }

    fclose($output);
    exit;
}

$layers = [];
$selected = null;
if ($produkId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM produk WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([$produkId]);
    $selected = $stmt->fetch();

    if ($selected) {
        $stmt = $pdo->prepare(
            'SELECT * FROM stok_layer WHERE produk_id = ? AND qty_sisa > 0 ORDER BY tanggal ASC, id ASC'
        );
        $stmt->execute([$produkId]);
        $layers = $stmt->fetchAll();
    }
}

$page_title = 'Nilai Persediaan FIFO';
$active     = 'laporan_persediaan';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Inventori <i class="bi bi-chevron-right"></i> Nilai Persediaan</div>
        <h1>Nilai Persediaan FIFO</h1>
        <p>Nilai persediaan dihitung dari sisa layer FIFO, bukan dari harga beli master produk.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-light border" type="button" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print / PDF
        </button>
        <a class="btn btn-light border" href="laporan_persediaan.php?export=csv">
            <i class="bi bi-file-earmark-excel me-1"></i> Export CSV
        </a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-boxes"></i></div>
            <div>
                <div class="stat-label">Total Nilai FIFO</div>
                <div class="stat-value"><?= rupiah($totalNilai) ?></div>
                <div class="stat-hint"><?= count($rows) ?> produk aktif</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon <?= $selisihCount > 0 ? 'red' : 'green' ?>"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="stat-label">Konsistensi Layer</div>
                <div class="stat-value"><?= $selisihCount > 0 ? $selisihCount . ' selisih' : 'Sesuai' ?></div>
                <div class="stat-hint">Stok sistem vs total layer</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-arrow-repeat"></i></div>
            <div>
                <div class="stat-label">Perputaran 90 Hari</div>
                <div class="stat-value"><?= number_format($turnover90, 2, ',', '.') ?>x</div>
                <div class="stat-hint">HPP 90 hari / nilai FIFO</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon red"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="stat-label">Slow Moving</div>
                <div class="stat-value"><?= number_format(count($slowMoving), 0, ',', '.') ?></div>
                <div class="stat-hint">&gt; 90 hari tanpa keluar</div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h6><i class="bi bi-table me-1 text-primary"></i> Ringkasan per Produk</h6>
        <span class="sub"><?= count($rows) ?> produk</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th class="text-end">Stok Sistem</th>
                        <th class="text-end">Qty Layer</th>
                        <th class="text-end">Nilai FIFO</th>
                        <th class="text-end">Rata-rata</th>
                        <th>Layer Tertua</th>
                        <th class="text-end no-sort">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $qtyLayer = (float) $row['qty_layer'];
                        $avg = $qtyLayer > 0 ? (float) $row['nilai_fifo'] / $qtyLayer : 0.0;
                        $cocok = abs((float) $row['stok'] - $qtyLayer) <= 0.0001;
                        ?>
                        <tr>
                            <td>
                                <div class="cell-title"><?= e($row['nama']) ?></div>
                                <div class="cell-sub mono"><?= e($row['kode']) ?> · <?= e($row['satuan']) ?></div>
                            </td>
                            <td class="text-end"><?= format_qty($row['stok']) ?></td>
                            <td class="text-end <?= $cocok ? '' : 'text-danger fw-semibold' ?>"><?= format_qty($row['qty_layer']) ?></td>
                            <td class="text-end money fw-semibold"><?= rupiah($row['nilai_fifo']) ?></td>
                            <td class="text-end money"><?= rupiah($avg) ?></td>
                            <td class="muted" style="font-size:12.5px">
                                <?= $row['layer_tertua'] ? e(datetime_id($row['layer_tertua'])) : '-' ?>
                            </td>
                            <td class="text-end">
                                <a href="laporan_persediaan.php?produk=<?= (int) $row['id'] ?>" class="btn btn-sm btn-light border">
                                    <i class="bi bi-layers me-1"></i> Layer
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="3" class="text-end">Total nilai persediaan</td>
                        <td class="text-end money"><?= rupiah($totalNilai) ?></td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h6><i class="bi bi-hourglass-split me-1 text-primary"></i> Slow Moving</h6>
        <span class="sub">Tidak ada stok keluar &gt; 90 hari</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th class="text-end">Stok</th>
                        <th>Keluar Terakhir</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$slowMoving): ?>
                        <tr><td colspan="3" class="text-center text-muted py-4">Semua produk bergerak dalam 90 hari terakhir.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($slowMoving as $row): ?>
                        <tr>
                            <td>
                                <div class="cell-title"><?= e($row['nama']) ?></div>
                                <div class="cell-sub mono"><?= e($row['kode']) ?> · <?= e($row['satuan']) ?></div>
                            </td>
                            <td class="text-end"><?= format_qty($row['stok']) ?></td>
                            <td><?= $row['last_out'] ? e(datetime_id($row['last_out'])) : 'Belum pernah keluar' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($selected): ?>
    <div class="card">
        <div class="card-header">
            <h6><i class="bi bi-layers me-1 text-primary"></i> Layer FIFO: <?= e($selected['nama']) ?></h6>
            <span class="sub"><?= count($layers) ?> layer tersisa</span>
            <a href="laporan_persediaan.php" class="ms-auto btn btn-sm btn-light border no-print">Tutup</a>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Tanggal Masuk</th>
                            <th>Referensi</th>
                            <th class="text-end">Qty Masuk</th>
                            <th class="text-end">Qty Sisa</th>
                            <th class="text-end">Harga Satuan</th>
                            <th class="text-end">Nilai Sisa</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$layers): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada layer tersisa.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($layers as $layer): ?>
                            <tr>
                                <td><?= e(datetime_id($layer['tanggal'])) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($layer['ref_no'] ?: '-') ?></div>
                                    <div class="cell-sub mono"><?= e($layer['ref_type']) ?><?= $layer['ref_id'] ? ' #' . (int) $layer['ref_id'] : '' ?></div>
                                </td>
                                <td class="text-end"><?= format_qty($layer['qty_masuk']) ?></td>
                                <td class="text-end fw-semibold"><?= format_qty($layer['qty_sisa']) ?></td>
                                <td class="text-end money"><?= rupiah($layer['harga_satuan']) ?></td>
                                <td class="text-end money"><?= rupiah((float) $layer['qty_sisa'] * (float) $layer['harga_satuan']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
