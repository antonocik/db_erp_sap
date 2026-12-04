<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('finance.aging.read');

$type = (string) query('tipe', 'all');
if (!in_array($type, ['all', 'piutang', 'utang'], true)) {
    $type = 'all';
}
$allowedTypes = [];
if (can('finance.payment.customer')) {
    $allowedTypes[] = 'piutang';
}
if (can('finance.payment.supplier')) {
    $allowedTypes[] = 'utang';
}
if (!$allowedTypes) {
    set_flash('danger', 'Anda tidak memiliki akses ke dokumen aging.');
    redirect('index.php');
}
if ($type !== 'all' && !in_array($type, $allowedTypes, true)) {
    set_flash('danger', 'Anda tidak memiliki akses ke jenis aging tersebut.');
    redirect('aging.php');
}
$visibleTypes = $type === 'all' ? $allowedTypes : [$type];

$placeholders = implode(', ', array_fill(0, count($visibleTypes), '?'));
$stmt = $pdo->prepare(
    "SELECT d.*,
            CASE
                WHEN d.jatuh_tempo IS NULL OR d.jatuh_tempo >= CURDATE() THEN 'Belum Jatuh Tempo'
                WHEN DATEDIFF(CURDATE(), d.jatuh_tempo) <= 30 THEN '1–30 Hari'
                WHEN DATEDIFF(CURDATE(), d.jatuh_tempo) <= 60 THEN '31–60 Hari'
                WHEN DATEDIFF(CURDATE(), d.jatuh_tempo) <= 90 THEN '61–90 Hari'
                ELSE '> 90 Hari'
            END AS kelompok
     FROM (
        SELECT 'piutang' AS tipe, p.id, p.invoice_no AS no_dokumen, p.tanggal, p.jatuh_tempo,
               m.nama AS mitra, p.total, p.total_dibayar, (p.total - p.total_dibayar) AS sisa
        FROM penjualan p JOIN mitra m ON m.id = p.customer_id
        WHERE p.status = 'Delivered' AND p.total > p.total_dibayar
        UNION ALL
        SELECT 'utang' AS tipe, p.id, p.no_po AS no_dokumen, p.tanggal, p.jatuh_tempo,
               m.nama AS mitra, p.total, p.total_dibayar, (p.total - p.total_dibayar) AS sisa
        FROM pembelian p JOIN mitra m ON m.id = p.supplier_id
        WHERE p.status IN ('Partially Received', 'Completed') AND p.total > p.total_dibayar
     ) d
     WHERE d.tipe IN ({$placeholders})
     ORDER BY d.jatuh_tempo IS NULL, d.jatuh_tempo, d.mitra"
);
$stmt->execute($visibleTypes);
$documents = $stmt->fetchAll();

$totals = ['Belum Jatuh Tempo' => 0.0, '1–30 Hari' => 0.0, '31–60 Hari' => 0.0, '61–90 Hari' => 0.0, '> 90 Hari' => 0.0];
$totalOpen = 0.0;
foreach ($documents as $document) {
    $totals[$document['kelompok']] += (float) $document['sisa'];
    $totalOpen += (float) $document['sisa'];
}

if (query('export', '') === 'csv') {
    $filename = 'aging-' . $type . '-' . date('Ymd') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    $output = fopen('php://output', 'wb');
    if ($output === false) {
        throw new RuntimeException('File export CSV tidak dapat dibuat.');
    }

    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Jenis', 'Nomor Dokumen', 'Mitra', 'Tanggal', 'Jatuh Tempo', 'Kelompok Umur', 'Total', 'Terbayar', 'Sisa']);
    $safeText = static function (mixed $value): string {
        $value = (string) $value;
        return preg_match('/^[\t\r\n ]*[=+\-@]/', $value) === 1 ? "'" . $value : $value;
    };
    foreach ($documents as $document) {
        fputcsv($output, [
            ucfirst((string) $document['tipe']),
            $safeText($document['no_dokumen'] ?? ''),
            $safeText($document['mitra']),
            (string) ($document['tanggal'] ?? ''),
            (string) ($document['jatuh_tempo'] ?? ''),
            (string) $document['kelompok'],
            number_format((float) $document['total'], 2, '.', ''),
            number_format((float) $document['total_dibayar'], 2, '.', ''),
            number_format((float) $document['sisa'], 2, '.', ''),
        ]);
    }
    fputcsv($output, []);
    fputcsv($output, ['', '', '', '', '', '', '', 'TOTAL SISA', number_format($totalOpen, 2, '.', '')]);
    fclose($output);
    exit;
}

$page_title = 'Aging Piutang & Utang';
$active = 'aging';
require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Keuangan <i class="bi bi-chevron-right"></i> Aging</div>
        <h1>Aging Piutang &amp; Utang</h1>
        <p>Dokumen terbuka dikelompokkan berdasarkan umur jatuh tempo untuk membantu tindak lanjut pembayaran.</p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn <?= $type === 'all' ? 'btn-primary' : 'btn-light border' ?>" href="aging.php">Semua</a>
        <a class="btn <?= $type === 'piutang' ? 'btn-primary' : 'btn-light border' ?>" href="aging.php?tipe=piutang">Piutang</a>
        <a class="btn <?= $type === 'utang' ? 'btn-primary' : 'btn-light border' ?>" href="aging.php?tipe=utang">Utang</a>
        <a class="btn btn-outline-success" href="aging.php?export=csv<?= $type !== 'all' ? '&amp;tipe=' . rawurlencode($type) : '' ?>"><i class="bi bi-file-earmark-excel me-1"></i> Unduh CSV</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <?php foreach ($totals as $label => $amount): ?>
        <div class="col-xl">
            <div class="stat-card">
                <div class="stat-icon <?= $label === 'Belum Jatuh Tempo' ? 'blue' : ($amount > 0 ? 'amber' : 'green') ?>"><i class="bi bi-clock-history"></i></div>
                <div><div class="stat-label"><?= e($label) ?></div><div class="stat-value"><?= rupiah($amount) ?></div></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-header"><h6><i class="bi bi-receipt me-1 text-primary"></i> Dokumen Terbuka</h6><span class="sub"><?= count($documents) ?> dokumen · total <?= rupiah($totalOpen) ?></span></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead><tr><th>Jenis / Nomor</th><th>Mitra</th><th>Tanggal</th><th>Jatuh Tempo</th><th>Umur</th><th class="text-end">Total</th><th class="text-end">Terbayar</th><th class="text-end">Sisa</th></tr></thead>
                <tbody>
                    <?php foreach ($documents as $document): ?>
                        <tr>
                            <td><span class="badge bg-<?= $document['tipe'] === 'piutang' ? 'success' : 'warning' ?>-subtle text-dark"><?= ucfirst($document['tipe']) ?></span><div class="cell-sub mono"><?= e($document['no_dokumen'] ?: '-') ?></div></td>
                            <td><?= e($document['mitra']) ?></td>
                            <td><?= e(tanggal_id($document['tanggal'])) ?></td>
                            <td><?= e(tanggal_id($document['jatuh_tempo'])) ?></td>
                            <td><?= e($document['kelompok']) ?></td>
                            <td class="text-end money"><?= rupiah($document['total']) ?></td>
                            <td class="text-end money"><?= rupiah($document['total_dibayar']) ?></td>
                            <td class="text-end money fw-semibold"><?= rupiah($document['sisa']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$documents): ?><tr><td colspan="8" class="text-center text-muted py-4">Tidak ada dokumen terbuka.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
