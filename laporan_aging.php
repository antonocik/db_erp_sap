<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('finance.read');

function valid_date_aging(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

function aging_bucket(int $days): string
{
    if ($days <= 0) {
        return 'Belum Jatuh Tempo';
    }
    if ($days <= 30) {
        return '1-30 Hari';
    }
    if ($days <= 60) {
        return '31-60 Hari';
    }
    if ($days <= 90) {
        return '61-90 Hari';
    }

    return '> 90 Hari';
}

$perTanggal = (string) query('tanggal', date('Y-m-d'));
if (!valid_date_aging($perTanggal)) {
    $perTanggal = date('Y-m-d');
}

$piutang = $pdo->prepare(
    "SELECT p.id, p.no_so AS no_dokumen, p.invoice_no, p.tanggal, p.jatuh_tempo,
            m.nama AS mitra_nama, p.total, p.total_dibayar,
            (p.total - p.total_dibayar) AS sisa,
            DATEDIFF(?, COALESCE(p.jatuh_tempo, p.tanggal)) AS umur_hari
     FROM penjualan p
     JOIN mitra m ON m.id = p.customer_id
     WHERE p.status = 'Delivered' AND p.total > p.total_dibayar
     ORDER BY umur_hari DESC, p.tanggal ASC"
);
$piutang->execute([$perTanggal]);
$piutang = $piutang->fetchAll();

$utang = $pdo->prepare(
    "SELECT p.id, p.no_po AS no_dokumen, NULL AS invoice_no, p.tanggal, p.jatuh_tempo,
            m.nama AS mitra_nama, p.total, p.total_dibayar,
            (p.total - p.total_dibayar) AS sisa,
            DATEDIFF(?, COALESCE(p.jatuh_tempo, p.tanggal)) AS umur_hari
     FROM pembelian p
     JOIN mitra m ON m.id = p.supplier_id
     WHERE p.status = 'Completed' AND p.total > p.total_dibayar
     ORDER BY umur_hari DESC, p.tanggal ASC"
);
$utang->execute([$perTanggal]);
$utang = $utang->fetchAll();

$bucketOrder = ['Belum Jatuh Tempo', '1-30 Hari', '31-60 Hari', '61-90 Hari', '> 90 Hari'];

$summarize = static function (array $rows) use ($bucketOrder): array {
    $summary = array_fill_keys($bucketOrder, 0.0);
    foreach ($rows as $row) {
        $summary[aging_bucket((int) $row['umur_hari'])] += (float) $row['sisa'];
    }

    return $summary;
};

$ringkasanPiutang = $summarize($piutang);
$ringkasanUtang   = $summarize($utang);
$totalPiutang     = array_sum($ringkasanPiutang);
$totalUtang       = array_sum($ringkasanUtang);
$jatuhTempoPiutang = $totalPiutang - $ringkasanPiutang['Belum Jatuh Tempo'];
$jatuhTempoUtang   = $totalUtang - $ringkasanUtang['Belum Jatuh Tempo'];

if (query('export') === 'csv') {
    $filename = 'aging_' . str_replace('-', '', $perTanggal) . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, ['LAPORAN AGING PIUTANG & UTANG', APP_COMPANY]);
    fputcsv($output, ['Per Tanggal', $perTanggal]);
    fputcsv($output, []);
    fputcsv($output, ['Ringkasan', ...$bucketOrder, 'Total']);
    fputcsv($output, ['Piutang', ...array_map(static fn (float $v): string => number_format($v, 2, '.', ''), array_values($ringkasanPiutang)), number_format($totalPiutang, 2, '.', '')]);
    fputcsv($output, ['Utang', ...array_map(static fn (float $v): string => number_format($v, 2, '.', ''), array_values($ringkasanUtang)), number_format($totalUtang, 2, '.', '')]);

    foreach ([['PIUTANG USAHA', $piutang], ['UTANG USAHA', $utang]] as [$title, $rows]) {
        fputcsv($output, []);
        fputcsv($output, [$title]);
        fputcsv($output, ['Dokumen', 'Invoice', 'Mitra', 'Tanggal', 'Jatuh Tempo', 'Umur (hari)', 'Bucket', 'Total', 'Dibayar', 'Sisa']);
        foreach ($rows as $row) {
            fputcsv($output, [
                $row['no_dokumen'], $row['invoice_no'], $row['mitra_nama'], $row['tanggal'], $row['jatuh_tempo'],
                $row['umur_hari'], aging_bucket((int) $row['umur_hari']),
                number_format((float) $row['total'], 2, '.', ''),
                number_format((float) $row['total_dibayar'], 2, '.', ''),
                number_format((float) $row['sisa'], 2, '.', ''),
            ]);
        }
    }

    fclose($output);
    exit;
}

$page_title = 'Aging Piutang & Utang';
$active     = 'laporan_aging';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Laporan &amp; Keuangan <i class="bi bi-chevron-right"></i> Aging</div>
        <h1>Aging Piutang &amp; Utang</h1>
        <p>Umur tagihan dihitung dari jatuh tempo sampai tanggal laporan. Bucket membantu prioritas penagihan dan pembayaran.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-light border" type="button" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print / PDF
        </button>
        <a class="btn btn-light border" href="laporan_aging.php?<?= e(http_build_query(['tanggal' => $perTanggal, 'export' => 'csv'])) ?>">
            <i class="bi bi-file-earmark-excel me-1"></i> Export CSV
        </a>
    </div>
</div>

<div class="card mb-3 no-print">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="tanggal">Per Tanggal</label>
                <input type="date" class="form-control" id="tanggal" name="tanggal" value="<?= e($perTanggal) ?>">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Terapkan</button>
                <a href="laporan_aging.php" class="btn btn-light border">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-arrow-down-left-circle"></i></div>
            <div>
                <div class="stat-label">Total Piutang</div>
                <div class="stat-value"><?= rupiah($totalPiutang) ?></div>
                <div class="stat-hint">Jatuh tempo <?= rupiah($jatuhTempoPiutang) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-arrow-up-right-circle"></i></div>
            <div>
                <div class="stat-label">Total Utang</div>
                <div class="stat-value"><?= rupiah($totalUtang) ?></div>
                <div class="stat-hint">Jatuh tempo <?= rupiah($jatuhTempoUtang) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <?php foreach ($bucketOrder as $bucket): ?>
        <div class="col-6 col-xl">
            <div class="card h-100">
                <div class="card-body py-3">
                    <div class="text-muted" style="font-size:12px"><?= e($bucket) ?></div>
                    <div class="fw-bold money mt-1"><?= rupiah($ringkasanPiutang[$bucket]) ?></div>
                    <div class="text-muted money" style="font-size:12px">Utang <?= rupiah($ringkasanUtang[$bucket]) ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php foreach ([
    ['Piutang Usaha', 'piutang', $piutang, $ringkasanPiutang, $totalPiutang],
    ['Utang Usaha', 'utang', $utang, $ringkasanUtang, $totalUtang],
] as [$judul, $tipe, $rows, $ringkasan, $total]): ?>
    <div class="card mb-3">
        <div class="card-header">
            <h6><i class="bi <?= $tipe === 'piutang' ? 'bi-arrow-down-left' : 'bi-arrow-up-right' ?> me-1 text-primary"></i> <?= e($judul) ?></h6>
            <span class="sub"><?= count($rows) ?> dokumen terbuka</span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle" data-datatable>
                    <thead>
                        <tr>
                            <th>Dokumen</th>
                            <th>Mitra</th>
                            <th>Tanggal</th>
                            <th>Jatuh Tempo</th>
                            <th class="text-end">Umur</th>
                            <th>Bucket</th>
                            <th class="text-end">Total</th>
                            <th class="text-end">Dibayar</th>
                            <th class="text-end">Sisa</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$rows): ?>
                            <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada <?= e($tipe) ?> terbuka.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $umur = (int) $row['umur_hari'];
                            $bucket = aging_bucket($umur);
                            $badge = $umur > 90 ? 'danger' : ($umur > 60 ? 'warning' : ($umur > 30 ? 'info' : 'secondary'));
                            ?>
                            <tr>
                                <td>
                                    <div class="cell-title mono"><?= e($row['no_dokumen']) ?></div>
                                    <?php if (!empty($row['invoice_no'])): ?>
                                        <div class="cell-sub mono"><?= e($row['invoice_no']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($row['mitra_nama']) ?></td>
                                <td><?= e(tanggal_id($row['tanggal'])) ?></td>
                                <td><?= e($row['jatuh_tempo'] ? tanggal_id($row['jatuh_tempo']) : '-') ?></td>
                                <td class="text-end"><?= $umur > 0 ? $umur . ' hari' : 'Belum' ?></td>
                                <td><span class="badge text-bg-<?= e($badge) ?>"><?= e($bucket) ?></span></td>
                                <td class="text-end money"><?= rupiah($row['total']) ?></td>
                                <td class="text-end money text-muted"><?= rupiah($row['total_dibayar']) ?></td>
                                <td class="text-end money fw-semibold"><?= rupiah($row['sisa']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="fw-semibold">
                            <td colspan="8" class="text-end">Total <?= e($tipe) ?></td>
                            <td class="text-end money"><?= rupiah($total) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
