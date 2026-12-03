<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('sales.read');

$id = (int) query('id', 0);

$stmt = $pdo->prepare(
    'SELECT p.*, m.nama AS customer_nama, m.kode AS customer_kode, m.alamat, m.telepon, m.email, m.npwp
     FROM penjualan p
     JOIN mitra m ON m.id = p.customer_id
     WHERE p.id = ?'
);
$stmt->execute([$id]);
$so = $stmt->fetch();

if (!$so) {
    http_response_code(404);
    exit('Invoice tidak ditemukan.');
}

if ($so['status'] !== 'Delivered') {
    set_flash('warning', 'Invoice hanya tersedia untuk Sales Order yang sudah diproses dan dikirim.');
    redirect('penjualan.php');
}

$stmt = $pdo->prepare(
    'SELECT d.*, pr.kode, pr.nama, pr.satuan
     FROM penjualan_detail d
     JOIN produk pr ON pr.id = d.produk_id
     WHERE d.penjualan_id = ?
     ORDER BY d.id'
);
$stmt->execute([$id]);
$details = $stmt->fetchAll();

$dpp = (float) ($so['dpp'] ?? 0);
if ($dpp <= 0) {
    $dpp = 0.0;
    foreach ($details as $detail) {
        $dpp += (float) $detail['subtotal'];
    }
}
$ppnNominal = (float) ($so['ppn_nominal'] ?? 0);

$isNew = query('baru') === '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice <?= e($so['invoice_no']) ?> &middot; <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/style.css') ?>" rel="stylesheet">
    <link href="assets/css/print-document.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/print-document.css') ?>" rel="stylesheet">
</head>
<body>
<div class="invoice-wrap">
    <div class="toolbar no-print">
        <a href="penjualan.php" class="btn btn-light border btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Penjualan
        </a>
        <div class="d-flex gap-2">
            <a href="cetak_invoice.php?id=<?= (int) $so['id'] ?>" class="btn btn-light border btn-sm" title="Muat ulang">
                <i class="bi bi-arrow-clockwise"></i>
            </a>
            <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
                <i class="bi bi-printer me-1"></i> Cetak / Simpan PDF
            </button>
        </div>
    </div>

    <?php if ($isNew): ?>
        <div class="alert alert-success no-print d-flex align-items-center gap-2">
            <i class="bi bi-check-circle-fill"></i>
            <div>Transaksi berhasil diproses. Stok telah berkurang dan invoice siap dicetak.</div>
        </div>
    <?php endif; ?>

    <div class="invoice-sheet">
        <div class="invoice-brand">
            <div class="d-flex gap-3">
                <div class="brand-mark"><i class="bi bi-boxes"></i></div>
                <div>
                    <div class="fw-bold" style="font-size:17px"><?= APP_COMPANY ?></div>
                    <div class="muted" style="font-size:11.5px"><?= APP_COMPANY_ADDRESS ?></div>
                    <div class="muted" style="font-size:11.5px">
                        <?= APP_COMPANY_PHONE ?> &middot; <?= APP_COMPANY_EMAIL ?>
                    </div>
                </div>
            </div>
            <div class="text-end">
                <div class="invoice-title">INVOICE</div>
                <div class="mono fw-semibold" style="font-size:13px"><?= e($so['invoice_no']) ?></div>
            </div>
        </div>

        <div class="meta-grid">
            <div>
                <div class="meta-label">Ditagihkan Kepada</div>
                <div class="fw-semibold" style="font-size:14px"><?= e($so['customer_nama']) ?></div>
                <div class="muted"><?= e($so['alamat'] ?: '-') ?></div>
                <div class="muted">
                    <?= e($so['telepon'] ?: '-') ?><?= $so['email'] ? ' · ' . e($so['email']) : '' ?>
                </div>
                <?php if ($so['npwp']): ?>
                    <div class="muted">NPWP: <?= e($so['npwp']) ?></div>
                <?php endif; ?>
            </div>
            <div class="text-end">
                <table class="ms-auto" style="font-size:12px">
                    <tr>
                        <td class="muted pe-3 py-1">No. Invoice</td>
                        <td class="fw-semibold py-1"><?= e($so['invoice_no']) ?></td>
                    </tr>
                    <tr>
                        <td class="muted pe-3 py-1">No. Sales Order</td>
                        <td class="fw-semibold py-1 mono"><?= e($so['no_so']) ?></td>
                    </tr>
                    <tr>
                        <td class="muted pe-3 py-1">Tanggal SO</td>
                        <td class="py-1"><?= e(tanggal_id($so['tanggal'])) ?></td>
                    </tr>
                    <tr>
                        <td class="muted pe-3 py-1">Tanggal Kirim</td>
                        <td class="py-1"><?= e(tanggal_id(substr((string) $so['delivered_at'], 0, 10))) ?></td>
                    </tr>
                    <tr>
                        <td class="muted pe-3 py-1">Jatuh Tempo</td>
                        <td class="py-1"><?= e($so['jatuh_tempo'] ? tanggal_id($so['jatuh_tempo']) : '-') ?></td>
                    </tr>
                    <tr>
                        <td class="muted pe-3 py-1">Status Bayar</td>
                        <td class="py-1 fw-semibold"><?= e($so['status_bayar'] ?? 'Belum Bayar') ?></td>
                    </tr>
                    <?php if (!empty($so['no_faktur_pajak'])): ?>
                        <tr>
                            <td class="muted pe-3 py-1">No. Faktur Pajak</td>
                            <td class="py-1 mono"><?= e($so['no_faktur_pajak']) ?></td>
                        </tr>
                        <tr>
                            <td class="muted pe-3 py-1">Tanggal Faktur</td>
                            <td class="py-1"><?= e($so['tanggal_faktur'] ? tanggal_id($so['tanggal_faktur']) : '-') ?></td>
                        </tr>
                    <?php endif; ?>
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
                    <span class="muted">PPN <?= e((string) (float) $so['ppn_tarif']) ?>%</span>
                    <span><?= rupiah($ppnNominal) ?></span>
                </div>
            <?php endif; ?>
            <div class="total-row">
                <span class="muted">Biaya pengiriman</span>
                <span>Rp 0</span>
            </div>
            <div class="total-row grand">
                <span>Total Tagihan</span>
                <span><?= rupiah($so['total']) ?></span>
            </div>
            <div class="total-row">
                <span class="muted">Sudah dibayar</span>
                <span><?= rupiah($so['total_dibayar'] ?? 0) ?></span>
            </div>
            <div class="total-row fw-bold">
                <span>Sisa Tagihan</span>
                <span><?= rupiah(max(0, (float) $so['total'] - (float) ($so['total_dibayar'] ?? 0))) ?></span>
            </div>
        </div>

        <div class="terbilang">
            <span class="muted">Terbilang:</span> <strong><?= e(terbilang($so['total'])) ?></strong>
        </div>

        <div class="signatures">
            <div class="signature">
                <div class="muted" style="font-size:11px">Hormat kami,</div>
                <div class="line"><?= APP_COMPANY ?></div>
            </div>
            <div class="signature">
                <div class="muted" style="font-size:11px">Diterima oleh,</div>
                <div class="line"><?= e($so['customer_nama']) ?></div>
            </div>
        </div>

        <div class="invoice-footer">
            Pembayaran melalui transfer ke rekening <strong>BCA 123-456-7890</strong> a.n. <?= APP_COMPANY ?>.
            Mohon cantumkan nomor invoice pada berita transfer. Invoice ini sah tanpa tanda tangan basah.
        </div>
    </div>
</div>
</body>
</html>
