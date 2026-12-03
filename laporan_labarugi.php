<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('finance.read');

function valid_date_lr(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

$dari   = (string) query('dari', date('Y-m-01'));
$sampai = (string) query('sampai', date('Y-m-d'));

if (!valid_date_lr($dari)) {
    $dari = date('Y-m-01');
}
if (!valid_date_lr($sampai)) {
    $sampai = date('Y-m-d');
}
if ($dari > $sampai) {
    [$dari, $sampai] = [$sampai, $dari];
}

$stmt = $pdo->prepare(
    'SELECT pn.*, m.nama AS customer_nama, m.kode AS customer_kode,
            (SELECT COALESCE(SUM(d.subtotal), 0) FROM penjualan_detail d WHERE d.penjualan_id = pn.id) AS omzet,
            (SELECT COALESCE(SUM(d.qty * d.hpp), 0) FROM penjualan_detail d WHERE d.penjualan_id = pn.id) AS hpp
     FROM penjualan pn
     JOIN mitra m ON m.id = pn.customer_id
     WHERE pn.status = \'Delivered\' AND DATE(pn.delivered_at) BETWEEN ? AND ?
     ORDER BY pn.delivered_at ASC'
);
$stmt->execute([$dari, $sampai]);
$penjualan = $stmt->fetchAll();

$omzetBruto = 0.0;
$hppBruto   = 0.0;
foreach ($penjualan as $row) {
    $omzetBruto += (float) $row['omzet'];
    $hppBruto += (float) $row['hpp'];
}

$stmt = $pdo->prepare(
    "SELECT r.no_retur, r.tanggal, m.nama AS customer_nama,
            COALESCE(SUM(d.subtotal), 0) AS omzet,
            COALESCE(SUM(d.qty * d.hpp), 0) AS hpp
     FROM retur_penjualan r
     JOIN retur_penjualan_detail d ON d.retur_id = r.id
     JOIN mitra m ON m.id = r.customer_id
     WHERE r.status = 'Completed' AND r.tanggal BETWEEN ? AND ?
     GROUP BY r.id, r.no_retur, r.tanggal, m.nama
     ORDER BY r.tanggal ASC, r.id ASC"
);
$stmt->execute([$dari, $sampai]);
$returPenjualan = $stmt->fetchAll();

$returOmzet = 0.0;
$returHpp   = 0.0;
foreach ($returPenjualan as $row) {
    $returOmzet += (float) $row['omzet'];
    $returHpp += (float) $row['hpp'];
}

$totalOmzet = round($omzetBruto - $returOmzet, 2);
$totalHpp   = round($hppBruto - $returHpp, 2);
$labaKotor = $totalOmzet - $totalHpp;

$stmt = $pdo->prepare(
    "SELECT * FROM jurnal_keuangan
     WHERE tanggal BETWEEN ? AND ? AND ref_type = 'manual' AND jenis = 'keluar'
     ORDER BY tanggal ASC, id ASC"
);
$stmt->execute([$dari, $sampai]);
$bebanList = $stmt->fetchAll();
$totalBeban = 0.0;
foreach ($bebanList as $row) {
    $totalBeban += (float) $row['nominal'];
}

$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(nominal), 0) FROM jurnal_keuangan
     WHERE tanggal BETWEEN ? AND ? AND ref_type = 'manual' AND jenis = 'masuk'"
);
$stmt->execute([$dari, $sampai]);
$pendapatanLain = (float) $stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN jenis = 'masuk' THEN nominal ELSE 0 END), 0) AS masuk,
        COALESCE(SUM(CASE WHEN jenis = 'keluar' THEN nominal ELSE 0 END), 0) AS keluar
     FROM jurnal_keuangan WHERE tanggal BETWEEN ? AND ?"
);
$stmt->execute([$dari, $sampai]);
$arusKas = $stmt->fetch();
$kasMasuk  = (float) $arusKas['masuk'];
$kasKeluar = (float) $arusKas['keluar'];
$kasBersih = $kasMasuk - $kasKeluar;

$labaBersih = $labaKotor + $pendapatanLain - $totalBeban;
$marginKotor = $totalOmzet > 0 ? ($labaKotor / $totalOmzet) * 100 : 0.0;
$marginBersih = $totalOmzet > 0 ? ($labaBersih / $totalOmzet) * 100 : 0.0;

/* ---------------------------------------------------------------------
|  Export CSV
| -------------------------------------------------------------------- */
if (query('export') === 'csv') {
    $filename = 'laba_rugi_' . str_replace('-', '', $dari) . '_' . str_replace('-', '', $sampai) . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, ['LAPORAN LABA RUGI', APP_COMPANY]);
    fputcsv($output, ['Periode', $dari . ' s/d ' . $sampai]);
    fputcsv($output, []);
    fputcsv($output, ['Komponen', 'Nilai']);
    fputcsv($output, ['Penjualan bruto', number_format($omzetBruto, 2, '.', '')]);
    fputcsv($output, ['Retur penjualan (DPP)', number_format($returOmzet, 2, '.', '')]);
    fputcsv($output, ['Penjualan neto', number_format($totalOmzet, 2, '.', '')]);
    fputcsv($output, ['HPP bruto', number_format($hppBruto, 2, '.', '')]);
    fputcsv($output, ['HPP retur penjualan', number_format($returHpp, 2, '.', '')]);
    fputcsv($output, ['HPP neto', number_format($totalHpp, 2, '.', '')]);
    fputcsv($output, ['Laba Kotor', number_format($labaKotor, 2, '.', '')]);
    fputcsv($output, ['Pendapatan Lain-lain', number_format($pendapatanLain, 2, '.', '')]);
    fputcsv($output, ['Beban Operasional', number_format($totalBeban, 2, '.', '')]);
    fputcsv($output, ['Laba Bersih', number_format($labaBersih, 2, '.', '')]);
    fputcsv($output, []);
    fputcsv($output, ['RINCIAN PENJUALAN']);
    fputcsv($output, ['No Invoice', 'Tanggal', 'Customer', 'Omzet', 'HPP', 'Laba Kotor']);
    foreach ($penjualan as $row) {
        fputcsv($output, [
            $row['invoice_no'],
            substr((string) $row['delivered_at'], 0, 10),
            $row['customer_nama'],
            number_format((float) $row['omzet'], 2, '.', ''),
            number_format((float) $row['hpp'], 2, '.', ''),
            number_format((float) $row['omzet'] - (float) $row['hpp'], 2, '.', ''),
        ]);
    }
    fputcsv($output, []);
    fputcsv($output, ['RINCIAN RETUR PENJUALAN']);
    fputcsv($output, ['No Retur', 'Tanggal', 'Customer', 'DPP', 'HPP']);
    foreach ($returPenjualan as $row) {
        fputcsv($output, [
            $row['no_retur'],
            $row['tanggal'],
            $row['customer_nama'],
            number_format((float) $row['omzet'], 2, '.', ''),
            number_format((float) $row['hpp'], 2, '.', ''),
        ]);
    }
    fputcsv($output, []);
    fputcsv($output, ['RINCIAN BEBAN OPERASIONAL']);
    fputcsv($output, ['Tanggal', 'Keterangan', 'Nominal']);
    foreach ($bebanList as $row) {
        fputcsv($output, [$row['tanggal'], $row['keterangan'], number_format((float) $row['nominal'], 2, '.', '')]);
    }

    fclose($output);
    exit;
}

$page_title = 'Laporan Laba Rugi';
$active     = 'laba_rugi';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Laporan &amp; Keuangan <i class="bi bi-chevron-right"></i> Laba Rugi</div>
        <h1>Laporan Laba Rugi</h1>
        <p>Dihitung otomatis dari Sales Order terkirim, retur penjualan selesai, HPP FIFO, dan beban operasional pada periode terpilih.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-light border" type="button" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print / PDF
        </button>
        <a class="btn btn-light border" href="laporan_labarugi.php?<?= e(http_build_query(['dari' => $dari, 'sampai' => $sampai, 'export' => 'csv'])) ?>">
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
                <a href="laporan_labarugi.php" class="btn btn-light border">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-graph-up-arrow"></i></div>
            <div>
                <div class="stat-label">Omzet Neto</div>
                <div class="stat-value"><?= rupiah($totalOmzet) ?></div>
                <div class="stat-hint"><?= count($penjualan) ?> invoice &middot; retur <?= rupiah($returOmzet) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-box-seam"></i></div>
            <div>
                <div class="stat-label">HPP</div>
                <div class="stat-value"><?= rupiah($totalHpp) ?></div>
                <div class="stat-hint">Harga beli saat pengiriman</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-cash-coin"></i></div>
            <div>
                <div class="stat-label">Laba Kotor</div>
                <div class="stat-value"><?= rupiah($labaKotor) ?></div>
                <div class="stat-hint">Margin <?= number_format($marginKotor, 1, ',', '.') ?>%</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon <?= $labaBersih >= 0 ? 'green' : 'red' ?>"><i class="bi bi-wallet2"></i></div>
            <div>
                <div class="stat-label">Laba Bersih</div>
                <div class="stat-value <?= $labaBersih < 0 ? 'text-danger' : '' ?>"><?= rupiah($labaBersih) ?></div>
                <div class="stat-hint">Margin <?= number_format($marginBersih, 1, ',', '.') ?>%</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-receipt me-1 text-primary"></i> Rincian Penjualan</h6>
                <span class="sub"><?= e(tanggal_id($dari)) ?> – <?= e(tanggal_id($sampai)) ?></span>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle" data-datatable>
                        <thead>
                            <tr>
                                <th>Invoice</th>
                                <th>Customer</th>
                                <th class="text-end">Omzet</th>
                                <th class="text-end">HPP</th>
                                <th class="text-end">Laba</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($penjualan as $row): ?>
                                <?php $laba = (float) $row['omzet'] - (float) $row['hpp']; ?>
                                <tr>
                                    <td>
                                        <div class="cell-title mono"><?= e($row['invoice_no'] ?: '-') ?></div>
                                        <div class="cell-sub"><?= e(tanggal_id(substr((string) $row['delivered_at'], 0, 10))) ?></div>
                                    </td>
                                    <td><?= e($row['customer_nama']) ?></td>
                                    <td class="text-end money" data-order="<?= (float) $row['omzet'] ?>"><?= rupiah($row['omzet']) ?></td>
                                    <td class="text-end money text-muted" data-order="<?= (float) $row['hpp'] ?>"><?= rupiah($row['hpp']) ?></td>
                                    <td class="text-end money fw-semibold <?= $laba < 0 ? 'text-danger' : 'text-success' ?>" data-order="<?= $laba ?>"><?= rupiah($laba) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-calculator me-1 text-primary"></i> Ringkasan Laba Rugi</h6>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span>Penjualan bruto</span>
                    <span class="money fw-semibold"><?= rupiah($omzetBruto) ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Retur penjualan</span>
                    <span class="money text-danger">(<?= rupiah($returOmzet) ?>)</span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span>Penjualan neto</span>
                    <span class="money fw-semibold"><?= rupiah($totalOmzet) ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">HPP bruto</span>
                    <span class="money text-danger">(<?= rupiah($hppBruto) ?>)</span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">HPP retur</span>
                    <span class="money text-success"><?= rupiah($returHpp) ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">HPP neto</span>
                    <span class="money text-danger">(<?= rupiah($totalHpp) ?>)</span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom fw-semibold">
                    <span>Laba Kotor</span>
                    <span class="money"><?= rupiah($labaKotor) ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Pendapatan lain-lain</span>
                    <span class="money text-success"><?= rupiah($pendapatanLain) ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Beban operasional</span>
                    <span class="money text-danger">(<?= rupiah($totalBeban) ?>)</span>
                </div>
                <div class="d-flex justify-content-between py-3">
                    <span class="fw-bold fs-6">Laba Bersih</span>
                    <span class="money fw-bold fs-5 <?= $labaBersih < 0 ? 'text-danger' : 'text-success' ?>"><?= rupiah($labaBersih) ?></span>
                </div>

                <div class="mt-2 p-3 rounded-3" style="background:#f7f9f4;border:1px dashed #cfd9cf">
                    <div class="d-flex justify-content-between" style="font-size:12.5px">
                        <span class="text-muted">Kas masuk periode</span>
                        <span class="money"><?= rupiah($kasMasuk) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mt-1" style="font-size:12.5px">
                        <span class="text-muted">Kas keluar periode</span>
                        <span class="money"><?= rupiah($kasKeluar) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mt-1 fw-semibold" style="font-size:12.5px">
                        <span>Arus kas bersih</span>
                        <span class="money <?= $kasBersih < 0 ? 'text-danger' : 'text-success' ?>"><?= rupiah($kasBersih) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h6><i class="bi bi-arrow-return-left me-1 text-primary"></i> Retur Penjualan</h6>
        <span class="sub"><?= count($returPenjualan) ?> retur selesai</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>No Retur</th>
                        <th>Tanggal</th>
                        <th>Customer</th>
                        <th class="text-end">DPP</th>
                        <th class="text-end">HPP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$returPenjualan): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada retur penjualan pada periode ini.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($returPenjualan as $row): ?>
                        <tr>
                            <td class="mono"><?= e($row['no_retur']) ?></td>
                            <td><?= e(tanggal_id($row['tanggal'])) ?></td>
                            <td><?= e($row['customer_nama']) ?></td>
                            <td class="text-end money text-danger">(<?= rupiah($row['omzet']) ?>)</td>
                            <td class="text-end money text-success"><?= rupiah($row['hpp']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="3" class="text-end">Total retur</td>
                        <td class="text-end money text-danger">(<?= rupiah($returOmzet) ?>)</td>
                        <td class="text-end money text-success"><?= rupiah($returHpp) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-journal-minus me-1 text-primary"></i> Beban Operasional</h6>
        <span class="sub"><?= count($bebanList) ?> entri manual</span>
        <a href="jurnal_keuangan.php" class="ms-auto btn btn-sm btn-light border no-print">Kelola jurnal</a>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Keterangan</th>
                        <th class="text-end">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$bebanList): ?>
                        <tr><td colspan="3" class="text-center text-muted py-4">Belum ada beban operasional pada periode ini.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($bebanList as $row): ?>
                        <tr>
                            <td style="font-size:12.5px"><?= e(tanggal_id($row['tanggal'])) ?></td>
                            <td><?= e($row['keterangan']) ?></td>
                            <td class="text-end money text-danger"><?= rupiah($row['nominal']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="2" class="text-end">Total beban</td>
                        <td class="text-end money"><?= rupiah($totalBeban) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
