<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/accounting.php';
require_login();

$tipe = (string) query('tipe', 'piutang');
if (!in_array($tipe, ['piutang', 'utang'], true)) {
    $tipe = 'piutang';
}
$permission = $tipe === 'piutang' ? 'finance.payment.customer' : 'finance.payment.supplier';
if (!can($permission)) {
    set_flash('danger', 'Anda tidak memiliki hak akses ke halaman pembayaran ini.');
    redirect('index.php');
}

$refId = (int) query('id', 0);

function next_payment_no(PDO $pdo, string $tanggal): string
{
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $no = next_document_no($pdo, 'PAY', $tanggal);
        $stmt = $pdo->prepare('SELECT 1 FROM jurnal_keuangan WHERE ref_no = ? LIMIT 1');
        $stmt->execute([$no]);
        if (!$stmt->fetchColumn()) {
            return $no;
        }
    }

    throw new RuntimeException('Gagal membuat nomor pembayaran unik.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) post('action', '');
    $postTipe = (string) post('tipe', $tipe);
    if (!in_array($postTipe, ['piutang', 'utang'], true)) {
        $postTipe = 'piutang';
    }
    $postPermission = $postTipe === 'piutang' ? 'finance.payment.customer' : 'finance.payment.supplier';
    if (!can($postPermission)) {
        set_flash('danger', 'Anda tidak memiliki hak akses untuk aksi ini.');
        redirect('pembayaran.php?tipe=' . urlencode($postTipe));
    }

    try {
        if ($action === 'save') {
            $documentId = (int) post('document_id', 0);
            $tanggal    = (string) post('tanggal', date('Y-m-d'));
            $nominal    = (float) post('nominal', 0);
            $metode     = (string) post('metode', 'transfer');
            $referensi  = trim((string) post('no_referensi', ''));
            $catatan    = trim((string) post('catatan', ''));

            $parsedTanggal = DateTime::createFromFormat('Y-m-d', $tanggal);
            if (!$parsedTanggal || $parsedTanggal->format('Y-m-d') !== $tanggal) {
                throw new RuntimeException('Tanggal pembayaran tidak valid.');
            }
            if ($nominal <= 0) {
                throw new RuntimeException('Nominal pembayaran harus lebih besar dari 0.');
            }
            if (!in_array($metode, ['cash', 'transfer', 'giro', 'lainnya'], true)) {
                throw new RuntimeException('Metode pembayaran tidak valid.');
            }

            $pdo->beginTransaction();

            try {
                if ($postTipe === 'piutang') {
                    $stmt = $pdo->prepare(
                        'SELECT p.*, m.nama AS mitra_nama
                         FROM penjualan p
                         JOIN mitra m ON m.id = p.customer_id
                         WHERE p.id = ? AND p.status = \'Delivered\'
                         FOR UPDATE'
                    );
                } else {
                    $stmt = $pdo->prepare(
                        'SELECT p.*, m.nama AS mitra_nama
                         FROM pembelian p
                         JOIN mitra m ON m.id = p.supplier_id
                         WHERE p.id = ? AND p.status = \'Completed\'
                         FOR UPDATE'
                    );
                }
                $stmt->execute([$documentId]);
                $document = $stmt->fetch();

                if (!$document) {
                    throw new RuntimeException('Dokumen pembayaran tidak ditemukan atau belum selesai.');
                }

                $outstanding = round((float) $document['total'] - (float) $document['total_dibayar'], 2);
                if ($nominal > $outstanding + 0.0001) {
                    throw new RuntimeException('Nominal melebihi sisa tagihan (' . rupiah($outstanding) . ').');
                }

                $insert = $pdo->prepare(
                    'INSERT INTO pembayaran
                        (tipe, penjualan_id, pembelian_id, tanggal, nominal, metode, no_referensi, catatan, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $insert->execute([
                    $postTipe,
                    $postTipe === 'piutang' ? $documentId : null,
                    $postTipe === 'utang' ? $documentId : null,
                    $tanggal,
                    $nominal,
                    $metode,
                    $referensi !== '' ? $referensi : null,
                    $catatan !== '' ? $catatan : null,
                    (int) auth_user()['id'],
                ]);
                $paymentId = (int) $pdo->lastInsertId();

                $totalPaid = round((float) $document['total_dibayar'] + $nominal, 2);
                $statusBayar = $totalPaid >= (float) $document['total'] - 0.0001 ? 'Lunas' : 'Sebagian';
                $table = $postTipe === 'piutang' ? 'penjualan' : 'pembelian';
                $pdo->prepare("UPDATE {$table} SET total_dibayar = ?, status_bayar = ? WHERE id = ?")
                    ->execute([$totalPaid, $statusBayar, $documentId]);

                $noPay = next_payment_no($pdo, $tanggal);
                $pdo->prepare(
                    "INSERT INTO jurnal_keuangan
                        (tanggal, ref_type, ref_id, ref_no, keterangan, jenis, nominal)
                     VALUES (?, 'pembayaran', ?, ?, ?, ?, ?)"
                )->execute([
                    $tanggal,
                    $paymentId,
                    $noPay,
                    ($postTipe === 'piutang' ? 'Penerimaan piutang ' : 'Pembayaran utang ')
                        . ($document['invoice_no'] ?? $document['no_po']),
                    $postTipe === 'piutang' ? 'masuk' : 'keluar',
                    $nominal,
                ]);

                if ($postTipe === 'piutang') {
                    post_double_entry($pdo, $tanggal, 'Penerimaan piutang ' . ($document['invoice_no'] ?? ''), 'payment', $paymentId, [
                        ['account_code' => '1000', 'debit' => $nominal, 'credit' => 0],
                        ['account_code' => '1100', 'debit' => 0, 'credit' => $nominal],
                    ]);
                } else {
                    post_double_entry($pdo, $tanggal, 'Pembayaran utang ' . ($document['no_po'] ?? ''), 'payment', $paymentId, [
                        ['account_code' => '2000', 'debit' => $nominal, 'credit' => 0],
                        ['account_code' => '1000', 'debit' => 0, 'credit' => $nominal],
                    ]);
                }

                audit_log('create', 'finance_payment', 'pembayaran', $paymentId, null, [
                    'tipe' => $postTipe,
                    'document_id' => $documentId,
                    'nominal' => $nominal,
                    'metode' => $metode,
                    'no_referensi' => $referensi,
                ]);

                $pdo->commit();
                set_flash('success', 'Pembayaran ' . $noPay . ' sebesar ' . rupiah($nominal) . ' berhasil dicatat.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'delete') {
            if (!has_role('Admin')) {
                throw new RuntimeException('Hanya Admin yang dapat menghapus pembayaran.');
            }

            $id = (int) post('id', 0);
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('SELECT * FROM pembayaran WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $payment = $stmt->fetch();
                if (!$payment) {
                    throw new RuntimeException('Pembayaran tidak ditemukan.');
                }

                $pdo->prepare(
                    "DELETE e FROM journal_entries e
                     JOIN jurnal_keuangan j ON e.source_type = 'cash_journal' AND e.source_id = j.id
                     WHERE j.ref_type = 'pembayaran' AND j.ref_id = ?"
                )->execute([$id]);
                $pdo->prepare("DELETE FROM jurnal_keuangan WHERE ref_type = 'pembayaran' AND ref_id = ?")
                    ->execute([$id]);
                $pdo->prepare("DELETE FROM journal_entries WHERE source_type = 'payment' AND source_id = ?")
                    ->execute([$id]);
                $pdo->prepare('DELETE FROM pembayaran WHERE id = ?')->execute([$id]);

                $table = $payment['tipe'] === 'piutang' ? 'penjualan' : 'pembelian';
                $documentId = (int) ($payment['penjualan_id'] ?? $payment['pembelian_id']);
                $stmt = $pdo->prepare("SELECT COALESCE(SUM(nominal), 0) FROM pembayaran WHERE id <> ? AND " .
                    ($payment['tipe'] === 'piutang' ? 'penjualan_id' : 'pembelian_id') . ' = ?');
                $stmt->execute([$id, $documentId]);
                $paid = (float) $stmt->fetchColumn();

                $stmt = $pdo->prepare("SELECT total FROM {$table} WHERE id = ?");
                $stmt->execute([$documentId]);
                $total = (float) $stmt->fetchColumn();
                $statusBayar = $paid <= 0 ? 'Belum Bayar' : ($paid >= $total - 0.0001 ? 'Lunas' : 'Sebagian');
                $pdo->prepare("UPDATE {$table} SET total_dibayar = ?, status_bayar = ? WHERE id = ?")
                    ->execute([$paid, $statusBayar, $documentId]);

                audit_log('delete', 'finance_payment', 'pembayaran', $id, $payment, null);
                $pdo->commit();
                set_flash('success', 'Pembayaran berhasil dihapus dan saldo tagihan diperbarui.');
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

    redirect('pembayaran.php?tipe=' . urlencode($postTipe));
}

$documents = [];
if ($tipe === 'piutang') {
    $documents = $pdo->query(
        "SELECT p.id, p.invoice_no AS no_dokumen, p.tanggal, p.jatuh_tempo, p.total,
                p.total_dibayar, (p.total - p.total_dibayar) AS sisa, p.status_bayar,
                m.nama AS mitra_nama, m.kode AS mitra_kode,
                DATEDIFF(CURDATE(), p.jatuh_tempo) AS umur_hari
         FROM penjualan p
         JOIN mitra m ON m.id = p.customer_id
         WHERE p.status = 'Delivered' AND p.total > p.total_dibayar
         ORDER BY p.jatuh_tempo ASC, p.id ASC"
    )->fetchAll();
} else {
    $documents = $pdo->query(
        "SELECT p.id, p.no_po AS no_dokumen, p.tanggal, p.jatuh_tempo, p.total,
                p.total_dibayar, (p.total - p.total_dibayar) AS sisa, p.status_bayar,
                m.nama AS mitra_nama, m.kode AS mitra_kode,
                DATEDIFF(CURDATE(), p.jatuh_tempo) AS umur_hari
         FROM pembelian p
         JOIN mitra m ON m.id = p.supplier_id
         WHERE p.status = 'Completed' AND p.total > p.total_dibayar
         ORDER BY p.jatuh_tempo ASC, p.id ASC"
    )->fetchAll();
}

$totalOutstanding = 0.0;
$totalOverdue = 0.0;
foreach ($documents as $doc) {
    $totalOutstanding += (float) $doc['sisa'];
    if ($doc['jatuh_tempo'] !== null && strtotime((string) $doc['jatuh_tempo']) < strtotime(date('Y-m-d'))) {
        $totalOverdue += (float) $doc['sisa'];
    }
}

$history = $pdo->prepare(
    "SELECT b.*, u.nama AS user_nama,
            COALESCE(pn.invoice_no, pb.no_po) AS no_dokumen,
            COALESCE(pn.jatuh_tempo, pb.jatuh_tempo) AS jatuh_tempo,
            m.nama AS mitra_nama
     FROM pembayaran b
     LEFT JOIN penjualan pn ON pn.id = b.penjualan_id
     LEFT JOIN pembelian pb ON pb.id = b.pembelian_id
     LEFT JOIN mitra m ON m.id = COALESCE(pn.customer_id, pb.supplier_id)
     LEFT JOIN users u ON u.id = b.created_by
     WHERE b.tipe = ?
     ORDER BY b.tanggal DESC, b.id DESC
     LIMIT 100"
);
$history->execute([$tipe]);
$history = $history->fetchAll();

$selectedDocument = null;
foreach ($documents as $doc) {
    if ((int) $doc['id'] === $refId) {
        $selectedDocument = $doc;
        break;
    }
}

$page_title = 'Pembayaran ' . ($tipe === 'piutang' ? 'Piutang' : 'Utang');
$active     = $tipe === 'piutang' ? 'pembayaran_piutang' : 'pembayaran_utang';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Keuangan <i class="bi bi-chevron-right"></i> Pembayaran</div>
        <h1>Pembayaran <?= $tipe === 'piutang' ? 'Piutang' : 'Utang' ?></h1>
        <p>Catat pembayaran customer dan supplier. Saldo tagihan diperbarui otomatis.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="pembayaran.php?tipe=piutang" class="btn <?= $tipe === 'piutang' ? 'btn-primary' : 'btn-light border' ?>">
            <i class="bi bi-arrow-down-left me-1"></i> Piutang
        </a>
        <a href="pembayaran.php?tipe=utang" class="btn <?= $tipe === 'utang' ? 'btn-primary' : 'btn-light border' ?>">
            <i class="bi bi-arrow-up-right me-1"></i> Utang
        </a>
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalPembayaran">
            <i class="bi bi-plus-lg me-1"></i> Catat Pembayaran
        </button>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-wallet2"></i></div>
            <div>
                <div class="stat-label">Outstanding</div>
                <div class="stat-value"><?= rupiah($totalOutstanding) ?></div>
                <div class="stat-hint"><?= count($documents) ?> dokumen terbuka</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-clock-history"></i></div>
            <div>
                <div class="stat-label">Jatuh Tempo</div>
                <div class="stat-value"><?= rupiah($totalOverdue) ?></div>
                <div class="stat-hint">Perlu ditindaklanjuti</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="stat-label">Riwayat Pembayaran</div>
                <div class="stat-value"><?= number_format(count($history), 0, ',', '.') ?></div>
                <div class="stat-hint">Maksimal 100 terakhir</div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h6><i class="bi bi-list-check me-1 text-primary"></i> Tagihan Terbuka</h6>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Dokumen / Mitra</th>
                        <th>Tanggal</th>
                        <th>Jatuh Tempo</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Dibayar</th>
                        <th class="text-end">Sisa</th>
                        <th>Status</th>
                        <th class="text-end no-sort">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($documents as $doc): ?>
                        <?php
                        $overdue = $doc['jatuh_tempo'] && strtotime((string) $doc['jatuh_tempo']) < strtotime(date('Y-m-d'));
                        ?>
                        <tr>
                            <td>
                                <div class="cell-title mono"><?= e($doc['no_dokumen'] ?? '-') ?></div>
                                <div class="cell-sub"><?= e($doc['mitra_nama']) ?> · <?= e($doc['mitra_kode']) ?></div>
                            </td>
                            <td><?= e(tanggal_id($doc['tanggal'])) ?></td>
                            <td>
                                <?= e(tanggal_id($doc['jatuh_tempo'])) ?>
                                <?php if ($overdue): ?>
                                    <div class="cell-sub text-danger">Lewat <?= (int) $doc['umur_hari'] ?> hari</div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end money"><?= rupiah($doc['total']) ?></td>
                            <td class="text-end money"><?= rupiah($doc['total_dibayar']) ?></td>
                            <td class="text-end money fw-semibold"><?= rupiah($doc['sisa']) ?></td>
                            <td><?= payment_badge($doc['status_bayar']) ?></td>
                            <td class="text-end">
                                <button type="button" class="btn btn-light border text-success"
                                        data-bs-toggle="modal" data-bs-target="#modalPembayaran"
                                        data-document-id="<?= (int) $doc['id'] ?>"
                                        data-document-no="<?= e($doc['no_dokumen'] ?? '-') ?>"
                                        data-document-mitra="<?= e($doc['mitra_nama']) ?>"
                                        data-document-sisa="<?= (float) $doc['sisa'] ?>">
                                    <i class="bi bi-cash-coin me-1"></i> Bayar
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-clock-history me-1 text-primary"></i> Riwayat Pembayaran</h6>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Dokumen</th>
                        <th>Mitra</th>
                        <th>Metode</th>
                        <th class="text-end">Nominal</th>
                        <th>Dicatat oleh</th>
                        <?php if (has_role('Admin')): ?><th class="text-end no-sort">Aksi</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $row): ?>
                        <tr>
                            <td><?= e(tanggal_id($row['tanggal'])) ?></td>
                            <td class="mono"><?= e($row['no_dokumen'] ?? '-') ?></td>
                            <td><?= e($row['mitra_nama'] ?? '-') ?></td>
                            <td><span class="badge rounded-pill bg-light text-dark border"><?= e(ucfirst($row['metode'])) ?></span></td>
                            <td class="text-end money fw-semibold"><?= rupiah($row['nominal']) ?></td>
                            <td><?= e($row['user_nama'] ?? '-') ?></td>
                            <?php if (has_role('Admin')): ?>
                                <td class="text-end">
                                    <form method="post" class="d-inline"
                                          onsubmit="return confirm('Hapus pembayaran ini? Saldo tagihan akan dihitung ulang.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="tipe" value="<?= e($tipe) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <button type="submit" class="btn btn-light border text-danger" title="Hapus">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalPembayaran" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" id="formPembayaran">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="tipe" value="<?= e($tipe) ?>">
            <div class="modal-header">
                <h5 class="modal-title">Catat Pembayaran <?= $tipe === 'piutang' ? 'Piutang' : 'Utang' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label required" for="paymentDocument">Dokumen</label>
                    <select class="form-select" id="paymentDocument" name="document_id" required>
                        <option value="">Pilih dokumen…</option>
                        <?php foreach ($documents as $doc): ?>
                            <option value="<?= (int) $doc['id'] ?>"
                                    data-sisa="<?= (float) $doc['sisa'] ?>"
                                    data-no="<?= e($doc['no_dokumen'] ?? '-') ?>"
                                    data-mitra="<?= e($doc['mitra_nama']) ?>"
                                    <?= $selectedDocument && (int) $selectedDocument['id'] === (int) $doc['id'] ? 'selected' : '' ?>>
                                <?= e($doc['no_dokumen'] ?? '-') ?> — <?= e($doc['mitra_nama']) ?> — sisa <?= rupiah($doc['sisa']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="alert alert-light border py-2" id="paymentInfo" style="display:none;font-size:12.5px"></div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label required" for="paymentTanggal">Tanggal</label>
                        <input type="date" class="form-control" id="paymentTanggal" name="tanggal"
                               value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label required" for="paymentNominal">Nominal</label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="number" class="form-control" id="paymentNominal" name="nominal"
                                   min="0.01" step="0.01" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label required" for="paymentMetode">Metode</label>
                        <select class="form-select" id="paymentMetode" name="metode" required>
                            <option value="transfer">Transfer</option>
                            <option value="cash">Cash</option>
                            <option value="giro">Giro</option>
                            <option value="lainnya">Lainnya</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="paymentReferensi">No. Referensi</label>
                        <input type="text" class="form-control" id="paymentReferensi" name="no_referensi"
                               maxlength="80" placeholder="No. transfer / cek">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="paymentCatatan">Catatan</label>
                        <input type="text" class="form-control" id="paymentCatatan" name="catatan"
                               maxlength="255" placeholder="Opsional">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success">
                    <i class="bi bi-save me-1"></i> Simpan Pembayaran
                </button>
            </div>
        </form>
    </div>
</div>

<?php
$page_scripts = <<<'JS'
(function () {
    var modal = document.getElementById('modalPembayaran');
    if (!modal) return;

    var select = document.getElementById('paymentDocument');
    var nominal = document.getElementById('paymentNominal');
    var info = document.getElementById('paymentInfo');

    function updateInfo() {
        var option = select.options[select.selectedIndex];
        var sisa = option ? parseFloat(option.getAttribute('data-sisa') || '0') : 0;
        if (!option || option.value === '') {
            info.style.display = 'none';
            nominal.removeAttribute('max');
            return;
        }
        info.style.display = 'block';
        info.innerHTML = '<strong>' + option.getAttribute('data-no') + '</strong> · ' +
            option.getAttribute('data-mitra') + '<br>Sisa tagihan: <strong>' +
            window.formatRupiah(sisa) + '</strong>';
        nominal.max = sisa;
        nominal.value = sisa;
    }

    modal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        document.getElementById('formPembayaran').reset();
        document.getElementById('paymentTanggal').value = '<?= date('Y-m-d') ?>';
        if (trigger) {
            var id = trigger.getAttribute('data-document-id');
            if (id) {
                select.value = id;
            }
        }
        updateInfo();
        window.setTimeout(function () { nominal.focus(); }, 250);
    });

    select.addEventListener('change', updateInfo);
})();
JS;

require __DIR__ . '/includes/footer.php';
?>
