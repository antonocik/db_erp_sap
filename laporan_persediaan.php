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
    <button class="btn btn-light border" type="button" onclick="window.print()">
        <i class="bi bi-printer me-1"></i> Print / PDF
    </button>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-boxes"></i></div>
            <div>
                <div class="stat-label">Total Nilai FIFO</div>
                <div class="stat-value"><?= rupiah($totalNilai) ?></div>
                <div class="stat-hint"><?= count($rows) ?> produk aktif</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon <?= $selisihCount > 0 ? 'red' : 'green' ?>"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="stat-label">Konsistensi Layer</div>
                <div class="stat-value"><?= $selisihCount > 0 ? $selisihCount . ' selisih' : 'Sesuai' ?></div>
                <div class="stat-hint">Stok sistem vs total layer</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-layers"></i></div>
            <div>
                <div class="stat-label">Metode HPP</div>
                <div class="stat-value">FIFO</div>
                <div class="stat-hint">First In, First Out</div>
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
