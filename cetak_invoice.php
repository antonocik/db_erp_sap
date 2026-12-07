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

$isNew = query('baru') === '1';
$company = company_profile();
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
    <style>
        :root { --accent: #0f7a5a; --border: #dde4dc; --muted: #6b7871; }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            background: #eef1ea;
            color: #17231f;
            font-size: 13px;
        }
        .invoice-wrap { max-width: 840px; margin: 28px auto; padding: 0 14px 40px; }
        .invoice-sheet {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 14px;
            box-shadow: 0 24px 60px -36px rgba(7, 17, 14, 0.42);
            padding: 42px 44px;
        }
        .invoice-brand { display: flex; justify-content: space-between; gap: 24px; flex-wrap: wrap; }
        .brand-mark {
            width: 46px; height: 46px; border-radius: 13px; display: grid; place-items: center;
            background: linear-gradient(145deg, #168b6b, #0a5c44); color: #fff; font-size: 22px;
            box-shadow: 0 12px 26px -15px rgba(15, 122, 90, 0.9);
        }
        .invoice-title { font-size: 26px; font-weight: 800; letter-spacing: 0.14em; color: #0a1c17; }
        .muted { color: var(--muted); }
        .meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin: 30px 0 24px; }
        .meta-label { font-size: 10px; letter-spacing: 0.12em; text-transform: uppercase; color: var(--muted); font-weight: 600; margin-bottom: 5px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.items th {
            font-size: 9.5px; text-transform: uppercase; letter-spacing: 0.1em; color: #738078; font-weight: 700;
            border-bottom: 1px solid var(--border); padding: 10px 8px; text-align: left; background: #f7f9f5;
        }
        table.items td { padding: 11px 8px; border-bottom: 1px solid #edf1ea; vertical-align: top; }
        table.items th.num, table.items td.num { text-align: right; }
        .total-box { margin-left: auto; width: 300px; margin-top: 18px; }
        .total-row { display: flex; justify-content: space-between; padding: 6px 0; }
        .total-row.grand { border-top: 1px solid var(--border); margin-top: 6px; padding-top: 12px; font-size: 16px; font-weight: 700; }
        .terbilang {
            background: #f7f9f4; border: 1px dashed #cfd9cf; border-radius: 10px;
            padding: 10px 14px; font-size: 12px; margin-top: 18px;
        }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 46px; }
        .signature { text-align: center; }
        .signature .line { margin-top: 62px; border-top: 1px solid #b9c3d4; padding-top: 6px; font-size: 12px; }
        .invoice-footer { margin-top: 30px; padding-top: 14px; border-top: 1px solid var(--border); font-size: 10.5px; color: var(--muted); }
        .toolbar { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 16px; }
        @media print {
            @page { size: A4; margin: 14mm; }
            body { background: #fff; font-size: 11.5px; }
            .invoice-wrap { max-width: none; margin: 0; padding: 0; }
            .invoice-sheet { box-shadow: none; border-radius: 0; padding: 0; }
            .no-print { display: none !important; }
            .signatures { margin-top: 40px; }
        }
    </style>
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
                    <div class="fw-bold" style="font-size:17px"><?= e($company['nama_perusahaan']) ?></div>
                    <div class="muted" style="font-size:11.5px"><?= e($company['alamat'] ?: '-') ?></div>
                    <div class="muted" style="font-size:11.5px">
                        <?= e($company['telepon'] ?: '-') ?> &middot; <?= e($company['email'] ?: '-') ?>
                    </div>
                    <?php if ($company['npwp'] !== ''): ?>
                        <div class="muted" style="font-size:11.5px">NPWP: <?= e($company['npwp']) ?></div>
                    <?php endif; ?>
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
                        <td class="num fw-semibold"><?= rupiah($d['subtotal']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="total-box">
            <div class="total-row">
                <span class="muted">Subtotal</span>
                <span class="fw-semibold"><?= rupiah($so['total']) ?></span>
            </div>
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
                <div class="line"><?= e($company['nama_perusahaan']) ?></div>
            </div>
            <div class="signature">
                <div class="muted" style="font-size:11px">Diterima oleh,</div>
                <div class="line"><?= e($so['customer_nama']) ?></div>
            </div>
        </div>

        <div class="invoice-footer">
            <?php if ($company['nama_bank'] !== '' || $company['nomor_rekening'] !== ''): ?>
                Pembayaran melalui transfer ke rekening
                <strong><?= e(trim($company['nama_bank'] . ' ' . $company['nomor_rekening'])) ?></strong>
                <?php if ($company['nama_pemilik_rekening'] !== ''): ?>
                    a.n. <?= e($company['nama_pemilik_rekening']) ?>.
                <?php else: ?>
                    .
                <?php endif; ?>
            <?php endif; ?>
            Mohon cantumkan nomor invoice pada berita transfer. Invoice ini sah tanpa tanda tangan basah.
        </div>
    </div>
</div>
</body>
</html>
