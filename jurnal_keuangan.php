<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/accounting.php';
require_login();
require_permission('finance.read');

function valid_date_jurnal(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

$dari   = (string) query('dari', date('Y-m-01'));
$sampai = (string) query('sampai', date('Y-m-d'));
$jenis  = (string) query('jenis', '');

if (!valid_date_jurnal($dari)) {
    $dari = date('Y-m-01');
}
if (!valid_date_jurnal($sampai)) {
    $sampai = date('Y-m-d');
}
if (!in_array($jenis, ['', 'masuk', 'keluar'], true)) {
    $jenis = '';
}
if ($dari > $sampai) {
    [$dari, $sampai] = [$sampai, $dari];
}

/* ---------------------------------------------------------------------
|  Aksi POST (entri manual, hapus, sinkronisasi)
| -------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) post('action', '');

    try {
        if ($action === 'add_manual') {
            $tanggal    = (string) post('tanggal', date('Y-m-d'));
            $keterangan = trim((string) post('keterangan', ''));
            $jenisInput = (string) post('jenis', 'keluar');
            $nominal    = (float) post('nominal', 0);

            if (!valid_date_jurnal($tanggal)) {
                throw new RuntimeException('Tanggal tidak valid.');
            }
            if ($keterangan === '') {
                throw new RuntimeException('Keterangan wajib diisi.');
            }
            if (!in_array($jenisInput, ['masuk', 'keluar'], true)) {
                throw new RuntimeException('Jenis transaksi tidak valid.');
            }
            if ($nominal <= 0) {
                throw new RuntimeException('Nominal harus lebih besar dari 0.');
            }

            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    "INSERT INTO jurnal_keuangan (tanggal, ref_type, ref_id, ref_no, keterangan, jenis, nominal)
                     VALUES (?, 'manual', NULL, 'MANUAL', ?, ?, ?)"
                )->execute([$tanggal, $keterangan, $jenisInput, $nominal]);
                $journalId = (int) $pdo->lastInsertId();
                if ($jenisInput === 'masuk') {
                    $lines = [
                        ['account_code' => '1000', 'debit' => $nominal, 'credit' => 0],
                        ['account_code' => '4000', 'debit' => 0, 'credit' => $nominal],
                    ];
                } else {
                    $lines = [
                        ['account_code' => '5100', 'debit' => $nominal, 'credit' => 0],
                        ['account_code' => '1000', 'debit' => 0, 'credit' => $nominal],
                    ];
                }
                post_double_entry($pdo, $tanggal, $keterangan, 'cash_journal', $journalId, $lines);
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            set_flash('success', 'Entri ' . $jenisInput . ' manual berhasil ditambahkan.');
        } elseif ($action === 'delete_manual') {
            $id = (int) post('id', 0);

            $stmt = $pdo->prepare('SELECT ref_type FROM jurnal_keuangan WHERE id = ?');
            $stmt->execute([$id]);
            $refType = $stmt->fetchColumn();

            if ($refType === false) {
                throw new RuntimeException('Entri jurnal tidak ditemukan.');
            }
            if ($refType !== 'manual') {
                throw new RuntimeException('Entri otomatis dari transaksi tidak dapat dihapus dari jurnal.');
            }

            $pdo->beginTransaction();
            try {
                $pdo->prepare("DELETE FROM journal_entries WHERE source_type = 'cash_journal' AND source_id = ?")->execute([$id]);
                $pdo->prepare('DELETE FROM jurnal_keuangan WHERE id = ?')->execute([$id]);
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            set_flash('success', 'Entri jurnal manual berhasil dihapus.');
        } elseif ($action === 'sync') {
            $pdo->beginTransaction();

            try {
                $sqlPay = "INSERT IGNORE INTO jurnal_keuangan (tanggal, ref_type, ref_id, ref_no, keterangan, jenis, nominal)
                           SELECT b.tanggal, 'pembayaran', b.id,
                                  CONCAT('PAY/', DATE_FORMAT(b.tanggal, '%Y%m%d'), '/', LPAD(b.id, 4, '0')),
                                  CONCAT(CASE WHEN b.tipe = 'piutang' THEN 'Penerimaan piutang ' ELSE 'Pembayaran utang ' END,
                                         COALESCE(pn.invoice_no, pb.no_po, b.id)),
                                  CASE WHEN b.tipe = 'piutang' THEN 'masuk' ELSE 'keluar' END,
                                  b.nominal
                           FROM pembayaran b
                           LEFT JOIN penjualan pn ON pn.id = b.penjualan_id
                           LEFT JOIN pembelian pb ON pb.id = b.pembelian_id
                           LEFT JOIN jurnal_keuangan j ON j.ref_type = 'pembayaran' AND j.ref_id = b.id
                           WHERE j.id IS NULL";
                $inserted = $pdo->exec($sqlPay);
                $unposted = $pdo->query(
                    "SELECT j.id, j.tanggal, j.keterangan, j.jenis, j.nominal, j.ref_id, b.tipe
                     FROM jurnal_keuangan j
                     LEFT JOIN pembayaran b ON j.ref_type = 'pembayaran' AND b.id = j.ref_id
                     WHERE j.ref_type = 'pembayaran'
                       AND NOT EXISTS (
                           SELECT 1 FROM journal_entries e
                           WHERE (e.source_type = 'payment' AND e.source_id = j.ref_id)
                              OR (e.source_type = 'cash_journal' AND e.source_id = j.id)
                       )"
                )->fetchAll();
                foreach ($unposted as $row) {
                    if ($row['tipe'] === 'piutang') {
                        $lines = [
                            ['account_code' => '1000', 'debit' => (float) $row['nominal'], 'credit' => 0],
                            ['account_code' => '1100', 'debit' => 0, 'credit' => (float) $row['nominal']],
                        ];
                    } elseif ($row['tipe'] === 'utang') {
                        $lines = [
                            ['account_code' => '2000', 'debit' => (float) $row['nominal'], 'credit' => 0],
                            ['account_code' => '1000', 'debit' => 0, 'credit' => (float) $row['nominal']],
                        ];
                    } elseif ($row['jenis'] === 'masuk') {
                        $lines = [
                            ['account_code' => '1000', 'debit' => (float) $row['nominal'], 'credit' => 0],
                            ['account_code' => '4000', 'debit' => 0, 'credit' => (float) $row['nominal']],
                        ];
                    } else {
                        $lines = [
                            ['account_code' => '5100', 'debit' => (float) $row['nominal'], 'credit' => 0],
                            ['account_code' => '1000', 'debit' => 0, 'credit' => (float) $row['nominal']],
                        ];
                    }
                    post_double_entry($pdo, $row['tanggal'], $row['keterangan'], 'cash_journal', (int) $row['id'], $lines);
                }

                $pdo->commit();
                set_flash('success', 'Sinkronisasi selesai. ' . (int) $inserted . ' entri pembayaran baru ditambahkan.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }

    redirect('jurnal_keuangan.php?dari=' . urlencode($dari) . '&sampai=' . urlencode($sampai) . '&jenis=' . urlencode($jenis));
}

/* ---------------------------------------------------------------------
|  Data jurnal sesuai filter
| -------------------------------------------------------------------- */
$where  = ['tanggal >= ?', 'tanggal <= ?'];
$params = [$dari, $sampai];

if ($jenis !== '') {
    $where[]  = 'jenis = ?';
    $params[] = $jenis;
}

$stmt = $pdo->prepare(
    'SELECT * FROM jurnal_keuangan WHERE ' . implode(' AND ', $where) . ' ORDER BY tanggal ASC, id ASC'
);
$stmt->execute($params);
$jurnal = $stmt->fetchAll();

$totalMasuk  = 0.0;
$totalKeluar = 0.0;
foreach ($jurnal as $row) {
    if ($row['jenis'] === 'masuk') {
        $totalMasuk += (float) $row['nominal'];
    } else {
        $totalKeluar += (float) $row['nominal'];
    }
}
$saldo = $totalMasuk - $totalKeluar;

/* ---------------------------------------------------------------------
|  Export CSV
| -------------------------------------------------------------------- */
if (query('export') === 'csv') {
    $filename = 'jurnal_keuangan_' . str_replace('-', '', $dari) . '_' . str_replace('-', '', $sampai) . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, ['Tanggal', 'No Referensi', 'Keterangan', 'Sumber', 'Jenis', 'Nominal']);
    foreach ($jurnal as $row) {
        fputcsv($output, [
            $row['tanggal'],
            $row['ref_no'],
            $row['keterangan'],
            ucfirst($row['ref_type']),
            $row['jenis'] === 'masuk' ? 'Kas Masuk' : 'Kas Keluar',
            number_format((float) $row['nominal'], 2, '.', ''),
        ]);
    }
    fputcsv($output, []);
    fputcsv($output, ['', '', 'TOTAL KAS MASUK', '', '', number_format($totalMasuk, 2, '.', '')]);
    fputcsv($output, ['', '', 'TOTAL KAS KELUAR', '', '', number_format($totalKeluar, 2, '.', '')]);
    fputcsv($output, ['', '', 'SALDO', '', '', number_format($saldo, 2, '.', '')]);

    fclose($output);
    exit;
}

$sumberBadge = [
    'pembayaran'       => ['Pembayaran', 'success'],
    'retur_penjualan'  => ['Retur Penjualan', 'danger'],
    'retur_pembelian'  => ['Retur Pembelian', 'warning'],
    'penjualan'        => ['Penjualan', 'success'],
    'pembelian'        => ['Pembelian', 'warning'],
    'manual'           => ['Manual', 'info'],
];

$page_title = 'Jurnal Keuangan';
$active     = 'jurnal';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Laporan &amp; Keuangan <i class="bi bi-chevron-right"></i> Jurnal</div>
        <h1>Jurnal Keuangan</h1>
        <p>Buku kas masuk/keluar dari pembayaran piutang, pembayaran utang, retur, dan entri manual.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-light border" type="button" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print / PDF
        </button>
        <a class="btn btn-light border" href="jurnal_keuangan.php?<?= e(http_build_query(['dari' => $dari, 'sampai' => $sampai, 'jenis' => $jenis, 'export' => 'csv'])) ?>">
            <i class="bi bi-file-earmark-excel me-1"></i> Export CSV
        </a>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalManual">
            <i class="bi bi-plus-lg me-1"></i> Entri Manual
        </button>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-arrow-down-left-circle"></i></div>
            <div>
                <div class="stat-label">Kas Masuk</div>
                <div class="stat-value text-success"><?= rupiah($totalMasuk) ?></div>
                <div class="stat-hint">Piutang, retur &amp; entri manual</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon red"><i class="bi bi-arrow-up-right-circle"></i></div>
            <div>
                <div class="stat-label">Kas Keluar</div>
                <div class="stat-value text-danger"><?= rupiah($totalKeluar) ?></div>
                <div class="stat-hint">Utang, retur &amp; beban</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon <?= $saldo >= 0 ? 'blue' : 'red' ?>"><i class="bi bi-wallet2"></i></div>
            <div>
                <div class="stat-label">Saldo Periode</div>
                <div class="stat-value <?= $saldo >= 0 ? '' : 'text-danger' ?>"><?= rupiah($saldo) ?></div>
                <div class="stat-hint">Masuk dikurangi keluar</div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3 no-print">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-lg-8">
                <form method="get" class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="dari">Dari Tanggal</label>
                        <input type="date" class="form-control" id="dari" name="dari" value="<?= e($dari) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="sampai">Sampai Tanggal</label>
                        <input type="date" class="form-control" id="sampai" name="sampai" value="<?= e($sampai) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="jenis">Jenis</label>
                        <select class="form-select" id="jenis" name="jenis">
                            <option value="">Semua</option>
                            <option value="masuk" <?= selected($jenis, 'masuk') ?>>Kas Masuk</option>
                            <option value="keluar" <?= selected($jenis, 'keluar') ?>>Kas Keluar</option>
                        </select>
                    </div>
                    <div class="col-12 d-flex gap-2">
                        <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Terapkan</button>
                        <a href="jurnal_keuangan.php" class="btn btn-light border">Reset</a>
                    </div>
                </form>
            </div>
            <div class="col-lg-4 d-flex justify-content-lg-end">
                <form method="post" onsubmit="return confirm('Sinkronkan entri jurnal dari semua pembayaran yang belum tercatat? Entri yang sudah ada tidak akan terduplikasi.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="sync">
                    <button type="submit" class="btn btn-light border" title="Ambil ulang dari pembayaran">
                        <i class="bi bi-arrow-repeat me-1"></i> Sinkronkan Pembayaran
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-cash-stack me-1 text-primary"></i> Buku Jurnal</h6>
        <span class="sub"><?= number_format(count($jurnal), 0, ',', '.') ?> entri</span>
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
                        <th>Referensi</th>
                        <th>Keterangan</th>
                        <th>Sumber</th>
                        <th>Jenis</th>
                        <th class="text-end">Nominal</th>
                        <th class="text-end no-sort no-print">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jurnal as $row): ?>
                        <?php [$sumber, $warna] = $sumberBadge[$row['ref_type']] ?? ['Lainnya', 'secondary']; ?>
                        <tr>
                            <td style="font-size:12.5px" data-order="<?= e($row['tanggal']) ?>"><?= e(tanggal_id($row['tanggal'])) ?></td>
                            <td class="mono"><?= e($row['ref_no'] ?: '-') ?></td>
                            <td><?= e($row['keterangan']) ?></td>
                            <td>
                                <span class="badge rounded-pill bg-<?= $warna ?>-subtle text-<?= $warna ?>-emphasis border border-<?= $warna ?>-subtle"><?= e($sumber) ?></span>
                            </td>
                            <td>
                                <?php if ($row['jenis'] === 'masuk'): ?>
                                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle">Kas Masuk</span>
                                <?php else: ?>
                                    <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle">Kas Keluar</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end money fw-semibold <?= $row['jenis'] === 'masuk' ? 'text-success' : 'text-danger' ?>" data-order="<?= (float) $row['nominal'] ?>">
                                <?= $row['jenis'] === 'masuk' ? '+' : '-' ?><?= rupiah($row['nominal']) ?>
                            </td>
                            <td class="text-end no-print">
                                <?php if ($row['ref_type'] === 'manual'): ?>
                                    <form method="post" class="d-inline"
                                          onsubmit="return confirm('Hapus entri manual ini?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_manual">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-light border text-danger" title="Hapus">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size:11px">otomatis</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="5" class="text-end">Total kas masuk / keluar / saldo</td>
                        <td class="text-end money">
                            <span class="text-success">+<?= rupiah($totalMasuk) ?></span><br>
                            <span class="text-danger">-<?= rupiah($totalKeluar) ?></span><br>
                            <span><?= rupiah($saldo) ?></span>
                        </td>
                        <td class="no-print"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalManual" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_manual">

            <div class="modal-header">
                <h5 class="modal-title">Entri Kas Manual</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label required" for="manualTanggal">Tanggal</label>
                        <input type="date" class="form-control" id="manualTanggal" name="tanggal" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label required" for="manualJenis">Jenis</label>
                        <select class="form-select" id="manualJenis" name="jenis" required>
                            <option value="keluar">Kas Keluar (beban/pengeluaran)</option>
                            <option value="masuk">Kas Masuk (pendapatan lain)</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label required" for="manualKeterangan">Keterangan</label>
                        <input type="text" class="form-control" id="manualKeterangan" name="keterangan"
                               maxlength="255" placeholder="contoh: Beban listrik & internet" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label required" for="manualNominal">Nominal</label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="number" class="form-control" id="manualNominal" name="nominal"
                                   min="1" step="0.01" placeholder="0" required>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i> Simpan Entri</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
