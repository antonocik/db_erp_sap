<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/inventory.php';
require_login();
require_permission('inventory.read');

function valid_date(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

$produkId = (int) query('produk_id', 0);
$gudangId = (int) query('gudang_id', 0);
$dari     = (string) query('dari', date('Y-m-d', strtotime('-90 days')));
$sampai   = (string) query('sampai', date('Y-m-d'));
$tipe     = (string) query('tipe', '');

if (!valid_date($dari)) {
    $dari = date('Y-m-d', strtotime('-90 days'));
}
if (!valid_date($sampai)) {
    $sampai = date('Y-m-d');
}
if (!in_array($tipe, ['', 'masuk', 'keluar'], true)) {
    $tipe = '';
}
if ($dari > $sampai) {
    [$dari, $sampai] = [$sampai, $dari];
}

$produkList = $pdo->query('SELECT * FROM produk WHERE deleted_at IS NULL ORDER BY nama ASC')->fetchAll();
$warehouses = active_warehouses($pdo);
if ($gudangId > 0 && !array_filter($warehouses, static fn(array $warehouse): bool => (int) $warehouse['id'] === $gudangId)) {
    $gudangId = 0;
}
$stockSummary = [];
if ($gudangId > 0) {
    $stockStmt = $pdo->prepare('SELECT produk_id, qty FROM stok_gudang WHERE gudang_id = ?');
    $stockStmt->execute([$gudangId]);
    foreach ($stockStmt->fetchAll() as $stockRow) {
        $stockSummary[(int) $stockRow['produk_id']] = (float) $stockRow['qty'];
    }
}
$produkTerpilih = null;
foreach ($produkList as $p) {
    if ((int) $p['id'] === $produkId) {
        $produkTerpilih = $p;
        break;
    }
}

$where  = ['m.tanggal >= ?', 'm.tanggal < DATE_ADD(?, INTERVAL 1 DAY)'];
$params = [$dari, $sampai];

if ($produkTerpilih) {
    $where[]  = 'm.produk_id = ?';
    $params[] = $produkId;
}
if ($gudangId > 0) {
    $where[] = 'm.gudang_id = ?';
    $params[] = $gudangId;
}
if ($tipe === 'masuk') {
    $where[] = 'm.qty_masuk > 0';
} elseif ($tipe === 'keluar') {
    $where[] = 'm.qty_keluar > 0';
}

$sql = 'SELECT m.*, p.kode, p.nama, p.satuan, g.nama AS gudang_nama
        FROM mutasi_stok m
        JOIN produk p ON p.id = m.produk_id
        JOIN gudang g ON g.id = m.gudang_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY m.tanggal ASC, m.id ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$mutasi = $stmt->fetchAll();

$totalMasuk  = 0.0;
$totalKeluar = 0.0;
foreach ($mutasi as $m) {
    $totalMasuk += (float) $m['qty_masuk'];
    $totalKeluar += (float) $m['qty_keluar'];
}

$refLabel = [
    'opening'    => ['Saldo Awal', 'info'],
    'pembelian'  => ['Pembelian', 'success'],
    'penjualan'  => ['Penjualan', 'danger'],
    'retur_pembelian' => ['Retur Pembelian', 'warning'],
    'retur_penjualan' => ['Retur Penjualan', 'info'],
    'opname'     => ['Stock Opname', 'primary'],
    'adjustment' => ['Penyesuaian', 'warning'],
];

$page_title = 'Kartu Stok';
$active     = 'kartu_stok';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Laporan <i class="bi bi-chevron-right"></i> Kartu Stok</div>
        <h1>Kartu Stok / Mutasi Persediaan</h1>
        <p>Riwayat barang masuk/keluar dari pembelian, penjualan, retur, dan opname, lengkap dengan saldo berjalan.</p>
    </div>
    <button type="button" class="btn btn-light border" onclick="window.print()">
        <i class="bi bi-printer me-1"></i> Cetak Laporan
    </button>
</div>

<div class="card mb-3 no-print">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-lg-4 col-md-6">
                <label class="form-label" for="filterProduk">Produk</label>
                <select class="form-select" id="filterProduk" name="produk_id">
                    <option value="0">Semua produk</option>
                    <?php foreach ($produkList as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= selected($produkId, $p['id']) ?>>
                            <?= e($p['kode']) ?> — <?= e($p['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2 col-md-6">
                <label class="form-label" for="filterDari">Dari Tanggal</label>
                <input type="date" class="form-control" id="filterDari" name="dari" value="<?= e($dari) ?>">
            </div>
            <div class="col-lg-2 col-md-6">
                <label class="form-label" for="filterSampai">Sampai Tanggal</label>
                <input type="date" class="form-control" id="filterSampai" name="sampai" value="<?= e($sampai) ?>">
            </div>
            <div class="col-lg-2 col-md-6">
                <label class="form-label" for="filterTipe">Jenis Mutasi</label>
                <select class="form-select" id="filterTipe" name="tipe">
                    <option value="">Semua</option>
                    <option value="masuk" <?= selected($tipe, 'masuk') ?>>Barang Masuk</option>
                    <option value="keluar" <?= selected($tipe, 'keluar') ?>>Barang Keluar</option>
                </select>
            </div>
            <div class="col-lg-2 col-md-6">
                <label class="form-label" for="filterGudang">Gudang</label>
                <select class="form-select" id="filterGudang" name="gudang_id">
                    <option value="0">Semua gudang</option>
                    <?php foreach ($warehouses as $warehouse): ?>
                        <option value="<?= (int) $warehouse['id'] ?>" <?= selected($gudangId, $warehouse['id']) ?>>
                            <?= e($warehouse['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2 col-md-6 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
                <a href="kartu_stok.php" class="btn btn-light border" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-box-arrow-in-down"></i></div>
            <div>
                <div class="stat-label">Total Barang Masuk</div>
                <div class="stat-value"><?= format_qty($totalMasuk) ?></div>
                <div class="stat-hint">Periode <?= e(tanggal_id($dari)) ?> – <?= e(tanggal_id($sampai)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon red"><i class="bi bi-box-arrow-up"></i></div>
            <div>
                <div class="stat-label">Total Barang Keluar</div>
                <div class="stat-value"><?= format_qty($totalKeluar) ?></div>
                <div class="stat-hint">Dari penjualan &amp; penyesuaian</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-boxes"></i></div>
            <div>
                <div class="stat-label"><?= $produkTerpilih ? 'Stok Saat Ini' : 'Nilai Persediaan' ?></div>
                <div class="stat-value">
                    <?php if ($produkTerpilih): ?>
                        <?= format_qty($gudangId > 0 ? ($stockSummary[$produkId] ?? 0) : $produkTerpilih['stok']) ?>
                        <span class="fs-6 text-muted"><?= e($produkTerpilih['satuan']) ?></span>
                    <?php else: ?>
                        <?php
                        $nilaiTotal = 0.0;
                        foreach ($produkList as $p) {
                            $stokProduk = $gudangId > 0
                                ? ($stockSummary[(int) $p['id']] ?? 0)
                                : (float) $p['stok'];
                            $nilaiTotal += $stokProduk * (float) $p['harga_beli'];
                        }
                        echo rupiah($nilaiTotal);
                        ?>
                    <?php endif; ?>
                </div>
                <div class="stat-hint">
                    <?= $produkTerpilih
                        ? e($produkTerpilih['kode']) . ' — ' . e($produkTerpilih['nama'])
                        : ($gudangId > 0 ? 'Gudang terpilih' : 'Seluruh produk') ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h6><i class="bi bi-journal-text me-1 text-primary"></i> Riwayat Mutasi</h6>
        <span class="sub"><?= number_format(count($mutasi), 0, ',', '.') ?> baris</span>
        <span class="ms-auto badge rounded-pill bg-light text-dark border">
            <?= e(tanggal_id($dari)) ?> – <?= e(tanggal_id($sampai)) ?>
        </span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Gudang</th>
                        <?php if (!$produkTerpilih): ?><th>Produk</th><?php endif; ?>
                        <th>Referensi</th>
                        <th>Keterangan</th>
                        <th class="text-end">Masuk</th>
                        <th class="text-end">Keluar</th>
                        <th class="text-end">Saldo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mutasi as $m): ?>
                        <?php
                        [$label, $color] = $refLabel[$m['ref_type']] ?? ['Lainnya', 'secondary'];
                        ?>
                        <tr>
                            <td data-order="<?= e($m['tanggal']) ?>">
                                <div class="fw-semibold" style="font-size:12.5px"><?= e(tanggal_id(substr((string) $m['tanggal'], 0, 10))) ?></div>
                                <div class="cell-sub"><?= e(substr((string) $m['tanggal'], 11, 5)) ?></div>
                            </td>
                            <td><?= e($m['gudang_nama']) ?></td>
                            <?php if (!$produkTerpilih): ?>
                                <td>
                                    <div class="cell-title"><?= e($m['nama']) ?></div>
                                    <div class="cell-sub mono"><?= e($m['kode']) ?></div>
                                </td>
                            <?php endif; ?>
                            <td>
                                <span class="badge rounded-pill bg-<?= $color ?>-subtle text-<?= $color ?>-emphasis border border-<?= $color ?>-subtle"><?= e($label) ?></span>
                                <div class="cell-sub mono"><?= e($m['ref_no'] ?: '-') ?></div>
                            </td>
                            <td class="text-muted" style="font-size:12.5px;max-width:280px"><?= e($m['keterangan'] ?: '-') ?></td>
                            <td class="text-end money text-success" data-order="<?= (float) $m['qty_masuk'] ?>">
                                <?= (float) $m['qty_masuk'] > 0 ? '+' . format_qty($m['qty_masuk']) : '-' ?>
                            </td>
                            <td class="text-end money text-danger" data-order="<?= (float) $m['qty_keluar'] ?>">
                                <?= (float) $m['qty_keluar'] > 0 ? '-' . format_qty($m['qty_keluar']) : '-' ?>
                            </td>
                            <td class="text-end money fw-semibold" data-order="<?= (float) $m['stok_akhir'] ?>">
                                <?= format_qty($m['stok_akhir']) ?>
                                <?php if ($produkTerpilih): ?>
                                    <span class="text-muted" style="font-size:10.5px"><?= e($produkTerpilih['satuan']) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="<?= $produkTerpilih ? 4 : 5 ?>" class="text-end">Total mutasi periode ini</td>
                        <td class="text-end money text-success">+<?= format_qty($totalMasuk) ?></td>
                        <td class="text-end money text-danger">-<?= format_qty($totalKeluar) ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-clipboard-data me-1 text-primary"></i> Ringkasan Stok per Produk</h6>
        <a href="produk.php" class="ms-auto btn btn-sm btn-light border no-print">Kelola produk</a>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th>Satuan</th>
                        <th class="text-end">Harga Beli</th>
                        <th class="text-end"><?= $gudangId > 0 ? 'Stok Gudang' : 'Stok Total' ?></th>
                        <th class="text-end">Nilai Persediaan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($produkList as $p): ?>
                    <?php $stokProduk = $gudangId > 0 ? ($stockSummary[(int) $p['id']] ?? 0) : (float) $p['stok']; ?>
                        <tr>
                            <td>
                                <div class="cell-title"><?= e($p['nama']) ?></div>
                                <div class="cell-sub mono"><?= e($p['kode']) ?></div>
                            </td>
                            <td><span class="badge rounded-pill bg-light text-dark border"><?= e($p['satuan']) ?></span></td>
                            <td class="text-end money"><?= rupiah($p['harga_beli']) ?></td>
                            <td class="text-end money fw-semibold"><?= format_qty($stokProduk) ?></td>
                            <td class="text-end money"><?= rupiah($stokProduk * (float) $p['harga_beli']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
