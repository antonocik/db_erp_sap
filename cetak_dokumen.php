<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();

$tipe = (string) query('tipe', 'po');
if (!in_array($tipe, ['po', 'so'], true)) {
    http_response_code(404);
    exit('Jenis dokumen tidak ditemukan.');
}

require_permission($tipe === 'po' ? 'purchasing.read' : 'sales.read');

$id = (int) query('id', 0);

if ($tipe === 'po') {
    $stmt = $pdo->prepare(
        'SELECT p.*, m.nama AS mitra_nama, m.kode AS mitra_kode, m.alamat, m.telepon, m.email, m.npwp,
                u.nama AS created_nama
         FROM pembelian p
         JOIN mitra m ON m.id = p.supplier_id
         LEFT JOIN users u ON u.id = p.created_by
         WHERE p.id = ?'
    );
    $stmt->execute([$id]);
    $doc = $stmt->fetch();

    $stmt = $pdo->prepare(
        'SELECT d.*, pr.kode, pr.nama, pr.satuan
         FROM pembelian_detail d
         JOIN produk pr ON pr.id = d.produk_id
         WHERE d.pembelian_id = ?
         ORDER BY d.id'
    );
    $stmt->execute([$id]);
    $details = $stmt->fetchAll();
} else {
    $stmt = $pdo->prepare(
        'SELECT p.*, m.nama AS mitra_nama, m.kode AS mitra_kode, m.alamat, m.telepon, m.email, m.npwp,
                u.nama AS created_nama
         FROM penjualan p
         JOIN mitra m ON m.id = p.customer_id
         LEFT JOIN users u ON u.id = p.created_by
         WHERE p.id = ?'
    );
    $stmt->execute([$id]);
    $doc = $stmt->fetch();

    $stmt = $pdo->prepare(
        'SELECT d.*, pr.kode, pr.nama, pr.satuan
         FROM penjualan_detail d
         JOIN produk pr ON pr.id = d.produk_id
         WHERE d.penjualan_id = ?
         ORDER BY d.id'
    );
    $stmt->execute([$id]);
    $details = $stmt->fetchAll();
}

if (!$doc) {
    http_response_code(404);
    exit('Dokumen tidak ditemukan.');
}

$isPo       = $tipe === 'po';
$docNo      = (string) ($isPo ? $doc['no_po'] : $doc['no_so']);
$docTitle   = $isPo ? 'PURCHASE ORDER' : 'SALES ORDER';
$backUrl    = $isPo ? 'pembelian.php' : 'penjualan.php';
$partyLabel = $isPo ? 'Kepada Supplier' : 'Kepada Customer';
$partyName  = (string) $doc['mitra_nama'];
$signLeft   = $isPo ? 'Disetujui oleh,' : 'Hormat kami,';
$signRight  = $isPo ? 'Supplier,' : 'Diterima oleh,';
$footerNote = $isPo
    ? 'Dokumen ini merupakan pesanan resmi. Mohon konfirmasi ketersediaan barang dan cantumkan nomor PO pada dokumen pengiriman.'
    : 'Dokumen ini merupakan konfirmasi pesanan. Cantumkan nomor SO pada korespondensi terkait pesanan ini.';

$dpp = (float) ($doc['dpp'] ?? 0);
if ($dpp <= 0) {
    $dpp = 0.0;
    foreach ($details as $detail) {
        $dpp += (float) $detail['subtotal'];
    }
}
$ppnNominal = (float) ($doc['ppn_nominal'] ?? 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($docTitle) ?> <?= e($docNo) ?> &middot; <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/style.css') ?>" rel="stylesheet">
    <link href="assets/css/print-document.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/print-document.css') ?>" rel="stylesheet">
</head>
<body>
<div class="doc-wrap">
    <div class="toolbar no-print">
        <a href="<?= e($backUrl) ?>" class="btn btn-light border btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Cetak / Simpan PDF
        </button>
    </div>

    <div class="doc-sheet">
        <div class="doc-brand">
            <div class="d-flex gap-3">
                <div class="brand-mark"><i class="bi bi-boxes"></i></div>
                <div>
                    <div class="fw-bold" style="font-size:17px"><?= e(APP_COMPANY) ?></div>
                    <div class="muted" style="font-size:11.5px"><?= e(APP_COMPANY_ADDRESS) ?></div>
                    <div class="muted" style="font-size:11.5px">
                        <?= e(APP_COMPANY_PHONE) ?> &middot; <?= e(APP_COMPANY_EMAIL) ?>
                    </div>
                </div>
            </div>
            <div class="text-end">
                <div class="doc-title"><?= e($docTitle) ?></div>
                <div class="mono fw-semibold" style="font-size:13px"><?= e($docNo) ?></div>
            </div>
        </div>

        <div class="meta-grid">
            <div>
                <div class="meta-label"><?= e($partyLabel) ?></div>
                <div class="fw-semibold" style="font-size:14px"><?= e($partyName) ?></div>
                <div class="muted mono"><?= e($doc['mitra_kode']) ?></div>
                <div class="muted"><?= e($doc['alamat'] ?: '-') ?></div>
                <div class="muted">
                    <?= e($doc['telepon'] ?: '-') ?><?= $doc['email'] ? ' · ' . e($doc['email']) : '' ?>
                </div>
                <?php if ($doc['npwp']): ?>
                    <div class="muted">NPWP: <?= e($doc['npwp']) ?></div>
                <?php endif; ?>
            </div>
            <div class="text-end">
                <table class="ms-auto" style="font-size:12px">
                    <tr>
                        <td class="muted pe-3 py-1">No. <?= $isPo ? 'PO' : 'SO' ?></td>
                        <td class="fw-semibold py-1 mono"><?= e($docNo) ?></td>
                    </tr>
                    <tr>
                        <td class="muted pe-3 py-1">Tanggal</td>
                        <td class="py-1"><?= e(tanggal_id($doc['tanggal'])) ?></td>
                    </tr>
                    <tr>
                        <td class="muted pe-3 py-1">Jatuh Tempo</td>
                        <td class="py-1"><?= e($doc['jatuh_tempo'] ? tanggal_id($doc['jatuh_tempo']) : '-') ?></td>
                    </tr>
                    <tr>
                        <td class="muted pe-3 py-1">Status</td>
                        <td class="py-1 fw-semibold"><?= e($doc['status']) ?></td>
                    </tr>
                    <?php if (!$isPo && !empty($doc['invoice_no'])): ?>
                        <tr>
                            <td class="muted pe-3 py-1">No. Invoice</td>
                            <td class="py-1 mono"><?= e($doc['invoice_no']) ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if (!empty($doc['no_faktur_pajak'])): ?>
                        <tr>
                            <td class="muted pe-3 py-1">No. Faktur Pajak</td>
                            <td class="py-1 mono"><?= e($doc['no_faktur_pajak']) ?></td>
                        </tr>
                        <tr>
                            <td class="muted pe-3 py-1">Tanggal Faktur</td>
                            <td class="py-1"><?= e($doc['tanggal_faktur'] ? tanggal_id($doc['tanggal_faktur']) : '-') ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <td class="muted pe-3 py-1">Dibuat oleh</td>
                        <td class="py-1"><?= e($doc['created_nama'] ?: '-') ?></td>
                    </tr>
                </table>
            </div>
        </div>

        <table class="items">
            <thead>
                <tr>
                    <th style="width:38px">#</th>
                    <th>Deskripsi Produk</th>
                    <th class="num" style="width:90px">Qty</th>
                    <th class="num" style="width:120px">Harga</th>
                    <th class="num" style="width:100px">Diskon</th>
                    <th class="num" style="width:130px">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($details as $index => $d): ?>
                    <tr>
                        <td class="muted"><?= $index + 1 ?></td>
                        <td>
                            <div class="fw-semibold"><?= e($d['nama']) ?></div>
                            <div class="muted mono" style="font-size:10.5px"><?= e($d['kode']) ?></div>
                        </td>
                        <td class="num"><?= format_qty($d['qty']) ?> <?= e($d['satuan']) ?></td>
                        <td class="num"><?= rupiah($d['harga']) ?></td>
                        <td class="num"><?= (float) ($d['diskon_nominal'] ?? 0) > 0 ? rupiah($d['diskon_nominal']) : '-' ?></td>
                        <td class="num fw-semibold"><?= rupiah($d['subtotal']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="total-box">
            <div class="total-row">
                <span class="muted">Subtotal (DPP)</span>
                <span class="fw-semibold"><?= rupiah($dpp) ?></span>
            </div>
            <?php if ($ppnNominal > 0): ?>
                <div class="total-row">
                    <span class="muted">PPN <?= e((string) (float) $doc['ppn_tarif']) ?>%</span>
                    <span><?= rupiah($ppnNominal) ?></span>
                </div>
            <?php endif; ?>
            <div class="total-row grand">
                <span>Total</span>
                <span><?= rupiah($doc['total']) ?></span>
            </div>
        </div>

        <div class="terbilang">
            <span class="muted">Terbilang:</span> <strong><?= e(terbilang($doc['total'])) ?></strong>
        </div>

        <?php if (!empty($doc['catatan'])): ?>
            <div class="mt-3" style="font-size:12px">
                <span class="muted">Catatan:</span> <?= e($doc['catatan']) ?>
            </div>
        <?php endif; ?>

        <div class="signatures">
            <div class="signature">
                <div class="muted" style="font-size:11px"><?= e($signLeft) ?></div>
                <div class="line"><?= e(APP_COMPANY) ?></div>
            </div>
            <div class="signature">
                <div class="muted" style="font-size:11px"><?= e($signRight) ?></div>
                <div class="line"><?= e($partyName) ?></div>
            </div>
        </div>

        <div class="doc-footer"><?= e($footerNote) ?></div>
    </div>
</div>
</body>
</html>
