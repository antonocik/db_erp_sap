<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('finance.read');

function valid_date_penjualan(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

$dari   = (string) query('dari', date('Y-m-01'));
$sampai = (string) query('sampai', date('Y-m-d'));

if (!valid_date_penjualan($dari)) {
    $dari = date('Y-m-01');
}
if (!valid_date_penjualan($sampai)) {
    $sampai = date('Y-m-d');
}
if ($dari > $sampai) {
    [$dari, $sampai] = [$sampai, $dari];
}

$produkJual = $pdo->prepare(
    "SELECT pr.id, pr.kode, pr.nama, pr.satuan,
            COALESCE(SUM(d.qty), 0) AS qty_jual,
            COALESCE(SUM(d.subtotal), 0) AS omzet,
            COALESCE(SUM(d.qty * d.hpp), 0) AS hpp
     FROM penjualan pn
     JOIN penjualan_detail d ON d.penjualan_id = pn.id
     JOIN produk pr ON pr.id = d.produk_id
     WHERE pn.status = 'Delivered' AND DATE(pn.delivered_at) BETWEEN ? AND ?
     GROUP BY pr.id, pr.kode, pr.nama, pr.satuan"
);
$produkJual->execute([$dari, $sampai]);
$produk = [];
foreach ($produkJual->fetchAll() as $row) {
    $row['qty_retur'] = 0.0;
    $row['omzet_retur'] = 0.0;
    $row['hpp_retur'] = 0.0;
    $produk[(int) $row['id']] = $row;
}

$produkRetur = $pdo->prepare(
    "SELECT d.produk_id,
            COALESCE(SUM(d.qty), 0) AS qty_retur,
            COALESCE(SUM(d.subtotal), 0) AS omzet_retur,
            COALESCE(SUM(d.qty * d.hpp), 0) AS hpp_retur
     FROM retur_penjualan r
     JOIN retur_penjualan_detail d ON d.retur_id = r.id
     WHERE r.status = 'Completed' AND r.tanggal BETWEEN ? AND ?
     GROUP BY d.produk_id"
);
$produkRetur->execute([$dari, $sampai]);
foreach ($produkRetur->fetchAll() as $row) {
    $id = (int) $row['produk_id'];
    if (!isset($produk[$id])) {
        continue;
    }
    $produk[$id]['qty_retur'] = (float) $row['qty_retur'];
    $produk[$id]['omzet_retur'] = (float) $row['omzet_retur'];
    $produk[$id]['hpp_retur'] = (float) $row['hpp_retur'];
}
usort($produk, static fn (array $a, array $b): int => ((float) $b['omzet'] - (float) $b['omzet_retur']) <=> ((float) $a['omzet'] - (float) $a['omzet_retur']));

$customerJual = $pdo->prepare(
    "SELECT m.id, m.kode, m.nama,
            COUNT(DISTINCT pn.id) AS invoice_count,
            COALESCE(SUM(d.subtotal), 0) AS omzet,
            COALESCE(SUM(d.qty * d.hpp), 0) AS hpp
     FROM penjualan pn
     JOIN penjualan_detail d ON d.penjualan_id = pn.id
     JOIN mitra m ON m.id = pn.customer_id
     WHERE pn.status = 'Delivered' AND DATE(pn.delivered_at) BETWEEN ? AND ?
     GROUP BY m.id, m.kode, m.nama"
);
$customerJual->execute([$dari, $sampai]);
$customer = [];
foreach ($customerJual->fetchAll() as $row) {
    $row['retur_count'] = 0;
    $row['omzet_retur'] = 0.0;
    $row['hpp_retur'] = 0.0;
    $customer[(int) $row['id']] = $row;
}

$customerRetur = $pdo->prepare(
    "SELECT r.customer_id,
            COUNT(DISTINCT r.id) AS retur_count,
            COALESCE(SUM(d.subtotal), 0) AS omzet_retur,
            COALESCE(SUM(d.qty * d.hpp), 0) AS hpp_retur
     FROM retur_penjualan r
     JOIN retur_penjualan_detail d ON d.retur_id = r.id
     WHERE r.status = 'Completed' AND r.tanggal BETWEEN ? AND ?
     GROUP BY r.customer_id"
);
$customerRetur->execute([$dari, $sampai]);
foreach ($customerRetur->fetchAll() as $row) {
    $id = (int) $row['customer_id'];
    if (!isset($customer[$id])) {
        continue;
    }
    $customer[$id]['retur_count'] = (int) $row['retur_count'];
    $customer[$id]['omzet_retur'] = (float) $row['omzet_retur'];
    $customer[$id]['hpp_retur'] = (float) $row['hpp_retur'];
}
usort($customer, static fn (array $a, array $b): int => ((float) $b['omzet'] - (float) $b['omzet_retur']) <=> ((float) $a['omzet'] - (float) $a['omzet_retur']));

$totalOmzet = 0.0;
$totalHpp = 0.0;
$totalQty = 0.0;
foreach ($produk as $row) {
    $totalOmzet += (float) $row['omzet'] - (float) $row['omzet_retur'];
    $totalHpp += (float) $row['hpp'] - (float) $row['hpp_retur'];
    $totalQty += (float) $row['qty_jual'] - (float) $row['qty_retur'];
}
$labaKotor = $totalOmzet - $totalHpp;
$margin = $totalOmzet > 0 ? ($labaKotor / $totalOmzet) * 100 : 0.0;
$invoiceCount = array_sum(array_map(static fn (array $row): int => (int) $row['invoice_count'], $customer));

if (query('export') === 'csv') {
    $filename = 'penjualan_' . str_replace('-', '', $dari) . '_' . str_replace('-', '', $sampai) . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['LAPORAN PENJUALAN & MARGIN', APP_COMPANY]);
    fputcsv($output, ['Periode', $dari . ' s/d ' . $sampai]);
    fputcsv($output, ['Omzet Neto', number_format($totalOmzet, 2, '.', '')]);
    fputcsv($output, ['HPP Neto', number_format($totalHpp, 2, '.', '')]);
    fputcsv($output, ['Laba Kotor', number_format($labaKotor, 2, '.', '')]);
    fputcsv($output, ['Margin', number_format($margin, 2, '.', '') . '%']);
    fputcsv($output, []);
    fputcsv($output, ['PER PRODUK']);
    fputcsv($output, ['Kode', 'Produk', 'Satuan', 'Qty Jual', 'Qty Retur', 'Qty Neto', 'Omzet', 'Retur', 'Omzet Neto', 'HPP Neto', 'Laba', 'Margin %']);
    foreach ($produk as $row) {
        $omzetNeto = (float) $row['omzet'] - (float) $row['omzet_retur'];
        $hppNeto = (float) $row['hpp'] - (float) $row['hpp_retur'];
        $laba = $omzetNeto - $hppNeto;
        fputcsv($output, [
            $row['kode'], $row['nama'], $row['satuan'],
            number_format((float) $row['qty_jual'], 2, '.', ''),
            number_format((float) $row['qty_retur'], 2, '.', ''),
            number_format((float) $row['qty_jual'] - (float) $row['qty_retur'], 2, '.', ''),
            number_format((float) $row['omzet'], 2, '.', ''),
            number_format((float) $row['omzet_retur'], 2, '.', ''),
            number_format($omzetNeto, 2, '.', ''),
            number_format($hppNeto, 2, '.', ''),
            number_format($laba, 2, '.', ''),
            number_format($omzetNeto > 0 ? ($laba / $omzetNeto) * 100 : 0, 2, '.', ''),
        ]);
    }
    fputcsv($output, []);
    fputcsv($output, ['PER CUSTOMER']);
    fputcsv($output, ['Kode', 'Customer', 'Invoice', 'Retur', 'Omzet', 'Retur', 'Omzet Neto', 'HPP Neto', 'Laba', 'Margin %']);
    foreach ($customer as $row) {
        $omzetNeto = (float) $row['omzet'] - (float) $row['omzet_retur'];
        $hppNeto = (float) $row['hpp'] - (float) $row['hpp_retur'];
        $laba = $omzetNeto - $hppNeto;
        fputcsv($output, [
            $row['kode'], $row['nama'], $row['invoice_count'], $row['retur_count'],
            number_format((float) $row['omzet'], 2, '.', ''),
            number_format((float) $row['omzet_retur'], 2, '.', ''),
            number_format($omzetNeto, 2, '.', ''),
            number_format($hppNeto, 2, '.', ''),
            number_format($laba, 2, '.', ''),
            number_format($omzetNeto > 0 ? ($laba / $omzetNeto) * 100 : 0, 2, '.', ''),
        ]);
    }

    fclose($output);
    exit;
}

$page_title = 'Laporan Penjualan';
$active     = 'laporan_penjualan';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Laporan &amp; Keuangan <i class="bi bi-chevron-right"></i> Penjualan</div>
        <h1>Laporan Penjualan &amp; Margin</h1>
        <p>Omzet neto, HPP FIFO, dan margin per produk serta per customer. Retur penjualan selesai sudah dikurangkan.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-light border" type="button" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print / PDF
        </button>
        <a class="btn btn-light border" href="laporan_penjualan.php?<?= e(http_build_query(['dari' => $dari, 'sampai' => $sampai, 'export' => 'csv'])) ?>">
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
                <a href="laporan_penjualan.php" class="btn btn-light border">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-graph-up-arrow"></i></div>
            <div>
                <div class="stat-label">Omzet Neto</div>
                <div class="stat-value"><?= rupiah($totalOmzet) ?></div>
                <div class="stat-hint"><?= number_format($invoiceCount, 0, ',', '.') ?> invoice</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-box-seam"></i></div>
            <div>
                <div class="stat-label">HPP Neto</div>
                <div class="stat-value"><?= rupiah($totalHpp) ?></div>
                <div class="stat-hint">FIFO setelah retur</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-cash-coin"></i></div>
            <div>
                <div class="stat-label">Laba Kotor</div>
                <div class="stat-value"><?= rupiah($labaKotor) ?></div>
                <div class="stat-hint">Margin <?= number_format($margin, 1, ',', '.') ?>%</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-boxes"></i></div>
            <div>
                <div class="stat-label">Qty Neto</div>
                <div class="stat-value"><?= format_qty($totalQty) ?></div>
                <div class="stat-hint">Semua satuan</div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h6><i class="bi bi-box-seam me-1 text-primary"></i> Margin per Produk</h6>
        <span class="sub"><?= count($produk) ?> produk</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th class="text-end">Qty Jual</th>
                        <th class="text-end">Qty Retur</th>
                        <th class="text-end">Qty Neto</th>
                        <th class="text-end">Omzet Neto</th>
                        <th class="text-end">HPP Neto</th>
                        <th class="text-end">Laba</th>
                        <th class="text-end">Margin</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$produk): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada penjualan pada periode ini.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($produk as $row): ?>
                        <?php
                        $omzetNeto = (float) $row['omzet'] - (float) $row['omzet_retur'];
                        $hppNeto = (float) $row['hpp'] - (float) $row['hpp_retur'];
                        $laba = $omzetNeto - $hppNeto;
                        $marginRow = $omzetNeto > 0 ? ($laba / $omzetNeto) * 100 : 0.0;
                        ?>
                        <tr>
                            <td>
                                <div class="cell-title"><?= e($row['nama']) ?></div>
                                <div class="cell-sub mono"><?= e($row['kode']) ?> · <?= e($row['satuan']) ?></div>
                            </td>
                            <td class="text-end"><?= format_qty($row['qty_jual']) ?></td>
                            <td class="text-end text-danger"><?= format_qty($row['qty_retur']) ?></td>
                            <td class="text-end fw-semibold"><?= format_qty((float) $row['qty_jual'] - (float) $row['qty_retur']) ?></td>
                            <td class="text-end money"><?= rupiah($omzetNeto) ?></td>
                            <td class="text-end money text-muted"><?= rupiah($hppNeto) ?></td>
                            <td class="text-end money fw-semibold <?= $laba < 0 ? 'text-danger' : 'text-success' ?>"><?= rupiah($laba) ?></td>
                            <td class="text-end"><?= number_format($marginRow, 1, ',', '.') ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-people me-1 text-primary"></i> Margin per Customer</h6>
        <span class="sub"><?= count($customer) ?> customer</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th class="text-end">Invoice</th>
                        <th class="text-end">Retur</th>
                        <th class="text-end">Omzet Neto</th>
                        <th class="text-end">HPP Neto</th>
                        <th class="text-end">Laba</th>
                        <th class="text-end">Margin</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$customer): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada penjualan pada periode ini.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($customer as $row): ?>
                        <?php
                        $omzetNeto = (float) $row['omzet'] - (float) $row['omzet_retur'];
                        $hppNeto = (float) $row['hpp'] - (float) $row['hpp_retur'];
                        $laba = $omzetNeto - $hppNeto;
                        $marginRow = $omzetNeto > 0 ? ($laba / $omzetNeto) * 100 : 0.0;
                        ?>
                        <tr>
                            <td>
                                <div class="cell-title"><?= e($row['nama']) ?></div>
                                <div class="cell-sub mono"><?= e($row['kode']) ?></div>
                            </td>
                            <td class="text-end"><?= number_format((int) $row['invoice_count'], 0, ',', '.') ?></td>
                            <td class="text-end text-danger"><?= number_format((int) $row['retur_count'], 0, ',', '.') ?></td>
                            <td class="text-end money"><?= rupiah($omzetNeto) ?></td>
                            <td class="text-end money text-muted"><?= rupiah($hppNeto) ?></td>
                            <td class="text-end money fw-semibold <?= $laba < 0 ? 'text-danger' : 'text-success' ?>"><?= rupiah($laba) ?></td>
                            <td class="text-end"><?= number_format($marginRow, 1, ',', '.') ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
