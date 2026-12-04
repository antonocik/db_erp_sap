<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('finance.accounting.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $tanggal = (string) post('tanggal', date('Y-m-d'));
        $keterangan = trim((string) post('keterangan', ''));
        $accountIds = post('account_id', []);
        $debits = post('debit', []);
        $credits = post('credit', []);
        $parsed = DateTime::createFromFormat('Y-m-d', $tanggal);
        if (!$parsed || $parsed->format('Y-m-d') !== $tanggal || $keterangan === '') {
            throw new RuntimeException('Tanggal dan keterangan jurnal wajib diisi dengan benar.');
        }
        if (!is_array($accountIds) || !is_array($debits) || !is_array($credits)) {
            throw new RuntimeException('Baris jurnal tidak valid.');
        }

        $lines = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        foreach ($accountIds as $index => $rawAccountId) {
            $accountId = (int) $rawAccountId;
            $debit = round((float) ($debits[$index] ?? 0), 2);
            $credit = round((float) ($credits[$index] ?? 0), 2);
            if (!is_finite($debit) || !is_finite($credit)) {
                throw new RuntimeException('Nilai debit dan kredit harus berupa angka terbatas.');
            }
            if ($accountId === 0 && $debit === 0.0 && $credit === 0.0) {
                continue;
            }
            if ($accountId <= 0 || $debit < 0 || $credit < 0 || ($debit > 0 && $credit > 0) || ($debit === 0.0 && $credit === 0.0)) {
                throw new RuntimeException('Setiap baris harus memiliki akun dan nilai debit atau kredit (bukan keduanya).');
            }
            $lines[] = ['account_id' => $accountId, 'debit' => $debit, 'credit' => $credit];
            $totalDebit += $debit;
            $totalCredit += $credit;
        }
        if (count($lines) < 2 || abs($totalDebit - $totalCredit) > 0.009) {
            throw new RuntimeException('Jurnal harus memiliki minimal dua baris dengan total debit dan kredit yang seimbang.');
        }

        $pdo->beginTransaction();
        try {
            $accountLock = $pdo->prepare('SELECT id FROM accounts WHERE id = ? AND aktif = 1 FOR UPDATE');
            foreach ($lines as $line) {
                $accountLock->execute([$line['account_id']]);
                if (!$accountLock->fetchColumn()) {
                    throw new RuntimeException('Akun tidak ditemukan atau tidak aktif.');
                }
            }
            $entryNo = next_document_no($pdo, 'GL');
            $pdo->prepare(
                "INSERT INTO journal_entries (entry_no, tanggal, keterangan, source_type, created_by)
                 VALUES (?, ?, ?, 'manual', ?)"
            )->execute([$entryNo, $tanggal, $keterangan, (int) auth_user()['id']]);
            $entryId = (int) $pdo->lastInsertId();
            $insert = $pdo->prepare(
                'INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit) VALUES (?, ?, ?, ?)'
            );
            foreach ($lines as $line) {
                $insert->execute([$entryId, $line['account_id'], $line['debit'], $line['credit']]);
            }
            audit_log('create', 'general_ledger', 'journal_entries', $entryId, null, [
                'entry_no' => $entryNo, 'debit' => $totalDebit, 'credit' => $totalCredit,
            ]);
            $pdo->commit();
            set_flash('success', 'Jurnal ' . $entryNo . ' berhasil diposting.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('buku_besar.php');
}

$accounts = $pdo->query('SELECT id, kode, nama, tipe FROM accounts WHERE aktif = 1 ORDER BY kode')->fetchAll();
$entries = $pdo->query(
    'SELECT e.id, e.entry_no, e.tanggal, e.keterangan, e.source_type,
            SUM(l.debit) AS total_debit, SUM(l.credit) AS total_credit
     FROM journal_entries e
     JOIN journal_entry_lines l ON l.journal_entry_id = e.id
     GROUP BY e.id
     ORDER BY e.tanggal DESC, e.id DESC LIMIT 200'
)->fetchAll();
$balances = $pdo->query(
    'SELECT a.*, COALESCE(SUM(l.debit), 0) AS total_debit, COALESCE(SUM(l.credit), 0) AS total_credit
     FROM accounts a
     LEFT JOIN journal_entry_lines l ON l.account_id = a.id
     WHERE a.aktif = 1 GROUP BY a.id ORDER BY a.kode'
)->fetchAll();
$page_title = 'Buku Besar';
$active = 'buku_besar';
require __DIR__ . '/includes/header.php';
?>

<div class="page-heading"><div><div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Keuangan <i class="bi bi-chevron-right"></i> Buku Besar</div><h1>Buku Besar Double-Entry</h1><p>Setiap jurnal wajib seimbang; setiap baris mencatat debit atau kredit pada satu akun.</p></div><button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#modalJurnal"><i class="bi bi-plus-lg me-1"></i> Jurnal Manual</button></div>
<div class="card mb-4"><div class="card-header"><h6><i class="bi bi-journal-bookmark me-1 text-primary"></i> Saldo Akun</h6></div><div class="card-body"><div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Kode Akun</th><th>Nama</th><th>Tipe</th><th class="text-end">Debit</th><th class="text-end">Kredit</th><th class="text-end">Saldo Normal</th></tr></thead><tbody><?php foreach ($balances as $account): ?><?php $debitNature = in_array($account['tipe'], ['asset', 'expense'], true); $balance = $debitNature ? (float) $account['total_debit'] - (float) $account['total_credit'] : (float) $account['total_credit'] - (float) $account['total_debit']; ?><tr><td class="mono"><?= e($account['kode']) ?></td><td><?= e($account['nama']) ?></td><td><?= e(ucfirst($account['tipe'])) ?></td><td class="text-end money"><?= rupiah($account['total_debit']) ?></td><td class="text-end money"><?= rupiah($account['total_credit']) ?></td><td class="text-end money fw-semibold"><?= rupiah($balance) ?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
<div class="card"><div class="card-header"><h6><i class="bi bi-list-columns-reverse me-1 text-primary"></i> Jurnal Diposting</h6><span class="sub"><?= count($entries) ?> entri terbaru</span></div><div class="card-body"><div class="table-responsive"><table class="table table-hover align-middle" data-datatable><thead><tr><th>Nomor</th><th>Tanggal</th><th>Keterangan</th><th>Sumber</th><th class="text-end">Debit</th><th class="text-end">Kredit</th></tr></thead><tbody><?php foreach ($entries as $entry): ?><tr><td class="mono"><?= e($entry['entry_no']) ?></td><td><?= e(tanggal_id($entry['tanggal'])) ?></td><td><?= e($entry['keterangan']) ?></td><td><?= e(ucfirst($entry['source_type'])) ?></td><td class="text-end money"><?= rupiah($entry['total_debit']) ?></td><td class="text-end money"><?= rupiah($entry['total_credit']) ?></td></tr><?php endforeach; ?><?php if (!$entries): ?><tr><td colspan="6" class="text-center text-muted py-4">Belum ada jurnal double-entry.</td></tr><?php endif; ?></tbody></table></div></div></div>
<div class="modal fade" id="modalJurnal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-centered"><form class="modal-content" method="post"><?= csrf_field() ?><div class="modal-header"><h5 class="modal-title">Jurnal Manual</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div><div class="modal-body"><div class="row g-3 mb-3"><div class="col-md-4"><label class="form-label required" for="entryDate">Tanggal</label><input class="form-control" type="date" name="tanggal" id="entryDate" value="<?= date('Y-m-d') ?>" required></div><div class="col-md-8"><label class="form-label required" for="entryDesc">Keterangan</label><input class="form-control" name="keterangan" id="entryDesc" maxlength="255" required></div></div><div class="table-responsive"><table class="table" id="journalLines"><thead><tr><th>Akun</th><th>Debit</th><th>Kredit</th><th></th></tr></thead><tbody></tbody></table></div><button class="btn btn-sm btn-light border" type="button" id="addJournalLine"><i class="bi bi-plus-lg me-1"></i> Baris</button><div class="small text-muted mt-2">Total debit harus sama dengan total kredit. Baris tidak boleh mengisi debit dan kredit sekaligus.</div></div><div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary">Posting Jurnal</button></div></form></div></div>
<?php
$accountOptions = '<option value="">Pilih akun</option>';
foreach ($accounts as $account) {
    $accountOptions .= '<option value="' . (int) $account['id'] . '">' . e($account['kode'] . ' — ' . $account['nama']) . '</option>';
}
$page_scripts = <<<'JS'
(function () {
    var body = document.querySelector('#journalLines tbody');
    var options = __ACCOUNT_OPTIONS__;
    document.getElementById('addJournalLine').addEventListener('click', function () {
        var row = document.createElement('tr');
        row.innerHTML = '<td><select class="form-select" name="account_id[]" required>' + options + '</select></td>' +
            '<td><input class="form-control" type="number" name="debit[]" min="0" step="0.01" value="0"></td>' +
            '<td><input class="form-control" type="number" name="credit[]" min="0" step="0.01" value="0"></td>' +
            '<td><button class="btn btn-light border text-danger" type="button" aria-label="Hapus baris"><i class="bi bi-trash"></i></button></td>';
        row.querySelector('button').addEventListener('click', function () { row.remove(); });
        body.appendChild(row);
    });
    document.getElementById('addJournalLine').click();
    document.getElementById('addJournalLine').click();
})();
JS;
$page_scripts = str_replace('__ACCOUNT_OPTIONS__', json_encode($accountOptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), $page_scripts);
require __DIR__ . '/includes/footer.php';
