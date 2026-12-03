<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('finance.read');

function valid_date_ppn(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

$dari   = (string) query('dari', date('Y-m-01'));
$sampai = (string) query('sampai', date('Y-m-d'));

if (!valid_date_ppn($dari)) {
    $dari = date('Y-m-01');
}
if (!valid_date_ppn($sampai)) {
    $sampai = date('Y-m-d');
}
if ($dari > $sampai) {
    [$dari, $sampai] = [$sampai, $dari];
}

$stmt = $pdo->prepare(
    "SELECT p.id, p.no_so, p.invoice_no, p.tanggal, p.no_faktur_pajak, p.tanggal_faktur,
            COALESCE(p.tanggal_faktur, DATE(p.delivered_at), p.tanggal) AS tanggal_pajak,
            m.nama AS mitra_nama, p.dpp, p.ppn_tarif, p.ppn_nominal, p.total
     FROM penjualan p
     JOIN mitra m ON m.id = p.customer_id
     WHERE p.status = 'Delivered'
       AND COALESCE(p.tanggal_faktur, DATE(p.delivered_at), p.tanggal) BETWEEN ? AND ?
       AND p.ppn_nominal > 0
     ORDER BY tanggal_pajak ASC, p.id ASC"
);
$stmt->execute([$dari, $sampai]);
$penjualan = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT p.id, p.no_po, p.tanggal, p.no_faktur_pajak, p.tanggal_faktur,
            COALESCE(p.tanggal_faktur, p.tanggal) AS tanggal_pajak,
            m.nama AS mitra_nama, p.dpp, p.ppn_tarif, p.ppn_nominal, p.total
     FROM pembelian p
     JOIN mitra m ON m.id = p.supplier_id
     WHERE p.status NOT IN ('Draft', 'Cancelled')
       AND COALESCE(p.tanggal_faktur, p.tanggal) BETWEEN ? AND ?
       AND p.ppn_nominal > 0
     ORDER BY tanggal_pajak ASC, p.id ASC"
);
$stmt->execute([$dari, $sampai]);
$pembelian = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT r.id, r.no_retur, r.tanggal, r.dpp, r.ppn_tarif, r.ppn_nominal, r.total,
            p.no_so, m.nama AS mitra_nama
     FROM retur_penjualan r
     JOIN penjualan p ON p.id = r.penjualan_id
     JOIN mitra m ON m.id = r.customer_id
     WHERE r.status = 'Completed' AND r.tanggal BETWEEN ? AND ? AND r.ppn_nominal > 0
     ORDER BY r.tanggal ASC, r.id ASC"
);
$stmt->execute([$dari, $sampai]);
$returPenjualan = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT r.id, r.no_retur, r.tanggal, r.dpp, r.ppn_tarif, r.ppn_nominal, r.total,
            p.no_po, m.nama AS mitra_nama
     FROM retur_pembelian r
     JOIN pembelian p ON p.id = r.pembelian_id
     JOIN mitra m ON m.id = r.supplier_id
     WHERE r.status = 'Completed' AND r.tanggal BETWEEN ? AND ? AND r.ppn_nominal > 0
     ORDER BY r.tanggal ASC, r.id ASC"
);
$stmt->execute([$dari, $sampai]);
$returPembelian = $stmt->fetchAll();

$sum = static function (array $rows, string $key): float {
    $total = 0.0;
    foreach ($rows as $row) {
        $total += (float) $row[$key];
    }

    return $total;
};

$ppnKeluaran = $sum($penjualan, 'ppn_nominal') - $sum($returPenjualan, 'ppn_nominal');
$ppnMasukan  = $sum($pembelian, 'ppn_nominal') - $sum($returPembelian, 'ppn_nominal');
$kurangBayar = $ppnKeluaran - $ppnMasukan;
$dppKeluaran = $sum($penjualan, 'dpp') - $sum($returPenjualan, 'dpp');
$dppMasukan  = $sum($pembelian, 'dpp') - $sum($returPembelian, 'dpp');

if (query('export') === 'csv') {
    $filename = 'ppn_' . str_replace('-', '', $dari) . '_' . str_replace('-', '', $sampai) . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, ['LAPORAN PPN', APP_COMPANY]);
    fputcsv($output, ['Periode', $dari . ' s/d ' . $sampai]);
    fputcsv($output, []);
    fputcsv($output, ['Ringkasan', 'DPP', 'PPN']);
    fputcsv($output, ['PPN Keluaran', number_format($dppKeluaran, 2, '.', ''), number_format($ppnKeluaran, 2, '.', '')]);
    fputcsv($output, ['PPN Masukan', number_format($dppMasukan, 2, '.', ''), number_format($ppnMasukan, 2, '.', '')]);
    fputcsv($output, [$kurangBayar >= 0 ? 'PPN Kurang Bayar' : 'PPN Lebih Bayar', '', number_format(abs($kurangBayar), 2, '.', '')]);
    fputcsv($output, []);
    fputcsv($output, ['PPN KELUARAN (PENJUALAN)']);
    fputcsv($output, ['Tanggal Pajak', 'No SO', 'Invoice', 'Faktur Pajak', 'Tanggal Faktur', 'Customer', 'DPP', 'Tarif', 'PPN', 'Total']);
    foreach ($penjualan as $row) {
        fputcsv($output, [
            $row['tanggal_pajak'], $row['no_so'], $row['invoice_no'], $row['no_faktur_pajak'], $row['tanggal_faktur'],
            $row['mitra_nama'], number_format((float) $row['dpp'], 2, '.', ''),
            number_format((float) $row['ppn_tarif'], 2, '.', ''), number_format((float) $row['ppn_nominal'], 2, '.', ''),
            number_format((float) $row['total'], 2, '.', ''),
        ]);
    }
    fputcsv($output, []);
    fputcsv($output, ['PPN MASUKAN (PEMBELIAN)']);
    fputcsv($output, ['Tanggal Pajak', 'No PO', 'Faktur Pajak', 'Tanggal Faktur', 'Supplier', 'DPP', 'Tarif', 'PPN', 'Total']);
    foreach ($pembelian as $row) {
        fputcsv($output, [
            $row['tanggal_pajak'], $row['no_po'], $row['no_faktur_pajak'], $row['tanggal_faktur'],
            $row['mitra_nama'], number_format((float) $row['dpp'], 2, '.', ''),
            number_format((float) $row['ppn_tarif'], 2, '.', ''), number_format((float) $row['ppn_nominal'], 2, '.', ''),
            number_format((float) $row['total'], 2, '.', ''),
        ]);
    }
    fputcsv($output, []);
    fputcsv($output, ['RETUR PENJUALAN']);
    fputcsv($output, ['Tanggal', 'No Retur', 'No SO', 'Customer', 'DPP', 'PPN']);
    foreach ($returPenjualan as $row) {
        fputcsv($output, [$row['tanggal'], $row['no_retur'], $row['no_so'], $row['mitra_nama'], number_format((float) $row['dpp'], 2, '.', ''), number_format((float) $row['ppn_nominal'], 2, '.', '')]);
    }
    fputcsv($output, []);
    fputcsv($output, ['RETUR PEMBELIAN']);
    fputcsv($output, ['Tanggal', 'No Retur', 'No PO', 'Supplier', 'DPP', 'PPN']);
    foreach ($returPembelian as $row) {
        fputcsv($output, [$row['tanggal'], $row['no_retur'], $row['no_po'], $row['mitra_nama'], number_format((float) $row['dpp'], 2, '.', ''), number_format((float) $row['ppn_nominal'], 2, '.', '')]);
    }

    fclose($output);
    exit;
}

$page_title = 'Laporan PPN';
$active     = 'laporan_ppn';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Laporan &amp; Keuangan <i class="bi bi-chevron-right"></i> PPN</div>
        <h1>Laporan PPN</h1>
        <p>Rekap PPN keluaran dari penjualan dan PPN masukan dari pembelian, sudah memperhitungkan retur selesai.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-light border" type="button" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print / PDF
        </button>
        <a class="btn btn-light border" href="laporan_ppn.php?<?= e(http_build_query(['dari' => $dari, 'sampai' => $sampai, 'export' => 'csv'])) ?>">
            <i class="bi bi-file-earmark-excel me-1"></i> Export CSV
        </a>
    </div>
</div>

<div class="card mb-3 no-print">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="dari">Dari Tanggal</label>
                <input type="date" class="form-control" id="dari" name="dari" value="<?= e($dari) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="sampai">Sampai Tanggal</label>
                <input type="date" class="form-control" id="sampai" name="sampai" value="<?= e($sampai) ?>">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Terapkan</button>
                <a href="laporan_ppn.php" class="btn btn-light border">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-arrow-up-right"></i></div>
            <div>
                <div class="stat-label">PPN Keluaran</div>
                <div class="stat-value"><?= rupiah($ppnKeluaran) ?></div>
                <div class="stat-hint">DPP <?= rupiah($dppKeluaran) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-arrow-down-left"></i></div>
            <div>
                <div class="stat-label">PPN Masukan</div>
                <div class="stat-value"><?= rupiah($ppnMasukan) ?></div>
                <div class="stat-hint">DPP <?= rupiah($dppMasukan) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon <?= $kurangBayar >= 0 ? 'amber' : 'green' ?>"><i class="bi bi-percent"></i></div>
            <div>
                <div class="stat-label"><?= $kurangBayar >= 0 ? 'PPN Kurang Bayar' : 'PPN Lebih Bayar' ?></div>
                <div class="stat-value"><?= rupiah(abs($kurangBayar)) ?></div>
                <div class="stat-hint">Keluaran - Masukan</div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h6><i class="bi bi-receipt me-1 text-primary"></i> PPN Keluaran (Penjualan)</h6>
        <span class="sub"><?= count($penjualan) ?> dokumen</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Tanggal Pajak</th>
                        <th>Dokumen</th>
                        <th>Faktur Pajak</th>
                        <th>Customer</th>
                        <th class="text-end">DPP</th>
                        <th class="text-end">Tarif</th>
                        <th class="text-end">PPN</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$penjualan): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada PPN keluaran pada periode ini. Dokumen lama yang belum memiliki nilai PPN tidak ditampilkan.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($penjualan as $row): ?>
                        <tr>
                            <td><?= e(tanggal_id($row['tanggal_pajak'])) ?></td>
                            <td>
                                <div class="cell-title mono"><?= e($row['no_so']) ?></div>
                                <div class="cell-sub mono"><?= e($row['invoice_no'] ?: '-') ?></div>
                            </td>
                            <td>
                                <div class="mono"><?= e($row['no_faktur_pajak'] ?: '-') ?></div>
                                <div class="cell-sub"><?= e($row['tanggal_faktur'] ? tanggal_id($row['tanggal_faktur']) : '-') ?></div>
                            </td>
                            <td><?= e($row['mitra_nama']) ?></td>
                            <td class="text-end money"><?= rupiah($row['dpp']) ?></td>
                            <td class="text-end"><?= e((string) (float) $row['ppn_tarif']) ?>%</td>
                            <td class="text-end money fw-semibold"><?= rupiah($row['ppn_nominal']) ?></td>
                            <td class="text-end money"><?= rupiah($row['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h6><i class="bi bi-cart-check me-1 text-primary"></i> PPN Masukan (Pembelian)</h6>
        <span class="sub"><?= count($pembelian) ?> dokumen</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Tanggal Pajak</th>
                        <th>Dokumen</th>
                        <th>Faktur Pajak</th>
                        <th>Supplier</th>
                        <th class="text-end">DPP</th>
                        <th class="text-end">Tarif</th>
                        <th class="text-end">PPN</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$pembelian): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada PPN masukan pada periode ini. Dokumen lama yang belum memiliki nilai PPN tidak ditampilkan.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($pembelian as $row): ?>
                        <tr>
                            <td><?= e(tanggal_id($row['tanggal_pajak'])) ?></td>
                            <td class="mono"><?= e($row['no_po']) ?></td>
                            <td>
                                <div class="mono"><?= e($row['no_faktur_pajak'] ?: '-') ?></div>
                                <div class="cell-sub"><?= e($row['tanggal_faktur'] ? tanggal_id($row['tanggal_faktur']) : '-') ?></div>
                            </td>
                            <td><?= e($row['mitra_nama']) ?></td>
                            <td class="text-end money"><?= rupiah($row['dpp']) ?></td>
                            <td class="text-end"><?= e((string) (float) $row['ppn_tarif']) ?>%</td>
                            <td class="text-end money fw-semibold"><?= rupiah($row['ppn_nominal']) ?></td>
                            <td class="text-end money"><?= rupiah($row['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-arrow-return-left me-1 text-primary"></i> Retur Penjualan</h6>
                <span class="sub"><?= count($returPenjualan) ?> dokumen</span>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Tanggal</th><th>Retur</th><th class="text-end">PPN</th></tr></thead>
                        <tbody>
                            <?php if (!$returPenjualan): ?>
                                <tr><td colspan="3" class="text-center text-muted py-3">Tidak ada retur penjualan.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($returPenjualan as $row): ?>
                                <tr>
                                    <td><?= e(tanggal_id($row['tanggal'])) ?></td>
                                    <td><div class="mono"><?= e($row['no_retur']) ?></div><div class="cell-sub"><?= e($row['no_so']) ?></div></td>
                                    <td class="text-end money text-danger">-<?= rupiah($row['ppn_nominal']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-arrow-return-right me-1 text-primary"></i> Retur Pembelian</h6>
                <span class="sub"><?= count($returPembelian) ?> dokumen</span>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Tanggal</th><th>Retur</th><th class="text-end">PPN</th></tr></thead>
                        <tbody>
                            <?php if (!$returPembelian): ?>
                                <tr><td colspan="3" class="text-center text-muted py-3">Tidak ada retur pembelian.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($returPembelian as $row): ?>
                                <tr>
                                    <td><?= e(tanggal_id($row['tanggal'])) ?></td>
                                    <td><div class="mono"><?= e($row['no_retur']) ?></div><div class="cell-sub"><?= e($row['no_po']) ?></div></td>
                                    <td class="text-end money text-danger">-<?= rupiah($row['ppn_nominal']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
